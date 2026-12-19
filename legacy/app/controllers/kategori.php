<?php
require_page('kategori');
$pdo=db();
if ($_SERVER['REQUEST_METHOD']==='POST') {
    post_only();
    $action=$_POST['action']??'save';
    $id=(int)($_POST['id']??0);
    if ($action==='delete') {
        $statement=$pdo->prepare('SELECT COUNT(*) FROM produk WHERE kategori_id=?');
        $statement->execute([$id]);
        if ((int)$statement->fetchColumn()) {
            flash('Kategori masih digunakan barang. Pindahkan produk ke kategori lain sebelum menghapusnya.','danger');
        } else {
            $pdo->prepare('DELETE FROM kategori_produk WHERE id=?')->execute([$id]);
            flash('Kategori berhasil dihapus.');
        }
        legacy_redirect('index.php?page=kategori');
    }
    $name=trim((string)($_POST['nama']??''));
    if (!$name||strlen($name)>80||stripos($name,'Arsip Kategori ')===0) {
        flash('Nama kategori wajib diisi, maksimal 80 karakter, dan tidak boleh menggunakan nama arsip.','danger');
        legacy_redirect('index.php?page=kategori'.($id?'&edit='.$id:''));
    }
    try {
        if ($id) $pdo->prepare('UPDATE kategori_produk SET nama=? WHERE id=?')->execute([$name,$id]);
        else $pdo->prepare('INSERT INTO kategori_produk(nama) VALUES(?)')->execute([$name]);
        audit('KATEGORI_SIMPAN',$name);
        flash('Kategori barang berhasil disimpan.');
        legacy_redirect('index.php?page=kategori');
    } catch (PDOException $error) {
        if ($error->getCode()!=='23000') throw $error;
        flash('Nama kategori sudah digunakan.','danger');
        legacy_redirect('index.php?page=kategori'.($id?'&edit='.$id:''));
    }
}
$edit=null;
if (isset($_GET['edit'])) {
    $statement=$pdo->prepare("SELECT * FROM kategori_produk WHERE id=? AND nama NOT LIKE 'Arsip Kategori %'");
    $statement->execute([(int)$_GET['edit']]);
    $edit=$statement->fetch()?:null;
}
$categories=$pdo->query("SELECT k.id,k.nama,COUNT(p.id) AS jumlah FROM kategori_produk k LEFT JOIN produk p ON p.kategori_id=k.id WHERE k.nama NOT LIKE 'Arsip Kategori %' GROUP BY k.id,k.nama ORDER BY k.nama")->fetchAll();
$categoryProductCount=array_sum(array_map(static fn($category)=>(int)$category['jumlah'],$categories));
layout_start('Kategori Barang');
?>
<div class="section-heading category-page-heading"><div><span class="eyebrow">KATALOG PRODUK</span><h3>Kategori barang koperasi</h3><p>Kelompokkan kebutuhan pokok, pertanian, peternakan, rumah tangga, dan produk lainnya.</p></div><div class="category-page-summary"><span><b><?=count($categories)?></b> kategori</span><span><b><?=$categoryProductCount?></b> produk terhubung</span></div></div>
<div class="two-column category-management-layout">
    <section class="table-card category-list-card" aria-labelledby="category-list-heading">
        <div class="category-list-heading"><div><span class="eyebrow">PENGELOMPOKAN</span><h4 id="category-list-heading">Daftar kategori</h4></div><span class="category-list-count"><?=count($categories)?> total</span></div>
        <div class="table-responsive"><table class="table align-middle category-table"><thead><tr><th scope="col">Nama kategori</th><th scope="col">Jumlah barang</th><th scope="col">Aksi</th></tr></thead><tbody>
        <?php if(!$categories):?><tr><td colspan="3" class="empty-state">Belum ada kategori barang.</td></tr><?php endif;?>
        <?php foreach($categories as $category):?><tr><td><span class="category-name-cell"><span class="category-mark" aria-hidden="true"><?=e(mb_strtoupper(mb_substr($category['nama'],0,1,'UTF-8'),'UTF-8'))?></span><b><?=e($category['nama'])?></b></span></td><td><span class="category-product-count"><?=e($category['jumlah'])?><small> produk</small></span></td><td><div class="category-actions"><a class="btn btn-sm btn-light" href="index.php?page=kategori&amp;edit=<?=$category['id']?>">Edit</a><?php if(!(int)$category['jumlah']):?><form method="post" data-confirm="Hapus kategori ini?"><input type="hidden" name="csrf" value="<?=e(legacy_csrf_token())?>"><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?=$category['id']?>"><button class="btn btn-sm btn-outline-danger" type="submit">Hapus</button></form><?php else:?><span class="category-in-use">Digunakan</span><?php endif;?></div></td></tr><?php endforeach;?>
        </tbody></table></div>
        <div class="category-list-footer">Jumlah produk dihitung dari barang yang terhubung ke setiap kategori.</div>
    </section>
    <section class="form-card category-form-card" id="form-kategori" aria-labelledby="category-form-heading">
        <div class="category-form-heading"><span class="category-form-icon" aria-hidden="true"><?=$edit?'✎':'＋'?></span><div><span class="eyebrow"><?=$edit?'PERBARUI KATEGORI':'KATEGORI BARU'?></span><h3 id="category-form-heading"><?=$edit?'Ubah kategori':'Tambah kategori'?></h3><p><?=$edit?'Perbarui nama kategori barang.':'Buat kelompok baru untuk merapikan katalog barang koperasi.'?></p></div></div>
        <form class="category-data-form" method="post">
            <input type="hidden" name="csrf" value="<?=e(legacy_csrf_token())?>">
            <input type="hidden" name="id" value="<?=e($edit['id']??'')?>">
            <label class="form-label" for="category-name">Nama kategori</label>
            <input class="form-control" id="category-name" name="nama" maxlength="80" required value="<?=e($edit['nama']??'')?>" placeholder="Contoh: Pertanian">
            <small class="category-field-hint">Gunakan nama singkat yang mudah dikenali, misalnya Sayuran atau Bumbu.</small>
            <div class="category-form-actions"><button class="btn btn-green" type="submit">Simpan kategori</button><?php if($edit):?><a class="btn btn-outline-green" href="index.php?page=kategori">Batal</a><?php endif;?></div>
        </form>
    </section>
</div>
<?php layout_end(); ?>
