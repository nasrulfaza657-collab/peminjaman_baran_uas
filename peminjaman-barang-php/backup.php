<?php
require_once __DIR__.'/includes/functions.php';
require_once __DIR__.'/includes/backup_lib.php';
require_role('admin');
verify_csrf();
date_default_timezone_set('Asia/Jakarta');
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT); // error SQL menjadi exception agar bisa ditangani
$u = current_user(); $uid = (int)$u['id_user'];
$dir = bk_dir();

// Unduh file backup tersimpan
if (isset($_GET['download'])) {
  $f = bk_safe_name($_GET['download']);
  if (!$f || !is_file($dir.'/'.$f)) { http_response_code(404); exit('File backup tidak ditemukan.'); }
  bk_send($dir.'/'.$f, $f);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $a = $_POST['action'] ?? '';
  try {
    if ($a === 'backup') {
      $name = bk_make_name($db, 'backup');
      bk_dump($conn, $db, $dir.'/'.$name);
      log_activity($conn, $uid, 'BACKUP DATABASE', 'File: '.$name);
      if (($_POST['mode'] ?? '') === 'download') bk_send($dir.'/'.$name, $name);
      flash('Backup berhasil dibuat: '.$name);
      redirect('backup.php');
    }

    if ($a === 'delete_backup') {
      $f = bk_safe_name($_POST['file'] ?? '');
      if (!$f || !is_file($dir.'/'.$f)) throw new Exception('File backup tidak ditemukan.');
      unlink($dir.'/'.$f);
      flash('File backup dihapus: '.$f);
      redirect('backup.php');
    }

    if ($a === 'restore_saved' || $a === 'restore_upload') {
      if (($_POST['confirm_text'] ?? '') !== 'RESTORE') throw new Exception('Konfirmasi salah. Ketik RESTORE (huruf besar) untuk melanjutkan.');
      if ($a === 'restore_saved') {
        $f = bk_safe_name($_POST['file'] ?? '');
        if (!$f || !is_file($dir.'/'.$f)) throw new Exception('File backup tidak ditemukan.');
        $sql = file_get_contents($dir.'/'.$f);
        $label = $f;
      } else {
        if (empty($_FILES['file']) || $_FILES['file']['error'] !== UPLOAD_ERR_OK) {
          throw new Exception('File gagal diunggah (kode '.($_FILES['file']['error'] ?? '?').'). Periksa batas upload_max_filesize di php.ini.');
        }
        $label = basename($_FILES['file']['name']);
        if (strtolower(pathinfo($label, PATHINFO_EXTENSION)) !== 'sql') throw new Exception('Hanya file .sql yang diperbolehkan.');
        $sql = file_get_contents($_FILES['file']['tmp_name']);
      }
      $res = bk_restore_full($conn, $db, $dir, $sql);
      try { log_activity($conn, $uid, 'RESTORE DATABASE', 'Sumber: '.$label.'; cadangan otomatis: '.$res['safe']); } catch (Throwable $x) {}
      // Tabel users ikut berubah -> paksa login ulang
      $notice = 'Restore berhasil ('.$res['count'].' perintah dijalankan). Cadangan kondisi sebelumnya: '.$res['safe'].'. Silakan login kembali.'.($res['warn'] ? ' '.$res['warn'] : '');
      session_unset(); session_destroy(); session_start();
      $_SESSION['login_notice'] = $notice;
      redirect('login.php');
    }
  } catch (Throwable $e) {
    flash($e->getMessage(), 'danger');
    redirect('backup.php');
  }
}

$pageTitle = 'Backup & Restore';
require __DIR__.'/includes/header.php';
$files = bk_list($dir);
?>
<div class="panel">
  <div class="panel-head"><div><h3>Backup Database</h3><p>Menyimpan seluruh data (tabel, data, stored procedure, view, dan trigger) ke satu file .sql.</p></div></div>
  <form method="post" class="backup-actions" onsubmit="return true">
    <?php csrf_field(); ?>
    <input type="hidden" name="action" value="backup">
    <button class="btn primary" name="mode" value="download">⬇ Backup &amp; Unduh</button>
    <button class="btn outline" name="mode" value="server">Simpan di Server Saja</button>
  </form>
  <p class="muted" style="margin:12px 0 0">Simpan salinan file backup di tempat lain (flashdisk / cloud). File berisi data pengguna, jangan dibagikan sembarangan.</p>
</div>

<div class="panel">
  <div class="panel-head"><div><h3>Restore Database</h3><p>Mengembalikan data dari file backup (.sql).</p></div></div>
  <div class="alert warning"><b>Perhatian:</b> restore akan <b>mengganti seluruh data</b> saat ini dengan isi file. Sistem otomatis membuat cadangan kondisi sekarang (awalan <code>prerestore_</code>) sebelum memulai. Setelah selesai, Anda harus login ulang.</div>
  <form method="post" enctype="multipart/form-data" class="stack-form"
        onsubmit="if(!confirm('Seluruh data saat ini akan DIGANTI dengan isi file. Lanjutkan?'))return false;var b=this.querySelector('button');setTimeout(function(){b.disabled=true;b.textContent='Memproses…';},0);return true;">
    <?php csrf_field(); ?>
    <input type="hidden" name="action" value="restore_upload">
    <label>File backup (.sql)<input type="file" name="file" accept=".sql" required></label>
    <label>Ketik <b>RESTORE</b> untuk konfirmasi<input name="confirm_text" autocomplete="off" required placeholder="RESTORE"></label>
    <div><button class="btn danger-btn">Restore Sekarang</button></div>
  </form>
</div>

<div class="panel">
  <div class="panel-head"><div><h3>Backup Tersimpan di Server</h3><p><?= count($files) ?> file di folder <code>backups/</code></p></div></div>
  <div class="table-wrap"><table>
    <thead><tr><th>Nama File</th><th>Ukuran</th><th>Tanggal</th><th>Aksi</th></tr></thead>
    <tbody>
    <?php if ($files): foreach ($files as $f): ?>
      <tr>
        <td><b><?= e($f['name']) ?></b><?php if ($f['type'] === 'prerestore'): ?><small class="block">Cadangan otomatis sebelum restore</small><?php endif; ?></td>
        <td><?= e(bk_size($f['size'])) ?></td>
        <td><?= e(date('d/m/Y H:i', $f['mtime'])) ?></td>
        <td class="actions">
          <a class="text-link" href="backup.php?download=<?= e(rawurlencode($f['name'])) ?>">Unduh</a>
          <form method="post" onsubmit="var t=prompt('PERHATIAN: restore akan MENGGANTI seluruh data saat ini.\nKetik RESTORE untuk melanjutkan:');if(t!=='RESTORE')return false;this.confirm_text.value=t;return true;">
            <?php csrf_field(); ?><input type="hidden" name="action" value="restore_saved"><input type="hidden" name="file" value="<?= e($f['name']) ?>"><input type="hidden" name="confirm_text" value="">
            <button class="link text-link">Restore</button>
          </form>
          <form method="post" onsubmit="return confirm('Hapus file backup ini?')">
            <?php csrf_field(); ?><input type="hidden" name="action" value="delete_backup"><input type="hidden" name="file" value="<?= e($f['name']) ?>">
            <button class="link danger-text">Hapus</button>
          </form>
        </td>
      </tr>
    <?php endforeach; else: ?>
      <tr><td colspan="4" class="empty">Belum ada file backup.</td></tr>
    <?php endif; ?>
    </tbody>
  </table></div>
</div>
<?php require __DIR__.'/includes/footer.php'; ?>
