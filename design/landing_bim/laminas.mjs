// Láminas de «Tus planos también dicen cómo va la obra» (landing), tomadas del Vplan del demo a 2 800 px.
// Uso: S=/ruta/temporal BASE=http://127.0.0.1:8011 node laminas.mjs   → deja <nombre>.png en $S; luego: python3 laminas.py $S
import {abrir} from './navegador.mjs';
const S=process.env.S,B=process.env.BASE||'http://127.0.0.1:8011';
// [nombre del archivo, texto del título de la lámina en el demo]
const LAMINAS=[['planta','PLANTA ARQUITECTÓNICA'],['corte','CORTE TRANSVERSAL'],['alzado','ALZADO SUR'],['equipos','PLANTA DE EQUIPOS'],['instalaciones','PLANTA DE INSTALACIONES'],
 ['detalles','DETALLES CONSTRUCTIVOS'],['materiales','MATERIALES Y ACABADOS'],['teatro-planta','PLANTA BAJA'],['teatro-corte','CORTE LONGITUDINAL'],['teatro-fachada','FACHADA NORTE']];
const n=await abrir(9730+Math.floor(Math.random()*200));await n.vista(1440,1000,2800/1100);await n.ir(B+'/demo',300);
const p=await n.js("new URLSearchParams(location.search).get('proyecto')");await n.ir(B+'/vplan?proyecto='+p,300);
const enlaces=sel=>n.js(`[...document.querySelectorAll('main a[href*="${sel}"]')].map(a=>[a.getAttribute('href'),a.textContent])`);
const todas=[];for(const q of new Set((await enlaces('/vplan/paquete')).map(e=>e[0]))){await n.ir(B+q,200);todas.push(...await enlaces('/vplan/ver'))}
for(const [nombre,titulo] of LAMINAS){
 const e=todas.find(e=>e[1].includes(titulo));if(!e){console.log('no está',titulo);continue}
 await n.ir(B+e[0],700);
 await n.js("(()=>{const s=document.createElement('style');s.textContent='.demo-banner,.es-demo::after,.dv-boton{display:none!important}*{animation:none!important;transition:none!important}';document.head.append(s)})()");
 for(let i=0;i<20&&await n.js("parseInt(document.getElementById('vp-zoom-val').textContent)")!==100;i++)await n.js("document.getElementById(parseInt(document.getElementById('vp-zoom-val').textContent)>100?'vp-zoom-menos':'vp-zoom-mas').click()");
 // La hoja se saca del lienzo para que nada la recorte ni se le encime
 const r=await n.js("(()=>{const h=document.getElementById('vp-hoja');document.body.append(h);h.style.cssText+=';position:absolute;left:0;top:0;margin:0;zoom:1;transform:none;z-index:2147483647;box-shadow:none;border-radius:0';scrollTo(0,0);const r=h.getBoundingClientRect();return{x:0,y:0,width:r.width,height:r.height}})()");
 await n.zz(250);await n.foto(`${S}/${nombre}.png`,r,true);console.log(nombre,r.width,r.height);
}
console.log('errores',n.errs);n.fin();
