"""Fake metadata and dummy bytes only; no external media or credentials."""
import importlib.util
import sys
import time
import unittest
import threading
import http.client
import json
from pathlib import Path
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer

spec = importlib.util.spec_from_file_location("plexbridge", Path(__file__).resolve().parents[1] / "integrations/hausmusik/plex-bridge.py")
bridge = importlib.util.module_from_spec(spec)
sys.modules[spec.name] = bridge
spec.loader.exec_module(bridge)

def metadata(section=5, rating="8", fmt="mp3", key="/library/parts/1/2/file.mp3"):
    return {"Metadata":[{"ratingKey":rating,"type":"track" if fmt!="mp4" else "movie","librarySectionID":section,
        "Media":[{"container":fmt,"audioCodec":"mp3" if fmt=="mp3" else "aac","videoCodec":"h264","width":1280,"height":720,
        "Part":[{"key":key}]}]}]}

class FakePlex(BaseHTTPRequestHandler):
    def log_message(self,*a): pass
    def do_GET(self): self.respond()
    def do_HEAD(self): self.respond()
    def respond(self):
        self.server.requests.append((self.command,self.path,self.headers.get("X-Plex-Token")))
        if self.headers.get("X-Plex-Token")!="fixture-token":
            self.send_error(403);return
        if self.path.startswith("/library/metadata/"):
            rating=self.path.rsplit("/",1)[1]
            row=metadata(section=5 if rating!="9" else 7,rating=rating)
            if rating=="10": row=metadata(rating=rating,key="https://evil.invalid/")
            body=json.dumps({"MediaContainer":row}).encode();mime="application/json";status=200
        elif self.path=="/library/parts/1/2/file.mp3":
            body=b"fixture";mime="audio/mpeg";status=206 if self.headers.get("Range") else 200
        else:self.send_error(404);return
        self.send_response(status);self.send_header("Content-Type",mime);self.send_header("Content-Length",str(len(body)))
        if status==206:self.send_header("Content-Range","bytes 0-6/7")
        self.end_headers()
        if self.command!="HEAD":self.wfile.write(body)

class Tests(unittest.TestCase):
    def setUp(self):
        self.plex=ThreadingHTTPServer(("127.0.0.1",0),FakePlex);self.plex.requests=[]
        self.cfg=bridge.Config("127.0.0.1",self.plex.server_port,False,"fixture-token","a"*64,5,6)
        self.server=bridge.BridgeServer(("127.0.0.1",0),self.cfg)
        for s in (self.plex,self.server):threading.Thread(target=s.serve_forever,daemon=True).start()
    def tearDown(self):
        for s in (self.server,self.plex):s.shutdown();s.server_close()
    def path(self,rating="8",kind="audio",fmt="mp3",expires=None):
        e=expires or int(time.time())+600
        sig=bridge.signature(self.cfg.key,kind,rating,fmt,e)
        return f"/hausmusik/v2/plex/{kind}/{rating}/{e}/{sig}.{fmt}"
    def http(self,path,method="GET",headers=None):
        c=http.client.HTTPConnection("127.0.0.1",self.server.server_port,timeout=3)
        try:
            c.request(method,path,headers=headers or {});r=c.getresponse();return r.status,r.read()
        finally:c.close()
    def test_signed_get_and_head(self):
        self.assertEqual(self.http(self.path()),(200,b"fixture"))
        self.assertEqual(self.http(self.path(),"HEAD"),(200,b""))
        self.assertEqual(self.plex.requests[-1],("HEAD","/library/parts/1/2/file.mp3","fixture-token"))
        self.assertEqual(self.http(self.path(),headers={"Range":"bytes=0-6"})[0],206)
    def test_denial_no_upstream(self):
        for path in (self.path(expires=int(time.time())-1),self.path().replace(".mp3",".m4a"),self.path().replace("/8/","/9/"),self.path()+"?token=x",self.path(kind="video",fmt="mp3")):
            self.assertEqual(self.http(path)[0],403)
        self.assertEqual(self.http(self.path(),headers={"Range":"bytes=0-1,2-3"})[0],416)
        self.assertEqual(self.http(self.path(),"POST")[0],405)
        self.assertEqual(self.plex.requests,[])
    def test_section_and_part_scope(self):
        for ident in ("9","10"):
            self.assertEqual(self.http(self.path(ident))[0],404)
        self.assertTrue(all("/metadata/" in r[1] for r in self.plex.requests))
        for key in ("/library/parts/1/2/%2e%2e","/library/parts/1/2/%2fetc","/library/parts/1/2/x%3f","//other/path"):
            self.assertIsNone(bridge.media_part(metadata(key=key),self.cfg,"audio","8","mp3"))
    def test_video_gate_and_format(self):
        m=metadata(section=6,fmt="mp4",key="/library/parts/1/2/test.mp4")
        self.assertEqual(bridge.media_part(m,self.cfg,"video","8","mp4"),"/library/parts/1/2/test.mp4")
        m["Metadata"][0]["Media"][0]["height"]=1080
        self.assertIsNone(bridge.media_part(m,self.cfg,"video","8","mp4"))
        disabled=bridge.Config("127.0.0.1",1,False,"fixture-token","a"*64,5,0)
        self.assertIsNone(bridge.validate_path(self.path(kind="video",fmt="mp4"),disabled))
    def test_env_reject_public_and_bad_token(self):
        env={"HAUSMUSIK_PLEX_URL":"http://192.168.1.10:32400","HAUSMUSIK_PLEX_TOKEN":"fixture-token","HAUSMUSIK_PLEX_SIGNING_SECRET":"a"*64,"HAUSMUSIK_PLEX_MUSIC_SECTION":"5"}
        self.assertEqual(bridge.Config.from_env(env).music_section,5)
        for patch in ({"HAUSMUSIK_PLEX_URL":"https://8.8.8.8"},{"HAUSMUSIK_PLEX_TOKEN":"a\rb"},{"HAUSMUSIK_PLEX_VIDEO_SECTION":"5"}):
            with self.assertRaises(ValueError):bridge.Config.from_env(env|patch)
if __name__=="__main__":unittest.main()
