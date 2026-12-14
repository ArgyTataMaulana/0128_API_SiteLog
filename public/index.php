<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/vendor/autoload.php';
require_once dirname(__DIR__) . '/config/env.php';
require_once dirname(__DIR__) . '/config/database.php';

use SiteLog\Controllers\AuthController;
use SiteLog\Helpers\Response;

header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'OPTIONS') {
    http_response_code(204);
    exit;
}

$rawPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$path = is_string($rawPath) ? rtrim($rawPath, '/') : '';
if ($path === '') {
    $path = '/';
}

if ($method === 'GET' && $path === '/api/health') {
    try {
        $pdo = getDbConnection();
        $pdo->query('SELECT 1')->fetchColumn();
        Response::success([
            'service' => 'SiteLog REST API',
            'version' => '1.0',
            'php_version' => PHP_VERSION,
            'timezone' => date_default_timezone_get(),
            'database' => 'connected',
        ], 'SiteLog API aktif', 200);
    } catch (Throwable $e) {
        Response::error('Koneksi database gagal', 500);
    }
}

// Modul 1: Autentikasi (AUTH)
if ($method === 'POST' && $path === '/api/auth/register') {
    AuthController::register();
}

if ($method === 'POST' && $path === '/api/auth/login') {
    AuthController::login();
}

if ($method === 'POST' && $path === '/api/auth/refresh') {
    AuthController::refresh();
}

if ($method === 'POST' && $path === '/api/auth/logout') {
    AuthController::logout();
}

Response::error('Endpoint tidak ditemukan', 404);
