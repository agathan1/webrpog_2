<?php
if (!function_exists('e')) { function e($v): string { return htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); } }
function legacy_redirect(string $url): never {
    if (!str_starts_with($url, '/') && !preg_match('/^[a-z][a-z0-9+.-]*:/i', $url)) $url = '/'.$url;
    throw new LegacyRedirectException($url);
}
function session_portal(): string {
    $script=basename(str_replace('\\','/',(string)($_SERVER['SCRIPT_NAME']??'')));
    foreach (PORTALS as $name=>$def) if (in_array($script,$def['scripts'],true)) return $name;
    $portal=$_GET['portal']??$_POST['portal']??'admin';
    return is_string($portal)&&isset(PORTALS[$portal])?$portal:'admin';
}
function login_url(string $portal): string { return (PORTALS[$portal]??PORTALS['admin'])['login']; }
function product_category_definitions(): array {
    return [
        'all'=>['label'=>'Semua Produk','icon'=>'▦','keywords'=>[]],
        'sembako'=>['label'=>'Sembako & Kebutuhan Pokok','icon'=>'🌾','keywords'=>['sembako','bahan pokok','kebutuhan pokok']],
        'pertanian'=>['label'=>'Hasil Pertanian','icon'=>'🌱','keywords'=>['pertanian','hasil tani','pupuk','benih','bibit','alat tani']],
        'sayuran'=>['label'=>'Sayuran','icon'=>'🥬','keywords'=>['sayuran','sayur']],
        'buah'=>['label'=>'Buah-buahan','icon'=>'🍎','keywords'=>['buah']],
        'umbi'=>['label'=>'Umbi-umbian','icon'=>'🥔','keywords'=>['umbi','kentang','singkong','ubi']],
        'bumbu'=>['label'=>'Bumbu dan Rempah','icon'=>'🧄','keywords'=>['bumbu','rempah','cabai','bawang']],
        'palawija'=>['label'=>'Beras dan Palawija','icon'=>'🌽','keywords'=>['beras','padi','jagung','kedelai','palawija']],
        'peternakan'=>['label'=>'Peternakan','icon'=>'🐄','keywords'=>['peternakan','ternak','pakan','unggas']],
        'food-drink'=>['label'=>'Makanan & Minuman','icon'=>'🥗','keywords'=>['makanan','minuman','snack','camilan','cemilan','kuliner','pangan']],
        'household'=>['label'=>'Perlengkapan Rumah Tangga','icon'=>'⌂','keywords'=>['perlengkapan rumah','peralatan rumah','rumah tangga']],
        'kitchen'=>['label'=>'Kebutuhan Dapur','icon'=>'🍳','keywords'=>['kebutuhan dapur','peralatan dapur','dapur']],
        'cleaning'=>['label'=>'Produk Kebersihan','icon'=>'✧','keywords'=>['produk kebersihan','kebersihan','sabun','deterjen','detergen','pembersih']],
        'personal'=>['label'=>'Kebutuhan Pribadi','icon'=>'♡','keywords'=>['kebutuhan pribadi','perawatan diri','personal care','kosmetik','pribadi']],
        'other'=>['label'=>'Produk Lainnya','icon'=>'✦','keywords'=>[]],
    ];
}
function current_user(): ?array { return $_SESSION['user'] ?? null; }
function home_url(): string { $u=current_user(); return $u ? role_home($u['role']) : PORTALS['admin']['home']; }
/** Panel admin: hanya staf. Role portal lain dikirim ke portalnya sendiri. */
function require_login(): void {
    $u=current_user();
    if (!$u) legacy_redirect(login_url(session_portal()));
    // Role yang sudah tidak dikenal (mis. sesi lama setelah role dihapus): akhiri sesi, jangan loop.
    if (!isset(ROLES[$u['role']])) { $portal=session_portal(); logout_user(); legacy_redirect(login_url($portal)); }
    if (!role_is_staff($u['role'])) legacy_redirect(role_home($u['role']));
}
function require_member(): array { $u=current_user(); if (!$u) legacy_redirect(login_url('anggota')); if ($u['role']!=='anggota' || empty($u['anggota_id'])) legacy_redirect(home_url()); return $u; }
function require_farmer(): array { $u=current_user(); if (!$u) legacy_redirect(login_url('petani')); if ($u['role']!=='petani') legacy_redirect(home_url()); if (empty($u['pemasok_id'])) { http_response_code(403); throw new LegacyAbortException('Akun pemasok belum terhubung ke data pemasok. Hubungi admin koperasi.', 403); } return $u; }
function require_courier(): array { $u=current_user(); if (!$u) legacy_redirect(login_url('kurir')); if ($u['role']!=='kurir') legacy_redirect(home_url()); return $u; }
function legacy_csrf_token(): string { if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32)); return $_SESSION['csrf']; }
function csrf_valid(): bool { $sent=$_POST['csrf'] ?? ''; $known=$_SESSION['csrf'] ?? ''; return is_string($sent) && is_string($known) && $known!=='' && hash_equals($known,$sent); }
function verify_csrf(): void { if (!csrf_valid()) { http_response_code(419); throw new LegacyAbortException('Token formulir tidak valid. Muat ulang halaman.', 419); } }
function flash(string $message, string $type='success'): void { $_SESSION['flash'] = ['message'=>$message,'type'=>$type]; }
function take_flash(): ?array { $f = $_SESSION['flash'] ?? null; unset($_SESSION['flash']); return $f; }
function rupiah($n): string { return 'Rp '.number_format((float)$n, 0, ',', '.'); }
function posted_integer(mixed $value, int $minimum, int $maximum): int {
    if ((!is_string($value)&&!is_int($value))||filter_var($value,FILTER_VALIDATE_INT,['options'=>['min_range'=>$minimum,'max_range'=>$maximum]])===false) {
        throw new RuntimeException('Nilai angka tidak valid.');
    }
    return (int)$value;
}
function posted_decimal(mixed $value, float $minimum, float $maximum): float {
    if ((!is_string($value)&&!is_int($value)&&!is_float($value))||!is_numeric($value)) throw new RuntimeException('Nilai harga tidak valid.');
    $number=(float)$value;
    if (!is_finite($number)||$number<$minimum||$number>$maximum) throw new RuntimeException('Nilai harga di luar batas yang diizinkan.');
    return $number;
}
function login_user(string $username, string $password, string $portal='admin'): bool {
    $s = db()->prepare('SELECT id, username, password_hash, nama, role, anggota_id, pemasok_id, aktif FROM users WHERE username=? LIMIT 1');
    $s->execute([$username]); $u = $s->fetch();
    if (!$u || !(int)$u['aktif'] || !password_verify($password, $u['password_hash'])) return false;
    if (!in_array($u['role'],portal_roles($portal),true)) return false;
    session_regenerate_id(true); unset($u['password_hash']); $_SESSION['user'] = $u;
    $a = db()->prepare('INSERT INTO audit_log(user_id, aksi, detail, ip_address) VALUES(?,?,?,?)');
    $a->execute([$u['id'],'LOGIN','Pengguna masuk',$_SERVER['REMOTE_ADDR'] ?? null]);
    return true;
}
function logout_user(): void {
    $_SESSION=[];
    if (ini_get('session.use_cookies')) {
        $p=session_get_cookie_params();
        setcookie(session_name(), '', ['expires'=>time()-42000,'path'=>$p['path'],'domain'=>$p['domain'],'secure'=>$p['secure'],'httponly'=>$p['httponly'],'samesite'=>$p['samesite']??'Lax']);
    }
    if (session_status()===PHP_SESSION_ACTIVE) session_destroy();
}
function audit(string $aksi, string $detail=''): void {
    if (!current_user()) return;
    $s=db()->prepare('INSERT INTO audit_log(user_id,aksi,detail,ip_address) VALUES(?,?,?,?)');
    $s->execute([current_user()['id'],$aksi,$detail,$_SERVER['REMOTE_ADDR'] ?? null]);
}
function create_harvest_intake(PDO $pdo, int $supplierId, int $productId, int $quantity, string $quality, float $unitPrice, string $receivedOn, string $notes, int $userId): string {
    $qualities=['Premium','Baik','Sedang','Perlu pemeriksaan'];
    $dateParts=explode('-',$receivedOn);
    if ($supplierId<1||$productId<1||$quantity<1||$quantity>1000000||!in_array($quality,$qualities,true)||!is_finite($unitPrice)||$unitPrice<0||$unitPrice>9999999999999.99||count($dateParts)!==3||!checkdate((int)$dateParts[1],(int)$dateParts[2],(int)$dateParts[0])||strlen($notes)>255) {
        throw new RuntimeException('Periksa kembali komoditas, berat, kualitas, harga beli, tanggal, dan catatan penerimaan.');
    }
    $statement=$pdo->prepare('SELECT s.id FROM pemasok s JOIN produk p ON p.id=? AND p.aktif=1 WHERE s.id=? AND s.aktif=1');
    $statement->execute([$productId,$supplierId]);
    if (!$statement->fetchColumn()) throw new RuntimeException('Pemasok atau produk tidak ditemukan atau tidak aktif.');
    $number='PNM-'.date('YmdHis').'-'.random_int(1000,9999);
    $statement=$pdo->prepare("INSERT INTO penerimaan_hasil_tani(nomor_penerimaan,pemasok_id,produk_id,jumlah,kualitas,harga_beli,tanggal_penerimaan,catatan,diajukan_oleh) VALUES(?,?,?,?,?,?,?,?,?)");
    $statement->execute([$number,$supplierId,$productId,$quantity,$quality,$unitPrice,$receivedOn,$notes?:null,$userId]);
    return $number;
}
function process_harvest_intake(PDO $pdo, int $intakeId, int $userId, bool $accept, string $note='', ?array $measurements=null): array {
    if ($intakeId<1) throw new RuntimeException('Setoran tidak valid.');
    if (strlen($note)>255) throw new RuntimeException('Catatan verifikasi maksimal 255 karakter.');
    if (!$accept&&$note==='') throw new RuntimeException('Catatan penolakan wajib diisi.');
    $ownsTransaction=!$pdo->inTransaction();
    if ($ownsTransaction) $pdo->beginTransaction();
    try {
        $statement=$pdo->prepare('SELECT * FROM penerimaan_hasil_tani WHERE id=? FOR UPDATE');
        $statement->execute([$intakeId]);
        $intake=$statement->fetch();
        if (!$intake||$intake['status']!=='menunggu') throw new RuntimeException('Setoran tidak ditemukan atau sudah diverifikasi.');
        if (!$accept) {
            $statement=$pdo->prepare("UPDATE penerimaan_hasil_tani SET status='ditolak',catatan_verifikasi=?,diverifikasi_oleh=?,diverifikasi_pada=NOW() WHERE id=? AND status='menunggu'");
            $statement->execute([$note,$userId,$intakeId]);
            if ($statement->rowCount()!==1) throw new RuntimeException('Status setoran berubah. Muat ulang halaman.');
            if ($ownsTransaction) $pdo->commit();
            return $intake;
        }
        $statement=$pdo->prepare('SELECT id,nama,stok FROM produk WHERE id=? AND aktif=1 FOR UPDATE');
        $statement->execute([(int)$intake['produk_id']]);
        $product=$statement->fetch();
        if (!$product) throw new RuntimeException('Produk tidak aktif atau tidak ditemukan. Aktifkan produk sebelum memverifikasi setoran.');
        $quantity=(int)$intake['jumlah'];
        $quality=(string)$intake['kualitas'];
        $unitPrice=(float)$intake['harga_beli'];
        $receivedOn=(string)$intake['tanggal_penerimaan'];
        if ($measurements!==null) {
            $quantity=posted_integer($measurements['jumlah']??null,1,1000000);
            $quality=is_string($measurements['kualitas']??null)?$measurements['kualitas']:'';
            $unitPrice=posted_decimal($measurements['harga_beli']??null,0,9999999999999.99);
            $receivedOn=is_string($measurements['tanggal_penerimaan']??null)?$measurements['tanggal_penerimaan']:'';
            $dateParts=explode('-',$receivedOn);
            if (!in_array($quality,['Premium','Baik','Sedang','Perlu pemeriksaan'],true)||count($dateParts)!==3||!checkdate((int)$dateParts[1],(int)$dateParts[2],(int)$dateParts[0])) {
                throw new RuntimeException('Periksa kembali berat, kualitas, harga beli, dan tanggal hasil pemeriksaan.');
            }
        }
        $before=(int)$product['stok'];
        if ($before>4294967295-$quantity) throw new RuntimeException('Setoran melebihi kapasitas stok produk.');
        $total=$unitPrice*$quantity;
        if (!is_finite($total)||$total>9999999999999.99) throw new RuntimeException('Nilai pembelian melebihi kapasitas pencatatan.');
        $purchaseNumber='TANI-'.$intake['nomor_penerimaan'];
        $purchaseNote='Penerimaan '.$intake['nomor_penerimaan'].'; kualitas '.$quality.'; tanggal '.$receivedOn;
        $statement=$pdo->prepare('INSERT INTO pembelian(nomor_transaksi,pemasok_id,total,catatan,user_id) VALUES(?,?,?,?,?)');
        $statement->execute([$purchaseNumber,(int)$intake['pemasok_id'],$total,$purchaseNote,$userId]);
        $purchaseId=(int)$pdo->lastInsertId();
        $statement=$pdo->prepare('INSERT INTO detail_pembelian(pembelian_id,produk_id,jumlah,harga_satuan,subtotal) VALUES(?,?,?,?,?)');
        $statement->execute([$purchaseId,(int)$intake['produk_id'],$quantity,$unitPrice,$total]);
        $pdo->prepare('UPDATE produk SET stok=stok+?,harga_beli=? WHERE id=?')->execute([$quantity,$unitPrice,(int)$intake['produk_id']]);
        $statement=$pdo->prepare("INSERT INTO mutasi_stok(produk_id,tipe,jumlah,stok_sebelum,stok_sesudah,keterangan,user_id) VALUES(?,'masuk',?,?,?,?,?)");
        $statement->execute([(int)$intake['produk_id'],$quantity,$before,$before+$quantity,'Penerimaan hasil tani '.$intake['nomor_penerimaan'],$userId]);
        $statement=$pdo->prepare("UPDATE penerimaan_hasil_tani SET status='diterima',jumlah=?,kualitas=?,harga_beli=?,tanggal_penerimaan=?,catatan_verifikasi=?,pembelian_id=?,diverifikasi_oleh=?,diverifikasi_pada=NOW() WHERE id=? AND status='menunggu'");
        $statement->execute([$quantity,$quality,$unitPrice,$receivedOn,$note?:null,$purchaseId,$userId,$intakeId]);
        if ($statement->rowCount()!==1) throw new RuntimeException('Status setoran berubah. Stok tidak jadi disimpan.');
        if ($ownsTransaction) $pdo->commit();
        $intake['status']='diterima';
        $intake['pembelian_id']=$purchaseId;
        return $intake;
    } catch (Throwable $error) {
        if ($ownsTransaction&&$pdo->inTransaction()) $pdo->rollBack();
        throw $error;
    }
}
/** Cek tabel/kolom agar halaman lama tetap berjalan sebelum migrasi dijalankan. */
function db_has_table(string $table): bool {
    static $cache=[];
    $key=strtolower($table);
    if (!isset($cache[$key])) {
        $s=db()->prepare('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?');
        $s->execute([$table]);
        $cache[$key]=(int)$s->fetchColumn()>0;
    }
    return $cache[$key];
}
/** Cek apakah kolom ada (hasil di-cache). Dipakai agar kode tetap jalan di database yang belum dimigrasi. */
function db_has_column(string $table, string $column): bool {
    static $cache=[];
    $key=$table.'.'.$column;
    if (!isset($cache[$key])) {
        $s=db()->prepare('SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND COLUMN_NAME=?');
        $s->execute([$table,$column]);
        $cache[$key]=(int)$s->fetchColumn()>0;
    }
    return $cache[$key];
}

function delivery_setting(string $key, string $default='0'): string {
    $statement=db()->prepare('SELECT nilai FROM pengaturan WHERE kunci=? LIMIT 1');
    $statement->execute([$key]);
    $value=$statement->fetchColumn();
    return $value===false?$default:(string)$value;
}

function haversine_km(float $lat1, float $lng1, float $lat2, float $lng2): float {
    $earthRadius=6371.0;
    $dLat=deg2rad($lat2-$lat1);
    $dLng=deg2rad($lng2-$lng1);
    $a=sin($dLat/2)**2+cos(deg2rad($lat1))*cos(deg2rad($lat2))*sin($dLng/2)**2;
    return $earthRadius*2*atan2(sqrt($a),sqrt(max(0.0,1-$a)));
}

/** Locks the delivery and available courier rows before assigning one courier. */
function assign_nearest_courier(PDO $pdo, int $deliveryId, int $gpsFreshnessSeconds=900): array {
    $ownsTransaction=!$pdo->inTransaction();
    if ($ownsTransaction) $pdo->beginTransaction();
    try {
        $delivery=$pdo->prepare("SELECT pg.*,a.latitude,a.longitude FROM pengiriman pg JOIN alamat_pengiriman a ON a.id=pg.alamat_pengiriman_id WHERE pg.id=? FOR UPDATE");
        $delivery->execute([$deliveryId]);
        $deliveryRow=$delivery->fetch();
        if (!$deliveryRow) throw new RuntimeException('Data pengiriman tidak ditemukan.');
        if ($deliveryRow['metode_pengiriman']!=='antar') throw new RuntimeException('Pesanan ambil di koperasi tidak memerlukan kurir.');
        if (!empty($deliveryRow['kurir_id'])) return ['assigned'=>true,'kurir_id'=>(int)$deliveryRow['kurir_id'],'reason'=>'Sudah memiliki kurir'];
        $lat=(float)$deliveryRow['latitude'];
        $lng=(float)$deliveryRow['longitude'];
        if (!is_finite($lat)||!is_finite($lng)||$lat < -90 || $lat > 90 || $lng < -180 || $lng > 180) throw new RuntimeException('Koordinat tujuan pengiriman tidak valid.');

        $candidateStatement=$pdo->prepare(
            "SELECT cp.user_id,cp.latitude,cp.longitude,cp.gps_updated_at
             FROM kurir_profile cp
             JOIN users u ON u.id=cp.user_id AND u.role='kurir' AND u.aktif=1
             WHERE cp.aktif=1 AND cp.tersedia=1
               AND cp.latitude IS NOT NULL AND cp.longitude IS NOT NULL
               AND cp.gps_updated_at >= (NOW() - INTERVAL ? SECOND)
               AND NOT EXISTS (
                 SELECT 1 FROM pengiriman pg2
                 WHERE pg2.kurir_id=cp.user_id
                   AND pg2.status_pengiriman NOT IN ('telah_sampai','dibatalkan')
               )
             ORDER BY cp.user_id FOR UPDATE"
        );
        $candidateStatement->execute([$gpsFreshnessSeconds]);
        $nearest=null;
        $nearestDistance=INF;
        foreach($candidateStatement->fetchAll() as $candidate) {
            $distance=haversine_km($lat,$lng,(float)$candidate['latitude'],(float)$candidate['longitude']);
            if ($distance<$nearestDistance) {
                $nearest=$candidate;
                $nearestDistance=$distance;
            }
        }
        if (!$nearest) {
            $pdo->prepare("UPDATE pengiriman SET kurir_id=NULL,status_pengiriman='menunggu_penugasan',updated_at=NOW() WHERE id=?")
                ->execute([$deliveryId]);
            $pdo->prepare("INSERT INTO riwayat_pengiriman(pengiriman_id,status,keterangan) VALUES(?,'menunggu_penugasan','Belum ada kurir aktif dengan GPS terbaru yang tersedia')")
                ->execute([$deliveryId]);
            if ($ownsTransaction) $pdo->commit();
            return ['assigned'=>false,'kurir_id'=>null,'reason'=>'Tidak ada kurir tersedia'];
        }

        $courierId=(int)$nearest['user_id'];
        $update=$pdo->prepare("UPDATE pengiriman SET kurir_id=?,status_pengiriman='kurir_ditemukan',waktu_penugasan=NOW(),updated_at=NOW() WHERE id=? AND kurir_id IS NULL");
        $update->execute([$courierId,$deliveryId]);
        if ($update->rowCount()!==1) throw new RuntimeException('Penugasan berubah saat diproses. Muat ulang data.');
        $pdo->prepare("UPDATE kurir_profile SET tersedia=0,updated_at=NOW() WHERE user_id=?")->execute([$courierId]);
        $pdo->prepare("INSERT INTO riwayat_pengiriman(pengiriman_id,status,keterangan) VALUES(?,'kurir_ditemukan',?)")
            ->execute([$deliveryId,'Kurir terdekat ditugaskan otomatis (jarak '.number_format($nearestDistance,2,'.','').' km)']);
        if ($ownsTransaction) $pdo->commit();
        return ['assigned'=>true,'kurir_id'=>$courierId,'distance'=>$nearestDistance];
    } catch (Throwable $error) {
        if ($ownsTransaction&&$pdo->inTransaction()) $pdo->rollBack();
        throw $error;
    }
}
/** Catat mutasi stok; menautkan ke pesanan bila kolom pesanan_id tersedia. */
function record_stock_movement(PDO $pdo, int $productId, string $type, int $quantity, int $before, int $after, string $note, int $userId, ?int $orderId=null): void {
    if ($orderId!==null && db_has_column('mutasi_stok','pesanan_id')) {
        $pdo->prepare('INSERT INTO mutasi_stok(produk_id,tipe,jumlah,stok_sebelum,stok_sesudah,keterangan,user_id,pesanan_id) VALUES(?,?,?,?,?,?,?,?)')
            ->execute([$productId,$type,$quantity,$before,$after,$note,$userId,$orderId]);
        return;
    }
    $pdo->prepare('INSERT INTO mutasi_stok(produk_id,tipe,jumlah,stok_sebelum,stok_sesudah,keterangan,user_id) VALUES(?,?,?,?,?,?,?)')
        ->execute([$productId,$type,$quantity,$before,$after,$note,$userId]);
}
/**
 * Konfirmasi / tolak / selesaikan pesanan anggota dalam satu transaksi.
 * Mengembalikan [pesan, tipe_alert]. Kesalahan yang bisa dipahami pengguna dilempar sebagai RuntimeException.
 * Dipanggil ulang pada status yang sudah sama (mis. klik ganda) -> dianggap sudah beres, bukan error.
 */
function process_order_action(PDO $pdo, int $orderId, string $action, int $userId, string $reason=''): array {
    if ($orderId<1||!in_array($action,['confirm','reject','complete'],true)) {
        throw new RuntimeException('Permintaan tindakan pesanan tidak valid. Muat ulang halaman lalu coba kembali.');
    }
    $reason=trim($reason);
    if (mb_strlen($reason)>255) throw new RuntimeException('Alasan penolakan maksimal 255 karakter.');
    $ownsTransaction=!$pdo->inTransaction();
    if ($ownsTransaction) $pdo->beginTransaction();
    try {
        $statement=$pdo->prepare('SELECT * FROM pesanan WHERE id=? FOR UPDATE');
        $statement->execute([$orderId]);
        $order=$statement->fetch();
        $statement->closeCursor();
        if (!$order) throw new RuntimeException('Pesanan tidak ditemukan.');
        $status=strtolower(trim((string)$order['status']));
        $number=(string)$order['nomor_pesanan'];

        // Klik ganda / halaman basi: tujuan sudah tercapai, jangan tampilkan sebagai error.
        $already=['confirm'=>['diproses','selesai'],'reject'=>['ditolak'],'complete'=>['selesai']];
        if (in_array($status,$already[$action],true)) {
            if ($ownsTransaction) $pdo->rollBack();
            $label=['diproses'=>'sedang diproses','selesai'=>'sudah selesai','ditolak'=>'sudah ditolak'][$status];
            return ['Pesanan '.$number.' '.$label.'. Tidak ada perubahan baru.','info'];
        }
        $allowed=['confirm'=>['menunggu'],'reject'=>['menunggu','diproses'],'complete'=>['diproses']];
        if (!in_array($status,$allowed[$action],true)) {
            $text=['confirm'=>'dikonfirmasi','reject'=>'ditolak','complete'=>'diselesaikan'][$action];
            throw new RuntimeException('Pesanan '.$number.' berstatus '.($status!==''?ucfirst($status):'tidak dikenal').' sehingga tidak dapat '.$text.'. Muat ulang halaman untuk melihat status terbaru.');
        }

        $statement=$pdo->prepare('SELECT produk_id,SUM(jumlah) AS jumlah FROM detail_pesanan WHERE pesanan_id=? GROUP BY produk_id ORDER BY produk_id');
        $statement->execute([$orderId]);
        $items=$statement->fetchAll();
        $statement->closeCursor();

        $newStatus=['confirm'=>'diproses','reject'=>'ditolak','complete'=>'selesai'][$action];
        $set=['status=?']; $params=[$newStatus];
        $notice='';
        if ($action==='confirm') {
            if (!$items) throw new RuntimeException('Pesanan '.$number.' tidak memiliki rincian produk, jadi tidak bisa dikonfirmasi. Tolak pesanan ini.');
            $notice='Pesanan '.$number.' dikonfirmasi dan sedang diproses.';
        } elseif ($action==='reject') {
            $lockProduct=$pdo->prepare('SELECT stok FROM produk WHERE id=? FOR UPDATE');
            $addStock=$pdo->prepare('UPDATE produk SET stok=stok+? WHERE id=?');
            $restored=0;
            foreach ($items as $item) {
                $productId=(int)$item['produk_id']; $quantity=(int)$item['jumlah'];
                $lockProduct->execute([$productId]);
                $stockValue=$lockProduct->fetchColumn();
                $lockProduct->closeCursor();
                if ($stockValue===false) continue; // produk sudah dihapus permanen: tidak ada stok yang perlu dikembalikan
                $before=(int)$stockValue;
                if ($before>4294967295-$quantity) throw new RuntimeException('Pengembalian stok melebihi kapasitas stok produk.');
                $addStock->execute([$quantity,$productId]);
                record_stock_movement($pdo,$productId,'masuk',$quantity,$before,$before+$quantity,'Pengembalian stok pesanan ditolak '.$number,$userId,$orderId);
                $restored++;
            }
            $notice='Pesanan '.$number.' ditolak'.($restored?' dan stok dikembalikan.':'. Tidak ada stok yang perlu dikembalikan.');
            if (db_has_table('pengiriman')) {
                $delivery=$pdo->prepare('SELECT id,kurir_id FROM pengiriman WHERE pesanan_id=?');
                $delivery->execute([$orderId]);$deliveryRow=$delivery->fetch();
                if ($deliveryRow) {
                    $pdo->prepare("UPDATE pengiriman SET status_pengiriman='dibatalkan',updated_at=NOW() WHERE id=?")->execute([(int)$deliveryRow['id']]);
                    if (!empty($deliveryRow['kurir_id'])) $pdo->prepare('UPDATE kurir_profile SET tersedia=1,updated_at=NOW() WHERE user_id=?')->execute([(int)$deliveryRow['kurir_id']]);
                }
            }
        } else { // complete
            if (!$items) throw new RuntimeException('Pesanan '.$number.' tidak memiliki rincian produk, jadi tidak bisa diselesaikan. Tolak pesanan ini.');
            $saleNumber='JUAL-'.date('YmdHis').'-'.random_int(1000,9999);
            $pdo->prepare("INSERT INTO penjualan(nomor_transaksi,total,dibayar,kembalian,user_id,status) VALUES(?,?,?,0,?,'sah')")
                ->execute([$saleNumber,$order['total'],$order['total'],$userId]);
            $saleId=(int)$pdo->lastInsertId();
            $statement=$pdo->prepare('SELECT produk_id,jumlah,harga_satuan,subtotal FROM detail_pesanan WHERE pesanan_id=? ORDER BY id');
            $statement->execute([$orderId]);
            $insertDetail=$pdo->prepare('INSERT INTO detail_penjualan(penjualan_id,produk_id,jumlah,harga_satuan,subtotal) VALUES(?,?,?,?,?)');
            foreach ($statement->fetchAll() as $item) $insertDetail->execute([$saleId,$item['produk_id'],$item['jumlah'],$item['harga_satuan'],$item['subtotal']]);
            if (db_has_table('pengiriman')) {
                $delivery=$pdo->prepare('SELECT id,kurir_id,metode_pengiriman FROM pengiriman WHERE pesanan_id=?');
                $delivery->execute([$orderId]);$deliveryRow=$delivery->fetch();
                if ($deliveryRow) {
                    $pdo->prepare("UPDATE pengiriman SET status_pengiriman='telah_sampai',waktu_selesai=COALESCE(waktu_selesai,NOW()),updated_at=NOW() WHERE id=?")->execute([(int)$deliveryRow['id']]);
                    if (!empty($deliveryRow['kurir_id'])) $pdo->prepare('UPDATE kurir_profile SET tersedia=1,updated_at=NOW() WHERE user_id=?')->execute([(int)$deliveryRow['kurir_id']]);
                }
            }
            $set[]='penjualan_id=?'; $params[]=$saleId;
            $notice='Pesanan '.$number.' selesai dan penjualan '.$saleNumber.' telah dicatat.';
        }
        if (db_has_column('pesanan','ditangani_oleh')) { $set[]='ditangani_oleh=?'; $params[]=$userId; }
        if (db_has_column('pesanan','status_diubah_pada')) $set[]='status_diubah_pada=NOW()';
        if ($action==='reject' && db_has_column('pesanan','alasan_tolak')) { $set[]='alasan_tolak=?'; $params[]=$reason!==''?$reason:null; }
        $params[]=$orderId; $params[]=$status;
        $update=$pdo->prepare('UPDATE pesanan SET '.implode(',',$set).' WHERE id=? AND LOWER(TRIM(status))=?');
        $update->execute($params);
        if ($update->rowCount()!==1) throw new RuntimeException('Status pesanan berubah saat diproses. Muat ulang halaman lalu coba lagi.');
        audit('PESANAN_'.strtoupper($action),$number);
        if ($ownsTransaction) $pdo->commit();
        return [$notice,'success'];
    } catch (Throwable $error) {
        if ($ownsTransaction&&$pdo->inTransaction()) $pdo->rollBack();
        throw $error;
    }
}
function layout_start(string $title): void {
    $u=current_user(); $flash=take_flash();
    $menu=menu_for_role($u['role']??'');
    ?><!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title><?=e($title)?> - KOPERASI Digital</title><link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet"><link href="assets/style.css?v=<?=filemtime(dirname(__DIR__,2).'/public/assets/style.css')?>" rel="stylesheet"></head><body class="admin-body">
    <div class="app-shell"><aside class="sidebar" id="admin-navigation"><a class="brand" href="index.php"><img class="brand-mark" src="assets/logo-kopdes.jpg" alt="Logo Koperasi"><span><b>KOPERASI</b><small>Digital</small></span></a><nav class="admin-navigation" aria-label="Navigasi aplikasi"><div class="nav-label">MENU UTAMA</div>
    <?php foreach ($menu as $k=>$label): ?>
    <a class="nav-link-custom <?=($_GET['page']??'dashboard')===$k?'active':''?>" href="index.php?page=<?=$k?>"><span class="nav-dot"></span><?=e($label)?></a><?php endforeach; ?>
    </nav><div class="sidebar-bottom"><div class="user-chip"><div class="avatar"><?=e(strtoupper(substr($u['nama']??'U',0,1)))?></div><div><b><?=e($u['nama']??'Pengguna')?></b><small><?=e(role_label($u['role']??''))?></small></div></div><a class="nav-link-custom <?=in_array($_GET['page']??'', ['password','pengaturan'], true)?'active':''?>" href="index.php?page=pengaturan"><span class="nav-dot"></span>Pengaturan</a><a class="nav-link-custom" href="index.php?page=logout"><span class="nav-dot"></span>Keluar</a></div></aside><button class="nav-backdrop" type="button" aria-label="Tutup navigasi" data-mobile-nav-close></button>
    <main class="main-area"><header class="topbar"><button class="mobile-nav-toggle admin-nav-toggle" type="button" aria-label="Buka navigasi" aria-controls="admin-navigation" aria-expanded="false" data-mobile-nav-toggle><span></span><span></span><span></span></button><div class="page-heading"><span class="eyebrow">SISTEM INFORMASI KOPERASI DESA</span><h1><?=e($title)?></h1></div><div class="topbar-right"><span class="status-pill"><i></i> Sistem lokal</span><span class="today"><?=date('d M Y')?></span><span class="topbar-divider"></span><span class="topbar-profile"><span class="avatar"><?=e(strtoupper(substr($u['nama']??'U',0,1)))?></span><span><b><?=e($u['nama']??'Pengguna')?></b><small><?=e(role_label($u['role']??''))?></small></span></span></div></header><section class="content-area">
    <?php if ($flash): ?><div class="alert alert-<?=e($flash['type'])?> alert-dismissible fade show" role="alert"><?=e($flash['message'])?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div><?php endif;
}
function layout_end(): void { ?></section><footer class="footer">KOPERASI Digital <span>•</span> Sistem informasi koperasi desa</footer></main></div><script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script><script src="assets/app.js?v=<?=filemtime(dirname(__DIR__,2).'/public/assets/app.js')?>"></script></body></html><?php }
function post_only(): void { if ($_SERVER['REQUEST_METHOD'] !== 'POST') legacy_redirect('index.php'); verify_csrf(); }
