<?php
$user=current_user();
$pdo=db();
$settingsPage=($_GET['page']??'')==='pengaturan'?'pengaturan':'password';
$portalSuffix=portal_query($user['role']);

if ($_SERVER['REQUEST_METHOD']==='POST') {
    post_only();
    $oldPassword=is_string($_POST['old_password']??null)?$_POST['old_password']:'';
    $newPassword=is_string($_POST['new_password']??null)?$_POST['new_password']:'';
    $confirmPassword=is_string($_POST['confirm_password']??null)?$_POST['confirm_password']:'';
    $statement=$pdo->prepare('SELECT password_hash FROM users WHERE id=? AND aktif=1 LIMIT 1');
    $statement->execute([(int)$user['id']]);
    $passwordHash=$statement->fetchColumn();

    if (!is_string($passwordHash) || !password_verify($oldPassword,$passwordHash)) {
        flash('Password lama tidak sesuai.','danger');
    } elseif (strlen($newPassword)<10) {
        flash('Password baru harus terdiri dari minimal 10 karakter.','danger');
    } elseif ($newPassword!==$confirmPassword) {
        flash('Konfirmasi password baru tidak cocok.','danger');
    } else {
        $statement=$pdo->prepare('UPDATE users SET password_hash=? WHERE id=?');
        $statement->execute([password_hash($newPassword,PASSWORD_DEFAULT),(int)$user['id']]);
        audit('PASSWORD_GANTI','Password diperbarui');
        session_regenerate_id(true);
        flash('Password berhasil diubah.');
    }
    legacy_redirect('index.php?page='.$settingsPage.$portalSuffix);
}

$isMember=$user['role']==='anggota';
if ($isMember) {
    $cart=$_SESSION['cart_'.(int)$user['anggota_id']]??[];
    $cartCount=is_array($cart)?array_sum($cart):0;
    ?><!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Pengaturan - KOPERASI Digital</title><link href="assets/portal.css?v=<?=filemtime(dirname(__DIR__,3).'/public/assets/portal.css')?>" rel="stylesheet"></head><body class="storefront"><?php $activeMemberPage='settings';$memberCartCount=$cartCount;require __DIR__.'/../views/member_navigation.php';?><main class="store-main"><?php if($flash=take_flash()):?><div class="store-notice notice-<?=e($flash['type'])?>" role="status"><?=e($flash['message'])?></div><?php endif;?>
    <section class="password-page"><div class="password-card"><div class="password-card-icon" aria-hidden="true">&#x1F512;</div><span class="eyebrow">KEAMANAN AKUN</span><h1>Pengaturan</h1><p>Perbarui password secara berkala untuk menjaga keamanan akun Anda.</p><?php require __DIR__.'/password_form.php';?></div></section>
    </main><script src="assets/app.js?v=<?=filemtime(dirname(__DIR__,3).'/public/assets/app.js')?>"></script></body></html><?php
    return;
}

layout_start('Pengaturan');
?><div class="form-card settings-card password-card"><span class="eyebrow">KEAMANAN AKUN</span><h3>Ganti password</h3><p>Ubah password akun Anda. Password baru harus terdiri dari minimal 10 karakter.</p><?php require __DIR__.'/password_form.php';?></div><?php layout_end();
