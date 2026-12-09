<?php
require_once __DIR__.'/includes/functions.php';
require_login();

// Pastikan tabel unit ada (dibuat otomatis + barang lama diisi unitnya)
ensure_unit_table($conn);

$idBarang = isset($_GET['id']) ? (int)$_GET['id'] : 0;

// Setiap UNIT fisik = 1 label dengan kode unik (mis. BRG-001-001, BRG-001-002, ...)
$sql = 'SELECT u.id_unit, u.kode_unit, b.id_barang, b.nama_barang
        FROM barang_unit u JOIN barang b ON b.id_barang = u.id_barang'
     . ($idBarang ? ' WHERE b.id_barang = ?' : '')
     . ' ORDER BY b.nama_barang, u.no_unit';

$items = [];
try {
  if ($idBarang) {
    $stmt = $conn->prepare($sql);
    $stmt->bind_param('i', $idBarang);
    $stmt->execute();
    $result = $stmt->get_result();
  } else {
    $result = $conn->query($sql);
  }
  while ($row = $result->fetch_assoc()) {
    $row['barcode_value'] = $row['kode_unit'];
    $items[] = $row;
  }
} catch (Throwable $e) {
  http_response_code(500);
  exit('Gagal memuat data barang: ' . htmlspecialchars($e->getMessage()));
}

$hasBarcode = true;
$totalLabels = count($items);
?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Cetak Barcode Barang - LabPinjam</title>
  <script src="https://cdn.jsdelivr.net/npm/jsbarcode@3.11.6/dist/JsBarcode.all.min.js"></script>
  <style>
    *{box-sizing:border-box}
    body{font-family:Arial,sans-serif;color:#111;background:#f3f4f6;margin:0;padding:24px}
    .toolbar{max-width:900px;margin:0 auto 18px;display:flex;gap:10px;align-items:center;justify-content:space-between;flex-wrap:wrap}
    .toolbar button,.toolbar a{border:0;border-radius:7px;padding:10px 16px;background:#1d4ed8;color:white;text-decoration:none;font-weight:600;cursor:pointer}
    .toolbar a{background:#64748b}
    .sheet{max-width:900px;margin:auto;background:white;padding:12mm;display:grid;grid-template-columns:repeat(3,1fr);gap:8mm 5mm}
    .label{border:1px dashed #aaa;min-height:38mm;padding:5mm 3mm;text-align:center;display:flex;flex-direction:column;justify-content:center;align-items:center;break-inside:avoid}
    .name{font-weight:700;font-size:12px;margin-bottom:4px}
    .code{font-size:10px;margin-top:2px;letter-spacing:.5px}
    .barcode{width:100%;max-width:220px;height:58px}
    .empty{grid-column:1/-1;text-align:center;padding:40px}
    .notice{max-width:900px;margin:0 auto 12px;padding:10px 14px;background:#fff7ed;border:1px solid #fdba74;border-radius:8px;font-size:13px;color:#9a3412}
    .info{max-width:900px;margin:0 auto 12px;padding:10px 14px;background:#eff6ff;border:1px solid #93c5fd;border-radius:8px;font-size:13px;color:#1e40af}
    @media print{
      body{background:white;padding:0}
      .toolbar,.notice,.info{display:none}
      .sheet{max-width:none;padding:8mm;gap:6mm 4mm}
      .label{border:1px dashed #bbb;min-height:36mm}
      .barcode{height:52px}
      @page{size:A4;margin:8mm}
    }
  </style>
</head>
<body>
  <div class="toolbar">
    <div>
      <b>Label Barcode Barang</b>
      <div style="font-size:12px;color:#555;margin-top:4px">Total <?= $totalLabels ?> label<?= $totalLabels > 1 ? ' (1 label per unit, kode unik)' : '' ?></div>
    </div>
    <div>
      <a href="index.php?page=barang">Kembali</a>
      <button onclick="window.print()">Cetak / Simpan PDF</button>
    </div>
  </div>

  <?php if (!$hasBarcode): ?>
  <div class="notice">
    Kolom <code>barcode</code> belum ada di tabel <code>barang</code>. Label memakai <b>kode_barang</b>.
    Jalankan SQL berikut di phpMyAdmin agar fitur barcode lengkap:<br>
    <code>ALTER TABLE barang ADD COLUMN barcode VARCHAR(100) NULL AFTER kode_barang;</code>
  </div>
  <?php endif; ?>

  <div class="info">
    Setiap unit fisik mendapat <b>1 label dengan kode yang berbeda</b>, walaupun barangnya sama.
    Contoh: Laptop stok 3 → <code>BRG-001-001</code>, <code>BRG-001-002</code>, <code>BRG-001-003</code>.
  </div>

  <div class="sheet">
    <?php if ($items): foreach ($items as $item): ?>
      <div class="label">
        <div class="name"><?= e($item['nama_barang']) ?></div>
        <svg class="barcode" data-value="<?= e($item['barcode_value']) ?>"></svg>
        <div class="code"><?= e($item['barcode_value']) ?></div>
      </div>
    <?php endforeach; else: ?>
      <div class="empty">Belum ada unit barang. Tambahkan barang dengan stok &gt; 0 terlebih dahulu.</div>
    <?php endif; ?>
  </div>

  <script>
    document.querySelectorAll('.barcode').forEach(function(svg){
      const value = svg.getAttribute('data-value') || '';
      if (!value) {
        svg.outerHTML = '<div style="color:#b91c1c;font-size:11px">Nilai barcode kosong</div>';
        return;
      }
      if (window.JsBarcode) {
        try {
          JsBarcode(svg, value, {
            format: 'CODE128',
            lineColor: '#000',
            width: 1.6,
            height: 48,
            displayValue: false,
            margin: 2
          });
        } catch (err) {
          svg.outerHTML = '<div style="color:#b91c1c;font-size:11px">Barcode tidak valid: ' + value + '</div>';
        }
      } else {
        svg.outerHTML = '<div style="color:#b91c1c;font-size:11px">Library barcode tidak termuat. Periksa koneksi internet lalu muat ulang.</div>';
      }
    });
  </script>
</body>
</html>
