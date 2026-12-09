<?php
$host = 'localhost';
$user = 'root';
$pass = '';
$db   = 'db_peminjaman_barang2';
$conn = new mysqli($host, $user, $pass, $db);
if ($conn->connect_error) { die('Koneksi database gagal: ' . htmlspecialchars($conn->connect_error)); }
$conn->set_charset('utf8mb4');
