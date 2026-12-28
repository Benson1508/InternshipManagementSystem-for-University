<?php
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/middleware/verify_token.php';
require_once dirname(__DIR__) . '/includes/internship_marks.php';
require_once dirname(__DIR__) . '/includes/evaluation_form_templates.php';

$user = requireApiUser();
if (!internshipMarksSchemaReady()) {
    apiJson(['success' => false, 'message' => 'Import the internship marks SQL files in database/ before using marks.'], 503);
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    apiJson(['success' => false, 'message' => 'Method not allowed.'], 405);
}
$isFacultyAdminSupervisor = ($user['role'] ?? '') === 'supervisor'
    && ($user['admin_scope'] ?? null) === 'faculty'
    && !empty($user['is_admin']);
$isMainAdmin = ($user['role'] ?? '') === 'admin'
    && ($user['admin_scope'] ?? null) === 'main'
    && !empty($user['is_admin']);
if (!in_array($user['role'] ?? '', ['supervisor', 'employer', 'admin'], true)
    || (!empty($user['is_admin']) && !$isFacultyAdminSupervisor && !$isMainAdmin)
    || (($user['role'] ?? '') === 'admin' && !$isMainAdmin)) {
    apiJson(['success' => false, 'message' => 'An active supervisor, employer, or main-administrator lecturer account is required.'], 403);
}

$body = apiRequestBody();
$studentId = filter_var($body['student_id'] ?? null, FILTER_VALIDATE_INT);
$stage = is_string($body['stage'] ?? null) ? $body['stage'] : '';
if (!$studentId || $studentId <= 0) {
    apiJson(['success' => false, 'message' => 'A valid student_id is required.'], 422);
}

$formRevision = null;
if ($stage === 'presentation') {
    if (!evaluationFormTemplatesSchemaReady()) {
        apiJson(['success' => false, 'message' => 'Evaluation form templates are not initialized. Import the evaluation form template SQL migrations.'], 503);
    }
    $facultyId = dbFetchValue(
        'SELECT faculty_id FROM students WHERE student_id = ?',
        [(int)$studentId]
    );
    $formRevision = evaluationFormGetPublished(
        'presentation',
        $facultyId !== null ? (int)$facultyId : null
    );
    if (array_key_exists('form_template_id', $body)) {
        $submittedTemplateId = is_scalar($body['form_template_id'])
            ? (string)$body['form_template_id']
            : ($body['form_template_id'] === null ? '' : null);
        $expectedTemplateId = $formRevision['id'] === null ? '' : (string)$formRevision['id'];
        if ($submittedTemplateId !== $expectedTemplateId) {
            apiJson(['success' => false, 'message' => 'The scoresheet changed. Reload the form before submitting.'], 409);
        }
    }
}

try {
    internshipMarksSubmitScore(
        (int)$studentId,
        (int)$user['sub'],
        (string)$user['role'],
        $stage,
        $stage === 'presentation' ? ($body['criteria'] ?? null) : ($body['score'] ?? null),
        $formRevision['id'] ?? null,
        $formRevision['template'] ?? null
    );
    apiJson(['success' => true, 'message' => 'Score submitted and locked.']);
} catch (InvalidArgumentException $exception) {
    apiJson(['success' => false, 'message' => $exception->getMessage()], 422);
} catch (InternshipMarksException $exception) {
    apiJson(['success' => false, 'message' => $exception->getMessage()], 409);
}
