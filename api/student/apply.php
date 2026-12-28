<?php
require_once dirname(__DIR__) . '/bootstrap.php';
require_once dirname(__DIR__) . '/middleware/verify_token.php';
$user = requireApiUser();
if (($user['role'] ?? '') !== 'student') apiJson(['success' => false, 'message' => 'Student access required.'], 403);
if ($_SERVER['REQUEST_METHOD'] !== 'POST') apiJson(['success' => false, 'message' => 'POST is required.'], 405);
$student = dbFetchOne('SELECT student_id, full_name, student_number FROM students WHERE user_id = ?', [(int)$user['sub']]);
if (!$student) apiJson(['success' => false, 'message' => 'Student profile not found.'], 404);
$body = $_POST;
$opportunityId = (int)($body['opportunity_id'] ?? 0);
$coverNote = trim($body['cover_note'] ?? '');
$opportunity = dbFetchOne(
    "SELECT o.*, e.company_name FROM internship_opportunities o JOIN employers e ON o.employer_id = e.employer_id WHERE o.opportunity_id = ? AND o.status = 'open' AND (o.application_deadline IS NULL OR o.application_deadline >= CURDATE())",
    [$opportunityId]
);
if (!$opportunity) apiJson(['success' => false, 'message' => 'Opportunity is unavailable.'], 404);
if (mb_strlen($coverNote) > 3000) apiJson(['success' => false, 'message' => 'Cover note must be 3000 characters or fewer.'], 422);
if (dbFetchOne("SELECT internship_id FROM internships WHERE student_id = ? AND status IN ('pending','in_progress','active') AND is_deleted = 0 LIMIT 1", [(int)$student['student_id']])) apiJson(['success' => false, 'message' => 'You already have a pending or started internship and cannot apply for another opportunity.'], 422);
if (dbFetchOne("SELECT placement_id FROM internship_placements WHERE student_id = ? AND status = 'approved' LIMIT 1", [(int)$student['student_id']])) apiJson(['success' => false, 'message' => 'Your acceptance letter has already been approved. Contact your administrator if you need to change your placement; you cannot apply for another opportunity.'], 422);
if (dbFetchOne('SELECT application_id FROM applications WHERE opportunity_id = ? AND student_id = ?', [$opportunityId, (int)$student['student_id']])) apiJson(['success' => false, 'message' => 'You have already applied for this opportunity.'], 422);
$assigned = (int)dbFetchValue('SELECT COUNT(*) FROM internships WHERE opportunity_id = ? AND is_deleted = 0', [$opportunityId]);
if ((int)$opportunity['slots_available'] <= $assigned) apiJson(['success' => false, 'message' => 'No slots remain for this opportunity.'], 422);
$requiredDocs = ['academic_details', 'application_letter', 'id_document'];
$allowedExt = ['pdf', 'doc', 'docx', 'jpg', 'jpeg', 'png'];
$allowedMime = ['application/pdf', 'application/msword', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'image/jpeg', 'image/png'];
$files = [];
foreach ($requiredDocs as $type) {
    if (!isset($_FILES[$type]) || $_FILES[$type]['error'] !== UPLOAD_ERR_OK) apiJson(['success' => false, 'message' => "Required document missing: {$type}."], 422);
    $file = $_FILES[$type];
    $extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime = finfo_file($finfo, $file['tmp_name']);
    finfo_close($finfo);
    if ($file['size'] > MAX_FILE_SIZE || !in_array($extension, $allowedExt, true) || !in_array($mime, $allowedMime, true)) apiJson(['success' => false, 'message' => "Invalid file for {$type}; allowed types are PDF, DOC, DOCX, JPG, and PNG up to 5 MB."], 422);
    $files[$type] = ['tmp' => $file['tmp_name'], 'name' => $file['name'], 'ext' => $extension];
}
$uploadRoot = PUBLIC_PATH . '/uploads/applications';
if (!is_dir($uploadRoot) && !mkdir($uploadRoot, 0755, true) && !is_dir($uploadRoot)) apiJson(['success' => false, 'message' => 'Application upload folder is unavailable.'], 500);
$movedFiles = [];
try {
    db()->beginTransaction();
    dbFetchOne('SELECT student_id FROM students WHERE student_id = ? FOR UPDATE', [(int)$student['student_id']]);
    if (dbFetchOne("SELECT internship_id FROM internships WHERE student_id = ? AND status IN ('pending','in_progress','active') AND is_deleted = 0 LIMIT 1 FOR UPDATE", [(int)$student['student_id']])) {
        db()->rollBack();
        apiJson(['success' => false, 'message' => 'You already have a pending or started internship and cannot apply for another opportunity.'], 422);
    }
    if (dbFetchOne("SELECT placement_id FROM internship_placements WHERE student_id = ? AND status = 'approved' LIMIT 1", [(int)$student['student_id']])) {
        db()->rollBack();
        apiJson(['success' => false, 'message' => 'Your acceptance letter has already been approved. Contact your administrator if you need to change your placement; you cannot apply for another opportunity.'], 422);
    }
    $applicationId = dbInsert('applications', ['opportunity_id' => $opportunityId, 'student_id' => (int)$student['student_id'], 'cover_note' => $coverNote ?: null, 'status' => 'submitted', 'submitted_at' => date('Y-m-d H:i:s')]);
    $appFolder = $uploadRoot . '/' . $applicationId;
    if (!mkdir($appFolder, 0755, true) && !is_dir($appFolder)) throw new Exception('Could not create application folder.');
    foreach ($files as $type => $file) {
        $filename = $type . '_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $file['ext'];
        $destination = $appFolder . '/' . $filename;
        if (!move_uploaded_file($file['tmp'], $destination)) throw new Exception('Could not save application document.');
        $movedFiles[] = $destination;
        dbInsert('application_documents', ['application_id' => $applicationId, 'document_type' => $type, 'file_path' => $applicationId . '/' . $filename, 'original_name' => $file['name'], 'uploaded_at' => date('Y-m-d H:i:s')]);
    }
    dbInsert('application_status_log', ['application_id' => $applicationId, 'old_status' => null, 'new_status' => 'submitted', 'changed_by' => (int)$user['sub'], 'note' => 'Application submitted from mobile app.', 'changed_at' => date('Y-m-d H:i:s')]);
    logAction((int)$user['sub'], 'submitted_application', 'application', $applicationId, "Mobile application for opportunity {$opportunityId}");
    db()->commit();
    $employerUser = dbFetchOne('SELECT user_id FROM employers WHERE employer_id = ?', [(int)$opportunity['employer_id']]);
    if ($employerUser && function_exists('notifyApplicationReceived')) notifyApplicationReceived($applicationId, $employerUser['user_id'], $student['full_name'], $opportunity['title']);
    apiJson(['success' => true, 'message' => 'Application submitted.', 'application_id' => (int)$applicationId], 201);
} catch (Throwable $error) {
    if (db()->getConnection()->inTransaction()) db()->rollBack();
    foreach ($movedFiles as $path) if (file_exists($path)) @unlink($path);
    error_log('Mobile opportunity application failed: ' . $error->getMessage());
    apiJson(['success' => false, 'message' => 'Application could not be submitted.'], 500);
}