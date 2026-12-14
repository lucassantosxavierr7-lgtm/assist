<?php
require_once __DIR__.'/private/members.php';
session_write_close();
if($_SERVER['REQUEST_METHOD']!=='POST')out(['ok'=>false],405);
if((int)($_SERVER['CONTENT_LENGTH']??0)>1000000)out(['ok'=>false],413);
try{
 $raw=file_get_contents('php://input',false,null,0,1000001);if(strlen($raw)>1000000)out(['ok'=>false],413);$data=json_decode($raw,true);if(!is_array($data))out(['ok'=>false],400);
 $orderNsu=$_GET['order']??'';if(!is_string($orderNsu)||!preg_match('/^nato_[a-f0-9]{32}$/D',$orderNsu))out(['ok'=>false],400);
 $db=db();$order=mp_find($db,$orderNsu);if(!mp_order_token($order,$_GET['token']??'','hook_token'))out(['ok'=>false],403);
 if(($data['order_nsu']??null)!==$orderNsu)out(['ok'=>false],400);
 if(!mp_confirm($db,$orderNsu,$data['transaction_nsu']??null,$data['invoice_slug']??null))out(['ok'=>false,'confirmed'=>false],400);
 out(['ok'=>true],200);
}catch(Throwable $e){out(['ok'=>false,'error'=>'Confirmação não concluída.'],400);}
