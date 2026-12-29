<?php
declare(strict_types=1);
if(!defined('SF_ADMIN')){http_response_code(404);exit;}
function cmsSchema(string $id):array{return sfCatalog()['schema'][$id]??[];}
function cmsPage(string $scope):array{
 return query('SELECT * FROM pages WHERE scope=?',[$scope])->fetch()?:['scope'=>$scope,'live'=>'{}','draft'=>null,'rev'=>0,'changed'=>'','published'=>''];
}
function cmsString(string $k):string{return is_string($_GET[$k]??null)?trim($_GET[$k]):'';}
function cmsMedia():array{
 $list=[];
 foreach(query('SELECT id,label FROM media ORDER BY rowid DESC') as $row)$list['/media.php?id='.$row['id']]=$row['label'];
 foreach(sfCatalog()['media'] as $path)$list[$path]=ucwords(str_replace('-',' ',pathinfo($path,PATHINFO_FILENAME)));
 return $list;
}
function cmsUpload():array{
 $f=$_FILES['file']??null;
 if(!$f||($f['error']??-1)!==UPLOAD_ERR_OK||!is_uploaded_file($f['tmp_name'])||$f['size']>2097152)throw new InvalidArgumentException('Choose a JPEG, PNG or WebP file of at most 2 MB.');
 $info=@getimagesize($f['tmp_name']);
 if(!$info||!in_array($info['mime'],['image/png','image/jpeg','image/webp'],true)||max($info[0],$info[1])>6000||$info[0]*$info[1]>20000000)throw new InvalidArgumentException('Check the image format and dimensions. Use up to 6000 pixels per side and 20 megapixels.');
 $id=bin2hex(random_bytes(16));
 $label=preg_replace('~[^\p{L}\p{N}\-._ ]~u','',basename($f['name']))?:'Uploaded image';
 $label=function_exists('mb_substr')?mb_substr($label,0,70):substr($label,0,70);
 global $db;
 $q=$db->prepare('INSERT INTO media(id,label,mime,bytes) VALUES(?,?,?,?)');
 $q->bindValue(1,$id);$q->bindValue(2,$label);$q->bindValue(3,$info['mime']);$q->bindValue(4,file_get_contents($f['tmp_name']),PDO::PARAM_LOB);
 $q->execute();
 return ['src'=>'/media.php?id='.$id,'label'=>$label];
}
function cmsValidate(string $scope):array{
 $schema=cmsSchema($scope);$values=$_POST['v']??[];
 if(!is_array($values)||array_diff_key($schema,$values)||!isset($_POST['complete']))throw new InvalidArgumentException('Some fields were missing. Please reload the editor.');
 $media=cmsMedia();$edited=[];
 foreach($schema as $key=>$s){
  if(!is_string($values[$key]))throw new InvalidArgumentException('Select one value per field.');
  $v=trim(str_replace(["\0","\r\n"],['',"\n"],$values[$key]));
  $len=function_exists('mb_strlen')?mb_strlen($v):preg_match_all('/./us',$v);
  if(($v===''&&!$s['opt'])||$len>$s['limit'])throw new InvalidArgumentException('Please review the field “'.$s['label'].'”.');
  if($v!=='')switch($s['kind']){
   case 'email':
    if(!filter_var($v,FILTER_VALIDATE_EMAIL)||strpbrk($v,"?#%")!==false)throw new InvalidArgumentException('Check the email address.');
    break;
   case 'tel':
   case 'whatsapp':
    $digits=preg_replace('/\D/','',$v);
    if(!preg_match('~^\+?[0-9 ()-]+$~D',$v)||!preg_match('/^[1-9][0-9]{7,14}$/D',$digits))throw new InvalidArgumentException('Use a phone number with country code, for example +91 98765 43210.');
    if($s['kind']==='whatsapp')$v=$digits;
    break;
   case 'link':
    if(!filter_var($v,FILTER_VALIDATE_URL)||!in_array(strtolower(parse_url($v,PHP_URL_SCHEME)?:''),['https','http'],true)||preg_match('~[\x00-\x20\\\\]~',$v))throw new InvalidArgumentException('Use a full web address beginning with https:// for “'.$s['label'].'”.');
    break;
   case 'image':if(!isset($media[$v]))throw new InvalidArgumentException('Choose a picture in the image library.');break;
   case 'theme':if(!in_array($v,['light','dark'],true))throw new InvalidArgumentException('Select light or dark.');break;
  }
  if($v!==$s['value'])$edited[$key]=$v;
 }
 if(str_starts_with($scope,'services_')){
  global $db;
  $live=sfPublished($db);
  $live[$scope]=$edited;
  $used=['multiple services','help me choose'];
  foreach(sfConfig($live)['studio']['services'] as $svc){
   $name=strtolower($svc['name']);
   if(in_array($name,$used,true))throw new InvalidArgumentException('Each service needs a different name.');
   $used[]=$name;
  }
 }
 return $edited;
}
function cmsProcess(string $action):void{
 global $db;
 if($action==='upload'){
  header('Content-Type: application/json');try{echo sfJson(cmsUpload());}catch(InvalidArgumentException $e){http_response_code(422);echo sfJson(['error'=>$e->getMessage()]);}
  exit;
 }
 if(!in_array($action,['draft','preview','publish','discard','restore','original'],true))return;
 $scope=postval('scope');
 if(!cmsSchema($scope))go('?pages=1','Choose a page to update.');
 $return='?edit='.$scope;
 $db->exec('BEGIN IMMEDIATE');
 try{
  $row=cmsPage($scope);
  if((string)$row['rev']!==postval('rev'))throw new InvalidArgumentException('A newer edit exists. Reload this page and review the latest version.');
  $live=$row['live'];$draft=$row['draft'];$pub=$row['published'];$now=date('Y-m-d H:i:s');
  if($action==='discard'){$draft=null;$msg='Draft discarded. Published content is unchanged.';}
  elseif($action==='restore'){
   $draft=query('SELECT content FROM history WHERE scope=? AND id=?',[$scope,(int)postval('record')])->fetchColumn();
   if(!is_string($draft))throw new InvalidArgumentException('This revision is unavailable.');
   $msg='Previous version loaded as a draft. Review it before publishing.';
  }
  elseif($action==='original'){
   $draft='{}';$msg='Original content loaded as a draft. Review it before publishing.';
  }
  else{
   $draft=sfJson((object)cmsValidate($scope));
   $msg='Draft saved. Your public website is unchanged.';
   if($action==='publish'){
    if($live!==$draft){
     query('INSERT INTO history(scope,content,saved) VALUES(?,?,?)',[$scope,$live,$pub?:'Original content']);
     query('DELETE FROM history WHERE scope=? AND id NOT IN (SELECT id FROM history WHERE scope=? ORDER BY id DESC LIMIT 10)',[$scope,$scope]);
    }
    $live=$draft;$draft=null;$pub=$now;$msg='Published. Your website is updated.';
   }
  }
  query('INSERT INTO pages(scope,live,draft,rev,changed,published) VALUES(?,?,?,?,?,?) ON CONFLICT(scope) DO UPDATE SET live=excluded.live,draft=excluded.draft,rev=excluded.rev,changed=excluded.changed,published=excluded.published',[$scope,$live,$draft,(int)$row['rev']+1,$now,$pub]);
  $db->exec('COMMIT');
 }catch(InvalidArgumentException $e){
  $db->exec('ROLLBACK');go($return,$e->getMessage());
 }catch(Throwable $e){$db->exec('ROLLBACK');throw $e;}
 if($action==='preview')go('?preview='.$scope);
 go($return,$msg);
}
function cmsPreview():never{
 global $db;
 $scope=cmsString('preview');
 if(!cmsSchema($scope))go('?pages=1');
 session_write_close();
 sfRender($scope==='site'?'home':$scope,$scope,$db);exit;
}
function cmsGuard(string $scope,int $rev):string{
 return csrf().'<input type="hidden" name="scope" value="'.h($scope).'"><input type="hidden" name="rev" value="'.$rev.'">';
}
function cmsList():void{
 $cat=sfCatalog();$pages=$cat['pages'];$state=[];$drafts=0;
 foreach(query('SELECT scope,draft IS NOT NULL pending,published,changed,live FROM pages') as $r){$state[$r['scope']]=$r;$drafts+=(int)$r['pending'];}
 $fresh=query("SELECT count(*) FROM leads WHERE stage='New'")->fetchColumn();
 $priority=['home','about','contact','services','projects','blog','gallery','industries','planner','lab','faq','process','work','privacy','sitemap','missing'];
 uksort($pages,static function($a,$b)use($priority){
  $ai=array_search($a,$priority,true);$bi=array_search($b,$priority,true);
  if($ai!==false||$bi!==false)return ($ai===false?99:$ai)<=>($bi===false?99:$bi);
  return strcmp($a,$b);
 });
 ?>
 <section class="dashhero"><div><small>SyncoForge Technologies</small><h1>Website manager</h1>
 <p>Update the website, preview a draft or follow up with a new client.</p>
 <div class="actions"><a class="btn" href="?edit=home">Edit homepage</a><a class="btn subtle" href="?edit=site">Contact &amp; branding</a></div></div>
 <img src="/assets/forge-night.webp" alt=""></section>
 <div class="highlights"><a href="#directory"><b><?=count($pages)?></b> Website pages</a><a href="?inbox=1"><b><?=(int)$fresh?></b> New enquiries</a><a href="?settings=1"><b class="point"></b><?=aiReady()?'AI enabled':'Service guide'?></a></div>
 <div class="head" id="directory"><h2>Pages</h2><div class="actions pagefilters"><input id="filter" type="search" aria-label="Search pages" placeholder="Find a page…"><select id="section" aria-label="Filter pages"><option value="">All sections</option><option value="Draft">Drafts (<?=$drafts?>)</option><?php foreach(['Main pages','Services','Projects','Industries','Insights','Settings'] as $s):?><option><?=h($s)?></option><?php endforeach;?></select></div></div>
 <section class="panel page-list"><div class="labels"><span>Page</span><span>Section</span><span>Status</span><span></span></div>
 <?php $pages=['site'=>['label'=>'Site settings','url'=>'Branding, phone, WhatsApp and social profiles','group'=>'Settings']]+$pages;
 foreach($pages as $id=>$page):
  $stateRow=$state[$id]??[];$draft=!empty($stateRow['pending']);$label=json_decode($stateRow['live']??'{}',true)['head']??$page['label'];
 ?>
 <a data-page data-section="<?=h($page['group'])?>" data-draft="<?=$draft?1:0?>" class="pageline" href="?edit=<?=h($id)?>"><span><strong><?=h($label)?></strong><small><?=h($page['url'])?></small></span><span><?=h($page['group'])?></span><span class="badge <?=$draft?'amber':''?>"><?=$draft?'Draft saved':($id==='site'?'Active':'Published')?></span><span class="edit-link">Edit ↗</span></a>
 <?php endforeach;?><p id="noresult" hidden>No matching pages. Try another section or search word.</p>
 </section>
 <?php
}
function cmsField(string $key,array $f,string $value,array $images):void{
 $label=$f['label'];$name='v['.$key.']';$kind=$f['kind'];
 $attrs='name="'.h($name).'" id="v-'.h($key).'" maxlength="'.(int)$f['limit'].'" '.($f['opt']?'':'required');
 if($kind==='image'){
 ?>
 <div class="asset-row" data-asset><img loading="lazy" alt="" src="<?=h($value)?>"><div><label for="v-<?=h($key)?>"><?=h($label)?></label>
 <select <?=$attrs?> aria-label="<?=h($label)?>">
 <?php foreach($images as $src=>$name):?><option value="<?=h($src)?>" <?=$src===$value?'selected':''?>><?=h($name)?></option><?php endforeach;?></select>
 <label class="upload">Upload image<input type="file" accept="image/jpeg,image/png,image/webp"></label><small class="filemsg" role="status"></small></div></div>
 <?php return;}
 ?>
 <div class="entry"><label for="v-<?=h($key)?>"><?=h($label)?><?=$f['opt']?' <small>Optional</small>':''?></label>
 <?php if($kind==='theme'):?><select <?=$attrs?>><option value="dark" <?=$value==='dark'?'selected':''?>>Midnight blue</option><option value="light" <?=$value==='light'?'selected':''?>>Light</option></select><small>Applies to visitors who haven’t chosen a theme.</small>
 <?php elseif($kind==='area'):?><textarea <?=$attrs?> rows="<?=min(10,max(3,2+(int)(strlen($value)/88)))?>"><?=h($value)?></textarea>
 <?php else:?><input type="<?=match($kind){'email'=>'email','link'=>'url','whatsapp','tel'=>'tel',default=>'text'}?>" <?=$attrs?> value="<?=h($value)?>">
 <?php endif;?>
 <?php if($key==='dial'):?><small>Use the country code followed by the WhatsApp number.</small><?php endif;?>
 <?php if($key==='notice'):?><small>Leave blank to hide the announcement.</small><?php endif;?>
 </div>
 <?php
}
function cmsEdit(string $scope):void{
 $cat=sfCatalog();$schema=cmsSchema($scope);
 if(!$schema){echo '<p>Page not found. <a href="?pages=1">See all pages</a></p>';return;}
 $row=cmsPage($scope);$pending=$row['draft']!==null;
 $overrides=json_decode($row['draft']??$row['live'],true)?:[];
 $items=sfValues($scope,[$scope=>$overrides]);
 $guard=cmsGuard($scope,(int)$row['rev']);$page=$cat['pages'][$scope]??['label'=>'Site settings','url'=>'/','group'=>'Website'];
 $images=cmsMedia();$sections=[];
 foreach($schema as $key=>$def)$sections[$def['group']][$key]=$def;
 $order=['Hero','Overview','Page content','Questions & answers','Images','Search & sharing','Contact details','Appearance','Announcement bar','Buttons & chat','Social profiles'];
 $sections=array_replace(array_intersect_key(array_flip($order),$sections),$sections);
 $history=query('SELECT id,saved FROM history WHERE scope=? ORDER BY id DESC',[$scope])->fetchAll();
 ?>
 <a href="?pages=1">← All pages</a>
 <div class="head edit-head"><div><small><?=h($page['group'])?></small><h1><?=h($page['label'])?></h1></div>
 <a class="btn secondary" href="<?=h($page['url'])?>" target="_blank" rel="noopener">View website ↗</a></div>
 <form method="post" class="edit-form" id="editor"><?=$guard?>
 <div class="editorbar"><div><strong id="save-status" role="status"><?=$pending?'Saved draft':'Published version'?></strong><small><?=h($row['changed']?'Last update '.$row['changed'].' IST':'Original version')?></small></div>
 <div class="actions"><button class="secondary" name="action" value="draft">Save draft</button><button class="secondary" name="action" value="preview">Preview</button><button name="action" value="publish">Publish changes</button></div></div>
 <div class="editgrid"><aside><div class="panel shortcuts"><small>Jump to</small><?php foreach($sections as $title=>$fields):?><a href="#group-<?=key($fields)?>"><?=h($title)?></a><?php endforeach;?><a href="#versions">Version history</a></div>
 <p>Preview saves a private draft. Publish changes updates the live website.</p>
 <?php if($scope==='site'):?><p>Contact changes also update WhatsApp drafts, the assistant and footer. Set notification recipients separately in Settings.</p>
 <?php elseif(str_contains($scope,'_')):?><p>The title also updates matching menus and cards. The page address stays the same.</p>
 <?php else:?><p>Edit shared titles and introductions on their individual pages. Contact details and the logo are in Site settings.</p><?php endif;?>
 </aside><div class="sectionstack">
 <?php foreach($sections as $title=>$fields):?>
 <section class="panel fieldgroup" id="group-<?=key($fields)?>"><h2><?=h($title)?></h2>
 <?php if(isset($fields['logo'])||$title==='Images'):?><p>Choose an existing image or upload a JPEG, WebP or PNG up to 2 MB. Uploads have a public image link. Use artwork intended for visitors.</p><?php endif;?>
 <?php foreach($fields as $k=>$f)cmsField($k,$f,$items[$k],$images);?>
 </section>
 <?php endforeach;?></div></div>
 <input type="hidden" name="complete" value="1">
 </form>
 <section class="panel versions" id="versions"><h2>Version history</h2>
 <p>Load an earlier version as a draft. It replaces any saved draft for this page. Your published version stays online until you publish again.</p>
 <div class="actions">
 <?php if($pending):?><form method="post" data-guard="Discard this draft?"><?=$guard?><button name="action" value="discard" class="secondary">Discard draft</button></form><?php endif;?>
 <form method="post" data-guard="Load the original version into your draft?"><?=$guard?><button name="action" value="original" class="secondary">Load original</button></form></div>
 <?php foreach($history as $r):if($r['saved']==='Original content')continue;?><form method="post" data-guard="Load this version into your draft?" class="history"><?=$guard?><input type="hidden" name="record" value="<?=$r['id']?>"><span><?=h($r['saved'])?> IST</span><button name="action" value="restore" class="secondary">Load version</button></form><?php endforeach;?>
 </section>
 <?php
}
