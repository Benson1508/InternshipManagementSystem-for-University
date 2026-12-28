<?php

require_once __DIR__ . '/email_queue.php';

function notifyStudentInternshipStarted(
    int $internshipId,
    int $studentUserId,
    string $studentEmail,
    string $studentName,
    string $internshipTitle,
    string $companyName
): array {
    $delivery = [
        'dashboard' => false,
        'email_queued' => false,
    ];
    $dashboardUrl = BASE_URL . '/student/dashboard.php';

    try {
        $delivery['dashboard'] = (bool)createNotification(
            $studentUserId,
            'Your internship has started and is now in progress.',
            $dashboardUrl
        );
        if (!$delivery['dashboard']) {
            error_log('Internship start dashboard notification failed for internship #' . $internshipId . '.');
        }
    } catch (Throwable $error) {
        error_log(
            'Internship start dashboard notification failed for internship #' .
            $internshipId . ': ' . $error->getMessage()
        );
    }

    if (!filter_var($studentEmail, FILTER_VALIDATE_EMAIL)) {
        error_log('Internship start email not queued for internship #' . $internshipId . ': invalid student email.');
        return $delivery;
    }

    $recipientName = trim($studentName) !== '' ? trim($studentName) : 'there';
    $safeName = htmlspecialchars($recipientName, ENT_QUOTES, 'UTF-8');
    $safeTitle = htmlspecialchars($internshipTitle, ENT_QUOTES, 'UTF-8');
    $safeCompany = htmlspecialchars($companyName, ENT_QUOTES, 'UTF-8');
    $safeDashboardUrl = htmlspecialchars($dashboardUrl, ENT_QUOTES, 'UTF-8');
    $emailBody = '<p>Hello ' . $safeName . ',</p>' .
        '<p>Your internship <strong>' . $safeTitle . '</strong> at <strong>' . $safeCompany .
        '</strong> has started and is now in progress.</p>' .
        '<p><a href="' . $safeDashboardUrl . '">View your dashboard</a></p>';
    $altBody = 'Hello ' . $recipientName . ",\n\nYour internship " . $internshipTitle .
        ' at ' . $companyName . " has started and is now in progress.\n\n" .
        'View your dashboard: ' . $dashboardUrl;

    try {
        $delivery['email_queued'] = queueEmail(
            $studentEmail,
            'Your internship has started',
            $emailBody,
            $altBody
        ) > 0;
        if (!$delivery['email_queued']) {
            error_log('Internship start email could not be queued for internship #' . $internshipId . '.');
        }
    } catch (Throwable $error) {
        error_log(
            'Internship start email could not be queued for internship #' .
            $internshipId . ': ' . $error->getMessage()
        );
    }

    return $delivery;
}
