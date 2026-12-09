<?php
require_once __DIR__.'/includes/functions.php';
require_login();
date_default_timezone_set('Asia/Jakarta');
$u = current_user(); $uid = (int)$u['id_user']; $role = $u['role'];
$id = (int)($_GET['id'] ?? 0);
$jenis = (($_GET['jenis'] ?? 'pinjam') === 'kembali') ? 'kembali' : 'pinjam';

$st = $conn->prepare("SELECT p.id_peminjaman,p.id_user,p.jumlah,p.tgl_pinjam,p.tgl_kembali_rencana,p.status,
    u.nama_lengkap,u.username,b.nama_barang,b.kode_barang,pt.nama_lengkap AS nama_petugas,
    pg.id_pengembalian,pg.tgl_kembali,pg.kondisi_kembali,pg.hari_terlambat,pg.denda,pgt.nama_lengkap AS nama_petugas_kembali
  FROM peminjaman p
  JOIN users u ON p.id_user=u.id_user
  JOIN barang b ON p.id_barang=b.id_barang
  LEFT JOIN users pt ON p.id_petugas=pt.id_user
  LEFT JOIN pengembalian pg ON p.id_peminjaman=pg.id_peminjaman
  LEFT JOIN users pgt ON pg.id_petugas=pgt.id_user
  WHERE p.id_peminjaman=? LIMIT 1");
$st->bind_param('i', $id);
$st->execute();
$r = $st->get_result()->fetch_assoc();
$st->close();

if (!$r) { http_response_code(404); exit('Data transaksi tidak ditemukan.'); }
// Peminjam hanya boleh melihat struk miliknya sendiri
if ($role === 'peminjam' && (int)$r['id_user'] !== $uid) { http_response_code(403); exit('Akses ditolak.'); }

function sk_tgl($d){ return $d ? date('d/m/Y', strtotime($d)) : '-'; }
function sk_row($l, $v, $bold = false){ echo '<div class="row"><span>'.e($l).'</span><span'.($bold ? ' class="b"' : '').'>'.e($v).'</span></div>'; }

$unavailable = null;
if ($jenis === 'pinjam' && !in_array($r['status'], ['disetujui','dikembalikan'], true)) {
  $unavailable = 'Struk peminjaman baru tersedia setelah pengajuan disetujui petugas.';
}
if ($jenis === 'kembali' && ($r['status'] !== 'dikembalikan' || empty($r['id_pengembalian']))) {
  $unavailable = 'Struk pengembalian baru tersedia setelah barang dikembalikan.';
}
$noPinjam  = 'PJM-'.str_pad((string)$r['id_peminjaman'], 6, '0', STR_PAD_LEFT);
$noKembali = $r['id_pengembalian'] ? 'KBL-'.str_pad((string)$r['id_pengembalian'], 6, '0', STR_PAD_LEFT) : '';
?>
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Struk <?= e($jenis === 'kembali' ? 'Pengembalian' : 'Peminjaman') ?> <?= e($noPinjam) ?></title>
<style>
  *{box-sizing:border-box}
  body{margin:0;background:#e5e7eb;font:12px/1.5 "Courier New",Courier,monospace;color:#000;padding:16px}
  .toolbar{width:80mm;max-width:100%;margin:0 auto 10px;display:flex;gap:8px;flex-wrap:wrap}
  .toolbar button,.toolbar a{border:0;border-radius:6px;padding:9px 12px;background:#1d4ed8;color:#fff;font:600 12px Arial,sans-serif;cursor:pointer;text-decoration:none}
  .toolbar .alt{background:#64748b}
  .struk{width:80mm;max-width:100%;margin:0 auto;background:#fff;padding:5mm 4mm;box-shadow:0 2px 10px #0002}
  .c{text-align:center}.b{font-weight:700}
  .title{font:800 16px Arial,sans-serif;letter-spacing:1px}
  .hr{border-top:1px dashed #000;margin:7px 0}
  .row{display:flex;justify-content:space-between;gap:8px}
  .row span:first-child{flex:none}
  .row span:last-child{text-align:right;word-break:break-word}
  .big{font-size:14px}
  .note{font-size:10px;line-height:1.4}
  @page{size:80mm auto;margin:2mm}
  @media print{
    body{background:#fff;padding:0}
    .toolbar{display:none}
    .struk{width:auto;margin:0;padding:0;box-shadow:none}
  }
</style>
</head>
<body>
<div class="toolbar">
  <?php if (!$unavailable): ?><button onclick="window.print()">🖨 Cetak Struk</button><?php endif; ?>
  <?php if ($jenis === 'pinjam' && $r['status'] === 'dikembalikan'): ?><a class="alt" href="struk.php?id=<?= (int)$r['id_peminjaman'] ?>&amp;jenis=kembali">Lihat Struk Pengembalian</a><?php endif; ?>
  <?php if ($jenis === 'kembali'): ?><a class="alt" href="struk.php?id=<?= (int)$r['id_peminjaman'] ?>&amp;jenis=pinjam">Lihat Struk Peminjaman</a><?php endif; ?>
  <button class="alt" onclick="window.close()">Tutup</button>
</div>

<div class="struk">
<?php if ($unavailable): ?>
  <div class="c b">LABPINJAM</div>
  <div class="hr"></div>
  <p class="c"><?= e($unavailable) ?></p>
<?php else: ?>
  <div class="c title">LABPINJAM</div>
  <div class="c note">Sistem Peminjaman Barang Laboratorium</div>
  <div class="hr"></div>
  <div class="c b big"><?= $jenis === 'kembali' ? 'STRUK PENGEMBALIAN' : 'STRUK PEMINJAMAN' ?></div>
  <?php if ($jenis === 'kembali'): ?>
    <?php sk_row('No', $noKembali); sk_row('Ref', $noPinjam); ?>
  <?php else: ?>
    <?php sk_row('No', $noPinjam); ?>
  <?php endif; ?>
  <?php sk_row('Dicetak', date('d/m/Y H:i')); ?>
  <div class="hr"></div>
  <?php
    sk_row('Peminjam', $r['nama_lengkap']);
    sk_row('Username', $r['username']);
    sk_row('Barang', $r['nama_barang']);
    sk_row('Kode', $r['kode_barang']);
    sk_row('Jumlah', $r['jumlah'].' unit');
  ?>
  <div class="hr"></div>
  <?php if ($jenis === 'pinjam'): ?>
    <?php
      sk_row('Tgl Pinjam', sk_tgl($r['tgl_pinjam']));
      sk_row('Harus Kembali', sk_tgl($r['tgl_kembali_rencana']), true);
      sk_row('Disetujui', $r['nama_petugas'] ?: '-');
      sk_row('Status', 'DISETUJUI');
    ?>
    <div class="hr"></div>
    <div class="note c">Tunjukkan struk ini saat mengembalikan barang.<br>Denda keterlambatan Rp2.000 per barang per hari.</div>
  <?php else: ?>
    <?php
      sk_row('Tgl Pinjam', sk_tgl($r['tgl_pinjam']));
      sk_row('Harus Kembali', sk_tgl($r['tgl_kembali_rencana']));
      sk_row('Tgl Kembali', sk_tgl($r['tgl_kembali']), true);
      sk_row('Terlambat', (int)$r['hari_terlambat'].' hari');
      sk_row('Kondisi', ucfirst((string)$r['kondisi_kembali']));
      sk_row('Diterima', $r['nama_petugas_kembali'] ?: '-');
    ?>
    <div class="hr"></div>
    <div class="row b big"><span>DENDA</span><span><?= e(rupiah($r['denda'] ?? 0)) ?></span></div>
    <?php if ((float)$r['denda'] <= 0): ?><div class="note c">Tidak ada denda. Terima kasih.</div><?php endif; ?>
  <?php endif; ?>
  <div class="hr"></div>
  <div class="c note">*** Simpan sebagai bukti ***</div>
<?php endif; ?>
</div>
</body>
</html>
