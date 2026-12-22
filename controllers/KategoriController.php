<?php
declare(strict_types=1);

/**
 * Data referensi kategori karya (SRS 4.4: GET /kategori untuk semua peran).
 * Pengelolaan oleh admin (POST, PUT, DELETE) ditambahkan pada fitur Data Master.
 */
final class KategoriController
{
    /**
     * GET /kategori
     * Pilihan kategori untuk form unggah karya (REQ-23) dan filter Beranda (REQ-13).
     */
    public static function index(): void
    {
        Auth::pengguna();

        $stmt = Database::get()->query('SELECT id, nama FROM kategori ORDER BY nama');
        Response::ok($stmt->fetchAll());
    }
}