// Run with node tests/test_iah_fullscreen.cjs, no network or Echo required.
const assert=require('node:assert/strict');
const vm=require('node:vm');
const fs=require('node:fs');
const path=require('node:path');
const html=fs.readFileSync(path.join(__dirname,'../IPSAlexaHaussteuerung/resources/html/IAHVisu.html'),'utf8');
const source=html.split('<script>')[1].split('</script>')[0];
const flush=()=>new Promise(resolve=>setImmediate(resolve));
function target(){
 const events={};
 return {events,addEventListener(name,fn){events[name]=fn}};
}
function tileDoc(){
 return {...target(),defaultView:target(),querySelectorAll:()=>[]};
}
async function run(mode){
 let calls=0,tick=null,small=true;
 const nodes={},navigator={userActivation:{isActive:false}};
 const doc={...target(),documentElement:{requestFullscreen:async()=>{
  calls++;
  if(calls===1&&mode!=='automatic')throw Error('activation required');
  doc.fullscreenElement=true;
 }},exitFullscreen:async()=>{doc.fullscreenElement=null;doc.onfullscreenchange()},
 getElementById(id){return nodes[id]??={...target(),classList:{toggle(_,v){small=v},contains(){return small}}}}};
 const context={window:target(),navigator,document:doc,
  setInterval(fn){tick=fn;return 1},clearInterval(){tick=null},
  location:{hash:'#'+'a'.repeat(48),pathname:'/hook/test'},history:{replaceState(){}},
  fetch:async()=>({ok:true,json:async()=>({id:39021,target:mode==='web'?'webfront':'tile'})})};
 await vm.runInNewContext(source,context);await flush();
 assert.equal(calls,1);
 const inner=tileDoc();
 nodes.view.contentDocument=inner;
 if(mode==='web'){
  nodes.view.events.load();
  inner.events.touchend({isTrusted:true});
 }else if(mode==='activation'){
  nodes.view.contentDocument=null;
  navigator.userActivation.isActive=true;
  tick();assert.equal(calls,1);
  doc.activeElement=nodes.view;tick();
 }else if(mode!=='automatic'){
  tick();
  let child=inner;
  if(mode==='nested'){
   child=tileDoc();
   inner.events.load({target:{tagName:'IFRAME',contentDocument:child}});
  }
  child.defaultView.events.pointerup({isTrusted:false});assert.equal(calls,1);
  child.defaultView.events.pointerup({isTrusted:true,pointerType:'touch'});
 }
 await flush();
 assert.equal(doc.fullscreenElement,true);
 assert.equal(tick,null);
 assert.equal(small,true);
 await nodes.full.onclick();
 if(inner.defaultView.events.click)inner.defaultView.events.click({isTrusted:true});
 await flush();assert.equal(doc.fullscreenElement,null);
 console.log('PASS',mode);
}
(async()=>{for(const m of ['automatic','web','early','nested','activation'])await run(m)})().catch(e=>{console.error(e);process.exitCode=1});
