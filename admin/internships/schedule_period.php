<?php
// admin/internships/schedule_period.php - Apply one internship period to all pending placements in scope

$pageTitle = 'Schedule Internship Period';
$pageSubtitle = 'Apply shared internship dates to all pending placements';

define('REQUIRE_LOGIN', true);
define('REQUIRE_ADMIN', true);

require_once dirname(__DIR__, 2) . '/config/config.php';
require_once dirname(__DIR__, 2) . '/config/database.php';
require_once dirname(__DIR__, 2) . '/includes/functions.php';
require_once dirname(__DIR__, 2) . '/includes/auth_check.php';
require_once dirname(__DIR__, 2) . '/includes/audit_log.php';
require_once dirname(__DIR__, 2) . '/includes/mailer.php';
require_once dirname(__DIR__, 2) . '/includes/internship_periods.php';
require_once dirname(__DIR__, 2) . '/includes/email_queue.php';

$schemaReady = internshipPeriodScheduleTableExists();
$emailQueueReady = emailDeliveryQueueTableExists();
$currentPeriod = $schemaReady ? getCurrentInternshipPeriod() : null;
$startDate = trim((string)($_POST['start_date'] ?? ''));
$endDate = trim((string)($_POST['end_date'] ?? ''));
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = trim((string)($_POST['action'] ?? 'save'));
    if (!$schemaReady) {
        $errors[] = 'The shared internship schedule database update is not installed. Run database/20261126_add_shared_internship_period.sql and try again.';
    }
    if (!$emailQueueReady) {
        $errors[] = 'The email delivery queue database update is not installed. Run database/20261126_add_email_delivery_queue.sql and try again.';
    }
    if (!validateCsrf()) {
        $errors[] = 'Security validation failed. Please refresh and try again.';
    }
    if ($action === 'cancel') {
        if (!$currentPeriod) {
            $errors[] = 'There is no active internship schedule to cancel.';
        }
    } elseif ($action === 'save') {
        if (!validateDate($startDate)) {
            $errors[] = 'Enter a valid internship start date.';
        }
        if (!validateDate($endDate)) {
            $errors[] = 'Enter a valid internship end date.';
        }
        if (
            validateDate($startDate) &&
            validateDate($endDate) &&
            strtotime($endDate) < strtotime($startDate)
        ) {
            $errors[] = 'The internship end date must be on or after the start date.';
        }
    } else {
        $errors[] = 'Invalid schedule action.';
    }

    if (!$errors) {
        $transactionStarted = false;
        try {
            dbBeginTransaction();
            $transactionStarted = true;

            $updatedInternships = 0;
            if ($action === 'cancel') {
                $lockedSchedule = dbFetchOne(
                    "SELECT schedule_id, start_date, end_date
                     FROM internship_period_schedules
                     WHERE is_current = 1
                     ORDER BY schedule_id DESC
                     LIMIT 1
                     FOR UPDATE"
                );
                if (!$lockedSchedule) {
                    throw new RuntimeException('The active schedule was already cancelled. Refresh and try again.');
                }

                dbUpdate(
                    'internship_period_schedules',
                    ['is_current' => 0],
                    'schedule_id = ? AND is_current = 1',
                    [(int)$lockedSchedule['schedule_id']]
                );
                $startDate = $lockedSchedule['start_date'];
                $endDate = $lockedSchedule['end_date'];
                logAction(
                    (int)$_SESSION['user_id'],
                    'cancelled_shared_internship_period',
                    'internship_period_schedule',
                    (int)$lockedSchedule['schedule_id'],
                    "Cancelled shared internship period from {$startDate} to {$endDate}."
                );
                $message = 'The shared internship period from ' .
                    formatDate($startDate, 'd M Y') . ' to ' .
                    formatDate($endDate, 'd M Y') . ' has been cancelled by the administrator.';
                $subject = 'Internship period cancelled';
            } else {
                dbExecute(
                    'UPDATE internship_period_schedules SET is_current = 0 WHERE is_current = 1'
                );
                $scheduleId = (int)dbInsert('internship_period_schedules', [
                    'start_date' => $startDate,
                    'end_date' => $endDate,
                    'is_current' => 1,
                    'created_by' => (int)$_SESSION['user_id'],
                    'created_at' => date('Y-m-d H:i:s'),
                ]);
                if ($scheduleId <= 0) {
                    throw new RuntimeException('The shared internship period could not be saved.');
                }

                $updatedInternships = dbExecute(
                    "UPDATE internships
                     SET start_date = ?, end_date = ?
                     WHERE is_deleted = 0 AND status IN ('pending', 'in_progress')",
                    [$startDate, $endDate]
                )->rowCount();

                logAction(
                    (int)$_SESSION['user_id'],
                    'scheduled_shared_internship_period',
                    'internship_period_schedule',
                    $scheduleId,
                    "Set shared internship period from {$startDate} to {$endDate}; updated {$updatedInternships} current placements."
                );
                $message = 'The internship period is scheduled from ' .
                    formatDate($startDate, 'd M Y') . ' to ' .
                    formatDate($endDate, 'd M Y') . '.';
                $subject = 'Internship period scheduled';
            }

            if (!dbCommit()) {
                throw new RuntimeException('Could not save the internship period.');
            }
            $transactionStarted = false;

            $recipients = dbFetchAll(
                "SELECT u.user_id, u.email,
                        COALESCE(NULLIF(TRIM(s.full_name), ''), u.email) AS display_name,
                        'student' AS audience
                 FROM users u
                 JOIN students s ON s.user_id = u.user_id
                 WHERE u.role = 'student' AND u.status = 'active'
                   AND u.is_deleted = 0 AND u.email <> ''
                 UNION ALL
                 SELECT u.user_id, u.email,
                        COALESCE(NULLIF(TRIM(CONCAT_WS(' ', us.title, us.full_name)), ''), u.email) AS display_name,
                        'supervisor' AS audience
                 FROM university_supervisors us
                 JOIN users u ON u.user_id = us.user_id
                 WHERE u.status = 'active' AND u.is_deleted = 0
                   AND u.email <> ''
                 ORDER BY audience, user_id"
            );

            $inAppSent = 0;
            $inAppFailed = 0;
            $emailQueued = 0;
            $emailQueueFailed = 0;

            foreach ($recipients as $recipient) {
                $dashboardPath = $recipient['audience'] === 'supervisor'
                    ? '/supervisor/dashboard.php'
                    : '/student/dashboard.php';
                $recipientName = trim((string)$recipient['display_name']);
                if ($recipientName === '') {
                    $recipientName = 'there';
                }
                $personalizedMessage = 'Hello ' . $recipientName . ', ' . $message;
                try {
                    $notificationId = createNotification(
                        (int)$recipient['user_id'],
                        substr($personalizedMessage, 0, 255),
                        null
                    );
                    if ($notificationId && dbUpdate(
                        'notifications',
                        ['link' => BASE_URL . '/notifications/view.php?id=' . (int)$notificationId],
                        'notification_id = ? AND user_id = ?',
                        [(int)$notificationId, (int)$recipient['user_id']]
                    )) {
                        $inAppSent++;
                    } else {
                        $inAppFailed++;
                        error_log('Shared internship period notification failed for user ' . (int)$recipient['user_id']);
                    }
                } catch (Throwable $notificationError) {
                    $inAppFailed++;
                    error_log('Shared internship period notification failed: ' . $notificationError->getMessage());
                }

                try {
                    $safeName = htmlspecialchars($recipientName, ENT_QUOTES, 'UTF-8');
                    $dashboardUrl = BASE_URL . $dashboardPath;
                    $emailBody = '<p>Hello ' . $safeName . ',</p><p>' .
                        htmlspecialchars($message, ENT_QUOTES, 'UTF-8') .
                        '</p><p><a href="' . htmlspecialchars($dashboardUrl, ENT_QUOTES, 'UTF-8') .
                        '">View your dashboard</a></p>';
                    $emailText = 'Hello ' . $recipientName . ",\n\n" . $message .
                        "\n\nView your dashboard: " . $dashboardUrl;
                    if (queueEmail($recipient['email'], $subject, $emailBody, $emailText) > 0) {
                        $emailQueued++;
                    } else {
                        $emailQueueFailed++;
                        error_log('Shared internship period email could not be queued for user ' . (int)$recipient['user_id']);
                    }
                } catch (Throwable $mailError) {
                    $emailQueueFailed++;
                    error_log('Shared internship period email could not be queued: ' . $mailError->getMessage());
                }
            }

            $deliveryResult = 'Notifications: ' . $inAppSent . ' sent, ' . $inAppFailed .
                ' failed. Emails: ' . $emailQueued . ' queued, ' . $emailQueueFailed . ' could not be queued.';
            if ($action === 'cancel') {
                $flashMessage = 'The shared internship schedule was cancelled. ' . $deliveryResult;
            } else {
                $flashMessage = 'The shared internship period was saved. ' . $updatedInternships .
                    ' existing pending/in-progress placement(s) were updated. ' . $deliveryResult;
            }
            setFlash(
                $inAppFailed > 0 || $emailQueueFailed > 0 ? 'warning' : 'success',
                $flashMessage
            );
            redirect(BASE_URL . '/admin/internships/schedule_period.php');
            exit;
        } catch (Throwable $error) {
            if ($transactionStarted) {
                dbRollback();
            }
            error_log('Shared internship period scheduling failed: ' . $error->getMessage());
            $errors[] = $error instanceof RuntimeException
                ? $error->getMessage()
                : 'The internship period could not be applied. No placements were changed.';
        }
    }
}

$currentPeriod = $schemaReady ? getCurrentInternshipPeriod() : null;
$recipientCounts = $schemaReady ? dbFetchOne(
    "SELECT
        (SELECT COUNT(*) FROM users
         WHERE role = 'student' AND status = 'active' AND is_deleted = 0 AND email <> '') AS students,
        (SELECT COUNT(DISTINCT u.user_id)
         FROM university_supervisors us
         JOIN users u ON u.user_id = us.user_id
         WHERE u.status = 'active' AND u.is_deleted = 0 AND u.email <> '') AS supervisors"
) : ['students' => 0, 'supervisors' => 0];
$emailQueueCounts = $emailQueueReady ? dbFetchOne(
    "SELECT
        SUM(status = 'pending') AS pending,
        SUM(status = 'processing') AS processing,
        SUM(status = 'failed') AS failed
     FROM email_delivery_queue"
) : ['pending' => 0, 'processing' => 0, 'failed' => 0];

require_once dirname(__DIR__, 2) . '/includes/header.php';
?>

<section class="schedule-period-page">
    <div class="schedule-period-card">
        <header class="schedule-period-header">
            <h1>Schedule Internship Period</h1>
            <p>Set one system-wide internship period. It can be scheduled before any student placements exist.</p>
        </header>

        <?php displayFlash(); ?>

        <?php if (!$schemaReady): ?>
            <div class="alert alert-warning">
                Run <code>database/20261126_add_shared_internship_period.sql</code> to enable shared internship scheduling.
            </div>
        <?php endif; ?>

        <?php if ($currentPeriod): ?>
            <div class="current-period">
                <span>Current internship period</span>
                <strong><?php echo htmlspecialchars(formatDate($currentPeriod['start_date'], 'd M Y')); ?> – <?php echo htmlspecialchars(formatDate($currentPeriod['end_date'], 'd M Y')); ?></strong>
            </div>
        <?php endif; ?>

        <?php if ($errors): ?>
            <div class="alert alert-danger" role="alert">
                <?php foreach (array_unique($errors) as $error): ?>
                    <p><?php echo htmlspecialchars($error); ?></p>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <p class="schedule-notice">
            Saving applies these dates to current pending and in-progress placements, displays them on student and supervisor dashboards, and sends personalized in-app notifications and emails. No placements are created or assigned.
        </p>
        <?php if ($currentPeriod): ?>
            <p class="schedule-notice">
                Cancelling removes the active shared period from dashboards and future assignments. Existing placements keep their saved dates.
            </p>
        <?php endif; ?>

        <p class="recipient-count">
            Notifications will be sent to <?php echo (int)$recipientCounts['students']; ?> active students and
            <?php echo (int)$recipientCounts['supervisors']; ?> active supervisors.
        </p>

        <?php if ($emailQueueReady): ?>
            <div class="email-queue-status" role="status">
                <strong>Email delivery status</strong>
                <span><?php echo (int)$emailQueueCounts['pending']; ?> pending,
                    <?php echo (int)$emailQueueCounts['processing']; ?> processing,
                    <?php echo (int)$emailQueueCounts['failed']; ?> failed</span>
                <small>Queued emails are sent by the CLI worker <code>cron/send_queued_emails.php</code>.
                    On this Windows/XAMPP server, configure Windows Task Scheduler to run it every minute using
                    <code>C:\xampp\php\php.exe</code>. Until the worker runs, queued emails will not be delivered.</small>
            </div>
        <?php endif; ?>

        <?php if ($schemaReady): ?>
            <form method="POST" action="<?php echo BASE_URL; ?>/admin/internships/schedule_period.php">
                <?php echo csrfField(); ?>
                <div class="schedule-date-row">
                    <div class="form-group">
                        <label for="start_date">Internship start date</label>
                        <input class="form-control" type="date" id="start_date" name="start_date"
                               value="<?php echo htmlspecialchars($startDate !== '' ? $startDate : ($currentPeriod['start_date'] ?? '')); ?>" required>
                    </div>
                    <div class="form-group">
                        <label for="end_date">Internship end date</label>
                        <input class="form-control" type="date" id="end_date" name="end_date"
                               value="<?php echo htmlspecialchars($endDate !== '' ? $endDate : ($currentPeriod['end_date'] ?? '')); ?>" required>
                    </div>
                </div>
                <div class="schedule-actions">
                    <button class="btn btn-primary" type="submit"
                            onclick="return confirm('Set this shared internship period and notify all active students and supervisors?');">
                        Save and notify
                    </button>
                    <a class="btn btn-secondary" href="<?php echo BASE_URL; ?>/admin/internships/list_internships.php">Cancel</a>
                </div>
            </form>
            <?php if ($currentPeriod): ?>
                <form method="POST" action="<?php echo BASE_URL; ?>/admin/internships/schedule_period.php"
                      class="cancel-schedule-form"
                      onsubmit="return confirm('Cancel the shared internship period? All active students and supervisors will be notified.');">
                    <?php echo csrfField(); ?>
                    <input type="hidden" name="action" value="cancel">
                    <button class="btn btn-secondary" type="submit">Cancel scheduled period</button>
                </form>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</section>

<style>
    .schedule-period-page { max-width: 760px; margin: 0 auto; padding: 8px 0 32px; }
    .schedule-period-card { background: var(--card-bg); border: 1px solid var(--border-color); border-radius: 10px; padding: 28px; }
    .schedule-period-header { margin-bottom: 22px; }
    .schedule-period-header h1 { color: var(--primary-text); font-size: 24px; margin: 0 0 8px; }
    .schedule-period-header p { color: var(--secondary-text); line-height: 1.6; margin: 0; }
    .current-period { background: var(--page-bg); border: 1px solid var(--border-color); border-radius: 8px; display: flex; flex-direction: column; gap: 5px; margin: 18px 0; padding: 14px 16px; }
    .current-period span { color: var(--secondary-text); font-size: 12px; }
    .current-period strong { color: var(--primary-text); font-size: 16px; }
    .schedule-notice { color: var(--secondary-text); font-size: 13px; line-height: 1.6; margin: 0 0 10px; }
    .recipient-count { color: var(--secondary-text); font-size: 13px; margin: 0 0 20px; }
    .email-queue-status { display: flex; flex-direction: column; gap: 5px; margin: 0 0 20px; padding: 13px 15px; border: 1px solid var(--border-color); border-radius: 8px; color: var(--secondary-text); font-size: 13px; }
    .email-queue-status strong { color: var(--primary-text); }
    .email-queue-status small { line-height: 1.5; }
    .schedule-date-row { display: grid; gap: 18px; grid-template-columns: repeat(2, minmax(0, 1fr)); }
    .schedule-date-row .form-group { display: flex; flex-direction: column; gap: 7px; }
    .schedule-date-row label { color: var(--primary-text); font-size: 13px; font-weight: 600; }
    .schedule-actions { display: flex; flex-wrap: wrap; gap: 10px; margin-top: 20px; }
    .cancel-schedule-form { border-top: 1px solid var(--border-color); margin-top: 20px; padding-top: 16px; }
    .alert-danger { margin-bottom: 16px; }
    .alert-danger p { margin: 4px 0; }
    @media (max-width: 600px) {
        .schedule-period-page { padding: 0 12px 24px; }
        .schedule-period-card { padding: 20px 16px; }
        .schedule-date-row { grid-template-columns: 1fr; gap: 14px; }
    }
</style>

<?php require_once dirname(__DIR__, 2) . '/includes/footer.php'; ?>
