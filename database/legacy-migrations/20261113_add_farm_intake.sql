-- Back up the database before applying. This migration preserves existing users and transactions.
SET @schema_name = DATABASE();

SELECT COUNT(*) INTO @has_column FROM INFORMATION_SCHEMA.COLUMNS
WHERE TABLE_SCHEMA=@schema_name AND TABLE_NAME='users' AND COLUMN_NAME='pemasok_id';
SET @sql = IF(@has_column=0,
 'ALTER TABLE users ADD COLUMN pemasok_id BIGINT UNSIGNED NULL AFTER anggota_id',
 'DO 0');
PREPARE kopdes_statement FROM @sql;
EXECUTE kopdes_statement;
DEALLOCATE PREPARE kopdes_statement;

SELECT COLUMN_TYPE INTO @role_type FROM INFORMATION_SCHEMA.COLUMNS
WHERE TABLE_SCHEMA=@schema_name AND TABLE_NAME='users' AND COLUMN_NAME='role';
SET @sql = IF(LOCATE('petani',@role_type)=0,
 'ALTER TABLE users MODIFY role ENUM(''admin'',''pengurus'',''bendahara'',''petugas'',''anggota'',''petani'') NOT NULL DEFAULT ''petugas''',
 'DO 0');
PREPARE kopdes_statement FROM @sql;
EXECUTE kopdes_statement;
DEALLOCATE PREPARE kopdes_statement;

SELECT COUNT(*) INTO @has_index FROM INFORMATION_SCHEMA.STATISTICS
WHERE TABLE_SCHEMA=@schema_name AND TABLE_NAME='users' AND INDEX_NAME='idx_users_pemasok';
SET @sql = IF(@has_index=0,'ALTER TABLE users ADD INDEX idx_users_pemasok(pemasok_id)','DO 0');
PREPARE kopdes_statement FROM @sql;
EXECUTE kopdes_statement;
DEALLOCATE PREPARE kopdes_statement;

SELECT COUNT(*) INTO @has_fk FROM INFORMATION_SCHEMA.KEY_COLUMN_USAGE
WHERE TABLE_SCHEMA=@schema_name AND TABLE_NAME='users' AND CONSTRAINT_NAME='fk_users_pemasok';
SET @sql = IF(@has_fk=0,
 'ALTER TABLE users ADD CONSTRAINT fk_users_pemasok FOREIGN KEY (pemasok_id) REFERENCES pemasok(id) ON DELETE SET NULL',
 'DO 0');
PREPARE kopdes_statement FROM @sql;
EXECUTE kopdes_statement;
DEALLOCATE PREPARE kopdes_statement;

CREATE TABLE IF NOT EXISTS penerimaan_hasil_tani (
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

INSERT IGNORE INTO kategori_produk(nama) VALUES
 ('Sayuran'),('Buah-buahan'),('Umbi-umbian'),('Bumbu dan Rempah'),
 ('Beras dan Palawija'),('Hasil Perkebunan');
