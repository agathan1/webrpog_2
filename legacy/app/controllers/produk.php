<?php
require_page('produk');
$pdo=db();
foreach (['Sembako','Pertanian','Sayuran','Buah-buahan','Umbi-umbian','Bumbu dan Rempah','Beras dan Palawija','Hasil Perkebunan','Peternakan','Makanan & Minuman','Perlengkapan Rumah Tangga','Kebutuhan Dapur','Produk Kebersihan','Kebutuhan Pribadi','Produk Lainnya'] as $name) {
    $pdo->prepare('INSERT IGNORE INTO kategori_produk(nama) VALUES(?)')->execute([$name]);
}
$categories=$pdo->query("SELECT id,nama FROM kategori_produk WHERE nama NOT LIKE 'Arsip Kategori %' ORDER BY nama")->fetchAll();
$suppliers=$pdo->query('SELECT id,nama FROM pemasok WHERE aktif=1 ORDER BY nama')->fetchAll();

if ($_SERVER['REQUEST_METHOD']==='POST') {
    post_only();
    $action=is_string($_POST['action']??null)?$_POST['action']:'';
    if ($action==='archive') {
        try {
            $id=posted_integer($_POST['id']??null,1,PHP_INT_MAX);
            $pdo->beginTransaction();
            $statement=$pdo->prepare('SELECT nama,aktif FROM produk WHERE id=? FOR UPDATE');
            $statement->execute([$id]);
            $product=$statement->fetch();
            if (!$product||(int)$product['aktif']!==1) throw new RuntimeException('Produk tidak ditemukan atau sudah dihapus dari katalog.');
            $pdo->prepare('UPDATE produk SET aktif=0,is_featured=0 WHERE id=?')->execute([$id]);
            audit('PRODUK_DIARSIPKAN',$product['nama']);
            $pdo->commit();
            flash('Produk dihapus dari katalog aktif. Riwayat transaksi dan stok tetap tersimpan.');
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            if (!$error instanceof RuntimeException) error_log('Product archive failed: '.$error->getMessage());
            flash($error instanceof RuntimeException?$error->getMessage():'Produk gagal dihapus dari katalog.','danger');
        }
        legacy_redirect('index.php?page=produk');
    }

    $id=(int)($_POST['id']??0);
    $code=trim((string)($_POST['kode']??''));
    $name=trim((string)($_POST['nama']??''));
    $description=trim((string)($_POST['deskripsi']??''));
    $categoryId=(int)($_POST['kategori_id']??0);
    $supplierId=(int)($_POST['pemasok_id']??0);
    $purchasePrice=(float)($_POST['harga_beli']??0);
    $sellingPrice=(float)($_POST['harga_jual']??0);
    $stockValue=$_POST['stok']??null;
    $stockValid=is_scalar($stockValue)&&preg_match('/^\d+$/',(string)$stockValue)===1;
    $stock=$stockValid?(int)$stockValue:0;
    $unit=trim((string)($_POST['satuan']??'pcs'));
    $categoryIds=array_map(static fn($row)=>(int)$row['id'],$categories);
    $supplierIds=array_map(static fn($row)=>(int)$row['id'],$suppliers);
    if (!$code||!$name||$purchasePrice<0||$sellingPrice<0||!$stockValid||$stock>4294967295||!in_array($categoryId,$categoryIds,true)||($supplierId&&!in_array($supplierId,$supplierIds,true))||strlen($description)>10000||strlen($unit)>20) {
        flash('Data produk tidak valid.','danger');
        legacy_redirect('index.php?page=produk'.($id?'&edit='.$id:''));
    }

    $current=null;
    if ($id) {
        $statement=$pdo->prepare('SELECT image_path,stok FROM produk WHERE id=?');
        $statement->execute([$id]);
        $current=$statement->fetch();
        if (!$current) {flash('Produk tidak ditemukan.','danger');legacy_redirect('index.php?page=produk');}
    }
    $imagePath=$current['image_path']??null;
    $uploadedPath=null;
    $upload=$_FILES['gambar']??null;
    if ($upload&&$upload['error']!==UPLOAD_ERR_NO_FILE) {
        if ($upload['error']!==UPLOAD_ERR_OK||$upload['size']>5*1024*1024||!is_uploaded_file($upload['tmp_name'])) {
            flash('Gambar gagal diunggah. Pilih JPG, PNG, atau WebP maksimal 5 MB.','danger');
            legacy_redirect('index.php?page=produk'.($id?'&edit='.$id:''));
        }
        $fileInfo=new finfo(FILEINFO_MIME_TYPE);
        $mime=$fileInfo->file($upload['tmp_name']);
        $imageInfo=getimagesize($upload['tmp_name']);
        $extensions=['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'];
        if (!$imageInfo||$imageInfo['mime']!==$mime||!isset($extensions[$mime])) {
            flash('Format gambar harus JPG, PNG, atau WebP.','danger');
            legacy_redirect('index.php?page=produk'.($id?'&edit='.$id:''));
        }
        $directory=dirname(__DIR__,3).DIRECTORY_SEPARATOR.'public'.DIRECTORY_SEPARATOR.'uploads'.DIRECTORY_SEPARATOR.'products';
        if (!is_dir($directory)&&!mkdir($directory,0755,true)&&!is_dir($directory)) {
            flash('Folder penyimpanan gambar tidak dapat dibuat.','danger');
            legacy_redirect('index.php?page=produk'.($id?'&edit='.$id:''));
        }
        $filename=bin2hex(random_bytes(16)).'.'.$extensions[$mime];
        if (!move_uploaded_file($upload['tmp_name'],$directory.DIRECTORY_SEPARATOR.$filename)) {
            flash('Gambar produk gagal disimpan.','danger');
            legacy_redirect('index.php?page=produk'.($id?'&edit='.$id:''));
        }
        $uploadedPath='uploads/products/'.$filename;
        $imagePath=$uploadedPath;
    }
    try {
        $pdo->beginTransaction();
        if ($id) {
            $statement=$pdo->prepare('UPDATE produk SET kode=?,nama=?,deskripsi=?,kategori_id=?,harga_beli=?,harga_jual=?,stok=?,satuan=?,pemasok_id=?,image_path=?,is_featured=? WHERE id=?');
            $statement->execute([$code,$name,$description?:null,$categoryId,$purchasePrice,$sellingPrice,$stock,$unit?:'pcs',$supplierId?:null,$imagePath,isset($_POST['is_featured'])?1:0,$id]);
            $before=(int)$current['stok'];
            if ($before!==$stock) {
                $movement=$pdo->prepare('INSERT INTO mutasi_stok(produk_id,tipe,jumlah,stok_sebelum,stok_sesudah,keterangan,user_id) VALUES(?,?,?,?,?,?,?)');
                $movement->execute([$id,'penyesuaian',abs($stock-$before),$before,$stock,'Penyesuaian stok dari data produk',(int)current_user()['id']]);
            }
        } else {
            $statement=$pdo->prepare('INSERT INTO produk(kode,nama,deskripsi,kategori_id,harga_beli,harga_jual,stok,satuan,pemasok_id,image_path,is_featured) VALUES(?,?,?,?,?,?,?,?,?,?,?)');
            $statement->execute([$code,$name,$description?:null,$categoryId,$purchasePrice,$sellingPrice,$stock,$unit?:'pcs',$supplierId?:null,$imagePath,isset($_POST['is_featured'])?1:0]);
            $newId=(int)$pdo->lastInsertId();
            if ($stock>0) {
                $movement=$pdo->prepare("INSERT INTO mutasi_stok(produk_id,tipe,jumlah,stok_sebelum,stok_sesudah,keterangan,user_id) VALUES(?,'masuk',?,0,?,'Stok awal produk',?)");
                $movement->execute([$newId,$stock,$stock,(int)current_user()['id']]);
            }
        }
        $pdo->commit();
    } catch (PDOException $error) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        if ($uploadedPath) { $newFile=dirname(__DIR__,3).DIRECTORY_SEPARATOR.'public'.DIRECTORY_SEPARATOR.str_replace('/',DIRECTORY_SEPARATOR,$uploadedPath); if (is_file($newFile)) unlink($newFile); }
        flash('Gagal menyimpan produk. Pastikan kode produk belum digunakan.','danger');
        legacy_redirect('index.php?page=produk'.($id?'&edit='.$id:''));
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        if ($uploadedPath) { $newFile=dirname(__DIR__,3).DIRECTORY_SEPARATOR.'public'.DIRECTORY_SEPARATOR.str_replace('/',DIRECTORY_SEPARATOR,$uploadedPath); if (is_file($newFile)) unlink($newFile); }
        throw $error;
    }
    if ($uploadedPath&&!empty($current['image_path'])) {
        $old=dirname(__DIR__,3).DIRECTORY_SEPARATOR.'public'.DIRECTORY_SEPARATOR.str_replace('/',DIRECTORY_SEPARATOR,$current['image_path']);
        if (is_file($old)) unlink($old);
    }
    audit('PRODUK_SIMPAN',$code);
    flash('Produk berhasil disimpan.');
    legacy_redirect('index.php?page=produk');
}

$edit=null;
if (isset($_GET['edit'])) {
    $statement=$pdo->prepare('SELECT * FROM produk WHERE id=?');
    $statement->execute([(int)$_GET['edit']]);
    $edit=$statement->fetch()?:null;
}
$productSearch=trim((string)($_GET['q']??''));
$categoryFilter=(int)($_GET['kategori']??0);
$supplierFilter=(int)($_GET['pemasok']??0);
$productSql="SELECT p.*,k.nama AS kategori_nama,s.nama AS pemasok_nama FROM produk p LEFT JOIN kategori_produk k ON k.id=p.kategori_id LEFT JOIN pemasok s ON s.id=p.pemasok_id WHERE p.aktif=1";
$productParams=[];
if ($productSearch!=='') {
    $productSql.=" AND (p.nama LIKE ? OR p.kode LIKE ? OR p.deskripsi LIKE ?)";
    array_push($productParams,'%'.$productSearch.'%','%'.$productSearch.'%','%'.$productSearch.'%');
}
if ($categoryFilter>0) {$productSql.=" AND p.kategori_id=?";$productParams[]=$categoryFilter;}
if ($supplierFilter>0) {$productSql.=" AND p.pemasok_id=?";$productParams[]=$supplierFilter;}
$productSql.=" ORDER BY p.id DESC LIMIT 250";
$productStatement=$pdo->prepare($productSql);
$productStatement->execute($productParams);
$rows=$productStatement->fetchAll();
layout_start('Produk & Persediaan');
?>
<div class="product-page-heading">
    <div><span class="eyebrow">KATALOG &amp; PERSEDIAAN</span><h2>Kelola produk koperasi</h2><p>Atur katalog, pemasok, harga, stok, dan produk unggulan.</p></div>
    <nav class="product-page-actions" aria-label="Aksi katalog">
        <a class="btn btn-green" href="index.php?page=penerimaan">Catat hasil tani</a>
        <a class="btn btn-outline-green" href="index.php?page=kategori">Kategori barang</a>
        <a class="btn btn-outline-green" href="index.php?page=stok">Mutasi stok</a>
    </nav>
</div>
<div class="product-catalog-layout">
    <section class="table-card product-list-card" aria-label="Daftar produk aktif">
        <div class="product-card-heading"><div><h3>Produk aktif</h3><p><?=count($rows)?> produk tampil di katalog anggota</p></div></div>
        <form class="product-admin-toolbar" method="get">
            <input type="hidden" name="page" value="produk">
            <label><span>Cari produk</span><input class="form-control" type="search" name="q" value="<?=e($productSearch)?>" placeholder="Nama atau kode barang"></label>
            <label><span>Kategori</span><select class="form-select" name="kategori"><option value="0">Semua kategori</option><?php foreach($categories as $category):?><option value="<?=$category['id']?>" <?=$categoryFilter===(int)$category['id']?'selected':''?>><?=e($category['nama'])?></option><?php endforeach;?></select></label>
            <label><span>Pemasok</span><select class="form-select" name="pemasok"><option value="0">Semua pemasok</option><?php foreach($suppliers as $supplier):?><option value="<?=$supplier['id']?>" <?=$supplierFilter===(int)$supplier['id']?'selected':''?>><?=e($supplier['nama'])?></option><?php endforeach;?></select></label>
            <button class="btn btn-outline-green" type="submit">Terapkan</button>
            <?php if($productSearch!==''||$categoryFilter||$supplierFilter):?><a class="product-filter-reset" href="index.php?page=produk">Reset</a><?php endif;?>
        </form>
        <div class="table-responsive">
            <table class="table product-admin-table">
                <thead><tr><th>Produk</th><th>Kategori</th><th>Pemasok</th><th>Harga</th><th>Stok</th><th>Aksi</th></tr></thead>
                <tbody>
                <?php foreach($rows as $row):?>
                    <tr>
                        <td><div class="product-admin-item">
                            <?php if($row['image_path']):?><img class="product-admin-thumb" src="<?=e($row['image_path'])?>" alt="<?=e($row['nama'])?>" loading="lazy"><?php else:?><span class="product-admin-thumb product-admin-placeholder" aria-hidden="true">▦</span><?php endif;?>
                            <span><b><?=e($row['nama'])?></b><small><?=e($row['kode'])?></small></span>
                        </div></td>
                        <td><?=e($row['kategori_nama']??'Lainnya')?></td>
                        <td><?=e($row['pemasok_nama']??'—')?></td>
                        <td class="product-admin-price"><?=rupiah($row['harga_jual'])?></td>
                        <td><span class="tag <?=$row['stok']<5?'tag-red':'tag-green'?>"><?=$row['stok']?> <?=e($row['satuan'])?></span></td>
                        <td><div class="product-row-actions">
                            <a class="btn btn-sm btn-light" href="index.php?page=produk&amp;edit=<?=$row['id']?>#form-produk">Edit</a>
                            <form method="post" data-confirm="Hapus produk ini dari katalog? Riwayat transaksi akan tetap disimpan.">
                                <input type="hidden" name="csrf" value="<?=e(legacy_csrf_token())?>">
                                <input type="hidden" name="action" value="archive">
                                <input type="hidden" name="id" value="<?=$row['id']?>">
                                <button class="btn btn-sm btn-outline-danger" type="submit">Hapus</button>
                            </form>
                        </div></td>
                    </tr>
                <?php endforeach;?>
                <?php if(!$rows):?><tr><td colspan="6" class="empty-state">Belum ada produk aktif. Tambahkan produk melalui formulir di samping.</td></tr><?php endif;?>
                </tbody>
            </table>
        </div>
        <p class="product-history-note">Produk yang dihapus disembunyikan dari katalog; catatan pesanan, penjualan, dan mutasi stok tetap tersimpan.</p>
    </section>
    <section class="form-card product-form-card" id="form-produk">
        <div class="product-card-heading"><div><span class="eyebrow"><?= $edit?'EDIT KATALOG':'PRODUK BARU'?></span><h3><?=$edit?'Ubah produk':'Tambah produk'?></h3><p>Isi informasi produk dan stok yang tersedia.</p></div><?php if($edit):?><a class="product-cancel-edit" href="index.php?page=produk">Batal edit</a><?php endif;?></div>
        <form class="product-admin-form" method="post" enctype="multipart/form-data">
            <input type="hidden" name="csrf" value="<?=e(legacy_csrf_token())?>">
            <input type="hidden" name="id" value="<?=e($edit['id']??'')?>">
            <label class="product-admin-field"><span>Kode barang</span><input class="form-control" name="kode" required value="<?=e($edit['kode']??'')?>" placeholder="Contoh: BRG-001"></label>
            <label class="product-admin-field"><span>Nama produk</span><input class="form-control" name="nama" required value="<?=e($edit['nama']??'')?>" placeholder="Nama komoditas"></label>
            <label class="product-admin-field"><span>Kategori</span><select class="form-select" name="kategori_id" required><option value="">Pilih kategori</option><?php foreach($categories as $category):?><option value="<?=$category['id']?>" <?=isset($edit['kategori_id'])&&(int)$edit['kategori_id']===(int)$category['id']?'selected':''?>><?=e($category['nama'])?></option><?php endforeach;?></select></label>
            <label class="product-admin-field"><span>Pemasok / mitra</span><select class="form-select" name="pemasok_id"><option value="0">Belum ditentukan</option><?php foreach($suppliers as $supplier):?><option value="<?=$supplier['id']?>" <?=isset($edit['pemasok_id'])&&(int)$edit['pemasok_id']===(int)$supplier['id']?'selected':''?>><?=e($supplier['nama'])?></option><?php endforeach;?></select></label>
            <label class="product-admin-field product-admin-field-wide"><span>Deskripsi</span><textarea class="form-control" name="deskripsi" rows="2" maxlength="10000"><?=e($edit['deskripsi']??'')?></textarea></label>
            <label class="product-admin-field"><span>Harga beli</span><input class="form-control" type="number" min="0" step="0.01" name="harga_beli" required value="<?=e($edit['harga_beli']??'0')?>"></label>
            <label class="product-admin-field"><span>Harga jual</span><input class="form-control" type="number" min="0" step="0.01" name="harga_jual" required value="<?=e($edit['harga_jual']??'0')?>"></label>
            <label class="product-admin-field"><span>Jumlah stok</span><input class="form-control" type="number" min="0" step="1" name="stok" required value="<?=e($edit['stok']??'0')?>"></label>
            <label class="product-admin-field"><span>Satuan</span><input class="form-control" name="satuan" maxlength="20" value="<?=e($edit['satuan']??'kg')?>" placeholder="kg, ikat, karung, liter"></label>
            <label class="product-admin-featured"><input class="form-check-input" type="checkbox" name="is_featured" value="1" <?=!empty($edit['is_featured'])?'checked':''?>> Produk unggulan di marketplace</label>
            <div class="product-admin-field product-admin-field-wide"><label for="product-image" class="product-admin-upload-label">Foto produk <small>JPG, PNG, WebP · maks. 5 MB</small></label><?php if(!empty($edit['image_path'])):?><img class="product-admin-preview" src="<?=e($edit['image_path'])?>" alt="<?=e($edit['nama'])?>"><?php endif;?><input class="form-control" id="product-image" name="gambar" type="file" accept="image/jpeg,image/png,image/webp"></div>
            <button class="btn btn-green product-save-button" type="submit"><?=$edit?'Simpan perubahan':'Tambah ke katalog'?></button>
        </form>
    </section>
</div>
<?php layout_end(); ?>
