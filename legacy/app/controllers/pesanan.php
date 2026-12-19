<?php
require_page('pesanan');
$pdo=db();

if ($_SERVER['REQUEST_METHOD']==='POST') {
    if (!csrf_valid()) {
        // Sesi/token basi: jangan tampilkan halaman putih, kembalikan admin ke daftar dengan petunjuk jelas.
        flash('Sesi formulir sudah kedaluwarsa. Halaman dimuat ulang, silakan ulangi tindakan Anda.','danger');
        legacy_redirect('index.php?page=pesanan');
    }
    $postedAction=$_POST['order_action']??'';
    $action=is_string($postedAction)?strtolower(trim($postedAction)):'';
    $orderId=is_scalar($_POST['pesanan_id']??null)?(int)$_POST['pesanan_id']:0;
    $reason=is_string($_POST['alasan']??null)?$_POST['alasan']:'';
    $returnStatus=is_string($_POST['filter']??null)?$_POST['filter']:'';
    try {
        [$message,$type]=process_order_action($pdo,$orderId,$action,(int)current_user()['id'],$reason);
        flash($message,$type);
    } catch (Throwable $e) {
        if (!$e instanceof RuntimeException) error_log('Order update failed: '.$e->getMessage());
        flash($e instanceof RuntimeException?$e->getMessage():'Perubahan pesanan gagal disimpan. Muat ulang halaman lalu coba lagi.','danger');
    }
    legacy_redirect('index.php?page=pesanan'.(in_array($returnStatus,['menunggu','diproses','selesai','ditolak'],true)?'&status='.$returnStatus:''));
}

$statuses=['menunggu'=>'Menunggu','diproses'=>'Diproses','selesai'=>'Selesai','ditolak'=>'Ditolak'];
$filter=is_string($_GET['status']??null)&&isset($statuses[$_GET['status']])?$_GET['status']:'';
$counts=array_fill_keys(array_keys($statuses),0);
foreach ($pdo->query('SELECT status,COUNT(*) AS jumlah FROM pesanan GROUP BY status')->fetchAll() as $row) {
    if (isset($counts[$row['status']])) $counts[$row['status']]=(int)$row['jumlah'];
}
$tracked=db_has_column('pesanan','ditangani_oleh')&&db_has_column('pesanan','alasan_tolak');
$handlerSelect=$tracked?',u.nama AS penangan':',NULL AS penangan';
$handlerJoin=$tracked?' LEFT JOIN users u ON u.id=p.ditangani_oleh':'';
// Pesanan yang menunggu tindakan selalu tampil paling atas.
$sql="SELECT p.*,a.nama AS anggota,a.nomor_anggota$handlerSelect FROM pesanan p JOIN anggota a ON a.id=p.anggota_id$handlerJoin"
    .($filter!==''?' WHERE p.status=?':'')
    ." ORDER BY FIELD(p.status,'menunggu','diproses','selesai','ditolak'),p.created_at DESC,p.id DESC LIMIT 150";
$statement=$pdo->prepare($sql);
$statement->execute($filter!==''?[$filter]:[]);
$orders=$statement->fetchAll();
$details=[];
if ($orders) {
    $ids=array_column($orders,'id');
    $placeholders=implode(',',array_fill(0,count($ids),'?'));
    $statement=$pdo->prepare("SELECT pesanan_id,kode_produk,nama_produk,jumlah,harga_satuan,subtotal FROM detail_pesanan WHERE pesanan_id IN ($placeholders) ORDER BY id");
    $statement->execute($ids);
    foreach ($statement->fetchAll() as $item) $details[$item['pesanan_id']][]=$item;
}
$tagClass=['menunggu'=>'tag-red','diproses'=>'tag-green','selesai'=>'tag-green','ditolak'=>'tag-red'];
/** Satu tombol aksi = satu form kecil; aksi dikirim lewat input tersembunyi (tidak bergantung pada nilai tombol). */
$orderForm=static function(array $order,string $action,string $label,string $buttonClass,string $confirm='',bool $withReason=false) use ($filter,$tracked): string {
    $html='<form method="post" action="index.php?page=pesanan"'.($confirm!==''?' data-confirm="'.e($confirm).'"':'').($action==='complete'?' class="order-complete-form"':'').'>'
        .'<input type="hidden" name="csrf" value="'.e(legacy_csrf_token()).'">'
        .'<input type="hidden" name="pesanan_id" value="'.(int)$order['id'].'">'
        .'<input type="hidden" name="order_action" value="'.e($action).'">'
        .'<input type="hidden" name="filter" value="'.e($filter).'">';
    if ($withReason&&$tracked) $html.='<input class="form-control form-control-sm mb-1" type="text" name="alasan" maxlength="255" placeholder="Alasan (opsional)" aria-label="Alasan penolakan">';
    return $html.'<button class="btn btn-sm '.$buttonClass.'" type="submit">'.$label.'</button></form>';
};
layout_start('Pesanan');
?>
<div class="section-heading"><div><h3>Pesanan marketplace</h3><p>Siapkan pesanan pangan warga, perbarui status distribusi/pengambilan, lalu catat pembayaran saat selesai.</p></div></div>
<nav class="d-flex flex-wrap gap-2 mb-3" aria-label="Filter status pesanan">
    <a class="btn btn-sm <?=$filter===''?'btn-green':'btn-outline-green'?>" href="index.php?page=pesanan">Semua (<?=array_sum($counts)?>)</a>
    <?php foreach($statuses as $key=>$label):?><a class="btn btn-sm <?=$filter===$key?'btn-green':'btn-outline-green'?>" href="index.php?page=pesanan&amp;status=<?=$key?>"><?=e($label)?> (<?=$counts[$key]?>)</a><?php endforeach;?>
</nav>
<div class="table-card"><div class="table-responsive"><table class="table align-middle"><thead><tr><th>Nomor / Anggota</th><th>Produk</th><th>Total</th><th>Status</th><th>Waktu</th><th>Aksi</th></tr></thead><tbody>
<?php if(!$orders):?><tr><td colspan="6" class="empty-state">Belum ada pesanan<?=$filter!==''?' dengan status '.e(strtolower($statuses[$filter])):' anggota'?>.</td></tr><?php endif;?>
<?php foreach($orders as $order):?><tr>
    <td><b><?=e($order['nomor_pesanan'])?></b><small class="d-block text-muted"><?=e($order['anggota'])?> · <?=e($order['nomor_anggota'])?></small></td>
    <td><?php foreach($details[$order['id']]??[] as $item):?><div><?=e($item['nama_produk'])?> × <?=e($item['jumlah'])?> <small class="text-muted">(<?=rupiah($item['subtotal'])?>)</small></div><?php endforeach;?><?php if(empty($details[$order['id']])):?><small class="text-danger">Rincian produk tidak ada</small><?php endif;?></td>
    <td class="fw-semibold"><?=rupiah($order['total'])?></td>
    <td><span class="tag <?=$tagClass[$order['status']]??'tag-muted'?>"><?=e(ucfirst((string)$order['status']))?></span><?php if(!empty($order['penangan'])):?><small class="d-block text-muted">oleh <?=e($order['penangan'])?></small><?php endif;?><?php if($order['status']==='ditolak'&&!empty($order['alasan_tolak'])):?><small class="d-block text-muted">Alasan: <?=e($order['alasan_tolak'])?></small><?php endif;?></td>
    <td><?=e($order['created_at'])?></td>
    <td><div class="order-admin-actions">
    <?php if($order['status']==='menunggu'):?>
        <?=$orderForm($order,'confirm','Konfirmasi','btn-green')?>
        <?=$orderForm($order,'reject','Tolak','btn-outline-danger','Tolak pesanan ini dan kembalikan stok ke katalog?',true)?>
    <?php elseif($order['status']==='diproses'):?>
        <?=$orderForm($order,'complete','Selesai &amp; catat pembayaran','btn-green')?>
        <?=$orderForm($order,'reject','Tolak','btn-outline-danger','Tolak pesanan ini dan kembalikan stok ke katalog?',true)?>
    <?php else:?><span class="text-muted small"><?=$order['penjualan_id']?'Penjualan #'.e($order['penjualan_id']):'—'?></span><?php endif;?>
    </div></td></tr><?php endforeach;?>
</tbody></table></div></div>
<div class="notice mt-3">Stok dikurangi ketika pesanan dibuat. Jika pesanan ditolak, stok dikembalikan. Tandai selesai setelah pesanan dikirim dan pembayaran diterima; transaksi penjualan akan dicatat otomatis.</div>
<?php layout_end(); ?>
