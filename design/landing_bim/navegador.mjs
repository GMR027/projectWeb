import {spawn} from 'node:child_process';import {writeFileSync} from 'node:fs';import {homedir} from 'node:os';import {globSync} from 'node:fs';
export async function abrir(puerto=9377){
 const bin=globSync(homedir()+'/.cache/ms-playwright/chromium-1255/*/chrome')[0];
 const p=spawn(bin,['--headless=new','--no-first-run','--hide-scrollbars','--remote-debugging-port='+puerto,'--user-data-dir='+process.env.S+'/perfil'+puerto,...(process.env.GPU||'').split(',').filter(Boolean),'about:blank'],{stdio:'ignore'});
 let t;for(let i=0;i<60;i++){try{t=(await(await fetch(`http://127.0.0.1:${puerto}/json`)).json()).find(x=>x.type==='page');if(t)break}catch{}await new Promise(r=>setTimeout(r,200))}
 const ws=new WebSocket(t.webSocketDebuggerUrl);await new Promise(r=>ws.onopen=r);let n=0;const m=new Map(),errs=[];const ev=[];
 ws.onmessage=e=>{const d=JSON.parse(e.data);if(d.id){m.get(d.id)?.(d);m.delete(d.id)}else{if(d.method==='Runtime.exceptionThrown')errs.push(d.params.exceptionDetails.exception?.description||d.params.exceptionDetails.text);if(d.method==='Log.entryAdded'&&d.params.entry.level==='error')errs.push(d.params.entry.text+' '+(d.params.entry.url||''));ev.push(d.method)}};
 const c=(method,params={})=>new Promise(r=>{const id=++n;m.set(id,r);ws.send(JSON.stringify({id,method,params}))});
 for(const d of['Page','Runtime','Log','Network'])await c(d+'.enable');
 const js=async s=>{const r=await c('Runtime.evaluate',{expression:s,awaitPromise:true,returnByValue:true});if(r.result.exceptionDetails)throw new Error(r.result.exceptionDetails.exception?.description);return r.result.result.value};
 const zz=ms=>new Promise(r=>setTimeout(r,ms));
 return{c,js,errs,zz,vista:(w,h,s=1,mob=false)=>c('Emulation.setDeviceMetricsOverride',{width:w,height:h,deviceScaleFactor:s,mobile:mob}),
 ir:async(u,ms=1500)=>{ev.length=0;await c('Page.navigate',{url:u});for(let i=0;i<150&&!ev.includes('Page.loadEventFired');i++)await zz(100);await zz(ms)},
 foto:async(f,clip,full)=>{const o={format:'png'};if(clip)o.clip={scale:1,...clip};if(full)o.captureBeyondViewport=true;const r=await c('Page.captureScreenshot',o);writeFileSync(f,Buffer.from(r.result.data,'base64'))},
 fin:()=>{ws.close();p.kill()}}}
