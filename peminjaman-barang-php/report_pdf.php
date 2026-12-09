<?php
require_once __DIR__.'/includes/functions.php';
require_login();
require_role(['admin','petugas']);
date_default_timezone_set('Asia/Jakarta');

$keyword=trim($_GET['q']??''); $status=$_GET['status']??''; $from=$_GET['dari']??''; $to=$_GET['sampai']??'';
$where=[]; $types=''; $params=[];
if($keyword!==''){ $where[]='(peminjam LIKE ? OR nama_barang LIKE ? OR nama_kategori LIKE ? OR CAST(id_peminjaman AS CHAR) LIKE ?)'; $v='%'.$keyword.'%'; array_push($params,$v,$v,$v,$v); $types.='ssss'; }
if(in_array($status,['menunggu','disetujui','ditolak','dikembalikan'],true)){ $where[]='status=?'; $params[]=$status; $types.='s'; }
if(preg_match('/^\d{4}-\d{2}-\d{2}$/',$from)){ $where[]='tgl_pinjam>=?'; $params[]=$from; $types.='s'; }
if(preg_match('/^\d{4}-\d{2}-\d{2}$/',$to)){ $where[]='tgl_pinjam<=?'; $params[]=$to; $types.='s'; }
$sql='SELECT * FROM v_laporan_peminjaman'.($where?' WHERE '.implode(' AND ',$where):'').' ORDER BY id_peminjaman DESC';
$stmt=$conn->prepare($sql); if($types!=='')$stmt->bind_param($types,...$params); $stmt->execute(); $res=$stmt->get_result(); $data=[]; while($r=$res->fetch_assoc())$data[]=$r; $stmt->close();

/* Identitas diambil dari Pengaturan Laporan (admin). Logo gambar hanya di cetak HTML. */
$pg=get_pengaturan($conn);
$instansi=$pg['nama_instansi'];
$alamat=$pg['alamat'];
$kontak=$pg['kontak'];
$kotaTtd=$pg['kota_ttd'];
$jabatanTtd=$pg['jabatan_ttd'];
function pdf_txt($s){$s=str_replace(["\r","\n"],' ',(string)$s);if(function_exists('iconv')){$x=@iconv('UTF-8','Windows-1252//TRANSLIT//IGNORE',$s);if($x!==false)$s=$x;}return str_replace(['\\','(',')'],['\\\\','\\(','\\)'],$s);}
function pdf_text($x,$y,$txt,$size=8,$bold=false){$font=$bold?'F2':'F1';return "BT /$font $size Tf 1 0 0 1 $x $y Tm (".pdf_txt($txt).") Tj ET\n";}
function pdf_line($x1,$y1,$x2,$y2){return sprintf("%.2f %.2f m %.2f %.2f l S\n",$x1,$y1,$x2,$y2);}
function pdf_center($txt,$y,$size=8,$bold=false){$w=strlen(pdf_txt($txt))*$size*0.48;return pdf_text(max(25,(842-$w)/2),$y,$txt,$size,$bold);}
function pdf_short($v,$max){$v=(string)$v;return strlen($v)>$max?substr($v,0,max(1,$max-3)).'...':$v;}
$counts=['menunggu'=>0,'disetujui'=>0,'ditolak'=>0,'dikembalikan'=>0];foreach($data as $r)if(isset($counts[$r['status']]))$counts[$r['status']]++;$totalStatus=array_sum($counts);
$pages=array_chunk($data,18);if(!$pages)$pages=[[]];$objects=[1=>'<< /Type /Catalog /Pages 2 0 R >>'];$pageIds=[];
$headers=['No','No. Transaksi','Peminjam','Nama Barang','Kategori','Jml','Tgl Pinjam','Rencana Kembali','Tgl Kembali','Denda','Status'];
$xs=[28,48,115,225,350,430,458,520,602,680,738];
foreach($pages as $pi=>$rows){
 $c="";$c.=pdf_center($instansi,566,15,true);$c.=pdf_center($alamat,550,8);$c.=pdf_center($kontak,538,7);
 $c.=pdf_line(28,529,814,529);$c.=pdf_line(28,526,814,526);
 $c.=pdf_center('LAPORAN PEMINJAMAN BARANG',505,12,true);
 $c.=pdf_text(28,486,'Tanggal cetak: '.date('d/m/Y H:i').' WIB',8);
 $period=($from?:'Awal').' s.d. '.($to?:'Sekarang');
 $c.=pdf_text(28,473,'Periode: '.$period,8);
 if($keyword!=='')$c.=pdf_text(300,486,'Pencarian: '.pdf_short($keyword,55),8);
 if($status!=='')$c.=pdf_text(300,473,'Status: '.ucfirst($status),8);
 $c.=pdf_text(28,453,'Ringkasan: Total '.$totalStatus.' transaksi | Menunggu '.$counts['menunggu'].' | Disetujui '.$counts['disetujui'].' | Ditolak '.$counts['ditolak'].' | Dikembalikan '.$counts['dikembalikan'],7,true);
 $c.=pdf_line(28,440,814,440);
 foreach($headers as $j=>$h)$c.=pdf_text($xs[$j],426,$h,6.5,true);
 $c.=pdf_line(28,418,814,418);$y=403;
 foreach($rows as $idx=>$r){
  $vals=[(string)($pi*18+$idx+1),'PJM-'.str_pad((string)$r['id_peminjaman'],6,'0',STR_PAD_LEFT),$r['peminjam'],$r['nama_barang'],$r['nama_kategori'],$r['jumlah'],$r['tgl_pinjam'],$r['tgl_kembali_rencana'],$r['tgl_kembali']?:'-',number_format((float)$r['denda'],0,',','.'),ucfirst($r['status'])];
  $limits=[3,12,17,19,13,3,10,10,10,9,11];
  foreach($vals as $j=>$v)$c.=pdf_text($xs[$j],$y,pdf_short($v,$limits[$j]),6.3,false);
  $c.=pdf_line(28,$y-5,814,$y-5);$y-=17;
 }
 if(!$rows)$c.=pdf_text(300,390,'Tidak ada data untuk filter yang dipilih.',10,false);
 $c.=pdf_text(28,31,'Dokumen dibuat oleh Sistem Informasi Peminjaman Barang.',7);
 $c.=pdf_text(730,31,'Halaman '.($pi+1).' / '.count($pages),7);
 $c.=pdf_text(620,90,pdf_short($kotaTtd.', '.date('d/m/Y'),36),8);
 $c.=pdf_text(620,76,'Mengetahui,',8);
 $c.=pdf_text(620,60,pdf_short($jabatanTtd,42),7);
 $c.=pdf_text(620,22,'(........................................)',8);
 $contentId=3+$pi*3;$pageId=$contentId+1;$pageIds[]=$pageId;
 $objects[$contentId]="<< /Length ".strlen($c)." >>\nstream\n".$c."endstream";
 $objects[$pageId]='<< /Type /Page /Parent 2 0 R /MediaBox [0 0 842 595] /Resources << /Font << /F1 '.(3+count($pages)*3).' 0 R /F2 '.(4+count($pages)*3).' 0 R >> >> /Contents '.$contentId.' 0 R >>';
}
$objects[2]='<< /Type /Pages /Kids ['.implode(' ',array_map(fn($id)=>$id.' 0 R',$pageIds)).'] /Count '.count($pages).' >>';
$fontBase=3+count($pages)*3;$objects[$fontBase]='<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>';$objects[$fontBase+1]='<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold >>';
ksort($objects);$pdf="%PDF-1.4\n";$offsets=[0];$max=max(array_keys($objects));
for($i=1;$i<=$max;$i++){$offsets[$i]=strlen($pdf);$pdf.=$i." 0 obj\n".($objects[$i]??'null')."\nendobj\n";}
$xref=strlen($pdf);$pdf.="xref\n0 ".($max+1)."\n0000000000 65535 f \n";for($i=1;$i<=$max;$i++)$pdf.=sprintf("%010d 00000 n \n",$offsets[$i]);$pdf.="trailer\n<< /Size ".($max+1)." /Root 1 0 R >>\nstartxref\n".$xref."\n%%EOF";
while(ob_get_level()>0)ob_end_clean();
header('Content-Type: application/pdf');header('Content-Disposition: attachment; filename="laporan-peminjaman-'.date('Ymd-His').'.pdf"');header('Content-Length: '.strlen($pdf));header('Cache-Control: no-store');echo $pdf;
