<?php
require_page('banner_kuliner');
$pdo=db();
$redirectTo='index.php?page=banner_kuliner';
$uploadDirectory=dirname(__DIR__,3).DIRECTORY_SEPARATOR.'public'.DIRECTORY_SEPARATOR.'uploads'.DIRECTORY_SEPARATOR.'kuliner-banner';
$removeImage=static function(?string $relativePath): bool {
    if (!$relativePath||!preg_match('#^uploads/kuliner-banner/[a-f0-9]{32}\.(?:jpg|png|webp)$#D',$relativePath)) return true;
    $file=dirname(__DIR__,3).DIRECTORY_SEPARATOR.'public'.DIRECTORY_SEPARATOR.str_replace('/',DIRECTORY_SEPARATOR,$relativePath);
    return !is_file($file)||unlink($file);
};
$validInteger=static fn($value,int $min,int $max): bool=>is_scalar($value)&&preg_match('/^\d+$/',(string)$value)===1&&(int)$value>=$min&&(int)$value<=$max;
$invalid=static function(string $message) use ($redirectTo): never {
    flash($message,'danger');
    legacy_redirect($redirectTo);
};

if ($_SERVER['REQUEST_METHOD']==='POST') {
    verify_csrf();
    $action=is_string($_POST['action']??null)?$_POST['action']:'';
    if ($action==='delete') {
        $id=$validInteger($_POST['id']??null,1,PHP_INT_MAX)?(int)$_POST['id']:0;
        if (!$id) $invalid('Banner yang dipilih tidak valid.');
        $statement=$pdo->prepare('SELECT image_path,alt_text FROM banner_kuliner WHERE id=?');
        $statement->execute([$id]);
        $slide=$statement->fetch();
        if (!$slide) $invalid('Banner tidak ditemukan.');
        $pdo->prepare('DELETE FROM banner_kuliner WHERE id=?')->execute([$id]);
        $removed=$removeImage($slide['image_path']);
        audit('BANNER_KULINER_HAPUS',$slide['alt_text']);
        flash($removed?'Banner berhasil dihapus.':'Banner dihapus, tetapi file foto gagal dibersihkan.',$removed?'success':'warning');
        legacy_redirect($redirectTo);
    }

    if ($action==='update') {
        $id=$validInteger($_POST['id']??null,1,PHP_INT_MAX)?(int)$_POST['id']:0;
        $altText=is_string($_POST['alt_text']??null)?trim($_POST['alt_text']):'';
        $order=$validInteger($_POST['urutan']??null,1,999)?(int)$_POST['urutan']:0;
        if (!$id||$altText===''||mb_strlen($altText,'UTF-8')>160||!$order) $invalid('Isi deskripsi gambar dan urutan banner dengan benar.');
        $statement=$pdo->prepare('UPDATE banner_kuliner SET alt_text=?,urutan=?,aktif=? WHERE id=?');
        $statement->execute([$altText,$order,isset($_POST['aktif'])?1:0,$id]);
        if ($statement->rowCount()===0) {
            $exists=$pdo->prepare('SELECT id FROM banner_kuliner WHERE id=?');
            $exists->execute([$id]);
            if (!$exists->fetchColumn()) $invalid('Banner tidak ditemukan.');
        }
        audit('BANNER_KULINER_UBAH',$altText);
        flash('Pengaturan banner berhasil disimpan.');
        legacy_redirect($redirectTo);
    }

    if ($action!=='create') $invalid('Aksi banner tidak dikenal.');
    $altText=is_string($_POST['alt_text']??null)?trim($_POST['alt_text']):'';
    $order=$validInteger($_POST['urutan']??null,1,999)?(int)$_POST['urutan']:0;
    if ($altText===''||mb_strlen($altText,'UTF-8')>160||!$order) $invalid('Isi deskripsi gambar dan urutan banner dengan benar.');

    $upload=$_FILES['gambar']??null;
    if (!is_array($upload)||!isset($upload['error'],$upload['size'],$upload['tmp_name'])||!is_int($upload['error'])||!is_int($upload['size'])||!is_string($upload['tmp_name'])||$upload['error']!==UPLOAD_ERR_OK||$upload['size']>5*1024*1024||!is_uploaded_file($upload['tmp_name'])) {
        $invalid('Pilih gambar JPG, PNG, atau WebP maksimal 5 MB.');
    }
    $fileInfo=new finfo(FILEINFO_MIME_TYPE);
    $mime=$fileInfo->file($upload['tmp_name']);
    $imageInfo=getimagesize($upload['tmp_name']);
    $extensions=['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'];
    if (!$imageInfo||$imageInfo['mime']!==$mime||!isset($extensions[$mime])) $invalid('Format gambar harus JPG, PNG, atau WebP.');
    if (!is_dir($uploadDirectory)&&!mkdir($uploadDirectory,0755,true)&&!is_dir($uploadDirectory)) $invalid('Folder penyimpanan banner tidak dapat dibuat.');
    $filename=bin2hex(random_bytes(16)).'.'.$extensions[$mime];
    if (!move_uploaded_file($upload['tmp_name'],$uploadDirectory.DIRECTORY_SEPARATOR.$filename)) $invalid('Gambar banner gagal disimpan.');
    $imagePath='uploads/kuliner-banner/'.$filename;
    try {
        $statement=$pdo->prepare('INSERT INTO banner_kuliner(image_path,alt_text,urutan,aktif,user_id) VALUES(?,?,?,?,?)');
        $statement->execute([$imagePath,$altText,$order,isset($_POST['aktif'])?1:0,(int)current_user()['id']]);
    } catch (Throwable $error) {
        $file=dirname(__DIR__,3).DIRECTORY_SEPARATOR.'public'.DIRECTORY_SEPARATOR.str_replace('/',DIRECTORY_SEPARATOR,$imagePath);
        if (is_file($file)&&!unlink($file)) error_log('Failed to clean up uploaded cuisine banner after database error.');
        throw $error;
    }
    audit('BANNER_KULINER_TAMBAH',$altText);
    flash('Gambar berhasil ditambahkan ke banner.');
    legacy_redirect($redirectTo);
}

$slides=$pdo->query('SELECT id,image_path,alt_text,urutan,aktif,created_at FROM banner_kuliner ORDER BY urutan,id')->fetchAll();
layout_start('Banner Jelajah Kuliner');
?>
<div class="section-heading"><div><h3>Gambar hero Jelajah Kuliner</h3><p>Gambar aktif akan bergantian otomatis setiap 6 detik. Atur urutan dan status tampil sesuai kebutuhan.</p></div><a class="btn btn-outline-green btn-sm" href="kuliner.php" target="_blank" rel="noopener">Lihat halaman publik ↗</a></div>
<div class="culinary-banner-admin-layout">
    <section class="form-card culinary-banner-upload">
        <h3>Tambah gambar</h3>
        <p>Gunakan gambar lanskap agar tampil baik di desktop dan ponsel.</p>
        <form method="post" enctype="multipart/form-data" class="culinary-banner-form">
            <input type="hidden" name="csrf" value="<?=e(legacy_csrf_token())?>">
            <input type="hidden" name="action" value="create">
            <label class="form-label" for="banner-image">Gambar (JPG, PNG, WebP · maks. 5 MB)</label>
            <input class="form-control" id="banner-image" type="file" name="gambar" accept="image/jpeg,image/png,image/webp" required>
            <label class="form-label" for="banner-alt">Deskripsi gambar</label>
            <input class="form-control" id="banner-alt" name="alt_text" maxlength="160" required placeholder="Contoh: Hidangan khas Sumatera">
            <label class="form-label" for="banner-order">Urutan tampil</label>
            <input class="form-control" id="banner-order" type="number" name="urutan" min="1" max="999" value="<?=count($slides)+1?>" required>
            <label class="form-check"><input class="form-check-input" type="checkbox" name="aktif" value="1" checked> Tampilkan di slideshow</label>
            <button class="btn btn-green" type="submit">Tambah gambar</button>
        </form>
    </section>
    <section class="table-card culinary-banner-list">
        <div class="culinary-banner-list-heading"><div><h3>Gambar slideshow</h3><p><?=count($slides)?> gambar tersimpan</p></div></div>
        <?php if(!$slides):?><div class="empty-state">Belum ada gambar. Ilustrasi bawaan tetap ditampilkan sampai gambar pertama diunggah.</div><?php else:?><div class="culinary-banner-cards"><?php foreach($slides as $slide):?>
        <article class="culinary-banner-card">
            <img src="<?=e($slide['image_path'])?>" alt="<?=e($slide['alt_text'])?>">
            <form method="post" class="culinary-banner-settings">
                <input type="hidden" name="csrf" value="<?=e(legacy_csrf_token())?>">
                <input type="hidden" name="action" value="update">
                <input type="hidden" name="id" value="<?=$slide['id']?>">
                <label class="form-label">Deskripsi gambar<input class="form-control" name="alt_text" maxlength="160" required value="<?=e($slide['alt_text'])?>"></label>
                <label class="form-label">Urutan<input class="form-control" type="number" name="urutan" min="1" max="999" required value="<?=e($slide['urutan'])?>"></label>
                <label class="form-check"><input class="form-check-input" type="checkbox" name="aktif" value="1" <?=$slide['aktif']?'checked':''?>> Aktif</label>
                <button class="btn btn-outline-green btn-sm" type="submit">Simpan</button>
            </form>
            <form method="post" class="culinary-banner-delete" data-confirm="Hapus gambar banner ini?">
                <input type="hidden" name="csrf" value="<?=e(legacy_csrf_token())?>">
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="id" value="<?=$slide['id']?>">
                <button class="btn btn-outline-danger btn-sm" type="submit">Hapus gambar</button>
            </form>
        </article>
        <?php endforeach;?></div><?php endif;?>
    </section>
</div>
<?php layout_end(); ?>
