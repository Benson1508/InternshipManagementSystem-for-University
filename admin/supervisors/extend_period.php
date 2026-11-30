<?php
// admin/supervisors/extend_period.php
// Extends one expired supervision period type across all active assignments.

$pageTitle = 'Extend Supervision Period';
$pageSubtitle = 'Set a new end date for all supervisors with an expired period';

define('REQUIRE_LOGIN', true);
define('REQUIRE_MAIN_ADMIN', true);

require_once dirname(__DIR__, 2) . '/config/config.php';
require_once dirname(__DIR__, 2) . '/config/database.php';
require_once dirname(__DIR__, 2) . '/includes/functions.php';
require_once dirname(__DIR__, 2) . '/includes/auth_check.php';
require_once dirname(__DIR__, 2) . '/includes/audit_log.php';

$today = date('Y-m-d');
$periodTypes = dbFetchAll(
    "SELECT sp.period_number, MIN(sp.period_label) AS period_label
     FROM supervision_periods sp
     JOIN supervisor_assignments sa ON sa.assignment_id = sp.assignment_id
     JOIN internships i ON i.internship_id = sa.internship_id
     WHERE sp.status = 'pending'
       AND sp.expected_end_date < ?
       AND sa.status = 'active'
       AND i.is_deleted = 0
     GROUP BY sp.period_number
     ORDER BY sp.period_number",
    [$today]
);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validateCsrf()) {
        redirect(BASE_URL . '/admin/supervisors/extend_period.php');
        exit;
    }

    $periodNumber = filter_var($_POST['period_number'] ?? null, FILTER_VALIDATE_INT);
    $newEndDate = is_string($_POST['new_end_date'] ?? null)
        ? trim($_POST['new_end_date'])
        : '';
    $parsedDate = DateTime::createFromFormat('!Y-m-d', $newEndDate);
    $dateErrors = DateTime::getLastErrors();
    $isValidDate = $parsedDate
        && $parsedDate->format('Y-m-d') === $newEndDate
        && ($dateErrors === false || ($dateErrors['warning_count'] === 0 && $dateErrors['error_count'] === 0));

    if (!$periodNumber || $periodNumber < 1 || !$isValidDate || $newEndDate <= $today) {
        setFlash('error', 'Choose a supervision period and a valid future end date.');
        redirect(BASE_URL . '/admin/supervisors/extend_period.php');
        exit;
    }

    try {
        dbBeginTransaction();

        $periods = dbFetchAll(
            "SELECT sp.period_id, sp.assignment_id, sp.period_label
             FROM supervision_periods sp
             JOIN supervisor_assignments sa ON sa.assignment_id = sp.assignment_id
             JOIN internships i ON i.internship_id = sa.internship_id
             WHERE sp.period_number = ?
               AND sp.status = 'pending'
               AND sp.expected_end_date < ?
               AND sa.status = 'active'
               AND i.is_deleted = 0
             FOR UPDATE",
            [$periodNumber, $today]
        );

        if (!$periods) {
            dbRollback();
            setFlash('warning', 'No active supervisors have a pending, expired period of that type.');
            redirect(BASE_URL . '/admin/supervisors/extend_period.php');
            exit;
        }

        foreach ($periods as $period) {
            dbUpdate(
                'supervision_periods',
                [
                    'expected_end_date' => $newEndDate,
                    'expired_notified_at' => null,
                ],
                'period_id = ? AND status = ?',
                [(int)$period['period_id'], 'pending']
            );

            try {
                dbInsert('supervision_log', [
                    'period_id' => (int)$period['period_id'],
                    'assignment_id' => (int)$period['assignment_id'],
                    'action' => 'extended',
                    'actor_id' => $_SESSION['user_id'],
                    'note' => 'Extended by admin to ' . $newEndDate,
                    'created_at' => date('Y-m-d H:i:s'),
                ]);
            } catch (Throwable $error) {
                error_log('supervision_log insert failed (admin extension): ' . $error->getMessage());
            }
        }

        if (function_exists('logAction')) {
            logAction(
                $_SESSION['user_id'],
                'extended_supervision_periods',
                'supervision_period',
                (int)$periods[0]['period_id'],
                sprintf(
                    'Extended %s for %d supervisors to %s',
                    $periods[0]['period_label'],
                    count($periods),
                    $newEndDate
                )
            );
        }

        dbCommit();
        setFlash(
            'success',
            sprintf(
                '%s extended to %s for %d supervisor%s.',
                $periods[0]['period_label'],
                formatDate($newEndDate, 'd M Y'),
                count($periods),
                count($periods) === 1 ? '' : 's'
            )
        );
    } catch (Throwable $error) {
        if (db()->getConnection()->inTransaction()) {
            dbRollback();
        }
        error_log('Error extending supervision periods: ' . $error->getMessage());
        setFlash('error', 'An error occurred while extending the supervision periods.');
    }

    redirect(BASE_URL . '/admin/supervisors/extend_period.php');
    exit;
}

require_once dirname(__DIR__, 2) . '/includes/header.php';
?>

<div class="card">
    <div class="card-header">
        <h3 class="card-title">Extend for All Supervisors</h3>
    </div>
    <div class="card-body">
        <?php if (!$periodTypes): ?>
            <p class="text-muted">There are no expired pending supervision periods to extend.</p>
        <?php else: ?>
            <p>Select the period type and new end date. The new date will apply to all active supervisors whose period of that type has expired and is still pending.</p>
            <form method="POST" action="">
                <?php echo csrfField(); ?>
                <div class="form-group">
                    <label for="period_number">Supervision period</label>
                    <select id="period_number" name="period_number" class="form-control" required>
                        <?php foreach ($periodTypes as $periodType): ?>
                            <option value="<?php echo (int)$periodType['period_number']; ?>">
                                <?php echo htmlspecialchars($periodType['period_label']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label for="new_end_date">New end date</label>
                    <input id="new_end_date" name="new_end_date" type="date"
                           class="form-control" min="<?php echo htmlspecialchars(date('Y-m-d', strtotime($today . ' +1 day'))); ?>"
                           required>
                </div>
                <button type="submit" class="btn btn-primary"
                        onclick="return confirm('Extend this period for all supervisors with an expired pending period?');">
                    Extend for All Supervisors
                </button>
                <a href="<?php echo BASE_URL; ?>/admin/supervisors/list_assignments.php" class="btn btn-secondary">
                    Cancel
                </a>
            </form>
        <?php endif; ?>
    </div>
</div>

<?php require_once dirname(__DIR__, 2) . '/includes/footer.php'; ?>
