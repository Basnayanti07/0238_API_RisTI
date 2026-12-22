<?php
declare(strict_types=1);

/**
 * Karya pilihan: banner berlabel dan berwarna di Beranda (SRS 3.14).
 * Pengelolaan oleh admin (POST, PUT, DELETE) ditambahkan pada fitur Karya Pilihan.
 */
final class KaryaPilihanController
{
    /**
     * GET /karya-pilihan
     * Banner di Beranda (REQ-12). Selain admin, hanya karya Disetujui yang tampil (REQ-15, BR-03).
     */
    public static function index(): void
    {
        $pengguna = Auth::pengguna();

        $sql = 'SELECT kp.id, kp.karya_id, kp.label, kp.warna,
                       k.judul, k.tahun, k.status, u.nama AS penulis, un.singkatan AS universitas
                  FROM karya_pilihan kp
                  JOIN karya k ON k.id = kp.karya_id
                  JOIN users u ON u.id = k.user_id
                  JOIN universitas un ON un.id = u.universitas_id';
        if ($pengguna['role'] !== 'admin') {
            $sql .= " WHERE k.status = 'Disetujui'";
        }
        $sql .= ' ORDER BY kp.id DESC';

        $stmt = Database::get()->query($sql);
        $data = array_map(static function (array $row): array {
            $row['id'] = (int) $row['id'];
            $row['karya_id'] = (int) $row['karya_id'];
            $row['tahun'] = (int) $row['tahun'];
            return $row;
        }, $stmt->fetchAll());

        Response::ok($data);
    }
}