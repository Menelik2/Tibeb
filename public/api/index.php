<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/Bootstrap.php';

use Tebeb\Controllers\AdminController;
use Tebeb\Controllers\AuthController;
use Tebeb\Controllers\CartController;
use Tebeb\Controllers\CollectionController;
use Tebeb\Controllers\OrderController;
use Tebeb\Controllers\ProductController;
use Tebeb\Controllers\WishlistController;
use Tebeb\Middleware\Response;

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$uriPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$path = preg_replace('#^/api(?:\.php|/index\.php)?#', '', $uriPath) ?? '';
$path = '/' . trim($path, '/');

try {
    // Public Collection & Runway endpoints
    if ($method === 'GET' && $path === '/collections') {
        CollectionController::index();
    }
    if ($method === 'GET' && $path === '/runway') {
        CollectionController::runway();
    }

    // Products endpoints
    if ($method === 'GET' && $path === '/products') {
        ProductController::index();
    }
    if ($method === 'GET' && preg_match('#^/products/(\d+)$#', $path, $m)) {
        ProductController::show((int) $m[1]);
    }

    // Cart endpoints
    if ($method === 'GET' && $path === '/cart') {
        CartController::index();
    }
    if ($method === 'POST' && $path === '/cart') {
        CartController::add();
    }
    if (($method === 'PATCH' || $method === 'PUT') && preg_match('#^/cart/(\d+)$#', $path, $m)) {
        CartController::update((int) $m[1]);
    }
    if ($method === 'DELETE' && preg_match('#^/cart/(\d+)$#', $path, $m)) {
        CartController::remove((int) $m[1]);
    }
    if ($method === 'DELETE' && $path === '/cart') {
        CartController::clear();
    }

    // Wishlist endpoints
    if ($method === 'GET' && $path === '/wishlist') {
        WishlistController::index();
    }
    if ($method === 'POST' && $path === '/wishlist/toggle') {
        WishlistController::toggle();
    }

    // Auth endpoints
    if ($method === 'GET' && $path === '/auth/me') {
        AuthController::me();
    }
    if ($method === 'POST' && $path === '/auth/register') {
        AuthController::register();
    }
    if ($method === 'POST' && $path === '/auth/login') {
        AuthController::login();
    }
    if ($method === 'POST' && $path === '/auth/logout') {
        AuthController::logout();
    }

    // Newsletter
    if ($method === 'POST' && $path === '/newsletter') {
        AuthController::subscribeNewsletter();
    }

    // Orders & Checkout
    if ($method === 'GET' && $path === '/orders') {
        OrderController::index();
    }
    if ($method === 'GET' && preg_match('#^/orders/([A-Za-z0-9-]+)$#', $path, $m)) {
        OrderController::track($m[1]);
    }
    if ($method === 'POST' && $path === '/orders') {
        OrderController::checkout();
    }

    // Admin endpoints
    if ($method === 'GET' && $path === '/admin/overview') {
        AdminController::overview();
    }
    if ($method === 'POST' && $path === '/admin/products') {
        AdminController::createProduct();
    }
    if (($method === 'POST' || $method === 'PATCH' || $method === 'PUT') && preg_match('#^/admin/products/(\d+)$#', $path, $m)) {
        AdminController::updateProduct((int) $m[1]);
    }
    if ($method === 'DELETE' && preg_match('#^/admin/products/(\d+)$#', $path, $m)) {
        AdminController::deleteProduct((int) $m[1]);
    }
    if ($method === 'POST' && $path === '/admin/looks') {
        AdminController::createLook();
    }
    if (($method === 'POST' || $method === 'PATCH' || $method === 'PUT') && preg_match('#^/admin/looks/(\d+)$#', $path, $m)) {
        AdminController::updateLook((int) $m[1]);
    }
    if ($method === 'DELETE' && preg_match('#^/admin/looks/(\d+)$#', $path, $m)) {
        AdminController::deleteLook((int) $m[1]);
    }
    if (($method === 'POST' || $method === 'PUT') && preg_match('#^/admin/looks/(\d+)/products$#', $path, $m)) {
        AdminController::syncLookProducts((int) $m[1]);
    }
    if (($method === 'PATCH' || $method === 'PUT' || $method === 'POST') && preg_match('#^/admin/orders/(\d+)/status$#', $path, $m)) {
        AdminController::updateOrderStatus((int) $m[1]);
    }

    // Health check
    if ($method === 'GET' && $path === '/health') {
        Response::json([
            'ok' => true,
            'service' => 'Tebeb Design PHP API',
            'php_version' => PHP_VERSION,
            'timestamp' => date(DATE_ATOM),
        ]);
    }

    Response::error("Endpoint not found: {$method} /api{$path}", 404);
} catch (\Throwable $e) {
    $isDev = (\Tebeb\Config\Database::env('APP_ENV', 'development') === 'development');
    Response::error(
        $isDev ? $e->getMessage() : 'Internal server error.',
        500
    );
}
