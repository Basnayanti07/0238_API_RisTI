<?php
declare(strict_types=1);

use Firebase\JWT\JWT as FirebaseJwt;
use Firebase\JWT\Key;

/**
 * Pembuatan dan pemeriksaan token (SRS 5.3).
 *
 * - Access token: JWT HS256 berisi id dan peran pengguna, berlaku 15 menit.
 * - Refresh token: string acak 64 karakter, berlaku 7 hari. Yang disimpan di tabel
 *   refresh_tokens hanya hash SHA-256-nya, sehingga isi tabel tidak bisa dipakai login.
 *
 * Masa berlaku dan kunci rahasia diatur di config/config.php bagian 'jwt'.
 */
final class Jwt
{
    private const ALGORITMA = 'HS256';

    /**
     * Membuat access token untuk satu akun.
     *
     * @param int    $id   id di tabel users (mahasiswa/admin) atau tabel reviewer
     * @param string $role 'mahasiswa', 'admin', atau 'reviewer'; menentukan tabel asal id
     */
    public static function buatAccessToken(int $id, string $role): string
    {
        $sekarang = time();
        $payload = [
            'sub'  => $id,
            'role' => $role,
            'iat'  => $sekarang,
            'exp'  => $sekarang + (int) self::config()['access_ttl'],
        ];
        return FirebaseJwt::encode($payload, self::secret(), self::ALGORITMA);
    }

    /**
     * Memeriksa access token dan mengembalikan isinya.
     *
     * Melempar Firebase\JWT\ExpiredException bila kedaluwarsa, dan exception lain
     * (SignatureInvalidException, UnexpectedValueException, ...) bila token tidak valid.
     * Penanganannya ada di middleware/Auth.php.
     */
    public static function bacaAccessToken(string $token): object
    {
        return FirebaseJwt::decode($token, new Key(self::secret(), self::ALGORITMA));
    }

    /** Membuat refresh token acak (64 karakter heksadesimal). */
    public static function buatRefreshToken(): string
    {
        return bin2hex(random_bytes(32));
    }

    /** Hash SHA-256 dari refresh token; nilai inilah yang disimpan di database. */
    public static function hashRefreshToken(string $token): string
    {
        return hash('sha256', $token);
    }

    /**
     * Masa berlaku refresh token dalam detik.
     * Waktu kedaluwarsanya dihitung oleh MySQL (DATE_ADD(NOW(), ...)), bukan oleh PHP,
     * karena zona waktu PHP di XAMPP (Europe/Berlin) bisa berbeda dengan zona waktu MySQL.
     */
    public static function masaRefreshToken(): int
    {
        return (int) self::config()['refresh_ttl'];
    }

    /** Masa berlaku access token dalam detik, untuk dikirim ke aplikasi. */
    public static function masaAccessToken(): int
    {
        return (int) self::config()['access_ttl'];
    }

    private static function config(): array
    {
        return Database::config()['jwt'];
    }

    private static function secret(): string
    {
        $secret = (string) self::config()['secret'];
        // HS256 mensyaratkan kunci minimal 256 bit (32 karakter).
        if (strlen($secret) < 32) {
            throw new RuntimeException('jwt.secret di config/config.php minimal 32 karakter');
        }
        return $secret;
    }
}