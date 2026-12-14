<?php
require_once __DIR__.'/private/bootstrap.php';
const DEPO_LIMIT = 24;
const DEPO_BYTES = 10485760;
function depo_schema($db){$db->exec('CREATE TABLE IF NOT EXISTS nato_testimonials (id CHAR(32) PRIMARY KEY,image_path VARCHAR(120) NOT NULL,caption VARCHAR(160) NOT NULL DEFAULT "",sort_order INT NOT NULL DEFAULT 0,created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');}
function depo_items($db){return $db->query('SELECT id,image_path AS image,caption FROM nato_testimonials ORDER BY sort_order,created_at,id')->fetchAll(PDO::FETCH_ASSOC);}
function depo_caption($v){if(!is_string($v)||!preg_match('/^.{0,160}$/us',$v))out(['error'=>'Use uma legenda de até 160 caracteres.'],400);return trim($v);}
function depo_ini_bytes($v){$v=trim($v);$n=(float)$v;switch(strtolower(substr($v,-1))){case 'g':$n*=1024;case 'm':$n*=1024;case 'k':$n*=1024;}return (int)$n;}
try{
 $action=$_GET['action']??'list';$method=$_SERVER['REQUEST_METHOD'];$db=db();
 if($method==='GET'&&$action==='list'){
  try{out(['items'=>depo_items($db)]);}catch(PDOException $e){if(($e->errorInfo[1]??0)==1146)out(['items'=>[]]);throw $e;}
 }
 guard();
 if($method==='GET'&&$action==='manage'){depo_schema($db);$limits=array_filter([DEPO_BYTES,depo_ini_bytes(ini_get('upload_max_filesize')),depo_ini_bytes(ini_get('post_max_size'))],function($n){return $n>0;});out(['items'=>depo_items($db),'max_files'=>DEPO_LIMIT,'max_bytes'=>min($limits)]);}
 if($method!=='POST')out(['error'=>'Método inválido.'],405);
 if($action==='upload'){
  if(empty($_POST)&&empty($_FILES)&&(int)($_SERVER['CONTENT_LENGTH']??0)>0)out(['error'=>'O arquivo ultrapassa o limite de envio da hospedagem. Envie uma imagem menor.'],413);
  token($_POST);depo_schema($db);$file=$_FILES['image']??null;
  if(!$file||is_array($file['error']??null))out(['error'=>'Selecione uma imagem.'],400);
  if($file['error']!==UPLOAD_ERR_OK){$large=in_array($file['error'],[UPLOAD_ERR_INI_SIZE,UPLOAD_ERR_FORM_SIZE],true);out(['error'=>$large?'A imagem ultrapassa o limite de envio da hospedagem.':'O envio foi interrompido. Tente novamente.'],$large?413:400);}
  if(!is_uploaded_file($file['tmp_name'])||$file['size']<=0||$file['size']>DEPO_BYTES)out(['error'=>'Envie uma imagem de até 10 MB.'],413);
  $info=@getimagesize($file['tmp_name']);$extensions=['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'];
  if(!$info||!isset($extensions[$info['mime']??''])||$info[0]>16000||$info[1]>16000||$info[0]*$info[1]>60000000)out(['error'=>'Envie um print válido em JPG, PNG ou WebP, com até 60 megapixels.'],400);
  $caption=depo_caption($_POST['caption']??'');
  $db->beginTransaction();$rows=$db->query('SELECT id,sort_order FROM nato_testimonials ORDER BY sort_order,id FOR UPDATE')->fetchAll(PDO::FETCH_ASSOC);
  if(count($rows)>=DEPO_LIMIT){$db->rollBack();out(['error'=>'Limite de 24 depoimentos. Exclua um para enviar outro.'],400);}
  $dir=__DIR__.'/uploads/depoimentos';if(!is_dir($dir)&&!@mkdir($dir,0755,true))throw new RuntimeException('upload_dir');
  $id=bin2hex(random_bytes(16));$relative='uploads/depoimentos/'.$id.'.'.$extensions[$info['mime']];$createdFile=__DIR__.'/'.$relative;
  if(!move_uploaded_file($file['tmp_name'],$createdFile))throw new RuntimeException('upload_move');
  $next=$rows?max(array_column($rows,'sort_order'))+1:0;
  $q=$db->prepare('INSERT INTO nato_testimonials(id,image_path,caption,sort_order) VALUES (?,?,?,?)');$q->execute([$id,$relative,$caption,$next]);$db->commit();unset($createdFile);out(['ok'=>true,'items'=>depo_items($db)]);
 }
 $data=body();token($data);depo_schema($db);$id=$data['id']??'';if(!is_string($id)||!preg_match('/^[a-f0-9]{32}$/',$id))out(['error'=>'Depoimento inválido.'],400);
 if($action==='caption'){$caption=depo_caption($data['caption']??'');$q=$db->prepare('UPDATE nato_testimonials SET caption=? WHERE id=?');$q->execute([$caption,$id]);out(['ok'=>true,'items'=>depo_items($db)]);}
 if($action==='delete'){
  $db->beginTransaction();$q=$db->prepare('SELECT image_path FROM nato_testimonials WHERE id=? FOR UPDATE');$q->execute([$id]);$path=$q->fetchColumn();
  if($path&&preg_match('~^uploads/depoimentos/[a-f0-9]{32}\.(jpg|png|webp)$~',$path)&&is_file(__DIR__.'/'.$path)&&!@unlink(__DIR__.'/'.$path))throw new RuntimeException('upload_delete');
  $db->prepare('DELETE FROM nato_testimonials WHERE id=?')->execute([$id]);$db->commit();out(['ok'=>true,'items'=>depo_items($db)]);
 }
 if($action==='move'){
  if(!in_array($data['direction']??'',['up','down'],true))out(['error'=>'Ordem inválida.'],400);
  $db->beginTransaction();$rows=$db->query('SELECT id FROM nato_testimonials ORDER BY sort_order,created_at,id FOR UPDATE')->fetchAll(PDO::FETCH_COLUMN);$at=array_search($id,$rows,true);
  if($at===false){$db->rollBack();out(['error'=>'Depoimento não encontrado. Atualize a lista.'],404);}
  $other=$at+($data['direction']==='up'?-1:1);if(isset($rows[$other])){[$rows[$at],$rows[$other]]=[$rows[$other],$rows[$at]];$q=$db->prepare('UPDATE nato_testimonials SET sort_order=? WHERE id=?');foreach($rows as $order=>$rowId)$q->execute([$order,$rowId]);}
  $db->commit();out(['ok'=>true,'items'=>depo_items($db)]);
 }
 out(['error'=>'Ação não encontrada.'],404);
}catch(Throwable $e){if(isset($db)&&$db->inTransaction())$db->rollBack();if(isset($createdFile)&&is_file($createdFile))@unlink($createdFile);out(['error'=>'Não foi possível concluir. Confira se a pasta uploads/depoimentos permite gravação e tente novamente.'],500);}
