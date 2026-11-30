<?php
require_once dirname(__DIR__) . '/bootstrap.php';
require_once dirname(__DIR__) . '/middleware/verify_token.php';

$user = requireApiUser();
if (($user['role'] ?? '') !== 'employer') {
	apiJson(['success' => false, 'message' => 'Employer access required.'], 403);
}
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
	apiJson(['success' => false, 'message' => 'Method not allowed.'], 405);
}

$employer = dbFetchOne(
	'SELECT employer_id FROM employers WHERE user_id = ?',
	[(int)$user['sub']]
);
if (!$employer) apiJson(['success' => false, 'message' => 'Employer profile not found.'], 404);
$employerId = (int)$employer['employer_id'];

$status = trim((string)($_GET['status'] ?? ''));
if ($status !== '' && !in_array($status, ['pending', 'in_progress', 'completed'], true)) {
	apiJson(['success' => false, 'message' => 'Invalid internship status.'], 422);
}

$search = trim((string)($_GET['search'] ?? ''));
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = min(100, max(1, (int)($_GET['per_page'] ?? 20)));
$sortColumns = [
	'start_date' => 'i.start_date',
	'student_name' => 's.full_name',
	'status' => 'i.status',
	'title' => 'i.title',
];
$sort = (string)($_GET['sort'] ?? 'start_date');
if (!isset($sortColumns[$sort])) $sort = 'start_date';
$order = strtolower((string)($_GET['order'] ?? 'desc')) === 'asc' ? 'ASC' : 'DESC';

$conditions = ['i.employer_id = ?', 'i.is_deleted = 0'];
$params = [$employerId];
if ($status !== '') {
	$conditions[] = 'i.status = ?';
	$params[] = $status;
}
if ($search !== '') {
	$conditions[] = '(s.full_name LIKE ? OR s.student_number LIKE ? OR i.title LIKE ?)';
	$searchTerm = '%' . $search . '%';
	array_push($params, $searchTerm, $searchTerm, $searchTerm);
}
$where = implode(' AND ', $conditions);

$total = (int)dbFetchValue(
	"SELECT COUNT(*) FROM internships i JOIN students s ON s.student_id = i.student_id WHERE {$where}",
	$params
);
$statusRows = dbFetchAll(
	'SELECT status, COUNT(*) AS total FROM internships WHERE employer_id = ? AND is_deleted = 0 GROUP BY status',
	[$employerId]
);
$statusCounts = ['pending' => 0, 'in_progress' => 0, 'completed' => 0];
foreach ($statusRows as $row) {
	$statusCounts[$row['status']] = (int)$row['total'];
}

$offset = ($page - 1) * $perPage;
$students = dbFetchAll(
	"SELECT i.internship_id, i.student_id, i.title, i.location, i.supervisor_name,
			i.start_date, i.end_date, i.status, s.full_name AS student_name,
			s.student_number, s.course, s.email AS student_email, s.phone AS student_phone,
			s.resume_path, f.faculty_name,
			(SELECT COUNT(*) FROM evaluations ev WHERE ev.internship_id = i.internship_id) AS evaluation_count,
			(SELECT COUNT(*) FROM internship_reports r WHERE r.internship_id = i.internship_id) AS report_count,
			(SELECT ev.status FROM evaluations ev WHERE ev.internship_id = i.internship_id
			 ORDER BY ev.evaluation_id DESC LIMIT 1) AS latest_evaluation_status
	 FROM internships i
	 JOIN students s ON s.student_id = i.student_id
	 LEFT JOIN faculties f ON f.faculty_id = s.faculty_id
	 WHERE {$where}
	 ORDER BY {$sortColumns[$sort]} {$order}
	 LIMIT ? OFFSET ?",
	array_merge($params, [$perPage, $offset])
);
foreach ($students as &$student) {
	$student['resume_url'] = !empty($student['resume_path'])
		? rtrim(PUBLIC_URL, '/') . '/uploads/resumes/' . rawurlencode((string)$student['resume_path'])
		: null;
}
unset($student);

apiJson([
	'success' => true,
	'students' => $students,
	'status_counts' => $statusCounts,
	'pagination' => [
		'page' => $page,
		'per_page' => $perPage,
		'total' => $total,
		'total_pages' => (int)ceil($total / $perPage),
	],
]);
