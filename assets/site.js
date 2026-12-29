(() => {
'use strict'
const $=(q,root=document)=>root.querySelector(q), $$=(q,root=document)=>[...root.querySelectorAll(q)]
const {guide,findServices,company}=window.sfGuide
const reduced=matchMedia('(prefers-reduced-motion:reduce)')
const menu=$('#nav'),toggle=$('.toggle'),dropdowns=$$('.service-menu'),theme=$('.theme')
function showMenu(show){
 menu.classList.toggle('open',show)
 toggle.setAttribute('aria-expanded',String(show))
 toggle.setAttribute('aria-label',show?'Close menu':'Open menu')
 dropdowns.forEach(d=>d.open=false)
}
toggle.addEventListener('click',()=>showMenu(!menu.classList.contains('open')))
document.addEventListener('click',e=>{
 if(!e.target.closest('header')||e.target.closest('header a'))showMenu(false)
 else for(const d of dropdowns)if(!d.contains(e.target))d.open=false
})
document.addEventListener('focusin',e=>{
 if(!e.target.closest('header'))showMenu(false)
 else for(const d of dropdowns)if(!d.contains(e.target))d.open=false
})
document.addEventListener('keydown',e=>{
 if(e.key!=='Escape')return
 const d=dropdowns.find(d=>d.open)
 if(d){d.open=false;$('summary',d).focus()}
 else if(menu.classList.contains('open')){showMenu(false);toggle.focus()}
})
matchMedia('(max-width:1090px)').addEventListener('change',()=>showMenu(false))
let remote=null
const endpoint=document.querySelector('meta[name="studio-api"]')?.content
const aiMode=$('#ai-mode'),guideMode=$('#guide-mode')
aiMode.onchange=()=>{guideMode.textContent=aiMode.checked?'AI replies':'Service guide';history=[]}
async function api(payload,signal){
 const response=await fetch(endpoint,{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json','X-Forge':remote.token},body:JSON.stringify(payload),signal})
 const data=await response.json()
 if(!response.ok||!data.ok)throw Error(data.error||'The studio is unavailable.')
 return data
}
if(endpoint&&/^https?:$/.test(location.protocol)){
 fetch(endpoint,{cache:'no-store',credentials:'same-origin'}).then(r=>r.json()).then(data=>{
  if(!data.ok||!data.token)return
  remote=data
  if(remote.ai)$('.ai-check').hidden=false
  const send=$('#brief [value="submit"]')
  if(send&&remote.inbox){
   send.hidden=false
   $('#brief h2 + p').textContent='Send your enquiry directly to the studio inbox, or prepare a WhatsApp or email draft to review in your app.'
  }
 }).catch(()=>{})
}

const setLabel=()=>{theme.setAttribute('aria-label',document.documentElement.dataset.theme==='dark'?'Switch to light mode':'Switch to dark mode');theme.title=theme.getAttribute('aria-label');$('.mobile-theme').textContent=theme.title}
setLabel()
$('.mobile-theme').onclick=()=>theme.click()
theme.addEventListener('click',()=>{
 const value=document.documentElement.dataset.theme==='dark'?'light':'dark'
 document.documentElement.dataset.theme=value
 try{localStorage.setItem('sf-color',value)}catch{}
 setLabel()
})
const hero=$('.hero'),scene=$('.scene')
if(scene){
 function tilt(x,y){
   scene.style.setProperty('--tx',x*12+'deg');scene.style.setProperty('--ty',-y*12+'deg')
   scene.style.setProperty('--dx',x*10+'px');scene.style.setProperty('--dy',y*10+'px')
 }
 hero.addEventListener('pointermove',e=>{
  if(reduced.matches||e.pointerType==='touch')return
  const r=scene.getBoundingClientRect()
  const norm=n=>Math.min(1,Math.max(-1,2*n-1))
  tilt(norm((e.clientX-r.left)/r.width),norm((e.clientY-r.top)/r.height))
 })
 hero.addEventListener('pointerleave',()=>tilt(0,0))
 reduced.addEventListener('change',()=>tilt(0,0))
}
for (const panel of $$('[data-filter-area]')){
 const filters=$$('[data-filter]',panel), items=$$('[data-category]',panel)
 function apply(key){
   filters.forEach(b=>b.setAttribute('aria-pressed',String(b.dataset.filter===key)))
   for(const item of items)item.hidden=key!=='All'&&item.dataset.category!==key
 }
 for(const b of filters)b.onclick=()=>apply(b.dataset.filter)
}
const tabs=$$('[data-picker]')
tabs.forEach((b,i)=>b.onclick=()=>{
 tabs.forEach(t=>t.setAttribute('aria-pressed',String(t===b)))
 $$('.picked').forEach((view,k)=>view.hidden=i!==k)
})
for(const dialog of $$('dialog')){
 $('.dismiss',dialog).onclick=()=>dialog.close()
 dialog.addEventListener('click',e=>{
   if(e.target!==dialog)return
   const r=dialog.getBoundingClientRect()
   if(e.clientX<r.left||e.clientX>r.right||e.clientY<r.top||e.clientY>r.bottom)dialog.close()
 })
}
function navigation(dialog,advance){
 $('.next',dialog).onclick=()=>advance(1)
 $('.prev',dialog).onclick=()=>advance(-1)
 dialog.addEventListener('keydown',e=>{
  if(e.target.tagName==='INPUT')return
  if(e.key==='ArrowLeft'||e.key==='ArrowRight'){
   e.preventDefault();advance(e.key==='ArrowLeft'?-1:1)
  }
 })
 let start
 dialog.addEventListener('touchstart',e=>{start=e.target.closest('input,button,a')?null:e.touches[0].clientX},{passive:true})
 dialog.addEventListener('touchend',e=>{
  if(start==null)return
  const dx=e.changedTouches[0].clientX-start
  if(Math.abs(dx)>60)advance(dx<0?1:-1)
  start=null
 })
}
const reel=$('#reel')
if(reel){
 const slides=$$('.slide',reel), play=$('.play',reel),seek=$('input',reel),total=slides.length*4
 let running=false,time=0,last=0,current=-1,raf
 const clock=v=>'0:'+String(Math.floor(v)).padStart(2,'0')
 function paint(){
   const idx=Math.min(slides.length-1,Math.floor(time/4))
   if(current!==idx){
     current=idx;slides.forEach((s,i)=>s.hidden=i!==idx)
   }
   slides[idx].style.setProperty('--position',-(time-idx*4)+'s')
   seek.value=time;$('.player span',reel).textContent=clock(time)+' / '+clock(total)
 }
 function frame(now){
   if(!running)return
   time=Math.min(total,time+Math.max(0,now-last)/1000);last=now;paint()
   if(time<total)raf=requestAnimationFrame(frame)
   else run(false)
 }
 function run(next){
   running=next;cancelAnimationFrame(raf)
   play.classList.toggle('paused',!next)
   play.setAttribute('aria-label',next?'Pause':time>=total?'Replay':'Play')
   if(next){
    if(time>=total)time=0
    last=performance.now();raf=requestAnimationFrame(frame)
   }
 }
 $('.watch').onclick=()=>{time=0;reel.showModal();paint();run(true)}
 play.onclick=()=>run(!running)
 seek.oninput=()=>{time=Number(seek.value);last=performance.now();paint()}
 reel.addEventListener('close',()=>run(false))
 document.addEventListener('visibilitychange',()=>{if(document.hidden)run(false)})
 navigation(reel,d=>{time=((current+d+slides.length)%slides.length)*4;last=performance.now();paint();if(!running)run(false)})
}
const viewer=$('#viewer')
if(viewer){
 let index=0, visible=[]
 function showPhoto(n){
   index=(n+visible.length)%visible.length
   const button=visible[index],photo=$('img',button),main=$('.view img',viewer)
   main.src=photo.src;main.alt=photo.alt
   const caption=$('.caption div',viewer),desc=document.createElement('small')
   desc.textContent=button.dataset.info
   caption.replaceChildren($('strong',button).textContent,desc)
 }
 for(const p of $$('.photo'))p.onclick=()=>{
   visible=$$('.photo:not([hidden])')
   showPhoto(visible.indexOf(p));viewer.showModal()
 }
 navigation(viewer,n=>showPhoto(index+n))
}
const copyLink=$('.copy-link')
if(copyLink)copyLink.onclick=async()=>{
 try{await navigator.clipboard.writeText(location.href);copyLink.textContent='Link copied'}
 catch{window.prompt('Copy this page link',location.href)}
}
const form=$('#brief'),key='sf-project-brief'
function validChoice(field,value){
 if([...field.options].some(o=>o.value===value))field.value=value
}
if(form){
 const field=n=>form.elements.namedItem(n),params=new URLSearchParams(location.search),notice=$('.notice',form)
 validChoice(field('service'),params.get('service'))
 if(params.has('brief')){
   try{
    const stored=JSON.parse(sessionStorage.getItem(key)||'null')
    sessionStorage.removeItem(key)
    if (stored&&typeof stored.summary==='string'){
     validChoice(field('service'),stored.service);validChoice(field('timeline'),stored.timeline)
     field('message').value=stored.summary
     if(stored.service==='Multiple services'&&Array.isArray(stored.matched)){
       for(const item of $$('input[name=selection]',form))item.checked=stored.matched.includes(item.value)
     }
     notice.textContent='Your brief is ready to review. Please add your contact details.'
    }
   }catch{}
 }
 const hints=[
 'Share your existing URL, the pages you need and what visitors should be able to do.',
 'Tell us who will use the app and the first task they need to finish.',
 'Which screens or tasks are giving people trouble? Include a link to your product if you have one.',
 'Tell us where the design will appear, which files you have and what sizes you need.',
 'Describe your audience, preferred channels and how you measure enquiries or sales.',
 'Include the type of video, its length, languages and where you plan to show it.',
 'Share the dimensions, quantity, surface or location, and the date you need the materials.',
 'Mention the city, target audience, display format and campaign dates.',
 'Share your event date, venue, guest count and any production needs.',
 'Tell us the markets, channels and in-person activities you have in mind.',
 'Share your product count, payment options and delivery areas.',
 'List the places you’ll use your logo and any brand assets to keep.',
 'Include the website address, services and locations you want to rank for.',
 'Describe the workflow, team size and tools you already use.',
 'List your social channels, audience and upcoming promotions.',
 'Tell us how the parts of the project fit together and what needs to launch first.',
 'Describe the result you want and the audience you hope to reach. We can help you choose the services.'
 ]
 const choices=$('.selection',form),hint=$('.prompt',form)
 function updateService(){
   const selected=field('service')
   choices.hidden=selected.value!=='Multiple services'
   hint.textContent=hints[selected.selectedIndex-1]||''
   hint.hidden=!hint.textContent
 }
 field('service').addEventListener('change',updateService)
 updateService()
 window.addEventListener('pageshow',updateService)
 form.addEventListener('input',e=>{e.target.setCustomValidity('');notice.replaceChildren()})
 form.addEventListener('submit',async e=>{
   e.preventDefault()
   for(const name of ['name','message']){
    const control=field(name)
    if(!control.value.trim()){control.setCustomValidity('Please complete this field.');control.reportValidity();return}
   }
   const lines=['Hello SyncoForge Technologies,','',field('message').value.trim(),'']
   for(const [k,title] of Object.entries({name:'Name',email:'Email',phone:'Phone',company:'Company',service:'Service',timeline:'Timeline',budget:'Budget'})){
    const value=field(k).value.trim();if(value)lines.push(title+': '+value)
   }
   const checked=$$('input:checked',choices).map(c=>c.value)
   if(!choices.hidden&&checked.length)lines.push('Requested services: '+checked.join(', '))
   if(e.submitter?.value==='submit'){
    const button=e.submitter
    if(button.hidden||!remote?.inbox)return
    const data=Object.fromEntries(new FormData(form))
    data.selection=choices.hidden?[]:checked
    button.disabled=true;notice.textContent='Saving your enquiry…'
    try{
     const result=await api({action:'enquiry',data})
     notice.textContent='Enquiry received. Your reference is '+result.reference+'.'
     button.textContent='Enquiry received'
     form.addEventListener('input',()=>{button.textContent='Send enquiry';button.disabled=false},{once:true})
    }catch(err){
     notice.textContent=err.message+' Please retry or use one of the draft buttons.'
     button.disabled=false
    }
    return
   }

   const body=encodeURIComponent(lines.join('\n')),wa=e.submitter?.value==='whatsapp'
   const a=document.createElement('a')
   a.href=wa?'https://wa.me/'+company.dial+'?text='+body:'mailto:'+company.email+'?subject=SyncoForge%20project%20enquiry&body='+body
   if(wa){a.target='_blank';a.rel='noopener noreferrer'}
   a.textContent=wa?'Reopen WhatsApp':'Reopen email'
   notice.replaceChildren('Review and send the draft in your app. ',a)
   a.click()
 })
}
const launcher=$('#chat-launch'),guideBox=$('#chat-panel'),log=$('#chat-log'),ask=$('.ask'),field=$('input',ask),suggestions=$('.suggestions'),initial=log.firstElementChild.cloneNode(true),status=$('.notice',guideBox)
let history=[],answers=null
const prompts=['Which service do you need? You can also say “help me choose”.','What do you want to create, and who is it for?','When do you need it? For example, within one month or still planning.']
function add(text,role='assistant'){
 const p=document.createElement('p');p.textContent=text;p.className='message '+role;log.append(p)
}
function links(items){
 const list=document.createElement('div');list.className='guide-links'
 for(const l of items){
  const a=document.createElement('a');a.textContent=l.label
  a.href=l.url.startsWith('/')?localPath(l.url):l.url
  if(l.action)a.addEventListener('click',l.action)
  if(l.url.startsWith('https:')){a.target='_blank';a.rel='noopener noreferrer'}
  list.append(a)
 }
 log.append(list)
}
function localPath(url){
 if(location.protocol!=='file:')return url
 const [path,query]=url.split('?')
 return (document.documentElement.dataset.base||'./')+path.slice(1)+'index.html'+(query?'?'+query:'')
}
if(location.protocol==='file:'){
 for(const a of document.links){
  const raw=a.getAttribute('href')
  if(raw?.startsWith('/'))a.href=localPath(raw)
 }
}
let waiting=null
async function reply(text){
 if(waiting||!text.trim())return
 status.textContent='';suggestions.hidden=true
 const request=text.trim().slice(0,600)
 if(!request)return
 if(answers){
  add(request,'user');answers.push(request)
  if(answers.length<prompts.length)add(prompts[answers.length])
  else {
    const [what,goal,when]=answers
    const matches=findServices(what)
    const service=matches.find(s=>s.name.toLowerCase()===what.toLowerCase())?.name||(matches.length===1?matches[0].name:matches.length?'Multiple services':'Help me choose')
    const timeline=['As soon as possible','Within one month','Within three months','Still planning'].find(t=>when.toLowerCase().includes(t.toLowerCase()))||''
    const summary=['Service: '+what,'Goal: '+goal,'Timing: '+when].join('\n')
    answers=null;add('Review your brief below.\n\n'+summary)
    links([{label:'Continue to enquiry form',url:'/contact/?service='+encodeURIComponent(service)+'&brief=1',action:e=>{
      try{sessionStorage.setItem(key,JSON.stringify({summary,service,timeline,matched:matches.map(s=>s.name)}))}catch{e.preventDefault();add('Your browser blocked the transfer. Copy this brief or use the WhatsApp draft.')}
    }},{label:'WhatsApp draft',url:'https://wa.me/'+company.dial+'?text='+encodeURIComponent('Hello SyncoForge Technologies,\n'+summary)}])
    suggestions.hidden=false
  }
 }else if(/^(build|start|create|write)( a| my)? (project )?brief[.!]?$/i.test(request)){
  answers=[];add(prompts[0])
 }else{
   add(request,'user');history=[...history.slice(-5),{role:'user',content:request}]
   const result=guide(history)
   if(remote?.ai&&aiMode.checked){
    const token=new AbortController()
    waiting=token
    const timeout=setTimeout(()=>token.abort(),30000)
    field.value='';field.disabled=true;$('button',ask).disabled=true
    status.textContent='Preparing a reply…';log.scrollTop=log.scrollHeight
    try{
     const reply=await api({action:'chat',messages:history.slice(-7),page:location.pathname},token.signal)
     if(waiting!==token)return
     result.answer=reply.answer
     status.textContent=''
    }catch{
     if(waiting!==token)return
     status.textContent='AI is unavailable. The service guide answered instead.'
    }finally{
     clearTimeout(timeout)
     if(waiting===token){waiting=null;field.disabled=false;$('button',ask).disabled=false}
    }
   }
   history.push({role:'assistant',content:result.answer.slice(0,800)})
   add(result.answer);links(result.links)
   suggestions.hidden=false

 }
 field.value='';log.scrollTop=log.scrollHeight;field.focus()
}
for(const b of $$('[data-guide]'))b.onclick=()=>{
 guideBox.showModal();field.focus()
 if(b.textContent.trim().startsWith('Build a brief')&&!answers)reply('Build a brief')
}
for(const s of $$('button',suggestions))s.onclick=()=>reply(s.textContent)
ask.onsubmit=e=>{e.preventDefault();reply(field.value)}
$('.reset-chat').onclick=()=>{
 waiting?.abort();waiting=null;field.disabled=false;$('button',ask).disabled=false;history=[];answers=null;log.replaceChildren(initial.cloneNode(true));field.value='';status.textContent='';suggestions.hidden=false;field.focus()
}
$('.copy-chat').onclick=async()=>{
 try{
  await navigator.clipboard.writeText($$('.message',log).map(p=>(p.classList.contains('user')?'You: ':'SyncoForge: ')+p.textContent).join('\n\n'))
  status.textContent='Conversation copied.'
 }catch{status.textContent='Select the messages to copy them.'}
}
})();
