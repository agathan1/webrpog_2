CREATE TABLE pesanan (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 nomor_pesanan VARCHAR(60) NOT NULL UNIQUE,
 anggota_id BIGINT UNSIGNED NOT NULL,
 total DECIMAL(15,2) NOT NULL,
 status ENUM('menunggu','diproses','selesai','ditolak') NOT NULL DEFAULT 'menunggu',
 penjualan_id BIGINT UNSIGNED NULL UNIQUE,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
 FOREIGN KEY (anggota_id) REFERENCES anggota(id),
 FOREIGN KEY (penjualan_id) REFERENCES penjualan(id) ON DELETE SET NULL,
 INDEX idx_pesanan_anggota(anggota_id),
 INDEX idx_pesanan_status(status),
 INDEX idx_pesanan_tanggal(created_at)
) ENGINE=InnoDB;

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
