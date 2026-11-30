<?php
require_once dirname(__DIR__) . '/bootstrap.php';
require_once dirname(__DIR__) . '/middleware/verify_token.php';
require_once dirname(__DIR__, 2) . '/includes/industry_assessment.php';

$user = requireApiUser();
if (($user['role'] ?? '') !== 'employer') {
	apiJson(['success' => false, 'message' => 'Employer access required.'], 403);
}

$employer = dbFetchOne(
	'SELECT employer_id FROM employers WHERE user_id = ?',
	[(int)$user['sub']]
);
if (!$employer) apiJson(['success' => false, 'message' => 'Employer profile not found.'], 404);
$employerId = (int)$employer['employer_id'];
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'GET') {
	$internships = dbFetchAll(
		"SELECT i.internship_id, i.student_id, i.title AS internship_title,
				i.status AS internship_status, i.start_date, i.end_date,
				s.full_name AS student_name, s.student_number, s.course
		 FROM internships i JOIN students s ON s.student_id = i.student_id
		 WHERE i.employer_id = ? AND i.is_deleted = 0 AND i.status <> 'completed'
		   AND NOT EXISTS (SELECT 1 FROM evaluations e WHERE e.internship_id = i.internship_id)
		 ORDER BY s.full_name",
		[$employerId]
	);
	apiJson(['success' => true, 'eligible_internships' => $internships]);
}

if ($method !== 'POST') {
	apiJson(['success' => false, 'message' => 'Method not allowed.'], 405);
}

$body = apiRequestBody();
$internshipIdValue = $body['internship_id'] ?? null;
$studentIdValue = $body['student_id'] ?? null;
$internshipId = is_scalar($internshipIdValue) ? filter_var($internshipIdValue, FILTER_VALIDATE_INT) : false;
$studentId = is_scalar($studentIdValue) ? filter_var($studentIdValue, FILTER_VALIDATE_INT) : false;
$evaluationDate = is_scalar($body['evaluation_date'] ?? null) ? trim((string)$body['evaluation_date']) : '';
$supervisorName = is_scalar($body['supervisor_name'] ?? null) ? trim((string)$body['supervisor_name']) : '';
$supervisorSignature = is_scalar($body['supervisor_signature'] ?? null) ? trim((string)$body['supervisor_signature']) : '';
$submittedAssessment = $body['assessment_scores'] ?? null;
$assessmentScores = [];
$errors = [];

if (!$internshipId || !$studentId) $errors[] = 'A valid internship_id and student_id are required.';
if (!validateDate($evaluationDate)) $errors[] = 'A valid evaluation_date in YYYY-MM-DD format is required.';
if ($supervisorName === '') $errors[] = 'Supervisor name is required.';
$signatureLength = function_exists('mb_strlen') ? mb_strlen($supervisorSignature, 'UTF-8') : strlen($supervisorSignature);
if ($supervisorSignature === '' || $signatureLength > 255) $errors[] = 'Supervisor signature or stamp details are required (maximum 255 characters).';
if (!is_array($submittedAssessment)) {
	$errors[] = 'Assessment scores are required.';
} else {
	foreach (industryAssessmentObjectives() as $criterion => $label) {
		if (!array_key_exists($criterion, $submittedAssessment)) {
			$errors[] = $label . ' must be rated 1 to 4 or marked not tested.';
			continue;
		}
		$scoreValue = $submittedAssessment[$criterion];
		if ($scoreValue === 'not_tested') {
			$assessmentScores[$criterion] = null;
		} elseif (is_scalar($scoreValue) && filter_var($scoreValue, FILTER_VALIDATE_INT) !== false && (int)$scoreValue >= 1 && (int)$scoreValue <= 4) {
			$assessmentScores[$criterion] = (int)$scoreValue;
		} else {
			$errors[] = $label . ' must be rated 1 to 4 or marked not tested.';
		}
	}
}
if (count($assessmentScores) !== count(industryAssessmentObjectives())) {
	foreach (industryAssessmentObjectives() as $criterion => $label) {
		if (!array_key_exists($criterion, $assessmentScores)) {
			$errors[] = $label . ' must be rated 1 to 4 or marked not tested.';
		}
	}
}
if ($errors) apiJson(['success' => false, 'message' => 'Assessment validation failed.', 'errors' => $errors], 422);

$evaluationId = null;
try {
	dbBeginTransaction();

	$internship = dbFetchOne(
		"SELECT internship_id FROM internships
		 WHERE internship_id = ? AND student_id = ? AND employer_id = ?
		   AND is_deleted = 0 AND status <> 'completed' FOR UPDATE",
		[$internshipId, $studentId, $employerId]
	);
	if (!$internship) {
		dbRollback();
		apiJson(['success' => false, 'message' => 'Active internship assignment not found.'], 404);
	}

	$existing = dbFetchOne('SELECT evaluation_id FROM evaluations WHERE internship_id = ?', [$internshipId]);
	if ($existing) {
		dbRollback();
		apiJson(['success' => false, 'message' => 'An evaluation has already been submitted for this internship.'], 409);
	}

	$legacyScores = industryAssessmentLegacyScores($assessmentScores);
	$evaluationId = dbInsert('evaluations', [
		'internship_id' => (int)$internshipId,
		'employer_id' => $employerId,
		'student_id' => (int)$studentId,
		'evaluation_date' => $evaluationDate,
		'supervisor_name' => $supervisorName,
		'supervisor_title' => 'Industry Supervisor',
		'supervisor_signature' => $supervisorSignature,
		'assessment_scores' => json_encode($assessmentScores, JSON_THROW_ON_ERROR),
		'score_performance' => $legacyScores['score_performance'],
		'score_communication' => $legacyScores['score_communication'],
		'score_initiative' => $legacyScores['score_initiative'],
		'score_teamwork' => $legacyScores['score_teamwork'],
		'score_professionalism' => $legacyScores['score_professionalism'],
		'comments' => '',
		'attachment_path' => null,
		'status' => 'pending',
		'submitted_at' => date('Y-m-d H:i:s'),
	]);
	if (!$evaluationId) {
		throw new RuntimeException('The assessment could not be saved.');
	}
	logAction((int)$user['sub'], 'submitted_evaluation', 'evaluation', $evaluationId, "Submitted industry assessment for student ID: {$studentId}");
	if (!dbCommit()) {
		throw new RuntimeException('The assessment could not be committed.');
	}
} catch (Throwable $exception) {
	if (db()->getConnection()->inTransaction()) dbRollback();
	error_log('API industry assessment submission failed: ' . $exception->getMessage());
	apiJson(['success' => false, 'message' => 'Could not submit assessment. Please try again.'], 500);
}

require_once dirname(__DIR__, 2) . '/includes/notify.php';
if (function_exists('notifyEvaluationSubmitted')) {
	notifyEvaluationSubmitted((int)$evaluationId, (int)$studentId, $employerId);
}
apiJson([
	'success' => true,
	'message' => 'Assessment submitted successfully and is pending review.',
	'evaluation_id' => (int)$evaluationId,
	'status' => 'pending',
]);
