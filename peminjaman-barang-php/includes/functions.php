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

/**
 * Cek apakah kolom barcode ada di tabel barang.
 * Aman meski tabel belum di-upgrade / exception mode aktif.
 */
function has_barcode_column($conn){
  static $has = null;
  if ($has !== null) return $has;
  try {
    $res = $conn->query("SHOW COLUMNS FROM barang LIKE 'barcode'");
    $has = ($res && $res->num_rows > 0);
  } catch (Throwable $e) {
    $has = false;
  }
  return $has;
}

/**
 * Ambil pengaturan identitas laporan (logo, instansi, dll).
 * Aman jika tabel belum dibuat — mengembalikan default.
 */
function get_pengaturan($conn){
  static $cache = null;
  if ($cache !== null) return $cache;
  $defaults = [
    'nama_instansi' => 'NAMA SEKOLAH / INSTANSI',
    'alamat' => 'Alamat lengkap sekolah / instansi',
    'kontak' => 'Telepon / Email (opsional)',
    'logo' => null,
    'kota_ttd' => 'Ponorogo',
    'jabatan_ttd' => 'Kepala Laboratorium / Penanggung Jawab',
  ];
  try {
    $res = $conn->query('SELECT nama_instansi, alamat, kontak, logo, kota_ttd, jabatan_ttd FROM pengaturan WHERE id=1 LIMIT 1');
    if ($res && ($row = $res->fetch_assoc())) {
      $cache = array_merge($defaults, array_filter($row, fn($v) => $v !== null && $v !== ''));
      if (!empty($row['logo'])) $cache['logo'] = $row['logo'];
      return $cache;
    }
  } catch (Throwable $e) {
    // tabel belum ada
  }
  $cache = $defaults;
  return $cache;
}

/** Path logo absolut di server, atau null jika tidak ada / file hilang. */
function logo_abs_path($pengaturan){
  if (empty($pengaturan['logo'])) return null;
  $path = __DIR__ . '/../' . ltrim(str_replace(['\\','..'], ['/',''], $pengaturan['logo']), '/');
  return (is_file($path) ? $path : null);
}

/** URL relatif logo untuk ditampilkan di HTML. */
function logo_url($pengaturan){
  if (empty($pengaturan['logo'])) return null;
  $rel = ltrim(str_replace('\\','/', $pengaturan['logo']), '/');
  $abs = __DIR__ . '/../' . $rel;
  return is_file($abs) ? $rel : null;
}
