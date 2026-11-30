<?php
// admin/dashboard.php - Admin Dashboard
// Scoped: Faculty admins only see data for their faculty. Main admins see everything.

define('REQUIRE_LOGIN', true);
define('REQUIRE_ADMIN', true);

require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/auth_check.php';
require_once dirname(__DIR__) . '/includes/audit_log.php';
require_once dirname(__DIR__) . '/includes/university_evaluations.php';

$pageTitle = isFacultyAdmin() ? 'Faculty Admin Dashboard' : 'Main Admin Dashboard';
$pageSubtitle = isFacultyAdmin()
    ? 'Academic overview for your assigned faculty'
    : 'Overview of the internship management system';

// ------------------------------------------------------
// Current admin context
// ------------------------------------------------------
$currentUser  = getCurrentUser();
$isMainAdmin  = isMainAdmin();
$facultyId    = getFacultyScope();  // null for main admin, int for faculty admin

// ------------------------------------------------------
// Reusable scope fragments
// ------------------------------------------------------
// We build three little fragments once and reuse them in every query.
// When $facultyId is null, all three are empty strings — so a main
// admin's queries behave exactly as before.
//
// $scopeS : append to a WHERE clause that has students s joined
// $scopeP : append to a WHERE clause that has internship_placements p joined
// $scopeI : append to a WHERE clause that has internships i joined
$scopeS = '';
$scopeP = '';
$scopeI = '';
$scopeParams      = [];  // params for queries using $scopeS
$scopeParamsP     = [];  // params for queries using $scopeP
$scopeParamsI     = [];  // params for queries using $scopeI

if ($facultyId !== null) {
    $scopeS = ' AND s.faculty_id = ?';
    $scopeParams[] = $facultyId;

    $scopeP = ' AND p.faculty_id = ?';
    $scopeParamsP[] = $facultyId;

    $scopeI = ' AND s.faculty_id = ?';
    $scopeParamsI[] = $facultyId;
}

// ------------------------------------------------------
// Statistics — already faculty-aware via getAdminStats()
// ------------------------------------------------------
$stats = getAdminStats($facultyId);

// Recent activities — audit log has no faculty column, so we hide it
// entirely for faculty admins rather than leak the full audit trail.
$recentActivities = $isMainAdmin ? getRecentAuditLogs(10) : [];
$unreadContactMessageCount = (int)(dbFetchValue(
    'SELECT COUNT(*) FROM contact_messages WHERE is_read = 0'
) ?: 0);
$recentContactMessages = dbFetchAll(
    "SELECT contact_message_id, sender_email, message, is_read, created_at
     FROM contact_messages
     ORDER BY created_at DESC
     LIMIT 3"
);

// ------------------------------------------------------
// PENDING PLACEMENTS
// ------------------------------------------------------
$pendingPlacementCount = dbFetchValue(
    "SELECT COUNT(*) FROM internship_placements p
     WHERE p.status = 'pending'" . $scopeP,
    $scopeParamsP
) ?: 0;

$pendingPlacements = dbFetchAll(
    "SELECT p.*,
            s.full_name as student_name,
            s.student_number,
            f.faculty_name
     FROM internship_placements p
     JOIN students s ON p.student_id = s.student_id
     JOIN faculties f ON p.faculty_id = f.faculty_id
     WHERE p.status = 'pending'" . $scopeP . "
     ORDER BY p.submitted_at DESC
     LIMIT 5",
    $scopeParamsP
);

// ------------------------------------------------------
// PENDING APPLICATIONS
// ------------------------------------------------------
$pendingApplicationsCount = dbFetchValue(
    "SELECT COUNT(*) FROM applications a
     JOIN students s ON a.student_id = s.student_id
     WHERE a.status = 'submitted'" . $scopeS,
    $scopeParams
) ?: 0;

// ------------------------------------------------------
// RECENT SUPERVISION CONFIRMATIONS (last 7 days)
// ------------------------------------------------------
// supervision_periods -> supervisor_assignments -> internships -> students
// Faculty admins see only confirmations for their faculty's students.
// Main admins see everything. Uses the same $scopeS fragment as the
// pending-applications query above.
$recentSupervisionsCount = dbFetchValue(
    "SELECT COUNT(*) FROM supervision_periods sp
     JOIN supervisor_assignments sa ON sp.assignment_id = sa.assignment_id
     JOIN internships i              ON sa.internship_id = i.internship_id
     JOIN students s                 ON i.student_id    = s.student_id
     WHERE sp.status = 'done'
       AND sp.completed_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)" . $scopeS,
    $scopeParams
) ?: 0;

// ------------------------------------------------------
// Faculty administrators review pending evaluations; main administrators
// only see results that have already been approved by a faculty administrator.
// ------------------------------------------------------
$dashboardEvaluationStatus = $isMainAdmin ? 'approved' : 'pending';
$dashboardEvaluationCount = (int)(dbFetchValue(
    "SELECT COUNT(*)
     FROM evaluations e
     JOIN students s ON s.student_id = e.student_id
     WHERE e.status = ?" . $scopeS,
    array_merge([$dashboardEvaluationStatus], $scopeParams)
) ?: 0);
$dashboardEvaluations = dbFetchAll(
    "SELECT e.*, s.full_name as student_name, s.student_number,
            emp.company_name, emp.employer_id
     FROM evaluations e
     JOIN students s ON e.student_id = s.student_id
     JOIN employers emp ON e.employer_id = emp.employer_id
     WHERE e.status = ?" . $scopeS . "
     ORDER BY e.submitted_at DESC
     LIMIT 5",
    array_merge([$dashboardEvaluationStatus], $scopeParams)
);

// Faculty administrators review these submissions; main administrators
// only see evaluations after faculty approval.
$universityEvaluationTableReady = universityEvaluationTableExists();
$universityEvaluationStatus = $isMainAdmin ? 'approved' : 'pending';
$universityEvaluationCount = 0;
$universityEvaluations = [];
if ($universityEvaluationTableReady) {
    $universityEvaluationCountSql = "SELECT COUNT(*)
        FROM university_supervisor_evaluations ue
        WHERE ue.status = ?" . ($facultyId !== null ? ' AND ue.faculty_id = ?' : '');
    $universityEvaluationCountParams = [$universityEvaluationStatus];
    if ($facultyId !== null) {
        $universityEvaluationCountParams[] = $facultyId;
    }
    $universityEvaluationCount = (int)(dbFetchValue(
        $universityEvaluationCountSql,
        $universityEvaluationCountParams
    ) ?: 0);

    $universityEvaluationsSql = "SELECT ue.evaluation_id, ue.status, ue.submitted_at,
        ue.score_technical_learning, ue.score_planning_organising,
        ue.score_professionalism, ue.score_communication,
        ue.score_motivation_commitment, ue.score_responsiveness_flexibility,
        ue.score_analysis_judgement, s.full_name AS student_name,
        s.student_number, i.title AS internship_title,
        us.full_name AS supervisor_name, f.faculty_name
    FROM university_supervisor_evaluations ue
    JOIN students s ON s.student_id = ue.student_id
    JOIN internships i ON i.internship_id = ue.internship_id
    JOIN university_supervisors us ON us.supervisor_id = ue.supervisor_id
    JOIN faculties f ON f.faculty_id = ue.faculty_id
    WHERE ue.status = ?" . ($facultyId !== null ? ' AND ue.faculty_id = ?' : '') . "
    ORDER BY " . ($isMainAdmin ? 'ue.reviewed_at' : 'ue.submitted_at') . " DESC
    LIMIT 5";
    $universityEvaluationsParams = [$universityEvaluationStatus];
    if ($facultyId !== null) {
        $universityEvaluationsParams[] = $facultyId;
    }
    $universityEvaluations = dbFetchAll($universityEvaluationsSql, $universityEvaluationsParams);
}

$combinedMarksPreview = $isMainAdmin && $universityEvaluationTableReady
    ? getUniversityEvaluationMarksRegisterRows(null, null, '', 10, 0)
    : [];
if ($combinedMarksPreview) {
    $combinedMarksPreview = array_values(array_filter($combinedMarksPreview, static function ($row) {
        return $row['first_supervision_score_out_of_40'] !== null
            || $row['second_supervision_score_out_of_40'] !== null
            || $row['employer_score_out_of_40'] !== null;
    }));
}

// ------------------------------------------------------
// PENDING REPORTS
// ------------------------------------------------------
$pendingReports = dbFetchAll(
    "SELECT r.*, s.full_name as student_name, s.student_number,
            i.title as internship_title
     FROM internship_reports r
     JOIN students s ON r.student_id = s.student_id
     JOIN internships i ON r.internship_id = i.internship_id
     WHERE r.status = 'submitted'" . $scopeS . "
     ORDER BY r.submission_date DESC
     LIMIT 5",
    $scopeParams
);

// ------------------------------------------------------
// RECENT STUDENTS
// ------------------------------------------------------
$recentStudents = dbFetchAll(
    "SELECT s.*, f.faculty_name
     FROM students s
     JOIN faculties f ON s.faculty_id = f.faculty_id
     WHERE 1=1" . $scopeS . "
     ORDER BY s.created_at DESC
     LIMIT 5",
    $scopeParams
);

// Main admins see every faculty; faculty admins only see their own group.
$studentsByFaculty = dbFetchAll(
    "SELECT f.faculty_id, f.faculty_name, COUNT(s.student_id) AS student_count
     FROM faculties f
     LEFT JOIN students s ON s.faculty_id = f.faculty_id
     WHERE 1 = 1" . ($facultyId !== null ? ' AND f.faculty_id = ?' : '') . "
     GROUP BY f.faculty_id, f.faculty_name
     ORDER BY f.faculty_name",
    $facultyId !== null ? [$facultyId] : []
);

// ------------------------------------------------------
// RECENT INTERNSHIPS
// ------------------------------------------------------
$recentInternships = dbFetchAll(
    "SELECT i.*, s.full_name as student_name, e.company_name
     FROM internships i
     JOIN students s ON i.student_id = s.student_id
     JOIN employers e ON i.employer_id = e.employer_id
     WHERE i.is_deleted = 0" . $scopeI . "
     ORDER BY i.created_at DESC
     LIMIT 5",
    $scopeParamsI
);

// ------------------------------------------------------
// MONTHLY STATS (last 6 months) — scoped by faculty too
// ------------------------------------------------------
$monthlyStats = [];
for ($i = 5; $i >= 0; $i--) {
    $month     = date('Y-m', strtotime("-$i months"));
    $monthName = date('M', strtotime("-$i months"));

    if ($facultyId !== null) {
        $internships = dbFetchValue(
            "SELECT COUNT(*) FROM internships i
             JOIN students s ON i.student_id = s.student_id
             WHERE DATE_FORMAT(i.created_at, '%Y-%m') = ?
               AND i.is_deleted = 0
               AND s.faculty_id = ?",
            [$month, $facultyId]
        );

        $students = dbFetchValue(
            "SELECT COUNT(*) FROM students
             WHERE DATE_FORMAT(created_at, '%Y-%m') = ?
               AND faculty_id = ?",
            [$month, $facultyId]
        );
    } else {
        $internships = dbFetchValue(
            "SELECT COUNT(*) FROM internships
             WHERE DATE_FORMAT(created_at, '%Y-%m') = ? AND is_deleted = 0",
            [$month]
        );

        $students = dbFetchValue(
            "SELECT COUNT(*) FROM students
             WHERE DATE_FORMAT(created_at, '%Y-%m') = ?",
            [$month]
        );
    }

    $monthlyStats[] = [
        'month'       => $monthName,
        'internships' => (int)$internships,
        'students'    => (int)$students
    ];
}

require_once dirname(__DIR__) . '/includes/header.php';
?>

<!-- ============================================ -->
<!-- ADMIN DASHBOARD CONTENT -->
<!-- ============================================ -->

<!-- Stats Cards -->
<div class="stats-strip">
    <div class="stat-block">
        <div class="stat-number"><?php echo number_format($stats['total_students']); ?></div>
        <div class="stat-label">
            <?php echo $isMainAdmin ? 'Total students' : 'Students in your faculty'; ?>
        </div>
    </div>

    <div class="stat-block">
        <div class="stat-number"><?php echo number_format($stats['total_employers']); ?></div>
        <div class="stat-label">Total employers</div>
    </div>

    <div class="stat-block">
        <div class="stat-number"><?php echo number_format($stats['active_internships']); ?></div>
        <div class="stat-label">Active internships</div>
    </div>

    <div class="stat-block<?php echo $pendingPlacementCount > 0 ? ' stat-block-attention' : ''; ?>">
        <div class="stat-number"><?php echo number_format($pendingPlacementCount); ?></div>
        <div class="stat-label">Pending placements</div>
    </div>

    <!-- Pending applications tile -->
    <div class="stat-block<?php echo $pendingApplicationsCount > 0 ? ' stat-block-attention' : ''; ?>">
        <div class="stat-number"><?php echo number_format($pendingApplicationsCount); ?></div>
        <div class="stat-label">Pending applications</div>
    </div>

    <div class="stat-block<?php echo (!$isMainAdmin && $stats['pending_evaluations'] > 0) ? ' stat-block-attention' : ''; ?>">
        <div class="stat-number"><?php echo number_format($isMainAdmin ? $dashboardEvaluationCount : $stats['pending_evaluations']); ?></div>
        <div class="stat-label"><?php echo $isMainAdmin ? 'Faculty-approved employer evaluations' : 'Evaluations awaiting review'; ?></div>
    </div>

    <div class="stat-block<?php echo (!$isMainAdmin && $universityEvaluationCount > 0) ? ' stat-block-attention' : ''; ?>">
        <div class="stat-number"><?php echo number_format($universityEvaluationCount); ?></div>
        <div class="stat-label"><?php echo $isMainAdmin ? 'Faculty-approved supervisor scores' : 'Supervisor scores awaiting review'; ?></div>
    </div>

    <div class="stat-block<?php echo $stats['pending_reports'] > 0 ? ' stat-block-attention' : ''; ?>">
        <div class="stat-number"><?php echo number_format($stats['pending_reports']); ?></div>
        <div class="stat-label">Pending reports</div>
    </div>

    <!-- NEW: Supervision confirmations (last 7 days) -->
    <div class="stat-block<?php echo $recentSupervisionsCount > 0 ? ' stat-block-attention' : ''; ?>">
        <div class="stat-number"><?php echo number_format($recentSupervisionsCount); ?></div>
        <div class="stat-label">Supervision confirmations (7d)</div>
    </div>

    <div class="stat-block">
        <div class="stat-number"><?php echo number_format($stats['avg_score'], 1); ?></div>
        <div class="stat-label">Average score</div>
    </div>
</div>

<?php if (!$universityEvaluationTableReady): ?>
    <div class="alert alert-warning" role="alert">
        University supervisor evaluations are not enabled in the database yet.
        Import <code>database/20261029_university_supervisor_evaluations.sql</code> in phpMyAdmin, then reload this page.
    </div>
<?php endif; ?>

    <?php if ($combinedMarksPreview): ?>
    <div class="dashboard-row">
        <div class="dashboard-col full-width">
            <div class="card">
                <div class="card-header">
                    <h3 class="card-title">Faculty-approved Combined Marks</h3>
                    <a href="<?php echo BASE_URL; ?>/admin/evaluations/export_marks_register.php"
                       class="btn btn-sm btn-primary">Download CSV</a>
                </div>
                <div class="table-responsive">
                    <table class="table">
                        <thead>
                            <tr>
                                <th>Student</th>
                                <th>Internship</th>
                                <th>1st Lecturer supervision</th>
                                <th>2nd Lecturer supervision</th>
                                <th>Employer marks</th>
                                <th>Combined average</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($combinedMarksPreview as $markRow): ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($markRow['student_name']); ?></td>
                                    <td><?php echo htmlspecialchars($markRow['internship_title'] ?? 'No internship'); ?></td>
                                    <td><?php echo $markRow['first_supervision_score_out_of_40'] !== null
                                        ? number_format((float)$markRow['first_supervision_score_out_of_40'], 2)
                                        : '—'; ?></td>
                                    <td><?php echo $markRow['second_supervision_score_out_of_40'] !== null
                                        ? number_format((float)$markRow['second_supervision_score_out_of_40'], 2)
                                        : '—'; ?></td>
                                    <td><?php echo $markRow['employer_score_out_of_40'] !== null
                                        ? number_format((float)$markRow['employer_score_out_of_40'], 2)
                                        : '—'; ?></td>
                                    <td><?php echo $markRow['combined_average_out_of_40'] !== null
                                        ? number_format((float)$markRow['combined_average_out_of_40'], 2)
                                        : '—'; ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>

<!-- Charts Row -->
<div class="dashboard-row">
    <div class="dashboard-col chart-col">
        <div class="card">
            <div class="card-header">
                <h3 class="card-title">Monthly Activity</h3>
                <span class="card-subtitle">
                    Last 6 months<?php echo $isMainAdmin ? '' : ' — your faculty only'; ?>
                </span>
            </div>
            <div class="chart-container">
                <canvas id="monthlyChart" height="250"></canvas>
            </div>
        </div>
    </div>

    <div class="dashboard-col">
        <div class="card">
            <div class="card-header">
                <h3 class="card-title">Contact Us Messages</h3>
                <a href="<?php echo BASE_URL; ?>/admin/contact_messages.php" class="btn btn-sm btn-primary">
                    Open Inbox<?php echo $unreadContactMessageCount > 0 ? ' (' . number_format($unreadContactMessageCount) . ' new)' : ''; ?>
                </a>
            </div>
            <?php if ($recentContactMessages): ?>
                <div class="pending-list">
                    <?php foreach ($recentContactMessages as $contactMessage): ?>
                        <div class="pending-item">
                            <div class="pending-info">
                                <span class="pending-name"><?php echo htmlspecialchars($contactMessage['sender_email'], ENT_QUOTES, 'UTF-8'); ?></span>
                                <span class="pending-detail"><?php
                                    $preview = preg_replace('/\s+/', ' ', $contactMessage['message']);
                                    echo htmlspecialchars(mb_substr($preview, 0, 120), ENT_QUOTES, 'UTF-8');
                                    echo mb_strlen($preview) > 120 ? '…' : '';
                                ?></span>
                                <?php if (!(int)$contactMessage['is_read']): ?>
                                    <span class="sidebar-badge">New</span>
                                <?php endif; ?>
                            </div>
                            <div class="pending-actions">
                                <span class="pending-time"><?php echo htmlspecialchars(formatDate($contactMessage['created_at'], 'd M Y H:i')); ?></span>
                                <a href="<?php echo BASE_URL; ?>/admin/contact_messages.php?id=<?php echo (int)$contactMessage['contact_message_id']; ?>"
                                   class="btn btn-sm btn-secondary">View &amp; Reply</a>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <div class="card-body"><p>No Contact Us messages have been received yet.</p></div>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php if ($universityEvaluationTableReady): ?>
<div class="dashboard-row">
    <div class="dashboard-col full-width">
        <div class="card">
            <div class="card-header">
                <h3 class="card-title">
                    <?php echo $isMainAdmin ? 'Faculty-approved University Supervisor Scores' : 'University Supervisor Scores Awaiting Review'; ?>
                </h3>
                <a href="<?php echo BASE_URL; ?>/admin/evaluations/university_supervisor_evaluations.php"
                   class="btn btn-sm btn-primary">
                    View All (<?php echo number_format($universityEvaluationCount); ?>)
                </a>
                <a href="<?php echo BASE_URL; ?>/admin/evaluations/export_university_supervisor_evaluations.php"
                   class="btn btn-sm btn-secondary">
                    Download <?php echo $isMainAdmin ? 'approved' : 'visible'; ?> scores CSV
                </a>
                <?php if ($isMainAdmin): ?>
                    <a href="<?php echo BASE_URL; ?>/admin/evaluations/marks_register.php"
                       class="btn btn-sm btn-secondary">Combined marks register</a>
                    <a href="<?php echo BASE_URL; ?>/admin/evaluations/export_marks_register.php"
                       class="btn btn-sm btn-secondary">Download combined marks CSV</a>
                <?php endif; ?>
            </div>
            <?php if ($universityEvaluations): ?>
                <div class="pending-list">
                    <?php foreach ($universityEvaluations as $universityEvaluation): ?>
                        <div class="pending-item">
                            <div class="pending-info">
                                <span class="pending-name"><?php echo htmlspecialchars($universityEvaluation['student_name']); ?></span>
                                <span class="pending-detail"><?php echo htmlspecialchars($universityEvaluation['student_number']); ?></span>
                                <span class="pending-detail">•</span>
                                <span class="pending-detail"><?php echo htmlspecialchars($universityEvaluation['internship_title']); ?></span>
                                <?php if ($isMainAdmin): ?>
                                    <span class="pending-detail">•</span>
                                    <span class="pending-detail"><?php echo htmlspecialchars($universityEvaluation['faculty_name']); ?></span>
                                <?php endif; ?>
                            </div>
                            <div class="pending-actions">
                                <span class="pending-time">
                                    <?php echo universityEvaluationTotal($universityEvaluation); ?> / 40 points
                                    · <?php echo formatDate($universityEvaluation['submitted_at'], 'd M Y'); ?>
                                </span>
                                <a href="<?php echo BASE_URL; ?>/admin/evaluations/view_university_supervisor_evaluation.php?id=<?php echo (int)$universityEvaluation['evaluation_id']; ?>"
                                   class="btn btn-sm btn-primary">
                                    <?php echo $isMainAdmin ? 'View' : 'Review'; ?>
                                </a>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <div class="empty-message">
                    <span><?php echo $isMainAdmin ? 'No faculty-approved university supervisor scores yet.' : 'No supervisor scores are awaiting review in your faculty.'; ?></span>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- Pending Items Row #1: Placements -->
<?php if ($pendingPlacementCount > 0): ?>
<div class="dashboard-row">
    <div class="dashboard-col full-width">
        <div class="card placement-highlight-card">
            <div class="card-header">
                <h3 class="card-title">Pending Placement Submissions</h3>
                <a href="<?php echo BASE_URL; ?>/admin/placements/list_placements.php?status=pending"
                   class="btn btn-sm btn-primary">
                    View All (<?php echo $pendingPlacementCount; ?>)
                </a>
            </div>

            <div class="pending-list">
                <?php foreach ($pendingPlacements as $placement): ?>
                    <div class="pending-item placement-item">
                        <div class="pending-info">
                            <span class="pending-name"><?php echo htmlspecialchars($placement['student_name']); ?></span>
                            <span class="pending-detail"><?php echo htmlspecialchars($placement['student_number']); ?></span>
                            <span class="pending-detail">•</span>
                            <span class="pending-detail"><?php echo htmlspecialchars($placement['company_name'] ?? ''); ?></span>
                            <?php if ($isMainAdmin): ?>
                                <span class="pending-detail">•</span>
                                <span class="pending-faculty"><?php echo htmlspecialchars($placement['faculty_name']); ?></span>
                            <?php endif; ?>
                        </div>
                        <div class="pending-actions">
                            <span class="pending-time"><?php echo formatDate($placement['submitted_at'], 'd M Y H:i'); ?></span>
                            <a href="<?php echo BASE_URL; ?>/admin/placements/view_placement.php?id=<?php echo $placement['placement_id']; ?>"
                               class="btn btn-sm btn-primary">
                                Review
                            </a>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- Pending Items Row #2: Evaluations & Reports -->
<div class="dashboard-row">
    <div class="dashboard-col">
        <div class="card">
            <div class="card-header">
                <h3 class="card-title"><?php echo $isMainAdmin ? 'Faculty-approved Employer Evaluations' : 'Evaluations Awaiting Faculty Review'; ?></h3>
                <?php if ($dashboardEvaluationCount > 0): ?>
                    <a href="<?php echo BASE_URL; ?>/admin/evaluations/list_evaluations.php?status=<?php echo $isMainAdmin ? 'approved' : 'pending'; ?>"
                       class="btn btn-sm btn-primary">
                        View All (<?php echo number_format($dashboardEvaluationCount); ?>)
                    </a>
                <?php endif; ?>
                <?php if ($isMainAdmin): ?>
                    <a href="<?php echo BASE_URL; ?>/admin/evaluations/export_bulk.php?format=csv"
                       class="btn btn-sm btn-secondary">Download approved evaluations CSV</a>
                <?php endif; ?>
            </div>

            <?php if (!empty($dashboardEvaluations)): ?>
                <div class="pending-list">
                    <?php foreach ($dashboardEvaluations as $eval): ?>
                        <div class="pending-item">
                            <div class="pending-info">
                                <span class="pending-name"><?php echo htmlspecialchars($eval['student_name']); ?></span>
                                <span class="pending-detail"><?php echo htmlspecialchars($eval['student_number']); ?></span>
                                <span class="pending-detail">•</span>
                                <span class="pending-detail"><?php echo htmlspecialchars($eval['company_name']); ?></span>
                                <?php if ($isMainAdmin): ?>
                                    <span class="pending-detail">• Faculty-approved</span>
                                <?php endif; ?>
                            </div>
                            <div class="pending-actions">
                                <span class="pending-time"><?php echo formatDate($eval['submitted_at'], 'd M Y H:i'); ?></span>
                                <a href="<?php echo BASE_URL; ?>/admin/evaluations/view_evaluation.php?id=<?php echo (int)$eval['evaluation_id']; ?>"
                                   class="btn btn-sm btn-primary">
                                    <?php echo $isMainAdmin ? 'View' : 'Review'; ?>
                                </a>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <div class="empty-message">
                    <span><?php echo $isMainAdmin
                        ? 'No faculty-approved employer evaluations are available.'
                        : 'No evaluations are awaiting review in your faculty.'; ?></span>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <div class="dashboard-col">
        <div class="card">
            <div class="card-header">
                <h3 class="card-title">Pending Reports</h3>
                <?php if ($stats['pending_reports'] > 0): ?>
                    <a href="<?php echo BASE_URL; ?>/admin/reports/list_reports.php?status=submitted"
                       class="btn btn-sm btn-primary">
                        View All (<?php echo $stats['pending_reports']; ?>)
                    </a>
                <?php endif; ?>
            </div>

            <?php if (!empty($pendingReports)): ?>
                <div class="pending-list">
                    <?php foreach ($pendingReports as $report): ?>
                        <div class="pending-item">
                            <div class="pending-info">
                                <span class="pending-name"><?php echo htmlspecialchars($report['student_name']); ?></span>
                                <span class="pending-detail"><?php echo htmlspecialchars($report['student_number']); ?></span>
                                <span class="pending-detail">•</span>
                                <span class="pending-detail"><?php echo htmlspecialchars($report['internship_title']); ?></span>
                            </div>
                            <div class="pending-actions">
                                <span class="pending-time"><?php echo formatDate($report['submission_date'], 'd M Y H:i'); ?></span>
                                <a href="<?php echo BASE_URL; ?>/admin/reports/view_report.php?id=<?php echo $report['report_id']; ?>"
                                   class="btn btn-sm btn-primary">
                                    Review
                                </a>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <div class="empty-message">
                    <span>No pending reports<?php echo $isMainAdmin ? '' : ' in your faculty'; ?></span>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<div class="dashboard-row">
    <div class="dashboard-col full-width">
        <div class="card">
            <div class="card-header">
                <h3 class="card-title">Students by Faculty</h3>
                <a href="<?php echo BASE_URL; ?>/admin/students/list_students.php" class="btn btn-sm btn-secondary">
                    All Students
                </a>
            </div>
            <?php if ($studentsByFaculty): ?>
                <div class="faculty-table-wrap">
                    <table class="faculty-student-table">
                        <thead>
                            <tr>
                                <th scope="col">#</th>
                                <th scope="col">Faculty</th>
                                <th scope="col">Students</th>
                                <th scope="col"><span class="sr-only">Actions</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($studentsByFaculty as $index => $facultyGroup): ?>
                                <tr>
                                    <td class="faculty-row-number"><?php echo (int)$index + 1; ?></td>
                                    <td>
                                        <a class="faculty-name-link"
                                           href="<?php echo BASE_URL; ?>/admin/students/list_students.php?faculty=<?php echo (int)$facultyGroup['faculty_id']; ?>">
                                            <?php echo htmlspecialchars($facultyGroup['faculty_name'], ENT_QUOTES, 'UTF-8'); ?>
                                        </a>
                                    </td>
                                    <td class="faculty-student-count"><?php echo number_format((int)$facultyGroup['student_count']); ?></td>
                                    <td class="faculty-row-action">
                                        <a href="<?php echo BASE_URL; ?>/admin/students/list_students.php?faculty=<?php echo (int)$facultyGroup['faculty_id']; ?>">
                                            View students
                                        </a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <div class="empty-message"><span>No faculties are available.</span></div>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Recent Activity Row -->
<div class="dashboard-row">
    <div class="dashboard-col">
        <div class="card">
            <div class="card-header">
                <h3 class="card-title">Recent Students</h3>
                <a href="<?php echo BASE_URL; ?>/admin/students/list_students.php" class="btn btn-sm btn-secondary">
                    View All
                </a>
            </div>

            <?php if (!empty($recentStudents)): ?>
                <div class="recent-list">
                    <?php foreach ($recentStudents as $student): ?>
                        <div class="recent-item">
                            <div class="recent-info">
                                <span class="recent-name"><?php echo htmlspecialchars($student['full_name']); ?></span>
                                <span class="recent-detail"><?php echo htmlspecialchars($student['student_number']); ?></span>
                                <span class="recent-detail">•</span>
                                <span class="recent-detail"><?php echo htmlspecialchars($student['faculty_name']); ?></span>
                            </div>
                            <span class="recent-time"><?php echo formatDate($student['created_at'], 'd M Y'); ?></span>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <div class="empty-message">
                    <span>No students<?php echo $isMainAdmin ? ' registered yet' : ' in your faculty'; ?></span>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <div class="dashboard-col">
        <div class="card">
            <div class="card-header">
                <h3 class="card-title">Recent Internships</h3>
                <a href="<?php echo BASE_URL; ?>/admin/internships/list_internships.php" class="btn btn-sm btn-secondary">
                    View All
                </a>
            </div>

            <?php if (!empty($recentInternships)): ?>
                <div class="recent-list">
                    <?php foreach ($recentInternships as $internship): ?>
                        <div class="recent-item">
                            <div class="recent-info">
                                <span class="recent-name"><?php echo htmlspecialchars($internship['student_name']); ?></span>
                                <span class="recent-detail">→</span>
                                <span class="recent-detail"><?php echo htmlspecialchars($internship['company_name']); ?></span>
                            </div>
                            <span class="recent-badge <?php echo $internship['status']; ?>">
                                <?php echo ucfirst(str_replace('_', ' ', $internship['status'])); ?>
                            </span>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <div class="empty-message">
                    <span>No internships assigned<?php echo $isMainAdmin ? ' yet' : ' in your faculty'; ?></span>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Recent Activity Log — main admin only -->
<?php if ($isMainAdmin): ?>
<div class="card">
    <div class="card-header">
        <h3 class="card-title">Recent Activity Log</h3>
        <a href="<?php echo BASE_URL; ?>/admin/audit_logs.php" class="btn btn-sm btn-secondary">
            View All
        </a>
    </div>

    <?php if (!empty($recentActivities)): ?>
        <div class="activity-list">
            <?php foreach ($recentActivities as $log): ?>
                <div class="activity-item">
                    <div class="activity-content">
                        <div class="activity-message">
                            <strong><?php echo htmlspecialchars($log['actor_email'] ?? 'System'); ?></strong>
                            <?php
                            $actionText = str_replace('_', ' ', $log['action']);
                            $entityText = $log['entity_type'] ?? '';
                            if ($entityText !== '' && stripos($actionText, $entityText) === false) {
                                echo htmlspecialchars($actionText) . ' ' . htmlspecialchars($entityText);
                            } else {
                                echo htmlspecialchars($actionText);
                            }
                            ?>
                            <span class="activity-detail"><?php echo htmlspecialchars($log['details'] ?? ''); ?></span>
                        </div>
                        <span class="activity-time"><?php echo formatDateTime($log['created_at']); ?></span>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php else: ?>
        <div class="empty-message">
            <span>No recent activity</span>
        </div>
    <?php endif; ?>
</div>
<?php endif; ?>

<!-- ============================================ -->
<!-- DASHBOARD STYLES -->
<!-- ============================================ -->
<style>
    .stats-strip {
        display: flex;
        flex-wrap: wrap;
        background: var(--card-bg);
        border: 1px solid var(--border-color);
        border-radius: 10px;
        margin-bottom: 24px;
        overflow: hidden;
    }

    .stat-block {
        flex: 1 1 0;
        min-width: 140px;
        padding: 18px 20px;
        border-right: 1px solid var(--border-color);
        border-bottom: 1px solid var(--border-color);
    }

    .stat-block:last-child { border-right: none; }

    .stat-number {
        font-size: 26px;
        font-weight: 700;
        color: var(--primary-text);
        line-height: 1.2;
    }

    .stat-label {
        font-size: 12.5px;
        color: var(--secondary-text);
        margin-top: 4px;
    }

    .stat-block-attention { background: #FDF9EF; }
    .stat-block-attention .stat-number { color: #8A6D2A; }

    .dashboard-row {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 20px;
        margin-bottom: 20px;
    }

    .dashboard-col { min-width: 0; }
    .dashboard-col.full-width { grid-column: 1 / -1; }

    .faculty-table-wrap { overflow-x: auto; }
    .faculty-student-table { width: 100%; border-collapse: collapse; text-align: left; }
    .faculty-student-table th,
    .faculty-student-table td { padding: 13px 18px; border-bottom: 1px solid var(--border-color); }
    .faculty-student-table th { color: var(--secondary-text); font-size: 12px; font-weight: 600; letter-spacing: 0.04em; text-transform: uppercase; }
    .faculty-student-table tbody tr:last-child td { border-bottom: 0; }
    .faculty-student-table tbody tr:hover { background: var(--page-bg); }
    .faculty-row-number { width: 52px; color: var(--secondary-text); font-size: 13px; }
    .faculty-name-link { color: var(--primary-text); font-weight: 600; text-decoration: none; }
    .faculty-name-link:hover { text-decoration: underline; text-underline-offset: 3px; }
    .faculty-student-count { color: var(--secondary-text); white-space: nowrap; }
    .faculty-row-action { text-align: right; white-space: nowrap; }
    .faculty-row-action a { color: var(--primary-text); font-size: 13px; font-weight: 600; text-decoration: underline; text-underline-offset: 3px; }

    .sr-only { position: absolute; width: 1px; height: 1px; padding: 0; margin: -1px; overflow: hidden; clip: rect(0, 0, 0, 0); white-space: nowrap; border: 0; }

    .placement-highlight-card { border-left: 4px solid #0F8B85; }
    .placement-highlight-card .card-title { color: #0F8B85; }

    .placement-item {
        background: #F0FAF9 !important;
        border: 1px solid #D0EDEA;
    }
    .placement-item:hover { background: #E0F2F1 !important; }

    .pending-faculty {
        font-size: 12px;
        color: #0F8B85;
        font-weight: 500;
        background: rgba(15, 139, 133, 0.08);
        padding: 1px 8px;
        border-radius: 50px;
    }

    .quick-actions {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 10px;
    }

    .quick-action {
        display: flex;
        align-items: center;
        gap: 12px;
        padding: 14px 16px;
        background: var(--page-bg);
        border-radius: 8px;
        text-decoration: none;
        color: var(--primary-text);
        transition: all 0.3s ease;
        border: 1px solid transparent;
    }

    .quick-action:hover {
        background: var(--accent-light);
        border-color: var(--accent-color);
        transform: translateY(-2px);
        box-shadow: 0 4px 12px rgba(0,0,0,0.06);
    }

    .action-title { font-size: 14px; font-weight: 600; color: var(--primary-text); }
    .action-desc  { font-size: 12px; color: var(--secondary-text); margin-top: 1px; }

    .pending-list { display: flex; flex-direction: column; gap: 8px; }

    .pending-item {
        display: flex;
        justify-content: space-between;
        align-items: center;
        padding: 10px 12px;
        background: var(--page-bg);
        border-radius: 8px;
        transition: all 0.2s ease;
        flex-wrap: wrap;
        gap: 8px;
    }

    .pending-item:hover { background: var(--accent-light); }

    .pending-info { display: flex; align-items: center; gap: 6px; flex-wrap: wrap; }
    .pending-name { font-weight: 600; color: var(--primary-text); }
    .pending-detail { font-size: 13px; color: var(--secondary-text); }
    .pending-actions { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; }
    .pending-time { font-size: 12px; color: var(--secondary-text); }

    .recent-list { display: flex; flex-direction: column; gap: 6px; }

    .recent-item {
        display: flex;
        justify-content: space-between;
        align-items: center;
        padding: 8px 12px;
        border-radius: 6px;
        transition: all 0.2s ease;
        flex-wrap: wrap;
        gap: 6px;
    }
    .recent-item:hover { background: var(--page-bg); }

    .recent-info { display: flex; align-items: center; gap: 6px; flex-wrap: wrap; }
    .recent-name { font-weight: 500; color: var(--primary-text); }
    .recent-detail { font-size: 13px; color: var(--secondary-text); }
    .recent-time { font-size: 12px; color: var(--secondary-text); }

    .recent-badge {
        font-size: 11px;
        font-weight: 600;
        padding: 2px 10px;
        border-radius: 50px;
        text-transform: capitalize;
    }
    .recent-badge.pending     { background: #FDF7EB; color: #8A6D2A; }
    .recent-badge.in_progress { background: #EBF2FA; color: #2A4A6F; }
    .recent-badge.completed   { background: #EDF7F3; color: #2D6B56; }

    .activity-list { display: flex; flex-direction: column; gap: 4px; }

    .activity-item {
        display: flex;
        align-items: flex-start;
        padding: 10px 12px;
        border-radius: 6px;
        transition: all 0.2s ease;
    }
    .activity-item:hover { background: var(--page-bg); }

    .activity-content { flex: 1; min-width: 0; }
    .activity-message { font-size: 14px; color: var(--primary-text); word-break: break-word; }
    .activity-message strong { color: var(--accent-color); }
    .activity-detail { color: var(--secondary-text); font-size: 13px; }
    .activity-time { font-size: 12px; color: var(--secondary-text); display: block; margin-top: 2px; }

    .chart-container { padding: 8px 0; }
    .empty-message { padding: 20px; text-align: center; color: var(--secondary-text); font-size: 14px; }

    @media (max-width: 1024px) {
        .dashboard-row { grid-template-columns: 1fr; }
        .quick-actions { grid-template-columns: 1fr 1fr; }
    }

    @media (max-width: 768px) {
        .stats-strip { flex-direction: column; }
        .stat-block { border-right: none; }
        .quick-actions { grid-template-columns: 1fr; }
        .stat-number { font-size: 22px; }

        .pending-item { flex-direction: column; align-items: flex-start; }
        .pending-actions { width: 100%; justify-content: flex-start; }
        .recent-item { flex-direction: column; align-items: flex-start; }
    }

    @media (max-width: 480px) {
        .stat-block { padding: 14px 16px; }
        .stat-number { font-size: 18px; }
        .stat-label { font-size: 11px; }
    }
</style>

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function() {
    var ctx = document.getElementById('monthlyChart').getContext('2d');

    var monthlyData = <?php echo json_encode($monthlyStats); ?>;
    var months      = monthlyData.map(function(item) { return item.month; });
    var internships = monthlyData.map(function(item) { return item.internships; });
    var students    = monthlyData.map(function(item) { return item.students; });

    new Chart(ctx, {
        type: 'bar',
        data: {
            labels: months,
            datasets: [
                {
                    label: 'Internships',
                    data: internships,
                    backgroundColor: 'rgba(62, 98, 145, 0.7)',
                    borderColor: '#3E6291',
                    borderWidth: 2,
                    borderRadius: 4
                },
                {
                    label: 'Students',
                    data: students,
                    backgroundColor: 'rgba(127, 182, 158, 0.7)',
                    borderColor: '#7FB69E',
                    borderWidth: 2,
                    borderRadius: 4
                }
            ]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: { display: true, position: 'top', labels: { usePointStyle: true, padding: 20 } }
            },
            scales: { y: { beginAtZero: true, ticks: { stepSize: 1 } } }
        }
    });
});
</script>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>