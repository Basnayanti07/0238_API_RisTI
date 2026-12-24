<?php
declare(strict_types=1);

/**
 * Jenis karya, misalnya Skripsi, Jurnal, dan Makalah (SRS 3.15).
 * GET untuk semua peran (SRS 4.4); tambah, ubah, dan hapus hanya admin.
 */
final class JenisKaryaController
{
    /**
     * GET /jenis-karya?q=
     * Pilihan jenis karya untuk form unggah karya (REQ-23) dan filter Beranda (REQ-13).
     * Untuk admin: ditambah jumlah karya per jenis (REQ-58). REQ-60: cari berdasarkan nama.
     */
    public static function index(): void
    {
        $pengguna = Auth::pengguna();
        $admin = $pengguna['role'] === 'admin';

        $sql = 'SELECT j.id, j.nama'
            . ($admin ? ', (SELECT COUNT(*) FROM karya k WHERE k.jenis_id = j.id) AS jumlah_karya' : '')
            . ' FROM jenis_karya j';
        $params = [];

        $q = trim((string) ($_GET['q'] ?? ''));
        if ($q !== '') {
            $sql .= ' WHERE j.nama LIKE :q';
            $params['q'] = '%' . addcslashes($q, '%_\\') . '%';
        }
        $sql .= ' ORDER BY j.nama';

        $stmt = Database::get()->prepare($sql);
        $stmt->execute($params);

        $data = array_map(static function (array $row) use ($admin): array {
            $row['id'] = (int) $row['id'];
            if ($admin) {
                $row['jumlah_karya'] = (int) $row['jumlah_karya'];
            }
            return $row;
        }, $stmt->fetchAll());

        Response::ok($data);
    }

    /**
     * POST /jenis-karya   Body JSON: {"nama": "..."}
     * REQ-57, BR-09: nama wajib diisi dan tidak boleh sama dengan jenis karya lain.
     */
    public static function store(): void
    {
        Auth::pengguna('admin');
        $nama = self::validasi(Request::json(), null);

        $db = Database::get();
        $stmt = $db->prepare('INSERT INTO jenis_karya (nama) VALUES (:nama)');
        $stmt->execute(['nama' => $nama]);

        Response::created(['id' => (int) $db->lastInsertId()], 'Jenis karya ditambahkan');
    }

    /** PUT /jenis-karya/{id}   Body JSON: {"nama": "..."}   (REQ-57) */
    public static function update(int $id): void
    {
        Auth::pengguna('admin');
        self::pastikanAda($id);
        $nama = self::validasi(Request::json(), $id);

        $stmt = Database::get()->prepare('UPDATE jenis_karya SET nama = :nama WHERE id = :id');
        $stmt->execute(['nama' => $nama, 'id' => $id]);

        Response::ok(['id' => $id], 'Jenis karya diperbarui');
    }

    /**
     * DELETE /jenis-karya/{id}
     * REQ-59, BR-10: ditolak jika jenis karya masih dipakai karya.
     */
    public static function destroy(int $id): void
    {
        Auth::pengguna('admin');
        self::pastikanAda($id);

        $db = Database::get();
        $stmt = $db->prepare('SELECT COUNT(*) FROM karya WHERE jenis_id = :id');
        $stmt->execute(['id' => $id]);
        if ((int) $stmt->fetchColumn() > 0) {
            Response::error(409, 'Jenis karya masih dipakai karya');
        }

        $stmt = $db->prepare('DELETE FROM jenis_karya WHERE id = :id');
        $stmt->execute(['id' => $id]);

        Response::ok(null, 'Jenis karya dihapus');
    }

    private static function validasi(array $body, ?int $kecualiId): string
    {
        $nama = Request::str($body, 'nama');
        if ($nama === '') {
            Response::error(422, 'Nama jenis karya wajib diisi');
        }
        if (mb_strlen($nama) > 30) {
            Response::error(422, 'Nama jenis karya maksimal 30 karakter');
        }

        $stmt = Database::get()->prepare('SELECT 1 FROM jenis_karya WHERE nama = :nama AND id <> :id');
        $stmt->execute(['nama' => $nama, 'id' => $kecualiId ?? 0]);
        if ($stmt->fetchColumn() !== false) {
            Response::error(409, 'Nama jenis karya sudah ada');
        }
        return $nama;
    }

    private static function pastikanAda(int $id): void
    {
        $stmt = Database::get()->prepare('SELECT 1 FROM jenis_karya WHERE id = :id');
        $stmt->execute(['id' => $id]);
        if ($stmt->fetchColumn() === false) {
            Response::error(404, 'Jenis karya tidak ditemukan');
        }
    }
}