<?php

namespace App\Http\Middleware;

use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken as Middleware;

class VerifyCsrfToken extends Middleware
{
    /** The legacy endpoints verify their own per-portal csrf token from PHP session. */
    protected $except = [
        '/',
        'index.php',
        'login-anggota.php',
        'login-kurir.php',
        'login-petani.php',
        'portal-anggota.php',
        'portal-checkout.php',
        'portal-kurir.php',
        'portal-pesanan.php',
        'portal-petani.php',
        'portal-produk.php',
        'kuliner.php',
    ];
}
