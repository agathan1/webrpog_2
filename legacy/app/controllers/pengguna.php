<?php
require_page('pengguna');
$pdo=db();
if ($_SERVER['REQUEST_METHOD']==='POST') {
    post_only();
    $nama=trim((string)($_POST['nama']??''));
    $username=trim((string)($_POST['username']??''));
    $password=(string)($_POST['password']??'');
    $role=is_string($_POST['role']??null)?$_POST['role']:'petugas';
    $link=role_link($role);
    $anggotaId=$link==='anggota'?(int)($_POST['anggota_id']??0):null;
    $supplierId=$link==='pemasok'?(int)($_POST['pemasok_id']??0):null;
    if (!$nama||strlen($nama)>120||!preg_match('/^[a-zA-Z0-9_.-]{3,40}$/',$username)||strlen($password)<10||!isset(ROLES[$role])||($link==='anggota'&&!$anggotaId)||($link==='pemasok'&&!$supplierId)) {
        flash('Nama, username, password minimal 10 karakter, role, dan data anggota/pemasok untuk akun terkait wajib diisi.','danger');
        legacy_redirect('index.php?page=pengguna');
    }
    if ($link==='anggota') {
        $check=$pdo->prepare("SELECT id,nama FROM anggota WHERE id=? AND status='aktif'");
        $check->execute([$anggotaId]);
        $member=$check->fetch();
        if (!$member) {flash('Pilih anggota yang aktif.','danger');legacy_redirect('index.php?page=pengguna');}
        $nama=$member['nama'];
    }
    if ($link==='pemasok') {
        $check=$pdo->prepare('SELECT id,nama FROM pemasok WHERE id=? AND aktif=1');
        $check->execute([$supplierId]);
        $supplier=$check->fetch();
        if (!$supplier) {flash('Pilih pemasok yang aktif.','danger');legacy_redirect('index.php?page=pengguna');}
        $nama=$supplier['nama'];
    }
    try {
        $statement=$pdo->prepare('INSERT INTO users(username,password_hash,nama,role,anggota_id,pemasok_id) VALUES(?,?,?,?,?,?)');
        $statement->execute([$username,password_hash($password,PASSWORD_DEFAULT),$nama,$role,$anggotaId,$supplierId]);
        if ($role==='kurir') {
            $newUserId=(int)$pdo->lastInsertId();
            $pdo->prepare('INSERT IGNORE INTO kurir_profile(user_id,aktif,tersedia) VALUES(?,1,1)')
                ->execute([$newUserId]);
        }
        audit('USER_TAMBAH',$username);
        flash('Akun berhasil dibuat.');
    } catch (PDOException $error) {
        if ($error->getCode()!=='23000') throw $error;
        flash('Gagal membuat akun. Pastikan username dan anggota/pemasok belum digunakan atau dihapus.','danger');
    }
    legacy_redirect('index.php?page=pengguna');
}
$rows=$pdo->query('SELECT u.id,u.username,u.nama,u.role,u.aktif,u.created_at,a.nomor_anggota,s.nama AS pemasok FROM users u LEFT JOIN anggota a ON a.id=u.anggota_id LEFT JOIN pemasok s ON s.id=u.pemasok_id ORDER BY u.id')->fetchAll();
$members=$pdo->query("SELECT id,nomor_anggota,nama FROM anggota WHERE status='aktif' AND id NOT IN (SELECT anggota_id FROM users WHERE anggota_id IS NOT NULL) ORDER BY nama")->fetchAll();
$suppliers=$pdo->query("SELECT id,nama FROM pemasok WHERE aktif=1 AND id NOT IN (SELECT pemasok_id FROM users WHERE pemasok_id IS NOT NULL) ORDER BY nama")->fetchAll();
layout_start('Pengguna');
?>
<div class="section-heading"><div><h3>Pengguna aplikasi</h3><p>Kelola akun petugas, bendahara, pembeli anggota, pemasok, dan kurir.</p></div></div>
<div class="two-column"><div class="table-card"><div class="table-responsive"><table class="table"><thead><tr><th>Nama</th><th>Username</th><th>Role</th><th>Anggota / pemasok</th><th>Status</th></tr></thead><tbody><?php foreach($rows as $row):?><tr><td><?=e($row['nama'])?></td><td><?=e($row['username'])?></td><td><?=e(role_label($row['role']))?></td><td><?=e($row['nomor_anggota']??$row['pemasok']??'—')?></td><td><?=((int)$row['aktif']===1)?'Aktif':'Nonaktif'?></td></tr><?php endforeach;?><?php if(!$rows):?><tr><td colspan="5" class="empty-state">Belum ada pengguna.</td></tr><?php endif;?></tbody></table></div></div>
<div class="form-card"><h3>Buat pengguna</h3><form method="post"><input type="hidden" name="csrf" value="<?=e(legacy_csrf_token())?>"><label class="form-label">Nama lengkap</label><input name="nama" class="form-control mb-3" required maxlength="120"><label class="form-label">Username</label><input name="username" class="form-control mb-3" required minlength="3" maxlength="40"><label class="form-label">Password awal (minimal 10 karakter)</label><input name="password" type="password" class="form-control mb-3" required minlength="10"><label class="form-label">Role</label><select name="role" id="role-pengguna" class="form-select mb-3" required><?php foreach(ROLES as $key=>$def):?><option value="<?=e($key)?>" data-link="<?=e((string)$def['link'])?>"><?=e($def['label'])?></option><?php endforeach;?></select><div id="pilih-anggota" class="mb-4" hidden><label class="form-label">Hubungkan ke anggota</label><select name="anggota_id" id="anggota-id" class="form-select"><option value="">Pilih anggota aktif</option><?php foreach($members as $member):?><option value="<?=$member['id']?>"><?=e($member['nomor_anggota'].' — '.$member['nama'])?></option><?php endforeach;?></select><small class="text-muted">Satu akun login untuk setiap anggota.</small></div><div id="pilih-pemasok" class="mb-4" hidden><label class="form-label">Hubungkan ke pemasok</label><select name="pemasok_id" id="pemasok-id" class="form-select"><option value="">Pilih pemasok aktif</option><?php foreach($suppliers as $supplier):?><option value="<?=$supplier['id']?>"><?=e($supplier['nama'])?></option><?php endforeach;?></select><small class="text-muted">Akun pemasok hanya dapat mengirim dan melihat setoran pemasok ini.</small></div><button class="btn btn-green w-100">Buat akun</button></form></div></div>
<script>
const roleEl=document.getElementById('role-pengguna');
const memberWrap=document.getElementById('pilih-anggota');
const memberSelect=document.getElementById('anggota-id');
const supplierWrap=document.getElementById('pilih-pemasok');
const supplierSelect=document.getElementById('pemasok-id');
function syncRole(){
    const link=roleEl.selectedOptions[0].dataset.link;
    const member=link==='anggota';
    const farmer=link==='pemasok';
    memberWrap.hidden=!member;
    supplierWrap.hidden=!farmer;
    memberSelect.required=member;
    supplierSelect.required=farmer;
}
roleEl.addEventListener('change',syncRole);
syncRole();
</script>
<div class="table-card" style="margin-top:24px"><div class="section-heading"><div><h3>Matriks hak akses</h3><p>Dibaca langsung dari <code>app/roles.php</code>. Ubah file itu untuk mengatur akses.</p></div></div><div class="table-responsive"><table class="table"><thead><tr><th>Halaman</th><?php foreach(ROLES as $key=>$def): if(!role_is_staff($key)) continue;?><th><?=e($def['label'])?></th><?php endforeach;?></tr></thead><tbody><?php foreach(PAGE_ACCESS as $pg=>$def):?><tr><td><?=e($def['label'])?></td><?php foreach(ROLES as $key=>$rd): if(!role_is_staff($key)) continue;?><td><?=in_array($key,$def['roles'],true)?'&#10003;':'&mdash;'?></td><?php endforeach;?></tr><?php endforeach;?></tbody></table></div></div>
<?php layout_end(); ?>
