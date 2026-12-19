<?php
require_page('penerimaan');
$pdo=db();

if ($_SERVER['REQUEST_METHOD']==='POST') {
    post_only();
    $action=is_string($_POST['action']??null)?$_POST['action']:'';
    try {
        if ($action==='submit') {
            $supplierId=posted_integer($_POST['pemasok_id']??null,1,PHP_INT_MAX);
            $productId=posted_integer($_POST['produk_id']??null,1,PHP_INT_MAX);
            $quantity=posted_integer($_POST['jumlah']??null,1,1000000);
            $quality=is_string($_POST['kualitas']??null)?$_POST['kualitas']:'';
            $unitPrice=posted_decimal($_POST['harga_beli']??null,0,9999999999999.99);
            $receivedOn=is_string($_POST['tanggal_penerimaan']??null)?$_POST['tanggal_penerimaan']:'';
            $notes=is_string($_POST['catatan']??null)?trim($_POST['catatan']):'';
            $number=create_harvest_intake($pdo,$supplierId,$productId,$quantity,$quality,$unitPrice,$receivedOn,$notes,(int)current_user()['id']);
            audit('HASIL_TANI_DIAJUKAN',$number);
            flash('Setoran hasil tani tercatat dan menunggu pemeriksaan sebelum masuk ke stok.');
        } elseif ($action==='verify'||$action==='reject') {
            $intakeId=posted_integer($_POST['penerimaan_id']??null,1,PHP_INT_MAX);
            $verificationNote=is_string($_POST['catatan_verifikasi']??null)?trim($_POST['catatan_verifikasi']):'';
            $accepted=$action==='verify';
            $measurements=$accepted?[
                'jumlah'=>$_POST['hasil_jumlah']??null,
                'kualitas'=>$_POST['hasil_kualitas']??null,
                'harga_beli'=>$_POST['hasil_harga_beli']??null,
                'tanggal_penerimaan'=>$_POST['hasil_tanggal_penerimaan']??null,
            ]:null;
            $intake=process_harvest_intake($pdo,$intakeId,(int)current_user()['id'],$accepted,$verificationNote,$measurements);
            if ($accepted) {
                audit('HASIL_TANI_DIVERIFIKASI',$intake['nomor_penerimaan']);
                flash('Setoran diverifikasi. Pembelian dan mutasi persediaan tercatat, stok produk bertambah.');
            } else {
                audit('HASIL_TANI_DITOLAK',$intake['nomor_penerimaan']);
                flash('Setoran ditolak. Tidak ada perubahan pada stok.');
            }
        } else {
            throw new RuntimeException('Aksi penerimaan tidak dikenal.');
        }
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        if (!$error instanceof RuntimeException) error_log('Farm intake operation failed: '.$error->getMessage());
        flash($error instanceof RuntimeException?$error->getMessage():'Perubahan penerimaan gagal disimpan.','danger');
    }
    legacy_redirect('index.php?page=penerimaan');
}

$products=$pdo->query("SELECT p.id,p.kode,p.nama,p.satuan,p.stok,COALESCE(k.nama,'Lainnya') AS kategori FROM produk p LEFT JOIN kategori_produk k ON k.id=p.kategori_id WHERE p.aktif=1 ORDER BY p.nama")->fetchAll();
$suppliers=$pdo->query('SELECT id,nama FROM pemasok WHERE aktif=1 ORDER BY nama')->fetchAll();
$filter=is_string($_GET['status']??null)?$_GET['status']:'semua';
if (!in_array($filter,['semua','menunggu','diterima','ditolak'],true)) $filter='semua';
$sql='SELECT i.*,p.nama AS produk,p.satuan,s.nama AS pemasok,u.nama AS pengaju,v.nama AS pemeriksa FROM penerimaan_hasil_tani i JOIN produk p ON p.id=i.produk_id JOIN pemasok s ON s.id=i.pemasok_id JOIN users u ON u.id=i.diajukan_oleh LEFT JOIN users v ON v.id=i.diverifikasi_oleh';
$params=[];
if ($filter!=='semua') {$sql.=' WHERE i.status=?';$params[]=$filter;}
$sql.=' ORDER BY i.created_at DESC,i.id DESC LIMIT 200';
$statement=$pdo->prepare($sql);
$statement->execute($params);
$rows=$statement->fetchAll();
$pendingCount=(int)$pdo->query("SELECT COUNT(*) FROM penerimaan_hasil_tani WHERE status='menunggu'")->fetchColumn();
$receivedCount=(int)$pdo->query("SELECT COUNT(*) FROM penerimaan_hasil_tani WHERE status='diterima'")->fetchColumn();
layout_start('Penerimaan Hasil Tani');
?>
<div class="section-heading"><div><h3>Setoran hasil tani</h3><p>Periksa pemasok, komoditas, berat, kualitas, dan harga sebelum stok koperasi bertambah.</p></div><a class="btn btn-outline-green btn-sm" href="index.php?page=produk">Kelola katalog pangan</a></div>
<div class="stat-grid one-stat"><div class="stat-card"><div class="stat-top"><span>Menunggu pemeriksaan</span><span class="stat-icon">◷</span></div><div class="stat-value"><?=$pendingCount?></div><div class="stat-sub"><?=$receivedCount?> setoran sudah diverifikasi</div></div></div>
<div class="form-card compact-form mb-4"><h3>Catat setoran baru</h3><p>Setoran yang dicatat dari halaman ini juga harus diverifikasi sebelum menjadi persediaan.</p><form method="post"><input type="hidden" name="csrf" value="<?=e(legacy_csrf_token())?>"><input type="hidden" name="action" value="submit"><div class="row g-3"><div class="col-md-4"><label class="form-label" for="pemasok-id">Pemasok</label><select class="form-select" id="pemasok-id" name="pemasok_id" required><option value="">Pilih pemasok</option><?php foreach($suppliers as $supplier):?><option value="<?=$supplier['id']?>"><?=e($supplier['nama'])?></option><?php endforeach;?></select></div><div class="col-md-4"><label class="form-label" for="produk-id">Komoditas / produk</label><select class="form-select" id="produk-id" name="produk_id" required><option value="">Pilih produk katalog</option><?php foreach($products as $product):?><option value="<?=$product['id']?>"><?=e($product['nama'].' · '.$product['kategori'].' · '.$product['satuan'])?></option><?php endforeach;?></select></div><div class="col-md-2"><label class="form-label" for="jumlah-tani">Berat / jumlah</label><input class="form-control" id="jumlah-tani" type="number" min="1" max="1000000" step="1" name="jumlah" required><small class="text-muted">Satuan mengikuti produk</small></div><div class="col-md-2"><label class="form-label" for="kualitas-tani">Kualitas</label><select class="form-select" id="kualitas-tani" name="kualitas" required><option value="Premium">Premium</option><option value="Baik" selected>Baik</option><option value="Sedang">Sedang</option><option value="Perlu pemeriksaan">Perlu pemeriksaan</option></select></div><div class="col-md-3"><label class="form-label" for="harga-beli-tani">Harga beli per satuan</label><input class="form-control" id="harga-beli-tani" type="number" min="0" step="0.01" name="harga_beli" required></div><div class="col-md-3"><label class="form-label" for="tanggal-tani">Tanggal penerimaan</label><input class="form-control" id="tanggal-tani" type="date" name="tanggal_penerimaan" value="<?=date('Y-m-d')?>" required></div><div class="col-md-4"><label class="form-label" for="catatan-tani">Catatan</label><input class="form-control" id="catatan-tani" name="catatan" maxlength="255" placeholder="Kondisi panen, lokasi, atau catatan timbang"></div><div class="col-md-2 d-flex align-items-end"><button class="btn btn-green w-100" type="submit">Catat setoran</button></div></div></form></div>
<div class="section-heading"><div><h3>Riwayat penerimaan</h3><p>Stok hanya bertambah setelah setoran berstatus diterima.</p></div><form method="get" class="d-flex gap-2"><input type="hidden" name="page" value="penerimaan"><select class="form-select form-select-sm" name="status" aria-label="Filter status"><?php foreach(['semua'=>'Semua status','menunggu'=>'Menunggu','diterima'=>'Diterima','ditolak'=>'Ditolak'] as $value=>$label):?><option value="<?=$value?>" <?=$filter===$value?'selected':''?>><?=$label?></option><?php endforeach;?></select><button class="btn btn-outline-green btn-sm">Tampilkan</button></form></div>
<div class="table-card"><div class="table-responsive"><table class="table align-middle"><thead><tr><th>Setoran / tanggal</th><th>Pemasok</th><th>Komoditas</th><th>Berat / kualitas</th><th>Harga beli</th><th>Status</th><th>Verifikasi</th><th>Aksi</th></tr></thead><tbody>
<?php if(!$rows):?><tr><td colspan="8" class="empty-state">Belum ada setoran pada status ini.</td></tr><?php endif;?>
<?php foreach($rows as $row):?><tr><td><b><?=e($row['nomor_penerimaan'])?></b><small class="d-block text-muted"><?=e($row['tanggal_penerimaan'])?></small></td><td><?=e($row['pemasok'])?><small class="d-block text-muted">Diajukan <?=e($row['pengaju'])?></small></td><td><?=e($row['produk'])?></td><td><?=e($row['jumlah'])?> <?=e($row['satuan'])?><small class="d-block text-muted"><?=e($row['kualitas'])?></small></td><td><?=rupiah($row['harga_beli'])?> / <?=e($row['satuan'])?></td><td><span class="tag <?=$row['status']==='diterima'?'tag-green':($row['status']==='ditolak'?'tag-red':'tag-muted')?>"><?=e(ucfirst($row['status']))?></span><?php if($row['catatan']):?><small class="d-block text-muted"><?=e($row['catatan'])?></small><?php endif;?></td><td><?=e($row['pemeriksa']??'—')?><?php if($row['catatan_verifikasi']):?><small class="d-block text-muted"><?=e($row['catatan_verifikasi'])?></small><?php endif;?></td><td><?php if($row['status']==='menunggu'):?><form method="post" class="intake-review-form"><input type="hidden" name="csrf" value="<?=e(legacy_csrf_token())?>"><input type="hidden" name="penerimaan_id" value="<?=$row['id']?>"><details class="intake-measurements"><summary>Catat hasil pemeriksaan</summary><label for="hasil-jumlah-<?=$row['id']?>">Berat / jumlah terverifikasi (<?=e($row['satuan'])?>)</label><input class="form-control form-control-sm mb-1" id="hasil-jumlah-<?=$row['id']?>" type="number" min="1" max="1000000" name="hasil_jumlah" value="<?=e($row['jumlah'])?>"><label for="hasil-kualitas-<?=$row['id']?>">Kualitas</label><select class="form-select form-select-sm mb-1" id="hasil-kualitas-<?=$row['id']?>" name="hasil_kualitas"><?php foreach(['Premium','Baik','Sedang','Perlu pemeriksaan'] as $quality):?><option value="<?=e($quality)?>" <?=$row['kualitas']===$quality?'selected':''?>><?=e($quality)?></option><?php endforeach;?></select><label for="hasil-harga-<?=$row['id']?>">Harga beli per satuan</label><input class="form-control form-control-sm mb-1" id="hasil-harga-<?=$row['id']?>" type="number" min="0" step="0.01" name="hasil_harga_beli" value="<?=e($row['harga_beli'])?>"><label for="hasil-tanggal-<?=$row['id']?>">Tanggal penerimaan</label><input class="form-control form-control-sm mb-1" id="hasil-tanggal-<?=$row['id']?>" type="date" name="hasil_tanggal_penerimaan" value="<?=e($row['tanggal_penerimaan'])?>"></details><label class="visually-hidden" for="verifikasi-<?=$row['id']?>">Catatan pemeriksaan / alasan penolakan</label><input class="form-control form-control-sm mb-1" id="verifikasi-<?=$row['id']?>" name="catatan_verifikasi" maxlength="255" placeholder="Catatan, wajib untuk menolak"><button class="btn btn-sm btn-green" name="action" value="verify">Verifikasi &amp; tambah stok</button><button class="btn btn-sm btn-outline-danger" name="action" value="reject" onclick="return document.getElementById('verifikasi-<?=$row['id']?>').value.trim()!==''||alert('Isi alasan penolakan terlebih dahulu.')">Tolak</button></form><?php elseif($row['pembelian_id']):?><span class="text-muted small">Pembelian #<?=e($row['pembelian_id'])?></span><?php else:?>—<?php endif;?></td></tr><?php endforeach;?></tbody></table></div></div>
<?php layout_end(); ?>
