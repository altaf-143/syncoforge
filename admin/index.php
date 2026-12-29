<?php
declare(strict_types=1);
define('SF_ADMIN',true);
require dirname(__DIR__).'/api/core.php';
require __DIR__.'/editor.php';
header("Content-Security-Policy: default-src 'self'; script-src 'self'; object-src 'none'; frame-ancestors 'none'; base-uri 'none'; form-action 'self'");
function h(mixed $s):string{return htmlspecialchars((string)$s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function csrf():string{return '<input type="hidden" name="csrf" value="'.h($_SESSION['csrf']).'">';}
function postval(string $key):string{return is_string($_POST[$key]??null)?trim($_POST[$key]):'';}
function go(string $to='./',string $msg=''):never{
 if($msg)$_SESSION['flash']=$msg;header('Location: '.$to,true,303);exit;
}
function field(string $name,string $label,string $value='',string $type='text',string $attr=''):void{
 echo '<label>'.h($label).'<input type="'.h($type).'" name="'.h($name).'" value="'.h($value).'" '.$attr.'></label>';
}
$flash=$_SESSION['flash']??'';unset($_SESSION['flash']);
$baseHash='$2y$12$1f2yYhrytHHni5Td2S2CoeMVVgGFvfvfxMjnA6Itq9V1Ofli.p9bm';
$hash=pref('password',$baseHash);
$first=$baseHash===$hash;
$logged=isset($_SESSION['admin'])&&hash_equals(hash('sha256',$hash),$_SESSION['admin'])&&time()-(int)($_SESSION['seen']??0)<3600;
if($logged)$_SESSION['seen']=time();
$stages=['New','Contacted','Proposal','Won','Closed'];
$today=date('Y-m-d');
if($_SERVER['REQUEST_METHOD']==='POST'){
 if(!csrfOk(postval('csrf'))){http_response_code(403);exit('Reload this page to continue.');}
 $action=postval('action');
 if($action==='logout'){$_SESSION=[];session_destroy();go();}
 if(!$logged){
  if($action!=='login')go('./','Please sign in again.');
  if(limited('login',10,900))go('./','Too many attempts. Try again in 15 minutes.');
  if(!password_verify(postval('password'),$hash))go('./','Check your password.');
  session_regenerate_id(true);$_SESSION=['admin'=>hash('sha256',$hash),'seen'=>time(),'csrf'=>bin2hex(random_bytes(32))];go();
 }
 if($action==='password'){
  $pass=postval('newpass');
  if(!password_verify(postval('current'),$hash)||strlen($pass)<14||strlen($pass)>70||$pass!==postval('again')||password_verify($pass,$hash))go('?settings=1','Check the current password. Enter the same new password twice, with 14 to 70 characters.');
  $hash=password_hash($pass,PASSWORD_DEFAULT);setPref('password',$hash);
  session_regenerate_id(true);$_SESSION['admin']=hash('sha256',$hash);$_SESSION['csrf']=bin2hex(random_bytes(32));go('./','Password updated.');
 }
 if($first)go();
 cmsProcess($action);
 if($action==='settings'){
  $key=postval('key');$model=postval('model');$email=postval('alertEmail');
  if(!preg_match('/^[a-zA-Z0-9._-]{2,80}$/D',$model)||($key!==''&&!preg_match('/^[a-zA-Z0-9._-]{16,500}$/D',$key))||($email!==''&&!filter_var($email,FILTER_VALIDATE_EMAIL))||(isset($_POST['alerts'])&&$email===''))go('?settings=1','Check the email, API key and model.');
  if(isset($_POST['removeKey']))setPref('key','');elseif($key!=='')setPref('key',$key);
  setPref('model',$model);setPref('quota',(string)max(1,min(5000,(int)postval('quota'))));
  setPref('ai',isset($_POST['ai'])?'1':'0');setPref('alerts',isset($_POST['alerts'])?'1':'0');setPref('alertEmail',$email);
  go('?settings=1','Settings saved.');
 }
 if($action==='test'){
  if(limited('test',5,600))go('?settings=1','Wait ten minutes before testing again.');
  $answered=studioAnswer([['role'=>'user','content'=>'Name one service.']],'/');
  go('?settings=1',$answered?'AI connection verified.':'Connection unavailable. Check the key, model, billing, PHP cURL and AI switch.');
 }
 if($action==='save'){
  $stage=postval('stage');$due=postval('due');$notes=postval('notes');$id=(int)postval('id');
  if(!in_array($stage,$stages,true)||!preg_match('/^\d{4}-\d{2}-\d{2}$/D',$due)||date('Y-m-d',strtotime($due)?:1)!==$due||strlen($notes)>12000)go('./','Check the follow-up date or notes.');
  query('UPDATE leads SET stage=?,due=?,notes=? WHERE id=?',[$stage,$due,$notes,$id]);go('?lead='.$id,'Enquiry updated.');
 }
 if($action==='export'){
  header('Content-Type: text/csv; charset=utf-8');header('Content-Disposition: attachment; filename="SyncoForge-enquiries-'.$today.'.csv"');
  $out=fopen('php://output','w');fwrite($out,"\xEF\xBB\xBF");
  $columns=['ref','created','name','email','phone','company','service','timeline','budget','message','priority','stage','due','notes'];
  fputcsv($out,$columns,',','"','');
  foreach(query('SELECT '.implode(',',$columns).' FROM leads ORDER BY id DESC') as $row){
   fputcsv($out,array_map(function($v){return preg_match('/^\s*[=@+\-\t\r]/u',$v)?"'".$v:$v;},array_values($row)),',','"','');
  }
  exit;
 }
 go();
}
$setup=isset($_GET['settings'])||$first;
if($logged&&!$first&&isset($_GET['preview']))cmsPreview();
$inbox=isset($_GET['inbox'])||isset($_GET['lead'])||isset($_GET['stage'])||isset($_GET['q']);
$tab=$setup?'settings':($inbox?'inbox':(cmsString('edit')==='site'?'site':'pages'));
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Website manager | SyncoForge Technologies</title><link rel="icon" href="../assets/mark.svg"><link rel="stylesheet" href="inbox.css"><link rel="stylesheet" href="editor.css"><script defer src="editor.js"></script></head>
<body><header><nav><a class="brand" href="./"><img src="../assets/mark.svg" alt="">SyncoForge</a>
<?php if($logged&&!$first):?>
<?php foreach(['pages'=>['?pages=1','Pages'],'site'=>['?edit=site','Site settings'],'inbox'=>['?inbox=1','Inbox'],'settings'=>['?settings=1','Settings']] as $key=>[$href,$label]):?>
<a class="<?=$tab===$key?'current':''?>" href="<?=$href?>"><?=$label?></a>
<?php endforeach;?><a href="/" target="_blank" rel="noopener">View site ↗</a><?php endif;?>
<?php if($logged):?><form method="post"><?=csrf()?><button name="action" value="logout" class="secondary">Sign out</button></form><?php endif;?></nav></header>
<main>
<?php if($flash):?><p class="flash" role="status"><?=h($flash)?></p><?php endif;?>
<?php if(!$logged):?>
<form method="post" class="panel narrow"><?=csrf()?><img class="login-icon" src="/assets/mark.svg" alt=""><small>SyncoForge Technologies</small><h1>Admin sign-in</h1><p>Manage website pages, branding and enquiries.</p>
<?php field('password','Admin password','','password','required autocomplete="current-password" autofocus');?> <button name="action" value="login">Sign in</button></form>
<?php elseif($setup):?>
<h1><?=$first?'Choose your password':'Studio settings'?></h1>
<div class="columns">
<?php if(!$first):?>
<section class="panel"><h2>Forge assistant</h2><p><?=aiReady()?'AI configured. Test the connection below.':'Local service guide active.'?></p>
<form method="post"><?=csrf()?>
<label><input type="checkbox" name="ai" <?=pref('ai','1')==='1'?'checked':''?>> Offer optional OpenAI replies</label>
<?php field('key','OpenAI API key'.(aiKey()?' · stored, leave blank to keep it':''),'','password','autocomplete="off"');?>
<?php if(aiKey()&&!getenv('OPENAI_API_KEY')):?><label><input type="checkbox" name="removeKey"> Remove stored key</label><?php endif;?>
<?php field('model','Model',pref('model','gpt-5-mini'),'text','required');field('quota','Daily AI request cap',pref('quota','60'),'number','min="1" max="5000" required');?>
<p>The daily limit counts requests across the site. Provider charges depend on usage. Recent messages go to OpenAI only when a visitor selects AI replies.</p>
<h2>Notifications</h2><label><input type="checkbox" name="alerts" <?=pref('alerts')==='1'?'checked':''?>> Email the studio for new enquiries</label>
<?php field('alertEmail','Studio email',pref('alertEmail',sfValues('site',sfPublished($db))['email']),'email');?>
<p>Alerts use your hosting mail service. All enquiries stay available in the inbox even if an alert fails.</p>
<button name="action" value="settings">Save settings</button></form>
<?php if(aiReady()):?><form method="post"><?=csrf()?><button class="secondary" name="action" value="test">Test AI connection</button><p>Sends one short test request to OpenAI.</p></form><?php endif;?></section>
<?php endif;?>
<form class="panel" method="post"><?=csrf()?><h2><?=$first?'Complete first sign-in':'Change password'?></h2><p>Use a unique password of 14 to 70 characters.</p>
<?php field('current',$first?'First sign-in password':'Current password','','password','required autocomplete="current-password"');field('newpass','New password','','password','minlength="14" maxlength="70" required autocomplete="new-password"');field('again','Confirm password','','password','required autocomplete="new-password"');?>
<button name="action" value="password">Update password</button></form>
</div>
<?php elseif(isset($_GET['edit'])):cmsEdit(cmsString('edit'));?>
<?php elseif(!$inbox):cmsList();?>
<?php elseif(isset($_GET['lead'])):
 $lead=query('SELECT * FROM leads WHERE id=?',[(int)$_GET['lead']])->fetch();
 if(!$lead):?><p>Enquiry not found. <a href="?inbox=1">Back to inbox</a></p>
 <?php else:
 $tel=preg_replace('/\D/','',$lead['phone']);if(strlen($tel)===10)$tel='91'.$tel;
 $reply='Hello '.$lead['name'].', thank you for contacting SyncoForge Technologies about '.$lead['service'].'. Could we arrange a short call to discuss your project?';
 ?>
<a href="?inbox=1">All enquiries</a><h1><?=h($lead['name'])?></h1><div class="columns"><div class="panel"><small><?=h($lead['ref'])?> · <?=h($lead['created'])?> IST</small>
<h2><?=h($lead['service'])?></h2><p class="copy"><?=h($lead['message'])?></p>
<?php foreach(['company','email','phone','timeline','priority','budget'] as $k)if($lead[$k]!==''):?><p><b><?=ucfirst($k)?></b> <?=h($lead[$k])?></p><?php endif;?>
<div class="actions"><a class="btn" href="mailto:<?=h($lead['email'])?>?subject=<?=rawurlencode('SyncoForge enquiry '.$lead['ref'])?>&amp;body=<?=rawurlencode($reply)?>">Email draft</a>
<?php if(strlen($tel)>=9&&strlen($tel)<=15):?><a target="_blank" rel="noopener" class="btn" href="https://wa.me/<?=$tel?>?text=<?=rawurlencode($reply)?>">WhatsApp draft</a><?php endif;?></div>
<p><?=$lead['notified']?'Alert accepted by the hosting mail service.':'No email alert recorded.'?></p></div>
<form class="panel" method="post"><?=csrf()?><input type="hidden" name="id" value="<?=$lead['id']?>"><h2>Follow-up</h2>
<label>Stage<select name="stage"><?php foreach($stages as $st):?><option <?=$st===$lead['stage']?'selected':''?>><?=$st?></option><?php endforeach;?></select></label>
<?php field('due','Follow-up date',$lead['due'],'date','required');?>
<label>Private notes<textarea name="notes" rows="6" maxlength="3000"><?=h($lead['notes'])?></textarea></label><button name="action" value="save">Save changes</button></form></div>
<?php endif;?>
<?php else:
 $stats=query("SELECT count(*) total, sum(stage='New') fresh, sum(stage NOT IN ('Won','Closed') AND due<=?) pending, sum(stage='Won') won FROM leads",[$today])->fetch();
 $f=is_string($_GET['stage']??null)?$_GET['stage']:'';
 $term=is_string($_GET['q']??null)?substr($_GET['q'],0,100):'';
 $where='WHERE 1';$args=[];
 if($term!==''){$where.=' AND (name LIKE ? OR company LIKE ? OR service LIKE ? OR email LIKE ? OR phone LIKE ? OR ref LIKE ?)';$args=array_fill(0,6,'%'.$term.'%');}
 if(in_array($f,$stages,true)){$where.=' AND stage=?';$args[]=$f;}
 if($f==='Due'){$where.=" AND stage NOT IN ('Won','Closed') AND due<=?";$args[]=$today;}
 $page=max(1,(int)($_GET['p']??1));$offset=($page-1)*30;
 $leads=query("SELECT * FROM leads $where ORDER BY id DESC LIMIT 31 OFFSET ".(int)$offset,$args)->fetchAll();
 ?>
<div class="head"><div><small>Sales dashboard · <?=$today?> IST</small><h1>Studio inbox</h1></div><form method="post"><?=csrf()?><button name="action" value="export" class="secondary">Export CSV</button></form></div>
<div class="metrics"><?php foreach([['All enquiries','total',''],['New','fresh','New'],['Follow-up due','pending','Due'],['Won','won','Won']] as [$label,$k,$v]):?><a href="?stage=<?=$v?>"><?=$label?><strong><?=(int)$stats[$k]?></strong></a><?php endforeach;?></div>
<form class="filters" method="get"><input type="hidden" name="inbox" value="1"><input name="q" aria-label="Search leads" placeholder="Search name, phone, service…" value="<?=h($term)?>"><select name="stage" aria-label="Filter by stage"><option value="">All stages</option><?php foreach(array_merge($stages,['Due']) as $st):?><option <?=$st===$f?'selected':''?>><?=$st?></option><?php endforeach;?></select><button>Filter</button><a href="?inbox=1">Clear</a></form>
<section class="panel list">
<?php if(!$leads):?><h2>No matching enquiries</h2><p>Website enquiries will appear here when visitors choose Send enquiry. WhatsApp and email drafts stay in the visitor’s app.</p><?php endif;?>
<?php foreach(array_slice($leads,0,30) as $l):?><a class="row" href="?lead=<?=$l['id']?>"><div><strong><?=h($l['name'])?></strong><small><?=h($l['ref'])?></small></div><div><?=h($l['service'])?><small><?=h($l['timeline'])?></small></div><div><?=h($l['stage'])?><small><?=h($l['priority'])?> priority</small></div>
<div><?=h($l['due'])?><small><?=($l['due']<=$today&&!in_array($l['stage'],['Closed','Won']))?'Follow-up due':'Follow-up'?></small></div></a><?php endforeach;?></section>
<div class="actions"><?php foreach([-1=>'Previous',1=>'Next'] as $off=>$label)if(($off===-1&&$page>1)||($off===1&&count($leads)>30)):?><a href="?<?=h(http_build_query(['p'=>$page+$off,'stage'=>$f,'q'=>$term]))?>"><?=$label?></a><?php endif;?></div>
<?php endif;?></main></body></html>
