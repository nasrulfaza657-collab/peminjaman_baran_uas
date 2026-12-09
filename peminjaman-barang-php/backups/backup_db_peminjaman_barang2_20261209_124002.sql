-- LabPinjam database backup
-- Database : db_peminjaman_barang2
-- Dibuat   : 2026-12-09 12:40:02

SET FOREIGN_KEY_CHECKS=0;
SET SQL_MODE='NO_AUTO_VALUE_ON_ZERO';
SET NAMES utf8mb4;

-- Tabel barang
DROP TABLE IF EXISTS `barang`;
CREATE TABLE `barang` (
  `id_barang` int(11) NOT NULL AUTO_INCREMENT,
  `id_kategori` int(11) NOT NULL,
  `kode_barang` varchar(20) NOT NULL,
  `barcode` varchar(30) DEFAULT NULL,
  `nama_barang` varchar(100) NOT NULL,
  `stok` int(11) NOT NULL DEFAULT 0,
  `kondisi` enum('baik','rusak ringan','rusak berat') NOT NULL DEFAULT 'baik',
  `keterangan` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`id_barang`),
  UNIQUE KEY `kode_barang` (`kode_barang`),
  UNIQUE KEY `uq_barang_barcode` (`barcode`),
  KEY `fk_barang_kategori` (`id_kategori`),
  KEY `idx_barang_nama` (`nama_barang`),
  CONSTRAINT `fk_barang_kategori` FOREIGN KEY (`id_kategori`) REFERENCES `kategori` (`id_kategori`) ON UPDATE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=12 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT INTO `barang` (`id_barang`,`id_kategori`,`kode_barang`,`barcode`,`nama_barang`,`stok`,`kondisi`,`keterangan`) VALUES
('1','1','BRG-001','BRG-001','Laptop Praktik','10','baik',NULL),
('2','1','BRG-002','BRG-002','Mouse USB','15','baik',NULL),
('3','2','BRG-003','BRG-003','Router MikroTik','5','baik',NULL),
('4','2','BRG-004','BRG-004','Switch 8 Port','6','baik',NULL),
('5','2','BRG-005','BRG-005','Crimping Tool','5','baik',NULL),
('6','3','BRG-006','BRG-006','Multimeter Digital','7','baik',NULL),
('7','3','BRG-007','BRG-007','Solder Set','5','rusak ringan',NULL),
('8','4','BRG-008','BRG-008','Proyektor','3','baik',NULL),
('9','1','BRG-009','BRG-009','Keyboard USB','12','baik',NULL),
('10','3','AIR-51','724133472915','AIR','1','baik','bebas');

-- Tabel kategori
DROP TABLE IF EXISTS `kategori`;
CREATE TABLE `kategori` (
  `id_kategori` int(11) NOT NULL AUTO_INCREMENT,
  `nama_kategori` varchar(50) NOT NULL,
  `deskripsi` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`id_kategori`),
  UNIQUE KEY `nama_kategori` (`nama_kategori`)
) ENGINE=InnoDB AUTO_INCREMENT=5 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT INTO `kategori` (`id_kategori`,`nama_kategori`,`deskripsi`) VALUES
('1','Komputer','Perangkat komputer dan periferal'),
('2','Jaringan','Perangkat jaringan komputer'),
('3','Elektronika','Peralatan praktik elektronika'),
('4','Presentasi','Perangkat presentasi');

-- Tabel log_aktivitas
DROP TABLE IF EXISTS `log_aktivitas`;
CREATE TABLE `log_aktivitas` (
  `id_log` int(11) NOT NULL AUTO_INCREMENT,
  `id_user` int(11) DEFAULT NULL,
  `aktivitas` varchar(100) NOT NULL,
  `keterangan` text DEFAULT NULL,
  `waktu` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id_log`),
  KEY `fk_log_user` (`id_user`),
  KEY `idx_log_waktu` (`waktu`),
  CONSTRAINT `fk_log_user` FOREIGN KEY (`id_user`) REFERENCES `users` (`id_user`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=29 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT INTO `log_aktivitas` (`id_log`,`id_user`,`aktivitas`,`keterangan`,`waktu`) VALUES
('1','4','PENGAJUAN PEMINJAMAN','ID peminjaman: 1, jumlah: 2','2026-12-08 18:29:36'),
('2','2','STATUS DISETUJUI','Perubahan status peminjaman ID 1 dari menunggu menjadi disetujui','2026-12-08 18:29:45'),
('3','2','STATUS DIKEMBALIKAN','Perubahan status peminjaman ID 1 dari disetujui menjadi dikembalikan','2026-12-08 18:30:17'),
('4','3','PENGAJUAN PEMINJAMAN','ID peminjaman: 2, jumlah: 5','2026-12-08 18:31:33'),
('5','2','STATUS DITOLAK','Perubahan status peminjaman ID 2 dari menunggu menjadi ditolak','2026-12-08 18:31:55'),
('6','3','PENGAJUAN PEMINJAMAN','ID peminjaman: 3, jumlah: 1','2026-12-08 18:32:18'),
('7','3','PENGAJUAN PEMINJAMAN','ID peminjaman: 4, jumlah: 1','2026-12-08 18:32:32'),
('8','3','PENGAJUAN PEMINJAMAN','ID peminjaman: 5, jumlah: 1','2026-12-08 18:32:39'),
('9','4','PENGAJUAN PEMINJAMAN','ID peminjaman: 6, jumlah: 1','2026-12-08 18:35:40'),
('10','1','LOGOUT','Pengguna keluar dari sistem','2026-12-09 09:21:55'),
('11','1','LOGIN','Pengguna masuk ke sistem','2026-12-09 09:23:17'),
('12','3','LOGIN','Pengguna masuk ke sistem','2026-12-09 09:26:38'),
('13','2','STATUS DIKEMBALIKAN','Perubahan status peminjaman ID 6 dari disetujui menjadi dikembalikan','2026-12-09 09:28:09'),
('14','1','BACKUP DATABASE','File: backup_db_peminjaman_barang2_20261209_103214.sql','2026-12-09 10:32:14'),
('15','1','STATUS DISETUJUI','Perubahan status peminjaman ID 3 dari menunggu menjadi disetujui','2026-12-09 10:34:47'),
('16','1','STATUS DIKEMBALIKAN','Perubahan status peminjaman ID 3 dari disetujui menjadi dikembalikan','2026-12-09 10:35:23'),
('17','3','LOGOUT','Pengguna keluar dari sistem','2026-12-09 10:37:19'),
('18','3','LOGIN','Pengguna masuk ke sistem','2026-12-09 10:38:04'),
('19','3','PENGAJUAN PEMINJAMAN','ID peminjaman: 7, jumlah: 3','2026-12-09 10:38:29'),
('20','1','STATUS DISETUJUI','Perubahan status peminjaman ID 7 dari menunggu menjadi disetujui','2026-12-09 10:39:24'),
('21','3','LOGOUT','Pengguna keluar dari sistem','2026-12-09 10:40:10'),
('22','2','LOGIN','Pengguna masuk ke sistem','2026-12-09 10:40:39'),
('23','1','Pengaturan laporan','Memperbarui identitas & logo laporan','2026-12-09 11:17:18'),
('24','1','Pengaturan laporan','Memperbarui identitas & logo laporan','2026-12-09 11:17:57'),
('25','1','LOGOUT','Pengguna keluar dari sistem','2026-12-09 12:38:20'),
('26','3','LOGIN','Pengguna masuk ke sistem','2026-12-09 12:39:13'),
('27','3','LOGOUT','Pengguna keluar dari sistem','2026-12-09 12:39:51'),
('28','1','LOGIN','Pengguna masuk ke sistem','2026-12-09 12:39:52');

-- Tabel peminjaman
DROP TABLE IF EXISTS `peminjaman`;
CREATE TABLE `peminjaman` (
  `id_peminjaman` int(11) NOT NULL AUTO_INCREMENT,
  `id_user` int(11) NOT NULL,
  `id_barang` int(11) NOT NULL,
  `id_petugas` int(11) DEFAULT NULL,
  `jumlah` int(11) NOT NULL DEFAULT 1,
  `tgl_pengajuan` datetime NOT NULL DEFAULT current_timestamp(),
  `tgl_pinjam` date NOT NULL,
  `tgl_kembali_rencana` date NOT NULL,
  `status` enum('menunggu','disetujui','ditolak','dikembalikan') NOT NULL DEFAULT 'menunggu',
  `catatan` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`id_peminjaman`),
  KEY `fk_peminjaman_user` (`id_user`),
  KEY `fk_peminjaman_barang` (`id_barang`),
  KEY `fk_peminjaman_petugas` (`id_petugas`),
  KEY `idx_peminjaman_status` (`status`),
  CONSTRAINT `fk_peminjaman_barang` FOREIGN KEY (`id_barang`) REFERENCES `barang` (`id_barang`) ON UPDATE CASCADE,
  CONSTRAINT `fk_peminjaman_petugas` FOREIGN KEY (`id_petugas`) REFERENCES `users` (`id_user`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_peminjaman_user` FOREIGN KEY (`id_user`) REFERENCES `users` (`id_user`) ON UPDATE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=8 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT INTO `peminjaman` (`id_peminjaman`,`id_user`,`id_barang`,`id_petugas`,`jumlah`,`tgl_pengajuan`,`tgl_pinjam`,`tgl_kembali_rencana`,`status`,`catatan`) VALUES
('1','4','3','2','2','2026-12-08 18:29:36','2026-12-08','2026-12-10','dikembalikan',NULL),
('2','3','8','2','5','2026-12-08 18:31:33','2026-12-08','2026-12-10','ditolak','Stok tidak mencukupi'),
('3','3','1','1','1','2026-12-08 18:32:18','2026-12-08','2026-12-11','dikembalikan',NULL),
('4','3','2',NULL,'1','2026-12-08 18:32:32','2026-12-08','2026-12-11','menunggu',NULL),
('5','3','4',NULL,'1','2026-12-08 18:32:39','2026-12-08','2026-12-11','menunggu',NULL),
('6','4','6','2','1','2026-12-08 18:35:40','2026-11-28','2026-12-03','dikembalikan',NULL),
('7','3','5','1','3','2026-12-09 10:38:29','2026-12-09','2026-12-11','disetujui',NULL);

-- Tabel pengaturan
DROP TABLE IF EXISTS `pengaturan`;
CREATE TABLE `pengaturan` (
  `id` int(11) NOT NULL DEFAULT 1,
  `nama_instansi` varchar(150) NOT NULL DEFAULT 'NAMA SEKOLAH / INSTANSI',
  `alamat` varchar(255) NOT NULL DEFAULT 'Alamat lengkap sekolah / instansi',
  `kontak` varchar(120) NOT NULL DEFAULT '',
  `logo` varchar(255) DEFAULT NULL,
  `kota_ttd` varchar(80) NOT NULL DEFAULT 'Ponorogo',
  `jabatan_ttd` varchar(120) NOT NULL DEFAULT 'Kepala Laboratorium / Penanggung Jawab',
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT INTO `pengaturan` (`id`,`nama_instansi`,`alamat`,`kontak`,`logo`,`kota_ttd`,`jabatan_ttd`,`updated_at`) VALUES
('1','SMK APA AJA NEGERI 2','Jl. Jenderal Sudirman No. 10, Krajan, Pakunden, Kec. Ponorogo, Kabupaten Ponorogo, Jawa Timur 63416.','0912123891','uploads/logo/logo_20261209051718_bab76b21.png','Ponorogo','Kepala Laboratorium / Penanggung Jawab','2026-12-09 11:17:57');

-- Tabel pengembalian
DROP TABLE IF EXISTS `pengembalian`;
CREATE TABLE `pengembalian` (
  `id_pengembalian` int(11) NOT NULL AUTO_INCREMENT,
  `id_peminjaman` int(11) NOT NULL,
  `id_petugas` int(11) NOT NULL,
  `tgl_kembali` date NOT NULL,
  `kondisi_kembali` enum('baik','rusak ringan','rusak berat') NOT NULL DEFAULT 'baik',
  `hari_terlambat` int(11) NOT NULL DEFAULT 0,
  `denda` decimal(10,2) NOT NULL DEFAULT 0.00,
  `catatan` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`id_pengembalian`),
  UNIQUE KEY `id_peminjaman` (`id_peminjaman`),
  KEY `fk_pengembalian_petugas` (`id_petugas`),
  CONSTRAINT `fk_pengembalian_peminjaman` FOREIGN KEY (`id_peminjaman`) REFERENCES `peminjaman` (`id_peminjaman`) ON UPDATE CASCADE,
  CONSTRAINT `fk_pengembalian_petugas` FOREIGN KEY (`id_petugas`) REFERENCES `users` (`id_user`) ON UPDATE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT INTO `pengembalian` (`id_pengembalian`,`id_peminjaman`,`id_petugas`,`tgl_kembali`,`kondisi_kembali`,`hari_terlambat`,`denda`,`catatan`) VALUES
('1','1','2','2026-12-14','baik','4','16000.00',NULL),
('2','6','1','2026-12-09','baik','6','12000.00',NULL),
('3','3','1','2026-12-09','baik','0','0.00',NULL);

-- Tabel users
DROP TABLE IF EXISTS `users`;
CREATE TABLE `users` (
  `id_user` int(11) NOT NULL AUTO_INCREMENT,
  `nama_lengkap` varchar(100) NOT NULL,
  `username` varchar(50) NOT NULL,
  `password` varchar(255) NOT NULL,
  `role` enum('admin','petugas','peminjam') NOT NULL DEFAULT 'peminjam',
  `no_telp` varchar(15) DEFAULT NULL,
  `status` enum('aktif','nonaktif') NOT NULL DEFAULT 'aktif',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id_user`),
  UNIQUE KEY `username` (`username`)
) ENGINE=InnoDB AUTO_INCREMENT=5 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT INTO `users` (`id_user`,`nama_lengkap`,`username`,`password`,`role`,`no_telp`,`status`,`created_at`) VALUES
('1','Administrator','admin','$2y$12$ax5bdGM2kwMXAvKgauhaBurqOzKAeX68xC7jTwXEON.WKgBqZ0LTu','admin','081200000001','aktif','2026-12-08 18:22:22'),
('2','Budi Petugas','petugas1','$2y$12$WAp1/SPqFEbSKPISP.o9auMoOtFQbKHMizY8B1hq9CC4BI/Aryq9.','petugas','081200000002','aktif','2026-12-08 18:22:22'),
('3','Siti Aminah','siswa1','$2y$12$nfdSk1KH20KTir6/GgwysuFdr658H0Nh1Yj9X.pu/RuN5ehIH74GG','peminjam','081200000003','aktif','2026-12-08 18:22:22'),
('4','Andi Pratama','siswa2','ca82d8a67832679fdc39c9156f087e31236b833ee7371eb3d6e081aeb90016c9','peminjam','081200000004','aktif','2026-12-08 18:22:22');

-- PROCEDURE sp_ajukan_peminjaman
DROP PROCEDURE IF EXISTS `sp_ajukan_peminjaman`;
DELIMITER $$
CREATE PROCEDURE `sp_ajukan_peminjaman`(IN `p_id_user` INT, IN `p_id_barang` INT, IN `p_jumlah` INT, IN `p_tgl_pinjam` DATE, IN `p_tgl_kembali` DATE)
BEGIN
  IF fn_pinjam_aktif(p_id_user) >= 3 THEN
    SIGNAL SQLSTATE '45000'
      SET MESSAGE_TEXT = 'GAGAL: Maksimal 3 peminjaman aktif';
  END IF;

  IF p_jumlah <= 0 THEN
    SIGNAL SQLSTATE '45000'
      SET MESSAGE_TEXT = 'GAGAL: Jumlah peminjaman harus lebih dari 0';
  END IF;

  INSERT INTO peminjaman
    (id_user,id_barang,jumlah,tgl_pinjam,tgl_kembali_rencana)
  VALUES
    (p_id_user,p_id_barang,p_jumlah,p_tgl_pinjam,p_tgl_kembali);

  SELECT LAST_INSERT_ID() AS id_peminjaman_baru;
END
$$
DELIMITER ;

-- PROCEDURE sp_proses_pengembalian
DROP PROCEDURE IF EXISTS `sp_proses_pengembalian`;
DELIMITER $$
CREATE PROCEDURE `sp_proses_pengembalian`(IN `p_id_peminjaman` INT, IN `p_id_petugas` INT, IN `p_tgl_kembali` DATE, IN `p_kondisi` VARCHAR(20))
BEGIN
  DECLARE v_status VARCHAR(20);
  DECLARE v_rencana DATE;
  DECLARE v_jumlah INT;
  DECLARE v_hari INT DEFAULT 0;
  DECLARE v_denda DECIMAL(10,2) DEFAULT 0;

  DECLARE EXIT HANDLER FOR SQLEXCEPTION
  BEGIN
    ROLLBACK;
    RESIGNAL;
  END;

  START TRANSACTION;
  SELECT p.status,p.tgl_kembali_rencana,p.jumlah
    INTO v_status,v_rencana,v_jumlah
  FROM peminjaman p
  WHERE p.id_peminjaman = p_id_peminjaman
  FOR UPDATE;

  IF v_status IS NULL OR v_status <> 'disetujui' THEN
    SIGNAL SQLSTATE '45000'
      SET MESSAGE_TEXT = 'GAGAL: Peminjaman tidak berstatus disetujui';
  END IF;

  SET v_hari = GREATEST(DATEDIFF(p_tgl_kembali,v_rencana),0);
  SET v_denda = fn_hitung_denda(v_rencana,p_tgl_kembali,v_jumlah);

  INSERT INTO pengembalian
    (id_peminjaman,id_petugas,tgl_kembali,kondisi_kembali,hari_terlambat,denda)
  VALUES
    (p_id_peminjaman,p_id_petugas,p_tgl_kembali,p_kondisi,v_hari,v_denda);

  COMMIT;
  SELECT v_hari AS hari_terlambat, v_denda AS denda;
END
$$
DELIMITER ;

-- PROCEDURE sp_setujui_peminjaman
DROP PROCEDURE IF EXISTS `sp_setujui_peminjaman`;
DELIMITER $$
CREATE PROCEDURE `sp_setujui_peminjaman`(IN `p_id_peminjaman` INT, IN `p_id_petugas` INT)
BEGIN
  DECLARE v_status VARCHAR(20);
  DECLARE v_id_barang INT;
  DECLARE v_jumlah INT;
  DECLARE v_stok INT;
  DECLARE EXIT HANDLER FOR SQLEXCEPTION
  BEGIN
    ROLLBACK;
    RESIGNAL;
  END;

  START TRANSACTION;
  SELECT status,id_barang,jumlah
    INTO v_status,v_id_barang,v_jumlah
  FROM peminjaman
  WHERE id_peminjaman = p_id_peminjaman
  FOR UPDATE;

  IF v_status IS NULL OR v_status <> 'menunggu' THEN
    ROLLBACK;
    SELECT 'GAGAL: Peminjaman tidak ditemukan atau status bukan menunggu' AS pesan;
  ELSE
    SELECT stok INTO v_stok
    FROM barang WHERE id_barang = v_id_barang
    FOR UPDATE;

    IF v_stok < v_jumlah THEN
      ROLLBACK;
      SELECT 'GAGAL: Stok tidak mencukupi' AS pesan;
    ELSE
      UPDATE barang SET stok = stok - v_jumlah
      WHERE id_barang = v_id_barang;
      UPDATE peminjaman
      SET status = 'disetujui', id_petugas = p_id_petugas
      WHERE id_peminjaman = p_id_peminjaman;
      COMMIT;
      SELECT 'BERHASIL: Peminjaman disetujui' AS pesan;
    END IF;
  END IF;
END
$$
DELIMITER ;

-- PROCEDURE sp_tolak_peminjaman
DROP PROCEDURE IF EXISTS `sp_tolak_peminjaman`;
DELIMITER $$
CREATE PROCEDURE `sp_tolak_peminjaman`(IN `p_id_peminjaman` INT, IN `p_id_petugas` INT, IN `p_catatan` VARCHAR(255))
BEGIN
  UPDATE peminjaman
  SET status = 'ditolak', id_petugas = p_id_petugas, catatan = p_catatan
  WHERE id_peminjaman = p_id_peminjaman AND status = 'menunggu';

  IF ROW_COUNT() = 0 THEN
    SELECT 'GAGAL: Data tidak ditemukan atau status bukan menunggu' AS pesan;
  ELSE
    SELECT 'BERHASIL: Peminjaman ditolak' AS pesan;
  END IF;
END
$$
DELIMITER ;

-- FUNCTION fn_hitung_denda
DROP FUNCTION IF EXISTS `fn_hitung_denda`;
DELIMITER $$
CREATE FUNCTION `fn_hitung_denda`(`p_rencana` DATE, `p_kembali` DATE, `p_jumlah` INT) RETURNS decimal(10,2)
    DETERMINISTIC
BEGIN
  DECLARE v_hari INT DEFAULT 0;
  SET v_hari = DATEDIFF(p_kembali, p_rencana);
  IF v_hari > 0 THEN
    RETURN v_hari * p_jumlah * 2000;
  END IF;
  RETURN 0;
END
$$
DELIMITER ;

-- FUNCTION fn_pinjam_aktif
DROP FUNCTION IF EXISTS `fn_pinjam_aktif`;
DELIMITER $$
CREATE FUNCTION `fn_pinjam_aktif`(`p_id_user` INT) RETURNS int(11)
    READS SQL DATA
BEGIN
  DECLARE v_total INT DEFAULT 0;
  SELECT COUNT(*) INTO v_total
  FROM peminjaman
  WHERE id_user = p_id_user
    AND status IN ('menunggu','disetujui');
  RETURN v_total;
END
$$
DELIMITER ;

-- View v_inventaris_barang
DROP VIEW IF EXISTS `v_inventaris_barang`;
CREATE ALGORITHM=UNDEFINED SQL SECURITY DEFINER VIEW `v_inventaris_barang` AS select `b`.`id_barang` AS `id_barang`,`b`.`kode_barang` AS `kode_barang`,`b`.`barcode` AS `barcode`,`b`.`nama_barang` AS `nama_barang`,`k`.`nama_kategori` AS `nama_kategori`,`b`.`kondisi` AS `kondisi`,`b`.`stok` AS `stok_tersedia`,coalesce(sum(case when `p`.`status` = 'disetujui' then `p`.`jumlah` else 0 end),0) AS `sedang_dipinjam`,`b`.`stok` + coalesce(sum(case when `p`.`status` = 'disetujui' then `p`.`jumlah` else 0 end),0) AS `total_aset` from ((`barang` `b` join `kategori` `k` on(`b`.`id_kategori` = `k`.`id_kategori`)) left join `peminjaman` `p` on(`b`.`id_barang` = `p`.`id_barang`)) group by `b`.`id_barang`,`b`.`kode_barang`,`b`.`barcode`,`b`.`nama_barang`,`k`.`nama_kategori`,`b`.`kondisi`,`b`.`stok`;

-- View v_laporan_peminjaman
DROP VIEW IF EXISTS `v_laporan_peminjaman`;
CREATE ALGORITHM=UNDEFINED SQL SECURITY DEFINER VIEW `v_laporan_peminjaman` AS select `p`.`id_peminjaman` AS `id_peminjaman`,`u`.`nama_lengkap` AS `peminjam`,`b`.`nama_barang` AS `nama_barang`,`k`.`nama_kategori` AS `nama_kategori`,`p`.`jumlah` AS `jumlah`,`p`.`tgl_pinjam` AS `tgl_pinjam`,`p`.`tgl_kembali_rencana` AS `tgl_kembali_rencana`,`pg`.`tgl_kembali` AS `tgl_kembali`,coalesce(`pg`.`denda`,0) AS `denda`,`p`.`status` AS `status` from ((((`peminjaman` `p` join `users` `u` on(`p`.`id_user` = `u`.`id_user`)) join `barang` `b` on(`p`.`id_barang` = `b`.`id_barang`)) join `kategori` `k` on(`b`.`id_kategori` = `k`.`id_kategori`)) left join `pengembalian` `pg` on(`p`.`id_peminjaman` = `pg`.`id_peminjaman`));

-- Trigger trg_barang_bi_barcode
DROP TRIGGER IF EXISTS `trg_barang_bi_barcode`;
DELIMITER $$
CREATE TRIGGER `trg_barang_bi_barcode` BEFORE INSERT ON `barang` FOR EACH ROW BEGIN
  IF NEW.barcode IS NULL OR NEW.barcode='' THEN
    SET NEW.barcode=NEW.kode_barang;
  END IF;
END
$$
DELIMITER ;

-- Trigger trg_alat_bu_cek_stok
DROP TRIGGER IF EXISTS `trg_alat_bu_cek_stok`;
DELIMITER $$
CREATE TRIGGER `trg_alat_bu_cek_stok` BEFORE UPDATE ON `barang` FOR EACH ROW BEGIN
  IF NEW.stok < 0 THEN
    SIGNAL SQLSTATE '45000'
      SET MESSAGE_TEXT = 'Stok alat tidak boleh negatif';
  END IF;
END
$$
DELIMITER ;

-- Trigger trg_peminjaman_ai_log
DROP TRIGGER IF EXISTS `trg_peminjaman_ai_log`;
DELIMITER $$
CREATE TRIGGER `trg_peminjaman_ai_log` AFTER INSERT ON `peminjaman` FOR EACH ROW BEGIN
  INSERT INTO log_aktivitas(id_user,aktivitas,keterangan)
  VALUES (NEW.id_user,'PENGAJUAN PEMINJAMAN',
    CONCAT('ID peminjaman: ',NEW.id_peminjaman,', jumlah: ',NEW.jumlah));
END
$$
DELIMITER ;

-- Trigger trg_peminjaman_au_log
DROP TRIGGER IF EXISTS `trg_peminjaman_au_log`;
DELIMITER $$
CREATE TRIGGER `trg_peminjaman_au_log` AFTER UPDATE ON `peminjaman` FOR EACH ROW BEGIN
  IF OLD.status <> NEW.status THEN
    INSERT INTO log_aktivitas(id_user,aktivitas,keterangan)
    VALUES (
      COALESCE(NEW.id_petugas,NEW.id_user),
      CONCAT('STATUS ',UPPER(NEW.status)),
      CONCAT('Perubahan status peminjaman ID ',NEW.id_peminjaman,
             ' dari ',OLD.status,' menjadi ',NEW.status)
    );
  END IF;
END
$$
DELIMITER ;

-- Trigger trg_pengembalian_ai
DROP TRIGGER IF EXISTS `trg_pengembalian_ai`;
DELIMITER $$
CREATE TRIGGER `trg_pengembalian_ai` AFTER INSERT ON `pengembalian` FOR EACH ROW BEGIN
  DECLARE v_barang INT;
  DECLARE v_jumlah INT;
  SELECT id_barang,jumlah INTO v_barang,v_jumlah
  FROM peminjaman
  WHERE id_peminjaman = NEW.id_peminjaman;

  UPDATE barang
  SET stok = stok + v_jumlah
  WHERE id_barang = v_barang;

  UPDATE peminjaman
  SET status = 'dikembalikan'
  WHERE id_peminjaman = NEW.id_peminjaman;
END
$$
DELIMITER ;

SET FOREIGN_KEY_CHECKS=1;
-- Selesai
