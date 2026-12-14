<?php
require __DIR__.'/private/bootstrap.php';
$db=db();$error='';$done=false;
$db->exec('CREATE TABLE IF NOT EXISTS nato_admin (id INT PRIMARY KEY AUTO_INCREMENT,username VARCHAR(100) UNIQUE NOT NULL,password VARCHAR(255) NOT NULL) ENGINE=InnoDB');
if($db->query('SELECT COUNT(*) FROM nato_admin')->fetchColumn()>0){http_response_code(403);exit('Instalação já concluída. Acesse admin.php.');}
if($_SERVER['REQUEST_METHOD']==='POST'){
 $c=require __DIR__.'/private/config.php';
 if(!hash_equals(csrf(),$_POST['csrf']??''))$error='Atualize a página.';
 elseif(strlen($c['install_key']??'')<32||strpos($c['install_key'],'TROQUE')!==false||!hash_equals($c['install_key'],$_POST['key']??''))$error='Código de instalação incorreto. Configure um código próprio em private/config.php.';
 elseif(!preg_match('/^[a-zA-Z0-9_.-]{3,60}$/',$_POST['username']??'')||strlen($_POST['password']??'')<12)$error='Usuário: 3 a 60 caracteres simples. Senha: mínimo 12 caracteres.';
 else{try{
 $db->exec('CREATE TABLE IF NOT EXISTS nato_catalog (id INT PRIMARY KEY,payload LONGTEXT NOT NULL,version INT NOT NULL DEFAULT 1) ENGINE=InnoDB');
 $db->exec('CREATE TABLE IF NOT EXISTS nato_attempts (ip CHAR(64) PRIMARY KEY,attempts INT NOT NULL,updated BIGINT NOT NULL) ENGINE=InnoDB');
 $db->beginTransaction();$db->query('SELECT GET_LOCK("nato_install",10)');
 if($db->query('SELECT COUNT(*) FROM nato_admin')->fetchColumn()>0)throw new Exception('Já instalado');
 $q=$db->prepare('INSERT INTO nato_admin (username,password) VALUES (?,?)');$q->execute([$_POST['username'],password_hash($_POST['password'],PASSWORD_DEFAULT)]);
 $q=$db->prepare('INSERT IGNORE INTO nato_catalog(id,payload,version) VALUES (1,?,1)');$q->execute([require __DIR__.'/private/seed.php']);$db->commit();$db->query('SELECT RELEASE_LOCK("nato_install")');$done=true;
 }catch(Throwable $e){if($db->inTransaction())$db->rollBack();$error='Não foi possível instalar. Verifique o banco ou se já foi instalado.';}}
}
?><!doctype html><html lang="pt-BR"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Instalar NATO</title><link rel="stylesheet" href="assets/style.css"><main class="auth card"><span class="eyebrow">NATO / instalação</span><h1>Vamos começar.</h1><?php if($done): ?><p>Instalação concluída. Apague instalar.php pelo gerenciador de arquivos.</p><a class="primary" href="admin.php">Entrar no painel →</a><?php else: ?><p>Informe o código definido no arquivo de configuração e crie seu acesso.</p><p role="alert"><?=htmlspecialchars($error,ENT_QUOTES,'UTF-8')?></p><form method="post"><input type="hidden" name="csrf" value="<?=csrf()?>"><label>Código de instalação<input name="key" type="password" required></label><label>Usuário<input name="username" autocomplete="username" required></label><label>Senha (mínimo 12 caracteres)<input name="password" type="password" minlength="12" autocomplete="new-password" required></label><button class="primary">Instalar sistema</button></form><?php endif; ?></main></html>
