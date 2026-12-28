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
require_once dirname(__DIR__) . '/includes/attendance_reporting.php';
require_once dirname(__DIR__) . '/includes/internship_marks.php';

$isFacultyAdmin = isFacultyAdmin();
if ($isFacultyAdmin) {
    $pageTitle = 'Faculty Admin Dashboard';
    $pageSubtitle = 'Academic overview for your assigned faculty';
}
$facultyId = $isFacultyAdmin ? getFacultyScope() : null;
$attendanceSummary = $isFacultyAdmin && $facultyId
    ? getAttendanceDashboardSummary((int)$facultyId)
    : null;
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

$unreadStudentMessageCount = (int)dbFetchValue(
    'SELECT COUNT(*) FROM supervisor_messages WHERE supervisor_id = ? AND read_at IS NULL',
    [$supervisorId]
);
$recentStudentMessages = dbFetchAll(
    "SELECT m.message_id, m.message_body, m.created_at, m.read_at,
            s.full_name AS student_name, s.student_number,
            i.title AS internship_title
     FROM supervisor_messages m
     JOIN students s ON s.student_id = m.student_id
     JOIN internships i ON i.internship_id = m.internship_id
     WHERE m.supervisor_id = ?
     ORDER BY m.created_at DESC, m.message_id DESC
     LIMIT 5",
    [$supervisorId]
);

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
$courseworkMarksReady = internshipMarksSchemaReady();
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

$weeklyLogbookStats = dbFetchOne(
    "SELECT COUNT(*) AS total_submissions,
            COALESCE(SUM(r.submission_date >= DATE_SUB(NOW(), INTERVAL 30 DAY)), 0) AS recent_submissions
     FROM internship_reports r
     JOIN internships i ON i.internship_id = r.internship_id
     JOIN supervisor_assignments sa ON sa.internship_id = i.internship_id
       AND sa.supervisor_id = ? AND sa.status = 'active'
     WHERE r.report_type = 'other'
       AND r.title LIKE 'Weekly Logbook - Week %'
       AND r.file_path LIKE 'weekly_logbook_%'
       AND i.is_deleted = 0",
    [$supervisorId]
);
$weeklyLogbookCount = (int)($weeklyLogbookStats['total_submissions'] ?? 0);
$recentWeeklyLogbookCount = (int)($weeklyLogbookStats['recent_submissions'] ?? 0);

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
$expiredPeriodCount = 0;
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
        } elseif ($p['status'] === 'inactive' || isSupervisionPeriodExpired($p['expected_end_date'] ?? null)) {
            $expiredPeriodCount++;
        } else {
            $pendingPeriodCount++;
        }
    }
}

$logbookSummaryByInternship = [];
$attendanceSummaryByInternship = [];
$attendanceSchemaReady = attendanceWorkflowSchemaReady();
$correctionCountByInternship = [];
if (!empty($assignmentIds)) {
    $internshipIds = array_map(function ($assignment) {
        return (int)$assignment['internship_id'];
    }, $assignments);
    $internshipIn = implode(',', array_fill(0, count($internshipIds), '?'));

    $logbookSummaries = dbFetchAll(
        "SELECT i.internship_id,
                MAX(r.submission_date) AS latest_submission,
                SUM(r.submission_date >= DATE_SUB(NOW(), INTERVAL 30 DAY)) AS submissions_last_30_days
         FROM internship_reports r
         JOIN internships i ON i.internship_id = r.internship_id
         WHERE i.internship_id IN ($internshipIn)
           AND r.report_type = 'other'
           AND r.title LIKE 'Weekly Logbook - Week %'
           AND r.file_path LIKE 'weekly_logbook_%'
         GROUP BY i.internship_id",
        $internshipIds
    );
    foreach ($logbookSummaries as $summary) {
        $logbookSummaryByInternship[(int)$summary['internship_id']] = $summary;
    }

    if ($attendanceSchemaReady) {
        $attendanceSummaries = dbFetchAll(
            "SELECT internship_id,
                    SUM(status = 'needs_review' AND review_decision = 'pending') AS needs_review,
                    SUM(status = 'absent' AND attendance_date >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)) AS absences_last_30_days
             FROM internship_attendance
             WHERE internship_id IN ($internshipIn)
             GROUP BY internship_id",
            $internshipIds
        );
        foreach ($attendanceSummaries as $summary) {
            $attendanceSummaryByInternship[(int)$summary['internship_id']] = $summary;
        }

        $correctionSummaries = dbFetchAll(
            "SELECT internship_id, COUNT(*) AS pending_corrections
             FROM attendance_correction_requests
             WHERE internship_id IN ($internshipIn)
               AND status = 'pending'
             GROUP BY internship_id",
            $internshipIds
        );
        foreach ($correctionSummaries as $summary) {
            $correctionCountByInternship[(int)$summary['internship_id']] = (int)$summary['pending_corrections'];
        }
    }
}

$fmtDate = function ($val, $fmt = 'd M Y') {
    if (empty($val)) return '—';
    if (function_exists('formatDate')) return formatDate($val, $fmt);
    $ts = strtotime($val);
    return $ts ? date($fmt, $ts) : '—';
};
$todayDate = date('Y-m-d');

$evaluationSummary = [
    'not_recorded' => 0,
    'draft_saved' => 0,
    'awaiting_review' => 0,
    'needs_revision' => 0,
    'approved' => 0,
];
$actionItems = [];
foreach ($assignments as $assignment) {
    $internshipId = (int)$assignment['internship_id'];
    $studentName = (string)($assignment['student_name'] ?? 'Student');
    $periods = $periodsByAssignment[(int)$assignment['assignment_id']] ?? [];
    foreach ($periods as $period) {
        if (($period['status'] ?? '') === 'done') {
            continue;
        }

        $isExpired = ($period['status'] ?? '') === 'inactive'
            || isSupervisionPeriodExpired($period['expected_end_date'] ?? null);
        $isScheduled = !empty($period['start_date']) && $period['start_date'] > $todayDate;
        if (!$isExpired && $isScheduled) {
            continue;
        }
        $actionItems[] = [
            'priority' => $isExpired ? 1 : 2,
            'sort_date' => (string)($period['expected_end_date'] ?? ''),
            'type' => $isExpired ? 'expired' : 'supervision',
            'student_name' => $studentName,
            'detail' => ($period['period_label'] ?? 'Supervision') . ' · due ' . $fmtDate($period['expected_end_date'] ?? null),
            'url' => $isExpired
                ? BASE_URL . '/supervisor/my_students.php?filter=pending'
                : BASE_URL . '/supervisor/confirm_supervision.php?period_id=' . (int)$period['period_id'],
            'action' => $isExpired ? 'Follow up with faculty admin' : 'Confirm supervision',
        ];
    }

    if ($universityEvaluationTableReady) {
        $internshipEvaluations = $evaluationByInternship[$internshipId] ?? [];
        foreach ([1 => 'First', 2 => 'Second'] as $roundNumber => $roundLabel) {
            $evaluation = $internshipEvaluations[$roundNumber] ?? null;
            if (!$evaluation) {
                $evaluationSummary['not_recorded']++;
                continue;
            }

            if ($evaluation['status'] === 'pending') {
                $evaluationSummary['awaiting_review']++;
            } elseif ($evaluation['status'] === 'draft') {
                $evaluationSummary['draft_saved']++;
                $actionItems[] = [
                    'priority' => 2,
                    'sort_date' => (string)($evaluation['submitted_at'] ?? ''),
                    'type' => 'evaluation',
                    'student_name' => $studentName,
                    'detail' => $roundLabel . ' supervision evaluation saved; coursework mark is ready to submit',
                    'url' => BASE_URL . '/supervisor/coursework_marks.php',
                    'action' => 'Submit coursework mark',
                ];
            } elseif ($evaluation['status'] === 'rejected') {
                $evaluationSummary['needs_revision']++;
                $actionItems[] = [
                    'priority' => 1,
                    'sort_date' => '',
                    'type' => 'evaluation',
                    'student_name' => $studentName,
                    'detail' => $roundLabel . ' supervision evaluation returned for revision',
                    'url' => BASE_URL . '/supervisor/evaluate_student.php?internship_id=' . $internshipId
                        . '&supervision_number=' . $roundNumber,
                    'action' => 'Revise evaluation',
                ];
            } elseif ($evaluation['status'] === 'approved') {
                $evaluationSummary['approved']++;
            }
        }
    }

    $attendance = $attendanceSummaryByInternship[$internshipId] ?? [];
    $needsReview = (int)($attendance['needs_review'] ?? 0);
    $pendingCorrections = $correctionCountByInternship[$internshipId] ?? 0;
    if ($needsReview + $pendingCorrections > 0) {
        $actionItems[] = [
            'priority' => 1,
            'sort_date' => '',
            'type' => 'attendance',
            'student_name' => $studentName,
            'detail' => $needsReview . ' attendance record' . ($needsReview === 1 ? '' : 's')
                . ' and ' . $pendingCorrections . ' correction request' . ($pendingCorrections === 1 ? '' : 's')
                . ' awaiting review',
            'url' => BASE_URL . '/supervisor/attendance_review.php',
            'action' => 'Review attendance',
        ];
    }
}

usort($actionItems, function ($left, $right) {
    if ($left['priority'] !== $right['priority']) {
        return $left['priority'] - $right['priority'];
    }
    return strcmp($left['sort_date'], $right['sort_date']);
});

$dashboardSearch = isset($_GET['q']) && is_string($_GET['q']) ? trim($_GET['q']) : '';
$dashboardFilter = isset($_GET['filter']) && is_string($_GET['filter']) ? $_GET['filter'] : 'all';
if (!in_array($dashboardFilter, ['all', 'needs_action', 'overdue', 'attendance', 'evaluation'], true)) {
    $dashboardFilter = 'all';
}
$internshipStatusFilter = isset($_GET['internship_status']) && is_string($_GET['internship_status'])
    ? $_GET['internship_status']
    : 'all';
if (!in_array($internshipStatusFilter, ['all', 'pending', 'in_progress', 'completed'], true)) {
    $internshipStatusFilter = 'all';
}

$visibleAssignments = [];
foreach ($assignments as $assignment) {
    $internshipId = (int)$assignment['internship_id'];
    $aid = (int)$assignment['assignment_id'];
    $studentSearchText = implode(' ', [
        $assignment['student_name'] ?? '',
        $assignment['student_number'] ?? '',
        $assignment['registration_number'] ?? '',
        $assignment['internship_title'] ?? '',
        $assignment['company_name'] ?? '',
    ]);
    if ($dashboardSearch !== '' && stripos($studentSearchText, $dashboardSearch) === false) {
        continue;
    }
    if ($internshipStatusFilter !== 'all' && ($assignment['internship_status'] ?? '') !== $internshipStatusFilter) {
        continue;
    }

    $hasOverdue = false;
    $hasActionablePeriod = false;
    foreach ($periodsByAssignment[$aid] ?? [] as $period) {
        if (($period['status'] ?? '') === 'done') {
            continue;
        }
        if (isSupervisionPeriodExpired($period['expected_end_date'] ?? null)) {
            $hasOverdue = true;
        } elseif (empty($period['start_date']) || $period['start_date'] <= $todayDate) {
            $hasActionablePeriod = true;
        }
    }
    $hasRevision = false;
    $hasDraft = false;
    foreach ($evaluationByInternship[$internshipId] ?? [] as $evaluation) {
        if (($evaluation['status'] ?? '') === 'rejected') {
            $hasRevision = true;
        } elseif (($evaluation['status'] ?? '') === 'draft') {
            $hasDraft = true;
        }
    }
    $attendance = $attendanceSummaryByInternship[$internshipId] ?? [];
    $hasAttendanceReview = (int)($attendance['needs_review'] ?? 0) > 0
        || ($correctionCountByInternship[$internshipId] ?? 0) > 0;
    $hasAction = $hasOverdue || $hasActionablePeriod || $hasRevision || $hasDraft || $hasAttendanceReview;

    if ($dashboardFilter === 'needs_action' && !$hasAction) {
        continue;
    }
    if ($dashboardFilter === 'overdue' && !$hasOverdue) {
        continue;
    }
    if ($dashboardFilter === 'attendance' && !$hasAttendanceReview) {
        continue;
    }
    if ($dashboardFilter === 'evaluation' && (!$universityEvaluationTableReady || (!$hasRevision && !$hasDraft))) {
        continue;
    }
    $visibleAssignments[] = $assignment;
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

<div class="supervisor-dashboard">

    <?php if ($isFacultyAdmin): ?>
        <section class="faculty-attendance-panel" aria-label="Faculty attendance summary">
            <div class="faculty-attendance-heading">
                <div>
                    <h2>Faculty attendance</h2>
                    <p>Attendance records and reports for your faculty only.</p>
                </div>
                <div class="faculty-attendance-actions">
                    <a class="btn btn-primary" href="<?php echo BASE_URL; ?>/admin/attendance.php">View and print reports</a>
                    <a class="btn btn-secondary" href="<?php echo BASE_URL; ?>/supervisor/attendance_review.php">Review attendance</a>
                </div>
            </div>
            <?php if ($attendanceSummary && $attendanceSummary['available']): ?>
                <div class="faculty-attendance-stats">
                    <article><strong><?php echo (int)$attendanceSummary['present_today']; ?></strong><span>Present today</span></article>
                    <article><strong><?php echo (int)$attendanceSummary['absent_today']; ?></strong><span>Absent today</span></article>
                    <article class="faculty-attendance-attention"><strong><?php echo (int)$attendanceSummary['needs_review']; ?></strong><span>Needs review</span></article>
                    <article><strong><?php echo number_format((float)$attendanceSummary['average_attendance'], 1); ?>%</strong><span>Average attendance</span></article>
                </div>
            <?php else: ?>
                <p class="faculty-attendance-unavailable">Attendance summary is unavailable. Check that the attendance workflow migrations have been applied and that your account is assigned to a faculty.</p>
            <?php endif; ?>
        </section>
    <?php endif; ?>

    <?php if (!$universityEvaluationTableReady): ?>
        <div class="alert alert-warning" role="alert">
            Student evaluations are not enabled in the database yet. Please ask the administrator to import
            <code>database/20261029_university_supervisor_evaluations.sql</code>.
        </div>
    <?php endif; ?>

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

    <section class="action-center" aria-labelledby="action-center-heading">
        <div class="action-center-heading">
            <div>
                <h2 id="action-center-heading">Needs your attention</h2>
                <p>Prioritized tasks for your assigned students.</p>
            </div>
            <a href="<?php echo BASE_URL; ?>/supervisor/my_students.php" class="btn btn-secondary btn-sm">View all students</a>
        </div>
        <?php if ($actionItems): ?>
            <div class="action-task-list">
                <?php foreach (array_slice($actionItems, 0, 6) as $actionItem): ?>
                    <article class="action-task action-task-<?php echo htmlspecialchars($actionItem['type']); ?>">
                        <div class="action-task-copy">
                            <strong><?php echo htmlspecialchars($actionItem['student_name']); ?></strong>
                            <span><?php echo htmlspecialchars($actionItem['detail']); ?></span>
                            <?php if ($actionItem['type'] === 'expired'): ?>
                                <small>This period has expired and cannot be confirmed here. Contact the faculty administrator.</small>
                            <?php endif; ?>
                        </div>
                        <a class="btn <?php echo $actionItem['type'] === 'expired' ? 'btn-secondary' : 'btn-primary'; ?> btn-sm"
                           href="<?php echo htmlspecialchars($actionItem['url']); ?>">
                            <?php echo htmlspecialchars($actionItem['action']); ?>
                        </a>
                    </article>
                <?php endforeach; ?>
            </div>
            <?php if (count($actionItems) > 6): ?>
                <p class="action-task-more"><?php echo count($actionItems) - 6; ?> more task<?php echo count($actionItems) - 6 === 1 ? '' : 's'; ?> appear in your student list.</p>
            <?php endif; ?>
        <?php elseif ($assignments): ?>
            <p class="action-center-empty">
                No overdue supervision is waiting<?php if ($universityEvaluationTableReady): ?>, no returned evaluations<?php endif; ?><?php if ($attendanceSchemaReady): ?>, and no attendance reviews<?php endif; ?>.
            </p>
        <?php else: ?>
            <p class="action-center-empty">Assigned students and their tasks will appear here.</p>
        <?php endif; ?>
    </section>

    <!-- Quick stats -->
    <div class="stats-grid">
        <a href="<?php echo BASE_URL; ?>/supervisor/my_students.php" class="stat-card stat-card-primary stat-card-link">
            <div class="stat-icon"></div>
            <div class="stat-content">
                <div class="stat-number"><?php echo count($assignments); ?></div>
                <div class="stat-label">Assigned Student<?php echo count($assignments) === 1 ? '' : 's'; ?></div>
            </div>
        </a>
        <a href="<?php echo BASE_URL; ?>/supervisor/my_students.php?filter=pending" class="stat-card stat-card-warning stat-card-link">
            <div class="stat-icon"></div>
            <div class="stat-content">
                <div class="stat-number"><?php echo (int)$pendingPeriodCount; ?></div>
                <div class="stat-label">Open Supervision<?php echo $pendingPeriodCount === 1 ? '' : 's'; ?></div>
            </div>
        </a>
        <a href="<?php echo BASE_URL; ?>/supervisor/my_students.php?filter=overdue" class="stat-card stat-card-danger stat-card-link">
            <div class="stat-icon">!</div>
            <div class="stat-content">
                <div class="stat-number"><?php echo (int)$expiredPeriodCount; ?></div>
                <div class="stat-label">Expired — follow up</div>
            </div>
        </a>
        <a href="<?php echo BASE_URL; ?>/supervisor/my_students.php?filter=done" class="stat-card stat-card-success stat-card-link">
            <div class="stat-icon"></div>
            <div class="stat-content">
                <div class="stat-number"><?php echo (int)$donePeriodCount; ?></div>
                <div class="stat-label">Completed Supervision<?php echo $donePeriodCount === 1 ? '' : 's'; ?></div>
            </div>
        </a>
    </div>

    <?php if ($universityEvaluationTableReady): ?>
    <section class="evaluation-progress" aria-labelledby="evaluation-progress-heading">
        <div class="evaluation-progress-heading">
            <div>
                <h3 id="evaluation-progress-heading" class="section-heading">Evaluation progress</h3>
                <p>Two supervision rounds per assigned internship. Unrecorded rounds may not be due yet.</p>
            </div>
        </div>
        <div class="evaluation-progress-grid">
            <a class="evaluation-progress-card evaluation-progress-returned" href="?filter=evaluation#student-assignments">
                <strong><?php echo (int)$evaluationSummary['needs_revision']; ?></strong>
                <span>Returned for revision</span>
            </a>
            <a class="evaluation-progress-card" href="<?php echo BASE_URL; ?>/supervisor/coursework_marks.php">
                <strong><?php echo (int)$evaluationSummary['draft_saved']; ?></strong>
                <span>Saved drafts to submit</span>
            </a>
            <article class="evaluation-progress-card">
                <strong><?php echo (int)$evaluationSummary['awaiting_review']; ?></strong>
                <span>Awaiting faculty review</span>
            </article>
            <article class="evaluation-progress-card">
                <strong><?php echo (int)$evaluationSummary['approved']; ?></strong>
                <span>Approved</span>
            </article>
            <article class="evaluation-progress-card">
                <strong><?php echo (int)$evaluationSummary['not_recorded']; ?></strong>
                <span>Not yet recorded</span>
            </article>
        </div>
    </section>
    <?php endif; ?>

    <section class="marks-actions-panel" aria-labelledby="marks-actions-heading">
            <div class="marks-actions-intro">
                <h3 id="marks-actions-heading" class="section-heading">Evaluation tasks</h3>
                <p>Choose the scoring task you need. Presentation scoring opens after the coordinator starts sessions for your faculty.</p>
            </div>
            <div class="marks-actions-grid">
                <a class="marks-action-card" href="<?php echo BASE_URL; ?>/supervisor/coursework_marks.php">
                    <span class="marks-action-title">Coursework scoring</span>
                    <span>Evaluate assigned students, then review and submit their coursework scores.</span>
                    <strong>Open coursework scores &rarr;</strong>
                </a>
                <a class="marks-action-card" href="<?php echo BASE_URL; ?>/supervisor/presentation_marks.php">
                    <span class="marks-action-title">Presentation scoring</span>
                    <span>Score any student with an active presentation session out of 60.</span>
                    <strong>Open presentation panel &rarr;</strong>
                </a>
            </div>
    </section>

    <section class="weekly-logbooks-panel">
        <div class="weekly-logbooks-heading">
            <div>
                <h3 class="section-heading">Weekly Logbooks</h3>
                <p><?php echo $weeklyLogbookCount; ?> submitted in total · <?php echo $recentWeeklyLogbookCount; ?> in the last 30 days</p>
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

    <section class="weekly-logbooks-panel">
        <div class="weekly-logbooks-heading">
            <div>
                <h3 class="section-heading">Messages from Students</h3>
                <p><?php echo $unreadStudentMessageCount; ?> unread message<?php echo $unreadStudentMessageCount === 1 ? '' : 's'; ?></p>
            </div>
            <a href="<?php echo BASE_URL; ?>/supervisor/student_messages.php" class="btn btn-secondary btn-sm">Open Inbox</a>
        </div>
        <?php if ($recentStudentMessages): ?>
            <div class="weekly-logbook-list">
                <?php foreach ($recentStudentMessages as $message): ?>
                    <?php
                    $messagePreview = trim((string)$message['message_body']);
                    if (mb_strlen($messagePreview, 'UTF-8') > 180) {
                        $messagePreview = mb_substr($messagePreview, 0, 180, 'UTF-8') . '…';
                    }
                    ?>
                    <div class="weekly-logbook-row">
                        <div>
                            <strong><?php echo htmlspecialchars($message['student_name'], ENT_QUOTES, 'UTF-8'); ?></strong>
                            <span><?php echo htmlspecialchars($message['student_number'], ENT_QUOTES, 'UTF-8'); ?> · <?php echo htmlspecialchars($message['internship_title'], ENT_QUOTES, 'UTF-8'); ?></span>
                            <small><?php echo htmlspecialchars(formatDateTime($message['created_at']), ENT_QUOTES, 'UTF-8'); ?><?php echo empty($message['read_at']) ? ' · Unread' : ''; ?></small>
                            <p><?php echo htmlspecialchars($messagePreview, ENT_QUOTES, 'UTF-8'); ?></p>
                        </div>
                        <a href="<?php echo BASE_URL; ?>/supervisor/student_messages.php?id=<?php echo (int)$message['message_id']; ?>" class="btn btn-primary btn-sm">Read</a>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <p class="weekly-logbooks-empty">Messages from your assigned students will appear here.</p>
        <?php endif; ?>
    </section>

    <!-- Assigned students -->
    <?php if (!empty($assignments)): ?>

        <div class="student-list-heading" id="student-assignments">
            <h3 class="section-heading">My Students</h3>
            <span><?php echo count($visibleAssignments); ?> of <?php echo count($assignments); ?> assigned</span>
        </div>

        <form method="GET" class="dashboard-filters" role="search">
            <label>
                <span>Search students or companies</span>
                <input type="search" name="q" value="<?php echo htmlspecialchars($dashboardSearch); ?>"
                       placeholder="Name, student number, internship, company">
            </label>
            <label>
                <span>Tasks</span>
                <select name="filter">
                    <?php foreach ([
                        'all' => 'All students',
                        'needs_action' => 'Needs action',
                        'overdue' => 'Expired supervision',
                        'attendance' => 'Attendance review',
                        'evaluation' => 'Evaluation revision',
                    ] as $value => $label): ?>
                        <option value="<?php echo htmlspecialchars($value); ?>" <?php echo $dashboardFilter === $value ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($label); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>
                <span>Internship status</span>
                <select name="internship_status">
                    <?php foreach ([
                        'all' => 'All statuses',
                        'pending' => 'Pending',
                        'in_progress' => 'In progress',
                        'completed' => 'Completed',
                    ] as $value => $label): ?>
                        <option value="<?php echo htmlspecialchars($value); ?>" <?php echo $internshipStatusFilter === $value ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($label); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </label>
            <button type="submit" class="btn btn-primary btn-sm">Apply filters</button>
            <?php if ($dashboardSearch !== '' || $dashboardFilter !== 'all' || $internshipStatusFilter !== 'all'): ?>
                <a class="btn btn-secondary btn-sm" href="<?php echo BASE_URL; ?>/supervisor/dashboard.php#student-assignments">Clear</a>
            <?php endif; ?>
        </form>

        <?php if ($visibleAssignments): ?>
        <div class="assignments-list">
            <?php foreach ($visibleAssignments as $a):
                $aid    = (int)$a['assignment_id'];
                $periods = $periodsByAssignment[$aid] ?? [];
                $internshipEvaluations = $evaluationByInternship[(int)$a['internship_id']] ?? [];
                $nextEvaluationRound = null;
                if ($universityEvaluationTableReady) {
                    foreach ([1, 2] as $roundNumber) {
                        $roundEvaluation = $internshipEvaluations[$roundNumber] ?? null;
                        if (!$roundEvaluation || in_array($roundEvaluation['status'], ['draft', 'rejected'], true)) {
                            $nextEvaluationRound = $roundNumber;
                            break;
                        }
                    }
                }
                $attendanceSnapshot = $attendanceSummaryByInternship[(int)$a['internship_id']] ?? [];
                $logbookSnapshot = $logbookSummaryByInternship[(int)$a['internship_id']] ?? [];
                $pendingCorrections = $correctionCountByInternship[(int)$a['internship_id']] ?? 0;
                $nextSupervision = null;
                foreach ($periods as $period) {
                    if (($period['status'] ?? '') !== 'done'
                        && !isSupervisionPeriodExpired($period['expected_end_date'] ?? null)
                        && ($nextSupervision === null
                            || ($period['expected_end_date'] ?? '') < ($nextSupervision['expected_end_date'] ?? ''))) {
                        $nextSupervision = $period;
                    }
                }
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
                        <span class="internship-status-label">· <?php echo htmlspecialchars(ucfirst(str_replace('_', ' ', $a['internship_status'] ?? 'unknown'))); ?></span>
                    </div>
                    <div class="student-snapshot">
                        <span>
                            <strong>Attendance (30 days)</strong>
                            <?php if ($attendanceSchemaReady): ?>
                                <?php echo (int)($attendanceSnapshot['absences_last_30_days'] ?? 0); ?> absent
                                · <?php echo (int)($attendanceSnapshot['needs_review'] ?? 0); ?> flagged
                                · <?php echo (int)$pendingCorrections; ?> corrections
                            <?php else: ?>
                                Not available
                            <?php endif; ?>
                        </span>
                        <span>
                            <strong>Latest logbook</strong>
                            <?php echo !empty($logbookSnapshot['latest_submission'])
                                ? htmlspecialchars($fmtDate($logbookSnapshot['latest_submission'], 'd M Y'))
                                : 'None submitted'; ?>
                            · <?php echo (int)($logbookSnapshot['submissions_last_30_days'] ?? 0); ?> in 30 days
                        </span>
                        <span>
                            <strong>Next supervision</strong>
                            <?php echo $nextSupervision
                                ? htmlspecialchars(($nextSupervision['period_label'] ?? 'Supervision') . ' · ' . $fmtDate($nextSupervision['expected_end_date'] ?? null))
                                : 'None scheduled'; ?>
                        </span>
                        <?php if ($attendanceSchemaReady && ((int)($attendanceSnapshot['needs_review'] ?? 0) > 0 || $pendingCorrections > 0)): ?>
                            <a href="<?php echo BASE_URL; ?>/supervisor/attendance_review.php">Open attendance reviews</a>
                        <?php endif; ?>
                    </div>

                    <!-- Supervision periods -->
                    <?php if (!empty($periods)): ?>
                        <div class="ac-periods">
                            <?php foreach ($periods as $p):
                                $isDone = (($p['status'] ?? '') === 'done');
                                $isInactive = (($p['status'] ?? '') === 'inactive');
                                $isExpired = !$isDone && ($isInactive || isSupervisionPeriodExpired($p['expected_end_date'] ?? null));
                                $hasStarted = hasSupervisionPeriodStarted($p['start_date'] ?? null);
                                $isNotStarted = !$isDone && !$hasStarted;
                            ?>
                                <div class="period-row <?php echo $isDone ? 'period-done' : ($isExpired ? 'period-expired' : 'period-pending'); ?>">
                                    <div class="period-icon"></div>

                                    <div class="period-body">
                                        <div class="period-name">
                                            <?php echo htmlspecialchars($p['period_label'] ?? 'Supervision'); ?>
                                            <span class="period-badge <?php echo $isDone ? 'badge-done' : ($isExpired ? 'badge-expired' : 'badge-pending'); ?>">
                                                <?php echo $isDone ? 'Done' : ($isInactive ? 'Inactive — admin extension required' : ($isExpired ? 'Expired — admin extension required' : ($isNotStarted ? 'Scheduled' : 'Pending'))); ?>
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
                                        <?php elseif ($isNotStarted): ?>
                                            <div class="period-actions">
                                                <span class="btn btn-secondary btn-sm" aria-disabled="true" title="Confirmation is available on or after the scheduled start date">
                                                    Scheduled — starts <?php echo $fmtDate($p['start_date'] ?? null); ?>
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
                        <?php if ($courseworkMarksReady && $nextEvaluationRound !== null): ?>
                            <a href="<?php echo BASE_URL; ?>/supervisor/evaluate_student.php?internship_id=<?php echo (int)$a['internship_id']; ?>&supervision_number=<?php echo $nextEvaluationRound; ?>"
                               class="btn btn-primary btn-sm">
                                Evaluate Student
                            </a>
                        <?php endif; ?>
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
                                <?php echo htmlspecialchars($roundLabel . ' evaluation ' . ($roundEvaluation['status'] === 'draft' ? 'saved as draft' : $roundEvaluation['status'])); ?>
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
            <div class="empty-state filtered-empty-state">
                <h3>No students match these filters</h3>
                <p>Try a different search or clear the selected filters.</p>
                <a class="btn btn-secondary" href="<?php echo BASE_URL; ?>/supervisor/dashboard.php#student-assignments">Clear filters</a>
            </div>
        <?php endif; ?>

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
    .action-center {
        background: var(--card-bg); border: 1px solid var(--border-color);
        border-radius: 12px; margin-bottom: 22px; padding: 18px 20px;
    }
    .action-center-heading, .evaluation-progress-heading, .student-list-heading {
        align-items: center; display: flex; flex-wrap: wrap; gap: 12px;
        justify-content: space-between;
    }
    .action-center-heading h2 { color: var(--primary-text); font-size: 18px; margin: 0 0 4px; }
    .action-center-heading p, .evaluation-progress-heading p {
        color: var(--secondary-text); font-size: 13px; margin: 0;
    }
    .action-task-list { margin-top: 12px; }
    .action-task {
        align-items: center; border-top: 1px solid var(--border-color);
        display: flex; flex-wrap: wrap; gap: 12px; justify-content: space-between;
        padding: 12px 0;
    }
    .action-task-copy { display: flex; flex: 1; flex-direction: column; gap: 3px; min-width: 220px; }
    .action-task-copy strong { color: var(--primary-text); font-size: 14px; }
    .action-task-copy span { color: var(--secondary-text); font-size: 13px; }
    .action-task-copy small { color: #8A4A3A; font-size: 12px; }
    .action-task-expired { background: #FFF9F7; }
    .action-task-more, .action-center-empty { color: var(--secondary-text); font-size: 13px; margin: 12px 0 0; }
    .evaluation-progress { margin: 0 0 22px; }
    .evaluation-progress-heading .section-heading { margin: 0; }
    .evaluation-progress-heading p { margin-top: 4px; }
    .evaluation-progress-grid {
        display: grid; gap: 10px; grid-template-columns: repeat(5, minmax(0, 1fr)); margin-top: 12px;
    }
    .evaluation-progress-card {
        background: var(--card-bg); border: 1px solid var(--border-color);
        border-radius: 10px; display: flex; flex-direction: column; gap: 4px;
        min-width: 0; padding: 14px; text-decoration: none;
    }
    .evaluation-progress-card strong { color: var(--primary-text); font-size: 22px; }
    .evaluation-progress-card span { color: var(--secondary-text); font-size: 12px; }
    .evaluation-progress-returned { border-color: #D08770; }
    .evaluation-progress-returned strong { color: #9B3D34; }
    .student-list-heading { margin-bottom: 10px; }
    .student-list-heading .section-heading { margin: 0; }
    .student-list-heading > span { color: var(--secondary-text); font-size: 13px; }
    .dashboard-filters {
        align-items: end; background: var(--card-bg); border: 1px solid var(--border-color);
        border-radius: 10px; display: grid; gap: 10px;
        grid-template-columns: minmax(180px, 2fr) repeat(2, minmax(140px, 1fr)) auto auto;
        margin-bottom: 16px; padding: 12px;
    }
    .dashboard-filters label { display: flex; flex-direction: column; gap: 5px; min-width: 0; }
    .dashboard-filters label span { color: var(--secondary-text); font-size: 11px; font-weight: 600; }
    .dashboard-filters input, .dashboard-filters select {
        background: var(--card-bg); border: 1px solid var(--border-color); border-radius: 6px;
        color: var(--primary-text); font: inherit; font-size: 13px; min-height: 36px;
        min-width: 0; padding: 7px 9px; width: 100%;
    }
    .student-snapshot {
        align-items: flex-start; background: var(--page-bg); border-bottom: 1px solid var(--border-color);
        display: flex; flex-wrap: wrap; gap: 8px 18px; padding: 11px 20px;
    }
    .student-snapshot span { color: var(--secondary-text); font-size: 12px; }
    .student-snapshot strong { color: var(--primary-text); margin-right: 4px; }
    .student-snapshot a { color: var(--accent-color); font-size: 12px; font-weight: 600; }
    .internship-status-label { color: var(--secondary-text); font-size: 12px; }
    .filtered-empty-state { margin-bottom: 20px; padding: 30px 20px; }
    .filtered-empty-state h3 { font-size: 18px; }
    .filtered-empty-state .btn { margin-top: 14px; }
    .faculty-attendance-panel { background: var(--card-bg); border: 1px solid var(--border-color); border-radius: 12px; margin: 0 0 20px; padding: 18px; }
    .faculty-attendance-heading { align-items: flex-start; display: flex; flex-wrap: wrap; gap: 12px; justify-content: space-between; margin-bottom: 14px; }
    .faculty-attendance-heading h2 { color: var(--primary-text); font-size: 18px; margin: 0 0 5px; }
    .faculty-attendance-heading p, .faculty-attendance-unavailable { color: var(--secondary-text); font-size: 13px; margin: 0; }
    .faculty-attendance-actions { display: flex; flex-wrap: wrap; gap: 8px; }
    .faculty-attendance-actions .btn { border-radius: 6px; font-size: 12px; padding: 8px 12px; text-decoration: none; }
    .faculty-attendance-actions .btn-primary { background: var(--accent-color); color: #fff; }
    .faculty-attendance-actions .btn-secondary { background: var(--page-bg); border: 1px solid var(--border-color); color: var(--primary-text); }
    .faculty-attendance-stats { display: grid; gap: 10px; grid-template-columns: repeat(4, minmax(0, 1fr)); }
    .faculty-attendance-stats article { background: var(--page-bg); border: 1px solid var(--border-color); border-radius: 8px; display: flex; flex-direction: column; gap: 4px; padding: 12px; }
    .faculty-attendance-stats strong { color: var(--primary-text); font-size: 21px; }
    .faculty-attendance-stats span { color: var(--secondary-text); font-size: 12px; }
    .faculty-attendance-stats .faculty-attendance-attention { border-color: var(--warning, #E4B75B); }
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
    .marks-actions-panel {
        background: var(--card-bg); border: 1px solid var(--border-color);
        border-radius: 12px; padding: 18px; margin: 18px 0;
    }
    .marks-actions-intro .section-heading { margin: 0; }
    .marks-actions-intro p { margin: 5px 0 14px; color: var(--secondary-text); font-size: 13px; }
    .marks-actions-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 12px; }
    .marks-action-card {
        display: flex; flex-direction: column; gap: 7px; padding: 15px;
        border: 1px solid var(--border-color); border-radius: 9px;
        color: var(--primary-text); text-decoration: none; background: var(--page-bg);
    }
    .marks-action-card:hover { border-color: var(--accent-color); box-shadow: var(--shadow-sm); }
    .marks-action-card span:not(.marks-action-title) { color: var(--secondary-text); font-size: 13px; }
    .marks-action-title { font-weight: 700; font-size: 16px; }
    .marks-action-card strong { color: var(--accent-color); font-size: 13px; margin-top: 3px; }
    .ac-footer .btn { display: inline-flex; align-items: center; padding: 7px 12px; border-radius: 6px; text-decoration: none; font-size: 12px; white-space: nowrap; }
    .ac-footer .btn-primary { background: var(--accent-color); color: #fff; }
    .evaluation-status { margin-top: 10px; font-size: 13px; color: var(--secondary-text); }
    .evaluation-status-rejected { color: var(--danger, #C0554A); }
    .evaluation-status-approved { color: var(--success, #4F9A94); }
    @media (max-width: 640px) { .weekly-logbook-row { align-items: flex-start; flex-direction: column; } }
    @media (max-width: 640px) { .marks-actions-grid { grid-template-columns: 1fr; } }
    @media (max-width: 640px) { .faculty-attendance-stats { grid-template-columns: repeat(2, minmax(0, 1fr)); } .faculty-attendance-panel { padding: 14px; } }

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

    /* Stats grid */
    .stats-grid {
        display: grid;
        grid-template-columns: repeat(4, minmax(0, 1fr));
        gap: 14px;
        margin-bottom: 26px;
    }
    .stat-card {
        background: var(--card-bg); border-radius: 12px;
        padding: 18px; display: flex; align-items: center;
        gap: 14px; border: 1px solid var(--border-color);
        transition: box-shadow 0.2s ease, transform 0.2s ease;
    }
    .stat-card-link { color: inherit; text-decoration: none; }
    .stat-card-link:focus-visible { outline: 2px solid var(--accent-color); outline-offset: 3px; }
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
    .stat-card-danger .stat-number { color: #B45B4E; }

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
        .evaluation-progress-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        .dashboard-filters { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        .dashboard-filters label:first-child { grid-column: 1 / -1; }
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
        .student-snapshot { padding: 10px 14px; }
        .dashboard-filters { grid-template-columns: 1fr; }
        .dashboard-filters label:first-child { grid-column: auto; }
        .dashboard-filters .btn { justify-content: center; }
    }
</style>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>