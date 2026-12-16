<?php
/**
 * RisTI API - front controller (pintu masuk tunggal).
 *
 * Semua request diarahkan ke file ini oleh .htaccess di folder utama,
 * lalu dicocokkan dengan daftar endpoint di routes/api.php.
 *
 * Contoh di XAMPP:  http://localhost/0238_API_RisTI/universitas
 * Dari emulator:    http://10.0.2.2/0238_API_RisTI/universitas
 */
declare(strict_types=1);

define('BASE_PATH', dirname(__DIR__));

require BASE_PATH . '/vendor/autoload.php';
require BASE_PATH . '/config/Database.php';
require BASE_PATH . '/helpers/Response.php';
require BASE_PATH . '/helpers/Request.php'; 
require BASE_PATH . '/helpers/Jwt.php';
require BASE_PATH . '/helpers/Router.php';
require BASE_PATH . '/middleware/Auth.php'; 

// Error apa pun tetap dibalas sebagai JSON, supaya aplikasi tidak menerima halaman HTML.
set_exception_handler(function (Throwable $e): void {
    error_log((string) $e);
    try {
        $debug = (bool) (Database::config()['debug'] ?? false);
    } catch (Throwable $configError) {
        // config.php belum ada: pesan aslinya tetap ditampilkan agar mudah diperbaiki.
        $debug = true;
    }
    Response::error(500, $debug ? $e->getMessage() : 'Terjadi kesalahan di server');
});

// Ambil path relatif terhadap folder project.
// Contoh: "/0238_API_RisTI/universitas?q=umy" menjadi "/universitas".
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$base = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '', 2)), '/');
if ($base !== '' && str_starts_with($path, $base)) {
    $path = substr($path, strlen($base));
}
$path = preg_replace('#^/(public/)?(index\.php)?#', '/', $path);
$path = '/' . trim($path, '/');

$router = new Router();
require BASE_PATH . '/routes/api.php';
$router->dispatch($_SERVER['REQUEST_METHOD'] ?? 'GET', $path);