<?php

declare(strict_types=1);

namespace SiteLog\Services;

class ProgressService
{
    public static function recalculateProjectProgress(int $projectId): float
    {
        $pdo = getDbConnection();
        $stmt = $pdo->prepare(
            "SELECT
                COUNT(*) AS total_tasks,
                COALESCE(SUM(CASE WHEN status = 'Completed' THEN 1 ELSE 0 END), 0) AS completed_tasks
             FROM ProjectTasks
             WHERE project_id = :project_id"
        );
        $stmt->execute(['project_id' => $projectId]);
        $row = $stmt->fetch();

        $total = (int) ($row['total_tasks'] ?? 0);
        $completed = (int) ($row['completed_tasks'] ?? 0);

        $progress = $total > 0 ? round(($completed / $total) * 100, 2) : 0.00;

        $updateStmt = $pdo->prepare(
            'UPDATE Projects SET progress_percent = :progress WHERE id = :id'
        );
        $updateStmt->execute([
            'progress' => number_format($progress, 2, '.', ''),
            'id' => $projectId,
        ]);

        return $progress;
    }

    public static function syncTaskStatusFromDocumentations(int $taskId): ?array
    {
        $pdo = getDbConnection();
        $taskStmt = $pdo->prepare(
            'SELECT id, project_id, status FROM ProjectTasks WHERE id = :id LIMIT 1'
        );
        $taskStmt->execute(['id' => $taskId]);
        $task = $taskStmt->fetch();

        if (!$task) {
            return null;
        }

        $docStmt = $pdo->prepare(
            "SELECT COUNT(*) AS approved_count
             FROM Documentations
             WHERE task_id = :task_id AND review_status = 'Approved'"
        );
        $docStmt->execute(['task_id' => $taskId]);
        $approvedCount = (int) ($docStmt->fetchColumn() ?: 0);

        $currentStatus = (string) $task['status'];
        $newStatus = $currentStatus;

        if ($approvedCount > 0 && $currentStatus !== 'Completed') {
            $newStatus = 'Completed';
        } elseif ($approvedCount === 0 && $currentStatus === 'Completed') {
            $newStatus = 'In Progress';
        }

        if ($newStatus !== $currentStatus) {
            $updStmt = $pdo->prepare('UPDATE ProjectTasks SET status = :status WHERE id = :id');
            $updStmt->execute([
                'status' => $newStatus,
                'id' => $taskId,
            ]);
        }

        $projectId = (int) $task['project_id'];
        $progress = self::recalculateProjectProgress($projectId);

        return [
            'task_id' => $taskId,
            'status' => $newStatus,
            'project_id' => $projectId,
            'progress_percent' => $progress,
        ];
    }

    public static function deletePhysicalUploadFiles(array $photoPaths): void
    {
        $uploadsDir = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'uploads';
        foreach ($photoPaths as $path) {
            if (!is_string($path) || trim($path) === '') {
                continue;
            }
            $filename = basename($path);
            if ($filename === '' || $filename === '.' || $filename === '..') {
                continue;
            }
            $fullPath = $uploadsDir . DIRECTORY_SEPARATOR . $filename;
            if (is_file($fullPath)) {
                @unlink($fullPath);
            }
        }
    }
}
