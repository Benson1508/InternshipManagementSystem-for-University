<?php
// supervisor/dashboard.php
// University supervisor's dashboard - lists assigned students and
// their supervision periods.

$pageTitle = 'Supervisor Dashboard';
$pageSubtitle = 'Your assigned students and supervision periods';

define('REQUIRE_LOGIN', true);
define('REQUIRE_ROLE', 'supervisor');

require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/auth_check.php';
require_once dirname(__DIR__) . '/includes/supervision_automation.php';
require_once dirname(__DIR__) . '/includes/university_evaluations.php';
require_once dirname(__DIR__) . '/includes/internship_periods.php';

$sharedInternshipPeriod = getCurrentInternshipPeriod();

// ============================================
// Load this supervisor
// ============================================
$supervisor = dbFetchOne(
    "SELECT us.*,
            u.email AS user_email,
            u.status AS user_status,
            f.faculty_name
     FROM university_supervisors us
     LEFT JOIN users u     ON us.user_id   = u.user_id
     LEFT JOIN faculties f ON us.faculty_id = f.faculty_id
     WHERE us.user_id = ?",
    [$_SESSION['user_id']]
);

if (!$supervisor) {
    setFlash('error', 'Supervisor profile not found. Please contact the administrator.');
    redirect(BASE_URL . '/auth/logout.php');
    exit;
}

$supervisorId = (int)$supervisor['supervisor_id'];

// Safe accessors
$displayName    = trim(($supervisor['title'] ?? '') . ' ' . ($supervisor['full_name'] ?? 'Supervisor'));
$displayEmail   = $supervisor['email'] ?? ($supervisor['user_email'] ?? '');
$displayPhone   = $supervisor['phone'] ?? '';
$displayDept    = $supervisor['department'] ?? '';
$displayFaculty = $supervisor['faculty_name'] ?? '';
$displayStatus  = $supervisor['status'] ?? 'active';

// ============================================
// Load every active assignment for this supervisor
// ============================================
$assignments = dbFetchAll(
    "SELECT sa.assignment_id, sa.status AS assignment_status,
            sa.assigned_at, sa.notes AS assignment_notes,
            i.internship_id, i.title AS internship_title,
            i.start_date AS internship_start, i.end_date AS internship_end,
            i.location AS internship_location,
            i.status AS internship_status,
            i.supervisor_name AS workplace_supervisor,
            s.student_id, s.full_name AS student_name,
            s.student_number, s.registration_number, s.phone AS student_phone, s.course,
            e.company_name
     FROM supervisor_assignments sa
     JOIN internships i ON sa.internship_id = i.internship_id
     JOIN students s    ON i.student_id     = s.student_id
     JOIN employers e   ON i.employer_id    = e.employer_id
     WHERE sa.supervisor_id = ?
       AND sa.status = 'active'
       AND i.is_deleted = 0
     ORDER BY sa.assigned_at DESC",
    [$supervisorId]
);

$evaluationByInternship = [];
$universityEvaluationTableReady = universityEvaluationTableExists();
if ($universityEvaluationTableReady && !empty($assignments)) {
    $internshipIds = array_map(function ($assignment) {
        return (int)$assignment['internship_id'];
    }, $assignments);
    $placeholders = implode(',', array_fill(0, count($internshipIds), '?'));
    $evaluations = dbFetchAll(
        "SELECT evaluation_id, internship_id, supervision_number, status, review_reason
         FROM university_supervisor_evaluations
         WHERE supervisor_id = ? AND internship_id IN ($placeholders)",
        array_merge([$supervisorId], $internshipIds)
    );
    foreach ($evaluations as $evaluation) {
        $evaluationByInternship[(int)$evaluation['internship_id']][(int)$evaluation['supervision_number']] = $evaluation;
    }
}

$weeklyLogbookCount = (int)(dbFetchValue(
    "SELECT COUNT(*)
     FROM internship_reports r
     JOIN internships i ON i.internship_id = r.internship_id
     JOIN supervisor_assignments sa ON sa.internship_id = i.internship_id
       AND sa.supervisor_id = ? AND sa.status = 'active'
     WHERE r.report_type = 'other'
       AND r.title LIKE 'Weekly Logbook - Week %'
       AND r.file_path LIKE 'weekly_logbook_%'
       AND i.is_deleted = 0",
    [$supervisorId]
) ?: 0);

$recentWeeklyLogbooks = dbFetchAll(
    "SELECT r.report_id, r.title, r.submission_date,
            s.full_name AS student_name, s.student_number,
            i.title AS internship_title
     FROM internship_reports r
     JOIN students s ON s.student_id = r.student_id
     JOIN internships i ON i.internship_id = r.internship_id
     JOIN supervisor_assignments sa ON sa.internship_id = i.internship_id
       AND sa.supervisor_id = ? AND sa.status = 'active'
     WHERE r.report_type = 'other'
       AND r.title LIKE 'Weekly Logbook - Week %'
       AND r.file_path LIKE 'weekly_logbook_%'
       AND i.is_deleted = 0
     ORDER BY r.submission_date DESC
     LIMIT 5",
    [$supervisorId]
);

// ============================================
// Load all periods for those assignments in one query
// ============================================
$assignmentIds = array_map(function ($a) { return (int)$a['assignment_id']; }, $assignments);

$periodsByAssignment = [];
$pendingPeriodCount  = 0;
$donePeriodCount     = 0;

if (!empty($assignmentIds)) {
    $in = implode(',', array_fill(0, count($assignmentIds), '?'));

    $periods = dbFetchAll(
        "SELECT * FROM supervision_periods
         WHERE assignment_id IN ($in)
         ORDER BY assignment_id ASC, period_number ASC",
        $assignmentIds
    );

    foreach ($periods as $p) {
        $aid = (int)$p['assignment_id'];
        if (!isset($periodsByAssignment[$aid])) {
            $periodsByAssignment[$aid] = [];
        }
        $periodsByAssignment[$aid][] = $p;

        if ($p['status'] === 'done') {
            $donePeriodCount++;
        } else {
            $pendingPeriodCount++;
        }
    }
}

// ============================================
// Welcome banner meta line
// ============================================
$metaParts = array_filter([
    $displayDept,
    $displayFaculty,
    $displayEmail,
]);
$welcomeMeta = implode(' &nbsp;•&nbsp; ', array_map('htmlspecialchars', $metaParts));

$initials = '';
if (!empty($supervisor['full_name'])) {
    $parts = preg_split('/\s+/', trim($supervisor['full_name']));
    $initials = strtoupper(substr($parts[0], 0, 1) . (isset($parts[1]) ? substr($parts[1], 0, 1) : ''));
}

// ============================================
// Safe formatters — avoid fatal if helper is missing
// ============================================
$fmtDate = function ($val, $fmt = 'd M Y') {
    if (empty($val)) return '—';
    if (function_exists('formatDate')) return formatDate($val, $fmt);
    $ts = strtotime($val);
    return $ts ? date($fmt, $ts) : '—';
};

require_once dirname(__DIR__) . '/includes/header.php';
?>

<!-- ============================================ -->
<!-- Diagnostics: uncomment to see counts         -->
<!-- ============================================ -->
<?php if (false): ?>
<pre style="padding:20px;background:#F7F9FC;margin:0 0 20px 0;">
<?php
echo 'Supervisor ID: ' . $supervisorId . "\n";
echo 'Assignment count: ' . count($assignments) . "\n";
echo 'Periods by assignment: ' . print_r(array_map('count', $periodsByAssignment), true) . "\n";
echo 'Pending: ' . $pendingPeriodCount . ' / Done: ' . $donePeriodCount . "\n";
?>
</pre>
<?php endif; ?>

<div class="supervisor-dashboard">

    <?php if (!$universityEvaluationTableReady): ?>
        <div class="alert alert-warning" role="alert">
            Student evaluations are not enabled in the database yet. Please ask the administrator to import
            <code>database/20261029_university_supervisor_evaluations.sql</code>.
        </div>
    <?php endif; ?>

    <!-- Welcome banner -->
    <div class="welcome-banner">
        <div class="welcome-identity">
            <div class="welcome-avatar"><?php echo $initials !== '' ? htmlspecialchars($initials) : '‍'; ?></div>
            <div class="welcome-text">
                <h2>Welcome, <?php echo htmlspecialchars($displayName); ?></h2>
                <?php if ($welcomeMeta !== ''): ?>
                    <p><?php echo $welcomeMeta; ?></p>
                <?php endif; ?>
            </div>
        </div>
        <div class="welcome-side">
            <span class="status-pill status-pill-<?php echo htmlspecialchars($displayStatus); ?>">
                <span class="status-pill-dot"></span>
                <?php echo ucfirst(htmlspecialchars($displayStatus)); ?>
            </span>
        </div>
    </div>

    <?php if ($sharedInternshipPeriod): ?>
        <div class="shared-internship-period" role="status">
            <div class="shared-internship-period-dates">
                <strong>Scheduled internship period</strong>
                <span><?php echo htmlspecialchars(formatDate($sharedInternshipPeriod['start_date'], 'd M Y')); ?> – <?php echo htmlspecialchars(formatDate($sharedInternshipPeriod['end_date'], 'd M Y')); ?></span>
            </div>
            <?php if (!empty($sharedInternshipPeriod['started_at'])): ?>
                <span class="shared-internship-countdown"
                      data-period-start="<?php echo htmlspecialchars($sharedInternshipPeriod['start_date'], ENT_QUOTES, 'UTF-8'); ?>"
                      data-period-end="<?php echo htmlspecialchars($sharedInternshipPeriod['end_date'], ENT_QUOTES, 'UTF-8'); ?>">
                    Countdown loading…
                </span>
            <?php else: ?>
                <span class="shared-internship-countdown-waiting">Countdown starts when the administrator starts the internship period.</span>
            <?php endif; ?>
        </div>
        <?php if (!empty($sharedInternshipPeriod['started_at'])): ?>
            <script>
                (function () {
                    var countdown = document.querySelector('.shared-internship-countdown');
                    if (!countdown) return;
                    var start = new Date(countdown.dataset.periodStart + 'T00:00:00');
                    var end = new Date(countdown.dataset.periodEnd + 'T23:59:59');
                    function updateCountdown() {
                        var now = new Date();
                        if (now > end) {
                            countdown.textContent = 'The scheduled internship period has ended.';
                            return;
                        }
                        var beforeStart = now < start;
                        var seconds = Math.max(0, Math.floor(((beforeStart ? start : end) - now) / 1000));
                        var days = Math.floor(seconds / 86400);
                        var hours = Math.floor((seconds % 86400) / 3600);
                        var minutes = Math.floor((seconds % 3600) / 60);
                        var remainingSeconds = seconds % 60;
                        countdown.textContent = (beforeStart ? 'Starts in ' : 'Ends in ') +
                            days + 'd ' + hours + 'h ' + minutes + 'm ' + remainingSeconds + 's';
                    }
                    updateCountdown();
                    window.setInterval(updateCountdown, 1000);
                })();
            </script>
        <?php endif; ?>
    <?php endif; ?>

    <!-- Pending callout — only shows when something needs action -->
    <?php if ($pendingPeriodCount > 0): ?>
        <div class="pending-callout">
            <div class="pending-callout-icon">⏳</div>
            <div class="pending-callout-body">
                <strong>
                    You have <?php echo (int)$pendingPeriodCount; ?>
                    pending supervision<?php echo $pendingPeriodCount === 1 ? '' : 's'; ?> to confirm.
                </strong>
                <p>
                    Scroll down to see the specific periods. Each one has a
                    <em>Mark as Done</em> button when you're ready to confirm it.
                </p>
            </div>
            <div class="pending-callout-action">
                <a href="<?php echo BASE_URL; ?>/supervisor/my_students.php" class="btn btn-warning btn-sm">
                    Review All
                </a>
            </div>
        </div>
    <?php endif; ?>

    <!-- Quick stats -->
    <div class="stats-grid">
        <div class="stat-card stat-card-primary">
            <div class="stat-icon">‍</div>
            <div class="stat-content">
                <div class="stat-number"><?php echo count($assignments); ?></div>
                <div class="stat-label">Assigned Student<?php echo count($assignments) === 1 ? '' : 's'; ?></div>
            </div>
        </div>

        <div class="stat-card stat-card-warning">
            <div class="stat-icon">⏳</div>
            <div class="stat-content">
                <div class="stat-number"><?php echo (int)$pendingPeriodCount; ?></div>
                <div class="stat-label">Pending Supervision<?php echo $pendingPeriodCount === 1 ? '' : 's'; ?></div>
            </div>
        </div>

        <div class="stat-card stat-card-success">
            <div class="stat-icon"></div>
            <div class="stat-content">
                <div class="stat-number"><?php echo (int)$donePeriodCount; ?></div>
                <div class="stat-label">Completed Supervision<?php echo $donePeriodCount === 1 ? '' : 's'; ?></div>
            </div>
        </div>
    </div>

    <section class="weekly-logbooks-panel">
        <div class="weekly-logbooks-heading">
            <div>
                <h3 class="section-heading">Weekly Logbooks</h3>
                <p><?php echo $weeklyLogbookCount; ?> submitted by your assigned students</p>
            </div>
            <a href="<?php echo BASE_URL; ?>/supervisor/weekly_logbooks.php" class="btn btn-secondary btn-sm">View All</a>
        </div>
        <?php if ($recentWeeklyLogbooks): ?>
            <div class="weekly-logbook-list">
                <?php foreach ($recentWeeklyLogbooks as $logbook): ?>
                    <div class="weekly-logbook-row">
                        <div>
                            <strong><?php echo htmlspecialchars($logbook['student_name']); ?></strong>
                            <span><?php echo htmlspecialchars($logbook['student_number']); ?> · <?php echo htmlspecialchars($logbook['title']); ?></span>
                            <small><?php echo htmlspecialchars($logbook['internship_title']); ?> · <?php echo htmlspecialchars(formatDateTime($logbook['submission_date'])); ?></small>
                        </div>
                        <a href="<?php echo BASE_URL; ?>/supervisor/view_weekly_logbook.php?id=<?php echo (int)$logbook['report_id']; ?>" class="btn btn-primary btn-sm">Read Online</a>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <p class="weekly-logbooks-empty">Weekly logbooks submitted by your assigned students will appear here.</p>
        <?php endif; ?>
    </section>

    <!-- Assigned students -->
    <?php if (!empty($assignments)): ?>

        <h3 class="section-heading">My Students</h3>

        <div class="assignments-list">
            <?php foreach ($assignments as $a):
                $aid    = (int)$a['assignment_id'];
                $periods = $periodsByAssignment[$aid] ?? [];
                $internshipEvaluations = $evaluationByInternship[(int)$a['internship_id']] ?? [];
            ?>
                <div class="assignment-card">

                    <!-- Header: student + internship -->
                    <div class="ac-header">
                        <div class="ac-student">
                            <div class="ac-avatar">
                                <?php
                                $nameParts = preg_split('/\s+/', trim($a['student_name'] ?? ''));
                                $init = '';
                                if (!empty($nameParts[0])) {
                                    $init = strtoupper(substr($nameParts[0], 0, 1));
                                    if (isset($nameParts[1])) $init .= strtoupper(substr($nameParts[1], 0, 1));
                                }
                                echo htmlspecialchars($init);
                                ?>
                            </div>
                            <div class="ac-student-info">
                                <div class="ac-student-name"><?php echo htmlspecialchars($a['student_name'] ?? '—'); ?></div>
                                <div class="ac-student-meta">
                                     <?php echo htmlspecialchars($a['student_number'] ?? '—'); ?>
                                    <?php if (!empty($a['course'])): ?>
                                        · <?php echo htmlspecialchars($a['course']); ?>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>

                        <div class="ac-internship">
                            <div class="ac-internship-title"><?php echo htmlspecialchars($a['internship_title'] ?? '—'); ?></div>
                            <div class="ac-internship-meta">
                                 <?php echo htmlspecialchars($a['company_name'] ?? '—'); ?>
                                <?php if (!empty($a['internship_location'])): ?>
                                    ·  <?php echo htmlspecialchars($a['internship_location']); ?>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>

                    <!-- Internship period -->
                    <div class="ac-period">
                        <span class="ac-period-label">Internship period:</span>
                        <span class="ac-period-value">
                            <?php echo $fmtDate($a['internship_start'] ?? null); ?>
                            –
                            <?php echo $fmtDate($a['internship_end'] ?? null); ?>
                        </span>
                    </div>

                    <!-- Supervision periods -->
                    <?php if (!empty($periods)): ?>
                        <div class="ac-periods">
                            <?php foreach ($periods as $p):
                                $isDone = (($p['status'] ?? '') === 'done');
                                $isExpired = !$isDone && isSupervisionPeriodExpired($p['expected_end_date'] ?? null);
                            ?>
                                <div class="period-row <?php echo $isDone ? 'period-done' : 'period-pending'; ?>">
                                    <div class="period-icon"><?php echo $isDone ? '' : '⏳'; ?></div>

                                    <div class="period-body">
                                        <div class="period-name">
                                            <?php echo htmlspecialchars($p['period_label'] ?? 'Supervision'); ?>
                                            <span class="period-badge <?php echo $isDone ? 'badge-done' : ($isExpired ? 'badge-expired' : 'badge-pending'); ?>">
                                                <?php echo $isDone ? 'Done' : ($isExpired ? 'Expired — unconfirmed' : 'Pending'); ?>
                                            </span>
                                        </div>
                                        <div class="period-dates">
                                            <?php echo $fmtDate($p['start_date'] ?? null); ?>
                                            –
                                            <?php echo $fmtDate($p['expected_end_date'] ?? null); ?>
                                        </div>

                                        <?php if ($isDone): ?>
                                            <div class="period-note">
                                                Confirmed on <?php echo $fmtDate($p['completed_at'] ?? null, 'd M Y H:i'); ?>
                                                <?php if (!empty($p['supervisor_comment'])): ?>
                                                    <div class="period-comment">
                                                        "<?php echo htmlspecialchars($p['supervisor_comment']); ?>"
                                                    </div>
                                                <?php endif; ?>
                                            </div>
                                        <?php elseif ($isExpired): ?>
                                            <div class="period-actions">
                                                <span class="btn btn-secondary btn-sm" aria-disabled="true" title="The confirmation period has ended">
                                                    Confirmation period ended
                                                </span>
                                            </div>
                                        <?php else: ?>
                                            <div class="period-actions">
                                                <a href="<?php echo BASE_URL; ?>/supervisor/confirm_supervision.php?period_id=<?php echo (int)($p['period_id'] ?? 0); ?>"
                                                   class="btn btn-primary btn-sm">
                                                     Mark as Done
                                                </a>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php else: ?>
                        <div class="no-periods">
                            No supervision periods have been set up for this assignment yet.
                        </div>
                    <?php endif; ?>

                    <!-- Assignment footer -->
                    <div class="ac-footer">
                        <span class="ac-footer-meta">
                            Assigned on <?php echo $fmtDate($a['assigned_at'] ?? null); ?>
                        </span>
                        <?php if ($universityEvaluationTableReady): ?>
                            <?php foreach ([1 => 'First', 2 => 'Second'] as $roundNumber => $roundLabel):
                                $roundEvaluation = $internshipEvaluations[$roundNumber] ?? null;
                                $roundAction = !$roundEvaluation
                                    ? 'Record'
                                    : ($roundEvaluation['status'] === 'rejected' ? 'Revise' : 'View');
                            ?>
                                <a href="<?php echo BASE_URL; ?>/supervisor/evaluate_student.php?internship_id=<?php echo (int)$a['internship_id']; ?>&supervision_number=<?php echo $roundNumber; ?>"
                                   class="btn btn-primary btn-sm">
                                    <?php echo $roundAction . ' ' . $roundLabel; ?>
                                </a>
                            <?php endforeach; ?>
                        <?php endif; ?>
                        <a href="<?php echo BASE_URL; ?>/supervisor/view_student.php?id=<?php echo (int)($a['internship_id'] ?? 0); ?>"
                           class="ac-footer-link">
                            View details →
                        </a>
                    </div>
                    <?php if ($internshipEvaluations): ?>
                        <?php foreach ([1 => 'First supervision', 2 => 'Second supervision'] as $roundNumber => $roundLabel):
                            $roundEvaluation = $internshipEvaluations[$roundNumber] ?? null;
                            if (!$roundEvaluation) {
                                continue;
                            }
                        ?>
                            <div class="evaluation-status evaluation-status-<?php echo htmlspecialchars($roundEvaluation['status']); ?>">
                                <?php echo htmlspecialchars($roundLabel . ' evaluation ' . $roundEvaluation['status']); ?>
                                <?php if ($roundEvaluation['status'] === 'rejected' && !empty($roundEvaluation['review_reason'])): ?>
                                    — <?php echo htmlspecialchars($roundEvaluation['review_reason']); ?>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>

    <?php else: ?>
        <!-- Empty state -->
        <div class="empty-state">
            <div class="empty-icon">‍</div>
            <h3>No Assigned Students Yet</h3>
            <p>
                You don't have any students assigned to you at the moment.
                When the admin assigns you to a student's internship, they'll appear here.
            </p>
        </div>
    <?php endif; ?>
</div>

<style>
    .shared-internship-period {
        align-items: center;
        background: #F3F5F7;
        border: 1px solid #DDE2E8;
        border-left: 4px solid #526273;
        border-radius: 7px;
        color: #344150;
        display: flex;
        flex-wrap: wrap;
        gap: 8px 14px;
        margin: 0 0 20px;
        padding: 14px 18px;
    }
    .shared-internship-period strong { font-size: 13px; }
    .shared-internship-period span { font-size: 14px; }
    .shared-internship-period-dates { display: flex; flex-direction: column; gap: 4px; }
    .shared-internship-countdown { font-weight: 600; }
    .shared-internship-countdown-waiting { color: var(--secondary-text); font-size: 13px !important; }
    .supervisor-dashboard { max-width: 1100px; margin: 0 auto; }
    .weekly-logbooks-panel {
        background: var(--card-bg); border: 1px solid var(--border-color);
        border-radius: 12px; padding: 18px 20px; margin: 0 0 26px;
    }
    .weekly-logbooks-heading { display: flex; align-items: center; justify-content: space-between; gap: 12px; }
    .weekly-logbooks-heading .section-heading { margin: 0; }
    .weekly-logbooks-heading p { color: var(--secondary-text); margin: 5px 0 0; font-size: 13px; }
    .weekly-logbook-list { margin-top: 14px; }
    .weekly-logbook-row { display: flex; align-items: center; justify-content: space-between; gap: 14px; padding: 12px 0; border-top: 1px solid var(--border-color); }
    .weekly-logbook-row > div { display: flex; flex-direction: column; gap: 3px; min-width: 0; }
    .weekly-logbook-row span, .weekly-logbook-row small { color: var(--secondary-text); overflow-wrap: anywhere; }
    .weekly-logbooks-empty { color: var(--secondary-text); margin: 14px 0 0; }
    .weekly-logbooks-panel .btn { display: inline-flex; align-items: center; padding: 7px 12px; border-radius: 6px; text-decoration: none; font-size: 12px; white-space: nowrap; }
    .weekly-logbooks-panel .btn-primary { background: var(--accent-color); color: #fff; }
    .weekly-logbooks-panel .btn-secondary { background: var(--page-bg); color: var(--primary-text); border: 1px solid var(--border-color); }
    .ac-footer .btn { display: inline-flex; align-items: center; padding: 7px 12px; border-radius: 6px; text-decoration: none; font-size: 12px; white-space: nowrap; }
    .ac-footer .btn-primary { background: var(--accent-color); color: #fff; }
    .evaluation-status { margin-top: 10px; font-size: 13px; color: var(--secondary-text); }
    .evaluation-status-rejected { color: var(--danger, #C0554A); }
    .evaluation-status-approved { color: var(--success, #4F9A94); }
    @media (max-width: 640px) { .weekly-logbook-row { align-items: flex-start; flex-direction: column; } }

    /* Welcome banner */
    .welcome-banner {
        background: linear-gradient(135deg, var(--accent-light), var(--page-bg));
        border-radius: 14px;
        padding: 22px 26px;
        border: 1px solid var(--border-color);
        display: flex;
        justify-content: space-between;
        align-items: center;
        flex-wrap: wrap;
        gap: 16px;
        margin-bottom: 22px;
    }
    .welcome-identity {
        display: flex; align-items: center; gap: 16px; min-width: 0;
    }
    .welcome-avatar {
        width: 52px; height: 52px; border-radius: 50%;
        background: var(--accent-color); color: #fff;
        display: flex; align-items: center; justify-content: center;
        font-size: 18px; font-weight: 700; flex-shrink: 0;
        box-shadow: var(--shadow-sm);
    }
    .welcome-text h2 {
        font-size: 20px; font-weight: 700;
        color: var(--primary-text); margin: 0 0 3px 0;
        line-height: 1.3;
    }
    .welcome-text p {
        font-size: 13.5px; color: var(--secondary-text); margin: 0;
    }
    .status-pill {
        display: inline-flex; align-items: center; gap: 7px;
        background: var(--card-bg); padding: 8px 16px;
        border-radius: 50px; border: 1px solid var(--border-color);
        box-shadow: var(--shadow-sm); font-size: 12.5px;
        font-weight: 600; color: var(--primary-text);
        text-transform: capitalize;
    }
    .status-pill-dot {
        width: 7px; height: 7px; border-radius: 50%;
        background: var(--success, #4F9A94); flex-shrink: 0;
    }
    .status-pill-inactive .status-pill-dot { background: var(--danger, #C0554A); }

    /* Pending callout */
    .pending-callout {
        display: flex; align-items: center; gap: 16px;
        padding: 16px 22px;
        background: #FDF9EF;
        border: 1px solid #E4B75B;
        border-left: 5px solid #E4B75B;
        border-radius: 12px;
        margin-bottom: 22px;
        flex-wrap: wrap;
    }
    .pending-callout-icon {
        font-size: 30px; flex-shrink: 0; line-height: 1;
    }
    .pending-callout-body { flex: 1; min-width: 220px; }
    .pending-callout-body strong {
        display: block; font-size: 15px;
        color: #8A6D2A; margin-bottom: 4px;
    }
    .pending-callout-body p {
        margin: 0; font-size: 13.5px;
        color: #2F3B52; line-height: 1.55;
    }
    .pending-callout-action { flex-shrink: 0; }

    /* Stats grid */
    .stats-grid {
        display: grid;
        grid-template-columns: repeat(3, 1fr);
        gap: 14px;
        margin-bottom: 26px;
    }
    .stat-card {
        background: var(--card-bg); border-radius: 12px;
        padding: 18px; display: flex; align-items: center;
        gap: 14px; border: 1px solid var(--border-color);
        transition: box-shadow 0.2s ease, transform 0.2s ease;
    }
    .stat-card:hover {
        transform: translateY(-1px);
        box-shadow: 0 4px 14px rgba(0,0,0,0.06);
    }
    .stat-icon {
        font-size: 22px; width: 44px; height: 44px;
        display: flex; align-items: center; justify-content: center;
        border-radius: 10px; flex-shrink: 0;
    }
    .stat-card-primary .stat-icon { background: #EBF2FA; }
    .stat-card-warning .stat-icon { background: #FDF7EB; }
    .stat-card-success .stat-icon { background: #EDF7F3; }
    .stat-content { flex: 1; min-width: 0; }
    .stat-number {
        font-size: 24px; font-weight: 700;
        color: var(--primary-text); line-height: 1.2;
    }
    .stat-label {
        font-size: 12.5px; color: var(--secondary-text); margin-top: 2px;
    }
    .stat-card-primary .stat-number { color: #3E6291; }
    .stat-card-warning .stat-number { color: #E4B75B; }
    .stat-card-success .stat-number { color: #7FB69E; }

    /* Section heading */
    .section-heading {
        font-size: 13px; font-weight: 700;
        color: var(--secondary-text);
        text-transform: uppercase;
        letter-spacing: 0.5px;
        margin: 0 0 12px 2px;
    }

    /* Assignment cards */
    .assignments-list {
        display: flex;
        flex-direction: column;
        gap: 20px;
        margin-bottom: 20px;
    }

    .assignment-card {
        background: var(--card-bg);
        border: 1px solid var(--border-color);
        border-radius: 12px;
        overflow: hidden;
        box-shadow: 0 1px 3px rgba(0,0,0,0.06);
    }

    /* Header */
    .ac-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 20px;
        padding: 16px 20px;
        border-bottom: 1px solid var(--border-color);
        flex-wrap: wrap;
    }
    .ac-student { display: flex; align-items: center; gap: 12px; min-width: 220px; }
    .ac-avatar {
        width: 42px; height: 42px; border-radius: 50%;
        background: var(--accent-light); color: var(--accent-dark);
        display: flex; align-items: center; justify-content: center;
        font-weight: 700; font-size: 15px; flex-shrink: 0;
    }
    .ac-student-info { min-width: 0; }
    .ac-student-name {
        font-size: 15px; font-weight: 700;
        color: var(--primary-text); line-height: 1.3;
    }
    .ac-student-meta {
        font-size: 12.5px; color: var(--secondary-text); margin-top: 2px;
    }
    .ac-internship { text-align: right; min-width: 200px; }
    .ac-internship-title {
        font-size: 14px; font-weight: 600;
        color: var(--primary-text);
    }
    .ac-internship-meta {
        font-size: 12.5px; color: var(--secondary-text); margin-top: 2px;
    }

    /* Internship period line */
    .ac-period {
        padding: 10px 20px;
        background: var(--page-bg);
        font-size: 13px;
        border-bottom: 1px solid var(--border-color);
    }
    .ac-period-label { color: var(--secondary-text); margin-right: 6px; }
    .ac-period-value { font-weight: 600; color: var(--primary-text); }

    /* Supervision periods */
    .ac-periods { padding: 14px 20px; display: flex; flex-direction: column; gap: 12px; }

    .period-row {
        display: flex; gap: 12px;
        padding: 14px 16px;
        border-radius: 10px;
        border-left: 4px solid transparent;
        align-items: flex-start;
    }
    .period-pending { background: #FDF9EF; border-left-color: #E4B75B; }
    .period-done    { background: #EDF7F3; border-left-color: #7FB69E; }

    .period-icon { font-size: 22px; flex-shrink: 0; line-height: 1.1; }
    .period-body { flex: 1; min-width: 0; }

    .period-name {
        font-size: 14px; font-weight: 700;
        color: var(--primary-text);
        display: flex; align-items: center; gap: 10px;
        flex-wrap: wrap;
    }
    .period-badge {
        display: inline-block; padding: 2px 10px;
        border-radius: 50px; font-size: 11px; font-weight: 700;
        text-transform: uppercase; letter-spacing: 0.4px;
    }
    .badge-pending { background: #FDF7EB; color: #8A6D2A; }
    .badge-done    { background: #EDF7F3; color: #2D6B56; }
    .badge-expired { background: #FCEDEC; color: #9B3D34; }

    .period-dates {
        font-size: 13px; color: var(--secondary-text); margin-top: 4px;
    }

    .period-note {
        font-size: 12.5px; color: #2D6B56; margin-top: 8px;
    }
    .period-comment {
        margin-top: 6px;
        padding: 8px 12px;
        background: rgba(255,255,255,0.6);
        border-radius: 6px;
        font-size: 13px;
        color: var(--primary-text);
        font-style: italic;
        line-height: 1.5;
    }

    .period-actions { margin-top: 10px; }

    .no-periods {
        padding: 20px;
        text-align: center;
        color: var(--secondary-text);
        font-size: 13.5px;
        background: var(--page-bg);
        border-top: 1px solid var(--border-color);
    }

    /* Card footer */
    .ac-footer {
        display: flex;
        justify-content: space-between;
        align-items: center;
        padding: 10px 20px;
        background: var(--page-bg);
        border-top: 1px solid var(--border-color);
        font-size: 12.5px;
        flex-wrap: wrap;
        gap: 8px;
    }
    .ac-footer-meta { color: var(--secondary-text); }
    .ac-footer-link {
        color: var(--accent-color);
        text-decoration: none;
        font-weight: 600;
    }
    .ac-footer-link:hover { text-decoration: underline; }

    /* Empty state */
    .empty-state {
        text-align: center; padding: 60px 20px;
        background: var(--card-bg); border-radius: 12px;
        border: 1px solid var(--border-color);
    }
    .empty-icon { font-size: 64px; margin-bottom: 16px; opacity: 0.5; }
    .empty-state h3 { font-size: 22px; color: var(--primary-text); margin-bottom: 8px; }
    .empty-state p { color: var(--secondary-text); max-width: 460px; margin: 0 auto; line-height: 1.6; }

    /* Buttons */
    .btn {
        display: inline-flex; align-items: center; gap: 6px;
        padding: 9px 18px; border-radius: 8px;
        font-size: 13.5px; font-weight: 600;
        text-decoration: none; border: 1px solid transparent;
        cursor: pointer; transition: all 0.15s ease;
        font-family: inherit; line-height: 1.4;
    }
    .btn-primary { background: var(--accent-color); color: white; border-color: var(--accent-color); }
    .btn-primary:hover { background: var(--accent-dark); border-color: var(--accent-dark); }
    .btn-warning {
        background: #E4B75B; color: #4A3C15; border-color: #E4B75B;
    }
    .btn-warning:hover {
        background: #D4A94A; border-color: #D4A94A; color: #4A3C15;
    }
    .btn-sm { padding: 7px 14px; font-size: 12.5px; }

    /* Responsive */
    @media (max-width: 768px) {
        .supervisor-dashboard { padding: 0 12px; }
        .stats-grid { grid-template-columns: 1fr; gap: 10px; }
        .ac-header { flex-direction: column; align-items: flex-start; }
        .ac-internship { text-align: left; }
        .period-name { font-size: 13.5px; }
    }
    @media (max-width: 480px) {
        .welcome-banner { flex-direction: column; align-items: flex-start; }
        .stat-card { padding: 14px; gap: 10px; }
        .stat-number { font-size: 20px; }
        .ac-header, .ac-periods, .ac-footer { padding: 12px 14px; }
        .ac-period { padding: 10px 14px; }
        .pending-callout { flex-direction: column; align-items: flex-start; }
        .pending-callout-action { width: 100%; }
        .pending-callout-action .btn { width: 100%; justify-content: center; }
    }
</style>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>