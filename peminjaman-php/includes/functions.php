<?php
if (session_status() === PHP_SESSION_NONE) session_start();
require_once __DIR__ . '/../config/database.php';
function e($v){ return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
function redirect($url='index.php'){ header('Location: '.$url); exit; }
function flash($msg,$type='success'){ $_SESSION['flash']=['msg'=>$msg,'type'=>$type]; }
function require_login(){ if(empty($_SESSION['user'])) redirect('login.php'); }
function require_role($roles){ require_login(); $roles=(array)$roles; if(!in_array($_SESSION['user']['role'],$roles,true)){ http_response_code(403); exit('Akses ditolak. Anda tidak memiliki hak untuk membuka halaman ini.'); } }
function current_user(){ return $_SESSION['user'] ?? null; }
function log_activity($conn,$userId,$activity,$detail=''){ $s=$conn->prepare('INSERT INTO log_aktivitas(id_user,aktivitas,keterangan) VALUES(?,?,?)'); if($s){$s->bind_param('iss',$userId,$activity,$detail);$s->execute();$s->close();} }
function rupiah($n){ return 'Rp '.number_format((float)$n,0,',','.'); }
function status_badge($s){$c=['menunggu'=>'warning','disetujui'=>'success','ditolak'=>'danger','dikembalikan'=>'info'];return '<span class="badge '.($c[$s]??'secondary').'">'.e(ucfirst($s)).'</span>';}
function csrf_field(){ if(empty($_SESSION['csrf'])) $_SESSION['csrf']=bin2hex(random_bytes(32)); echo '<input type="hidden" name="csrf" value="'.e($_SESSION['csrf']).'">'; }
function verify_csrf(){ if($_SERVER['REQUEST_METHOD']==='POST' && (!isset($_POST['csrf']) || !hash_equals($_SESSION['csrf']??'',$_POST['csrf']))){ http_response_code(419); exit('Sesi formulir tidak valid. Muat ulang halaman.'); } }
