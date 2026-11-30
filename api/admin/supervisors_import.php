<?php
require_once dirname(__DIR__) . '/bootstrap.php';
require_once dirname(__DIR__) . '/middleware/verify_token.php';
require_once dirname(__DIR__, 2) . '/includes/supervisor_import.php';

$token = requireApiUser();
if (($token['role'] ?? '') !== 'admin' || ($token['admin_scope'] ?? '') !== 'main') {
    apiJson(['success' => false, 'message' => 'Main administrator access required.'], 403);
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    apiJson(['success' => false, 'message' => 'POST is required.'], 405);
}
if (!isset($_FILES['import_file']) || $_FILES['import_file']['error'] !== UPLOAD_ERR_OK) {
    apiJson(['success' => false, 'message' => 'Choose a supervisor file to upload.'], 422);
}

$file = $_FILES['import_file'];
if ((int)$file['size'] > 5 * 1024 * 1024) {
    apiJson(['success' => false, 'message' => 'File is larger than 5 MB.'], 422);
}
$extension = strtolower(pathinfo((string)$file['name'], PATHINFO_EXTENSION));
if (!in_array($extension, ['csv', 'xlsx', 'xls', 'docx'], true)) {
    apiJson(['success' => false, 'message' => 'Upload a CSV, XLSX, XLS, or DOCX file.'], 422);
}

try {
    $parsed = parseSupervisorFile($file['tmp_name'], $extension);
    $imported = importSupervisorRows($parsed['rows'], 0, (int)$token['sub']);
    $sentCount = count(array_filter($imported, function ($row) { return !empty($row['email_sent']); }));
    $failedCount = count($imported) - $sentCount;

    apiJson([
        'success' => true,
        'message' => count($imported) . ' supervisor(s) imported. ' . $sentCount . ' password email(s) sent; ' . $failedCount . ' failed.',
        'row_count' => (int)$parsed['row_count'],
        'ready_count' => (int)$parsed['ready_count'],
        'imported_count' => count($imported),
        'skipped_count' => (int)$parsed['row_count'] - count($imported),
        'emails_sent' => $sentCount,
        'emails_failed' => $failedCount,
        'results' => array_map(function ($row) {
            return [
                'full_name' => $row['full_name'],
                'email' => $row['email'],
                'email_sent' => (bool)$row['email_sent'],
                'temporary_password' => $row['email_sent'] ? null : $row['temp_password'],
            ];
        }, $imported),
    ]);
} catch (Throwable $e) {
    error_log('Mobile supervisor import failed: ' . $e->getMessage());
    apiJson(['success' => false, 'message' => 'The supervisor file could not be imported. Check that it contains valid name and email columns.'], 422);
}