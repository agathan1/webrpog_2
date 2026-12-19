<?php
$activeMemberPage=$activeMemberPage??'home';
$memberSearchView='katalog';
$memberCartCount=(int)($memberCartCount??0);
$memberUser=current_user();
?>
<header class="store-header"><div class="store-nav culinary-store-nav">
    <a class="store-brand" href="portal-anggota.php" aria-label="KOPERASI Digital, beranda"><img src="assets/logo-kopdes.jpg" alt=""><span><b>KOPERASI</b><small>Digital</small></span></a>
    <button class="mobile-nav-toggle" type="button" aria-label="Buka navigasi" aria-controls="member-navigation" aria-expanded="false" data-mobile-nav-toggle><span></span><span></span><span></span></button>
    <nav class="store-links" id="member-navigation" aria-label="Navigasi anggota">
        <a class="<?=$activeMemberPage==='home'?'is-current':''?>" href="portal-anggota.php" <?=$activeMemberPage==='home'?'aria-current="page"':''?>>Beranda</a>
        <a class="<?=$activeMemberPage==='catalog'?'is-current':''?>" href="portal-produk.php?view=katalog" <?=$activeMemberPage==='catalog'?'aria-current="page"':''?>>Katalog</a>
        <a class="<?=$activeMemberPage==='culinary'?'is-current':''?>" href="kuliner.php" <?=$activeMemberPage==='culinary'?'aria-current="page"':''?>>Jelajah Kuliner</a>
        <a class="<?=$activeMemberPage==='orders'?'is-current':''?>" href="portal-pesanan.php" <?=$activeMemberPage==='orders'?'aria-current="page"':''?>>Pesanan Saya</a>
        <a class="<?=$activeMemberPage==='settings'?'is-current':''?>" href="index.php?page=pengaturan&amp;portal=anggota" <?=$activeMemberPage==='settings'?'aria-current="page"':''?>>Pengaturan</a>
        <a class="store-logout" href="index.php?page=logout&amp;portal=anggota">Keluar</a>
    </nav>
    <div class="member-nav-actions">
    <form class="store-search" action="portal-produk.php" method="get">
        <input type="hidden" name="view" value="<?=e($memberSearchView)?>">
        <span aria-hidden="true">⌕</span>
        <input name="q" type="search" value="<?=e($memberSearchQuery??'')?>" placeholder="Cari kebutuhan..." aria-label="Cari produk">
        <button type="submit" aria-label="Cari">Cari</button>
    </form>
    <a class="header-cart" href="portal-checkout.php" aria-label="Keranjang, <?=$memberCartCount?> item"><span aria-hidden="true">🧺</span><i><?=$memberCartCount?></i></a>
    <a class="member-profile" href="portal-anggota.php#akun" aria-label="Akun anggota <?=e($memberUser['nama']??'')?>"><span class="profile-avatar"><?=e(strtoupper(substr($memberUser['nama']??'A',0,1)))?></span><span class="profile-text"><small>Anggota</small><b><?=e($memberUser['nama']??'Anggota')?></b></span></a>
    </div>
</div></header>
