-- phpMyAdmin SQL Dump
-- version 5.2.3
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Dec 07, 2026 at 07:55 AM
-- Server version: 10.11.16-MariaDB
-- PHP Version: 8.4.27

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `db_peminjaman_barang_lab`
--

DELIMITER $$
--
-- Procedures
--
CREATE DEFINER=`root`@`localhost` PROCEDURE `sp_ajukan_peminjaman` (IN `p_peminjam_id` BIGINT, IN `p_unit_aset_id` BIGINT, IN `p_tanggal_pinjam` DATE, IN `p_tanggal_rencana_kembali` DATE, IN `p_catatan` TEXT)   BEGIN
    DECLARE v_user_status VARCHAR(20);
    DECLARE v_role VARCHAR(20);
    DECLARE v_status_aset VARCHAR(20);
    DECLARE v_jumlah INT DEFAULT 0;
    DECLARE v_aktif INT DEFAULT 0;
    DECLARE v_kode VARCHAR(40);
    DECLARE v_id_peminjaman BIGINT;

    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;

    START TRANSACTION;

    IF p_tanggal_pinjam IS NULL
       OR p_tanggal_rencana_kembali IS NULL
       OR p_tanggal_rencana_kembali < p_tanggal_pinjam THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Tanggal peminjaman tidak valid';
    END IF;

    SELECT COUNT(*) INTO v_jumlah
    FROM users
    WHERE id = p_peminjam_id;

    IF v_jumlah = 0 THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Pengguna tidak ditemukan';
    END IF;

    SELECT status, role
    INTO v_user_status, v_role
    FROM users
    WHERE id = p_peminjam_id
    FOR UPDATE;

    IF v_user_status <> 'aktif' OR v_role <> 'peminjam' THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Akun bukan peminjam aktif';
    END IF;

    SELECT COUNT(*) INTO v_aktif
    FROM peminjaman
    WHERE peminjam_id = p_peminjam_id
      AND status IN ('menunggu', 'disetujui');

    IF v_aktif >= 3 THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Maksimal 3 peminjaman aktif';
    END IF;

    SELECT COUNT(*) INTO v_jumlah
    FROM unit_aset
    WHERE id = p_unit_aset_id;

    IF v_jumlah = 0 THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Unit aset tidak ditemukan';
    END IF;

    SELECT status
    INTO v_status_aset
    FROM unit_aset
    WHERE id = p_unit_aset_id
    FOR UPDATE;

    IF v_status_aset <> 'tersedia' THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Unit aset tidak tersedia';
    END IF;

    SET v_kode = CONCAT(
        'PJM-',
        DATE_FORMAT(NOW(), '%Y%m%d'),
        '-',
        UUID_SHORT()
    );

    INSERT INTO peminjaman (
        kode_peminjaman,
        peminjam_id,
        tanggal_pengajuan,
        tanggal_pinjam,
        tanggal_rencana_kembali,
        status,
        catatan,
        created_at
    ) VALUES (
        v_kode,
        p_peminjam_id,
        NOW(),
        p_tanggal_pinjam,
        p_tanggal_rencana_kembali,
        'menunggu',
        p_catatan,
        NOW()
    );

    SET v_id_peminjaman = LAST_INSERT_ID();

    INSERT INTO detail_peminjaman (
        peminjaman_id,
        unit_aset_id,
        status
    ) VALUES (
        v_id_peminjaman,
        p_unit_aset_id,
        'menunggu'
    );

    UPDATE unit_aset
    SET status = 'menunggu'
    WHERE id = p_unit_aset_id;

    INSERT INTO log_aktivitas (
        user_id,
        aktivitas,
        tabel_terkait,
        data_id,
        detail,
        created_at
    ) VALUES (
        p_peminjam_id,
        'Mengajukan peminjaman',
        'peminjaman',
        v_id_peminjaman,
        CONCAT('Kode: ', v_kode),
        NOW()
    );

    COMMIT;

    SELECT
        v_id_peminjaman AS id_peminjaman,
        v_kode AS kode_peminjaman,
        'menunggu' AS status;
END$$

CREATE DEFINER=`root`@`localhost` PROCEDURE `sp_proses_pengembalian` (IN `p_peminjaman_id` BIGINT, IN `p_detail_peminjaman_id` BIGINT, IN `p_petugas_id` BIGINT, IN `p_kondisi` VARCHAR(30), IN `p_tanggal_pengembalian` DATE, IN `p_catatan` TEXT)   BEGIN
    DECLARE v_role VARCHAR(20);
    DECLARE v_status_peminjaman VARCHAR(20);
    DECLARE v_status_detail VARCHAR(20);
    DECLARE v_tanggal_rencana DATE;
    DECLARE v_pengembalian_id BIGINT;
    DECLARE v_jumlah INT DEFAULT 0;
    DECLARE v_hari INT DEFAULT 0;
    DECLARE v_denda DECIMAL(15,2) DEFAULT 0;
    DECLARE v_sisa INT DEFAULT 0;

    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;

    START TRANSACTION;

    
    SELECT COUNT(*)
    INTO v_jumlah
    FROM users
    WHERE id = p_petugas_id
      AND role IN ('admin', 'petugas')
      AND status = 'aktif';

    IF v_jumlah = 0 THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Admin atau petugas tidak valid';
    END IF;

    
    IF p_kondisi NOT IN (
        'baik',
        'rusak_ringan',
        'rusak_berat',
        'hilang'
    ) THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Kondisi pengembalian tidak valid';
    END IF;

    IF p_tanggal_pengembalian IS NULL THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Tanggal pengembalian wajib diisi';
    END IF;

    
    SELECT COUNT(*)
    INTO v_jumlah
    FROM peminjaman
    WHERE id = p_peminjaman_id;

    IF v_jumlah = 0 THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Data peminjaman tidak ditemukan';
    END IF;

    SELECT status, tanggal_rencana_kembali
    INTO v_status_peminjaman, v_tanggal_rencana
    FROM peminjaman
    WHERE id = p_peminjaman_id
    FOR UPDATE;

    IF v_status_peminjaman <> 'disetujui' THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Peminjaman belum disetujui atau sudah selesai';
    END IF;

    
    SELECT COUNT(*)
    INTO v_jumlah
    FROM detail_peminjaman
    WHERE id = p_detail_peminjaman_id
      AND peminjaman_id = p_peminjaman_id;

    IF v_jumlah = 0 THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Detail barang tidak ditemukan';
    END IF;

    SELECT status
    INTO v_status_detail
    FROM detail_peminjaman
    WHERE id = p_detail_peminjaman_id
      AND peminjaman_id = p_peminjaman_id
    FOR UPDATE;

    IF v_status_detail <> 'dipinjam' THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Barang bukan berstatus dipinjam';
    END IF;

    
    SET v_hari = GREATEST(
        DATEDIFF(p_tanggal_pengembalian, v_tanggal_rencana),
        0
    );

    SET v_denda = fn_hitung_denda(v_hari);

    
    SELECT COUNT(*)
    INTO v_jumlah
    FROM pengembalian
    WHERE peminjaman_id = p_peminjaman_id;

    IF v_jumlah = 0 THEN

        INSERT INTO pengembalian (
            peminjaman_id,
            petugas_id,
            tanggal_pengembalian,
            catatan
        ) VALUES (
            p_peminjaman_id,
            p_petugas_id,
            p_tanggal_pengembalian,
            p_catatan
        );

        SET v_pengembalian_id = LAST_INSERT_ID();

    ELSE

        SELECT id
        INTO v_pengembalian_id
        FROM pengembalian
        WHERE peminjaman_id = p_peminjaman_id
        FOR UPDATE;

        UPDATE pengembalian
        SET petugas_id = p_petugas_id,
            tanggal_pengembalian = p_tanggal_pengembalian,
            catatan = p_catatan
        WHERE id = v_pengembalian_id;

    END IF;

    
    INSERT INTO detail_pengembalian (
        pengembalian_id,
        detail_peminjaman_id,
        kondisi,
        hari_terlambat,
        denda,
        catatan
    ) VALUES (
        v_pengembalian_id,
        p_detail_peminjaman_id,
        p_kondisi,
        v_hari,
        v_denda,
        p_catatan
    );

    
    UPDATE detail_peminjaman
    SET status = 'dikembalikan'
    WHERE id = p_detail_peminjaman_id;

    
    IF p_kondisi = 'hilang' THEN

        UPDATE unit_aset ua
        JOIN detail_peminjaman dp
          ON dp.unit_aset_id = ua.id
        SET ua.status = 'hilang'
        WHERE dp.id = p_detail_peminjaman_id;

    ELSEIF p_kondisi IN ('rusak_ringan', 'rusak_berat') THEN

        UPDATE unit_aset ua
        JOIN detail_peminjaman dp
          ON dp.unit_aset_id = ua.id
        SET ua.kondisi = p_kondisi,
            ua.status = 'perbaikan'
        WHERE dp.id = p_detail_peminjaman_id;

    ELSE

        UPDATE unit_aset ua
        JOIN detail_peminjaman dp
          ON dp.unit_aset_id = ua.id
        SET ua.kondisi = 'baik',
            ua.status = 'tersedia'
        WHERE dp.id = p_detail_peminjaman_id;

    END IF;

    
    SELECT COUNT(*)
    INTO v_sisa
    FROM detail_peminjaman
    WHERE peminjaman_id = p_peminjaman_id
      AND status = 'dipinjam';

    
    IF v_sisa = 0 THEN

        UPDATE peminjaman
        SET status = 'selesai'
        WHERE id = p_peminjaman_id;

    END IF;

    
    INSERT INTO log_aktivitas (
        user_id,
        aktivitas,
        tabel_terkait,
        data_id,
        detail,
        created_at
    ) VALUES (
        p_petugas_id,
        'Memproses pengembalian',
        'pengembalian',
        v_pengembalian_id,
        CONCAT(
            'Peminjaman ID: ', p_peminjaman_id,
            ', detail ID: ', p_detail_peminjaman_id,
            ', kondisi: ', p_kondisi,
            ', terlambat: ', v_hari, ' hari',
            ', denda: Rp', v_denda
        ),
        NOW()
    );

    COMMIT;

    SELECT
        v_pengembalian_id AS id_pengembalian,
        v_hari AS hari_terlambat,
        v_denda AS total_denda,
        v_sisa AS barang_belum_dikembalikan,
        'Pengembalian berhasil diproses' AS pesan;

END$$

CREATE DEFINER=`root`@`localhost` PROCEDURE `sp_setujui_peminjaman` (IN `p_peminjaman_id` BIGINT, IN `p_petugas_id` BIGINT)   BEGIN
    DECLARE v_role VARCHAR(20);
    DECLARE v_status VARCHAR(20);
    DECLARE v_jumlah INT DEFAULT 0;

    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;

    START TRANSACTION;

    SELECT COUNT(*) INTO v_jumlah
    FROM users
    WHERE id = p_petugas_id
      AND status = 'aktif'
      AND role IN ('admin', 'petugas');

    IF v_jumlah = 0 THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Admin atau petugas tidak valid';
    END IF;

    SELECT status INTO v_status
    FROM peminjaman
    WHERE id = p_peminjaman_id
    FOR UPDATE;

    IF v_status IS NULL OR v_status <> 'menunggu' THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Peminjaman tidak ditemukan atau bukan menunggu';
    END IF;

    SELECT COUNT(*) INTO v_jumlah
    FROM detail_peminjaman dp
    JOIN unit_aset ua ON ua.id = dp.unit_aset_id
    WHERE dp.peminjaman_id = p_peminjaman_id
      AND (dp.status <> 'menunggu' OR ua.status <> 'menunggu');

    IF v_jumlah > 0 THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Status unit aset tidak sesuai';
    END IF;

    UPDATE peminjaman
    SET status = 'disetujui',
        disetujui_oleh = p_petugas_id
    WHERE id = p_peminjaman_id;

    UPDATE detail_peminjaman
    SET status = 'dipinjam'
    WHERE peminjaman_id = p_peminjaman_id;

    UPDATE unit_aset ua
    JOIN detail_peminjaman dp
      ON dp.unit_aset_id = ua.id
    SET ua.status = 'dipinjam'
    WHERE dp.peminjaman_id = p_peminjaman_id;

    INSERT INTO log_aktivitas (
        user_id,
        aktivitas,
        tabel_terkait,
        data_id,
        detail,
        created_at
    ) VALUES (
        p_petugas_id,
        'Menyetujui peminjaman',
        'peminjaman',
        p_peminjaman_id,
        'Peminjaman disetujui',
        NOW()
    );

    COMMIT;

    SELECT 'Peminjaman berhasil disetujui' AS pesan;
END$$

CREATE DEFINER=`root`@`localhost` PROCEDURE `sp_tolak_peminjaman` (IN `p_peminjaman_id` BIGINT, IN `p_petugas_id` BIGINT, IN `p_alasan` TEXT)   BEGIN
    DECLARE v_status VARCHAR(20);
    DECLARE v_jumlah INT DEFAULT 0;

    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;

    START TRANSACTION;

    SELECT COUNT(*) INTO v_jumlah
    FROM users
    WHERE id = p_petugas_id
      AND status = 'aktif'
      AND role IN ('admin', 'petugas');

    IF v_jumlah = 0 THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Admin atau petugas tidak valid';
    END IF;

    SELECT status INTO v_status
    FROM peminjaman
    WHERE id = p_peminjaman_id
    FOR UPDATE;

    IF v_status IS NULL OR v_status <> 'menunggu' THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Peminjaman tidak ditemukan atau bukan menunggu';
    END IF;

    SELECT COUNT(*) INTO v_jumlah
    FROM detail_peminjaman dp
    JOIN unit_aset ua ON ua.id = dp.unit_aset_id
    WHERE dp.peminjaman_id = p_peminjaman_id
      AND (dp.status <> 'menunggu' OR ua.status <> 'menunggu');

    IF v_jumlah > 0 THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Status unit aset tidak sesuai';
    END IF;

    UPDATE peminjaman
    SET status = 'ditolak',
        catatan = CONCAT(
            COALESCE(catatan, ''),
            '\nAlasan penolakan: ',
            COALESCE(p_alasan, '-')
        )
    WHERE id = p_peminjaman_id;

    UPDATE detail_peminjaman
    SET status = 'ditolak'
    WHERE peminjaman_id = p_peminjaman_id;

    UPDATE unit_aset ua
    JOIN detail_peminjaman dp
      ON dp.unit_aset_id = ua.id
    SET ua.status = 'tersedia'
    WHERE dp.peminjaman_id = p_peminjaman_id;

    INSERT INTO log_aktivitas (
        user_id,
        aktivitas,
        tabel_terkait,
        data_id,
        detail,
        created_at
    ) VALUES (
        p_petugas_id,
        'Menolak peminjaman',
        'peminjaman',
        p_peminjaman_id,
        p_alasan,
        NOW()
    );

    COMMIT;

    SELECT 'Peminjaman berhasil ditolak' AS pesan;
END$$

--
-- Functions
--
CREATE DEFINER=`root`@`localhost` FUNCTION `fn_hitung_denda` (`p_hari` INT) RETURNS DECIMAL(15,2) DETERMINISTIC BEGIN
    DECLARE hasil DECIMAL(15,2);

    SET hasil = GREATEST(COALESCE(p_hari, 0), 0) * 2000;

    RETURN hasil;
END$$

CREATE DEFINER=`root`@`localhost` FUNCTION `fn_pinjam_aktif` (`p_user_id` BIGINT) RETURNS INT(11) READS SQL DATA BEGIN
    DECLARE jumlah INT DEFAULT 0;

    SELECT COUNT(*)
    INTO jumlah
    FROM peminjaman
    WHERE peminjam_id = p_user_id
      AND status = 'disetujui';

    RETURN jumlah;
END$$

DELIMITER ;

-- --------------------------------------------------------

--
-- Table structure for table `asset_counters`
--

CREATE TABLE `asset_counters` (
  `kategori_id` bigint(20) UNSIGNED NOT NULL,
  `nomor_terakhir` bigint(20) UNSIGNED NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `asset_counters`
--

INSERT INTO `asset_counters` (`kategori_id`, `nomor_terakhir`) VALUES
(1, 4);

-- --------------------------------------------------------

--
-- Table structure for table `barang`
--

CREATE TABLE `barang` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `kode_barang` varchar(30) NOT NULL,
  `barcode` varchar(30) DEFAULT NULL,
  `kategori_id` bigint(20) UNSIGNED NOT NULL,
  `nama_barang` varchar(150) NOT NULL,
  `merek` varchar(100) DEFAULT NULL,
  `model` varchar(100) DEFAULT NULL,
  `barcode_pabrik` varchar(100) DEFAULT NULL,
  `satuan` varchar(30) DEFAULT 'unit',
  `deskripsi` text DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `barang`
--

INSERT INTO `barang` (`id`, `kode_barang`, `barcode`, `kategori_id`, `nama_barang`, `merek`, `model`, `barcode_pabrik`, `satuan`, `deskripsi`, `created_at`) VALUES
(1, 'EKL-011', 'EKL-011', 1, 'Laptop ASUS — KOM-001', 'asus', 'Vivoobok', '724133472915', 'unit', NULL, '2026-12-07 05:37:53');

--
-- Triggers `barang`
--
DELIMITER $$
CREATE TRIGGER `trg_barang_bi_barcode` BEFORE INSERT ON `barang` FOR EACH ROW BEGIN
    IF NEW.barcode IS NULL OR TRIM(NEW.barcode) = '' THEN
        SET NEW.barcode = NEW.kode_barang;
    END IF;
END
$$
DELIMITER ;

-- --------------------------------------------------------

--
-- Table structure for table `detail_peminjaman`
--

CREATE TABLE `detail_peminjaman` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `peminjaman_id` bigint(20) UNSIGNED NOT NULL,
  `unit_aset_id` bigint(20) UNSIGNED NOT NULL,
  `status` enum('menunggu','disetujui','ditolak','dipinjam','dikembalikan') DEFAULT 'menunggu'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Triggers `detail_peminjaman`
--
DELIMITER $$
CREATE TRIGGER `trg_cek_unit_sebelum_pinjam` BEFORE INSERT ON `detail_peminjaman` FOR EACH ROW BEGIN
    DECLARE v_tersedia INT DEFAULT 0;
    DECLARE v_sedang_dipakai INT DEFAULT 0;

    SELECT COUNT(*)
    INTO v_tersedia
    FROM unit_aset
    WHERE id = NEW.unit_aset_id
      AND status = 'tersedia';

    IF v_tersedia = 0 THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Unit aset tidak tersedia untuk dipinjam';
    END IF;

    SELECT COUNT(*)
    INTO v_sedang_dipakai
    FROM detail_peminjaman
    WHERE unit_aset_id = NEW.unit_aset_id
      AND status IN ('menunggu', 'dipinjam');

    IF v_sedang_dipakai > 0 THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Unit aset sudah memiliki peminjaman aktif';
    END IF;
END
$$
DELIMITER ;

-- --------------------------------------------------------

--
-- Table structure for table `detail_pengembalian`
--

CREATE TABLE `detail_pengembalian` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `pengembalian_id` bigint(20) UNSIGNED NOT NULL,
  `detail_peminjaman_id` bigint(20) UNSIGNED NOT NULL,
  `kondisi` enum('baik','rusak_ringan','rusak_berat','hilang') NOT NULL,
  `hari_terlambat` int(10) UNSIGNED DEFAULT 0,
  `denda` decimal(15,2) DEFAULT 0.00,
  `catatan` text DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `kategori`
--

CREATE TABLE `kategori` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `nama_kategori` varchar(100) NOT NULL,
  `prefix` varchar(10) NOT NULL,
  `deskripsi` text DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `kategori`
--

INSERT INTO `kategori` (`id`, `nama_kategori`, `prefix`, `deskripsi`, `created_at`) VALUES
(1, 'Elekronik', 'KOMPUTER', NULL, '2026-12-07 05:36:29');

-- --------------------------------------------------------

--
-- Table structure for table `log_aktivitas`
--

CREATE TABLE `log_aktivitas` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `user_id` bigint(20) UNSIGNED DEFAULT NULL,
  `aktivitas` varchar(150) NOT NULL,
  `tabel_terkait` varchar(100) DEFAULT NULL,
  `data_id` bigint(20) UNSIGNED DEFAULT NULL,
  `detail` text DEFAULT NULL,
  `ip_address` varchar(45) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `lokasi`
--

CREATE TABLE `lokasi` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `nama_lokasi` varchar(100) NOT NULL,
  `kode_lokasi` varchar(30) NOT NULL,
  `keterangan` text DEFAULT NULL,
  `status` enum('aktif','nonaktif') DEFAULT 'aktif'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `lokasi`
--

INSERT INTO `lokasi` (`id`, `nama_lokasi`, `kode_lokasi`, `keterangan`, `status`) VALUES
(1, 'Lab Komputer', 'LAB-KOM', 'Laboratorium Komputer', 'aktif');

-- --------------------------------------------------------

--
-- Table structure for table `opname`
--

CREATE TABLE `opname` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `kode_opname` varchar(40) NOT NULL,
  `petugas_id` bigint(20) UNSIGNED DEFAULT NULL,
  `lokasi_id` bigint(20) UNSIGNED DEFAULT NULL,
  `tanggal_opname` datetime DEFAULT current_timestamp(),
  `status` enum('berjalan','selesai') DEFAULT 'berjalan',
  `catatan` text DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `opname_detail`
--

CREATE TABLE `opname_detail` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `opname_id` bigint(20) UNSIGNED NOT NULL,
  `unit_aset_id` bigint(20) UNSIGNED NOT NULL,
  `status_temuan` enum('sesuai','tidak_ditemukan','lokasi_berbeda','kondisi_berbeda') NOT NULL,
  `lokasi_aktual` bigint(20) UNSIGNED DEFAULT NULL,
  `kondisi_aktual` varchar(30) DEFAULT NULL,
  `catatan` text DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `peminjaman`
--

CREATE TABLE `peminjaman` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `kode_peminjaman` varchar(40) NOT NULL,
  `peminjam_id` bigint(20) UNSIGNED NOT NULL,
  `disetujui_oleh` bigint(20) UNSIGNED DEFAULT NULL,
  `tanggal_pengajuan` datetime DEFAULT current_timestamp(),
  `tanggal_pinjam` date NOT NULL,
  `tanggal_rencana_kembali` date NOT NULL,
  `status` enum('menunggu','disetujui','ditolak','dibatalkan','selesai') DEFAULT 'menunggu',
  `catatan` text DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `pengembalian`
--

CREATE TABLE `pengembalian` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `peminjaman_id` bigint(20) UNSIGNED NOT NULL,
  `petugas_id` bigint(20) UNSIGNED DEFAULT NULL,
  `tanggal_pengembalian` datetime DEFAULT current_timestamp(),
  `catatan` text DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `riwayat_aset`
--

CREATE TABLE `riwayat_aset` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `unit_aset_id` bigint(20) UNSIGNED NOT NULL,
  `user_id` bigint(20) UNSIGNED DEFAULT NULL,
  `jenis_aktivitas` varchar(50) NOT NULL,
  `lokasi_sebelumnya` bigint(20) UNSIGNED DEFAULT NULL,
  `lokasi_baru` bigint(20) UNSIGNED DEFAULT NULL,
  `kondisi_sebelumnya` varchar(30) DEFAULT NULL,
  `kondisi_baru` varchar(30) DEFAULT NULL,
  `keterangan` text DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `uji_stok`
--

CREATE TABLE `uji_stok` (
  `id` int(11) NOT NULL,
  `nama_barang` varchar(100) DEFAULT NULL,
  `stok` int(11) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `uji_stok`
--

INSERT INTO `uji_stok` (`id`, `nama_barang`, `stok`) VALUES
(1, 'Komputer Laboratorium', 3);

--
-- Triggers `uji_stok`
--
DELIMITER $$
CREATE TRIGGER `trg_uji_stok_negatif` BEFORE UPDATE ON `uji_stok` FOR EACH ROW BEGIN
    IF NEW.stok < 0 THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'ERROR: Stok barang tidak boleh negatif';
    END IF;
END
$$
DELIMITER ;

-- --------------------------------------------------------

--
-- Table structure for table `unit_aset`
--

CREATE TABLE `unit_aset` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `barang_id` bigint(20) UNSIGNED NOT NULL,
  `lokasi_id` bigint(20) UNSIGNED DEFAULT NULL,
  `kode_aset` varchar(30) NOT NULL,
  `nomor_seri` varchar(100) DEFAULT NULL,
  `tahun_perolehan` year(4) DEFAULT NULL,
  `tanggal_perolehan` date DEFAULT NULL,
  `harga_perolehan` decimal(15,2) DEFAULT 0.00,
  `kondisi` enum('baik','rusak_ringan','rusak_berat') DEFAULT 'baik',
  `status` enum('tersedia','menunggu','dipinjam','perbaikan','hilang','dihapus') DEFAULT 'tersedia',
  `qr_path` varchar(255) DEFAULT NULL,
  `keterangan` text DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `unit_aset`
--

INSERT INTO `unit_aset` (`id`, `barang_id`, `lokasi_id`, `kode_aset`, `nomor_seri`, `tahun_perolehan`, `tanggal_perolehan`, `harga_perolehan`, `kondisi`, `status`, `qr_path`, `keterangan`, `created_at`, `updated_at`) VALUES
(1, 1, 1, 'KOMPUTER-000001', NULL, '2026', '2026-12-07', 200000.00, 'baik', 'tersedia', 'assets/qrcodes/qr_1.png', NULL, '2026-12-07 05:49:07', '2026-12-07 05:58:42'),
(2, 1, 1, 'KOMPUTER-000002', NULL, '2026', '2026-12-07', 200000.00, 'baik', 'tersedia', 'assets/qrcodes/qr_2.png', NULL, '2026-12-07 05:49:07', '2026-12-07 05:58:42'),
(3, 1, 1, 'KOMPUTER-000003', NULL, NULL, NULL, 0.00, 'baik', 'tersedia', 'assets/qrcodes/qr_3.png', NULL, '2026-12-07 05:51:55', '2026-12-07 05:58:42'),
(4, 1, 1, 'KOMPUTER-000004', NULL, NULL, NULL, 0.00, 'baik', 'tersedia', 'assets/qrcodes/qr_4.png', NULL, '2026-12-07 05:51:55', '2026-12-07 05:58:42');

--
-- Triggers `unit_aset`
--
DELIMITER $$
CREATE TRIGGER `trg_log_perubahan_status_aset` AFTER UPDATE ON `unit_aset` FOR EACH ROW BEGIN
    IF OLD.status <> NEW.status THEN

        INSERT INTO log_aktivitas (
            user_id,
            aktivitas,
            tabel_terkait,
            data_id,
            detail,
            created_at
        ) VALUES (
            NULL,
            'Perubahan status aset',
            'unit_aset',
            NEW.id,
            CONCAT(
                'Kode aset: ', NEW.kode_aset,
                ', status lama: ', OLD.status,
                ', status baru: ', NEW.status
            ),
            NOW()
        );

    END IF;
END
$$
DELIMITER ;

-- --------------------------------------------------------

--
-- Table structure for table `users`
--

CREATE TABLE `users` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `nama` varchar(100) NOT NULL,
  `username` varchar(50) NOT NULL,
  `email` varchar(100) DEFAULT NULL,
  `password` varchar(255) NOT NULL,
  `role` enum('admin','petugas','peminjam') NOT NULL DEFAULT 'peminjam',
  `no_hp` varchar(20) DEFAULT NULL,
  `alamat` text DEFAULT NULL,
  `status` enum('aktif','nonaktif') NOT NULL DEFAULT 'aktif',
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `users`
--

INSERT INTO `users` (`id`, `nama`, `username`, `email`, `password`, `role`, `no_hp`, `alamat`, `status`, `created_at`, `updated_at`) VALUES
(1, 'faza', 'faza', NULL, '$2y$12$sNgDgPVVkKqdaMYkr7JQ2eqDJSCJFoHbTNqYOQNx4eh99./Re7hDS', 'admin', NULL, NULL, 'aktif', '2026-12-07 03:50:08', '2026-12-07 03:50:08');

-- --------------------------------------------------------

--
-- Stand-in structure for view `v_inventaris_barang`
-- (See below for the actual view)
--
CREATE TABLE `v_inventaris_barang` (
`id_barang` bigint(20) unsigned
,`kode_barang` varchar(30)
,`barcode` varchar(30)
,`nama_barang` varchar(150)
,`nama_kategori` varchar(100)
,`kondisi` mediumtext
,`stok_tersedia` bigint(21)
,`sedang_dipinjam` bigint(21)
,`total_aset` bigint(21)
);

-- --------------------------------------------------------

--
-- Stand-in structure for view `v_laporan_pengembalian`
-- (See below for the actual view)
--
CREATE TABLE `v_laporan_pengembalian` (
`pengembalian_id` bigint(20) unsigned
,`kode_peminjaman` varchar(40)
,`nama_peminjam` varchar(100)
,`kode_aset` varchar(30)
,`nama_barang` varchar(150)
,`tanggal_pengembalian` datetime
,`kondisi` enum('baik','rusak_ringan','rusak_berat','hilang')
,`hari_terlambat` int(10) unsigned
,`denda` decimal(15,2)
,`catatan` text
);

-- --------------------------------------------------------

--
-- Stand-in structure for view `v_peminjaman_lengkap`
-- (See below for the actual view)
--
CREATE TABLE `v_peminjaman_lengkap` (
`peminjaman_id` bigint(20) unsigned
,`kode_peminjaman` varchar(40)
,`nama_peminjam` varchar(100)
,`username` varchar(50)
,`nama_petugas` varchar(100)
,`tanggal_pengajuan` datetime
,`tanggal_pinjam` date
,`tanggal_rencana_kembali` date
,`status` enum('menunggu','disetujui','ditolak','dibatalkan','selesai')
,`jumlah_unit` bigint(21)
,`catatan` text
);

--
-- Indexes for dumped tables
--

--
-- Indexes for table `asset_counters`
--
ALTER TABLE `asset_counters`
  ADD PRIMARY KEY (`kategori_id`);

--
-- Indexes for table `barang`
--
ALTER TABLE `barang`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_barang_kode_barang` (`kode_barang`),
  ADD UNIQUE KEY `uq_barang_barcode` (`barcode`),
  ADD KEY `kategori_id` (`kategori_id`),
  ADD KEY `idx_barcode_pabrik` (`barcode_pabrik`);

--
-- Indexes for table `detail_peminjaman`
--
ALTER TABLE `detail_peminjaman`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unik_barang_dalam_peminjaman` (`peminjaman_id`,`unit_aset_id`),
  ADD KEY `idx_unit_status` (`unit_aset_id`,`status`);

--
-- Indexes for table `detail_pengembalian`
--
ALTER TABLE `detail_pengembalian`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `detail_peminjaman_id` (`detail_peminjaman_id`),
  ADD KEY `pengembalian_id` (`pengembalian_id`);

--
-- Indexes for table `kategori`
--
ALTER TABLE `kategori`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `prefix` (`prefix`);

--
-- Indexes for table `log_aktivitas`
--
ALTER TABLE `log_aktivitas`
  ADD PRIMARY KEY (`id`),
  ADD KEY `user_id` (`user_id`);

--
-- Indexes for table `lokasi`
--
ALTER TABLE `lokasi`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `kode_lokasi` (`kode_lokasi`);

--
-- Indexes for table `opname`
--
ALTER TABLE `opname`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `kode_opname` (`kode_opname`),
  ADD KEY `petugas_id` (`petugas_id`),
  ADD KEY `lokasi_id` (`lokasi_id`);

--
-- Indexes for table `opname_detail`
--
ALTER TABLE `opname_detail`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unik_aset_opname` (`opname_id`,`unit_aset_id`),
  ADD KEY `unit_aset_id` (`unit_aset_id`),
  ADD KEY `lokasi_aktual` (`lokasi_aktual`);

--
-- Indexes for table `peminjaman`
--
ALTER TABLE `peminjaman`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `kode_peminjaman` (`kode_peminjaman`),
  ADD KEY `peminjam_id` (`peminjam_id`),
  ADD KEY `disetujui_oleh` (`disetujui_oleh`);

--
-- Indexes for table `pengembalian`
--
ALTER TABLE `pengembalian`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `peminjaman_id` (`peminjaman_id`),
  ADD KEY `petugas_id` (`petugas_id`);

--
-- Indexes for table `riwayat_aset`
--
ALTER TABLE `riwayat_aset`
  ADD PRIMARY KEY (`id`),
  ADD KEY `unit_aset_id` (`unit_aset_id`),
  ADD KEY `user_id` (`user_id`),
  ADD KEY `lokasi_sebelumnya` (`lokasi_sebelumnya`),
  ADD KEY `lokasi_baru` (`lokasi_baru`);

--
-- Indexes for table `uji_stok`
--
ALTER TABLE `uji_stok`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `unit_aset`
--
ALTER TABLE `unit_aset`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `kode_aset` (`kode_aset`),
  ADD UNIQUE KEY `nomor_seri` (`nomor_seri`),
  ADD KEY `barang_id` (`barang_id`),
  ADD KEY `lokasi_id` (`lokasi_id`),
  ADD KEY `idx_status_aset` (`status`);

--
-- Indexes for table `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `username` (`username`),
  ADD UNIQUE KEY `email` (`email`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `barang`
--
ALTER TABLE `barang`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `detail_peminjaman`
--
ALTER TABLE `detail_peminjaman`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `detail_pengembalian`
--
ALTER TABLE `detail_pengembalian`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `kategori`
--
ALTER TABLE `kategori`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `log_aktivitas`
--
ALTER TABLE `log_aktivitas`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `lokasi`
--
ALTER TABLE `lokasi`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `opname`
--
ALTER TABLE `opname`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `opname_detail`
--
ALTER TABLE `opname_detail`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `peminjaman`
--
ALTER TABLE `peminjaman`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `pengembalian`
--
ALTER TABLE `pengembalian`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `riwayat_aset`
--
ALTER TABLE `riwayat_aset`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `unit_aset`
--
ALTER TABLE `unit_aset`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

-- --------------------------------------------------------

--
-- Structure for view `v_inventaris_barang`
--
DROP TABLE IF EXISTS `v_inventaris_barang`;

CREATE ALGORITHM=UNDEFINED DEFINER=`root`@`localhost` SQL SECURITY DEFINER VIEW `v_inventaris_barang`  AS SELECT `b`.`id` AS `id_barang`, `b`.`kode_barang` AS `kode_barang`, `b`.`barcode` AS `barcode`, `b`.`nama_barang` AS `nama_barang`, `k`.`nama_kategori` AS `nama_kategori`, coalesce((select group_concat(distinct `ua`.`kondisi` separator ',') from `unit_aset` `ua` where `ua`.`barang_id` = `b`.`id` and `ua`.`status` <> 'dihapus'),'belum ada unit') AS `kondisi`, (select count(0) from `unit_aset` `ua` where `ua`.`barang_id` = `b`.`id` and `ua`.`status` = 'tersedia') AS `stok_tersedia`, (select count(0) from `unit_aset` `ua` where `ua`.`barang_id` = `b`.`id` and `ua`.`status` = 'dipinjam') AS `sedang_dipinjam`, (select count(0) from `unit_aset` `ua` where `ua`.`barang_id` = `b`.`id` and `ua`.`status` <> 'dihapus') AS `total_aset` FROM (`barang` `b` join `kategori` `k` on(`b`.`kategori_id` = `k`.`id`)) ;

-- --------------------------------------------------------

--
-- Structure for view `v_laporan_pengembalian`
--
DROP TABLE IF EXISTS `v_laporan_pengembalian`;

CREATE ALGORITHM=UNDEFINED DEFINER=`root`@`localhost` SQL SECURITY DEFINER VIEW `v_laporan_pengembalian`  AS SELECT `pg`.`id` AS `pengembalian_id`, `p`.`kode_peminjaman` AS `kode_peminjaman`, `u`.`nama` AS `nama_peminjam`, `ua`.`kode_aset` AS `kode_aset`, `b`.`nama_barang` AS `nama_barang`, `pg`.`tanggal_pengembalian` AS `tanggal_pengembalian`, `dpeng`.`kondisi` AS `kondisi`, `dpeng`.`hari_terlambat` AS `hari_terlambat`, `dpeng`.`denda` AS `denda`, `dpeng`.`catatan` AS `catatan` FROM ((((((`pengembalian` `pg` join `peminjaman` `p` on(`pg`.`peminjaman_id` = `p`.`id`)) join `users` `u` on(`p`.`peminjam_id` = `u`.`id`)) join `detail_pengembalian` `dpeng` on(`pg`.`id` = `dpeng`.`pengembalian_id`)) join `detail_peminjaman` `dp` on(`dpeng`.`detail_peminjaman_id` = `dp`.`id`)) join `unit_aset` `ua` on(`dp`.`unit_aset_id` = `ua`.`id`)) join `barang` `b` on(`ua`.`barang_id` = `b`.`id`)) ;

-- --------------------------------------------------------

--
-- Structure for view `v_peminjaman_lengkap`
--
DROP TABLE IF EXISTS `v_peminjaman_lengkap`;

CREATE ALGORITHM=UNDEFINED DEFINER=`root`@`localhost` SQL SECURITY DEFINER VIEW `v_peminjaman_lengkap`  AS SELECT `p`.`id` AS `peminjaman_id`, `p`.`kode_peminjaman` AS `kode_peminjaman`, `u`.`nama` AS `nama_peminjam`, `u`.`username` AS `username`, `petugas`.`nama` AS `nama_petugas`, `p`.`tanggal_pengajuan` AS `tanggal_pengajuan`, `p`.`tanggal_pinjam` AS `tanggal_pinjam`, `p`.`tanggal_rencana_kembali` AS `tanggal_rencana_kembali`, `p`.`status` AS `status`, count(`dp`.`id`) AS `jumlah_unit`, `p`.`catatan` AS `catatan` FROM (((`peminjaman` `p` join `users` `u` on(`p`.`peminjam_id` = `u`.`id`)) left join `users` `petugas` on(`p`.`disetujui_oleh` = `petugas`.`id`)) left join `detail_peminjaman` `dp` on(`p`.`id` = `dp`.`peminjaman_id`)) GROUP BY `p`.`id`, `p`.`kode_peminjaman`, `u`.`nama`, `u`.`username`, `petugas`.`nama`, `p`.`tanggal_pengajuan`, `p`.`tanggal_pinjam`, `p`.`tanggal_rencana_kembali`, `p`.`status`, `p`.`catatan` ;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `asset_counters`
--
ALTER TABLE `asset_counters`
  ADD CONSTRAINT `asset_counters_ibfk_1` FOREIGN KEY (`kategori_id`) REFERENCES `kategori` (`id`) ON UPDATE CASCADE;

--
-- Constraints for table `barang`
--
ALTER TABLE `barang`
  ADD CONSTRAINT `barang_ibfk_1` FOREIGN KEY (`kategori_id`) REFERENCES `kategori` (`id`) ON UPDATE CASCADE;

--
-- Constraints for table `detail_peminjaman`
--
ALTER TABLE `detail_peminjaman`
  ADD CONSTRAINT `detail_peminjaman_ibfk_1` FOREIGN KEY (`peminjaman_id`) REFERENCES `peminjaman` (`id`) ON UPDATE CASCADE,
  ADD CONSTRAINT `detail_peminjaman_ibfk_2` FOREIGN KEY (`unit_aset_id`) REFERENCES `unit_aset` (`id`) ON UPDATE CASCADE;

--
-- Constraints for table `detail_pengembalian`
--
ALTER TABLE `detail_pengembalian`
  ADD CONSTRAINT `detail_pengembalian_ibfk_1` FOREIGN KEY (`pengembalian_id`) REFERENCES `pengembalian` (`id`) ON UPDATE CASCADE,
  ADD CONSTRAINT `detail_pengembalian_ibfk_2` FOREIGN KEY (`detail_peminjaman_id`) REFERENCES `detail_peminjaman` (`id`) ON UPDATE CASCADE;

--
-- Constraints for table `log_aktivitas`
--
ALTER TABLE `log_aktivitas`
  ADD CONSTRAINT `log_aktivitas_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE;

--
-- Constraints for table `opname`
--
ALTER TABLE `opname`
  ADD CONSTRAINT `opname_ibfk_1` FOREIGN KEY (`petugas_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `opname_ibfk_2` FOREIGN KEY (`lokasi_id`) REFERENCES `lokasi` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `opname_detail`
--
ALTER TABLE `opname_detail`
  ADD CONSTRAINT `opname_detail_ibfk_1` FOREIGN KEY (`opname_id`) REFERENCES `opname` (`id`),
  ADD CONSTRAINT `opname_detail_ibfk_2` FOREIGN KEY (`unit_aset_id`) REFERENCES `unit_aset` (`id`),
  ADD CONSTRAINT `opname_detail_ibfk_3` FOREIGN KEY (`lokasi_aktual`) REFERENCES `lokasi` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `peminjaman`
--
ALTER TABLE `peminjaman`
  ADD CONSTRAINT `peminjaman_ibfk_1` FOREIGN KEY (`peminjam_id`) REFERENCES `users` (`id`) ON UPDATE CASCADE,
  ADD CONSTRAINT `peminjaman_ibfk_2` FOREIGN KEY (`disetujui_oleh`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE;

--
-- Constraints for table `pengembalian`
--
ALTER TABLE `pengembalian`
  ADD CONSTRAINT `pengembalian_ibfk_1` FOREIGN KEY (`peminjaman_id`) REFERENCES `peminjaman` (`id`) ON UPDATE CASCADE,
  ADD CONSTRAINT `pengembalian_ibfk_2` FOREIGN KEY (`petugas_id`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE;

--
-- Constraints for table `riwayat_aset`
--
ALTER TABLE `riwayat_aset`
  ADD CONSTRAINT `riwayat_aset_ibfk_1` FOREIGN KEY (`unit_aset_id`) REFERENCES `unit_aset` (`id`) ON UPDATE CASCADE,
  ADD CONSTRAINT `riwayat_aset_ibfk_2` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  ADD CONSTRAINT `riwayat_aset_ibfk_3` FOREIGN KEY (`lokasi_sebelumnya`) REFERENCES `lokasi` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `riwayat_aset_ibfk_4` FOREIGN KEY (`lokasi_baru`) REFERENCES `lokasi` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `unit_aset`
--
ALTER TABLE `unit_aset`
  ADD CONSTRAINT `unit_aset_ibfk_1` FOREIGN KEY (`barang_id`) REFERENCES `barang` (`id`) ON UPDATE CASCADE,
  ADD CONSTRAINT `unit_aset_ibfk_2` FOREIGN KEY (`lokasi_id`) REFERENCES `lokasi` (`id`) ON DELETE SET NULL ON UPDATE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
