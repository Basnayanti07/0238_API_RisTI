<?php
declare(strict_types=1);

use Firebase\JWT\ExpiredException;

/**
 * Middleware autentikasi dan otorisasi.
 *
 * Dipanggil di awal setiap endpoint terproteksi (SRS: semua endpoint selain register,
 * login, refresh, dan daftar universitas mensyaratkan access token valid).
 *
 * Contoh:
 *   $user = Auth::pengguna();                       // peran apa pun
 *   $user = Auth::pengguna('admin');                // hanya admin
 *   $user = Auth::pengguna('mahasiswa', 'reviewer');
 *
 * Kode 401 membuat aplikasi Android memperbarui token lewat /auth/refresh (REQ-08);
 * kode 403 berarti token sah tetapi perannya tidak boleh mengakses endpoint itu.
 */
final class Auth
{
    /**
     * Memeriksa access token dan peran.
     *
     * @param string ...$peranDiizinkan kosong = semua peran boleh
     * @return array{id:int, role:string}
     */
    public static function pengguna(string ...$peranDiizinkan): array
    {
        $token = Request::bearerToken();
        if ($token === null) {
            Response::error(401, 'Silakan masuk terlebih dahulu', ['code' => 'token_missing']);
        }

        try {
            $isi = Jwt::bacaAccessToken($token);
        } catch (ExpiredException) {
            Response::error(401, 'Sesi telah berakhir', ['code' => 'token_expired']);
        } catch (Throwable) {
            Response::error(401, 'Token tidak valid', ['code' => 'token_invalid']);
        }

        $pengguna = ['id' => (int) $isi->sub, 'role' => (string) $isi->role];

        if ($peranDiizinkan !== [] && !in_array($pengguna['role'], $peranDiizinkan, true)) {
            Response::error(403, 'Anda tidak memiliki akses ke fitur ini');
        }
        return $pengguna;
    }
}