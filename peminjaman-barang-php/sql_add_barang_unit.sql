-- OPSIONAL: tabel ini dibuat otomatis oleh aplikasi saat halaman Barang / Cetak Barcode dibuka.
-- Jalankan manual di phpMyAdmin hanya jika ingin membuatnya lebih dulu.
CREATE TABLE IF NOT EXISTS `barang_unit` (
  `id_unit` INT NOT NULL AUTO_INCREMENT,
  `id_barang` INT NOT NULL,
  `no_unit` INT NOT NULL,
  `kode_unit` VARCHAR(50) NOT NULL,
  `dibuat` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_unit`),
  UNIQUE KEY `uq_unit_kode` (`kode_unit`),
  UNIQUE KEY `uq_unit_no` (`id_barang`,`no_unit`),
  CONSTRAINT `fk_unit_barang` FOREIGN KEY (`id_barang`) REFERENCES `barang` (`id_barang`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
