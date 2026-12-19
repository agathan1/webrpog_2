<?php
require_page('pembelian');
$pdo=db();
if ($_SERVER['REQUEST_METHOD']==='POST') {
    post_only();
    $productId=(int)($_POST['produk_id']??0);
    $supplierId=(int)($_POST['pemasok_id']??0);
    $quantity=(int)($_POST['jumlah']??0);
    $unitPrice=(float)($_POST['harga_satuan']??0);
    $notes=trim((string)($_POST['catatan']??''));
    if ($quantity<1||$quantity>1000000||$unitPrice<0||$supplierId<0||strlen($notes)>255) {
        flash('Jumlah, harga, atau keterangan pembelian tidak valid.','danger');
        legacy_redirect('index.php?page=pembelian');
    }
    try {
        $pdo->beginTransaction();
        $statement=$pdo->prepare('SELECT id,nama,stok FROM produk WHERE id=? AND aktif=1 FOR UPDATE');
        $statement->execute([$productId]);
        $product=$statement->fetch();
        if (!$product) throw new RuntimeException('Produk tidak ditemukan atau tidak aktif.');
        if ((int)$product['stok']+$quantity>4294967295) throw new RuntimeException('Jumlah pembelian melebihi kapasitas stok barang.');
        if ($supplierId) {
            $statement=$pdo->prepare('SELECT id FROM pemasok WHERE id=? AND aktif=1');
            $statement->execute([$supplierId]);
            if (!$statement->fetchColumn()) throw new RuntimeException('Pemasok tidak ditemukan atau tidak aktif.');
        }
        $total=$quantity*$unitPrice;
        $number='BELI-'.date('YmdHis').'-'.random_int(100,999);
        $statement=$pdo->prepare('INSERT INTO pembelian(nomor_transaksi,pemasok_id,total,catatan,user_id) VALUES(?,?,?,?,?)');
        $statement->execute([$number,$supplierId?:null,$total,$notes?:null,(int)current_user()['id']]);
        $purchaseId=(int)$pdo->lastInsertId();
        $statement=$pdo->prepare('INSERT INTO detail_pembelian(pembelian_id,produk_id,jumlah,harga_satuan,subtotal) VALUES(?,?,?,?,?)');
        $statement->execute([$purchaseId,$productId,$quantity,$unitPrice,$total]);
        $before=(int)$product['stok'];
        $pdo->prepare('UPDATE produk SET stok=stok+?,harga_beli=? WHERE id=?')->execute([$quantity,$unitPrice,$productId]);
        $pdo->prepare("INSERT INTO mutasi_stok(produk_id,tipe,jumlah,stok_sebelum,stok_sesudah,keterangan,user_id) VALUES(?,'masuk',?,?,?,?,?)")->execute([$productId,$quantity,$before,$before+$quantity,'Pembelian '.$number,(int)current_user()['id']]);
        $pdo->commit();
        audit('PEMBELIAN',$number);
        flash('Pembelian tersimpan dan stok berhasil ditambahkan.');
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        if (!$error instanceof RuntimeException) error_log('Purchase recording failed: '.$error->getMessage());
        flash($error instanceof RuntimeException?$error->getMessage():'Pembelian gagal dicatat.','danger');
    }
    legacy_redirect('index.php?page=pembelian');
}
$products=$pdo->query('SELECT id,kode,nama,harga_beli,stok,satuan FROM produk WHERE aktif=1 ORDER BY nama')->fetchAll();
$suppliers=$pdo->query('SELECT id,nama FROM pemasok WHERE aktif=1 ORDER BY nama')->fetchAll();
$rows=$pdo->query('SELECT b.*,s.nama AS pemasok,u.nama AS petugas,p.nama AS produk,d.jumlah,d.harga_satuan FROM pembelian b LEFT JOIN pemasok s ON s.id=b.pemasok_id JOIN users u ON u.id=b.user_id JOIN detail_pembelian d ON d.pembelian_id=b.id JOIN produk p ON p.id=d.produk_id ORDER BY b.created_at DESC LIMIT 100')->fetchAll();
layout_start('Pembelian Barang');
?>
<div class="section-heading"><div><h3>Penerimaan dan pembelian barang</h3><p>Catat pembelian dari pemasok; stok barang bertambah secara otomatis.</p></div></div><div class="form-card compact-form"><form method="post"><input type="hidden" name="csrf" value="<?=e(legacy_csrf_token())?>"><div class="row g-3"><div class="col-md-4"><label class="form-label">Barang</label><select class="form-select" name="produk_id" required><option value="">Pilih barang</option><?php foreach($products as $product):?><option value="<?=$product['id']?>"><?=e($product['kode'].' — '.$product['nama'].' · stok '.$product['stok'].' '. $product['satuan'])?></option><?php endforeach;?></select></div><div class="col-md-3"><label class="form-label">Pemasok</label><select class="form-select" name="pemasok_id"><option value="0">Tidak ditentukan</option><?php foreach($suppliers as $supplier):?><option value="<?=$supplier['id']?>"><?=e($supplier['nama'])?></option><?php endforeach;?></select></div><div class="col-md-2"><label class="form-label">Jumlah</label><input class="form-control" type="number" min="1" name="jumlah" required></div><div class="col-md-3"><label class="form-label">Harga beli per satuan</label><input class="form-control" type="number" min="0" name="harga_satuan" required></div><div class="col-md-9"><label class="form-label">Catatan</label><input class="form-control" name="catatan" maxlength="255"></div><div class="col-md-3 d-flex align-items-end"><button class="btn btn-green w-100">Catat pembelian</button></div></div></form></div>
<div class="table-card mt-4"><div class="table-responsive"><table class="table"><thead><tr><th>Nomor</th><th>Waktu</th><th>Barang</th><th>Pemasok</th><th>Jumlah</th><th>Total</th><th>Petugas</th></tr></thead><tbody><?php foreach($rows as $row):?><tr><td><?=e($row['nomor_transaksi'])?></td><td><?=e($row['created_at'])?></td><td><?=e($row['produk'])?></td><td><?=e($row['pemasok']??'—')?></td><td><?=e($row['jumlah'])?></td><td><?=rupiah($row['total'])?></td><td><?=e($row['petugas'])?></td></tr><?php endforeach;?><?php if(!$rows):?><tr><td colspan="7" class="empty-state">Belum ada transaksi pembelian.</td></tr><?php endif;?></tbody></table></div></div><?php layout_end(); ?>
