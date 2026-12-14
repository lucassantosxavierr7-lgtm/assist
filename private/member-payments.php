<?php
// InfinitePay Checkout: chamadas exclusivamente no servidor.
const MP_API = 'https://api.checkout.infinitepay.io';
function mp_schema($db){
 if($db->query('SELECT id FROM nato_member_schema WHERE id=2')->fetchColumn())return;
 $db->exec("CREATE TABLE IF NOT EXISTS nato_member_settings (id INT PRIMARY KEY,enabled TINYINT NOT NULL DEFAULT 0,handle VARCHAR(100) NOT NULL DEFAULT '',api_key VARCHAR(255) NOT NULL DEFAULT '',site_url VARCHAR(255) NOT NULL DEFAULT '',cover_public VARCHAR(2000) NOT NULL DEFAULT 'assets/chip.png',cover_internal VARCHAR(2000) NOT NULL DEFAULT 'assets/chip.png') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
 $db->exec('INSERT IGNORE INTO nato_member_settings(id) VALUES(1)');
 $db->exec("CREATE TABLE IF NOT EXISTS nato_member_payments (order_nsu VARCHAR(48) PRIMARY KEY,membership_id INT NOT NULL,user_id INT NOT NULL,plan_id INT NOT NULL,amount_cents INT NOT NULL,days INT NOT NULL,seller_handle VARCHAR(100) NOT NULL,checkout_url TEXT NULL,request_payload MEDIUMTEXT NULL,return_token CHAR(64) NOT NULL,hook_token CHAR(64) NOT NULL,transaction_nsu VARCHAR(190) NULL UNIQUE,invoice_slug VARCHAR(190) NULL,status VARCHAR(20) NOT NULL DEFAULT 'pending',access_until DATE NULL,paid_at DATETIME NULL,created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,INDEX(user_id),INDEX(membership_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
 $db->exec('INSERT IGNORE INTO nato_member_schema(id) VALUES(2)');
}
function mp_config($db){$r=$db->query('SELECT * FROM nato_member_settings WHERE id=1')->fetch(PDO::FETCH_ASSOC);if(!$r)throw new RuntimeException('Abra Pagamento e capas no painel para preparar a integração.');return $r;}
function mp_ready($s){return !empty($s['enabled'])&&$s['handle']!==''&&$s['site_url']!=='';}
function mp_http($path,$payload,$settings){
 $url=MP_API.$path;$headers=['Content-Type: application/json','Accept: application/json'];
 if($settings['api_key']!=='')$headers[]='X-Api-Key: '.$settings['api_key'];
 $json=json_encode($payload,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);$status=0;
 if(function_exists('curl_init')){$c=curl_init($url);curl_setopt_array($c,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>$json,CURLOPT_HTTPHEADER=>$headers,CURLOPT_RETURNTRANSFER=>true,CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_TIMEOUT=>15,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2]);$raw=curl_exec($c);$status=(int)curl_getinfo($c,CURLINFO_HTTP_CODE);curl_close($c);}
 else{$ctx=stream_context_create(['http'=>['method'=>'POST','header'=>implode("\r\n",$headers),'content'=>$json,'timeout'=>15,'ignore_errors'=>true,'follow_location'=>0],'ssl'=>['verify_peer'=>true,'verify_peer_name'=>true]]);$raw=@file_get_contents($url,false,$ctx);foreach(($http_response_header??[]) as $h)if(preg_match('~^HTTP/\S+\s+(\d+)~',$h,$m))$status=(int)$m[1];}
 $d=is_string($raw)?json_decode($raw,true):null;
 if($status<200||$status>=300||!is_array($d))throw new RuntimeException('A InfinitePay não respondeu à solicitação. Confira a configuração e tente novamente.');
 return $d;
}
function mp_checkout_url($s){if(!is_string($s)||strlen($s)>2000||!filter_var($s,FILTER_VALIDATE_URL))throw new RuntimeException('A InfinitePay retornou um link inválido.');$h=strtolower(parse_url($s,PHP_URL_HOST)??'');if(parse_url($s,PHP_URL_SCHEME)!=='https'||parse_url($s,PHP_URL_USER)!==null||!(in_array($h,['checkout.infinitepay.com.br','buy.infinitepay.io'],true)))throw new RuntimeException('O link de pagamento não pertence ao checkout da InfinitePay.');return $s;}
function mp_find($db,$order){$q=$db->prepare('SELECT * FROM nato_member_payments WHERE order_nsu=?');$q->execute([$order]);return $q->fetch(PDO::FETCH_ASSOC)?:null;}
function mp_order_token($order,$token,$kind='return_token'){return $order&&is_string($token)&&strlen($token)===64&&hash_equals($order[$kind],$token);}
function mp_purchase($db,$name,$email,$phone,$plan){
 $s=mp_config($db);if(!mp_ready($s))throw new RuntimeException('O checkout está sendo configurado. Fale com a NATO pelo WhatsApp.');
 $cents=(int)round((float)$plan['price']*100);if($cents<100)throw new RuntimeException('O valor mínimo para pagar pela InfinitePay é R$ 1,00.');
 $nonce=$_POST['checkout_nonce']??'';if(!is_string($nonce)||!hash_equals($_SESSION['payment_nonce']??'', $nonce)||strlen($nonce)!==64)throw new RuntimeException('Recarregue o checkout e tente novamente.');
 $u=muser($db);
 if($u&&$email!==$u['email'])throw new RuntimeException('Use o e-mail da conta conectada ou entre com a conta correta antes de pagar.');
 if(!$u){$q=$db->prepare('SELECT id FROM nato_member_users WHERE email=?');$q->execute([$email]);if($q->fetchColumn())throw new RuntimeException('Este e-mail já possui conta. Entre antes de concluir a compra.');$password=mtext('password',1024);if(strlen($password)<12||$password!==($_POST['confirm']??''))throw new RuntimeException('Crie uma senha com pelo menos 12 caracteres e confirme a mesma senha.');$db->prepare('INSERT INTO nato_member_users(full_name,email,password) VALUES(?,?,?)')->execute([$name,$email,password_hash($password,PASSWORD_DEFAULT)]);$id=(int)$db->lastInsertId();session_regenerate_id(true);$_SESSION['member_id']=$id;$_SESSION['member_version']=1;$_SESSION['member_last']=time();$u=['id'=>$id,'email'=>$email];}
 $previous=$_SESSION['payment_orders'][$nonce]??null;$order=$previous?mp_find($db,$previous):null;
 if($order&&((int)$order['user_id']!==(int)$u['id']||(int)$order['plan_id']!==(int)$plan['id']||(int)$order['amount_cents']!==$cents||(int)$order['days']!==(int)$plan['days']))throw new RuntimeException('Recarregue a página para iniciar uma compra com os novos dados.');
 if(!$order){$nsu='nato_'.bin2hex(random_bytes(16));$return=bin2hex(random_bytes(32));$hook=bin2hex(random_bytes(32));$payload=['handle'=>$s['handle'],'order_nsu'=>$nsu,'redirect_url'=>$s['site_url'].'/pagamento-membros.php?order='.$nsu.'&token='.$return,'webhook_url'=>$s['site_url'].'/webhook-membros.php?order='.$nsu.'&token='.$hook,'items'=>[['quantity'=>1,'price'=>$cents,'description'=>$plan['name'].' — acesso NATO']],'customer'=>['name'=>$name,'email'=>$email,'phone_number'=>'+'.(strlen($phone)<=11?'55'.$phone:$phone)]];
  if($s['api_key']!=='')$payload['options']=['single_payment'=>true,'valid_until'=>date(DATE_ATOM,time()+86400),'require_delivery_address'=>false];
  $db->beginTransaction();try{$db->prepare('INSERT INTO nato_memberships(full_name,email,phone,plan_id,plan_name,amount,days) VALUES(?,?,?,?,?,?,?)')->execute([$name,$email,$phone,$plan['id'],$plan['name'],$plan['price'],$plan['days']]);$mid=(int)$db->lastInsertId();$db->prepare('INSERT INTO nato_member_payments(order_nsu,membership_id,user_id,plan_id,amount_cents,days,seller_handle,request_payload,return_token,hook_token) VALUES(?,?,?,?,?,?,?,?,?,?)')->execute([$nsu,$mid,$u['id'],$plan['id'],$cents,$plan['days'],$s['handle'],json_encode($payload,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),$return,$hook]);$db->commit();}catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
  $_SESSION['payment_orders'][$nonce]=$nsu;$order=mp_find($db,$nsu);
 }
 $_SESSION['member_checkout']=['full_name'=>$name,'email'=>$email,'phone'=>$phone,'plan_name'=>$plan['name'],'amount'=>$plan['price']];
 if($order['status']==='paid')mredirect('membros.php');
 if(!$order['checkout_url']){$payload=json_decode($order['request_payload'],true,512,JSON_THROW_ON_ERROR);$response=mp_http('/links',$payload,$s);$link=mp_checkout_url($response['url']??'');$db->prepare('UPDATE nato_member_payments SET checkout_url=? WHERE order_nsu=?')->execute([$link,$order['order_nsu']]);}else $link=mp_checkout_url($order['checkout_url']);
 session_write_close();header('Location: '.$link, true, 303);exit;
}
function mp_confirm($db,$orderNsu,$tx,$slug){
 if(!is_string($tx)||!is_string($slug)||!preg_match('/^[A-Za-z0-9_-]{1,190}$/D',$tx)||!preg_match('/^[A-Za-z0-9_-]{1,190}$/D',$slug))throw new RuntimeException('Referência de pagamento inválida.');
 $order=mp_find($db,$orderNsu);if(!$order)throw new RuntimeException('Pedido não encontrado.');
 if($order['status']==='paid')return true;
 $s=mp_config($db);$result=mp_http('/payment_check',['handle'=>$order['seller_handle'],'order_nsu'=>$orderNsu,'transaction_nsu'=>$tx,'slug'=>$slug],$s);
 if(($result['success']??null)!==true||($result['paid']??null)!==true)return false;
 if(!isset($result['amount'])||!is_numeric($result['amount'])||(float)$result['amount']!==(float)$order['amount_cents'])throw new RuntimeException('O valor confirmado não corresponde ao plano comprado.');
 $db->beginTransaction();try{
  $q=$db->prepare('SELECT * FROM nato_member_payments WHERE order_nsu=? FOR UPDATE');$q->execute([$orderNsu]);$order=$q->fetch(PDO::FETCH_ASSOC);
  if($order['status']==='paid'){$db->commit();return true;}
  // Serializa renovações diferentes da mesma conta, além de deduplicar o pedido.
  $q=$db->prepare('SELECT id,email FROM nato_member_users WHERE id=? FOR UPDATE');$q->execute([$order['user_id']]);$user=$q->fetch(PDO::FETCH_ASSOC);if(!$user)throw new RuntimeException('Conta do comprador não encontrada.');
  $q=$db->prepare('SELECT id,email,status,access_until FROM nato_memberships WHERE id=? FOR UPDATE');$q->execute([$order['membership_id']]);$membership=$q->fetch(PDO::FETCH_ASSOC);if(!$membership||$membership['email']!==$user['email'])throw new RuntimeException('Cadastro do pedido não encontrado.');
  $q=$db->prepare("SELECT access_until FROM nato_memberships WHERE email=? AND id<>? AND status='active' AND (access_until IS NULL OR access_until>=?) FOR UPDATE");$q->execute([$user['email'],$order['membership_id'],date('Y-m-d')]);$active=$q->fetchAll(PDO::FETCH_COLUMN);$base=date('Y-m-d');$unlimited=$membership['status']==='active'&&$membership['access_until']===null;foreach($active as $until){if($until===null){$unlimited=true;break;}if($until>$base)$base=$until;}$until=$unlimited?null:date('Y-m-d',strtotime($base.' +'.(int)$order['days'].' days'));if($until!==null&&$membership['status']==='active'&&$membership['access_until']>$until)$until=$membership['access_until'];
  $db->prepare("UPDATE nato_memberships SET status='active',access_until=? WHERE id=?")->execute([$until,$order['membership_id']]);
  $db->prepare("UPDATE nato_member_payments SET status='paid',transaction_nsu=?,invoice_slug=?,access_until=?,paid_at=NOW() WHERE order_nsu=?")->execute([$tx,$slug,$until,$orderNsu]);$db->commit();return true;
 }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}
function mp_upload_cover($field){
 $f=$_FILES[$field]??null;if(!$f||$f['error']===UPLOAD_ERR_NO_FILE)return null;
 if(is_array($f['error']??null)||$f['error']!==UPLOAD_ERR_OK)throw new RuntimeException('O envio da capa falhou ou ultrapassou o limite da hospedagem.');
 if($f['size']<1||$f['size']>10485760||!is_uploaded_file($f['tmp_name']))throw new RuntimeException('Envie uma capa de até 10 MB.');
 $info=@getimagesize($f['tmp_name']);$types=['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'];if(!$info||!isset($types[$info['mime']??''])||$info[0]>16000||$info[1]>16000||$info[0]*$info[1]>60000000)throw new RuntimeException('A capa precisa ser JPG, PNG ou WebP válido, com até 60 megapixels.');
 $dir=__DIR__.'/../uploads/membros';if(!is_dir($dir)&&!@mkdir($dir,0755,true))throw new RuntimeException('Não foi possível criar a pasta de capas.');$relative='uploads/membros/'.bin2hex(random_bytes(16)).'.'.$types[$info['mime']];if(!move_uploaded_file($f['tmp_name'],__DIR__.'/../'.$relative))throw new RuntimeException('Não foi possível salvar a capa. Confira a permissão da pasta uploads/membros.');return $relative;
}
function mp_delete_cover($path){if(is_string($path)&&preg_match('~^uploads/membros/[a-f0-9]{32}\.(jpg|png|webp)$~D',$path))@unlink(__DIR__.'/../'.$path);}
function mp_save_config($db){
 $s=mp_config($db);$handle=ltrim(mtext('handle',100,false),'$');if($handle!==''&&!preg_match('/^[A-Za-z0-9._-]{1,100}$/D',$handle))throw new RuntimeException('Informe sua InfiniteTag sem espaços ou cifrão.');
 $base=rtrim(mtext('site_url',255,false),'/');if($base!==''){murl($base,true);if(parse_url($base,PHP_URL_QUERY)!==null||parse_url($base,PHP_URL_FRAGMENT)!==null)throw new RuntimeException('Informe a URL base HTTPS, sem parâmetros.');}
 $key=mtext('api_key',255,false);if($key!==''&&!preg_match('/^inchk_[A-Za-z0-9_-]+$/D',$key))throw new RuntimeException('Confira sua API Key da InfinitePay.');$key=$key!==''?$key:(isset($_POST['remove_api_key'])?'':$s['api_key']);
 $enabled=isset($_POST['enabled'])?1:0;if($enabled&&($handle===''||$base===''))throw new RuntimeException('Preencha a InfiniteTag e a URL do site antes de ativar o checkout.');
 $covers=[];$created=[];try{foreach(['public','internal'] as $type){$upload=mp_upload_cover('cover_'.$type.'_file');if($upload)$created[]=$upload;$url=murl(mtext('cover_'.$type.'_url',2000,false));$covers[$type]=$upload??($url!==''?$url:(isset($_POST['remove_cover_'.$type])?'':$s['cover_'.$type]));}
 $db->prepare('UPDATE nato_member_settings SET enabled=?,handle=?,api_key=?,site_url=?,cover_public=?,cover_internal=? WHERE id=1')->execute([$enabled,$handle,$key,$base,$covers['public'],$covers['internal']]);
 foreach(['public','internal'] as $type)if($s['cover_'.$type]!==$covers[$type])mp_delete_cover($s['cover_'.$type]);
 }catch(Throwable $e){foreach($created as $f)mp_delete_cover($f);throw $e;}
}
function mp_cover_html($s,$slot){$url=$s['cover_'.$slot]??'';if($url==='')return;echo '<div class="m-cover m-cover-'.$slot.'"><img src="'.mh($url).'" alt="Capa da área de membros" '.($slot==='public'?'fetchpriority="high"':'').' decoding="async"></div>';}
