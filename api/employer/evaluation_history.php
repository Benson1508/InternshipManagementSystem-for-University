<?php
require_once dirname(__DIR__) . '/bootstrap.php';
require_once dirname(__DIR__) . '/middleware/verify_token.php';
require_once dirname(__DIR__, 2) . '/includes/evaluation_form_templates.php';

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
if ($status !== '' && !in_array($status, ['pending', 'approved', 'rejected'], true)) {
	apiJson(['success' => false, 'message' => 'Invalid evaluation status.'], 422);
}
$search = trim((string)($_GET['search'] ?? ''));
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = min(100, max(1, (int)($_GET['per_page'] ?? 20)));
$sortColumns = [
	'submitted_at' => 'e.submitted_at',
	'student_name' => 's.full_name',
	'overall_score' => 'e.overall_score',
	'status' => 'e.status',
];
$sort = (string)($_GET['sort'] ?? 'submitted_at');
if (!isset($sortColumns[$sort])) $sort = 'submitted_at';
$order = strtolower((string)($_GET['order'] ?? 'desc')) === 'asc' ? 'ASC' : 'DESC';

$conditions = ['e.employer_id = ?'];
$params = [$employerId];
if ($status !== '') {
	$conditions[] = 'e.status = ?';
	$params[] = $status;
}
if ($search !== '') {
	$conditions[] = '(s.full_name LIKE ? OR s.student_number LIKE ? OR i.title LIKE ?)';
	$searchTerm = '%' . $search . '%';
	array_push($params, $searchTerm, $searchTerm, $searchTerm);
}
$where = implode(' AND ', $conditions);

$total = (int)dbFetchValue(
	"SELECT COUNT(*) FROM evaluations e
	 JOIN students s ON s.student_id = e.student_id
	 JOIN internships i ON i.internship_id = e.internship_id
	 WHERE {$where}",
	$params
);
$statusRows = dbFetchAll(
	'SELECT status, COUNT(*) AS total FROM evaluations WHERE employer_id = ? GROUP BY status',
	[$employerId]
);
$statusCounts = ['pending' => 0, 'approved' => 0, 'rejected' => 0];
foreach ($statusRows as $row) {
	$statusCounts[$row['status']] = (int)$row['total'];
}

$offset = ($page - 1) * $perPage;
$templateColumns = evaluationFormTemplatesSchemaReady()
	? ', e.assessment_responses_json, e.assessment_total_score, e.form_template_id'
	: '';
$evaluations = dbFetchAll(
	"SELECT e.evaluation_id, e.internship_id, e.student_id, e.evaluation_date,
			e.supervisor_name, e.supervisor_title, e.supervisor_signature, e.assessment_scores, e.score_performance,
			e.score_communication, e.score_initiative, e.score_teamwork,
			e.score_professionalism, e.overall_score, e.comments, e.attachment_path,
			e.status, e.approved_by, e.approved_at, e.pdf_path, e.submitted_at{$templateColumns},
			s.full_name AS student_name, s.student_number, s.course,
			s.email AS student_email, i.title AS internship_title,
			i.start_date, i.end_date, i.supervisor_name AS internship_supervisor,
			u.email AS approved_by_email
	 FROM evaluations e
	 JOIN students s ON s.student_id = e.student_id
	 JOIN internships i ON i.internship_id = e.internship_id
	 LEFT JOIN users u ON u.user_id = e.approved_by
	 WHERE {$where}
	 ORDER BY {$sortColumns[$sort]} {$order}
	 LIMIT ? OFFSET ?",
	array_merge($params, [$perPage, $offset])
);
if ($templateColumns !== '') {
	foreach ($evaluations as &$evaluation) {
		$revision = evaluationFormGetById(
			'employer',
			$evaluation['form_template_id'] ?? null
		);
		$evaluation['assessment_form'] = $revision['template'];
	}
	unset($evaluation);
}

apiJson([
	'success' => true,
	'evaluations' => $evaluations,
	'status_counts' => $statusCounts,
	'pagination' => [
		'page' => $page,
		'per_page' => $perPage,
		'total' => $total,
		'total_pages' => (int)ceil($total / $perPage),
	],
]);
