-- Back up the database before applying. Historical sales and order records are retained.

SET @schema_name = DATABASE();
SELECT COUNT(*) INTO @has_supplier_column FROM INFORMATION_SCHEMA.COLUMNS
WHERE TABLE_SCHEMA=@schema_name AND TABLE_NAME='produk' AND COLUMN_NAME='pemasok_id';
SET @sql = IF(@has_supplier_column=0,'ALTER TABLE produk ADD COLUMN pemasok_id BIGINT UNSIGNED NULL AFTER satuan','DO 0');
PREPARE kopdes_statement FROM @sql;
EXECUTE kopdes_statement;
DEALLOCATE PREPARE kopdes_statement;

SELECT COUNT(*) INTO @has_column FROM INFORMATION_SCHEMA.COLUMNS
WHERE TABLE_SCHEMA=@schema_name AND TABLE_NAME='produk' AND COLUMN_NAME='harga_coret';
SET @sql = IF(@has_column=1,'ALTER TABLE produk DROP COLUMN harga_coret','DO 0');
PREPARE kopdes_statement FROM @sql;
EXECUTE kopdes_statement;
DEALLOCATE PREPARE kopdes_statement;

SELECT COUNT(*) INTO @has_column FROM INFORMATION_SCHEMA.COLUMNS
WHERE TABLE_SCHEMA=@schema_name AND TABLE_NAME='produk' AND COLUMN_NAME='ukuran';
SET @sql = IF(@has_column=1,'ALTER TABLE produk DROP COLUMN ukuran','DO 0');
PREPARE kopdes_statement FROM @sql;
EXECUTE kopdes_statement;
DEALLOCATE PREPARE kopdes_statement;

SELECT COUNT(*) INTO @has_column FROM INFORMATION_SCHEMA.COLUMNS
WHERE TABLE_SCHEMA=@schema_name AND TABLE_NAME='produk' AND COLUMN_NAME='warna';
SET @sql = IF(@has_column=1,'ALTER TABLE produk DROP COLUMN warna','DO 0');
PREPARE kopdes_statement FROM @sql;
EXECUTE kopdes_statement;
DEALLOCATE PREPARE kopdes_statement;

SELECT COUNT(*) INTO @has_column FROM INFORMATION_SCHEMA.COLUMNS
WHERE TABLE_SCHEMA=@schema_name AND TABLE_NAME='detail_pesanan' AND COLUMN_NAME='ukuran';
SET @sql = IF(@has_column=1,'ALTER TABLE detail_pesanan DROP COLUMN ukuran','DO 0');
PREPARE kopdes_statement FROM @sql;
EXECUTE kopdes_statement;
DEALLOCATE PREPARE kopdes_statement;

SELECT COUNT(*) INTO @has_column FROM INFORMATION_SCHEMA.COLUMNS
WHERE TABLE_SCHEMA=@schema_name AND TABLE_NAME='detail_pesanan' AND COLUMN_NAME='warna';
SET @sql = IF(@has_column=1,'ALTER TABLE detail_pesanan DROP COLUMN warna','DO 0');
PREPARE kopdes_statement FROM @sql;
EXECUTE kopdes_statement;
DEALLOCATE PREPARE kopdes_statement;

CREATE TABLE IF NOT EXISTS pemasok (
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

CREATE TABLE IF NOT EXISTS mutasi_stok (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 produk_id BIGINT UNSIGNED NOT NULL,
 tipe ENUM('masuk','keluar','penyesuaian') NOT NULL,
 jumlah INT UNSIGNED NOT NULL,
 stok_sebelum INT UNSIGNED NOT NULL,
 stok_sesudah INT UNSIGNED NOT NULL,
 keterangan VARCHAR(255) NULL,
 user_id BIGINT UNSIGNED NOT NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 INDEX idx_mutasi_produk_tanggal(produk_id,created_at),
 INDEX idx_mutasi_tanggal(created_at)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS pembelian (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 nomor_transaksi VARCHAR(60) NOT NULL UNIQUE,
 pemasok_id BIGINT UNSIGNED NULL,
 total DECIMAL(15,2) NOT NULL,
 catatan VARCHAR(255) NULL,
 user_id BIGINT UNSIGNED NOT NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 INDEX idx_pembelian_tanggal(created_at)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS detail_pembelian (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 pembelian_id BIGINT UNSIGNED NOT NULL,
 produk_id BIGINT UNSIGNED NOT NULL,
 jumlah INT UNSIGNED NOT NULL,
 harga_satuan DECIMAL(15,2) NOT NULL,
 subtotal DECIMAL(15,2) NOT NULL,
 INDEX idx_detail_pembelian(pembelian_id)
) ENGINE=InnoDB;

UPDATE produk SET aktif=0 WHERE kode LIKE 'RNA-%';
UPDATE kategori_produk SET nama=CONCAT('Arsip Kategori ',id)
WHERE LOWER(nama) IN ('pakaian pria','pakaian wanita','anak & bayi','seragam',
 'kemeja & atasan','kaos','celana & bawahan','rok','jaket & outer',
 'hijab & pakaian muslim','kain & bahan','aksesori sandang','koleksi lainnya');
UPDATE produk p JOIN kategori_produk k ON k.id=p.kategori_id
SET p.aktif=0 WHERE k.nama LIKE 'Arsip Kategori %';
INSERT IGNORE INTO kategori_produk(nama) VALUES
 ('Sembako'),('Pertanian'),('Peternakan'),('Makanan & Minuman'),
 ('Perlengkapan Rumah Tangga'),('Kebutuhan Dapur'),('Produk Kebersihan'),
 ('Kebutuhan Pribadi'),('Produk Lainnya');
DELETE FROM pengaturan WHERE kunci IN ('nama_toko','tagline_toko','alamat_toko');
INSERT IGNORE INTO pengaturan(kunci,nilai) VALUES
 ('nama_koperasi','KOPERASI Digital'),
 ('alamat_koperasi','Isi alamat koperasi melalui pengaturan proyek');
