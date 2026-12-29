/* Parametric S sweep with bevels, five independently spaced extrusions and depth testing. */
(()=>{
 const canvas=document.querySelector('#model')
 const gl=canvas.getContext('webgl',{antialias:true,alpha:true,premultipliedAlpha:false})
 const slider=document.querySelector('#layers'),toggle=document.querySelector('#animate')
 let playing=!matchMedia('(prefers-reduced-motion:reduce)').matches,material=0,rotX=-.29,rotY=.38,angle=.38,drag=null,spacing=.12
 const faces=[],vertices=[]
 const outline=[]
 const ring=[[.219,.045],[.236,.026],[.236,-.026],[.219,-.045],[-.219,-.045],[-.236,-.026],[-.236,.026],[-.219,.045]]
 const section=(x,y,nx,ny,cut=0)=>outline.push(ring.map(([r,z])=>[x+nx*r+cut*ny*r-.17*(y+ny*r),y+ny*r,z]))
 section(.89,-.9,0,-1,-.55);section(-.43,-.9,0,-1)
 for(let i=1;i<=48;i++){
  const a=-Math.PI/2-i*Math.PI/48
  section(-.43+.45*Math.cos(a),-.45+.45*Math.sin(a),Math.cos(a),Math.sin(a))
 }
 section(.43,0,0,1)
 for(let i=1;i<=48;i++){
  const a=-Math.PI/2+i*Math.PI/48
  section(.43+.45*Math.cos(a),.45+.45*Math.sin(a),-Math.cos(a),-Math.sin(a))
 }
 section(-.89,.9,0,-1,-.55)
 function quad(a,b,c,d,k,t){
  const [x,y,z]=b.map((v,i)=>v-a[i]),[r,s,u]=c.map((v,i)=>v-a[i])
  let n=[y*u-z*s,z*r-x*u,x*s-y*r];const size=Math.hypot(...n)||1;n=n.map(v=>v/size)
  for(const p of [a,b,c,a,c,d])vertices.push(...p,...n,k,t)
  faces.push({points:[a,b,c,d],n,k,t})
 }
 for(let k=-2;k<=2;k++){
  for(let j=1;j<outline.length;j++){
   const a=outline[j-1],b=outline[j]
   for(let i=0;i<8;i++){const t=(i+1)%8;quad(a[i],b[i],b[t],a[t],k,i%2===0?1:0)}
  }
  for(const row of [outline[0],outline.at(-1)])for(let i=0;i<3;i++)quad(row[i],row[i+1],row[6-i],row[7-i],k,0)
 }
 function renderer(){
  const vs=`attribute vec3 p,n;attribute float layer,edge;uniform float rx,ry,gap;
  varying vec3 normal,world;varying float l,e;
  vec3 turn(vec3 q){
    q.xz=mat2(cos(ry),-sin(ry),sin(ry),cos(ry))*q.xz;
    q.yz=mat2(cos(rx),sin(rx),-sin(rx),cos(rx))*q.yz;
    return q;
  }
  void main(){
   vec3 v=turn(p+vec3(0.,0.,layer*(.115+.34*gap)));
   normal=turn(n);world=v;l=layer;e=edge;
   gl_Position=vec4(v.x*.67,-v.y*.67,-v.z*.38,1.-v.z*.115+gap*.085);
  }`
  const fs=`precision highp float;
  varying vec3 normal,world;varying float l,e;uniform vec3 tint;
  void main(){
   vec3 V=normalize(vec3(0.,0.,6.)-world);
   vec3 N=normalize(normal);if(dot(N,V)<0.)N=-N;
   vec3 R=reflect(-V,N);
   float f=pow(1.-max(0.,dot(N,V)),3.);
   float lit=.35+.5*max(0.,dot(N,normalize(vec3(-.6,-.8,.6))));
   float h=R.y+.29*R.x+.12*world.x;
   float strip=exp(-pow(abs(h-.35)*15.,2.))+.55*exp(-pow(abs(h+.47)*25.,2.))+.7*exp(-pow(abs(h-.79)*12.,2.));
   float stripe=.25+.75*pow(.5+.5*cos(6.*(R.y-R.x*.4+world.x*.25)),3.);
   vec3 base=abs(l)==1.?vec3(.10,.16,.28):tint;
   if(abs(l)<.5)base=tint*1.7;
   vec3 col=base*(lit+.45*stripe)+vec3(.03,.048,.085);
   col+=vec3(.68,.83,1.)*(.68*strip+.24*f+e*(.15+.42*stripe));
   col+=tint*(f*.72+e*.25);
   gl_FragColor=vec4(pow(col,vec3(.82)),1.);
  }`
  const program=gl.createProgram()
  for(const [type,code] of [[gl.VERTEX_SHADER,vs],[gl.FRAGMENT_SHADER,fs]]){
   const sh=gl.createShader(type);gl.shaderSource(sh,code);gl.compileShader(sh);gl.attachShader(program,sh)
  }
  gl.linkProgram(program)
  if(!gl.getProgramParameter(program,gl.LINK_STATUS))throw Error('3D rendering unavailable')
  gl.useProgram(program)
  gl.bindBuffer(gl.ARRAY_BUFFER,gl.createBuffer());gl.bufferData(gl.ARRAY_BUFFER,new Float32Array(vertices),gl.STATIC_DRAW)
  for(const [key,components,offset] of [['p',3,0],['n',3,12],['layer',1,24],['edge',1,28]]){
   const a=gl.getAttribLocation(program,key);gl.enableVertexAttribArray(a);gl.vertexAttribPointer(a,components,gl.FLOAT,false,32,offset)
  }
  gl.enable(gl.DEPTH_TEST);gl.clearColor(0,0,0,0)
  const loc=n=>gl.getUniformLocation(program,n),ux=loc('rx'),uy=loc('ry'),ug=loc('gap'),uc=loc('tint')
  return ()=>{
   gl.viewport(0,0,canvas.width,canvas.height);gl.clear(gl.COLOR_BUFFER_BIT|gl.DEPTH_BUFFER_BIT)
   gl.uniform1f(ux,rotX);gl.uniform1f(uy,rotY);gl.uniform1f(ug,spacing)
   gl.uniform3fv(uc,[[.008,.119,.93],[.46,.56,.73],[.83,.168,.048]][material])
   gl.drawArrays(gl.TRIANGLES,0,vertices.length/8)
  }
 }
 function fallback(){
  const ctx=canvas.getContext('2d')
  return ()=>{
   const cx=Math.cos(rotX),sx=Math.sin(rotX),cy=Math.cos(rotY),sy=Math.sin(rotY)
   const turn=([x,y,z],k=0)=>{z+=k*(.115+.34*spacing);const zz=z*cy-x*sy;return [x*cy+sy*z,y*cx-sx*zz,y*sx+cx*zz]}
   ctx.clearRect(0,0,880,880)
   const polygons=faces.map(f=>{const pts=f.points.map(p=>turn(p,f.k));return {pts,f,z:pts.reduce((s,p)=>s+p[2],0)}})
   polygons.sort((a,b)=>a.z-b.z)
   for(const {pts,f} of polygons){
    const [x,y,z]=turn(f.n)
    const val=20+Math.abs(y*.45+x*.2-z*.65)*37+f.t*21+Math.sin(pts[0][0]*5)*6
    ctx.beginPath()
    for(const [x,y,z] of pts){const scale=291/(1-z*.115+spacing*.09);ctx.lineTo(440+x*scale,440+y*scale)}
    ctx.closePath();ctx.strokeStyle=ctx.fillStyle='hsl('+[223,215,19][material]+' '+(Math.abs(f.k)===1||material===1?25:94)+'% '+val+'%)';ctx.lineWidth=.85;ctx.fill();ctx.stroke()
   }
  }
 }
 let render
 try{render=gl?renderer():fallback()}catch{canvas.replaceWith(Object.assign(document.createElement('img'),{src:'/assets/forge-night.webp',alt:'SyncoForge monogram'}));document.querySelectorAll('.lab .actions,.layer-label,.finishes').forEach(el=>el.hidden=true);return}
 function play(state){playing=state;toggle.textContent=playing?'Pause rotation':'Auto rotate'}
 toggle.onclick=()=>play(!playing);play(playing)
 slider.oninput=()=>{spacing=+slider.value/100;render()}
 const finishes=[...document.querySelectorAll('[data-finish]')]
 finishes.forEach((b,i)=>b.onclick=()=>{material=i;finishes.forEach(a=>a.setAttribute('aria-pressed',String(a===b)));render()})
 document.querySelector('#reset-model').onclick=()=>{angle=rotY=.38;rotX=-.29;spacing=.12;slider.value=12;play(false);finishes[0].click()}
 canvas.onpointerdown=e=>{canvas.setPointerCapture(e.pointerId);drag=[e.clientX,e.clientY,rotY,rotX];play(false)}
 canvas.onpointermove=e=>{if(!drag)return;rotY=drag[2]+(e.clientX-drag[0])*.012;rotX=drag[3]+(e.clientY-drag[1])*.012;angle=rotY;render()}
 canvas.onpointerup=canvas.onpointercancel=canvas.onlostpointercapture=()=>drag=null
 canvas.onkeydown=e=>{
  if(!e.key.startsWith('Arrow'))return
  e.preventDefault();play(false);rotY+=e.key==='ArrowRight'?.16:e.key==='ArrowLeft'?-.16:0;rotX+=e.key==='ArrowDown'?.16:e.key==='ArrowUp'?-.16:0;angle=rotY;render()
 }
 let prev=0
 function tick(now){
  if(now-prev>(gl?26:65)){
   if(playing){angle+=Math.min(now-prev,80)*.00045;rotY=angle;render()}prev=now
  }
  requestAnimationFrame(tick)
 }
 render();requestAnimationFrame(tick)
})();
