<?php

declare(strict_types=1);

namespace SiteLog\Controllers;

use SiteLog\Helpers\Response;
use SiteLog\Middleware\AuthMiddleware;
use SiteLog\Services\ProgressService;

class VerificationController
{
    private const VALID_FILTER_STATUSES = [
        'Pending',
        'Approved',
        'Rejected',
    ];

    private const VALID_DECISIONS = [
        'Approved',
        'Rejected',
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

        $status = trim((string) ($_GET['status'] ?? ''));
        $search = trim((string) ($_GET['search'] ?? ''));

        if ($status !== '' && !in_array($status, self::VALID_FILTER_STATUSES, true)) {
            Response::error('Validasi gagal', 422, [
                'status' => 'Status verifikasi harus Pending, Approved, atau Rejected',
            ]);
        }

        $conditions = [];
        $params = [];

        if ($status !== '') {
            $conditions[] = 'd.review_status = :review_status';
            $params['review_status'] = $status;
        }

        if ($search !== '') {
            $like = '%' . strtolower($search) . '%';
            $conditions[] = "(LOWER(COALESCE(d.caption, '')) LIKE :q1 OR LOWER(COALESCE(d.review_note, '')) LIKE :q2)";
            $params['q1'] = $like;
            $params['q2'] = $like;
        }

        $whereSql = !empty($conditions) ? ('WHERE ' . implode(' AND ', $conditions)) : '';

        $pdo = getDbConnection();
        $sql = "SELECT
                    d.id,
                    d.task_id,
                    t.title AS task_title,
                    t.category AS task_category,
                    t.project_id,
                    p.name AS project_name,
                    d.uploaded_by,
                    u1.name AS uploaded_by_name,
                    d.photo_path,
                    d.caption,
                    d.latitude,
                    d.longitude,
                    d.captured_at,
                    d.is_incident,
                    d.review_status,
                    d.review_note,
                    d.reviewed_by,
                    u2.name AS reviewed_by_name,
                    d.reviewed_at,
                    d.created_at
                FROM Documentations d
                INNER JOIN ProjectTasks t ON t.id = d.task_id
                INNER JOIN Projects p ON p.id = t.project_id
                INNER JOIN Users u1 ON u1.id = d.uploaded_by
                LEFT JOIN Users u2 ON u2.id = d.reviewed_by
                {$whereSql}
                ORDER BY d.created_at DESC, d.id DESC";

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll();

        $items = array_map([DocumentationController::class, 'formatDocRow'], $rows);
        Response::success($items, 'Daftar verifikasi dokumentasi berhasil diambil', 200);
    }

    public static function review(int $docId): void
    {
        $authUser = AuthMiddleware::authenticate();
        AuthMiddleware::requireRole($authUser, ['SUPERVISOR']);

        $existing = DocumentationController::fetchDocById($docId);
        if ($existing === null) {
            Response::error('Dokumentasi tidak ditemukan', 404);
        }

        $input = self::getJsonInput();
        $decision = isset($input['review_status']) && is_string($input['review_status'])
            ? trim($input['review_status'])
            : '';
        $note = isset($input['review_note']) && is_string($input['review_note'])
            ? trim($input['review_note'])
            : null;

        if ($note === '') {
            $note = null;
        }

        $errors = [];

        if (!in_array($decision, self::VALID_DECISIONS, true)) {
            $errors['review_status'] = 'Keputusan verifikasi harus Approved atau Rejected';
        }

        if ($decision === 'Rejected' && $note === null) {
            $errors['review_note'] = 'Catatan evaluasi wajib diisi untuk keputusan Rejected';
        }

        if (!empty($errors)) {
            Response::error('Validasi gagal', 422, $errors);
        }

        $pdo = getDbConnection();
        $stmt = $pdo->prepare(
            'UPDATE Documentations
             SET review_status = :review_status,
                 review_note = :review_note,
                 reviewed_by = :reviewed_by,
                 reviewed_at = :reviewed_at
             WHERE id = :id'
        );
        $stmt->execute([
            'review_status' => $decision,
            'review_note' => $note,
            'reviewed_by' => $authUser['id'],
            'reviewed_at' => date('Y-m-d H:i:s'),
            'id' => $docId,
        ]);

        // Jalankan BR-3 & BR-4 (UC-39) otomatis setiap keputusan disimpan
        $sync = ProgressService::syncTaskStatusFromDocumentations($existing['task_id']);
        $updated = DocumentationController::fetchDocById($docId);
        $updated['task_status'] = $sync['status'] ?? null;
        $updated['project_progress_percent'] = $sync['progress_percent'] ?? null;

        Response::success($updated, 'Keputusan verifikasi berhasil disimpan', 200);
    }

    public static function deleteReview(int $docId): void
    {
        $authUser = AuthMiddleware::authenticate();
        AuthMiddleware::requireRole($authUser, ['SUPERVISOR']);

        $existing = DocumentationController::fetchDocById($docId);
        if ($existing === null) {
            Response::error('Dokumentasi tidak ditemukan', 404);
        }

        $pdo = getDbConnection();
        $stmt = $pdo->prepare(
            "UPDATE Documentations
             SET review_status = 'Pending',
                 review_note = NULL,
                 reviewed_by = NULL,
                 reviewed_at = NULL
             WHERE id = :id"
        );
        $stmt->execute(['id' => $docId]);

        // Jalankan BR-3 (rollback ke In Progress bila tidak ada Approved lain) & BR-4 (UC-39)
        $sync = ProgressService::syncTaskStatusFromDocumentations($existing['task_id']);
        $updated = DocumentationController::fetchDocById($docId);
        $updated['task_status'] = $sync['status'] ?? null;
        $updated['project_progress_percent'] = $sync['progress_percent'] ?? null;

        Response::success($updated, 'Catatan evaluasi dihapus dan status dikembalikan ke Pending', 200);
    }

    public static function projectReport(int $projectId): void
    {
        $authUser = AuthMiddleware::authenticate();
        AuthMiddleware::requireRole($authUser, ['SUPERVISOR']);

        $pdo = getDbConnection();
        $projStmt = $pdo->prepare(
            "SELECT
                p.id,
                p.name,
                p.client,
                p.location,
                p.start_date,
                p.target_end_date,
                p.status,
                p.progress_percent,
                (SELECT COUNT(*) FROM ProjectTasks t1 WHERE t1.project_id = p.id) AS total_tasks_count,
                (SELECT COUNT(*) FROM ProjectTasks t2 WHERE t2.project_id = p.id AND t2.status = 'Completed') AS completed_tasks_count
             FROM Projects p
             WHERE p.id = :id
             LIMIT 1"
        );
        $projStmt->execute(['id' => $projectId]);
        $project = $projStmt->fetch();

        if (!$project) {
            Response::error('Proyek tidak ditemukan', 404);
        }

        $rowsStmt = $pdo->prepare(
            "SELECT
                t.id AS task_id,
                t.title AS task_title,
                t.category,
                t.status AS task_status,
                u.name AS pic_name,
                COALESCE(SUM(CASE WHEN d.review_status = 'Pending' THEN 1 ELSE 0 END), 0) AS pending_count,
                COALESCE(SUM(CASE WHEN d.review_status = 'Approved' THEN 1 ELSE 0 END), 0) AS approved_count,
                COALESCE(SUM(CASE WHEN d.review_status = 'Rejected' THEN 1 ELSE 0 END), 0) AS rejected_count
             FROM ProjectTasks t
             LEFT JOIN Users u ON u.id = t.assignee_id
             LEFT JOIN Documentations d ON d.task_id = t.id
             WHERE t.project_id = :project_id
             GROUP BY t.id, t.title, t.category, t.status, u.name
             ORDER BY t.id ASC"
        );
        $rowsStmt->execute(['project_id' => $projectId]);
        $taskRows = $rowsStmt->fetchAll();

        $projectName = (string) $project['name'];
        $reportRows = [];
        foreach ($taskRows as $r) {
            $reportRows[] = [
                'project_name' => $projectName,
                'task_id' => (int) $r['task_id'],
                'task_title' => (string) $r['task_title'],
                'category' => (string) $r['category'],
                'task_status' => (string) $r['task_status'],
                'pic_name' => $r['pic_name'] !== null ? (string) $r['pic_name'] : '-',
                'pending_count' => (int) $r['pending_count'],
                'approved_count' => (int) $r['approved_count'],
                'rejected_count' => (int) $r['rejected_count'],
            ];
        }

        Response::success([
            'project' => [
                'id' => (int) $project['id'],
                'name' => $projectName,
                'client' => $project['client'] !== null ? (string) $project['client'] : null,
                'location' => $project['location'] !== null ? (string) $project['location'] : null,
                'start_date' => (string) $project['start_date'],
                'target_end_date' => (string) $project['target_end_date'],
                'status' => (string) $project['status'],
                'progress_percent' => (float) $project['progress_percent'],
                'total_tasks_count' => (int) $project['total_tasks_count'],
                'completed_tasks_count' => (int) $project['completed_tasks_count'],
                'generated_at' => date('Y-m-d H:i:s'),
            ],
            'rows' => $reportRows,
        ], 'Rekap laporan proyek berhasil diambil', 200);
    }
}
