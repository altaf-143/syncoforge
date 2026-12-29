(()=>{
const $=(q,r=document)=>r.querySelector(q), $$=(q,r=document)=>[...r.querySelectorAll(q)]
const {services,directory}=window.sfGuide
const search=$('#finder'),find=$('#find'),results=$('.find-results')
const pages=directory.flatMap(([group,links])=>links.map(([href,title])=>({href,title,group})))
const clean=text=>text.toLowerCase().replace(/[^a-z0-9]+/g,' ').trim()
const local=url=>{
 if(location.protocol!=='file:')return url
 const [path,query]=url.split('?')
 return (document.documentElement.dataset.base||'./')+path.slice(1)+'index.html'+(query?'?'+query:'')
}
function render(){
 const terms=clean(find.value).split(' ')
 const valid=pages.filter(p=>terms.every(t=>clean(p.group+' '+p.title+' '+p.href).includes(t)))
 results.replaceChildren()
 for(const {href,title,group} of valid){
  const a=document.createElement('a'),small=document.createElement('small')
  a.href=local(href);a.textContent=title;small.textContent=group;a.append(small);results.append(a)
 }
 $('.find-foot span').textContent=valid.length?valid.length+(valid.length===1?' result':' results'):'No matches. Try a different keyword.'
 results.scrollTop=0
}
function openSearch(){
 if($('dialog[open]'))return
 if($('#nav.open'))$('.toggle').click()
 search.showModal();find.value='';render();find.focus()
}
for(const b of $$('.open-search'))b.onclick=openSearch
find.oninput=render
document.addEventListener('keydown',e=>{
 if((e.metaKey||e.ctrlKey)&&e.key.toLowerCase()==='k'){e.preventDefault();openSearch()}
})
search.onkeydown=e=>{
 if(e.target===find&&e.key==='Enter'){e.preventDefault();$('a',results)?.click()}
 if(['ArrowDown','ArrowUp'].includes(e.key)){
  e.preventDefault()
  const all=$$('a',results),i=all.indexOf(document.activeElement)
  ;(all[i+(e.key==='ArrowDown'?1:-1)]||find).focus()
 }
}
const motion=matchMedia('(prefers-reduced-motion: reduce)')
const flux=$('#flux')
if(flux){
 const hero=$('.hero'),ctx=flux.getContext('2d'),sculpture=$('.sculpture')
 let w=0,h=0,active=true,raf=0,last=0
 function measure(){
  if(!flux.clientWidth)return
  w=flux.clientWidth;h=flux.clientHeight
  const ratio=Math.min(1.5,devicePixelRatio)
  flux.width=Math.round(w*ratio);flux.height=Math.round(h*ratio);ctx.setTransform(ratio,0,0,ratio,0,0)
  paint(0)
 }
 const dots=Array.from({length:80},()=>[Math.random(),Math.random(),Math.random()])
 function paint(time){
  ctx.clearRect(0,0,w,h)
  const t=time/1800,base=w<741?.84:.78
  const grad=ctx.createLinearGradient(0,0,w,0)
  grad.addColorStop(0,'#0a54ff16');grad.addColorStop(.3,'#1b5fff20');grad.addColorStop(.5,'#4386ff77');grad.addColorStop(.72,'#3bb7ff08');grad.addColorStop(1,'#3389ffa6')
  ctx.strokeStyle=grad
  for(let j=0;j<11;j++){
   const start=h*(base+.18+.028*Math.sin(t+j*.22))
   ctx.beginPath();ctx.moveTo(0,start)
   ctx.bezierCurveTo(.27*w,h*(base+.14+Math.sin(t*.8+j*.24)*.045),.45*w,h*(base-.18+j*.015+Math.cos(t*.5+j*.08)*.06),w*.66,h*(base+.016))
   ctx.bezierCurveTo(.81*w,h*(base+.026),.9*w,h*(base+.012),w,h*(base-.16+.011*j+.04*Math.sin(t*.9)))
   ctx.lineWidth=j===5?1.45:.65;ctx.globalAlpha=.54;ctx.stroke()
  }
  for(const [x,y,z] of dots){
   const X=((x+t*.008)%1)*w,Y=(y+.015*Math.cos(t+z*8))*h
   ctx.globalAlpha=(.12+.29*Math.abs(Math.sin(t+z*7)))*(w<741&&y<.5?.25:1)
   ctx.fillStyle=z>.65?'#d4ecff':'#579dff'
   ctx.beginPath();ctx.arc(X,Y,z*1.4+.2,0,Math.PI*2);ctx.fill()
  }
  ctx.globalAlpha=1
 }
 function loop(now){
  if(!active||motion.matches||document.hidden||!flux.clientWidth){raf=0;return}
  if(now-last>38){paint(now);last=now}
  raf=requestAnimationFrame(loop)
 }
 function resume(){if(!raf)raf=requestAnimationFrame(loop)}
 new ResizeObserver(()=>{measure();resume()}).observe(hero)
 new IntersectionObserver(([e])=>{active=e.isIntersecting;resume()}).observe(flux)
 document.addEventListener('visibilitychange',resume);motion.addEventListener('change',resume)
 $('.theme').addEventListener('click',()=>{measure();resume()})
 hero.addEventListener('pointermove',e=>{
  if(motion.matches||e.pointerType==='touch')return
  const r=hero.getBoundingClientRect()
  sculpture.style.setProperty('--sx',((e.clientX-r.left)/r.width-.5)*10+'deg')
  sculpture.style.setProperty('--sy',(.5-(e.clientY-r.top)/r.height)*9+'deg')
 })
 hero.onpointerleave=()=>{sculpture.style.removeProperty('--sx');sculpture.style.removeProperty('--sy')}
}
for(const card of $$('.project')){
 card.onpointermove=e=>{
  if(motion.matches||e.pointerType==='touch')return
  const box=card.getBoundingClientRect()
  card.style.setProperty('--y',((e.clientX-box.left)/box.width-.5)*22+'deg')
  card.style.setProperty('--x',(.5-(e.clientY-box.top)/box.height)*16+'deg')
 }
}
const plan=$('#planner')
if(plan){
 let page=0,selected=[]
 const sections=$$('section',plan),next=$('#go-next'),prev=$('#go-back'),field=n=>plan.elements.namedItem(n),notice=$('.notice',plan)
 const sector=new URLSearchParams(location.search).get('sector')
 if([...field('sector').options].some(x=>x.value===sector))field('sector').value=sector
 function show(i){
  page=i;sections.forEach((s,k)=>s.hidden=k!==i);$$('[data-phase]').forEach((s,k)=>s.classList.toggle('active',k<=i))
  prev.hidden=i===0;next.textContent=i===2?'Continue to enquiry':'Continue'
  notice.textContent=''
 }
 function move(i){show(i);plan.scrollIntoView({block:'start',behavior:motion.matches?'instant':'smooth'})}
 show(0)
 prev.onclick=()=>move(Math.max(0,page-1))
 plan.onsubmit=e=>{
  e.preventDefault()
  const goals=$$('input[name=goal]:checked',plan),timeline=field('timeline').value
  if(page===0){
   if(!goals.length){notice.textContent='Choose at least one goal to continue.';return}
   move(1);return
  }
  if(page===1){
   if(!timeline){notice.textContent='Choose your timing, or select Still planning.';field('timeline').focus();return}
   selected=[...new Set(goals.flatMap(g=>g.dataset.ids.split(',').map(k=>services[Number(k)])))]
   const target=$('#picked-links');target.replaceChildren()
   for(const s of selected){const a=document.createElement('a');a.href=local('/services/'+s.id+'/');a.textContent=s.name;a.target='_blank';a.rel='noopener';target.append(a)}
   field('summary').value=['Goals: '+goals.map(g=>g.value).join(', '),'Industry: '+field('sector').selectedOptions[0].textContent,'Timing: '+timeline,'Services: '+selected.map(x=>x.name).join(', '),field('goaltext').value.trim()].filter(Boolean).join('\n')
   move(2);return
  }
  const summary=field('summary').value.trim()
  if(!summary){notice.textContent='Add your project details before continuing.';return}
  const service=selected.length>1?'Multiple services':selected[0].name
  try{sessionStorage.setItem('sf-project-brief',JSON.stringify({summary,service,timeline,matched:selected.map(x=>x.name)}))}
  catch{notice.textContent='Your browser blocked storage. Save your brief as text and use the Contact page.';return}
  location.href=local('/contact/?service='+encodeURIComponent(service)+'&brief=1')
 }
 $('#download-brief').onclick=()=>{
  const blob=new Blob([field('summary').value],{type:'text/plain;charset=utf-8'})
  const a=document.createElement('a');a.href=URL.createObjectURL(blob);a.download='SyncoForge-project-brief.txt';a.click();setTimeout(()=>URL.revokeObjectURL(a.href),20000)
 }
}
})();
