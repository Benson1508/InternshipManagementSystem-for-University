<?php
require_once dirname(__DIR__) . '/bootstrap.php';
require_once dirname(__DIR__) . '/middleware/verify_token.php';

$user = requireApiUser();
if (($user['role'] ?? '') !== 'employer') {
	apiJson(['success' => false, 'message' => 'Employer access required.'], 403);
}

$employer = dbFetchOne(
	'SELECT employer_id, company_name FROM employers WHERE user_id = ?',
	[(int)$user['sub']]
);
if (!$employer) apiJson(['success' => false, 'message' => 'Employer profile not found.'], 404);
$employerId = (int)$employer['employer_id'];
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'GET') {
	$applicationId = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);
	if ($applicationId) {
		$application = dbFetchOne(
			"SELECT a.application_id, a.status, a.submitted_at, a.reviewed_at, a.rejection_reason, a.cover_note,
					s.student_id, s.full_name AS student_name, s.student_number, s.registration_number,
					s.course, s.phone AS student_phone, s.email AS student_email, s.resume_path,
					f.faculty_name, o.opportunity_id, o.title AS opportunity_title,
					o.description AS opportunity_description, o.academic_year, o.start_date, o.end_date,
					o.location, o.supervisor_name, o.supervisor_email
			 FROM applications a
			 JOIN internship_opportunities o ON o.opportunity_id = a.opportunity_id
			 JOIN students s ON s.student_id = a.student_id
			 LEFT JOIN faculties f ON f.faculty_id = s.faculty_id
			 WHERE a.application_id = ? AND o.employer_id = ?",
			[(int)$applicationId, $employerId]
		);
		if (!$application) apiJson(['success' => false, 'message' => 'Application not found.'], 404);

		$documents = dbFetchAll(
			'SELECT document_id, document_type, file_path, original_name, uploaded_at FROM application_documents WHERE application_id = ? ORDER BY uploaded_at',
			[(int)$applicationId]
		);
		foreach ($documents as &$document) {
			$encodedPath = implode('/', array_map('rawurlencode', explode('/', (string)$document['file_path'])));
			$document['url'] = rtrim(PUBLIC_URL, '/') . '/uploads/applications/' . $encodedPath;
		}
		unset($document);
		if (!empty($application['resume_path'])) {
			$application['resume_url'] = rtrim(PUBLIC_URL, '/') . '/uploads/resumes/' . rawurlencode((string)$application['resume_path']);
		}
		$application['can_approve'] = !empty($application['start_date']) && !empty($application['end_date'])
			&& !empty($application['location']) && !empty($application['supervisor_name']) && !empty($application['supervisor_email']);
		apiJson(['success' => true, 'application' => $application, 'documents' => $documents]);
	}

	$status = trim((string)($_GET['status'] ?? ''));
	if ($status !== '' && !in_array($status, ['submitted', 'under_review', 'approved', 'rejected'], true)) {
		apiJson(['success' => false, 'message' => 'Invalid application status.'], 422);
	}
	$search = trim((string)($_GET['search'] ?? ''));
	$opportunityId = max(0, (int)($_GET['opportunity_id'] ?? 0));
	$page = max(1, (int)($_GET['page'] ?? 1));
	$perPage = min(100, max(1, (int)($_GET['per_page'] ?? 20)));
	$conditions = ['o.employer_id = ?'];
	$params = [$employerId];
	if ($status !== '') {
		$conditions[] = 'a.status = ?';
		$params[] = $status;
	}
	if ($opportunityId > 0) {
		$conditions[] = 'a.opportunity_id = ?';
		$params[] = $opportunityId;
	}
	if ($search !== '') {
		$conditions[] = '(s.full_name LIKE ? OR s.student_number LIKE ? OR o.title LIKE ?)';
		$term = '%' . $search . '%';
		array_push($params, $term, $term, $term);
	}
	$where = implode(' AND ', $conditions);
	$total = (int)dbFetchValue(
		"SELECT COUNT(*) FROM applications a JOIN internship_opportunities o ON o.opportunity_id = a.opportunity_id JOIN students s ON s.student_id = a.student_id WHERE {$where}",
		$params
	);
	$counts = ['submitted' => 0, 'under_review' => 0, 'approved' => 0, 'rejected' => 0];
	foreach (dbFetchAll(
		"SELECT a.status, COUNT(*) AS total FROM applications a JOIN internship_opportunities o ON o.opportunity_id = a.opportunity_id WHERE o.employer_id = ? GROUP BY a.status",
		[$employerId]
	) as $row) {
		$counts[$row['status']] = (int)$row['total'];
	}
	$applications = dbFetchAll(
		"SELECT a.application_id, a.status, a.submitted_at, s.student_id, s.full_name AS student_name,
			s.student_number, s.course, o.opportunity_id, o.title AS opportunity_title,
			o.academic_year, (SELECT COUNT(*) FROM application_documents d WHERE d.application_id = a.application_id) AS document_count
		 FROM applications a
		 JOIN internship_opportunities o ON o.opportunity_id = a.opportunity_id
		 JOIN students s ON s.student_id = a.student_id
		 WHERE {$where} ORDER BY a.submitted_at DESC LIMIT ? OFFSET ?",
		array_merge($params, [$perPage, ($page - 1) * $perPage])
	);
	$opportunities = dbFetchAll(
		'SELECT opportunity_id, title FROM internship_opportunities WHERE employer_id = ? ORDER BY created_at DESC',
		[$employerId]
	);
	apiJson([
		'success' => true,
		'applications' => $applications,
		'status_counts' => $counts,
		'opportunities' => $opportunities,
		'pagination' => ['page' => $page, 'per_page' => $perPage, 'total' => $total, 'total_pages' => (int)ceil($total / $perPage)],
	]);
}

if ($method !== 'POST') apiJson(['success' => false, 'message' => 'Method not allowed.'], 405);
$body = apiRequestBody();
$applicationId = filter_var($body['application_id'] ?? null, FILTER_VALIDATE_INT);
$action = (string)($body['action'] ?? '');
if (!$applicationId || !in_array($action, ['approve', 'reject'], true)) {
	apiJson(['success' => false, 'message' => 'A valid application_id and action are required.'], 422);
}
$reason = trim((string)($body['reason'] ?? ''));
if ($action === 'reject' && ($reason === '' || mb_strlen($reason) > 1000)) {
	apiJson(['success' => false, 'message' => 'A rejection reason of 1 to 1000 characters is required.'], 422);
}

require_once dirname(__DIR__, 2) . '/includes/notify.php';
if ($action === 'approve') require_once dirname(__DIR__, 2) . '/includes/acceptance_letter.php';

try {
	dbBeginTransaction();
	$application = dbFetchOne(
		"SELECT a.application_id, a.status, a.student_id, a.opportunity_id,
			s.full_name AS student_name, o.title AS opportunity_title, o.description,
			o.academic_year, o.start_date, o.end_date, o.location,
			o.supervisor_name, o.supervisor_email
		 FROM applications a
		 JOIN internship_opportunities o ON o.opportunity_id = a.opportunity_id
		 JOIN students s ON s.student_id = a.student_id
		 WHERE a.application_id = ? AND o.employer_id = ? FOR UPDATE",
		[(int)$applicationId, $employerId]
	);
	if (!$application) {
		dbRollback();
		apiJson(['success' => false, 'message' => 'Application not found.'], 404);
	}
	if (!in_array($application['status'], ['submitted', 'under_review'], true)) {
		dbRollback();
		apiJson(['success' => false, 'message' => 'This application has already been reviewed.'], 409);
	}

	$nextStatus = $action === 'approve' ? 'approved' : 'rejected';
	$internshipId = null;
	if ($action === 'approve') {
		$missing = [];
		foreach (['start_date', 'end_date', 'location', 'supervisor_name', 'supervisor_email'] as $field) {
			if (empty($application[$field])) $missing[] = str_replace('_', ' ', $field);
		}
		if ($missing) {
			dbRollback();
			apiJson(['success' => false, 'message' => 'Update the opportunity before approving; missing: ' . implode(', ', $missing) . '.'], 422);
		}
		$existing = dbFetchOne(
			'SELECT internship_id FROM internships WHERE opportunity_id = ? AND student_id = ? AND is_deleted = 0 FOR UPDATE',
			[(int)$application['opportunity_id'], (int)$application['student_id']]
		);
		if ($existing) {
			dbRollback();
			apiJson(['success' => false, 'message' => 'An internship already exists for this application.'], 409);
		}
	}

	dbUpdate('applications', [
		'status' => $nextStatus,
		'reviewed_by' => (int)$user['sub'],
		'reviewed_at' => date('Y-m-d H:i:s'),
		'rejection_reason' => $action === 'reject' ? $reason : null,
	], 'application_id = ?', [(int)$applicationId]);

	if ($action === 'approve') {
		$internshipId = dbInsert('internships', [
			'student_id' => (int)$application['student_id'],
			'employer_id' => $employerId,
			'opportunity_id' => (int)$application['opportunity_id'],
			'title' => $application['opportunity_title'],
			'description' => $application['description'] ?? null,
			'academic_year' => $application['academic_year'],
			'start_date' => $application['start_date'],
			'end_date' => $application['end_date'],
			'location' => $application['location'],
			'supervisor_name' => $application['supervisor_name'],
			'supervisor_email' => $application['supervisor_email'],
			'status' => 'pending',
			'is_deleted' => 0,
			'created_at' => date('Y-m-d H:i:s'),
		]);
		if (!$internshipId) throw new RuntimeException('Failed to create internship record.');
	}

	try {
		dbInsert('application_status_log', [
			'application_id' => (int)$applicationId,
			'old_status' => $application['status'],
			'new_status' => $nextStatus,
			'changed_by' => (int)$user['sub'],
			'note' => $action === 'approve'
				? "Approved by {$employer['company_name']}. Internship #{$internshipId} created."
				: "Rejected by {$employer['company_name']}. Reason: {$reason}",
			'changed_at' => date('Y-m-d H:i:s'),
		]);
	} catch (Throwable $logError) {
		error_log('Employer application status log skipped: ' . $logError->getMessage());
	}
	logAction((int)$user['sub'], $action === 'approve' ? 'approved_application' : 'rejected_application', 'application', (int)$applicationId,
		ucfirst($action) . " application for {$application['student_name']} ({$application['opportunity_title']})");
	dbCommit();
} catch (Throwable $exception) {
	if (db()->getConnection()->inTransaction()) dbRollback();
	error_log('Employer application review failed: ' . $exception->getMessage());
	apiJson(['success' => false, 'message' => 'Could not update the application. Please try again.'], 500);
}

$studentUser = dbFetchOne('SELECT user_id FROM students WHERE student_id = ?', [(int)$application['student_id']]);
if ($action === 'approve') {
	$letterResult = ['success' => false, 'message' => ''];
	try {
		$letterResult = generateAcceptanceLetter((int)$applicationId);
	} catch (Throwable $letterError) {
		error_log('Employer acceptance letter generation failed: ' . $letterError->getMessage());
	}
	try {
		if ($studentUser && function_exists('notifyApplicationApproved')) {
			notifyApplicationApproved((int)$applicationId, (int)$studentUser['user_id'], $employer['company_name'], $application['opportunity_title']);
		}
	} catch (Throwable $notificationError) {
		error_log('Employer approval notification failed: ' . $notificationError->getMessage());
	}
	apiJson(['success' => true, 'message' => 'Application approved and internship created.', 'internship_id' => (int)$internshipId, 'acceptance_letter_generated' => !empty($letterResult['success'])]);
}

try {
	if ($studentUser && function_exists('notifyApplicationRejected')) {
		notifyApplicationRejected((int)$applicationId, (int)$studentUser['user_id'], $employer['company_name'], $application['opportunity_title'], $reason);
	}
} catch (Throwable $notificationError) {
	error_log('Employer rejection notification failed: ' . $notificationError->getMessage());
}
apiJson(['success' => true, 'message' => 'Application rejected and the student has been notified.']);