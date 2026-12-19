<?php
require_page('anggota');
$pdo=db();
if ($_SERVER['REQUEST_METHOD']==='POST') {
    post_only();
    $action=$_POST['action']??'save';
    $id=(int)($_POST['id']??0);
    if ($action==='delete') {
        require_can('anggota.hapus');
        $check=$pdo->prepare('SELECT (SELECT COUNT(*) FROM pesanan WHERE anggota_id=?)+(SELECT COUNT(*) FROM simpanan WHERE anggota_id=?)+(SELECT COUNT(*) FROM pinjaman WHERE anggota_id=?)+(SELECT COUNT(*) FROM pengajuan_pinjaman WHERE anggota_id=?)');
        $check->execute([$id,$id,$id,$id]);
        if ($check->fetchColumn()) {
            $pdo->prepare("UPDATE anggota SET status='nonaktif' WHERE id=?")->execute([$id]);
            flash('Anggota memiliki riwayat transaksi atau layanan, statusnya diubah menjadi nonaktif.');
        } else {
            $pdo->prepare('DELETE FROM anggota WHERE id=?')->execute([$id]);
            flash('Data anggota berhasil dihapus.');
        }
        audit('ANGGOTA_HAPUS','ID '.$id);
        legacy_redirect('index.php?page=anggota');
    }
    if ($action==='save') {
        $number=trim((string)($_POST['nomor_anggota']??''));
        $nik=trim((string)($_POST['nik']??''));
        $name=trim((string)($_POST['nama']??''));
        $address=trim((string)($_POST['alamat']??''));
        $phone=trim((string)($_POST['no_hp']??''));
        $joined=$_POST['tanggal_bergabung']??date('Y-m-d');
        $status=$_POST['status']??'aktif';
        if (!$number||!$name||($nik!==''&&!preg_match('/^\d{16}$/',$nik))||!in_array($status,['aktif','nonaktif'],true)) {
            flash('Periksa kembali data. Nomor anggota dan nama wajib diisi; NIK harus berjumlah 16 digit.','danger');
            legacy_redirect('index.php?page=anggota'.($id?'&edit='.$id:''));
        }
        try {
            if ($id) {
                $statement=$pdo->prepare('UPDATE anggota SET nomor_anggota=?,nik=?,nama=?,alamat=?,no_hp=?,tanggal_bergabung=?,status=? WHERE id=?');
                $statement->execute([$number,$nik?:null,$name,$address,$phone,$joined,$status,$id]);
            } else {
                $statement=$pdo->prepare('INSERT INTO anggota(nomor_anggota,nik,nama,alamat,no_hp,tanggal_bergabung,status) VALUES(?,?,?,?,?,?,?)');
                $statement->execute([$number,$nik?:null,$name,$address,$phone,$joined,$status]);
            }
            audit($id?'ANGGOTA_EDIT':'ANGGOTA_TAMBAH',$number);
            flash('Data anggota berhasil disimpan.');
        } catch (PDOException $error) {
            if ($error->getCode()!=='23000') throw $error;
            flash('Nomor anggota atau NIK sudah digunakan.','danger');
        }
        legacy_redirect('index.php?page=anggota');
    }
}
$edit=null;
if (isset($_GET['edit'])) {
    $statement=$pdo->prepare('SELECT * FROM anggota WHERE id=?');
    $statement->execute([(int)$_GET['edit']]);
    $edit=$statement->fetch()?:null;
}
$query=trim((string)($_GET['q']??''));
$sql='SELECT * FROM anggota';$params=[];
if ($query!=='') {$sql.=' WHERE nama LIKE ? OR nomor_anggota LIKE ? OR nik LIKE ? OR no_hp LIKE ?';$params=array_fill(0,4,'%'.$query.'%');}
$sql.=' ORDER BY created_at DESC LIMIT 250';
$statement=$pdo->prepare($sql);$statement->execute($params);$rows=$statement->fetchAll();
layout_start('Data Anggota');
?>

<div class="section-heading member-page-heading"><div><span class="eyebrow">KEANGGOTAAN</span><h3>Daftar anggota koperasi</h3><p>Kelola identitas, informasi kontak, dan status keanggotaan.</p></div><a class="btn btn-green" href="#form-anggota"><span aria-hidden="true">＋</span> Tambah anggota</a></div>
<div class="two-column member-layout"><div class="table-card member-table-card"><form class="searchbar member-searchbar" method="get"><input type="hidden" name="page" value="anggota"><label class="member-search-field"><span aria-hidden="true">⌕</span><input class="form-control" name="q" value="<?=e($query)?>" placeholder="Cari nama, nomor anggota, NIK, atau telepon" aria-label="Cari anggota"></label><button class="btn btn-outline-green" type="submit">Cari anggota</button></form><div class="member-table-heading"><b>Anggota terdaftar</b><span><?=count($rows)?> anggota</span></div><div class="table-responsive"><table class="table align-middle"><thead><tr><th>Nama anggota</th><th>Nomor anggota</th><th>Telepon</th><th>Status</th><th>Aksi</th></tr></thead><tbody><?php if(!$rows):?><tr><td colspan="5" class="empty-state">Data anggota belum tersedia.</td></tr><?php endif;?><?php foreach($rows as $row):?><tr><td><span class="member-name-cell"><span class="member-avatar"><?=e(strtoupper(substr($row['nama'],0,1)))?></span><b><?=e($row['nama'])?></b></span></td><td><?=e($row['nomor_anggota'])?></td><td><?=e($row['no_hp']??'—')?></td><td><span class="tag <?=$row['status']==='aktif'?'tag-green':'tag-muted'?>"><?=e(ucfirst($row['status']))?></span></td><td class="actions member-row-actions"><a class="btn btn-sm btn-light" href="index.php?page=anggota&amp;edit=<?=$row['id']?>#form-anggota">Edit</a><?php if(can('anggota.hapus')):?><form method="post" onsubmit="return confirm('Hapus atau nonaktifkan anggota ini?')" class="d-inline"><input type="hidden" name="csrf" value="<?=e(legacy_csrf_token())?>"><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?=$row['id']?>"><button class="btn btn-sm btn-outline-danger" type="submit">Hapus</button></form><?php endif;?></td></tr><?php endforeach;?></tbody></table></div><div class="table-foot">Menampilkan <?=count($rows)?> anggota.</div></div>
<div class="form-card member-form-card" id="form-anggota"><div class="member-form-heading"><span class="member-form-icon" aria-hidden="true">＋</span><div><span class="eyebrow"><?=$edit?'PERBARUI DATA':'DATA ANGGOTA'?></span><h3><?=$edit?'Ubah data anggota':'Tambah anggota'?></h3><p>Lengkapi identitas serta informasi kontak anggota koperasi.</p></div></div><form class="member-data-form" method="post"><input type="hidden" name="csrf" value="<?=e(legacy_csrf_token())?>"><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?=e($edit['id']??'')?>"><label class="member-field" for="member-number"><span>Nomor anggota <i>*</i></span><input class="form-control" id="member-number" name="nomor_anggota" required value="<?=e($edit['nomor_anggota']??'')?>"></label><label class="member-field" for="member-nik"><span>NIK</span><input class="form-control" id="member-nik" name="nik" inputmode="numeric" maxlength="16" value="<?=e($edit['nik']??'')?>"></label><label class="member-field" for="member-name"><span>Nama lengkap <i>*</i></span><input class="form-control" id="member-name" name="nama" required value="<?=e($edit['nama']??'')?>"></label><label class="member-field" for="member-phone"><span>Nomor telepon</span><input class="form-control" id="member-phone" name="no_hp" value="<?=e($edit['no_hp']??'')?>"></label><label class="member-field member-field-wide" for="member-address"><span>Alamat</span><textarea class="form-control" id="member-address" name="alamat" rows="2"><?=e($edit['alamat']??'')?></textarea></label><label class="member-field" for="member-joined"><span>Tanggal bergabung</span><input class="form-control" id="member-joined" type="date" name="tanggal_bergabung" value="<?=e($edit['tanggal_bergabung']??date('Y-m-d'))?>"></label><label class="member-field" for="member-status"><span>Status keanggotaan</span><select class="form-select" id="member-status" name="status"><option value="aktif" <?=($edit['status']??'aktif')==='aktif'?'selected':''?>>Aktif</option><option value="nonaktif" <?=($edit['status']??'')==='nonaktif'?'selected':''?>>Nonaktif</option></select></label><div class="member-form-actions"><button class="btn btn-green" type="submit">Simpan data anggota</button><?php if($edit):?><a class="btn btn-outline-green" href="index.php?page=anggota">Batal edit</a><?php endif;?></div></form></div></div><?php layout_end(); ?>
