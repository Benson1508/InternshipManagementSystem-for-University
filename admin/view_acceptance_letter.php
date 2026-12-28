<?php
// admin/view_acceptance_letter.php - View an approved application's acceptance letter.

define('REQUIRE_LOGIN', true);
define('REQUIRE_ADMIN', true);

require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/auth_check.php';
require_once dirname(__DIR__) . '/includes/acceptance_letter.php';

if (($_SESSION['role'] ?? '') !== 'admin') {
    http_response_code(403);
    exit('Administrator access required.');
}

$applicationId = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);
if (!$applicationId || $applicationId <= 0) {
    http_response_code(400);
    exit('Invalid application.');
}

$application = dbFetchOne(
    "SELECT a.status, a.acceptance_letter_path, s.faculty_id
     FROM applications a
     JOIN students s ON s.student_id = a.student_id
     WHERE a.application_id = ?",
    [(int)$applicationId]
);
if (!$application || $application['status'] !== 'approved') {
    http_response_code(404);
    exit('Acceptance letter not found.');
}

$facultyScope = getFacultyScope();
if ($facultyScope !== null && (int)$application['faculty_id'] !== (int)$facultyScope) {
    http_response_code(403);
    exit('You do not have permission to view this acceptance letter.');
}

$expectedLetterPath = (int)$applicationId . '/acceptance_letter.pdf';
if ($application['acceptance_letter_path'] !== $expectedLetterPath) {
    http_response_code(404);
    exit('Acceptance letter not found.');
}

$basePath = realpath(APPLICATION_UPLOAD_PATH);
$letterPath = realpath(
    APPLICATION_UPLOAD_PATH . DIRECTORY_SEPARATOR
    . (int)$applicationId . DIRECTORY_SEPARATOR . 'acceptance_letter.pdf'
);
if (
    $basePath === false
    || $letterPath === false
    || strpos($letterPath, $basePath . DIRECTORY_SEPARATOR) !== 0
    || !is_file($letterPath)
    || !is_readable($letterPath)
) {
    http_response_code(404);
    exit('Acceptance letter not found.');
}

header('Content-Type: application/pdf');
header('Content-Disposition: inline; filename="acceptance-letter-' . (int)$applicationId . '.pdf"');
header('Content-Length: ' . filesize($letterPath));
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store, max-age=0');
readfile($letterPath);
exit;
