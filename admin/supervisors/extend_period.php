<?php
// admin/supervisors/extend_period.php
// Sets the First and Second Supervision windows for active assignments in scope.

$pageTitle = 'Set Supervision Periods';
$pageSubtitle = 'Set the date windows for First and Second Supervision';

define('REQUIRE_LOGIN', true);
define('REQUIRE_ADMIN', true);

require_once dirname(__DIR__, 2) . '/config/config.php';
require_once dirname(__DIR__, 2) . '/config/database.php';
require_once dirname(__DIR__, 2) . '/includes/functions.php';
require_once dirname(__DIR__, 2) . '/includes/auth_check.php';
require_once dirname(__DIR__, 2) . '/includes/audit_log.php';

$today = date('Y-m-d');
$facultyScope = getFacultyScope();
$facultyCondition = $facultyScope !== null ? ' AND s.faculty_id = ?' : '';
$facultyParams = $facultyScope !== null ? [(int)$facultyScope] : [];
$assignmentSql = "SELECT sa.assignment_id
                  FROM supervisor_assignments sa
                  JOIN internships i ON i.internship_id = sa.internship_id
                  JOIN students s ON s.student_id = i.student_id
                  WHERE sa.status = 'active'
                    AND i.is_deleted = 0
                    $facultyCondition";
$activeAssignments = dbFetchAll(
    $assignmentSql . ' ORDER BY sa.assignment_id',
    $facultyParams
);
$dates = [
    'p1_start' => '',
    'p1_end' => '',
    'p2_start' => '',
    'p2_end' => '',
];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validateCsrf()) {
        $errors[] = 'Security validation failed. Please refresh and try again.';
    }

    foreach ($dates as $field => $unused) {
        $dates[$field] = is_string($_POST[$field] ?? null)
            ? trim($_POST[$field])
            : '';
    }

    $dateLabels = [
        'p1_start' => 'First Supervision start date',
        'p1_end' => 'First Supervision end date',
        'p2_start' => 'Second Supervision start date',
        'p2_end' => 'Second Supervision end date',
    ];
    foreach ($dateLabels as $field => $label) {
        $value = $dates[$field];
        $parsedDate = DateTime::createFromFormat('!Y-m-d', $value);
        $dateErrors = DateTime::getLastErrors();
        $isValidDate = $parsedDate
            && $parsedDate->format('Y-m-d') === $value
            && ($dateErrors === false || ($dateErrors['warning_count'] === 0 && $dateErrors['error_count'] === 0));
        if (!$isValidDate || $value < $today) {
            $errors[] = $label . ' must be a valid date that is today or later.';
        }
    }

    if ($dates['p1_end'] !== '' && $dates['p1_start'] !== '' && $dates['p1_end'] < $dates['p1_start']) {
        $errors[] = 'First Supervision end date must be on or after its start date.';
    }
    if ($dates['p2_start'] !== '' && $dates['p1_end'] !== '' && $dates['p2_start'] < $dates['p1_end']) {
        $errors[] = 'Second Supervision must start on or after First Supervision ends.';
    }
    if ($dates['p2_end'] !== '' && $dates['p2_start'] !== '' && $dates['p2_end'] < $dates['p2_start']) {
        $errors[] = 'Second Supervision end date must be on or after its start date.';
    }

    if (!$errors) {
        try {
            dbBeginTransaction();
            $assignments = dbFetchAll(
                $assignmentSql . ' ORDER BY sa.assignment_id FOR UPDATE',
                $facultyParams
            );
            if (!$assignments) {
                dbRollback();
                setFlash('warning', 'There are no active supervisor assignments in your scope to update.');
                redirect(BASE_URL . '/admin/supervisors/extend_period.php');
                exit;
            }

            $updatedCount = 0;
            $createdCount = 0;
            $firstPeriodId = null;
            $periodWindows = [
                1 => ['label' => 'First Supervision', 'start' => $dates['p1_start'], 'end' => $dates['p1_end']],
                2 => ['label' => 'Second Supervision', 'start' => $dates['p2_start'], 'end' => $dates['p2_end']],
            ];

            foreach ($assignments as $assignment) {
                foreach ($periodWindows as $periodNumber => $window) {
                    $existingPeriods = dbFetchAll(
                        "SELECT period_id, status
                         FROM supervision_periods
                         WHERE assignment_id = ? AND period_number = ?
                         ORDER BY period_id
                         FOR UPDATE",
                        [(int)$assignment['assignment_id'], $periodNumber]
                    );

                    if (!$existingPeriods) {
                        $periodId = dbInsert('supervision_periods', [
                            'assignment_id' => (int)$assignment['assignment_id'],
                            'period_number' => $periodNumber,
                            'period_label' => $window['label'],
                            'start_date' => $window['start'],
                            'expected_end_date' => $window['end'],
                            'status' => 'pending',
                            'created_at' => date('Y-m-d H:i:s'),
                        ]);
                        if (!$periodId) {
                            throw new RuntimeException('Failed to create a supervision period.');
                        }
                        $createdCount++;
                        $firstPeriodId = $firstPeriodId ?: (int)$periodId;
                        $logAction = 'scheduled';
                    } else {
                        $logAction = 'rescheduled';
                        foreach ($existingPeriods as $period) {
                            if ($period['status'] !== 'pending') {
                                continue;
                            }
                            if (!dbUpdate(
                                'supervision_periods',
                                [
                                    'start_date' => $window['start'],
                                    'expected_end_date' => $window['end'],
                                    'expired_notified_at' => null,
                                ],
                                'period_id = ? AND status = ?',
                                [(int)$period['period_id'], 'pending']
                            )) {
                                throw new RuntimeException('Failed to update a supervision period.');
                            }
                            $updatedCount++;
                            $firstPeriodId = $firstPeriodId ?: (int)$period['period_id'];
                            dbInsert('supervision_log', [
                                'period_id' => (int)$period['period_id'],
                                'assignment_id' => (int)$assignment['assignment_id'],
                                'action' => $logAction,
                                'actor_id' => $_SESSION['user_id'],
                                'note' => sprintf(
                                    '%s scheduled %s to %s by admin.',
                                    $window['label'],
                                    $window['start'],
                                    $window['end']
                                ),
                                'created_at' => date('Y-m-d H:i:s'),
                            ]);
                        }
                        continue;
                    }

                    dbInsert('supervision_log', [
                        'period_id' => (int)$periodId,
                        'assignment_id' => (int)$assignment['assignment_id'],
                        'action' => $logAction,
                        'actor_id' => $_SESSION['user_id'],
                        'note' => sprintf(
                            '%s scheduled %s to %s by admin.',
                            $window['label'],
                            $window['start'],
                            $window['end']
                        ),
                        'created_at' => date('Y-m-d H:i:s'),
                    ]);
                }
            }

            if ($firstPeriodId !== null && function_exists('logAction')) {
                logAction(
                    $_SESSION['user_id'],
                    'set_supervision_period_windows',
                    'supervision_period',
                    $firstPeriodId,
                    sprintf(
                        'Set First Supervision %s to %s and Second Supervision %s to %s for %d assignments',
                        $dates['p1_start'],
                        $dates['p1_end'],
                        $dates['p2_start'],
                        $dates['p2_end'],
                        count($assignments)
                    )
                );
            }

            dbCommit();
            if ($updatedCount === 0 && $createdCount === 0) {
                setFlash('warning', 'No pending periods were changed; completed supervision periods were left unchanged.');
            } else {
                setFlash(
                    'success',
                    sprintf(
                        'Supervision windows applied to %d active assignment%s: %d pending period%s updated and %d missing period%s created.',
                        count($assignments),
                        count($assignments) === 1 ? '' : 's',
                        $updatedCount,
                        $updatedCount === 1 ? '' : 's',
                        $createdCount,
                        $createdCount === 1 ? '' : 's'
                    )
                );
            }
        } catch (Throwable $error) {
            if (db()->getConnection()->inTransaction()) {
                dbRollback();
            }
            error_log('Error setting supervision period windows: ' . $error->getMessage());
            setFlash('error', 'An error occurred while setting the supervision period windows.');
        }

        redirect(BASE_URL . '/admin/supervisors/extend_period.php');
        exit;
    }
}

require_once dirname(__DIR__, 2) . '/includes/header.php';
?>

<div class="card">
    <div class="card-header">
        <h3 class="card-title"><?php echo $facultyScope === null ? 'Set for All Faculties' : 'Set for Your Faculty'; ?></h3>
    </div>
    <div class="card-body">
        <?php if (!empty($errors)): ?>
            <div class="alert alert-danger">
                <strong>Please correct the following:</strong>
                <ul>
                    <?php foreach ($errors as $error): ?>
                        <li><?php echo htmlspecialchars($error); ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <?php if (!$activeAssignments): ?>
            <p class="text-muted">There are no active supervisor assignments<?php echo $facultyScope === null ? ' across all faculties.' : ' in your faculty.'; ?></p>
        <?php else: ?>
            <p>
                Choose date windows for both supervision visits. They will be applied to pending periods
                for active assignments<?php echo $facultyScope === null ? ' across all faculties.' : ' in your faculty.'; ?>
                Missing periods will be created; completed periods will not be changed.
                To extend one expired period, open its assignment from <a href="<?php echo BASE_URL; ?>/admin/supervisors/list_assignments.php">Manage Supervisor Assignments</a>.
            </p>
            <form method="POST" action="">
                <?php echo csrfField(); ?>
                <div class="period-box">
                    <h4>First Supervision</h4>
                    <div class="form-row">
                        <div class="form-group">
                            <label for="p1_start">Start date</label>
                            <input id="p1_start" name="p1_start" type="date" class="form-control"
                                   min="<?php echo htmlspecialchars($today); ?>"
                                   value="<?php echo htmlspecialchars($dates['p1_start']); ?>" required>
                        </div>
                        <div class="form-group">
                            <label for="p1_end">End date</label>
                            <input id="p1_end" name="p1_end" type="date" class="form-control"
                                   min="<?php echo htmlspecialchars($today); ?>"
                                   value="<?php echo htmlspecialchars($dates['p1_end']); ?>" required>
                        </div>
                    </div>
                </div>
                <div class="period-box">
                    <h4>Second Supervision</h4>
                    <div class="form-row">
                        <div class="form-group">
                            <label for="p2_start">Start date</label>
                            <input id="p2_start" name="p2_start" type="date" class="form-control"
                                   min="<?php echo htmlspecialchars($today); ?>"
                                   value="<?php echo htmlspecialchars($dates['p2_start']); ?>" required>
                        </div>
                        <div class="form-group">
                            <label for="p2_end">End date</label>
                            <input id="p2_end" name="p2_end" type="date" class="form-control"
                                   min="<?php echo htmlspecialchars($today); ?>"
                                   value="<?php echo htmlspecialchars($dates['p2_end']); ?>" required>
                        </div>
                    </div>
                </div>
                <button type="submit" class="btn btn-primary"
                        onclick="return confirm('Apply these date windows to active assignments<?php echo $facultyScope === null ? ' across all faculties' : ' in your faculty'; ?>? Completed periods will not change.');">
                    Save Supervision Periods
                </button>
                <a href="<?php echo BASE_URL; ?>/admin/supervisors/list_assignments.php" class="btn btn-secondary">
                    Cancel
                </a>
            </form>
        <?php endif; ?>
    </div>
</div>

<?php require_once dirname(__DIR__, 2) . '/includes/footer.php'; ?>
