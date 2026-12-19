<?php

use App\Http\Controllers\LegacyPageController;
use Illuminate\Support\Facades\Route;

Route::match(['GET', 'POST'], '/', [LegacyPageController::class, 'home'])->name('home');
Route::match(['GET', 'POST'], '/index.php', [LegacyPageController::class, 'home']);
Route::match(['GET', 'POST'], '/{script}.php', [LegacyPageController::class, 'page'])
    ->where('script', 'login-anggota|login-kurir|login-petani|portal-anggota|portal-checkout|portal-kurir|portal-pesanan|portal-petani|portal-produk|kuliner');
