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
    if ($action==='cart_add') {
        $quantity=max(1,min(99,(int)($_POST['quantity']??1)));
        $statement=$pdo->prepare("SELECT id,nama,stok FROM produk WHERE id=? AND aktif=1");
        $statement->execute([$productId]);
        $product=$statement->fetch();
        if (!$product) $_SESSION['portal_notice']=['type'=>'danger','message'=>'Produk sudah tidak tersedia.'];
        elseif ((int)$product['stok']<1) $_SESSION['portal_notice']=['type'=>'danger','message'=>'Stok produk sedang habis.'];
        else {
            $cart[$productId]=min((int)$product['stok'],($cart[$productId]??0)+$quantity);
            $_SESSION['portal_notice']=['type'=>'success','message'=>'Produk berhasil ditambahkan ke keranjang belanja.'];
        }
        legacy_redirect('portal-checkout.php');
    }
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
        $_SESSION['portal_notice']=['type'=>'success','message'=>'Keranjang berhasil diperbarui sesuai stok tersedia.'];
        legacy_redirect('portal-checkout.php');
    }
    if ($action==='cart_remove' && isset($cart[$productId])) {
        unset($cart[$productId]);
        $_SESSION['portal_notice']=['type'=>'success','message'=>'Produk dihapus dari keranjang.'];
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
            if ($method==='antar') {
                $recipient=trim((string)($_POST['nama_penerima']??''));
                $phone=trim((string)($_POST['nomor_telepon']??''));
                $address=trim((string)($_POST['alamat_lengkap']??''));
                $latitude=(float)($_POST['latitude']??0);
                $longitude=(float)($_POST['longitude']??0);
                if ($recipient===''||mb_strlen($recipient)>120||$phone===''||mb_strlen($phone)>25||$address===''||mb_strlen($address)>5000) {
                    throw new RuntimeException('Lengkapi nama penerima, nomor telepon, dan alamat lengkap untuk Antar ke Rumah.');
                }
                if (!is_finite($latitude)||!is_finite($longitude)||$latitude<-90||$latitude>90||$longitude<-180||$longitude>180||($latitude===0.0&&$longitude===0.0)) {
                    throw new RuntimeException('Tentukan titik lokasi rumah pada peta.');
                }
                $fee=(float)delivery_setting('biaya_pengiriman','0');
                if (!is_finite($fee)||$fee<0||$fee>9999999999999.99) throw new RuntimeException('Pengaturan biaya pengiriman tidak valid.');
                $deliveryFee=$fee;
            }
            $pdo->beginTransaction();
            $ids=array_map('intval',array_keys($cart));
            sort($ids);
            $placeholders=implode(',',array_fill(0,count($ids),'?'));
            $statement=$pdo->prepare("SELECT id,kode,nama,harga_jual,stok,satuan FROM produk WHERE aktif=1 AND id IN ($placeholders) ORDER BY id FOR UPDATE");
            $statement->execute($ids);
            $lockedProducts=$statement->fetchAll();
            if (count($lockedProducts)!==count($ids)) throw new RuntimeException('Ada produk di keranjang yang sudah tidak tersedia. Periksa kembali keranjang.');
            $total=0;
            foreach ($lockedProducts as $product) {
                $quantity=(int)$cart[$product['id']];
                if ($quantity<1 || $quantity>(int)$product['stok']) throw new RuntimeException('Stok '.$product['nama'].' tidak mencukupi. Perbarui jumlah pesanan.');
                $total+=(float)$product['harga_jual']*$quantity;
            }
            $orderNumber='PSN-'.date('YmdHis').'-'.random_int(100,999);
            $grandTotal=$total+$deliveryFee;
            $statement=$pdo->prepare("INSERT INTO pesanan(nomor_pesanan,anggota_id,total,subtotal_produk,biaya_pengiriman,status) VALUES(?,?,?,?,?, 'menunggu')");
            $statement->execute([$orderNumber,(int)$user['anggota_id'],$grandTotal,$total,$deliveryFee]);
            $orderId=(int)$pdo->lastInsertId();
            $detail=$pdo->prepare('INSERT INTO detail_pesanan(pesanan_id,produk_id,kode_produk,nama_produk,jumlah,harga_satuan,subtotal) VALUES(?,?,?,?,?,?,?)');
            $reserve=$pdo->prepare('UPDATE produk SET stok=stok-? WHERE id=? AND stok>=?');
            foreach ($lockedProducts as $product) {
                $quantity=(int)$cart[$product['id']];
                $subtotal=(float)$product['harga_jual']*$quantity;
                $detail->execute([$orderId,$product['id'],$product['kode'],$product['nama'],$quantity,$product['harga_jual'],$subtotal]);
                $reserve->execute([$quantity,$product['id'],$quantity]);
                if ($reserve->rowCount()!==1) throw new RuntimeException('Stok berubah saat checkout. Silakan coba kembali.');
                record_stock_movement($pdo,(int)$product['id'],'keluar',$quantity,(int)$product['stok'],(int)$product['stok']-$quantity,'Disiapkan untuk pesanan '.$orderNumber,(int)$user['id'],$orderId);
            }
            if ($method==='antar') {
                $address=$pdo->prepare("INSERT INTO alamat_pengiriman(anggota_id,nama_penerima,nomor_telepon,alamat_lengkap,provinsi,kabupaten,kecamatan,desa,catatan,latitude,longitude) VALUES(?,?,?,?,?,?,?,?,?,?,?)");
                $address->execute([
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
            $delivery=$pdo->prepare("INSERT INTO pengiriman(pesanan_id,alamat_pengiriman_id,metode_pengiriman,status_pengiriman,biaya_pengiriman) VALUES(?,?,?,?,?)");
            $deliveryStatus='menunggu_penugasan';
            $delivery->execute([$orderId,$addressId,$method,$deliveryStatus,$deliveryFee]);
            $deliveryId=(int)$pdo->lastInsertId();
            $pdo->prepare("INSERT INTO riwayat_pengiriman(pengiriman_id,status,keterangan) VALUES(?,'menunggu_penugasan','Pesanan dibuat, menunggu pemrosesan koperasi')")
                ->execute([$deliveryId]);
            if ($method==='antar') {
                assign_nearest_courier($pdo,$deliveryId);
            }
            $pdo->commit();
            $cart=[];
            audit('PESANAN_DIBUAT',$orderNumber);
            $_SESSION['portal_notice']=['type'=>'success','message'=>'Pesanan '.$orderNumber.' berhasil dikirim dan menunggu konfirmasi koperasi. Pengambilan serta pembayaran dilakukan sesuai arahan koperasi.'];
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            if (!$e instanceof RuntimeException) error_log('Member checkout failed: '.$e->getMessage());
            $_SESSION['portal_notice']=['type'=>'danger','message'=>$e instanceof RuntimeException?$e->getMessage():'Pesanan gagal disimpan. Silakan coba kembali.'];
        }
        legacy_redirect('portal-pesanan.php');
    }
}

// 1. Data Anggota
$statement=$pdo->prepare("SELECT id,nomor_anggota,nik,nama,alamat,no_hp,tanggal_bergabung,status,created_at FROM anggota WHERE id=? AND status='aktif' LIMIT 1");
$statement->execute([(int)$user['anggota_id']]);
$member=$statement->fetch();
if (!$member) { logout_user(); throw new LegacyAbortException('Data anggota tidak aktif atau tidak ditemukan. Hubungi admin koperasi.', 403); }

// 2. Simpanan Anggota (Total & Rincian Jenis)
$statement=$pdo->prepare("SELECT COALESCE(SUM(CASE WHEN tipe='setor' THEN nominal WHEN tipe='tarik' THEN -nominal ELSE 0 END),0) FROM simpanan WHERE anggota_id=? AND status='sah'");
$statement->execute([$member['id']]);
$balance=(float)$statement->fetchColumn();

$statement=$pdo->prepare("SELECT js.id,js.nama,COALESCE(SUM(CASE WHEN s.tipe='setor' THEN s.nominal WHEN s.tipe='tarik' THEN -s.nominal ELSE 0 END),0) AS total FROM jenis_simpanan js LEFT JOIN simpanan s ON s.jenis_simpanan_id=js.id AND s.anggota_id=? AND s.status='sah' WHERE js.aktif=1 GROUP BY js.id,js.nama ORDER BY js.id");
$statement->execute([$member['id']]);
$savingsBreakdown=$statement->fetchAll();

$statement=$pdo->prepare("SELECT s.created_at,s.nomor_transaksi,s.tipe,s.nominal,s.keterangan,js.nama AS jenis FROM simpanan s LEFT JOIN jenis_simpanan js ON js.id=s.jenis_simpanan_id WHERE s.anggota_id=? AND s.status='sah' ORDER BY s.created_at DESC,s.id DESC LIMIT 6");
$statement->execute([$member['id']]);
$transactions=$statement->fetchAll();

// 3. Pesanan Anggota (Statistik & Riwayat Terkini)
$statement=$pdo->prepare("SELECT 
    COUNT(*) AS total_pesanan,
    COALESCE(SUM(CASE WHEN status='menunggu' THEN 1 ELSE 0 END),0) AS menunggu,
    COALESCE(SUM(CASE WHEN status='diproses' THEN 1 ELSE 0 END),0) AS diproses,
    COALESCE(SUM(CASE WHEN status='selesai' THEN 1 ELSE 0 END),0) AS selesai,
    COALESCE(SUM(CASE WHEN status='ditolak' THEN 1 ELSE 0 END),0) AS ditolak
FROM pesanan WHERE anggota_id=?");
$statement->execute([$member['id']]);
$orderStats=$statement->fetch() ?: ['total_pesanan'=>0,'menunggu'=>0,'diproses'=>0,'selesai'=>0,'ditolak'=>0];

$statement=$pdo->prepare("SELECT id,nomor_pesanan,total,status,created_at FROM pesanan WHERE anggota_id=? ORDER BY created_at DESC,id DESC LIMIT 3");
$statement->execute([$member['id']]);
$recentOrders=$statement->fetchAll();

$orderItems=[];
if ($recentOrders) {
    $recentOrderIds=array_column($recentOrders,'id');
    $placeholders=implode(',',array_fill(0,count($recentOrderIds),'?'));
    $itemStatement=$pdo->prepare("SELECT d.pesanan_id,d.nama_produk,d.jumlah,d.subtotal,p.satuan,p.image_path FROM detail_pesanan d LEFT JOIN produk p ON p.id=d.produk_id WHERE d.pesanan_id IN ($placeholders) ORDER BY d.id");
    $itemStatement->execute($recentOrderIds);
    foreach($itemStatement->fetchAll() as $row) {
        $orderItems[$row['pesanan_id']][]=$row;
    }
}

// 5. Produk & Kategori
$products=$pdo->query("SELECT p.id,p.kode,p.nama,p.deskripsi,p.harga_jual,p.stok,p.satuan,p.image_path,p.is_featured,COALESCE(k.nama,'Lainnya') AS kategori FROM produk p LEFT JOIN kategori_produk k ON k.id=p.kategori_id WHERE p.aktif=1 ORDER BY p.is_featured DESC,p.created_at DESC")->fetchAll();
$latestProducts=$pdo->query("SELECT p.id,p.nama,p.deskripsi,p.harga_jual,p.stok,p.satuan,p.image_path,COALESCE(k.nama,'Lainnya') AS kategori FROM produk p LEFT JOIN kategori_produk k ON k.id=p.kategori_id WHERE p.aktif=1 ORDER BY p.created_at DESC,p.id DESC LIMIT 4")->fetchAll();
$homeCategories=$pdo->query("SELECT k.id,k.nama,COUNT(p.id) AS jumlah FROM kategori_produk k LEFT JOIN produk p ON p.kategori_id=k.id AND p.aktif=1 WHERE k.nama NOT LIKE 'Arsip Kategori %' GROUP BY k.id,k.nama ORDER BY k.nama LIMIT 8")->fetchAll();
$featuredProducts=array_values(array_filter($products,static fn($product)=>(int)$product['is_featured']===1));

$productIcon=static function(string $name): string {
    $name=strtolower($name);
    foreach (['beras'=>'&#x1F33E;','padi'=>'&#x1F33E;','kopi'=>'&#x2615;','teh'=>'&#x1F375;','minum'=>'&#x1F964;','air mineral'=>'&#x1F4A7;','susu'=>'&#x1F95B;','roti'=>'&#x1F35E;','snack'=>'&#x1F36A;','makanan'=>'&#x1F37C;','buah'=>'&#x1F34E;','sayur'=>'&#x1F96C;','sabun'=>'&#x1F9FC;','deterjen'=>'&#x1F9E7;','pupuk'=>'&#x1F331;','benih'=>'&#x1F331;','telur'=>'&#x1F95A;','minyak'=>'&#x1FAD7;'] as $keyword=>$icon) {
        if (strpos($name,$keyword)!==false) return $icon;
    }
    return '&#x1F6D2;';
};

// 6. Keranjang Belanja
$cartIds=array_map('intval',array_keys($cart));
$cartProducts=[];
$cartTotal=0;
if ($cartIds) {
    $placeholders=implode(',',array_fill(0,count($cartIds),'?'));
    $statement=$pdo->prepare("SELECT id,kode,nama,harga_jual,stok,satuan,image_path FROM produk WHERE aktif=1 AND id IN ($placeholders)");
    $statement->execute($cartIds);
    $foundCartIds=[];
    $stockAdjusted=false;
    foreach ($statement->fetchAll() as $item) {
        $foundCartIds[]=(int)$item['id'];
        $item['quantity']=min(99,(int)$item['stok'],(int)$cart[$item['id']]);
        if ($item['quantity']<1) {
            unset($cart[$item['id']]);
            $stockAdjusted=true;
            continue;
        }
        if ($item['quantity']!==(int)$cart[$item['id']]) {
            $cart[$item['id']]=$item['quantity'];
            $stockAdjusted=true;
        }
        $item['subtotal']=(float)$item['harga_jual']*$item['quantity'];
        $cartTotal+=$item['subtotal'];
        $cartProducts[]=$item;
    }
    foreach (array_diff($cartIds,$foundCartIds) as $staleId) unset($cart[$staleId]);
    if (count($cartIds)!==count($foundCartIds)) $notice=['type'=>'danger','message'=>'Produk yang sudah tidak tersedia telah dihapus dari keranjang.'];
    elseif ($stockAdjusted) $notice=['type'=>'danger','message'=>'Jumlah keranjang disesuaikan karena stok produk berubah.'];
}
$cartCount=array_sum($cart);
?><!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Dasbor Beranda Anggota - KOPERASI Digital</title>
    <link href="assets/portal.css?v=<?=filemtime(dirname(__DIR__).'/public/assets/portal.css')?>" rel="stylesheet">
</head>
<body class="storefront storefront-home">
<?php
$activeMemberPage='home';
$memberCartCount=$cartCount;
require __DIR__.'/app/views/member_navigation.php';
?>

<main class="store-main">
    <?php if($notice):?>
        <div class="store-notice notice-<?=e($notice['type'])?>" role="status"><?=e($notice['message'])?></div>
    <?php endif;?>

    <!-- 1. Hero Sambutan Anggota -->
    <section class="member-dashboard-hero" id="beranda" aria-label="Ringkasan Akun Anggota">
        <div class="member-hero-grid">
            <div class="member-hero-copy">
                <div class="member-badge-row">
                    <span class="member-badge-pill">Koperasi Desa/Kelurahan</span>
                    <span class="member-badge-pill member-badge-status"><i></i> Anggota Aktif</span>
                </div>
                <h1>Belanja Mudah,<br>Koperasi Kuat,<br><em>Desa Sejahtera.</em></h1>
                <p>Penuhi kebutuhan sehari-hari melalui KOPERASI Digital. Pesan produk segar dan kebutuhan rumah tangga langsung dari koperasi desa.</p>
                <div class="member-meta-chips">
                    <span class="member-chip"><span aria-hidden="true">&#x25A6;</span> No. Anggota: <b><?=e($member['nomor_anggota'])?></b></span>
                    <span class="member-chip"><span aria-hidden="true">&#x25F7;</span> Bergabung: <b><?=e(date('d M Y', strtotime($member['tanggal_bergabung'])))?></b></span>
                    <?php if(!empty($member['no_hp'])):?>
                        <span class="member-chip"><span aria-hidden="true">&#x260E;</span> <b><?=e($member['no_hp'])?></b></span>
                    <?php endif;?>
                </div>
                <div class="member-hero-actions">
                    <a class="primary-button" href="portal-produk.php?view=katalog">
                        <span>Mulai Belanja</span>
                        <span aria-hidden="true">&rarr;</span>
                    </a>
                    <a class="member-outline-button" href="#katalog">
                        <span>Pelajari Koperasi</span>
                    </a>
                </div>
            </div>
        </div>
    </section>

    <section class="store-benefits member-store-benefits" aria-label="Keunggulan Koperasi">
        <div><span class="benefit-icon" aria-hidden="true">&#x1F6D2;</span><span><b>Pemesanan Online</b><small>Mudah dan praktis dari rumah</small></span></div>
        <div><span class="benefit-icon" aria-hidden="true">&#x1F69A;</span><span><b>Pengantaran Langsung</b><small>Pesanan disiapkan koperasi</small></span></div>
        <div><span class="benefit-icon" aria-hidden="true">&#x2714;</span><span><b>Harga Transparan</b><small>Langsung dari petani lokal</small></span></div>
        <div><span class="benefit-icon" aria-hidden="true">&#x1F4CA;</span><span><b>Pengelolaan Terintegrasi</b><small>Data belanja dan simpanan</small></span></div>
    </section>

    <!-- 2. Ringkasan Metrik Utama Anggota -->
    <section class="member-metrics-grid" aria-label="Statistik Utama Anggota">
        <article class="metric-card is-savings">
            <div class="metric-card-top">
                <span class="metric-card-label">Total Saldo Simpanan</span>
                <span class="metric-card-icon" aria-hidden="true">&#x25C6;</span>
            </div>
            <div class="metric-card-value"><?=rupiah($balance)?></div>
            <div class="metric-card-sub">Saldo aktif tercatat di buku koperasi</div>
            <div class="metric-card-footer">
                <a class="metric-card-link" href="#simpanan">Lihat Buku Simpanan &darr;</a>
                <span style="font-size:0.64rem;color:#8b7d81;"><?=count($savingsBreakdown)?> jenis simpanan</span>
            </div>
        </article>

        <article class="metric-card is-orders">
            <div class="metric-card-top">
                <span class="metric-card-label">Pesanan Belanja</span>
                <span class="metric-card-icon" aria-hidden="true">&#x25A4;</span>
            </div>
            <div class="metric-card-value"><?=$orderStats['menunggu']+$orderStats['diproses']?> <small style="font-size:0.8rem;font-weight:600;">Aktif</small></div>
            <div class="metric-card-sub"><?=$orderStats['selesai']?> pesanan telah selesai diambil</div>
            <div class="metric-card-footer">
                <a class="metric-card-link" href="portal-pesanan.php">Lacak Semua Pesanan &rarr;</a>
                <span style="font-size:0.64rem;color:#8b7d81;"><?=$orderStats['total_pesanan']?> riwayat</span>
            </div>
        </article>

        <article class="metric-card is-cart">
            <div class="metric-card-top">
                <span class="metric-card-label">Keranjang Belanja</span>
                <span class="metric-card-icon" aria-hidden="true">&#x25A3;</span>
            </div>
            <div class="metric-card-value"><?=$cartCount?> <small style="font-size:0.8rem;font-weight:600;">Item</small></div>
            <div class="metric-card-sub">Nilai belanja: <b><?=rupiah($cartTotal)?></b></div>
            <div class="metric-card-footer">
                <a class="metric-card-link" href="portal-checkout.php">Buka Keranjang &rarr;</a>
                <span style="font-size:0.64rem;color:#8b7d81;">Bayar saat ambil</span>
            </div>
        </article>
    </section>

    <!-- 3. Menu Aksi Cepat Anggota -->
    <section class="member-quick-section" aria-label="Menu Aksi Cepat">
        <div class="member-quick-heading">
            <div>
                <span class="eyebrow">LAYANAN MANDIRI</span>
                <h3>Aksi Cepat Anggota</h3>
            </div>
        </div>
        <div class="member-quick-grid">
            <a class="quick-action-btn" href="portal-produk.php?view=katalog">
                <span class="quick-action-icon" aria-hidden="true">&#x25A6;</span>
                <span class="quick-action-title">Katalog Pangan</span>
            </a>
            <a class="quick-action-btn" href="portal-pesanan.php">
                <span class="quick-action-icon" aria-hidden="true">&#x25A4;</span>
                <span class="quick-action-title">Pesanan Saya</span>
            </a>
            <a class="quick-action-btn" href="#simpanan">
                <span class="quick-action-icon" aria-hidden="true">&#x25C6;</span>
                <span class="quick-action-title">Buku Simpanan</span>
            </a>
            <a class="quick-action-btn" href="kuliner.php">
                <span class="quick-action-icon" aria-hidden="true">&#x2726;</span>
                <span class="quick-action-title">Resep Kuliner</span>
            </a>
            <a class="quick-action-btn" href="index.php?page=pengaturan&amp;portal=anggota">
                <span class="quick-action-icon" aria-hidden="true">&#x2699;</span>
                <span class="quick-action-title">Pengaturan Akun</span>
            </a>
        </div>
    </section>

    <!-- 4. Dua Kolom: Pesanan Terkini & Buku Simpanan -->
    <section class="member-dual-grid">
        <!-- Kolom Kiri: Pesanan Terkini -->
        <article class="member-box-card" aria-label="Pesanan Terkini">
            <div class="member-box-header">
                <div class="member-box-title">
                    <span class="eyebrow">AKTIVITAS BELANJA</span>
                    <h3>Pesanan Terkini</h3>
                    <p>Status pesanan pangan yang sedang disiapkan koperasi</p>
                </div>
                <a class="text-link" href="portal-pesanan.php">Semua (<?=$orderStats['total_pesanan']?>) &rarr;</a>
            </div>

            <?php if(!$recentOrders):?>
                <div class="orders-empty-state" style="padding:28px 16px;border:none;">
                    <span aria-hidden="true" style="margin-bottom:8px;">&#x25A3;</span>
                    <h2 style="font-size:1.05rem;margin:6px 0;">Belum ada pesanan aktif</h2>
                    <p style="font-size:0.75rem;max-width:320px;">Dapatkan produk segar hasil tani lokal desa dengan harga adil langsung dari koperasi.</p>
                    <a class="primary-button" href="portal-produk.php?view=katalog" style="margin-top:14px;min-height:38px;">Mulai Belanja Sekarang &rarr;</a>
                </div>
            <?php else:?>
                <div class="member-mini-orders-list">
                    <?php foreach($recentOrders as $order):?>
                        <div class="mini-order-card">
                            <div class="mini-order-top">
                                <div>
                                    <span class="mini-order-code"><?=e($order['nomor_pesanan'])?></span>
                                    <div class="mini-order-date"><?=e(date('d M Y, H:i', strtotime($order['created_at'])))?></div>
                                </div>
                                <span class="order-badge is-<?=e($order['status'])?>"><?=e(ucfirst($order['status']))?></span>
                            </div>
                            <div class="mini-order-items">
                                <?php
                                $itemTexts=[];
                                foreach(($orderItems[$order['id']]??[]) as $it) {
                                    $itemTexts[]=e($it['nama_produk']).' ('.e($it['jumlah']).' '.e($it['satuan']?:'item').')';
                                }
                                echo $itemTexts ? implode(', ', array_slice($itemTexts, 0, 2)).(count($itemTexts)>2?' +'.(count($itemTexts)-2).' lainnya':'') : 'Rincian barang pesanan';
                                ?>
                            </div>
                            <div class="mini-order-bottom">
                                <span style="font-size:0.68rem;color:#7b6d71;">Total Pembayaran:</span>
                                <b class="mini-order-total"><?=rupiah($order['total'])?></b>
                            </div>
                        </div>
                    <?php endforeach;?>
                </div>
                <div style="margin-top:14px;text-align:right;">
                    <a class="text-link" href="portal-pesanan.php" style="font-size:0.75rem;">Lacak dan lihat nota pengambilan &rarr;</a>
                </div>
            <?php endif;?>
        </article>

        <!-- Kolom Kanan: Buku Simpanan & Mutasi -->
        <article class="member-box-card" id="simpanan" aria-label="Buku Simpanan dan Mutasi">
            <div class="member-box-header">
                <div class="member-box-title">
                    <span class="eyebrow">CATATAN FINANSIAL</span>
                    <h3>Buku Simpanan Anggota</h3>
                    <p>Total saldo: <b style="color:#188148;"><?=rupiah($balance)?></b></p>
                </div>
                <span class="member-badge-pill" style="background:#eaf5eb;border-color:#cde6d3;color:#188148;font-size:0.65rem;">Terverifikasi</span>
            </div>

            <!-- Rincian Jenis Simpanan -->
            <div class="savings-pills-row">
                <?php foreach($savingsBreakdown as $sb):?>
                    <div class="savings-pill">
                        <small><?=e($sb['nama'])?>:</small>
                        <b><?=rupiah($sb['total'])?></b>
                    </div>
                <?php endforeach;?>
            </div>

            <!-- Daftar Transaksi Terakhir -->
            <div class="ledger-list">
                <?php if(!$transactions):?>
                    <div class="history-empty" style="padding:16px 0;text-align:center;color:#8b7d81;">Belum ada riwayat transaksi simpanan yang tercatat.</div>
                <?php else:?>
                    <?php foreach($transactions as $tx):?>
                        <div class="ledger-item">
                            <div class="ledger-left">
                                <span class="ledger-icon is-<?=$tx['tipe']==='setor'?'in':'out'?>"><?=$tx['tipe']==='setor'?'&darr;':'&uarr;'?></span>
                                <div class="ledger-desc">
                                    <b><?=$tx['tipe']==='setor'?'Setor':'Tarik'?> <?=e($tx['jenis']?:'Simpanan')?></b>
                                    <small><?=e(date('d M Y · H:i', strtotime($tx['created_at'])))?> · <?=e($tx['nomor_transaksi'])?></small>
                                </div>
                            </div>
                            <span class="ledger-amount is-<?=$tx['tipe']==='setor'?'in':'out'?>">
                                <?=$tx['tipe']==='setor'?'+':'&minus;'?> <?=rupiah($tx['nominal'])?>
                            </span>
                        </div>
                    <?php endforeach;?>
                <?php endif;?>
            </div>
            <div style="margin-top:14px;padding-top:10px;border-top:1px dashed #f0dfe2;display:flex;justify-content:space-between;align-items:center;font-size:0.69rem;color:#7b6d71;">
                <span>Setoran dan penarikan diproses di kantor koperasi.</span>
                <span style="font-weight:750;color:#188148;">Buku Sah</span>
            </div>
        </article>
    </section>

    <!-- 5. Kategori Kebutuhan Pangan Koperasi -->
    <section class="catalog-category-section" id="katalog" aria-label="Kategori Produk">
        <div class="catalog-category-heading">
            <div>
                <span class="eyebrow">KATALOG KOPERASI</span>
                <h2>Kategori Kebutuhan Anggota</h2>
            </div>
            <a class="text-link" href="portal-produk.php?view=katalog">Lihat Semua Kategori &rarr;</a>
        </div>
        <div class="catalog-category-tabs">
            <?php foreach($homeCategories as $category):?>
                <a class="catalog-category-tab" href="portal-produk.php?view=katalog&amp;kategori=<?=$category['id']?>">
                    <span class="category-tab-icon" aria-hidden="true">&#x25A6;</span>
                    <span class="category-tab-label"><?=e($category['nama'])?></span>
                    <span class="category-tab-count"><?=e($category['jumlah'])?></span>
                </a>
            <?php endforeach;?>
        </div>
    </section>

    <section class="member-shopping-steps" aria-label="Cara Belanja">
        <div class="member-shopping-heading">
            <div>
                <span class="eyebrow">MUDAH & CEPAT</span>
                <h2>Belanja Jadi Lebih Mudah</h2>
            </div>
            <p>Ikuti empat langkah sederhana untuk memenuhi kebutuhan Anda.</p>
        </div>
        <div class="shopping-step-list">
            <article><span class="step-number">1</span><span class="step-icon" aria-hidden="true">&#x1F6D2;</span><b>Pilih Produk</b><small>Jelajahi katalog kebutuhan koperasi.</small></article>
            <span class="step-arrow" aria-hidden="true">&rsaquo;</span>
            <article><span class="step-number">2</span><span class="step-icon" aria-hidden="true">&#x1F4CB;</span><b>Buat Pesanan</b><small>Masukkan produk ke keranjang belanja.</small></article>
            <span class="step-arrow" aria-hidden="true">&rsaquo;</span>
            <article><span class="step-number">3</span><span class="step-icon" aria-hidden="true">&#x1F381;</span><b>Pesanan Diproses</b><small>Koperasi menyiapkan pesanan Anda.</small></article>
            <span class="step-arrow" aria-hidden="true">&rsaquo;</span>
            <article><span class="step-number">4</span><span class="step-icon" aria-hidden="true">&#x1F69A;</span><b>Ambil atau Antar</b><small>Pesanan siap sesuai arahan koperasi.</small></article>
        </div>
    </section>

    <!-- 6. Pilihan Hari Ini & Produk Unggulan Petani -->
    <section class="catalog-section" id="produk-pilihan">
        <div class="section-title">
            <div>
                <span class="eyebrow">PILIHAN HARI INI</span>
                <h2>Segar dari Petani Sekitar</h2>
                <p>Produk pangan unggulan yang dikurasi dan dijamin mutunya oleh koperasi desa.</p>
            </div>
            <a class="text-link" href="#produk-pilihan">Lihat pilihan koperasi &rarr;</a>
        </div>

        <?php if(!$featuredProducts):?>
            <div class="empty-catalog">
                <span>&#x2726;</span>
                <b>Produk pilihan segera hadir</b>
                <p>Pengelola koperasi sedang menyiapkan kurasi produk tani terbaru.</p>
            </div>
        <?php else:?>
            <div class="listing-grid home-featured-grid">
                <?php foreach(array_slice($featuredProducts,0,4) as $product):?>
                    <article class="listing-product-card">
                        <a class="listing-product-image" href="portal-produk.php?view=detail&amp;id=<?=$product['id']?>">
                            <?php if($product['image_path']):?>
                                <img src="<?=e($product['image_path'])?>" alt="<?=e($product['nama'])?>" loading="lazy">
                            <?php else:?>
                                <span aria-hidden="true"><?=$productIcon($product['nama'].' '.$product['kategori'])?></span>
                            <?php endif;?>
                            <span class="featured-label">Pilihan Koperasi</span>
                        </a>
                        <div class="listing-product-info">
                            <span class="listing-category"><?=e($product['kategori'])?></span>
                            <h2><a href="portal-produk.php?view=detail&amp;id=<?=$product['id']?>"><?=e($product['nama'])?></a></h2>
                            <?php if(trim((string)($product['deskripsi']??''))!==''):?>
                                <p class="listing-description"><?=e($product['deskripsi'])?></p>
                            <?php endif;?>
                            <b class="listing-price"><?=rupiah($product['harga_jual'])?></b>
                            <div class="listing-card-footer">
                                <span class="listing-stock <?=$product['stok']>0?'is-available':'is-empty'?>">
                                    <?=$product['stok']>0?'Tersedia · '.e($product['stok']).' '.e($product['satuan']):'Stok habis'?>
                                </span>
                                <?php if($product['stok']>0):?>
                                    <form method="post" action="portal-anggota.php" style="margin:0;">
                                        <input type="hidden" name="csrf" value="<?=e(legacy_csrf_token())?>">
                                        <input type="hidden" name="action" value="cart_add">
                                        <input type="hidden" name="product_id" value="<?=$product['id']?>">
                                        <input type="hidden" name="quantity" value="1">
                                        <button class="detail-button" type="submit" style="background:#fff0f2;color:#b3102a;border-color:#f0c5cd;cursor:pointer;">+ Keranjang</button>
                                    </form>
                                <?php else:?>
                                    <a class="detail-button" href="portal-produk.php?view=detail&amp;id=<?=$product['id']?>">Detail</a>
                                <?php endif;?>
                            </div>
                        </div>
                    </article>
                <?php endforeach;?>
            </div>
        <?php endif;?>
    </section>

    <!-- 7. Produk Terbaru Koperasi -->
    <section class="catalog-section" id="produk-terbaru">
        <div class="section-title">
            <div>
                <span class="eyebrow">BARANG TERBARU</span>
                <h2>Katalog Produk Pangan Baru</h2>
                <p>Persediaan baru disetorkan petani dan mitra desa kita.</p>
            </div>
            <a class="text-link" href="portal-produk.php?view=katalog">Lihat seluruh katalog &rarr;</a>
        </div>

        <?php if(!$latestProducts):?>
            <div class="empty-catalog">
                <span>&#x25A6;</span>
                <b>Katalog sedang diperbarui</b>
                <p>Data barang terbaru akan segera tampil di sini.</p>
            </div>
        <?php else:?>
            <div class="listing-grid">
                <?php foreach($latestProducts as $product):?>
                    <article class="listing-product-card">
                        <a class="listing-product-image" href="portal-produk.php?view=detail&amp;id=<?=$product['id']?>">
                            <?php if($product['image_path']):?>
                                <img src="<?=e($product['image_path'])?>" alt="<?=e($product['nama'])?>" loading="lazy">
                            <?php else:?>
                                <span aria-hidden="true"><?=$productIcon($product['nama'].' '.$product['kategori'])?></span>
                            <?php endif;?>
                        </a>
                        <div class="listing-product-info">
                            <span class="listing-category"><?=e($product['kategori'])?></span>
                            <h2><a href="portal-produk.php?view=detail&amp;id=<?=$product['id']?>"><?=e($product['nama'])?></a></h2>
                            <?php if(trim((string)($product['deskripsi']??''))!==''):?>
                                <p class="listing-description"><?=e($product['deskripsi'])?></p>
                            <?php endif;?>
                            <b class="listing-price"><?=rupiah($product['harga_jual'])?></b>
                            <div class="listing-card-footer">
                                <span class="listing-stock <?=$product['stok']>0?'is-available':'is-empty'?>">
                                    <?=$product['stok']>0?'Stok · '.e($product['stok']).' '.e($product['satuan']):'Stok habis'?>
                                </span>
                                <?php if($product['stok']>0):?>
                                    <form method="post" action="portal-anggota.php" style="margin:0;">
                                        <input type="hidden" name="csrf" value="<?=e(legacy_csrf_token())?>">
                                        <input type="hidden" name="action" value="cart_add">
                                        <input type="hidden" name="product_id" value="<?=$product['id']?>">
                                        <input type="hidden" name="quantity" value="1">
                                        <button class="detail-button" type="submit" style="background:#fff0f2;color:#b3102a;border-color:#f0c5cd;cursor:pointer;">+ Beli</button>
                                    </form>
                                <?php else:?>
                                    <a class="detail-button" href="portal-produk.php?view=detail&amp;id=<?=$product['id']?>">Detail</a>
                                <?php endif;?>
                            </div>
                        </div>
                    </article>
                <?php endforeach;?>
            </div>
        <?php endif;?>
    </section>


    <!-- 9. Profil & Informasi Keanggotaan -->
    <section class="account-section" id="akun" aria-label="Data Profil Anggota">
        <div class="section-title">
            <div>
                <span class="eyebrow">DATA DIRI & KEANGGOTAAN</span>
                <h2>Informasi Akun Anggota</h2>
            </div>
            <a class="text-link" href="index.php?page=pengaturan&amp;portal=anggota">Ubah Kata Sandi &amp; Keamanan &rarr;</a>
        </div>
        <div class="account-cards">
            <article class="account-card balance-card">
                <span>Saldo Simpanan Total</span>
                <b><?=rupiah($balance)?></b>
                <small>Tercatat sah di buku kas simpanan</small>
            </article>
            <article class="account-card">
                <span>Identitas Anggota</span>
                <b><?=e($member['nama'])?></b>
                <small>No. Anggota: <?=e($member['nomor_anggota'])?><?=$member['nik']?' · NIK: '.e($member['nik']):''?></small>
            </article>
            <article class="account-card">
                <span>Kontak & Domisili</span>
                <b><?=e($member['no_hp']?:'Belum ada kontak HP')?></b>
                <small><?=e($member['alamat']?:'Alamat belum dilengkapi')?></small>
            </article>
        </div>
    </section>

    <!-- 10. Banner Inspirasi Kuliner Nusantara -->
    <section class="coop-info-panel" style="margin-bottom:48px;" aria-label="Jelajah Kuliner Nusantara">
        <div>
            <span class="eyebrow">DAPUR DESA NUSANTARA</span>
            <h2>Inspirasi Olahan Pangan Lokal Desa</h2>
            <p>Jelajahi resep tradisional khas Nusantara dengan bahan-bahan pangan segar yang dapat Anda pesan langsung dari katalog koperasi desa.</p>
            <a class="primary-button" href="kuliner.php" style="margin-top:14px;">
                <span>Buka Jelajah Kuliner Nusantara</span>
                <span aria-hidden="true">&rarr;</span>
            </a>
        </div>
        <div class="coop-announcement">
            <b>Dukung Petani & Pangan Berkelanjutan</b>
            <p>Setiap transaksi pangan di koperasi memperkuat kesejahteraan petani desa dan menggerakkan rantai pasok lokal.</p>
            <a href="#produk-pilihan">Lihat pilihan koperasi &rarr;</a>
        </div>
    </section>

    <!-- Footer -->
    <footer class="store-footer">
        <a class="store-brand" href="#beranda">
            <img src="assets/logo-kopdes.jpg" alt="Logo KOPDES">
            <span>
                <b>KOPERASI Digital</b>
                <small>PORTAL LAYANAN ANGGOTA</small>
            </span>
        </a>
        <span>Membangun kemandirian ekonomi pangan dan kesejahteraan bersama anggota.</span>
        <span class="footer-copy">&copy; <?=date('Y')?> Koperasi Desa Mandiri</span>
    </footer>
</main>

<script src="assets/app.js?v=<?=filemtime(dirname(__DIR__).'/public/assets/app.js')?>"></script>
</body>
</html>
