<?php
declare(strict_types=1);

/**
 * Router sederhana: mencocokkan method + path dengan daftar route.
 *
 * Pola {id} hanya menerima angka dan diteruskan ke handler sebagai argumen int.
 * Contoh: $router->get('/karya/{id}', fn (int $id) => KaryaController::detail($id));
 */
final class Router
{
    /** @var array<int, array{0: string, 1: string, 2: callable}> */
    private array $routes = [];

    public function get(string $pattern, callable $handler): void    { $this->add('GET', $pattern, $handler); }
    public function post(string $pattern, callable $handler): void   { $this->add('POST', $pattern, $handler); }
    public function put(string $pattern, callable $handler): void    { $this->add('PUT', $pattern, $handler); }
    public function patch(string $pattern, callable $handler): void  { $this->add('PATCH', $pattern, $handler); }
    public function delete(string $pattern, callable $handler): void { $this->add('DELETE', $pattern, $handler); }

    private function add(string $method, string $pattern, callable $handler): void
    {
        // '/karya/{id}' menjadi regex '#^/karya/(?P<id>\d+)$#'
        $regex = '#^' . preg_replace('#\{(\w+)\}#', '(?P<$1>\d+)', $pattern) . '$#';
        $this->routes[] = [$method, $regex, $handler];
    }

    public function dispatch(string $method, string $path): void
    {
        $pathFound = false;

        foreach ($this->routes as [$routeMethod, $regex, $handler]) {
            if (!preg_match($regex, $path, $match)) {
                continue;
            }
            $pathFound = true;
            if ($routeMethod !== $method) {
                continue;
            }
            // Ambil parameter bernama saja ({id} => 5), lalu kirim berurutan ke handler.
            $params = array_map('intval', array_filter($match, 'is_string', ARRAY_FILTER_USE_KEY));
            $handler(...array_values($params));
            // Handler selalu diakhiri Response::ok/created/error. Baris ini hanya pengaman.
            Response::error(500, 'Handler tidak mengirim respons');
        }

        if ($pathFound) {
            Response::error(405, 'Method tidak diizinkan');
        }
        Response::error(404, 'Endpoint tidak ditemukan');
    }
}