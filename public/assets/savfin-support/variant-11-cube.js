/*!
 * SAVFIN Support — variant 11 «3D Rotating Cube»
 * Source: the 30-variant demo (variant 11), animation logic / geometry / materials / timing UNCHANGED.
 * Only the wiring around it changed: helpers come from SavfinSupport's per-instance kit (K),
 * the menu comes from init({contacts|items}) and the label from init({label}).
 */
(function (S) {
'use strict';
S.registerVariant(11,{n:'3D Rotating Cube',m(c,KIT){
const {T3,G3,rbox,iconTex,pill,hit,shadow,chips,placeChip,Y3,disposeOf,Sp,M,IT,cl,lerp,eo,eb,press}=KIT;const THREE=T3();
const mob=c.mob,s=mob?42:50,GW=mob?c.W:560,GH=mob?620:640,g=G3(c,{x:c.W-GW,y:c.H-GH,w:GW,h:GH,fov:24});
const DX=c.W-c.r-(mob?30:40),DY=c.H-c.b-(mob?30:40);
const fk=[['tg','#229ED9'],['wa','#25D366'],['ph','#13845D'],['head','#102D26'],['S','#13845D'],['chat','#0E5C41']];
const cube=new THREE.Mesh(rbox(s,s,s,s*.17,4),fk.map(([k,b])=>new THREE.MeshPhysicalMaterial({map:iconTex(k,b),roughness:.3,metalness:.04,clearcoat:1,clearcoatRoughness:.1})));g.scene.add(cube);const home=g.toW(DX,DY);cube.position.copy(home);
const E=(x,y,z)=>new THREE.Quaternion().setFromEuler(new THREE.Euler(x,y,z));const FQ=[E(0,-Math.PI/2,0),E(0,Math.PI/2,0),E(Math.PI/2,0,0),E(-Math.PI/2,0,0),E(0,0,0),E(0,Math.PI,0)];
const tilt=E(-.36,.5,0),qb=FQ[4].clone(),q0=FQ[4].clone(),q1=FQ[4].clone(),qm=new THREE.Quaternion(),qs=new THREE.Quaternion();const seq=[4,0,1,2,5,3];let si=0,ft=c.t,ob=false;
if(!mob)pill(c,KIT.label,c.r+82,c.b+17);
shadow(c,DX,DY+s*.62,s*1.5);const hb=hit(c,DX-s*.85,DY-s*.85,s*1.7,s*1.7);
const ts=mob?36:42,tiles=IT.map((it,i)=>{const m=new THREE.Mesh(rbox(ts,ts,8,3.6,3),new THREE.MeshPhysicalMaterial({map:iconTex(it.k,it.c),roughness:.3,clearcoat:1,clearcoatRoughness:.1}));m.visible=false;g.scene.add(m);return{m,p:new Sp(0,120,12),qr:E(Math.random()*6,Math.random()*6,Math.random()*6)}});
let open=false,ot=0;const set=o=>{open=o;ot=c.t};const ch=chips(c,set);hb.addEventListener('click',()=>set(!open));
const pr=new Sp(0,500,30),hx=new Sp(0,90,12),hy=new Sp(0,90,12),sc=new Sp(1,170,13);press(hb,pr);
return{set,isOpen:()=>open,destroy:disposeOf(g),tick(t,dt){
if(open&&!ob){ob=true;q0.copy(qb);q1.copy(FQ[4]);ft=t}if(!open)ob=false;
if(!open&&t-ft>2.5){ft=t;q0.copy(qb);si=(si+1)%seq.length;q1.copy(FQ[seq[si]])}
qb.copy(q0).slerp(q1,eb(cl((t-ft)/.9)));
hx.to=M.in&&!mob?cl((M.y-DY)/220,-1,1)*.5:Math.sin(t*.8)*.08;hy.to=M.in&&!mob?cl((M.x-DX)/220,-1,1)*.7:Math.sin(t*.6)*.1;qm.setFromEuler(new THREE.Euler(hx.step(dt),hy.step(dt),0));
qs.setFromAxisAngle(Y3(),open?(t-ot)*2.2:0);cube.quaternion.copy(qs).multiply(qm).multiply(tilt).multiply(qb);
sc.to=(open?.78:1)*(1-.1*pr.step(dt));const S2=sc.step(dt);cube.scale.setScalar(S2);cube.position.set(home.x,home.y+Math.sin(t*2)*2.2,0);
tiles.forEach((o,i)=>{o.p.to=open&&t-ot>.08+i*.07?1:0;const v=o.p.step(dt);o.m.visible=v>.01;const tx=DX,ty=DY-(mob?64:74)-i*(mob?50:58),tg=g.toW(tx,ty);
o.m.position.set(lerp(home.x,tg.x,v),lerp(home.y,tg.y,v),Math.sin(cl(v)*Math.PI)*90);o.m.quaternion.copy(o.qr).slerp(new THREE.Quaternion(),cl(v));o.m.scale.setScalar(.3+.7*cl(v,0,1.2));
placeChip(ch[i],tx-ts/2-12,ty,open?eo(cl((t-ot-.4-i*.07)/.3)):0,open)});
g.render()}}}});
})(window.SavfinSupport);
