<?php
// --- PENGATURAN KONEKSI DATABASE ---
$db_host = "localhost"; // Ganti dengan host database Anda
$db_user = "root";      // Ganti dengan username database Anda
$db_pass = "";          // Ganti dengan password database Anda
$db_name = "belajar_ceria_db"; // Ganti dengan nama database Anda

// Buat koneksi
$conn = new mysqli($db_host, $db_user, $db_pass, $db_name);

// Cek koneksi
if ($conn->connect_error) {
    // Hentikan eksekusi dan tampilkan pesan error yang lebih ramah pengguna di produksi
    // Untuk pengembangan, die() bisa digunakan, tapi di produksi sebaiknya catat error dan tampilkan pesan umum.
    error_log("Koneksi database gagal: " . $conn->connect_error); // Catat error ke log server
    die("Tidak dapat terhubung ke database. Silakan coba beberapa saat lagi.");
}

// Set karakter set ke utf8mb4 untuk dukungan emoji dan karakter internasional
if (!$conn->set_charset("utf8mb4")) {
    error_log("Error loading character set utf8mb4: " . $conn->error);
    // Lanjutkan eksekusi, tapi ini bisa jadi masalah di kemudian hari
}

// Anda bisa menambahkan pengaturan lain di sini jika diperlukan,
// misalnya timezone default untuk koneksi database:
// date_default_timezone_set('Asia/Jakarta'); // Sesuaikan dengan timezone server Anda
?>
