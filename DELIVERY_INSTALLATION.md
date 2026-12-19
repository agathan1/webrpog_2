# Instalasi Pengiriman dan Pelacakan Kurir

## Migrasi database
Bagian ini hanya untuk database lama. Instalasi baru dari `database.sql` sudah mencakup semua tabel pengiriman.

Backup database `kopdes_digital` terlebih dahulu, lalu jalankan:

```powershell
Get-Content -Raw C:\xampp\htdocs\kopdes-digital\database-migrations\20261118_delivery_courier_tracking.sql |
  C:\xampp\mysql\bin\mysql.exe -uroot kopdes_digital
```

Migrasi menambah role `kurir`, tabel profil kurir, lokasi GPS, alamat pengiriman snapshot, pengiriman, dan riwayat pengiriman. Migrasi aman dijalankan berulang.

## Membuat akun kurir
1. Masuk sebagai admin.
2. Buka **Pengguna**.
3. Pilih role **Kurir pengiriman**.
4. Isi nama, username, dan password.
Sistem membuat profil kurir otomatis dan kurir dapat masuk melalui `login-kurir.php`.

## Konfigurasi
Admin membuka **Pengiriman & Kurir**, lalu mengatur:
- Biaya Antar ke Rumah.
- Titik koordinat koperasi.

Tarif tidak ditulis permanen di source code dan selalu diproses oleh server.

## Pengujian alur
1. Buat akun kurir aktif dan isi nomor telepon.
2. Pada login kurir, pilih status tersedia.
3. Perbarui koordinat terakhir dari dashboard kurir atau SQL pengujian.
4. Login anggota, tambahkan produk, pilih **Antar ke Rumah**, lengkapi alamat, geser pin peta, lalu checkout.
5. Verifikasi penugasan kurir terdekat pada menu **Pengiriman & Kurir**.
6. Login kurir dan tekan **Mulai Pengiriman**.
7. Izinkan GPS browser dan tunggu pembaruan otomatis tiap 12 detik.
8. Buka **Pesanan Saya** sebagai anggota untuk melihat posisi kurir dan tujuan.
9. Kurir menekan **Pesanan Telah Sampai**.
10. Admin menyelesaikan pesanan dan verifikasi profil kurir kembali tersedia.

Metode **Ambil di Koperasi** tidak membuat penugasan kurir dan tidak dikenakan biaya pengiriman.

## Keterbatasan lingkungan
- Peta Leaflet menggunakan OpenStreetMap dan tidak memerlukan API key.
- Routing garis lurus tidak ditampilkan sebagai estimasi perjalanan palsu.
- GPS browser memerlukan izin pengguna, HTTPS pada deployment publik, dan aplikasi aktif saat pembaruan lokasi.
- Jika tidak ada kurir aktif dengan GPS baru dalam 15 menit, pesanan masuk status menunggu penugasan.
- Migrasi dan pengujian database memerlukan kredensial MySQL lokal yang memiliki hak ALTER dan CREATE TABLE.
