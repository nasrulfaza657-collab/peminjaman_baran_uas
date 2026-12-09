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


/* ===================== UNIT BARANG (1 unit = 1 barcode unik) ===================== */

/**
 * Pastikan tabel barang_unit ada. Dibuat otomatis jika belum ada, lalu
 * barang lama diisi unitnya (sebanyak total aset = stok + sedang dipinjam).
 */
function ensure_unit_table($conn){
  static $done = false;
  if ($done) return;
  $done = true;
  $conn->query("CREATE TABLE IF NOT EXISTS `barang_unit` (
    `id_unit` INT NOT NULL AUTO_INCREMENT,
    `id_barang` INT NOT NULL,
    `no_unit` INT NOT NULL,
    `kode_unit` VARCHAR(50) NOT NULL,
    `dibuat` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id_unit`),
    UNIQUE KEY `uq_unit_kode` (`kode_unit`),
    UNIQUE KEY `uq_unit_no` (`id_barang`,`no_unit`),
    CONSTRAINT `fk_unit_barang` FOREIGN KEY (`id_barang`) REFERENCES `barang` (`id_barang`) ON DELETE CASCADE ON UPDATE CASCADE
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");

  // Backfill barang lama yang belum punya unit
  $res = $conn->query("SELECT b.id_barang, b.stok + COALESCE((SELECT SUM(p.jumlah) FROM peminjaman p WHERE p.id_barang=b.id_barang AND p.status='disetujui'),0) AS total
    FROM barang b WHERE NOT EXISTS (SELECT 1 FROM barang_unit u WHERE u.id_barang=b.id_barang)");
  if ($res) {
    while ($r = $res->fetch_assoc()) {
      if ((int)$r['total'] > 0) add_units($conn, (int)$r['id_barang'], (int)$r['total']);
    }
  }
}

/**
 * Tambah $n unit baru untuk barang. Tiap unit dapat kode unik: <KODE>-001, <KODE>-002, ...
 * Nomor melanjutkan nomor terbesar yang sudah ada, jadi kode lama tidak pernah dipakai ulang.
 */
function add_units($conn, $idBarang, $n){
  $n = max(0, min(1000, (int)$n));
  if ($n === 0) return 0;

  $s = $conn->prepare(has_barcode_column($conn) ? 'SELECT kode_barang, barcode FROM barang WHERE id_barang=?' : 'SELECT kode_barang, NULL AS barcode FROM barang WHERE id_barang=?');
  $s->bind_param('i', $idBarang);
  $s->execute();
  $b = $s->get_result()->fetch_assoc();
  $s->close();
  if (!$b) return 0;
  $base = trim((string)($b['barcode'] ?? ''));
  if ($base === '') $base = trim((string)$b['kode_barang']);
  $base = substr($base, 0, 40);

  $s = $conn->prepare('SELECT COALESCE(MAX(no_unit),0) FROM barang_unit WHERE id_barang=?');
  $s->bind_param('i', $idBarang);
  $s->execute();
  $s->bind_result($no);
  $s->fetch();
  $s->close();

  $ins = $conn->prepare('INSERT INTO barang_unit(id_barang,no_unit,kode_unit) VALUES(?,?,?)');
  $chk = $conn->prepare(has_barcode_column($conn) ? 'SELECT 1 FROM barang_unit WHERE kode_unit=? UNION SELECT 1 FROM barang WHERE kode_barang=? OR barcode=?' : 'SELECT 1 FROM barang_unit WHERE kode_unit=? UNION SELECT 1 FROM barang WHERE kode_barang=? OR kode_barang=?');
  $made = 0;
  while ($made < $n) {
    $no++;
    $kode = $base . '-' . str_pad((string)$no, 3, '0', STR_PAD_LEFT);
    $chk->bind_param('sss', $kode, $kode, $kode);
    $chk->execute();
    $chk->store_result();
    if ($chk->num_rows > 0) continue; // kode sudah dipakai di tempat lain, lompati nomornya
    $ins->bind_param('iis', $idBarang, $no, $kode);
    $ins->execute();
    $made++;
  }
  $ins->close();
  $chk->close();
  return $made;
}

/** Daftar kode unit per barang: [id_barang => 'KODE-001 KODE-002 ...'] (untuk pencarian/scan). */
function unit_codes_map($conn){
  ensure_unit_table($conn);
  $map = [];
  $res = $conn->query('SELECT id_barang, kode_unit FROM barang_unit ORDER BY id_barang, no_unit');
  if ($res) while ($r = $res->fetch_assoc()) $map[(int)$r['id_barang']][] = $r['kode_unit'];
  return $map;
}
