<?php
require_page('pengiriman');
$pdo=db();

if ($_SERVER['REQUEST_METHOD']==='POST') {
    post_only();
    $action=$_POST['action']??'';
    if ($action==='fee') {
        require_can('pengiriman.tarif');
        try {
            $fee=posted_decimal($_POST['biaya_pengiriman']??null,0,9999999999999.99);
            $pdo->prepare("INSERT INTO pengaturan(kunci,nilai) VALUES('biaya_pengiriman',?) ON DUPLICATE KEY UPDATE nilai=VALUES(nilai)")
                ->execute([(string)$fee]);
            $lat=$_POST['latitude_koperasi']??'';
            $lng=$_POST['longitude_koperasi']??'';
            $lat=(float)$lat;$lng=(float)$lng;
            if (!is_finite($lat)||$lat<-90||$lat>90||!is_finite($lng)||$lng<-180||$lng>180) throw new RuntimeException('Koordinat koperasi tidak valid.');
            $pdo->prepare("INSERT INTO pengaturan(kunci,nilai) VALUES('latitude_koperasi',?) ON DUPLICATE KEY UPDATE nilai=VALUES(nilai)")
                ->execute([(string)$lat]);
            $pdo->prepare("INSERT INTO pengaturan(kunci,nilai) VALUES('longitude_koperasi',?) ON DUPLICATE KEY UPDATE nilai=VALUES(nilai)")
                ->execute([(string)$lng]);
            audit('PENGATURAN_PENGIRIMAN','Tarif dan titik koperasi diperbarui');
            flash('Pengaturan biaya dan lokasi koperasi berhasil disimpan.');
        } catch (Throwable $e) {
            flash($e instanceof RuntimeException?$e->getMessage():'Pengaturan pengiriman gagal disimpan.','danger');
        }
        legacy_redirect('index.php?page=pengiriman');
    }
    if (in_array($action,['assign','reassign'],true)) {
        require_can('pengiriman.tugaskan');
        $deliveryId=(int)($_POST['pengiriman_id']??0);
        $courierId=(int)($_POST['kurir_id']??0);
        try {
            $pdo->beginTransaction();
            $delivery=$pdo->prepare("SELECT * FROM pengiriman WHERE id=? FOR UPDATE");
            $delivery->execute([$deliveryId]);$row=$delivery->fetch();
            if (!$row||$row['metode_pengiriman']!=='antar') throw new RuntimeException('Pengiriman tidak ditemukan atau metode penerimaan bukan Antar ke Rumah.');
            $courier=$pdo->prepare("SELECT u.id,cp.tersedia FROM users u JOIN kurir_profile cp ON cp.user_id=u.id WHERE u.id=? AND u.role='kurir' AND u.aktif=1 AND cp.aktif=1 FOR UPDATE");
            $courier->execute([$courierId]);$courierRow=$courier->fetch();
            if (!$courierRow) throw new RuntimeException('Kurir tidak aktif atau tidak ditemukan.');
            if ((int)$courierRow['tersedia']!==1 && $action==='assign') throw new RuntimeException('Kurir sedang bertugas atau tidak tersedia.');
            $oldCourier=(int)$row['kurir_id'];
            if ($oldCourier && $oldCourier!==$courierId) {
                $pdo->prepare('UPDATE kurir_profile SET tersedia=1,updated_at=NOW() WHERE user_id=?')->execute([$oldCourier]);
            }
            $pdo->prepare("UPDATE pengiriman SET kurir_id=?,status_pengiriman='kurir_ditemukan',waktu_penugasan=NOW(),updated_at=NOW() WHERE id=?")
                ->execute([$courierId,$deliveryId]);
            $pdo->prepare('UPDATE kurir_profile SET tersedia=0,updated_at=NOW() WHERE user_id=?')->execute([$courierId]);
            $pdo->prepare("INSERT INTO riwayat_pengiriman(pengiriman_id,status,keterangan,user_id) VALUES(?,'kurir_ditemukan',?,?)")
                ->execute([$deliveryId,$action==='reassign'?'Tugas dipindahkan oleh admin':'Kurir ditugaskan manual oleh admin',(int)current_user()['id']]);
            $pdo->commit();
            audit('PENUGASAN_KURIR','Pengiriman '.$deliveryId.' ditugaskan ke kurir '.$courierId);
            flash('Penugasan kurir berhasil disimpan.');
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            flash($e instanceof RuntimeException?$e->getMessage():'Penugasan kurir gagal disimpan.','danger');
        }
        legacy_redirect('index.php?page=pengiriman');
    }
}

$statusFilter=is_string($_GET['status']??null)?$_GET['status']:'';
$courierFilter=is_string($_GET['kurir']??null)?$_GET['kurir']:'';
$dateFilter=is_string($_GET['tanggal']??null)?$_GET['tanggal']:'';
$where=[];$params=[];
if (in_array($statusFilter,['menunggu_penugasan','kurir_ditemukan','menuju_koperasi','sedang_diantar','telah_sampai','dibatalkan'],true)) {$where[]='pg.status_pengiriman=?';$params[]=$statusFilter;}
if ($courierFilter!==''&&(int)$courierFilter>0) {$where[]='pg.kurir_id=?';$params[]=(int)$courierFilter;}
if (preg_match('/^\d{4}-\d{2}-\d{2}$/',$dateFilter)) {$where[]='DATE(pg.created_at)=?';$params[]=$dateFilter;}
$sql="SELECT pg.*,p.nomor_pesanan,p.anggota_id,a.nama AS anggota,u.nama AS nama_kurir,a2.nama_penerima,a2.nomor_telepon,a2.alamat_lengkap,a2.latitude,a2.longitude
FROM pengiriman pg JOIN pesanan p ON p.id=pg.pesanan_id JOIN anggota a ON a.id=p.anggota_id
LEFT JOIN users u ON u.id=pg.kurir_id LEFT JOIN alamat_pengiriman a2 ON a2.id=pg.alamat_pengiriman_id";
if ($where) $sql.=' WHERE '.implode(' AND ',array_diff($where,[ ]));
$sql.=' ORDER BY FIELD(pg.status_pengiriman,\'menunggu_penugasan\',\'kurir_ditemukan\',\'menuju_koperasi\',\'sedang_diantar\',\'telah_sampai\',\'dibatalkan\'),pg.created_at DESC';
$statement=$pdo->prepare($sql);$statement->execute($params);$deliveries=$statement->fetchAll();
$couriers=$pdo->query("SELECT u.id,u.nama,u.aktif,cp.tersedia,cp.latitude,cp.longitude,cp.gps_updated_at,cp.nomor_telepon
FROM users u LEFT JOIN kurir_profile cp ON cp.user_id=u.id WHERE u.role='kurir' ORDER BY u.nama")->fetchAll();
$fee=(float)delivery_setting('biaya_pengiriman','0');
$coopLat=delivery_setting('latitude_koperasi','-6.2000000');
$coopLng=delivery_setting('longitude_koperasi','106.8166667');
$statusLabels=['menunggu_penugasan'=>'Menunggu Penugasan','kurir_ditemukan'=>'Kurir Ditemukan','menuju_koperasi'=>'Menuju Koperasi','sedang_diantar'=>'Sedang Diantar','telah_sampai'=>'Telah Sampai','dibatalkan'=>'Dibatalkan'];
layout_start('Pengiriman');
?>
<div class="section-heading"><div><h3>Pengelolaan pengiriman</h3><p>Monitoring kurir, antrean pengiriman, dan penugasan pesanan anggota.</p></div></div>
<div class="two-column">
<div class="table-card">
<form class="d-flex flex-wrap gap-2 mb-3" method="get">
<input type="hidden" name="page" value="pengiriman">
<select name="status" class="form-select form-select-sm" style="width:auto"><option value="">Semua status</option><?php foreach($statusLabels as $key=>$label):?><option value="<?=$key?>" <?=$statusFilter=== $key?'selected':''?>><?=e($label)?></option><?php endforeach;?></select>
<select name="kurir" class="form-select form-select-sm" style="width:auto"><option value="">Semua kurir</option><?php foreach($couriers as $courier):?><option value="<?=$courier['id']?>" <?=$courierFilter==(string)$courier['id']?'selected':''?>><?=e($courier['nama'])?></option><?php endforeach;?></select>
<input type="date" name="tanggal" class="form-control form-control-sm" style="width:auto" value="<?=e($dateFilter)?>">
<button class="btn btn-sm btn-outline-green">Filter</button>
</form>
<div class="table-responsive"><table class="table align-middle"><thead><tr><th>Pesanan / Anggota</th><th>Metode</th><th>Status</th><th>Kurir</th><th>Aksi</th></tr></thead><tbody>
<?php foreach($deliveries as $delivery):?><tr>
<td><b><?=e($delivery['nomor_pesanan'])?></b><small class="d-block text-muted"><?=e($delivery['anggota'])?></small><?php if($delivery['alamat_lengkap']):?><small class="d-block"><?=e($delivery['alamat_lengkap'])?></small><?php endif;?></td>
<td><?=e($delivery['metode_pengiriman']==='antar'?'Antar ke Rumah':'Ambil di Koperasi')?><small class="d-block text-muted"><?=rupiah($delivery['biaya_pengiriman'])?></small></td>
<td><span class="tag <?=$delivery['status_pengiriman']==='telah_sampai'?'tag-green':'tag-red'?>"><?=e($statusLabels[$delivery['status_pengiriman']]??str_replace('_',' ',ucfirst($delivery['status_pengiriman'])))?></span></td>
<td><?=e($delivery['nama_kurir']?:'Belum ditugaskan')?></td>
<td><?php if($delivery['metode_pengiriman']==='antar'&&!in_array($delivery['status_pengiriman'],['telah_sampai','dibatalkan'],true)):?><form method="post" class="d-flex gap-1"><input type="hidden" name="csrf" value="<?=e(legacy_csrf_token())?>"><input type="hidden" name="action" value="<?=e($delivery['kurir_id']?'reassign':'assign')?>"><input type="hidden" name="pengiriman_id" value="<?=$delivery['id']?>"><select name="kurir_id" class="form-select form-select-sm" required><option value="">Pilih kurir</option><?php foreach($couriers as $courier): if(!(int)$courier['aktif']||(!(int)$courier['tersedia']&&(int)$courier['id']!== (int)$delivery['kurir_id']))continue;?><option value="<?=$courier['id']?>"><?=e($courier['nama'])?><?=((int)$courier['tersedia']?' - tersedia':' - tugas lama')?></option><?php endforeach;?></select><button class="btn btn-sm btn-green"><?=($delivery['kurir_id']?'Pindah':'Tugaskan')?></button></form><?php else:?><span class="text-muted small">—</span><?php endif;?></td>
</tr><?php endforeach;?>
<?php if(!$deliveries):?><tr><td colspan="5" class="empty-state">Tidak ada pengiriman.</td></tr><?php endif;?>
</tbody></table></div>
</div>
<div class="form-card">
<h3>Daftar kurir</h3>
<div class="table-responsive mb-4"><table class="table"><thead><tr><th>Kurir</th><th>Status</th><th>Lokasi terakhir</th></tr></thead><tbody>
<?php foreach($couriers as $courier):?><tr><td><b><?=e($courier['nama'])?></b><?php if($courier['nomor_telepon']):?><small class="d-block text-muted"><?=e($courier['nomor_telepon'])?></small><?php endif;?></td><td><?=!(int)$courier['aktif']?'Nonaktif':((int)$courier['tersedia']?'Tersedia':'Sedang bertugas')?></td><td><?php if($courier['latitude']&&$courier['longitude']):?><small><?=e($courier['latitude'])?>, <?=e($courier['longitude'])?><br><?=e($courier['gps_updated_at']?:'Belum diperbarui')?></small><?php else:?><small class="text-muted">Belum ada GPS</small><?php endif;?></td></tr><?php endforeach;?>
</tbody></table></div>
<h3>Tarif pengiriman</h3>
<form method="post">
<input type="hidden" name="csrf" value="<?=e(legacy_csrf_token())?>"><input type="hidden" name="action" value="fee">
<label class="form-label">Biaya Antar ke Rumah</label><input name="biaya_pengiriman" type="number" min="0" step="100" class="form-control mb-2" value="<?=e((string)$fee)?>" required>
<label class="form-label">Latitude koperasi</label><input name="latitude_koperasi" type="number" step="0.0000001" class="form-control mb-2" value="<?=e($coopLat)?>" required>
<label class="form-label">Longitude koperasi</label><input name="longitude_koperasi" type="number" step="0.0000001" class="form-control mb-3" value="<?=e($coopLng)?>" required>
<button class="btn btn-green w-100">Simpan Pengaturan</button>
</form>
</div>
</div>
<link rel="stylesheet" href="assets/leaflet/leaflet.css">
<script src="assets/leaflet/leaflet.js"></script>
<?php layout_end(); ?>
