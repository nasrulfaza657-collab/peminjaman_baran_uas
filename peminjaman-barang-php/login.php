<?php
require_once __DIR__.'/includes/functions.php';
if(current_user()) redirect('index.php');
$error='';$notice=$_SESSION['login_notice']??'';unset($_SESSION['login_notice']);
if($_SERVER['REQUEST_METHOD']==='POST'){
 verify_csrf(); $username=trim($_POST['username']??''); $password=$_POST['password']??'';
 $s=$conn->prepare("SELECT id_user,nama_lengkap,username,password,role,status FROM users WHERE username=? LIMIT 1");$s->bind_param('s',$username);$s->execute();$user=$s->get_result()->fetch_assoc();$s->close();
 $valid=false;
 if($user && $user['status']==='aktif'){
   if(password_verify($password,$user['password'])) $valid=true;
   elseif(hash_equals(strtolower($user['password']),hash('sha256',$password))){$valid=true;$hash=password_hash($password,PASSWORD_DEFAULT);$up=$conn->prepare('UPDATE users SET password=? WHERE id_user=?');$up->bind_param('si',$hash,$user['id_user']);$up->execute();$up->close();}
 }
 if($valid){session_regenerate_id(true);unset($user['password']);$_SESSION['user']=$user;log_activity($conn,$user['id_user'],'LOGIN','Pengguna masuk ke sistem');redirect('index.php');}
 $error='Username atau password salah, atau akun tidak aktif.';
}
?><!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Login - LabPinjam</title><link rel="stylesheet" href="assets/style.css"></head><body class="login-body"><div class="login-wrap"><div class="login-brand"><span class="brand-icon">L</span><div><b>Lab<span class="accent">Pinjam</span></b><small>SISTEM PEMINJAMAN BARANG</small></div></div><div class="login-card"><span class="eyebrow">SELAMAT DATANG</span><h1>Masuk ke akun</h1><p class="muted">Gunakan akun yang sudah terdaftar untuk melanjutkan.</p><?php if($notice): ?><div class="alert success"><?= e($notice) ?></div><?php endif; ?><?php if($error): ?><div class="alert danger"><?= e($error) ?></div><?php endif; ?><form method="post"><?php csrf_field(); ?><label>Username</label><input name="username" required autofocus placeholder="Masukkan username"><label>Password</label><input type="password" name="password" required placeholder="Masukkan password"><button class="btn primary full">Masuk ke Dashboard <span>→</span></button></form><div class="login-note">Akses hanya untuk pengguna terdaftar.</div></div><div class="login-copy">© <?= date('Y') ?> LabPinjam · Laboratorium</div></div></body></html>
