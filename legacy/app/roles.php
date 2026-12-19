<?php
/**
 * SUMBER TUNGGAL untuk peran (role), portal login, dan hak akses.
 *
 * Semua pengecekan akses, menu sidebar, redirect login, dan form pembuatan
 * pengguna membaca dari file ini. Untuk menambah role atau halaman baru,
 * cukup ubah konstanta di bawah (dan ENUM kolom users.role di database
 * bila role-nya baru).
 */

/**
 * Portal = pintu masuk + cookie sesi terpisah.
 * 'scripts' = file PHP di root yang termasuk portal tersebut.
 * Portal 'admin' adalah default untuk index.php.
 */
const PORTALS = [
    'admin'   => ['label'=>'Admin / Pengelola', 'login'=>'index.php?page=login', 'session'=>'PHPSESSID',     'home'=>'index.php?page=dashboard', 'scripts'=>[]],
    'anggota' => ['label'=>'Anggota',           'login'=>'login-anggota.php',    'session'=>'KOPDESMEMBER',  'home'=>'portal-anggota.php',
                  'scripts'=>['login-anggota.php','portal-anggota.php','portal-produk.php','portal-pesanan.php','portal-checkout.php','kuliner.php']],
    'petani'  => ['label'=>'Pemasok',           'login'=>'login-petani.php',     'session'=>'KOPDESFARMER',  'home'=>'portal-petani.php',
                  'scripts'=>['login-petani.php','portal-petani.php']],
    'kurir'   => ['label'=>'Kurir',             'login'=>'login-kurir.php',      'session'=>'KOPDESCOURIER', 'home'=>'portal-kurir.php',
                  'scripts'=>['login-kurir.php','portal-kurir.php']],
];

/**
 * Role -> portal tempat role itu login.
 * 'link' = data induk yang wajib dihubungkan saat akun dibuat
 *          ('anggota' => users.anggota_id, 'pemasok' => users.pemasok_id).
 * Urutan di sini = urutan pilihan di form Pengguna (yang pertama jadi default,
 * sengaja role dengan hak paling kecil).
 */
const ROLES = [
    'petugas'   => ['label'=>'Petugas',               'portal'=>'admin',   'link'=>null],
    'bendahara' => ['label'=>'Bendahara',             'portal'=>'admin',   'link'=>null],
    'admin'     => ['label'=>'Admin',                 'portal'=>'admin',   'link'=>null],
    'anggota'   => ['label'=>'Masyarakat / anggota',  'portal'=>'anggota', 'link'=>'anggota'],
    'petani'    => ['label'=>'Pemasok',               'portal'=>'petani',  'link'=>'pemasok'],
    'kurir'     => ['label'=>'Kurir pengiriman',      'portal'=>'kurir',   'link'=>null],
];

/**
 * Hak akses halaman panel admin (index.php?page=...).
 * Nama halaman = nama file di app/controllers/.
 * 'menu' => false: halaman tetap dijaga tetapi tidak tampil di sidebar.
 * Role non-staff (anggota, petani, kurir) tidak pernah masuk panel ini.
 */
const PAGE_ACCESS = [
    'dashboard'      => ['label'=>'Dashboard',                'roles'=>['admin','bendahara','petugas']],
    'anggota'        => ['label'=>'Data Anggota',             'roles'=>['admin','petugas','bendahara']],
    'simpanan'       => ['label'=>'Simpanan',                 'roles'=>['admin','bendahara','petugas']],
    'pinjaman'       => ['label'=>'Pinjaman',                 'roles'=>['admin','bendahara','petugas'], 'menu'=>false],
    'produk'         => ['label'=>'Produk & Persediaan',      'roles'=>['admin','petugas']],
    'resep'          => ['label'=>'Manajemen Resep Kuliner',  'roles'=>['admin']],
    'banner_kuliner' => ['label'=>'Banner Jelajah Kuliner',   'roles'=>['admin']],
    'kategori'       => ['label'=>'Kategori Barang',          'roles'=>['admin','petugas']],
    'pemasok'        => ['label'=>'Pemasok',                  'roles'=>['admin','petugas']],
    'penerimaan'     => ['label'=>'Penerimaan Hasil Tani',    'roles'=>['admin','petugas']],
    'pembelian'      => ['label'=>'Pembelian Pemasok',        'roles'=>['admin','petugas','bendahara']],
    'stok'           => ['label'=>'Mutasi Persediaan',        'roles'=>['admin','petugas']],
    'penjualan'      => ['label'=>'Penjualan',                'roles'=>['admin','petugas']],
    'pesanan'        => ['label'=>'Pesanan Marketplace',      'roles'=>['admin','petugas']],
    'pengiriman'     => ['label'=>'Pengiriman & Kurir',       'roles'=>['admin','petugas']],
    'kas'            => ['label'=>'Kas & Keuangan',           'roles'=>['admin','bendahara']],
    'laporan'        => ['label'=>'Laporan Koperasi',         'roles'=>['admin','bendahara']],
    'pengguna'       => ['label'=>'Pengguna',                 'roles'=>['admin']],
];

/** Aksi sensitif di dalam halaman yang aksesnya lebih ketat dari halamannya. */
const ACTION_ACCESS = [
    'anggota.hapus'       => ['admin'],
    'pengiriman.tarif'    => ['admin'],
    'pengiriman.tugaskan' => ['admin','petugas'],
];

/** Halaman yang boleh dibuka siapa pun yang sudah login (semua role). */
const OPEN_PAGES = ['password','pengaturan'];

/* ---------- Pencarian info role / portal ---------- */

function role_label(string $role): string { return ROLES[$role]['label'] ?? ucfirst($role); }
function role_portal(string $role): string { return ROLES[$role]['portal'] ?? 'admin'; }
function role_link(string $role): ?string { return ROLES[$role]['link'] ?? null; }
function role_is_staff(string $role): bool { return isset(ROLES[$role]) && ROLES[$role]['portal']==='admin'; }
function role_home(string $role): string { return PORTALS[role_portal($role)]['home']; }
/** Daftar role yang boleh login lewat portal tertentu. */
function portal_roles(string $portal): array {
    return array_keys(array_filter(ROLES, fn($r)=>$r['portal']===$portal));
}
/** Parameter query untuk menjaga portal pada halaman bersama (mis. pengaturan). */
function portal_query(string $role): string {
    $portal=role_portal($role);
    return $portal==='admin' ? '' : '&portal='.$portal;
}

/* ---------- Hak akses ---------- */

function can_access_page(string $page, ?string $role): bool {
    if ($role===null) return false;
    if (in_array($page, OPEN_PAGES, true)) return true;
    return in_array($role, PAGE_ACCESS[$page]['roles'] ?? [], true);
}
function can(string $action, ?string $role=null): bool {
    $role ??= current_user()['role'] ?? null;
    return $role!==null && in_array($role, ACTION_ACCESS[$action] ?? [], true);
}
/** Menu sidebar untuk sebuah role: [halaman => label]. */
function menu_for_role(string $role): array {
    $menu=[];
    foreach (PAGE_ACCESS as $page=>$def) {
        if (($def['menu'] ?? true) && in_array($role, $def['roles'], true)) $menu[$page]=$def['label'];
    }
    return $menu;
}
function deny_access(): never { throw new LegacyAbortException('Akses ditolak.', 403); }
/** Wajib login sebagai staf DAN punya akses ke halaman ini. */
function require_page(string $page): void {
    require_login();
    if (!can_access_page($page, current_user()['role'])) deny_access();
}
/** Wajib punya izin aksi sensitif (lihat ACTION_ACCESS). */
function require_can(string $action): void {
    require_login();
    if (!can($action)) deny_access();
}
