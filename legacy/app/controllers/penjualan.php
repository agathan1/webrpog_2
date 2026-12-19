<?php
require_page('penjualan');
$pdo=db();
if ($_SERVER['REQUEST_METHOD']==='POST') {
    post_only();
    $productId=(int)($_POST['produk_id']??0);
    $quantity=(int)($_POST['jumlah']??0);
    $paid=(float)($_POST['dibayar']??0);
    try {
        $pdo->beginTransaction();
        $statement=$pdo->prepare('SELECT * FROM produk WHERE id=? AND aktif=1 FOR UPDATE');
        $statement->execute([$productId]);
        $product=$statement->fetch();
        if (!$product) throw new RuntimeException('Produk tidak ditemukan atau tidak aktif.');
        if ($quantity<1||$quantity>(int)$product['stok']) throw new RuntimeException('Jumlah tidak valid atau stok tidak cukup.');
        $total=$quantity*(float)$product['harga_jual'];
        if ($paid<$total) throw new RuntimeException('Pembayaran kurang dari total.');
        $number='JUAL-'.date('YmdHis').'-'.random_int(100,999);
        $statement=$pdo->prepare("INSERT INTO penjualan(nomor_transaksi,total,dibayar,kembalian,user_id,status) VALUES(?,?,?,?,?,'sah')");
        $statement->execute([$number,$total,$paid,$paid-$total,(int)current_user()['id']]);
        $saleId=(int)$pdo->lastInsertId();
        $pdo->prepare('INSERT INTO detail_penjualan(penjualan_id,produk_id,jumlah,harga_satuan,subtotal) VALUES(?,?,?,?,?)')->execute([$saleId,$productId,$quantity,$product['harga_jual'],$total]);
        $pdo->prepare('UPDATE produk SET stok=stok-? WHERE id=?')->execute([$quantity,$productId]);
        $pdo->prepare("INSERT INTO mutasi_stok(produk_id,tipe,jumlah,stok_sebelum,stok_sesudah,keterangan,user_id) VALUES(?,'keluar',?,?,?,?,?)")->execute([$productId,$quantity,(int)$product['stok'],(int)$product['stok']-$quantity,'Penjualan '.$number,(int)current_user()['id']]);
        $pdo->commit();
        audit('PENJUALAN',$number);
        flash('Penjualan berhasil. Nomor: '.$number.' | Kembalian: '.rupiah($paid-$total));
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        if (!$error instanceof RuntimeException) error_log('Sale recording failed: '.$error->getMessage());
        flash($error instanceof RuntimeException?$error->getMessage():'Penjualan gagal dicatat.','danger');
    }
    legacy_redirect('index.php?page=penjualan');
}
$products=$pdo->query('SELECT id,kode,nama,harga_jual,stok,satuan FROM produk WHERE aktif=1 AND stok>0 ORDER BY nama')->fetchAll();
$rows=$pdo->query('SELECT p.*,u.nama AS petugas FROM penjualan p JOIN users u ON u.id=p.user_id ORDER BY p.id DESC LIMIT 100')->fetchAll();
layout_start('Penjualan');
?>
<div class="section-heading"><div><h3>Transaksi penjualan koperasi</h3><p>Catat penjualan barang dan kurangi persediaan secara otomatis.</p></div></div><div class="form-card compact-form"><form method="post"><input type="hidden" name="csrf" value="<?=e(legacy_csrf_token())?>"><div class="row g-3"><div class="col-md-5"><label class="form-label">Produk</label><select class="form-select" name="produk_id" required><option value="">Pilih produk</option><?php foreach($products as $product):?><option value="<?=$product['id']?>"><?=e($product['kode'].' — '.$product['nama'].' | stok '.$product['stok'].' '.$product['satuan'].' | '.rupiah($product['harga_jual']))?></option><?php endforeach;?></select></div><div class="col-md-3"><label class="form-label">Jumlah</label><input class="form-control" type="number" min="1" name="jumlah" required></div><div class="col-md-4"><label class="form-label">Uang dibayar (Rp)</label><input class="form-control" type="number" min="0" name="dibayar" required></div></div><button class="btn btn-green mt-3">Proses penjualan</button></form></div>
<div class="table-card mt-4"><div class="table-responsive"><table class="table"><thead><tr><th>Nomor transaksi</th><th>Waktu</th><th>Total</th><th>Dibayar</th><th>Kembalian</th><th>Petugas</th></tr></thead><tbody><?php foreach($rows as $row):?><tr><td><?=e($row['nomor_transaksi'])?></td><td><?=e($row['created_at'])?></td><td><?=rupiah($row['total'])?></td><td><?=rupiah($row['dibayar'])?></td><td><?=rupiah($row['kembalian'])?></td><td><?=e($row['petugas'])?></td></tr><?php endforeach;?><?php if(!$rows):?><tr><td colspan="6" class="empty-state">Belum ada penjualan.</td></tr><?php endif;?></tbody></table></div></div><?php layout_end(); ?>
