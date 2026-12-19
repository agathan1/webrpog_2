<?php
require __DIR__.'/app/bootstrap.php';
$user=require_farmer();
$pdo=db();
$supplierId=(int)$user['pemasok_id'];
$statement=$pdo->prepare('SELECT id,nama FROM pemasok WHERE id=? AND aktif=1');
$statement->execute([$supplierId]);
$supplier=$statement->fetch();
if (!$supplier) {http_response_code(403);throw new LegacyAbortException('Data pemasok tidak aktif. Hubungi admin koperasi.', 403);}

if ($_SERVER['REQUEST_METHOD']==='POST') {
    verify_csrf();
    try {
        if (($_POST['action']??'')!=='submit') throw new RuntimeException('Aksi setoran tidak dikenal.');
        $productId=posted_integer($_POST['produk_id']??null,1,PHP_INT_MAX);
        $quantity=posted_integer($_POST['jumlah']??null,1,1000000);
        $quality=is_string($_POST['kualitas']??null)?$_POST['kualitas']:'';
        $unitPrice=posted_decimal($_POST['harga_beli']??null,0,9999999999999.99);
        $receivedOn=is_string($_POST['tanggal_penerimaan']??null)?$_POST['tanggal_penerimaan']:'';
        $notes=is_string($_POST['catatan']??null)?trim($_POST['catatan']):'';
        $number=create_harvest_intake($pdo,$supplierId,$productId,$quantity,$quality,$unitPrice,$receivedOn,$notes,(int)$user['id']);
        audit('HASIL_TANI_DIAJUKAN',$number);
        $_SESSION['portal_notice']=['type'=>'success','message'=>'Setoran '.$number.' tercatat dan menunggu pemeriksaan koperasi.'];
    } catch (Throwable $error) {
        if (!$error instanceof RuntimeException) error_log('Farmer intake submission failed: '.$error->getMessage());
        $_SESSION['portal_notice']=['type'=>'danger','message'=>$error instanceof RuntimeException?$error->getMessage():'Setoran gagal disimpan. Silakan coba kembali.'];
    }
    legacy_redirect('portal-petani.php');
}

$products=$pdo->query("SELECT p.id,p.nama,p.satuan,COALESCE(k.nama,'Lainnya') AS kategori FROM produk p LEFT JOIN kategori_produk k ON k.id=p.kategori_id WHERE p.aktif=1 ORDER BY p.nama")->fetchAll();
$statement=$pdo->prepare('SELECT i.*,p.nama AS produk,p.satuan FROM penerimaan_hasil_tani i JOIN produk p ON p.id=i.produk_id WHERE i.pemasok_id=? ORDER BY i.created_at DESC,i.id DESC LIMIT 100');
$statement->execute([$supplierId]);
$rows=$statement->fetchAll();
$notice=$_SESSION['portal_notice']??null;
unset($_SESSION['portal_notice']);
?><!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Setoran Panen - KOPERASI Digital</title><link href="assets/portal.css?v=<?=filemtime(dirname(__DIR__).'/public/assets/portal.css')?>" rel="stylesheet"></head><body class="storefront farmer-storefront">
<header class="store-header"><div class="store-nav farmer-nav"><a class="store-brand" href="portal-petani.php"><img src="assets/logo-kopdes.jpg" alt=""><span><b>KOPERASI</b><small>Digital</small></span></a><nav class="farmer-links" aria-label="Navigasi pemasok"><a href="#setoran">Setoran</a><a href="#riwayat">Riwayat</a><a href="index.php?page=pengaturan&amp;portal=petani">Pengaturan</a><a class="store-logout" href="index.php?page=logout&amp;portal=petani">Keluar</a></nav><span class="farmer-profile"><?=e($user['nama'])?></span></div></header>
<main class="store-main farmer-page"><?php if($notice):?><div class="store-notice notice-<?=e($notice['type'])?>" role="status"><?=e($notice['message'])?></div><?php endif;?>
<section class="farmer-intro"><span class="eyebrow">RUANG PETANI / PEMASOK</span><h1>Selamat datang, <?=e($user['nama'])?></h1><p>Catat hasil panen yang disetorkan ke koperasi dan pantau proses pemeriksaannya.</p><div class="farmer-supplier-chip">Mitra: <b><?=e($supplier['nama'])?></b></div></section>
<section class="farmer-card" id="setoran"><div class="farmer-card-heading"><div><span class="eyebrow">PENGAJUAN SETORAN</span><h2>Catat hasil panen</h2><p>Data akan diperiksa koperasi. Stok belum bertambah sebelum diterima.</p></div></div><form method="post" class="farmer-form"><input type="hidden" name="csrf" value="<?=e(legacy_csrf_token())?>"><input type="hidden" name="action" value="submit"><label>Komoditas<select name="produk_id" required><option value="">Pilih komoditas katalog</option><?php foreach($products as $product):?><option value="<?=$product['id']?>"><?=e($product['nama'].' · '.$product['kategori'].' · '.$product['satuan'])?></option><?php endforeach;?></select></label><label>Berat / jumlah<input type="number" name="jumlah" min="1" max="1000000" step="1" required><small>Satuan mengikuti produk</small></label><label>Kualitas<select name="kualitas" required><option value="Premium">Premium</option><option value="Baik" selected>Baik</option><option value="Sedang">Sedang</option><option value="Perlu pemeriksaan">Perlu pemeriksaan</option></select></label><label>Harga yang diajukan per satuan<input type="number" name="harga_beli" min="0" step="0.01" required></label><label>Tanggal panen / penerimaan<input type="date" name="tanggal_penerimaan" value="<?=date('Y-m-d')?>" required></label><label class="farmer-notes">Catatan<input name="catatan" maxlength="255" placeholder="Kondisi panen atau informasi tambahan"></label><button class="primary-button" type="submit">Kirim setoran <span aria-hidden="true">→</span></button></form></section>
<section class="farmer-card" id="riwayat"><div class="farmer-card-heading"><div><span class="eyebrow">TRANSPARANSI SETORAN</span><h2>Riwayat penerimaan</h2><p>Data ini hanya menampilkan setoran dari akun pemasok Anda.</p></div></div><div class="farmer-table-wrap"><table class="farmer-table"><thead><tr><th>Nomor / tanggal</th><th>Komoditas</th><th>Berat</th><th>Kualitas</th><th>Harga diajukan</th><th>Status</th><th>Catatan koperasi</th></tr></thead><tbody><?php if(!$rows):?><tr><td colspan="7" class="farmer-empty">Belum ada setoran yang dikirim.</td></tr><?php endif;?><?php foreach($rows as $row):?><tr><td><?=e($row['nomor_penerimaan'])?><small><?=e($row['tanggal_penerimaan'])?></small></td><td><?=e($row['produk'])?></td><td><?=e($row['jumlah'])?> <?=e($row['satuan'])?></td><td><?=e($row['kualitas'])?></td><td><?=rupiah($row['harga_beli'])?> / <?=e($row['satuan'])?></td><td><span class="farmer-status status-<?=e($row['status'])?>"><?=e(ucfirst($row['status']))?></span></td><td><?=e($row['catatan_verifikasi']??'—')?></td></tr><?php endforeach;?></tbody></table></div></section>
<footer class="store-footer"><a class="store-brand" href="portal-petani.php"><img src="assets/logo-kopdes.jpg" alt=""><span><b>KOPERASI</b><small>Digital</small></span></a><span>Hasil tani desa, dikelola bersama.</span><span class="footer-copy">© <?=date('Y')?> Koperasi Desa</span></footer></main></body></html>
