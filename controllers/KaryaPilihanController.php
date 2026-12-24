<?php
declare(strict_types=1);

/**
 * Karya pilihan: banner berlabel dan berwarna di Beranda (SRS 3.16).
 * GET untuk semua peran; tambah, ubah, dan hapus hanya admin.
 */
final class KaryaPilihanController
{
    /** Lima warna tetap banner (REQ-61, BR-08): Hijau UMY, Emas, Teal, Biru, Marun. */
    private const WARNA = ['#0B6B3A', '#B8892B', '#0F7C7A', '#1F4E9E', '#7A1F2B'];

    /**
     * GET /karya-pilihan?q=
     * Banner di Beranda (REQ-12). Selain admin, hanya karya Disetujui yang tampil (REQ-15, BR-03).
     * REQ-64: cari berdasarkan label atau judul karya.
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
        $syarat = [];
        $params = [];

        if ($pengguna['role'] !== 'admin') {
            $syarat[] = "k.status = 'Disetujui'";
        }
        $q = trim((string) ($_GET['q'] ?? ''));
        if ($q !== '') {
            $like = '%' . addcslashes($q, '%_\\') . '%';
            $syarat[] = '(kp.label LIKE :q1 OR k.judul LIKE :q2)';
            $params = ['q1' => $like, 'q2' => $like];
        }
        if ($syarat !== []) {
            $sql .= ' WHERE ' . implode(' AND ', $syarat);
        }
        $sql .= ' ORDER BY kp.id DESC';

        $stmt = Database::get()->prepare($sql);
        $stmt->execute($params);
        $data = array_map(static function (array $row): array {
            $row['id'] = (int) $row['id'];
            $row['karya_id'] = (int) $row['karya_id'];
            $row['tahun'] = (int) $row['tahun'];
            return $row;
        }, $stmt->fetchAll());

        Response::ok($data);
    }

    /**
     * POST /karya-pilihan   Body JSON: karya_id, label, warna
     * REQ-61, REQ-62, BR-08: hanya karya Disetujui, satu karya satu banner, warna dari lima warna tetap.
     */
    public static function store(): void
    {
        Auth::pengguna('admin');
        $input = self::validasi(Request::json(), null);

        $db = Database::get();
        $stmt = $db->prepare('INSERT INTO karya_pilihan (karya_id, label, warna) VALUES (:karya, :label, :warna)');
        $stmt->execute($input);

        Response::created(['id' => (int) $db->lastInsertId()], 'Karya pilihan ditambahkan');
    }

    /** PUT /karya-pilihan/{id}   Body JSON: karya_id, label, warna   (REQ-61, REQ-62) */
    public static function update(int $id): void
    {
        Auth::pengguna('admin');
        self::pastikanAda($id);
        $input = self::validasi(Request::json(), $id);

        $stmt = Database::get()->prepare(
            'UPDATE karya_pilihan SET karya_id = :karya, label = :label, warna = :warna WHERE id = :id'
        );
        $stmt->execute($input + ['id' => $id]);

        Response::ok(['id' => $id], 'Karya pilihan diperbarui');
    }

    /** DELETE /karya-pilihan/{id}   (REQ-63; konfirmasi ditampilkan di aplikasi) */
    public static function destroy(int $id): void
    {
        Auth::pengguna('admin');
        self::pastikanAda($id);

        $stmt = Database::get()->prepare('DELETE FROM karya_pilihan WHERE id = :id');
        $stmt->execute(['id' => $id]);

        Response::ok(null, 'Karya pilihan dihapus');
    }

    /** @return array{karya:int, label:string, warna:string} */
    private static function validasi(array $body, ?int $kecualiId): array
    {
        $karyaId = Request::str($body, 'karya_id');
        $label   = Request::str($body, 'label');
        $warna   = strtoupper(Request::str($body, 'warna'));

        if ($karyaId === '' || !ctype_digit($karyaId)) {
            Response::error(422, 'Karya wajib dipilih');
        }
        if ($label === '') {
            Response::error(422, 'Label wajib diisi');
        }
        if (mb_strlen($label) > 50) {
            Response::error(422, 'Label maksimal 50 karakter');
        }
        if (!in_array($warna, self::WARNA, true)) {
            Response::error(422, 'Warna banner harus salah satu dari lima warna tetap');
        }

        $db = Database::get();

        $stmt = $db->prepare('SELECT status FROM karya WHERE id = :id');
        $stmt->execute(['id' => (int) $karyaId]);
        $status = $stmt->fetchColumn();
        if ($status === false) {
            Response::error(404, 'Karya tidak ditemukan');
        }
        if ($status !== 'Disetujui') {
            Response::error(422, 'Hanya karya berstatus Disetujui yang dapat menjadi karya pilihan');
        }

        $stmt = $db->prepare('SELECT 1 FROM karya_pilihan WHERE karya_id = :karya AND id <> :id');
        $stmt->execute(['karya' => (int) $karyaId, 'id' => $kecualiId ?? 0]);
        if ($stmt->fetchColumn() !== false) {
            Response::error(409, 'Karya ini sudah menjadi karya pilihan');
        }

        return ['karya' => (int) $karyaId, 'label' => $label, 'warna' => $warna];
    }

    private static function pastikanAda(int $id): void
    {
        $stmt = Database::get()->prepare('SELECT 1 FROM karya_pilihan WHERE id = :id');
        $stmt->execute(['id' => $id]);
        if ($stmt->fetchColumn() === false) {
            Response::error(404, 'Karya pilihan tidak ditemukan');
        }
    }
}