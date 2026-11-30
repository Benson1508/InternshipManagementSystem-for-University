<?php
require_once dirname(__DIR__) . '/bootstrap.php';
require_once dirname(__DIR__) . '/middleware/verify_token.php';

$token = requireApiUser();
if (empty($token['is_admin'])) apiJson(['success' => false, 'message' => 'Administrator access required.'], 403);

$facultyId = ($token['admin_scope'] ?? null) === 'faculty' ? (int)($token['faculty_id'] ?? 0) : null;
$search = trim($_GET['search'] ?? '');
$where = [];
$params = [];
if ($facultyId !== null) { $where[] = 's.faculty_id = ?'; $params[] = $facultyId; }
if ($search !== '') {
	$where[] = '(s.full_name LIKE ? OR s.student_number LIKE ? OR s.registration_number LIKE ? OR s.email LIKE ?)';
	$value = '%' . $search . '%';
	array_push($params, $value, $value, $value, $value);
}
$whereSql = $where ? ' WHERE ' . implode(' AND ', $where) : '';
$students = dbFetchAll(
	"SELECT s.student_id, s.full_name, s.student_number, s.registration_number,
			s.course, s.email, s.phone, f.faculty_name, u.status AS user_status
	 FROM students s JOIN faculties f ON s.faculty_id = f.faculty_id
	 JOIN users u ON s.user_id = u.user_id" . $whereSql . " ORDER BY s.full_name LIMIT 100",
	$params
);
apiJson(['success' => true, 'students' => $students]);
