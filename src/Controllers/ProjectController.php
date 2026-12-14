<?php

declare(strict_types=1);

namespace SiteLog\Controllers;

use DateTime;
use SiteLog\Helpers\Response;
use SiteLog\Middleware\AuthMiddleware;
use SiteLog\Services\ProgressService;

class ProjectController
{
    private const VALID_STATUSES = [
        'Planning',
        'Ongoing',
        'Completed',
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

    private static function isValidDate(string $date): bool
    {
        $dt = DateTime::createFromFormat('Y-m-d', $date);
        return $dt !== false && $dt->format('Y-m-d') === $date;
    }

    private static function formatProjectRow(array $row): array
    {
        return [
            'id' => (int) $row['id'],
            'name' => (string) $row['name'],
            'client' => $row['client'] !== null ? (string) $row['client'] : null,
            'location' => $row['location'] !== null ? (string) $row['location'] : null,
            'start_date' => (string) $row['start_date'],
            'target_end_date' => (string) $row['target_end_date'],
            'status' => (string) $row['status'],
            'progress_percent' => (float) $row['progress_percent'],
            'total_tasks_count' => (int) ($row['total_tasks_count'] ?? 0),
            'completed_tasks_count' => (int) ($row['completed_tasks_count'] ?? 0),
            'created_by' => (int) $row['created_by'],
            'created_by_name' => isset($row['created_by_name']) ? (string) $row['created_by_name'] : null,
            'created_at' => (string) $row['created_at'],
        ];
    }

    private static function fetchProjectSummaryById(int $id): ?array
    {
        $pdo = getDbConnection();
        $stmt = $pdo->prepare(
            "SELECT
                p.id,
                p.name,
                p.client,
                p.location,
                p.start_date,
                p.target_end_date,
                p.status,
                p.progress_percent,
                p.created_by,
                u.name AS created_by_name,
                p.created_at,
                (SELECT COUNT(*) FROM ProjectTasks t1 WHERE t1.project_id = p.id) AS total_tasks_count,
                (SELECT COUNT(*) FROM ProjectTasks t2 WHERE t2.project_id = p.id AND t2.status = 'Completed') AS completed_tasks_count
             FROM Projects p
             INNER JOIN Users u ON u.id = p.created_by
             WHERE p.id = :id
             LIMIT 1"
        );
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        return $row ? self::formatProjectRow($row) : null;
    }

    public static function index(): void
    {
        $authUser = AuthMiddleware::authenticate();
        $search = trim((string) ($_GET['search'] ?? ''));

        $pdo = getDbConnection();
        $conditions = [];
        $params = [];

        if ($authUser['role'] === 'CREW') {
            $conditions[] = 'EXISTS (SELECT 1 FROM ProjectTasks tc WHERE tc.project_id = p.id AND tc.assignee_id = :crew_id)';
            $params['crew_id'] = $authUser['id'];
        }

        if ($search !== '') {
            $like = '%' . strtolower($search) . '%';
            $conditions[] = "(LOWER(p.name) LIKE :q1 OR LOWER(COALESCE(p.client, '')) LIKE :q2)";
            $params['q1'] = $like;
            $params['q2'] = $like;
        }

        $whereSql = !empty($conditions) ? ('WHERE ' . implode(' AND ', $conditions)) : '';

        $sql = "SELECT
                    p.id,
                    p.name,
                    p.client,
                    p.location,
                    p.start_date,
                    p.target_end_date,
                    p.status,
                    p.progress_percent,
                    p.created_by,
                    u.name AS created_by_name,
                    p.created_at,
                    (SELECT COUNT(*) FROM ProjectTasks t1 WHERE t1.project_id = p.id) AS total_tasks_count,
                    (SELECT COUNT(*) FROM ProjectTasks t2 WHERE t2.project_id = p.id AND t2.status = 'Completed') AS completed_tasks_count
                FROM Projects p
                INNER JOIN Users u ON u.id = p.created_by
                {$whereSql}
                ORDER BY p.created_at DESC, p.id DESC";

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll();

        $projects = array_map([self::class, 'formatProjectRow'], $rows);

        Response::success($projects, 'Daftar proyek berhasil diambil', 200);
    }

    public static function show(int $id): void
    {
        $authUser = AuthMiddleware::authenticate();
        $project = self::fetchProjectSummaryById($id);

        if ($project === null) {
            Response::error('Proyek tidak ditemukan', 404);
        }

        $pdo = getDbConnection();

        if ($authUser['role'] === 'CREW') {
            $checkStmt = $pdo->prepare(
                'SELECT COUNT(*) FROM ProjectTasks WHERE project_id = :project_id AND assignee_id = :crew_id'
            );
            $checkStmt->execute([
                'project_id' => $id,
                'crew_id' => $authUser['id'],
            ]);
            if ((int) $checkStmt->fetchColumn() === 0) {
                Response::error('Anda tidak memiliki akses ke proyek ini', 403);
            }
        }

        $taskSql = "SELECT
                        t.id,
                        t.project_id,
                        t.title,
                        t.description,
                        t.category,
                        t.due_date,
                        t.status,
                        t.assignee_id,
                        u.name AS assignee_name,
                        u.specialization AS assignee_specialization,
                        t.created_at,
                        (SELECT COUNT(*) FROM Documentations d WHERE d.task_id = t.id) AS documentation_count
                    FROM ProjectTasks t
                    LEFT JOIN Users u ON u.id = t.assignee_id
                    WHERE t.project_id = :project_id";
        $taskParams = ['project_id' => $id];

        if ($authUser['role'] === 'CREW') {
            $taskSql .= ' AND t.assignee_id = :crew_id';
            $taskParams['crew_id'] = $authUser['id'];
        }

        $taskSql .= ' ORDER BY t.created_at DESC, t.id DESC';

        $taskStmt = $pdo->prepare($taskSql);
        $taskStmt->execute($taskParams);
        $taskRows = $taskStmt->fetchAll();

        $tasks = [];
        foreach ($taskRows as $t) {
            $tasks[] = [
                'id' => (int) $t['id'],
                'project_id' => (int) $t['project_id'],
                'title' => (string) $t['title'],
                'description' => $t['description'] !== null ? (string) $t['description'] : null,
                'category' => (string) $t['category'],
                'due_date' => $t['due_date'] !== null ? (string) $t['due_date'] : null,
                'status' => (string) $t['status'],
                'assignee_id' => $t['assignee_id'] !== null ? (int) $t['assignee_id'] : null,
                'assignee_name' => $t['assignee_name'] !== null ? (string) $t['assignee_name'] : null,
                'assignee_specialization' => $t['assignee_specialization'] !== null ? (string) $t['assignee_specialization'] : null,
                'documentation_count' => (int) ($t['documentation_count'] ?? 0),
                'created_at' => (string) $t['created_at'],
            ];
        }

        $project['tasks'] = $tasks;

        Response::success($project, 'Detail proyek berhasil diambil', 200);
    }

    private static function validateProjectInput(array $input): array
    {
        $name = isset($input['name']) && is_string($input['name']) ? trim($input['name']) : '';
        $client = isset($input['client']) && is_string($input['client']) ? trim($input['client']) : null;
        $location = isset($input['location']) && is_string($input['location']) ? trim($input['location']) : null;
        $startDate = isset($input['start_date']) && is_string($input['start_date']) ? trim($input['start_date']) : '';
        $targetEndDate = isset($input['target_end_date']) && is_string($input['target_end_date']) ? trim($input['target_end_date']) : '';
        $status = isset($input['status']) && is_string($input['status']) && trim($input['status']) !== ''
            ? trim($input['status'])
            : 'Planning';

        if ($client === '') {
            $client = null;
        }
        if ($location === '') {
            $location = null;
        }

        $errors = [];

        if ($name === '') {
            $errors['name'] = 'Nama proyek wajib diisi';
        } elseif (mb_strlen($name) > 150) {
            $errors['name'] = 'Nama proyek maksimal 150 karakter';
        }

        if ($client !== null && mb_strlen($client) > 150) {
            $errors['client'] = 'Nama klien maksimal 150 karakter';
        }

        if ($location !== null && mb_strlen($location) > 200) {
            $errors['location'] = 'Lokasi maksimal 200 karakter';
        }

        $startValid = false;
        if ($startDate === '') {
            $errors['start_date'] = 'Tanggal mulai wajib diisi';
        } elseif (!self::isValidDate($startDate)) {
            $errors['start_date'] = 'Format tanggal mulai harus YYYY-MM-DD';
        } else {
            $startValid = true;
        }

        $endValid = false;
        if ($targetEndDate === '') {
            $errors['target_end_date'] = 'Tanggal target selesai wajib diisi';
        } elseif (!self::isValidDate($targetEndDate)) {
            $errors['target_end_date'] = 'Format tanggal target selesai harus YYYY-MM-DD';
        } else {
            $endValid = true;
        }

        if ($startValid && $endValid && $targetEndDate < $startDate) {
            $errors['target_end_date'] = 'Tanggal target selesai tidak boleh sebelum tanggal mulai';
        }

        if (!in_array($status, self::VALID_STATUSES, true)) {
            $errors['status'] = 'Status proyek harus Planning, Ongoing, atau Completed';
        }

        return [
            'errors' => $errors,
            'data' => [
                'name' => $name,
                'client' => $client,
                'location' => $location,
                'start_date' => $startDate,
                'target_end_date' => $targetEndDate,
                'status' => $status,
            ],
        ];
    }

    public static function store(): void
    {
        $authUser = AuthMiddleware::authenticate();
        AuthMiddleware::requireRole($authUser, ['SUPERVISOR']);

        $validated = self::validateProjectInput(self::getJsonInput());
        if (!empty($validated['errors'])) {
            Response::error('Validasi gagal', 422, $validated['errors']);
        }

        $data = $validated['data'];
        $pdo = getDbConnection();
        $stmt = $pdo->prepare(
            'INSERT INTO Projects (name, client, location, start_date, target_end_date, status, progress_percent, created_by)
             VALUES (:name, :client, :location, :start_date, :target_end_date, :status, 0.00, :created_by)'
        );
        $stmt->execute([
            'name' => $data['name'],
            'client' => $data['client'],
            'location' => $data['location'],
            'start_date' => $data['start_date'],
            'target_end_date' => $data['target_end_date'],
            'status' => $data['status'],
            'created_by' => $authUser['id'],
        ]);

        $newId = (int) $pdo->lastInsertId();
        $project = self::fetchProjectSummaryById($newId);

        Response::success($project, 'Proyek berhasil ditambahkan', 201);
    }

    public static function update(int $id): void
    {
        $authUser = AuthMiddleware::authenticate();
        AuthMiddleware::requireRole($authUser, ['SUPERVISOR']);

        $existing = self::fetchProjectSummaryById($id);
        if ($existing === null) {
            Response::error('Proyek tidak ditemukan', 404);
        }

        $input = self::getJsonInput();
        // Gunakan nilai lama sebagai bawaan bila status tidak dikirim
        if (!isset($input['status']) || trim((string) $input['status']) === '') {
            $input['status'] = $existing['status'];
        }

        $validated = self::validateProjectInput($input);
        if (!empty($validated['errors'])) {
            Response::error('Validasi gagal', 422, $validated['errors']);
        }

        $data = $validated['data'];
        $pdo = getDbConnection();
        $stmt = $pdo->prepare(
            'UPDATE Projects
             SET name = :name,
                 client = :client,
                 location = :location,
                 start_date = :start_date,
                 target_end_date = :target_end_date,
                 status = :status
             WHERE id = :id'
        );
        $stmt->execute([
            'name' => $data['name'],
            'client' => $data['client'],
            'location' => $data['location'],
            'start_date' => $data['start_date'],
            'target_end_date' => $data['target_end_date'],
            'status' => $data['status'],
            'id' => $id,
        ]);

        $updated = self::fetchProjectSummaryById($id);
        Response::success($updated, 'Proyek berhasil diperbarui', 200);
    }

    public static function destroy(int $id): void
    {
        $authUser = AuthMiddleware::authenticate();
        AuthMiddleware::requireRole($authUser, ['SUPERVISOR']);

        $pdo = getDbConnection();
        $checkStmt = $pdo->prepare('SELECT id FROM Projects WHERE id = :id LIMIT 1');
        $checkStmt->execute(['id' => $id]);
        if (!$checkStmt->fetch()) {
            Response::error('Proyek tidak ditemukan', 404);
        }

        $photoStmt = $pdo->prepare(
            'SELECT d.photo_path
             FROM Documentations d
             INNER JOIN ProjectTasks t ON t.id = d.task_id
             WHERE t.project_id = :project_id'
        );
        $photoStmt->execute(['project_id' => $id]);
        $photoPaths = $photoStmt->fetchAll(\PDO::FETCH_COLUMN);

        $delStmt = $pdo->prepare('DELETE FROM Projects WHERE id = :id');
        $delStmt->execute(['id' => $id]);

        ProgressService::deletePhysicalUploadFiles($photoPaths);

        Response::success(null, 'Proyek beserta task dan dokumentasi terkait berhasil dihapus', 200);
    }
}
