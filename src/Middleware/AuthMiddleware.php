<?php

declare(strict_types=1);

namespace SiteLog\Middleware;

use SiteLog\Helpers\JwtHelper;
use SiteLog\Helpers\Response;
use Throwable;

class AuthMiddleware
{
    public static function getBearerToken(): ?string
    {
        $header = $_SERVER['HTTP_AUTHORIZATION']
            ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION']
            ?? null;

        if ($header === null && function_exists('getallheaders')) {
            $headers = getallheaders();
            if (is_array($headers)) {
                foreach ($headers as $key => $value) {
                    if (strcasecmp((string) $key, 'Authorization') === 0) {
                        $header = (string) $value;
                        break;
                    }
                }
            }
        }

        if (!is_string($header) || trim($header) === '') {
            return null;
        }

        if (preg_match('/^Bearer\s+(.+)$/i', trim($header), $matches) === 1) {
            return trim($matches[1]);
        }

        return null;
    }

    public static function authenticate(): array
    {
        $token = self::getBearerToken();
        if ($token === null || $token === '') {
            Response::error('Token autentikasi tidak ditemukan', 401);
        }

        try {
            $payload = JwtHelper::decodeToken($token);
        } catch (Throwable $e) {
            Response::error('Token tidak valid atau sudah kedaluwarsa', 401);
        }

        if (($payload['type'] ?? '') !== 'access' || empty($payload['sub'])) {
            Response::error('Token tidak valid atau sudah kedaluwarsa', 401);
        }

        $pdo = getDbConnection();
        $stmt = $pdo->prepare(
            'SELECT id, name, email, role, specialization FROM Users WHERE id = :id LIMIT 1'
        );
        $stmt->execute(['id' => (int) $payload['sub']]);
        $user = $stmt->fetch();

        if (!$user) {
            Response::error('Pengguna tidak ditemukan atau sesi tidak valid', 401);
        }

        return [
            'id' => (int) $user['id'],
            'name' => (string) $user['name'],
            'email' => (string) $user['email'],
            'role' => (string) $user['role'],
            'specialization' => (string) $user['specialization'],
        ];
    }

    public static function requireRole(array $authUser, array $allowedRoles): void
    {
        $role = (string) ($authUser['role'] ?? '');
        if (!in_array($role, $allowedRoles, true)) {
            Response::error('Anda tidak memiliki hak akses untuk fitur ini', 403);
        }
    }
}
