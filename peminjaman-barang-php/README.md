# LabPinjam — Sistem Peminjaman Barang Laboratorium

Aplikasi web PHP Native + MySQL/MariaDB untuk mengelola inventaris dan peminjaman barang laboratorium. Tidak menggunakan framework PHP.

## Fitur
- Login/logout dan pembatasan halaman berdasarkan role `admin`, `petugas`, dan `peminjam`.
- Dashboard ringkasan.
- Admin: CRUD barang, kategori, pengguna; melihat semua peminjaman, laporan, log aktivitas, serta **Pengaturan Laporan** (logo & identitas kop laporan).
- Petugas/Admin: menyetujui atau menolak pengajuan dan memproses pengembalian.
- Peminjam: melihat inventaris, mengajukan barang, dan melihat riwayat sendiri.
- Perhitungan denda Rp2.000 per barang per hari keterlambatan.
- Prepared statements, session regeneration, CSRF token, dan password hashing.
- Mendukung password SHA-256 akun contoh dari SQL lama, lalu otomatis mengubahnya menjadi `password_hash()` setelah login pertama.
- Cetak label barcode (CODE128) per barang atau semua barang.
- **Scan barcode**: scanner USB/Bluetooth (mode keyboard) atau kamera HP/webcam. Dipakai di pencarian barang, form pengajuan (barang terpilih otomatis), dan halaman Kelola Peminjaman (filter transaksi + fokus ke tombol Proses Kembali).

- **Struk kecil (80 mm)** untuk peminjaman (muncul setelah disetujui) dan pengembalian (muncul setelah barang dikembalikan). Tampil di Riwayat peminjam, serta di Kelola Peminjaman untuk admin & petugas. Peminjam hanya bisa membuka struk miliknya sendiri.
- **Backup & Restore (admin)**: menu *Backup & Restore*. Backup mencakup tabel, data, stored procedure/function, view, dan trigger. File disimpan di folder `backups/` (diblokir dari akses URL) dan bisa diunduh. Restore menerima file backup dari aplikasi ini maupun hasil export phpMyAdmin, otomatis membuat cadangan `prerestore_...` lebih dulu, lalu meminta login ulang.

## Persyaratan
- XAMPP (Apache + MySQL/MariaDB)
- PHP 8.0+ dengan ekstensi `mysqli`
- Database `db_peminjaman_barang2` yang sudah dibuat dari file `db_peminjaman_barang2.sql`.

## Instalasi di XAMPP
1. Ekstrak folder ke `C:\xampp\htdocs\peminjaman-barang-php\`.
2. Jalankan Apache dan MySQL dari XAMPP Control Panel.
3. Pastikan database `db_peminjaman_barang` sudah ada dan berisi tabel, view, serta trigger dari SQL proyek.
4. **Penting – kolom barcode:** Jika muncul error `Kolom 'barcode' tidak dikenal`, jalankan file `sql_add_barcode.sql` di phpMyAdmin (pilih database `db_peminjaman_barang2` → tab SQL).
5. Buka `config/database.php`. Sesuaikan host, username, password, dan nama database jika berbeda. Default XAMPP: `localhost`, `root`, password kosong.
6. Buka `http://localhost/peminjaman-barang-php/`.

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
- Aplikasi mendukung database yang belum punya kolom `barcode` (otomatis fallback ke `kode_barang`). Untuk fitur lengkap, jalankan `sql_add_barcode.sql`.
- Jangan jalankan ulang skrip SQL yang menghapus tabel jika database sudah berisi data penting.
- Untuk produksi, gunakan HTTPS, ubah kredensial database, ganti semua password contoh, dan lakukan backup rutin.

## Cara memakai scanner
- Scanner USB/Bluetooth: klik kolom scan (kursor otomatis ada di sana), arahkan scanner ke label, lalu hasil scan + Enter diproses otomatis.
- Kamera: tekan tombol 📷 Kamera. Butuh HTTPS atau `http://localhost`, serta koneksi internet untuk memuat library html5-qrcode.
- Scanner harus diset ke mode keyboard (HID) dan mengirim Enter di akhir scan (setelan bawaan hampir semua scanner).


## Fitur laporan (pembaruan)
- Laporan memiliki pencarian berdasarkan ID, nama peminjam, barang, dan kategori.
- Filter status serta rentang tanggal peminjaman.
- Pagination 10 data per halaman.
- Tombol **Unduh PDF** mengunduh seluruh hasil yang sesuai filter (bukan hanya halaman yang sedang dibuka).
- **Pengaturan Laporan (admin):** menu *Pengaturan Laporan* di sidebar admin. Di sini bisa mengubah nama instansi, alamat, kontak, logo (JPG/PNG/GIF/WEBP max 2 MB), kota & jabatan tanda tangan. Logo dan identitas otomatis dipakai di **Cetak Laporan**; identitas teks juga dipakai di PDF.
- Jika tabel `pengaturan` belum ada, aplikasi akan membuatnya otomatis saat pertama kali menyimpan. Opsional: jalankan `sql_add_pengaturan.sql` di phpMyAdmin.


## Barcode unik per unit (pembaruan)
- Saat menambah barang dengan stok lebih dari 1, sistem membuat **1 unit per stok**, tiap unit punya **barcode berbeda**: `KODE-001`, `KODE-002`, dst. (mis. stok 3 -> `BRG-001-001`, `BRG-001-002`, `BRG-001-003`).
- Jika stok dinaikkan lewat Edit, hanya selisihnya yang dibuat unit baru; kode lama tidak berubah dan tidak dipakai ulang.
- Cetak Barcode menampilkan satu label per unit dengan kode unik.
- Scan kode unit tetap mengarah ke barangnya (pencarian, form pengajuan, kelola peminjaman).
- Tabel `barang_unit` dibuat otomatis; barang lama diisi unitnya sebanyak total aset (stok + sedang dipinjam). Opsional: `sql_add_barang_unit.sql`.
