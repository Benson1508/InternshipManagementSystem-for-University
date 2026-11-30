<?php
define('REQUIRE_LOGIN', true);

require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/auth_check.php';

$evaluationId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
$documentType = $_GET['type'] ?? '';

if (!$evaluationId || !in_array($documentType, ['attachment', 'pdf'], true)) {
    http_response_code(404);
    exit('Evaluation document not found.');
}

$evaluation = dbFetchOne(
    "SELECT e.evaluation_id, e.student_id, e.employer_id, e.status,
            e.attachment_path, e.pdf_path, s.faculty_id
     FROM evaluations e
     JOIN students s ON s.student_id = e.student_id
     WHERE e.evaluation_id = ?",
    [$evaluationId]
);

if (!$evaluation) {
    http_response_code(404);
    exit('Evaluation document not found.');
}

$role = $_SESSION['role'] ?? '';
if (in_array($role, ['admin', 'supervisor'], true)) {
    requireAdmin();
    $facultyScope = getFacultyScope();
    if ($facultyScope !== null && (int)$evaluation['faculty_id'] !== (int)$facultyScope) {
        http_response_code(403);
        exit('You are not authorized to access this document.');
    }
} elseif ($role === 'employer') {
    $employer = dbFetchOne(
        'SELECT employer_id FROM employers WHERE user_id = ?',
        [(int)$_SESSION['user_id']]
    );
    if (!$employer || (int)$employer['employer_id'] !== (int)$evaluation['employer_id']) {
        http_response_code(403);
        exit('You are not authorized to access this document.');
    }
} else {
    http_response_code(403);
    exit('You are not authorized to access this document.');
}

if ($documentType === 'pdf' && $evaluation['status'] !== 'approved') {
    http_response_code(403);
    exit('Only approved evaluation documents are available.');
}

$storedPath = $documentType === 'pdf'
    ? $evaluation['pdf_path']
    : $evaluation['attachment_path'];
$fileName = basename((string)$storedPath);
$storageDirectory = realpath(__DIR__ . '/public/uploads/evaluations');
$filePath = $storageDirectory !== false && $fileName !== ''
    ? realpath($storageDirectory . DIRECTORY_SEPARATOR . $fileName)
    : false;

if ($filePath === false || dirname($filePath) !== $storageDirectory || !is_readable($filePath)) {
    http_response_code(404);
    exit('Evaluation document not found.');
}

$extension = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));
$mimeTypes = [
    'pdf' => 'application/pdf',
    'doc' => 'application/msword',
    'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    'jpg' => 'image/jpeg',
    'jpeg' => 'image/jpeg',
    'png' => 'image/png',
];

if (!isset($mimeTypes[$extension])) {
    http_response_code(415);
    exit('Unsupported evaluation document type.');
}

$safeFileName = preg_replace('/[^A-Za-z0-9._-]/', '_', $fileName);
header('Content-Type: ' . $mimeTypes[$extension]);
header('Content-Disposition: attachment; filename="' . $safeFileName . '"');
header('Content-Length: ' . filesize($filePath));
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store, max-age=0');
readfile($filePath);
exit;
