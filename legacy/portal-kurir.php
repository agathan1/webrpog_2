<?php
require __DIR__.'/app/bootstrap.php';
$courier=require_courier();
$pdo=db();
$courierId=(int)$courier['id'];

$profile=$pdo->prepare('SELECT * FROM kurir_profile WHERE user_id=?');
$profile->execute([$courierId]);
$courierProfile=$profile->fetch();
if (!$courierProfile) {
    $pdo->prepare('INSERT INTO kurir_profile(user_id,aktif,tersedia) VALUES(?,1,1)')->execute([$courierId]);
    $profile->execute([$courierId]);
    $courierProfile=$profile->fetch();
}

if ($_SERVER['REQUEST_METHOD']==='POST') {
    verify_csrf();
    $action=$_POST['action']??'';
    if ($action==='profile') {
        $available=isset($_POST['tersedia'])?(int)$_POST['tersedia']:0;
        $phone=trim((string)($_POST['nomor_telepon']??''));
        if (mb_strlen($phone)>25) $_SESSION['portal_notice']=['type'=>'danger','message'=>'Nomor telepon terlalu panjang.'];
        else {
            $activeTask=$pdo->prepare("SELECT COUNT(*) FROM pengiriman WHERE kurir_id=? AND status_pengiriman IN ('kurir_ditemukan','menuju_koperasi','sedang_diantar')");
            $activeTask->execute([$courierId]);
            if ((int)$activeTask->fetchColumn()>0) $available=0;
            $pdo->prepare("UPDATE kurir_profile SET tersedia=?,nomor_telepon=?,updated_at=NOW() WHERE user_id=?")
                ->execute([$available,$phone?:null,$courierId]);
            $_SESSION['portal_notice']=['type'=>'success','message'=>'Profil ketersediaan kurir diperbarui.'];
        }
        legacy_redirect('portal-kurir.php');
    }
    if ($action==='gps_update') {
        $lat=(float)($_POST['latitude']??0);
        $lng=(float)($_POST['longitude']??0);
        $accuracy=(float)($_POST['accuracy']??0);
        if (!is_finite($lat)||!is_finite($lng)||$lat<-90||$lat>90||$lng<-180||$lng>180||($lat===0&&$lng===0)) {
            http_response_code(422);
            header('Content-Type: application/json');
            echo json_encode(['success'=>false,'message'=>'Koordinat GPS tidak valid']);
            return;
        }
        $deliveryId=(int)($_POST['pengiriman_id']??0);
        $check=$pdo->prepare("SELECT id FROM pengiriman WHERE id=? AND kurir_id=? AND status_pengiriman IN ('kurir_ditemukan','menuju_koperasi','sedang_diantar')");
        $check->execute([$deliveryId,$courierId]);
        if (!$check->fetchColumn()) {
            http_response_code(403);
            header('Content-Type: application/json');
            echo json_encode(['success'=>false,'message'=>'Pengiriman tidak aktif untuk kurir ini']);
            return;
        }
        $pdo->beginTransaction();
        $pdo->prepare("UPDATE kurir_profile SET latitude=?,longitude=?,gps_updated_at=NOW(),tersedia=0,updated_at=NOW() WHERE user_id=?")
            ->execute([$lat,$lng,$courierId]);
        $pdo->prepare("INSERT INTO lokasi_kurir(kurir_id,latitude,longitude,akurasi_meter,pengiriman_id) VALUES(?,?,?,?,?)")
            ->execute([$courierId,$lat,$lng,$accuracy>0?$accuracy:null,$deliveryId]);
        $pdo->commit();
        header('Content-Type: application/json');
        echo json_encode(['success'=>true,'updated_at'=>date('c')]);
        return;
    }
    if (in_array($action,['start','arrive'],true)) {
        $deliveryId=(int)($_POST['pengiriman_id']??0);
        try {
            $pdo->beginTransaction();
            $delivery=$pdo->prepare('SELECT * FROM pengiriman WHERE id=? AND kurir_id=? FOR UPDATE');
            $delivery->execute([$deliveryId,$courierId]);
            $row=$delivery->fetch();
            if (!$row) throw new RuntimeException('Tugas pengiriman tidak ditemukan.');
            if ($action==='start') {
                if (!in_array($row['status_pengiriman'],['kurir_ditemukan','menuju_koperasi'],true)) throw new RuntimeException('Pengiriman sudah dimulai atau selesai.');
                $next='sedang_diantar';
                $keterangan='Kurir mulai menjalankan pengiriman';
                $pdo->prepare("UPDATE pengiriman SET status_pengiriman=?,waktu_mulai=COALESCE(waktu_mulai,NOW()),updated_at=NOW() WHERE id=?")->execute([$next,$deliveryId]);
            } else {
                if ($row['status_pengiriman']!=='sedang_diantar') throw new RuntimeException('Mulai pengiriman terlebih dahulu sebelum menandai telah sampai.');
                $next='telah_sampai';
                $keterangan='Pesanan telah sampai di alamat penerima';
                $pdo->prepare("UPDATE pengiriman SET status_pengiriman=?,waktu_selesai=NOW(),updated_at=NOW() WHERE id=?")->execute([$next,$deliveryId]);
                $pdo->prepare('UPDATE kurir_profile SET tersedia=1,updated_at=NOW() WHERE user_id=?')->execute([$courierId]);
            }
            $pdo->prepare("INSERT INTO riwayat_pengiriman(pengiriman_id,status,keterangan,user_id) VALUES(?,?,?,?)")
                ->execute([$deliveryId,$next,$keterangan,$courierId]);
            $pdo->commit();
            audit('STATUS_PENGIRIMAN',$row['pesanan_id'].' '.$next);
            $_SESSION['portal_notice']=['type'=>'success','message'=>$action==='start'?'Pengiriman dimulai. GPS akan diperbarui selama tugas aktif.':'Pesanan telah ditandai sampai dan Anda kembali tersedia.'];
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $_SESSION['portal_notice']=['type'=>'danger','message'=>$e instanceof RuntimeException?$e->getMessage():'Status pengiriman gagal diperbarui.'];
        }
        legacy_redirect('portal-kurir.php');
    }
}

$active=$pdo->prepare("SELECT pg.*,p.nomor_pesanan,p.anggota_id,a.nama_penerima,a.nomor_telepon,a.alamat_lengkap,a.provinsi,a.kabupaten,a.kecamatan,a.desa,a.catatan,a.latitude,a.longitude
FROM pengiriman pg JOIN pesanan p ON p.id=pg.pesanan_id JOIN alamat_pengiriman a ON a.id=pg.alamat_pengiriman_id
WHERE pg.kurir_id=? AND pg.status_pengiriman IN ('kurir_ditemukan','menuju_koperasi','sedang_diantar') ORDER BY pg.updated_at DESC");
$active->execute([$courierId]);
$activeDeliveries=$active->fetchAll();

$history=$pdo->prepare("SELECT pg.*,p.nomor_pesanan,a.nama_penerima,a.alamat_lengkap
FROM pengiriman pg JOIN pesanan p ON p.id=pg.pesanan_id LEFT JOIN alamat_pengiriman a ON a.id=pg.alamat_pengiriman_id
WHERE pg.kurir_id=? AND pg.status_pengiriman='telah_sampai' ORDER BY pg.waktu_selesai DESC LIMIT 30");
$history->execute([$courierId]);
$historyDeliveries=$history->fetchAll();

$completedToday=(int)$pdo->query("SELECT COUNT(*) FROM pengiriman WHERE kurir_id=".$courierId." AND status_pengiriman='telah_sampai' AND DATE(waktu_selesai)=CURDATE()")->fetchColumn();
$completedTotal=count($historyDeliveries);

$activeItems=[];
if ($activeDeliveries) {
    $pesananIds=array_values(array_unique(array_map(static fn($delivery)=>(int)$delivery['pesanan_id'],$activeDeliveries)));
    $placeholders=implode(',',array_fill(0,count($pesananIds),'?'));
    $itemStatement=$pdo->prepare("SELECT d.pesanan_id,d.nama_produk,d.jumlah,d.harga_satuan,d.subtotal,p.satuan,p.image_path
        FROM detail_pesanan d LEFT JOIN produk p ON p.id=d.produk_id
        WHERE d.pesanan_id IN ($placeholders) ORDER BY d.id");
    $itemStatement->execute($pesananIds);
    foreach ($itemStatement->fetchAll() as $item) $activeItems[(int)$item['pesanan_id']][]=$item;
}
$notice=$_SESSION['portal_notice']??null;
unset($_SESSION['portal_notice']);
?><!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Dashboard Kurir - KOPERASI Digital</title>
    <link rel="stylesheet" href="assets/portal.css?v=<?=filemtime(dirname(__DIR__).'/public/assets/portal.css')?>">
    <link rel="stylesheet" href="assets/leaflet/leaflet.css">
    <script src="assets/leaflet/leaflet.js"></script>
    <style>
      body.courier-page{margin:0;background:#f5f6f5;color:#252c33;font-family:"DM Sans","Segoe UI",Arial,sans-serif}
      .courier-header{position:sticky;top:0;z-index:1000;display:flex;align-items:center;justify-content:space-between;height:74px;padding:0 24px;background:linear-gradient(110deg,#a90f27,#c81735);color:#fff;box-shadow:0 5px 18px #8d102421}
      .courier-brand{display:flex;align-items:center;gap:11px}.courier-brand-mark{width:38px;height:38px;display:grid;place-items:center;border-radius:11px;background:#ffffffd9;color:#b3102a;font-weight:900}.courier-brand b{display:block;letter-spacing:.04em}.courier-brand small{display:block;margin-top:3px;color:#ffe0e5}
      .courier-header a{padding:9px 13px;border:1px solid #ffffff70;border-radius:999px;color:#fff;text-decoration:none;font-size:.78rem;font-weight:800}
      .courier-main{width:min(1120px,100%);margin:auto;padding:24px}
      .courier-welcome{display:flex;align-items:end;justify-content:space-between;gap:18px;margin-bottom:18px}.courier-welcome h1{margin:5px 0 4px;font-size:1.7rem}.courier-welcome p{margin:0;color:#747d79;font-size:.82rem}.courier-welcome .eyebrow{color:#b3102a;font-size:.64rem;font-weight:900;letter-spacing:.13em}
      .courier-metrics{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:12px;margin-bottom:16px}.courier-metric{min-height:92px;padding:15px;border:1px solid #e6e9e6;border-radius:14px;background:#fff}.courier-metric small{display:block;margin-bottom:9px;color:#7b8580;font-size:.67rem;font-weight:800}.courier-metric b{font-size:1.25rem}.courier-metric .metric-status.available{color:#27764a}.courier-metric .metric-status.busy{color:#b3102a}
      .courier-layout{display:grid;grid-template-columns:minmax(0,1.55fr) 300px;gap:16px;align-items:start}.courier-column{min-width:0}.courier-card{margin-bottom:14px;padding:16px;border:1px solid #e6e9e6;border-radius:14px;background:#fff}.courier-card h2{margin:0 0 5px;font-size:1rem}.courier-card p{margin:4px 0;color:#66706a;font-size:.78rem}
      .courier-task-head{display:flex;align-items:flex-start;justify-content:space-between;gap:12px;margin-bottom:12px}.courier-task-head h2{font-size:1.05rem}.courier-status-badge{flex-shrink:0;padding:6px 9px;border-radius:999px;background:#fff2e9;color:#a85a24;font-size:.65rem;font-weight:900}.courier-status-badge.sedang-diantar{background:#edf3ff;color:#426c9f}.courier-status-badge.menuju-koperasi{background:#fff7df;color:#9a7730}
      .courier-stepper{display:grid;grid-template-columns:repeat(3,1fr);margin-bottom:14px}.courier-stepper span{position:relative;padding-top:9px;color:#a0a6a2;font-size:.62rem;text-align:center}.courier-stepper span:before{content:"";position:absolute;top:0;left:50%;width:8px;height:8px;border:2px solid #dfe5df;border-radius:50%;background:#fff;transform:translateX(-50%)}.courier-stepper span:after{content:"";position:absolute;top:3px;left:-50%;width:100%;height:2px;background:#edf0ed}.courier-stepper span:first-child:after{display:none}.courier-stepper span.done,.courier-stepper span.current{color:#35443a;font-weight:800}.courier-stepper span.done:before{border-color:#4d8d63;background:#4d8d63}.courier-stepper span.done:after,.courier-stepper span.current:after{background:#82b190}.courier-stepper span.current:before{border-color:#b3102a;background:#fff;box-shadow:0 0 0 3px #f6dde2}
      .courier-info-grid{display:grid;grid-template-columns:minmax(0,1fr) minmax(260px,.9fr);gap:12px}.courier-address{padding:12px;border-radius:11px;background:#fafbfa}.courier-address p{line-height:1.55}.courier-map{position:relative;z-index:0;isolation:isolate;contain:layout paint;width:100%;height:210px;border:1px solid #e3e7e3;border-radius:11px;overflow:hidden;background:#eef1ed}.courier-map .leaflet-container{width:100%!important;height:100%!important;overflow:hidden}
      .courier-products{margin-top:12px;border-top:1px solid #edf0ed}.courier-product{display:grid;grid-template-columns:42px minmax(0,1fr) auto;align-items:center;gap:9px;padding:9px 0;border-bottom:1px solid #f1f2f1}.courier-product img,.courier-product-placeholder{width:42px;height:42px;display:grid;place-items:center;border-radius:8px;background:#f4f6f3;object-fit:contain}.courier-product-placeholder{font-size:1.2rem}.courier-product b{font-size:.72rem}.courier-product small{color:#7b8580;font-size:.64rem}.courier-product strong{font-size:.72rem}
      .courier-actions{display:flex;flex-wrap:wrap;gap:8px;margin-top:12px}.courier-actions button,.courier-actions a{min-height:42px;display:inline-flex;align-items:center;justify-content:center;padding:0 14px;border:0;border-radius:9px;background:#b3102a;color:#fff;text-decoration:none;font-size:.74rem;font-weight:900;cursor:pointer}.courier-actions .secondary{border:1px solid #dfc4c8;background:#fff;color:#9e1b30}.courier-actions .whatsapp{background:#247a48}
      .courier-profile{position:sticky;top:90px}.courier-profile h2{margin:0 0 13px;font-size:.95rem}.courier-profile label{display:grid;gap:6px;margin-bottom:10px;color:#69736f;font-size:.68rem;font-weight:800}.courier-profile input,.courier-profile select{width:100%;min-height:40px;padding:8px;border:1px solid #dde3de;border-radius:8px;background:#fff;font-size:.75rem}.courier-profile button{width:100%;min-height:42px;border:0;border-radius:9px;background:#b3102a;color:#fff;font-size:.75rem;font-weight:900}.gps-row{display:flex;align-items:center;justify-content:space-between;gap:8px;margin-top:11px;padding-top:11px;border-top:1px solid #edf0ed;font-size:.68rem}.gps-row button{width:auto;min-height:36px;padding:0 10px;background:#fff;border:1px solid #dec2c6;color:#a90f27}
      .courier-history{display:grid;gap:8px}.courier-history article{padding:12px;border:1px solid #edf0ed;border-radius:10px;background:#fff;font-size:.76rem}.courier-history article>div{display:flex;justify-content:space-between;gap:8px}.courier-history small{display:block;margin-top:5px;color:#7b8580;font-size:.66rem}
      .courier-notice{margin-bottom:12px;padding:11px;border-radius:9px;background:#edf7ef;color:#257244}.courier-notice.danger{background:#fff0f2;color:#a90f27}
      @media(max-width:900px){.courier-layout{grid-template-columns:1fr}.courier-profile{position:static}.courier-metrics{grid-template-columns:repeat(2,minmax(0,1fr))}.courier-info-grid{grid-template-columns:1fr}.courier-map{height:240px}}
      @media(max-width:560px){.courier-header{height:64px;padding:0 12px}.courier-brand-mark{display:none}.courier-main{padding:14px 10px}.courier-welcome h1{font-size:1.35rem}.courier-metrics{grid-template-columns:1fr 1fr;gap:8px}.courier-metric{min-height:82px;padding:12px}.courier-info-grid{grid-template-columns:minmax(0,1fr)}.courier-map{height:210px}.courier-task-head{align-items:center}.courier-stepper{gap:2px}.courier-actions button,.courier-actions a{flex:1}}
    </style>
</head>
<body class="courier-page">
<header class="courier-header">
  <div class="courier-brand"><span class="courier-brand-mark">KD</span><div><b>KOPERASI Digital</b><small>Dashboard Kurir · <?=e($courier['nama'])?></small></div></div>
  <a href="index.php?page=logout&amp;portal=kurir">Keluar</a>
</header>
<main class="courier-main">
<?php if($notice):?><div class="courier-notice <?=e($notice['type']==='danger'?'danger':'')?>"><?=e($notice['message'])?></div><?php endif;?>
<div class="courier-welcome">
  <div><span class="eyebrow">OPERASIONAL PENGIRIMAN</span><h1>Halo, <?=e($courier['nama'])?></h1><p>Pantau tugas, perbarui posisi, dan selesaikan pengiriman pesanan.</p></div>
</div>
<div class="courier-metrics">
  <div class="courier-metric"><small>Status Kurir</small><b class="metric-status <?=$courierProfile['tersedia']?'available':'busy'?>"><?=$courierProfile['tersedia']?'Tersedia':'Sedang Bertugas'?></b></div>
  <div class="courier-metric"><small>Tugas Aktif</small><b><?=count($activeDeliveries)?></b></div>
  <div class="courier-metric"><small>Selesai Hari Ini</small><b><?=$completedToday?></b></div>
  <div class="courier-metric"><small>Lokasi GPS</small><b style="font-size:.78rem"><?=empty($courierProfile['gps_updated_at'])?'Belum tersedia':e(date('d M H:i',strtotime($courierProfile['gps_updated_at'])))?></b></div>
</div>
<div class="courier-layout">
  <div class="courier-column">
    <h2 style="font-size:1.05rem;margin:4px 0 10px">Tugas Aktif</h2>
    <?php if(!$activeDeliveries):?><div class="courier-card"><h2>Belum ada tugas aktif</h2><p>Pesanan baru akan muncul setelah admin atau sistem menugaskan Anda.</p></div><?php endif;?>
    <?php foreach($activeDeliveries as $delivery):
      $statusClass=$delivery['status_pengiriman'];
      $statusLabel=str_replace('_',' ',ucfirst($delivery['status_pengiriman']));
      $isStarted=in_array($delivery['status_pengiriman'],['sedang_diantar','menuju_koperasi'],true);
      $isArrived=$delivery['status_pengiriman']==='sedang_diantar';
      $phoneDigits=preg_replace('/[^0-9]/','',(string)$delivery['nomor_telepon']);
      if ($phoneDigits && str_starts_with($phoneDigits,'0')) $phoneDigits='62'.substr($phoneDigits,1);
    ?>
    <article class="courier-card" data-pengiriman="<?= (int)$delivery['id']?>" data-status="<?=e($delivery['status_pengiriman'])?>" data-lat="<?=e((string)$delivery['latitude'])?>" data-lng="<?=e((string)$delivery['longitude'])?>">
      <div class="courier-task-head"><div><span style="color:#7b8580;font-size:.66rem;font-weight:800"><?=e($delivery['nomor_pesanan'])?></span><h2><?=e($delivery['nama_penerima'])?></h2></div><span class="courier-status-badge <?=e($statusClass)?>"><?=e($statusLabel)?></span></div>
      <div class="courier-stepper">
        <span class="done">Ditugaskan</span>
        <span class="<?=$isStarted?'done':'current'?>">Dalam Perjalanan</span>
        <span class="<?=$delivery['status_pengiriman']==='telah_sampai'?'done':''?>">Telah Sampai</span>
      </div>
      <div class="courier-info-grid">
        <div class="courier-address">
          <p><b>Nomor pesanan</b><br><?=e($delivery['nomor_pesanan'])?></p>
          <p><b>Penerima</b><br><?=e($delivery['nama_penerima'])?> · <?=e($delivery['nomor_telepon'])?></p>
          <p><b>Alamat tujuan</b><br><?=e($delivery['alamat_lengkap'])?><?=e($delivery['desa']?(', '.$delivery['desa']):'')?><?=e($delivery['kabupaten']?(', '.$delivery['kabupaten']):'')?></p>
          <?php if(trim((string)$delivery['catatan'])!== ''):?><p><b>Catatan</b><br><?=e($delivery['catatan'])?></p><?php endif;?>
        </div>
        <div class="courier-map" id="courier-map-<?= (int)$delivery['id']?>" aria-label="Peta tujuan <?=e($delivery['nama_penerima'])?>"></div>
      </div>
      <?php if(!empty($activeItems[(int)$delivery['pesanan_id']])):?><div class="courier-products">
      <?php foreach($activeItems[(int)$delivery['pesanan_id']] as $item):
        $subtotal=(float)$item['subtotal'];
      ?><div class="courier-product">
        <?php if(!empty($item['image_path'])):?><img src="<?=e($item['image_path'])?>" alt="<?=e($item['nama_produk'])?>"><?php else:?><span class="courier-product-placeholder">🛍️</span><?php endif;?>
        <div><b><?=e($item['nama_produk'])?></b><br><small><?= (int)$item['jumlah']?> <?=e($item['satuan']?:'pcs')?> × <?=rupiah($item['harga_satuan'])?></small></div>
        <strong><?=rupiah($subtotal)?></strong>
      </div><?php endforeach;?>
      </div><?php endif;?>
      <div class="courier-actions">
        <?php if(in_array($delivery['status_pengiriman'],['kurir_ditemukan','menuju_koperasi'],true)):?>
        <form method="post"><input type="hidden" name="csrf" value="<?=e(legacy_csrf_token())?>"><input type="hidden" name="action" value="start"><input type="hidden" name="pengiriman_id" value="<?= (int)$delivery['id']?>"><button type="submit">Mulai Pengiriman</button></form>
        <?php elseif($delivery['status_pengiriman']==='sedang_diantar'):?>
        <form method="post"><input type="hidden" name="csrf" value="<?=e(legacy_csrf_token())?>"><input type="hidden" name="action" value="arrive"><input type="hidden" name="pengiriman_id" value="<?= (int)$delivery['id']?>"><button type="submit">Pesanan Telah Sampai</button></form>
        <?php endif;?>
        <?php if($phoneDigits):?><a class="whatsapp" href="https://wa.me/<?=e($phoneDigits)?>" target="_blank" rel="noopener">Hubungi Penerima</a><?php endif;?>
        <?php if((float)$delivery['latitude']&& (float)$delivery['longitude']):?><a class="secondary" target="_blank" rel="noopener" href="https://www.google.com/maps/dir/?api=1&amp;destination=<?=e((string)$delivery['latitude'])?>,<?=e((string)$delivery['longitude'])?>">Buka Navigasi</a><?php endif;?>
      </div>
    </article>
    <?php endforeach;?>
  </div>
  <aside>
    <form method="post" class="courier-card courier-profile">
      <input type="hidden" name="csrf" value="<?=e(legacy_csrf_token())?>"><input type="hidden" name="action" value="profile">
      <h2>Profil & Ketersediaan</h2>
      <label>Nomor telepon kurir<input name="nomor_telepon" value="<?=e($courierProfile['nomor_telepon']??'')?>" maxlength="25" placeholder="Contoh: 0812..."></label>
      <label>Status ketersediaan<select name="tersedia"><option value="1" <?=$courierProfile['tersedia']?'selected':''?>>Tersedia</option><option value="0" <?=$courierProfile['tersedia']?'':'selected'?>>Tidak tersedia</option></select></label>
      <button type="submit">Simpan Profil</button>
      <div class="gps-row"><span id="gps-status"><?=empty($courierProfile['gps_updated_at'])?'GPS belum diperbarui':'GPS diperbarui '.e(date('H:i',strtotime($courierProfile['gps_updated_at'])))?></span><button type="button" id="gps-refresh">Perbarui GPS</button></div>
    </form>
    <div class="courier-card">
      <h2>Riwayat Pengiriman</h2>
      <div class="courier-history">
      <?php if(!$historyDeliveries):?><article>Belum ada riwayat pengiriman selesai.</article><?php endif;?>
      <?php foreach($historyDeliveries as $delivery):?><article><div><b><?=e($delivery['nomor_pesanan'])?></b><span style="color:#27764a;font-size:.62rem;font-weight:800">SELESAI</span></div><small><?=e($delivery['nama_penerima']??'-')?> · <?=e(date('d M Y H:i',strtotime($delivery['waktu_selesai'])))?></small></article><?php endforeach;?>
      </div>
    </div>
  </aside>
</div>
</main>
<script>
(function(){
  document.querySelectorAll('.courier-card[data-pengiriman]').forEach(function(card){
    if(!window.L)return;
    const lat=parseFloat(card.dataset.lat),lng=parseFloat(card.dataset.lng);
    if(!isFinite(lat)||!isFinite(lng)||lat===0&&lng===0)return;
    const mapElement=document.getElementById('courier-map-'+card.dataset.pengiriman);
    if(!mapElement)return;
    const map=L.map(mapElement).setView([lat,lng],15);
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png',{attribution:'&copy; OpenStreetMap'}).addTo(map);
    L.marker([lat,lng]).addTo(map).bindPopup('Lokasi tujuan');
    setTimeout(function(){map.invalidateSize(true)},80);
  });

  const active=document.querySelector('[data-status="sedang_diantar"]');
  const refresh=document.getElementById('gps-refresh');
  const gpsStatus=document.getElementById('gps-status');
  let interval=null;

  function updateGps(){
    if(!active||!navigator.geolocation)return;
    navigator.geolocation.getCurrentPosition(function(pos){
      const fields={
        csrf:'<?=e(legacy_csrf_token())?>',
        action:'gps_update',
        pengiriman_id:active.dataset.pengiriman,
        latitude:String(pos.coords.latitude),
        longitude:String(pos.coords.longitude),
        accuracy:String(pos.coords.accuracy||0)
      };
      fetch(location.href,{
        method:'POST',
        body:new URLSearchParams(fields),
        headers:{'X-Requested-With':'XMLHttpRequest'}
      }).then(function(response){return response.json();}).then(function(result){
        if(!result.success)throw new Error(result.message||'GPS gagal diperbarui');
        if(gpsStatus)gpsStatus.textContent='GPS diperbarui sekarang';
      }).catch(function(error){
        if(gpsStatus)gpsStatus.textContent='GPS gagal: '+error.message;
      });
    },function(error){
      if(gpsStatus)gpsStatus.textContent='GPS tidak tersedia';
      console.warn('GPS tidak tersedia: '+error.message);
    },{enableHighAccuracy:true,timeout:15000,maximumAge:5000});
  }

  if(refresh)refresh.addEventListener('click',updateGps);
  if(active){
    updateGps();
    interval=setInterval(updateGps,12000);
  }
  window.addEventListener('beforeunload',function(){if(interval)clearInterval(interval);});
})();
</script>
</body>
</html>
