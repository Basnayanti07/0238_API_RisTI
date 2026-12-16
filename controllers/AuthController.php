<?php
declare(strict_types=1);

/**
 * Autentikasi: registrasi, login, refresh token, dan logout (SRS 3.1–3.4).
 */
final class AuthController
{
    /**
     * POST /auth/register
     * Body JSON: nama, nim, universitas_id, email, password
     *
     * Mendaftarkan akun mahasiswa (REQ-01..03, BR-01, BR-07).
     * Akun reviewer dibuat admin dan akun admin dibuat langsung di database,
     * sehingga peran hasil registrasi selalu mahasiswa.
     */
    public static function register(): void
    {
        $body = Request::json();
        $nama          = Request::str($body, 'nama');
        $nim           = Request::str($body, 'nim');
        $universitasId = Request::str($body, 'universitas_id');
        $email         = strtolower(Request::str($body, 'email'));
        $password      = (string) ($body['password'] ?? '');

        // REQ-02: tolak data kosong, NIM bukan angka, email salah format, password < 8 karakter.
        if ($nama === '' || $nim === '' || $universitasId === '' || $email === '' || $password === '') {
            Response::error(422, 'Semua data wajib diisi');
        }
        if (!ctype_digit($nim)) {
            Response::error(422, 'NIM harus berupa angka');
        }
        if (strlen($nim) > 11) {
            Response::error(422, 'NIM maksimal 11 digit');
        }
        if (mb_strlen($nama) > 100) {
            Response::error(422, 'Nama maksimal 100 karakter');
        }
        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false || strlen($email) > 100) {
            Response::error(422, 'Format email tidak valid');
        }
        if (strlen($password) < 8) {
            Response::error(422, 'Password minimal 8 karakter');
        }
        if (!ctype_digit($universitasId)) {
            Response::error(422, 'Universitas tidak valid');
        }

        $db = Database::get();

        $stmt = $db->prepare('SELECT id FROM universitas WHERE id = ?');
        $stmt->execute([(int) $universitasId]);
        if ($stmt->fetch() === false) {
            Response::error(422, 'Universitas tidak ditemukan');
        }

        // BR-07: email tidak boleh sama dengan akun mahasiswa, admin, maupun reviewer.
        $stmt = $db->prepare(
            'SELECT 1 FROM users WHERE email = ? UNION SELECT 1 FROM reviewer WHERE email = ?'
        );
        $stmt->execute([$email, $email]);
        if ($stmt->fetch() !== false) {
            Response::error(409, 'Email sudah terdaftar');
        }

        // BR-07: NIM mahasiswa tidak boleh sama.
        $stmt = $db->prepare('SELECT 1 FROM users WHERE nim = ?');
        $stmt->execute([$nim]);
        if ($stmt->fetch() !== false) {
            Response::error(409, 'NIM sudah terdaftar');
        }

        // SRS 5.3: password disimpan dalam bentuk hash (bcrypt).
        $stmt = $db->prepare(
            "INSERT INTO users (universitas_id, nama, nim, email, password_hash, role)
             VALUES (?, ?, ?, ?, ?, 'mahasiswa')"
        );
        $stmt->execute([(int) $universitasId, $nama, $nim, $email, password_hash($password, PASSWORD_DEFAULT)]);

        // REQ-03: tampilkan pesan berhasil; aplikasi lalu membuka halaman login.
        Response::created(
            self::dataPengguna((int) $db->lastInsertId(), 'mahasiswa'),
            'Registrasi berhasil, silakan masuk'
        );
    }

        /**
     * POST /auth/login
     * Body JSON: email, password
     *
     * Satu tombol Masuk untuk tiga peran (REQ-05..07): akun dicari di tabel users
     * (mahasiswa dan admin), lalu di tabel reviewer. Peran ditentukan dari data akun.
     * Mengembalikan access token (15 menit), refresh token (7 hari), dan data pengguna.
     */
    public static function login(): void
    {
        $body = Request::json();
        $email    = strtolower(Request::str($body, 'email'));
        $password = (string) ($body['password'] ?? '');

        if ($email === '' || $password === '') {
            Response::error(422, 'Email dan password wajib diisi');
        }
        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            Response::error(422, 'Format email tidak valid');
        }

        $db = Database::get();
        $akun = null;

        // 1) Tabel users: mahasiswa dan admin.
        $stmt = $db->prepare('SELECT id, password_hash, role FROM users WHERE email = ?');
        $stmt->execute([$email]);
        $row = $stmt->fetch();
        if ($row !== false && password_verify($password, $row['password_hash'])) {
            $akun = ['id' => (int) $row['id'], 'role' => $row['role']];
        }

        // 2) Tabel reviewer.
        if ($akun === null && $row === false) {
            $stmt = $db->prepare('SELECT id, password_hash FROM reviewer WHERE email = ?');
            $stmt->execute([$email]);
            $row = $stmt->fetch();
            if ($row !== false && password_verify($password, $row['password_hash'])) {
                $akun = ['id' => (int) $row['id'], 'role' => 'reviewer'];
            }
        }

        // REQ-06: pesan sama untuk email tidak terdaftar dan password salah,
        // agar tidak membocorkan email mana yang terdaftar.
        if ($akun === null) {
            Response::error(401, 'Email atau password salah', ['code' => 'login_gagal']);
        }

        // Refresh token kedaluwarsa dibersihkan setiap ada login.
        $db->exec('DELETE FROM refresh_tokens WHERE expires_at < NOW()');

        $refreshToken = Jwt::buatRefreshToken();
        $kolomPemilik = $akun['role'] === 'reviewer' ? 'reviewer_id' : 'user_id';
        $stmt = $db->prepare(
            "INSERT INTO refresh_tokens ($kolomPemilik, token_hash, expires_at)
             VALUES (?, ?, DATE_ADD(NOW(), INTERVAL ? SECOND))"
        );
        $stmt->execute([$akun['id'], Jwt::hashRefreshToken($refreshToken), Jwt::masaRefreshToken()]);

        // REQ-07: aplikasi menyimpan token dan data pengguna, lalu membuka halaman sesuai peran.
        Response::ok([
            'access_token'  => Jwt::buatAccessToken($akun['id'], $akun['role']),
            'refresh_token' => $refreshToken,
            'token_type'    => 'Bearer',
            'expires_in'    => Jwt::masaAccessToken(),
            'user'          => self::dataPengguna($akun['id'], $akun['role']),
        ], 'Login berhasil');
    }

        /**
     * POST /auth/refresh
     * Body JSON: refresh_token
     *
     * Menerbitkan access token baru tanpa login ulang (REQ-08). Refresh token tidak
     * diganti baru (klarifikasi SRS v0.6). Jika refresh token tidak dikenal atau sudah
     * kedaluwarsa, server membalas 401 dan aplikasi menghapus sesi lalu membuka
     * halaman login (REQ-09).
     */
    public static function refresh(): void
    {
        $refreshToken = Request::str(Request::json(), 'refresh_token');
        if ($refreshToken === '') {
            Response::error(401, 'Sesi berakhir, silakan masuk kembali', ['code' => 'refresh_invalid']);
        }

        $db = Database::get();
        $stmt = $db->prepare(
            'SELECT rt.id, rt.user_id, rt.reviewer_id, rt.expires_at < NOW() AS kedaluwarsa, u.role
               FROM refresh_tokens rt LEFT JOIN users u ON u.id = rt.user_id
              WHERE rt.token_hash = ?'
        );
        $stmt->execute([Jwt::hashRefreshToken($refreshToken)]);
        $row = $stmt->fetch();

        if ($row === false) {
            Response::error(401, 'Sesi berakhir, silakan masuk kembali', ['code' => 'refresh_invalid']);
        }
        if ((int) $row['kedaluwarsa'] === 1) {
            $db->prepare('DELETE FROM refresh_tokens WHERE id = ?')->execute([$row['id']]);
            Response::error(401, 'Sesi berakhir, silakan masuk kembali', ['code' => 'refresh_invalid']);
        }

        [$id, $role] = $row['reviewer_id'] !== null
            ? [(int) $row['reviewer_id'], 'reviewer']
            : [(int) $row['user_id'], $row['role']];

        Response::ok([
            'access_token' => Jwt::buatAccessToken($id, $role),
            'token_type'   => 'Bearer',
            'expires_in'   => Jwt::masaAccessToken(),
        ], 'Token diperbarui');
    }

        /**
     * POST /auth/logout
     * Header: Authorization: Bearer <access token>
     * Body JSON: refresh_token
     *
     * Menghapus refresh token milik pengguna yang sedang login dari database (REQ-10).
     * Aplikasi kemudian menghapus token dan data sesi di perangkat (REQ-10, REQ-11).
     */
    public static function logout(): void
    {
        $pengguna = Auth::pengguna();
        $refreshToken = Request::str(Request::json(), 'refresh_token');

        $kolomPemilik = $pengguna['role'] === 'reviewer' ? 'reviewer_id' : 'user_id';
        $stmt = Database::get()->prepare(
            "DELETE FROM refresh_tokens WHERE token_hash = ? AND $kolomPemilik = ?"
        );
        $stmt->execute([Jwt::hashRefreshToken($refreshToken), $pengguna['id']]);

        Response::ok(null, 'Berhasil keluar');
    }

    /**
     * Data pengguna yang dikirim ke aplikasi dan disimpan di DataStore (REQ-07):
     * id, nama, nim, email, role, dan universitas. Password hash tidak pernah dikirim.
     */
    private static function dataPengguna(int $id, string $role): array
    {
        $sql = $role === 'reviewer'
            ? 'SELECT r.id, r.nama, NULL AS nim, r.email, u.id AS universitas_id, u.nama AS universitas
                 FROM reviewer r JOIN universitas u ON u.id = r.universitas_id
                WHERE r.id = ?'
            : 'SELECT us.id, us.nama, us.nim, us.email, u.id AS universitas_id, u.nama AS universitas
                 FROM users us LEFT JOIN universitas u ON u.id = us.universitas_id
                WHERE us.id = ?';

        $stmt = Database::get()->prepare($sql);
        $stmt->execute([$id]);
        $row = $stmt->fetch();

        return [
            'id'             => (int) $row['id'],
            'nama'           => $row['nama'],
            'nim'            => $row['nim'],
            'email'          => $row['email'],
            'role'           => $role,
            'universitas_id' => $row['universitas_id'] !== null ? (int) $row['universitas_id'] : null,
            'universitas'    => $row['universitas'],
        ];
    }
}