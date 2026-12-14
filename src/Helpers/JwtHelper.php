<?php

declare(strict_types=1);

namespace SiteLog\Helpers;

use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use RuntimeException;

class JwtHelper
{
    public const ACCESS_TOKEN_TTL = 900;      // 15 menit
    public const REFRESH_TOKEN_TTL = 604800;  // 7 hari
    private const ALGO = 'HS256';

    private static function getSecret(): string
    {
        $secret = $_ENV['JWT_SECRET'] ?? getenv('JWT_SECRET');
        if (!is_string($secret) || trim($secret) === '') {
            throw new RuntimeException('JWT_SECRET belum dikonfigurasi pada berkas .env');
        }
        return $secret;
    }

    public static function generateAccessToken(array $user): string
    {
        $now = time();
        $payload = [
            'iss' => 'sitelog-api',
            'sub' => (int) $user['id'],
            'role' => (string) $user['role'],
            'email' => (string) $user['email'],
            'name' => (string) $user['name'],
            'type' => 'access',
            'iat' => $now,
            'exp' => $now + self::ACCESS_TOKEN_TTL,
        ];

        return JWT::encode($payload, self::getSecret(), self::ALGO);
    }

    public static function generateRefreshToken(int $userId): string
    {
        $now = time();
        $payload = [
            'iss' => 'sitelog-api',
            'sub' => $userId,
            'jti' => bin2hex(random_bytes(16)),
            'type' => 'refresh',
            'iat' => $now,
            'exp' => $now + self::REFRESH_TOKEN_TTL,
        ];

        return JWT::encode($payload, self::getSecret(), self::ALGO);
    }

    public static function decodeToken(string $token): array
    {
        $decoded = JWT::decode($token, new Key(self::getSecret(), self::ALGO));
        return (array) $decoded;
    }

    public static function hashRefreshToken(string $refreshToken): string
    {
        return hash('sha256', $refreshToken);
    }
}
