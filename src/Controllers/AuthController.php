<?php

declare(strict_types=1);

namespace SiteLog\Controllers;

use SiteLog\Helpers\JwtHelper;
use SiteLog\Helpers\Response;
use SiteLog\Middleware\AuthMiddleware;
use Throwable;

class AuthController
{
    private const VALID_SPECIALIZATIONS = [
        'Struktur Fisik',
        'K3 Safety',
        'Umum/Logistik',
    ];

    private static function getJsonInput(): array
    {
        $raw = file_get_contents('php://input');
        if ($raw === false || trim($raw) === '') {
            return [];
        }

        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : [];
    }

    public static function register(): void
    {
        $input = self::getJsonInput();

        $name = isset($input['name']) && is_string($input['name']) ? trim($input['name']) : '';
        $email = isset($input['email']) && is_string($input['email']) ? strtolower(trim($input['email'])) : '';
        $password = isset($input['password']) && is_string($input['password']) ? $input['password'] : '';
        $specialization = isset($input['specialization']) && is_string($input['specialization']) && trim($input['specialization']) !== ''
            ? trim($input['specialization'])
            : 'Umum/Logistik';

        $errors = [];

        if ($name === '') {
            $errors['name'] = 'Nama wajib diisi';
        } elseif (mb_strlen($name) > 100) {
            $errors['name'] = 'Nama maksimal 100 karakter';
        }

        if ($email === '') {
            $errors['email'] = 'Email wajib diisi';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = 'Format email tidak valid';
        } elseif (mb_strlen($email) > 150) {
            $errors['email'] = 'Email maksimal 150 karakter';
        }

        if ($password === '') {
            $errors['password'] = 'Kata sandi wajib diisi';
        } elseif (strlen($password) < 8) {
            $errors['password'] = 'Kata sandi minimal 8 karakter';
        }

        if (!in_array($specialization, self::VALID_SPECIALIZATIONS, true)) {
            $errors['specialization'] = 'Spesialisasi harus Struktur Fisik, K3 Safety, atau Umum/Logistik';
        }

        if (!empty($errors)) {
            Response::error('Validasi gagal', 422, $errors);
        }

        $pdo = getDbConnection();

        $checkStmt = $pdo->prepare('SELECT id FROM Users WHERE email = :email LIMIT 1');
        $checkStmt->execute(['email' => $email]);
        if ($checkStmt->fetch()) {
            Response::error('Validasi gagal', 422, [
                'email' => 'Email sudah terdaftar',
            ]);
        }

        $passwordHash = password_hash($password, PASSWORD_BCRYPT);

        // Registrasi publik selalu menghasilkan peran CREW (REQ-AUTH-03)
        $insertStmt = $pdo->prepare(
            'INSERT INTO Users (name, email, password_hash, role, specialization)
             VALUES (:name, :email, :password_hash, :role, :specialization)'
        );
        $insertStmt->execute([
            'name' => $name,
            'email' => $email,
            'password_hash' => $passwordHash,
            'role' => 'CREW',
            'specialization' => $specialization,
        ]);

        $newId = (int) $pdo->lastInsertId();

        Response::success([
            'user' => [
                'id' => $newId,
                'name' => $name,
                'email' => $email,
                'role' => 'CREW',
                'specialization' => $specialization,
            ],
        ], 'Registrasi berhasil', 201);
    }

    public static function login(): void
    {
        $input = self::getJsonInput();

        $email = isset($input['email']) && is_string($input['email']) ? strtolower(trim($input['email'])) : '';
        $password = isset($input['password']) && is_string($input['password']) ? $input['password'] : '';

        $errors = [];
        if ($email === '') {
            $errors['email'] = 'Email wajib diisi';
        }
        if ($password === '') {
            $errors['password'] = 'Kata sandi wajib diisi';
        }

        if (!empty($errors)) {
            Response::error('Validasi gagal', 422, $errors);
        }

        $pdo = getDbConnection();
        $stmt = $pdo->prepare(
            'SELECT id, name, email, password_hash, role, specialization
             FROM Users
             WHERE email = :email
             LIMIT 1'
        );
        $stmt->execute(['email' => $email]);
        $user = $stmt->fetch();

        if (!$user || !password_verify($password, (string) $user['password_hash'])) {
            Response::error('Email atau kata sandi salah', 401);
        }

        $userId = (int) $user['id'];
        $accessToken = JwtHelper::generateAccessToken($user);
        $refreshToken = JwtHelper::generateRefreshToken($userId);
        $refreshHash = JwtHelper::hashRefreshToken($refreshToken);

        // Satu sesi aktif per akun: login baru mengganti hash refresh_token lama (REQ-AUTH-11)
        $updateStmt = $pdo->prepare('UPDATE Users SET refresh_token = :refresh_token WHERE id = :id');
        $updateStmt->execute([
            'refresh_token' => $refreshHash,
            'id' => $userId,
        ]);

        Response::success([
            'access_token' => $accessToken,
            'refresh_token' => $refreshToken,
            'expires_in' => JwtHelper::ACCESS_TOKEN_TTL,
            'user' => [
                'id' => $userId,
                'name' => (string) $user['name'],
                'email' => (string) $user['email'],
                'role' => (string) $user['role'],
                'specialization' => (string) $user['specialization'],
            ],
        ], 'Login berhasil', 200);
    }

    public static function refresh(): void
    {
        $input = self::getJsonInput();
        $refreshToken = isset($input['refresh_token']) && is_string($input['refresh_token'])
            ? trim($input['refresh_token'])
            : '';

        if ($refreshToken === '') {
            Response::error('Refresh token wajib diisi', 401);
        }

        try {
            $payload = JwtHelper::decodeToken($refreshToken);
        } catch (Throwable $e) {
            Response::error('Refresh token tidak valid atau sudah kedaluwarsa', 401);
        }

        if (($payload['type'] ?? '') !== 'refresh' || empty($payload['sub'])) {
            Response::error('Refresh token tidak valid', 401);
        }

        $userId = (int) $payload['sub'];
        $pdo = getDbConnection();
        $stmt = $pdo->prepare(
            'SELECT id, name, email, role, specialization, refresh_token
             FROM Users
             WHERE id = :id
             LIMIT 1'
        );
        $stmt->execute(['id' => $userId]);
        $user = $stmt->fetch();

        $storedHash = $user ? (string) ($user['refresh_token'] ?? '') : '';
        $incomingHash = JwtHelper::hashRefreshToken($refreshToken);

        if (!$user || $storedHash === '' || !hash_equals($storedHash, $incomingHash)) {
            Response::error('Refresh token tidak valid atau sesi telah berakhir', 401);
        }

        $newAccessToken = JwtHelper::generateAccessToken($user);
        $newRefreshToken = JwtHelper::generateRefreshToken($userId);
        $newRefreshHash = JwtHelper::hashRefreshToken($newRefreshToken);

        $updateStmt = $pdo->prepare('UPDATE Users SET refresh_token = :refresh_token WHERE id = :id');
        $updateStmt->execute([
            'refresh_token' => $newRefreshHash,
            'id' => $userId,
        ]);

        Response::success([
            'access_token' => $newAccessToken,
            'refresh_token' => $newRefreshToken,
            'expires_in' => JwtHelper::ACCESS_TOKEN_TTL,
        ], 'Token berhasil diperbarui', 200);
    }

    public static function logout(): void
    {
        $authUser = AuthMiddleware::authenticate();

        $pdo = getDbConnection();
        $stmt = $pdo->prepare('UPDATE Users SET refresh_token = NULL WHERE id = :id');
        $stmt->execute(['id' => $authUser['id']]);

        Response::success(null, 'Logout berhasil', 200);
    }
}
