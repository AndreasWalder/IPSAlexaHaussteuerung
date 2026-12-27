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
import uuid
from dataclasses import dataclass, field
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
from urllib.parse import urlsplit, unquote, urlencode, urljoin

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
    transcode: bool = False
    max_quality: int = 720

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
            transcode = env.get("HAUSMUSIK_PLEX_TRANSCODE_ENABLED", "0")
            max_quality = int(env.get("HAUSMUSIK_PLEX_TRANSCODE_MAX_QUALITY", "720"))
            if transcode not in ("0", "1") or max_quality not in (480, 720, 1080) or (transcode == "1" and not video):
                raise ValueError()
            if not (1 <= port <= 65535 and re.fullmatch(r"[A-Za-z0-9_-]{1,256}", token)
                    and re.fullmatch(r"[a-fA-F0-9]{64}", key)
                    and 0 <= music < 10**12 and 0 <= video < 10**12
                    and (music or video) and (not music or music != video)):
                raise ValueError()
            return cls(str(address), port, u.scheme == "https", token, key, music, video, transcode == "1", max_quality)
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


# HLS resources are not a generic reverse proxy. A signed root names a video
# in one configured section. Every child is discovered in its own validated
# Plex manifest and rewritten to an opaque, session-scoped capability.
HLS_ROOT = re.compile(r"/hausmusik/v2/plex/hls/([1-9][0-9]{0,11})/(480|720|1080)/([0-9]{1,12})/([a-f0-9]{32})/([a-f0-9]{64})/(index\.m3u8|[a-f0-9]{32}\.(?:m3u8|ts))\Z")
HLS_QUALITIES = {480: ("854x480", 1200), 720: ("1280x720", 2500), 1080: ("1920x1080", 4000)}
HLS_MIME = ("application/vnd.apple.mpegurl", "application/x-mpegurl", "audio/mpegurl", "audio/x-mpegurl")
HLS_PREFIX = "/video/:/transcode/universal/"
HLS_MAX_MANIFEST = 512 * 1024
HLS_MAX_SEGMENT = 16 * 1024 * 1024
HLS_IDLE = 120
HLS_SWITCH_WAIT = 8
HLS_RESOURCE_LIMIT = 8192


def hls_signature(key, rating, quality, expiry, nonce):
    return hmac.new(key.encode("ascii"), f"hls1\n{rating}\n{quality}\n{expiry}\n{nonce}".encode("ascii"), hashlib.sha256).hexdigest()


def validate_hls(path, config, now=None):
    m = HLS_ROOT.fullmatch(path)
    if not m or not config.transcode or not config.video_section:
        return None
    rating, quality, expiry, nonce, sig, resource = m.groups()
    now = int(time.time()) if now is None else now
    if (str(int(expiry)) != expiry or not now < int(expiry) <= now + TTL["video"] + SKEW
            or int(quality) > config.max_quality
            or not hmac.compare_digest(sig, hls_signature(config.key, rating, quality, expiry, nonce))):
        return None
    return rating, int(quality), int(expiry), nonce, sig, resource


def transcode_index(container, config, rating):
    rows = container.get("Metadata", [])
    if not isinstance(rows, list) or len(rows) != 1 or not isinstance(rows[0], dict):
        return None
    row = rows[0]
    if (str(row.get("ratingKey")) != rating or not config.video_section
            or str(row.get("librarySectionID", container.get("librarySectionID"))) != str(config.video_section)
            or row.get("type") not in ("movie", "episode", "clip")):
        return None
    media = row.get("Media", [])
    if not isinstance(media, list):
        return None
    for i, m in enumerate(media[:16]):
        if not isinstance(m, dict) or not m.get("videoCodec"):
            continue
        parts = m.get("Part", [])
        if not isinstance(parts, list) or len(parts) != 1 or not isinstance(parts[0], dict):
            continue
        part = parts[0]
        if part.get("accessible") in (False, 0, "0") or part.get("exists") in (False, 0, "0"):
            continue
        key = part.get("key")
        if isinstance(key, str) and PART.fullmatch(key):
            filename = unquote(key.rsplit("/", 1)[1])
            if filename not in (".", "..") and not any(c in filename for c in "/\\?#%") and not any(ord(c) < 32 or ord(c) == 127 for c in filename):
                return i
    return None


def plex_read(config, path, limit, accepts, session="", extra=None, timeout=20):
    """Fixed local upstream, no redirects and no outward token or raw response leak."""
    cls = http.client.HTTPSConnection if config.tls else http.client.HTTPConnection
    conn = cls(config.host, config.port, timeout=timeout)
    headers = {"X-Plex-Token": config.token, "Accept": ", ".join(accepts),
               "Accept-Encoding": "identity", "Connection": "close",
               "X-Plex-Client-Identifier": "IAH-Hausmusik-HLS"}
    if session:
        headers["X-Plex-Session-Identifier"] = session
    if extra:
        headers.update(extra)
    try:
        conn.request("GET", path, headers=headers)
        r = conn.getresponse()
        mime = (r.getheader("Content-Type") or "").split(";", 1)[0].strip().lower()
        if r.status != 200 or mime not in accepts or (r.getheader("Content-Encoding") or "identity").lower() != "identity":
            raise ValueError("unexpected upstream response")
        raw = r.read(limit + 1)
        if len(raw) > limit:
            raise ValueError("upstream size limit")
        return raw
    finally:
        conn.close()


def hls_media_index(config, rating):
    raw = plex_read(config, "/library/metadata/" + rating, 2 * 1024 * 1024, ("application/json",), timeout=5)
    return transcode_index(json.loads(raw)["MediaContainer"], config, rating)


def hls_start_path(rating, quality, index, session):
    resolution, bitrate = HLS_QUALITIES[quality]
    # Both current API and established PMS streaming clients use these fixed
    # options. TS/H264/AAC is requested explicitly, not a user-provided profile.
    params = {"path": "/library/metadata/" + rating, "mediaIndex": index, "partIndex": 0,
              "protocol": "hls", "session": session, "transcodeSessionId": session,
              "directPlay": 0, "directStream": 0, "autoAdjustQuality": 0,
              "videoResolution": resolution, "maxVideoBitrate": bitrate, "videoBitrate": bitrate,
              "videoQuality": 75, "audioChannelCount": 2, "subtitles": "none", "skipSubtitles": 1,
              "offset": 0, "secondsPerSegment": 6, "location": "lan"}
    return HLS_PREFIX + "start.m3u8?" + urlencode(params)


def hls_profile(quality):
    resolution, bitrate = HLS_QUALITIES[quality]
    width, height = resolution.split("x")
    return ("add-transcode-target(type=videoProfile&context=streaming&protocol=hls&container=mpegts&videoCodec=h264&audioCodec=aac&replace=true)"
            "+add-limitation(scope=videoCodec&scopeName=h264&type=upperBound&name=video.width&value=" + width + "&replace=true)"
            "+add-limitation(scope=videoCodec&scopeName=h264&type=upperBound&name=video.height&value=" + height + "&replace=true)"
            "+add-limitation(scope=audioCodec&scopeName=aac&type=upperBound&name=audio.channels&value=2&replace=true)")


def hls_stop(config, session):
    """Only stop a session started by this bridge. No caller-supplied target."""
    cls = http.client.HTTPSConnection if config.tls else http.client.HTTPConnection
    conn = cls(config.host, config.port, timeout=5)
    try:
        conn.request("GET", HLS_PREFIX + "stop?" + urlencode({"session": session, "transcodeSessionId": session}),
                     headers={"X-Plex-Token": config.token, "X-Plex-Client-Identifier": "IAH-Hausmusik-HLS",
                              "X-Plex-Session-Identifier": session, "Connection": "close"})
        r = conn.getresponse()
        return r.status in (200, 204, 404)
    except (OSError, http.client.HTTPException):
        return False
    finally:
        conn.close()


@dataclass
class HlsSession:
    rating: str
    quality: int
    expires: int
    sig: str
    session: str
    last: float
    users: int = 0
    starting: bool = True
    stopping: bool = False
    uncertain: bool = False
    master: bytes = b""
    resources: dict = field(default_factory=dict)


def hls_rewrite(raw, session, source):
    """Allow only plain TS HLS. Reject external, encrypted, byterange and fMP4
    manifests rather than forwarding arbitrary URI attributes or NAS paths."""
    if len(raw) > HLS_MAX_MANIFEST:
        raise ValueError("manifest too large")
    lines = raw.decode("utf-8-sig").splitlines()
    if not lines or lines[0].strip() != "#EXTM3U":
        raise ValueError("not HLS")
    out = ["#EXTM3U"]
    resources = {}
    prefix = HLS_PREFIX + "session/" + session.session + "/"
    # Restrict to one fixed session; no queries, escape sequences, absolute
    # external URLs, dot segments, or tokens in client-visible text.
    for original in lines[1:]:
        line = original.strip()
        if not line:
            continue
        if not line.startswith("#"):
            if not re.fullmatch(r"[A-Za-z0-9_./-]{1,300}", line) or line.startswith("//") or ".." in line.split("/"):
                raise ValueError("bad HLS resource")
            target = urljoin(source.split("?", 1)[0], line)
            if not target.startswith(prefix) or not re.fullmatch(r"(?:[A-Za-z0-9_-]{1,64}/){0,3}[A-Za-z0-9_-]{1,100}\.(?:m3u8|ts)", target[len(prefix):]):
                raise ValueError("foreign HLS resource")
            ext = target.rsplit(".", 1)[1]
            opaque = hashlib.sha256((session.sig + "\n" + target).encode()).hexdigest()[:32] + "." + ext
            resources[opaque] = target
            out.append(opaque)
            continue
        if line.startswith("#EXTINF:"):
            m = re.fullmatch(r"#EXTINF:(\d{1,5}(?:\.\d{1,9})?),.*", line)
            if not m:
                raise ValueError("bad duration")
            out.append("#EXTINF:" + m.group(1) + ",")
        elif re.fullmatch(r"#EXT-X-(?:VERSION|TARGETDURATION|MEDIA-SEQUENCE|DISCONTINUITY-SEQUENCE):\d{1,9}", line):
            out.append(line)
        elif line in ("#EXT-X-INDEPENDENT-SEGMENTS", "#EXT-X-ENDLIST", "#EXT-X-DISCONTINUITY",
                      "#EXT-X-PLAYLIST-TYPE:VOD", "#EXT-X-PLAYLIST-TYPE:EVENT",
                      "#EXT-X-ALLOW-CACHE:YES", "#EXT-X-ALLOW-CACHE:NO", "#EXT-X-KEY:METHOD=NONE"):
            out.append(line)
        elif line.startswith("#EXT-X-STREAM-INF:"):
            # Only preserve the fixed numeric and codec descriptor fields;
            # never preserve URI, NAME or an arbitrary upstream attribute.
            attrs = line.split(":", 1)[1]
            bw = re.search(r"(?:^|,)BANDWIDTH=(\d{1,9})(?:,|$)", attrs)
            codecs = re.search(r'(?:^|,)CODECS="([A-Za-z0-9.,-]{1,100})"(?:,|$)', attrs)
            res = re.search(r"(?:^|,)RESOLUTION=(\d{1,4}x\d{1,4})(?:,|$)", attrs)
            if not bw or re.search(r"(?:URI|AUDIO|VIDEO|SUBTITLES)=", attrs) or re.search(r"CLOSED-CAPTIONS=(?!NONE(?:,|$))", attrs):
                raise ValueError("unsupported master")
            if codecs and not all(re.fullmatch(r"(?:avc1|avc3|mp4a)\.[A-Za-z0-9.]+", x) for x in codecs.group(1).split(",")):
                raise ValueError("unsupported codecs")
            if res:
                w, h = map(int, res.group(1).split("x"))
                mw, mh = map(int, HLS_QUALITIES[session.quality][0].split("x"))
                if not 0 < w <= mw or not 0 < h <= mh:
                    raise ValueError("resolution exceeds target")
            out.append("#EXT-X-STREAM-INF:BANDWIDTH=" + bw.group(1)
                       + (',CODECS="' + codecs.group(1) + '"' if codecs else "")
                       + (",RESOLUTION=" + res.group(1) if res else ""))
        elif line.startswith("#EXT-X-PROGRAM-DATE-TIME:"):
            continue
        elif line.startswith("#EXT"):
            raise ValueError("unsupported HLS tag")
        # Other comments are discarded.
    if not resources or len(resources) > HLS_RESOURCE_LIMIT:
        raise ValueError("no/beyond resource limit")
    return ("\n".join(out) + "\n").encode(), resources


class HlsRegistry:
    """One active Plex transcode. A newer, verified video selection replaces
    the old session only after Plex confirms its stop. Old signed roots cannot
    take the slot back; child requests can never trigger a replacement."""
    def __init__(self, config):
        self.config = config
        self.lock = threading.Lock()
        self.changed = threading.Condition(self.lock)
        self.current = None
        self.latest_expiry = 0
        self.latest_sig = ""
        self.last_failure = {}

    def requires_metadata(self, claims):
        with self.lock:
            return claims[-1] == "index.m3u8" and (
                self.current is None or self.current.sig != claims[-2])

    def failure(self, stage):
        # Only fixed stage names, no URLs, tokens, titles, IDs or exceptions.
        with self.lock:
            now = time.monotonic()
            if now - self.last_failure.get(stage, -60) >= 10:
                self.last_failure[stage] = now
                print("Hausmusik Plex HLS: " + stage, flush=True)

    def _allocate(self, claims):
        rating, quality, expiry, nonce, sig, resource = claims
        sid = hmac.new(self.config.key.encode(), ("session\n" + sig).encode(), hashlib.sha256).hexdigest()[:32]
        s = HlsSession(rating, quality, expiry, sig, str(uuid.UUID(hex=sid)), time.monotonic(), users=1)
        self.current = s
        self.latest_expiry = expiry
        self.latest_sig = sig
        return s, True, 200

    def begin(self, claims, verified=False):
        rating, quality, expiry, nonce, sig, resource = claims
        deadline = time.monotonic() + HLS_SWITCH_WAIT
        with self.changed:
            while True:
                s = self.current
                if s is not None and s.sig == sig:
                    if s.uncertain or s.stopping:
                        return None, False, 503
                    if s.starting:
                        # Some players request the same new root twice.
                        if resource != "index.m3u8":
                            return None, False, 403
                        remaining = deadline - time.monotonic()
                        if remaining <= 0:
                            return None, False, 503
                        self.changed.wait(remaining)
                        continue
                    if resource != "index.m3u8" and resource not in s.resources:
                        return None, False, 403
                    s.users += 1
                    s.last = time.monotonic()
                    return s, False, 200

                if resource != "index.m3u8":
                    # Old media/playlist requests must never select a video.
                    return None, False, 403
                if expiry < self.latest_expiry:
                    return None, False, 403
                if expiry == self.latest_expiry and sig != self.latest_sig:
                    # Expiry is signed to second precision. Equal seconds
                    # cannot establish which distinct selection is newer.
                    return None, False, 503
                if not verified:
                    # Another thread may have reaped or switched the session
                    # between metadata selection and acquisition.
                    return None, False, 503
                if s is None:
                    return self._allocate(claims)
                if expiry <= s.expires:
                    return None, False, 403
                if s.starting or s.stopping:
                    remaining = deadline - time.monotonic()
                    if remaining <= 0:
                        return None, False, 503
                    self.changed.wait(remaining)
                    continue
                # A verified, strictly newer root is an explicit switch.
                # Reserve the slot before leaving the lock; no additional
                # requests to the old Plex session are accepted after this.
                s.stopping = True
                break

        print("Hausmusik Plex HLS: switching video, stopping previous session", flush=True)
        stopped = hls_stop(self.config, s.session)
        with self.changed:
            if not stopped:
                s.stopping = False
                s.uncertain = True
                s.last = time.monotonic()
                self.changed.notify_all()
                print("Hausmusik Plex HLS: previous stop failed, new session not started", flush=True)
                return None, False, 503
            print("Hausmusik Plex HLS: previous session stopped", flush=True)
            # Old in-flight requests can finish but cannot acquire the slot
            # or create a new transcode. Plex confirmed its own session stop.
            result = self._allocate(claims)
            self.changed.notify_all()
            return result

    def publish(self, s, body, resources, master=False):
        with self.changed:
            if len(set(s.resources) | set(resources)) > HLS_RESOURCE_LIMIT:
                raise ValueError("too many resources")
            s.resources.update(resources)
            if master:
                s.master = body
                s.starting = False
                self.changed.notify_all()

    def release(self, s, failed_start=False):
        with self.changed:
            s.users -= 1
            s.last = time.monotonic()
            if failed_start and self.current is s:
                s.starting = False
                s.stopping = True
                self._stop_async(s)
            self.changed.notify_all()

    def _stop_async(self, s):
        # Caller holds lock. Stop runs outside the server accept loop.
        def stop():
            ok = hls_stop(self.config, s.session)
            with self.changed:
                if self.current is s:
                    if ok:
                        self.current = None
                        print("Hausmusik Plex HLS: session released", flush=True)
                    else:
                        s.stopping = False
                        s.starting = False
                        s.uncertain = True  # don't serve an uncertain session
                        s.last = time.monotonic()
                        print("Hausmusik Plex HLS: stop failed, slot retained", flush=True)
                    self.changed.notify_all()
        threading.Thread(target=stop, daemon=True).start()

    def reap(self):
        with self.lock:
            s = self.current
            if s is not None and not s.users and not s.stopping and (time.monotonic() - s.last > HLS_IDLE or time.time() >= s.expires):
                s.stopping = True
                self._stop_async(s)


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
        if self.path.startswith("/hausmusik/v2/plex/hls/"):
            self.serve_hls()
            return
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


    def hls_reply(self, mime, body, unknown_length=False):
        self.send_response(200)
        self.send_header("Content-Type", mime)
        self.send_header("Cache-Control", "private, no-store")
        self.send_header("X-Content-Type-Options", "nosniff")
        if not unknown_length:
            self.send_header("Content-Length", str(len(body)))
        self.end_headers()
        if self.command != "HEAD":
            self.wfile.write(body)

    def serve_hls(self):
        config = self.server.config
        claims = validate_hls(self.path, config)
        if claims is None:
            self.brief(403)
            return
        rating, quality, expiry, nonce, sig, resource = claims
        ranges = self.headers.get_all("Range", [])
        if len(ranges) > 1 or (ranges and not RANGE.fullmatch(ranges[0])):
            self.brief(416)
            return
        # A signed HEAD checks permissions and metadata but does not allocate
        # a session or start transcoding. The first GET is the real test.
        if self.command == "HEAD" and resource == "index.m3u8":
            try:
                if hls_media_index(config, rating) is None:
                    self.brief(404)
                else:
                    self.hls_reply(HLS_MIME[0], b"", unknown_length=True)
            except (OSError, ValueError, TypeError, KeyError, http.client.HTTPException):
                self.brief(502)
            return
        reg = self.server.hls
        # Validate the selected video before stopping a previous session.
        # HEAD and child requests never change the active video.
        index = None
        if reg.requires_metadata(claims):
            try:
                index = hls_media_index(config, rating)
            except (OSError, ValueError, TypeError, KeyError, AttributeError, http.client.HTTPException):
                reg.failure("metadata lookup failed")
                self.brief(502)
                return
            if index is None:
                reg.failure("video not authorized or unavailable")
                self.brief(404)
                return
        s, new, status = reg.begin(claims, verified=index is not None)
        if s is None:
            if resource == "index.m3u8":
                reg.failure("root rejected HTTP " + str(status))
            self.brief(status)
            return
        failed_start = new
        stage = "master" if resource == "index.m3u8" else ("media playlist" if resource.endswith(".m3u8") else "segment")
        try:
            if new:
                # The only operation that starts a Plex transcode; section
                # was validated before the slot was allocated or switched.
                source = hls_start_path(rating, quality, index, s.session)
                raw = plex_read(config, source, HLS_MAX_MANIFEST, HLS_MIME, s.session,
                                {"X-Plex-Client-Profile-Name": "Generic", "X-Plex-Client-Profile-Extra": hls_profile(quality),
                                 "X-Plex-Platform": "Chrome", "X-Plex-Device": "Hausmusik"})
                body, resources = hls_rewrite(raw, s, source)
                reg.publish(s, body, resources, master=True)
                failed_start = False
                print("Hausmusik Plex HLS: manifest ready, target=" + str(quality) + "p", flush=True)
                self.hls_reply(HLS_MIME[0], body)
            elif resource == "index.m3u8":
                self.hls_reply(HLS_MIME[0], s.master)
            else:
                source = s.resources[resource]
                if resource.endswith(".m3u8"):
                    raw = plex_read(config, source, HLS_MAX_MANIFEST, HLS_MIME, s.session)
                    body, resources = hls_rewrite(raw, s, source)
                    reg.publish(s, body, resources)
                    self.hls_reply(HLS_MIME[0], body)
                else:
                    raw = plex_read(config, source, HLS_MAX_SEGMENT, ("video/mp2t", "video/mpeg", "application/octet-stream"), s.session)
                    # Standard MPEG-TS packet synchronization; never pass
                    # Plex error text disguised as a media segment.
                    if len(raw) < 188 or len(raw) % 188 or raw[0] != 0x47 or any(raw[i] != 0x47 for i in range(0, min(len(raw), 188 * 4), 188)):
                        raise ValueError("not TS")
                    self.hls_reply("video/mp2t", raw)
        except (BrokenPipeError, ConnectionResetError):
            pass
        except (OSError, http.client.HTTPException, ValueError, TypeError, KeyError, AttributeError):
            reg.failure(stage + " failed HTTP 502")
            try:
                self.brief(502)
            except OSError:
                pass
        finally:
            reg.release(s, failed_start)


class BridgeServer(ThreadingHTTPServer):
    daemon_threads = True
    request_queue_size = 16

    def __init__(self, addr, config):
        self.config = config
        self.hls = HlsRegistry(config)
        self.slots = threading.BoundedSemaphore(8)
        super().__init__(addr, BridgeHandler)

    def service_actions(self):
        self.hls.reap()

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
