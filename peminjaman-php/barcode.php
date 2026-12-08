<?php
require_once __DIR__.'/includes/functions.php';
require_login();
$ids = [];
if (isset($_GET['id'])) { $ids[] = (int)$_GET['id']; }
if ($ids) {
  $id=$ids[0]; $stmt=$conn->prepare('SELECT id_barang,kode_barang,barcode,nama_barang FROM barang WHERE id_barang=?');
  $stmt->bind_param('i',$id); $stmt->execute(); $result=$stmt->get_result();
} else {
  $result=$conn->query('SELECT id_barang,kode_barang,barcode,nama_barang FROM barang ORDER BY nama_barang');
}
$items=[]; while($row=$result->fetch_assoc()) { $value=trim((string)($row['barcode']??'')); if($value==='') $value=trim((string)$row['kode_barang']); $row['barcode_value']=$value; $items[]=$row; }
?>
<!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Cetak Barcode Barang - LabPinjam</title>
<script src="https://cdn.jsdelivr.net/npm/jsbarcode@3.11.6/dist/JsBarcode.all.min.js"></script>
<style>
*{box-sizing:border-box}body{font-family:Arial,sans-serif;color:#111;background:#f3f4f6;margin:0;padding:24px}.toolbar{max-width:900px;margin:0 auto 18px;display:flex;gap:10px;align-items:center;justify-content:space-between}.toolbar button,.toolbar a{border:0;border-radius:7px;padding:10px 16px;background:#1d4ed8;color:white;text-decoration:none;font-weight:600;cursor:pointer}.toolbar a{background:#64748b}.sheet{max-width:900px;margin:auto;background:white;padding:12mm;display:grid;grid-template-columns:repeat(3,1fr);gap:8mm 5mm}.label{border:1px dashed #aaa;min-height:38mm;padding:5mm 3mm;text-align:center;display:flex;flex-direction:column;justify-content:center;align-items:center;break-inside:avoid}.name{font-weight:700;font-size:12px;margin-bottom:4px}.code{font-size:10px;margin-top:2px;letter-spacing:.5px}.barcode{width:100%;max-width:220px;height:58px}.empty{grid-column:1/-1;text-align:center;padding:40px}@media print{body{background:white;padding:0}.toolbar{display:none}.sheet{max-width:none;padding:8mm;gap:6mm 4mm}.label{border:1px dashed #bbb;min-height:36mm}.barcode{height:52px}@page{size:A4;margin:8mm}}
</style></head><body>
<div class="toolbar"><div><b>Label Barcode Barang</b><div style="font-size:12px;color:#555;margin-top:4px">Total <?= count($items) ?> label</div></div><div><a href="index.php?page=barang">Kembali</a> <button onclick="window.print()">Cetak / Simpan PDF</button></div></div>
<div class="sheet">
<?php if($items): foreach($items as $i=>$item): ?>
<div class="label"><div class="name"><?= e($item['nama_barang']) ?></div><svg class="barcode" data-value="<?= e($item['barcode_value']) ?>"></svg><div class="code"><?= e($item['barcode_value']) ?></div></div>
<?php endforeach; else: ?><div class="empty">Data barang tidak ditemukan.</div><?php endif; ?>
</div>
<script>
document.querySelectorAll('.barcode').forEach(function(svg){
 const value=svg.getAttribute('data-value');
 if(window.JsBarcode){ JsBarcode(svg,value,{format:'CODE128',lineColor:'#000',width:1.6,height:48,displayValue:false,margin:2}); }
 else { svg.outerHTML='<div style="color:#b91c1c;font-size:11px">Library barcode tidak termuat. Periksa koneksi internet lalu muat ulang.</div>'; }
});
</script></body></html>
