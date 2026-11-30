<?php
// Run daily from the operating system scheduler; this script is CLI-only.

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$_SERVER['SERVER_NAME'] = $_SERVER['SERVER_NAME'] ?? 'localhost';
require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/includes/internship_automation.php';

try {
    $completed = completeDueInternships();
    echo "Completed {$completed} due internship(s)." . PHP_EOL;
} catch (Throwable $error) {
    error_log('Error completing due internships: ' . $error->getMessage());
    fwrite(STDERR, 'Could not complete due internships.' . PHP_EOL);
    exit(1);
}