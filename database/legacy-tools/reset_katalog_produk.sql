-- =====================================================================
-- KOPDES — RESET KATALOG PRODUK (MULAI DARI AWAL)
-- =====================================================================
-- !! PERINGATAN: skrip ini MENGHAPUS PERMANEN data berikut dan tidak bisa dibatalkan:
--    produk, pesanan + rincian pesanan, penjualan + rincian penjualan,
--    pembelian + rincian pembelian, penerimaan hasil tani, dan mutasi stok.
-- Yang TIDAK dihapus: anggota, akun pengguna, simpanan, pinjaman, kas, pemasok/petani,
--    kategori produk, resep kuliner (bahan resep hanya dilepas dari produk), pengaturan, audit log.
--
-- LANGKAH:
--  1. BACKUP database `kopdes_digital` dulu (phpMyAdmin > Export).
--  2. Jalankan skrip ini sekali pada database `kopdes_digital`.
--  3. Kosongkan folder uploads/products/ (file foto produk lama tidak ikut terhapus oleh SQL).
--  4. Tambahkan produk baru lewat menu "Produk & Persediaan".
-- Semua session keranjang anggota yang masih berisi produk lama akan dibersihkan otomatis saat halaman dibuka.

START TRANSACTION;

-- urutan: anak dulu, induk belakangan
DELETE FROM penerimaan_hasil_tani;
DELETE FROM mutasi_stok;
DELETE FROM detail_pesanan;
DELETE FROM pesanan;
DELETE FROM detail_penjualan;
DELETE FROM penjualan;
DELETE FROM detail_pembelian;
DELETE FROM pembelian;
UPDATE bahan_resep_kuliner SET produk_id=NULL;
DELETE FROM produk;

COMMIT;

-- Reset penomoran ID agar mulai dari 1 lagi (DDL: dijalankan di luar transaksi)
ALTER TABLE penerimaan_hasil_tani AUTO_INCREMENT=1;
ALTER TABLE mutasi_stok AUTO_INCREMENT=1;
ALTER TABLE detail_pesanan AUTO_INCREMENT=1;
ALTER TABLE pesanan AUTO_INCREMENT=1;
ALTER TABLE detail_penjualan AUTO_INCREMENT=1;
ALTER TABLE penjualan AUTO_INCREMENT=1;
ALTER TABLE detail_pembelian AUTO_INCREMENT=1;
ALTER TABLE pembelian AUTO_INCREMENT=1;
ALTER TABLE produk AUTO_INCREMENT=1;

-- Ringkasan hasil (semua harus 0)
SELECT
  (SELECT COUNT(*) FROM produk) AS produk,
  (SELECT COUNT(*) FROM pesanan) AS pesanan,
  (SELECT COUNT(*) FROM penjualan) AS penjualan,
  (SELECT COUNT(*) FROM pembelian) AS pembelian,
  (SELECT COUNT(*) FROM mutasi_stok) AS mutasi_stok,
  (SELECT COUNT(*) FROM penerimaan_hasil_tani) AS penerimaan;
