<?php
declare(strict_types=1);

/**
 * Semua endpoint membalas dengan format JSON yang sama:
 *
 *   { "success": true|false, "message": "...", "data": ... }
 *
 * Kolom tambahan (misalnya "code": "token_expired") hanya dipakai untuk error
 * yang perlu dibedakan oleh aplikasi Android.
 *
 * Setiap method diakhiri exit, jadi kode setelah Response::... tidak dijalankan.
 */
final class Response
{
    public static function ok(mixed $data = null, string $message = 'OK'): void
    {
        self::send(200, true, $message, $data);
    }

    public static function created(mixed $data = null, string $message = 'Data ditambahkan'): void
    {
        self::send(201, true, $message, $data);
    }

    /**
     * @param array $extra kolom tambahan, contoh ['code' => 'token_expired']
     */
    public static function error(int $status, string $message, array $extra = []): void
    {
        self::send($status, false, $message, null, $extra);
    }

    private static function send(int $status, bool $success, string $message, mixed $data, array $extra = []): void
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(
            ['success' => $success, 'message' => $message, 'data' => $data] + $extra,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        );
        exit;
    }
}