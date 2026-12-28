<?php
// admin/internships/start_pending.php - Start the shared internship period

$pageTitle = 'Start Internship';
$pageSubtitle = 'Start the shared internship countdown for all students';

define('REQUIRE_LOGIN', true);
define('REQUIRE_ADMIN', true);

require_once dirname(__DIR__, 2) . '/config/config.php';
require_once dirname(__DIR__, 2) . '/config/database.php';
require_once dirname(__DIR__, 2) . '/includes/functions.php';
require_once dirname(__DIR__, 2) . '/includes/auth_check.php';
require_once dirname(__DIR__, 2) . '/includes/audit_log.php';
require_once dirname(__DIR__, 2) . '/includes/internship_periods.php';

$schemaReady = internshipPeriodScheduleTableExists();
$startSchemaReady = $schemaReady && internshipPeriodStartColumnsExist();
$currentPeriod = $schemaReady ? getCurrentInternshipPeriod() : null;
$today = date('Y-m-d');
$startDateIsValid = $currentPeriod && validateDate($currentPeriod['start_date']);
$startDateReached = $startDateIsValid && $currentPeriod['start_date'] <= $today;
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$schemaReady) {
        $errors[] = 'The shared internship schedule database update is not installed.';
    }
    if (!$startSchemaReady) {
        $errors[] = 'Run database/20261126_add_shared_internship_start.sql before starting the shared period.';
    }
    if (!validateCsrf()) {
        $errors[] = 'Security validation failed. Please refresh and try again.';
    }
    if (!$currentPeriod) {
        $errors[] = 'Schedule the shared internship period before starting it.';
    } elseif (!empty($currentPeriod['started_at'])) {
        $errors[] = 'The shared internship period has already been started.';
    } elseif (!$startDateIsValid) {
        $errors[] = 'The scheduled internship start date is invalid. Update the schedule before starting the period.';
    } elseif (!$startDateReached) {
        $errors[] = 'The shared internship period cannot be started before its scheduled start date of ' .
            formatDate($currentPeriod['start_date'], 'd M Y') . '.';
    }

    if (!$errors) {
        $transactionStarted = false;
        try {
            dbBeginTransaction();
            $transactionStarted = true;

            $lockedPeriod = dbFetchOne(
                "SELECT schedule_id, start_date, end_date, started_at
                 FROM internship_period_schedules
                 WHERE is_current = 1
                 ORDER BY schedule_id DESC
                 LIMIT 1
                 FOR UPDATE"
            );
            if (!$lockedPeriod) {
                throw new RuntimeException('There is no active internship schedule to start.');
            }
            if (!empty($lockedPeriod['started_at'])) {
                throw new RuntimeException('The shared internship period has already been started.');
            }
            if (!validateDate($lockedPeriod['start_date'])) {
                throw new RuntimeException('The scheduled internship start date is invalid. Update the schedule before starting the period.');
            }
            if ($lockedPeriod['start_date'] > date('Y-m-d')) {
                throw new RuntimeException(
                    'The shared internship period cannot be started before its scheduled start date of ' .
                    formatDate($lockedPeriod['start_date'], 'd M Y') . '.'
                );
            }

            $startedAt = date('Y-m-d H:i:s');
            $updated = dbExecute(
                "UPDATE internship_period_schedules
                 SET started_at = ?, started_by = ?
                 WHERE schedule_id = ? AND is_current = 1 AND started_at IS NULL",
                [$startedAt, (int)$_SESSION['user_id'], (int)$lockedPeriod['schedule_id']]
            );
            if ($updated->rowCount() !== 1) {
                throw new RuntimeException('The internship period could not be started. Refresh and try again.');
            }

            logAction(
                (int)$_SESSION['user_id'],
                'started_shared_internship_period',
                'internship_period_schedule',
                (int)$lockedPeriod['schedule_id'],
                'Started the shared internship countdown for all students from ' .
                    $lockedPeriod['start_date'] . ' to ' . $lockedPeriod['end_date'] . '.'
            );

            if (!dbCommit()) {
                throw new RuntimeException('Could not save the internship start.');
            }
            $transactionStarted = false;

            setFlash(
                'success',
                'The shared internship period has started. All students now see the same countdown, regardless of placement or location.'
            );
            redirect(BASE_URL . '/admin/internships/start_pending.php');
            exit;
        } catch (Throwable $error) {
            if ($transactionStarted) {
                dbRollback();
            }
            error_log('Shared internship period start failed: ' . $error->getMessage());
            $errors[] = $error instanceof RuntimeException
                ? $error->getMessage()
                : 'The shared internship period could not be started.';
        }
    }
}

$currentPeriod = $schemaReady ? getCurrentInternshipPeriod() : null;
require_once dirname(__DIR__, 2) . '/includes/header.php';
?>

<section class="start-shared-period-page">
    <header class="start-shared-period-header">
        <div>
            <h1>Start Internship</h1>
            <p>Start one countdown for all students. Their placement location does not affect the shared internship period.</p>
        </div>
        <a class="btn btn-secondary" href="<?php echo BASE_URL; ?>/admin/internships/list_internships.php">Back to Internships</a>
    </header>

    <?php displayFlash(); ?>

    <?php if ($errors): ?>
        <div class="alert alert-danger" role="alert">
            <?php foreach (array_unique($errors) as $error): ?>
                <p><?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></p>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <div class="start-shared-period-card">
        <?php if (!$schemaReady): ?>
            <p>The shared schedule database update is not installed.</p>
            <p>Run <code>database/20261126_add_shared_internship_period.sql</code> and <code>database/20261126_add_shared_internship_start.sql</code>.</p>
                <?php elseif (!$startSchemaReady): ?>
                    <p>Install the shared internship start database update before starting the period.</p>
                    <p>Run <code>database/20261126_add_shared_internship_start.sql</code>.</p>
        <?php elseif (!$currentPeriod): ?>
            <p>No internship period has been scheduled yet.</p>
            <a class="btn btn-primary" href="<?php echo BASE_URL; ?>/admin/internships/schedule_period.php">Schedule Internship Period</a>
        <?php else: ?>
            <div class="shared-period-dates">
                <span>Scheduled internship period</span>
                <strong>
                    <?php echo htmlspecialchars(formatDate($currentPeriod['start_date'], 'd M Y')); ?>
                    &ndash;
                    <?php echo htmlspecialchars(formatDate($currentPeriod['end_date'], 'd M Y')); ?>
                </strong>
            </div>

            <?php if (!empty($currentPeriod['started_at'])): ?>
                <p class="start-period-status">
                    The shared countdown is active for all students. Started
                    <?php echo htmlspecialchars(formatDate($currentPeriod['started_at'], 'd M Y H:i')); ?>.
                </p>
            <?php elseif (!$startDateIsValid): ?>
                <p class="start-period-status">
                    The scheduled internship start date is invalid. Update the schedule before starting the period.
                </p>
            <?php elseif (!$startDateReached): ?>
                <p class="start-period-status">
                    This period is scheduled to begin on
                    <strong><?php echo htmlspecialchars(formatDate($currentPeriod['start_date'], 'd M Y')); ?></strong>.
                    The system will start it automatically on that date.
                </p>
            <?php else: ?>
                <p class="start-period-status">
                    The shared countdown starts automatically on the scheduled date. You can also start it manually now if needed. No placement records are required.
                </p>
                <form method="POST" action="<?php echo BASE_URL; ?>/admin/internships/start_pending.php"
                      onsubmit="return confirm('Start the shared internship countdown for all students?');">
                    <?php echo csrfField(); ?>
                    <button class="btn btn-primary" type="submit">Start Internship</button>
                </form>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</section>

<style>
    .start-shared-period-page { max-width: 860px; margin: 0 auto; }
    .start-shared-period-header { display: flex; justify-content: space-between; align-items: flex-start; gap: 16px; flex-wrap: wrap; margin-bottom: 20px; }
    .start-shared-period-header h1 { margin: 0 0 6px; color: var(--primary-text); font-size: 24px; }
    .start-shared-period-header p { margin: 0; color: var(--secondary-text); line-height: 1.5; }
    .start-shared-period-card { background: var(--card-bg); border: 1px solid var(--border-color); border-radius: 10px; padding: 24px; }
    .shared-period-dates { display: flex; flex-direction: column; gap: 6px; margin-bottom: 14px; }
    .shared-period-dates span { color: var(--secondary-text); font-size: 13px; }
    .shared-period-dates strong { color: var(--primary-text); font-size: 18px; }
    .start-period-status { color: var(--secondary-text); line-height: 1.6; margin: 0 0 18px; }
    @media (max-width: 600px) { .start-shared-period-page { padding: 0 12px; } .start-shared-period-card { padding: 18px; } }
</style>

<?php require_once dirname(__DIR__, 2) . '/includes/footer.php'; ?>
