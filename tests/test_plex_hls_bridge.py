"""Loopback-only fake Plex, synthetic TS packet and metadata."""
from test_plex_bridge import bridge, metadata
import test_plex_bridge
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
import http.client
import json
import threading
import time
import unittest
from urllib.parse import urlsplit, parse_qs

class FakeHls(BaseHTTPRequestHandler):
    def log_message(self,*a): pass
    def do_GET(self):
        path=urlsplit(self.path)
        self.server.requests.append(self.path)
        if self.headers.get("X-Plex-Token")!="fixture-token":
            self.send_error(403);return
        if path.path.startswith("/library/metadata/"):
            rating=path.path.rsplit("/",1)[1]
            row=metadata(section=6 if rating!="9" else 7,rating=rating,fmt="mp4",key="/library/parts/1/2/file.mp4")
            row["Metadata"][0]["Media"][0].update(width=1440,height=1440,bitrate=17249)
            body=json.dumps({"MediaContainer":row}).encode();mime="application/json"
        elif path.path.endswith("/start.m3u8"):
            sid=parse_qs(path.query)["session"][0]
            self.server.sid=sid
            self.server.starts+=1
            q=parse_qs(path.query)
            if q.get("directPlay")!=["0"] or q.get("videoResolution")!=["1280x720"]:
                self.send_error(400);return
            target=f"session/{sid}/base/index.m3u8"
            if self.server.bad: target="https://evil.invalid/secret"
            body=('#EXTM3U\n#EXT-X-STREAM-INF:BANDWIDTH=2000000,CODECS="avc1.64001f,mp4a.40.2",RESOLUTION=720x720,CLOSED-CAPTIONS=NONE\n'+target+'\n').encode()
            mime="application/vnd.apple.mpegurl"
        elif path.path.endswith("/base/index.m3u8"):
            body=b"#EXTM3U\n#EXT-X-VERSION:3\n#EXT-X-TARGETDURATION:6\n#EXTINF:6.0,\n0.ts\n#EXT-X-ENDLIST\n";mime="application/x-mpegurl"
        elif path.path.endswith("/base/0.ts"):
            body=b"\x47"+bytes(187);mime="video/mp2t"
        elif path.path.endswith("/stop"):
            self.server.stops.append(parse_qs(path.query)["session"][0])
            if self.server.fail_stop:
                self.send_error(500);return
            body=b"";mime="text/plain"
        else:
            self.send_error(404);return
        self.send_response(200);self.send_header("Content-Type",mime);self.send_header("Content-Length",str(len(body)));self.end_headers();self.wfile.write(body)

class HlsTests(unittest.TestCase):
    def setUp(self):
        self.plex=ThreadingHTTPServer(("127.0.0.1",0),FakeHls)
        self.plex.requests=[];self.plex.starts=0;self.plex.stops=[];self.plex.bad=False;self.plex.fail_stop=False
        self.cfg=bridge.Config("127.0.0.1",self.plex.server_port,False,"fixture-token","a"*64,5,6,True,720)
        self.server=bridge.BridgeServer(("127.0.0.1",0),self.cfg)
        for s in (self.plex,self.server):threading.Thread(target=s.serve_forever,daemon=True).start()
    def tearDown(self):
        for s in (self.server,self.plex):s.shutdown();s.server_close()
    http=test_plex_bridge.Tests.http
    def path(self,rating="18",quality=720,nonce="b"*32,expiry=None):
        e=expiry or int(time.time())+600
        sig=bridge.hls_signature(self.cfg.key,rating,quality,e,nonce)
        return f"/hausmusik/v2/plex/hls/{rating}/{quality}/{e}/{nonce}/{sig}/index.m3u8"
    def child(self,p,body):
        return p.rsplit("/",1)[0]+"/"+next(x for x in body.decode().splitlines() if not x.startswith("#"))
    def test_head_and_denials(self):
        p=self.path()
        for bad in (p+"?x=1",p.replace("/18/","/9/"),self.path(quality=1080),self.path(expiry=int(time.time())-1),p.replace("index.m3u8","a"*32+".ts")):
            self.assertEqual(self.http(bad)[0],403)
        self.assertEqual(self.plex.requests,[])
        self.assertEqual(self.http(p,"HEAD"),(200,b""))
        self.assertEqual(self.http(self.path(rating="9"))[0],404)
        self.assertEqual(self.plex.starts,0)
        self.assertIsNone(self.server.hls.current)
    def test_hls_and_slot(self):
        e=int(time.time())+600
        p=self.path(expiry=e)
        status,body=self.http(p)
        self.assertEqual(status,200)
        for secret in (b"fixture-token",b"/video/",self.plex.sid.encode()):
            self.assertNotIn(secret,body)
        self.assertEqual(self.http(p),(200,body))
        self.assertEqual(self.plex.starts,1)
        self.assertEqual(self.http(self.path(nonce="c"*32,expiry=e))[0],503)
        child=self.child(p,body)
        status,media=self.http(child)
        self.assertEqual(status,200)
        self.assertEqual(self.http(self.child(child,media)),(200,b"\x47"+bytes(187)))
        with self.server.hls.lock:
            self.server.hls.current.last-=bridge.HLS_IDLE+1
        self.server.hls.reap()
        for _ in range(100):
            if self.server.hls.current is None:break
            time.sleep(.02)
        self.assertEqual(self.plex.stops,[self.plex.sid])
        self.assertIsNone(self.server.hls.current)
    def test_switch_newer_video_without_waiting_for_idle(self):
        e=int(time.time())+600
        first=self.path(expiry=e)
        second=self.path(rating="19",nonce="c"*32,expiry=e+1)
        status,body=self.http(first)
        self.assertEqual(status,200)
        old_sid=self.plex.sid
        old_child=self.child(first,body)
        self.assertEqual(self.http(old_child)[0],200)
        self.assertEqual(self.http(second,"HEAD")[0],200)
        self.assertEqual(self.plex.stops,[])
        # A newer signed URL for a foreign section must not stop playing video.
        self.assertEqual(self.http(self.path(rating="9",nonce="d"*32,expiry=e+2))[0],404)
        self.assertEqual(self.plex.stops,[])
        status,body=self.http(second)
        self.assertEqual(status,200)
        self.assertEqual(self.plex.stops,[old_sid])
        self.assertEqual(self.plex.starts,2)
        self.assertNotEqual(self.plex.sid,old_sid)
        start_stop=[p for p in self.plex.requests if "/start.m3u8?" in p or "/stop?" in p]
        self.assertIn("/stop?",start_stop[1])
        self.assertIn(old_sid,start_stop[1])
        self.assertIn("/start.m3u8?",start_stop[2])
        self.assertEqual(self.http(first)[0],403)
        self.assertEqual(self.http(old_child)[0],403)
        self.assertEqual(self.http(second)[0],200)
        self.assertEqual(self.http(self.child(second,body))[0],200)
        self.assertEqual(self.plex.starts,2)
        with self.server.hls.lock:
            self.server.hls.current.last-=bridge.HLS_IDLE+1
        self.server.hls.reap()
        for _ in range(100):
            if self.server.hls.current is None:break
            time.sleep(.02)
        self.assertIsNone(self.server.hls.current)
        # Old links are still superseded even after the slot is idle.
        self.assertEqual(self.http(first)[0],403)
        self.assertEqual(self.plex.starts,2)
    def test_switch_failed_stop_never_starts_second(self):
        e=int(time.time())+600
        first=self.path(expiry=e)
        second=self.path(rating="19",nonce="c"*32,expiry=e+1)
        self.assertEqual(self.http(first)[0],200)
        old_sid=self.plex.sid
        self.plex.fail_stop=True
        self.assertEqual(self.http(second)[0],503)
        self.assertEqual(self.plex.starts,1)
        self.assertEqual(self.plex.stops,[old_sid])
        self.assertEqual(self.http(first)[0],503)
        self.plex.fail_stop=False
        self.assertEqual(self.http(second)[0],200)
        self.assertEqual(self.plex.starts,2)
        self.assertEqual(self.plex.stops,[old_sid,old_sid])
    def test_foreign_manifest(self):
        self.plex.bad=True
        self.assertEqual(self.http(self.path())[0],502)
        self.assertFalse(any("evil.invalid" in p for p in self.plex.requests))
    def test_guardrails(self):
        now=1000
        sig=bridge.hls_signature("a"*64,"18",720,now+10800,"b"*32)
        self.assertEqual(sig,"99600b642f833faefabb7b48e45dda1c791a4738195276321a4782327dd15531")
        s=bridge.HlsSession("18",720,1000,"a"*64,"fixture",0)
        for item in ("https://evil.invalid/0.ts","session/other/base/index.m3u8","session/fixture/base/a.ts?token=x","session/fixture/../other/a.ts","#EXT-X-KEY:METHOD=AES-128,URI=\"https://evil.invalid\""):
            with self.assertRaises(ValueError):
                bridge.hls_rewrite(("#EXTM3U\n"+item+"\n").encode(),s,bridge.HLS_PREFIX+"start.m3u8")
