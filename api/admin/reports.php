<?php
require_once dirname(__DIR__) . '/bootstrap.php';
require_once dirname(__DIR__) . '/middleware/verify_token.php';

$token = requireApiUser();
if (empty($token['is_admin'])) apiJson(['success' => false, 'message' => 'Administrator access required.'], 403);
$facultyId = ($token['admin_scope'] ?? null) === 'faculty' ? (int)($token['faculty_id'] ?? 0) : null;
$status = $_GET['status'] ?? '';
$where = [];
$params = [];
if ($facultyId !== null) { $where[] = 's.faculty_id = ?'; $params[] = $facultyId; }
if (in_array($status, ['submitted', 'reviewed'], true)) { $where[] = 'r.status = ?'; $params[] = $status; }
$whereSql = $where ? ' WHERE ' . implode(' AND ', $where) : '';
$reports = dbFetchAll(
	"SELECT r.report_id, r.title, r.status, r.submission_date,
			r.file_path, s.full_name AS student_name, s.student_number,
			i.title AS internship_title, i.academic_year
	 FROM internship_reports r JOIN students s ON r.student_id = s.student_id
	 JOIN internships i ON r.internship_id = i.internship_id" . $whereSql . " ORDER BY r.submission_date DESC LIMIT 100",
	$params
);
apiJson(['success' => true, 'reports' => $reports]);
