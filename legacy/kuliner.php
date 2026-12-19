<?php
require __DIR__.'/app/bootstrap.php';
$pdo=db();
$user=current_user();
$regions=$pdo->query('SELECT id,slug,nama FROM kuliner_wilayah ORDER BY urutan')->fetchAll();
$categories=$pdo->query('SELECT id,nama FROM kategori_kuliner ORDER BY nama')->fetchAll();
$heroSlides=$pdo->query('SELECT image_path,alt_text FROM banner_kuliner WHERE aktif=1 ORDER BY urutan,id')->fetchAll();
$regionSlug=is_string($_GET['wilayah']??null)?trim($_GET['wilayah']):'';
$selectedRegion=null;
foreach($regions as $region) if($region['slug']===$regionSlug){$selectedRegion=$region;break;}
$categoryValue=$_GET['kategori']??'';
$categoryId=is_scalar($categoryValue)?max(0,(int)$categoryValue):0;
$search=is_string($_GET['q']??null)?trim($_GET['q']):'';
$recipeSlug=is_string($_GET['resep']??null)?trim($_GET['resep']):'';
$notice=$_SESSION['portal_notice']??null;
unset($_SESSION['portal_notice']);

$unitDefinition=static function(string $unit): ?array {
    $unit=mb_strtolower(trim($unit),'UTF-8');
    $groups=[
        'mass'=>['g'=>1,'gram'=>1,'gr'=>1,'kg'=>1000,'kilogram'=>1000,'ons'=>100],
        'volume'=>['ml'=>1,'mililiter'=>1,'l'=>1000,'liter'=>1000],
        'piece'=>['buah'=>1,'biji'=>1,'pcs'=>1,'piece'=>1],
        'egg'=>['butir'=>1],
        'bundle'=>['ikat'=>1],
        'clove'=>['siung'=>1],
        'sheet'=>['lembar'=>1],
        'stalk'=>['batang'=>1],
        'animal'=>['ekor'=>1],
        'pack'=>['bungkus'=>1],
        'sachet'=>['sachet'=>1],
        'package'=>['pack'=>1],
    ];
    foreach($groups as $group=>$units) if(isset($units[$unit])) return [$group,$units[$unit]];
    return null;
};
$formatAmount=static function(float $amount): string {
    return rtrim(rtrim(number_format($amount,3,',','.'),'0'),',');
};
$getProductQuantity=static function(array $ingredient,int $servings) use ($unitDefinition): ?int {
    if(empty($ingredient['produk_id'])||empty($ingredient['produk_satuan'])||$servings<1||empty($ingredient['porsi'])) return null;
    $recipeUnit=$unitDefinition((string)$ingredient['satuan']);
    $productUnit=$unitDefinition((string)$ingredient['produk_satuan']);
    if(!$recipeUnit||!$productUnit||$recipeUnit[0]!==$productUnit[0]) return null;
    $needed=(float)$ingredient['jumlah']*$servings/(int)$ingredient['porsi']*$recipeUnit[1]/$productUnit[1];
    if(!is_finite($needed)||$needed<=0||$needed>1000000) return null;
    return (int)ceil($needed-0.0000001);
};

if($_SERVER['REQUEST_METHOD']==='POST'){
    verify_csrf();
    $member=require_member();
    $recipeValue=$_POST['recipe_id']??null;
    $recipeId=is_scalar($recipeValue)&&preg_match('/^\d+$/',(string)$recipeValue)?(int)$recipeValue:0;
    $servingsValue=$_POST['porsi']??'';
    $servings=is_scalar($servingsValue)?filter_var($servingsValue,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>100]]):false;
    $servings=$servings?:0;
    $action=is_string($_POST['action']??null)?$_POST['action']:'';
    if(!$servings||!in_array($action,['add_recipe_ingredient','add_recipe_all'],true)){
        $_SESSION['portal_notice']=['type'=>'danger','message'=>'Takaran porsi atau permintaan belanja tidak valid.'];
        legacy_redirect('kuliner.php');
    }
    $recipeStatement=$pdo->prepare("SELECT id,slug,porsi FROM resep_kuliner WHERE id=? AND status='published'");
    $recipeStatement->execute([$recipeId]);
    $recipe=$recipeStatement->fetch();
    if(!$recipe){
        $_SESSION['portal_notice']=['type'=>'danger','message'=>'Resep sudah tidak tersedia.'];
        legacy_redirect('kuliner.php');
    }
    $ingredientSql='SELECT b.id AS ingredient_id,b.nama,b.jumlah,b.satuan,b.produk_id,r.porsi,p.id AS active_product_id,p.nama AS product_name,p.satuan AS produk_satuan,p.stok FROM bahan_resep_kuliner b JOIN resep_kuliner r ON r.id=b.resep_id LEFT JOIN produk p ON p.id=b.produk_id AND p.aktif=1 WHERE b.resep_id=?';
    $ingredientStatement=$pdo->prepare($ingredientSql.' ORDER BY b.urutan,b.id');
    $ingredientStatement->execute([$recipeId]);
    $allIngredients=$ingredientStatement->fetchAll();
    if($action==='add_recipe_ingredient'){
        $ingredientValue=$_POST['ingredient_id']??null;
        $ingredientId=is_scalar($ingredientValue)&&preg_match('/^\d+$/',(string)$ingredientValue)?(int)$ingredientValue:0;
        $allIngredients=array_values(array_filter($allIngredients,static fn($ingredient)=>(int)$ingredient['ingredient_id']===$ingredientId));
    }
    $requested=[];
    $error='';
    if(!$allIngredients)$error='Bahan resep tidak ditemukan.';
    foreach($allIngredients as $ingredient){
        if(empty($ingredient['active_product_id'])){$error='Ada bahan yang belum terhubung ke produk aktif di marketplace.';break;}
        $quantity=$getProductQuantity($ingredient,$servings);
        if(!$quantity){$error='Satuan bahan '.$ingredient['nama'].' tidak dapat dikonversi ke satuan jual produk.';break;}
        $productId=(int)$ingredient['active_product_id'];
        $requested[$productId]=($requested[$productId]??0)+$quantity;
        if($requested[$productId]>(int)$ingredient['stok']){$error='Stok '.$ingredient['product_name'].' tidak mencukupi untuk takaran resep.';break;}
    }
    $cartKey='cart_'.(int)$member['anggota_id'];
    $cart=$_SESSION[$cartKey]??[];
    if(!is_array($cart))$cart=[];
    if(!$error){
        $placeholders=implode(',',array_fill(0,count($requested),'?'));
        $stockStatement=$pdo->prepare("SELECT id,nama,stok FROM produk WHERE aktif=1 AND id IN ($placeholders)");
        $stockStatement->execute(array_keys($requested));
        $activeProducts=$stockStatement->fetchAll();
        if(count($activeProducts)!==count($requested))$error='Ada produk resep yang sudah tidak tersedia.';
        foreach($activeProducts as $product){
            $productId=(int)$product['id'];
            $newQuantity=(int)($cart[$productId]??0)+(int)$requested[$productId];
            if($newQuantity>(int)$product['stok']||$newQuantity>99){$error='Stok atau batas keranjang '.$product['nama'].' tidak mencukupi.';break;}
        }
    }
    if($error){
        $_SESSION['portal_notice']=['type'=>'danger','message'=>$error];
    }else{
        foreach($requested as $productId=>$quantity)$cart[$productId]=(int)($cart[$productId]??0)+$quantity;
        $_SESSION[$cartKey]=$cart;
        $_SESSION['portal_notice']=['type'=>'success','message'=>$action==='add_recipe_all'?'Semua bahan resep ditambahkan ke keranjang.':'Bahan resep ditambahkan ke keranjang.'];
    }
    legacy_redirect('kuliner.php?resep='.rawurlencode($recipe['slug']).'#bahan-resep');
}

$recipe=null;
$ingredients=[];
$steps=[];
if($recipeSlug!==''){
    $statement=$pdo->prepare("SELECT r.*,w.nama AS wilayah,w.slug AS wilayah_slug,k.nama AS kategori FROM resep_kuliner r JOIN kuliner_wilayah w ON w.id=r.wilayah_id JOIN kategori_kuliner k ON k.id=r.kategori_id WHERE r.slug=? AND r.status='published' LIMIT 1");
    $statement->execute([$recipeSlug]);
    $recipe=$statement->fetch()?:null;
    if(!$recipe)http_response_code(404);
    else{
        $statement=$pdo->prepare('SELECT b.*,p.id AS active_product_id,p.nama AS product_nama,p.harga_jual,p.stok,p.satuan AS produk_satuan,p.image_path AS produk_image FROM bahan_resep_kuliner b LEFT JOIN produk p ON p.id=b.produk_id AND p.aktif=1 WHERE b.resep_id=? ORDER BY b.urutan,b.id');
        $statement->execute([$recipe['id']]);
        $ingredients=$statement->fetchAll();
        $statement=$pdo->prepare('SELECT isi FROM langkah_resep_kuliner WHERE resep_id=? ORDER BY urutan,id');
        $statement->execute([$recipe['id']]);
        $steps=$statement->fetchAll();
    }
}
$conditions=["r.status='published'"];
$params=[];
if($selectedRegion){$conditions[]='r.wilayah_id=?';$params[]=(int)$selectedRegion['id'];}
if($categoryId){$conditions[]='r.kategori_id=?';$params[]=$categoryId;}
if($search!==''){$conditions[]='(r.nama LIKE ? OR r.daerah_asal LIKE ? OR r.cerita LIKE ?)';$term='%'.$search.'%';array_push($params,$term,$term,$term);}
$whereSql=implode(' AND ',$conditions);
$statement=$pdo->prepare("SELECT r.id,r.slug,r.nama,r.daerah_asal,r.cerita,r.image_path,r.is_popular,r.waktu_menit,r.porsi,w.nama AS wilayah,k.nama AS kategori FROM resep_kuliner r JOIN kuliner_wilayah w ON w.id=r.wilayah_id JOIN kategori_kuliner k ON k.id=r.kategori_id WHERE $whereSql ORDER BY r.is_popular DESC,r.updated_at DESC,r.id DESC");
$statement->execute($params);
$recipes=$statement->fetchAll();
$popularConditions=["r.status='published'","r.is_popular=1"];
$popularParams=[];
if($selectedRegion){$popularConditions[]='r.wilayah_id=?';$popularParams[]=(int)$selectedRegion['id'];}
$statement=$pdo->prepare('SELECT r.slug,r.nama,r.daerah_asal,r.image_path,w.nama AS wilayah FROM resep_kuliner r JOIN kuliner_wilayah w ON w.id=r.wilayah_id WHERE '.implode(' AND ',$popularConditions).' ORDER BY r.updated_at DESC,r.id DESC LIMIT 4');
$statement->execute($popularParams);
$popularRecipes=$statement->fetchAll();
$recommendations=[];
if($recipe){
    $statement=$pdo->prepare("SELECT r.slug,r.nama,r.daerah_asal,r.image_path,w.nama AS wilayah FROM resep_kuliner r JOIN kuliner_wilayah w ON w.id=r.wilayah_id WHERE r.status='published' AND r.id<>? AND (r.wilayah_id=? OR r.is_popular=1) ORDER BY r.wilayah_id=? DESC,r.is_popular DESC,r.id DESC LIMIT 3");
    $statement->execute([(int)$recipe['id'],(int)$recipe['wilayah_id'],(int)$recipe['wilayah_id']]);
    $recommendations=$statement->fetchAll();
}
$publicCount=(int)$pdo->query("SELECT COUNT(*) FROM resep_kuliner WHERE status='published'")->fetchColumn();
$currentServings=$recipe?(int)$recipe['porsi']:4;
$requestedServings=$_GET['porsi']??$currentServings;
$displayServings=is_scalar($requestedServings)?filter_var($requestedServings,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>100]]):false;
if(!$displayServings)$displayServings=$currentServings;
$memberCartCount=0;
$currentCart=[];
if($user&&$user['role']==='anggota'&&!empty($user['anggota_id'])){
    $memberCart=$_SESSION['cart_'.(int)$user['anggota_id']]??[];
    if(is_array($memberCart)){$currentCart=$memberCart;$memberCartCount=array_sum($memberCart);}
}
$activeMemberPage='culinary';
$memberSearchQuery='';
$title=$recipe?'Resep '.$recipe['nama']:'Jelajah Kuliner Nusantara';
?>
<!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="description" content="Jelajahi resep kuliner dari wilayah Indonesia dan temukan bahan pangan lokal di KOPERASI Digital."><title><?=e($title)?> · KOPERASI Digital</title><link href="assets/portal.css?v=<?=filemtime(dirname(__DIR__).'/public/assets/portal.css')?>" rel="stylesheet"></head><body class="storefront culinary-storefront">
<?php require __DIR__.'/app/views/member_navigation.php';?>
<main class="store-main culinary-main">
<?php if($notice):?><div class="store-notice notice-<?=e($notice['type'])?>" role="status"><?=e($notice['message'])?></div><?php endif;?>
<?php if($recipeSlug!==''):?>
    <?php if(!$recipe):?><section class="culinary-not-found"><span>Resep tidak ditemukan</span><p>Resep ini mungkin belum dipublikasikan atau sudah diarsipkan.</p><a class="culinary-button" href="kuliner.php">Kembali menjelajah</a></section>
    <?php else:?><nav class="culinary-breadcrumbs" aria-label="Breadcrumb"><a href="kuliner.php">Jelajah kuliner</a><span>›</span><a href="kuliner.php?wilayah=<?=e(rawurlencode($recipe['wilayah_slug']))?>"><?=e($recipe['wilayah'])?></a><span>›</span><span><?=e($recipe['nama'])?></span></nav><section class="recipe-detail-hero"><div class="recipe-detail-image"><?php if($recipe['image_path']):?><img src="<?=e($recipe['image_path'])?>" alt="<?=e($recipe['nama'])?>"><?php else:?><span class="culinary-dish-placeholder" aria-hidden="true"><svg viewBox="0 0 96 96"><circle cx="48" cy="48" r="37"/><path d="M25 51c4 13 13 20 23 20s19-7 23-20H25Z"/><path d="M30 46h36M42 37c-3-7 4-12 10-13M57 34c4-7 10-7 14-6"/></svg></span><?php endif;?></div><div class="recipe-detail-intro"><span class="culinary-eyebrow"><?=e($recipe['wilayah'])?> <i>·</i> <?=e($recipe['kategori'])?></span><h1><?=e($recipe['nama'])?></h1><p class="recipe-origin-label">Kuliner khas <?=e($recipe['daerah_asal'])?></p><p><?=nl2br(e($recipe['cerita']?:'Resep khas daerah yang diwariskan dan diolah dengan bahan pangan pilihan.'))?></p><div class="recipe-meta"><span>◷ <?=e($recipe['waktu_menit'])?> menit</span><span>♧ <?=e($recipe['porsi'])?> porsi</span></div><a class="culinary-back-link" href="kuliner.php?wilayah=<?=e(rawurlencode($recipe['wilayah_slug']))?>">← Kembali ke wilayah <?=e($recipe['wilayah'])?></a></div></section>
    <div class="recipe-detail-columns"><section class="recipe-instructions"><div class="culinary-section-heading"><div><span class="culinary-eyebrow">DARI DAPUR NUSANTARA</span><h2>Cara membuat</h2></div></div><?php if(!$steps):?><p class="culinary-empty-note">Langkah pembuatan belum ditambahkan.</p><?php else:?><ol class="recipe-step-list"><?php foreach($steps as $index=>$step):?><li><span><?=str_pad((string)($index+1),2,'0',STR_PAD_LEFT)?></span><p><?=nl2br(e($step['isi']))?></p></li><?php endforeach;?></ol><?php endif;?></section>
    <section class="recipe-ingredients" id="bahan-resep"><div class="culinary-section-heading"><div><span class="culinary-eyebrow">BELANJA LOKAL</span><h2>Bahan-bahan</h2></div><span class="recipe-ingredient-count"><?=count($ingredients)?> bahan</span></div><form class="recipe-servings-form" method="get" action="kuliner.php"><input type="hidden" name="resep" value="<?=e($recipe['slug'])?>"><label for="recipe-servings">Sesuaikan jumlah porsi</label><div><input id="recipe-servings" type="number" min="1" max="100" name="porsi" value="<?=$displayServings?>"><span>porsi</span><button type="submit">Hitung takaran</button></div></form>
    <?php if(!$ingredients):?><p class="culinary-empty-note">Bahan resep belum ditambahkan.</p><?php else:?><ul class="recipe-ingredient-list"><?php foreach($ingredients as $ingredient):$servings=$displayServings;$needed=$getProductQuantity($ingredient,$servings);$productId=(int)($ingredient['active_product_id']??0);$canAdd=$needed&&$productId&&((int)($currentCart[$productId]??0)+$needed)<=min(99,(int)($ingredient['stok']??0));?><li><div class="ingredient-info"><b><?=e($ingredient['nama'])?></b><span><?=e($formatAmount((float)$ingredient['jumlah']*$servings/max(1,(int)$recipe['porsi'])))?> <?=e($ingredient['satuan'])?></span></div><?php if(!empty($ingredient['active_product_id'])):?><div class="ingredient-market"><span class="ingredient-availability <?=((int)$ingredient['stok']>0?'is-in-stock':'is-out-stock')?>"><?=((int)$ingredient['stok']>0?'Tersedia · '.e($ingredient['stok']).' '.e($ingredient['produk_satuan']):'Stok habis')?></span><b><?=rupiah($ingredient['harga_jual'])?><small> / <?=e($ingredient['produk_satuan'])?></small></b><a href="portal-produk.php?view=detail&amp;id=<?=$ingredient['active_product_id']?>">Lihat produk ↗</a><?php if($canAdd):?><form method="post"><input type="hidden" name="csrf" value="<?=e(legacy_csrf_token())?>"><input type="hidden" name="action" value="add_recipe_ingredient"><input type="hidden" name="recipe_id" value="<?=$recipe['id']?>"><input type="hidden" name="ingredient_id" value="<?=$ingredient['id']?>"><input type="hidden" name="porsi" value="<?=$servings?>"><button type="submit" class="ingredient-add-button" aria-label="Tambah <?=e($ingredient['nama'])?> ke keranjang">＋</button></form><?php elseif(!$needed):?><span class="ingredient-unavailable">Satuan tak sesuai</span><?php else:?><span class="ingredient-unavailable">Stok atau batas keranjang tidak cukup</span><?php endif;?></div><?php else:?><span class="ingredient-unavailable">Produk belum tersedia</span><?php endif;?></li><?php endforeach;?></ul><?php
        $allAvailable=(bool)$ingredients;
        $allTotals=[];
        $productStocks=[];
        foreach($ingredients as $ingredient){
            if(empty($ingredient['active_product_id'])){$allAvailable=false;break;}
            $quantity=$getProductQuantity($ingredient,$servings);
            if(!$quantity){$allAvailable=false;break;}
            $productId=(int)$ingredient['active_product_id'];
            $allTotals[$productId]=($allTotals[$productId]??0)+$quantity;
            $productStocks[$productId]=(int)$ingredient['stok'];
            if($allTotals[$productId]>(int)$ingredient['stok'])$allAvailable=false;
        }
        foreach($allTotals as $productId=>$quantity)if($quantity+(int)($currentCart[$productId]??0)>min(99,$productStocks[$productId]))$allAvailable=false;
        ?><form method="post" class="recipe-buy-all-form"><input type="hidden" name="csrf" value="<?=e(legacy_csrf_token())?>"><input type="hidden" name="action" value="add_recipe_all"><input type="hidden" name="recipe_id" value="<?=$recipe['id']?>"><input type="hidden" name="porsi" value="<?=$servings?>"><button type="submit" class="culinary-button culinary-buy-all" <?=$allAvailable?'':'disabled'?>><?= $allAvailable?'🧺 Beli semua bahan':'Bahan belum lengkap di koperasi'?></button></form><?php endif;?></section></div>
    <?php if($recommendations):?><section class="culinary-recommendations"><div class="culinary-section-heading"><div><span class="culinary-eyebrow">JELAJAHI LAGI</span><h2>Resep pilihan lainnya</h2></div><a href="kuliner.php">Lihat semua ↗</a></div><div class="culinary-card-grid"><?php foreach($recommendations as $item):?><a class="culinary-recipe-card compact-recipe-card" href="kuliner.php?resep=<?=e(rawurlencode($item['slug']))?>"><div class="culinary-card-image"><?php if($item['image_path']):?><img src="<?=e($item['image_path'])?>" alt="<?=e($item['nama'])?>" loading="lazy"><?php else:?><span class="culinary-dish-placeholder" aria-hidden="true"><svg viewBox="0 0 96 96"><circle cx="48" cy="48" r="37"/><path d="M25 51c4 13 13 20 23 20s19-7 23-20H25Z"/><path d="M30 46h36M42 37c-3-7 4-12 10-13M57 34c4-7 10-7 14-6"/></svg></span><?php endif;?></div><div class="culinary-card-copy"><span><?=e($item['wilayah'])?> · <?=e($item['daerah_asal'])?></span><h3><?=e($item['nama'])?></h3></div></a><?php endforeach;?></div></section><?php endif;?>
    <?php endif;?>
<?php else:?>
    <section class="culinary-hero"><div class="culinary-hero-copy"><span class="culinary-eyebrow"><i></i> CERITA RASA DARI SETIAP PULAU</span><h1>Jelajah Kuliner<br><em>Nusantara</em></h1><p>Kenali kekayaan kuliner Indonesia melalui berbagai resep makanan khas daerah. Temukan bahan pangan lokal dan jelajahi cita rasa Nusantara bersama KOPERASI Digital.</p><div class="culinary-hero-stats"><span><b><?=$publicCount?></b> resep pilihan</span><span><b><?=count($regions)?></b> wilayah Indonesia</span></div></div><div class="culinary-hero-art" aria-label="Galeri foto kuliner"><div class="culinary-art-sun"></div><div class="culinary-art-plate"><?php if($heroSlides):?><div class="culinary-hero-slides" data-hero-slideshow><?php foreach($heroSlides as $index=>$slide):?><img class="culinary-hero-slide <?=$index===0?'is-active':''?>" src="<?=e($slide['image_path'])?>" alt="<?=e($slide['alt_text'])?>"<?= $index===0?'':' loading="lazy"'?>><?php endforeach;?></div><?php else:?><span aria-hidden="true">🍛</span><?php endif;?></div><?php if(count($heroSlides)>1):?><div class="culinary-hero-controls" aria-label="Kontrol foto kuliner"><button type="button" data-hero-previous aria-label="Foto sebelumnya">‹</button><span data-hero-position aria-live="polite">1 / <?=count($heroSlides)?></span><button type="button" data-hero-next aria-label="Foto berikutnya">›</button></div><?php endif;?><div class="culinary-art-leaf leaf-one" aria-hidden="true"></div><div class="culinary-art-leaf leaf-two" aria-hidden="true"></div><span class="culinary-art-label" aria-hidden="true">RASA LOKAL,<br> CERITA INDONESIA</span></div></section>
    <section class="culinary-explorer"><div class="culinary-section-heading"><div><span class="culinary-eyebrow">PETA RASA INDONESIA</span><h2>Pilih wilayah untuk mulai menjelajah</h2><p>Setiap pulau punya cerita dan cita rasa yang istimewa.</p></div><span class="culinary-map-hint">Arahkan lalu pilih wilayah <span aria-hidden="true">↘</span></span></div>
    <div class="culinary-map-layout"><div class="culinary-map-panel"><svg class="indonesia-map" viewBox="0 0 1000 430" role="group" aria-labelledby="indonesia-map-title indonesia-map-desc"><title id="indonesia-map-title">Peta interaktif wilayah Indonesia</title><desc id="indonesia-map-desc">Pilih provinsi atau pulau di dalam Sumatra, Jawa, Kalimantan, Sulawesi, Bali dan Nusa Tenggara, Maluku, atau Papua untuk melihat resep khas wilayah.</desc><defs><pattern id="map-grid" width="40" height="40" patternUnits="userSpaceOnUse"><path d="M40 0H0V40" fill="none" stroke="#e9efe9" stroke-width="1"/></pattern></defs><rect x="0" y="0" width="1000" height="430" rx="22" fill="url(#map-grid)"/><g id="indonesia-map-regions"></g><g class="map-labels" aria-hidden="true"></g></svg><div class="map-region-tooltip" aria-live="polite">Peta sedang dimuat…</div><small class="map-data-credit">Geometri wilayah: Peta Dasar BAKOSURTANAL · melalui <a href="https://github.com/superpikar/indonesia-geojson" target="_blank" rel="noopener noreferrer">Indonesia GeoJSON</a></small></div><div class="culinary-region-picker"><span class="culinary-eyebrow">JELAJAHI WILAYAH</span><div class="region-button-list"><?php foreach($regions as $region):?><a class="region-choice <?=($selectedRegion['slug']??'')===$region['slug']?'is-selected':''?>" href="kuliner.php?wilayah=<?=e(rawurlencode($region['slug']))?>" <?=($selectedRegion['slug']??'')===$region['slug']?'aria-current="true"':''?>><span><?=e($region['nama'])?></span><b aria-hidden="true">↗</b></a><?php endforeach;?><a class="region-choice region-choice-all <?=!$selectedRegion?'is-selected':''?>" href="kuliner.php"><span>Semua wilayah</span><b aria-hidden="true">＋</b></a></div><div class="region-picker-note"><span>✦</span><p>Jelajahi resep pilihan dari berbagai daerah Indonesia.</p></div></div></div></section>
    <section class="culinary-catalog" id="resep"><div class="culinary-section-heading"><div><span class="culinary-eyebrow"><?= $selectedRegion?'MENYUSURI CITA RASA':'KATALOG RESEP'?></span><h2><?= $selectedRegion?'Kuliner khas '.$selectedRegion['nama']:'Temukan resep dari seluruh Nusantara'?></h2><p><?=count($recipes)?> resep tersedia<?= $selectedRegion?' di wilayah ini':''?>.</p></div></div>
    <form class="culinary-filter-form" method="get"><input type="hidden" name="wilayah" value="<?=e($selectedRegion['slug']??'')?>"><label class="culinary-search-field"><span aria-hidden="true">⌕</span><input type="search" name="q" value="<?=e($search)?>" placeholder="Cari nama makanan atau daerah..." aria-label="Cari resep kuliner"><button type="submit">Cari resep</button></label><label class="culinary-category-select"><span>Kategori</span><select name="kategori" onchange="this.form.submit()"><option value="0">Semua kategori</option><?php foreach($categories as $category):?><option value="<?=$category['id']?>" <?=$categoryId===(int)$category['id']?'selected':''?>><?=e($category['nama'])?></option><?php endforeach;?></select></label><?php if($selectedRegion||$categoryId||$search!==''):?><a class="culinary-clear-filter" href="kuliner.php<?= $selectedRegion?'?wilayah='.rawurlencode($selectedRegion['slug']):''?>">Hapus filter</a><?php endif;?></form>
    <?php if($popularRecipes&&!$search&&!$categoryId):?><div class="popular-recipe-strip"><div class="popular-recipe-heading"><span>✦</span><div><b>Favorit Nusantara</b><small>Resep yang ditandai populer</small></div></div><div class="popular-recipe-links"><?php foreach($popularRecipes as $item):?><a href="kuliner.php?resep=<?=e(rawurlencode($item['slug']))?>"><?=e($item['nama'])?><span>↗</span></a><?php endforeach;?></div></div><?php endif;?>
    <?php if(!$recipes):?><div class="culinary-empty-state"><span>⌕</span><h3>Resep belum ditemukan</h3><p>Coba kata pencarian lain atau jelajahi wilayah yang berbeda.</p><a href="kuliner.php<?= $selectedRegion?'?wilayah='.rawurlencode($selectedRegion['slug']):''?>">Lihat semua resep wilayah</a></div><?php else:?><div class="culinary-card-grid"><?php foreach($recipes as $item):?><article class="culinary-recipe-card"><a class="culinary-card-image" href="kuliner.php?resep=<?=e(rawurlencode($item['slug']))?>" aria-label="Lihat resep <?=e($item['nama'])?>"><?php if($item['image_path']):?><img src="<?=e($item['image_path'])?>" alt="<?=e($item['nama'])?>" loading="lazy"><?php else:?><span class="culinary-dish-placeholder" aria-hidden="true"><svg viewBox="0 0 96 96"><circle cx="48" cy="48" r="37"/><path d="M25 51c4 13 13 20 23 20s19-7 23-20H25Z"/><path d="M30 46h36M42 37c-3-7 4-12 10-13M57 34c4-7 10-7 14-6"/></svg></span><?php endif;?><?php if($item['is_popular']):?><span class="culinary-popular-badge">Pilihan</span><?php endif;?></a><div class="culinary-card-copy"><div class="culinary-card-overline"><span><?=e($item['wilayah'])?></span><i>·</i><span><?=e($item['kategori'])?></span></div><h3><a href="kuliner.php?resep=<?=e(rawurlencode($item['slug']))?>"><?=e($item['nama'])?></a></h3><p class="culinary-card-origin"><?=e($item['daerah_asal'])?></p><p class="culinary-card-description"><?=e($item['cerita']?:'Resep khas daerah dengan cita rasa Nusantara.')?></p><div class="culinary-card-footer"><span>◷ <?=e($item['waktu_menit'])?> mnt <i>·</i> <?=e($item['porsi'])?> porsi</span><a href="kuliner.php?resep=<?=e(rawurlencode($item['slug']))?>">Lihat resep <b>↗</b></a></div></div></article><?php endforeach;?></div><?php endif;?></section>
<?php endif;?>
<footer class="store-footer culinary-footer"><a class="store-brand" href="portal-anggota.php"><img src="assets/logo-kopdes.jpg" alt=""><span><b>KOPERASI</b><small>Digital</small></span></a><span>Merayakan rasa lokal, mendukung pangan desa.</span><span class="footer-copy">© <?=date('Y')?> Koperasi Desa</span></footer>
</main>
<script>
const mapRegions=[
    {slug:'sumatra',name:'Sumatra',label:{x:155,y:177}},
    {slug:'jawa',name:'Jawa',label:{x:353,y:303}},
    {slug:'kalimantan',name:'Kalimantan',label:{x:423,y:171}},
    {slug:'sulawesi',name:'Sulawesi',label:{x:565,y:221}},
    {slug:'bali-nusa-tenggara',name:'Bali & Nusa Tenggara',label:{x:530,y:365}},
    {slug:'maluku',name:'Maluku',label:{x:711,y:225}},
    {slug:'papua',name:'Papua',label:{x:890,y:224}}
];
const mapSvg=document.querySelector('.indonesia-map');
const mapRegionLayer=document.getElementById('indonesia-map-regions');
const mapTooltip=document.querySelector('.map-region-tooltip');
const selectedRegionSlug=<?=json_encode($selectedRegion['slug']??'')?>;
const svgNamespace='http://www.w3.org/2000/svg';
fetch('assets/indonesia-region-paths.json')
    .then(response=>{
        if(!response.ok)throw new Error(`Peta gagal dimuat (${response.status}).`);
        return response.json();
    })
    .then(geometry=>{
        mapRegions.forEach(regionData=>{
            const paths=geometry[regionData.slug];
            if(!Array.isArray(paths)||!paths.length)throw new Error(`Geometri wilayah ${regionData.name} tidak tersedia.`);
            const region=document.createElementNS(svgNamespace,'g');
            region.setAttribute('class','map-region'+(selectedRegionSlug===regionData.slug?' is-selected':''));
            region.setAttribute('data-map-region',regionData.slug);
            region.setAttribute('data-region-name',regionData.name);
            region.setAttribute('tabindex','0');
            region.setAttribute('role','button');
            region.setAttribute('aria-label',`Pilih ${regionData.name}`);
            paths.forEach(pathData=>{
                const path=document.createElementNS(svgNamespace,'path');
                path.setAttribute('d',pathData);
                path.setAttribute('fill-rule','evenodd');
                region.append(path);
            });
            const title=document.createElementNS(svgNamespace,'title');
            title.textContent=`Pilih ${regionData.name}`;
            region.prepend(title);
            const selectRegion=()=>{window.location.href='kuliner.php?wilayah='+encodeURIComponent(regionData.slug)+'#resep';};
            region.addEventListener('mouseenter',()=>{mapTooltip.textContent=regionData.name;});
            region.addEventListener('focus',()=>{mapTooltip.textContent=regionData.name;});
            region.addEventListener('click',selectRegion);
            region.addEventListener('keydown',event=>{
                if(event.key==='Enter'||event.key===' '){event.preventDefault();selectRegion();}
            });
            mapRegionLayer.append(region);
            const label=document.createElementNS(svgNamespace,'text');
            label.setAttribute('x',regionData.label.x);
            label.setAttribute('y',regionData.label.y);
            label.setAttribute('text-anchor','middle');
            label.textContent=regionData.name.toLocaleUpperCase('id-ID');
            document.querySelector('.map-labels').append(label);
        });
        mapTooltip.textContent=selectedRegionSlug
            ?mapRegions.find(region=>region.slug===selectedRegionSlug)?.name||'Pilih pulau atau wilayah pada peta'
            :'Arahkan kursor, lalu pilih wilayah';
        mapSvg.classList.add('is-loaded');
    })
    .catch(error=>{
        console.error('Indonesia map failed to load:',error);
        mapTooltip.textContent='Peta tidak dapat dimuat. Pilih wilayah dari daftar di samping.';
        mapSvg.classList.add('is-error');
    });
</script>
<script src="assets/app.js?v=<?=filemtime(dirname(__DIR__).'/public/assets/app.js')?>"></script>
</body></html>
