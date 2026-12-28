<?php
require_once dirname(__DIR__) . '/bootstrap.php';
require_once dirname(__DIR__) . '/middleware/verify_token.php';

$token = requireApiUser();
if (empty($token['is_admin'])) apiJson(['success' => false, 'message' => 'Administrator access required.'], 403);
$facultyId = ($token['admin_scope'] ?? null) === 'faculty' ? (int)($token['faculty_id'] ?? 0) : null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
	if ($facultyId === null) {
		apiJson(['success' => false, 'message' => 'Only a faculty administrator can review evaluations.'], 403);
	}
	$body = apiRequestBody();
	$evaluationId = (int)($body['evaluation_id'] ?? 0);
	$action = $body['action'] ?? '';
	$evaluation = dbFetchOne(
		"SELECT e.evaluation_id, e.status, e.student_id, s.faculty_id, s.full_name AS student_name, emp.company_name
		 FROM evaluations e JOIN students s ON e.student_id = s.student_id
		 JOIN employers emp ON e.employer_id = emp.employer_id
		 WHERE e.evaluation_id = ?",
		[$evaluationId]
	);
	if (!$evaluation || ($facultyId !== null && (int)$evaluation['faculty_id'] !== $facultyId)) {
		apiJson(['success' => false, 'message' => 'Evaluation not found or outside your faculty scope.'], 404);
	}
	if ($evaluation['status'] !== 'pending' || !in_array($action, ['approved', 'rejected'], true)) {
		apiJson(['success' => false, 'message' => 'Only pending evaluations can be approved or rejected.'], 422);
	}
	dbUpdate('evaluations', [
		'status' => $action,
		'approved_by' => (int)$token['sub'],
		'approved_at' => date('Y-m-d H:i:s'),
	], 'evaluation_id = ?', [$evaluationId]);
	logAction((int)$token['sub'], $action . '_evaluation', 'evaluation', $evaluationId, "{$action} evaluation for {$evaluation['student_name']}");
	if ($action === 'approved' && function_exists('notifyEvaluationApproved')) {
		notifyEvaluationApproved($evaluationId, (int)$evaluation['student_id'], $evaluation['company_name']);
	}
	apiJson(['success' => true, 'message' => 'Evaluation ' . $action . ' successfully.']);
}

$status = $_GET['status'] ?? '';
$where = [];
$params = [];
if ($facultyId !== null) {
	$where[] = 's.faculty_id = ?';
	$params[] = $facultyId;
} else {
	$where[] = "e.status = 'approved'";
}
if ($facultyId !== null) {
	$where[] = "(e.status IS NULL OR e.status <> 'draft')";
}
if ($facultyId !== null && in_array($status, ['pending', 'approved', 'rejected'], true)) {
	$where[] = 'e.status = ?';
	$params[] = $status;
}
$whereSql = $where ? ' WHERE ' . implode(' AND ', $where) : '';
$evaluations = dbFetchAll(
	"SELECT e.evaluation_id, e.status, e.overall_score, e.submitted_at,
			s.full_name AS student_name, s.student_number, emp.company_name,
			i.title AS internship_title
	 FROM evaluations e JOIN students s ON e.student_id = s.student_id
	 JOIN employers emp ON e.employer_id = emp.employer_id
	 JOIN internships i ON e.internship_id = i.internship_id" . $whereSql . " ORDER BY e.submitted_at DESC LIMIT 100",
	$params
);
apiJson(['success' => true, 'evaluations' => $evaluations]);
