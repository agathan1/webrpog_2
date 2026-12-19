<?php
require_page('resep');
$pdo=db();
$removeRecipeImage=static function(?string $relativePath): bool {
    if (!$relativePath||!preg_match('#^uploads/kuliner/[a-f0-9]{32}\.(?:jpg|png|webp)$#D',$relativePath)) return true;
    $file=dirname(__DIR__,3).DIRECTORY_SEPARATOR.'public'.DIRECTORY_SEPARATOR.str_replace('/',DIRECTORY_SEPARATOR,$relativePath);
    return !is_file($file)||unlink($file);
};
$regions=$pdo->query('SELECT id,nama FROM kuliner_wilayah ORDER BY urutan')->fetchAll();
$categories=$pdo->query('SELECT id,nama FROM kategori_kuliner ORDER BY nama')->fetchAll();
$products=$pdo->query('SELECT id,nama,satuan,stok,harga_jual FROM produk WHERE aktif=1 ORDER BY nama')->fetchAll();

if ($_SERVER['REQUEST_METHOD']==='POST') {
    verify_csrf();
    $validInteger=static fn($value,int $min,int $max): bool=>is_scalar($value)&&preg_match('/^\d+$/',(string)$value)===1&&(int)$value>=$min&&(int)$value<=$max;
    $action=is_string($_POST['action']??null)?$_POST['action']:'save';
    $rawId=$_POST['id']??'0';
    if(!is_scalar($rawId)||((string)$rawId!==''&&!$validInteger($rawId,0,PHP_INT_MAX))){
        flash('ID resep tidak valid.','danger');
        legacy_redirect('index.php?page=resep');
    }
    $id=$validInteger($rawId,0,PHP_INT_MAX)?(int)$rawId:0;
    if ($action==='delete') {
        $statement=$pdo->prepare('SELECT image_path,nama FROM resep_kuliner WHERE id=?');
        $statement->execute([$id]);
        $existing=$statement->fetch();
        if (!$existing) {flash('Resep tidak ditemukan.','danger');legacy_redirect('index.php?page=resep');}
        $pdo->prepare('DELETE FROM resep_kuliner WHERE id=?')->execute([$id]);
        $imageRemoved=$removeRecipeImage($existing['image_path']);
        audit('RESEP_HAPUS',$existing['nama']);
        if(!$imageRemoved)error_log('Failed to remove cuisine image for deleted recipe '.$id);
        flash($imageRemoved?'Resep berhasil dihapus.':'Resep dihapus, tetapi file foto lama gagal dibersihkan.',$imageRemoved?'success':'warning');
        legacy_redirect('index.php?page=resep');
    }

    $name=is_string($_POST['nama']??null)?trim($_POST['nama']):'';
    $regionId=$validInteger($_POST['wilayah_id']??null,1,PHP_INT_MAX)?(int)$_POST['wilayah_id']:0;
    $origin=is_string($_POST['daerah_asal']??null)?trim($_POST['daerah_asal']):'';
    $categoryId=$validInteger($_POST['kategori_id']??null,1,PHP_INT_MAX)?(int)$_POST['kategori_id']:0;
    $story=is_string($_POST['cerita']??null)?trim($_POST['cerita']):'';
    $timeValue=$_POST['waktu_menit']??null;
    $servingsValue=$_POST['porsi']??null;
    $status=is_string($_POST['status']??null)?$_POST['status']:'';
    $popular=isset($_POST['is_popular'])?1:0;
    $regionIds=array_map(static fn($row)=>(int)$row['id'],$regions);
    $categoryIds=array_map(static fn($row)=>(int)$row['id'],$categories);
    $productIds=array_map(static fn($row)=>(int)$row['id'],$products);
    $ingredientNames=is_array($_POST['bahan_nama']??null)?$_POST['bahan_nama']:[];
    $ingredientAmounts=is_array($_POST['bahan_jumlah']??null)?$_POST['bahan_jumlah']:[];
    $ingredientUnits=is_array($_POST['bahan_satuan']??null)?$_POST['bahan_satuan']:[];
    $ingredientProducts=is_array($_POST['bahan_produk']??null)?$_POST['bahan_produk']:[];
    $steps=is_array($_POST['langkah']??null)?$_POST['langkah']:[];
    $ingredients=[];
    foreach ($ingredientNames as $index=>$ingredientName) {
        $amount=$ingredientAmounts[$index]??'';
        $rawUnit=$ingredientUnits[$index]??'';
        $rawProductId=$ingredientProducts[$index]??0;
        if (!is_string($ingredientName)||!is_scalar($amount)||!is_string($rawUnit)||!is_scalar($rawProductId)) {
            flash('Format salah satu baris bahan tidak valid.','danger');
            legacy_redirect('index.php?page=resep'.($id?'&edit='.$id:''));
        }
        if(!$validInteger($rawProductId,0,PHP_INT_MAX)){
            flash('Pilih produk marketplace yang valid untuk setiap bahan.','danger');
            legacy_redirect('index.php?page=resep'.($id?'&edit='.$id:''));
        }
        $ingredientName=trim($ingredientName);
        $unit=trim($rawUnit);
        $productId=(int)$rawProductId;
        if ($ingredientName===''&&$amount===''&&$unit===''&&!$productId) continue;
        if ($ingredientName===''||strlen($ingredientName)>140||!is_numeric($amount)||(float)$amount<=0||(float)$amount>1000000||$unit===''||strlen($unit)>40||($productId&&!in_array($productId,$productIds,true))) {
            flash('Periksa nama, takaran, satuan, dan produk marketplace pada setiap bahan.','danger');
            legacy_redirect('index.php?page=resep'.($id?'&edit='.$id:''));
        }
        $ingredients[]=['name'=>$ingredientName,'amount'=>(float)$amount,'unit'=>$unit,'product_id'=>$productId?:null];
    }
    $validSteps=[];
    foreach ($steps as $step) {
        if (!is_string($step)) {
            flash('Format langkah pembuatan tidak valid.','danger');
            legacy_redirect('index.php?page=resep'.($id?'&edit='.$id:''));
        }
        $step=trim($step);
        if ($step==='') continue;
        if (strlen($step)>4000) {
            flash('Setiap langkah pembuatan maksimal 4.000 karakter.','danger');
            legacy_redirect('index.php?page=resep'.($id?'&edit='.$id:''));
        }
        $validSteps[]=$step;
    }
    if ($name===''||strlen($name)>160||$origin===''||strlen($origin)>120||strlen($story)>12000||!in_array($regionId,$regionIds,true)||!in_array($categoryId,$categoryIds,true)||!$validInteger($timeValue,1,1440)||!$validInteger($servingsValue,1,100)||!in_array($status,['draft','published','archived'],true)||count($ingredients)<1||count($ingredients)>80||count($validSteps)<1||count($validSteps)>80) {
        flash('Lengkapi informasi resep, pilih wilayah dan kategori, serta masukkan minimal satu bahan dan satu langkah.','danger');
        legacy_redirect('index.php?page=resep'.($id?'&edit='.$id:''));
    }

    $current=null;
    if ($id) {
        $statement=$pdo->prepare('SELECT id,nama,slug,image_path FROM resep_kuliner WHERE id=?');
        $statement->execute([$id]);
        $current=$statement->fetch();
        if (!$current) {flash('Resep tidak ditemukan.','danger');legacy_redirect('index.php?page=resep');}
    }
    $imagePath=$current['image_path']??null;
    $uploadedPath=null;
    $upload=$_FILES['gambar']??null;
    if ($upload!==null&&!is_array($upload)) {
        flash('Data foto tidak valid.','danger');
        legacy_redirect('index.php?page=resep'.($id?'&edit='.$id:''));
    }
    if (is_array($upload)&&($upload['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_NO_FILE) {
        if (!isset($upload['error'],$upload['size'],$upload['tmp_name'])||!is_int($upload['error'])||!is_int($upload['size'])||!is_string($upload['tmp_name'])) {
            flash('Data foto tidak valid.','danger');
            legacy_redirect('index.php?page=resep'.($id?'&edit='.$id:''));
        }
        if ($upload['error']!==UPLOAD_ERR_OK||$upload['size']>5*1024*1024||!is_uploaded_file($upload['tmp_name'])) {
            flash('Foto gagal diunggah. Pilih JPG, PNG, atau WebP maksimal 5 MB.','danger');
            legacy_redirect('index.php?page=resep'.($id?'&edit='.$id:''));
        }
        $fileInfo=new finfo(FILEINFO_MIME_TYPE);
        $mime=$fileInfo->file($upload['tmp_name']);
        $imageInfo=getimagesize($upload['tmp_name']);
        $extensions=['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'];
        if (!$imageInfo||$imageInfo['mime']!==$mime||!isset($extensions[$mime])) {
            flash('Format foto harus JPG, PNG, atau WebP.','danger');
            legacy_redirect('index.php?page=resep'.($id?'&edit='.$id:''));
        }
        $directory=dirname(__DIR__,3).DIRECTORY_SEPARATOR.'public'.DIRECTORY_SEPARATOR.'uploads'.DIRECTORY_SEPARATOR.'kuliner';
        if (!is_dir($directory)&&!mkdir($directory,0755,true)&&!is_dir($directory)) {
            flash('Folder penyimpanan foto resep tidak dapat dibuat.','danger');
            legacy_redirect('index.php?page=resep'.($id?'&edit='.$id:''));
        }
        $filename=bin2hex(random_bytes(16)).'.'.$extensions[$mime];
        if (!move_uploaded_file($upload['tmp_name'],$directory.DIRECTORY_SEPARATOR.$filename)) {
            flash('Foto resep gagal disimpan.','danger');
            legacy_redirect('index.php?page=resep'.($id?'&edit='.$id:''));
        }
        $uploadedPath='uploads/kuliner/'.$filename;
        $imagePath=$uploadedPath;
    }

    if ($current&&mb_strtolower($current['nama'],'UTF-8')===mb_strtolower($name,'UTF-8')) {
        $slug=$current['slug'];
    } else {
        $slugName=iconv('UTF-8','ASCII//TRANSLIT//IGNORE',$name);
        $slugOrigin=iconv('UTF-8','ASCII//TRANSLIT//IGNORE',$origin);
        $slug=strtolower(trim(preg_replace('/[^a-zA-Z0-9]+/','-',(string)$slugName.'-'.(string)$slugOrigin),'-'));
        if ($slug==='') $slug='resep-kuliner';
        $slug=substr($slug,0,165);
        $slugCheck=$pdo->prepare('SELECT id FROM resep_kuliner WHERE slug=? AND id<>? LIMIT 1');
        $slugCheck->execute([$slug,$id]);
        if ($slugCheck->fetchColumn()) $slug=substr($slug,0,155).'-'.bin2hex(random_bytes(5));
    }
    try {
        $pdo->beginTransaction();
        if ($id) {
            $statement=$pdo->prepare('UPDATE resep_kuliner SET slug=?,nama=?,wilayah_id=?,daerah_asal=?,kategori_id=?,cerita=?,image_path=?,is_popular=?,waktu_menit=?,porsi=?,status=? WHERE id=?');
            $statement->execute([$slug,$name,$regionId,$origin,$categoryId,$story?:null,$imagePath,$popular,(int)$timeValue,(int)$servingsValue,$status,$id]);
            $recipeId=$id;
            $pdo->prepare('DELETE FROM bahan_resep_kuliner WHERE resep_id=?')->execute([$id]);
            $pdo->prepare('DELETE FROM langkah_resep_kuliner WHERE resep_id=?')->execute([$id]);
        } else {
            $statement=$pdo->prepare('INSERT INTO resep_kuliner(slug,nama,wilayah_id,daerah_asal,kategori_id,cerita,image_path,is_popular,waktu_menit,porsi,status,user_id) VALUES(?,?,?,?,?,?,?,?,?,?,?,?)');
            $statement->execute([$slug,$name,$regionId,$origin,$categoryId,$story?:null,$imagePath,$popular,(int)$timeValue,(int)$servingsValue,$status,(int)current_user()['id']]);
            $recipeId=(int)$pdo->lastInsertId();
        }
        $ingredientStatement=$pdo->prepare('INSERT INTO bahan_resep_kuliner(resep_id,nama,jumlah,satuan,produk_id,urutan) VALUES(?,?,?,?,?,?)');
        foreach ($ingredients as $index=>$ingredient) $ingredientStatement->execute([$recipeId,$ingredient['name'],$ingredient['amount'],$ingredient['unit'],$ingredient['product_id'],$index+1]);
        $stepStatement=$pdo->prepare('INSERT INTO langkah_resep_kuliner(resep_id,isi,urutan) VALUES(?,?,?)');
        foreach ($validSteps as $index=>$step) $stepStatement->execute([$recipeId,$step,$index+1]);
        $pdo->commit();
    } catch (PDOException $error) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        if ($uploadedPath) {
            $newFile=dirname(__DIR__,3).DIRECTORY_SEPARATOR.'public'.DIRECTORY_SEPARATOR.str_replace('/',DIRECTORY_SEPARATOR,$uploadedPath);
            if (is_file($newFile)) unlink($newFile);
        }
        if ($error->getCode()==='23000') {
            flash('Nama resep bentrok atau relasi data tidak lagi tersedia. Periksa kembali isian resep.','danger');
            legacy_redirect('index.php?page=resep'.($id?'&edit='.$id:''));
        }
        throw $error;
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        if ($uploadedPath) {
            $newFile=dirname(__DIR__,3).DIRECTORY_SEPARATOR.'public'.DIRECTORY_SEPARATOR.str_replace('/',DIRECTORY_SEPARATOR,$uploadedPath);
            if (is_file($newFile)) unlink($newFile);
        }
        throw $error;
    }
    $oldImageRemoved=!$uploadedPath||empty($current['image_path'])||$removeRecipeImage($current['image_path']);
    audit('RESEP_SIMPAN',$name);
    if(!$oldImageRemoved)error_log('Failed to remove replaced cuisine image for recipe '.$recipeId);
    flash(!$oldImageRemoved?'Resep tersimpan, tetapi file foto lama gagal dibersihkan.':($status==='published'?'Resep berhasil dipublikasikan.':'Resep berhasil disimpan.'),$oldImageRemoved?'success':'warning');
    legacy_redirect('index.php?page=resep');
}

$edit=null;
if (is_scalar($_GET['edit']??null)&&(int)$_GET['edit']>0) {
    $statement=$pdo->prepare('SELECT * FROM resep_kuliner WHERE id=?');
    $statement->execute([(int)$_GET['edit']]);
    $edit=$statement->fetch()?:null;
    if ($edit) {
        $statement=$pdo->prepare('SELECT * FROM bahan_resep_kuliner WHERE resep_id=? ORDER BY urutan,id');
        $statement->execute([$edit['id']]);
        $edit['bahan']=$statement->fetchAll();
        $statement=$pdo->prepare('SELECT * FROM langkah_resep_kuliner WHERE resep_id=? ORDER BY urutan,id');
        $statement->execute([$edit['id']]);
        $edit['langkah']=$statement->fetchAll();
    }
}
$recipes=$pdo->query('SELECT r.id,r.nama,r.daerah_asal,r.status,r.is_popular,r.updated_at,w.nama AS wilayah,k.nama AS kategori,COUNT(DISTINCT b.id) AS jumlah_bahan FROM resep_kuliner r JOIN kuliner_wilayah w ON w.id=r.wilayah_id JOIN kategori_kuliner k ON k.id=r.kategori_id LEFT JOIN bahan_resep_kuliner b ON b.resep_id=r.id GROUP BY r.id ORDER BY r.updated_at DESC,r.id DESC LIMIT 300')->fetchAll();
$editingIngredients=$edit['bahan']??[['nama'=>'','jumlah'=>'','satuan'=>'','produk_id'=>null]];
$editingSteps=$edit['langkah']??[['isi'=>'']];
layout_start('Manajemen Resep Kuliner');
?>
<div class="section-heading recipe-admin-heading"><div><h3>Jelajah Kuliner Nusantara</h3><p>Kelola resep daerah, bahan yang terhubung ke marketplace, dan publikasi di halaman peta Indonesia.</p></div><a class="btn btn-outline-green btn-sm" href="kuliner.php" target="_blank" rel="noopener">Lihat halaman publik ↗</a></div>
<div class="recipe-admin-layout"><section class="table-card recipe-list-card"><div class="recipe-admin-card-heading"><div><h3>Daftar resep</h3><p><?=count($recipes)?> resep terdaftar</p></div></div><div class="table-responsive"><table class="table align-middle"><thead><tr><th>Resep</th><th>Wilayah</th><th>Status</th><th>Bahan</th><th>Aksi</th></tr></thead><tbody><?php if(!$recipes):?><tr><td colspan="5" class="empty-state">Belum ada resep yang ditambahkan.</td></tr><?php endif;?><?php foreach($recipes as $recipe):?><tr><td><b><?=e($recipe['nama'])?></b><small class="d-block text-muted"><?=e($recipe['daerah_asal'])?><?=$recipe['is_popular']?' · Populer':''?></small></td><td><?=e($recipe['wilayah'])?></td><td><span class="recipe-admin-status status-<?=e($recipe['status'])?>"><?=e(ucfirst($recipe['status']))?></span></td><td><?=e($recipe['jumlah_bahan'])?></td><td class="recipe-admin-actions"><a class="btn btn-sm btn-light" href="index.php?page=resep&amp;edit=<?=$recipe['id']?>#form-resep">Edit</a><form method="post" data-confirm-recipe="<?=e('Hapus resep '.$recipe['nama'].'?')?>"><input type="hidden" name="csrf" value="<?=e(legacy_csrf_token())?>"><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?=$recipe['id']?>"><button class="btn btn-sm btn-outline-danger" type="submit">Hapus</button></form></td></tr><?php endforeach;?></tbody></table></div></section>
<section class="form-card recipe-editor-card" id="form-resep"><div class="recipe-admin-card-heading"><div><h3><?=$edit?'Ubah resep':'Tambah resep baru'?></h3><p>Isi resep dan hubungkan bahan dengan produk yang tersedia.</p></div></div><form method="post" enctype="multipart/form-data" data-recipe-form><input type="hidden" name="csrf" value="<?=e(legacy_csrf_token())?>"><input type="hidden" name="id" value="<?=e($edit['id']??'')?>"><div class="recipe-form-grid"><label>Nama makanan<input class="form-control" name="nama" maxlength="160" required value="<?=e($edit['nama']??'')?>"></label><label>Wilayah asal<select class="form-select" name="wilayah_id" required><option value="">Pilih wilayah</option><?php foreach($regions as $region):?><option value="<?=$region['id']?>" <?=isset($edit['wilayah_id'])&&(int)$edit['wilayah_id']===(int)$region['id']?'selected':''?>><?=e($region['nama'])?></option><?php endforeach;?></select></label><label>Daerah asal<input class="form-control" name="daerah_asal" maxlength="120" required value="<?=e($edit['daerah_asal']??'')?>" placeholder="Contoh: Sumatera Barat"></label><label>Kategori makanan<select class="form-select" name="kategori_id" required><option value="">Pilih kategori</option><?php foreach($categories as $category):?><option value="<?=$category['id']?>" <?=isset($edit['kategori_id'])&&(int)$edit['kategori_id']===(int)$category['id']?'selected':''?>><?=e($category['nama'])?></option><?php endforeach;?></select></label><label>Estimasi memasak (menit)<input class="form-control" type="number" name="waktu_menit" min="1" max="1440" required value="<?=e($edit['waktu_menit']??60)?>"></label><label>Jumlah porsi<input class="form-control" type="number" name="porsi" min="1" max="100" required value="<?=e($edit['porsi']??4)?>"></label></div><label class="recipe-form-label">Cerita atau deskripsi<textarea class="form-control" name="cerita" rows="3" maxlength="12000"><?=e($edit['cerita']??'')?></textarea></label><label class="recipe-form-label">Foto makanan (JPG, PNG, WebP · maks. 5 MB)</label><?php if(!empty($edit['image_path'])):?><img class="recipe-admin-preview" src="<?=e($edit['image_path'])?>" alt="<?=e($edit['nama'])?>"><?php endif;?><input class="form-control recipe-file-input" type="file" name="gambar" accept="image/jpeg,image/png,image/webp"><div class="recipe-subsection-heading"><div><h4>Bahan resep</h4><p>Produk marketplace bersifat opsional. Tanpa produk, bahan tetap ditampilkan dalam resep.</p></div><button type="button" class="btn btn-outline-green btn-sm" data-add-recipe-row="ingredient">+ Tambah bahan</button></div><div class="recipe-dynamic-rows" data-recipe-rows="ingredient"><?php foreach($editingIngredients as $ingredient):?><div class="recipe-ingredient-row"><label>Nama bahan<input class="form-control" name="bahan_nama[]" maxlength="140" required value="<?=e($ingredient['nama']??'')?>"></label><label>Takaran<input class="form-control" type="number" name="bahan_jumlah[]" min="0.001" step="0.001" required value="<?=e($ingredient['jumlah']??'')?>"></label><label>Satuan<input class="form-control" name="bahan_satuan[]" maxlength="40" required value="<?=e($ingredient['satuan']??'')?>" placeholder="gram, buah, kg"></label><label>Produk marketplace<select class="form-select" name="bahan_produk[]"><option value="0">Belum dihubungkan</option><?php foreach($products as $product):?><option value="<?=$product['id']?>" <?=!empty($ingredient['produk_id'])&&(int)$ingredient['produk_id']===(int)$product['id']?'selected':''?>><?=e($product['nama'])?> · <?=rupiah($product['harga_jual'])?> · Stok <?=$product['stok']?> <?=e($product['satuan'])?></option><?php endforeach;?></select></label><button type="button" class="recipe-remove-row" aria-label="Hapus bahan" data-remove-recipe-row>×</button></div><?php endforeach;?></div><div class="recipe-subsection-heading"><div><h4>Langkah pembuatan</h4><p>Tulis langkah singkat dan berurutan.</p></div><button type="button" class="btn btn-outline-green btn-sm" data-add-recipe-row="step">+ Tambah langkah</button></div><div class="recipe-dynamic-rows" data-recipe-rows="step"><?php foreach($editingSteps as $index=>$step):?><div class="recipe-step-row"><span class="recipe-step-number"><?=$index+1?></span><textarea class="form-control" name="langkah[]" rows="2" maxlength="4000" required placeholder="Jelaskan langkah pembuatan"><?=e($step['isi']??'')?></textarea><button type="button" class="recipe-remove-row" aria-label="Hapus langkah" data-remove-recipe-row>×</button></div><?php endforeach;?></div><div class="recipe-publish-grid"><label>Status publikasi<select class="form-select" name="status"><option value="draft" <?=($edit['status']??'draft')==='draft'?'selected':''?>>Draft · belum tampil</option><option value="published" <?=($edit['status']??'')==='published'?'selected':''?>>Published · tampil publik</option><option value="archived" <?=($edit['status']??'')==='archived'?'selected':''?>>Archived · arsip</option></select></label><label class="form-check recipe-popular-check"><input class="form-check-input" type="checkbox" name="is_popular" value="1" <?=!empty($edit['is_popular'])?'checked':''?>> Tandai sebagai makanan populer</label></div><div class="recipe-form-actions"><button class="btn btn-green" type="submit">Simpan resep</button><?php if($edit):?><a class="btn btn-light" href="index.php?page=resep">Batal mengubah</a><?php endif;?></div></form></section></div>
<template id="recipe-ingredient-template"><div class="recipe-ingredient-row"><label>Nama bahan<input class="form-control" name="bahan_nama[]" maxlength="140" required></label><label>Takaran<input class="form-control" type="number" name="bahan_jumlah[]" min="0.001" step="0.001" required></label><label>Satuan<input class="form-control" name="bahan_satuan[]" maxlength="40" required placeholder="gram, buah, kg"></label><label>Produk marketplace<select class="form-select" name="bahan_produk[]"><option value="0">Belum dihubungkan</option><?php foreach($products as $product):?><option value="<?=$product['id']?>"><?=e($product['nama'])?> · <?=rupiah($product['harga_jual'])?> · Stok <?=$product['stok']?> <?=e($product['satuan'])?></option><?php endforeach;?></select></label><button type="button" class="recipe-remove-row" aria-label="Hapus bahan" data-remove-recipe-row>×</button></div></template><template id="recipe-step-template"><div class="recipe-step-row"><span class="recipe-step-number"></span><textarea class="form-control" name="langkah[]" rows="2" maxlength="4000" required placeholder="Jelaskan langkah pembuatan"></textarea><button type="button" class="recipe-remove-row" aria-label="Hapus langkah" data-remove-recipe-row>×</button></div></template>
<script>
document.addEventListener('click',event=>{
    const add=event.target.closest('[data-add-recipe-row]');
    if(add){
        const type=add.dataset.addRecipeRow;
        const template=document.getElementById(`recipe-${type}-template`);
        const container=document.querySelector(`[data-recipe-rows="${type}"]`);
        if(template&&container)container.append(template.content.cloneNode(true));
        updateRecipeSteps();
        return;
    }
    const remove=event.target.closest('[data-remove-recipe-row]');
    if(remove){remove.closest('.recipe-ingredient-row,.recipe-step-row')?.remove();updateRecipeSteps();}
});
document.addEventListener('submit',event=>{
    const form=event.target.closest('[data-confirm-recipe]');
    if(form&&!window.confirm(form.dataset.confirmRecipe))event.preventDefault();
});
function updateRecipeSteps(){
    document.querySelectorAll('[data-recipe-rows="step"] .recipe-step-number').forEach((item,index)=>item.textContent=String(index+1));
}
updateRecipeSteps();
</script>
<?php layout_end(); ?>
