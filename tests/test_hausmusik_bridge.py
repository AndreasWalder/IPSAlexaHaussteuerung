"""Loopback HTTP integration tests with synthetic bytes, not real music."""
import hashlib
import http.client
import importlib.util
import pathlib
import sys
import threading
import time
import unittest
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
from urllib.parse import parse_qs, urlsplit

path = pathlib.Path(__file__).resolve().parents[1] / "integrations/hausmusik/hausmusik-bridge.py"
spec = importlib.util.spec_from_file_location("hausmusik_bridge", path)
bridge = importlib.util.module_from_spec(spec)
sys.modules[spec.name] = bridge
spec.loader.exec_module(bridge)

KEY = "a" * 64
PAYLOAD = b"synthetic stub bytes -- not music"


class Upstream(BaseHTTPRequestHandler):
    def log_message(self, *_):
        pass

    def do_GET(self):
        p = urlsplit(self.path)
        q = parse_qs(p.query)
        self.server.calls.append((p.path, q, self.headers.get("Range")))
        track = q.get("id", [""])[0]
        if track == "redirect":
            self.send_response(302)
            self.send_header("Location", "https://example.org/")
            self.end_headers()
            return
        if track == "xml":
            self.send_response(200)
            self.send_header("Content-Type", "application/xml")
            self.end_headers()
            self.wfile.write(b"<error>private</error>")
            return
        ranged = self.headers.get("Range") == "bytes=0-4"
        body = PAYLOAD[:5] if ranged else PAYLOAD
        self.send_response(206 if ranged else 200)
        self.send_header("Content-Type", "audio/mpeg")
        self.send_header("Content-Length", str(len(body)))
        self.send_header("Accept-Ranges", "bytes")
        if ranged:
            self.send_header("Content-Range", f"bytes 0-4/{len(PAYLOAD)}")
        self.end_headers()
        self.wfile.write(body)


class Tests(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.upstream = ThreadingHTTPServer(("127.0.0.1", 0), Upstream)
        cls.upstream.calls = []
        cls.cfg = bridge.Config("127.0.0.1", cls.upstream.server_port, False, "fakeuser", "fakepassword", KEY)
        cls.server = bridge.BridgeServer(("127.0.0.1", 0), cls.cfg)
        for obj in (cls.upstream, cls.server):
            threading.Thread(target=obj.serve_forever, daemon=True).start()

    @classmethod
    def tearDownClass(cls):
        cls.server.shutdown()
        cls.upstream.shutdown()
        cls.server.server_close()
        cls.upstream.server_close()

    def signed(self, track="track_a", expiry=None, key=KEY):
        if expiry is None:
            expiry = int(time.time()) + 600
        return f"/hausmusik/v1/audio/{track}/{expiry}/{bridge.signature(key, track, expiry)}.mp3"

    def request(self, method, path, headers=None):
        c = http.client.HTTPConnection("127.0.0.1", self.server.server_port, timeout=5)
        try:
            c.request(method, path, headers=headers or {})
            r = c.getresponse()
            return r.status, dict(r.getheaders()), r.read()
        finally:
            c.close()

    def test_signature(self):
        self.assertEqual(bridge.signature(KEY, "track_a", 2800),
                         "ce9f46d6163d1f0cdfbccb22c588f63e0bfb37012fe02c361db7bdc5d55bac32")
        self.assertEqual(bridge.validate_path(self.signed(expiry=2800), KEY, 1000), "track_a")

    def test_get(self):
        code, h, body = self.request("GET", self.signed())
        self.assertEqual((code, body), (200, PAYLOAD))
        self.assertEqual(h["Content-Type"], "audio/mpeg")
        self.assertEqual(h["Cache-Control"], "private, no-store")
        p, q, _ = self.upstream.calls[-1]
        self.assertEqual(p, "/rest/stream.view")
        self.assertEqual(q["id"], ["track_a"])
        self.assertEqual(q["format"], ["mp3"])
        self.assertEqual(q["maxBitRate"], ["192"])
        self.assertEqual(q["u"], ["fakeuser"])
        self.assertEqual(q["t"], [hashlib.md5(("fakepassword" + q["s"][0]).encode()).hexdigest()])
        self.assertNotIn("p", q)

    def test_head(self):
        code, h, body = self.request("HEAD", self.signed())
        self.assertEqual((code, body), (200, b""))
        self.assertEqual(h["Content-Length"], str(len(PAYLOAD)))

    def test_range(self):
        code, h, body = self.request("GET", self.signed(), {"Range": "bytes=0-4"})
        self.assertEqual((code, body), (206, PAYLOAD[:5]))
        self.assertEqual(h["Content-Range"], f"bytes 0-4/{len(PAYLOAD)}")

    def test_reject(self):
        before = len(self.upstream.calls)
        for url in (
            "/hausmusik/v1/audio/track_a",
            self.signed(key="b" * 64),
            self.signed(expiry=int(time.time()) - 1),
            self.signed(expiry=int(time.time()) + 7200),
            self.signed() + "?x=y",
            self.signed().replace("track_a", "track_b"),
            self.signed("../evil"),
        ):
            self.assertEqual(self.request("GET", url)[0], 403)
        self.assertEqual(self.request("GET", "/rest/search3")[0], 404)
        self.assertEqual(self.request("GET", self.signed(), {"Range": "bytes=0-4,9-20"})[0], 416)
        self.assertEqual(self.request("POST", self.signed())[0], 405)
        self.assertEqual(len(self.upstream.calls), before)

    def test_upstream_rejection(self):
        for track in ("xml", "redirect"):
            status, h, data = self.request("GET", self.signed(track))
            self.assertEqual((status, data), (502, b""))
            self.assertNotIn("Location", h)

    def test_health(self):
        self.assertEqual(self.request("GET", "/healthz")[0], 200)

    def test_env(self):
        env = {"HAUSMUSIK_NAVIDROME_URL": "http://192.168.10.5:4533",
               "HAUSMUSIK_NAVIDROME_USER": "fakeuser", "HAUSMUSIK_NAVIDROME_PASSWORD": "fakepassword",
               "HAUSMUSIK_SIGNING_SECRET": KEY}
        self.assertEqual(bridge.Config.from_env(env).port, 4533)
        for url in ("http://example.org", "http://169.254.169.254", "http://user@192.168.1.5",
                    "http://192.168.1.5/rest", "http://192.168.1.5?x=y"):
            with self.assertRaises(ValueError):
                bridge.Config.from_env(dict(env, HAUSMUSIK_NAVIDROME_URL=url))


if __name__ == "__main__":
    unittest.main(verbosity=2)
