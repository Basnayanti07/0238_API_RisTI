<?php
declare(strict_types=1);

/**
 * Koleksi pribadi mahasiswa beserta catatan (SRS 3.8).
 * Mahasiswa hanya dapat melihat, mengubah, dan menghapus koleksi miliknya sendiri (BR-11).
 */
final class KoleksiController
{
    /**
     * GET /koleksi?q=
     * REQ-31: judul, penulis, universitas, tahun, dan catatan pribadi. REQ-33: cari judul.
     */
    public static function index(): void
    {
        $pengguna = Auth::pengguna('mahasiswa');

        $sql = 'SELECT ko.id, ko.karya_id, ko.catatan, ko.created_at,
                       k.judul, k.tahun, k.status, j.nama AS jenis, kt.nama AS kategori,
                       u.nama AS penulis, un.singkatan AS universitas
                  FROM koleksi ko
                  JOIN karya k ON k.id = ko.karya_id
                  JOIN jenis_karya j ON j.id = k.jenis_id
                  JOIN kategori kt ON kt.id = k.kategori_id
                  JOIN users u ON u.id = k.user_id
                  JOIN universitas un ON un.id = u.universitas_id
                 WHERE ko.user_id = :user';
        $params = ['user' => $pengguna['id']];

        $q = trim((string) ($_GET['q'] ?? ''));
        if ($q !== '') {
            $sql .= ' AND k.judul LIKE :q';
            $params['q'] = '%' . addcslashes($q, '%_\\') . '%';
        }
        $sql .= ' ORDER BY ko.created_at DESC, ko.id DESC';

        $stmt = Database::get()->prepare($sql);
        $stmt->execute($params);

        $data = array_map(static function (array $row): array {
            $row['id'] = (int) $row['id'];
            $row['karya_id'] = (int) $row['karya_id'];
            $row['tahun'] = (int) $row['tahun'];
            $row['catatan'] = $row['catatan'] ?? '';
            return $row;
        }, $stmt->fetchAll());

        Response::ok($data);
    }

    /**
     * POST /koleksi   Body JSON: {"karya_id": 5}
     * REQ-30: simpan dengan catatan kosong. BR-05: satu karya hanya sekali per mahasiswa.
     */
    public static function store(): void
    {
        $pengguna = Auth::pengguna('mahasiswa');
        $data = Request::json();

        $karyaId = Request::str($data, 'karya_id');
        if ($karyaId === '' || !ctype_digit($karyaId)) {
            Response::error(422, 'Karya wajib dipilih');
        }

        $db = Database::get();

        // Hanya karya Disetujui yang tampil untuk mahasiswa lain, jadi hanya itu yang dapat disimpan.
        $stmt = $db->prepare("SELECT id FROM karya WHERE id = :id AND status = 'Disetujui'");
        $stmt->execute(['id' => (int) $karyaId]);
        if ($stmt->fetchColumn() === false) {
            Response::error(404, 'Karya tidak ditemukan');
        }

        $stmt = $db->prepare('SELECT id FROM koleksi WHERE user_id = :user AND karya_id = :karya');
        $stmt->execute(['user' => $pengguna['id'], 'karya' => (int) $karyaId]);
        if ($stmt->fetchColumn() !== false) {
            Response::error(409, 'Karya sudah ada di koleksi');
        }

        $stmt = $db->prepare("INSERT INTO koleksi (user_id, karya_id, catatan) VALUES (:user, :karya, '')");
        $stmt->execute(['user' => $pengguna['id'], 'karya' => (int) $karyaId]);

        Response::created(['id' => (int) $db->lastInsertId()], 'Karya disimpan ke koleksi');
    }
}