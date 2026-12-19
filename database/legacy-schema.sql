CREATE DATABASE IF NOT EXISTS kopdes_digital CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE kopdes_digital;
SET FOREIGN_KEY_CHECKS=0;
DROP TABLE IF EXISTS riwayat_pengiriman, lokasi_kurir, pengiriman, alamat_pengiriman, kurir_profile, bahan_resep_kuliner, langkah_resep_kuliner, resep_kuliner, kategori_kuliner, kuliner_wilayah, banner_kuliner, detail_pesanan, pesanan, penerimaan_hasil_tani, detail_pembelian, pembelian, detail_penjualan, penjualan, mutasi_stok, produk, kategori_produk, pemasok, kas, angsuran, pinjaman, pengajuan_pinjaman, simpanan, jenis_simpanan, anggota, pengaturan, audit_log, users;
SET FOREIGN_KEY_CHECKS=1;

CREATE TABLE users (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 username VARCHAR(40) NOT NULL UNIQUE,
 password_hash VARCHAR(255) NOT NULL,
 nama VARCHAR(120) NOT NULL,
 role ENUM('admin','bendahara','petugas','anggota','petani','kurir') NOT NULL DEFAULT 'petugas',
 anggota_id BIGINT UNSIGNED NULL UNIQUE,
 pemasok_id BIGINT UNSIGNED NULL,
 aktif TINYINT(1) NOT NULL DEFAULT 1,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
 INDEX idx_users_pemasok(pemasok_id)
) ENGINE=InnoDB;

CREATE TABLE anggota (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 nomor_anggota VARCHAR(40) NOT NULL UNIQUE,
 nik CHAR(16) NULL UNIQUE,
 nama VARCHAR(120) NOT NULL,
 alamat TEXT NULL,
 no_hp VARCHAR(25) NULL,
 tanggal_bergabung DATE NOT NULL,
 status ENUM('aktif','nonaktif') NOT NULL DEFAULT 'aktif',
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
 INDEX idx_anggota_nama(nama), INDEX idx_anggota_status(status)
) ENGINE=InnoDB;

ALTER TABLE users ADD CONSTRAINT fk_users_anggota FOREIGN KEY (anggota_id) REFERENCES anggota(id) ON DELETE SET NULL;

CREATE TABLE jenis_simpanan (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 nama VARCHAR(60) NOT NULL UNIQUE,
 keterangan VARCHAR(255) NULL,
 aktif TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB;

CREATE TABLE simpanan (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 nomor_transaksi VARCHAR(60) NOT NULL UNIQUE,
 anggota_id BIGINT UNSIGNED NOT NULL,
 jenis_simpanan_id BIGINT UNSIGNED NOT NULL,
 tipe ENUM('setor','tarik') NOT NULL,
 nominal DECIMAL(15,2) NOT NULL,
 keterangan VARCHAR(255) NULL,
 user_id BIGINT UNSIGNED NOT NULL,
 status ENUM('sah','batal') NOT NULL DEFAULT 'sah',
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY (anggota_id) REFERENCES anggota(id),
 FOREIGN KEY (jenis_simpanan_id) REFERENCES jenis_simpanan(id),
 FOREIGN KEY (user_id) REFERENCES users(id),
 INDEX idx_simpanan_tanggal(created_at), INDEX idx_simpanan_anggota(anggota_id)
) ENGINE=InnoDB;

CREATE TABLE pengajuan_pinjaman (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 nomor_pengajuan VARCHAR(60) NOT NULL UNIQUE,
 anggota_id BIGINT UNSIGNED NOT NULL,
 jumlah DECIMAL(15,2) NOT NULL,
 tenor_bulan SMALLINT UNSIGNED NOT NULL,
 bunga_persen DECIMAL(5,2) NOT NULL DEFAULT 0,
 status ENUM('diajukan','disetujui','ditolak','dicairkan') NOT NULL DEFAULT 'diajukan',
 keterangan VARCHAR(255) NULL,
 user_id BIGINT UNSIGNED NOT NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY (anggota_id) REFERENCES anggota(id),
 FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE pinjaman (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 nomor_pinjaman VARCHAR(60) NOT NULL UNIQUE,
 pengajuan_id BIGINT UNSIGNED NULL UNIQUE,
 anggota_id BIGINT UNSIGNED NOT NULL,
 jumlah DECIMAL(15,2) NOT NULL,
 tenor_bulan SMALLINT UNSIGNED NOT NULL,
 bunga_persen DECIMAL(5,2) NOT NULL DEFAULT 0,
 tanggal_cair DATE NOT NULL,
 status ENUM('berjalan','lunas','macet') NOT NULL DEFAULT 'berjalan',
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY (pengajuan_id) REFERENCES pengajuan_pinjaman(id),
 FOREIGN KEY (anggota_id) REFERENCES anggota(id)
) ENGINE=InnoDB;

CREATE TABLE angsuran (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 nomor_transaksi VARCHAR(60) NOT NULL UNIQUE,
 pinjaman_id BIGINT UNSIGNED NOT NULL,
 nominal DECIMAL(15,2) NOT NULL,
 tanggal_bayar DATE NOT NULL,
 user_id BIGINT UNSIGNED NOT NULL,
 status ENUM('sah','batal') NOT NULL DEFAULT 'sah',
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY (pinjaman_id) REFERENCES pinjaman(id),
 FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE kategori_produk (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 nama VARCHAR(80) NOT NULL UNIQUE
) ENGINE=InnoDB;

CREATE TABLE pemasok (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 nama VARCHAR(120) NOT NULL,
 kontak VARCHAR(100) NULL,
 telepon VARCHAR(25) NULL,
 alamat TEXT NULL,
 keterangan VARCHAR(255) NULL,
 aktif TINYINT(1) NOT NULL DEFAULT 1,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
 INDEX idx_pemasok_nama(nama)
) ENGINE=InnoDB;

ALTER TABLE users ADD CONSTRAINT fk_users_pemasok FOREIGN KEY (pemasok_id) REFERENCES pemasok(id) ON DELETE SET NULL;

CREATE TABLE produk (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 kode VARCHAR(40) NOT NULL UNIQUE,
 nama VARCHAR(120) NOT NULL,
 deskripsi TEXT NULL,
 kategori_id BIGINT UNSIGNED NULL,
 harga_beli DECIMAL(15,2) NOT NULL DEFAULT 0,
 harga_jual DECIMAL(15,2) NOT NULL DEFAULT 0,
 stok INT UNSIGNED NOT NULL DEFAULT 0,
 satuan VARCHAR(20) NOT NULL DEFAULT 'pcs',
 pemasok_id BIGINT UNSIGNED NULL,
 image_path VARCHAR(255) NULL,
 is_featured TINYINT(1) NOT NULL DEFAULT 0,
 aktif TINYINT(1) NOT NULL DEFAULT 1,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
 FOREIGN KEY (kategori_id) REFERENCES kategori_produk(id),
 FOREIGN KEY (pemasok_id) REFERENCES pemasok(id) ON DELETE SET NULL,
 INDEX idx_produk_nama(nama),
 INDEX idx_produk_featured(is_featured,aktif)
) ENGINE=InnoDB;

CREATE TABLE mutasi_stok (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 produk_id BIGINT UNSIGNED NOT NULL,
 tipe ENUM('masuk','keluar','penyesuaian') NOT NULL,
 jumlah INT UNSIGNED NOT NULL,
 stok_sebelum INT UNSIGNED NOT NULL,
 stok_sesudah INT UNSIGNED NOT NULL,
 keterangan VARCHAR(255) NULL,
 user_id BIGINT UNSIGNED NOT NULL,
 pesanan_id BIGINT UNSIGNED NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY (produk_id) REFERENCES produk(id),
 FOREIGN KEY (user_id) REFERENCES users(id),
 INDEX idx_mutasi_pesanan(pesanan_id),
 INDEX idx_mutasi_produk_tanggal(produk_id,created_at),
 INDEX idx_mutasi_tanggal(created_at)
) ENGINE=InnoDB;

CREATE TABLE pembelian (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 nomor_transaksi VARCHAR(60) NOT NULL UNIQUE,
 pemasok_id BIGINT UNSIGNED NULL,
 total DECIMAL(15,2) NOT NULL,
 catatan VARCHAR(255) NULL,
 user_id BIGINT UNSIGNED NOT NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY (pemasok_id) REFERENCES pemasok(id) ON DELETE SET NULL,
 FOREIGN KEY (user_id) REFERENCES users(id),
 INDEX idx_pembelian_tanggal(created_at)
) ENGINE=InnoDB;

CREATE TABLE detail_pembelian (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 pembelian_id BIGINT UNSIGNED NOT NULL,
 produk_id BIGINT UNSIGNED NOT NULL,
 jumlah INT UNSIGNED NOT NULL,
 harga_satuan DECIMAL(15,2) NOT NULL,
 subtotal DECIMAL(15,2) NOT NULL,
 FOREIGN KEY (pembelian_id) REFERENCES pembelian(id) ON DELETE CASCADE,
 FOREIGN KEY (produk_id) REFERENCES produk(id),
 INDEX idx_detail_pembelian(pembelian_id)
) ENGINE=InnoDB;

CREATE TABLE penerimaan_hasil_tani (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 nomor_penerimaan VARCHAR(60) NOT NULL UNIQUE,
 pemasok_id BIGINT UNSIGNED NOT NULL,
 produk_id BIGINT UNSIGNED NOT NULL,
 jumlah INT UNSIGNED NOT NULL,
 kualitas VARCHAR(40) NOT NULL,
 harga_beli DECIMAL(15,2) NOT NULL,
 tanggal_penerimaan DATE NOT NULL,
 catatan VARCHAR(255) NULL,
 status ENUM('menunggu','diterima','ditolak') NOT NULL DEFAULT 'menunggu',
 catatan_verifikasi VARCHAR(255) NULL,
 pembelian_id BIGINT UNSIGNED NULL UNIQUE,
 diajukan_oleh BIGINT UNSIGNED NOT NULL,
 diverifikasi_oleh BIGINT UNSIGNED NULL,
 diverifikasi_pada TIMESTAMP NULL DEFAULT NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY (pemasok_id) REFERENCES pemasok(id),
 FOREIGN KEY (produk_id) REFERENCES produk(id),
 FOREIGN KEY (pembelian_id) REFERENCES pembelian(id) ON DELETE SET NULL,
 FOREIGN KEY (diajukan_oleh) REFERENCES users(id),
 FOREIGN KEY (diverifikasi_oleh) REFERENCES users(id) ON DELETE SET NULL,
 INDEX idx_penerimaan_status_tanggal(status,tanggal_penerimaan),
 INDEX idx_penerimaan_pemasok_tanggal(pemasok_id,tanggal_penerimaan)
) ENGINE=InnoDB;

CREATE TABLE penjualan (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 nomor_transaksi VARCHAR(60) NOT NULL UNIQUE,
 total DECIMAL(15,2) NOT NULL,
 dibayar DECIMAL(15,2) NOT NULL,
 kembalian DECIMAL(15,2) NOT NULL,
 user_id BIGINT UNSIGNED NOT NULL,
 status ENUM('sah','batal') NOT NULL DEFAULT 'sah',
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE detail_penjualan (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 penjualan_id BIGINT UNSIGNED NOT NULL,
 produk_id BIGINT UNSIGNED NOT NULL,
 jumlah INT UNSIGNED NOT NULL,
 harga_satuan DECIMAL(15,2) NOT NULL,
 subtotal DECIMAL(15,2) NOT NULL,
 FOREIGN KEY (penjualan_id) REFERENCES penjualan(id),
 FOREIGN KEY (produk_id) REFERENCES produk(id)
) ENGINE=InnoDB;

CREATE TABLE pesanan (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 nomor_pesanan VARCHAR(60) NOT NULL UNIQUE,
 anggota_id BIGINT UNSIGNED NOT NULL,
 total DECIMAL(15,2) NOT NULL,
 subtotal_produk DECIMAL(15,2) NOT NULL DEFAULT 0,
 biaya_pengiriman DECIMAL(15,2) NOT NULL DEFAULT 0,
 status ENUM('menunggu','diproses','selesai','ditolak') NOT NULL DEFAULT 'menunggu',
 penjualan_id BIGINT UNSIGNED NULL UNIQUE,
 ditangani_oleh BIGINT UNSIGNED NULL,
 alasan_tolak VARCHAR(255) NULL,
 status_diubah_pada TIMESTAMP NULL DEFAULT NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
 FOREIGN KEY (anggota_id) REFERENCES anggota(id),
 FOREIGN KEY (penjualan_id) REFERENCES penjualan(id) ON DELETE SET NULL,
 FOREIGN KEY (ditangani_oleh) REFERENCES users(id) ON DELETE SET NULL,
 INDEX idx_pesanan_anggota(anggota_id),
 INDEX idx_pesanan_status(status),
 INDEX idx_pesanan_tanggal(created_at)
) ENGINE=InnoDB;

ALTER TABLE mutasi_stok ADD CONSTRAINT fk_mutasi_pesanan FOREIGN KEY (pesanan_id) REFERENCES pesanan(id) ON DELETE SET NULL;

CREATE TABLE detail_pesanan (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 pesanan_id BIGINT UNSIGNED NOT NULL,
 produk_id BIGINT UNSIGNED NOT NULL,
 kode_produk VARCHAR(40) NOT NULL,
 nama_produk VARCHAR(120) NOT NULL,
 jumlah INT UNSIGNED NOT NULL,
 harga_satuan DECIMAL(15,2) NOT NULL,
 subtotal DECIMAL(15,2) NOT NULL,
 FOREIGN KEY (pesanan_id) REFERENCES pesanan(id) ON DELETE CASCADE,
 FOREIGN KEY (produk_id) REFERENCES produk(id),
 INDEX idx_detail_pesanan(pesanan_id)
) ENGINE=InnoDB;

CREATE TABLE kurir_profile (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 user_id BIGINT UNSIGNED NOT NULL UNIQUE,
 aktif TINYINT(1) NOT NULL DEFAULT 1,
 tersedia TINYINT(1) NOT NULL DEFAULT 1,
 nomor_telepon VARCHAR(25) NULL,
 latitude DECIMAL(10,7) NULL,
 longitude DECIMAL(10,7) NULL,
 gps_updated_at TIMESTAMP NULL DEFAULT NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
 FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
 INDEX idx_kurir_available(aktif,tersedia,gps_updated_at)
) ENGINE=InnoDB;

CREATE TABLE lokasi_kurir (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 kurir_id BIGINT UNSIGNED NOT NULL,
 latitude DECIMAL(10,7) NOT NULL,
 longitude DECIMAL(10,7) NOT NULL,
 akurasi_meter DECIMAL(8,2) NULL,
 waktu_update TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 pengiriman_id BIGINT UNSIGNED NULL,
 FOREIGN KEY (kurir_id) REFERENCES users(id) ON DELETE CASCADE,
 INDEX idx_lokasi_kurir_time(kurir_id,waktu_update)
) ENGINE=InnoDB;

CREATE TABLE alamat_pengiriman (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 anggota_id BIGINT UNSIGNED NOT NULL,
 nama_penerima VARCHAR(120) NOT NULL,
 nomor_telepon VARCHAR(25) NOT NULL,
 alamat_lengkap TEXT NOT NULL,
 provinsi VARCHAR(80) NULL,
 kabupaten VARCHAR(80) NULL,
 kecamatan VARCHAR(80) NULL,
 desa VARCHAR(80) NULL,
 catatan TEXT NULL,
 latitude DECIMAL(10,7) NULL,
 longitude DECIMAL(10,7) NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY (anggota_id) REFERENCES anggota(id),
 INDEX idx_alamat_anggota(anggota_id)
) ENGINE=InnoDB;

CREATE TABLE pengiriman (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 pesanan_id BIGINT UNSIGNED NOT NULL UNIQUE,
 kurir_id BIGINT UNSIGNED NULL,
 alamat_pengiriman_id BIGINT UNSIGNED NULL,
 metode_pengiriman ENUM('antar','ambil') NOT NULL DEFAULT 'ambil',
 status_pengiriman ENUM('menunggu_penugasan','kurir_ditemukan','menuju_koperasi','sedang_diantar','telah_sampai','dibatalkan') NOT NULL DEFAULT 'menunggu_penugasan',
 biaya_pengiriman DECIMAL(15,2) NOT NULL DEFAULT 0,
 waktu_penugasan TIMESTAMP NULL DEFAULT NULL,
 waktu_mulai TIMESTAMP NULL DEFAULT NULL,
 waktu_selesai TIMESTAMP NULL DEFAULT NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
 FOREIGN KEY (pesanan_id) REFERENCES pesanan(id) ON DELETE CASCADE,
 FOREIGN KEY (kurir_id) REFERENCES users(id) ON DELETE SET NULL,
 FOREIGN KEY (alamat_pengiriman_id) REFERENCES alamat_pengiriman(id) ON DELETE SET NULL,
 INDEX idx_pengiriman_status(status_pengiriman),
 INDEX idx_pengiriman_kurir(kurir_id,status_pengiriman)
) ENGINE=InnoDB;

CREATE TABLE riwayat_pengiriman (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 pengiriman_id BIGINT UNSIGNED NOT NULL,
 status VARCHAR(40) NOT NULL,
 keterangan VARCHAR(255) NULL,
 user_id BIGINT UNSIGNED NULL,
 waktu TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY (pengiriman_id) REFERENCES pengiriman(id) ON DELETE CASCADE,
 FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
 INDEX idx_riwayat_pengiriman(pengiriman_id,waktu)
) ENGINE=InnoDB;

CREATE TABLE kas (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 nomor_transaksi VARCHAR(60) NOT NULL UNIQUE,
 tipe ENUM('masuk','keluar') NOT NULL,
 nominal DECIMAL(15,2) NOT NULL,
 kategori VARCHAR(80) NOT NULL,
 keterangan VARCHAR(255) NOT NULL,
 user_id BIGINT UNSIGNED NOT NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY (user_id) REFERENCES users(id),
 INDEX idx_kas_tanggal(created_at)
) ENGINE=InnoDB;

CREATE TABLE pengaturan (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 kunci VARCHAR(80) NOT NULL UNIQUE,
 nilai TEXT NULL,
 updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE audit_log (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 user_id BIGINT UNSIGNED NULL,
 aksi VARCHAR(80) NOT NULL,
 detail VARCHAR(255) NULL,
 ip_address VARCHAR(45) NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
 INDEX idx_audit_created(created_at)
) ENGINE=InnoDB;

CREATE TABLE kuliner_wilayah (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 slug VARCHAR(50) NOT NULL UNIQUE,
 nama VARCHAR(100) NOT NULL UNIQUE,
 urutan SMALLINT UNSIGNED NOT NULL DEFAULT 0
) ENGINE=InnoDB;

CREATE TABLE kategori_kuliner (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 slug VARCHAR(50) NOT NULL UNIQUE,
 nama VARCHAR(80) NOT NULL UNIQUE
) ENGINE=InnoDB;

CREATE TABLE resep_kuliner (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 slug VARCHAR(180) NOT NULL UNIQUE,
 nama VARCHAR(160) NOT NULL,
 wilayah_id BIGINT UNSIGNED NOT NULL,
 daerah_asal VARCHAR(120) NOT NULL,
 kategori_id BIGINT UNSIGNED NOT NULL,
 cerita TEXT NULL,
 image_path VARCHAR(255) NULL,
 is_popular TINYINT(1) NOT NULL DEFAULT 0,
 waktu_menit SMALLINT UNSIGNED NOT NULL DEFAULT 60,
 porsi SMALLINT UNSIGNED NOT NULL DEFAULT 4,
 status ENUM('draft','published','archived') NOT NULL DEFAULT 'draft',
 user_id BIGINT UNSIGNED NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
 FOREIGN KEY (wilayah_id) REFERENCES kuliner_wilayah(id),
 FOREIGN KEY (kategori_id) REFERENCES kategori_kuliner(id),
 FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
 INDEX idx_resep_kuliner_publik(wilayah_id,status,kategori_id),
 INDEX idx_resep_kuliner_nama(nama)
) ENGINE=InnoDB;

CREATE TABLE banner_kuliner (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 image_path VARCHAR(255) NOT NULL,
 alt_text VARCHAR(160) NOT NULL,
 urutan SMALLINT UNSIGNED NOT NULL DEFAULT 1,
 aktif TINYINT(1) NOT NULL DEFAULT 1,
 user_id BIGINT UNSIGNED NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
 FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
 INDEX idx_banner_kuliner_aktif(aktif,urutan,id)
) ENGINE=InnoDB;

CREATE TABLE bahan_resep_kuliner (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 resep_id BIGINT UNSIGNED NOT NULL,
 nama VARCHAR(140) NOT NULL,
 jumlah DECIMAL(12,3) NOT NULL,
 satuan VARCHAR(40) NOT NULL,
 produk_id BIGINT UNSIGNED NULL,
 urutan SMALLINT UNSIGNED NOT NULL DEFAULT 0,
 FOREIGN KEY (resep_id) REFERENCES resep_kuliner(id) ON DELETE CASCADE,
 FOREIGN KEY (produk_id) REFERENCES produk(id) ON DELETE SET NULL,
 INDEX idx_bahan_resep(resep_id,urutan),
 INDEX idx_bahan_produk(produk_id)
) ENGINE=InnoDB;

CREATE TABLE langkah_resep_kuliner (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 resep_id BIGINT UNSIGNED NOT NULL,
 isi TEXT NOT NULL,
 urutan SMALLINT UNSIGNED NOT NULL DEFAULT 0,
 FOREIGN KEY (resep_id) REFERENCES resep_kuliner(id) ON DELETE CASCADE,
 INDEX idx_langkah_resep(resep_id,urutan)
) ENGINE=InnoDB;

INSERT INTO jenis_simpanan(nama,keterangan) VALUES
 ('Simpanan Pokok','Sesuai ketentuan koperasi'),
 ('Simpanan Wajib','Sesuai ketentuan koperasi'),
 ('Simpanan Sukarela','Setoran sukarela anggota');

INSERT INTO pengaturan(kunci,nilai) VALUES
 ('nama_koperasi','KOPERASI Digital'),
 ('alamat_koperasi','Isi alamat koperasi melalui pengaturan proyek'),
 ('biaya_pengiriman','15000'),
 ('latitude_koperasi','-6.2000000'),
 ('longitude_koperasi','106.8166667');

INSERT INTO kategori_produk(nama) VALUES
 ('Sembako'),('Pertanian'),('Peternakan'),('Makanan & Minuman'),
 ('Sayuran'),('Buah-buahan'),('Umbi-umbian'),('Bumbu dan Rempah'),
 ('Beras dan Palawija'),('Hasil Perkebunan'),
 ('Perlengkapan Rumah Tangga'),('Kebutuhan Dapur'),('Produk Kebersihan'),
 ('Kebutuhan Pribadi'),('Produk Lainnya');

-- Katalog produk sengaja dikosongkan: tambahkan produk melalui menu "Produk & Persediaan" setelah login admin.

-- Akun demo (ganti password setelah login pertama):
--   Admin   : admin    / Admin123!
--   Anggota : anggota1 / Anggota123!
INSERT INTO users(username,password_hash,nama,role) VALUES ('admin','$2y$10$2b7Om6qCSi6FZv.yja4UYeIp0SL.n3EQqefXmg9ANxFsd7rQ1QMfe','Administrator Demo','admin');
INSERT INTO anggota(nomor_anggota,nama,alamat,no_hp,tanggal_bergabung,status) VALUES ('A-0001','Anggota Demo','Alamat contoh','081234567890',CURDATE(),'aktif');
INSERT INTO users(username,password_hash,nama,role,anggota_id) VALUES ('anggota1','$2y$10$IkbTeGkzEa9p4gllolxy5Osu.nYzarIxPZxNrqrUaKrD6XIysWvee','Anggota Demo','anggota',(SELECT id FROM anggota WHERE nomor_anggota='A-0001'));
