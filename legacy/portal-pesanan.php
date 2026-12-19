<?php
require __DIR__.'/app/bootstrap.php';
$user=require_member();
$pdo=db();
$statement=$pdo->prepare('SELECT id,nomor_anggota,nama FROM anggota WHERE id=? AND status=\'aktif\'');
$statement->execute([(int)$user['anggota_id']]);
$member=$statement->fetch();
if (!$member) { logout_user(); throw new LegacyAbortException('Data anggota tidak aktif atau tidak ditemukan. Hubungi admin koperasi.', 403); }
$cart=$_SESSION['cart_'.(int)$member['id']]??[];
$cartCount=is_array($cart)?array_sum($cart):0;
$reasonColumn=db_has_column('pesanan','alasan_tolak')?',alasan_tolak':",NULL AS alasan_tolak";
$statement=$pdo->prepare('SELECT id,nomor_pesanan,total,status,penjualan_id,created_at'.$reasonColumn.' FROM pesanan WHERE anggota_id=? ORDER BY created_at DESC,id DESC LIMIT 100');
$statement->execute([(int)$member['id']]);
$orders=$statement->fetchAll();
$deliveries=[];
if (db_has_table('pengiriman')&&db_has_table('alamat_pengiriman')) {
    $orderIds=array_column($orders,'id');
    if ($orderIds) {
        $placeholders=implode(',',array_fill(0,count($orderIds),'?'));
        $shipmentStatement=$pdo->prepare("SELECT pg.*,a.nama_penerima,a.nomor_telepon,a.alamat_lengkap,a.provinsi,a.kabupaten,a.kecamatan,a.desa,a.catatan,a.latitude,a.longitude,u.nama AS nama_kurir,cp.nomor_telepon AS telepon_kurir,cp.latitude AS kurir_latitude,cp.longitude AS kurir_longitude,cp.gps_updated_at
FROM pengiriman pg
LEFT JOIN alamat_pengiriman a ON a.id=pg.alamat_pengiriman_id
LEFT JOIN users u ON u.id=pg.kurir_id
LEFT JOIN kurir_profile cp ON cp.user_id=pg.kurir_id
WHERE pg.pesanan_id IN ($placeholders)");
        $shipmentStatement->execute($orderIds);
        foreach($shipmentStatement->fetchAll() as $shipment) $deliveries[$shipment['pesanan_id']]=$shipment;
    }
}
$orderCounts=['menunggu'=>0,'diproses'=>0,'selesai'=>0,'ditolak'=>0];
foreach ($orders as $order) {
    if (isset($orderCounts[$order['status']])) $orderCounts[$order['status']]++;
}
$details=[];
if ($orders) {
    $ids=array_column($orders,'id');
    $placeholders=implode(',',array_fill(0,count($ids),'?'));
    $statement=$pdo->prepare("SELECT d.pesanan_id,d.nama_produk,d.jumlah,d.subtotal,p.image_path,p.satuan FROM detail_pesanan d LEFT JOIN produk p ON p.id=d.produk_id WHERE d.pesanan_id IN ($placeholders) ORDER BY d.id");
    $statement->execute($ids);
    foreach ($statement->fetchAll() as $item) $details[$item['pesanan_id']][]=$item;
}
$notice=$_SESSION['portal_notice']??null;
unset($_SESSION['portal_notice']);
$totalAll=count($orders);
$totalNominalAll=0;
$totalActiveNominal=0;
foreach ($orders as $order) {
    $totalNominalAll += (float)$order['total'];
    if (in_array($order['status'], ['menunggu', 'diproses'], true)) {
        $totalActiveNominal += (float)$order['total'];
    }
}
$activeOrdersCount = ($orderCounts['menunggu'] ?? 0) + ($orderCounts['diproses'] ?? 0);
$initialStatus=$_GET['status']??'all';
if (!in_array($initialStatus,['all','menunggu','diproses','selesai','ditolak'],true)) $initialStatus='all';
?><!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Pesanan Saya - KOPERASI Digital</title>
    <link href="assets/portal.css?v=<?=filemtime(dirname(__DIR__).'/public/assets/portal.css')?>" rel="stylesheet">
    <link rel="stylesheet" href="assets/leaflet/leaflet.css">
    <script src="assets/leaflet/leaflet.js"></script>
</head>
<body class="storefront orders-storefront">
<?php
$activeMemberPage='orders';
$memberCartCount=$cartCount;
require __DIR__.'/app/views/member_navigation.php';
?>

<main class="store-main">
    <?php if($notice):?>
        <div class="store-notice notice-<?=e($notice['type'])?>" role="status"><?=e($notice['message'])?></div>
    <?php endif;?>

    <section class="orders-page">
        <header class="orders-clean-heading">
            <div>
                <h1>Pesanan Saya</h1>
                <p>Lihat status dan riwayat belanja Anda.</p>
            </div>
        </header>

        <!-- 1. Breadcrumb & Operational Bar -->
        <div class="orders-top-ribbon">
            <nav class="orders-breadcrumb" aria-label="Breadcrumb">
                <a href="portal-anggota.php" class="breadcrumb-link">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="m3 9 9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/></svg>
                    <span>Portal Anggota</span>
                </a>
                <span class="breadcrumb-sep">/</span>
                <span class="breadcrumb-current">Pesanan & Pengambilan</span>
            </nav>
            <div class="orders-loket-status">
                <span class="live-dot pulse"></span>
                <span>Loket Koperasi: <strong>Buka Pengambilan</strong> (08:00 - 15:00 WIB)</span>
            </div>
        </div>

        <!-- 2. Executive Hero Desk -->
        <div class="orders-hero-desk">
            <div class="desk-left-col">
                <div class="desk-eyebrow">
                    <span class="desk-badge">LAYANAN LOGISTIK DESA</span>
                    <span class="desk-member-tag">Anggota #<?=e($member['nomor_anggota'])?> &bull; <?=e($member['nama'])?></span>
                </div>
                <h1 class="desk-title">
                    Pesanan & Belanja Pangan
                    <span class="desk-count-pill"><?=$totalAll?> Riwayat</span>
                </h1>
                <p class="desk-subtitle">
                    Pantau alur verifikasi pesanan kebutuhan pangan pokok Anda secara transparan. Tunjukkan nomor pesanan kepada petugas loket untuk proses serah terima dan pembayaran tunai atau saldo.
                </p>
                <div class="desk-meta-strip">
                    <span class="meta-item">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"/><circle cx="12" cy="10" r="3"/></svg>
                        Pengambilan di Loket Kantor Koperasi Desa
                    </span>
                    <span class="meta-item">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
                        Verifikasi otomatis & penahanan stok
                    </span>
                </div>
            </div>

            <div class="desk-right-actions">
                <a href="portal-produk.php?view=katalog" class="desk-cta-primary">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><circle cx="9" cy="21" r="1"/><circle cx="20" cy="21" r="1"/><path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"/></svg>
                    <span>+ Belanja Pangan Baru</span>
                </a>
                <a href="portal-checkout.php" class="desk-cta-secondary">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M6 2 3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4z"/><line x1="3" y1="6" x2="21" y2="6"/><path d="M16 10a4 4 0 0 1-8 0"/></svg>
                    <span>Keranjang Belanja</span>
                    <?php if($cartCount > 0): ?>
                        <strong class="cart-pill-count"><?=$cartCount?></strong>
                    <?php endif; ?>
                </a>
            </div>
        </div>

        <!-- 3. Telemetry Metric Deck -->
        <div class="orders-telemetry-deck" aria-label="Status Ringkasan Pesanan">
            <div class="telemetry-card <?=$initialStatus==='all'?'is-active':''?>" data-status-target="all" role="button" tabindex="0" title="Klik untuk menampilkan semua pesanan">
                <div class="telemetry-top">
                    <span class="telemetry-icon icon-all">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/><polyline points="10 9 9 9 8 9"/></svg>
                    </span>
                    <span class="telemetry-tag">SEMUA RIWAYAT</span>
                </div>
                <div class="telemetry-value-wrap">
                    <b class="telemetry-value"><?=$totalAll?></b>
                    <span class="telemetry-unit">Pesanan</span>
                </div>
                <div class="telemetry-footer">
                    <span>Total Belanja: <strong><?=rupiah($totalNominalAll)?></strong></span>
                </div>
            </div>

            <div class="telemetry-card card-amber <?=$initialStatus==='menunggu'?'is-active':''?>" data-status-target="menunggu" role="button" tabindex="0" title="Klik untuk menampilkan pesanan menunggu konfirmasi">
                <div class="telemetry-top">
                    <span class="telemetry-icon icon-amber">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
                    </span>
                    <span class="telemetry-tag">MENUNGGU KONFIRMASI</span>
                </div>
                <div class="telemetry-value-wrap">
                    <b class="telemetry-value"><?=$orderCounts['menunggu']?></b>
                    <span class="telemetry-unit">Pesanan</span>
                </div>
                <div class="telemetry-footer">
                    <span>Petugas loket memverifikasi stok</span>
                </div>
            </div>

            <div class="telemetry-card card-blue <?=$initialStatus==='diproses'?'is-active':''?>" data-status-target="diproses" role="button" tabindex="0" title="Klik untuk menampilkan pesanan sedang disiapkan">
                <div class="telemetry-top">
                    <span class="telemetry-icon icon-blue">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/><polyline points="3.27 6.96 12 12.01 20.73 6.96"/><line x1="12" y1="22.08" x2="12" y2="12"/></svg>
                    </span>
                    <span class="telemetry-tag">SEDANG DISIAPKAN</span>
                </div>
                <div class="telemetry-value-wrap">
                    <b class="telemetry-value"><?=$orderCounts['diproses']?></b>
                    <span class="telemetry-unit">Pesanan</span>
                </div>
                <div class="telemetry-footer">
                    <span>Dikemas rapi di kantor koperasi</span>
                </div>
            </div>

            <div class="telemetry-card card-green <?=$initialStatus==='selesai'?'is-active':''?>" data-status-target="selesai" role="button" tabindex="0" title="Klik untuk menampilkan pesanan selesai diambil">
                <div class="telemetry-top">
                    <span class="telemetry-icon icon-green">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
                    </span>
                    <span class="telemetry-tag">SELESAI DIAMBIL</span>
                </div>
                <div class="telemetry-value-wrap">
                    <b class="telemetry-value"><?=$orderCounts['selesai']?></b>
                    <span class="telemetry-unit">Pesanan</span>
                </div>
                <div class="telemetry-footer">
                    <span>Telah diserahkan ke anggota</span>
                </div>
            </div>
        </div>

        <!-- 4. Interactive Filter & Live Search Toolbar -->
        <div class="orders-toolbar-dock">
            <div class="orders-segmented-track" role="tablist" aria-label="Filter status pesanan">
                <button type="button" class="order-pill-filter <?=$initialStatus==='all'?'is-active':''?>" data-pill-filter="all">
                    <span>Semua Pesanan</span>
                    <span class="pill-badge"><?=$totalAll?></span>
                </button>
                <button type="button" class="order-pill-filter <?=$initialStatus==='menunggu'?'is-active':''?>" data-pill-filter="menunggu">
                    <span class="filter-indicator ind-amber"></span>
                    <span>Menunggu</span>
                    <span class="pill-badge"><?=$orderCounts['menunggu']?></span>
                </button>
                <button type="button" class="order-pill-filter <?=$initialStatus==='diproses'?'is-active':''?>" data-pill-filter="diproses">
                    <span class="filter-indicator ind-blue"></span>
                    <span>Sedang Dikemas</span>
                    <span class="pill-badge"><?=$orderCounts['diproses']?></span>
                </button>
                <button type="button" class="order-pill-filter <?=$initialStatus==='selesai'?'is-active':''?>" data-pill-filter="selesai">
                    <span class="filter-indicator ind-green"></span>
                    <span>Selesai</span>
                    <span class="pill-badge"><?=$orderCounts['selesai']?></span>
                </button>
                <?php if($orderCounts['ditolak']>0):?>
                    <button type="button" class="order-pill-filter <?=$initialStatus==='ditolak'?'is-active':''?>" data-pill-filter="ditolak">
                        <span class="filter-indicator ind-red"></span>
                        <span>Dibatalkan</span>
                        <span class="pill-badge"><?=$orderCounts['ditolak']?></span>
                    </button>
                <?php endif;?>
            </div>

            <label class="orders-date-filter">
                <span>Filter tanggal</span>
                <select id="orderDateFilter" aria-label="Filter pesanan berdasarkan tanggal">
                    <option value="all">Semua tanggal</option>
                    <option value="month">Bulan ini</option>
                    <option value="90days">90 hari terakhir</option>
                    <option value="year">Tahun ini</option>
                </select>
            </label>
        </div>

        <!-- 5. Section Heading Summary -->
        <div class="orders-section-heading">
            <div class="heading-left">
                <h2>Daftar pesanan</h2>
                <span class="heading-sub">Riwayat belanja Anda di koperasi</span>
            </div>
            <span class="heading-count-badge" id="orderCountBadge"><?=$totalAll?> pesanan tercatat</span>
        </div>

        <!-- 6. Empty State (Bila Belum Ada Pesanan) -->
        <?php if(!$orders):?>
            <div class="orders-empty-state">
                <span class="empty-icon-wrap" aria-hidden="true">
                    <svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M6 2 3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4z"/><line x1="3" y1="6" x2="21" y2="6"/><path d="M16 10a4 4 0 0 1-8 0"/></svg>
                </span>
                <h2>Belum Ada Riwayat Pesanan</h2>
                <p>Pesanan produk pangan lokal yang Anda pesan ke koperasi akan muncul di sini secara terperinci, mulai dari status konfirmasi ketersediaan hingga siap diambil di loket kasir kantor koperasi desa.</p>
                <a class="secondary-button" href="portal-produk.php?view=katalog">
                    <span>Mulai Belanja Pangan</span>
                    <span aria-hidden="true">&rarr;</span>
                </a>
            </div>
        <?php else:?>
            <!-- Empty state untuk hasil filter pencarian tidak ditemukan -->
            <div class="orders-empty-state" id="orderFilterEmptyState" style="display:none;margin-bottom:20px;">
                <span class="empty-icon-wrap" aria-hidden="true">
                    <svg width="36" height="36" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                </span>
                <h2>Pesanan Tidak Ditemukan</h2>
                <p>Tidak ada pesanan yang sesuai dengan filter yang dipilih.</p>
                <button type="button" class="secondary-button" id="btnResetFilter">
                    <span>Tampilkan Semua Pesanan</span>
                </button>
            </div>

            <!-- Daftar Kartu Pesanan -->
            <div class="order-list" id="orderList">
                <?php foreach($orders as $order):?>
                    <article class="order-card" data-order-status="<?=e($order['status'])?>" data-order-date="<?=e(date('Y-m-d',strtotime($order['created_at'])))?>">
                        <!-- Header Kartu -->
                        <div class="order-heading">
                            <div class="order-reference">
                                <span class="order-reference-icon" aria-hidden="true">
                                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/><polyline points="3.27 6.96 12 12.01 20.73 6.96"/><line x1="12" y1="22.08" x2="12" y2="12"/></svg>
                                </span>
                                <div>
                                    <div class="order-code-box">
                                        <b><?=e($order['nomor_pesanan'])?></b>
                                        <button type="button" class="copy-pill" data-copy-text="<?=e($order['nomor_pesanan'])?>" title="Salin nomor pesanan">
                                            <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="9" y="9" width="13" height="13" rx="2" ry="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/></svg>
                                            <span>Salin</span>
                                        </button>
                                    </div>
                                    <time datetime="<?=e(date('c',strtotime($order['created_at'])))?>">
                                        <?=e(date('d M Y · H:i',strtotime($order['created_at'])))?> WIB
                                    </time>
                                </div>
                            </div>
                            <span class="order-status status-<?=e($order['status'])?>">
                                <i aria-hidden="true"></i>
                                <?php
                                $statusLabels = [
                                    'menunggu' => 'Menunggu Konfirmasi',
                                    'diproses' => 'Sedang Dikemas',
                                    'selesai' => 'Selesai',
                                    'ditolak' => 'Dibatalkan'
                                ];
                                echo e($statusLabels[$order['status']] ?? ucfirst($order['status']));
                                ?>
                            </span>
                        </div>

                        <?php $delivery=$deliveries[$order['id']]??null;?>
                        <?php if($delivery):?>
                            <div class="member-delivery-tracking" data-delivery-id="<?= (int)$delivery['id']?>">
                                <div class="delivery-tracking-info">
                                    <span><b>Metode:</b> <?=e($delivery['metode_pengiriman']==='antar'?'Antar ke Rumah':'Ambil di Koperasi')?></span>
                                    <?php if($delivery['metode_pengiriman']==='antar'):?>
                                        <span><b>Status pengiriman:</b> <?=e(str_replace('_',' ',ucfirst($delivery['status_pengiriman'])))?></span>
                                        <?php if(!empty($delivery['nama_kurir'])):?><span><b>Kurir:</b> <?=e($delivery['nama_kurir'])?><?=!empty($delivery['telepon_kurir'])?' · '.e($delivery['telepon_kurir']):''?></span><?php endif;?>
                                        <span><b>Tujuan:</b> <?=e($delivery['alamat_lengkap'])?><?=e($delivery['desa']?(', '.$delivery['desa']):'')?></span>
                                        <?php if(!empty($delivery['gps_updated_at'])):?><span><b>Lokasi diperbarui:</b> <?=e(date('d M Y H:i:s',strtotime($delivery['gps_updated_at'])))?> WIB</span><?php endif;?>
                                    <?php endif;?>
                                </div>
                                <?php if($delivery['metode_pengiriman']==='antar'&&$delivery['latitude']&&$delivery['longitude']):?>
                                    <div class="delivery-tracking-map" data-lat="<?=e($delivery['latitude'])?>" data-lng="<?=e($delivery['longitude'])?>" data-courier-lat="<?=e($delivery['kurir_latitude']??'')?>" data-courier-lng="<?=e($delivery['kurir_longitude']??'')?>"></div>
                                <?php endif;?>
                            </div>
                        <?php endif;?>

                        <!-- Stepper Timeline (Jika bukan ditolak) -->
                        <?php if($order['status']!=='ditolak'):?>
                            <?php
                            $isDiajukan = true;
                            $isDisiapkan = in_array($order['status'], ['diproses', 'selesai'], true);
                            $isSelesai = $order['status'] === 'selesai';
                            ?>
                            <div class="order-progress" aria-label="Status Pesanan: <?=e(ucfirst($order['status']))?>">
                                <span class="is-done">
                                    <i aria-hidden="true">✓</i>
                                    <small>1. Diajukan</small>
                                </span>
                                <span class="<?=$isDisiapkan?'is-done':($order['status']==='menunggu'?'is-current-step':'')?>">
                                    <i aria-hidden="true"><?=$isDisiapkan?'✓':'2'?></i>
                                    <small>2. Disiapkan</small>
                                </span>
                                <span class="<?=$isSelesai?'is-done':($order['status']==='diproses'?'is-current-step':'')?>">
                                    <i aria-hidden="true"><?=$isSelesai?'✓':'3'?></i>
                                    <small>3. Siap Diambil</small>
                                </span>
                            </div>
                        <?php endif;?>

                        <?php if($order['status']==='ditolak'&&trim((string)($order['alasan_tolak']??''))!==''):?>
                            <p class="order-reject-reason" style="margin:8px 0;padding:8px 12px;border-radius:8px;background:#fff0f2;color:#8a1a2b;font-size:.82rem">Alasan dari koperasi: <?=e($order['alasan_tolak'])?></p>
                        <?php endif;?>
                        <!-- Rincian Produk -->
                        <ul class="order-items">
                            <?php foreach($details[$order['id']]??[] as $item):?>
                                <li class="order-item-row">
                                    <div class="order-item-main">
                                        <div class="order-item-thumb">
                                            <?php if(!empty($item['image_path'])):?>
                                                <img src="<?=e($item['image_path'])?>" alt="<?=e($item['nama_produk'])?>" loading="lazy">
                                            <?php else:?>
                                                <span class="order-item-placeholder" aria-hidden="true">🛍️</span>
                                            <?php endif;?>
                                        </div>
                                        <div class="order-item-copy">
                                            <b class="order-item-name"><?=e($item['nama_produk'])?></b>
                                            <small class="order-item-meta"><?=e($item['jumlah'])?> <?=e($item['satuan']?:'item')?> × <?=rupiah($item['subtotal']/max(1,(int)$item['jumlah']))?></small>
                                        </div>
                                    </div>
                                    <strong class="order-item-subtotal"><?=rupiah($item['subtotal'])?></strong>
                                </li>
                            <?php endforeach;?>
                        </ul>

                        <!-- Footer Kartu & Total Tagihan -->
                        <div class="order-card-footer">
                            <small class="order-hint">
                                <?php if($order['status']==='menunggu'):?>
                                    <svg class="hint-svg hint-amber" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
                                    <span>Pesanan sedang diverifikasi pengurus koperasi. Stok barang telah ditahan untuk Anda.</span>
                                <?php elseif($order['status']==='diproses'):?>
                                    <svg class="hint-svg hint-blue" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/></svg>
                                    <span>Pesanan sedang dikemas. Silakan kunjungi kantor koperasi desa untuk pengambilan dan pembayaran.</span>
                                <?php elseif($order['status']==='selesai'):?>
                                    <svg class="hint-svg hint-green" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
                                    <span>Pesanan telah diselesaikan<?php if($order['penjualan_id']):?> (Transaksi Kasir #<?=e($order['penjualan_id'])?>)<?php endif;?>. Terima kasih atas partisipasi Anda.</span>
                                <?php else:?>
                                    <svg class="hint-svg hint-red" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
                                    <span>Pesanan tidak dapat dipenuhi oleh koperasi; stok barang telah dikembalikan ke persediaan.</span>
                                <?php endif;?>
                            </small>
                            <div class="order-total">
                                <small>Total Tagihan:</small>
                                <b><?=rupiah($order['total'])?></b>
                            </div>
                        </div>
                    </article>
                <?php endforeach;?>
            </div>
        <?php endif;?>
    </section>

    <!-- Footer -->
    <footer class="store-footer">
        <a class="store-brand" href="portal-anggota.php">
            <img src="assets/logo-kopdes.jpg" alt="Logo KOPDES">
            <span>
                <b>KOPERASI Digital</b>
                <small>PORTAL PESANAN ANGGOTA</small>
            </span>
        </a>
        <span>Belanja bersama petani desa, tumbuh bersama koperasi.</span>
        <span class="footer-copy">© <?=date('Y')?> Koperasi Desa Mandiri</span>
    </footer>
</main>

<script src="assets/app.js?v=<?=filemtime(dirname(__DIR__).'/public/assets/app.js')?>"></script>
<script>
document.addEventListener('DOMContentLoaded', function() {
    if (window.L) {
        document.querySelectorAll('.delivery-tracking-map').forEach(function(el){
            const lat=parseFloat(el.dataset.lat),lng=parseFloat(el.dataset.lng);
            if(!isFinite(lat)||!isFinite(lng)||lat===0&&lng===0)return;
            const map=L.map(el).setView([lat,lng],14);
            L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png',{attribution:'&copy; OpenStreetMap'}).addTo(map);
            L.marker([lat,lng],{title:'Lokasi penerima'}).addTo(map).bindPopup('Lokasi penerima');
            const courierLat=parseFloat(el.dataset.courierLat),courierLng=parseFloat(el.dataset.courierLng);
            if(isFinite(courierLat)&&isFinite(courierLng)&&courierLat!==0&&courierLng!==0){
                const courier=L.marker([courierLat,courierLng],{title:'Lokasi kurir'}).addTo(map).bindPopup('Posisi kurir terbaru');
                const group=new L.featureGroup([L.marker([lat,lng]),courier]);
                map.fitBounds(group.getBounds().pad(.25));
            }
            setTimeout(function(){map.invalidateSize(true)},80);
            setTimeout(function(){map.invalidateSize(true)},300);
        });
    }
    const activeDelivery=document.querySelector('.member-delivery-tracking');
    if(activeDelivery){setInterval(function(){location.reload();},30000);}
    const cards = document.querySelectorAll('.order-card');
    const pillFilters = document.querySelectorAll('.order-pill-filter');
    const dateFilter = document.getElementById('orderDateFilter');
    const emptyState = document.getElementById('orderFilterEmptyState');
    const countBadge = document.getElementById('orderCountBadge');
    const btnReset = document.getElementById('btnResetFilter');

    let currentStatus = '<?=e($initialStatus)?>';

    function applyFilter() {
        let visibleCount = 0;
        const range = dateFilter ? dateFilter.value : 'all';
        const today = new Date();
        today.setHours(23, 59, 59, 999);
        let startDate = null;
        if (range === 'month') {
            startDate = new Date(today.getFullYear(), today.getMonth(), 1);
        } else if (range === '90days') {
            startDate = new Date(today.getFullYear(), today.getMonth(), today.getDate() - 90);
        } else if (range === 'year') {
            startDate = new Date(today.getFullYear(), 0, 1);
        }

        cards.forEach(function(card) {
            const status = card.getAttribute('data-order-status') || '';
            const dateParts = (card.getAttribute('data-order-date') || '').split('-');
            const orderDate = dateParts.length === 3
                ? new Date(Number(dateParts[0]), Number(dateParts[1]) - 1, Number(dateParts[2]))
                : null;
            const matchStatus = (currentStatus === 'all') || (status === currentStatus);
            const matchDate = !startDate || (orderDate && orderDate >= startDate && orderDate <= today);

            if (matchStatus && matchDate) {
                card.style.display = '';
                visibleCount++;
            } else {
                card.style.display = 'none';
            }
        });

        if (countBadge) {
            countBadge.textContent = visibleCount + ' pesanan ditampilkan';
        }

        if (emptyState) {
            emptyState.style.display = (visibleCount === 0 && cards.length > 0) ? 'grid' : 'none';
        }
    }

    function setStatus(status) {
        currentStatus = status;
        pillFilters.forEach(function(p) {
            const target = p.getAttribute('data-pill-filter');
            p.classList.toggle('is-active', target === status);
        });

        applyFilter();
    }

    pillFilters.forEach(function(pill) {
        pill.addEventListener('click', function() {
            const target = pill.getAttribute('data-pill-filter') || 'all';
            setStatus(target);
        });
    });

    if (dateFilter) dateFilter.addEventListener('change', applyFilter);

    if (btnReset) {
        btnReset.addEventListener('click', function() {
            if (dateFilter) dateFilter.value = 'all';
            setStatus('all');
        });
    }

    applyFilter();

    // One-click copy for order numbers with smooth animation
    document.querySelectorAll('[data-copy-text]').forEach(function(btn) {
        btn.addEventListener('click', function(e) {
            e.stopPropagation();
            const text = btn.getAttribute('data-copy-text');
            const spanText = btn.querySelector('span');

            function showSuccess() {
                if (spanText) {
                    const original = spanText.textContent;
                    spanText.textContent = 'Tersalin!';
                    btn.classList.add('is-copied');
                    setTimeout(function() {
                        spanText.textContent = original;
                        btn.classList.remove('is-copied');
                    }, 1800);
                }
            }

            if (navigator.clipboard && text) {
                navigator.clipboard.writeText(text).then(showSuccess).catch(function() {
                    prompt('Salin nomor pesanan:', text);
                });
            } else if (text) {
                prompt('Salin nomor pesanan:', text);
            }
        });
    });

});
</script>
</body>
</html>