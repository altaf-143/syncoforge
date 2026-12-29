(()=>{
'use strict'
const $=(q,node=document)=>node.querySelector(q),all=(q,node=document)=>[...node.querySelectorAll(q)]
const search=$('#filter'),section=$('#section')
if(search){
 const render=()=>{
  let count=0
  for(const row of all('[data-page]')){
   const ok=!section.value||row.dataset.section===section.value||(section.value==='Draft'&&row.dataset.draft==='1')
   row.hidden=!ok||!row.textContent.toLowerCase().includes(search.value.trim().toLowerCase())
   if(!row.hidden)count++
  }
  $('#noresult').hidden=!!count
 }
 search.oninput=section.onchange=render
 render()
}
const form=$('#editor')
if(!form)return
let dirty=false,uploading=0
const changed=()=>{dirty=true;$('#save-status').textContent='Unsaved changes'}
form.oninput=e=>{if(e.target.type!=='file')changed()}
form.onsubmit=e=>{
 if(uploading){e.preventDefault();return}
 dirty=false
}
for(const f of all('[data-guard]'))f.onsubmit=e=>{
 if(!window.confirm(f.dataset.guard)){e.preventDefault();return}
 dirty=false
}
window.addEventListener('beforeunload',e=>{
 if(dirty||uploading){e.preventDefault();e.returnValue=''}
})
window.addEventListener('pageshow',e=>{if(e.persisted&&!dirty)location.reload()})
for(const row of all('[data-asset]')){
 const select=$('select',row),img=$('img',row),file=$('input[type=file]',row),status=$('.filemsg',row)
 select.onchange=()=>{img.src=select.value;changed()}
 file.onchange=async()=>{
  if(!file.files[0])return
  if(file.files[0].size>2097152){status.textContent='Use an image up to 2 MB.';file.value='';return}
  const data=new FormData()
  data.set('action','upload');data.set('csrf',form.elements.csrf.value);data.set('file',file.files[0])
  uploading++;file.disabled=select.disabled=true
  all('.editorbar button').forEach(b=>b.disabled=true)
  status.textContent='Uploading…'
  try{
   const r=await fetch('/admin/index.php',{method:'POST',body:data,credentials:'same-origin'})
   if(!r.headers.get('content-type')?.includes('application/json'))throw Error('Check the upload limit and your login, then try again.')
   const item=await r.json()
   if(!r.ok||!item.src)throw Error(item.error||'Could not upload the image.')
   for(const el of all('[data-asset] select'))el.add(new Option(item.label,item.src),0)
   select.value=item.src;select.onchange()
   status.textContent='Image selected. Publish to display it on the website.'
  }catch(e){status.textContent=e.message}
  finally{
   file.value='';file.disabled=select.disabled=false;uploading--
   if(!uploading)all('.editorbar button').forEach(b=>b.disabled=false)
  }
 }
}
})()
