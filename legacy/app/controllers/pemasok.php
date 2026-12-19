<?php
require_page('pemasok');
$pdo=db();
if ($_SERVER['REQUEST_METHOD']==='POST') {
    post_only();
    $action=$_POST['action']??'save';
    $id=(int)($_POST['id']??0);
    if ($action==='status'&&$id) {
        $pdo->prepare('UPDATE pemasok SET aktif=IF(aktif=1,0,1) WHERE id=?')->execute([$id]);
        audit('PEMASOK_STATUS',(string)$id);
        flash('Status pemasok diperbarui.');
        legacy_redirect('index.php?page=pemasok');
    }
    $name=trim((string)($_POST['nama']??''));
    $contact=trim((string)($_POST['kontak']??''));
    $phone=trim((string)($_POST['telepon']??''));
    $address=trim((string)($_POST['alamat']??''));
    $notes=trim((string)($_POST['keterangan']??''));
    if (!$name||strlen($name)>120||strlen($contact)>100||strlen($phone)>25||strlen($notes)>255) {
        flash('Periksa data pemasok.','danger');
        legacy_redirect('index.php?page=pemasok'.($id?'&edit='.$id:''));
    }
    if ($id) {
        $statement=$pdo->prepare('UPDATE pemasok SET nama=?,kontak=?,telepon=?,alamat=?,keterangan=? WHERE id=?');
        $statement->execute([$name,$contact?:null,$phone?:null,$address?:null,$notes?:null,$id]);
    } else {
        $statement=$pdo->prepare('INSERT INTO pemasok(nama,kontak,telepon,alamat,keterangan) VALUES(?,?,?,?,?)');
        $statement->execute([$name,$contact?:null,$phone?:null,$address?:null,$notes?:null]);
    }
    audit('PEMASOK_SIMPAN',$name);
    flash('Data pemasok berhasil disimpan.');
    legacy_redirect('index.php?page=pemasok');
}
$edit=null;
if (isset($_GET['edit'])) {
    $statement=$pdo->prepare('SELECT * FROM pemasok WHERE id=?');
    $statement->execute([(int)$_GET['edit']]);
    $edit=$statement->fetch()?:null;
}
$rows=$pdo->query('SELECT s.*,COUNT(p.id) AS jumlah_produk FROM pemasok s LEFT JOIN produk p ON p.pemasok_id=s.id GROUP BY s.id ORDER BY s.nama')->fetchAll();
layout_start('Pemasok & Mitra');
?>
<div class="section-heading"><div><h3>Data pemasok dan mitra</h3><p>Catat pihak penyedia barang dan mitra kerja koperasi.</p></div></div><div class="two-column"><div class="table-card"><div class="table-responsive"><table class="table"><thead><tr><th>Nama</th><th>Kontak</th><th>Produk</th><th>Status</th><th>Aksi</th></tr></thead><tbody><?php foreach($rows as $row):?><tr><td><b><?=e($row['nama'])?></b><small class="d-block text-muted"><?=e($row['alamat']??'')?></small></td><td><?=e($row['kontak']??'—')?> · <?=e($row['telepon']??'—')?></td><td><?=e($row['jumlah_produk'])?></td><td><span class="tag <?=$row['aktif']?'tag-green':'tag-muted'?>"><?=$row['aktif']?'Aktif':'Nonaktif'?></span></td><td><a class="btn btn-sm btn-light" href="index.php?page=pemasok&amp;edit=<?=$row['id']?>">Edit</a><form method="post" class="d-inline"><input type="hidden" name="csrf" value="<?=e(legacy_csrf_token())?>"><input type="hidden" name="action" value="status"><input type="hidden" name="id" value="<?=$row['id']?>"><button class="btn btn-sm btn-outline-secondary"><?=$row['aktif']?'Nonaktifkan':'Aktifkan'?></button></form></td></tr><?php endforeach;?><?php if(!$rows):?><tr><td colspan="5" class="empty-state">Belum ada data pemasok atau mitra.</td></tr><?php endif;?></tbody></table></div></div>
<div class="form-card"><h3><?=$edit?'Ubah data pemasok':'Tambah pemasok/mitra'?></h3><form method="post"><input type="hidden" name="csrf" value="<?=e(legacy_csrf_token())?>"><input type="hidden" name="id" value="<?=e($edit['id']??'')?>"><label class="form-label">Nama pemasok/mitra</label><input class="form-control mb-3" name="nama" maxlength="120" required value="<?=e($edit['nama']??'')?>"><label class="form-label">Nama kontak</label><input class="form-control mb-3" name="kontak" maxlength="100" value="<?=e($edit['kontak']??'')?>"><label class="form-label">Nomor telepon</label><input class="form-control mb-3" name="telepon" maxlength="25" value="<?=e($edit['telepon']??'')?>"><label class="form-label">Alamat</label><textarea class="form-control mb-3" name="alamat" rows="3"><?=e($edit['alamat']??'')?></textarea><label class="form-label">Keterangan</label><input class="form-control mb-3" name="keterangan" maxlength="255" value="<?=e($edit['keterangan']??'')?>"><button class="btn btn-green w-100">Simpan data</button></form></div></div>
<?php layout_end(); ?>
