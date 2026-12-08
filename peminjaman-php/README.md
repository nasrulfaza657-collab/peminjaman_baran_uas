# LabPinjam — Sistem Peminjaman Barang Laboratorium

Aplikasi web PHP Native + MySQL/MariaDB untuk mengelola inventaris dan peminjaman barang laboratorium. Tidak menggunakan framework PHP.

## Fitur
- Login/logout dan pembatasan halaman berdasarkan role `admin`, `petugas`, dan `peminjam`.
- Dashboard ringkasan.
- Admin: CRUD barang, kategori, pengguna; melihat semua peminjaman, laporan, dan log aktivitas.
- Petugas/Admin: menyetujui atau menolak pengajuan dan memproses pengembalian.
- Peminjam: melihat inventaris, mengajukan barang, dan melihat riwayat sendiri.
- Perhitungan denda Rp2.000 per barang per hari keterlambatan.
- Prepared statements, session regeneration, CSRF token, dan password hashing.
- Mendukung password SHA-256 akun contoh dari SQL lama, lalu otomatis mengubahnya menjadi `password_hash()` setelah login pertama.

## Persyaratan
- XAMPP (Apache + MySQL/MariaDB)
- PHP 8.0+ dengan ekstensi `mysqli`
- Database `db_peminjaman_barang` yang sudah dibuat dari file SQL sebelumnya.

## Instalasi di XAMPP
1. Ekstrak folder `peminjaman-php` ke `C:\xampp\htdocs\`.
2. Jalankan Apache dan MySQL dari XAMPP Control Panel.
3. Pastikan database `db_peminjaman_barang` sudah ada dan berisi tabel, view, serta trigger dari SQL proyek.
4. Buka `config/database.php`. Sesuaikan host, username, password, dan nama database jika berbeda. Default XAMPP: `localhost`, `root`, password kosong.
5. Buka `http://localhost/peminjaman-php/`.

## Akun contoh
| Role | Username | Password awal |
|---|---|---|
| Admin | `admin` | `admin123` |
| Petugas | `petugas1` | `petugas123` |
| Peminjam | `siswa1` | `siswa123` |
| Peminjam | `siswa2` | `siswa123` |

Ganti password contoh setelah berhasil masuk. Password akun yang dibuat melalui menu pengguna disimpan menggunakan `password_hash()`.

## Catatan teknis
- Persetujuan peminjaman mengunci transaksi dan mengurangi stok dalam transaksi database.
- Pengembalian membuat record pada tabel `pengembalian`; trigger `trg_pengembalian_ai` yang sudah ada akan mengembalikan stok dan mengubah status peminjaman.
- Aplikasi mengandalkan skema database proyek `db_peminjaman_barang` (termasuk kolom `barcode`, view, dan trigger). Jangan jalankan ulang skrip SQL yang menghapus tabel jika database sudah berisi data penting.
- Untuk produksi, gunakan HTTPS, ubah kredensial database, ganti semua password contoh, dan lakukan backup rutin.
