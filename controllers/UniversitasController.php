<?php
declare(strict_types=1);

/**
 * Data universitas hasil impor PDDikti.
 */
final class UniversitasController
{
    /**
     * GET /universitas?q=
     *
     * Daftar universitas untuk form registrasi dan filter Beranda.
     * Tanpa token (SRS 2.5 Integritas akses). Pencarian pada kode PT, nama, singkatan, atau kota.
     * Memenuhi REQ-01 (pilihan universitas di registrasi) dan REQ-13 (filter universitas).
     */
    public static function index(): void
    {
        $q = trim((string) ($_GET['q'] ?? ''));

        $sql = 'SELECT id, kode_pt, nama, singkatan, kota FROM universitas';
        $params = [];

        if ($q !== '') {
            $like = '%' . addcslashes($q, '%_\\') . '%';
            $sql .= ' WHERE kode_pt LIKE :q1 OR nama LIKE :q2 OR singkatan LIKE :q3 OR kota LIKE :q4';
            $params = ['q1' => $like, 'q2' => $like, 'q3' => $like, 'q4' => $like];
        }

        $sql .= ' ORDER BY nama';

        $stmt = Database::get()->prepare($sql);
        $stmt->execute($params);

        Response::ok($stmt->fetchAll());
    }
}