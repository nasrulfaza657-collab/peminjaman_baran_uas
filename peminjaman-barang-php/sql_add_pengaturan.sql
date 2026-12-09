-- Tabel pengaturan identitas & logo untuk laporan
-- Jalankan sekali di database db_peminjaman_barang2

CREATE TABLE IF NOT EXISTS `pengaturan` (
  `id` INT NOT NULL DEFAULT 1,
  `nama_instansi` VARCHAR(150) NOT NULL DEFAULT 'NAMA SEKOLAH / INSTANSI',
  `alamat` VARCHAR(255) NOT NULL DEFAULT 'Alamat lengkap sekolah / instansi',
  `kontak` VARCHAR(120) NOT NULL DEFAULT '',
  `logo` VARCHAR(255) DEFAULT NULL COMMENT 'Path relatif logo, contoh: uploads/logo/logo.png',
  `kota_ttd` VARCHAR(80) NOT NULL DEFAULT 'Ponorogo',
  `jabatan_ttd` VARCHAR(120) NOT NULL DEFAULT 'Kepala Laboratorium / Penanggung Jawab',
  `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT INTO `pengaturan` (`id`, `nama_instansi`, `alamat`, `kontak`, `logo`, `kota_ttd`, `jabatan_ttd`)
VALUES (1, 'NAMA SEKOLAH / INSTANSI', 'Alamat lengkap sekolah / instansi', 'Telepon / Email (opsional)', NULL, 'Ponorogo', 'Kepala Laboratorium / Penanggung Jawab')
ON DUPLICATE KEY UPDATE id = id;
