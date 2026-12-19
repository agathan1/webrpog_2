<?php
require_page('laporan');
$pdo=db();
$start=is_string($_GET['mulai']??null)?$_GET['mulai']:date('Y-m-01');
$end=is_string($_GET['akhir']??null)?$_GET['akhir']:date('Y-m-d');
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/',$start)||!preg_match('/^\d{4}-\d{2}-\d{2}$/',$end)||$start>$end) {$start=date('Y-m-01');$end=date('Y-m-d');}
$statement=$pdo->prepare("SELECT COUNT(*) AS jumlah,COALESCE(SUM(total),0) AS total FROM penjualan WHERE status='sah' AND DATE(created_at) BETWEEN ? AND ?");
$statement->execute([$start,$end]);$sales=$statement->fetch();
$statement=$pdo->prepare('SELECT COUNT(*) AS jumlah,COALESCE(SUM(total),0) AS total FROM pembelian WHERE DATE(created_at) BETWEEN ? AND ?');
$statement->execute([$start,$end]);$purchases=$statement->fetch();
$statement=$pdo->prepare("SELECT COUNT(*) FROM pesanan WHERE DATE(created_at) BETWEEN ? AND ?");
$statement->execute([$start,$end]);$orderCount=(int)$statement->fetchColumn();
$statement=$pdo->prepare("SELECT pr.nama AS nama_produk,SUM(d.jumlah) AS jumlah,SUM(d.subtotal) AS total FROM detail_penjualan d JOIN produk pr ON pr.id=d.produk_id JOIN penjualan p ON p.id=d.penjualan_id WHERE p.status='sah' AND DATE(p.created_at) BETWEEN ? AND ? GROUP BY pr.id,pr.nama ORDER BY jumlah DESC,total DESC LIMIT 20");
$statement->execute([$start,$end]);$topProducts=$statement->fetchAll();
$statement=$pdo->prepare("SELECT tipe,COUNT(*) AS jumlah,COALESCE(SUM(nominal),0) AS total FROM kas WHERE DATE(created_at) BETWEEN ? AND ? GROUP BY tipe");
$statement->execute([$start,$end]);$cash=[];
foreach ($statement->fetchAll() as $row) $cash[$row['tipe']]=$row;
$statement=$pdo->prepare("SELECT tipe,COUNT(*) AS jumlah FROM mutasi_stok WHERE DATE(created_at) BETWEEN ? AND ? GROUP BY tipe");
$statement->execute([$start,$end]);$stockMovements=[];
foreach ($statement->fetchAll() as $row) $stockMovements[$row['tipe']]=$row;
$statement=$pdo->prepare('SELECT l.aksi,l.detail,l.created_at,u.nama AS petugas FROM audit_log l LEFT JOIN users u ON u.id=l.user_id WHERE DATE(l.created_at) BETWEEN ? AND ? ORDER BY l.created_at DESC LIMIT 50');
$statement->execute([$start,$end]);$activities=$statement->fetchAll();
if (($_GET['export']??'')==='csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="laporan-koperasi-'.$start.'-'.$end.'.csv"');
    $output=fopen('php://output','w');
    fputcsv($output,['Jenis laporan','Nama','Jumlah','Total']);
    fputcsv($output,['Penjualan','Total transaksi',$sales['jumlah'],$sales['total']]);
    fputcsv($output,['Pembelian','Total transaksi',$purchases['jumlah'],$purchases['total']]);
    foreach ($topProducts as $product) fputcsv($output,['Produk terjual',$product['nama_produk'],$product['jumlah'],$product['total']]);
    foreach ($cash as $type=>$row) fputcsv($output,['Kas '.$type,'Transaksi',$row['jumlah'],$row['total']]);
    foreach ($activities as $activity) fputcsv($output,['Aktivitas',$activity['aksi'],$activity['petugas']??'',$activity['created_at']]);
    fclose($output);
    return;
}
layout_start('Laporan Koperasi');
?>
<div class="section-heading"><div><h3>Laporan operasional koperasi</h3><p>Ringkasan transaksi penjualan, pembelian, persediaan, dan kas pada periode terpilih.</p></div><a class="btn btn-outline-green" href="index.php?page=laporan&amp;mulai=<?=e($start)?>&amp;akhir=<?=e($end)?>&amp;export=csv">Ekspor CSV</a></div>
<div class="form-card compact-form mb-4"><form method="get"><input type="hidden" name="page" value="laporan"><div class="row g-3 align-items-end"><div class="col-md-4"><label class="form-label" for="mulai">Tanggal mulai</label><input id="mulai" type="date" name="mulai" value="<?=e($start)?>" class="form-control" required></div><div class="col-md-4"><label class="form-label" for="akhir">Tanggal akhir</label><input id="akhir" type="date" name="akhir" value="<?=e($end)?>" class="form-control" required></div><div class="col-md-4"><button class="btn btn-green">Tampilkan</button></div></div></form></div>
<div class="stat-grid"><div class="stat-card"><div class="stat-top">Penjualan</div><div class="stat-value"><?=rupiah($sales['total'])?></div><div class="stat-sub"><?=e($sales['jumlah'])?> transaksi sah</div></div><div class="stat-card"><div class="stat-top">Pembelian barang</div><div class="stat-value"><?=rupiah($purchases['total'])?></div><div class="stat-sub"><?=e($purchases['jumlah'])?> transaksi pemasok</div></div><div class="stat-card"><div class="stat-top">Pesanan anggota</div><div class="stat-value"><?=$orderCount?></div><div class="stat-sub">Semua status pada periode ini</div></div></div>
<div class="stat-grid"><div class="stat-card"><div class="stat-top">Kas masuk</div><div class="stat-value"><?=rupiah($cash['masuk']['total']??0)?></div><div class="stat-sub"><?=e($cash['masuk']['jumlah']??0)?> pencatatan</div></div><div class="stat-card"><div class="stat-top">Kas keluar</div><div class="stat-value"><?=rupiah($cash['keluar']['total']??0)?></div><div class="stat-sub"><?=e($cash['keluar']['jumlah']??0)?> pencatatan</div></div><div class="stat-card"><div class="stat-top">Mutasi persediaan</div><div class="stat-value"><?=array_sum(array_map(static fn($row)=>(int)$row['jumlah'],$stockMovements))?></div><div class="stat-sub">Barang masuk, keluar, dan penyesuaian</div></div></div>
<div class="section-heading"><div><h3>Barang terjual</h3><p>Diurutkan berdasarkan jumlah barang pada transaksi yang disahkan.</p></div></div><div class="table-card"><div class="table-responsive"><table class="table"><thead><tr><th>Barang</th><th>Jumlah terjual</th><th>Total penjualan</th></tr></thead><tbody><?php foreach($topProducts as $row):?><tr><td><?=e($row['nama_produk'])?></td><td><?=e($row['jumlah'])?></td><td><?=rupiah($row['total'])?></td></tr><?php endforeach;?><?php if(!$topProducts):?><tr><td colspan="3" class="empty-state">Belum ada transaksi penjualan pada periode ini.</td></tr><?php endif;?></tbody></table></div></div>
<div class="section-heading mt-4"><div><h3>Aktivitas koperasi</h3><p>Perubahan data dan kegiatan pengguna pada periode yang dipilih.</p></div></div><div class="table-card"><div class="table-responsive"><table class="table"><thead><tr><th>Waktu</th><th>Aktivitas</th><th>Detail</th><th>Pengguna</th></tr></thead><tbody><?php foreach($activities as $activity):?><tr><td><?=e($activity['created_at'])?></td><td><?=e($activity['aksi'])?></td><td><?=e($activity['detail']??'—')?></td><td><?=e($activity['petugas']??'—')?></td></tr><?php endforeach;?><?php if(!$activities):?><tr><td colspan="4" class="empty-state">Belum ada aktivitas pada periode ini.</td></tr><?php endif;?></tbody></table></div></div>
<?php layout_end(); ?>
