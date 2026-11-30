<?php
require_once dirname(__DIR__) . '/bootstrap.php';
require_once dirname(__DIR__) . '/middleware/verify_token.php';
require_once dirname(__DIR__, 2) . '/includes/weekly_logbook.php';

$admin = requireApiUser();
if (empty($admin['is_admin'])) apiJson(['success' => false, 'message' => 'Administrator access required.'], 403);
if (($admin['admin_scope'] ?? null) !== 'faculty' || (int)($admin['faculty_id'] ?? 0) <= 0) {
    apiJson(['success' => false, 'message' => 'The faculty logbook format is available to faculty administrators only.'], 403);
}

$facultyId = (int)$admin['faculty_id'];
$faculty = dbFetchOne('SELECT faculty_name FROM faculties WHERE faculty_id = ?', [$facultyId]);
if (!$faculty) apiJson(['success' => false, 'message' => 'Your assigned faculty could not be found.'], 404);

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    try {
        apiJson([
            'success' => true,
            'faculty_name' => $faculty['faculty_name'],
            'sections' => getFacultyWeeklyLogbookSections($facultyId),
        ]);
    } catch (Throwable $error) {
        error_log('Unable to load faculty logbook format from mobile: ' . $error->getMessage());
        apiJson(['success' => false, 'message' => 'The faculty logbook format could not be loaded.'], 500);
    }
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') apiJson(['success' => false, 'message' => 'GET or POST is required.'], 405);
$body = apiRequestBody();
$sections = normalizeWeeklyLogbookSections($body['sections'] ?? null);
if ($sections === null) {
    apiJson(['success' => false, 'message' => 'Use 1–10 sections, 1–20 questions per section, and no more than 60 questions total. Headings and questions cannot be blank.'], 422);
}

try {
    $templateJson = json_encode($sections, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    dbExecute(
        'INSERT INTO faculty_logbook_templates (faculty_id, template_json, updated_by)
         VALUES (?, ?, ?)
         ON DUPLICATE KEY UPDATE template_json = VALUES(template_json),
                                 updated_by = VALUES(updated_by),
                                 updated_at = CURRENT_TIMESTAMP',
        [$facultyId, $templateJson, (int)$admin['sub']]
    );
    logAction((int)$admin['sub'], 'updated_logbook_template', 'faculty', $facultyId, 'Updated the weekly logbook format for ' . $faculty['faculty_name']);
    apiJson(['success' => true, 'message' => 'Faculty logbook format saved.', 'sections' => $sections]);
} catch (Throwable $error) {
    error_log('Unable to save faculty logbook format from mobile: ' . $error->getMessage());
    apiJson(['success' => false, 'message' => 'The faculty logbook format could not be saved.'], 500);
}
