<?php
require __DIR__.'/app/bootstrap.php';
$user=require_member();
$pdo=db();
$cartKey='cart_'.(int)$user['anggota_id'];
if (!isset($_SESSION[$cartKey]) || !is_array($_SESSION[$cartKey])) $_SESSION[$cartKey]=[];
$cart=&$_SESSION[$cartKey];
$requestedView=is_string($_GET['view']??null)?$_GET['view']:'katalog';
if ($requestedView==='pilihan' && $_SERVER['REQUEST_METHOD']==='GET') legacy_redirect('portal-anggota.php#produk-pilihan');
$view=in_array($requestedView,['katalog','detail'],true)?$requestedView:'katalog';
$notice=$_SESSION['portal_notice']??null;
unset($_SESSION['portal_notice']);

if ($_SERVER['REQUEST_METHOD']==='POST') {
    verify_csrf();
    $id=(int)($_POST['product_id']??0);
    $quantity=max(1,min(99,(int)($_POST['quantity']??1)));
    $statement=$pdo->prepare('SELECT id,nama,stok FROM produk WHERE id=? AND aktif=1');
    $statement->execute([$id]);
    $product=$statement->fetch();
    if (!$product) $_SESSION['portal_notice']=['type'=>'danger','message'=>'Produk sudah tidak tersedia.'];
    elseif ((int)$product['stok']<1) $_SESSION['portal_notice']=['type'=>'danger','message'=>'Stok produk sedang habis.'];
    else {
        $cart[$id]=min((int)$product['stok'],($cart[$id]??0)+$quantity);
        $_SESSION['portal_notice']=['type'=>'success','message'=>'Produk ditambahkan ke keranjang.'];
    }
    $returnView=in_array($_POST['return_view']??'', ['katalog','detail'],true)?$_POST['return_view']:'katalog';
    $returnId=(int)($_POST['return_id']??0);
    legacy_redirect('portal-produk.php?view='.$returnView.($returnView==='detail'&&$returnId?'&id='.$returnId:''));
}

$search=is_string($_GET['q']??null)?trim($_GET['q']):'';
$categoryValue=$_GET['kategori']??0;
$categoryId=max(0,is_scalar($categoryValue)?(int)$categoryValue:0);
$sort=is_string($_GET['urut']??null)?$_GET['urut']:'newest';
if (!in_array($sort,['newest','price_asc','price_desc','name_asc'],true)) $sort='newest';
$categoryConditions=['p.aktif=1'];
$categoryParams=[];
if ($search!=='') {$categoryConditions[]='(p.nama LIKE ? OR p.kode LIKE ? OR p.deskripsi LIKE ?)';array_push($categoryParams,'%'.$search.'%','%'.$search.'%','%'.$search.'%');}
$categoryWhere=implode(' AND ',$categoryConditions);
$statement=$pdo->prepare("SELECT k.id,k.nama,COUNT(p.id) AS jumlah FROM kategori_produk k LEFT JOIN produk p ON p.kategori_id=k.id AND $categoryWhere WHERE k.nama NOT LIKE 'Arsip Kategori %' GROUP BY k.id,k.nama ORDER BY k.nama");
$statement->execute($categoryParams);
$categories=$statement->fetchAll();
$statement=$pdo->prepare("SELECT COUNT(*) FROM produk p WHERE $categoryWhere");
$statement->execute($categoryParams);
$allProductsCount=(int)$statement->fetchColumn();
$product=null;
$products=[];
$totalProducts=0;
$totalPages=1;
$pageValue=$_GET['hal']??1;
$currentPage=max(1,is_scalar($pageValue)?(int)$pageValue:1);
$pageSize=12;
$icon=static function(string $value): string {
    foreach (['beras'=>'🌾','padi'=>'🌾','pupuk'=>'🌱','benih'=>'🌱','pertanian'=>'🌱','sayur'=>'🥬','tomat'=>'🍅','cabai'=>'🌶️','bawang'=>'🧅','kentang'=>'🥔','buah'=>'🍎','jagung'=>'🌽','kedelai'=>'🫘','daging'=>'🥩','telur'=>'🥚','susu'=>'🥛','minum'=>'🥤','sabun'=>'🧼','bumbu'=>'🧄','rempah'=>'🧄','perkebunan'=>'🌿','sembako'=>'🛒','dapur'=>'🍳','rumah'=>'⌂'] as $keyword=>$symbol) {
        if (stripos($value,$keyword)!==false) return $symbol;
    }
    return '🧺';
};
if ($view==='detail') {
    $statement=$pdo->prepare("SELECT p.*,COALESCE(k.nama,'Produk lainnya') AS kategori,s.nama AS nama_pemasok FROM produk p LEFT JOIN kategori_produk k ON k.id=p.kategori_id LEFT JOIN pemasok s ON s.id=p.pemasok_id WHERE p.id=? AND p.aktif=1 LIMIT 1");
    $detailId=$_GET['id']??0;
    $statement->execute([is_scalar($detailId)?(int)$detailId:0]);
    $product=$statement->fetch()?:null;
    if (!$product) http_response_code(404);
} else {
    $where=['p.aktif=1'];
    $params=[];
    if ($categoryId) {$where[]='p.kategori_id=?';$params[]=$categoryId;}
    if ($search!=='') {$where[]='(p.nama LIKE ? OR p.kode LIKE ? OR p.deskripsi LIKE ?)';array_push($params,'%'.$search.'%','%'.$search.'%','%'.$search.'%');}
    $whereSql=implode(' AND ',$where);
    $statement=$pdo->prepare("SELECT COUNT(*) FROM produk p WHERE $whereSql");
    $statement->execute($params);
    $totalProducts=(int)$statement->fetchColumn();
    $totalPages=max(1,(int)ceil($totalProducts/$pageSize));
    $currentPage=min($currentPage,$totalPages);
    $orderBy=['newest'=>'p.created_at DESC,p.id DESC','price_asc'=>'p.harga_jual ASC,p.nama ASC','price_desc'=>'p.harga_jual DESC,p.nama ASC','name_asc'=>'p.nama ASC,p.id DESC'][$sort];
    $statement=$pdo->prepare("SELECT p.id,p.kode,p.nama,p.deskripsi,p.harga_jual,p.stok,p.satuan,p.image_path,p.is_featured,COALESCE(k.nama,'Produk lainnya') AS kategori FROM produk p LEFT JOIN kategori_produk k ON k.id=p.kategori_id WHERE $whereSql ORDER BY $orderBy LIMIT $pageSize OFFSET ".(($currentPage-1)*$pageSize));
    $statement->execute($params);
    $products=$statement->fetchAll();
}
$cartCount=array_sum($cart);
$title=$view==='detail'?'Detail Produk':'Marketplace Pangan';
$categoryLink=static function(?int $id) use ($view,$search,$sort): string {
    return 'portal-produk.php?'.http_build_query(['view'=>$view,'q'=>$search!==''?$search:null,'urut'=>$sort,'kategori'=>$id?:null]);
};
$clearFiltersUrl='portal-produk.php?'.http_build_query(['view'=>$view]);
?><!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title><?=e($title)?> - KOPERASI Digital</title><link href="assets/portal.css?v=<?=filemtime(dirname(__DIR__).'/public/assets/portal.css')?>" rel="stylesheet"></head><body class="storefront"><?php $activeMemberPage='catalog';$memberCartCount=$cartCount;$memberSearchQuery=$search;require __DIR__.'/app/views/member_navigation.php';?>
<main class="store-main"><?php if($notice):?><div class="store-notice notice-<?=e($notice['type'])?>" role="status"><?=e($notice['message'])?></div><?php endif;?>
<?php if($view==='detail'):?>
<?php if(!$product):?><section class="empty-catalog"><h1>Produk tidak ditemukan</h1><p>Produk mungkin sudah tidak tersedia.</p><a class="primary-button" href="portal-produk.php?view=katalog">Kembali ke katalog</a></section>
<?php else:?><nav class="breadcrumbs" aria-label="Breadcrumb"><a href="portal-anggota.php">Beranda</a><span aria-hidden="true">/</span><a href="portal-produk.php?view=katalog">Katalog</a><span aria-hidden="true">/</span><span aria-current="page"><?=e($product['nama'])?></span></nav><section class="product-detail-page"><div class="product-detail-image"><?php if($product['image_path']):?><img src="<?=e($product['image_path'])?>" alt="<?=e($product['nama'])?>"><?php else:?><span><?=$icon($product['nama'].' '.$product['kategori'])?></span><?php endif;?></div><div class="product-detail-copy"><span class="eyebrow"><?=e($product['kategori'])?> <span aria-hidden="true">·</span> <?=e($product['kode'])?></span><h1><?=e($product['nama'])?></h1><div class="product-detail-price"><?=rupiah($product['harga_jual'])?><small>/ <?=e($product['satuan'])?></small></div><span class="detail-stock <?=$product['stok']>0?'is-available':'is-empty'?>"><?=$product['stok']>0?'Stok tersedia · '.e($product['stok']).' '.e($product['satuan']):'Stok habis'?></span><?php if(!empty($product['nama_pemasok'])):?><p class="product-origin"><span aria-hidden="true">⌂</span> Pemasok lokal: <b><?=e($product['nama_pemasok'])?></b></p><?php endif;?><div class="product-description"><?=nl2br(e($product['deskripsi']?:'Produk kebutuhan masyarakat yang dikelola oleh koperasi.'))?></div><?php if((int)$product['stok']>0):?><form method="post" class="detail-cart-form"><input type="hidden" name="csrf" value="<?=e(legacy_csrf_token())?>"><input type="hidden" name="product_id" value="<?=$product['id']?>"><input type="hidden" name="return_view" value="detail"><input type="hidden" name="return_id" value="<?=$product['id']?>"><div class="detail-quantity-wrap"><span>Jumlah</span><div class="detail-quantity-control"><button type="button" data-quantity-step="-1" aria-label="Kurangi jumlah">−</button><input type="number" name="quantity" min="1" max="<?=min(99,(int)$product['stok'])?>" value="1" aria-label="Jumlah <?=e($product['nama'])?>"><button type="button" data-quantity-step="1" aria-label="Tambah jumlah">+</button></div></div><button class="primary-button detail-cart-button" type="submit"><span aria-hidden="true">＋</span><span>Tambah ke Keranjang</span></button></form><?php endif;?></div></section><?php endif;?>
<?php else:?><section class="listing-hero catalog-listing-hero"><span class="eyebrow">KOPERASI Digital · KATALOG</span><h1>Hasil tani dan kebutuhan pangan warga.</h1><p>Temukan beras, sayuran, buah, bumbu dapur, serta produk lokal yang tersedia di koperasi.</p><span class="listing-hero-count"><?=$totalProducts?> produk</span></section>
<form class="catalog-filters" method="get"><input type="hidden" name="view" value="<?=e($view)?>"><label class="filter-search"><span>Cari produk</span><input type="search" name="q" value="<?=e($search)?>" placeholder="Nama, kode, atau deskripsi"></label><label><span>Kategori</span><select name="kategori"><option value="0">Semua kategori</option><?php foreach($categories as $category):?><option value="<?=$category['id']?>" <?=$categoryId===(int)$category['id']?'selected':''?>><?=e($category['nama'])?> (<?=$category['jumlah']?>)</option><?php endforeach;?></select></label><label><span>Urutkan</span><select name="urut"><option value="newest" <?=$sort==='newest'?'selected':''?>>Produk terbaru</option><option value="price_asc" <?=$sort==='price_asc'?'selected':''?>>Harga terendah</option><option value="price_desc" <?=$sort==='price_desc'?'selected':''?>>Harga tertinggi</option><option value="name_asc" <?=$sort==='name_asc'?'selected':''?>>Nama A–Z</option></select></label><button class="filter-submit" type="submit"><span aria-hidden="true">⌕</span> Terapkan</button></form>
<nav class="catalog-quick-categories" aria-label="Filter kategori produk"><a class="<?=$categoryId===0?'is-active':''?>" href="<?=e($categoryLink(null))?>" <?=$categoryId===0?'aria-current="page"':''?>><span>Semua</span><small><?=$allProductsCount?></small></a><?php foreach($categories as $category):?><a class="<?=$categoryId===(int)$category['id']?'is-active':''?>" href="<?=e($categoryLink((int)$category['id']))?>" <?=$categoryId===(int)$category['id']?'aria-current="page"':''?>><span><?=$icon($category['nama'])?> <?=e($category['nama'])?></span><small><?=$category['jumlah']?></small></a><?php endforeach;?></nav>
<div class="catalog-results-heading"><span><b><?=$totalProducts?></b> produk ditemukan</span><span>Urutan: <b><?=e(['newest'=>'Terbaru','price_asc'=>'Harga terendah','price_desc'=>'Harga tertinggi','name_asc'=>'Nama A–Z'][$sort])?></b></span></div>
<?php if(!$products):?><div class="empty-catalog"><span aria-hidden="true">⌕</span><b>Produk belum tersedia</b><p>Coba ubah pencarian atau kategori untuk menemukan produk lain.</p><a class="catalog-reset-link" href="<?=e($clearFiltersUrl)?>">Hapus filter</a></div><?php else:?><div class="listing-grid"><?php foreach($products as $item):?><article class="listing-product-card"><a class="listing-product-image" href="portal-produk.php?view=detail&amp;id=<?=$item['id']?>" aria-label="Lihat detail <?=e($item['nama'])?>"><?php if($item['image_path']):?><img src="<?=e($item['image_path'])?>" alt="<?=e($item['nama'])?>" loading="lazy"><?php else:?><span><?=$icon($item['nama'].' '.$item['kategori'])?></span><?php endif;?></a><div class="listing-product-info"><span class="listing-category"><?=e($item['kategori'])?></span><h2><a href="portal-produk.php?view=detail&amp;id=<?=$item['id']?>"><?=e($item['nama'])?></a></h2><?php if(trim((string)($item['deskripsi']??''))!==''):?><p class="listing-description"><?=e($item['deskripsi'])?></p><?php endif;?><b class="listing-price"><?=rupiah($item['harga_jual'])?><small> / <?=e($item['satuan'])?></small></b><div class="listing-card-footer"><span class="listing-stock <?=$item['stok']>0?'is-available':'is-empty'?>"><?=$item['stok']>0?'Tersedia · '.e($item['stok']).' '.e($item['satuan']):'Stok habis'?></span></div><form method="post" class="listing-add-form"><input type="hidden" name="csrf" value="<?=e(legacy_csrf_token())?>"><input type="hidden" name="product_id" value="<?=$item['id']?>"><input type="hidden" name="quantity" value="1"><input type="hidden" name="return_view" value="<?=e($view)?>"><button class="listing-add-button" type="submit" <?=$item['stok']>0?'':'disabled'?>><?=$item['stok']>0?'<span aria-hidden="true">＋</span> Tambah ke keranjang':'Stok habis'?></button></form></div></article><?php endforeach;?></div><?php endif;?>
<?php if($totalPages>1):?><nav class="orders-pagination"><?php for($page=1;$page<=$totalPages;$page++):?><a href="?<?=e(http_build_query(['view'=>$view,'q'=>$search,'kategori'=>$categoryId?:null,'urut'=>$sort,'hal'=>$page]))?>" <?=$page===$currentPage?'aria-current="page"':''?>><?=$page?></a><?php endfor;?></nav><?php endif;?><?php endif;?>
<footer class="store-footer"><a class="store-brand" href="portal-anggota.php"><img src="assets/logo-kopdes.jpg" alt=""><span><b>KOPERASI</b><small>Digital</small></span></a><span>Belanja bersama, tumbuh bersama.</span><span class="footer-copy">© <?=date('Y')?> Koperasi Desa</span></footer></main><script>
document.addEventListener('DOMContentLoaded',function(){
 document.querySelectorAll('.detail-quantity-control').forEach(function(control){
  const input=control.querySelector('input');
  control.querySelectorAll('[data-quantity-step]').forEach(function(button){
   button.addEventListener('click',function(){
    const step=parseInt(button.dataset.quantityStep,10)||0;
    const min=parseInt(input.min,10)||1;
    const max=parseInt(input.max,10)||99;
    input.value=Math.max(min,Math.min(max,(parseInt(input.value,10)||min)+step));
   });
  });
 });
});
</script><script src="assets/app.js?v=<?=filemtime(dirname(__DIR__).'/public/assets/app.js')?>"></script></body></html>
