// Lightweight SDK / DOM simulation for the actual tile JavaScript (no browser dependency).
const fs=require('fs'),vm=require('vm'),assert=require('assert');
const html=fs.readFileSync(__dirname+'/../IPSHausmusik/music.html','utf8');
const script=html.match(/<script>([\s\S]*)<\/script>/)[1];
const ids={};const tabs=[],commands=[],plays=[];
class E {
 constructor(name='div'){this.name=name;this.children=[];this.dataset={};this.style={};this.handlers={};this.value='';this.disabled=false;this.hidden=false;this.textContent='';this.classList={toggle(){}};}
 append(...nodes){this.children.push(...nodes);for(const n of nodes)if(n.className==='play')plays.push(n);}
 replaceChildren(...nodes){this.children=[];this.append(...nodes);}
 add(n){this.append(n);}
 setAttribute(){}
 addEventListener(name,fn){this.handlers[name]=fn;}
 querySelector(){return this.submit||(this.submit=new E('button'));}
 click(){this.handlers.click?.({preventDefault(){}});}
}
for(const m of html.matchAll(/\bid="([^"]+)"/g))ids[m[1]]=new E();
for(const m of html.matchAll(/\bdata-tab="([^"]+)"/g)){const e=new E('button');e.dataset.tab=m[1];tabs.push(e);}
for(const m of html.matchAll(/<button[^>]*data-command="([^"]+)"[^>]*>/g)){const id=m[0].match(/id="([^"]+)"/)?.[1];const e=id?ids[id]:new E('button');e.dataset.command=m[1];commands.push(e);}
const requests=[];let playing=false,dual=false;const favorites=new Set();const songs=[{id:'s',kind:'song',title:'Eigener Testtitel',artist:'Testkünstler',duration:200},{id:'s2',kind:'song',title:'Zweiter Titel'}];
const context={document:{getElementById:id=>ids[id],createElement:n=>new E(n),querySelectorAll:s=>s==='[data-tab]'?tabs:s==='[data-command]'?commands:plays,hidden:false},
 window:{},Option:function(text,value){this.textContent=text;this.value=value;},setInterval(){},requestAction(ident,raw){assert.equal(ident,'Music');requests.push(JSON.parse(raw));},
 console,Math,Date};
vm.runInNewContext(script,context);
function next(){const m=requests.shift();assert(m,'expected UI request');let data;
 if(m.op==='snapshot') data={ok:true,...(dual?{sources:['navidrome','plex'],source:'navidrome'}:{}),devices:[{id:11,name:'Wohnzimmer'},{id:12,name:'Küche'}],defaultEcho:12,preferredEcho:11,deviceStatus:[{id:11,name:'Wohnzimmer',available:true,status:'playing',displayStatus:'playing',title:'Eigener Testtitel'},{id:12,name:'Küche',available:true,status:'unmapped'},{id:0,name:'Alexa ohne Echo-Zuordnung 1',available:null,status:'playing',displayStatus:'playing',title:'Anderer Titel'}],enabled:true,libraryEnabled:true,volume:35,waiting:false,state:playing?{status:'playing',track:{id:'s',title:'Eigener Testtitel',artist:'Testkünstler',duration:200},queue:songs,favoriteIds:[...favorites],total:2,position:0}:{status:'idle',queue:[]}};
 else if(m.op==='browse'&&m.kind==='plex_artist')data={ok:true,rows:[{id:'px-9',kind:'artist',provider:'plex',title:'Plex Testkünstler'}],favoriteIds:[],more:false};
 else if(m.op==='browse'&&m.kind==='plex_artistAlbums')data={ok:true,rows:[{id:'px-10',kind:'album',provider:'plex',title:'Plex Testalbum'}],favoriteIds:[],more:false};
 else if(m.op==='browse'&&m.kind==='navidrome_artist')data={ok:true,rows:[{id:'a',kind:'artist',title:'Testkünstler'}],favoriteIds:[],more:false};
 else if(m.op==='browse')data={ok:true,rows:m.kind==='artist'?[{id:'a',kind:'artist',title:'Testkünstler'}]:m.kind==='playlist'?[{id:'list',kind:'playlist',title:'Testliste'}]:m.kind==='playlistSongs'||m.kind==='song'?songs:m.kind==='favorites'?songs.filter(s=>favorites.has(s.id)):m.kind==='recent'?songs:[{id:'alb',kind:'album',title:'Testalbum'}],favoriteIds:[...favorites],more:false};
 else if(m.op==='command'){if(m.command==='favorite_on')favorites.add(m.id);if(m.command==='favorite_off')favorites.delete(m.id);playing=true;data={ok:true,message:'Echo-Befehl angenommen.'};}
 else data={ok:true};
 context.window.handleMessage(JSON.stringify({seq:m.seq,client:m.client,op:m.op,data}));return m;
}
function drain(){let i=0;while(requests.length){if(++i>30)throw Error('message cycle');next();}}
drain();
assert.equal(ids.echo.value,'11');
assert.equal(ids.allEchoes.children.length,3);
assert.equal(ids.allEchoes.children[2].children[0].children[1].textContent,'Anderer Titel');
assert.equal(ids.allEchoes.children[2].children.length,1);
assert.equal(ids.rows.children[0].children[1].children[0].textContent,'Testkünstler');
ids.rows.children[0].children[2].click();drain();
assert.equal(ids.heading.textContent,'Testkünstler');assert.equal(ids.playAll.hidden,false);
ids.playAll.click();let sent=next();assert.equal(sent.op,'command');assert.equal(sent.echo,11);assert.equal(sent.kind,'artist');assert.equal(sent.id,'a');drain();
assert.equal(ids.state.textContent,'Wiedergabe bestätigt');assert.equal(ids.title.textContent,'Eigener Testtitel');
ids.pause.click();sent=next();assert.equal(sent.command,'pause');drain();
assert.equal(ids.volume.value,35);
tabs.find(t=>t.dataset.tab==='playlist').click();drain();
ids.rows.children[0].children[2].click();drain();
ids.rows.children[1].children.find(x=>x.className==='play').click();sent=next();assert.equal(sent.command,'playFrom');assert.equal(sent.kind,'playlist:list:1');assert.equal(sent.id,'s2');drain();
ids.rows.children[1].children.find(x=>x.className==='append').click();sent=next();assert.equal(sent.command,'append');assert.equal(sent.id,'s2');drain();
ids.rows.children[1].children.find(x=>x.className==='fav').click();sent=next();assert.equal(sent.command,'favorite_on');assert.equal(sent.id,'s2');drain();
tabs.find(t=>t.dataset.tab==='favorites').click();drain();
assert.equal(ids.rows.children[0].children[1].children[0].textContent,'Zweiter Titel');
ids.queue.children[1].children.find(x=>x.className==='jump').click();sent=next();assert.equal(sent.command,'jump');assert.equal(sent.kind,'1');assert.equal(sent.id,'s2');drain();
ids.homeEcho.click();sent=next();assert.equal(sent.command,'home');assert.equal(sent.echo,11);drain();
dual=true;ids.homeEcho.click();drain();
assert.equal(ids.sourceTabs.hidden,false);
ids.plexSource.click();sent=next();assert.equal(sent.kind,'plex_artist');drain();
assert.equal(ids.rows.children[0].children[1].children[0].textContent,'Plex Testkünstler');
ids.rows.children[0].children[2].click();sent=next();assert.equal(sent.kind,'plex_artistAlbums');assert.equal(sent.id,'px-9');drain();
ids.playAll.click();sent=next();assert.equal(sent.kind,'plex_artist');assert.equal(sent.id,'px-9');drain();
ids.navSource.click();sent=next();assert.equal(sent.kind,'navidrome_artist');drain();
ids.mapEcho.click();sent=next();assert.equal(sent.command,'map');assert.equal(sent.echo,11);drain();
console.log('OK: parallel sources, tile JavaScript navigation, artist, playlist context, append, favorites, queue jump, Home, pause and volume');
