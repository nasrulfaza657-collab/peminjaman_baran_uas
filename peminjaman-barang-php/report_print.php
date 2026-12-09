<?php
require_once __DIR__.'/includes/functions.php';
require_login();
require_role(['admin','petugas']);
date_default_timezone_set('Asia/Jakarta');

$keyword = trim($_GET['q'] ?? '');
$status = $_GET['status'] ?? '';
$from = $_GET['dari'] ?? '';
$to = $_GET['sampai'] ?? '';

$where = [];
$types = '';
$params = [];
if ($keyword !== '') {
    $where[] = '(peminjam LIKE ? OR nama_barang LIKE ? OR nama_kategori LIKE ? OR CAST(id_peminjaman AS CHAR) LIKE ?)';
    $like = '%'.$keyword.'%';
    array_push($params, $like, $like, $like, $like);
    $types .= 'ssss';
}
if (in_array($status, ['menunggu','disetujui','ditolak','dikembalikan'], true)) {
    $where[] = 'status = ?'; $params[] = $status; $types .= 's';
}
if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) {
    $where[] = 'tgl_pinjam >= ?'; $params[] = $from; $types .= 's';
}
if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $to)) {
    $where[] = 'tgl_pinjam <= ?'; $params[] = $to; $types .= 's';
}
$sql = 'SELECT * FROM v_laporan_peminjaman'.($where ? ' WHERE '.implode(' AND ', $where) : '').' ORDER BY id_peminjaman DESC';
$stmt = $conn->prepare($sql);
if ($types !== '') $stmt->bind_param($types, ...$params);
$stmt->execute();
$result = $stmt->get_result();
$rows = [];
while ($row = $result->fetch_assoc()) $rows[] = $row;
$stmt->close();

/* Identitas & logo diambil dari Pengaturan Laporan (admin). */
$pg = get_pengaturan($conn);
$instansi = $pg['nama_instansi'];
$alamat = $pg['alamat'];
$kontak = $pg['kontak'];
$kotaTtd = $pg['kota_ttd'];
$jabatanTtd = $pg['jabatan_ttd'];
$logoSrc = logo_url($pg);
$counts = ['menunggu'=>0, 'disetujui'=>0, 'ditolak'=>0, 'dikembalikan'=>0];
foreach ($rows as $row) if (isset($counts[$row['status']])) $counts[$row['status']]++;
function rp_date($value) { return $value ? date('d/m/Y', strtotime($value)) : '-'; }
function rp_status($value) { return ucfirst((string)$value); }
$filters = [];
if ($keyword !== '') $filters[] = 'Kata kunci: '.$keyword;
if ($status !== '') $filters[] = 'Status: '.rp_status($status);
if ($from !== '') $filters[] = 'Dari: '.rp_date($from);
if ($to !== '') $filters[] = 'Sampai: '.rp_date($to);
?>
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Laporan Peminjaman Barang</title>
<style>
*{box-sizing:border-box}
body{margin:0;background:#e9edf2;color:#172033;font:12px/1.45 Arial,Helvetica,sans-serif}
.toolbar{max-width:1100px;margin:18px auto;display:flex;justify-content:space-between;gap:10px;align-items:center}
.toolbar a,.toolbar button{border:0;border-radius:6px;padding:10px 15px;background:#1d4ed8;color:#fff;text-decoration:none;font-weight:700;cursor:pointer}
.toolbar a.secondary{background:#475569}
.sheet{width:297mm;min-height:210mm;margin:0 auto 24px;padding:13mm 14mm;background:#fff;box-shadow:0 4px 24px #0f172a18}
.letterhead{display:grid;grid-template-columns:75px 1fr 75px;align-items:center;border-bottom:3px double #111;padding-bottom:10px;text-align:center}
.logo-placeholder{width:58px;height:58px;border:1px solid #9ca3af;border-radius:50%;display:flex;align-items:center;justify-content:center;font-size:9px;color:#64748b;margin:auto;overflow:hidden;background:#fff}
.logo-placeholder img{width:100%;height:100%;object-fit:contain}
.letterhead h1{font-size:17px;margin:0 0 4px;letter-spacing:.5px;text-transform:uppercase}
.letterhead p{margin:1px 0;font-size:10px}
.document-title{text-align:center;margin:18px 0 12px}
.document-title h2{font-size:15px;text-decoration:underline;margin:0 0 3px;letter-spacing:.5px}
.document-title p{margin:0;font-size:11px}
.meta{display:flex;justify-content:space-between;gap:20px;margin:10px 0;font-size:10px}
.summary{display:flex;gap:8px;margin:10px 0 14px}
.summary span{border:1px solid #aab3c2;padding:5px 9px;flex:1;text-align:center;font-size:10px}
table{width:100%;border-collapse:collapse;font-size:9px}
thead{display:table-header-group}
th,td{border:1px solid #667085;padding:6px 5px;vertical-align:top}
th{background:#e9eef5;text-align:center;font-weight:700}
td.center{text-align:center}
td.money{text-align:right;white-space:nowrap}
tbody tr:nth-child(even){background:#f8fafc}
.no-data{text-align:center;padding:22px}
.signature{display:flex;justify-content:flex-end;margin-top:22px;page-break-inside:avoid}
.signature-box{width:235px;text-align:center;font-size:10px}
.signature-space{height:58px}
.footer{display:flex;justify-content:space-between;border-top:1px solid #cbd5e1;padding-top:6px;margin-top:18px;font-size:9px;color:#475569}
@page{size:A4 landscape;margin:0}
@media print{
 body{background:#fff;font-size:10px}
 .toolbar{display:none!important}
 .sheet{width:auto;min-height:0;margin:0;padding:11mm 12mm;box-shadow:none}
 tr,td,th,.summary,.signature{break-inside:avoid}
 thead{display:table-header-group}
}
</style>
</head>
<body>
<div class="toolbar">
  <a class="secondary" href="index.php?page=laporan">← Kembali ke Laporan</a>
  <div><button type="button" onclick="window.print()">🖨 Cetak Laporan</button></div>
</div>
<main class="sheet">
  <header class="letterhead">
    <div class="logo-placeholder"><?php if($logoSrc): ?><img src="<?= e($logoSrc) ?>" alt="Logo"><?php else: ?>LOGO<?php endif; ?></div>
    <div>
      <h1><?= e($instansi) ?></h1>
      <p><?= e($alamat) ?></p>
      <?php if($kontak!==''): ?><p><?= e($kontak) ?></p><?php endif; ?>
    </div>
    <div class="logo-placeholder"><?php if($logoSrc): ?><img src="<?= e($logoSrc) ?>" alt="Logo"><?php else: ?>LOGO<?php endif; ?></div>
  </header>
  <section class="document-title">
    <h2>LAPORAN PEMINJAMAN BARANG</h2>
    <p>Sistem Informasi Inventaris dan Peminjaman Barang Laboratorium</p>
  </section>
  <div class="meta">
    <div><strong>Periode laporan:</strong> <?= $from ? e(rp_date($from)) : 'Seluruh periode' ?><?= $to ? ' s.d. '.e(rp_date($to)) : '' ?></div>
    <div><strong>Tanggal cetak:</strong> <?= date('d/m/Y H:i') ?> WIB</div>
  </div>
  <?php if ($filters): ?><p style="font-size:10px;margin:0 0 8px"><strong>Filter diterapkan:</strong> <?= e(implode(' | ', $filters)) ?></p><?php endif; ?>
  <div class="summary">
    <span><strong>Total Data</strong><br><?= count($rows) ?> transaksi</span>
    <span><strong>Menunggu</strong><br><?= $counts['menunggu'] ?></span>
    <span><strong>Disetujui</strong><br><?= $counts['disetujui'] ?></span>
    <span><strong>Ditolak</strong><br><?= $counts['ditolak'] ?></span>
    <span><strong>Dikembalikan</strong><br><?= $counts['dikembalikan'] ?></span>
  </div>
  <table>
    <thead><tr>
      <th style="width:4%">No.</th><th style="width:7%">No. Transaksi</th><th style="width:14%">Nama Peminjam</th>
      <th style="width:16%">Nama Barang</th><th style="width:11%">Kategori</th><th style="width:5%">Jumlah</th>
      <th style="width:9%">Tgl. Pinjam</th><th style="width:10%">Rencana Kembali</th><th style="width:9%">Tgl. Kembali</th>
      <th style="width:9%">Denda</th><th style="width:10%">Status</th>
    </tr></thead>
    <tbody>
    <?php if (!$rows): ?><tr><td colspan="11" class="no-data">Tidak ada data peminjaman untuk filter yang dipilih.</td></tr>
    <?php else: foreach ($rows as $i=>$r): ?>
      <tr>
        <td class="center"><?= $i+1 ?></td>
        <td class="center">PJM-<?= str_pad((string)$r['id_peminjaman'],6,'0',STR_PAD_LEFT) ?></td>
        <td><?= e($r['peminjam']) ?></td><td><?= e($r['nama_barang']) ?></td><td><?= e($r['nama_kategori']) ?></td>
        <td class="center"><?= (int)$r['jumlah'] ?></td><td class="center"><?= e(rp_date($r['tgl_pinjam'])) ?></td>
        <td class="center"><?= e(rp_date($r['tgl_kembali_rencana'])) ?></td><td class="center"><?= e(rp_date($r['tgl_kembali'])) ?></td>
        <td class="money"><?= e(rupiah($r['denda'])) ?></td><td class="center"><?= e(rp_status($r['status'])) ?></td>
      </tr>
    <?php endforeach; endif; ?>
    </tbody>
  </table>
  <section class="signature">
    <div class="signature-box">
      <p><?= e($kotaTtd) ?>, <?= date('d/m/Y') ?><br>Mengetahui,<br><?= e($jabatanTtd) ?></p>
      <div class="signature-space"></div>
      <p><strong>(........................................)</strong><br>NIP. ................................</p>
    </div>
  </section>
  <footer class="footer"><span>Dokumen dibuat oleh Sistem LabPinjam.</span><span>Jumlah: <?= count($rows) ?> transaksi</span></footer>
</main>
</body>
</html>
