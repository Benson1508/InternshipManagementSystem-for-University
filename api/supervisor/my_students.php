<?php
require_once dirname(__DIR__) . '/bootstrap.php';
require_once dirname(__DIR__) . '/middleware/verify_token.php';
require_once dirname(__DIR__, 2) . '/includes/supervision_automation.php';

$token = requireApiUser();
if (($token['role'] ?? '') !== 'supervisor') {
    apiJson(['success' => false, 'message' => 'Supervisor access required.'], 403);
}

$supervisor = dbFetchOne(
    'SELECT supervisor_id FROM university_supervisors WHERE user_id = ?',
    [(int)$token['sub']]
);
if (!$supervisor) {
    apiJson(['success' => false, 'message' => 'Supervisor profile not found.'], 404);
}

$filter = (string)($_GET['filter'] ?? 'all');
if (!in_array($filter, ['all', 'pending', 'done'], true)) {
    apiJson(['success' => false, 'message' => 'Invalid supervision filter.'], 422);
}
$search = trim((string)($_GET['search'] ?? ''));

$params = [(int)$supervisor['supervisor_id']];
$searchSql = '';
if ($search !== '') {
    $searchSql = " AND (s.full_name LIKE ? OR s.student_number LIKE ? OR e.company_name LIKE ? OR i.title LIKE ?)";
    $like = '%' . $search . '%';
    array_push($params, $like, $like, $like, $like);
}

$assignments = dbFetchAll(
    "SELECT sa.assignment_id, sa.status AS assignment_status, sa.assigned_at,
            sa.notes AS assignment_notes,
            i.internship_id, i.title AS internship_title, i.start_date AS internship_start,
            i.end_date AS internship_end, i.location AS internship_location, i.academic_year,
            i.status AS internship_status,
            s.student_id, s.full_name AS student_name, s.student_number,
            s.registration_number, s.course, s.phone AS student_phone, s.email AS student_email,
            e.company_name, e.industry, f.faculty_name
     FROM supervisor_assignments sa
     JOIN internships i ON i.internship_id = sa.internship_id
     JOIN students s ON s.student_id = i.student_id
     JOIN employers e ON e.employer_id = i.employer_id
     LEFT JOIN faculties f ON f.faculty_id = s.faculty_id
     WHERE sa.supervisor_id = ?{$searchSql}
     ORDER BY sa.status ASC, s.full_name ASC",
    $params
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
        $periodsByAssignment[(int)$period['assignment_id']][] = $period;
    }
}

$pendingCount = 0;
$doneCount = 0;
$filtered = [];
foreach ($assignments as $assignment) {
    $periods = $periodsByAssignment[(int)$assignment['assignment_id']] ?? [];
    $pendingHere = 0;
    $doneHere = 0;
    foreach ($periods as &$period) {
        $period['is_expired'] = $period['status'] === 'inactive'
            || isSupervisionPeriodExpired($period['expected_end_date']);
        $period['has_started'] = hasSupervisionPeriodStarted($period['start_date']);
        if ($period['status'] === 'done') {
            $doneHere++;
        } else {
            $pendingHere++;
        }
    }
    unset($period);
    $pendingCount += $pendingHere;
    $doneCount += $doneHere;
    if ($filter === 'pending' && $pendingHere === 0) {
        continue;
    }
    if ($filter === 'done' && $doneHere === 0) {
        continue;
    }
    $assignment['periods'] = $periods;
    $assignment['pending_periods'] = $pendingHere;
    $assignment['done_periods'] = $doneHere;
    $filtered[] = $assignment;
}

usort($filtered, static function ($a, $b) {
    if ($a['pending_periods'] !== $b['pending_periods']) {
        return $b['pending_periods'] - $a['pending_periods'];
    }
    return strcmp($a['student_name'], $b['student_name']);
});

apiJson([
    'success' => true,
    'assignments' => $filtered,
    'counts' => [
        'assignments' => count($assignments),
        'pending_periods' => $pendingCount,
        'done_periods' => $doneCount,
    ],
]);
