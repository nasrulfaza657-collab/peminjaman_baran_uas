-- Jalankan di phpMyAdmin (database: db_peminjaman_barang)
-- Menambahkan kolom barcode jika belum ada

-- Cek dulu apakah kolom sudah ada (opsional)
-- SHOW COLUMNS FROM barang LIKE 'barcode';

ALTER TABLE barang
  ADD COLUMN barcode VARCHAR(100) NULL AFTER kode_barang;

-- (Opsional) Isi barcode dengan kode_barang untuk data yang sudah ada
UPDATE barang
SET barcode = kode_barang
WHERE barcode IS NULL OR barcode = '';
