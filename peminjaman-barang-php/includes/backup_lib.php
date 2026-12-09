<?php
/**
 * Backup & restore database (PHP murni, tidak butuh mysqldump).
 * Backup mencakup: tabel + data, stored procedure/function, view, dan trigger.
 */

function bk_id(string $n): string { return '`'.str_replace('`','``',$n).'`'; }

function bk_dir(): string {
  $dir = dirname(__DIR__).'/backups';
  if (!is_dir($dir)) { @mkdir($dir, 0775, true); }
  if (is_dir($dir)) {
    // File backup berisi data sensitif (hash password) -> blokir akses langsung lewat URL
    if (!is_file($dir.'/.htaccess')) {
      @file_put_contents($dir.'/.htaccess', "<IfModule mod_authz_core.c>\n  Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n  Order allow,deny\n  Deny from all\n</IfModule>\n");
    }
    if (!is_file($dir.'/index.html')) { @file_put_contents($dir.'/index.html', ''); }
  }
  return $dir;
}

function bk_safe_name($n): ?string {
  return (is_string($n) && preg_match('/^(backup|prerestore)_[A-Za-z0-9_\-]+\.sql$/', $n)) ? $n : null;
}

function bk_make_name(string $db, string $prefix = 'backup'): string {
  return $prefix.'_'.preg_replace('/[^A-Za-z0-9_\-]/', '_', $db).'_'.date('Ymd_His').'.sql';
}

function bk_list(string $dir): array {
  $out = [];
  foreach (glob($dir.'/*.sql') ?: [] as $p) {
    $n = basename($p);
    if (!bk_safe_name($n)) continue;
    $out[] = ['name'=>$n, 'size'=>filesize($p), 'mtime'=>filemtime($p), 'type'=>(strpos($n,'prerestore_')===0 ? 'prerestore' : 'backup')];
  }
  usort($out, function($a,$b){ return $b['mtime'] <=> $a['mtime']; });
  return $out;
}

function bk_size($b): string {
  if ($b >= 1048576) return number_format($b/1048576, 2, ',', '.').' MB';
  if ($b >= 1024) return number_format($b/1024, 1, ',', '.').' KB';
  return $b.' B';
}

function bk_send(string $path, string $name): void {
  while (ob_get_level() > 0) { ob_end_clean(); }
  header('Content-Type: application/octet-stream');
  header('Content-Disposition: attachment; filename="'.$name.'"');
  header('Content-Length: '.filesize($path));
  header('Cache-Control: no-store');
  readfile($path);
  exit;
}

/** Hapus klausa DEFINER agar backup bisa dipulihkan di komputer/user MySQL lain. */
function bk_strip_definer(string $s): string {
  $r = preg_replace('/^(CREATE\s+(?:OR\s+REPLACE\s+)?(?:ALGORITHM\s*=\s*\w+\s+)?)DEFINER\s*=\s*\S+\s+/i', '$1', ltrim($s), 1);
  return $r === null ? $s : $r;
}

/** Tulis seluruh isi database ke file $path. */
function bk_dump(mysqli $conn, string $db, string $path): void {
  $fh = @fopen($path, 'wb');
  if (!$fh) throw new Exception('Tidak bisa menulis file backup. Periksa izin tulis folder "backups".');
  $w = function($s) use ($fh) { fwrite($fh, $s); };
  $D = '$$';

  $w("-- LabPinjam database backup\n-- Database : ".$db."\n-- Dibuat   : ".date('Y-m-d H:i:s')."\n\n");
  $w("SET FOREIGN_KEY_CHECKS=0;\nSET SQL_MODE='NO_AUTO_VALUE_ON_ZERO';\nSET NAMES utf8mb4;\n\n");

  $tables = []; $views = [];
  $res = $conn->query('SHOW FULL TABLES');
  while ($r = $res->fetch_row()) {
    if (strtoupper($r[1]) === 'VIEW') $views[] = $r[0]; else $tables[] = $r[0];
  }
  $res->free();

  // 1) Tabel + data
  foreach ($tables as $t) {
    $row = $conn->query('SHOW CREATE TABLE '.bk_id($t))->fetch_row();
    $w("-- Tabel ".$t."\nDROP TABLE IF EXISTS ".bk_id($t).";\n".$row[1].";\n\n");
    $res = $conn->query('SELECT * FROM '.bk_id($t), MYSQLI_USE_RESULT);
    $cols = null; $batch = [];
    $flush = function() use (&$batch, &$cols, $t, $w) {
      if ($batch) { $w('INSERT INTO '.bk_id($t).' ('.$cols.") VALUES\n".implode(",\n", $batch).";\n"); $batch = []; }
    };
    while ($r = $res->fetch_row()) {
      if ($cols === null) {
        $names = [];
        foreach ($res->fetch_fields() as $f) { $names[] = bk_id($f->name); }
        $cols = implode(',', $names);
      }
      $vals = [];
      foreach ($r as $v) { $vals[] = ($v === null) ? 'NULL' : "'".$conn->real_escape_string($v)."'"; }
      $batch[] = '('.implode(',', $vals).')';
      if (count($batch) >= 200) $flush();
    }
    $res->free();
    $flush();
    $w("\n");
  }

  // 2) Stored procedure & function
  foreach (['PROCEDURE'=>'Create Procedure', 'FUNCTION'=>'Create Function'] as $type => $col) {
    $res = $conn->query("SHOW $type STATUS WHERE Db='".$conn->real_escape_string($db)."'");
    $names = [];
    while ($r = $res->fetch_assoc()) { $names[] = $r['Name']; }
    $res->free();
    foreach ($names as $n) {
      $c = $conn->query("SHOW CREATE $type ".bk_id($n))->fetch_assoc();
      $stmt = isset($c[$col]) ? trim((string)$c[$col]) : '';
      if ($stmt === '') continue;
      $w("-- $type ".$n."\nDROP $type IF EXISTS ".bk_id($n).";\nDELIMITER $D\n".bk_strip_definer($stmt)."\n$D\nDELIMITER ;\n\n");
    }
  }

  // 3) View
  foreach ($views as $v) {
    $row = $conn->query('SHOW CREATE VIEW '.bk_id($v))->fetch_row();
    $w("-- View ".$v."\nDROP VIEW IF EXISTS ".bk_id($v).";\n".bk_strip_definer($row[1]).";\n\n");
  }

  // 4) Trigger (dibuat terakhir supaya tidak aktif saat data dimasukkan kembali)
  $res = $conn->query('SHOW TRIGGERS');
  $trg = [];
  while ($r = $res->fetch_assoc()) { $trg[] = $r['Trigger']; }
  $res->free();
  foreach ($trg as $n) {
    $c = $conn->query('SHOW CREATE TRIGGER '.bk_id($n))->fetch_assoc();
    $stmt = isset($c['SQL Original Statement']) ? trim((string)$c['SQL Original Statement']) : '';
    if ($stmt === '') continue;
    $w("-- Trigger ".$n."\nDROP TRIGGER IF EXISTS ".bk_id($n).";\nDELIMITER $D\n".bk_strip_definer($stmt)."\n$D\nDELIMITER ;\n\n");
  }

  $w("SET FOREIGN_KEY_CHECKS=1;\n-- Selesai\n");
  fclose($fh);
}

/** Pecah file SQL menjadi daftar statement. Mendukung DELIMITER, komentar, dan string. */
function bk_split_sql(string $sql): array {
  $stmts = []; $delim = ';'; $len = strlen($sql); $buf = ''; $i = 0;
  while ($i < $len) {
    $special = "'\"`-#/Dd".$delim[0];
    $n = strcspn($sql, $special, $i);
    if ($n > 0) { $buf .= substr($sql, $i, $n); $i += $n; continue; }
    $c = $sql[$i];

    // Perintah DELIMITER (hanya di awal statement)
    if (($c === 'D' || $c === 'd') && trim($buf) === '' && preg_match('/DELIMITER[ \t]+(\S+)[ \t]*(?:\r?\n|$)/Ai', $sql, $m, 0, $i)) {
      $delim = $m[1]; $i += strlen($m[0]); $buf = ''; continue;
    }
    // Komentar "-- " dan "#"
    if ($c === '-' && ($sql[$i+1] ?? '') === '-' && (!isset($sql[$i+2]) || ctype_space($sql[$i+2]))) {
      $nl = strpos($sql, "\n", $i); $i = ($nl === false) ? $len : $nl; continue;
    }
    if ($c === '#') {
      $nl = strpos($sql, "\n", $i); $i = ($nl === false) ? $len : $nl; continue;
    }
    // Komentar blok. /*! ... */ (executable comment) dibuka isinya, komentar biasa dibuang.
    if ($c === '/' && ($sql[$i+1] ?? '') === '*') {
      $end = strpos($sql, '*/', $i + 2);
      if ($end === false) { $i = $len; continue; }
      $inner = substr($sql, $i + 2, $end - $i - 2);
      if ($inner !== '' && $inner[0] === '!') {
        $buf .= ' '.preg_replace('/^!\d*\s?/', '', $inner).' ';
      }
      $i = $end + 2; continue;
    }
    // String / identifier
    if ($c === "'" || $c === '"' || $c === '`') {
      $q = $c; $buf .= $c; $i++;
      while ($i < $len) {
        $ch = $sql[$i];
        if ($ch === '\\' && $q !== '`') { $buf .= $ch.($sql[$i+1] ?? ''); $i += 2; continue; }
        $buf .= $ch; $i++;
        if ($ch === $q) {
          if (($sql[$i] ?? '') === $q) { $buf .= $q; $i++; continue; }
          break;
        }
      }
      continue;
    }
    // Pemisah statement
    $dl = strlen($delim);
    if (substr($sql, $i, $dl) === $delim) {
      $t = trim($buf); if ($t !== '') $stmts[] = $t;
      $buf = ''; $i += $dl; continue;
    }
    $buf .= $c; $i++;
  }
  $t = trim($buf); if ($t !== '') $stmts[] = $t;
  return $stmts;
}

/** Daftar putih jenis statement yang boleh dijalankan saat restore. null = tidak diizinkan. */
function bk_stmt_kind(string $s): ?string {
  $id = '`?[A-Za-z0-9_$]+`?';
  $rules = [
    'drop'     => '/^DROP\s+(?:TABLE|VIEW|TRIGGER|PROCEDURE|FUNCTION)\s+(?:IF\s+EXISTS\s+)?'.$id.'\s*$/i',
    'ctable'   => '/^CREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?'.$id.'[\s(]/i',
    'cview'    => '/^CREATE\s+(?:OR\s+REPLACE\s+)?(?:ALGORITHM\s*=\s*\w+\s+)?(?:SQL\s+SECURITY\s+\w+\s+)?VIEW\s+'.$id.'[\s(]/i',
    'ctrigger' => '/^CREATE\s+TRIGGER\s+'.$id.'\s/i',
    'croutine' => '/^CREATE\s+(?:PROCEDURE|FUNCTION)\s+'.$id.'\s*\(/i',
    'alter'    => '/^ALTER\s+TABLE\s+'.$id.'\s/i',
    'insert'   => '/^(?:INSERT|REPLACE)\s+(?:IGNORE\s+)?INTO\s+'.$id.'[\s(]/i',
    'set'      => '/^SET\s+(?!.*\b(?:GLOBAL|PERSIST)\b)(?:@|NAMES\b|CHARACTER\s+SET\b|CHARACTER_SET_\w+|COLLATION_\w+|FOREIGN_KEY_CHECKS|UNIQUE_CHECKS|SQL_MODE|TIME_ZONE|AUTOCOMMIT|SQL_NOTES|SQL_SAFE_UPDATES)/is',
    'tx'       => '/^(?:START\s+TRANSACTION|COMMIT|LOCK\s+TABLES|UNLOCK\s+TABLES)\b/i',
  ];
  foreach ($rules as $kind => $re) { if (preg_match($re, $s)) return $kind; }
  return null;
}

/** Hapus semua isi database saat ini (tabel, view, routine). Trigger ikut terhapus bersama tabel. */
function bk_wipe(mysqli $conn, string $db): void {
  $conn->query('SET FOREIGN_KEY_CHECKS=0');
  $tables = []; $views = [];
  $res = $conn->query('SHOW FULL TABLES');
  while ($r = $res->fetch_row()) { if (strtoupper($r[1]) === 'VIEW') $views[] = $r[0]; else $tables[] = $r[0]; }
  $res->free();
  foreach ($views as $v)  { $conn->query('DROP VIEW IF EXISTS '.bk_id($v)); }
  foreach ($tables as $t) { $conn->query('DROP TABLE IF EXISTS '.bk_id($t)); }
  foreach (['PROCEDURE','FUNCTION'] as $type) {
    $res = $conn->query("SHOW $type STATUS WHERE Db='".$conn->real_escape_string($db)."'");
    $names = [];
    while ($r = $res->fetch_assoc()) { $names[] = $r['Name']; }
    $res->free();
    foreach ($names as $n) { $conn->query("DROP $type IF EXISTS ".bk_id($n)); }
  }
}

/**
 * Restore penuh: validasi file -> backup otomatis kondisi sekarang -> kosongkan DB -> jalankan file.
 * Mengembalikan ['safe'=>nama file cadangan otomatis, 'count'=>jumlah statement, 'warn'=>peringatan]
 */
function bk_restore_full(mysqli $conn, string $db, string $dir, string $sql): array {
  @set_time_limit(0);
  @ignore_user_abort(true);
  $sql = preg_replace('/^\xEF\xBB\xBF/', '', $sql);

  $clean = []; $created = []; $routines = []; $bad = [];
  foreach (bk_split_sql($sql) as $st) {
    if (preg_match('/^(?:CREATE\s+DATABASE|USE)\b/i', $st)) continue; // diabaikan: selalu pakai database aktif
    $st = bk_strip_definer($st);
    $kind = bk_stmt_kind($st);
    if ($kind === null) {
      $bad[] = substr(preg_replace('/\s+/', ' ', $st), 0, 70);
      if (count($bad) >= 3) break;
      continue;
    }
    if ($kind === 'ctable' && preg_match('/^CREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?`?([A-Za-z0-9_$]+)`?/i', $st, $m)) { $created[strtolower($m[1])] = true; }
    if ($kind === 'croutine' && preg_match('/^CREATE\s+(?:PROCEDURE|FUNCTION)\s+`?([A-Za-z0-9_$]+)`?/i', $st, $m)) { $routines[strtolower($m[1])] = true; }
    $clean[] = $st;
  }
  if ($bad) throw new Exception('File berisi perintah yang tidak diizinkan, contoh: "'.implode('" ; "', $bad).'". Restore dibatalkan dan data tidak diubah.');
  if (!$clean) throw new Exception('File kosong atau bukan file backup SQL yang valid.');
  foreach (['users','barang','kategori','peminjaman','pengembalian'] as $t) {
    if (empty($created[$t])) throw new Exception('File bukan backup LabPinjam: tabel "'.$t.'" tidak ditemukan. Restore dibatalkan dan data tidak diubah.');
  }
  $warn = empty($routines['sp_ajukan_peminjaman']) ? 'Peringatan: stored procedure sp_ajukan_peminjaman tidak ada di file ini, pengajuan peminjaman mungkin tidak berfungsi.' : '';

  // Cadangan otomatis kondisi saat ini
  $safe = bk_make_name($db, 'prerestore');
  bk_dump($conn, $db, $dir.'/'.$safe);

  $done = 0;
  try {
    bk_wipe($conn, $db);
    foreach ($clean as $st) {
      try {
        $conn->query($st);
        $done++;
      } catch (mysqli_sql_exception $e) {
        // DROP yang objeknya memang tidak ada / bertipe lain tidak menjadi masalah
        if (preg_match('/^DROP\s/i', $st) && in_array((int)$e->getCode(), [1051, 1347, 1360, 1305], true)) continue;
        throw $e;
      }
    }
  } catch (Throwable $e) {
    try { $conn->query('SET FOREIGN_KEY_CHECKS=1'); } catch (Throwable $x) {}
    throw new Exception('Restore gagal di tengah proses: '.$e->getMessage().'. Data sebelumnya tersimpan di file "'.$safe.'" — restore file itu untuk mengembalikan.');
  }
  try { $conn->query('COMMIT'); $conn->query('SET FOREIGN_KEY_CHECKS=1'); } catch (Throwable $x) {}
  return ['safe'=>$safe, 'count'=>$done, 'warn'=>$warn];
}
