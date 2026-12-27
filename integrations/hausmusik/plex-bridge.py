#!/usr/bin/env python3
"""Loopback-only media bridge for authorized local Plex media.

Public routing belongs to the existing Caddy/DSM proxy. No search API,
filesystem serving, arbitrary proxy destinations or public credentials.
"""
from __future__ import annotations

import hashlib
import hmac
import http.client
import ipaddress
import os
import re
import json
import threading
import time
from dataclasses import dataclass
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
from urllib.parse import urlsplit, unquote

PORT = 5082
TTL = {"audio": 30 * 60, "video": 3 * 60 * 60}
SKEW = 60
PATH = re.compile(r"/hausmusik/v2/plex/(audio|video)/([1-9][0-9]{0,11})/([0-9]{1,12})/([a-f0-9]{64})\.(mp3|m4a|mp4)\Z")
PART = re.compile(r"/library/parts/[1-9][0-9]{0,11}/[0-9]{1,12}/[A-Za-z0-9._~%+()!,-]{1,300}\Z")
MIME = {"mp3": ("audio/mpeg", "audio/mp3"), "m4a": ("audio/mp4", "audio/x-m4a", "audio/aac"), "mp4": ("video/mp4",)}
RANGE = re.compile(r"bytes=(?:[0-9]{1,16}-[0-9]{0,16}|-[0-9]{1,16})\Z")
CONTENT_RANGE = re.compile(r"bytes [0-9]{1,16}-[0-9]{1,16}/(?:[0-9]{1,16}|\*)\Z")
NETWORKS = tuple(ipaddress.ip_network(n) for n in ("10.0.0.0/8", "172.16.0.0/12", "192.168.0.0/16"))


@dataclass(frozen=True)
class Config:
    host: str
    port: int
    tls: bool
    token: str
    key: str
    music_section: int
    video_section: int

    @classmethod
    def from_env(cls, env=None):
        env = os.environ if env is None else env
        try:
            u = urlsplit(env["HAUSMUSIK_PLEX_URL"])
            address = ipaddress.IPv4Address(u.hostname or "")
            if (
                u.scheme not in ("http", "https")
                or not any(address in n for n in NETWORKS)
                or u.username is not None
                or u.password is not None
                or u.path not in ("", "/")
                or u.query or u.fragment
            ):
                raise ValueError()
            port = u.port if u.port is not None else (443 if u.scheme == "https" else 80)
            token, key = (env[k] for k in ("HAUSMUSIK_PLEX_TOKEN", "HAUSMUSIK_PLEX_SIGNING_SECRET"))
            music = int(env.get("HAUSMUSIK_PLEX_MUSIC_SECTION", "0"))
            video = int(env.get("HAUSMUSIK_PLEX_VIDEO_SECTION", "0"))
            if not (1 <= port <= 65535 and re.fullmatch(r"[A-Za-z0-9_-]{1,256}", token)
                    and re.fullmatch(r"[a-fA-F0-9]{64}", key)
                    and 0 <= music < 10**12 and 0 <= video < 10**12
                    and (music or video) and (not music or music != video)):
                raise ValueError()
            return cls(str(address), port, u.scheme == "https", token, key, music, video)
        except (KeyError, ValueError, UnicodeError):
            raise ValueError("Invalid or missing private bridge configuration") from None


def signature(key: str, kind: str, rating: str, fmt: str, expires: int) -> str:
    return hmac.new(key.encode("ascii"), f"v2\n{kind}\n{rating}\n{fmt}\n{expires}".encode("ascii"), hashlib.sha256).hexdigest()


def validate_path(path: str, config: Config, now: int | None = None):
    match = PATH.fullmatch(path)
    if not match:
        return None
    kind, rating, expiry, supplied, fmt = match.groups()
    if kind == "audio" and (not config.music_section or fmt not in ("mp3", "m4a")):
        return None
    if kind == "video" and (not config.video_section or fmt != "mp4"):
        return None
    expires = int(expiry)
    now = int(time.time()) if now is None else now
    if str(expires) != expiry or expires <= now or expires > now + TTL[kind] + SKEW:
        return None
    if not hmac.compare_digest(signature(config.key, kind, rating, fmt, expires), supplied):
        return None
    return kind, rating, fmt


def media_part(container: dict, config: Config, kind: str, rating: str, fmt: str):
    """Check media identity, configured library, type, codecs and fixed part route."""
    rows = container.get("Metadata", [])
    if not isinstance(rows, list) or len(rows) != 1 or not isinstance(rows[0], dict):
        return None
    row = rows[0]
    section = config.music_section if kind == "audio" else config.video_section
    if str(row.get("ratingKey")) != rating or str(row.get("librarySectionID", container.get("librarySectionID"))) != str(section):
        return None
    if row.get("type") not in (("track",) if kind == "audio" else ("movie", "episode", "clip")):
        return None
    for m in row.get("Media", []):
        if not isinstance(m, dict):
            continue
        parts = m.get("Part", [])
        if not isinstance(parts, list) or len(parts) != 1 or not isinstance(parts[0], dict):
            continue
        c, a = str(m.get("container", "")).lower(), str(m.get("audioCodec", "")).lower()
        if fmt == "mp3":
            valid = c == "mp3" and a in ("", "mp3")
        elif fmt == "m4a":
            valid = c in ("mp4", "m4a") and a == "aac"
        else:
            valid = (c == "mp4" and a == "aac" and str(m.get("videoCodec", "")).lower() == "h264"
                     and 0 < int(m.get("width", 0)) <= 1280 and 0 < int(m.get("height", 0)) <= 720)
        key = parts[0].get("key")
        # No decoded path separators, dot segment, query or fragment accepted.
        if valid and isinstance(key, str) and PART.fullmatch(key):
            filename = unquote(key.rsplit("/", 1)[1])
            if filename not in (".", "..") and not any(ch in filename for ch in "/\\?#%") and not any(ord(ch) < 32 or ord(ch) == 127 for ch in filename):
                return key
    return None


def resolve_part(config: Config, kind: str, rating: str, fmt: str):
    cls = http.client.HTTPSConnection if config.tls else http.client.HTTPConnection
    conn = cls(config.host, config.port, timeout=5)
    try:
        conn.request("GET", "/library/metadata/" + rating, headers={
            "X-Plex-Token": config.token, "Accept": "application/json", "Accept-Encoding": "identity", "Connection": "close"})
        r = conn.getresponse()
        if r.status != 200 or (r.getheader("Content-Encoding") or "identity").lower() != "identity":
            return None
        raw = r.read(2 * 1024 * 1024 + 1)
        if len(raw) > 2 * 1024 * 1024:
            return None
        decoded = json.loads(raw)
        return media_part(decoded["MediaContainer"], config, kind, rating, fmt)
    finally:
        conn.close()


class BridgeHandler(BaseHTTPRequestHandler):
    server_version = "HausmusikPlexBridge"
    sys_version = ""
    protocol_version = "HTTP/1.0"

    def log_message(self, fmt, *args):
        # Paths include short-lived bearer signatures. Do not log request lines.
        pass

    def setup(self):
        super().setup()
        self.connection.settimeout(15)

    def brief(self, code, body=b""):
        self.send_response(code)
        self.send_header("Content-Type", "text/plain; charset=utf-8")
        self.send_header("Cache-Control", "private, no-store")
        self.send_header("Content-Length", str(len(body)))
        self.end_headers()
        if self.command != "HEAD" and body:
            self.wfile.write(body)

    def do_GET(self):
        self.serve()

    def do_HEAD(self):
        self.serve()

    def do_POST(self):
        self.brief(405)

    def serve(self):
        if self.path == "/healthz":
            self.brief(200, b"ok")
            return
        if not self.path.startswith("/hausmusik/v2/plex/"):
            self.brief(404)
            return
        config = self.server.config
        track = validate_path(self.path, config)
        if track is None:
            self.brief(403)
            return
        ranges = self.headers.get_all("Range", [])
        if len(ranges) > 1 or (ranges and not RANGE.fullmatch(ranges[0])):
            self.brief(416)
            return
        kind, rating, fmt = track
        # Only a verified Plex part on the fixed local host. Never follow redirects.
        cls = http.client.HTTPSConnection if config.tls else http.client.HTTPConnection
        upstream = cls(config.host, config.port, timeout=15)
        started = False
        try:
            part = resolve_part(config, kind, rating, fmt)
            if part is None:
                self.brief(404)
                return
            headers = {"Accept": ", ".join(MIME[fmt]), "Accept-Encoding": "identity", "Connection": "close", "X-Plex-Token": config.token}
            if ranges:
                headers["Range"] = ranges[0]
            upstream.request(self.command, part, headers=headers)
            response = upstream.getresponse()
            if response.status == 416:
                self.brief(416)
                return
            mime = (response.getheader("Content-Type") or "").split(";", 1)[0].strip().lower()
            encoding = (response.getheader("Content-Encoding") or "identity").lower()
            if response.status not in (200, 206) or mime not in MIME[fmt] or encoding != "identity":
                # Never leak Plex error JSON/XML or redirects to callers.
                self.brief(502)
                return
            content_range = response.getheader("Content-Range")
            if response.status == 206 and (not content_range or not CONTENT_RANGE.fullmatch(content_range)):
                self.brief(502)
                return
            length = response.getheader("Content-Length")
            if length is None or not re.fullmatch(r"[0-9]{1,16}", length) or response.chunked:
                self.brief(502)
                return
            # Direct play requires a bounded Content-Length; no transcoding.
            self.send_response(response.status)
            started = True
            self.send_header("Content-Type", MIME[fmt][0])
            self.send_header("Cache-Control", "private, no-store")
            self.send_header("X-Content-Type-Options", "nosniff")
            if length is not None and not response.chunked:
                self.send_header("Content-Length", length)
            if response.status == 206:
                self.send_header("Content-Range", content_range)
            if (response.getheader("Accept-Ranges") or "").lower() == "bytes":
                self.send_header("Accept-Ranges", "bytes")
            self.end_headers()
            if self.command != "HEAD":
                while chunk := response.read(64 * 1024):
                    self.wfile.write(chunk)
        except (OSError, http.client.HTTPException, ValueError, TypeError, KeyError, AttributeError):
            if not started:
                try:
                    self.brief(502)
                except OSError:
                    pass
        finally:
            upstream.close()


class BridgeServer(ThreadingHTTPServer):
    daemon_threads = True
    request_queue_size = 16

    def __init__(self, addr, config):
        self.config = config
        self.slots = threading.BoundedSemaphore(8)
        super().__init__(addr, BridgeHandler)

    def process_request(self, request, client_address):
        if not self.slots.acquire(blocking=False):
            try:
                request.settimeout(1)
                request.sendall(b"HTTP/1.0 503 Service Unavailable\r\nContent-Length: 0\r\nConnection: close\r\n\r\n")
            except OSError:
                pass
            finally:
                self.shutdown_request(request)
            return
        try:
            super().process_request(request, client_address)
        except BaseException:
            self.slots.release()
            raise

    def process_request_thread(self, request, client_address):
        try:
            super().process_request_thread(request, client_address)
        finally:
            self.slots.release()

    def handle_error(self, request, client_address):
        # Prevent traceback leakage from any malformed client request.
        pass


def main():
    try:
        config = Config.from_env()
        with BridgeServer(("127.0.0.1", PORT), config) as server:
            print("Hausmusik Plex bridge ready on local loopback", flush=True)
            server.serve_forever()
    except (ValueError, OSError):
        raise SystemExit("Hausmusik Plex bridge could not start; check private settings and local port") from None


if __name__ == "__main__":
    main()
