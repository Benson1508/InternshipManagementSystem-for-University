<?php
// supervisor/my_students.php
// Every student this supervisor is assigned to, with their supervision periods.
// Pending periods surface first, each with a Confirm button linking to confirm_supervision.php.

$pageTitle = 'My Students';
$pageSubtitle = 'Students you supervise, and the supervision periods for each';

define('REQUIRE_LOGIN', true);

require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/auth_check.php';
require_once dirname(__DIR__) . '/includes/supervision_automation.php';
require_once dirname(__DIR__) . '/includes/university_evaluations.php';

if (($_SESSION['role'] ?? '') === 'admin') {
    requireAdmin();
}

// ============================================
// Load this supervisor
// ============================================
if (($_SESSION['role'] ?? '') !== 'supervisor' && !isFacultyAdmin()) {
    setFlash('error', 'Supervisor access is required.');
    redirect(BASE_URL . '/admin/dashboard.php');
    exit;
}

$supervisor = dbFetchOne(
    "SELECT supervisor_id, full_name, title, department, faculty_id, status
     FROM university_supervisors
     WHERE user_id = ?",
    [$_SESSION['user_id']]
);

if (!$supervisor || (($_SESSION['role'] ?? '') === 'admin' && $supervisor['status'] !== 'active')) {
    setFlash('error', 'Supervisor profile not found.');
    redirect(($_SESSION['role'] ?? '') === 'admin'
        ? BASE_URL . '/admin/dashboard.php'
        : BASE_URL . '/auth/logout.php');
    exit;
}

if (isFacultyAdmin() && (int)$supervisor['faculty_id'] !== (int)getFacultyScope()) {
    setFlash('error', 'This supervisor profile is not assigned to your faculty.');
    redirect(BASE_URL . '/admin/dashboard.php');
    exit;
}

$supervisorId = (int)$supervisor['supervisor_id'];

// ============================================
// Filters
// ============================================
$filter = isset($_GET['filter']) ? trim($_GET['filter']) : 'all';  // all | pending | overdue | inactive | done
if (!in_array($filter, ['all', 'pending', 'overdue', 'inactive', 'done'], true)) {
    $filter = 'all';
}
$search = isset($_GET['search']) ? trim($_GET['search']) : '';

// ============================================
// Load every assignment for this supervisor, with the internship + student + employer
// ============================================
$assignmentWhere = "WHERE sa.supervisor_id = ?";
$assignmentParams = [$supervisorId];

if (!empty($search)) {
    $assignmentWhere .= " AND (
        s.full_name LIKE ? OR
        s.student_number LIKE ? OR
        e.company_name LIKE ? OR
        i.title LIKE ?
    )";
    $like = '%' . $search . '%';
    $assignmentParams[] = $like;
    $assignmentParams[] = $like;
    $assignmentParams[] = $like;
    $assignmentParams[] = $like;
}

$assignments = dbFetchAll(
    "SELECT sa.assignment_id, sa.status AS assignment_status,
            sa.assigned_at, sa.notes AS assignment_notes,
            i.internship_id, i.title AS internship_title,
            i.start_date AS internship_start, i.end_date AS internship_end,
            i.location AS internship_location, i.academic_year,
            s.student_id, s.full_name AS student_name, s.student_number,
            s.registration_number, s.course, s.phone AS student_phone,
            s.email AS student_email,
            e.company_name, e.industry,
            f.faculty_name
     FROM supervisor_assignments sa
     JOIN internships i              ON sa.internship_id = i.internship_id
     JOIN students s                 ON i.student_id    = s.student_id
     JOIN employers e                ON i.employer_id   = e.employer_id
     LEFT JOIN faculties f           ON s.faculty_id    = f.faculty_id
     $assignmentWhere
     ORDER BY sa.status ASC, s.full_name ASC",
    $assignmentParams
);

$evaluationByInternship = [];
$universityEvaluationTableReady = universityEvaluationTableExists();
$internshipIds = array_values(array_unique(array_map(static function ($assignment) {
    return (int)$assignment['internship_id'];
}, $assignments)));
if ($universityEvaluationTableReady && $internshipIds) {
    $placeholders = implode(',', array_fill(0, count($internshipIds), '?'));
    $evaluations = dbFetchAll(
        "SELECT internship_id, supervision_number, status
         FROM university_supervisor_evaluations
         WHERE supervisor_id = ? AND internship_id IN ($placeholders)",
        array_merge([$supervisorId], $internshipIds)
    );
    foreach ($evaluations as $evaluation) {
        $evaluationByInternship[(int)$evaluation['internship_id']][(int)$evaluation['supervision_number']] = $evaluation;
    }
}

// ============================================
// Load every period for those assignments in one query
// ============================================
$assignmentIds = array_map(function ($a) { return (int)$a['assignment_id']; }, $assignments);

$periodsByAssignment = [];
if (!empty($assignmentIds)) {
    $placeholders = implode(',', array_fill(0, count($assignmentIds), '?'));
    $periods = dbFetchAll(
        "SELECT * FROM supervision_periods
         WHERE assignment_id IN ($placeholders)
         ORDER BY assignment_id ASC, period_number ASC",
        $assignmentIds
    );
    foreach ($periods as $p) {
        $aid = (int)$p['assignment_id'];
        if (!isset($periodsByAssignment[$aid])) {
            $periodsByAssignment[$aid] = [];
        }
        $periodsByAssignment[$aid][] = $p;
    }
}

// ============================================
// Apply the pending/done filter at the card level, and compute per-card totals
// ============================================
$filteredAssignments = [];
$globalPendingCount = 0;
$globalInactiveCount = 0;
$globalOverdueCount = 0;
$globalDoneCount    = 0;

foreach ($assignments as $a) {
    $aid = (int)$a['assignment_id'];
    $myPeriods = $periodsByAssignment[$aid] ?? [];

    $pendingHere = 0;
    $inactiveHere = 0;
    $overdueHere = 0;
    $doneHere    = 0;
    foreach ($myPeriods as $p) {
        if ($p['status'] === 'done') {
            $doneHere++;
        } elseif ($p['status'] === 'inactive' || isSupervisionPeriodExpired($p['expected_end_date'] ?? null)) {
            $inactiveHere++;
            if ($p['status'] !== 'inactive' && isSupervisionPeriodExpired($p['expected_end_date'] ?? null)) {
                $overdueHere++;
            }
        } else {
            $pendingHere++;
        }
    }
    $globalPendingCount += $pendingHere;
    $globalInactiveCount += $inactiveHere;
    $globalOverdueCount += $overdueHere;
    $globalDoneCount    += $doneHere;

    // Apply the filter
    if ($filter === 'pending' && $pendingHere === 0) continue;
    if ($filter === 'overdue' && $overdueHere === 0) continue;
    if ($filter === 'inactive' && $inactiveHere === 0) continue;
    if ($filter === 'done'    && $doneHere === 0)    continue;

    $a['_pending_count'] = $pendingHere;
    $a['_inactive_count'] = $inactiveHere;
    $a['_overdue_count'] = $overdueHere;
    $a['_done_count']    = $doneHere;
    $a['_total_periods'] = count($myPeriods);
    $a['_periods']       = $myPeriods;
    $filteredAssignments[] = $a;
}

// Sort: cards with pending first, then by student name
usort($filteredAssignments, function ($a, $b) {
    if ($a['_pending_count'] !== $b['_pending_count']) {
        return $b['_pending_count'] - $a['_pending_count'];   // more pending first
    }
    return strcmp($a['student_name'], $b['student_name']);
});

require_once dirname(__DIR__) . '/includes/header.php';
?>

<div class="my-students-page">

    <!-- Page intro -->
    <div class="page-intro">
        <div class="intro-text">
            <h1>My Students</h1>
            <p>
                <?php if ($globalPendingCount > 0 || $globalInactiveCount > 0): ?>
                    <?php if ($globalPendingCount > 0): ?>
                    You have <strong><?php echo $globalPendingCount; ?></strong>
                    pending supervision<?php echo $globalPendingCount === 1 ? '' : 's'; ?>
                    across <?php echo count($assignments); ?> student<?php echo count($assignments) === 1 ? '' : 's'; ?>.
                    <?php endif; ?>
                    <?php if ($globalInactiveCount > 0): ?>
                        <?php echo $globalPendingCount > 0 ? '<br>' : ''; ?>
                        <strong><?php echo $globalInactiveCount; ?></strong> supervision period<?php echo $globalInactiveCount === 1 ? ' is' : 's are'; ?>
                        inactive or expired. Only an administrator can extend<?php echo $globalInactiveCount === 1 ? ' it' : ' them'; ?>.
                    <?php endif; ?>
                <?php elseif (count($assignments) > 0): ?>
                    All supervisions are confirmed. No action needed right now.
                <?php else: ?>
                    You are not currently assigned to supervise any students.
                <?php endif; ?>
            </p>
        </div>
        <a href="<?php echo BASE_URL . (isFacultyAdmin() ? '/admin/dashboard.php' : '/supervisor/dashboard.php'); ?>" class="btn btn-secondary">
            ← Dashboard
        </a>
    </div>

    <?php if (count($assignments) > 0): ?>

        <!-- Filter tabs -->
        <div class="status-tabs">
            <a href="?<?php echo http_build_query(array_merge($_GET, ['filter' => 'all', 'search' => $search])); ?>"
               class="tab <?php echo $filter === 'all' ? 'active' : ''; ?>">
                All <span class="tab-count"><?php echo count($assignments); ?></span>
            </a>
            <a href="?<?php echo http_build_query(array_merge($_GET, ['filter' => 'pending', 'search' => $search])); ?>"
               class="tab <?php echo $filter === 'pending' ? 'active' : ''; ?>">
                With pending
                <?php if ($globalPendingCount > 0): ?>
                    <span class="tab-count warn"><?php echo $globalPendingCount; ?></span>
                <?php endif; ?>
            </a>
            <a href="?<?php echo http_build_query(array_merge($_GET, ['filter' => 'overdue', 'search' => $search])); ?>"
               class="tab <?php echo $filter === 'overdue' ? 'active' : ''; ?>">
                Overdue
                <?php if ($globalOverdueCount > 0): ?>
                    <span class="tab-count warn"><?php echo $globalOverdueCount; ?></span>
                <?php endif; ?>
            </a>
            <a href="?<?php echo http_build_query(array_merge($_GET, ['filter' => 'inactive', 'search' => $search])); ?>"
               class="tab <?php echo $filter === 'inactive' ? 'active' : ''; ?>">
                Inactive / expired
                <?php if ($globalInactiveCount > 0): ?>
                    <span class="tab-count warn"><?php echo $globalInactiveCount; ?></span>
                <?php endif; ?>
            </a>
            <a href="?<?php echo http_build_query(array_merge($_GET, ['filter' => 'done', 'search' => $search])); ?>"
               class="tab <?php echo $filter === 'done' ? 'active' : ''; ?>">
                 With confirmed
            </a>
        </div>

        <!-- Search -->
        <div class="search-section">
            <form method="GET" action="" class="search-form">
                <div class="search-input-wrapper">
                    <input type="text" name="search" class="form-control"
                           placeholder="Search by student, company, or internship..."
                           value="<?php echo htmlspecialchars($search); ?>">
                    <button type="submit" class="search-btn"></button>
                </div>
                <input type="hidden" name="filter" value="<?php echo htmlspecialchars($filter); ?>">
                <?php if (!empty($search)): ?>
                    <a href="?filter=<?php echo htmlspecialchars($filter); ?>"
                       class="btn btn-secondary">Clear</a>
                <?php endif; ?>
            </form>
        </div>

        <!-- Student cards -->
        <?php if (empty($filteredAssignments)): ?>
            <div class="card empty-state">
                <div class="empty-icon"></div>
                <h3>No students match this filter</h3>
                <p>
                    <?php if ($filter === 'pending'): ?>
                        Nothing pending — all your supervisions are confirmed.
                    <?php elseif ($filter === 'overdue'): ?>
                        No overdue supervision periods need attention.
                    <?php elseif ($filter === 'done'): ?>
                        Nothing confirmed yet.
                    <?php else: ?>
                        Try a different search term.
                    <?php endif; ?>
                </p>
                <a href="?filter=all" class="btn btn-secondary">Show all students</a>
            </div>
        <?php else: ?>
            <div class="students-list">
                <?php foreach ($filteredAssignments as $a):
                    $aid = (int)$a['assignment_id'];
                    $hasPending = ($a['_pending_count'] > 0);
                    $hasInactive = ($a['_inactive_count'] > 0);
                    $nextEvaluationRound = null;
                    if ($universityEvaluationTableReady) {
                        $studentEvaluations = $evaluationByInternship[(int)$a['internship_id']] ?? [];
                        foreach ([1, 2] as $roundNumber) {
                            $roundEvaluation = $studentEvaluations[$roundNumber] ?? null;
                            if (!$roundEvaluation || in_array($roundEvaluation['status'], ['draft', 'rejected'], true)) {
                                $nextEvaluationRound = $roundNumber;
                                break;
                            }
                        }
                        $nextEvaluationRound = $nextEvaluationRound ?? 2;
                    }
                ?>
                    <div class="student-card <?php echo $hasPending ? 'has-pending' : ($hasInactive ? 'has-inactive' : 'all-done'); ?>">

                        <!-- Card header: student + internship -->
                        <div class="student-card-header">
                            <div class="student-headline">
                                <div class="student-avatar">
                                    <?php echo strtoupper(substr($a['student_name'], 0, 1)); ?>
                                </div>
                                <div class="student-headline-text">
                                    <h3 class="student-name">
                                        <?php echo htmlspecialchars($a['student_name']); ?>
                                    </h3>
                                    <div class="student-meta">
                                        <?php echo htmlspecialchars($a['student_number']); ?>
                                        <?php if (!empty($a['course'])): ?>
                                            · <?php echo htmlspecialchars($a['course']); ?>
                                        <?php endif; ?>
                                        <?php if (!empty($a['faculty_name'])): ?>
                                            · <?php echo htmlspecialchars($a['faculty_name']); ?>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>

                            <div class="card-summary">
                                <?php if ($a['assignment_status'] === 'active' && $nextEvaluationRound !== null): ?>
                                    <a class="btn btn-primary btn-sm"
                                       href="<?php echo BASE_URL; ?>/supervisor/evaluate_student.php?internship_id=<?php echo (int)$a['internship_id']; ?>&supervision_number=<?php echo $nextEvaluationRound; ?>">
                                        Evaluate Student
                                    </a>
                                <?php endif; ?>
                                <?php if ($hasPending): ?>
                                    <span class="summary-pill pending">
                                        <?php echo $a['_pending_count']; ?> pending
                                    </span>
                                <?php endif; ?>
                                <?php if ($a['_inactive_count'] > 0): ?>
                                    <span class="summary-pill inactive">
                                        <?php echo $a['_inactive_count']; ?> inactive / expired
                                    </span>
                                <?php endif; ?>
                                <?php if ($a['_overdue_count'] > 0): ?>
                                    <span class="summary-pill inactive">
                                        <?php echo $a['_overdue_count']; ?> overdue
                                    </span>
                                <?php endif; ?>
                                <?php if ($a['_done_count'] > 0): ?>
                                    <span class="summary-pill done">
                                         <?php echo $a['_done_count']; ?> confirmed
                                    </span>
                                <?php endif; ?>
                            </div>
                        </div>

                        <!-- Internship details -->
                        <div class="student-card-meta">
                            <div class="meta-row">
                                <span class="meta-icon"></span>
                                <span class="meta-text">
                                    <strong><?php echo htmlspecialchars($a['internship_title']); ?></strong>
                                    at <?php echo htmlspecialchars($a['company_name']); ?>
                                </span>
                            </div>
                            <div class="meta-row">
                                <span class="meta-icon"></span>
                                <span class="meta-text">
                                    <?php echo formatDate($a['internship_start'], 'd M Y'); ?>
                                    –
                                    <?php echo formatDate($a['internship_end'], 'd M Y'); ?>
                                </span>
                            </div>
                            <?php if (!empty($a['internship_location'])): ?>
                            <div class="meta-row">
                                <span class="meta-icon"></span>
                                <span class="meta-text"><?php echo htmlspecialchars($a['internship_location']); ?></span>
                            </div>
                            <?php endif; ?>
                        </div>

                        <!-- Supervision periods -->
                        <?php if (!empty($a['_periods'])): ?>
                            <div class="periods-list">
                                <?php foreach ($a['_periods'] as $p):
                                    $isDone = ($p['status'] === 'done');
                                    $isInactive = ($p['status'] === 'inactive');
                                    $isExpired = !$isDone && ($isInactive || isSupervisionPeriodExpired($p['expected_end_date'] ?? null));
                                    $hasStarted = hasSupervisionPeriodStarted($p['start_date'] ?? null);
                                    $isNotStarted = !$isDone && !$hasStarted;
                                ?>
                                    <div class="period-item <?php echo $isDone ? 'period-done' : ($isExpired ? 'period-inactive' : 'period-pending'); ?>">
                                        <div class="period-info">
                                            <div class="period-title-row">
                                                <span class="period-num"><?php echo (int)$p['period_number']; ?></span>
                                                <span class="period-label">
                                                    <?php echo htmlspecialchars($p['period_label']); ?>
                                                </span>
                                                <span class="period-badge <?php echo $isDone ? 'badge-done' : ($isExpired ? 'badge-expired' : 'badge-pending'); ?>">
                                                    <?php echo $isDone ? 'Done' : ($isInactive ? 'Inactive — admin extension required' : ($isExpired ? 'Expired — admin extension required' : ($isNotStarted ? 'Scheduled' : 'Pending'))); ?>
                                                </span>
                                            </div>
                                            <div class="period-dates">
                                                <?php echo formatDate($p['start_date'], 'd M Y'); ?>
                                                –
                                                <?php echo formatDate($p['expected_end_date'], 'd M Y'); ?>
                                            </div>
                                            <?php if ($isDone && !empty($p['completed_at'])): ?>
                                                <div class="period-confirmation">
                                                    Confirmed on
                                                    <strong><?php echo formatDate($p['completed_at'], 'd M Y H:i'); ?></strong>
                                                </div>
                                                <?php if (!empty($p['supervisor_comment'])): ?>
                                                    <div class="period-comment">
                                                        <?php echo nl2br(htmlspecialchars($p['supervisor_comment'])); ?>
                                                    </div>
                                                <?php endif; ?>
                                            <?php endif; ?>
                                        </div>

                                        <?php if (!$isDone && $isExpired): ?>
                                            <div class="period-action">
                                                <span class="btn btn-secondary btn-sm" aria-disabled="true" title="Only an administrator can extend this period">
                                                    <?php echo $isInactive ? 'Inactive — contact admin' : 'Period ended — contact admin'; ?>
                                                </span>
                                        <?php elseif (!$isDone && $isNotStarted): ?>
                                            <div class="period-action">
                                                <span class="btn btn-secondary btn-sm" aria-disabled="true" title="Confirmation is available on or after the scheduled start date">
                                                    Scheduled — starts <?php echo formatDate($p['start_date'], 'd M Y'); ?>
                                                </span>
                                            </div>
                                        <?php elseif (!$isDone): ?>
                                            <div class="period-action">
                                                <a href="<?php echo BASE_URL; ?>/supervisor/confirm_supervision.php?period_id=<?php echo (int)$p['period_id']; ?>"
                                                   class="btn btn-primary btn-sm">
                                                     Confirm
                                                </a>
                                            </div>
                                        <?php else: ?>
                                            <div class="period-action">
                                                <a href="<?php echo BASE_URL; ?>/supervisor/confirm_supervision.php?period_id=<?php echo (int)$p['period_id']; ?>"
                                                   class="btn btn-secondary btn-sm">
                                                    View / Reopen
                                                </a>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php else: ?>
                            <div class="no-periods">
                                No supervision periods have been set up for this assignment yet.
                            </div>
                        <?php endif; ?>

                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

    <?php else: ?>
        <!-- Supervisor has no assignments at all -->
        <div class="card empty-state">
            <div class="empty-icon"></div>
            <h3>No students assigned yet</h3>
            <p>
                When an administrator assigns you to supervise a student's internship,
                they will appear here along with the supervision periods you need to confirm.
            </p>
            <a href="<?php echo BASE_URL; ?>/supervisor/dashboard.php" class="btn btn-secondary">
                Back to Dashboard
            </a>
        </div>
    <?php endif; ?>

</div>

<style>
    .my-students-page { max-width: 1100px; margin: 0 auto; }

    /* Page intro */
    .page-intro {
        display: flex; justify-content: space-between;
        align-items: flex-start; gap: 16px;
        margin-bottom: 20px; flex-wrap: wrap;
    }
    .intro-text h1 {
        font-size: 22px; font-weight: 700;
        color: var(--primary-text); margin: 0 0 6px 0;
    }
    .intro-text p {
        font-size: 14px; color: var(--secondary-text);
        margin: 0; line-height: 1.6;
    }
    .intro-text p strong { color: var(--primary-text); }

    /* Filter tabs */
    .status-tabs {
        display: flex; gap: 4px; margin-bottom: 14px;
        border-bottom: 1px solid var(--border-color);
        overflow-x: auto;
    }
    .tab {
        padding: 10px 16px; text-decoration: none;
        color: var(--secondary-text); font-size: 14px; font-weight: 500;
        border-bottom: 2px solid transparent; margin-bottom: -1px;
        white-space: nowrap;
        transition: all 0.15s ease;
    }
    .tab:hover { color: var(--accent-color); }
    .tab.active {
        color: var(--accent-color);
        border-bottom-color: var(--accent-color);
    }
    .tab-count {
        display: inline-block; margin-left: 6px;
        background: var(--page-bg); color: var(--secondary-text);
        font-size: 11px; font-weight: 700;
        padding: 1px 8px; border-radius: 50px;
    }
    .tab-count.warn { background: #FDF7EB; color: #8A6D2A; }

    /* Search */
    .search-section { margin-bottom: 18px; }
    .search-form {
        display: flex; gap: 10px; align-items: center;
        flex-wrap: wrap;
    }
    .search-input-wrapper {
        position: relative; flex: 1; min-width: 240px;
    }
    .search-input-wrapper .form-control { padding-right: 42px; }
    .search-btn {
        position: absolute; right: 4px; top: 50%;
        transform: translateY(-50%);
        background: none; border: none; cursor: pointer;
        padding: 8px 10px; font-size: 14px;
    }
    .form-control {
        padding: 10px 14px; border: 1px solid var(--border-color);
        border-radius: 8px; font-size: 14px; font-family: inherit;
        background: white; color: var(--primary-text); width: 100%;
    }
    .form-control:focus {
        outline: none; border-color: var(--accent-color);
        box-shadow: 0 0 0 3px rgba(62, 98, 145, 0.1);
    }

    /* Student cards */
    .students-list {
        display: flex; flex-direction: column; gap: 16px;
    }
    .student-card {
        background: var(--card-bg);
        border: 1px solid var(--border-color);
        border-radius: 12px;
        box-shadow: 0 1px 3px rgba(0,0,0,0.06);
        overflow: hidden;
        border-left: 4px solid var(--border-color);
    }
    .student-card.has-pending { border-left-color: #E4B75B; }
    .student-card.has-inactive { border-left-color: #D08770; }
    .student-card.all-done    { border-left-color: #7FB69E; }

    .student-card-header {
        display: flex; justify-content: space-between;
        align-items: flex-start; gap: 16px;
        padding: 18px 22px 12px 22px;
        flex-wrap: wrap;
    }
    .student-headline {
        display: flex; gap: 12px; align-items: center;
        min-width: 0; flex: 1;
    }
    .student-avatar {
        width: 44px; height: 44px; border-radius: 50%;
        background: var(--accent-color); color: white;
        display: flex; align-items: center; justify-content: center;
        font-size: 18px; font-weight: 700;
        flex-shrink: 0;
    }
    .student-name {
        font-size: 17px; font-weight: 700;
        color: var(--primary-text); margin: 0 0 3px 0;
    }
    .student-meta {
        font-size: 13px; color: var(--secondary-text);
    }
    .card-summary { display: flex; gap: 6px; flex-wrap: wrap; }
    .summary-pill {
        padding: 4px 12px; border-radius: 50px;
        font-size: 12px; font-weight: 700;
    }
    .summary-pill.pending { background: #FDF7EB; color: #8A6D2A; }
    .summary-pill.inactive { background: #FCEDEC; color: #9B3D34; }
    .summary-pill.done    { background: #EDF7F3; color: #2D6B56; }

    /* Card meta strip */
    .student-card-meta {
        padding: 0 22px 14px 22px;
        display: flex; flex-direction: column; gap: 6px;
        border-bottom: 1px solid var(--border-color);
    }
    .meta-row {
        display: flex; align-items: center; gap: 8px;
        font-size: 13.5px; color: var(--secondary-text);
    }
    .meta-icon { flex-shrink: 0; }
    .meta-text strong { color: var(--primary-text); font-weight: 600; }

    /* Periods list */
    .periods-list {
        padding: 12px 22px 18px 22px;
        display: flex; flex-direction: column; gap: 10px;
    }
    .period-item {
        display: flex; justify-content: space-between;
        align-items: flex-start; gap: 16px;
        padding: 14px 16px; border-radius: 8px;
        background: var(--page-bg);
        border-left: 3px solid #E4B75B;
    }
    .period-item.period-pending { border-left-color: #E4B75B; }
    .period-item.period-inactive { border-left-color: #D08770; background: #FDF3F1; }
    .period-item.period-done    { border-left-color: #7FB69E; background: #F6FBF9; }

    .period-info { flex: 1; min-width: 0; }
    .period-title-row {
        display: flex; align-items: center; gap: 8px;
        flex-wrap: wrap; margin-bottom: 6px;
    }
    .period-num {
        width: 22px; height: 22px; border-radius: 50%;
        background: var(--accent-color); color: white;
        display: inline-flex; align-items: center; justify-content: center;
        font-size: 11px; font-weight: 700; flex-shrink: 0;
    }
    .period-label {
        font-size: 14px; font-weight: 700;
        color: var(--primary-text);
    }
    .period-badge {
        padding: 2px 10px; border-radius: 50px;
        font-size: 11px; font-weight: 700;
    }
    .badge-pending { background: #FDF7EB; color: #8A6D2A; }
    .badge-done    { background: #EDF7F3; color: #2D6B56; }
    .badge-expired { background: #FCEDEC; color: #9B3D34; }

    .period-dates {
        font-size: 12.5px; color: var(--secondary-text);
        margin-bottom: 4px;
    }
    .period-confirmation {
        font-size: 12.5px; color: var(--secondary-text);
        margin-top: 4px;
    }
    .period-confirmation strong { color: var(--primary-text); }
    .period-comment {
        font-size: 13px; color: var(--primary-text);
        margin-top: 6px; padding: 8px 12px;
        background: rgba(255,255,255,0.7);
        border-left: 3px solid #7FB69E;
        border-radius: 4px;
        line-height: 1.55;
    }
    .period-action { flex-shrink: 0; display: flex; align-items: center; }

    .no-periods {
        padding: 14px 22px 18px 22px;
        font-size: 13px; color: var(--secondary-text);
        font-style: italic;
    }

    /* Empty state */
    .empty-state {
        text-align: center; padding: 48px 24px;
        background: var(--card-bg);
        border: 1px solid var(--border-color);
        border-radius: 12px;
    }
    .empty-icon { font-size: 42px; margin-bottom: 12px; }
    .empty-state h3 {
        font-size: 18px; color: var(--primary-text);
        margin: 0 0 8px 0;
    }
    .empty-state p {
        color: var(--secondary-text); margin: 0 0 20px 0;
        font-size: 14px; line-height: 1.6;
        max-width: 460px; margin-left: auto; margin-right: auto;
    }

    /* Buttons */
    .btn {
        display: inline-flex; align-items: center; gap: 6px;
        padding: 9px 18px; border-radius: 8px;
        font-size: 13.5px; font-weight: 600;
        text-decoration: none; border: 1px solid transparent;
        cursor: pointer; transition: all 0.15s ease;
        font-family: inherit; line-height: 1.4;
        white-space: nowrap;
    }
    .btn-primary   { background: var(--accent-color); color: white; border-color: var(--accent-color); }
    .btn-primary:hover { background: var(--accent-dark); border-color: var(--accent-dark); }
    .btn-secondary { background: var(--page-bg); color: var(--primary-text); border-color: var(--border-color); }
    .btn-secondary:hover { background: var(--border-color); }
    .btn-sm { padding: 6px 14px; font-size: 12.5px; }

    @media (max-width: 768px) {
        .student-card-header { padding: 16px 16px 10px 16px; }
        .student-card-meta   { padding: 0 16px 12px 16px; }
        .periods-list        { padding: 10px 16px 16px 16px; }
        .no-periods          { padding: 12px 16px 16px 16px; }
        .period-item {
            flex-direction: column; align-items: stretch;
        }
        .period-action { width: 100%; justify-content: flex-start; margin-top: 4px; }
        .period-action .btn { width: 100%; justify-content: center; }
        .page-intro { flex-direction: column; }
        .page-intro .btn { width: 100%; justify-content: center; }
    }

    @media (max-width: 480px) {
        .my-students-page { padding: 0 12px; }
        .student-avatar { width: 36px; height: 36px; font-size: 15px; }
        .student-name { font-size: 15px; }
        .status-tabs { padding-bottom: 4px; }
        .tab { padding: 8px 12px; font-size: 13px; }
    }
</style>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>