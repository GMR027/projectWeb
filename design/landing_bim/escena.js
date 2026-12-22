import * as T from 'three';import {modelo,C} from './modelo.js';
let R;const q=new T.Quaternion(),V=(a)=>new T.Vector3(...a);
export function render(o){ // o: {w,h,cam:{tipo,pos,mira,alto|fov},T,capas,clip:{x0..z1},modo:'render'|'linea',fondo,pasadas,sol,fantasma,aristas,explota}
 const {w,h}=o;if(!R){R=new T.WebGLRenderer({antialias:true,preserveDrawingBuffer:true,alpha:true});document.body.appendChild(R.domElement);R.shadowMap.enabled=true;R.shadowMap.type=T.BasicShadowMap;R.shadowMap.autoUpdate=true;R.outputColorSpace=T.LinearSRGBColorSpace}
 R.setPixelRatio(1);R.setSize(w,h);
 const s=new T.Scene(),linea=o.modo==='linea',K=Object.assign({x0:-1e3,x1:1e3,y0:-1e3,y1:1e3,z0:-1e3,z1:1e3},o.clip||{}),dy=o.explota||{};
 const planos=[new T.Plane(V([1,0,0]),-K.x0),new T.Plane(V([-1,0,0]),K.x1),new T.Plane(V([0,1,0]),-K.y0),new T.Plane(V([0,-1,0]),K.y1),new T.Plane(V([0,0,1]),-K.z0),new T.Plane(V([0,0,-1]),K.z1)];R.localClippingEnabled=true;
 const grupos={},segs=[],fseg=[],m=new T.Matrix4(),cajaG=new T.BoxGeometry(1,1,1),cilG=new T.CylinderGeometry(1,1,1,28),esfG=new T.IcosahedronGeometry(1,3);
 const mats={};const mat=(k,a)=>mats[k+(a||'')]??=new T.MeshLambertMaterial({color:linea?'#ffffff':(o.colores?.[k]||C[k]),transparent:!!a&&!linea,opacity:linea?1:(a||1),depthWrite:!a||linea,polygonOffset:true,polygonOffsetFactor:1.5,polygonOffsetUnits:2});
 const add=(g,k,a,mx,ss,cl)=>{const id=g+k+(a||'')+(ss?'s':'')+(cl?'c':'');(grupos[id]??={g,k,a,ss,cl,l:[]}).l.push(mx.clone())};
 const ar=(dst,x0,x1,y0,y1,z0,z1)=>{const p=[[x0,y0,z0],[x1,y0,z0],[x1,y0,z1],[x0,y0,z1],[x0,y1,z0],[x1,y1,z0],[x1,y1,z1],[x0,y1,z1]];[[0,1],[1,2],[2,3],[3,0],[4,5],[5,6],[6,7],[7,4],[0,4],[1,5],[2,6],[3,7]].forEach(([a,b])=>dst.push(...p[a],...p[b]))};
 for(const e of modelo()){
  if(o.capas&&!o.capas.includes(e.capa))continue;if(o.quita&&o.quita(e))continue;const futuro=e.t>(o.T??1);if((e.capa==='cub2'&&!o.techo)||(e.capa==='choque'&&!o.choque))continue;if(futuro&&!(o.fantasma&&['est','env','cort','cub','patio'].includes(e.capa)))continue;const d=dy[e.capa]||0;
  if(e.b){let [x0,x1,y0,y1,z0,z1]=e.b;const cx=[Math.max(x0,K.x0),Math.min(x1,K.x1),Math.max(y0,K.y0),Math.min(y1,K.y1),Math.max(z0,K.z0),Math.min(z1,K.z1)];if(cx[0]>=cx[1]||cx[2]>=cx[3]||cx[4]>=cx[5])continue;const cortaZ=z1>K.z1&&K.z1<1e3,cortaY=y1>K.y1&&K.y1<1e3,cortaX=x1>K.x1&&K.x1<1e3;[x0,x1,y0,y1,z0,z1]=cx;y0+=d;y1+=d;
   if(futuro){if(!e.sinArista)ar(fseg,x0,x1,y0,y1,z0,z1);continue}
   m.compose(V([(x0+x1)/2,(y0+y1)/2,(z0+z1)/2]),new T.Quaternion(),V([x1-x0,y1-y0,z1-z0]));add('caja',e.mat,e.alfa,m,e.sinSombra);
   if(!e.sinArista)ar(segs,x0,x1,y0,y1,z0,z1);
   const pm=o.poche||'poche';if(!e.alfa&&!['sitio'].includes(e.capa)&&!e.sinArista&&!(o.sinPoche||[]).includes(e.capa)){const g=.012;
    if(cortaZ){m.compose(V([(x0+x1)/2,(y0+y1)/2,z1+g]),new T.Quaternion(),V([x1-x0,y1-y0,g]));add('caja','_p',0,m)}
    if(cortaX){m.compose(V([x1+g,(y0+y1)/2,(z0+z1)/2]),new T.Quaternion(),V([g,y1-y0,z1-z0]));add('caja','_p',0,m)}
    if(cortaY){m.compose(V([(x0+x1)/2,y1+g,(z0+z1)/2]),new T.Quaternion(),V([x1-x0,g,z1-z0]));add('caja','_p',0,m)}}
  }else{if(futuro)continue;
   if(e.cil){const {c,r,h:H,eje}=e.cil;q.setFromEuler(new T.Euler(eje==='z'?Math.PI/2:0,0,eje==='x'?Math.PI/2:0));m.compose(V([c[0],c[1]+d,c[2]]),q,V([r,H,r]));add('cil',e.mat,e.alfa,m,0,1)}
   else if(e.esf){const [x,y,z,r]=e.esf;m.compose(V([x,y+d,z]),new T.Quaternion(),V([r,r,r]));add('esf',e.mat,0,m,0,1)}
   else if(e.panel){const [a]=e.barra;q.setFromEuler(new T.Euler(.22,0,0));m.compose(V([a[0]+1.95,a[1]+.35+d,a[2]]),q,V(e.panel));add('caja',e.mat,0,m,0,1)}
   else{const [a,b,g]=e.barra,A=V(a),B=V(b);A.y+=d;B.y+=d;const D=B.clone().sub(A);q.setFromUnitVectors(V([1,0,0]),D.clone().normalize());m.compose(A.add(B).multiplyScalar(.5),q,V([D.length(),g,g]));add('caja',e.mat,0,m,0,1)}}
 }
 mats._p=new T.MeshBasicMaterial({color:o.poche||C.poche});
 for(const g of Object.values(grupos)){let M=g.k==='_p'?mats._p:mat(g.k,g.a);if(g.cl&&o.clip){M=M.clone();M.clippingPlanes=planos;M.clipShadows=true;M.side=T.DoubleSide}const I=new T.InstancedMesh({caja:cajaG,cil:cilG,esf:esfG}[g.g],M,g.l.length);g.l.forEach((x,i)=>I.setMatrixAt(i,x));I.castShadow=!g.ss&&!g.a&&g.k!=='_p';I.receiveShadow=g.k!=='_p';I.frustumCulled=false;s.add(I)}
 const L=(a,c,op,ord)=>{if(!a.length)return;const g=new T.BufferGeometry();g.setAttribute('position',new T.Float32BufferAttribute(a,3));const l=new T.LineSegments(g,new T.LineBasicMaterial({color:c,transparent:true,opacity:op}));l.frustumCulled=false;s.add(l);return l};
 L(segs,linea?'#1a2430':'#16222e',o.aristas??(linea?.95:.22));L(fseg,'#2f7fb8',o.fantasmaOp??.5);
 // suelo: receptor de sombra en blanco puro (se multiplica con el fondo)
 if(o.suelo!==false){const g=new T.Mesh(new T.PlaneGeometry(900,900),new T.MeshLambertMaterial({color:o.sueloColor||'#fff'}));g.rotation.x=-Math.PI/2;g.position.y=o.sueloY??-.3;g.receiveShadow=true;s.add(g)}
 if(o.blanco)s.background=new T.Color().setRGB(o.blanco,o.blanco,o.blanco,T.LinearSRGBColorSpace);
 // cámara
 const c=o.cam,asp=w/h;let cam;if(c.tipo==='orto'){const H=c.alto/2;cam=new T.OrthographicCamera(-H*asp,H*asp,H,-H,.1,900)}else cam=new T.PerspectiveCamera(c.fov,asp,.5,900);
 if(c.up)cam.up.set(...c.up);cam.position.set(...c.pos);cam.lookAt(...c.mira);cam.updateMatrixWorld();
 // iluminación acumulada: sol con penumbra + cielo muestreado
 const N=linea?16:(o.pasadas||220),sol=new T.DirectionalLight('#fff',1),cie=new T.DirectionalLight('#fff',1);const cen=V(o.centro||[38,2,20]),rad=o.radio||68;
 for(const l of [sol,cie]){l.castShadow=!linea;l.shadow.mapSize.set(4096,4096);const k=l.shadow.camera;k.left=-rad;k.right=rad;k.top=rad;k.bottom=-rad;k.near=1;k.far=420;l.shadow.bias=-.0006;l.shadow.normalBias=.05;l.target.position.copy(cen);s.add(l,l.target)}
 const dirS=V(o.sol||[-.55,.9,.62]).normalize(),base=new T.AmbientLight('#fff',linea?Math.PI:(o.amb??.32));s.add(base);const iS=o.iSol??1.55,iC=o.iCielo??1.75;
 const fl=new T.WebGLRenderTarget(w,h,{type:T.HalfFloatType,samples:4,colorSpace:T.LinearSRGBColorSpace}),ac=[0,1].map(()=>new T.WebGLRenderTarget(w,h,{type:T.FloatType,minFilter:T.NearestFilter,magFilter:T.NearestFilter}));
 const qs=new T.Scene(),qc=new T.OrthographicCamera(-1,1,1,-1,0,1),qm=new T.ShaderMaterial({uniforms:{a:{},b:{},k:{value:0}},vertexShader:'varying vec2 u;void main(){u=uv;gl_Position=vec4(position.xy,0.,1.);}',fragmentShader:'varying vec2 u;uniform sampler2D a,b;uniform float k;void main(){gl_FragColor=mix(texture2D(a,u),texture2D(b,u),k);}',depthTest:false});qs.add(new T.Mesh(new T.PlaneGeometry(2,2),qm));
 const hal=(i,b)=>{let f=1,r=0;while(i>0){f/=b;r+=f*(i%b);i=Math.floor(i/b)}return r};
 R.setClearColor(o.clear||'#fff',o.clear===null?0:1);
 for(let i=0;i<N;i++){cam.setViewOffset(w,h,hal(i+1,2)-.5,hal(i+1,3)-.5,w,h);
  if(!linea){const a=hal(i+1,5)*6.283,r=Math.sqrt(hal(i+1,7))*.035;const u=V([Math.cos(a)*r,0,Math.sin(a)*r]).add(dirS).normalize();sol.position.copy(cen).addScaledVector(u,200);sol.intensity=iS;
   const p=hal(i+1,2)*6.283,ct=Math.sqrt(1-hal(i+1,3)*.97),st=Math.sqrt(1-ct*ct);cie.position.copy(cen).add(V([Math.cos(p)*st,ct,Math.sin(p)*st]).multiplyScalar(200));cie.intensity=iC;}else{sol.intensity=cie.intensity=0}
  R.setRenderTarget(fl);R.clear();R.render(s,cam);qm.uniforms.a.value=ac[i%2].texture;qm.uniforms.b.value=fl.texture;qm.uniforms.k.value=1/(i+1);R.setRenderTarget(ac[(i+1)%2]);R.render(qs,qc)}
 cam.clearViewOffset();const buf=new Float32Array(w*h*4);R.readRenderTargetPixels(ac[N%2],0,0,w,h,buf);[fl,...ac].forEach(x=>x.dispose());
 // revelado
 const cv=document.createElement('canvas');cv.width=w;cv.height=h;const ct=cv.getContext('2d'),im=ct.createImageData(w,h);const px=(X,Y)=>buf[((h-1-Y)*w+X)*4];const bl=o.blanco||Math.max(px(6,6),px(w-7,6),px(6,h-7),px(w-7,h-7))/.985;window.BL=bl;
 for(let y=0;y<h;y++)for(let x=0;x<w;x++){const i=((h-1-y)*w+x)*4,j=(y*w+x)*4;for(let k=0;k<3;k++){let v=buf[i+k]/bl;if(v>.9)v=.9+.1*(1-Math.exp(-(v-.9)/.1));im.data[j+k]=255*(v<=.0031308?12.92*v:1.055*Math.pow(v,1/2.4)-.055)}im.data[j+3]=255}
 ct.putImageData(im,0,0);
 const pr=(x,y,z)=>{const v=V([x,y,z]).project(cam);return[(v.x+1)/2*w,(1-v.y)/2*h]};
 s.traverse(n=>{n.geometry?.dispose?.();n.dispose?.()});return{cv,ct,pr};
}
