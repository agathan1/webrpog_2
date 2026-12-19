-- KOPDES DIGITAL: pengiriman, kurir, alamat snapshot, dan GPS tracking
-- Aman dijalankan berulang. Jalankan sekali setelah backup database.

SET @schema_name = DATABASE();

SELECT COUNT(*) INTO @has FROM INFORMATION_SCHEMA.COLUMNS
WHERE TABLE_SCHEMA=@schema_name AND TABLE_NAME='users' AND COLUMN_NAME='role';
SET @sql = IF(@has=1,
 'ALTER TABLE users MODIFY role ENUM(''admin'',''pengurus'',''bendahara'',''petugas'',''anggota'',''petani'',''kurir'') NOT NULL DEFAULT ''petugas''',
 'DO 0');
PREPARE kopdes_statement FROM @sql;
EXECUTE kopdes_statement;
DEALLOCATE PREPARE kopdes_statement;

CREATE TABLE IF NOT EXISTS kurir_profile (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 user_id BIGINT UNSIGNED NOT NULL UNIQUE,
 aktif TINYINT(1) NOT NULL DEFAULT 1,
 tersedia TINYINT(1) NOT NULL DEFAULT 1,
 latitude DECIMAL(10,7) NULL,
 longitude DECIMAL(10,7) NULL,
 gps_updated_at TIMESTAMP NULL DEFAULT NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
 FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
 INDEX idx_kurir_available(aktif,tersedia,gps_updated_at)
) ENGINE=InnoDB;

SELECT COUNT(*) INTO @has FROM INFORMATION_SCHEMA.COLUMNS
WHERE TABLE_SCHEMA=@schema_name AND TABLE_NAME='kurir_profile' AND COLUMN_NAME='nomor_telepon';
SET @sql = IF(@has=0,'ALTER TABLE kurir_profile ADD COLUMN nomor_telepon VARCHAR(25) NULL AFTER tersedia','DO 0');
PREPARE kopdes_statement FROM @sql; EXECUTE kopdes_statement; DEALLOCATE PREPARE kopdes_statement;

CREATE TABLE IF NOT EXISTS lokasi_kurir (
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

CREATE TABLE IF NOT EXISTS alamat_pengiriman (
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

CREATE TABLE IF NOT EXISTS pengiriman (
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

CREATE TABLE IF NOT EXISTS riwayat_pengiriman (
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

INSERT INTO pengaturan(kunci,nilai)
VALUES ('biaya_pengiriman','15000'),('latitude_koperasi','-6.2000000'),('longitude_koperasi','106.8166667')
ON DUPLICATE KEY UPDATE kunci=kunci;

SELECT COUNT(*) INTO @has FROM INFORMATION_SCHEMA.COLUMNS
WHERE TABLE_SCHEMA=@schema_name AND TABLE_NAME='pesanan' AND COLUMN_NAME='subtotal_produk';
SET @sql = IF(@has=0,'ALTER TABLE pesanan ADD COLUMN subtotal_produk DECIMAL(15,2) NOT NULL DEFAULT 0 AFTER total','DO 0');
PREPARE kopdes_statement FROM @sql; EXECUTE kopdes_statement; DEALLOCATE PREPARE kopdes_statement;

SELECT COUNT(*) INTO @has FROM INFORMATION_SCHEMA.COLUMNS
WHERE TABLE_SCHEMA=@schema_name AND TABLE_NAME='pesanan' AND COLUMN_NAME='biaya_pengiriman';
SET @sql = IF(@has=0,'ALTER TABLE pesanan ADD COLUMN biaya_pengiriman DECIMAL(15,2) NOT NULL DEFAULT 0 AFTER subtotal_produk','DO 0');
PREPARE kopdes_statement FROM @sql; EXECUTE kopdes_statement; DEALLOCATE PREPARE kopdes_statement;
