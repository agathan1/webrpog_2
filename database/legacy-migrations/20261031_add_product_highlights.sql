ALTER TABLE produk
    ADD COLUMN deskripsi TEXT NULL AFTER nama,
    ADD COLUMN is_featured TINYINT(1) NOT NULL DEFAULT 0 AFTER image_path,
    ADD INDEX idx_produk_featured (is_featured, aktif);
