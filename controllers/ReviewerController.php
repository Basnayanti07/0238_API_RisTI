<?php
declare(strict_types=1);

/**
 * Data reviewer beserta akun login-nya, dikelola admin (SRS 3.13, BR-01).
 * Berbeda dengan ReviewController yang dipakai reviewer untuk mereview karya.
 */
final class ReviewerController
{
    /**
     * GET /admin/reviewer?q=
     * REQ-50: daftar reviewer beserta universitas dan keahliannya.
     * REQ-52: cari berdasarkan nama, NIDN, atau universitas. Password hash tidak pernah dikirim.
     */
    public static function index(): void
    {
        Auth::pengguna('admin');

        $sql = 'SELECT r.id, r.nama, r.nidn, r.email,
                       r.universitas_id, un.nama AS universitas, un.singkatan AS universitas_singkatan,
                       r.kategori_id, kt.nama AS keahlian,
                       (SELECT COUNT(*) FROM karya k WHERE k.reviewer_id = r.id) AS jumlah_karya
                  FROM reviewer r
                  JOIN universitas un ON un.id = r.universitas_id
                  JOIN kategori kt ON kt.id = r.kategori_id';
        $params = [];

        $q = trim((string) ($_GET['q'] ?? ''));
        if ($q !== '') {
            $like = '%' . addcslashes($q, '%_\\') . '%';
            $sql .= ' WHERE r.nama LIKE :q1 OR r.nidn LIKE :q2 OR un.nama LIKE :q3 OR un.singkatan LIKE :q4';
            $params = ['q1' => $like, 'q2' => $like, 'q3' => $like, 'q4' => $like];
        }
        $sql .= ' ORDER BY r.nama';

        $stmt = Database::get()->prepare($sql);
        $stmt->execute($params);

        $data = array_map(static function (array $row): array {
            $row['id'] = (int) $row['id'];
            $row['universitas_id'] = (int) $row['universitas_id'];
            $row['kategori_id'] = (int) $row['kategori_id'];
            $row['jumlah_karya'] = (int) $row['jumlah_karya'];
            return $row;
        }, $stmt->fetchAll());

        Response::ok($data);
    }

    /**
     * POST /admin/reviewer
     * Body JSON: nama, nidn, universitas_id, kategori_id, email, password
     * REQ-48, REQ-49, BR-07: semua wajib diisi; NIDN 10 digit dan unik; email unik di semua akun;
     * password minimal 8 karakter dan disimpan sebagai hash.
     */
    public static function store(): void
    {
        Auth::pengguna('admin');
        $input = self::validasi(Request::json(), true);
        self::tolakDuplikat($input, null);

        $db = Database::get();
        $stmt = $db->prepare(
            'INSERT INTO reviewer (universitas_id, kategori_id, nama, nidn, email, password_hash)
             VALUES (:universitas, :kategori, :nama, :nidn, :email, :hash)'
        );
        $stmt->execute([
            'universitas' => $input['universitas_id'],
            'kategori'    => $input['kategori_id'],
            'nama'        => $input['nama'],
            'nidn'        => $input['nidn'],
            'email'       => $input['email'],
            'hash'        => password_hash($input['password'], PASSWORD_DEFAULT),
        ]);

        Response::created(['id' => (int) $db->lastInsertId()], 'Reviewer ditambahkan');
    }

    /**
     * PUT /admin/reviewer/{id}
     * REQ-48: aturan sama dengan tambah, tetapi password opsional (kosong = password lama tetap).
     */
    public static function update(int $id): void
    {
        Auth::pengguna('admin');
        self::cari($id);
        $input = self::validasi(Request::json(), false);
        self::tolakDuplikat($input, $id);

        $db = Database::get();

        $params = [
            'universitas' => $input['universitas_id'],
            'kategori'    => $input['kategori_id'],
            'nama'        => $input['nama'],
            'nidn'        => $input['nidn'],
            'email'       => $input['email'],
            'id'          => $id,
        ];
        $setPassword = '';
        if ($input['password'] !== '') {
            $setPassword = ', password_hash = :hash';
            $params['hash'] = password_hash($input['password'], PASSWORD_DEFAULT);
        }

        $stmt = $db->prepare(
            "UPDATE reviewer
                SET universitas_id = :universitas, kategori_id = :kategori, nama = :nama,
                    nidn = :nidn, email = :email$setPassword
              WHERE id = :id"
        );
        $stmt->execute($params);

        // Password diganti: sesi lama reviewer diakhiri agar ia login ulang dengan password baru.
        if ($input['password'] !== '') {
            $stmt = $db->prepare('DELETE FROM refresh_tokens WHERE reviewer_id = :id');
            $stmt->execute(['id' => $id]);
        }

        Response::ok(['id' => $id], 'Reviewer diperbarui');
    }

    /**
     * DELETE /admin/reviewer/{id}
     * REQ-51, BR-10: reviewer dan akunnya dihapus (refresh token ikut terhapus lewat ON DELETE
     * CASCADE); ditolak jika reviewer masih memiliki karya.
     */
    public static function destroy(int $id): void
    {
        Auth::pengguna('admin');
        self::cari($id);

        if (self::jumlahKarya($id) > 0) {
            Response::error(409, 'Reviewer masih memiliki karya sehingga tidak dapat dihapus');
        }

        $stmt = Database::get()->prepare('DELETE FROM reviewer WHERE id = :id');
        $stmt->execute(['id' => $id]);

        Response::ok(null, 'Reviewer dihapus');
    }

    /**
     * @return array{nama:string, nidn:string, universitas_id:int, kategori_id:int, email:string, password:string}
     */
    private static function validasi(array $body, bool $passwordWajib): array
    {
        $nama          = Request::str($body, 'nama');
        $nidn          = Request::str($body, 'nidn');
        $universitasId = Request::str($body, 'universitas_id');
        $kategoriId    = Request::str($body, 'kategori_id');
        $email         = strtolower(Request::str($body, 'email'));
        $password      = (string) ($body['password'] ?? '');

        if ($nama === '' || $nidn === '' || $universitasId === '' || $kategoriId === '' || $email === ''
            || ($passwordWajib && $password === '')) {
            Response::error(422, $passwordWajib
                ? 'Nama, NIDN, universitas, keahlian, email, dan password wajib diisi'
                : 'Nama, NIDN, universitas, keahlian, dan email wajib diisi');
        }
        if (mb_strlen($nama) > 100) {
            Response::error(422, 'Nama maksimal 100 karakter');
        }
        if (strlen($nidn) !== 10 || !ctype_digit($nidn)) {
            Response::error(422, 'NIDN harus 10 digit angka');
        }
        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false || strlen($email) > 100) {
            Response::error(422, 'Format email tidak valid');
        }
        if ($password !== '' && strlen($password) < 8) {
            Response::error(422, 'Password minimal 8 karakter');
        }
        if (!ctype_digit($universitasId) || !self::ada('universitas', (int) $universitasId)) {
            Response::error(422, 'Universitas tidak ditemukan');
        }
        if (!ctype_digit($kategoriId) || !self::ada('kategori', (int) $kategoriId)) {
            Response::error(422, 'Keahlian tidak ditemukan');
        }

        return [
            'nama'           => $nama,
            'nidn'           => $nidn,
            'universitas_id' => (int) $universitasId,
            'kategori_id'    => (int) $kategoriId,
            'email'          => $email,
            'password'       => $password,
        ];
    }

    /** BR-07: email unik di semua akun (users dan reviewer), NIDN unik di antara reviewer. */
    private static function tolakDuplikat(array $input, ?int $kecualiId): void
    {
        $db = Database::get();
        $kecuali = $kecualiId ?? 0;

        $stmt = $db->prepare(
            'SELECT 1 FROM users WHERE email = :email1
             UNION SELECT 1 FROM reviewer WHERE email = :email2 AND id <> :id'
        );
        $stmt->execute(['email1' => $input['email'], 'email2' => $input['email'], 'id' => $kecuali]);
        if ($stmt->fetchColumn() !== false) {
            Response::error(409, 'Email sudah dipakai akun lain');
        }

        $stmt = $db->prepare('SELECT 1 FROM reviewer WHERE nidn = :nidn AND id <> :id');
        $stmt->execute(['nidn' => $input['nidn'], 'id' => $kecuali]);
        if ($stmt->fetchColumn() !== false) {
            Response::error(409, 'NIDN sudah terdaftar');
        }
    }

    private static function cari(int $id): void
    {
        $stmt = Database::get()->prepare('SELECT 1 FROM reviewer WHERE id = :id');
        $stmt->execute(['id' => $id]);
        if ($stmt->fetchColumn() === false) {
            Response::error(404, 'Reviewer tidak ditemukan');
        }
    }

    private static function jumlahKarya(int $id): int
    {
        $stmt = Database::get()->prepare('SELECT COUNT(*) FROM karya WHERE reviewer_id = :id');
        $stmt->execute(['id' => $id]);
        return (int) $stmt->fetchColumn();
    }

    /** Nama tabel hanya dari kode ini (universitas/kategori), bukan dari input pengguna. */
    private static function ada(string $tabel, int $id): bool
    {
        $stmt = Database::get()->prepare("SELECT 1 FROM $tabel WHERE id = :id");
        $stmt->execute(['id' => $id]);
        return $stmt->fetchColumn() !== false;
    }
}