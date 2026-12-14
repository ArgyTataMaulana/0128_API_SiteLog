<?php

declare(strict_types=1);

namespace SiteLog\Controllers;

use DateTime;
use SiteLog\Helpers\Response;
use SiteLog\Middleware\AuthMiddleware;
use SiteLog\Services\ProgressService;

class TaskController
{
    private const VALID_CATEGORIES = [
        'Struktur Fisik',
        'K3 Safety',
        'Umum/Logistik',
    ];

    private const MANUAL_STATUSES = [
        'Pending',
        'In Progress',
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

    private static function formatTaskRow(array $row): array
    {
        return [
            'id' => (int) $row['id'],
            'project_id' => (int) $row['project_id'],
            'title' => (string) $row['title'],
            'description' => $row['description'] !== null ? (string) $row['description'] : null,
            'category' => (string) $row['category'],
            'due_date' => $row['due_date'] !== null ? (string) $row['due_date'] : null,
            'status' => (string) $row['status'],
            'assignee_id' => $row['assignee_id'] !== null ? (int) $row['assignee_id'] : null,
            'assignee_name' => $row['assignee_name'] !== null ? (string) $row['assignee_name'] : null,
            'assignee_specialization' => $row['assignee_specialization'] !== null ? (string) $row['assignee_specialization'] : null,
            'documentation_count' => (int) ($row['documentation_count'] ?? 0),
            'created_at' => (string) $row['created_at'],
        ];
    }

    private static function fetchTaskById(int $taskId): ?array
    {
        $pdo = getDbConnection();
        $stmt = $pdo->prepare(
            "SELECT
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
             WHERE t.id = :id
             LIMIT 1"
        );
        $stmt->execute(['id' => $taskId]);
        $row = $stmt->fetch();

        return $row ? self::formatTaskRow($row) : null;
    }

    public static function indexByProject(int $projectId): void
    {
        $authUser = AuthMiddleware::authenticate();
        $pdo = getDbConnection();

        $projectCheck = $pdo->prepare('SELECT id FROM Projects WHERE id = :id LIMIT 1');
        $projectCheck->execute(['id' => $projectId]);
        if (!$projectCheck->fetch()) {
            Response::error('Proyek tidak ditemukan', 404);
        }

        if ($authUser['role'] === 'CREW') {
            $accessStmt = $pdo->prepare(
                'SELECT COUNT(*) FROM ProjectTasks WHERE project_id = :project_id AND assignee_id = :crew_id'
            );
            $accessStmt->execute([
                'project_id' => $projectId,
                'crew_id' => $authUser['id'],
            ]);
            if ((int) $accessStmt->fetchColumn() === 0) {
                Response::error('Anda tidak memiliki akses ke proyek ini', 403);
            }
        }

        $search = trim((string) ($_GET['search'] ?? ''));
        $category = trim((string) ($_GET['category'] ?? ''));

        if ($category !== '' && !in_array($category, self::VALID_CATEGORIES, true)) {
            Response::error('Validasi gagal', 422, [
                'category' => 'Kategori harus Struktur Fisik, K3 Safety, atau Umum/Logistik',
            ]);
        }

        $conditions = ['t.project_id = :project_id'];
        $params = ['project_id' => $projectId];

        if ($authUser['role'] === 'CREW') {
            $conditions[] = 't.assignee_id = :crew_id';
            $params['crew_id'] = $authUser['id'];
        }

        if ($search !== '') {
            $conditions[] = 'LOWER(t.title) LIKE :q';
            $params['q'] = '%' . strtolower($search) . '%';
        }

        if ($category !== '') {
            $conditions[] = 't.category = :category';
            $params['category'] = $category;
        }

        $whereSql = implode(' AND ', $conditions);
        $sql = "SELECT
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
                WHERE {$whereSql}
                ORDER BY t.created_at DESC, t.id DESC";

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll();

        $tasks = array_map([self::class, 'formatTaskRow'], $rows);
        Response::success($tasks, 'Daftar task berhasil diambil', 200);
    }

    public static function store(int $projectId): void
    {
        $authUser = AuthMiddleware::authenticate();
        AuthMiddleware::requireRole($authUser, ['SUPERVISOR']);

        $pdo = getDbConnection();
        $projectCheck = $pdo->prepare('SELECT id FROM Projects WHERE id = :id LIMIT 1');
        $projectCheck->execute(['id' => $projectId]);
        if (!$projectCheck->fetch()) {
            Response::error('Proyek tidak ditemukan', 404);
        }

        if ($authUser['role'] === 'CREW') {
            $accessStmt = $pdo->prepare(
                'SELECT COUNT(*) FROM ProjectTasks WHERE project_id = :project_id AND assignee_id = :crew_id'
            );
            $accessStmt->execute([
                'project_id' => $projectId,
                'crew_id' => $authUser['id'],
            ]);
            if ((int) $accessStmt->fetchColumn() === 0) {
                Response::error('Anda tidak memiliki akses ke proyek ini', 403);
            }
        }

        $input = self::getJsonInput();
        $title = isset($input['title']) && is_string($input['title']) ? trim($input['title']) : '';
        $description = isset($input['description']) && is_string($input['description']) ? trim($input['description']) : null;
        $category = isset($input['category']) && is_string($input['category']) ? trim($input['category']) : '';
        $dueDate = isset($input['due_date']) && is_string($input['due_date']) ? trim($input['due_date']) : null;
        $assigneeId = array_key_exists('assignee_id', $input) && $input['assignee_id'] !== null && $input['assignee_id'] !== ''
            ? (int) $input['assignee_id']
            : null;

        if ($description === '') {
            $description = null;
        }
        if ($dueDate === '') {
            $dueDate = null;
        }

        $errors = [];

        if ($title === '') {
            $errors['title'] = 'Judul task wajib diisi';
        } elseif (mb_strlen($title) > 150) {
            $errors['title'] = 'Judul task maksimal 150 karakter';
        }

        if ($category === '') {
            $errors['category'] = 'Kategori wajib diisi';
        } elseif (!in_array($category, self::VALID_CATEGORIES, true)) {
            $errors['category'] = 'Kategori harus Struktur Fisik, K3 Safety, atau Umum/Logistik';
        }

        if ($dueDate !== null && !self::isValidDate($dueDate)) {
            $errors['due_date'] = 'Format tenggat harus YYYY-MM-DD';
        }

        if ($assigneeId !== null) {
            if ($assigneeId <= 0) {
                $errors['assignee_id'] = 'PIC tidak valid';
            } else {
                $crewStmt = $pdo->prepare('SELECT id, role FROM Users WHERE id = :id LIMIT 1');
                $crewStmt->execute(['id' => $assigneeId]);
                $crew = $crewStmt->fetch();
                if (!$crew || $crew['role'] !== 'CREW') {
                    $errors['assignee_id'] = 'PIC harus merupakan akun berperan Crew';
                }
            }
        }

        if (!empty($errors)) {
            Response::error('Validasi gagal', 422, $errors);
        }

        // Task baru selalu berstatus Pending (REQ-WBS-02)
        $stmt = $pdo->prepare(
            "INSERT INTO ProjectTasks (project_id, title, description, category, due_date, status, assignee_id)
             VALUES (:project_id, :title, :description, :category, :due_date, 'Pending', :assignee_id)"
        );
        $stmt->execute([
            'project_id' => $projectId,
            'title' => $title,
            'description' => $description,
            'category' => $category,
            'due_date' => $dueDate,
            'assignee_id' => $assigneeId,
        ]);

        $newId = (int) $pdo->lastInsertId();
        $progress = ProgressService::recalculateProjectProgress($projectId);
        $task = self::fetchTaskById($newId);
        $task['project_progress_percent'] = $progress;

        Response::success($task, 'Task berhasil ditambahkan', 201);
    }

    public static function update(int $taskId): void
    {
        $authUser = AuthMiddleware::authenticate();
        $existing = self::fetchTaskById($taskId);

        if ($existing === null) {
            Response::error('Task tidak ditemukan', 404);
        }

        $input = self::getJsonInput();
        $pdo = getDbConnection();

        if ($authUser['role'] === 'CREW') {
            if ($existing['assignee_id'] !== $authUser['id']) {
                Response::error('Anda hanya dapat mengubah status task yang ditugaskan kepada Anda', 403);
            }

            if ($existing['status'] === 'Completed') {
                Response::error('Status task yang sudah Completed hanya dapat diubah oleh sistem melalui verifikasi', 422, [
                    'status' => 'Status Completed hanya dikelola sistem berdasarkan BR-3 dan REQ-APR-08',
                ]);
            }

            $status = isset($input['status']) && is_string($input['status']) ? trim($input['status']) : '';
            if (!in_array($status, self::MANUAL_STATUSES, true)) {
                Response::error('Validasi gagal', 422, [
                    'status' => 'Crew hanya dapat mengubah status antara Pending dan In Progress',
                ]);
            }

            $stmt = $pdo->prepare('UPDATE ProjectTasks SET status = :status WHERE id = :id');
            $stmt->execute([
                'status' => $status,
                'id' => $taskId,
            ]);

            $updated = self::fetchTaskById($taskId);
            Response::success($updated, 'Status task berhasil diperbarui', 200);
        }

        // Peran SUPERVISOR: ubah detail task, tetapi tidak boleh mengatur/mengubah status Completed secara manual (BR-3)
        $title = array_key_exists('title', $input)
            ? (is_string($input['title']) ? trim($input['title']) : '')
            : $existing['title'];
        $description = array_key_exists('description', $input)
            ? (is_string($input['description']) && trim($input['description']) !== '' ? trim($input['description']) : null)
            : $existing['description'];
        $category = array_key_exists('category', $input)
            ? (is_string($input['category']) ? trim($input['category']) : '')
            : $existing['category'];
        $dueDate = array_key_exists('due_date', $input)
            ? (is_string($input['due_date']) && trim($input['due_date']) !== '' ? trim($input['due_date']) : null)
            : $existing['due_date'];
        $status = array_key_exists('status', $input) && is_string($input['status']) && trim($input['status']) !== ''
            ? trim($input['status'])
            : $existing['status'];
        $hasAssigneeKey = array_key_exists('assignee_id', $input);
        $assigneeId = $existing['assignee_id'];
        if ($hasAssigneeKey) {
            $assigneeId = ($input['assignee_id'] !== null && $input['assignee_id'] !== '')
                ? (int) $input['assignee_id']
                : null;
        }

        $errors = [];

        if ($title === '') {
            $errors['title'] = 'Judul task wajib diisi';
        } elseif (mb_strlen($title) > 150) {
            $errors['title'] = 'Judul task maksimal 150 karakter';
        }

        if (!in_array($category, self::VALID_CATEGORIES, true)) {
            $errors['category'] = 'Kategori harus Struktur Fisik, K3 Safety, atau Umum/Logistik';
        }

        if ($dueDate !== null && !self::isValidDate($dueDate)) {
            $errors['due_date'] = 'Format tenggat harus YYYY-MM-DD';
        }

        if ($hasAssigneeKey && $assigneeId !== null) {
            if ($assigneeId <= 0) {
                $errors['assignee_id'] = 'PIC tidak valid';
            } else {
                $crewStmt = $pdo->prepare('SELECT id, role FROM Users WHERE id = :id LIMIT 1');
                $crewStmt->execute(['id' => $assigneeId]);
                $crew = $crewStmt->fetch();
                if (!$crew || $crew['role'] !== 'CREW') {
                    $errors['assignee_id'] = 'PIC harus merupakan akun berperan Crew';
                }
            }
        }

        if ($status !== $existing['status']) {
            if ($status === 'Completed') {
                $errors['status'] = 'Status Completed ditetapkan otomatis oleh sistem saat dokumentasi disetujui (BR-3)';
            } elseif ($existing['status'] === 'Completed') {
                $errors['status'] = 'Status task Completed hanya dapat dikembalikan melalui pencabutan verifikasi dokumentasi';
            } elseif (!in_array($status, self::MANUAL_STATUSES, true)) {
                $errors['status'] = 'Status task harus Pending atau In Progress';
            }
        }

        if (!empty($errors)) {
            Response::error('Validasi gagal', 422, $errors);
        }

        $stmt = $pdo->prepare(
            'UPDATE ProjectTasks
             SET title = :title,
                 description = :description,
                 category = :category,
                 due_date = :due_date,
                 status = :status,
                 assignee_id = :assignee_id
             WHERE id = :id'
        );
        $stmt->execute([
            'title' => $title,
            'description' => $description,
            'category' => $category,
            'due_date' => $dueDate,
            'status' => $status,
            'assignee_id' => $assigneeId,
            'id' => $taskId,
        ]);

        $updated = self::fetchTaskById($taskId);
        Response::success($updated, 'Task berhasil diperbarui', 200);
    }

    public static function destroy(int $taskId): void
    {
        $authUser = AuthMiddleware::authenticate();
        AuthMiddleware::requireRole($authUser, ['SUPERVISOR']);

        $existing = self::fetchTaskById($taskId);
        if ($existing === null) {
            Response::error('Task tidak ditemukan', 404);
        }

        $pdo = getDbConnection();
        $photoStmt = $pdo->prepare('SELECT photo_path FROM Documentations WHERE task_id = :task_id');
        $photoStmt->execute(['task_id' => $taskId]);
        $photoPaths = $photoStmt->fetchAll(\PDO::FETCH_COLUMN);

        $delStmt = $pdo->prepare('DELETE FROM ProjectTasks WHERE id = :id');
        $delStmt->execute(['id' => $taskId]);

        ProgressService::deletePhysicalUploadFiles($photoPaths);
        $progress = ProgressService::recalculateProjectProgress($existing['project_id']);

        Response::success([
            'project_id' => $existing['project_id'],
            'project_progress_percent' => $progress,
        ], 'Task berhasil dihapus dan progres proyek diperbarui', 200);
    }
}
