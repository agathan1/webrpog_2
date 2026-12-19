-- KOPDES — Perbaikan relasi antar tabel & pelacakan pesanan.
-- AMAN DIJALANKAN BERULANG (idempoten). Backup database terlebih dahulu.
--
-- Isi:
--  1. pesanan   : siapa yang memproses (ditangani_oleh), alasan penolakan, waktu perubahan status.
--  2. mutasi_stok: tautan ke pesanan (pesanan_id) agar pergerakan stok bisa ditelusuri ke asalnya.
--  3. Melengkapi foreign key yang hilang pada database hasil migrasi lama
--     (mutasi_stok, pembelian, detail_pembelian, produk->pemasok).
--     FK hanya dipasang bila tidak ada data yatim; kolom opsional yang yatim di-NULL-kan lebih dulu.
--     Ringkasan FK yang masih belum terpasang ditampilkan di akhir skrip.

SET @schema_name = DATABASE();
-- ===== 1. Pelacakan pesanan =====
SELECT COUNT(*) INTO @has FROM INFORMATION_SCHEMA.COLUMNS
WHERE TABLE_SCHEMA=@schema_name AND TABLE_NAME='pesanan' AND COLUMN_NAME='ditangani_oleh';
SET @sql = IF(@has=0,'ALTER TABLE pesanan ADD COLUMN ditangani_oleh BIGINT UNSIGNED NULL AFTER penjualan_id','DO 0');
PREPARE kopdes_statement FROM @sql;
EXECUTE kopdes_statement;
DEALLOCATE PREPARE kopdes_statement;

SELECT COUNT(*) INTO @has FROM INFORMATION_SCHEMA.COLUMNS
WHERE TABLE_SCHEMA=@schema_name AND TABLE_NAME='pesanan' AND COLUMN_NAME='alasan_tolak';
SET @sql = IF(@has=0,'ALTER TABLE pesanan ADD COLUMN alasan_tolak VARCHAR(255) NULL AFTER ditangani_oleh','DO 0');
PREPARE kopdes_statement FROM @sql;
EXECUTE kopdes_statement;
DEALLOCATE PREPARE kopdes_statement;

SELECT COUNT(*) INTO @has FROM INFORMATION_SCHEMA.COLUMNS
WHERE TABLE_SCHEMA=@schema_name AND TABLE_NAME='pesanan' AND COLUMN_NAME='status_diubah_pada';
SET @sql = IF(@has=0,'ALTER TABLE pesanan ADD COLUMN status_diubah_pada TIMESTAMP NULL DEFAULT NULL AFTER alasan_tolak','DO 0');
PREPARE kopdes_statement FROM @sql;
EXECUTE kopdes_statement;
DEALLOCATE PREPARE kopdes_statement;

UPDATE pesanan c LEFT JOIN users p ON p.id=c.ditangani_oleh
SET c.ditangani_oleh=NULL WHERE c.ditangani_oleh IS NOT NULL AND p.id IS NULL;
SELECT COUNT(*) INTO @has FROM INFORMATION_SCHEMA.KEY_COLUMN_USAGE
WHERE TABLE_SCHEMA=@schema_name AND TABLE_NAME='pesanan' AND COLUMN_NAME='ditangani_oleh' AND REFERENCED_TABLE_NAME='users';
SELECT COUNT(*) INTO @orphans FROM pesanan c LEFT JOIN users p ON p.id=c.ditangani_oleh
WHERE c.ditangani_oleh IS NOT NULL AND p.id IS NULL;
SET @sql = IF(@has=0 AND @orphans=0,'ALTER TABLE pesanan ADD CONSTRAINT fk_pesanan_ditangani FOREIGN KEY (ditangani_oleh) REFERENCES users(id) ON DELETE SET NULL','DO 0');
PREPARE kopdes_statement FROM @sql;
EXECUTE kopdes_statement;
DEALLOCATE PREPARE kopdes_statement;

-- ===== 2. Mutasi stok -> pesanan =====
SELECT COUNT(*) INTO @has FROM INFORMATION_SCHEMA.COLUMNS
WHERE TABLE_SCHEMA=@schema_name AND TABLE_NAME='mutasi_stok' AND COLUMN_NAME='pesanan_id';
SET @sql = IF(@has=0,'ALTER TABLE mutasi_stok ADD COLUMN pesanan_id BIGINT UNSIGNED NULL AFTER user_id','DO 0');
PREPARE kopdes_statement FROM @sql;
EXECUTE kopdes_statement;
DEALLOCATE PREPARE kopdes_statement;

UPDATE mutasi_stok c LEFT JOIN pesanan p ON p.id=c.pesanan_id
SET c.pesanan_id=NULL WHERE c.pesanan_id IS NOT NULL AND p.id IS NULL;
SELECT COUNT(*) INTO @has FROM INFORMATION_SCHEMA.KEY_COLUMN_USAGE
WHERE TABLE_SCHEMA=@schema_name AND TABLE_NAME='mutasi_stok' AND COLUMN_NAME='pesanan_id' AND REFERENCED_TABLE_NAME='pesanan';
SELECT COUNT(*) INTO @orphans FROM mutasi_stok c LEFT JOIN pesanan p ON p.id=c.pesanan_id
WHERE c.pesanan_id IS NOT NULL AND p.id IS NULL;
SET @sql = IF(@has=0 AND @orphans=0,'ALTER TABLE mutasi_stok ADD CONSTRAINT fk_mutasi_pesanan FOREIGN KEY (pesanan_id) REFERENCES pesanan(id) ON DELETE SET NULL','DO 0');
PREPARE kopdes_statement FROM @sql;
EXECUTE kopdes_statement;
DEALLOCATE PREPARE kopdes_statement;

-- ===== 3. Melengkapi foreign key yang hilang di database hasil migrasi lama =====
UPDATE produk c LEFT JOIN pemasok p ON p.id=c.pemasok_id
SET c.pemasok_id=NULL WHERE c.pemasok_id IS NOT NULL AND p.id IS NULL;
SELECT COUNT(*) INTO @has FROM INFORMATION_SCHEMA.KEY_COLUMN_USAGE
WHERE TABLE_SCHEMA=@schema_name AND TABLE_NAME='produk' AND COLUMN_NAME='pemasok_id' AND REFERENCED_TABLE_NAME='pemasok';
SELECT COUNT(*) INTO @orphans FROM produk c LEFT JOIN pemasok p ON p.id=c.pemasok_id
WHERE c.pemasok_id IS NOT NULL AND p.id IS NULL;
SET @sql = IF(@has=0 AND @orphans=0,'ALTER TABLE produk ADD CONSTRAINT fk_produk_pemasok FOREIGN KEY (pemasok_id) REFERENCES pemasok(id) ON DELETE SET NULL','DO 0');
PREPARE kopdes_statement FROM @sql;
EXECUTE kopdes_statement;
DEALLOCATE PREPARE kopdes_statement;

SELECT COUNT(*) INTO @has FROM INFORMATION_SCHEMA.KEY_COLUMN_USAGE
WHERE TABLE_SCHEMA=@schema_name AND TABLE_NAME='mutasi_stok' AND COLUMN_NAME='produk_id' AND REFERENCED_TABLE_NAME='produk';
SELECT COUNT(*) INTO @orphans FROM mutasi_stok c LEFT JOIN produk p ON p.id=c.produk_id
WHERE c.produk_id IS NOT NULL AND p.id IS NULL;
SET @sql = IF(@has=0 AND @orphans=0,'ALTER TABLE mutasi_stok ADD CONSTRAINT fk_mutasi_produk FOREIGN KEY (produk_id) REFERENCES produk(id)','DO 0');
PREPARE kopdes_statement FROM @sql;
EXECUTE kopdes_statement;
DEALLOCATE PREPARE kopdes_statement;

SELECT COUNT(*) INTO @has FROM INFORMATION_SCHEMA.KEY_COLUMN_USAGE
WHERE TABLE_SCHEMA=@schema_name AND TABLE_NAME='mutasi_stok' AND COLUMN_NAME='user_id' AND REFERENCED_TABLE_NAME='users';
SELECT COUNT(*) INTO @orphans FROM mutasi_stok c LEFT JOIN users p ON p.id=c.user_id
WHERE c.user_id IS NOT NULL AND p.id IS NULL;
SET @sql = IF(@has=0 AND @orphans=0,'ALTER TABLE mutasi_stok ADD CONSTRAINT fk_mutasi_user FOREIGN KEY (user_id) REFERENCES users(id)','DO 0');
PREPARE kopdes_statement FROM @sql;
EXECUTE kopdes_statement;
DEALLOCATE PREPARE kopdes_statement;

UPDATE pembelian c LEFT JOIN pemasok p ON p.id=c.pemasok_id
SET c.pemasok_id=NULL WHERE c.pemasok_id IS NOT NULL AND p.id IS NULL;
SELECT COUNT(*) INTO @has FROM INFORMATION_SCHEMA.KEY_COLUMN_USAGE
WHERE TABLE_SCHEMA=@schema_name AND TABLE_NAME='pembelian' AND COLUMN_NAME='pemasok_id' AND REFERENCED_TABLE_NAME='pemasok';
SELECT COUNT(*) INTO @orphans FROM pembelian c LEFT JOIN pemasok p ON p.id=c.pemasok_id
WHERE c.pemasok_id IS NOT NULL AND p.id IS NULL;
SET @sql = IF(@has=0 AND @orphans=0,'ALTER TABLE pembelian ADD CONSTRAINT fk_pembelian_pemasok FOREIGN KEY (pemasok_id) REFERENCES pemasok(id) ON DELETE SET NULL','DO 0');
PREPARE kopdes_statement FROM @sql;
EXECUTE kopdes_statement;
DEALLOCATE PREPARE kopdes_statement;

SELECT COUNT(*) INTO @has FROM INFORMATION_SCHEMA.KEY_COLUMN_USAGE
WHERE TABLE_SCHEMA=@schema_name AND TABLE_NAME='pembelian' AND COLUMN_NAME='user_id' AND REFERENCED_TABLE_NAME='users';
SELECT COUNT(*) INTO @orphans FROM pembelian c LEFT JOIN users p ON p.id=c.user_id
WHERE c.user_id IS NOT NULL AND p.id IS NULL;
SET @sql = IF(@has=0 AND @orphans=0,'ALTER TABLE pembelian ADD CONSTRAINT fk_pembelian_user FOREIGN KEY (user_id) REFERENCES users(id)','DO 0');
PREPARE kopdes_statement FROM @sql;
EXECUTE kopdes_statement;
DEALLOCATE PREPARE kopdes_statement;

SELECT COUNT(*) INTO @has FROM INFORMATION_SCHEMA.KEY_COLUMN_USAGE
WHERE TABLE_SCHEMA=@schema_name AND TABLE_NAME='detail_pembelian' AND COLUMN_NAME='pembelian_id' AND REFERENCED_TABLE_NAME='pembelian';
SELECT COUNT(*) INTO @orphans FROM detail_pembelian c LEFT JOIN pembelian p ON p.id=c.pembelian_id
WHERE c.pembelian_id IS NOT NULL AND p.id IS NULL;
SET @sql = IF(@has=0 AND @orphans=0,'ALTER TABLE detail_pembelian ADD CONSTRAINT fk_detail_pembelian_pembelian FOREIGN KEY (pembelian_id) REFERENCES pembelian(id) ON DELETE CASCADE','DO 0');
PREPARE kopdes_statement FROM @sql;
EXECUTE kopdes_statement;
DEALLOCATE PREPARE kopdes_statement;

SELECT COUNT(*) INTO @has FROM INFORMATION_SCHEMA.KEY_COLUMN_USAGE
WHERE TABLE_SCHEMA=@schema_name AND TABLE_NAME='detail_pembelian' AND COLUMN_NAME='produk_id' AND REFERENCED_TABLE_NAME='produk';
SELECT COUNT(*) INTO @orphans FROM detail_pembelian c LEFT JOIN produk p ON p.id=c.produk_id
WHERE c.produk_id IS NOT NULL AND p.id IS NULL;
SET @sql = IF(@has=0 AND @orphans=0,'ALTER TABLE detail_pembelian ADD CONSTRAINT fk_detail_pembelian_produk FOREIGN KEY (produk_id) REFERENCES produk(id)','DO 0');
PREPARE kopdes_statement FROM @sql;
EXECUTE kopdes_statement;
DEALLOCATE PREPARE kopdes_statement;

-- ===== Ringkasan: daftar FK yang seharusnya ada tetapi belum terpasang (kosong = semua lengkap) =====
SELECT t.tabel, t.kolom, t.induk AS 'merujuk_ke', 'BELUM TERPASANG (periksa data yatim)' AS status
FROM (
  SELECT 'pesanan' tabel,'ditangani_oleh' kolom,'users' induk UNION ALL
  SELECT 'mutasi_stok','pesanan_id','pesanan' UNION ALL
  SELECT 'produk','pemasok_id','pemasok' UNION ALL
  SELECT 'mutasi_stok','produk_id','produk' UNION ALL
  SELECT 'mutasi_stok','user_id','users' UNION ALL
  SELECT 'pembelian','pemasok_id','pemasok' UNION ALL
  SELECT 'pembelian','user_id','users' UNION ALL
  SELECT 'detail_pembelian','pembelian_id','pembelian' UNION ALL
  SELECT 'detail_pembelian','produk_id','produk'
) t
LEFT JOIN INFORMATION_SCHEMA.KEY_COLUMN_USAGE k
  ON k.TABLE_SCHEMA=DATABASE() AND k.TABLE_NAME=t.tabel AND k.COLUMN_NAME=t.kolom AND k.REFERENCED_TABLE_NAME=t.induk
WHERE k.CONSTRAINT_NAME IS NULL;
