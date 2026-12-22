// Rotulado de los renders como lámina de proyecto
const TI='#13202c',AZ='#2c6fa3',GR='#5a6976';
export async function fuentes(){for(const f of ['inter'])try{const x=new FontFace('Inter',`url(${window.INTER})`,{weight:'100 900'});await x.load();document.fonts.add(x)}catch(e){console.log(e)}}
export const A=(ct,e=1)=>{const o={
 t(x,y,s,px=20,o={}){ct.save();ct.font=`${o.b||500} ${px*e}px Inter`;ct.fillStyle=o.c||TI;ct.textAlign=o.a||'left';ct.textBaseline=o.bl||'alphabetic';if(o.ls)ct.letterSpacing=o.ls*e+'px';ct.translate(x,y);if(o.r)ct.rotate(o.r);if(o.f){const w=ct.measureText(s).width,p=7*e;ct.fillStyle=o.f;ct.fillRect(o.a==='center'?-w/2-p:-p,-px*e*.86,w+2*p,px*e*1.26);ct.fillStyle=o.c||TI}ct.fillText(s,0,0);ct.restore()},
 l(p,c=TI,w=1.5,d){ct.save();ct.strokeStyle=c;ct.lineWidth=w*e;if(d)ct.setLineDash(d.map(v=>v*e));ct.beginPath();p.forEach((q,i)=>i?ct.lineTo(...q):ct.moveTo(...q));ct.stroke();ct.restore()},
 eje(x,y,s,r=21){ct.save();ct.beginPath();ct.arc(x,y,r*e,0,7);ct.fillStyle='#fff';ct.fill();ct.lineWidth=2*e;ct.strokeStyle=TI;ct.stroke();ct.restore();o.t(x,y+7.5*e,s,21,{b:700,a:'center'})},
 cota(x1,y1,x2,y2,s){o.l([[x1,y1],[x2,y2]],GR,1.2);for(const [x,y] of [[x1,y1],[x2,y2]])o.l([[x-7*e,y+7*e],[x+7*e,y-7*e]],TI,2);const v=Math.abs(x1-x2)<1;o.t((x1+x2)/2+(v?-9*e:0),(y1+y2)/2+(v?0:-9*e),s,17,{a:'center',c:GR,r:v?-Math.PI/2:0,b:600})},
 nivel(x,y,s,lado=1){ct.save();ct.fillStyle=TI;ct.beginPath();ct.moveTo(x,y);ct.lineTo(x-9*e,y-14*e);ct.lineTo(x+9*e,y-14*e);ct.fill();ct.restore();o.l([[x-30*e*lado,y],[x+118*e*lado,y]],TI,1.4);o.t(x+18*e*lado,y-7*e,s,17,{b:600,a:lado>0?'left':'right'})},
 llam(x,y,x2,y2,s){o.l([[x,y],[x2,y2]],TI,1.5);ct.save();ct.fillStyle=TI;ct.beginPath();ct.arc(x,y,5*e,0,7);ct.fill();ct.restore();o.t(x2,y2-8*e,s,18,{b:600,a:'center',f:'rgba(255,255,255,.92)'})},
 norte(x,y,r=34){ct.save();ct.translate(x,y);ct.strokeStyle=TI;ct.lineWidth=2*e;ct.beginPath();ct.arc(0,0,r*e,0,7);ct.stroke();ct.fillStyle=TI;ct.beginPath();ct.moveTo(0,-r*e*.95);ct.lineTo(r*e*.42,r*e*.6);ct.lineTo(0,r*e*.3);ct.fill();ct.beginPath();ct.moveTo(0,-r*e*.95);ct.lineTo(-r*e*.42,r*e*.6);ct.lineTo(0,r*e*.3);ct.stroke();ct.restore();o.t(x,y-r*e-10*e,'N',20,{b:800,a:'center'})},
 escala(x,y,pm){for(let i=0;i<4;i++){ct.save();ct.fillStyle=i%2?'#fff':TI;ct.strokeStyle=TI;ct.lineWidth=1.5*e;ct.fillRect(x+i*5*pm,y,5*pm,9*e);ct.strokeRect(x+i*5*pm,y,5*pm,9*e);ct.restore();o.t(x+i*5*pm,y-8*e,String(i*5),16,{a:'center'})}o.t(x+20*pm,y-8*e,'20 m',16,{a:'center'})}
};return o};
const EX=[0,10,20,30,40,50,60],EZ=[0,9,18,27,36];
export function planta(r,W,tipo){const {ct,pr}=r,a=A(ct);const P=(x,z)=>pr(x,0,z),pm=P(1,0)[0]-P(0,0)[0];
 EX.forEach((x,i)=>{const [X]=P(x,0);a.l([[X,P(0,-3.6)[1]],[X,P(0,37)[1]]],AZ,1,[16,6,3,6]);a.eje(X,P(0,-4.6)[1],String(i+1))});
 EZ.forEach((z,i)=>{const [,Y]=P(0,z);a.l([[P(-3.4,0)[0],Y],[P(61,0)[0],Y]],AZ,1,[16,6,3,6]);a.eje(P(-4.3,0)[0],Y,'ABCDE'[i])});
 for(let i=0;i<6;i++)a.cota(P(i*10,0)[0],P(0,-2.2)[1],P(i*10+10,0)[0],P(0,-2.2)[1],'10.00');for(let i=0;i<4;i++)a.cota(P(-2.2,0)[0],P(0,i*9)[1],P(-2.2,0)[0],P(0,i*9+9)[1],'9.00');
 const L=(x,z,s,d,o={})=>{a.t(...P(x,z),s,24,{b:800,a:'center',f:'rgba(255,255,255,.94)',...o});if(d)a.t(P(x,z)[0],P(x,z)[1]+27,d,17,{a:'center',c:GR,f:'rgba(255,255,255,.94)'})};
 if(tipo!=='inst'){L(22.3,17.6,'SALA BLANCA · NAVE A','1,530 m²  ·  N.P.T. +0.72');[['POD A',4.9],['POD B',13.1],['POD C',22.1],['POD D',30.9]].forEach(([s,z])=>a.t(...P(2.6,z+.4),s,17,{b:700,a:'center',r:-Math.PI/2}));L(52.6,10.4,'SUBESTACIÓN');L(52.6,16.4,'SALA DE UPS');L(52.6,25.4,'MDF / TELECOM');L(52.6,34.6,'ALMACÉN');a.t(...P(44.95,18),'PASILLO TÉCNICO',16,{b:700,a:'center',r:-Math.PI/2});L(30,41,'ACCESO PRINCIPAL')}
 else{L(10,3.2,'INYECCIÓN PRINCIPAL 1.50 × 1.00');L(10.8,11.4,'CHAROLA 90 cm');L(12,35,'AGUA HELADA 8" · SUM. Y RET.');L(52.6,10.4,'SUBESTACIÓN');L(52.6,16.4,'SALA DE UPS');L(52.6,25.4,'MDF / TELECOM')}
 L(70,20.4,'CHILLERS 3 × 250 TR');L(81,13.6,'GENERADORES 2 × 2.5 MW');L(81,21.6,'DIÉSEL 20,000 L');L(71.6,30.6,'TRANSFORMADORES');
 a.norte(...P(88.6,-2.6));a.escala(P(64,0)[0],P(0,40.4)[1],pm);
 if(tipo==='planta'){for(const z of [-3.2,38.4]){}const Y1=P(0,25.2)[1];a.l([[P(-1.6,0)[0],Y1],[P(62,0)[0],Y1]],'#c5300a',2.4,[26,8,5,8]);[-1.6,62].forEach(x=>{const X=P(x,0)[0];ct.fillStyle='#c5300a';ct.beginPath();ct.moveTo(X-13,Y1);ct.lineTo(X+13,Y1);ct.lineTo(X,Y1-20);ct.fill();a.t(X+(x<0?-2:4),Y1+24,'A',22,{b:800,c:'#c5300a',a:'center'})})}
}
export function corte(r,W,H,z){const {ct,pr}=r,a=A(ct);const P=(x,y)=>pr(x,y,z);
 // terreno
 const y0=P(0,-.32)[1];ct.save();ct.globalCompositeOperation='multiply';ct.fillStyle='#dfd3c1';ct.fillRect(0,y0,W,P(0,-2.5)[1]-y0);ct.restore();a.l([[0,y0],[P(-.6,0)[0],y0]],TI,4);a.l([[P(60.6,0)[0],y0],[W,y0]],TI,4);
 ct.save();ct.beginPath();ct.rect(0,y0,W,P(0,-2.5)[1]-y0);ct.clip();for(let x=-300;x<W+300;x+=26)a.l([[x,y0+130],[x+130,y0]],'rgba(110,85,50,.22)',1.3);ct.restore();
 EX.forEach((x,i)=>{const X=P(x,0)[0];a.l([[X,P(0,11.6)[1]],[X,P(0,-2.5)[1]]],AZ,1,[16,6,3,6]);a.eje(X,P(0,12.3)[1],String(i+1))});
 for(let i=0;i<6;i++)a.cota(P(i*10,0)[0],P(0,-3.05)[1],P(i*10+10,0)[0],P(0,-3.05)[1],'10.00');
 const NX=P(62,0)[0];[[0,'±0.00'],[6.5,'+6.50'],[8.42,'+8.42']].forEach(([y,s])=>a.nivel(NX,P(0,y)[1],s));a.nivel(P(-2,0)[0],P(0,.72)[1],'+0.72',-1);a.nivel(P(-2,0)[0],P(0,9.2)[1],'+9.20',-1);a.nivel(P(-2,0)[0],P(0,-1.9)[1],'−1.90',-1);
}
export function fachada(r,W,H){const {ct,pr}=r,a=A(ct);const P=(x,y)=>pr(x,y,36.5);const y0=P(0,-.26)[1];ct.fillStyle='#fff';ct.fillRect(0,y0+2,W,H);a.l([[0,y0],[W,y0]],TI,5);ct.save();ct.fillStyle='#e6ddcf';ct.fillRect(0,y0+3,W,26);ct.restore();
 EX.forEach((x,i)=>{const X=P(x,0)[0];a.l([[X,P(0,12.6)[1]],[X,P(0,9.7)[1]]],AZ,1.2,[16,6,3,6]);a.eje(X,P(0,13.3)[1],String(i+1))});
 [[0,'±0.00'],[3.4,'+3.40'],[8.85,'+8.85'],[9.5,'+9.50']].forEach(([y,s],i)=>a.nivel(P(62.4,0)[0]+(i===3?130:0),P(0,y)[1],s));a.cota(P(15,0)[0],y0+66,P(45,0)[0],y0+66,'30.00 · MURO CORTINA');a.cota(P(0,0)[0],y0+66,P(15,0)[0],y0+66,'15.00');a.cota(P(45,0)[0],y0+66,P(60,0)[0],y0+66,'15.00');
}
export function sitio(r){const a=A(r.ct),P=(x,z)=>r.pr(x,0,z);const L=(x,z,s)=>a.t(...P(x,z),s,24,{b:800,a:'center',f:'rgba(255,255,255,.94)'});L(30,17,'NAVE A');L(75,29,'PATIO DE EQUIPOS');L(12,48.4,'ACCESO VEHICULAR');L(30,43.8,'ACCESO');a.norte(...P(94,-3));a.escala(P(68,0)[0],P(0,57.5)[1],P(1,0)[0]-P(0,0)[0])}

export function trio(fs){const W=2700,H=1000,c=document.createElement('canvas');c.width=W;c.height=H;const ct=c.getContext('2d'),a=A(ct);ct.fillStyle='#fff';ct.fillRect(0,0,W,H);
 fs.forEach(([r,n,t,s,ll],i)=>{const x=i*905,w=890;ct.drawImage(r.cv,0,0,1000,900,x,0,w,801);ct.strokeStyle='#13202c';ct.lineWidth=2;ct.strokeRect(x+1,1,w-2,800);ll.forEach(([u,v,m,k,q])=>a.llam(x+u*w,v*801,x+m*w,k*801,q));a.eje(x+40,866,String(n),30);a.t(x+90,860,t,28,{b:800});a.t(x+90,896,s,21,{c:'#5a6976'})});return{cv:c}}
