# Checklist Uji Setelah Instalasi Laravel 10

Jalankan pada database salinan terlebih dahulu.

- [ ] Buka root aplikasi dan tampilkan halaman login admin.
- [ ] Login admin serta logout; pastikan redirect portal berjalan.
- [ ] Login anggota, pemasok/petani, dan kurir pada browser yang sama; pastikan cookie/session tiap portal tetap terpisah.
- [ ] Buat dan ubah data anggota, pemasok, pengguna, kategori, dan produk.
- [ ] Unggah foto produk, resep, dan banner; pastikan berkas tersimpan di `public/uploads/` dan bisa ditampilkan.
- [ ] Catat pembelian dan penerimaan hasil tani; verifikasi penerimaan dan cek mutasi serta stok.
- [ ] Jalankan checkout anggota; periksa reservasi stok, rincian pesanan, biaya kirim, dan status pesanan.
- [ ] Konfirmasi, selesaikan, dan tolak pesanan; cek mutasi stok, pengembalian stok, serta pencatatan penjualan.
- [ ] Uji pengiriman: penugasan kurir, GPS (HTTPS untuk deployment publik), status perjalanan, dan riwayat.
- [ ] Uji simpanan, penarikan, pengajuan pinjaman, kas, laporan, dan ekspor CSV.
- [ ] Uji Jelajah Kuliner: peta, filter wilayah/kategori, detail resep, bahan, langkah, dan pembelian bahan.
- [ ] Uji setiap role membuka URL halaman yang tidak diizinkan; pastikan mendapat penolakan akses.

Pastikan tidak melakukan pengujian transaksi menggunakan database produksi.
