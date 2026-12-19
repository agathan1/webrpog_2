<?php
require_page('stok');
$pdo=db();
$rows=$pdo->query('SELECT m.*,p.kode,p.nama AS produk,u.nama AS petugas FROM mutasi_stok m JOIN produk p ON p.id=m.produk_id JOIN users u ON u.id=m.user_id ORDER BY m.created_at DESC,m.id DESC LIMIT 250')->fetchAll();
layout_start('Mutasi Persediaan');
?>
<div class="section-heading"><div><h3>Riwayat pergerakan stok</h3><p>Catatan barang masuk, keluar, dan penyesuaian persediaan.</p></div><a class="btn btn-green btn-sm" href="index.php?page=pembelian">Tambah stok melalui pembelian</a></div>
<div class="table-card"><div class="table-responsive"><table class="table"><thead><tr><th>Waktu</th><th>Kode / Barang</th><th>Jenis mutasi</th><th>Perubahan</th><th>Stok sebelumnya</th><th>Stok terbaru</th><th>Keterangan</th><th>Petugas</th></tr></thead><tbody><?php foreach($rows as $row):?><tr><td><?=e($row['created_at'])?></td><td><b><?=e($row['produk'])?></b><small class="d-block text-muted"><?=e($row['kode'])?></small></td><td><?=e(ucfirst($row['tipe']))?></td><td><?=e($row['jumlah'])?></td><td><?=e($row['stok_sebelum'])?></td><td><?=e($row['stok_sesudah'])?></td><td><?=e($row['keterangan']??'—')?></td><td><?=e($row['petugas'])?></td></tr><?php endforeach;?><?php if(!$rows):?><tr><td colspan="8" class="empty-state">Belum ada mutasi stok.</td></tr><?php endif;?></tbody></table></div></div><?php layout_end(); ?>
