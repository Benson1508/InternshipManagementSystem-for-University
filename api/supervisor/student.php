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

$internshipId = (int)($_GET['internship_id'] ?? 0);
if ($internshipId <= 0) {
    apiJson(['success' => false, 'message' => 'A valid internship_id is required.'], 422);
}

$student = dbFetchOne(
    "SELECT i.internship_id, i.title AS internship_title,
            i.description AS internship_description, i.start_date AS internship_start,
            i.end_date AS internship_end, i.location AS internship_location,
            i.academic_year, i.status AS internship_status,
            i.supervisor_name AS workplace_supervisor_name,
            i.supervisor_email AS workplace_supervisor_email,
            s.student_id, s.full_name AS student_name, s.student_number,
            s.registration_number, s.course, s.phone AS student_phone,
            s.email AS student_email, s.resume_path,
            f.faculty_name,
            e.company_name, e.industry, e.contact_name, e.contact_email,
            e.contact_phone, e.website AS company_website, e.address AS company_address,
            sa.assignment_id, sa.status AS assignment_status,
            sa.assigned_at, sa.notes AS assignment_notes
     FROM internships i
     JOIN students s ON s.student_id = i.student_id
     LEFT JOIN faculties f ON f.faculty_id = s.faculty_id
     JOIN employers e ON e.employer_id = i.employer_id
     JOIN supervisor_assignments sa ON sa.internship_id = i.internship_id
     WHERE i.internship_id = ? AND i.is_deleted = 0 AND sa.supervisor_id = ?",
    [$internshipId, (int)$supervisor['supervisor_id']]
);
if (!$student) {
    apiJson(['success' => false, 'message' => 'Student not found or not assigned to you.'], 404);
}

$student['periods'] = dbFetchAll(
    "SELECT period_id, period_number, period_label, start_date,
            expected_end_date, status, completed_at, supervisor_comment
     FROM supervision_periods WHERE assignment_id = ? ORDER BY period_number",
    [(int)$student['assignment_id']]
);
foreach ($student['periods'] as &$period) {
    $period['is_expired'] = $period['status'] === 'inactive'
        || isSupervisionPeriodExpired($period['expected_end_date']);
    $period['has_started'] = hasSupervisionPeriodStarted($period['start_date']);
}
unset($period);

$student['history'] = [];
try {
    $student['history'] = dbFetchAll(
        "SELECT sl.action, sl.note, sl.created_at, u.email AS actor_email
         FROM supervision_log sl
         LEFT JOIN users u ON u.user_id = sl.actor_id
         WHERE sl.assignment_id = ?
         ORDER BY sl.created_at DESC
         LIMIT 20",
        [(int)$student['assignment_id']]
    );
} catch (Throwable $error) {
    error_log('Supervisor student history query failed: ' . $error->getMessage());
}

apiJson(['success' => true, 'student' => $student]);
