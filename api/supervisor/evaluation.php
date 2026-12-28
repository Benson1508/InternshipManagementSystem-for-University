<?php
require_once dirname(__DIR__) . '/bootstrap.php';
require_once dirname(__DIR__) . '/middleware/verify_token.php';
require_once dirname(__DIR__, 2) . '/includes/university_evaluations.php';
require_once dirname(__DIR__, 2) . '/includes/evaluation_form_templates.php';
require_once dirname(__DIR__, 2) . '/includes/internship_marks.php';

$user = requireApiUser();
if (($user['role'] ?? '') !== 'supervisor') {
    apiJson(['success' => false, 'message' => 'University supervisor access required.'], 403);
}
if (!universityEvaluationTableExists() || !evaluationFormTemplatesSchemaReady()) {
    apiJson(['success' => false, 'message' => 'University supervisor evaluations are not initialized. Import the required evaluation SQL migrations.'], 503);
}

$supervisor = dbFetchOne(
    "SELECT supervisor_id, full_name, title, phone
     FROM university_supervisors
     WHERE user_id = ? AND status = 'active'",
    [(int)$user['sub']]
);
if (!$supervisor) {
    apiJson(['success' => false, 'message' => 'Active supervisor profile not found.'], 404);
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if (!in_array($method, ['GET', 'POST'], true)) {
    apiJson(['success' => false, 'message' => 'GET or POST is required.'], 405);
}
$source = $method === 'POST' ? apiRequestBody() : $_GET;
$rawInternshipId = $source['internship_id'] ?? null;
$rawSupervisionNumber = $source['supervision_number'] ?? null;
$internshipId = is_scalar($rawInternshipId) ? filter_var((string)$rawInternshipId, FILTER_VALIDATE_INT) : false;
$supervisionNumber = is_scalar($rawSupervisionNumber) ? filter_var((string)$rawSupervisionNumber, FILTER_VALIDATE_INT) : false;
if (!$internshipId || $internshipId <= 0 || !in_array($supervisionNumber, [1, 2], true)) {
    apiJson(['success' => false, 'message' => 'A valid internship_id and supervision_number (1 or 2) are required.'], 422);
}

$assignment = dbFetchOne(
    "SELECT sa.assignment_id, i.internship_id, s.student_id, s.full_name AS student_name,
            s.student_number, s.registration_number, s.course, s.faculty_id,
            f.faculty_name, e.company_name, i.title AS internship_title, i.location
     FROM supervisor_assignments sa
     JOIN internships i ON i.internship_id = sa.internship_id
     JOIN students s ON s.student_id = i.student_id
     LEFT JOIN faculties f ON f.faculty_id = s.faculty_id
     JOIN employers e ON e.employer_id = i.employer_id
     WHERE sa.supervisor_id = ? AND sa.status = 'active'
       AND i.internship_id = ? AND i.is_deleted = 0",
    [(int)$supervisor['supervisor_id'], (int)$internshipId]
);
if (!$assignment) {
    apiJson(['success' => false, 'message' => 'This internship is not currently assigned to you.'], 404);
}

$existing = dbFetchOne(
    'SELECT * FROM university_supervisor_evaluations
     WHERE internship_id = ? AND supervisor_id = ? AND supervision_number = ?',
    [(int)$internshipId, (int)$supervisor['supervisor_id'], (int)$supervisionNumber]
);
$courseworkMarksReady = internshipMarksSchemaReady();
$courseworkMark = $courseworkMarksReady
    ? internshipMarksGetCourseworkMark((int)$assignment['student_id'], (int)$user['sub'])
    : null;
$courseworkScoreLocked = $courseworkMark && (int)$courseworkMark['locked'] === 1;
$formRevision = $existing
    ? evaluationFormGetById('university_supervisor', $existing['form_template_id'])
    : evaluationFormGetPublished('university_supervisor', (int)$assignment['faculty_id']);
$criteria = universityEvaluationCriteria($formRevision['template']);
$responses = [];
if ($existing && !empty($existing['form_responses_json'])) {
    $decoded = json_decode((string)$existing['form_responses_json'], true);
    if (!is_array($decoded)) {
        throw new RuntimeException('The saved evaluation responses are invalid.');
    }
    $responses = $decoded;
} elseif ($existing) {
    foreach (universityEvaluationCriteria() as $legacyCriterion) {
        $responses[$legacyCriterion['key']] = [
            'score' => (int)$existing[$legacyCriterion['score_column']],
            'remark' => $existing[$legacyCriterion['remark_column']],
        ];
    }
}

if ($method === 'GET') {
    $normalisedResponses = [];
    foreach ($criteria as $criterion) {
        $response = $responses[$criterion['id']] ?? [];
        $normalisedResponses[$criterion['id']] = [
            'score' => is_scalar($response['score'] ?? null) ? (string)$response['score'] : '',
            'remark' => is_string($response['remark'] ?? null) ? $response['remark'] : '',
        ];
    }
    apiJson([
        'success' => true,
        'assignment' => [
            'internship_id' => (int)$assignment['internship_id'],
            'student_id' => (int)$assignment['student_id'],
            'student_name' => $assignment['student_name'],
            'student_number' => $assignment['student_number'],
            'registration_number' => $assignment['registration_number'],
            'course' => $assignment['course'],
            'faculty_name' => $assignment['faculty_name'],
            'company_name' => $assignment['company_name'],
            'internship_title' => $assignment['internship_title'],
            'location' => $assignment['location'],
        ],
        'supervisor' => [
            'full_name' => trim(($supervisor['title'] ?? '') . ' ' . $supervisor['full_name']),
            'phone' => $supervisor['phone'],
        ],
        'supervision_number' => (int)$supervisionNumber,
        'supervision_label' => (int)$supervisionNumber === 1 ? 'First supervision' : 'Second supervision',
        'form_template_id' => $formRevision['id'],
        'form' => $formRevision['template'],
        'evaluation' => $existing ? [
            'evaluation_id' => (int)$existing['evaluation_id'],
            'status' => $existing['status'],
            'review_reason' => $existing['review_reason'],
            'general_remarks' => $existing['general_remarks'],
            'responses' => $normalisedResponses,
        ] : null,
        'can_submit' => (!$existing || in_array($existing['status'], ['draft', 'rejected'], true))
            && !$courseworkScoreLocked,
    ]);
}

if ($existing && !in_array($existing['status'], ['draft', 'rejected'], true)) {
    apiJson(['success' => false, 'message' => 'This evaluation has already been submitted for review and cannot be changed.'], 409);
}
if ($courseworkScoreLocked) {
    apiJson(['success' => false, 'message' => 'Coursework marks have been submitted and are locked; this evaluation cannot be changed.'], 409);
}

$rawTemplateId = $source['form_template_id'] ?? '';
$postedTemplateId = is_scalar($rawTemplateId) ? (string)$rawTemplateId : null;
$expectedTemplateId = $formRevision['id'] === null ? '' : (string)$formRevision['id'];
if ($postedTemplateId !== $expectedTemplateId) {
    apiJson(['success' => false, 'message' => 'The evaluation form changed. Reload the form before saving.'], 409);
}

$errors = [];
try {
    $submittedScores = evaluationFormValidateScores($formRevision['template'], $source['scores'] ?? null);
} catch (InvalidArgumentException $error) {
    $submittedScores = [];
    $errors[] = $error->getMessage();
}
$rawRemarks = is_array($source['remarks'] ?? null) ? $source['remarks'] : [];
$submittedRemarks = [];
foreach ($criteria as $criterion) {
    $rawRemark = $rawRemarks[$criterion['id']] ?? '';
    $remark = is_string($rawRemark) ? trim($rawRemark) : '';
    $remarkLength = function_exists('mb_strlen') ? mb_strlen($remark, 'UTF-8') : strlen($remark);
    if (!is_string($rawRemark) || $remarkLength > 1000) {
        $errors[] = 'Remarks for ' . $criterion['label'] . ' must be 1,000 characters or fewer.';
    } else {
        $submittedRemarks[$criterion['id']] = $remark !== '' ? $remark : null;
    }
}
$rawGeneralRemarks = $source['general_remarks'] ?? '';
$generalRemarks = is_string($rawGeneralRemarks) ? trim($rawGeneralRemarks) : '';
$generalRemarksLength = function_exists('mb_strlen')
    ? mb_strlen($generalRemarks, 'UTF-8')
    : strlen($generalRemarks);
if (!is_string($rawGeneralRemarks) || $generalRemarksLength > 3000) {
    $errors[] = 'General remarks must be 3,000 characters or fewer.';
}
if ($errors) {
    apiJson(['success' => false, 'message' => 'Evaluation validation failed.', 'errors' => $errors], 422);
}

$submitted = [];
$savedResponses = [];
foreach ($criteria as $criterion) {
    $id = $criterion['id'];
    $savedResponses[$id] = [
        'score' => $submittedScores[$id],
        'remark' => $submittedRemarks[$id],
    ];
}
foreach (universityEvaluationCriteria() as $legacyCriterion) {
    $id = $legacyCriterion['key'];
    $submitted[$legacyCriterion['score_column']] = (int)round((float)($submittedScores[$id] ?? 0));
    $submitted[$legacyCriterion['remark_column']] = $submittedRemarks[$id] ?? null;
}
$submitted['general_remarks'] = $generalRemarks !== '' ? $generalRemarks : null;
$submitted['form_template_id'] = $formRevision['id'];
$submitted['form_responses_json'] = json_encode($savedResponses, JSON_THROW_ON_ERROR);
$submitted['form_total_score'] = evaluationFormScoresTotal($submittedScores);
$courseworkDraftSaved = false;

try {
    dbBeginTransaction();
    $lockedStudent = dbFetchOne(
        'SELECT student_id FROM students WHERE student_id = ? FOR UPDATE',
        [(int)$assignment['student_id']]
    );
    if (!$lockedStudent) {
        throw new DomainException('This student is no longer available.');
    }
    $lockedCourseworkMark = $courseworkMarksReady
        ? internshipMarksGetCourseworkMark((int)$assignment['student_id'], (int)$user['sub'], true)
        : null;
    if ($lockedCourseworkMark && (int)$lockedCourseworkMark['locked'] === 1) {
        throw new DomainException('Coursework marks have been submitted and are locked; this evaluation cannot be changed.');
    }

    $lockedAssignment = dbFetchOne(
        "SELECT sa.assignment_id, i.internship_id
         FROM supervisor_assignments sa
         JOIN internships i ON i.internship_id = sa.internship_id
         WHERE sa.supervisor_id = ? AND sa.status = 'active'
           AND i.internship_id = ? AND i.is_deleted = 0 FOR UPDATE",
        [(int)$supervisor['supervisor_id'], (int)$internshipId]
    );
    if (!$lockedAssignment) {
        throw new DomainException('This internship is no longer assigned to you.');
    }
    $lockedEvaluation = dbFetchOne(
        'SELECT evaluation_id, status FROM university_supervisor_evaluations
         WHERE internship_id = ? AND supervisor_id = ? AND supervision_number = ? FOR UPDATE',
        [(int)$internshipId, (int)$supervisor['supervisor_id'], (int)$supervisionNumber]
    );
    if ($existing) {
        if (!$lockedEvaluation
            || (int)$lockedEvaluation['evaluation_id'] !== (int)$existing['evaluation_id']
            || !in_array($lockedEvaluation['status'], ['draft', 'rejected'], true)) {
            throw new DomainException('This evaluation can no longer be saved.');
        }
        $columns = [];
        $params = [];
        foreach ($submitted as $column => $value) {
            $columns[] = $column . ' = ?';
            $params[] = $value;
        }
        $columns[] = "status = 'draft'";
        $columns[] = 'submitted_at = ?';
        $params[] = date('Y-m-d H:i:s');
        $columns[] = 'reviewed_by = NULL';
        $columns[] = 'reviewed_at = NULL';
        $columns[] = 'review_reason = NULL';
        $params[] = (int)$existing['evaluation_id'];
        $params[] = (int)$supervisor['supervisor_id'];
        $statement = dbExecute(
            'UPDATE university_supervisor_evaluations SET ' . implode(', ', $columns) .
            " WHERE evaluation_id = ? AND supervisor_id = ? AND status IN ('draft', 'rejected')",
            $params
        );
        if ($statement->rowCount() !== 1 && !dbFetchOne(
            "SELECT evaluation_id FROM university_supervisor_evaluations
             WHERE evaluation_id = ? AND supervisor_id = ? AND status = 'draft'",
            [(int)$existing['evaluation_id'], (int)$supervisor['supervisor_id']]
        )) {
            throw new RuntimeException('The evaluation draft could not be saved.');
        }
        $evaluationId = (int)$existing['evaluation_id'];
    } else {
        if ($lockedEvaluation) {
            throw new DomainException('An evaluation already exists for this supervision round.');
        }
        $submitted['internship_id'] = (int)$internshipId;
        $submitted['student_id'] = (int)$assignment['student_id'];
        $submitted['supervisor_id'] = (int)$supervisor['supervisor_id'];
        $submitted['supervision_number'] = (int)$supervisionNumber;
        $submitted['faculty_id'] = (int)$assignment['faculty_id'];
        $submitted['status'] = 'draft';
        $submitted['submitted_at'] = date('Y-m-d H:i:s');
        $evaluationId = (int)dbInsert('university_supervisor_evaluations', $submitted);
        if ($evaluationId <= 0) {
            throw new RuntimeException('The evaluation could not be saved.');
        }
    }
    if ($courseworkMarksReady) {
        internshipMarksSaveCourseworkDraft(
            (int)$assignment['student_id'],
            (int)$user['sub'],
            'supervisor',
            $submitted['form_total_score']
        );
        $courseworkDraftSaved = true;
    }
    logAction(
        (int)$user['sub'],
        'saved_university_supervisor_evaluation',
        'university_supervisor_evaluation',
        $evaluationId,
        'Saved supervision evaluation draft for ' . $assignment['student_name']
    );
    if (!dbCommit()) {
        throw new RuntimeException('The evaluation could not be committed.');
    }
    apiJson([
        'success' => true,
        'message' => $courseworkDraftSaved
            ? 'Evaluation saved. Its score is ready to submit from Coursework Marks.'
            : 'Evaluation saved. Coursework Marks are not initialized, so its score was not added there.',
        'evaluation_id' => $evaluationId,
        'status' => 'draft',
    ]);
} catch (DomainException $error) {
    if (db()->getConnection()->inTransaction()) {
        dbRollback();
    }
    apiJson(['success' => false, 'message' => $error->getMessage()], 409);
} catch (Throwable $error) {
    if (db()->getConnection()->inTransaction()) {
        dbRollback();
    }
    error_log('Unable to submit university supervisor evaluation from mobile: ' . $error->getMessage());
    apiJson(['success' => false, 'message' => 'The evaluation could not be saved. Please try again.'], 500);
}
