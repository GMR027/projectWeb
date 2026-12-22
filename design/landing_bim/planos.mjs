import {abrir} from './navegador.mjs';import fs from 'fs';
const O=new URL('../../database/demo_planos',import.meta.url).pathname;fs.mkdirSync(O,{recursive:true});
const p=await abrir(9341);await p.ir('http://127.0.0.1:8123/index.html');await new Promise(r=>setTimeout(r,1500));
const q=process.argv.slice(2);const todas=await p.js("import('./vplan.js').then(m=>{window.VT=m.T;return Object.keys(m.T).join()})");
const js=fs.existsSync(O+'/marcas.json')?JSON.parse(fs.readFileSync(O+'/marcas.json')):{};
for(const k of todas.split(',')){if(q.length&&!q.includes(k))continue;try{const r=JSON.parse(await p.js(`VT['${k}']().then(r=>JSON.stringify(r))`));fs.writeFileSync(`${O}/${k}.jpg`,Buffer.from(r.plano.split(',')[1],'base64'));if(r.marcas){fs.writeFileSync(`${O}/${k}-marcas.jpg`,Buffer.from(r.marcas.split(',')[1],'base64'));js[k]=r.json}console.log(k,'ok')}catch(e){console.log(k,String(e).slice(0,300))}}
fs.writeFileSync(O+'/marcas.json',JSON.stringify(js));console.log(p.errs);await p.fin();process.exit()
