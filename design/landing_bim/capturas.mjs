// Capturas de «Así se ve por dentro» (landing) tomadas del demo, que siempre se ve en tema claro.
// Uso: S=/ruta/temporal BASE=http://127.0.0.1:8011 node capturas.mjs [vista…]   → deja <vista>.png en $S; luego: python3 capturas.py $S
import {abrir} from './navegador.mjs';
const S=process.env.S,B=process.env.BASE||'http://127.0.0.1:8011';
const pedidas=process.argv.slice(2),toca=v=>!pedidas.length||pedidas.includes(v);let r;
const n=await abrir(9730+Math.floor(Math.random()*200));await n.vista(1440,900,2);await n.ir(B+'/demo',300);
const p=await n.js("new URLSearchParams(location.search).get('proyecto')");
// Sin barra ni marca de agua del demo, sin botón flotante y sin barras de desplazamiento
const limpiar=()=>n.js(`(()=>{const s=document.createElement('style');s.textContent='.demo-banner,.es-demo::after,.dv-boton{display:none!important}*{scrollbar-width:none!important;animation:none!important;transition:none!important}';document.head.append(s);window.dispatchEvent(new Event('resize'))})()`);
const enlace=(ruta,sel)=>n.ir(B+ruta,300).then(()=>n.js(`document.querySelector(${JSON.stringify(sel)}).getAttribute('href')`));
const caja=sel=>n.js(`(()=>{const r=document.querySelector(${JSON.stringify(sel)}).getBoundingClientRect();return{x:r.x+scrollX,y:r.y+scrollY,width:r.width,height:r.height}})()`);
const abre=async u=>{await n.ir(B+u,900);await limpiar();await n.zz(350)};

if(toca('programa')){
await abre('/programa?proyecto='+p);
await n.foto(S+'/programa.png');

// Lienzo en ventana alta: desde la partida 4 y con «hoy» a dos tercios
}
if(toca('lineatiempo')){
await n.vista(1494,2600,2);await abre('/lineatiempo?proyecto='+p);
await n.js(`(()=>{const c=document.getElementById('lt-scroll');c.style.maxHeight='none';c.style.height='900px';c.style.width='1440px'})()`);await n.zz(200);
await n.js(`(()=>{const c=document.getElementById('lt-scroll'),y=e=>e.getBoundingClientRect(),hoy=c.querySelector('.lt-hoy');
c.scrollTo({left:c.scrollLeft+y(hoy).x-y(c).x-1440*.65,behavior:'instant'});
const p4=[...c.querySelectorAll('*')].filter(e=>/^\\s*4\\.0 ·/.test(e.textContent)).pop();
c.scrollTo({top:c.scrollTop+y(p4).y-y(c).y-68,left:c.scrollLeft,behavior:'instant'})})()`);await n.zz(400);
r=await caja('#lt-scroll');await n.foto(S+'/lineatiempo.png',{x:r.x,y:r.y,width:1440,height:900},true);

// La cabecera con la primera mitad de la tabla no dice nada (todo terminado): se empieza en la partida 4
}
if(toca('lookahead')){
await n.vista(1494,3000,2);await abre('/lookahead?proyecto='+p);
await n.js(`(()=>{for(const tr of document.querySelectorAll('.la-tabla tbody tr')){if(/^\\s*4\\.0/.test(tr.textContent))break;tr.style.display='none'}})()`);await n.zz(250);
r=await caja('.la-tabla');await n.foto(S+'/lookahead.png',{x:r.x,y:r.y,width:1430,height:894},true);

}
if(toca('vplan')){
await n.vista(1440,900,2);
const paquete=await enlace('/vplan?proyecto='+p,'main a[href*="/vplan/paquete"]');
const lamina=await enlace(paquete,'main a[href*="/vplan/ver"]');
await abre(lamina);
await n.js("for(let i=0;i<20&&parseInt(document.getElementById('vp-zoom-val').textContent)>78;i++)document.getElementById('vp-zoom-menos').click();const b=document.getElementById('vp-zoom-fit').parentElement;scrollTo({top:b.getBoundingClientRect().top+scrollY-62,behavior:'instant'})");await n.zz(600);
await n.foto(S+'/vplan.png');

}
if(toca('msr')){
await n.vista(1440,2000,2);const msr=await enlace('/msr?proyecto='+p,'main a[href*="/msr/ver"]');await abre(msr);
r=await caja('#msr-tabla');await n.foto(S+'/msr.png',{x:r.x,y:r.y,width:1040,height:650},true);

}
if(toca('curvas')){
await n.vista(1440,2000,2);const cur=await enlace('/curvas?proyecto='+p,'main a[href*="/curvas/ver"][href$="id=51"], main tr:nth-child(3) a[href*="/curvas/ver"]');await abre(cur);await n.zz(400);
r=await caja('.curva-lienzo');await n.foto(S+'/curvas.png',{x:r.x,y:r.y,width:r.width,height:r.height});
}
console.log('errores',n.errs);n.fin();
