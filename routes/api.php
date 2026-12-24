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

require_once BASE_PATH . '/controllers/AuthController.php';
require_once BASE_PATH . '/controllers/UniversitasController.php';
require_once BASE_PATH . '/controllers/KategoriController.php';
require_once BASE_PATH . '/controllers/JenisKaryaController.php';
require_once BASE_PATH . '/controllers/KaryaPilihanController.php';
require_once BASE_PATH . '/controllers/KaryaController.php';
require_once BASE_PATH . '/controllers/ReviewController.php';
require_once BASE_PATH . '/controllers/KoleksiController.php';
require_once BASE_PATH . '/controllers/DashboardController.php';
require_once BASE_PATH . '/controllers/ReviewerController.php';

// ---------------------------------------------------------------------
// Publik (tanpa token)
// ---------------------------------------------------------------------
$router->post('/auth/register', fn () => AuthController::register()); 
$router->post('/auth/login', fn () => AuthController::login()); 
$router->post('/auth/refresh', fn () => AuthController::refresh());
$router->get('/universitas', fn () => UniversitasController::index());

// ---------------------------------------------------------------------
// Semua peran (wajib access token)
// ---------------------------------------------------------------------
$router->post('/auth/logout', fn () => AuthController::logout());
$router->get('/kategori', fn () => KategoriController::index());
$router->get('/jenis-karya', fn () => JenisKaryaController::index());
$router->get('/karya-pilihan', fn () => KaryaPilihanController::index());
$router->get('/karya', fn () => KaryaController::index());
$router->get('/karya/{id}', fn (int $id) => KaryaController::show($id));
$router->get('/karya/{id}/berkas', fn (int $id) => KaryaController::berkas($id));
$router->get('/karya/saya', fn () => KaryaController::saya());
$router->post('/karya', fn () => KaryaController::store());
$router->post('/karya/{id}', fn (int $id) => KaryaController::update($id));
$router->delete('/karya/{id}', fn (int $id) => KaryaController::destroy($id));
$router->get('/koleksi', fn () => KoleksiController::index());
$router->post('/koleksi', fn () => KoleksiController::store());
$router->put('/koleksi/{id}', fn (int $id) => KoleksiController::update($id));
$router->delete('/koleksi/{id}', fn (int $id) => KoleksiController::destroy($id));

// ---------------------------------------------------------------------
// Reviewer
// ---------------------------------------------------------------------
$router->get('/review/karya', fn () => ReviewController::index());
$router->patch('/review/karya/{id}/status', fn (int $id) => ReviewController::ubahStatus($id));


// ---------------------------------------------------------------------
// Admin
// ---------------------------------------------------------------------
$router->get('/admin/stats', fn () => DashboardController::stats());
$router->get('/admin/universitas', fn () => UniversitasController::adminIndex());
$router->post('/admin/universitas', fn () => UniversitasController::store());
$router->put('/admin/universitas/{id}', fn (int $id) => UniversitasController::update($id));
$router->delete('/admin/universitas/{id}', fn (int $id) => UniversitasController::destroy($id));
$router->get('/admin/reviewer', fn () => ReviewerController::index());
$router->post('/admin/reviewer', fn () => ReviewerController::store());
$router->put('/admin/reviewer/{id}', fn (int $id) => ReviewerController::update($id));
$router->delete('/admin/reviewer/{id}', fn (int $id) => ReviewerController::destroy($id));
$router->post('/kategori', fn () => KategoriController::store());
$router->put('/kategori/{id}', fn (int $id) => KategoriController::update($id));
$router->delete('/kategori/{id}', fn (int $id) => KategoriController::destroy($id));
$router->post('/jenis-karya', fn () => JenisKaryaController::store());
$router->put('/jenis-karya/{id}', fn (int $id) => JenisKaryaController::update($id));
$router->delete('/jenis-karya/{id}', fn (int $id) => JenisKaryaController::destroy($id));
$router->post('/karya-pilihan', fn () => KaryaPilihanController::store());
$router->put('/karya-pilihan/{id}', fn (int $id) => KaryaPilihanController::update($id));
$router->delete('/karya-pilihan/{id}', fn (int $id) => KaryaPilihanController::destroy($id));