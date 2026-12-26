#!/usr/bin/env python3
"""Loopback-only media bridge for authorized local Navidrome tracks.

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
import secrets
import socket
import threading
import time
from dataclasses import dataclass
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
from urllib.parse import urlencode, urlsplit

PORT = 5081
TTL = 30 * 60
SKEW = 60
PATH = re.compile(r"/hausmusik/v1/audio/([A-Za-z0-9_-]{1,128})/([0-9]{1,12})/([a-f0-9]{64})\.mp3\Z")
RANGE = re.compile(r"bytes=(?:[0-9]{1,16}-[0-9]{0,16}|-[0-9]{1,16})\Z")
CONTENT_RANGE = re.compile(r"bytes [0-9]{1,16}-[0-9]{1,16}/(?:[0-9]{1,16}|\*)\Z")
NETWORKS = tuple(ipaddress.ip_network(n) for n in ("10.0.0.0/8", "172.16.0.0/12", "192.168.0.0/16", "127.0.0.0/8"))


@dataclass(frozen=True)
class Config:
    host: str
    port: int
    tls: bool
    user: str
    password: str
    key: str

    @classmethod
    def from_env(cls, env=None):
        env = os.environ if env is None else env
        try:
            u = urlsplit(env["HAUSMUSIK_NAVIDROME_URL"])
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
            user, password, key = (env[k] for k in ("HAUSMUSIK_NAVIDROME_USER", "HAUSMUSIK_NAVIDROME_PASSWORD", "HAUSMUSIK_SIGNING_SECRET"))
            if not (1 <= port <= 65535 and user.strip() and password and re.fullmatch(r"[a-fA-F0-9]{64}", key)):
                raise ValueError()
            return cls(str(address), port, u.scheme == "https", user, password, key)
        except (KeyError, ValueError, UnicodeError):
            raise ValueError("Invalid or missing private bridge configuration") from None


def signature(key: str, track: str, expires: int) -> str:
    return hmac.new(key.encode("ascii"), f"v1\n{track}\n{expires}".encode("ascii"), hashlib.sha256).hexdigest()


def validate_path(path: str, key: str, now: int | None = None) -> str | None:
    match = PATH.fullmatch(path)
    if not match:
        return None
    track, expiry, supplied = match.groups()
    expires = int(expiry)
    now = int(time.time()) if now is None else now
    if str(expires) != expiry or expires <= now or expires > now + TTL + SKEW:
        return None
    if not hmac.compare_digest(signature(key, track, expires), supplied):
        return None
    return track


def upstream_path(config: Config, track: str) -> str:
    salt = secrets.token_hex(16)
    token = hashlib.md5((config.password + salt).encode("utf-8"), usedforsecurity=False).hexdigest()
    query = urlencode({
        "u": config.user, "t": token, "s": salt, "v": "1.16.1", "c": "IAHHausmusik",
        "f": "json", "id": track, "format": "mp3", "maxBitRate": 192,
    })
    return "/rest/stream.view?" + query


class BridgeHandler(BaseHTTPRequestHandler):
    server_version = "HausmusikBridge"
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
        if not self.path.startswith("/hausmusik/v1/audio/"):
            self.brief(404)
            return
        config = self.server.config
        track = validate_path(self.path, config.key)
        if track is None:
            self.brief(403)
            return
        ranges = self.headers.get_all("Range", [])
        if len(ranges) > 1 or (ranges and not RANGE.fullmatch(ranges[0])):
            self.brief(416)
            return
        # Always open only a fixed OpenSubsonic streaming endpoint. Never follow redirects.
        cls = http.client.HTTPSConnection if config.tls else http.client.HTTPConnection
        upstream = cls(config.host, config.port, timeout=15)
        started = False
        try:
            headers = {"Accept": "audio/mpeg", "Accept-Encoding": "identity", "Connection": "close"}
            if ranges:
                headers["Range"] = ranges[0]
            upstream.request("GET", upstream_path(config, track), headers=headers)
            response = upstream.getresponse()
            if response.status == 416:
                self.brief(416)
                return
            mime = (response.getheader("Content-Type") or "").split(";", 1)[0].strip().lower()
            encoding = (response.getheader("Content-Encoding") or "identity").lower()
            if response.status not in (200, 206) or mime not in ("audio/mpeg", "audio/mp3") or encoding != "identity":
                # Never leak Navidrome error JSON/XML or redirects to callers.
                self.brief(502)
                return
            content_range = response.getheader("Content-Range")
            if response.status == 206 and (not content_range or not CONTENT_RANGE.fullmatch(content_range)):
                self.brief(502)
                return
            length = response.getheader("Content-Length")
            if length is not None and not re.fullmatch(r"[0-9]{1,16}", length):
                self.brief(502)
                return
            # http.client decodes upstream chunked transport. A connection-close
            # response is used when transcoding does not provide Content-Length.
            self.send_response(response.status)
            started = True
            self.send_header("Content-Type", "audio/mpeg")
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
        except (OSError, http.client.HTTPException, ValueError):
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
            print("Hausmusik bridge ready on local loopback", flush=True)
            server.serve_forever()
    except (ValueError, OSError):
        raise SystemExit("Hausmusik bridge could not start; check private settings and local port") from None


if __name__ == "__main__":
    main()
