# KOPERASI Digital

Sistem koperasi desa berbasis PHP dan MySQL untuk XAMPP. KOPERASI Digital menghubungkan pemasok, koperasi, dan pembeli untuk mengelola setoran hasil tani, pemeriksaan, persediaan, katalog pangan, pesanan, dan laporan. Layanan anggota seperti simpanan dan pinjaman tetap tersedia.

## Instalasi baru
1. Salin folder proyek ke `C:\xampp\htdocs\`.
2. Jalankan Apache dan MySQL dari XAMPP.
3. Import `database.sql` melalui phpMyAdmin. File ini membuat skema koperasi, kategori pangan, serta tabel Jelajah Kuliner. Jangan import ulang ke database yang berisi data.
4. Periksa kredensial database di `app/config.php`.
5. Untuk mengisi tujuh wilayah, kategori kuliner, dan 24 contoh resep beserta bahan serta langkah memasak, jalankan `database-migrations/20261114_add_nusantara_cuisine.sql` satu kali pada database `kopdes_digital`.
6. Buka `http://localhost/kopdes-digital/`. Instalasi baru dari `database.sql` sudah mencakup tabel pengiriman/kurir dan role terbaru, jadi tidak perlu menjalankan migrasi apa pun.

## Memperbarui database lama
Jangan import ulang `database.sql` pada database yang sudah berisi data. Buat cadangan database terlebih dahulu, lalu jalankan migrasi yang belum pernah diaplikasikan melalui phpMyAdmin pada database `kopdes_digital`, dengan urutan:

1. `database-migrations/20261024_add_product_image.sql`, bila belum pernah diaplikasikan.
2. `database-migrations/20261031_add_product_highlights.sql`, bila belum pernah diaplikasikan.
3. `database-migrations/20261031_add_member_orders.sql`, bila fitur pesanan anggota belum tersedia.
4. `database-migrations/20261112_restore_kopdes.sql`.
5. `database-migrations/20261113_add_farm_intake.sql`.
6. `database-migrations/20261114_add_nusantara_cuisine.sql`.
7. `database-migrations/20261115_add_culinary_hero_slides.sql`.
8. `database-migrations/20261118_relasi_dan_pelacakan_pesanan.sql` — melengkapi foreign key yang hilang pada database hasil migrasi lama, menambah pelacakan pesanan (siapa yang memproses, alasan penolakan) dan menautkan mutasi stok ke pesanan. Aman dijalankan berulang; di akhir skrip akan tampil daftar FK yang belum terpasang (kosong = lengkap).

9. `database-migrations/20261118_delivery_courier_tracking.sql` — menambah role kurir, tabel profil kurir, lokasi GPS, alamat pengiriman, pengiriman, dan riwayat pengiriman (lihat `DELIVERY_INSTALLATION.md`).
10. `database-migrations/20261121_gabung_role_pengurus_ke_petugas.sql` — menggabungkan role `pengurus` ke `petugas`. Jalankan paling akhir, setelah migrasi pengiriman, karena migrasi pengiriman menambahkan kembali nilai `pengurus` ke ENUM role. Hak hapus anggota dan ubah tarif pengiriman kini khusus admin; Laporan Koperasi untuk admin dan bendahara.

Migrasi restorasi menambahkan tabel pemasok/mitra, pembelian, dan mutasi stok; menonaktifkan produk demo lama tanpa menghapus riwayat transaksi; mengarsipkan kategori yang tidak sesuai; dan menghapus kolom harga promo serta variasi sandang yang sudah tidak digunakan. Migrasi penerimaan hasil tani menambahkan role petani, pengaitan akun ke pemasok, kategori pangan, dan tabel setoran terverifikasi. Jalankan migrasi sekali pada database yang sudah ada; data transaksi lama dipertahankan.

## Layanan koperasi
- Portal pemasok: ajukan setoran panen dan lihat riwayat/verifikasi setoran sendiri.
- Portal pembeli anggota: profil, simpanan, pinjaman, marketplace pangan, pencarian, keranjang, checkout, dan status pesanan.
- Dashboard admin: penerimaan yang menunggu pemeriksaan, produk, stok menipis, pesanan, nilai persediaan, pemasok, transaksi, dan kas.
- Penerimaan hasil tani mencatat pemasok, komoditas, jumlah sesuai satuan produk, kualitas, harga beli, tanggal, dan catatan. Stok hanya bertambah setelah verifikasi; verifikasi juga membuat catatan pembelian dan mutasi stok secara atomik.
- Katalog dan kategori pangan dapat memuat beras, sayuran, buah, umbi, bumbu, palawija, peternakan, dan komoditas lokal. Foto produk dapat diunggah dari pengelolaan produk.
- Manajemen pemasok, pembelian biasa, stok, dan mutasi persediaan tetap tersedia.
- Pesanan marketplace mereservasi stok saat checkout, memvalidasi ketersediaan saat transaksi, dan mengembalikan stok jika pesanan ditolak.
- Pencatatan penjualan serta konversi pesanan yang selesai menjadi transaksi koperasi.
- Laporan penjualan, pembelian, pesanan, kas, dan mutasi persediaan dengan ekspor CSV.
- Pengelolaan anggota dan layanan simpanan/pinjaman.

Admin membuat akun pemasok dari menu **Pengguna** setelah data mitra ditambahkan pada menu **Pemasok**. Akun pemasok hanya dapat mengirim dan melihat setoran pemasok yang terhubung. Produk baru dan fotonya dikelola admin dari **Produk & Persediaan** sebelum petani dapat mengajukan setoran untuk komoditas tersebut.

Portal admin/pengelola, anggota, dan pemasok memakai halaman login serta cookie sesi yang berbeda. Admin/pengelola masuk melalui `index.php?page=login`, anggota melalui `login-anggota.php`, dan petani melalui `login-petani.php`. Akun hanya dapat masuk melalui portal sesuai perannya, dan logout hanya mengakhiri sesi portal tersebut. Dengan begitu beberapa peran dapat tetap login di tab berbeda dalam browser yang sama.

Data login demo tersedia dalam seed database; segera ganti password sebelum penggunaan nyata dan jangan membuka kredensial demo ke internet.

## Peran & hak akses
Semua peran, portal login, dan hak akses halaman diatur di satu file: `app/roles.php`.
- `ROLES`: daftar peran dan portal tempat masing-masing login (admin, bendahara, petugas, anggota, pemasok, kurir). Nilai internal role pemasok tetap `petani` agar URL dan data lama tidak berubah.
- `PORTALS`: pintu masuk, cookie sesi, dan beranda tiap portal.
- `PAGE_ACCESS`: peran mana yang boleh membuka tiap halaman panel. Menu sidebar dan penjagaan halaman dibaca dari sini, jadi keduanya tidak bisa saling berbeda.
- `ACTION_ACCESS`: aksi sensitif yang lebih ketat dari halamannya (hapus anggota, ubah tarif, tugaskan kurir).

Menambah halaman baru: tambahkan satu baris di `PAGE_ACCESS` dan buat `app/controllers/<nama>.php` dengan baris pertama `require_page('<nama>');`. Menambah peran baru: tambahkan di `ROLES` dan di ENUM kolom `users.role` pada database. Admin dapat melihat matriks akses saat ini di menu **Pengguna**.

## Jelajah Kuliner Nusantara
- Pengunjung dapat membuka `kuliner.php` untuk memilih wilayah pada peta SVG, mencari resep, menyaring kategori, serta membaca bahan dan langkah resep yang sudah dipublikasikan.
- Peta menggunakan geometri provinsi dari Peta Dasar BAKOSURTANAL yang disederhanakan, dikelompokkan menjadi tujuh wilayah, dan diberi atribusi pada halaman; data visual tersimpan di `assets/indonesia-region-paths.json`.
- Admin mengelola resep, foto, bahan, langkah, wilayah, kategori, status publikasi, dan relasi produk marketplace dari **Manajemen Resep Kuliner**.
- Admin dapat mengunggah beberapa gambar hero Jelajah Kuliner, mengatur urutannya, serta mengaktifkan atau menonaktifkan gambar dari **Banner Jelajah Kuliner**. Gambar aktif bergantian otomatis setiap enam detik; unggahan disimpan di `uploads/kuliner-banner`.
- Bahan hanya terhubung ke produk yang sudah ada. Harga dan stok dibaca langsung dari katalog; konversi takaran hanya mendukung satuan berat, volume, dan satuan hitung yang dikenal. Pembelian bahan menolak produk nonaktif, satuan yang tidak dapat dikonversi, dan stok yang tidak mencukupi; checkout tetap memvalidasi ulang stok.
- Unggah foto resep disimpan di `uploads/kuliner`. Pastikan direktori unggahan dapat ditulis oleh Apache.

## Mulai katalog dari awal
Instalasi baru dari `database.sql` kini **tanpa produk demo**; tambahkan produk dari menu **Produk & Persediaan**. Untuk mengosongkan database yang sudah berisi, jalankan `database-tools/reset_katalog_produk.sql` (BACKUP dulu). Skrip itu menghapus permanen produk beserta pesanan, penjualan, pembelian, penerimaan hasil tani, dan mutasi stok yang terkait; anggota, akun, simpanan, pinjaman, kas, pemasok, kategori, dan resep tetap ada. Setelahnya kosongkan juga folder `uploads/products/`.

## Alur pesanan (admin)
Pesanan anggota: `menunggu` → **Konfirmasi** → `diproses` → **Selesai** (membuat penjualan), atau **Tolak** dari `menunggu`/`diproses` (stok dikembalikan; alasan opsional ditampilkan ke anggota). Klik ganda atau halaman basi tidak lagi menampilkan error; pesanan tanpa rincian produk tetap bisa ditolak.
