<?php

declare(strict_types=1);

namespace SiteLog\Controllers;

use DateTime;
use finfo;
use SiteLog\Helpers\Response;
use SiteLog\Middleware\AuthMiddleware;
use SiteLog\Services\ProgressService;

class DocumentationController
{
    private const MAX_FILE_SIZE = 5242880; // 5 MB (REQ-FS-02)

    private const ALLOWED_MIMES = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
    ];

    private const VALID_REVIEW_STATUSES = [
        'Pending',
        'Approved',
        'Rejected',
    ];

    private static function generateUuidV4(): string
    {
        $data = random_bytes(16);
        $data[6] = chr((ord($data[6]) & 0x0f) | 0x40);
        $data[8] = chr((ord($data[8]) & 0x3f) | 0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($data), 4));
    }

    private static function getJsonInput(): array
    {
        $raw = file_get_contents('php://input');
        if ($raw === false || trim($raw) === '') {
            return [];
        }

        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : [];
    }

    public static function formatDocRow(array $row): array
    {
        $photoPath = (string) $row['photo_path'];
        $filename = basename($photoPath);

        return [
            'id' => (int) $row['id'],
            'task_id' => (int) $row['task_id'],
            'task_title' => isset($row['task_title']) ? (string) $row['task_title'] : null,
            'task_category' => isset($row['task_category']) ? (string) $row['task_category'] : null,
            'project_id' => isset($row['project_id']) ? (int) $row['project_id'] : null,
            'project_name' => isset($row['project_name']) ? (string) $row['project_name'] : null,
            'uploaded_by' => (int) $row['uploaded_by'],
            'uploaded_by_name' => isset($row['uploaded_by_name']) ? (string) $row['uploaded_by_name'] : null,
            'photo_path' => $photoPath,
            'photo_url' => '/api/uploads/' . $filename,
            'caption' => $row['caption'] !== null ? (string) $row['caption'] : null,
            'latitude' => $row['latitude'] !== null ? (float) $row['latitude'] : null,
            'longitude' => $row['longitude'] !== null ? (float) $row['longitude'] : null,
            'captured_at' => (string) $row['captured_at'],
            'is_incident' => ((int) $row['is_incident']) === 1,
            'review_status' => (string) $row['review_status'],
            'review_note' => $row['review_note'] !== null ? (string) $row['review_note'] : null,
            'reviewed_by' => $row['reviewed_by'] !== null ? (int) $row['reviewed_by'] : null,
            'reviewed_by_name' => isset($row['reviewed_by_name']) && $row['reviewed_by_name'] !== null
                ? (string) $row['reviewed_by_name']
                : null,
            'reviewed_at' => $row['reviewed_at'] !== null ? (string) $row['reviewed_at'] : null,
            'created_at' => (string) $row['created_at'],
        ];
    }

    public static function fetchDocById(int $docId): ?array
    {
        $pdo = getDbConnection();
        $stmt = $pdo->prepare(
            "SELECT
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
             WHERE d.id = :id
             LIMIT 1"
        );
        $stmt->execute(['id' => $docId]);
        $row = $stmt->fetch();

        return $row ? self::formatDocRow($row) : null;
    }

    private static function parseNullableCoordinate($value, float $min, float $max, string $label, array &$errors, string $field): ?string
    {
        if ($value === null) {
            return null;
        }
        $str = trim((string) $value);
        if ($str === '' || strtolower($str) === 'null') {
            return null;
        }
        if (!is_numeric($str)) {
            $errors[$field] = $label . ' harus berupa angka';
            return null;
        }
        $num = (float) $str;
        if ($num < $min || $num > $max) {
            $errors[$field] = $label . ' di luar rentang valid';
            return null;
        }
        return number_format($num, 7, '.', '');
    }

    public static function store(int $taskId): void
    {
        $authUser = AuthMiddleware::authenticate();
        AuthMiddleware::requireRole($authUser, ['CREW']);

        $pdo = getDbConnection();
        $taskStmt = $pdo->prepare(
            'SELECT id, project_id, assignee_id FROM ProjectTasks WHERE id = :id LIMIT 1'
        );
        $taskStmt->execute(['id' => $taskId]);
        $task = $taskStmt->fetch();

        if (!$task) {
            Response::error('Task tidak ditemukan', 404);
        }

        if ((int) ($task['assignee_id'] ?? 0) !== $authUser['id']) {
            Response::error('Anda hanya dapat mengunggah dokumentasi untuk task yang ditugaskan kepada Anda', 403);
        }

        $contentLength = (int) ($_SERVER['CONTENT_LENGTH'] ?? 0);
        if ($contentLength > (self::MAX_FILE_SIZE + 524288) && empty($_FILES)) {
            Response::error('Ukuran berkas foto melebihi batas maksimal 5 MB', 413);
        }

        if (!isset($_FILES['photo']) || !is_array($_FILES['photo'])) {
            Response::error('Validasi gagal', 422, [
                'photo' => 'Berkas foto wajib diunggah',
            ]);
        }

        $file = $_FILES['photo'];
        $uploadError = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);

        if ($uploadError === UPLOAD_ERR_INI_SIZE || $uploadError === UPLOAD_ERR_FORM_SIZE) {
            Response::error('Ukuran berkas foto melebihi batas maksimal 5 MB', 413);
        }

        if ($uploadError !== UPLOAD_ERR_OK) {
            Response::error('Validasi gagal', 422, [
                'photo' => 'Berkas foto gagal diterima server',
            ]);
        }

        $fileSize = (int) ($file['size'] ?? 0);
        if ($fileSize <= 0) {
            Response::error('Validasi gagal', 422, [
                'photo' => 'Berkas foto kosong atau tidak valid',
            ]);
        }

        if ($fileSize > self::MAX_FILE_SIZE) {
            Response::error('Ukuran berkas foto melebihi batas maksimal 5 MB', 413);
        }

        $tmpPath = (string) ($file['tmp_name'] ?? '');
        if ($tmpPath === '' || !is_file($tmpPath)) {
            Response::error('Validasi gagal', 422, [
                'photo' => 'Berkas unggahan sementara tidak ditemukan',
            ]);
        }

        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $detectedMime = (string) $finfo->file($tmpPath);
        if (!isset(self::ALLOWED_MIMES[$detectedMime])) {
            Response::error('Validasi gagal', 422, [
                'photo' => 'Format berkas harus berupa JPEG atau PNG',
            ]);
        }
        $ext = self::ALLOWED_MIMES[$detectedMime];

        $caption = isset($_POST['caption']) && is_string($_POST['caption']) ? trim($_POST['caption']) : '';
        $capturedAtRaw = isset($_POST['captured_at']) && is_string($_POST['captured_at']) ? trim($_POST['captured_at']) : '';
        $isIncidentRaw = $_POST['is_incident'] ?? '0';
        $isIncident = in_array(strtolower(trim((string) $isIncidentRaw)), ['1', 'true', 'yes'], true) ? 1 : 0;

        $errors = [];
        if ($caption === '') {
            $errors['caption'] = 'Caption / keterangan lapangan wajib diisi';
        } elseif (mb_strlen($caption) > 500) {
            $errors['caption'] = 'Caption maksimal 500 karakter';
        }

        $latitude = self::parseNullableCoordinate($_POST['latitude'] ?? null, -90.0, 90.0, 'Latitude', $errors, 'latitude');
        $longitude = self::parseNullableCoordinate($_POST['longitude'] ?? null, -180.0, 180.0, 'Longitude', $errors, 'longitude');

        $capturedAt = date('Y-m-d H:i:s');
        if ($capturedAtRaw !== '') {
            $dt = DateTime::createFromFormat('Y-m-d H:i:s', $capturedAtRaw);
            if ($dt !== false && $dt->format('Y-m-d H:i:s') === $capturedAtRaw) {
                $capturedAt = $capturedAtRaw;
            } else {
                $errors['captured_at'] = 'Format captured_at harus YYYY-MM-DD HH:MM:SS';
            }
        }

        if (!empty($errors)) {
            Response::error('Validasi gagal', 422, $errors);
        }

        $uploadsDir = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'uploads';
        if (!is_dir($uploadsDir)) {
            mkdir($uploadsDir, 0775, true);
        }

        $uuidFilename = self::generateUuidV4() . '.' . $ext;
        $destination = $uploadsDir . DIRECTORY_SEPARATOR . $uuidFilename;

        if (!move_uploaded_file($tmpPath, $destination)) {
            Response::error('Gagal menyimpan berkas foto di server', 500);
        }

        $photoPath = 'uploads/' . $uuidFilename;

        $insertStmt = $pdo->prepare(
            "INSERT INTO Documentations
                (task_id, uploaded_by, photo_path, caption, latitude, longitude, captured_at, is_incident, review_status)
             VALUES
                (:task_id, :uploaded_by, :photo_path, :caption, :latitude, :longitude, :captured_at, :is_incident, 'Pending')"
        );
        $insertStmt->execute([
            'task_id' => $taskId,
            'uploaded_by' => $authUser['id'],
            'photo_path' => $photoPath,
            'caption' => $caption,
            'latitude' => $latitude,
            'longitude' => $longitude,
            'captured_at' => $capturedAt,
            'is_incident' => $isIncident,
        ]);

        $newId = (int) $pdo->lastInsertId();
        $created = self::fetchDocById($newId);

        Response::success($created, 'Dokumentasi berhasil diunggah', 201);
    }

    public static function serveUpload(string $filename): void
    {
        $authUser = AuthMiddleware::authenticate();

        $safeName = basename($filename);
        if ($safeName !== $filename || preg_match('/^[A-Za-z0-9._-]+$/', $safeName) !== 1) {
            Response::error('Berkas tidak ditemukan', 404);
        }

        $photoPath = 'uploads/' . $safeName;
        $pdo = getDbConnection();
        $stmt = $pdo->prepare(
            'SELECT d.id, d.uploaded_by, t.assignee_id
             FROM Documentations d
             INNER JOIN ProjectTasks t ON t.id = d.task_id
             WHERE d.photo_path = :photo_path
             LIMIT 1'
        );
        $stmt->execute(['photo_path' => $photoPath]);
        $row = $stmt->fetch();

        if (!$row) {
            Response::error('Berkas dokumentasi tidak ditemukan', 404);
        }

        if ($authUser['role'] === 'CREW') {
            $isOwner = (int) $row['uploaded_by'] === $authUser['id'];
            $isPic = (int) ($row['assignee_id'] ?? 0) === $authUser['id'];
            if (!$isOwner && !$isPic) {
                Response::error('Anda tidak memiliki akses ke berkas dokumentasi ini', 403);
            }
        }

        $fullPath = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . $safeName;
        if (!is_file($fullPath) || !is_readable($fullPath)) {
            Response::error('Berkas fisik foto tidak ditemukan di server', 404);
        }

        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime = (string) $finfo->file($fullPath);
        if (!isset(self::ALLOWED_MIMES[$mime])) {
            $mime = 'application/octet-stream';
        }

        http_response_code(200);
        header('Content-Type: ' . $mime);
        header('Content-Length: ' . (string) filesize($fullPath));
        header('Cache-Control: private, max-age=3600');
        readfile($fullPath);
        exit;
    }

    public static function indexByTask(int $taskId): void
    {
        $authUser = AuthMiddleware::authenticate();
        $pdo = getDbConnection();

        $taskStmt = $pdo->prepare('SELECT id, assignee_id FROM ProjectTasks WHERE id = :id LIMIT 1');
        $taskStmt->execute(['id' => $taskId]);
        $task = $taskStmt->fetch();

        if (!$task) {
            Response::error('Task tidak ditemukan', 404);
        }

        if ($authUser['role'] === 'CREW' && (int) ($task['assignee_id'] ?? 0) !== $authUser['id']) {
            Response::error('Anda tidak memiliki akses ke galeri task ini', 403);
        }

        $search = trim((string) ($_GET['search'] ?? ''));
        $status = trim((string) ($_GET['status'] ?? ''));
        $incidentRaw = trim((string) ($_GET['incident'] ?? ''));

        if ($status !== '' && !in_array($status, self::VALID_REVIEW_STATUSES, true)) {
            Response::error('Validasi gagal', 422, [
                'status' => 'Status verifikasi harus Pending, Approved, atau Rejected',
            ]);
        }

        $conditions = ['d.task_id = :task_id'];
        $params = ['task_id' => $taskId];

        if ($search !== '') {
            $conditions[] = "LOWER(COALESCE(d.caption, '')) LIKE :q";
            $params['q'] = '%' . strtolower($search) . '%';
        }

        if ($status !== '') {
            $conditions[] = 'd.review_status = :review_status';
            $params['review_status'] = $status;
        }

        if ($incidentRaw !== '') {
            $lowerInc = strtolower($incidentRaw);
            if (in_array($lowerInc, ['1', 'true'], true)) {
                $conditions[] = 'd.is_incident = 1';
            } elseif (in_array($lowerInc, ['0', 'false'], true)) {
                $conditions[] = 'd.is_incident = 0';
            } else {
                Response::error('Validasi gagal', 422, [
                    'incident' => 'Filter incident harus 0, 1, true, atau false',
                ]);
            }
        }

        $whereSql = implode(' AND ', $conditions);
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
                WHERE {$whereSql}
                ORDER BY d.created_at DESC, d.id DESC";

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll();

        $docs = array_map([self::class, 'formatDocRow'], $rows);
        Response::success($docs, 'Galeri dokumentasi berhasil diambil', 200);
    }

    public static function update(int $docId): void
    {
        $authUser = AuthMiddleware::authenticate();
        AuthMiddleware::requireRole($authUser, ['CREW']);

        $existing = self::fetchDocById($docId);
        if ($existing === null) {
            Response::error('Dokumentasi tidak ditemukan', 404);
        }

        if ($existing['uploaded_by'] !== $authUser['id']) {
            Response::error('Anda hanya dapat mengubah dokumentasi milik Anda sendiri', 403);
        }

        if ($existing['review_status'] === 'Approved') {
            Response::error('Dokumentasi yang sudah Approved tidak dapat diubah', 403);
        }

        $input = self::getJsonInput();
        $caption = isset($input['caption']) && is_string($input['caption']) ? trim($input['caption']) : '';
        $isIncident = array_key_exists('is_incident', $input)
            ? (in_array(strtolower(trim((string) $input['is_incident'])), ['1', 'true', 'yes'], true) ? 1 : 0)
            : ($existing['is_incident'] ? 1 : 0);

        $errors = [];
        if ($caption === '') {
            $errors['caption'] = 'Caption / keterangan lapangan wajib diisi';
        } elseif (mb_strlen($caption) > 500) {
            $errors['caption'] = 'Caption maksimal 500 karakter';
        }

        if (!empty($errors)) {
            Response::error('Validasi gagal', 422, $errors);
        }

        $pdo = getDbConnection();

        // Perubahan caption pada dokumentasi Rejected otomatis mengembalikan status ke Pending (REQ-DOC-08 & REQ-DB-03)
        if ($existing['review_status'] === 'Rejected') {
            $stmt = $pdo->prepare(
                "UPDATE Documentations
                 SET caption = :caption,
                     is_incident = :is_incident,
                     review_status = 'Pending',
                     reviewed_by = NULL,
                     reviewed_at = NULL
                 WHERE id = :id"
            );
        } else {
            $stmt = $pdo->prepare(
                'UPDATE Documentations
                 SET caption = :caption,
                     is_incident = :is_incident
                 WHERE id = :id'
            );
        }

        $stmt->execute([
            'caption' => $caption,
            'is_incident' => $isIncident,
            'id' => $docId,
        ]);

        $updated = self::fetchDocById($docId);
        Response::success($updated, 'Caption dokumentasi berhasil diperbarui', 200);
    }

    public static function destroy(int $docId): void
    {
        $authUser = AuthMiddleware::authenticate();
        AuthMiddleware::requireRole($authUser, ['CREW']);

        $existing = self::fetchDocById($docId);
        if ($existing === null) {
            Response::error('Dokumentasi tidak ditemukan', 404);
        }

        if ($existing['uploaded_by'] !== $authUser['id']) {
            Response::error('Anda hanya dapat menghapus dokumentasi milik Anda sendiri', 403);
        }

        if ($existing['review_status'] === 'Approved') {
            Response::error('Dokumentasi yang sudah Approved tidak dapat dihapus', 403);
        }

        $pdo = getDbConnection();
        $stmt = $pdo->prepare('DELETE FROM Documentations WHERE id = :id');
        $stmt->execute(['id' => $docId]);

        ProgressService::deletePhysicalUploadFiles([$existing['photo_path']]);

        Response::success(null, 'Dokumentasi berhasil dihapus', 200);
    }
}
