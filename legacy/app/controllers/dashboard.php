<?php
$pdo=db();
$stats=[
    ['label'=>'Penerimaan menunggu','value'=>(int)$pdo->query("SELECT COUNT(*) FROM penerimaan_hasil_tani WHERE status='menunggu'")->fetchColumn(),'sub'=>'Perlu pemeriksaan koperasi','icon'=>'◷'],
    ['label'=>'Produk tersedia','value'=>(int)$pdo->query("SELECT COUNT(*) FROM produk WHERE aktif=1")->fetchColumn(),'sub'=>'Jenis barang koperasi','icon'=>'▦'],
    ['label'=>'Stok menipis','value'=>(int)$pdo->query('SELECT COUNT(*) FROM produk WHERE aktif=1 AND stok<5')->fetchColumn(),'sub'=>'Perlu ditinjau','icon'=>'!'],
    ['label'=>'Pesanan menunggu','value'=>(int)$pdo->query("SELECT COUNT(*) FROM pesanan WHERE status='menunggu'")->fetchColumn(),'sub'=>'Permintaan anggota','icon'=>'◷'],
];
$stockValue=(float)$pdo->query('SELECT COALESCE(SUM(stok*harga_beli),0) FROM produk WHERE aktif=1')->fetchColumn();
$sales=(float)$pdo->query("SELECT COALESCE(SUM(total),0) FROM penjualan WHERE status='sah' AND DATE(created_at)=CURDATE()")->fetchColumn();
$recent=$pdo->query('SELECT nomor_transaksi,tipe,kategori,nominal,keterangan,created_at FROM kas ORDER BY created_at DESC LIMIT 8')->fetchAll();

layout_start('Dashboard Koperasi');
?>
<!-- ==== HERO SECTION (sesuai referensi) ==== -->
<div class="hero-section">
    <div class="hero-text">
        <span class="eyebrow light">KOPERASI Digital</span>
        <h2>Selamat datang, <?=e(current_user()['nama'])?></h2>
        <p>Kelola penerimaan hasil tani, stok pangan, pesanan, dan penjualan koperasi.</p>
        <a class="btn btn-primary" href="portal-anggota.php" target="_blank" rel="noopener">
            Buka marketplace ↗
        </a>
    </div>
    <div class="hero-illustration" aria-hidden="true">
        <span>🥬</span><span>🍅</span><span>🌾</span>
    </div>
</div>

<?php
// Include additional CSS for the new hero & card styles
echo '<link rel="stylesheet" href="assets/css/dashboard.css">';
?>

<!-- ==== STAT GRID (sama seperti sebelumnya) ==== -->
<div class="stat-grid">
    <?php foreach($stats as $stat): ?>
    <div class="stat-card">
        <div class="stat-top"><span><?=e($stat['label'])?></span><span class="stat-icon"><?=$stat['icon']?></span></div>
        <div class="stat-value"><?=e($stat['value'])?></div>
        <div class="stat-sub"><?=e($stat['sub'])?></div>
    </div>
    <?php endforeach; ?>
    <div class="stat-card">
        <div class="stat-top"><span>Nilai persediaan</span><span class="stat-icon">▤</span></div>
        <div class="stat-value"><?=rupiah($stockValue)?></div>
        <div class="stat-sub">Berdasarkan stok dan harga beli</div>
    </div>
    <div class="stat-card">
        <div class="stat-top"><span>Penjualan hari ini</span><span class="stat-icon">↗</span></div>
        <div class="stat-value"><?=rupiah($sales)?></div>
        <div class="stat-sub">Transaksi yang telah disahkan</div>
    </div>
</div>

<!-- ==== SECTION HEADING ==== -->
<div class="section-heading">
    <div>
        <h3>Aktivitas kas terbaru</h3>
        <p>Ringkasan kas masuk dan keluar koperasi.</p>
    </div>
    <div>
        <a class="btn btn-green btn-sm" href="index.php?page=penerimaan">Penerimaan hasil tani</a>
        <a class="btn btn-outline-green btn-sm" href="index.php?page=kas">Kelola kas</a>
    </div>
</div>

<!-- ==== RECENT KAS TABLE ==== -->
<div class="table-card">
    <div class="table-responsive">
        <table class="table align-middle">
            <thead>
                <tr>
                    <th>Nomor</th><th>Tipe</th><th>Kategori</th><th>Keterangan</th><th>Nominal</th><th>Waktu</th>
                </tr>
            </thead>
            <tbody>
                <?php if(!$recent): ?>
                <tr><td colspan="6" class="empty-state">Belum ada aktivitas kas tercatat.</td></tr>
                <?php endif; ?>
                <?php foreach($recent as $row): ?>
                <tr>
                    <td><?=e($row['nomor_transaksi'])?></td>
                    <td><?=e(ucfirst($row['tipe']))?></td>
                    <td><?=e($row['kategori'])?></td>
                    <td><?=e($row['keterangan'])?></td>
                    <td><?=rupiah($row['nominal'])?></td>
                    <td><?=e($row['created_at'])?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php
layout_end();
?>