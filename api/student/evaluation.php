<?php
require_once dirname(__DIR__) . '/bootstrap.php';
require_once dirname(__DIR__) . '/middleware/verify_token.php';
$user = requireApiUser();
if (($user['role'] ?? '') !== 'student') apiJson(['success' => false, 'message' => 'Student access required.'], 403);
$student = dbFetchOne('SELECT student_id FROM students WHERE user_id = ?', [(int)$user['sub']]);
if (!$student) apiJson(['success' => false, 'message' => 'Student profile not found.'], 404);
$evaluation = dbFetchOne(
	"SELECT e.evaluation_id, e.status, e.submitted_at,
			i.title AS internship_title, emp.company_name
	 FROM evaluations e JOIN internships i ON e.internship_id = i.internship_id
	 JOIN employers emp ON e.employer_id = emp.employer_id
	 WHERE e.student_id = ? ORDER BY e.submitted_at DESC LIMIT 1",
	[(int)$student['student_id']]
);
apiJson(['success' => true, 'evaluation' => $evaluation]);
