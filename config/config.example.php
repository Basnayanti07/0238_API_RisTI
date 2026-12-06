<?php
/**
 * Contoh konfigurasi RisTI API.
 *
 * Salin file ini menjadi config/config.php, lalu sesuaikan isinya.
 * config.php tidak ikut di-commit (.gitignore) karena berisi kunci rahasia JWT.
 */

return [
    // true = pesan error asli ikut dikirim di respons (hanya untuk pengembangan).
    'debug' => true,

    // Koneksi MySQL/MariaDB bawaan XAMPP (user root tanpa password).
    'db' => [
        'host' => '127.0.0.1',
        'port' => 3306,
        'name' => 'risti',
        'user' => 'root',
        'pass' => '',
    ],

    // Dipakai mulai S2 (autentikasi).
    'jwt' => [
        'secret'      => 'ganti-dengan-string-acak-minimal-32-karakter',
        'access_ttl'  => 900,      // 15 menit (SRS 5.3)
        'refresh_ttl' => 604800,   // 7 hari (SRS 5.3)
    ],

    // Dipakai saat fitur unggah karya.
    'upload' => [
        'dir'       => __DIR__ . '/../uploads/karya',
        'max_bytes' => 10 * 1024 * 1024, // 10 MB (SRS 5.1)
    ],
];