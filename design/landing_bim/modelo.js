import * as T from 'three';
// Centro de datos NEXO: 60 x 36 m. x = largo, z = fondo (36 = fachada sur), y = altura.
export const C={conc:'#cdd2d3',conc2:'#b4bbbe',acero:'#e2531b',deck:'#dfe4e6',panel:'#f3f5f5',tab:'#ffffff',piso:'#e6ebee',rack:'#1b2735',frio:'#7cc7ea',ducto:'#3d8fcb',agua:'#27a06b',charola:'#efb41c',fuego:'#d3352a',equipo:'#eef1f2',vent:'#3b4854',gen:'#5d7183',cristal:'#8fc3dd',alum:'#54626f',suelo:'#ffffff',calle:'#e4e8ea',tierra:'#d8cdbd',arbol:'#8fb59a',tronco:'#8d7a68',gente:'#22303d',solar:'#1f3c66',poche:'#1a2430',cam:'#f7f8f8',choque:'#ff2a1f'};
export function modelo(){
 const E=[];                       // elementos: {capa,mat,t,b:[x0,x1,y0,y1,z0,z1]} | {.., cil:{c,r,h,eje}} | {.., barra:[a,b,w]}
 const caja=(capa,mat,t,x0,x1,y0,y1,z0,z1,o={})=>E.push({capa,mat,t,b:[x0,x1,y0,y1,z0,z1],...o});
 const cil=(capa,mat,t,x,y,z,r,h,eje='y',o={})=>E.push({capa,mat,t,cil:{c:[x,y,z],r,h,eje},...o});
 const barra=(capa,mat,t,a,b,w,o={})=>E.push({capa,mat,t,barra:[a,b,w],...o});
 const EX=[0,10,20,30,40,50,60],EZ=[0,9,18,27,36];
 // --- sitio
 caja('sitio','calle',0,-16,100,-.25,-.12,46,54);
 for(let x=-14;x<98;x+=7)caja('sitio','tab',0,x,x+3,-.12,-.1,49.9,50.1,{sinArista:1});
 caja('sitio','calle',.94,2,22,-.2,-.1,40,46);
 for(let i=0;i<7;i++)caja('sitio','tab',.95,2.6+i*2.8,2.72+i*2.8,-.1,-.08,40,45.4,{sinArista:1});
 caja('sitio','conc',.93,23,37,-.2,-.06,36.6,46);
 // --- cimentación
 EX.forEach((x,i)=>EZ.forEach((z,j)=>{const t=.03+.06*(i*5+j)/35;caja('cim','conc2',t,x-1.3,x+1.3,-1.9,-1.3,z-1.3,z+1.3);caja('cim','conc2',t+.01,x-.45,x+.45,-1.3,-.2,z-.45,z+.45)}));
 EX.forEach(x=>caja('cim','conc2',.1,x-.2,x+.2,-.9,-.3,0,36));EZ.forEach(z=>caja('cim','conc2',.11,0,60,-.9,-.3,z-.2,z+.2));
 for(let i=0;i<6;i++)for(let k=0;k<2;k++)caja('cim','conc',.12+.05*(i*2+k)/12,-.6+i*10.2,-.6+(i+1)*10.2,-.3,0,-.6+k*18.6,-.6+(k+1)*18.6);
 caja('cim','conc',.2,64,86,-.35,0,1,35);
 // --- estructura metálica
 const H=(capa,t,x,z,y0,y1)=>{caja(capa,'acero',t,x-.22,x+.22,y0,y1,z-.24,z-.17);caja(capa,'acero',t,x-.22,x+.22,y0,y1,z+.17,z+.24);caja(capa,'acero',t,x-.05,x+.05,y0,y1,z-.17,z+.17);caja(capa,'acero',t,x-.4,x+.4,0,.08,z-.4,z+.4)};
 EX.forEach((x,i)=>EZ.forEach((z,j)=>H('est',.2+.13*(i+j*.12)/6.6,x,z,0,8)));
 EZ.forEach((z,j)=>{for(let i=0;i<6;i++){const t=.24+.13*(i+j*.12)/6.6,x=i*10;caja('est','acero',t,x,x+10,7.8,8,z-.14,z+.14);caja('est','acero',t,x,x+10,6.5,6.68,z-.12,z+.12);
   for(let k=0;k<5;k++){barra('est','acero',t,[x+k*2,6.6,z],[x+k*2+1,7.85,z],.1);barra('est','acero',t,[x+k*2+1,7.85,z],[x+k*2+2,6.6,z],.1)}}});
 EX.forEach((x,i)=>{for(let k=0;k<4;k++){const t=.25+.13*i/6.6;caja('est','acero',t,x-.13,x+.13,7.55,8,k*9,k*9+9)}});
 for(let x=2.5;x<60;x+=2.5)if(x%10)for(let k=0;k<4;k++)caja('est','acero',.27+.13*x/60,x-.06,x+.06,8,8.22,k*9,k*9+9);
 [[0,0],[50,0]].forEach(([x,z])=>{barra('est','acero',.3,[x,.1,z],[x+10,6.5,z],.13);barra('est','acero',.3,[x+10,.1,z],[x,6.5,z],.13)});
 [[60,9],[60,18]].forEach(([x,z])=>{barra('est','acero',.33,[x,.1,z],[x,6.5,z+9],.13);barra('est','acero',.33,[x,.1,z+9],[x,6.5,z],.13)});
 // --- cubierta
 for(let i=0;i<12;i++)for(let k=0;k<4;k++)caja(k<2?'cub':'cub2','deck',.36+.06*(k*12+i)/48,i*5,i*5+5,8.22,8.42,k*9,k*9+9);
 // --- interior
 for(let i=0;i<8;i++)caja('int','piso',.74+.05*i/8,1+i*5.375,1+(i+1)*5.375,.62,.72,1,35);
 for(let x=1.6;x<44;x+=2.4)for(let z=1.6;z<35;z+=2.4)caja('int','alum',.72+.05*x/44,x-.05,x+.05,0,.62,z-.05,z+.05,{sinArista:1});
 const T0=.56;caja('int','tab',T0,43.9,44.1,0,6.3,.3,35.7);caja('int','tab',T0+.01,45.5,45.7,0,6.3,.3,35.7);[12,20,27].forEach((z,i)=>caja('int','tab',T0+.02+i*.01,45.7,59.7,0,6.3,z-.1,z+.1));
 // racks: 5 pods de 2 filas
 [3.2,11.4,20.4,29.2].forEach((z,p)=>{for(let f=0;f<2;f++)for(let r=0;r<38;r++){const x=4.5+r*.78+(r>=19?1.6:0),t=.82+.09*(p*38+r)/152;caja('rack','rack',t,x,x+.72,.72,2.95,z+f*2.35,z+f*2.35+1.1);}
   [[4.5,14.76],[20.92,14.76]].forEach(([x,l])=>caja('rack','frio',.84+.08*p/4,x,x+l,2.95,3.05,z+1.1,z+2.35,{alfa:.55}))});
 for(let i=0;i<8;i++){caja('hvac','equipo',.78,41.5,43.6,.72,3.1,2.2+i*4.1,4.8+i*4.1);caja('hvac','ducto',.78,41.47,41.5,1,2.6,2.5+i*4.1,4.5+i*4.1)}
 // salas técnicas
 for(let i=0;i<8;i++)caja('elec','gen',.76,47,48.1,0,2.4,1.4+i*1.25,2.5+i*1.25);[[52,2],[52,6.5]].forEach(([x,z])=>caja('elec','charola',.76,x,x+3.6,0,2.6,z,z+2.8));
 for(let i=0;i<6;i++)caja('elec','gen',.76,47+i*1.9,48.5+i*1.9,0,2.2,13.5,14.7);for(let i=0;i<6;i++)caja('elec','rack',.76,47+i*1.9,48.5+i*1.9,0,2.2,17.4,18.6);
 for(let i=0;i<9;i++)caja('elec','rack',.76,47+i*1.1,47.9+i*1.1,0,2.3,22.6,23.8);
 [[47,29],[47,32],[52,29],[52,32]].forEach(([x,z])=>[0,1.1,2.2].forEach(y=>caja('int','conc2',.88,x,x+4,y+.9,y+1,z,z+1.3)));
 // --- instalaciones aéreas
 [7,18.2,29.4].forEach((z,i)=>{for(let k=0;k<7;k++)caja('hvac','ducto',.58+.07*(i*7+k)/21,3+k*5.7,3+(k+1)*5.7-.06,5.1,6.1,z-.75,z+.75);
   for(let k=0;k<6;k++){caja('hvac','ducto',.66,6+k*6,6.7+k*6,5.35,5.85,z-3.1,z-.75);caja('hvac','ducto',.66,6+k*6,6.7+k*6,5.35,5.85,z+.75,z+3.1);[-3.1,3.1].forEach(d=>caja('hvac','ducto',.66,5.9+k*6,6.8+k*6,4.9,5.35,z+d-.45,z+d+.45))}});
 caja('hvac','ducto',.58,42.2,43.6,4.9,6.2,2,34);
 [12.6,24.2].forEach(z=>{for(let k=0;k<8;k++){caja('elec','charola',.67,2.5+k*5.1,2.5+(k+1)*5.1,4.35,4.42,z-.45,z+.45);[-.45,.43].forEach(d=>caja('elec','charola',.67,2.5+k*5.1,2.5+(k+1)*5.1,4.42,4.58,z+d,z+d+.03))}});
 caja('elec','charola',.67,45.8,46.6,4.35,4.5,2,34);
 [0,.55].forEach(d=>{cil('agua','agua',.64,33,4.1+d*0,34+d,.17,62,'x');});cil('agua','agua',.64,64,2,34,.17,4.3,'y');cil('agua','agua',.64,64,2,34.55,.17,4.3,'y');
 [0,.55].forEach(d=>cil('agua','agua',.64,64,.35,17.6+d*0+ (d?.0:0)+ (d?.28:-.28),.17,33.6,'z',{desf:d}));
 [3,12.6,24.2,33].forEach((z,i)=>{cil('fuego','fuego',.65,23,6.32,z+1.4,.07,40,'x');for(let x=5;x<43;x+=3.4)cil('fuego','fuego',.65,x,6.1,z+1.4,.05,.4,'y')});cil('fuego','fuego',.65,43.2,6.32,18,.11,33,'z');
 // --- envolvente
 const muro=(t,x0,x1,z0,z1)=>caja('env','panel',t,x0,x1,-.1,9.2,z0,z1);
 for(let i=0;i<12;i++)muro(.43+.05*i/12,i*5-(i?0:.5),i*5+5+(i>10?.5:0),-.5,-.28);
 for(let i=0;i<7;i++)muro(.46+.04*i/7,-.5,-.28,i*5.18-.28,i*5.18+4.9+(i>5?.3:0));
 for(let i=0;i<7;i++)muro(.5+.05*i/7,60.28,60.5,i*5.18-.28,i*5.18+4.9+(i>5?.3:0));
 for(let i=0;i<12;i++){if(i>=3&&i<9)continue;muro(.53+.04*i/12,i*5-(i?0:.5),i*5+5+(i>10?.5:0),36.28,36.5)}
 // muro cortina sur
 for(let i=0;i<20;i++)for(let k=0;k<4;k++){const x=15+i*1.5,puerta=i>=8&&i<12&&k===0;caja('cort','cristal',.6+.05*i/20,x+.05,x+1.45,k*2.2+.05,k*2.2+2.15,36.36,36.4,{alfa:.42,sinSombra:1})}
 for(let i=0;i<=20;i++)caja('cort','alum',.57+.05*i/20,15+i*1.5-.05,15+i*1.5+.05,0,8.85,36.3,36.52);
 for(let k=0;k<=4;k++)for(let i=0;i<4;i++)caja('cort','alum',.57+.05*i/4,15+i*7.5,15+(i+1)*7.5,k*2.2,k*2.2+.09,36.3,36.5);
 caja('cort','panel',.62,14.6,45.4,8.85,9.5,36.2,37);caja('cort','acero',.63,25.5,34.5,3.1,3.4,36.5,40.6);[26,34].forEach(x=>cil('cort','acero',.63,x,1.55,40.2,.11,3.1));
 caja('cort','acero',.63,14.6,14.95,0,9.5,36.2,37.4);caja('cort','acero',.63,45.05,45.4,0,9.5,36.2,37.4);
 // --- azotea
 for(let i=0;i<4;i++){const x=6+i*9;caja('azo','equipo',.7,x,x+5,8.8,10.6,5,8.4);[1.2,3.7].forEach(d=>cil('azo','vent',.7,x+d,10.66,6.7,.95,.1));caja('azo','ducto',.7,x+1.8,x+3.2,8.42,9.6,8.4,10.4)}
 for(let i=0;i<9;i++)for(let k=0;k<1;k++){const x=4+i*4.2,z=13.6+k*4.4;E.push({capa:'azo',mat:'solar',t:.9+.02*k,barra:[[x,8.75,z+1.1],[x+3.9,8.75,z+1.1],0],panel:[3.9,.08,2.4]})}
 // --- patio de equipos
 for(let i=0;i<3;i++){const z=3+i*6.2;caja('patio','conc',.6,65.3,74.7,0,.3,z-.4,z+4.4);caja('patio','equipo',.66+.02*i,65.8,74.2,.3,3,z,z+4);for(let f=0;f<4;f++)cil('patio','vent',.66+.02*i,67+f*2.05,3.06,z+2,.86,.12);for(let f=0;f<10;f++)caja('patio','gen',.66+.02*i,66.1+f*.8,66.6+f*.8,.6,2.7,z+4,z+4.05,{sinArista:1})}
 for(let i=0;i<2;i++){const z=3+i*6.2;caja('patio','conc',.62,77,85,0,.3,z-.3,z+4);caja('patio','gen',.7,77.4,84.6,.3,3.3,z,z+3.4);cil('patio','alum',.7,78.4,4.1,z+1.7,.22,1.7);for(let f=0;f<6;f++)caja('patio','alum',.7,79.6+f*.75,80+f*.75,.8,2.8,z+3.4,z+3.45,{sinArista:1})}
 cil('patio','equipo',.68,81,1.9,17.4,1.35,7,'x');caja('patio','conc2',.67,78.4,79,0,.9,16.4,18.4);caja('patio','conc2',.67,83,83.6,0,.9,16.4,18.4);
 [[66,24],[71.5,24]].forEach(([x,z])=>{caja('patio','gen',.72,x,x+3.4,.2,2.7,z,z+3);for(let f=0;f<5;f++)caja('patio','gen',.72,x+.3+f*.6,x+.5+f*.6,.5,2.3,z+3,z+3.5);[.8,1.7,2.6].forEach(d=>cil('patio','equipo',.72,x+d,3,z+1.5,.13,.7))});
 for(let i=0;i<22;i++)caja('patio','alum',.9,64+i,64.06+i,0,2.3,35,35.06,{sinArista:1});caja('patio','alum',.9,64,86,2.2,2.28,35,35.06);caja('patio','alum',.9,64,86,.15,.22,35,35.06);
 for(let i=0;i<34;i+=1)caja('patio','alum',.9,86,86.06,0,2.3,1+i,1.06+i,{sinArista:1});caja('patio','alum',.9,86,86.06,2.2,2.28,1,35);
 // --- paisaje, gente y vehículos
 const arbol=(x,z,s)=>{cil('pais','tronco',.95,x,s*.8,z,.12*s,1.6*s);[[0,2.4,0,1.35],[.7,2,.4,.95],[-.7,2.1,-.3,1],[.1,3.2,.2,.9]].forEach(([a,b,c,r])=>E.push({capa:'pais',mat:'arbol',t:.95,esf:[x+a*s,b*s,z+c*s,r*s]}))};
 [[-6,39,1.3],[-8,30,1.5],[-7,20,1.2],[-8.5,10,1.4],[41,42,1.15],[46.5,42.6,1.3],[52,41.8,1.1],[57.5,42.5,1.35],[68,41,1.2],[74,42,1.4],[81,41,1.15],[89,38,1.3],[90,28,1.2]].forEach(a=>arbol(...a));
 const gente=(t,x,z,y=0)=>{cil('gente','gente',t,x,y+.72,z,.2,1.1);E.push({capa:'gente',mat:t<.94?'acero':'gente',t,esf:[x,y+1.55,z,.2]})};
 [[27,43],[28.2,43.6],[33,41.8],[20,44],[47,45]].forEach(a=>gente(.96,...a));
 const auto=(x,z,m)=>{caja('gente',m,.96,x,x+1.9,.25,.95,z,z+4.2);caja('gente','vent',.96,x+.15,x+1.75,.95,1.55,z+.8,z+3.2);[[.1,.8],[1.8,.8],[.1,3.3],[1.8,3.3]].forEach(([a,b])=>cil('gente','rack',.96,x+a,.3,z+b,.33,.2,'x'))};
 auto(5.7,40.7,'equipo');auto(8.5,40.7,'gen');auto(14.1,40.7,'acero');auto(19.7,40.7,'equipo');
 caja('choque','choque',0,20.6,21.7,5.6,7.4,17.2,19.2);
 return E;
}
