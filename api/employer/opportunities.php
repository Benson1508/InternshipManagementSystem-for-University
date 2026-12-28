<?php
require_once dirname(__DIR__) . '/bootstrap.php';
require_once dirname(__DIR__) . '/middleware/verify_token.php';

$user = requireApiUser();
if (($user['role'] ?? '') !== 'employer') {
	apiJson(['success' => false, 'message' => 'Employer access required.'], 403);
}

$employer = dbFetchOne('SELECT employer_id FROM employers WHERE user_id = ?', [(int)$user['sub']]);
if (!$employer) apiJson(['success' => false, 'message' => 'Employer profile not found.'], 404);
$employerId = (int)$employer['employer_id'];
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'GET') {
	$id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);
	if ($id) {
		$opportunity = dbFetchOne(
			'SELECT * FROM internship_opportunities WHERE opportunity_id = ? AND employer_id = ?',
			[(int)$id, $employerId]
		);
		if (!$opportunity) apiJson(['success' => false, 'message' => 'Opportunity not found.'], 404);
		$opportunity['application_count'] = (int)dbFetchValue('SELECT COUNT(*) FROM applications WHERE opportunity_id = ?', [(int)$id]);
		$opportunity['assigned_count'] = (int)dbFetchValue('SELECT COUNT(*) FROM internships WHERE opportunity_id = ? AND is_deleted = 0', [(int)$id]);
		apiJson(['success' => true, 'opportunity' => $opportunity]);
	}

	$status = trim((string)($_GET['status'] ?? ''));
	if ($status !== '' && !in_array($status, ['open', 'closed'], true)) {
		apiJson(['success' => false, 'message' => 'Invalid opportunity status.'], 422);
	}
	$search = trim((string)($_GET['search'] ?? ''));
	$page = max(1, (int)($_GET['page'] ?? 1));
	$perPage = min(100, max(1, (int)($_GET['per_page'] ?? 20)));
	$conditions = ['o.employer_id = ?'];
	$params = [$employerId];
	if ($status !== '') {
		$conditions[] = 'o.status = ?';
		$params[] = $status;
	}
	if ($search !== '') {
		$conditions[] = '(o.title LIKE ? OR o.description LIKE ?)';
		$term = '%' . $search . '%';
		array_push($params, $term, $term);
	}
	$where = implode(' AND ', $conditions);
	$total = (int)dbFetchValue("SELECT COUNT(*) FROM internship_opportunities o WHERE {$where}", $params);
	$counts = ['open' => 0, 'closed' => 0];
	foreach (dbFetchAll('SELECT status, COUNT(*) AS total FROM internship_opportunities WHERE employer_id = ? GROUP BY status', [$employerId]) as $row) {
		if (isset($counts[$row['status']])) $counts[$row['status']] = (int)$row['total'];
	}
	$opportunities = dbFetchAll(
		"SELECT o.*,
			(SELECT COUNT(*) FROM applications a WHERE a.opportunity_id = o.opportunity_id) AS application_count,
			(SELECT COUNT(*) FROM applications a WHERE a.opportunity_id = o.opportunity_id AND a.status = 'submitted') AS pending_count,
			(SELECT COUNT(*) FROM internships i WHERE i.opportunity_id = o.opportunity_id AND i.is_deleted = 0) AS assigned_count
		 FROM internship_opportunities o WHERE {$where}
		 ORDER BY o.created_at DESC LIMIT ? OFFSET ?",
		array_merge($params, [$perPage, ($page - 1) * $perPage])
	);
	apiJson([
		'success' => true,
		'opportunities' => $opportunities,
		'status_counts' => $counts,
		'pagination' => ['page' => $page, 'per_page' => $perPage, 'total' => $total, 'total_pages' => (int)ceil($total / $perPage)],
	]);
}

if ($method !== 'POST') apiJson(['success' => false, 'message' => 'Method not allowed.'], 405);
$body = apiRequestBody();
$action = (string)($body['action'] ?? '');
$id = filter_var($body['opportunity_id'] ?? null, FILTER_VALIDATE_INT);

if ($action === 'delete') {
	if (!$id) apiJson(['success' => false, 'message' => 'A valid opportunity_id is required.'], 422);
	$opportunity = dbFetchOne('SELECT opportunity_id, title FROM internship_opportunities WHERE opportunity_id = ? AND employer_id = ?', [(int)$id, $employerId]);
	if (!$opportunity) apiJson(['success' => false, 'message' => 'Opportunity not found.'], 404);
	$applicationCount = (int)dbFetchValue('SELECT COUNT(*) FROM applications WHERE opportunity_id = ?', [(int)$id]);
	$assignedCount = (int)dbFetchValue('SELECT COUNT(*) FROM internships WHERE opportunity_id = ? AND is_deleted = 0', [(int)$id]);
	if ($applicationCount || $assignedCount) {
		apiJson(['success' => false, 'message' => 'This opportunity has applications or assigned internships. Close it instead to preserve its history.'], 409);
	}
	dbDelete('internship_opportunities', 'opportunity_id = ? AND employer_id = ?', [(int)$id, $employerId]);
	logAction((int)$user['sub'], 'deleted_opportunity', 'opportunity', (int)$id, 'Deleted opportunity: ' . $opportunity['title']);
	apiJson(['success' => true, 'message' => 'Opportunity deleted.']);
}

if ($action === 'set_status') {
	$status = (string)($body['status'] ?? '');
	if (!$id || !in_array($status, ['open', 'closed'], true)) {
		apiJson(['success' => false, 'message' => 'A valid opportunity_id and open/closed status are required.'], 422);
	}
	$opportunity = dbFetchOne('SELECT opportunity_id, title, status FROM internship_opportunities WHERE opportunity_id = ? AND employer_id = ?', [(int)$id, $employerId]);
	if (!$opportunity) apiJson(['success' => false, 'message' => 'Opportunity not found.'], 404);
	if ($opportunity['status'] !== $status) {
		dbUpdate('internship_opportunities', ['status' => $status], 'opportunity_id = ? AND employer_id = ?', [(int)$id, $employerId]);
		logAction((int)$user['sub'], $status === 'closed' ? 'closed_opportunity' : 'reopened_opportunity', 'opportunity', (int)$id, $opportunity['title'] . ' status changed to ' . $status);
	}
	apiJson(['success' => true, 'message' => 'Opportunity ' . ($status === 'closed' ? 'closed.' : 'reopened.')]);
}

if (!in_array($action, ['create', 'update'], true)) {
	apiJson(['success' => false, 'message' => 'Unsupported opportunity action.'], 422);
}
if ($action === 'update' && !$id) apiJson(['success' => false, 'message' => 'A valid opportunity_id is required.'], 422);

$values = [
	'title' => trim((string)($body['title'] ?? '')),
	'description' => trim((string)($body['description'] ?? '')),
	'slots_available' => filter_var($body['slots_available'] ?? null, FILTER_VALIDATE_INT),
	'academic_year' => trim((string)($body['academic_year'] ?? '')),
	'start_date' => trim((string)($body['start_date'] ?? '')),
	'end_date' => trim((string)($body['end_date'] ?? '')),
	'location' => trim((string)($body['location'] ?? '')),
	'supervisor_name' => trim((string)($body['supervisor_name'] ?? '')),
	'supervisor_email' => trim((string)($body['supervisor_email'] ?? '')),
];
$status = trim((string)($body['status'] ?? 'open'));
$errors = [];
$existing = null;
if ($action === 'update') {
	$existing = dbFetchOne('SELECT opportunity_id, start_date, end_date FROM internship_opportunities WHERE opportunity_id = ? AND employer_id = ?', [(int)$id, $employerId]);
	if (!$existing) apiJson(['success' => false, 'message' => 'Opportunity not found.'], 404);
}
if ($values['title'] === '' || mb_strlen($values['title']) > 150) $errors[] = 'Title is required and must be 150 characters or fewer.';
if ($values['description'] === '') $errors[] = 'Description is required.';
if ($values['slots_available'] === false || $values['slots_available'] < 1 || $values['slots_available'] > 100) $errors[] = 'Slots available must be between 1 and 100.';
if ($values['academic_year'] === '') $errors[] = 'Academic year is required.';
if (!validateDate($values['start_date']) || !validateDate($values['end_date'])) $errors[] = 'Valid start and end dates are required.';
if (($action === 'create' || $values['start_date'] !== $existing['start_date']) && !validateDateNotInPast($values['start_date'])) $errors[] = 'Start date must be today or later.';
if (($action === 'create' || $values['end_date'] !== $existing['end_date']) && !validateDateNotInPast($values['end_date'])) $errors[] = 'End date must be today or later.';
if (validateDate($values['start_date']) && validateDate($values['end_date']) && strtotime($values['end_date']) <= strtotime($values['start_date'])) $errors[] = 'End date must be after start date.';
if ($values['location'] === '') $errors[] = 'Location is required.';
if ($values['supervisor_name'] === '') $errors[] = 'Supervisor name is required.';
if (!validateEmail($values['supervisor_email'])) $errors[] = 'Valid supervisor email is required.';
if (!in_array($status, ['open', 'closed'], true)) $errors[] = 'Invalid opportunity status.';
if ($errors) apiJson(['success' => false, 'message' => implode(' ', $errors), 'errors' => $errors], 422);

if ($action === 'create') {
	$values['employer_id'] = $employerId;
	$values['status'] = 'open';
	$values['posted_by'] = (int)$user['sub'];
	$values['created_at'] = date('Y-m-d H:i:s');
	$opportunityId = (int)dbInsert('internship_opportunities', $values);
	if (!$opportunityId) apiJson(['success' => false, 'message' => 'Opportunity could not be created.'], 500);
	logAction((int)$user['sub'], 'created_opportunity', 'opportunity', $opportunityId, 'Posted opportunity: ' . $values['title']);
	apiJson(['success' => true, 'message' => 'Opportunity posted successfully.', 'opportunity_id' => $opportunityId], 201);
}

$values['status'] = $status;
dbUpdate('internship_opportunities', $values, 'opportunity_id = ? AND employer_id = ?', [(int)$id, $employerId]);
logAction((int)$user['sub'], 'updated_opportunity', 'opportunity', (int)$id, 'Updated opportunity: ' . $values['title']);
apiJson(['success' => true, 'message' => 'Opportunity updated successfully.']);