<?php
ini_set('display_errors', '0');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
ini_set('session.gc_maxlifetime', '3600');
session_set_cookie_params(['path'=>'/','httponly'=>true,'secure'=>!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS']!=='off','samesite'=>'Strict']);
session_start();
function out($data,$status=200){http_response_code($status);header('Content-Type: application/json; charset=utf-8');header('Cache-Control: no-store');echo json_encode($data,JSON_UNESCAPED_UNICODE);exit;}
function db(){static $pdo;if($pdo)return $pdo;if(!file_exists(__DIR__.'/config.php'))out(['error'=>'Configure private/config.php e abra instalar.php.'],503);$c=require __DIR__.'/config.php';try{$pdo=new PDO('mysql:host='.$c['host'].';dbname='.$c['database'].';charset=utf8mb4',$c['username'],$c['password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);return $pdo;}catch(Throwable $e){out(['error'=>'Não foi possível acessar o banco. Confira private/config.php.'],503);}}
function csrf(){if(empty($_SESSION['csrf']))$_SESSION['csrf']=bin2hex(random_bytes(32));return $_SESSION['csrf'];}
function guard(){if(empty($_SESSION['admin']))out(['error'=>'Entre novamente.'],401);if(time()-($_SESSION['last']??0)>3600){session_unset();out(['error'=>'Sessão expirada.'],401);}$_SESSION['last']=time();}
function body(){if((int)($_SERVER['CONTENT_LENGTH']??0)>1000000)out(['error'=>'Conteúdo muito grande.'],413);$d=json_decode(file_get_contents('php://input'),true);if(!is_array($d))out(['error'=>'Dados inválidos.'],400);return $d;}
function token($d){if(!hash_equals(csrf(),$d['csrf']??''))out(['error'=>'Atualize a página e tente novamente.'],403);}
