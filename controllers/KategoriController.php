<?php
declare(strict_types=1);

/**
 * Kategori karya, sekaligus keahlian reviewer (SRS 3.14).
 * GET untuk semua peran (SRS 4.4); tambah, ubah, dan hapus hanya admin.
 */
final class KategoriController
{
    /**
     * GET /kategori?q=
     * Pilihan kategori untuk form unggah karya (REQ-23) dan filter Beranda (REQ-13).
     * Untuk admin: ditambah jumlah karya per kategori (REQ-54) dan jumlah reviewer yang berkeahlian
     * kategori itu, agar admin tahu alasan kategori tidak dapat dihapus (BR-10). REQ-56: cari nama.
     */
    public static function index(): void
    {
        $pengguna = Auth::pengguna();
        $admin = $pengguna['role'] === 'admin';

        $sql = 'SELECT kt.id, kt.nama'
            . ($admin ? ', (SELECT COUNT(*) FROM karya k WHERE k.kategori_id = kt.id) AS jumlah_karya'
                . ', (SELECT COUNT(*) FROM reviewer r WHERE r.kategori_id = kt.id) AS jumlah_reviewer' : '')
            . ' FROM kategori kt';
        $params = [];

        $q = trim((string) ($_GET['q'] ?? ''));
        if ($q !== '') {
            $sql .= ' WHERE kt.nama LIKE :q';
            $params['q'] = '%' . addcslashes($q, '%_\\') . '%';
        }
        $sql .= ' ORDER BY kt.nama';

        $stmt = Database::get()->prepare($sql);
        $stmt->execute($params);

        $data = array_map(static function (array $row) use ($admin): array {
            $row['id'] = (int) $row['id'];
            if ($admin) {
                $row['jumlah_karya'] = (int) $row['jumlah_karya'];
                $row['jumlah_reviewer'] = (int) $row['jumlah_reviewer'];
            }
            return $row;
        }, $stmt->fetchAll());

        Response::ok($data);
    }

    /**
     * POST /kategori   Body JSON: {"nama": "..."}
     * REQ-53, BR-09: nama wajib diisi dan tidak boleh sama dengan kategori lain.
     */
    public static function store(): void
    {
        Auth::pengguna('admin');
        $nama = self::validasi(Request::json(), null);

        $db = Database::get();
        $stmt = $db->prepare('INSERT INTO kategori (nama) VALUES (:nama)');
        $stmt->execute(['nama' => $nama]);

        Response::created(['id' => (int) $db->lastInsertId()], 'Kategori ditambahkan');
    }

    /** PUT /kategori/{id}   Body JSON: {"nama": "..."}   (REQ-53) */
    public static function update(int $id): void
    {
        Auth::pengguna('admin');
        self::pastikanAda($id);
        $nama = self::validasi(Request::json(), $id);

        $stmt = Database::get()->prepare('UPDATE kategori SET nama = :nama WHERE id = :id');
        $stmt->execute(['nama' => $nama, 'id' => $id]);

        Response::ok(['id' => $id], 'Kategori diperbarui');
    }

    /**
     * DELETE /kategori/{id}
     * REQ-55, BR-10: ditolak jika kategori masih dipakai karya atau menjadi keahlian reviewer.
     */
    public static function destroy(int $id): void
    {
        Auth::pengguna('admin');
        self::pastikanAda($id);

        $db = Database::get();
        $stmt = $db->prepare(
            'SELECT (SELECT COUNT(*) FROM karya WHERE kategori_id = :id1)
                  + (SELECT COUNT(*) FROM reviewer WHERE kategori_id = :id2)'
        );
        $stmt->execute(['id1' => $id, 'id2' => $id]);
        if ((int) $stmt->fetchColumn() > 0) {
            Response::error(409, 'Kategori masih dipakai karya atau menjadi keahlian reviewer');
        }

        $stmt = $db->prepare('DELETE FROM kategori WHERE id = :id');
        $stmt->execute(['id' => $id]);

        Response::ok(null, 'Kategori dihapus');
    }

    private static function validasi(array $body, ?int $kecualiId): string
    {
        $nama = Request::str($body, 'nama');
        if ($nama === '') {
            Response::error(422, 'Nama kategori wajib diisi');
        }
        if (mb_strlen($nama) > 50) {
            Response::error(422, 'Nama kategori maksimal 50 karakter');
        }

        $stmt = Database::get()->prepare('SELECT 1 FROM kategori WHERE nama = :nama AND id <> :id');
        $stmt->execute(['nama' => $nama, 'id' => $kecualiId ?? 0]);
        if ($stmt->fetchColumn() !== false) {
            Response::error(409, 'Nama kategori sudah ada');
        }
        return $nama;
    }

    private static function pastikanAda(int $id): void
    {
        $stmt = Database::get()->prepare('SELECT 1 FROM kategori WHERE id = :id');
        $stmt->execute(['id' => $id]);
        if ($stmt->fetchColumn() === false) {
            Response::error(404, 'Kategori tidak ditemukan');
        }
    }
}