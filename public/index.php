<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/vendor/autoload.php';
require_once dirname(__DIR__) . '/config/env.php';
require_once dirname(__DIR__) . '/config/database.php';

use SiteLog\Controllers\AuthController;
use SiteLog\Controllers\CrewController;
use SiteLog\Controllers\DocumentationController;
use SiteLog\Controllers\ProjectController;
use SiteLog\Controllers\TaskController;
use SiteLog\Controllers\VerificationController;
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

try {
    if ($method === 'GET' && $path === '/api/health') {
        $pdo = getDbConnection();
        $pdo->query('SELECT 1')->fetchColumn();
        Response::success([
            'service' => 'SiteLog REST API',
            'php_version' => PHP_VERSION,
            'timezone' => date_default_timezone_get(),
            'database' => 'connected',
        ], 'SiteLog API aktif', 200);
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

    // Modul 2: Manajemen Proyek Konstruksi (PRJ - CRUDS 1)
    if ($method === 'GET' && $path === '/api/projects') {
        ProjectController::index();
    }

    if ($method === 'POST' && $path === '/api/projects') {
        ProjectController::store();
    }

    if (preg_match('#^/api/projects/(\d+)$#', $path, $matches) === 1) {
        $projectId = (int) $matches[1];
        if ($method === 'GET') {
            ProjectController::show($projectId);
        }
        if ($method === 'PUT') {
            ProjectController::update($projectId);
        }
        if ($method === 'DELETE') {
            ProjectController::destroy($projectId);
        }
    }

    // Modul 3: Manajemen Item Pekerjaan / WBS (WBS - CRUDS 2)
    if (preg_match('#^/api/projects/(\d+)/tasks$#', $path, $matches) === 1) {
        $projectId = (int) $matches[1];
        if ($method === 'GET') {
            TaskController::indexByProject($projectId);
        }
        if ($method === 'POST') {
            TaskController::store($projectId);
        }
    }

    if (preg_match('#^/api/tasks/(\d+)$#', $path, $matches) === 1) {
        $taskId = (int) $matches[1];
        if ($method === 'PUT') {
            TaskController::update($taskId);
        }
        if ($method === 'DELETE') {
            TaskController::destroy($taskId);
        }
    }

    // Modul 4: Penugasan dan Manajemen Tim Lapangan (ASG - CRUDS 3)
    if ($method === 'GET' && $path === '/api/crew') {
        CrewController::index();
    }

    if (preg_match('#^/api/crew/(\d+)$#', $path, $matches) === 1 && $method === 'PUT') {
        CrewController::updateSpecialization((int) $matches[1]);
    }

    if (preg_match('#^/api/tasks/(\d+)/assignee$#', $path, $matches) === 1) {
        $taskId = (int) $matches[1];
        if ($method === 'PUT') {
            CrewController::assignPic($taskId);
        }
        if ($method === 'DELETE') {
            CrewController::unassignPic($taskId);
        }
    }

    // Modul 5: Dokumentasi Foto dan Bukti Kerja Lapangan (DOC - CRUDS 4)
    if (preg_match('#^/api/tasks/(\d+)/documentations$#', $path, $matches) === 1) {
        $taskId = (int) $matches[1];
        if ($method === 'GET') {
            DocumentationController::indexByTask($taskId);
        }
        if ($method === 'POST') {
            DocumentationController::store($taskId);
        }
    }

    if (preg_match('#^/api/documentations/(\d+)$#', $path, $matches) === 1) {
        $docId = (int) $matches[1];
        if ($method === 'PUT') {
            DocumentationController::update($docId);
        }
        if ($method === 'DELETE') {
            DocumentationController::destroy($docId);
        }
    }

    if ($method === 'GET' && preg_match('#^/api/uploads/([^/]+)$#', $path, $matches) === 1) {
        DocumentationController::serveUpload(urldecode($matches[1]));
    }

    // Modul 6: Verifikasi Mutu, Catatan Evaluasi & Rekap Laporan (APR - CRUDS 5)
    if ($method === 'GET' && $path === '/api/documentations') {
        VerificationController::index();
    }

    if (preg_match('#^/api/documentations/(\d+)/review$#', $path, $matches) === 1) {
        $docId = (int) $matches[1];
        if ($method === 'PUT') {
            VerificationController::review($docId);
        }
        if ($method === 'DELETE') {
            VerificationController::deleteReview($docId);
        }
    }

    if ($method === 'GET' && preg_match('#^/api/projects/(\d+)/report$#', $path, $matches) === 1) {
        VerificationController::projectReport((int) $matches[1]);
    }

    Response::error('Endpoint tidak ditemukan', 404);
} catch (Throwable $e) {
    Response::error('Terjadi kesalahan pada server', 500);
}
