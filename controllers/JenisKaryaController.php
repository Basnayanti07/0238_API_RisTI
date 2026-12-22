<?php
declare(strict_types=1);

/**
 * Data referensi jenis karya (SRS 4.4: GET /jenis-karya untuk semua peran).
 * Pengelolaan oleh admin (POST, PUT, DELETE) ditambahkan pada fitur Data Master.
 */
final class JenisKaryaController
{
    /**
     * GET /jenis-karya
     * Pilihan jenis karya untuk form unggah karya (REQ-23) dan filter Beranda (REQ-13).
     */
    public static function index(): void
    {
        Auth::pengguna();

        $stmt = Database::get()->query('SELECT id, nama FROM jenis_karya ORDER BY nama');
        Response::ok($stmt->fetchAll());
    }
}