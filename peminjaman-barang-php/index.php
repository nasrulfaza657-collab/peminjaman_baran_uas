<?php
require_once __DIR__.'/includes/functions.php'; require_login(); verify_csrf();
$u=current_user(); $role=$u['role']; $page=$_GET['page']??'dashboard';
$allowed=['dashboard','barang','kategori','users','peminjaman','laporan','log','ajukan','riwayat','pengaturan']; if(!in_array($page,$allowed,true)) $page='dashboard';
$adminPages=['kategori','users','log','pengaturan']; if(in_array($page,$adminPages,true)) require_role('admin');
if(in_array($page,['peminjaman','laporan']) && !in_array($role,['admin','petugas'],true)) require_role('admin');
if(in_array($page,['ajukan','riwayat']) && $role!=='peminjam') require_role('peminjam');

if($_SERVER['REQUEST_METHOD']==='POST' && isset($_POST['action'])){
 $a=$_POST['action']; $uid=(int)$u['id_user'];
 try {
  if($a==='save_barang'){require_role(['admin','petugas']);$id=(int)($_POST['id']??0);$kat=(int)$_POST['id_kategori'];$kode=trim($_POST['kode_barang']);$nama=trim($_POST['nama_barang']);$stok=max(0,(int)$_POST['stok']);$kondisi=$_POST['kondisi'];$barcode=trim($_POST['barcode']??'');$ket=trim($_POST['keterangan']??'');$hasBarcode=has_barcode_column($conn);ensure_unit_table($conn);$oldStok=0;if($id){$q=$conn->prepare('SELECT stok FROM barang WHERE id_barang=?');$q->bind_param('i',$id);$q->execute();$q->bind_result($oldStok);$q->fetch();$q->close();}if($id){if($hasBarcode){$s=$conn->prepare('UPDATE barang SET id_kategori=?,kode_barang=?,barcode=?,nama_barang=?,stok=?,kondisi=?,keterangan=? WHERE id_barang=?');$s->bind_param('isssissi',$kat,$kode,$barcode,$nama,$stok,$kondisi,$ket,$id);}else{$s=$conn->prepare('UPDATE barang SET id_kategori=?,kode_barang=?,nama_barang=?,stok=?,kondisi=?,keterangan=? WHERE id_barang=?');$s->bind_param('ississi',$kat,$kode,$nama,$stok,$kondisi,$ket,$id);}}else{if($hasBarcode){$s=$conn->prepare('INSERT INTO barang(id_kategori,kode_barang,barcode,nama_barang,stok,kondisi,keterangan) VALUES(?,?,?,?,?,?,?)');$s->bind_param('isssiss',$kat,$kode,$barcode,$nama,$stok,$kondisi,$ket);}else{$s=$conn->prepare('INSERT INTO barang(id_kategori,kode_barang,nama_barang,stok,kondisi,keterangan) VALUES(?,?,?,?,?,?)');$s->bind_param('ississ',$kat,$kode,$nama,$stok,$kondisi,$ket);}} $s->execute();$newId=$id?:(int)$conn->insert_id;$s->close();$tambah=$id?max(0,$stok-(int)$oldStok):$stok;$dibuat=$tambah>0?add_units($conn,$newId,$tambah):0;flash('Data barang berhasil disimpan.'.($dibuat?' '.$dibuat.' unit baru dibuat, masing-masing punya barcode unik.':''));redirect('?page=barang');}
  if($a==='delete_barang'){require_role(['admin','petugas']);$id=(int)$_POST['id'];$s=$conn->prepare('DELETE FROM barang WHERE id_barang=?');$s->bind_param('i',$id);$s->execute();$s->close();flash('Barang berhasil dihapus.');redirect('?page=barang');}
  if($a==='save_kategori'){require_role('admin');$id=(int)($_POST['id']??0);$nama=trim($_POST['nama_kategori']);$desc=trim($_POST['deskripsi']);if($id){$s=$conn->prepare('UPDATE kategori SET nama_kategori=?,deskripsi=? WHERE id_kategori=?');$s->bind_param('ssi',$nama,$desc,$id);}else{$s=$conn->prepare('INSERT INTO kategori(nama_kategori,deskripsi) VALUES(?,?)');$s->bind_param('ss',$nama,$desc);} $s->execute();$s->close();flash('Kategori berhasil disimpan.');redirect('?page=kategori');}
  if($a==='delete_kategori'){require_role('admin');$id=(int)$_POST['id'];$s=$conn->prepare('DELETE FROM kategori WHERE id_kategori=?');$s->bind_param('i',$id);$s->execute();$s->close();flash('Kategori berhasil dihapus.');redirect('?page=kategori');}
  if($a==='save_user'){require_role('admin');$id=(int)($_POST['id']??0);$name=trim($_POST['nama_lengkap']);$username=trim($_POST['username']);$newpass=$_POST['password']??'';$r=$_POST['role'];$status=$_POST['status'];$tel=trim($_POST['no_telp']);if(!in_array($r,['admin','petugas','peminjam'],true))throw new Exception('Role tidak valid.');if($id){if($newpass!==''){$hash=password_hash($newpass,PASSWORD_DEFAULT);$s=$conn->prepare('UPDATE users SET nama_lengkap=?,username=?,password=?,role=?,status=?,no_telp=? WHERE id_user=?');$s->bind_param('ssssssi',$name,$username,$hash,$r,$status,$tel,$id);}else{$s=$conn->prepare('UPDATE users SET nama_lengkap=?,username=?,role=?,status=?,no_telp=? WHERE id_user=?');$s->bind_param('sssssi',$name,$username,$r,$status,$tel,$id);}}else{if(strlen($newpass)<6)throw new Exception('Password minimal 6 karakter.');$hash=password_hash($newpass,PASSWORD_DEFAULT);$s=$conn->prepare('INSERT INTO users(nama_lengkap,username,password,role,status,no_telp) VALUES(?,?,?,?,?,?)');$s->bind_param('ssssss',$name,$username,$hash,$r,$status,$tel);} $s->execute();$s->close();flash('Data pengguna berhasil disimpan.');redirect('?page=users');}
  if($a==='delete_user'){require_role('admin');$id=(int)$_POST['id'];if($id===$uid)throw new Exception('Akun yang sedang digunakan tidak dapat dihapus.');$s=$conn->prepare('DELETE FROM users WHERE id_user=?');$s->bind_param('i',$id);$s->execute();$s->close();flash('Pengguna berhasil dihapus.');redirect('?page=users');}
  if($a==='ajukan'){
    require_role('peminjam');
    $item=(int)$_POST['id_barang'];
    $qty=(int)$_POST['jumlah'];
    $start=$_POST['tgl_pinjam'];
    $due=$_POST['tgl_kembali_rencana'];
    if($qty<1||$qty>50) throw new Exception('Jumlah barang tidak valid.');
    if($due<$start) throw new Exception('Tanggal kembali tidak boleh sebelum tanggal pinjam.');
    // Panggil Stored Procedure sp_ajukan_peminjaman
    // Batas 3 pinjaman aktif ditangani di SP (SQLSTATE 45000)
    $s=$conn->prepare('CALL sp_ajukan_peminjaman(?,?,?,?,?)');
    $s->bind_param('iiiss',$uid,$item,$qty,$start,$due);
    $s->execute();
    $s->close();
    // bersihkan result set tambahan dari CALL
    while($conn->more_results() && $conn->next_result()){;}
    flash('Pengajuan berhasil dikirim dan menunggu persetujuan.');
    redirect('?page=riwayat');
  }
  if($a==='approve'){
    require_role(['admin','petugas']);
    $id=(int)$_POST['id'];
    // Panggil Stored Procedure sp_setujui_peminjaman (transaksi + cek stok di dalam SP)
    $s=$conn->prepare('CALL sp_setujui_peminjaman(?,?)');
    $s->bind_param('ii',$id,$uid);
    $s->execute();
    $res=$s->get_result();
    $row=$res ? $res->fetch_assoc() : null;
    $s->close();
    while($conn->more_results() && $conn->next_result()){;}
    $pesan=$row['pesan'] ?? '';
    if(stripos($pesan,'GAGAL')!==false){
      // termasuk kasus stok tidak mencukupi (ROLLBACK di dalam SP)
      throw new Exception($pesan);
    }
    flash('Peminjaman berhasil disetujui.');
    redirect('?page=peminjaman');
  }
  if($a==='reject'){
    require_role(['admin','petugas']);
    $id=(int)$_POST['id'];
    $note=trim($_POST['catatan']??'Tidak disetujui petugas');
    // Panggil Stored Procedure sp_tolak_peminjaman
    $s=$conn->prepare('CALL sp_tolak_peminjaman(?,?,?)');
    $s->bind_param('iis',$id,$uid,$note);
    $s->execute();
    $res=$s->get_result();
    $row=$res ? $res->fetch_assoc() : null;
    $s->close();
    while($conn->more_results() && $conn->next_result()){;}
    $pesan=$row['pesan'] ?? '';
    if(stripos($pesan,'GAGAL')!==false){
      throw new Exception($pesan);
    }
    flash('Pengajuan ditolak.');
    redirect('?page=peminjaman');
  }
  if($a==='return'){
    require_role(['admin','petugas']);
    $id=(int)$_POST['id'];
    $date=$_POST['tgl_kembali'];
    $condition=$_POST['kondisi_kembali'];
    // Panggil Stored Procedure sp_proses_pengembalian (hitung denda + insert + trigger stok)
    $s=$conn->prepare('CALL sp_proses_pengembalian(?,?,?,?)');
    $s->bind_param('iiss',$id,$uid,$date,$condition);
    $s->execute();
    $res=$s->get_result();
    $row=$res ? $res->fetch_assoc() : null;
    $s->close();
    while($conn->more_results() && $conn->next_result()){;}
    $fine=(float)($row['denda'] ?? 0);
    flash('Pengembalian berhasil diproses. Denda: '.rupiah($fine));
    redirect('?page=peminjaman');
  }
  if($a==='save_pengaturan'){
    require_role('admin');
    $nama=trim($_POST['nama_instansi']??'');
    $alamat=trim($_POST['alamat']??'');
    $kontak=trim($_POST['kontak']??'');
    $kota=trim($_POST['kota_ttd']??'');
    $jabatan=trim($_POST['jabatan_ttd']??'');
    if($nama==='') throw new Exception('Nama instansi wajib diisi.');
    if($alamat==='') throw new Exception('Alamat wajib diisi.');
    if($kota==='') $kota='Ponorogo';
    if($jabatan==='') $jabatan='Kepala Laboratorium / Penanggung Jawab';

    // Pastikan tabel ada (auto-create jika belum)
    $conn->query("CREATE TABLE IF NOT EXISTS `pengaturan` (
      `id` INT NOT NULL DEFAULT 1,
      `nama_instansi` VARCHAR(150) NOT NULL DEFAULT 'NAMA SEKOLAH / INSTANSI',
      `alamat` VARCHAR(255) NOT NULL DEFAULT 'Alamat lengkap sekolah / instansi',
      `kontak` VARCHAR(120) NOT NULL DEFAULT '',
      `logo` VARCHAR(255) DEFAULT NULL,
      `kota_ttd` VARCHAR(80) NOT NULL DEFAULT 'Ponorogo',
      `jabatan_ttd` VARCHAR(120) NOT NULL DEFAULT 'Kepala Laboratorium / Penanggung Jawab',
      `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $conn->query("INSERT INTO pengaturan (id) VALUES (1) ON DUPLICATE KEY UPDATE id=id");

    $cur=get_pengaturan($conn);
    $logoPath=$cur['logo'] ?? null;

    // Hapus logo
    if(!empty($_POST['hapus_logo'])){
      if($logoPath){
        $abs=__DIR__.'/'.ltrim(str_replace(['\\','..'],['/',''],$logoPath),'/');
        if(is_file($abs)) @unlink($abs);
      }
      $logoPath=null;
    }

    // Upload logo baru
    if(!empty($_FILES['logo']['name']) && is_uploaded_file($_FILES['logo']['tmp_name'])){
      $f=$_FILES['logo'];
      if($f['error']!==UPLOAD_ERR_OK) throw new Exception('Gagal mengunggah logo (kode '.$f['error'].').');
      if($f['size']>2*1024*1024) throw new Exception('Ukuran logo maksimal 2 MB.');
      $info=@getimagesize($f['tmp_name']);
      if(!$info) throw new Exception('File logo harus berupa gambar (JPG/PNG/GIF/WEBP).');
      $mime=$info['mime']??'';
      $map=['image/jpeg'=>'jpg','image/png'=>'png','image/gif'=>'gif','image/webp'=>'webp'];
      if(!isset($map[$mime])) throw new Exception('Format logo tidak didukung. Gunakan JPG, PNG, GIF, atau WEBP.');
      $dir=__DIR__.'/uploads/logo';
      if(!is_dir($dir)){ mkdir($dir,0755,true); }
      $newName='logo_'.date('YmdHis').'_'.bin2hex(random_bytes(4)).'.'.$map[$mime];
      $dest=$dir.'/'.$newName;
      if(!move_uploaded_file($f['tmp_name'],$dest)) throw new Exception('Gagal menyimpan file logo.');
      // hapus logo lama
      if($logoPath){
        $old=__DIR__.'/'.ltrim(str_replace(['\\','..'],['/',''],$logoPath),'/');
        if(is_file($old) && realpath($old)!==realpath($dest)) @unlink($old);
      }
      $logoPath='uploads/logo/'.$newName;
    }

    $s=$conn->prepare('UPDATE pengaturan SET nama_instansi=?, alamat=?, kontak=?, logo=?, kota_ttd=?, jabatan_ttd=? WHERE id=1');
    $s->bind_param('ssssss',$nama,$alamat,$kontak,$logoPath,$kota,$jabatan);
    $s->execute(); $s->close();
    log_activity($conn,$uid,'Pengaturan laporan','Memperbarui identitas & logo laporan');
    flash('Pengaturan laporan berhasil disimpan. Logo dan identitas akan dipakai di cetak laporan.');
    redirect('?page=pengaturan');
  }
  throw new Exception('Aksi tidak dikenal.');
 }catch(Throwable $ex){if($conn->errno || $conn->connect_errno){@$conn->rollback();}flash($ex->getMessage(),'danger');$back=$_SERVER['HTTP_REFERER']??'index.php';redirect($back);}
}

$pageTitle=['dashboard'=>'Dashboard','barang'=>'Inventaris Barang','kategori'=>'Kategori Barang','users'=>'Manajemen Pengguna','peminjaman'=>'Data Peminjaman','laporan'=>'Laporan Peminjaman','log'=>'Log Aktivitas','ajukan'=>'Ajukan Peminjaman','riwayat'=>'Riwayat Peminjaman','pengaturan'=>'Pengaturan Laporan'][$page];
require __DIR__.'/includes/header.php';
if($page==='dashboard'){
 $q=$conn->query('SELECT COUNT(*) total FROM barang');$totalBarang=$q->fetch_assoc()['total'];
 $q=$conn->query("SELECT COUNT(*) total FROM peminjaman WHERE status='menunggu'");$waiting=$q->fetch_assoc()['total'];
 $q=$conn->query("SELECT COUNT(*) total FROM peminjaman WHERE status='disetujui'");$active=$q->fetch_assoc()['total'];
 // Peminjaman terlambat: status disetujui & sudah lewat tgl_kembali_rencana
 $q=$conn->query("SELECT COUNT(*) total FROM peminjaman WHERE status='disetujui' AND tgl_kembali_rencana < CURDATE()");$late=$q->fetch_assoc()['total'];
 $q=$conn->query('SELECT COALESCE(SUM(denda),0) total FROM pengembalian');$fines=$q->fetch_assoc()['total'];
 if($role==='peminjam'){$s=$conn->prepare("SELECT COUNT(*) n FROM peminjaman WHERE id_user=? AND status IN ('menunggu','disetujui')");$s->bind_param('i',$u['id_user']);$s->execute();$myActive=$s->get_result()->fetch_assoc()['n'];$s->close();}
 ?>
 <div class="welcome"><div><span class="eyebrow">RINGKASAN HARI INI</span><h2>Halo, <?= e($u['nama_lengkap']) ?> 👋</h2><p>Selamat datang di sistem peminjaman barang laboratorium.</p></div><div class="welcome-date"><?= date('d M Y') ?></div></div>
 <div class="stats-grid"><div class="stat-card"><div class="stat-icon blue">▣</div><span>Total Jenis Barang</span><strong><?= $totalBarang ?></strong><small>Inventaris aktif</small></div><?php if($role!=='peminjam'): ?><div class="stat-card"><div class="stat-icon green">⇄</div><span>Sedang Dipinjam</span><strong><?= $active ?></strong><small>Status disetujui</small></div><div class="stat-card"><div class="stat-icon amber">⚠</div><span>Peminjaman Terlambat</span><strong><?= $late ?></strong><small>Lewat rencana kembali</small></div><div class="stat-card"><div class="stat-icon purple">Rp</div><span>Total Denda</span><strong class="money"><?= rupiah($fines) ?></strong><small>Akumulasi pengembalian</small></div><div class="stat-card"><div class="stat-icon amber">◷</div><span>Menunggu Persetujuan</span><strong><?= $waiting ?></strong><small>Pengajuan baru</small></div><?php else: ?><div class="stat-card"><div class="stat-icon amber">◷</div><span>Peminjaman Aktif Saya</span><strong><?= $myActive ?></strong><small>Maksimal 3 transaksi</small></div><?php endif; ?></div>
 <div class="grid-two"><div class="panel"><div class="panel-head"><div><h3>Aktivitas Peminjaman Terbaru</h3><p>Data transaksi terbaru di sistem</p></div><a class="text-link" href="?page=<?= $role==='peminjam'?'riwayat':'peminjaman' ?>">Lihat semua →</a></div><?php $sql="SELECT p.id_peminjaman,u.nama_lengkap,b.nama_barang,p.jumlah,p.status,p.tgl_pinjam FROM peminjaman p JOIN users u ON p.id_user=u.id_user JOIN barang b ON p.id_barang=b.id_barang ".($role==='peminjam'?'WHERE p.id_user='.(int)$u['id_user']:'')." ORDER BY p.id_peminjaman DESC LIMIT 6";$rows=$conn->query($sql); ?><div class="table-wrap"><table><thead><tr><th>Peminjam</th><th>Barang</th><th>Tanggal</th><th>Status</th></tr></thead><tbody><?php if($rows->num_rows):while($r=$rows->fetch_assoc()): ?><tr><td><?= e($r['nama_lengkap']) ?></td><td><?= e($r['nama_barang']) ?> <small>×<?= $r['jumlah'] ?></small></td><td><?= e($r['tgl_pinjam']) ?></td><td><?= status_badge($r['status']) ?></td></tr><?php endwhile;else: ?><tr><td colspan="4" class="empty">Belum ada aktivitas peminjaman.</td></tr><?php endif; ?></tbody></table></div></div><div class="panel quick-panel"><h3>Akses Cepat</h3><p>Menu yang sering digunakan</p><a href="?page=barang" class="quick-link"><span>▣</span><div><b>Lihat Inventaris</b><small>Periksa ketersediaan barang</small></div><i>→</i></a><?php if($role==='peminjam'): ?><a href="?page=ajukan" class="quick-link"><span>＋</span><div><b>Ajukan Peminjaman</b><small>Buat pengajuan barang baru</small></div><i>→</i></a><?php else: ?><a href="?page=peminjaman" class="quick-link"><span>⇄</span><div><b>Kelola Peminjaman</b><small>Proses permintaan peminjaman</small></div><i>→</i></a><?php endif; ?></div></div>
 <?php
}elseif($page==='barang'){
 $canCrudBarang=in_array($role,['admin','petugas'],true);
 $search=trim($_GET['q']??'');ensure_unit_table($conn);$unitCnt=[];$ur=$conn->query('SELECT id_barang,COUNT(*) n FROM barang_unit GROUP BY id_barang');if($ur)while($x=$ur->fetch_assoc())$unitCnt[(int)$x['id_barang']]=(int)$x['n'];if(has_barcode_column($conn)){$s=$conn->prepare('SELECT b.*,k.nama_kategori FROM barang b JOIN kategori k ON b.id_kategori=k.id_kategori WHERE b.nama_barang LIKE CONCAT("%",?,"%") OR b.kode_barang LIKE CONCAT("%",?,"%") OR b.barcode LIKE CONCAT("%",?,"%") OR EXISTS(SELECT 1 FROM barang_unit u WHERE u.id_barang=b.id_barang AND u.kode_unit LIKE CONCAT("%",?,"%")) ORDER BY b.id_barang DESC');$s->bind_param('ssss',$search,$search,$search,$search);}else{$s=$conn->prepare('SELECT b.*,k.nama_kategori FROM barang b JOIN kategori k ON b.id_kategori=k.id_kategori WHERE b.nama_barang LIKE CONCAT("%",?,"%") OR b.kode_barang LIKE CONCAT("%",?,"%") ORDER BY b.id_barang DESC');$s->bind_param('ss',$search,$search);}$s->execute();$rows=$s->get_result();$edit=null;if($canCrudBarang&&isset($_GET['edit'])){$id=(int)$_GET['edit'];$x=$conn->prepare('SELECT * FROM barang WHERE id_barang=?');$x->bind_param('i',$id);$x->execute();$edit=$x->get_result()->fetch_assoc();$x->close();}
 ?>
 <div class="toolbar"><form class="search" method="get"><input type="hidden" name="page" value="barang"><input name="q" id="scanCari" data-scan="submit" value="<?= e($search) ?>" placeholder="Scan barcode atau ketik nama/kode barang..." autocomplete="off" autofocus><button class="btn outline">Cari</button><button type="button" class="btn outline" data-camera-target="scanCari">📷 Kamera</button></form><a class="btn outline" href="barcode.php" target="_blank">▥ Cetak Semua Barcode</a><?php if($canCrudBarang): ?><a class="btn primary" href="?page=barang&add=1">＋ Tambah Barang</a><?php endif; ?></div>
 <?php if($canCrudBarang&&(isset($_GET['add'])||$edit)): ?><div class="panel form-panel"><div class="panel-head"><div><h3><?= $edit?'Edit Barang':'Tambah Barang' ?></h3><p>Lengkapi informasi inventaris di bawah ini.</p></div></div><form method="post" class="form-grid"><?php csrf_field(); ?><input type="hidden" name="action" value="save_barang"><input type="hidden" name="id" value="<?= e($edit['id_barang']??'') ?>"><label>Kategori<select name="id_kategori" required><?php $cats=$conn->query('SELECT * FROM kategori ORDER BY nama_kategori');while($c=$cats->fetch_assoc()): ?><option value="<?= $c['id_kategori'] ?>" <?= ($edit['id_kategori']??'')==$c['id_kategori']?'selected':'' ?>><?= e($c['nama_kategori']) ?></option><?php endwhile; ?></select></label><label>Kode Barang<input name="kode_barang" required value="<?= e($edit['kode_barang']??'') ?>"></label><?php if(has_barcode_column($conn)): ?><label>Barcode<input name="barcode" value="<?= e($edit['barcode']??'') ?>" placeholder="Kosongkan untuk otomatis pakai kode barang"></label><?php endif; ?><label>Nama Barang<input name="nama_barang" required value="<?= e($edit['nama_barang']??'') ?>"></label><label>Stok<input type="number" min="0" name="stok" required value="<?= e($edit['stok']??0) ?>"></label><label>Kondisi<select name="kondisi"><option>baik</option><option <?= ($edit['kondisi']??'')==='rusak ringan'?'selected':'' ?>>rusak ringan</option><option <?= ($edit['kondisi']??'')==='rusak berat'?'selected':'' ?>>rusak berat</option></select></label><label class="span-2">Keterangan<input name="keterangan" value="<?= e($edit['keterangan']??'') ?>"></label><div class="form-actions"><button class="btn primary">Simpan Barang</button><a class="btn outline" href="?page=barang">Batal</a></div></form></div><?php endif; ?>
 <div class="panel"><div class="panel-head"><div><h3>Daftar Inventaris</h3><p><?= $rows->num_rows ?> data barang ditemukan</p></div></div><div class="table-wrap"><table><thead><tr><th>Kode<?= has_barcode_column($conn) ? ' / Barcode' : '' ?></th><th>Nama Barang</th><th>Kategori</th><th>Kondisi</th><th>Stok Tersedia</th><th>Aksi</th></tr></thead><tbody><?php if($rows->num_rows):while($b=$rows->fetch_assoc()): ?><tr><td><b><?= e($b['kode_barang']) ?></b><?php if(has_barcode_column($conn)): ?><small class="block">BC: <?= e($b['barcode']??'-') ?></small><?php endif; ?><small class="block"><?= (int)($unitCnt[(int)$b['id_barang']]??0) ?> unit berbarcode</small></td><td><?= e($b['nama_barang']) ?></td><td><?= e($b['nama_kategori']) ?></td><td><span class="badge <?= $b['kondisi']==='baik'?'success':'warning' ?>"><?= e($b['kondisi']) ?></span></td><td><b><?= $b['stok'] ?></b></td><td class="actions"><a class="text-link" href="barcode.php?id=<?= $b['id_barang'] ?>" target="_blank">Cetak Barcode Unit</a><?php if($canCrudBarang): ?><a class="text-link" href="?page=barang&edit=<?= $b['id_barang'] ?>">Edit</a><form method="post" onsubmit="return confirm('Hapus barang ini?')"><?php csrf_field(); ?><input type="hidden" name="action" value="delete_barang"><input type="hidden" name="id" value="<?= $b['id_barang'] ?>"><button class="link danger-text">Hapus</button></form><?php endif; ?></td></tr><?php endwhile;else: ?><tr><td colspan="6" class="empty">Barang tidak ditemukan.</td></tr><?php endif; ?></tbody></table></div></div>
 <?php
}elseif($page==='kategori'){
 $edit=null;if(isset($_GET['edit'])){$id=(int)$_GET['edit'];$s=$conn->prepare('SELECT * FROM kategori WHERE id_kategori=?');$s->bind_param('i',$id);$s->execute();$edit=$s->get_result()->fetch_assoc();$s->close();}$rows=$conn->query('SELECT k.*,COUNT(b.id_barang) jumlah FROM kategori k LEFT JOIN barang b ON k.id_kategori=b.id_kategori GROUP BY k.id_kategori ORDER BY k.id_kategori DESC'); ?>
 <div class="toolbar"><div></div><a class="btn primary" href="?page=kategori&add=1">＋ Tambah Kategori</a></div><?php if(isset($_GET['add'])||$edit): ?><div class="panel form-panel"><h3><?= $edit?'Edit':'Tambah' ?> Kategori</h3><form method="post" class="form-grid"><?php csrf_field(); ?><input type="hidden" name="action" value="save_kategori"><input type="hidden" name="id" value="<?= e($edit['id_kategori']??'') ?>"><label>Nama Kategori<input name="nama_kategori" required value="<?= e($edit['nama_kategori']??'') ?>"></label><label>Deskripsi<input name="deskripsi" value="<?= e($edit['deskripsi']??'') ?>"></label><div class="form-actions"><button class="btn primary">Simpan</button><a class="btn outline" href="?page=kategori">Batal</a></div></form></div><?php endif; ?><div class="panel"><div class="table-wrap"><table><thead><tr><th>Nama Kategori</th><th>Deskripsi</th><th>Jumlah Barang</th><th>Aksi</th></tr></thead><tbody><?php while($r=$rows->fetch_assoc()): ?><tr><td><b><?= e($r['nama_kategori']) ?></b></td><td><?= e($r['deskripsi']) ?></td><td><?= $r['jumlah'] ?></td><td class="actions"><a class="text-link" href="?page=kategori&edit=<?= $r['id_kategori'] ?>">Edit</a><form method="post" onsubmit="return confirm('Hapus kategori ini?')"><?php csrf_field(); ?><input type="hidden" name="action" value="delete_kategori"><input type="hidden" name="id" value="<?= $r['id_kategori'] ?>"><button class="link danger-text">Hapus</button></form></td></tr><?php endwhile; ?></tbody></table></div></div>
 <?php
}elseif($page==='users'){
 $edit=null;if(isset($_GET['edit'])){$id=(int)$_GET['edit'];$s=$conn->prepare('SELECT * FROM users WHERE id_user=?');$s->bind_param('i',$id);$s->execute();$edit=$s->get_result()->fetch_assoc();$s->close();}$rows=$conn->query('SELECT * FROM users ORDER BY id_user DESC'); ?>
 <div class="toolbar"><div></div><a class="btn primary" href="?page=users&add=1">＋ Tambah Pengguna</a></div><?php if(isset($_GET['add'])||$edit): ?><div class="panel form-panel"><h3><?= $edit?'Edit':'Tambah' ?> Pengguna</h3><form method="post" class="form-grid"><?php csrf_field(); ?><input type="hidden" name="action" value="save_user"><input type="hidden" name="id" value="<?= e($edit['id_user']??'') ?>"><label>Nama Lengkap<input name="nama_lengkap" required value="<?= e($edit['nama_lengkap']??'') ?>"></label><label>Username<input name="username" required value="<?= e($edit['username']??'') ?>"></label><label>Password<input type="password" name="password" <?= $edit?'':'required' ?> placeholder="<?= $edit?'Kosongkan jika tidak diubah':'Minimal 6 karakter' ?>"></label><label>Role<select name="role"><option value="admin" <?= ($edit['role']??'')==='admin'?'selected':'' ?>>Admin</option><option value="petugas" <?= ($edit['role']??'')==='petugas'?'selected':'' ?>>Petugas</option><option value="peminjam" <?= ($edit['role']??'peminjam')==='peminjam'?'selected':'' ?>>Peminjam</option></select></label><label>No. Telepon<input name="no_telp" value="<?= e($edit['no_telp']??'') ?>"></label><label>Status<select name="status"><option value="aktif">Aktif</option><option value="nonaktif" <?= ($edit['status']??'')==='nonaktif'?'selected':'' ?>>Nonaktif</option></select></label><div class="form-actions"><button class="btn primary">Simpan Pengguna</button><a class="btn outline" href="?page=users">Batal</a></div></form></div><?php endif; ?><div class="panel"><div class="table-wrap"><table><thead><tr><th>Nama</th><th>Username</th><th>Role</th><th>Status</th><th>Telepon</th><th>Aksi</th></tr></thead><tbody><?php while($r=$rows->fetch_assoc()): ?><tr><td><b><?= e($r['nama_lengkap']) ?></b></td><td><?= e($r['username']) ?></td><td><span class="badge info"><?= e($r['role']) ?></span></td><td><span class="badge <?= $r['status']==='aktif'?'success':'danger' ?>"><?= e($r['status']) ?></span></td><td><?= e($r['no_telp']) ?></td><td class="actions"><a class="text-link" href="?page=users&edit=<?= $r['id_user'] ?>">Edit</a><?php if($r['id_user']!=$u['id_user']): ?><form method="post" onsubmit="return confirm('Hapus pengguna ini?')"><?php csrf_field(); ?><input type="hidden" name="action" value="delete_user"><input type="hidden" name="id" value="<?= $r['id_user'] ?>"><button class="link danger-text">Hapus</button></form><?php endif; ?></td></tr><?php endwhile; ?></tbody></table></div></div>
 <?php
}elseif($page==='ajukan'){
 $unitMap=unit_codes_map($conn);$bcCol=has_barcode_column($conn)?'barcode':'kode_barang';$items=$conn->query("SELECT id_barang,kode_barang,{$bcCol} AS barcode,nama_barang,stok FROM barang WHERE kondisi<>'rusak berat' ORDER BY nama_barang"); ?>
 <div class="panel form-panel narrow"><div class="panel-head"><div><h3>Form Pengajuan Peminjaman</h3><p>Pastikan tanggal dan jumlah barang sudah benar.</p></div></div><form method="post" class="stack-form"><?php csrf_field(); ?><input type="hidden" name="action" value="ajukan"><label>Scan Barcode Barang<div class="scan-row"><input type="text" id="scanBarang" data-scan="select" data-target="#id_barang" placeholder="Klik di sini lalu scan barcode barang" autocomplete="off" autofocus><button type="button" class="btn outline" data-camera-target="scanBarang">📷 Kamera</button></div><small class="scan-status" id="scanStatus"></small></label><label>Pilih Barang<select name="id_barang" id="id_barang" required><?php while($it=$items->fetch_assoc()): ?><option value="<?= $it['id_barang'] ?>" data-kode="<?= e($it['kode_barang']) ?>" data-barcode="<?= e($it['barcode']) ?>" data-units="<?= e(implode(' ',$unitMap[(int)$it['id_barang']]??[])) ?>"><?= e($it['nama_barang']) ?> · <?= e($it['kode_barang']) ?> (stok <?= $it['stok'] ?>)</option><?php endwhile; ?></select></label><label>Jumlah<input type="number" name="jumlah" min="1" max="50" value="1" required></label><label>Tanggal Pinjam<input type="date" name="tgl_pinjam" min="<?= date('Y-m-d') ?>" value="<?= date('Y-m-d') ?>" required></label><label>Rencana Pengembalian<input type="date" name="tgl_kembali_rencana" min="<?= date('Y-m-d') ?>" value="<?= date('Y-m-d',strtotime('+3 days')) ?>" required></label><button class="btn primary">Kirim Pengajuan →</button></form></div>
 <?php
}elseif($page==='peminjaman'||$page==='riwayat'){
 $unitMap=unit_codes_map($conn);$where=$page==='riwayat'?'WHERE p.id_user='.(int)$u['id_user']:'';$rows=$conn->query("SELECT p.*,u.nama_lengkap,b.nama_barang,b.kode_barang,".(has_barcode_column($conn)?'b.barcode':'b.kode_barang')." AS barcode,pt.nama_lengkap nama_petugas,pg.tgl_kembali,pg.hari_terlambat,pg.denda FROM peminjaman p JOIN users u ON p.id_user=u.id_user JOIN barang b ON p.id_barang=b.id_barang LEFT JOIN users pt ON p.id_petugas=pt.id_user LEFT JOIN pengembalian pg ON p.id_peminjaman=pg.id_peminjaman $where ORDER BY p.id_peminjaman DESC"); ?>
 <div class="panel"><div class="panel-head"><div><h3><?= $page==='riwayat'?'Riwayat Peminjaman Saya':'Daftar Transaksi Peminjaman' ?></h3><p>Kelola dan pantau status transaksi peminjaman.</p></div><?php if($role==='peminjam'): ?><a class="btn primary" href="?page=ajukan">＋ Ajukan</a><?php endif; ?></div><?php if($page==='peminjaman'): ?><div class="scan-bar"><input type="text" id="scanPinjam" data-scan="filter" placeholder="Scan barcode barang untuk mencari transaksi / memproses pengembalian" autocomplete="off" autofocus><button type="button" class="btn outline" data-camera-target="scanPinjam">📷 Kamera</button><button type="button" class="btn outline" id="scanReset">Reset</button></div><small class="scan-status" id="scanStatus"></small><?php endif; ?><div class="table-wrap"><table><thead><tr><th>ID</th><?php if($page!=='riwayat'): ?><th>Peminjam</th><?php endif; ?><th>Barang</th><th>Jumlah</th><th>Rencana Kembali</th><th>Status</th><?php if($page==='peminjaman'): ?><th>Proses</th><?php else: ?><th>Denda</th><?php endif; ?><th>Struk</th></tr></thead><tbody><?php if($rows->num_rows):while($p=$rows->fetch_assoc()): ?><tr data-codes="<?= e(strtolower($p['kode_barang'].' '.$p['barcode'].' '.implode(' ',$unitMap[(int)$p['id_barang']]??[]))) ?>" data-status="<?= e($p['status']) ?>"><td>#<?= $p['id_peminjaman'] ?></td><?php if($page!=='riwayat'): ?><td><?= e($p['nama_lengkap']) ?></td><?php endif; ?><td><?= e($p['nama_barang']) ?><small class="block"><?= e($p['kode_barang']) ?></small></td><td><?= $p['jumlah'] ?></td><td><?= e($p['tgl_kembali_rencana']) ?></td><td><?= status_badge($p['status']) ?></td><?php if($page==='peminjaman'): ?><td><?php if($p['status']==='menunggu'): ?><div class="inline-actions"><form method="post"><?php csrf_field(); ?><input type="hidden" name="action" value="approve"><input type="hidden" name="id" value="<?= $p['id_peminjaman'] ?>"><button class="btn tiny success-btn">Setujui</button></form><form method="post" onsubmit="return confirm('Tolak pengajuan ini?')"><?php csrf_field(); ?><input type="hidden" name="action" value="reject"><input type="hidden" name="id" value="<?= $p['id_peminjaman'] ?>"><input type="hidden" name="catatan" value="Tidak disetujui petugas"><button class="btn tiny danger-btn">Tolak</button></form></div><?php elseif($p['status']==='disetujui'): ?><form method="post" class="return-form"><?php csrf_field(); ?><input type="hidden" name="action" value="return"><input type="hidden" name="id" value="<?= $p['id_peminjaman'] ?>"><input type="date" name="tgl_kembali" value="<?= date('Y-m-d') ?>" required><select name="kondisi_kembali"><option>baik</option><option>rusak ringan</option><option>rusak berat</option></select><button class="btn tiny primary">Proses Kembali</button></form><?php else: ?><small class="muted">—</small><?php endif; ?></td><?php else: ?><td><?= rupiah($p['denda']??0) ?></td><?php endif; ?><td class="actions"><?php $okS=in_array($p['status'],['disetujui','dikembalikan'],true); if($okS): ?><a class="text-link" href="struk.php?id=<?= (int)$p['id_peminjaman'] ?>&amp;jenis=pinjam" target="_blank">🧾 Pinjam</a><?php endif; if($p['status']==='dikembalikan'): ?><a class="text-link" href="struk.php?id=<?= (int)$p['id_peminjaman'] ?>&amp;jenis=kembali" target="_blank">🧾 Kembali</a><?php endif; if(!$okS): ?><small class="muted">—</small><?php endif; ?></td></tr><?php endwhile;else: ?><tr><td colspan="9" class="empty">Belum ada data peminjaman.</td></tr><?php endif; ?></tbody></table></div></div>
 <?php
}elseif($page==='laporan'){
 $keyword=trim($_GET['q']??''); $statusFilter=$_GET['status']??''; $from=$_GET['dari']??''; $to=$_GET['sampai']??'';
 $where=[]; $types=''; $params=[];
 if($keyword!==''){ $where[]='(peminjam LIKE ? OR nama_barang LIKE ? OR nama_kategori LIKE ? OR CAST(id_peminjaman AS CHAR) LIKE ?)'; $like='%'.$keyword.'%'; array_push($params,$like,$like,$like,$like); $types.='ssss'; }
 if(in_array($statusFilter,['menunggu','disetujui','ditolak','dikembalikan'],true)){ $where[]='status=?'; $params[]=$statusFilter; $types.='s'; }
 if(preg_match('/^\\d{4}-\\d{2}-\\d{2}$/',$from)){ $where[]='tgl_pinjam>=?'; $params[]=$from; $types.='s'; }
 if(preg_match('/^\\d{4}-\\d{2}-\\d{2}$/',$to)){ $where[]='tgl_pinjam<=?'; $params[]=$to; $types.='s'; }
 $whereSql=$where?' WHERE '.implode(' AND ',$where):'';
 $countSql='SELECT COUNT(*) total FROM v_laporan_peminjaman'.$whereSql; $countStmt=$conn->prepare($countSql); if($types!=='')$countStmt->bind_param($types,...$params); $countStmt->execute(); $totalRows=(int)$countStmt->get_result()->fetch_assoc()['total']; $countStmt->close();
 $perPage=10; $totalPages=max(1,(int)ceil($totalRows/$perPage)); $currentPage=max(1,min($totalPages,(int)($_GET['hal']??1))); $offset=($currentPage-1)*$perPage;
 $sql='SELECT * FROM v_laporan_peminjaman'.$whereSql.' ORDER BY id_peminjaman DESC LIMIT ? OFFSET ?'; $stmt=$conn->prepare($sql); $bindTypes=$types.'ii'; $bindParams=array_merge($params,[$perPage,$offset]); $stmt->bind_param($bindTypes,...$bindParams); $stmt->execute(); $rows=$stmt->get_result();
 $filterQuery=http_build_query(array_filter(['q'=>$keyword,'status'=>$statusFilter,'dari'=>$from,'sampai'=>$to],fn($v)=>$v!=='')); ?>
 <div class="toolbar"><div><p class="muted">Ringkasan transaksi peminjaman dan pengembalian. Gunakan filter untuk menyaring data laporan.</p></div><div class="inline-actions report-export-actions"><a class="btn outline" href="report_print.php?<?= e($filterQuery) ?>" target="_blank" rel="noopener">🖨 Cetak Laporan</a><a class="btn primary" href="report_pdf.php?<?= e($filterQuery) ?>">⬇ Unduh PDF</a></div></div>
 <div class="panel" style="padding:16px;margin-bottom:16px"><form method="get" class="report-filter"><input type="hidden" name="page" value="laporan"><div><label>Cari data</label><input type="search" name="q" value="<?= e($keyword) ?>" placeholder="Nama peminjam, barang, kategori, ID"></div><div><label>Status</label><select name="status"><option value="">Semua status</option><?php foreach(['menunggu','disetujui','ditolak','dikembalikan'] as $st): ?><option value="<?= $st ?>" <?= $statusFilter===$st?'selected':'' ?>><?= ucfirst($st) ?></option><?php endforeach; ?></select></div><div><label>Dari tanggal pinjam</label><input type="date" name="dari" value="<?= e($from) ?>"></div><div><label>Sampai tanggal pinjam</label><input type="date" name="sampai" value="<?= e($to) ?>"></div><div class="filter-actions"><button class="btn primary" type="submit">Terapkan Filter</button><a class="btn outline" href="?page=laporan">Reset</a></div></form></div>
 <div class="panel"><div class="panel-head"><div><h3>Data Laporan</h3><p>Menampilkan <?= $totalRows?($offset+1):0 ?>–<?= min($offset+$perPage,$totalRows) ?> dari <?= $totalRows ?> data</p></div></div><div class="table-wrap"><table><thead><tr><th>ID</th><th>Peminjam</th><th>Barang</th><th>Kategori</th><th>Jumlah</th><th>Tgl Pinjam</th><th>Rencana Kembali</th><th>Tgl Kembali</th><th>Denda</th><th>Status</th></tr></thead><tbody><?php if($rows->num_rows): while($r=$rows->fetch_assoc()): ?><tr><td>#<?= $r['id_peminjaman'] ?></td><td><?= e($r['peminjam']) ?></td><td><?= e($r['nama_barang']) ?></td><td><?= e($r['nama_kategori']) ?></td><td><?= $r['jumlah'] ?></td><td><?= e($r['tgl_pinjam']) ?></td><td><?= e($r['tgl_kembali_rencana']) ?></td><td><?= e($r['tgl_kembali']??'-') ?></td><td><?= rupiah($r['denda']) ?></td><td><?= status_badge($r['status']) ?></td></tr><?php endwhile; else: ?><tr><td colspan="10" style="text-align:center;padding:24px">Tidak ada data yang sesuai filter.</td></tr><?php endif; ?></tbody></table></div>
 <div class="pagination"><?php if($currentPage>1): ?><a class="btn outline" href="?page=laporan&<?= e($filterQuery) ?>&hal=<?= $currentPage-1 ?>">‹ Sebelumnya</a><?php endif; ?><span>Halaman <?= $currentPage ?> dari <?= $totalPages ?></span><?php if($currentPage<$totalPages): ?><a class="btn outline" href="?page=laporan&<?= e($filterQuery) ?>&hal=<?= $currentPage+1 ?>">Berikutnya ›</a><?php endif; ?></div></div>
 <?php $stmt->close();
}elseif($page==='log'){
 $rows=$conn->query('SELECT l.*,u.nama_lengkap FROM log_aktivitas l LEFT JOIN users u ON l.id_user=u.id_user ORDER BY l.waktu DESC LIMIT 200'); ?>
 <div class="panel"><div class="panel-head"><div><h3>Riwayat Aktivitas Sistem</h3><p>200 aktivitas terbaru.</p></div></div><div class="table-wrap"><table><thead><tr><th>Waktu</th><th>Pengguna</th><th>Aktivitas</th><th>Keterangan</th></tr></thead><tbody><?php while($r=$rows->fetch_assoc()): ?><tr><td><?= e($r['waktu']) ?></td><td><?= e($r['nama_lengkap']??'Sistem') ?></td><td><b><?= e($r['aktivitas']) ?></b></td><td><?= e($r['keterangan']) ?></td></tr><?php endwhile; ?></tbody></table></div></div>
 <?php
}elseif($page==='pengaturan'){
 $pg=get_pengaturan($conn);
 $logoSrc=logo_url($pg);
 ?>
 <div class="toolbar"><div><p class="muted">Atur identitas instansi dan logo yang tampil di kop laporan cetak &amp; PDF. Perubahan langsung dipakai saat mencetak laporan.</p></div><div class="inline-actions"><a class="btn outline" href="report_print.php" target="_blank" rel="noopener">🖨 Pratinjau Laporan</a></div></div>
 <div class="panel" style="max-width:720px">
  <div class="panel-head"><div><h3>Identitas &amp; Logo Laporan</h3><p>Data ini muncul di header laporan peminjaman.</p></div></div>
  <form method="post" enctype="multipart/form-data" style="padding:16px;display:grid;gap:14px">
   <?php csrf_field(); ?>
   <input type="hidden" name="action" value="save_pengaturan">
   <div>
    <label>Nama Instansi / Sekolah</label>
    <input type="text" name="nama_instansi" value="<?= e($pg['nama_instansi']) ?>" required maxlength="150" placeholder="Contoh: SMK Negeri 1 Contoh">
   </div>
   <div>
    <label>Alamat</label>
    <input type="text" name="alamat" value="<?= e($pg['alamat']) ?>" required maxlength="255" placeholder="Jl. Contoh No. 1, Kecamatan, Kabupaten">
   </div>
   <div>
    <label>Kontak (telepon / email)</label>
    <input type="text" name="kontak" value="<?= e($pg['kontak']) ?>" maxlength="120" placeholder="(0352) 123456 / lab@sekolah.sch.id">
   </div>
   <div class="grid-two" style="gap:12px">
    <div>
     <label>Kota tanda tangan</label>
     <input type="text" name="kota_ttd" value="<?= e($pg['kota_ttd']) ?>" maxlength="80" placeholder="Ponorogo">
    </div>
    <div>
     <label>Jabatan tanda tangan</label>
     <input type="text" name="jabatan_ttd" value="<?= e($pg['jabatan_ttd']) ?>" maxlength="120" placeholder="Kepala Laboratorium">
    </div>
   </div>
   <div>
    <label>Logo laporan</label>
    <div style="display:flex;gap:16px;align-items:flex-start;flex-wrap:wrap;margin-top:6px">
     <div style="width:88px;height:88px;border:1px solid #cbd5e1;border-radius:12px;display:flex;align-items:center;justify-content:center;background:#f8fafc;overflow:hidden">
      <?php if($logoSrc): ?>
       <img src="<?= e($logoSrc) ?>" alt="Logo" style="max-width:100%;max-height:100%;object-fit:contain">
      <?php else: ?>
       <span style="font-size:11px;color:#94a3b8;text-align:center;padding:6px">Belum ada<br>logo</span>
      <?php endif; ?>
     </div>
     <div style="flex:1;min-width:220px">
      <input type="file" name="logo" accept="image/jpeg,image/png,image/gif,image/webp">
      <small class="muted" style="display:block;margin-top:6px">Format: JPG, PNG, GIF, atau WEBP. Maksimal 2 MB. Disarankan persegi / bundar agar rapi di kop laporan.</small>
      <?php if($logoSrc): ?>
       <label style="display:flex;align-items:center;gap:8px;margin-top:10px;font-weight:500">
        <input type="checkbox" name="hapus_logo" value="1"> Hapus logo saat ini
       </label>
      <?php endif; ?>
     </div>
    </div>
   </div>
   <div style="display:flex;gap:10px;margin-top:4px">
    <button type="submit" class="btn primary">Simpan Pengaturan</button>
    <a class="btn outline" href="?page=laporan">Kembali ke Laporan</a>
   </div>
  </form>
 </div>
 <?php }
require __DIR__.'/includes/footer.php';
