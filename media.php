<?php
declare(strict_types=1);
require __DIR__.'/api/render.php';
$id=$_GET['id']??null;
if(!is_string($id)||!preg_match('/^[a-f0-9]{32}$/D',$id)){http_response_code(404);exit;}
try{
 $db=sfConnect();
 if(!$db)throw new RuntimeException();
 $q=$db->prepare('SELECT mime,bytes FROM media WHERE id=?');
 $q->execute([$id]);$row=$q->fetch();
 if(!$row||!in_array($row['mime'],['image/png','image/webp','image/jpeg'],true))throw new RuntimeException();
 header('Content-Type: '.$row['mime']);
 header('X-Content-Type-Options: nosniff');
 header('Content-Security-Policy: default-src \'none\'; sandbox');
 header('Cache-Control: public, max-age=31536000, immutable');
 header('Content-Length: '.strlen($row['bytes']));
 echo $row['bytes'];
}catch(Throwable $e){http_response_code(404);}
