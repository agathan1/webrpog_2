<?php
require __DIR__.'/app/bootstrap.php';
$user=require_member();
$pdo=db();
$cartKey='cart_'.(int)$user['anggota_id'];
if (!isset($_SESSION[$cartKey]) || !is_array($_SESSION[$cartKey])) $_SESSION[$cartKey]=[];
$cart=&$_SESSION[$cartKey];
$notice=$_SESSION['portal_notice']??null;
unset($_SESSION['portal_notice']);

if ($_SERVER['REQUEST_METHOD']==='POST') {
    verify_csrf();
    $action=$_POST['action']??'';
    $productId=(int)($_POST['product_id']??0);
    if ($action==='cart_update') {
        $stockCheck=$pdo->prepare('SELECT stok FROM produk WHERE id=? AND aktif=1');
        foreach (($_POST['quantities']??[]) as $id=>$quantity) {
            $id=(int)$id;
            if (!isset($cart[$id])) continue;
            $quantity=(int)$quantity;
            if ($quantity<1) unset($cart[$id]);
            else {
                $stockCheck->execute([$id]);
                $availableStock=$stockCheck->fetchColumn();
                if ($availableStock===false || (int)$availableStock<1) unset($cart[$id]);
                else $cart[$id]=min(99,(int)$availableStock,$quantity);
            }
        }
        $_SESSION['portal_notice']=['type'=>'success','message'=>'Jumlah produk pada keranjang berhasil diperbarui.'];
        legacy_redirect('portal-checkout.php');
    }
    if ($action==='cart_remove' && isset($cart[$productId])) {
        unset($cart[$productId]);
        $_SESSION['portal_notice']=['type'=>'success','message'=>'Produk berhasil dihapus dari keranjang.'];
        legacy_redirect('portal-checkout.php');
    }
    if ($action==='checkout') {
        if (!$cart) {
            $_SESSION['portal_notice']=['type'=>'danger','message'=>'Keranjang masih kosong.'];
            legacy_redirect('portal-checkout.php');
        }
        try {
            $method=$_POST['metode_pengiriman']??'ambil';
            if (!in_array($method,['antar','ambil'],true)) throw new RuntimeException('Metode penerimaan tidak valid.');
            $deliveryFee=0.0;
            $addressId=null;
            $recipient='';$phone='';$address='';
            $latitude=0.0;$longitude=0.0;
            if ($method==='antar') {
                $recipient=trim((string)($_POST['nama_penerima']??''));
                $phone=trim((string)($_POST['nomor_telepon']??''));
                $address=trim((string)($_POST['alamat_lengkap']??''));
                $latitude=(float)($_POST['latitude']??0);
                $longitude=(float)($_POST['longitude']??0);
                if ($recipient===''||mb_strlen($recipient)>120||$phone===''||mb_strlen($phone)>25||$address===''||mb_strlen($address)>5000) {
                    throw new RuntimeException('Lengkapi nama penerima, nomor telepon, dan alamat lengkap.');
                }
                if (!is_finite($latitude)||!is_finite($longitude)||$latitude<-90||$latitude>90||$longitude<-180||$longitude>180||($latitude===0&&$longitude===0)) {
                    throw new RuntimeException('Tentukan titik lokasi rumah pada peta.');
                }
                $deliveryFee=(float)delivery_setting('biaya_pengiriman','0');
                if (!is_finite($deliveryFee)||$deliveryFee<0||$deliveryFee>9999999999999.99) throw new RuntimeException('Pengaturan biaya pengiriman tidak valid.');
            }
            $pdo->beginTransaction();
            $ids=array_map('intval',array_keys($cart));sort($ids);
            $placeholders=implode(',',array_fill(0,count($ids),'?'));
            $statement=$pdo->prepare("SELECT id,kode,nama,harga_jual,stok,satuan FROM produk WHERE aktif=1 AND id IN ($placeholders) ORDER BY id FOR UPDATE");
            $statement->execute($ids);$lockedProducts=$statement->fetchAll();
            if (count($lockedProducts)!==count($ids)) throw new RuntimeException('Produk tidak tersedia. Periksa kembali keranjang.');
            $subtotal=0.0;
            foreach ($lockedProducts as $product) {
                $quantity=(int)$cart[$product['id']];
                if ($quantity<1||$quantity>(int)$product['stok']) throw new RuntimeException('Stok '.$product['nama'].' tidak mencukupi.');
                $subtotal+=(float)$product['harga_jual']*$quantity;
            }
            $orderNumber='PSN-'.date('YmdHis').'-'.random_int(100,999);
            $total=$subtotal+$deliveryFee;
            $statement=$pdo->prepare("INSERT INTO pesanan(nomor_pesanan,anggota_id,total,subtotal_produk,biaya_pengiriman,status) VALUES(?,?,?,?,?, 'menunggu')");
            $statement->execute([$orderNumber,(int)$user['anggota_id'],$total,$subtotal,$deliveryFee]);
            $orderId=(int)$pdo->lastInsertId();
            $detail=$pdo->prepare('INSERT INTO detail_pesanan(pesanan_id,produk_id,kode_produk,nama_produk,jumlah,harga_satuan,subtotal) VALUES(?,?,?,?,?,?,?)');
            $reserve=$pdo->prepare('UPDATE produk SET stok=stok-? WHERE id=? AND stok>=?');
            foreach ($lockedProducts as $product) {
                $quantity=(int)$cart[$product['id']];
                $itemSubtotal=(float)$product['harga_jual']*$quantity;
                $detail->execute([$orderId,$product['id'],$product['kode'],$product['nama'],$quantity,$product['harga_jual'],$itemSubtotal]);
                $reserve->execute([$quantity,$product['id'],$quantity]);
                if ($reserve->rowCount()!==1) throw new RuntimeException('Stok berubah saat checkout. Silakan coba kembali.');
                record_stock_movement($pdo,(int)$product['id'],'keluar',$quantity,(int)$product['stok'],(int)$product['stok']-$quantity,'Pesanan baru '.$orderNumber,(int)$user['id'],$orderId);
            }
            if ($method==='antar') {
                $addressInsert=$pdo->prepare("INSERT INTO alamat_pengiriman(anggota_id,nama_penerima,nomor_telepon,alamat_lengkap,provinsi,kabupaten,kecamatan,desa,catatan,latitude,longitude) VALUES(?,?,?,?,?,?,?,?,?,?,?)");
                $addressInsert->execute([
                    (int)$user['anggota_id'],$recipient,$phone,$address,
                    trim((string)($_POST['provinsi']??'')) ?: null,
                    trim((string)($_POST['kabupaten']??'')) ?: null,
                    trim((string)($_POST['kecamatan']??'')) ?: null,
                    trim((string)($_POST['desa']??'')) ?: null,
                    trim((string)($_POST['catatan_kurir']??'')) ?: null,
                    $latitude,$longitude
                ]);
                $addressId=(int)$pdo->lastInsertId();
            }
            $deliveryInsert=$pdo->prepare("INSERT INTO pengiriman(pesanan_id,alamat_pengiriman_id,metode_pengiriman,status_pengiriman,biaya_pengiriman) VALUES(?,?,?,?,?)");
            $deliveryInsert->execute([$orderId,$addressId,$method,'menunggu_penugasan',$deliveryFee]);
            $deliveryId=(int)$pdo->lastInsertId();
            $pdo->prepare("INSERT INTO riwayat_pengiriman(pengiriman_id,status,keterangan) VALUES(?,'menunggu_penugasan','Pesanan dibuat, menunggu pemrosesan koperasi')")->execute([$deliveryId]);
            if ($method==='antar') assign_nearest_courier($pdo,$deliveryId);
            $pdo->commit();
            $cart=[];
            audit('PESANAN_DIBUAT',$orderNumber);
            $_SESSION['portal_notice']=['type'=>'success','message'=>'Pesanan '.$orderNumber.' berhasil dikirim.'];
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $_SESSION['portal_notice']=['type'=>'danger','message'=>$e instanceof RuntimeException?$e->getMessage():'Pesanan gagal disimpan. Silakan coba kembali.'];
            legacy_redirect('portal-checkout.php');
        }
        legacy_redirect('portal-pesanan.php');
    }
}

$member=$pdo->prepare("SELECT id,nama,alamat,no_hp FROM anggota WHERE id=? AND status='aktif' LIMIT 1");
$member->execute([(int)$user['anggota_id']]);$member=$member->fetch();
if (!$member) { logout_user(); throw new LegacyAbortException('Data anggota tidak aktif atau tidak ditemukan.', 403); }
$ids=array_map('intval',array_keys($cart));$cartProducts=[];$subtotal=0.0;
if ($ids) {
    $placeholders=implode(',',array_fill(0,count($ids),'?'));
    $statement=$pdo->prepare("SELECT id,kode,nama,harga_jual,stok,satuan,image_path FROM produk WHERE aktif=1 AND id IN ($placeholders)");
    $statement->execute($ids);
    foreach ($statement->fetchAll() as $item) {
        $quantity=min(99,(int)$item['stok'],(int)$cart[$item['id']]);
        if ($quantity<1) continue;
        $item['quantity']=$quantity;$item['subtotal']=$quantity*(float)$item['harga_jual'];
        $subtotal+=$item['subtotal'];$cartProducts[]=$item;
    }
}
$cartCount=array_sum($cart);
$deliveryFee=(float)delivery_setting('biaya_pengiriman','0');
$coopLat=(float)delivery_setting('latitude_koperasi','-6.2000000');
$coopLng=(float)delivery_setting('longitude_koperasi','106.8166667');
?><!doctype html>
<html lang="id">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Keranjang & Checkout - KOPERASI Digital</title>
<link rel="stylesheet" href="assets/portal.css?v=<?=filemtime(dirname(__DIR__).'/public/assets/portal.css')?>">
<link rel="stylesheet" href="assets/leaflet/leaflet.css">
<script src="assets/leaflet/leaflet.js"></script>
</head>
<body class="storefront checkout-storefront">
<?php $activeMemberPage='';$memberCartCount=$cartCount;$memberSearchView='katalog';require __DIR__.'/app/views/member_navigation.php';?>
<main class="store-main checkout-page">
<?php if($notice):?><div class="store-notice notice-<?=e($notice['type'])?>"><?=e($notice['message'])?></div><?php endif;?>
<nav class="checkout-breadcrumb"><a href="portal-anggota.php">Beranda</a><span>/</span><a href="portal-produk.php?view=katalog">Katalog</a><span>/</span><b>Keranjang</b></nav>
<header class="checkout-heading"><div><span class="eyebrow">KERANJANG ANGGOTA</span><h1>Keranjang Belanja</h1><p>Periksa produk dan pilih cara penerimaan pesanan.</p></div><span class="checkout-count"><?=$cartCount?> item</span></header>
<div class="checkout-page-grid">
<section class="checkout-cart-panel">
<?php if(!$cartProducts):?>
<div class="cart-empty"><span>&#x1F6D2;</span><b>Keranjang masih kosong</b><p>Pilih produk dari katalog koperasi.</p><a href="portal-produk.php?view=katalog">Lihat Katalog</a></div>
<?php else:?>
<form method="post" class="checkout-cart-form" id="cart-update-form">
<input type="hidden" name="csrf" value="<?=e(legacy_csrf_token())?>"><input type="hidden" name="action" value="cart_update">
<?php foreach($cartProducts as $item):?>
<article class="checkout-cart-row">
<?php if($item['image_path']):?><img src="<?=e($item['image_path'])?>" alt="<?=e($item['nama'])?>"><?php else:?><span class="checkout-product-placeholder">&#x1F6D2;</span><?php endif;?>
<div class="checkout-cart-name"><b><?=e($item['nama'])?></b><small><?=rupiah($item['harga_jual'])?> / <?=e($item['satuan'])?></small></div>
<label><span>Jumlah</span><input type="number" name="quantities[<?=$item['id']?>]" min="0" max="<?=min(99,(int)$item['stok'])?>" value="<?=$item['quantity']?>"></label>
<b class="checkout-item-total"><?=rupiah($item['subtotal'])?></b>
<button type="submit" form="remove-<?=$item['id']?>" class="checkout-remove" aria-label="Hapus <?=e($item['nama'])?>">&times;</button>
</article>
<?php endforeach;?>
<button type="submit" class="secondary-button">Perbarui Jumlah</button>
</form>
<?php foreach($cartProducts as $item):?><form method="post" id="remove-<?=$item['id']?>" class="hidden-form"><input type="hidden" name="csrf" value="<?=e(legacy_csrf_token())?>"><input type="hidden" name="action" value="cart_remove"><input type="hidden" name="product_id" value="<?=$item['id']?>"></form><?php endforeach;?>
<?php endif;?>
</section>
<aside class="checkout-summary-panel">
<h2>Ringkasan & Penerimaan</h2>
<form method="post" id="checkout-form">
<input type="hidden" name="csrf" value="<?=e(legacy_csrf_token())?>"><input type="hidden" name="action" value="checkout">
<fieldset class="delivery-method-choice">
<legend>Pilih metode penerimaan</legend>
<label><input type="radio" name="metode_pengiriman" value="ambil" checked><b>Ambil di Koperasi</b><small>Tanpa biaya pengiriman</small></label>
<label><input type="radio" name="metode_pengiriman" value="antar"><b>Antar ke Rumah</b><small>Kurir akan ditugaskan</small></label>
</fieldset>
<div id="delivery-address-fields" class="delivery-address-fields" hidden>
<label>Nama penerima<input name="nama_penerima" maxlength="120" value="<?=e($member['nama'])?>" required></label>
<label>Nomor telepon<input name="nomor_telepon" maxlength="25" value="<?=e($member['no_hp']??'')?>" required></label>
<label class="delivery-field-wide">Alamat lengkap<textarea name="alamat_lengkap" rows="2" required><?=e($member['alamat']??'')?></textarea></label>
<label>Provinsi<input name="provinsi" maxlength="80"></label><label>Kabupaten/Kota<input name="kabupaten" maxlength="80"></label>
<label>Kecamatan<input name="kecamatan" maxlength="80"></label><label>Desa/Kelurahan<input name="desa" maxlength="80"></label>
<label class="delivery-field-wide">Catatan untuk kurir<textarea name="catatan_kurir" rows="2"></textarea></label>
<div class="delivery-map-wide"><span class="delivery-map-label">Cari dan tentukan titik rumah</span><div class="delivery-map-search"><input id="delivery-map-search-input" type="text" placeholder="Cari alamat..." aria-label="Cari lokasi"><button id="delivery-map-search-button" type="button">Cari</button></div><div id="checkout-map" class="delivery-map"></div></div>
<input type="hidden" id="latitude" name="latitude" value="0"><input type="hidden" id="longitude" name="longitude" value="0">
</div>
</form>
<div class="summary-line"><span>Subtotal</span><b><?=rupiah($subtotal)?></b></div>
<div class="summary-line"><span>Biaya pengiriman</span><b id="delivery-fee"><?=rupiah(0)?></b></div>
<div class="summary-line total-line"><span>Total</span><b id="delivery-total"><?=rupiah($subtotal)?></b></div>
<button type="submit" form="checkout-form" class="primary-button checkout-submit" <?=$cartProducts?'':'disabled'?>>Kirim Pesanan <span>&rarr;</span></button>
</aside>
</div>
</main>
<script>
(function(){
 const subtotal=<?=(float)$subtotal?>,fee=<?=(float)$deliveryFee?>,coopLat=<?=(float)$coopLat?>,coopLng=<?=(float)$coopLng?>;
 const format=new Intl.NumberFormat('id-ID',{style:'currency',currency:'IDR',maximumFractionDigits:0});
 const fields=document.getElementById('delivery-address-fields'),feeEl=document.getElementById('delivery-fee'),totalEl=document.getElementById('delivery-total');
 let map,marker;
 document.querySelectorAll('[name="metode_pengiriman"]').forEach(function(radio){radio.addEventListener('change',function(){
  const antar=this.value==='antar';fields.hidden=!antar;feeEl.textContent=format.format(antar?fee:0);totalEl.textContent=format.format(subtotal+(antar?fee:0));
  if(antar)setTimeout(initMap,100);
 });});
 function initMap(){
  if(!window.L){document.getElementById('checkout-map').textContent='Peta tidak dapat dimuat.';return;}
  if(map){setTimeout(function(){map.invalidateSize(true)},50);return;}
  map=L.map('checkout-map').setView([coopLat,coopLng],14);
  L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png',{attribution:'&copy; OpenStreetMap'}).addTo(map);
  marker=L.marker([coopLat,coopLng],{draggable:true,autoPan:true}).addTo(map);
  function point(lat,lng){document.getElementById('latitude').value=lat.toFixed(7);document.getElementById('longitude').value=lng.toFixed(7);}
  point(coopLat,coopLng);marker.on('dragend',function(){const p=marker.getLatLng();point(p.lat,p.lng)});map.on('click',function(e){marker.setLatLng(e.latlng);point(e.latlng.lat,e.latlng.lng)});
  setTimeout(function(){map.invalidateSize(true)},80);setTimeout(function(){map.invalidateSize(true)},300);
  const input=document.getElementById('delivery-map-search-input'),button=document.getElementById('delivery-map-search-button');
  function search(){const q=input.value.trim();if(!q){input.focus();return;}button.disabled=true;
   fetch('https://nominatim.openstreetmap.org/search?format=json&limit=1&countrycodes=id&q='+encodeURIComponent(q),{headers:{'Accept-Language':'id'}})
   .then(function(r){if(!r.ok)throw 0;return r.json()}).then(function(r){if(!r.length){alert('Lokasi tidak ditemukan. Geser pin atau klik peta secara manual.');return;}const lat=parseFloat(r[0].lat),lng=parseFloat(r[0].lon);marker.setLatLng([lat,lng]);map.setView([lat,lng],17);point(lat,lng)})
   .catch(function(){alert('Pencarian lokasi tidak dapat dijangkau.');}).finally(function(){button.disabled=false});
  }
  button.addEventListener('click',search);input.addEventListener('keydown',function(e){if(e.key==='Enter'){e.preventDefault();search()}});
  window.addEventListener('resize',function(){setTimeout(function(){map.invalidateSize(true)},80)});
 }
})();
</script>
</body>
</html>
