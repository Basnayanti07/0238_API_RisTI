<?php
declare(strict_types=1);

/**
 * Dashboard admin (SRS 3.11). Admin tidak mereview karya (BR-13), hanya memantau ringkasan.
 */
final class DashboardController
{
    private const STATUS = ['Menunggu', 'Disetujui', 'Ditolak'];

    /**
     * GET /admin/stats
     * REQ-42: jumlah universitas, reviewer, mahasiswa, dan karya per status.
     * REQ-43: dihitung ulang setiap kali dipanggil, jadi aplikasi cukup memanggil endpoint ini
     * setiap halaman Dashboard dibuka.
     *
     * Respons: { "universitas": 9, "reviewer": 2, "mahasiswa": 3,
     *            "karya": {"Menunggu": 1, "Disetujui": 4, "Ditolak": 0} }
     */
    public static function stats(): void
    {
        Auth::pengguna('admin');

        $db = Database::get();

        $ringkasan = $db->query(
            "SELECT (SELECT COUNT(*) FROM universitas) AS universitas,
                    (SELECT COUNT(*) FROM reviewer) AS reviewer,
                    (SELECT COUNT(*) FROM users WHERE role = 'mahasiswa') AS mahasiswa"
        )->fetch();

        $karya = array_fill_keys(self::STATUS, 0);
        foreach ($db->query('SELECT status, COUNT(*) AS jumlah FROM karya GROUP BY status')->fetchAll() as $baris) {
            $karya[$baris['status']] = (int) $baris['jumlah'];
        }

        Response::ok([
            'universitas' => (int) $ringkasan['universitas'],
            'reviewer'    => (int) $ringkasan['reviewer'],
            'mahasiswa'   => (int) $ringkasan['mahasiswa'],
            'karya'       => $karya,
        ]);
    }
}