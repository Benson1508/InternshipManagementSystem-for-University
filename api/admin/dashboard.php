<?php
require_once dirname(__DIR__) . '/bootstrap.php';
require_once dirname(__DIR__) . '/middleware/verify_token.php';
require_once dirname(__DIR__, 2) . '/includes/audit_log.php';
require_once dirname(__DIR__, 2) . '/includes/university_evaluations.php';
require_once dirname(__DIR__, 2) . '/includes/attendance_reporting.php';

$token = requireApiUser();
if (empty($token['is_admin'])) {
    apiJson(['success' => false, 'message' => 'Administrator access required.'], 403);
}

$facultyId = ($token['admin_scope'] ?? null) === 'faculty'
    ? (int)($token['faculty_id'] ?? 0)
    : null;
$isMainAdmin = $facultyId === null;
$attendanceSummary = getAttendanceDashboardSummary($facultyId);
$scopeSql = $facultyId === null ? '' : ' AND s.faculty_id = ?';
$scopeParams = $facultyId === null ? [] : [$facultyId];
$scopePlacementSql = $facultyId === null ? '' : ' AND p.faculty_id = ?';
$scopeInternshipSql = $facultyId === null ? '' : ' AND s.faculty_id = ?';

$admin = dbFetchOne(
    'SELECT email, full_name, profile_photo, admin_scope, faculty_id FROM users WHERE user_id = ? AND is_deleted = 0',
    [(int)$token['sub']]
);
$stats = getAdminStats($facultyId);

$pendingPlacements = dbFetchAll(
    "SELECT p.placement_id, p.status, p.submitted_at, p.company_name,
            s.full_name AS student_name, s.student_number, f.faculty_name
     FROM internship_placements p
     JOIN students s ON p.student_id = s.student_id
     JOIN faculties f ON p.faculty_id = f.faculty_id
     WHERE p.status = 'pending'" . $scopePlacementSql . "
     ORDER BY p.submitted_at DESC
     LIMIT 5",
    $facultyId === null ? [] : [$facultyId]
);
$pendingPlacementCount = (int)(dbFetchValue(
    "SELECT COUNT(*) FROM internship_placements p
     WHERE p.status = 'pending'" . $scopePlacementSql,
    $facultyId === null ? [] : [$facultyId]
) ?: 0);
$pendingApplicationsCount = (int)(dbFetchValue(
    "SELECT COUNT(*) FROM applications a
     JOIN students s ON a.student_id = s.student_id
     WHERE a.status = 'submitted'" . $scopeSql,
    $scopeParams
) ?: 0);
$evaluationStatus = $isMainAdmin ? 'approved' : 'pending';
$dashboardEvaluations = dbFetchAll(
    "SELECT e.evaluation_id, e.status, e.submitted_at, e.overall_score,
            s.full_name AS student_name, s.student_number, emp.company_name,
            i.title AS internship_title
     FROM evaluations e
     JOIN students s ON e.student_id = s.student_id
     JOIN employers emp ON e.employer_id = emp.employer_id
     JOIN internships i ON e.internship_id = i.internship_id
     WHERE e.status = ?" . $scopeSql . "
     ORDER BY e.submitted_at DESC
     LIMIT 5",
    array_merge([$evaluationStatus], $scopeParams)
);
$dashboardEvaluationCount = (int)(dbFetchValue(
    "SELECT COUNT(*)
     FROM evaluations e
     JOIN students s ON e.student_id = s.student_id
     WHERE e.status = ?" . $scopeSql,
    array_merge([$evaluationStatus], $scopeParams)
) ?: 0);
$pendingReports = dbFetchAll(
    "SELECT r.report_id, r.title, r.status, r.submission_date,
            s.full_name AS student_name, s.student_number, i.title AS internship_title
     FROM internship_reports r
     JOIN students s ON r.student_id = s.student_id
     JOIN internships i ON r.internship_id = i.internship_id
     WHERE r.status = 'submitted'" . $scopeSql . "
     ORDER BY r.submission_date DESC
     LIMIT 5",
    $scopeParams
);
$recentStudents = dbFetchAll(
    "SELECT s.student_id, s.full_name, s.student_number, s.course, f.faculty_name,
            u.status AS user_status
     FROM students s
     JOIN faculties f ON s.faculty_id = f.faculty_id
     JOIN users u ON s.user_id = u.user_id
     WHERE 1 = 1" . $scopeSql . "
     ORDER BY s.created_at DESC
     LIMIT 5",
    $scopeParams
);

$universityEvaluationTableReady = universityEvaluationTableExists();
$universityEvaluationStatus = $isMainAdmin ? 'approved' : 'pending';
$universityEvaluationCount = 0;
$universityEvaluations = [];
if ($universityEvaluationTableReady) {
    $universityEvaluationScopeSql = $facultyId === null ? '' : ' AND ue.faculty_id = ?';
    $universityEvaluationParams = [$universityEvaluationStatus];
    if ($facultyId !== null) {
        $universityEvaluationParams[] = $facultyId;
    }
    $universityEvaluationCount = (int)(dbFetchValue(
        "SELECT COUNT(*) FROM university_supervisor_evaluations ue
         WHERE ue.status = ?" . $universityEvaluationScopeSql,
        $universityEvaluationParams
    ) ?: 0);
    $universityEvaluations = dbFetchAll(
        "SELECT ue.evaluation_id, ue.status, ue.submitted_at,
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
         WHERE ue.status = ?" . $universityEvaluationScopeSql . "
         ORDER BY " . ($isMainAdmin ? 'ue.reviewed_at' : 'ue.submitted_at') . " DESC
         LIMIT 5",
        $universityEvaluationParams
    );
}

$unreadContactMessageCount = (int)(dbFetchValue(
    'SELECT COUNT(*) FROM contact_messages WHERE is_read = 0'
) ?: 0);
$recentContactMessages = dbFetchAll(
    "SELECT contact_message_id, sender_email, message, is_read, created_at
     FROM contact_messages
     ORDER BY created_at DESC
     LIMIT 3"
);
$recentInternships = dbFetchAll(
    "SELECT i.internship_id, i.status, s.full_name AS student_name, e.company_name
     FROM internships i
     JOIN students s ON i.student_id = s.student_id
     JOIN employers e ON i.employer_id = e.employer_id
     WHERE i.is_deleted = 0" . $scopeInternshipSql . "
     ORDER BY i.created_at DESC
     LIMIT 5",
    $scopeParams
);
$studentsByFaculty = dbFetchAll(
    "SELECT f.faculty_id, f.faculty_name, COUNT(s.student_id) AS student_count
     FROM faculties f
     LEFT JOIN students s ON s.faculty_id = f.faculty_id
     WHERE 1 = 1" . ($facultyId !== null ? ' AND f.faculty_id = ?' : '') . "
     GROUP BY f.faculty_id, f.faculty_name
     ORDER BY f.faculty_name",
    $facultyId === null ? [] : [$facultyId]
);

$monthlyActivity = [];
for ($i = 5; $i >= 0; $i--) {
    $month = date('Y-m', strtotime("-$i months"));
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
    $monthlyActivity[] = [
        'month' => $monthName,
        'internships' => (int)$internships,
        'students' => (int)$students,
    ];
}

$recentActivities = $isMainAdmin ? getRecentAuditLogs(10) : [];
foreach ($recentActivities as &$activity) {
    if (isset($activity['details']) && !is_string($activity['details'])) {
        $activity['details'] = json_encode($activity['details'], JSON_UNESCAPED_SLASHES);
    }
}
unset($activity);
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

apiJson([
    'success' => true,
    'admin' => $admin,
    'stats' => $stats,
    'pending_placement_count' => $pendingPlacementCount,
    'pending_placements' => $pendingPlacements,
    'pending_applications_count' => $pendingApplicationsCount,
    'dashboard_evaluation_count' => $dashboardEvaluationCount,
    'pending_evaluations' => $facultyId === null ? [] : $dashboardEvaluations,
    'approved_evaluations' => $facultyId === null ? $dashboardEvaluations : [],
    'pending_reports' => $pendingReports,
    'recent_students' => $recentStudents,
    'university_evaluations_enabled' => $universityEvaluationTableReady,
    'university_evaluation_count' => $universityEvaluationCount,
    'university_evaluations' => $universityEvaluations,
    'unread_contact_message_count' => $unreadContactMessageCount,
    'recent_contact_messages' => $recentContactMessages,
    'recent_internships' => $recentInternships,
    'students_by_faculty' => $studentsByFaculty,
    'monthly_activity' => $monthlyActivity,
    'recent_activities' => $recentActivities,
    'combined_marks_preview' => $combinedMarksPreview,
    'attendance_summary' => $attendanceSummary,
]);
