<?php
require_once dirname(__DIR__) . '/bootstrap.php';
require_once dirname(__DIR__) . '/middleware/verify_token.php';
require_once dirname(__DIR__, 2) . '/includes/industry_assessment.php';
require_once dirname(__DIR__, 2) . '/includes/university_evaluations.php';
require_once dirname(__DIR__, 2) . '/includes/internship_marks.php';
require_once dirname(__DIR__, 2) . '/includes/evaluation_form_templates.php';

$admin = requireApiUser();
$isMainAdmin = !empty($admin['is_admin']) && ($admin['admin_scope'] ?? null) === 'main';
$isFacultyAdmin = !empty($admin['is_admin']) && ($admin['admin_scope'] ?? null) === 'faculty';
if (!$isMainAdmin && !$isFacultyAdmin) {
    apiJson(['success' => false, 'message' => 'Administrator access required.'], 403);
}
if (!evaluationFormTemplatesSchemaReady()) {
    apiJson(['success' => false, 'message' => 'Evaluation form templates are not initialized. Import the evaluation form template SQL migrations.'], 503);
}

$resolveScope = static function ($rawScope) use ($isMainAdmin, $isFacultyAdmin, $admin) {
    if ($isFacultyAdmin) {
        return (int)$admin['faculty_id'];
    }
    if (!is_scalar($rawScope)) {
        apiJson(['success' => false, 'message' => 'Choose a valid faculty scope.'], 422);
    }
    $scope = filter_var((string)$rawScope, FILTER_VALIDATE_INT);
    if ($scope === false || $scope < 0) {
        apiJson(['success' => false, 'message' => 'Choose a valid faculty scope.'], 422);
    }
    if ($scope > 0 && !dbFetchOne('SELECT faculty_id FROM faculties WHERE faculty_id = ?', [(int)$scope])) {
        apiJson(['success' => false, 'message' => 'Choose an existing faculty.'], 422);
    }
    return (int)$scope;
};

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $types = evaluationFormTypes();
    $rawType = $_GET['form_type'] ?? 'employer';
    $formType = is_string($rawType) && array_key_exists($rawType, $types) ? $rawType : null;
    if ($formType === null) {
        apiJson(['success' => false, 'message' => 'Choose a valid evaluation form.'], 422);
    }
    $scopeFacultyId = $resolveScope($_GET['scope_faculty_id'] ?? '0');
    try {
        $revision = evaluationFormGetPublished($formType, $scopeFacultyId > 0 ? $scopeFacultyId : null);
        apiJson([
            'success' => true,
            'form_type' => $formType,
            'form_label' => $types[$formType],
            'scope_faculty_id' => $scopeFacultyId,
            'published_scope_faculty_id' => (int)$revision['scope_faculty_id'],
            'form_template_id' => $revision['id'],
            'version' => (int)$revision['version'],
            'template' => $revision['template'],
            'admin_scope' => $admin['admin_scope'],
            'faculties' => $isMainAdmin
                ? dbFetchAll('SELECT faculty_id, faculty_name FROM faculties ORDER BY faculty_name')
                : [],
        ]);
    } catch (Throwable $error) {
        error_log('Unable to load evaluation form template from mobile: ' . $error->getMessage());
        apiJson(['success' => false, 'message' => 'The evaluation form template could not be loaded.'], 500);
    }
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    apiJson(['success' => false, 'message' => 'GET or POST is required.'], 405);
}

$body = apiRequestBody();
$types = evaluationFormTypes();
$formType = is_string($body['form_type'] ?? null) && array_key_exists($body['form_type'], $types)
    ? $body['form_type']
    : null;
if ($formType === null) {
    apiJson(['success' => false, 'message' => 'Choose a valid evaluation form.'], 422);
}
$scopeFacultyId = $resolveScope($body['scope_faculty_id'] ?? '0');

try {
    dbBeginTransaction();
    $published = evaluationFormPublish(
        $formType,
        $scopeFacultyId,
        $body['template'] ?? null,
        (int)$admin['sub']
    );
    logAction(
        (int)$admin['sub'],
        'published_evaluation_form_template',
        'evaluation_form_template',
        $published['id'],
        'Published ' . $types[$formType] . ' version ' . $published['version'] .
            ($scopeFacultyId > 0 ? ' for faculty ID ' . $scopeFacultyId : ' globally')
    );
    if (!dbCommit()) {
        throw new RuntimeException('The published form revision could not be committed.');
    }
    apiJson([
        'success' => true,
        'message' => $types[$formType] . ' version ' . $published['version'] . ' published for future evaluations.',
        'form_template_id' => $published['id'],
        'version' => $published['version'],
        'template' => $published['template'],
    ]);
} catch (InvalidArgumentException $error) {
    if (db()->getConnection()->inTransaction()) {
        dbRollback();
    }
    apiJson(['success' => false, 'message' => $error->getMessage()], 422);
} catch (Throwable $error) {
    if (db()->getConnection()->inTransaction()) {
        dbRollback();
    }
    error_log('Unable to publish evaluation form template from mobile: ' . $error->getMessage());
    apiJson(['success' => false, 'message' => 'The form revision could not be published. Please try again.'], 500);
}
