/*!
 * SAVFIN Support — variant 12 «Paper Plane Journey»
 * Source: the 30-variant demo (variant 12), animation logic / geometry / materials / timing UNCHANGED.
 * Only the wiring around it changed: helpers come from SavfinSupport's per-instance kit (K),
 * the menu comes from init({contacts|items}) and the label from init({label}).
 */
(function (S) {
'use strict';
S.registerVariant(12,{n:'Paper Plane Journey',m(c,KIT){
const {T3,G3,mk,$,pos,ic,esc,disposeOf,Sp,IT,cl,lerp,eo,eio,chips,placeChip,press}=KIT;
function planeGeo(){const THREE=T3(),g=new THREE.BufferGeometry(),N=[1,0,0],Tt=[-.72,0,0],Lw=[-.78,.12,.56],Rw=[-.78,.12,-.56],K=[-.72,-.3,0];g.setAttribute('position',new THREE.Float32BufferAttribute([N,Tt,Lw,N,Rw,Tt,N,K,Tt,N,Tt,K].flat(),3));g.computeVertexNormals();return g}
const THREE=T3();
const mob=c.mob,GW=mob?c.W:620,GH=mob?640:640,g=G3(c,{x:c.W-GW,y:c.H-GH,w:GW,h:GH,fov:30});
const bw=mob?58:202,bh=mob?58:60;const b=mk('button','sfs-ppb');b.style.cssText=`width:${bw}px;height:${bh}px`;pos(b,c);b.type='button';b.setAttribute('aria-label',KIT.label);b.innerHTML=`<span class="sfs-ppi">${ic('tg',mob?26:22,'#fff')}</span>${mob?'':'<span>'+esc(KIT.label)+'</span>'}`;c.L.append(b);const pi=$('.sfs-ppi',b);
const B=g.toW(c.W-c.r-(mob?bw/2:bw-34),c.H-c.b-bh/2,10);
const mkPlane=(col,sz)=>{const m=new THREE.Mesh(planeGeo(),new THREE.MeshStandardMaterial({color:col,roughness:.55,side:THREE.DoubleSide,flatShading:true}));m.scale.setScalar(sz);g.scene.add(m);return m};
const mkTrail=(col)=>{const N=46,geo=new THREE.BufferGeometry(),pos2=new Float32Array(N*2*3),cols=new Float32Array(N*2*3),idx=[];const c0=new THREE.Color(col),c1=new THREE.Color('#E7F7EF');for(let i=0;i<N;i++){const cc=c1.clone().lerp(c0,i/(N-1));for(let k=0;k<2;k++){cols[(i*2+k)*3]=cc.r;cols[(i*2+k)*3+1]=cc.g;cols[(i*2+k)*3+2]=cc.b}if(i<N-1){const a=i*2;idx.push(a,a+1,a+2,a+1,a+3,a+2)}}
geo.setAttribute('position',new THREE.BufferAttribute(pos2,3));geo.setAttribute('color',new THREE.BufferAttribute(cols,3));geo.setIndex(idx);const m=new THREE.Mesh(geo,new THREE.MeshBasicMaterial({vertexColors:true,transparent:true,opacity:.75,side:THREE.DoubleSide,depthWrite:false}));g.scene.add(m);return{m,h:[],N}};
const upd=(tr,p,w)=>{tr.h.push(p.clone());if(tr.h.length>tr.N)tr.h.shift();const a=tr.m.geometry.attributes.position;const n=tr.h.length;for(let i=0;i<tr.N;i++){const j=Math.max(0,n-tr.N+i),q=tr.h[Math.min(n-1,Math.max(0,i-(tr.N-n)))]||p,q2=tr.h[Math.min(n-1,Math.max(0,i-(tr.N-n))+1)]||q;let dx=q2.x-q.x,dy=q2.y-q.y;const l=Math.hypot(dx,dy)||1;const ww=w*i/tr.N;a.setXYZ(i*2,q.x-dy/l*ww,q.y+dx/l*ww,q.z);a.setXYZ(i*2+1,q.x+dy/l*ww,q.y-dx/l*ww,q.z)}a.needsUpdate=true};
const sz=mob?17:22;const main=mkPlane('#ffffff',sz),mt=mkTrail('#13845D');
const K=mob?.62:1;const loop=new THREE.CatmullRomCurve3([[0,0,0],[-40,80,60],[-170,170,90],[-300,90,40],[-230,-10,110],[-90,20,60],[0,0,0]].map(p=>new THREE.Vector3(B.x+p[0]*K,B.y+p[1]*K,B.z+p[2])));
const fwd=new THREE.Vector3(1,0,0),q=new THREE.Quaternion(),qr=new THREE.Quaternion();
const orient=(m,crv,u,roll)=>{const tg=crv.getTangentAt(cl(u,0,1));q.setFromUnitVectors(fwd,tg);qr.setFromAxisAngle(tg,roll);m.quaternion.copy(qr).multiply(q)};
let open=false,ot=0;const set=o=>{open=o;ot=c.t;oc=c.t};let oc=0;
const planes=IT.map((it,i)=>{const p=mkPlane(it.c,sz*.9);p.visible=false;const tr=mkTrail(it.c);tr.m.visible=false;return{p,tr,it}});
const targets=IT.map((it,i)=>[c.W-c.r-(mob?bw/2:60)-(mob?18:30),c.H-c.b-bh-(mob?46:52)-i*(mob?52:58)]);
const curves=targets.map(([x,y],i)=>{const T=g.toW(x,y,0);return new THREE.CatmullRomCurve3([B.clone(),new THREE.Vector3(B.x-60-i*20,B.y+40+i*24,80),new THREE.Vector3(T.x-90-i*14,T.y-20,120),T.clone()])});
const ch=chips(c,set);const pr=new Sp(0,500,30);press(b,pr);b.addEventListener('click',()=>set(!open));
return{set,isOpen:()=>open,destroy:disposeOf(g),tick(t,dt){
const lt=(t-c.t0)%7.5;b.style.transform=`scale(${1-.06*pr.step(dt)})`;
let u=-1;if(!open&&lt>.6&&lt<5.6)u=(lt-.6)/5;main.visible=u>=0;mt.m.visible=u>=0;
if(u>=0){const e=eio(u);const p=loop.getPointAt(e);main.position.copy(p);orient(main,loop,e,Math.sin(e*Math.PI*4)*.7);main.scale.setScalar(sz*Math.min(1,u*14,(1-u)*14+.2));upd(mt,p,mob?2.2:3)}else{mt.h.length=0}
pi.style.opacity=u>=0?.25:1;pi.style.transform=`translateY(${u>=0?-4:Math.sin(t*3)*1.2}px) rotate(${u>=0?-20:0}deg)`;
planes.forEach((o,i)=>{const st=.1+i*.14;let v=open?cl((t-ot-st)/1.2):1-cl((t-ot-i*.06)/.9);if(!open&&t-ot>2)v=0;const vis=open?(v>0&&v<1):(v>0&&v<1&&t-ot<2);o.p.visible=vis;o.tr.m.visible=vis;
if(vis){const e=eio(v),cr=curves[i];const pp=cr.getPointAt(e);o.p.position.copy(pp);orient(o.p,cr,e,Math.sin(e*Math.PI*2)*.6);o.p.scale.setScalar(sz*.9*(open?Math.min(1,(1-v)*6+.15):1));upd(o.tr,pp,mob?2:2.6)}else o.tr.h.length=0;
const cv=open?eo(cl((t-ot-st-1.05)/.3)):0;placeChip(ch[i],targets[i][0]+30,targets[i][1],cv,open)});
g.render()}}}});
})(window.SavfinSupport);
