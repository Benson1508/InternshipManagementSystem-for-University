<?php
// Run daily from the operating system scheduler; this script is CLI-only.

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$_SERVER['SERVER_NAME'] = $_SERVER['SERVER_NAME'] ?? 'localhost';
require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/includes/supervision_automation.php';

try {
    $notified = notifyExpiredSupervisionPeriods();
    echo "Notified admins and supervisors about {$notified} expired supervision period(s)." . PHP_EOL;
} catch (Throwable $error) {
    error_log('Error notifying admins about expired supervisions: ' . $error->getMessage());
    fwrite(STDERR, 'Could not process expired supervision periods.' . PHP_EOL);
    exit(1);
}
