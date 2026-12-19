-- KOPDES DIGITAL: role 'pengurus' digabung ke 'petugas'.
-- Jalankan SETELAH semua migrasi lain, dan setelah backup database.
-- Aman dijalankan berulang.
--
-- Akibat: akun yang tadinya pengurus menjadi petugas. Hak khusus pengurus
-- (hapus anggota, ubah tarif/lokasi pengiriman, Laporan Koperasi) tidak lagi
-- dimiliki petugas. Hapus anggota dan tarif hanya untuk admin; Laporan untuk
-- admin dan bendahara.

SET @schema_name = DATABASE();

UPDATE users SET role='petugas' WHERE role='pengurus';

SELECT COUNT(*) INTO @has FROM INFORMATION_SCHEMA.COLUMNS
WHERE TABLE_SCHEMA=@schema_name AND TABLE_NAME='users' AND COLUMN_NAME='role';
SET @sql = IF(@has=1,
 'ALTER TABLE users MODIFY role ENUM(''admin'',''bendahara'',''petugas'',''anggota'',''petani'',''kurir'') NOT NULL DEFAULT ''petugas''',
 'DO 0');
PREPARE kopdes_statement FROM @sql;
EXECUTE kopdes_statement;
DEALLOCATE PREPARE kopdes_statement;
