<?php
require_once dirname(__DIR__) . '/bootstrap.php';
require_once dirname(__DIR__) . '/middleware/verify_token.php';

$user = requireApiUser();
if (($user['role'] ?? '') !== 'employer') {
    apiJson(['success' => false, 'message' => 'Employer access required.'], 403);
}

$employer = dbFetchOne(
    "SELECT e.employer_id, e.company_name, e.contact_name, e.contact_email,
            e.contact_phone, u.email, u.status
     FROM employers e JOIN users u ON u.user_id = e.user_id
     WHERE e.user_id = ? AND u.is_deleted = 0",
    [(int)$user['sub']]
);
if (!$employer) apiJson(['success' => false, 'message' => 'Employer profile not found.'], 404);

$employerId = (int)$employer['employer_id'];
$stats = getEmployerStats($employerId);
$stats['pending_applications'] = (int)dbFetchValue(
    "SELECT COUNT(*) FROM applications a
     JOIN internship_opportunities o ON o.opportunity_id = a.opportunity_id
     WHERE o.employer_id = ? AND a.status = 'submitted'",
    [$employerId]
);

$pendingApplications = dbFetchAll(
    "SELECT a.application_id, a.submitted_at, a.status,
            s.full_name AS student_name, s.student_number, s.course,
            o.title AS opportunity_title
     FROM applications a
     JOIN internship_opportunities o ON o.opportunity_id = a.opportunity_id
     JOIN students s ON s.student_id = a.student_id
     WHERE o.employer_id = ? AND a.status = 'submitted'
     ORDER BY a.submitted_at DESC LIMIT 20",
    [$employerId]
);

$students = dbFetchAll(
    "SELECT i.internship_id, i.title AS internship_title, i.status AS internship_status,
            i.start_date, i.end_date, s.full_name AS student_name, s.student_number,
            s.course, f.faculty_name
     FROM internships i
     JOIN students s ON s.student_id = i.student_id
     JOIN faculties f ON f.faculty_id = s.faculty_id
     WHERE i.employer_id = ? AND i.is_deleted = 0
     ORDER BY i.status = 'in_progress' DESC, i.start_date ASC LIMIT 50",
    [$employerId]
);

apiJson([
    'success' => true,
    'employer' => [
        'company_name' => $employer['company_name'],
        'contact_name' => $employer['contact_name'],
        'email' => $employer['email'],
        'status' => $employer['status'],
    ],
    'stats' => $stats,
    'pending_applications' => $pendingApplications,
    'students' => $students,
]);