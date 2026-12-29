<?php
declare(strict_types=1);
if(realpath($_SERVER['SCRIPT_FILENAME']??'')===__FILE__){http_response_code(404);exit;}
ini_set('display_errors','0');
function sfPath(bool $create=false):?string{
 $root=realpath($_SERVER['DOCUMENT_ROOT']??dirname(__DIR__))?:dirname(__DIR__);
 $dir=getenv('SYNCOFORGE_DATA_DIR')?:dirname($root).'/.syncoforge-inbox';
 if(!@is_dir($dir)&&(!$create||(!@mkdir($dir,0700,true)&&!@is_dir($dir))))return null;
 $dir=@realpath($dir);
 if(!$dir||str_starts_with($dir.'/',$root.'/')||($create&&!is_writable($dir)))return null;
 return $dir.'/studio.sqlite';
}
function sfCatalog():array{
 static $catalog;
 return $catalog??=json_decode(require __DIR__.'/content.php',true,32,JSON_THROW_ON_ERROR);
}
function sfConnect():?PDO{
 $path=sfPath();
 if(!$path||!is_file($path))return null;
 $conn=new PDO('sqlite:'.$path,null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
 $conn->exec('PRAGMA busy_timeout=3500; PRAGMA query_only=ON');
 return $conn;
}
function sfText(string $s):string{return htmlspecialchars($s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function sfJson(mixed $o):string{
 return json_encode($o,JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE|JSON_THROW_ON_ERROR);
}
function sfPublished(?PDO $conn=null,?string $preview=null):array{
 $overrides=[];
 try{
  $conn??=sfConnect();
  if(!$conn)return [];
  $stmt=$conn->query('SELECT scope,live FROM pages');
  foreach($stmt as $row)$overrides[$row['scope']]=json_decode($row['live'],true)?:[];
  if($preview!==null){
   $q=$conn->prepare('SELECT draft FROM pages WHERE scope=?');
   $q->execute([$preview]);$draft=$q->fetchColumn();
   if(is_string($draft))$overrides[$preview]=json_decode($draft,true)?:[];
  }
 }catch(Throwable $e){
  if($preview!==null)throw $e;
  return [];
 }
 return $overrides;
}
function sfValues(string $scope,array $changes):array{
 $merged=[];
 foreach(sfCatalog()['schema'][$scope] as $key=>$def)$merged[$key]=$changes[$scope][$key]??$def['value'];
 return $merged;
}
function sfConfig(array $changes):array{
 $c=sfCatalog();$profile=sfValues('site',$changes);
 $studio=$c['studio'];
 $company=&$studio['company'];
 foreach(['phone','dial','email','location','founder','managingDirector'] as $k)$company[$k]=$profile[$k];
 $social=[];
 foreach($company['socials'] as $i=>$pair)if($profile['social'.$i]!=='')$social[]=[$pair[0],$profile['social'.$i]];
 $company['socials']=$social;
 $get=static function(string $s)use($changes,$c):string{
  if(!isset($c['where'][$s]))return $s;
  [$page,$field]=$c['where'][$s];
  return $changes[$page][$field]??$s;
 };
 $services=$c['services'];
 foreach($services as $i=>$service){
  $id='services_'.$service['id'];
  $item=sfValues($id,$changes);
  $services[$i]['name']=$item['head'];$services[$i]['intro']=$item['intro'];
  $studio['services'][$i]=['name'=>$item['head'],'details'=>$item['intro']];
  $offers=[];
  foreach($c['schema'][$id] as $k=>$def)if($def['label']==='Heading')$offers[]=[$item[$k]];
  if($offers)$services[$i]['offer']=$offers;
 }
 foreach($studio['projects'] as $i=>$p){
  $studio['projects'][$i]['name']=$get($p['name']);
  $studio['projects'][$i]['brief']=$get($p['brief']);
 }
 $directory=$c['directory'];
 foreach($directory as $i=>$group)foreach($group[1] as $j=>$item)$directory[$i][1][$j][1]=$get($item[1]);
 return ['studio'=>$studio,'client'=>['company'=>$company,'services'=>$services,'directory'=>$directory]];
}
function sfRender(string $key,?string $preview=null,?PDO $conn=null):void{
 $c=sfCatalog();if(!isset($c['pages'][$key])){http_response_code(404);exit;}
 if($key==='missing'&&$preview===null)http_response_code(404);
 header('Content-Type: text/html; charset=UTF-8');
 header('Cache-Control: no-store, max-age=0');
 header('X-Content-Type-Options: nosniff');
 if($preview!==null){
  header("Content-Security-Policy: default-src 'self'; script-src 'self' 'unsafe-inline'; style-src 'self' 'unsafe-inline'; img-src 'self' data:; frame-ancestors 'none'; object-src 'none'; base-uri 'self'; form-action 'none'");
  header('X-Robots-Tag: noindex, nofollow');
 }
 $changes=sfPublished($conn,$preview);
 $profile=sfValues('site',$changes);
 $public=sfConfig($changes)['client'];
 $view=require __DIR__.'/views/'.$key.'.php';
 $tel='+'.preg_replace('/\D/','',$profile['phone']);
 $org=['@context'=>'https://schema.org','@type'=>'Organization','name'=>'SyncoForge Technologies','email'=>$profile['email'],'telephone'=>$tel,'address'=>$profile['location'],'founder'=>['@type'=>'Person','name'=>$profile['founder']]];
 $notice=sfText($profile['notice']);$banner='';
 if($notice!==''){
  if($profile['noticeLink']!=='')$notice='<a href="'.sfText($profile['noticeLink']).'">'.$notice.' ↗</a>';
  $banner='<aside class="sf-notice">'.$notice.'</aside>';
 }
 foreach($profile as $name=>$val){
  if(str_starts_with($name,'social')&&$val==='')$view=preg_replace('~<a href="@@site\.'.$name.'@@"[^>]*>[^<]*</a>~','',$view);
 }
 if($profile['logo']!=='/assets/mark.svg')$view=str_replace(['<body ','type="image/svg+xml"'],['<body data-custom-logo ',''],$view);
 if($preview!==null){
  $view=str_replace('<meta name="studio-api" content="/api/index.php">','',$view);
  $view=str_replace('</body>','<div class="sf-preview">Private preview · <a href="/admin/?edit='.sfText($preview).'">Back to editor</a></div></body>',$view);
 }
 $special=['runtime'=>'<script id="sf-data" type="application/json">'.sfJson($public).'</script>','org'=>'<script type="application/ld+json">'.sfJson($org).'</script>','tel'=>$tel,'map'=>rawurlencode($profile['location']),'whatsmsg'=>rawurlencode($profile['waText']),'banner'=>$banner];
 $view=preg_replace_callback('~@@([a-zA-Z0-9._-]+)@@~',static function($m)use($special,$c,$changes){
  $id=$m[1];if(isset($special[$id]))return $special[$id];
  $encoded=str_starts_with($id,'url.');if($encoded)$id=substr($id,4);
  [$scope,$field]=explode('.',$id,2);
  $def=$c['schema'][$scope][$field];$value=$changes[$scope][$field]??$def['value'];
  if($field==='seotitle'&&!isset($changes[$scope]['seotitle'])&&isset($changes[$scope]['head']))$value=str_replace($c['schema'][$scope]['head']['value'],$changes[$scope]['head'],$value);
  if($encoded)return rawurlencode($value);
  if($def['kind']==='area'&&$scope!=='site'&&$field!=='seodescription')return nl2br(sfText($value),false);
  return sfText($value);
 },$view);
 echo $view;
}
