# KOPERASI Digital — Laravel 10

Paket migrasi dari aplikasi PHP native ke kerangka Laravel 10. Seluruh halaman lama dan aset disertakan, sedangkan URL utama sekarang diatur oleh Laravel Router.

## Cakupan yang dipindahkan

- Dashboard staf dan manajemen anggota, pengguna, pemasok, kategori, produk, stok, pembelian, penerimaan hasil tani, penjualan, kas, simpanan, pinjaman, pesanan, dan laporan.
- Portal anggota: profil, simpanan, pinjaman, katalog marketplace, keranjang, checkout, riwayat pesanan, dan pengaturan akun.
- Portal pemasok/petani untuk pengajuan serta riwayat setoran hasil tani.
- Portal kurir untuk penugasan, status pengiriman, dan pembaruan GPS.
- Jelajah Kuliner Nusantara, resep, bahan, langkah memasak, dan banner.
- Gambar, CSS, JavaScript, Leaflet, dan berkas unggahan asli.
- SQL skema serta skrip migrasi database terdahulu.

## Struktur penting

```text
app/                         # Laravel 10: router, controller adapter, middleware
bootstrap/                    # Bootstrap Laravel
config/                       # Konfigurasi Laravel
 database/
   legacy-schema.sql           # Skema MySQL dari aplikasi asal
   legacy-migrations/          # Skrip SQL incremental dari aplikasi asal
legacy/                       # Modul PHP asal dalam lapisan kompatibilitas
public/assets/                # Aset statis
public/uploads/               # Foto produk, resep, dan banner
routes/                       # Routing Laravel
storage/                      # Cache, session, logs Laravel
```

## Instalasi lokal (Windows/XAMPP)

1. Pastikan PHP 8.1+ dengan ekstensi `pdo_mysql`, `mbstring`, dan `fileinfo`, serta MySQL aktif.
2. Buat database MySQL bernama `kopdes_digital`.
3. **Database lama yang sudah berisi data:** backup dahulu dan gunakan database itu apa adanya. Jangan import ulang `database/legacy-schema.sql`.
4. **Database baru yang masih kosong:** import `database/legacy-schema.sql` melalui phpMyAdmin atau MySQL CLI. File tersebut merupakan installer skema awal dan berisi `DROP TABLE IF EXISTS`; jangan jalankan pada database yang sudah berisi data.
5. Salin `.env.example` menjadi `.env`, lalu sesuaikan `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, dan `DB_PASSWORD`.
6. Jalankan:

   ```bash
   composer install
   php artisan key:generate
   php artisan serve
   ```

7. Buka `http://127.0.0.1:8000`.

Untuk Apache/XAMPP, arahkan DocumentRoot/VirtualHost ke folder `public/`, bukan root proyek. Berikan izin tulis pada `public/uploads/` serta `storage/`.

## Login demo dari SQL awal

- Admin: `admin` / `Admin123!`
- Anggota: `anggota1` / `Anggota123!`

Segera ganti password demo sebelum penggunaan nyata. Akun demo hanya ada jika Anda mengimpor SQL awal; database existing tetap menggunakan akun yang sudah ada.

## Catatan arsitektur migrasi

Migrasi tahap ini menggunakan **Laravel 10 sebagai entry point, router, middleware, dan kerangka aplikasi**, dengan `app/Http/Controllers/LegacyPageController.php` sebagai adapter sementara untuk mempertahankan modul PHP yang telah ada. Modul lama dipindahkan ke `legacy/` dan masih menggunakan PDO langsung serta session portal PHP terpisah agar aturan bisnis, transaksi stok, checkout, akses role, dan proses pengiriman tidak berubah saat pemindahan.

Dengan demikian seluruh halaman dan alur lama tetap tersedia melalui router Laravel, tetapi isi modulnya **belum seluruhnya direfaktor menjadi Eloquent Model, Form Request, Blade View, dan controller Laravel-native**. Refaktor idiomatik tersebut sebaiknya dilakukan bertahap per modul setelah aplikasi berhasil dijalankan dan diuji terhadap database salinan.

## Catatan database

- Struktur database asli dipertahankan agar foreign key, ENUM, relasi, dan transaksi yang sudah berjalan tidak berubah.
- Skrip SQL lama disimpan di `database/legacy-migrations/` sebagai referensi pembaruan database existing.
- Jangan menjalankan `php artisan migrate:fresh` pada database produksi.
- Jangan mengimpor ulang `legacy-schema.sql` ke database yang sudah berisi data karena script installer membuat ulang tabel.

## Route kompatibilitas

Laravel melayani URL root, `/index.php`, login anggota/petani/kurir, portal anggota, checkout, pesanan, produk, portal kurir, portal petani, dan Jelajah Kuliner. Nama URL lama tetap dipertahankan agar tautan internal yang sudah ada tidak perlu diubah sekaligus.

## Verifikasi

Paket ini telah diperiksa untuk sintaks seluruh file PHP. Dependency Laravel belum dibundel; jalankan `composer install` pada mesin pengembangan sebelum menjalankan aplikasi. Pengujian runtime terhadap MySQL harus dilakukan menggunakan salinan database Anda.

## Status pengujian paket

Pemeriksaan `php -l` dilakukan terhadap seluruh file PHP dalam paket dan tidak menemukan syntax error. `composer install`, `php artisan route:list`, serta uji integrasi MySQL belum dijalankan di lingkungan pembuat paket karena Composer dan server MySQL tidak tersedia. Gunakan `MIGRATION_TEST_CHECKLIST.md` untuk uji penerimaan setelah dependency terpasang.
