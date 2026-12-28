<?php
require_once dirname(__DIR__) . '/bootstrap.php';
require_once dirname(__DIR__) . '/middleware/verify_token.php';
$user = requireApiUser();
if (($user['role'] ?? '') !== 'student') apiJson(['success' => false, 'message' => 'Student access required.'], 403);
$student = dbFetchOne('SELECT student_id, student_number FROM students WHERE user_id = ?', [(int)$user['sub']]);
if (!$student) apiJson(['success' => false, 'message' => 'Student profile not found.'], 404);
$studentId = (int)$student['student_id'];

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
	$reports = dbFetchAll(
		"SELECT r.report_id, r.title, r.report_type, r.status, r.submission_date, r.admin_remarks,
				i.title AS internship_title, e.company_name
		 FROM internship_reports r JOIN internships i ON r.internship_id = i.internship_id
		 JOIN employers e ON i.employer_id = e.employer_id
		 WHERE r.student_id = ? ORDER BY r.submission_date DESC",
		[$studentId]
	);
	$internships = dbFetchAll(
		"SELECT i.internship_id, i.title, i.status, e.company_name
		 FROM internships i JOIN employers e ON i.employer_id = e.employer_id
		 WHERE i.student_id = ? AND i.status IN ('in_progress','active','approved') AND i.is_deleted = 0 ORDER BY i.start_date",
		[$studentId]
	);
	foreach ($reports as &$report) {
		$report['versions'] = dbFetchAll(
			'SELECT version_id, original_name, change_note, created_at
			 FROM student_report_versions WHERE report_id = ? AND student_id = ? ORDER BY created_at DESC',
			[(int)$report['report_id'], $studentId]
		);
	}
	unset($report);
	apiJson(['success' => true, 'reports' => $reports, 'internships' => $internships]);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') apiJson(['success' => false, 'message' => 'POST is required.'], 405);
$body = apiRequestBody();
if (($body['action'] ?? '') === 'replace') {
	$reportId = (int)($body['report_id'] ?? 0);
	$report = dbFetchOne(
		'SELECT report_id, student_id, file_path FROM internship_reports WHERE report_id = ? AND student_id = ?',
		[$reportId, $studentId]
	);
	if (!$report) apiJson(['success' => false, 'message' => 'Report not found.'], 404);
	if (!isset($_FILES['report_file']) || $_FILES['report_file']['error'] !== UPLOAD_ERR_OK) {
		apiJson(['success' => false, 'message' => 'Choose the revised report file.'], 422);
	}
	$upload = uploadFile($_FILES['report_file'], REPORT_UPLOAD_PATH, 'report_revision_' . ($student['student_number'] ?: $studentId));
	if (empty($upload['success'])) apiJson(['success' => false, 'message' => implode(' ', $upload['errors'] ?? ['File upload failed.'])], 422);
	try {
		dbBeginTransaction();
		dbInsert('student_report_versions', [
			'report_id' => $reportId,
			'student_id' => $studentId,
			'file_path' => $upload['filename'],
			'original_name' => basename((string)($_FILES['report_file']['name'] ?? $upload['filename'])),
			'change_note' => trim((string)($body['change_note'] ?? 'Revised report upload')),
			'created_at' => date('Y-m-d H:i:s'),
		]);
		dbUpdate('internship_reports', ['file_path' => $upload['filename'], 'status' => 'submitted', 'submission_date' => date('Y-m-d H:i:s')], 'report_id = ? AND student_id = ?', [$reportId, $studentId]);
		dbCommit();
		logAction((int)$user['sub'], 'revised_report', 'report', $reportId, 'Submitted a revised report version');
		apiJson(['success' => true, 'message' => 'Revised report submitted.', 'report_id' => $reportId]);
	} catch (Throwable $error) {
		dbRollback();
		if (!empty($upload['path']) && is_file($upload['path'])) @unlink($upload['path']);
		apiJson(['success' => false, 'message' => 'Revised report could not be saved.'], 500);
	}
}
$internshipId = (int)($_POST['internship_id'] ?? 0);
$title = trim($_POST['title'] ?? '');
$reportType = $_POST['report_type'] ?? '';
if (mb_strlen($title) < 5) apiJson(['success' => false, 'message' => 'Report title must be at least 5 characters.'], 422);
if (!in_array($reportType, ['mid', 'final', 'other'], true)) apiJson(['success' => false, 'message' => 'Select a valid report type.'], 422);
if (!dbFetchOne("SELECT internship_id FROM internships WHERE internship_id = ? AND student_id = ? AND status IN ('in_progress','active','approved') AND is_deleted = 0", [$internshipId, $studentId])) apiJson(['success' => false, 'message' => 'Select one of your active internships.'], 422);
if (!isset($_FILES['report_file']) || $_FILES['report_file']['error'] !== UPLOAD_ERR_OK) apiJson(['success' => false, 'message' => 'Choose a report file to upload.'], 422);
$upload = uploadFile($_FILES['report_file'], REPORT_UPLOAD_PATH, 'report_' . ($student['student_number'] ?: $studentId));
if (empty($upload['success'])) apiJson(['success' => false, 'message' => implode(' ', $upload['errors'] ?? ['File upload failed.'])], 422);
try {
	db()->beginTransaction();
	$reportId = dbInsert('internship_reports', ['internship_id' => $internshipId, 'student_id' => $studentId, 'title' => $title, 'report_type' => $reportType, 'file_path' => $upload['filename'], 'submission_date' => date('Y-m-d H:i:s'), 'status' => 'submitted']);
	logAction((int)$user['sub'], 'submitted_report', 'report', $reportId, "Submitted mobile report: {$title}");
	db()->commit();
	if (function_exists('notifyReportSubmitted')) notifyReportSubmitted($reportId, $studentId);
	apiJson(['success' => true, 'message' => 'Report submitted for review.', 'report_id' => (int)$reportId], 201);
} catch (Throwable $error) {
	if (db()->getConnection()->inTransaction()) db()->rollBack();
	if (!empty($upload['path']) && file_exists($upload['path'])) @unlink($upload['path']);
	error_log('Mobile report submission failed: ' . $error->getMessage());
	apiJson(['success' => false, 'message' => 'Report could not be submitted.'], 500);
}
