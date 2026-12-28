<?php
// Run every minute from the operating system scheduler; this script is CLI-only.

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$_SERVER['SERVER_NAME'] = $_SERVER['SERVER_NAME'] ?? 'localhost';
$_SERVER['HTTP_HOST'] = $_SERVER['HTTP_HOST'] ?? 'localhost';
$_SERVER['DOCUMENT_ROOT'] = $_SERVER['DOCUMENT_ROOT'] ?? dirname(__DIR__, 2);
require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/mailer.php';
require_once dirname(__DIR__) . '/includes/email_queue.php';
require_once dirname(__DIR__) . '/includes/internship_periods.php';
require_once dirname(__DIR__) . '/includes/internship_period_automation.php';
require_once dirname(__DIR__) . '/includes/supervision_automation.php';

$sent = 0;
$failed = 0;
$batchSize = 10;

try {
    try {
        $expiredSupervisionsNotified = notifyExpiredSupervisionPeriods();
        if ($expiredSupervisionsNotified > 0) {
            error_log(
                'Supervision expiry automation: notified admins and supervisors about '
                . $expiredSupervisionsNotified . ' inactive period(s).'
            );
        }
    } catch (Throwable $supervisionError) {
        error_log('Supervision expiry automation failed: ' . $supervisionError->getMessage());
    }

    $automationResult = processSharedInternshipPeriodAutomation();
    if (
        $automationResult['periods_started'] > 0
        || $automationResult['reminders_queued'] > 0
        || $automationResult['start_emails_queued'] > 0
    ) {
        error_log(
            'Shared internship automation: started ' . $automationResult['periods_started'] .
            ' period(s), queued ' . $automationResult['reminders_queued'] .
            ' reminder email(s) and ' . $automationResult['start_emails_queued'] .
            ' start email(s), created ' . $automationResult['notifications_created'] . ' notification(s).'
        );
    }

    $now = date('Y-m-d H:i:s');
    $staleBefore = date('Y-m-d H:i:s', time() - 15 * 60);
    $queueItems = dbFetchAll(
        "SELECT email_id
         FROM email_delivery_queue
         WHERE (status = 'pending' AND available_at <= ?)
            OR (status = 'processing' AND locked_at < ?)
         ORDER BY email_id
         LIMIT {$batchSize}",
        [$now, $staleBefore]
    );

    foreach ($queueItems as $queueItem) {
        $emailId = (int)$queueItem['email_id'];
        $now = date('Y-m-d H:i:s');
        $staleBefore = date('Y-m-d H:i:s', time() - 15 * 60);
        $claimed = dbExecute(
            "UPDATE email_delivery_queue
             SET status = 'processing', attempts = attempts + 1, locked_at = ?
             WHERE email_id = ?
               AND (
                    (status = 'pending' AND available_at <= ?)
                    OR (status = 'processing' AND locked_at < ?)
               )",
            [$now, $emailId, $now, $staleBefore]
        )->rowCount();
        if ($claimed !== 1) {
            continue;
        }

        $email = dbFetchOne(
            'SELECT recipient_email, subject, body, alt_body, attempts
             FROM email_delivery_queue
             WHERE email_id = ?',
            [$emailId]
        );
        if (!$email) {
            throw new RuntimeException('Claimed email queue record could not be loaded.');
        }

        try {
            if (sendEmail(
                $email['recipient_email'],
                $email['subject'],
                $email['body'],
                $email['alt_body'] ?? ''
            )) {
                dbExecute(
                    "UPDATE email_delivery_queue
                     SET status = 'sent', sent_at = ?, locked_at = NULL, last_error = NULL
                     WHERE email_id = ?",
                    [date('Y-m-d H:i:s'), $emailId]
                );
                $sent++;
                continue;
            }
            $errorMessage = 'SMTP delivery returned false. See the PHP error log for details.';
        } catch (Throwable $mailError) {
            $errorMessage = $mailError->getMessage();
        }

        $attempts = (int)$email['attempts'];
        $status = $attempts >= 3 ? 'failed' : 'pending';
        $retryAfter = date('Y-m-d H:i:s', time() + 10 * 60);
        dbExecute(
            'UPDATE email_delivery_queue
             SET status = ?, available_at = ?,
                 locked_at = NULL, last_error = ?
             WHERE email_id = ?',
            [$status, $retryAfter, substr($errorMessage, 0, 2000), $emailId]
        );
        $failed++;
        error_log('Queued email delivery failed for queue item ' . $emailId . ': ' . $errorMessage);
    }

    echo "Sent {$sent} queued email(s); {$failed} delivery attempt(s) failed." . PHP_EOL;
} catch (Throwable $error) {
    error_log('Queued email worker failed: ' . $error->getMessage());
    fwrite(STDERR, 'Could not process queued emails.' . PHP_EOL);
    exit(1);
}
