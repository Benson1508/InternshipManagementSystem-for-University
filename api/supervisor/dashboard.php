<?php
require_once dirname(__DIR__) . '/bootstrap.php';
require_once dirname(__DIR__) . '/middleware/verify_token.php';
require_once dirname(__DIR__, 2) . '/includes/supervision_automation.php';
require_once dirname(__DIR__, 2) . '/includes/attendance_reporting.php';

$token = requireApiUser();
if (($token['role'] ?? '') !== 'supervisor') {
    apiJson(['success' => false, 'message' => 'Supervisor access required.'], 403);
}

$isFacultyAdmin = ($token['admin_scope'] ?? null) === 'faculty'
    && (int)($token['faculty_id'] ?? 0) > 0;
$attendanceSummary = $isFacultyAdmin
    ? getAttendanceDashboardSummary((int)$token['faculty_id'])
    : null;
$userId = (int)$token['sub'];
$supervisor = dbFetchOne(
    "SELECT us.supervisor_id, us.full_name, us.title, us.email, us.phone,
            us.department, f.faculty_name, u.profile_photo
     FROM university_supervisors us
     JOIN users u ON u.user_id = us.user_id
     LEFT JOIN faculties f ON f.faculty_id = us.faculty_id
     WHERE us.user_id = ?",
    [$userId]
);

if (!$supervisor) {
    apiJson(['success' => false, 'message' => 'Supervisor profile not found or inactive.'], 404);
}

$assignments = dbFetchAll(
    "SELECT sa.assignment_id, sa.assigned_at,
            i.internship_id, i.title AS internship_title,
            i.start_date, i.end_date, i.status AS internship_status,
            s.full_name AS student_name, s.student_number, s.course,
            e.company_name
     FROM supervisor_assignments sa
     JOIN internships i ON i.internship_id = sa.internship_id
     JOIN students s ON s.student_id = i.student_id
     JOIN employers e ON e.employer_id = i.employer_id
     WHERE sa.supervisor_id = ?
       AND sa.status = 'active'
       AND i.is_deleted = 0
     ORDER BY sa.assigned_at DESC",
    [(int)$supervisor['supervisor_id']]
);

$assignmentIds = array_map(static function ($assignment) {
    return (int)$assignment['assignment_id'];
}, $assignments);
$periodsByAssignment = [];
if ($assignmentIds) {
    $placeholders = implode(',', array_fill(0, count($assignmentIds), '?'));
    $periods = dbFetchAll(
        "SELECT period_id, assignment_id, period_number, period_label, start_date,
                expected_end_date, status, completed_at, supervisor_comment
         FROM supervision_periods
         WHERE assignment_id IN ($placeholders)
         ORDER BY assignment_id, period_number",
        $assignmentIds
    );
    foreach ($periods as $period) {
        $period['is_expired'] = $period['status'] === 'inactive'
            || isSupervisionPeriodExpired($period['expected_end_date']);
        $period['has_started'] = hasSupervisionPeriodStarted($period['start_date']);
        $periodsByAssignment[(int)$period['assignment_id']][] = $period;
    }
}

$pendingPeriods = 0;
$donePeriods = 0;
foreach ($assignments as &$assignment) {
    $assignment['periods'] = $periodsByAssignment[(int)$assignment['assignment_id']] ?? [];
    foreach ($assignment['periods'] as $period) {
        if ($period['status'] === 'done') {
            $donePeriods++;
        } else {
            $pendingPeriods++;
        }
    }
}
unset($assignment);

$activeAssignments = (int)(dbFetchValue(
    "SELECT COUNT(*) FROM supervisor_assignments WHERE supervisor_id = ? AND status = 'active'",
    [(int)$supervisor['supervisor_id']]
) ?: 0);

apiJson([
    'success' => true,
    'is_faculty_admin' => $isFacultyAdmin,
    'attendance_summary' => $attendanceSummary,
    'supervisor' => $supervisor,
    'stats' => [
        'active_assignments' => $activeAssignments,
        'pending_periods' => $pendingPeriods,
        'done_periods' => $donePeriods,
    ],
    'assignments' => $assignments,
]);
