<?php
require_once dirname(__DIR__) . '/bootstrap.php';
require_once dirname(__DIR__) . '/middleware/verify_token.php';
require_once dirname(__DIR__, 2) . '/includes/student_import.php';

$admin = requireApiUser();
if (empty($admin['is_admin'])) {
    apiJson(['success' => false, 'message' => 'Administrator access required.'], 403);
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    apiJson(['success' => false, 'message' => 'POST is required.'], 405);
}
if (!isset($_FILES['import_file']) || $_FILES['import_file']['error'] !== UPLOAD_ERR_OK) {
    apiJson(['success' => false, 'message' => 'Choose a student CSV or Excel file to upload.'], 422);
}

$file = $_FILES['import_file'];
if ((int)$file['size'] > 5 * 1024 * 1024) {
    apiJson(['success' => false, 'message' => 'The student file must be no larger than 5 MB.'], 422);
}
$extension = strtolower(pathinfo((string)$file['name'], PATHINFO_EXTENSION));
if (!in_array($extension, ['csv', 'xlsx', 'xls'], true)) {
    apiJson(['success' => false, 'message' => 'Only CSV and Excel (.xlsx or .xls) files are supported for student imports.'], 422);
}

$action = $_GET['action'] ?? 'preview';
if (!in_array($action, ['preview', 'import'], true)) {
    apiJson(['success' => false, 'message' => 'Choose preview or import.'], 422);
}

$facultyScope = ($admin['admin_scope'] ?? null) === 'faculty'
    ? (int)($admin['faculty_id'] ?? 0)
    : null;
$defaultFacultyId = max(0, (int)($_GET['default_faculty_id'] ?? 0));

try {
    $parsed = parseStudentImportFile($file['tmp_name'], $extension, $defaultFacultyId, $facultyScope);
    if ($action === 'preview') {
        apiJson([
            'success' => true,
            'message' => 'Student roster preview ready.',
            'row_count' => (int)$parsed['row_count'],
            'ready_count' => (int)$parsed['ready_count'],
            'error_count' => (int)$parsed['error_count'],
            'rows' => $parsed['rows'],
        ]);
    }

    if ((int)$parsed['ready_count'] === 0) {
        apiJson(['success' => false, 'message' => 'No valid student rows are ready to import.'], 422);
    }

    $imported = importStudentRows($parsed['rows'], (int)$admin['sub']);
    $emailsSent = count(array_filter($imported, static function ($row) { return !empty($row['email_sent']); }));
    $emailsFailed = count($imported) - $emailsSent;
    apiJson([
        'success' => true,
        'message' => count($imported) . ' student(s) imported. ' . $emailsSent . ' password email(s) sent; ' . $emailsFailed . ' failed.',
        'row_count' => (int)$parsed['row_count'],
        'ready_count' => (int)$parsed['ready_count'],
        'imported_count' => count($imported),
        'skipped_count' => (int)$parsed['row_count'] - count($imported),
        'emails_sent' => $emailsSent,
        'emails_failed' => $emailsFailed,
        'results' => array_map(static function ($row) {
            return [
                'full_name' => $row['full_name'],
                'email' => $row['email'],
                'email_sent' => (bool)$row['email_sent'],
                'temporary_password' => $row['temp_password'],
            ];
        }, $imported),
    ]);
} catch (Throwable $e) {
    error_log('Mobile student import failed: ' . $e->getMessage());
    $message = $e instanceof StudentImportException
        ? $e->getMessage()
        : 'The student file could not be imported. Check the CSV or Excel contents and try again.';
    apiJson(['success' => false, 'message' => $message], 422);
}
