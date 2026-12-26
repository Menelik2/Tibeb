<?php
declare(strict_types=1);

// Router for PHP built-in development server:
//   php -S 0.0.0.0:8000 -t public public/router.php

$uriPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$publicRoot = realpath(__DIR__) ?: __DIR__;
$candidate = realpath(__DIR__ . $uriPath);

// Serve existing static assets strictly inside public/
if ($uriPath !== '/' && $candidate !== false && str_starts_with($candidate, $publicRoot . DIRECTORY_SEPARATOR) && is_file($candidate) && !str_ends_with($candidate, '.php')) {
    return false;
}

// Route API requests
if (str_starts_with($uriPath, '/api')) {
    require __DIR__ . '/api/index.php';
    return true;
}

// Route Admin page
if ($uriPath === '/admin' || $uriPath === '/admin.php') {
    require __DIR__ . '/admin.php';
    return true;
}

// Default storefront entry
require __DIR__ . '/index.php';
return true;
