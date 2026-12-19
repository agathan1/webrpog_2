<?php
$error='';
$portal=session_portal();
if ($_SERVER['REQUEST_METHOD']==='POST') {
    verify_csrf();
    if (login_user(trim($_POST['username']??''), $_POST['password']??'', $portal)) legacy_redirect(home_url());
    $error='Username atau password salah, atau akun dinonaktifkan.';
}
?>
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Masuk - KOPERASI Digital</title>
    <link href="/assets/style.css?v=<?=filemtime(dirname(__DIR__,3).'/public/assets/style.css')?>" rel="stylesheet">
</head>
<body class="login-body">
    <main class="login-card">
        <img class="login-logo login-logo-garuda" src="/assets/logo-garuda.jpg" alt="Lambang Garuda">
        <div class="eyebrow login-eyebrow">SISTEM INFORMASI KOPERASI DESA</div>
        <h1>Selamat datang</h1>
                <p class="login-subtitle">Pilih portal lalu masuk ke akun Anda</p>
        <?php if($error):?><div class="login-alert" role="alert"><?=e($error)?></div><?php endif;?>
                <form class="login-form" action="/index.php?page=login" method="post">
            <input type="hidden" name="csrf" value="<?=e(legacy_csrf_token())?>">
                    <label class="form-label" for="portal">Masuk sebagai</label>
                    <select class="form-control" id="portal" name="portal" required onchange="window.location.href='/index.php?page=login&amp;portal='+encodeURIComponent(this.value)">
                        <?php foreach (PORTALS as $portalName => $portalDefinition): ?>
                            <option value="<?=e($portalName)?>" <?=$portalName === $portal ? 'selected' : ''?>><?=e($portalDefinition['label'])?></option>
                        <?php endforeach; ?>
                    </select>
            <label class="form-label" for="username">Username</label>
            <input class="form-control" id="username" name="username" autocomplete="username" required autofocus>
            <label class="form-label" for="password">Password</label>
            <input class="form-control" id="password" type="password" name="password" autocomplete="current-password" required>
            <button class="btn btn-green" type="submit">Masuk</button>
        </form>
        <p class="login-note">Sesi portal ini terpisah dari portal lain.</p>
    </main>
    <script src="/assets/app.js?v=<?=filemtime(dirname(__DIR__,3).'/public/assets/app.js')?>"></script>
</body>
</html>
