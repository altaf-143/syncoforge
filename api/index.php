<?php
declare(strict_types=1);
define('SF_API',true);
header('Content-Type: application/json; charset=utf-8');
require __DIR__.'/core.php';
function respond(array $payload,int $status=200):never{
 http_response_code($status);echo json_encode(['ok'=>$status<300]+$payload,JSON_INVALID_UTF8_SUBSTITUTE);exit;
}
function fail(string $msg,int $status=400):never{respond(['error'=>$msg],$status);}
if($_SERVER['REQUEST_METHOD']==='GET')respond(['token'=>$_SESSION['csrf'],'inbox'=>true,'ai'=>aiReady()]);
if($_SERVER['REQUEST_METHOD']!=='POST'||!csrfOk($_SERVER['HTTP_X_FORGE']??''))fail('Refresh this page and try again.',403);
if(!str_starts_with($_SERVER['CONTENT_TYPE']??'','application/json'))fail('Use JSON.',415);
session_write_close();
$body=file_get_contents('php://input',false,null,0,20001);
if(strlen($body)>20000)fail('Please shorten your message.',413);
$req=json_decode($body,true);
if(!is_array($req))fail('Check the submitted fields.');
if(($req['action']??'')==='chat'){
 if(!aiReady())fail('The service guide is available.',503);
 if(limited('chat',12,600)||limited('day',(int)pref('quota','60'),86400,true))fail('Chat limit reached.',429);
 $answer=studioAnswer(is_array($req['messages']??null)?$req['messages']:[],(string)($req['page']??'/'));
 if(!$answer)fail('AI is temporarily unavailable.',503);
 respond(['answer'=>$answer]);
}
if(($req['action']??'')!=='enquiry')fail('Unsupported action.');
if(limited('lead',8,900)||limited('total',250,3600,true))fail('Please wait before trying again.',429);
$d=$req['data']??null;
if(!is_array($d)||!empty($d['verification']))fail('Please check the form.');
$clean=[];
foreach(['name'=>100,'email'=>100,'company'=>100,'phone'=>100,'service'=>90,'timeline'=>80,'budget'=>100,'message'=>2000] as $key=>$max){
 $s=$d[$key]??'';
 if(!is_string($s)||(function_exists('mb_strlen')?mb_strlen($s):strlen($s)/4)>$max)fail('Check the length of the '.$key.' field.');
 $clean[$key]=trim(str_replace("\0",'',$s));
}
$names=array_column(serviceData()['services'],'name');
if(!$clean['name']||!$clean['message']||!filter_var($clean['email'],FILTER_VALIDATE_EMAIL))fail('Enter a name, valid email and project details.');
if(!in_array($clean['service'],array_merge($names,['Multiple services','Help me choose']),true)||!in_array($clean['timeline'],['As soon as possible','Within one month','Within three months','Still planning'],true))fail('Choose a service and timeline.');
if($clean['service']==='Multiple services'&&is_array($d['selection']??null)){
 $selected=array_intersect($names,array_filter($d['selection'],'is_string'));
 if($selected)$clean['service']=implode(', ',$selected);
}
$dedup=hash('sha256',json_encode($clean).intdiv(time(),600));
$priority=match($clean['timeline']){'As soon as possible'=>'High','Still planning'=>'Planning',default=>'Normal'};
$due=date('Y-m-d',strtotime(match($priority){'High'=>'today','Planning'=>'+5 days',default=>'+1 day'}));
$ref='SF-'.strtoupper(bin2hex(random_bytes(5)));
$q=query('INSERT OR IGNORE INTO leads(ref,created,name,email,company,phone,service,timeline,budget,message,priority,due,dedup) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?)',array_merge([$ref,date('Y-m-d H:i:s')],array_values($clean),[$priority,$due,$dedup]));
if($q->rowCount()===0){
 $ref=query('SELECT ref FROM leads WHERE dedup=?',[$dedup])->fetchColumn();
 if(!$ref)fail('Please try again.',503);
}else if(officeAlert($ref,$priority))query('UPDATE leads SET notified=1 WHERE ref=?',[$ref]);
respond(['reference'=>$ref]);

