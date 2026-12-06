<?php
declare(strict_types=1);

/**
 * Koneksi ke MySQL lewat PDO.
 *
 * Satu koneksi dipakai bersama selama satu request (dibuat saat pertama kali dibutuhkan).
 * Semua query wajib memakai prepared statement (SRS 5.3).
 */
final class Database
{
    private static ?PDO $pdo = null;
    private static ?array $config = null;

    /** Membaca config/config.php sekali saja. */
    public static function config(): array
    {
        if (self::$config === null) {
            $file = __DIR__ . '/config.php';
            if (!is_file($file)) {
                throw new RuntimeException('config/config.php belum ada. Salin dari config/config.example.php.');
            }
            self::$config = require $file;
        }
        return self::$config;
    }

    public static function get(): PDO
    {
        if (self::$pdo === null) {
            $db = self::config()['db'];
            $dsn = sprintf(
                'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
                $db['host'],
                $db['port'],
                $db['name']
            );
            self::$pdo = new PDO($dsn, $db['user'], $db['pass'], [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                // Prepared statement asli dari MySQL, dan angka tetap bertipe int di JSON.
                PDO::ATTR_EMULATE_PREPARES   => false,
            ]);
        }
        return self::$pdo;
    }
}