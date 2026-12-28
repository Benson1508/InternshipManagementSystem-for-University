<?php
// admin/users/ajax_delete_user.php - Permanently delete a student and their records.

define('REQUIRE_LOGIN', true);
define('REQUIRE_ADMIN', true);

require_once dirname(__DIR__, 2) . '/config/config.php';
require_once dirname(__DIR__, 2) . '/config/database.php';
require_once dirname(__DIR__, 2) . '/includes/functions.php';
require_once dirname(__DIR__, 2) . '/includes/auth_check.php';

header('Content-Type: application/json; charset=utf-8');

function respondWithJson($statusCode, $payload) {
    http_response_code($statusCode);
    echo json_encode($payload, JSON_UNESCAPED_SLASHES);
    exit;
}

function studentDeleteTableExists($tableName) {
    return (bool)dbFetchValue(
        'SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?',
        [$tableName]
    );
}

function deleteStudentRows($tableName, $studentId) {
    if (studentDeleteTableExists($tableName)) {
        dbExecute("DELETE FROM `{$tableName}` WHERE student_id = ?", [$studentId]);
    }
}

function safelyDeleteStudentUpload($directory, $relativePath) {
    $relativePath = str_replace('\\', '/', trim((string)$relativePath));
    if ($relativePath === '' || !preg_match('~^[A-Za-z0-9._/-]+$~D', $relativePath)) {
        return false;
    }

    $segments = explode('/', $relativePath);
    foreach ($segments as $segment) {
        if ($segment === '' || $segment === '.' || $segment === '..') {
            return false;
        }
    }

    $basePath = realpath($directory);
    if ($basePath === false) {
        return true;
    }

    $filePath = realpath($basePath . DIRECTORY_SEPARATOR . implode(DIRECTORY_SEPARATOR, $segments));
    if ($filePath === false) {
        return true;
    }

    $basePrefix = rtrim($basePath, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
    if (stripos($filePath, $basePrefix) !== 0 || !is_file($filePath)) {
        return false;
    }

    return unlink($filePath);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    respondWithJson(405, ['success' => false, 'message' => 'POST is required.']);
}

if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
    respondWithJson(403, ['success' => false, 'message' => 'Security validation failed. Please refresh and try again.']);
}

$userId = filter_var($_POST['user_id'] ?? null, FILTER_VALIDATE_INT);
if (!$userId || $userId < 1) {
    respondWithJson(422, ['success' => false, 'message' => 'Invalid user ID.']);
}

$user = dbFetchOne(
    "SELECT u.user_id, u.role, s.student_id, s.faculty_id, s.resume_path, s.profile_photo
     FROM users u
     JOIN students s ON s.user_id = u.user_id
     WHERE u.user_id = ?",
    [$userId]
);

if (!$user || $user['role'] !== 'student') {
    respondWithJson(404, ['success' => false, 'message' => 'Student not found.']);
}

$studentId = (int)$user['student_id'];
$actorId = (int)$_SESSION['user_id'];
if ((int)$userId === $actorId) {
    respondWithJson(422, ['success' => false, 'message' => 'You cannot delete your own account.']);
}

$facultyScope = getFacultyScope();
if ($facultyScope !== null && (int)$user['faculty_id'] !== (int)$facultyScope) {
    respondWithJson(403, ['success' => false, 'message' => 'Student is outside your faculty scope.']);
}

$uploadsToDelete = [
    [RESUME_UPLOAD_PATH, $user['resume_path']],
    [AVATAR_UPLOAD_PATH, $user['profile_photo']],
];

try {
    dbBeginTransaction();

    foreach ([
        ['applications', 'acceptance_letter_path', UPLOAD_PATH . '/applications'],
        ['internship_reports', 'file_path', REPORT_UPLOAD_PATH],
        ['student_report_versions', 'file_path', REPORT_UPLOAD_PATH],
        ['internship_placements', 'acceptance_letter', PLACEMENT_UPLOAD_PATH],
    ] as $fileTable) {
        list($tableName, $columnName, $directory) = $fileTable;
        if (studentDeleteTableExists($tableName)) {
            $files = dbFetchAll(
                "SELECT `{$columnName}` AS file_path FROM `{$tableName}` WHERE student_id = ?",
                [$studentId]
            );
            foreach ($files as $file) {
                if (!empty($file['file_path'])) {
                    $fileDirectory = $directory;
                    if ($tableName === 'internship_reports'
                        && preg_match('/^weekly_logbook_[a-f0-9]{32}\.json$/', basename($file['file_path']))) {
                        $fileDirectory .= '/weekly-logbooks';
                    }
                    $uploadsToDelete[] = [$fileDirectory, $file['file_path']];
                }
            }
        }
    }

    if (studentDeleteTableExists('application_documents')) {
        $documents = dbFetchAll(
            'SELECT d.file_path FROM application_documents d
             JOIN applications a ON a.application_id = d.application_id
             WHERE a.student_id = ?',
            [$studentId]
        );
        foreach ($documents as $document) {
            if (!empty($document['file_path'])) {
                $uploadsToDelete[] = [UPLOAD_PATH . '/applications', $document['file_path']];
            }
        }
    }

    if (studentDeleteTableExists('evaluations')) {
        $evaluationFiles = dbFetchAll(
            'SELECT attachment_path, pdf_path FROM evaluations WHERE student_id = ?',
            [$studentId]
        );
        foreach ($evaluationFiles as $evaluationFile) {
            foreach (['attachment_path', 'pdf_path'] as $columnName) {
                if (!empty($evaluationFile[$columnName])) {
                    $uploadsToDelete[] = [EVALUATION_UPLOAD_PATH, $evaluationFile[$columnName]];
                }
            }
        }
    }

    foreach ([
        'applications',
        'attendance_correction_requests',
        'internship_attendance',
        'student_report_versions',
        'student_logbook_drafts',
        'student_portfolio_entries',
        'student_support_requests',
        'student_saved_opportunities',
        'university_supervisor_evaluations',
        'internship_mark_evaluations',
        'presentation_sessions',
        'internship_placements',
        'internship_reports',
        'evaluations',
        'internships',
    ] as $tableName) {
        deleteStudentRows($tableName, $studentId);
    }

    if (studentDeleteTableExists('user_access_extensions')) {
        dbExecute('DELETE FROM user_access_extensions WHERE user_id = ?', [$userId]);
    }
    dbExecute('DELETE FROM students WHERE student_id = ?', [$studentId]);
    logAction($actorId, 'deleted_user', 'user', $userId, 'Permanently deleted student and linked records.');
    dbExecute('DELETE FROM users WHERE user_id = ?', [$userId]);
    dbCommit();
} catch (Throwable $e) {
    if (db()->inTransaction()) {
        dbRollback();
    }
    error_log('Error permanently deleting student: ' . $e->getMessage());
    respondWithJson(500, ['success' => false, 'message' => 'An error occurred while permanently deleting the student.']);
}

$fileCleanupFailed = false;
foreach ($uploadsToDelete as $upload) {
    list($directory, $relativePath) = $upload;
    if (!empty($relativePath) && !safelyDeleteStudentUpload($directory, $relativePath)) {
        $fileCleanupFailed = true;
        error_log('Could not remove student upload: ' . basename((string)$relativePath));
    }
}

respondWithJson(200, [
    'success' => true,
    'warning' => $fileCleanupFailed,
    'message' => $fileCleanupFailed
        ? 'Student records were permanently deleted, but some uploaded files could not be removed.'
        : 'Student and all linked records were permanently deleted.',
]);
