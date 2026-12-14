<?php

declare(strict_types=1);

namespace SiteLog\Controllers;

use SiteLog\Helpers\Response;
use SiteLog\Middleware\AuthMiddleware;

class CrewController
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

    public static function index(): void
    {
        $authUser = AuthMiddleware::authenticate();
        AuthMiddleware::requireRole($authUser, ['SUPERVISOR']);

        $search = trim((string) ($_GET['search'] ?? ''));
        $pdo = getDbConnection();

        $conditions = ["u.role = 'CREW'"];
        $params = [];

        if ($search !== '') {
            $conditions[] = 'LOWER(u.name) LIKE :q';
            $params['q'] = '%' . strtolower($search) . '%';
        }

        $whereSql = implode(' AND ', $conditions);
        $sql = "SELECT
                    u.id,
                    u.name,
                    u.email,
                    u.role,
                    u.specialization,
                    u.created_at,
                    COALESCE(SUM(CASE WHEN t.id IS NOT NULL AND t.status != 'Completed' THEN 1 ELSE 0 END), 0) AS active_task_count
                FROM Users u
                LEFT JOIN ProjectTasks t ON t.assignee_id = u.id
                WHERE {$whereSql}
                GROUP BY u.id, u.name, u.email, u.role, u.specialization, u.created_at
                ORDER BY u.name ASC";

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll();

        $crews = [];
        foreach ($rows as $row) {
            $crews[] = [
                'id' => (int) $row['id'],
                'name' => (string) $row['name'],
                'email' => (string) $row['email'],
                'role' => (string) $row['role'],
                'specialization' => (string) $row['specialization'],
                'active_task_count' => (int) ($row['active_task_count'] ?? 0),
                'created_at' => (string) $row['created_at'],
            ];
        }

        Response::success($crews, 'Daftar Crew berhasil diambil', 200);
    }

    public static function updateSpecialization(int $crewId): void
    {
        $authUser = AuthMiddleware::authenticate();
        AuthMiddleware::requireRole($authUser, ['SUPERVISOR']);

        $pdo = getDbConnection();
        $stmt = $pdo->prepare(
            'SELECT id, name, email, role, specialization FROM Users WHERE id = :id LIMIT 1'
        );
        $stmt->execute(['id' => $crewId]);
        $user = $stmt->fetch();

        if (!$user) {
            Response::error('Akun Crew tidak ditemukan', 404);
        }

        if ($user['role'] !== 'CREW') {
            Response::error('Validasi gagal', 422, [
                'crew_id' => 'Hanya spesialisasi akun berperan Crew yang dapat diubah',
            ]);
        }

        $input = self::getJsonInput();
        $specialization = isset($input['specialization']) && is_string($input['specialization'])
            ? trim($input['specialization'])
            : '';

        if (!in_array($specialization, self::VALID_SPECIALIZATIONS, true)) {
            Response::error('Validasi gagal', 422, [
                'specialization' => 'Spesialisasi harus Struktur Fisik, K3 Safety, atau Umum/Logistik',
            ]);
        }

        $updateStmt = $pdo->prepare('UPDATE Users SET specialization = :specialization WHERE id = :id');
        $updateStmt->execute([
            'specialization' => $specialization,
            'id' => $crewId,
        ]);

        Response::success([
            'id' => (int) $user['id'],
            'name' => (string) $user['name'],
            'email' => (string) $user['email'],
            'role' => (string) $user['role'],
            'specialization' => $specialization,
        ], 'Spesialisasi Crew berhasil diperbarui', 200);
    }

    public static function assignPic(int $taskId): void
    {
        $authUser = AuthMiddleware::authenticate();
        AuthMiddleware::requireRole($authUser, ['SUPERVISOR']);

        $pdo = getDbConnection();
        $taskStmt = $pdo->prepare(
            'SELECT id, project_id, title, status FROM ProjectTasks WHERE id = :id LIMIT 1'
        );
        $taskStmt->execute(['id' => $taskId]);
        $task = $taskStmt->fetch();

        if (!$task) {
            Response::error('Task tidak ditemukan', 404);
        }

        $input = self::getJsonInput();
        $assigneeId = isset($input['assignee_id']) ? (int) $input['assignee_id'] : 0;

        if ($assigneeId <= 0) {
            Response::error('Validasi gagal', 422, [
                'assignee_id' => 'ID Crew PIC wajib diisi',
            ]);
        }

        $crewStmt = $pdo->prepare(
            'SELECT id, name, email, role, specialization FROM Users WHERE id = :id LIMIT 1'
        );
        $crewStmt->execute(['id' => $assigneeId]);
        $crew = $crewStmt->fetch();

        if (!$crew) {
            Response::error('Akun Crew tidak ditemukan', 404);
        }

        if ($crew['role'] !== 'CREW') {
            Response::error('Validasi gagal', 422, [
                'assignee_id' => 'PIC harus merupakan akun berperan Crew',
            ]);
        }

        $updateStmt = $pdo->prepare('UPDATE ProjectTasks SET assignee_id = :assignee_id WHERE id = :id');
        $updateStmt->execute([
            'assignee_id' => $assigneeId,
            'id' => $taskId,
        ]);

        Response::success([
            'task_id' => (int) $task['id'],
            'project_id' => (int) $task['project_id'],
            'title' => (string) $task['title'],
            'assignee_id' => (int) $crew['id'],
            'assignee_name' => (string) $crew['name'],
            'assignee_specialization' => (string) $crew['specialization'],
        ], 'PIC task berhasil ditetapkan', 200);
    }

    public static function unassignPic(int $taskId): void
    {
        $authUser = AuthMiddleware::authenticate();
        AuthMiddleware::requireRole($authUser, ['SUPERVISOR']);

        $pdo = getDbConnection();
        $taskStmt = $pdo->prepare('SELECT id, project_id, title FROM ProjectTasks WHERE id = :id LIMIT 1');
        $taskStmt->execute(['id' => $taskId]);
        $task = $taskStmt->fetch();

        if (!$task) {
            Response::error('Task tidak ditemukan', 404);
        }

        $updateStmt = $pdo->prepare('UPDATE ProjectTasks SET assignee_id = NULL WHERE id = :id');
        $updateStmt->execute(['id' => $taskId]);

        Response::success([
            'task_id' => (int) $task['id'],
            'project_id' => (int) $task['project_id'],
            'title' => (string) $task['title'],
            'assignee_id' => null,
            'assignee_name' => null,
        ], 'Penugasan PIC berhasil dicopot', 200);
    }
}
