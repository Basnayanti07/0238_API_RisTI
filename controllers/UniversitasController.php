<?php
declare(strict_types=1);

/**
 * Data universitas hasil impor PDDikti (BR-15).
 * Daftar publik dipakai registrasi dan filter Beranda; pengelolaan oleh admin (SRS 3.12).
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

    /**
     * GET /admin/universitas?q=
     * REQ-45: daftar universitas beserta jumlah mahasiswa dan reviewernya.
     * REQ-47: cari berdasarkan kode PT, nama, atau kota (singkatan ikut dicari, misalnya "UMY").
     */
    public static function adminIndex(): void
    {
        Auth::pengguna('admin');

        $sql = "SELECT un.id, un.kode_pt, un.nama, un.singkatan, un.kota,
                       (SELECT COUNT(*) FROM users u
                         WHERE u.universitas_id = un.id AND u.role = 'mahasiswa') AS jumlah_mahasiswa,
                       (SELECT COUNT(*) FROM reviewer r WHERE r.universitas_id = un.id) AS jumlah_reviewer
                  FROM universitas un";
        $params = [];

        $q = trim((string) ($_GET['q'] ?? ''));
        if ($q !== '') {
            $like = '%' . addcslashes($q, '%_\\') . '%';
            $sql .= ' WHERE un.kode_pt LIKE :q1 OR un.nama LIKE :q2 OR un.kota LIKE :q3 OR un.singkatan LIKE :q4';
            $params = ['q1' => $like, 'q2' => $like, 'q3' => $like, 'q4' => $like];
        }
        $sql .= ' ORDER BY un.nama';

        $stmt = Database::get()->prepare($sql);
        $stmt->execute($params);

        $data = array_map(static function (array $row): array {
            $row['id'] = (int) $row['id'];
            $row['jumlah_mahasiswa'] = (int) $row['jumlah_mahasiswa'];
            $row['jumlah_reviewer'] = (int) $row['jumlah_reviewer'];
            return $row;
        }, $stmt->fetchAll());

        Response::ok($data);
    }

    /**
     * POST /admin/universitas   Body JSON: kode_pt, nama, singkatan, kota
     * REQ-44, BR-09: semua wajib diisi, kode PT 6 digit, kode PT dan nama tidak boleh sama.
     */
    public static function store(): void
    {
        Auth::pengguna('admin');
        $input = self::validasi(Request::json());
        self::tolakDuplikat($input, null);

        $db = Database::get();
        $stmt = $db->prepare(
            'INSERT INTO universitas (kode_pt, nama, singkatan, kota) VALUES (:kode_pt, :nama, :singkatan, :kota)'
        );
        $stmt->execute($input);

        Response::created(['id' => (int) $db->lastInsertId()], 'Universitas ditambahkan');
    }

    /**
     * PUT /admin/universitas/{id}   Body JSON: kode_pt, nama, singkatan, kota
     * REQ-44: aturan sama dengan tambah; data milik universitas ini sendiri tidak dihitung duplikat.
     */
    public static function update(int $id): void
    {
        Auth::pengguna('admin');
        self::pastikanAda($id);
        $input = self::validasi(Request::json());
        self::tolakDuplikat($input, $id);

        $stmt = Database::get()->prepare(
            'UPDATE universitas SET kode_pt = :kode_pt, nama = :nama, singkatan = :singkatan, kota = :kota
              WHERE id = :id'
        );
        $stmt->execute($input + ['id' => $id]);

        Response::ok(['id' => $id], 'Universitas diperbarui');
    }

    /**
     * DELETE /admin/universitas/{id}
     * REQ-46, BR-10: ditolak jika universitas masih memiliki mahasiswa atau reviewer.
     */
    public static function destroy(int $id): void
    {
        Auth::pengguna('admin');
        self::pastikanAda($id);

        $db = Database::get();
        $stmt = $db->prepare(
            'SELECT (SELECT COUNT(*) FROM users WHERE universitas_id = :id1)
                  + (SELECT COUNT(*) FROM reviewer WHERE universitas_id = :id2)'
        );
        $stmt->execute(['id1' => $id, 'id2' => $id]);
        if ((int) $stmt->fetchColumn() > 0) {
            Response::error(409, 'Universitas masih memiliki mahasiswa atau reviewer');
        }

        $stmt = $db->prepare('DELETE FROM universitas WHERE id = :id');
        $stmt->execute(['id' => $id]);

        Response::ok(null, 'Universitas dihapus');
    }

    /** @return array{kode_pt:string, nama:string, singkatan:string, kota:string} */
    private static function validasi(array $body): array
    {
        $input = [
            'kode_pt'   => Request::str($body, 'kode_pt'),
            'nama'      => Request::str($body, 'nama'),
            'singkatan' => Request::str($body, 'singkatan'),
            'kota'      => Request::str($body, 'kota'),
        ];

        if (in_array('', $input, true)) {
            Response::error(422, 'Kode PT, nama, singkatan, dan kota wajib diisi');
        }
        if (strlen($input['kode_pt']) !== 6 || !ctype_digit($input['kode_pt'])) {
            Response::error(422, 'Kode PT harus 6 digit angka sesuai PDDikti');
        }
        if (mb_strlen($input['nama']) > 150) {
            Response::error(422, 'Nama universitas maksimal 150 karakter');
        }
        if (mb_strlen($input['singkatan']) > 20) {
            Response::error(422, 'Singkatan maksimal 20 karakter');
        }
        if (mb_strlen($input['kota']) > 50) {
            Response::error(422, 'Kota maksimal 50 karakter');
        }
        return $input;
    }

    /** BR-09: kode PT dan nama tidak boleh sama dengan universitas lain. */
    private static function tolakDuplikat(array $input, ?int $kecualiId): void
    {
        $db = Database::get();
        $kecuali = $kecualiId ?? 0;

        $stmt = $db->prepare('SELECT 1 FROM universitas WHERE kode_pt = :kode AND id <> :id');
        $stmt->execute(['kode' => $input['kode_pt'], 'id' => $kecuali]);
        if ($stmt->fetchColumn() !== false) {
            Response::error(409, 'Kode PT sudah terdaftar');
        }

        $stmt = $db->prepare('SELECT 1 FROM universitas WHERE nama = :nama AND id <> :id');
        $stmt->execute(['nama' => $input['nama'], 'id' => $kecuali]);
        if ($stmt->fetchColumn() !== false) {
            Response::error(409, 'Nama universitas sudah terdaftar');
        }
    }

    private static function pastikanAda(int $id): void
    {
        $stmt = Database::get()->prepare('SELECT 1 FROM universitas WHERE id = :id');
        $stmt->execute(['id' => $id]);
        if ($stmt->fetchColumn() === false) {
            Response::error(404, 'Universitas tidak ditemukan');
        }
    }
}