<?php
require_once dirname(__DIR__) . '/bootstrap.php';
require_once dirname(__DIR__) . '/middleware/verify_token.php';
$user = requireApiUser();
if (($user['role'] ?? '') !== 'student') apiJson(['success' => false, 'message' => 'Student access required.'], 403);
$student = dbFetchOne('SELECT student_id FROM students WHERE user_id = ?', [(int)$user['sub']]);
if (!$student) apiJson(['success' => false, 'message' => 'Student profile not found.'], 404);
$internships = dbFetchAll(
    "SELECT i.internship_id, i.title, i.description, i.academic_year, i.start_date,
            i.end_date, i.location, i.supervisor_name, i.supervisor_email, i.status,
            e.company_name, e.contact_name, e.contact_email, e.contact_phone
     FROM internships i JOIN employers e ON i.employer_id = e.employer_id
     WHERE i.student_id = ? AND i.is_deleted = 0 ORDER BY i.created_at DESC",
    [(int)$student['student_id']]
);
apiJson(['success' => true, 'internships' => $internships]);