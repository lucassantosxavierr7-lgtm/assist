<?php
require_once __DIR__.'/private/bootstrap.php';
// Compartilha o mesmo ponto de acesso e cookie do login para os uploads.
if(isset($_GET['depo_action'])){$_GET['action']=$_GET['depo_action'];require __DIR__.'/depoimentos.php';exit;}
try{
 $action=$_GET['action']??'catalog';$db=db();
 if($action==='catalog'){$row=$db->query('SELECT payload,version FROM nato_catalog WHERE id=1')->fetch(PDO::FETCH_ASSOC);if(!$row)out(['error'=>'Execute instalar.php.'],503);$catalog=json_decode($row['payload']);if(!is_object($catalog)||!is_array($catalog->brands??null))out(['error'=>'O catálogo salvo está inválido.'],500);foreach($catalog->brands as $brand){foreach(($brand->models??[]) as $model){$model->prices=(object)($model->prices??[]);}}out(['catalog'=>$catalog,'version'=>(int)$row['version']]);}
 if($action==='session'){if(!empty($_SESSION['admin'])&&time()-($_SESSION['last']??0)>3600)session_unset();out(['logged'=>!empty($_SESSION['admin']),'csrf'=>csrf()]);}
 if($_SERVER['REQUEST_METHOD']!=='POST')out(['error'=>'Método inválido.'],405);
 $d=body();token($d);
 if($action==='login'){
  $key=hash('sha256',$_SERVER['REMOTE_ADDR']??'unknown');
  $db->prepare('INSERT IGNORE INTO nato_attempts (ip,attempts,updated) VALUES (?,0,0)')->execute([$key]);
  $db->beginTransaction();$q=$db->prepare('SELECT * FROM nato_attempts WHERE ip=? FOR UPDATE');$q->execute([$key]);$a=$q->fetch(PDO::FETCH_ASSOC);
  if(time()-(int)$a['updated']>=900){$a['attempts']=0;}
  if((int)$a['attempts']>=8){$db->commit();out(['error'=>'Muitas tentativas. Aguarde 15 minutos.'],429);}
  $q=$db->prepare('SELECT id,password FROM nato_admin WHERE username=?');$q->execute([trim($d['username']??'')]);$u=$q->fetch(PDO::FETCH_ASSOC);
  if(!$u || !password_verify($d['password']??'',$u['password'])){$db->prepare('UPDATE nato_attempts SET attempts=?,updated=? WHERE ip=?')->execute([(int)$a['attempts']+1,time(),$key]);$db->commit();out(['error'=>'Usuário ou senha incorretos.'],401);}
  $db->prepare('UPDATE nato_attempts SET attempts=0,updated=0 WHERE ip=?')->execute([$key]);$db->commit();session_regenerate_id(true);$_SESSION['admin']=(int)$u['id'];$_SESSION['last']=time();out(['ok'=>true]);
 }
 guard();
 if($action==='logout'){session_unset();session_destroy();out(['ok'=>true]);}
 if($action==='password'){if(strlen($d['password']??'')<12)out(['error'=>'Use pelo menos 12 caracteres.'],400);$q=$db->prepare('SELECT password FROM nato_admin WHERE id=?');$q->execute([$_SESSION['admin']]);if(!password_verify($d['current']??'',$q->fetchColumn()))out(['error'=>'Senha atual incorreta.'],400);$db->prepare('UPDATE nato_admin SET password=? WHERE id=?')->execute([password_hash($d['password'],PASSWORD_DEFAULT),$_SESSION['admin']]);session_regenerate_id(true);out(['ok'=>true]);}
 if($action==='save'){
  $c=$d['catalog']??null;
  if(!is_array($c)||!isset($c['settings'],$c['brands'],$c['services'])||!is_array($c['brands'])||!is_array($c['services']))out(['error'=>'Catálogo inválido.'],400);
  if(count($c['brands'])>100||count($c['services'])>30)out(['error'=>'Limite de cadastro excedido.'],400);
  $s=$c['settings'];foreach(['name','subtitle','description','phone'] as $k){if(!is_string($s[$k]??null)||strlen($s[$k])>2000)out(['error'=>'Configuração inválida.'],400);}
  if(!preg_match('/^[0-9]{10,15}$/',$s['whatsapp']??''))out(['error'=>'WhatsApp deve conter DDI, DDD e número, apenas dígitos.'],400);
  $ids=[];foreach($c['services'] as $v){if(!preg_match('/^[a-zA-Z0-9_-]{1,60}$/',$v['id']??'')||in_array($v['id'],$ids,true)||!is_string($v['name']??null)||trim($v['name'])===''||strlen($v['name'])>150||!is_string($v['description']??null)||strlen($v['description'])>2000)out(['error'=>'Serviço inválido ou repetido.'],400);$ids[]=$v['id'];}
  $bids=[];$mids=[];foreach($c['brands'] as $b){if(!preg_match('/^[a-zA-Z0-9_-]{1,60}$/',$b['id']??'')||in_array($b['id'],$bids,true)||!is_string($b['name']??null)||trim($b['name'])===''||strlen($b['name'])>150||!is_array($b['models']??null)||count($b['models'])>500)out(['error'=>'Marca inválida.'],400);$bids[]=$b['id'];foreach($b['models'] as $m){if(!preg_match('/^[a-zA-Z0-9_-]{1,60}$/',$m['id']??'')||in_array($m['id'],$mids,true)||!is_string($m['name']??null)||trim($m['name'])===''||strlen($m['name'])>150||!is_array($m['prices']??null))out(['error'=>'Modelo inválido.'],400);$mids[]=$m['id'];foreach($m['prices'] as $sid=>$v){if(!in_array($sid,$ids,true)||!is_numeric($v)||$v<0||$v>100000)out(['error'=>'Preço inválido.'],400);}}}
  foreach($c['brands'] as &$brand){foreach($brand['models'] as &$model){$model['prices']=(object)$model['prices'];}unset($model);}unset($brand);
  $q=$db->prepare('UPDATE nato_catalog SET payload=?,version=version+1 WHERE id=1 AND version=?');$q->execute([json_encode($c,JSON_UNESCAPED_UNICODE),(int)($d['version']??0)]);if(!$q->rowCount())out(['error'=>'O catálogo foi alterado em outra aba. Recarregue antes de editar.'],409);out(['ok'=>true,'version'=>(int)$d['version']+1]);
 }
 out(['error'=>'Ação não encontrada.'],404);
}catch(Throwable $e){if(isset($db)&&$db->inTransaction())$db->rollBack();out(['error'=>'Não foi possível concluir. Confira a instalação e tente novamente.'],500);}
