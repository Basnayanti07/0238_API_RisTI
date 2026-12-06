<?php
/**
 * Daftar endpoint RisTI API.
 *
 * File ini dipanggil oleh public/index.php dan menerima variabel $router.
 * Urutan mengikuti tabel endpoint di SRS bagian 4.4.
 *
 * @var Router $router
 */
declare(strict_types=1);

require_once BASE_PATH . '/controllers/UniversitasController.php';

// ---------------------------------------------------------------------
// Publik (tanpa token)
// ---------------------------------------------------------------------
$router->get('/universitas', fn () => UniversitasController::index());