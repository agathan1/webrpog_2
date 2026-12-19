<?php
require __DIR__ . '/app/bootstrap.php';
$page = $_GET['page'] ?? (current_user() ? 'dashboard' : 'login');
// Halaman yang dikenal = halaman panel di PAGE_ACCESS + halaman sistem.
$allowed = array_merge(array_keys(PAGE_ACCESS), OPEN_PAGES, ['login','logout']);
if (!is_string($page) || !in_array($page, $allowed, true)) $page = 'dashboard';
if ($page === 'login') {
    if (current_user()) legacy_redirect(home_url());
    require __DIR__.'/app/views/login.php';
    return;
}
if ($page === 'logout') { $portal=session_portal(); logout_user(); legacy_redirect(login_url($portal)); }
// Pengaturan/password dipakai semua role, bukan hanya staf.
if (in_array($page, OPEN_PAGES, true)) { if (!current_user()) legacy_redirect(login_url(session_portal())); require __DIR__.'/app/controllers/password.php'; return; }
// Semua halaman panel lain: login sebagai staf + punya hak akses halaman (lihat app/roles.php).
require_page($page);
require __DIR__.'/app/controllers/'.$page.'.php';
