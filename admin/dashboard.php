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
require_once dirname(__DIR__) . '/includes/attendance_reporting.php';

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

// Build academic-year options only from records visible to this administrator.
$yearInternshipScope = $facultyId !== null ? ' AND s.faculty_id = ?' : '';
$yearPlacementScope = $facultyId !== null ? ' AND p.faculty_id = ?' : '';
$yearApplicationScope = $facultyId !== null ? ' AND s.faculty_id = ?' : '';
$academicYearRows = dbFetchAll(
    "SELECT academic_year
     FROM (
         SELECT i.academic_year
         FROM internships i
         JOIN students s ON s.student_id = i.student_id
         WHERE i.is_deleted = 0" . $yearInternshipScope . "
         UNION
         SELECT p.academic_year
         FROM internship_placements p
         WHERE p.academic_year IS NOT NULL" . $yearPlacementScope . "
         UNION
         SELECT o.academic_year
         FROM applications a
         JOIN internship_opportunities o ON o.opportunity_id = a.opportunity_id
         JOIN students s ON s.student_id = a.student_id
         WHERE 1 = 1" . $yearApplicationScope . "
     ) dashboard_years
     WHERE academic_year IS NOT NULL AND academic_year <> ''
     ORDER BY academic_year DESC",
    array_merge(
        $facultyId !== null ? [$facultyId] : [],
        $facultyId !== null ? [$facultyId] : [],
        $facultyId !== null ? [$facultyId] : []
    )
);
$academicYearOptions = array_values(array_filter(
    array_column($academicYearRows, 'academic_year'),
    static function ($academicYear) {
        return is_string($academicYear) && preg_match('/^\d{4}\/\d{4}$/D', $academicYear) === 1;
    }
));
$requestedAcademicYear = isset($_GET['academic_year']) && is_string($_GET['academic_year'])
    ? trim($_GET['academic_year'])
    : '';
$academicYearFilter = preg_match('/^\d{4}\/\d{4}$/D', $requestedAcademicYear)
    && in_array($requestedAcademicYear, $academicYearOptions, true)
    ? $requestedAcademicYear
    : '';
$dashboardAcademicYearQuery = $academicYearFilter !== ''
    ? '&academic_year=' . rawurlencode($academicYearFilter)
    : '';

// ------------------------------------------------------
// Statistics — already faculty-aware via getAdminStats()
// ------------------------------------------------------
$stats = getAdminStats($facultyId);
$attendanceSummary = getAttendanceDashboardSummary($facultyId);
$dashboardActiveInternshipCount = (int)$stats['active_internships'];
if ($academicYearFilter !== '') {
    $dashboardActiveInternshipCount = (int)(dbFetchValue(
        "SELECT COUNT(*)
         FROM internships i
         JOIN students s ON s.student_id = i.student_id
         WHERE i.status = 'in_progress' AND i.is_deleted = 0
           AND i.academic_year = ?" . $scopeS,
        array_merge([$academicYearFilter], $scopeParams)
    ) ?: 0);
}
$dashboardAverageScore = (float)$stats['avg_score'];
if ($academicYearFilter !== '') {
    $dashboardAverageScore = (float)(dbFetchValue(
        "SELECT AVG(e.overall_score)
         FROM evaluations e
         JOIN internships i ON i.internship_id = e.internship_id
         JOIN students s ON s.student_id = e.student_id
         WHERE e.status = 'approved' AND i.academic_year = ?" . $scopeS,
        array_merge([$academicYearFilter], $scopeParams)
    ) ?: 0);
}
$lecturerCount = $isMainAdmin
    ? (int)(dbFetchValue(
        "SELECT COUNT(*)
         FROM university_supervisors us
         JOIN users u ON u.user_id = us.user_id
         WHERE u.is_deleted = 0"
    ) ?: 0)
    : 0;

$mySupervisorProfile = null;
$mySupervisionSummary = ['assigned_students' => 0, 'pending_periods' => 0, 'overdue_periods' => 0];
if (isFacultyAdmin()) {
    $mySupervisorProfile = dbFetchOne(
        "SELECT us.supervisor_id, us.full_name, us.title
         FROM university_supervisors us
         JOIN users u ON u.user_id = us.user_id
         WHERE us.user_id = ? AND us.faculty_id = ?
           AND us.status = 'active' AND u.status = 'active' AND u.is_deleted = 0",
        [(int)$_SESSION['user_id'], (int)$facultyId]
    );
    if ($mySupervisorProfile) {
        $mySupervisionSummary = dbFetchOne(
            "SELECT COUNT(DISTINCT i.student_id) AS assigned_students,
                    COUNT(DISTINCT CASE
                        WHEN sp.status = 'pending' AND sp.expected_end_date >= CURDATE()
                        THEN sp.period_id END) AS pending_periods,
                    COUNT(DISTINCT CASE
                        WHEN sp.status = 'inactive'
                          OR (sp.status = 'pending' AND sp.expected_end_date < CURDATE())
                        THEN sp.period_id END) AS overdue_periods
             FROM supervisor_assignments sa
             JOIN internships i ON i.internship_id = sa.internship_id
             JOIN students s ON s.student_id = i.student_id
             LEFT JOIN supervision_periods sp ON sp.assignment_id = sa.assignment_id
             WHERE sa.supervisor_id = ? AND sa.status = 'active'
               AND s.faculty_id = ?",
            [(int)$mySupervisorProfile['supervisor_id'], (int)$facultyId]
        ) ?: $mySupervisionSummary;
    }
}

$supervisorWorkloadSql = "SELECT us.supervisor_id, us.full_name, us.title,
        f.faculty_name,
        COUNT(DISTINCT CASE WHEN sa.status = 'active' THEN s.student_id END) AS assigned_students,
        COUNT(DISTINCT CASE
            WHEN s.student_id IS NOT NULL AND sa.status = 'active' AND sp.status = 'pending'
              AND sp.expected_end_date >= CURDATE()
            THEN sp.period_id END) AS pending_periods,
        COUNT(DISTINCT CASE
            WHEN s.student_id IS NOT NULL AND sa.status = 'active'
              AND (sp.status = 'inactive'
                OR (sp.status = 'pending' AND sp.expected_end_date < CURDATE()))
            THEN sp.period_id END) AS overdue_periods
    FROM university_supervisors us
    JOIN users u ON u.user_id = us.user_id
    JOIN faculties f ON f.faculty_id = us.faculty_id
    LEFT JOIN supervisor_assignments sa ON sa.supervisor_id = us.supervisor_id
    LEFT JOIN internships i ON i.internship_id = sa.internship_id
    LEFT JOIN students s ON s.student_id = i.student_id AND s.faculty_id = us.faculty_id
    LEFT JOIN supervision_periods sp ON sp.assignment_id = sa.assignment_id
    WHERE us.status = 'active' AND u.status = 'active' AND u.is_deleted = 0";
$supervisorWorkloadParams = [];
if ($facultyId !== null) {
    $supervisorWorkloadSql .= ' AND us.faculty_id = ?';
    $supervisorWorkloadParams[] = $facultyId;
}
$supervisorWorkload = dbFetchAll(
    $supervisorWorkloadSql . "
     GROUP BY us.supervisor_id, us.full_name, us.title, f.faculty_name
     ORDER BY overdue_periods DESC, pending_periods DESC, assigned_students DESC, us.full_name ASC
     LIMIT 10",
    $supervisorWorkloadParams
);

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
     WHERE p.status = 'pending'"
        . ($academicYearFilter !== '' ? ' AND p.academic_year = ?' : '')
        . $scopeP,
    array_merge($academicYearFilter !== '' ? [$academicYearFilter] : [], $scopeParamsP)
) ?: 0;
$approvedPlacementCount = dbFetchValue(
    "SELECT COUNT(*) FROM internship_placements p
     WHERE p.status = 'approved'"
        . ($academicYearFilter !== '' ? ' AND p.academic_year = ?' : '')
        . $scopeP,
    array_merge($academicYearFilter !== '' ? [$academicYearFilter] : [], $scopeParamsP)
) ?: 0;

$pendingPlacements = dbFetchAll(
    "SELECT p.*,
            s.full_name as student_name,
            s.student_number,
            f.faculty_name
     FROM internship_placements p
     JOIN students s ON p.student_id = s.student_id
     JOIN faculties f ON p.faculty_id = f.faculty_id
     WHERE p.status = 'pending'"
        . ($academicYearFilter !== '' ? ' AND p.academic_year = ?' : '')
        . $scopeP . "
     ORDER BY p.submitted_at DESC
     LIMIT 5",
    array_merge($academicYearFilter !== '' ? [$academicYearFilter] : [], $scopeParamsP)
);

// ------------------------------------------------------
// PENDING APPLICATIONS
// ------------------------------------------------------
$pendingApplicationsCount = dbFetchValue(
    "SELECT COUNT(*) FROM applications a
     JOIN internship_opportunities o ON o.opportunity_id = a.opportunity_id
     JOIN students s ON a.student_id = s.student_id
     WHERE a.status = 'submitted'"
        . ($academicYearFilter !== '' ? ' AND o.academic_year = ?' : '')
        . $scopeS,
    array_merge($academicYearFilter !== '' ? [$academicYearFilter] : [], $scopeParams)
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
       AND sp.completed_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)"
        . ($academicYearFilter !== '' ? ' AND i.academic_year = ?' : '')
        . $scopeS,
    array_merge($academicYearFilter !== '' ? [$academicYearFilter] : [], $scopeParams)
) ?: 0;

// ------------------------------------------------------
// Faculty administrators review pending evaluations; main administrators
// only see results that have already been approved by a faculty administrator.
// ------------------------------------------------------
$dashboardEvaluationStatus = $isMainAdmin ? 'approved' : 'pending';
$dashboardEvaluationCount = (int)(dbFetchValue(
    "SELECT COUNT(*)
     FROM evaluations e
     JOIN internships i ON i.internship_id = e.internship_id
     JOIN students s ON s.student_id = e.student_id
     WHERE e.status = ?"
        . ($academicYearFilter !== '' ? ' AND i.academic_year = ?' : '')
        . $scopeS,
    array_merge(
        [$dashboardEvaluationStatus],
        $academicYearFilter !== '' ? [$academicYearFilter] : [],
        $scopeParams
    )
) ?: 0);
$dashboardEvaluations = dbFetchAll(
    "SELECT e.*, s.full_name as student_name, s.student_number,
            emp.company_name, emp.employer_id
     FROM evaluations e
     JOIN internships i ON i.internship_id = e.internship_id
     JOIN students s ON e.student_id = s.student_id
     JOIN employers emp ON e.employer_id = emp.employer_id
     WHERE e.status = ?"
        . ($academicYearFilter !== '' ? ' AND i.academic_year = ?' : '')
        . $scopeS . "
     ORDER BY e.submitted_at DESC
     LIMIT 5",
    array_merge(
        [$dashboardEvaluationStatus],
        $academicYearFilter !== '' ? [$academicYearFilter] : [],
        $scopeParams
    )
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
        JOIN internships i ON i.internship_id = ue.internship_id
        WHERE ue.status = ?"
        . ($academicYearFilter !== '' ? ' AND i.academic_year = ?' : '')
        . ($facultyId !== null ? ' AND ue.faculty_id = ?' : '');
    $universityEvaluationCountParams = [$universityEvaluationStatus];
    if ($academicYearFilter !== '') {
        $universityEvaluationCountParams[] = $academicYearFilter;
    }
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
    WHERE ue.status = ?"
        . ($academicYearFilter !== '' ? ' AND i.academic_year = ?' : '')
        . ($facultyId !== null ? ' AND ue.faculty_id = ?' : '') . "
    ORDER BY " . ($isMainAdmin ? 'ue.reviewed_at' : 'ue.submitted_at') . " DESC
    LIMIT 5";
    $universityEvaluationsParams = [$universityEvaluationStatus];
    if ($academicYearFilter !== '') {
        $universityEvaluationsParams[] = $academicYearFilter;
    }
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

$courseworkMarksAvailable = (int)dbFetchValue(
    'SELECT COUNT(*) FROM information_schema.tables
     WHERE table_schema = DATABASE() AND table_name = ?',
    ['internship_mark_evaluations']
) === 1;
$courseworkMarkSubmissions = [];
if ($courseworkMarksAvailable) {
    $courseworkFacultyFilter = $facultyId === null ? '' : ' AND s.faculty_id = ?';
    $courseworkMarkParams = $facultyId === null ? [] : [(int)$facultyId];
    $courseworkMarkSubmissions = dbFetchAll(
        "SELECT ev.student_id, ev.score, ev.max_score, ev.submitted_at,
                s.full_name AS student_name,
                COALESCE(NULLIF(s.registration_number, ''), s.student_number) AS student_identifier,
                COALESCE(NULLIF(us.full_name, ''), u.email, CONCAT('User #', ev.evaluator_id)) AS lecturer_name
         FROM internship_mark_evaluations ev
         JOIN students s ON s.student_id = ev.student_id
         LEFT JOIN university_supervisors us ON us.user_id = ev.evaluator_id
         LEFT JOIN users u ON u.user_id = ev.evaluator_id
         WHERE ev.stage = 'coursework' AND ev.locked = 1{$courseworkFacultyFilter}
         ORDER BY ev.submitted_at DESC, ev.id DESC
         LIMIT 10",
        $courseworkMarkParams
    );
}

// ------------------------------------------------------
// PENDING REPORTS
// ------------------------------------------------------
$dashboardPendingReportCount = (int)(dbFetchValue(
    "SELECT COUNT(*)
     FROM internship_reports r
     JOIN internships i ON i.internship_id = r.internship_id
     JOIN students s ON s.student_id = r.student_id
     WHERE r.status = 'submitted'"
        . ($academicYearFilter !== '' ? ' AND i.academic_year = ?' : '')
        . $scopeS,
    array_merge($academicYearFilter !== '' ? [$academicYearFilter] : [], $scopeParams)
) ?: 0);
$pendingReports = dbFetchAll(
    "SELECT r.*, s.full_name as student_name, s.student_number,
            i.title as internship_title
     FROM internship_reports r
     JOIN students s ON r.student_id = s.student_id
     JOIN internships i ON r.internship_id = i.internship_id
     WHERE r.status = 'submitted'"
        . ($academicYearFilter !== '' ? ' AND i.academic_year = ?' : '')
        . $scopeS . "
     ORDER BY r.submission_date DESC
     LIMIT 5",
    array_merge($academicYearFilter !== '' ? [$academicYearFilter] : [], $scopeParams)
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
     WHERE i.is_deleted = 0"
        . ($academicYearFilter !== '' ? ' AND i.academic_year = ?' : '')
        . $scopeI . "
     ORDER BY i.created_at DESC
     LIMIT 5",
    array_merge($academicYearFilter !== '' ? [$academicYearFilter] : [], $scopeParamsI)
);

// ------------------------------------------------------
// Monthly activity — last 6 months, or the selected academic year
// ------------------------------------------------------
$monthlyStats = [];
if ($academicYearFilter !== '') {
    $startAcademicYear = (int)substr($academicYearFilter, 0, 4);
    for ($i = 0; $i < 12; $i++) {
        $monthDate = strtotime('+' . $i . ' months', strtotime($startAcademicYear . '-07-01'));
        $monthlyStats[] = [
            'month' => date('M y', $monthDate),
            'internships' => null,
            'students' => null,
            '_month' => date('Y-m', $monthDate)
        ];
    }
} else {
    for ($i = 5; $i >= 0; $i--) {
        $monthDate = strtotime('-' . $i . ' months');
        $monthlyStats[] = [
            'month' => date('M', $monthDate),
            'internships' => null,
            'students' => null,
            '_month' => date('Y-m', $monthDate)
        ];
    }
}

foreach ($monthlyStats as &$monthlyStat) {
    $month = $monthlyStat['_month'];
    $internshipSql = "SELECT COUNT(*) FROM internships i
        JOIN students s ON s.student_id = i.student_id
        WHERE DATE_FORMAT(i.created_at, '%Y-%m') = ? AND i.is_deleted = 0";
    $internshipParams = [$month];
    if ($academicYearFilter !== '') {
        $internshipSql .= ' AND i.academic_year = ?';
        $internshipParams[] = $academicYearFilter;
    }
    if ($facultyId !== null) {
        $internshipSql .= ' AND s.faculty_id = ?';
        $internshipParams[] = $facultyId;
    }
    $monthlyStat['internships'] = (int)(dbFetchValue($internshipSql, $internshipParams) ?: 0);

    $studentSql = "SELECT COUNT(*) FROM students
        WHERE DATE_FORMAT(created_at, '%Y-%m') = ?";
    $studentParams = [$month];
    if ($facultyId !== null) {
        $studentSql .= ' AND faculty_id = ?';
        $studentParams[] = $facultyId;
    }
    $monthlyStat['students'] = (int)(dbFetchValue($studentSql, $studentParams) ?: 0);
    unset($monthlyStat['_month']);
}
unset($monthlyStat);

$overdueSupervisionCount = (int)(dbFetchValue(
    "SELECT COUNT(DISTINCT sp.period_id)
     FROM supervision_periods sp
     JOIN supervisor_assignments sa ON sa.assignment_id = sp.assignment_id
     JOIN internships i ON i.internship_id = sa.internship_id
     JOIN students s ON s.student_id = i.student_id
     WHERE sa.status = 'active'
       AND (sp.status = 'inactive'
         OR (sp.status = 'pending' AND sp.expected_end_date < CURDATE()))"
        . ($academicYearFilter !== '' ? ' AND i.academic_year = ?' : '')
        . ($facultyId !== null ? ' AND s.faculty_id = ?' : ''),
    array_merge(
        $academicYearFilter !== '' ? [$academicYearFilter] : [],
        $facultyId !== null ? [$facultyId] : []
    )
) ?: 0);
$priorityItems = [];
if ((int)$pendingPlacementCount > 0) {
    $priorityItems[] = [
        'label' => 'Placement submissions',
        'count' => (int)$pendingPlacementCount,
        'url' => BASE_URL . '/admin/placements/list_placements.php?status=pending' . $dashboardAcademicYearQuery
    ];
}
if ((int)$pendingApplicationsCount > 0) {
    $priorityItems[] = [
        'label' => 'Submitted applications',
        'count' => (int)$pendingApplicationsCount,
        'url' => BASE_URL . '/admin/applications/list_applications.php?status=submitted' . $dashboardAcademicYearQuery
    ];
}
if (isFacultyAdmin() && $dashboardEvaluationCount > 0) {
    $priorityItems[] = [
        'label' => 'Employer evaluations to review',
        'count' => $dashboardEvaluationCount,
        'url' => BASE_URL . '/admin/evaluations/list_evaluations.php?status=pending' . $dashboardAcademicYearQuery
    ];
}
if (isFacultyAdmin() && $universityEvaluationCount > 0) {
    $priorityItems[] = [
        'label' => 'Supervisor evaluations to review',
        'count' => $universityEvaluationCount,
        'url' => BASE_URL . '/admin/evaluations/university_supervisor_evaluations.php?status=pending' . $dashboardAcademicYearQuery
    ];
}
if ($dashboardPendingReportCount > 0) {
    $priorityItems[] = [
        'label' => 'Reports to review',
        'count' => $dashboardPendingReportCount,
        'url' => BASE_URL . '/admin/reports/list_reports.php?status=submitted' . $dashboardAcademicYearQuery
    ];
}
if ($overdueSupervisionCount > 0) {
    $priorityItems[] = [
        'label' => 'Inactive or overdue supervision periods',
        'count' => $overdueSupervisionCount,
        'url' => BASE_URL . '/admin/supervisors/list_assignments.php?progress=pending' . $dashboardAcademicYearQuery
    ];
}
if (!empty($attendanceSummary['available']) && (int)$attendanceSummary['needs_review'] > 0) {
    $priorityItems[] = [
        'label' => 'Attendance items needing review',
        'count' => (int)$attendanceSummary['needs_review'],
        'url' => BASE_URL . '/admin/attendance.php'
    ];
}

require_once dirname(__DIR__) . '/includes/header.php';
?>

<!-- ============================================ -->
<!-- ADMIN DASHBOARD CONTENT -->
<!-- ============================================ -->

<form method="get" class="dashboard-cycle-filter" aria-label="Dashboard academic-year filter">
    <label for="dashboardAcademicYear">Academic year</label>
    <select id="dashboardAcademicYear" name="academic_year" class="form-control">
        <option value="">All cycles</option>
        <?php foreach ($academicYearOptions as $academicYearOption): ?>
            <option value="<?php echo htmlspecialchars($academicYearOption, ENT_QUOTES, 'UTF-8'); ?>"
                <?php echo $academicYearFilter === $academicYearOption ? 'selected' : ''; ?>>
                <?php echo htmlspecialchars($academicYearOption, ENT_QUOTES, 'UTF-8'); ?>
            </option>
        <?php endforeach; ?>
    </select>
    <button class="btn btn-primary" type="submit">Apply</button>
    <?php if ($academicYearFilter !== ''): ?>
        <a class="btn btn-secondary" href="<?php echo BASE_URL; ?>/admin/dashboard.php">Clear</a>
    <?php endif; ?>
    <span class="dashboard-filter-note">
        <?php echo $academicYearFilter !== ''
            ? 'Cycle-specific queues and the activity chart are filtered; population totals remain all-time.'
            : 'Population totals are all-time. Select a cycle to filter internship activity and review queues.'; ?>
    </span>
</form>

<!-- Stats Cards -->
<div class="stats-strip">
    <div class="stat-block">
        <a class="stat-block-link" href="<?php echo BASE_URL; ?>/admin/students/list_students.php">
            <div class="stat-number"><?php echo number_format($stats['total_students']); ?></div>
            <div class="stat-label"><?php echo $isMainAdmin ? 'Total students' : 'Students in your faculty'; ?></div>
        </a>
    </div>

    <div class="stat-block">
        <a class="stat-block-link" href="<?php echo BASE_URL; ?>/admin/employers/list_employers.php">
            <div class="stat-number"><?php echo number_format($stats['total_employers']); ?></div>
            <div class="stat-label">Total employers</div>
        </a>
    </div>

    <?php if ($isMainAdmin): ?>
        <div class="stat-block">
            <a class="stat-block-link" href="<?php echo BASE_URL; ?>/admin/supervisors/list_supervisors.php">
                <div class="stat-number"><?php echo number_format($lecturerCount); ?></div>
                <div class="stat-label">Total lecturers</div>
            </a>
        </div>
    <?php endif; ?>

    <div class="stat-block">
        <a class="stat-block-link" href="<?php echo BASE_URL; ?>/admin/internships/list_internships.php?status=in_progress<?php echo $dashboardAcademicYearQuery; ?>">
            <div class="stat-number"><?php echo number_format($dashboardActiveInternshipCount); ?></div>
            <div class="stat-label">Active internships</div>
        </a>
    </div>

    <div class="stat-block<?php echo $pendingPlacementCount > 0 ? ' stat-block-attention' : ''; ?>">
        <a class="stat-block-link" href="<?php echo BASE_URL; ?>/admin/placements/list_placements.php?status=pending<?php echo $dashboardAcademicYearQuery; ?>">
            <div class="stat-number"><?php echo number_format($pendingPlacementCount); ?></div>
            <div class="stat-label">Pending placements</div>
        </a>
    </div>

    <div class="stat-block<?php echo $pendingApplicationsCount > 0 ? ' stat-block-attention' : ''; ?>">
        <a class="stat-block-link" href="<?php echo BASE_URL; ?>/admin/applications/list_applications.php?status=submitted<?php echo $dashboardAcademicYearQuery; ?>">
            <div class="stat-number"><?php echo number_format($pendingApplicationsCount); ?></div>
            <div class="stat-label">Pending applications</div>
        </a>
    </div>

    <div class="stat-block<?php echo (!$isMainAdmin && $dashboardEvaluationCount > 0) ? ' stat-block-attention' : ''; ?>">
        <a class="stat-block-link" href="<?php echo BASE_URL; ?>/admin/evaluations/list_evaluations.php?status=<?php echo $isMainAdmin ? 'approved' : 'pending'; ?><?php echo $dashboardAcademicYearQuery; ?>">
            <div class="stat-number"><?php echo number_format($dashboardEvaluationCount); ?></div>
            <div class="stat-label"><?php echo $isMainAdmin ? 'Faculty-approved employer evaluations' : 'Evaluations awaiting review'; ?></div>
        </a>
    </div>

    <div class="stat-block<?php echo (!$isMainAdmin && $universityEvaluationCount > 0) ? ' stat-block-attention' : ''; ?>">
        <a class="stat-block-link" href="<?php echo BASE_URL; ?>/admin/evaluations/university_supervisor_evaluations.php?status=<?php echo $isMainAdmin ? 'approved' : 'pending'; ?><?php echo $dashboardAcademicYearQuery; ?>">
            <div class="stat-number"><?php echo number_format($universityEvaluationCount); ?></div>
            <div class="stat-label"><?php echo $isMainAdmin ? 'Faculty-approved supervisor scores' : 'Supervisor scores awaiting review'; ?></div>
        </a>
    </div>

    <div class="stat-block<?php echo $dashboardPendingReportCount > 0 ? ' stat-block-attention' : ''; ?>">
        <a class="stat-block-link" href="<?php echo BASE_URL; ?>/admin/reports/list_reports.php?status=submitted<?php echo $dashboardAcademicYearQuery; ?>">
            <div class="stat-number"><?php echo number_format($dashboardPendingReportCount); ?></div>
            <div class="stat-label">Pending reports</div>
        </a>
    </div>

    <div class="stat-block<?php echo $recentSupervisionsCount > 0 ? ' stat-block-attention' : ''; ?>">
        <a class="stat-block-link" href="<?php echo BASE_URL; ?>/admin/supervisors/list_assignments.php?progress=done<?php echo $dashboardAcademicYearQuery; ?>">
            <div class="stat-number"><?php echo number_format($recentSupervisionsCount); ?></div>
            <div class="stat-label">Supervision confirmations (7d)</div>
        </a>
    </div>

    <div class="stat-block">
        <a class="stat-block-link" href="<?php echo BASE_URL; ?>/admin/evaluations/list_evaluations.php?status=approved<?php echo $dashboardAcademicYearQuery; ?>">
            <div class="stat-number"><?php echo number_format($dashboardAverageScore, 1); ?></div>
            <div class="stat-label">Average score</div>
        </a>
    </div>
</div>

<section class="dashboard-attention-card">
    <div class="admin-attendance-heading">
        <div>
            <h2>Needs attention</h2>
            <p>Review queues for <?php echo $academicYearFilter !== '' ? htmlspecialchars($academicYearFilter, ENT_QUOTES, 'UTF-8') : 'all academic years'; ?>.</p>
        </div>
    </div>
    <?php if ($priorityItems): ?>
        <div class="dashboard-priority-list">
            <?php foreach ($priorityItems as $priorityItem): ?>
                <a class="dashboard-priority-item" href="<?php echo htmlspecialchars($priorityItem['url'], ENT_QUOTES, 'UTF-8'); ?>">
                    <span><?php echo htmlspecialchars($priorityItem['label'], ENT_QUOTES, 'UTF-8'); ?></span>
                    <strong><?php echo number_format((int)$priorityItem['count']); ?></strong>
                </a>
            <?php endforeach; ?>
        </div>
    <?php else: ?>
        <p class="empty-message">No items currently need review.</p>
    <?php endif; ?>
</section>

<?php if ($mySupervisorProfile): ?>
    <div class="dashboard-row">
        <div class="dashboard-col full-width">
            <section class="dashboard-supervisor-card">
                <div>
                    <h2>My supervised students</h2>
                    <p><?php echo htmlspecialchars(trim(($mySupervisorProfile['title'] ?? '') . ' ' . $mySupervisorProfile['full_name']), ENT_QUOTES, 'UTF-8'); ?></p>
                </div>
                <div class="dashboard-supervisor-metrics">
                    <a href="<?php echo BASE_URL; ?>/supervisor/my_students.php?filter=all">
                        <strong><?php echo number_format((int)$mySupervisionSummary['assigned_students']); ?></strong> active students
                    </a>
                    <a href="<?php echo BASE_URL; ?>/supervisor/my_students.php?filter=pending">
                        <strong><?php echo number_format((int)$mySupervisionSummary['pending_periods']); ?></strong> awaiting confirmation
                    </a>
                    <a href="<?php echo BASE_URL; ?>/supervisor/my_students.php?filter=overdue">
                        <strong><?php echo number_format((int)$mySupervisionSummary['overdue_periods']); ?></strong> overdue
                    </a>
                </div>
                <a class="btn btn-primary" href="<?php echo BASE_URL; ?>/supervisor/my_students.php">Open My Students</a>
            </section>
        </div>
    </div>
<?php endif; ?>

<div class="dashboard-row">
    <div class="dashboard-col full-width">
        <div class="card">
            <div class="card-header">
                <div>
                    <h3 class="card-title">Supervisor workload</h3>
                    <p class="card-subtitle"><?php echo $isMainAdmin ? 'Across all faculties; highest outstanding workload first.' : 'For supervisors in your faculty.'; ?></p>
                </div>
                <a href="<?php echo BASE_URL; ?>/admin/supervisors/list_assignments.php" class="btn btn-sm btn-secondary">Manage assignments</a>
            </div>
            <?php if ($supervisorWorkload): ?>
                <div class="faculty-table-wrap">
                    <table class="faculty-student-table">
                        <thead>
                            <tr>
                                <th scope="col">Supervisor</th>
                                <?php if ($isMainAdmin): ?><th scope="col">Faculty</th><?php endif; ?>
                                <th scope="col">Students</th>
                                <th scope="col">Awaiting confirmation</th>
                                <th scope="col">Inactive / overdue</th>
                                <th scope="col"><span class="sr-only">Actions</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($supervisorWorkload as $workload): ?>
                                <tr>
                                    <td><?php echo htmlspecialchars(trim(($workload['title'] ?? '') . ' ' . $workload['full_name']), ENT_QUOTES, 'UTF-8'); ?></td>
                                    <?php if ($isMainAdmin): ?><td><?php echo htmlspecialchars($workload['faculty_name'], ENT_QUOTES, 'UTF-8'); ?></td><?php endif; ?>
                                    <td><?php echo number_format((int)$workload['assigned_students']); ?></td>
                                    <td><?php echo number_format((int)$workload['pending_periods']); ?></td>
                                    <td><?php echo number_format((int)$workload['overdue_periods']); ?></td>
                                    <td class="faculty-row-action">
                                        <a href="<?php echo BASE_URL; ?>/admin/supervisors/list_assignments.php?supervisor_id=<?php echo (int)$workload['supervisor_id']; ?>">View assignments</a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <p class="empty-message">No active supervisors are configured for this view.</p>
            <?php endif; ?>
        </div>
    </div>
</div>

<div class="dashboard-row">
    <div class="dashboard-col full-width">
        <div class="card placement-highlight-card">
            <div class="card-header">
                <h3 class="card-title">Approved Placements</h3>
                <a href="<?php echo BASE_URL; ?>/admin/placements/list_placements.php?status=approved<?php echo $dashboardAcademicYearQuery; ?>"
                   class="btn btn-sm btn-primary">
                    Manage Resubmission Access (<?php echo number_format((int)$approvedPlacementCount); ?>)
                </a>
            </div>
            <p>Approved students cannot apply for another opportunity. Use the approved placements list to grant a one-time acceptance-letter resubmission when a placement change is authorized.</p>
        </div>
    </div>
</div>

<?php if ($attendanceSummary['available']): ?>
    <section class="admin-attendance-summary">
        <div class="admin-attendance-heading">
            <div>
                <h2>Attendance today</h2>
                <p><?php echo $isMainAdmin ? 'Across all faculties.' : 'For your faculty only.'; ?></p>
            </div>
            <a class="btn btn-sm btn-primary" href="<?php echo BASE_URL; ?>/admin/attendance.php">Open attendance reports</a>
        </div>
        <div class="admin-attendance-cards">
            <div class="admin-attendance-card"><strong><?php echo (int)$attendanceSummary['present_today']; ?></strong><span>Present today</span></div>
            <div class="admin-attendance-card"><strong><?php echo (int)$attendanceSummary['absent_today']; ?></strong><span>Absent today</span></div>
            <div class="admin-attendance-card admin-attendance-review"><strong><?php echo (int)$attendanceSummary['needs_review']; ?></strong><span>Needs review</span></div>
            <div class="admin-attendance-card"><strong><?php echo number_format((float)$attendanceSummary['average_attendance'], 1); ?>%</strong><span>Average attendance</span></div>
        </div>
        <?php if (isFacultyAdmin()): ?>
            <a class="admin-attendance-review-link" href="<?php echo BASE_URL; ?>/supervisor/attendance_review.php">Review flagged attendance and correction requests</a>
        <?php endif; ?>
    </section>
<?php else: ?>
    <div class="alert alert-warning">Attendance dashboard data is unavailable until the attendance workflow migrations are applied.</div>
<?php endif; ?>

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

    <?php if ($courseworkMarksAvailable): ?>
    <div class="dashboard-row">
        <div class="dashboard-col full-width">
            <div class="card">
                <div class="card-header">
                    <h3 class="card-title">Coursework Marks</h3>
                    <a href="<?php echo BASE_URL; ?>/admin/evaluations/marks.php"
                       class="btn btn-sm btn-primary">View all marks</a>
                </div>
                <p>Latest submitted lecturer scores. The coursework average is available after all three required scores are locked.</p>
                <div class="table-responsive">
                    <table class="table">
                        <thead>
                            <tr>
                                <th>Student</th>
                                <th>Lecturer</th>
                                <th>Score</th>
                                <th>Submitted</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($courseworkMarkSubmissions as $markSubmission): ?>
                                <tr>
                                    <td>
                                        <?php echo htmlspecialchars($markSubmission['student_name']); ?><br>
                                        <small><?php echo htmlspecialchars($markSubmission['student_identifier'] ?: ''); ?></small>
                                    </td>
                                    <td><?php echo htmlspecialchars($markSubmission['lecturer_name']); ?></td>
                                    <td><?php echo number_format((float)$markSubmission['score'], 2); ?>
                                        / <?php echo (int)$markSubmission['max_score']; ?></td>
                                    <td><?php echo htmlspecialchars(formatDate($markSubmission['submitted_at'], 'd M Y H:i')); ?></td>
                                </tr>
                            <?php endforeach; ?>
                            <?php if (!$courseworkMarkSubmissions): ?>
                                <tr><td colspan="4">No coursework marks have been submitted yet.</td></tr>
                            <?php endif; ?>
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
                    <?php echo $academicYearFilter !== ''
                        ? htmlspecialchars($academicYearFilter, ENT_QUOTES, 'UTF-8') . ' (July to June)'
                        : 'Last 6 months'; ?>
                    <?php echo $isMainAdmin ? '' : ' — your faculty only'; ?>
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
                <a href="<?php echo BASE_URL; ?>/admin/evaluations/university_supervisor_evaluations.php<?php echo $academicYearFilter !== '' ? '?academic_year=' . rawurlencode($academicYearFilter) : ''; ?>"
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
                <a href="<?php echo BASE_URL; ?>/admin/placements/list_placements.php?status=pending<?php echo $dashboardAcademicYearQuery; ?>"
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
                <?php if ($isMainAdmin): ?>
                    <a href="<?php echo BASE_URL; ?>/supervisor/presentation_marks.php"
                       class="btn btn-sm btn-primary">Score Presentation</a>
                <?php endif; ?>
                <a href="<?php echo BASE_URL; ?>/admin/evaluations/presentation_scoresheet.php"
                   class="btn btn-sm btn-secondary">Presentation Scoresheets</a>
                <?php if ($dashboardEvaluationCount > 0): ?>
                    <a href="<?php echo BASE_URL; ?>/admin/evaluations/list_evaluations.php?status=<?php echo $isMainAdmin ? 'approved' : 'pending'; ?><?php echo $dashboardAcademicYearQuery; ?>"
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
                <?php if ($dashboardPendingReportCount > 0): ?>
                    <a href="<?php echo BASE_URL; ?>/admin/reports/list_reports.php?status=submitted<?php echo $dashboardAcademicYearQuery; ?>"
                       class="btn btn-sm btn-primary">
                        View All (<?php echo $dashboardPendingReportCount; ?>)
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
                <a href="<?php echo BASE_URL; ?>/admin/internships/list_internships.php<?php echo $academicYearFilter !== '' ? '?academic_year=' . rawurlencode($academicYearFilter) : ''; ?>" class="btn btn-sm btn-secondary">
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
</div>
<?php endif; ?>

<!-- ============================================ -->
<!-- DASHBOARD STYLES -->
<!-- ============================================ -->
<style>
    .dashboard-cycle-filter {
        align-items: center;
        background: var(--card-bg);
        border: 1px solid var(--border);
        border-radius: 10px;
        display: flex;
        flex-wrap: wrap;
        gap: 10px;
        margin-bottom: 16px;
        padding: 12px 16px;
    }

    .dashboard-cycle-filter label { color: var(--text); font-size: 13px; font-weight: 600; }
    .dashboard-cycle-filter select { max-width: 220px; }
    .dashboard-filter-note { color: var(--sidebar-text); flex: 1 1 250px; font-size: 12px; }

    .stats-strip {
        display: flex;
        flex-wrap: wrap;
        background: var(--card-bg);
        border: 1px solid var(--border);
        border-radius: 10px;
        margin-bottom: 24px;
        overflow: hidden;
    }

    .stat-block {
        flex: 1 1 0;
        min-width: 140px;
        padding: 18px 20px;
        background: var(--card-bg);
        border-right: 1px solid var(--border);
        border-bottom: 1px solid var(--border);
    }

    .stat-block-link { color: inherit; display: block; height: 100%; text-decoration: none; }
    .stat-block-link:focus-visible { border-radius: 4px; outline: 2px solid var(--primary); outline-offset: 3px; }
    .stat-block-link:hover .stat-label { color: var(--primary); text-decoration: underline; }

    .stat-block:last-child { border-right: none; }

    .stat-number {
        font-size: 26px;
        font-weight: 700;
        color: var(--text);
        line-height: 1.2;
    }

    .stat-label {
        font-size: 12.5px;
        color: var(--sidebar-text);
        margin-top: 4px;
    }

    .stats-strip .stat-block:nth-of-type(1) { background: var(--tint-indigo); }
    .stats-strip .stat-block:nth-of-type(2) { background: var(--tint-blue); }
    .stats-strip .stat-block:nth-of-type(3) { background: var(--tint-purple); }
    .stat-block-attention { background: var(--card-bg); }
    .stat-block-attention .stat-number { color: var(--text); }
    .stats-strip .stat-block:nth-of-type(8).stat-block-attention { background: var(--tint-amber); }

    .admin-attendance-summary { background: var(--card-bg); border: 1px solid var(--border); border-radius: 10px; margin-bottom: 24px; padding: 18px; }
    .admin-attendance-heading { align-items: flex-start; display: flex; flex-wrap: wrap; gap: 12px; justify-content: space-between; margin-bottom: 14px; }
    .admin-attendance-heading h2 { color: var(--text); font-size: 18px; margin: 0 0 5px; }
    .admin-attendance-heading p { color: var(--sidebar-text); font-size: 13px; margin: 0; }
    .admin-attendance-cards { display: grid; gap: 10px; grid-template-columns: repeat(4, minmax(0, 1fr)); }
    .admin-attendance-card { background: var(--page-bg); border: 1px solid var(--border); border-radius: 8px; display: flex; flex-direction: column; gap: 4px; padding: 13px; }
    .admin-attendance-card strong { color: var(--primary); font-size: 22px; }
    .admin-attendance-card span { color: var(--sidebar-text); font-size: 12px; }
    .admin-attendance-review { background: var(--tint-amber); }
    .admin-attendance-review-link { color: var(--primary); display: inline-block; font-size: 13px; font-weight: 600; margin-top: 13px; }

    .dashboard-attention-card,
    .dashboard-supervisor-card {
        background: var(--card-bg);
        border: 1px solid var(--border);
        border-radius: 10px;
        margin-bottom: 20px;
        padding: 18px;
    }

    .dashboard-attention-card h2,
    .dashboard-supervisor-card h2 { color: var(--text); font-size: 18px; margin: 0 0 5px; }
    .dashboard-attention-card p,
    .dashboard-supervisor-card p { color: var(--sidebar-text); font-size: 13px; margin: 0; }
    .dashboard-priority-list { display: grid; gap: 10px; grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); }
    .dashboard-priority-item {
        align-items: center;
        background: var(--tint-amber);
        border: 1px solid var(--border);
        border-radius: 8px;
        color: var(--text);
        display: flex;
        font-size: 13px;
        font-weight: 600;
        gap: 10px;
        justify-content: space-between;
        padding: 12px;
        text-decoration: none;
    }
    .dashboard-priority-item:hover { border-color: var(--primary); color: var(--primary); }
    .dashboard-priority-item strong { font-size: 18px; }

    .dashboard-supervisor-card { align-items: center; display: flex; flex-wrap: wrap; gap: 16px; justify-content: space-between; }
    .dashboard-supervisor-metrics { display: flex; flex: 1 1 400px; flex-wrap: wrap; gap: 12px 20px; }
    .dashboard-supervisor-metrics a { color: var(--sidebar-text); font-size: 13px; text-decoration: none; }
    .dashboard-supervisor-metrics a:hover { color: var(--primary); text-decoration: underline; }
    .dashboard-supervisor-metrics strong { color: var(--primary); font-size: 18px; margin-right: 4px; }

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
    .faculty-student-table td { padding: 13px 18px; border-bottom: 1px solid var(--border); }
    .faculty-student-table th { color: var(--sidebar-text); background: var(--page-bg); font-size: 12px; font-weight: 600; letter-spacing: 0.04em; text-transform: uppercase; }
    .faculty-student-table tbody tr:last-child td { border-bottom: 0; }
    .faculty-student-table tbody tr:hover { background: var(--page-bg); }
    .faculty-row-number { width: 52px; color: var(--sidebar-text); font-size: 13px; }
    .faculty-name-link { color: var(--primary); font-weight: 600; text-decoration: none; }
    .faculty-name-link:hover { text-decoration: underline; text-underline-offset: 3px; }
    .faculty-student-count { color: var(--sidebar-text); white-space: nowrap; }
    .faculty-row-action { text-align: right; white-space: nowrap; }
    .faculty-row-action a { color: var(--primary); font-size: 13px; font-weight: 600; text-decoration: underline; text-underline-offset: 3px; }

    .sr-only { position: absolute; width: 1px; height: 1px; padding: 0; margin: -1px; overflow: hidden; clip: rect(0, 0, 0, 0); white-space: nowrap; border: 0; }

    .placement-highlight-card { border-left: 4px solid var(--primary); }
    .placement-highlight-card .card-title { color: var(--primary); }

    .placement-item {
        background: var(--tint-blue) !important;
        border: 1px solid var(--border);
    }
    .placement-item:hover { background: var(--tint-indigo) !important; }

    .pending-faculty {
        font-size: 12px;
        color: var(--primary);
        font-weight: 500;
        background: var(--tint-blue);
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
        background: var(--card-bg);
        border-radius: 8px;
        text-decoration: none;
        color: var(--primary);
        transition: all 0.3s ease;
        border: 1px solid transparent;
    }

    .quick-action:hover {
        background: var(--tint-indigo);
        border-color: var(--primary);
        transform: translateY(-2px);
        box-shadow: var(--shadow-md);
    }

    .action-title { font-size: 14px; font-weight: 600; color: var(--text); }
    .action-desc  { font-size: 12px; color: var(--sidebar-text); margin-top: 1px; }

    .pending-list { display: flex; flex-direction: column; gap: 8px; }

    .pending-item {
        display: flex;
        justify-content: space-between;
        align-items: center;
        padding: 10px 12px;
        background: var(--card-bg);
        border-radius: 8px;
        transition: all 0.2s ease;
        flex-wrap: wrap;
        gap: 8px;
    }

    .pending-item:hover { background: var(--tint-indigo); }

    .pending-info { display: flex; align-items: center; gap: 6px; flex-wrap: wrap; }
    .pending-name { font-weight: 600; color: var(--text); }
    .pending-detail { font-size: 13px; color: var(--sidebar-text); }
    .pending-actions { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; }
    .pending-time { font-size: 12px; color: var(--sidebar-text); }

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
    .recent-name { font-weight: 500; color: var(--text); }
    .recent-detail { font-size: 13px; color: var(--sidebar-text); }
    .recent-time { font-size: 12px; color: var(--sidebar-text); }

    .recent-badge {
        font-size: 11px;
        font-weight: 600;
        padding: 2px 10px;
        border-radius: 50px;
        text-transform: capitalize;
    }
    .recent-badge.pending     { background: var(--tint-amber); color: var(--text); }
    .recent-badge.in_progress { background: var(--tint-blue); color: var(--text); }
    .recent-badge.completed   { background: var(--tint-indigo); color: var(--text); }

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
    .activity-message { font-size: 14px; color: var(--text); word-break: break-word; }
    .activity-message strong { color: var(--primary); }
    .activity-detail { color: var(--sidebar-text); font-size: 13px; }
    .activity-time { font-size: 12px; color: var(--sidebar-text); display: block; margin-top: 2px; }

    .chart-container { padding: 8px 0; }
    .empty-message { padding: 20px; text-align: center; color: var(--sidebar-text); font-size: 14px; }

    @media (max-width: 1024px) {
        .dashboard-row { grid-template-columns: 1fr; }
        .quick-actions { grid-template-columns: 1fr 1fr; }
    }

    @media (max-width: 768px) {
        .stats-strip { flex-direction: column; }
        .stat-block { border-right: none; }
        .admin-attendance-cards { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        .dashboard-cycle-filter { align-items: stretch; flex-direction: column; }
        .dashboard-cycle-filter select { max-width: none; width: 100%; }
        .dashboard-supervisor-metrics { flex-basis: 100%; }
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
        .admin-attendance-summary { padding: 14px; }
        .admin-attendance-card { padding: 10px; }
        .admin-attendance-card strong { font-size: 19px; }
    }
</style>

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function() {
    var ctx = document.getElementById('monthlyChart').getContext('2d');
    var dashboardColors = getComputedStyle(document.body);
    var primaryColor = dashboardColors.getPropertyValue('--primary').trim();
    var secondaryColor = dashboardColors.getPropertyValue('--sidebar-text').trim();
    var textColor = dashboardColors.getPropertyValue('--text').trim();
    var borderColor = dashboardColors.getPropertyValue('--border').trim();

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
                    backgroundColor: primaryColor,
                    borderColor: primaryColor,
                    borderWidth: 2,
                    borderRadius: 4
                },
                {
                    label: 'Students',
                    data: students,
                    backgroundColor: secondaryColor,
                    borderColor: secondaryColor,
                    borderWidth: 2,
                    borderRadius: 4
                }
            ]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: { display: true, position: 'top', labels: { usePointStyle: true, padding: 20, color: textColor } }
            },
            scales: {
                x: { ticks: { color: textColor }, grid: { color: borderColor } },
                y: { beginAtZero: true, ticks: { stepSize: 1, color: textColor }, grid: { color: borderColor } }
            }
        }
    });
});
</script>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>