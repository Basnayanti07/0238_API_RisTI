<?php
declare(strict_types=1);

/**
 * Pembantu untuk membaca isi request.
 *
 * Aplikasi Android mengirim data sebagai JSON (Retrofit + Kotlinx Serialization),
 * sehingga isinya tidak masuk ke $_POST dan harus dibaca dari php://input.
 * Pengecualian: upload karya memakai multipart, yang tetap dibaca lewat $_POST dan $_FILES.
 */
final class Request
{
    /**
     * Membaca body JSON menjadi array asosiatif.
     * Body kosong dianggap array kosong; body yang bukan JSON objek dibalas 400.
     */
    public static function json(): array
    {
        $raw = file_get_contents('php://input');
        if ($raw === false || trim($raw) === '') {
            return [];
        }

        $data = json_decode($raw, true);
        if (!is_array($data)) {
            Response::error(400, 'Format body harus JSON yang valid');
        }
        return $data;
    }

    /**
     * Mengambil satu nilai teks dari data, sudah dibuang spasi di awal dan akhir.
     * Nilai yang tidak ada, null, atau bukan teks/angka dianggap string kosong.
     */
    public static function str(array $data, string $key): string
    {
        $value = $data[$key] ?? '';
        return is_scalar($value) ? trim((string) $value) : '';
    }

    /**
     * Mengambil token dari header "Authorization: Bearer <token>".
     * Mengembalikan null bila header tidak ada atau formatnya salah.
     *
     * Di Apache, header ini baru terbaca berkat aturan HTTP_AUTHORIZATION di .htaccess;
     * setelah rewrite namanya bisa berubah menjadi REDIRECT_HTTP_AUTHORIZATION.
     */
    public static function bearerToken(): ?string
    {
        $header = $_SERVER['HTTP_AUTHORIZATION']
            ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION']
            ?? '';

        if (preg_match('/^Bearer\s+(\S+)$/i', trim($header), $match) === 1) {
            return $match[1];
        }
        return null;
    }
}