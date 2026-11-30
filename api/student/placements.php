<?php
require_once dirname(__DIR__) . '/bootstrap.php';
require_once dirname(__DIR__) . '/middleware/verify_token.php';
$user = requireApiUser();
if (($user['role'] ?? '') !== 'student') apiJson(['success' => false, 'message' => 'Student access required.'], 403);
$student = dbFetchOne('SELECT student_id, student_number, faculty_id FROM students WHERE user_id = ?', [(int)$user['sub']]);
if (!$student) apiJson(['success' => false, 'message' => 'Student profile not found.'], 404);
$studentId = (int)$student['student_id'];

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $placements = dbFetchAll(
        'SELECT placement_id, company_name, company_address, supervisor_name, supervisor_email, supervisor_phone, start_date, end_date, academic_year, additional_notes, status, admin_remarks, submitted_at, reviewed_at FROM internship_placements WHERE student_id = ? ORDER BY submitted_at DESC',
        [$studentId]
    );
    apiJson(['success' => true, 'placements' => $placements, 'pending' => (bool)dbFetchOne("SELECT placement_id FROM internship_placements WHERE student_id = ? AND status = 'pending' LIMIT 1", [$studentId])]);
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') apiJson(['success' => false, 'message' => 'POST is required.'], 405);
if (dbFetchOne("SELECT placement_id FROM internship_placements WHERE student_id = ? AND status = 'pending' LIMIT 1", [$studentId])) apiJson(['success' => false, 'message' => 'You already have a pending placement submission.'], 422);
$company = trim($_POST['company_name'] ?? '');
$supervisor = trim($_POST['supervisor_name'] ?? '');
$start = trim($_POST['start_date'] ?? '');
$end = trim($_POST['end_date'] ?? '');
$year = trim($_POST['academic_year'] ?? '');
$supervisorEmail = trim($_POST['supervisor_email'] ?? '');
$supervisorPhone = trim($_POST['supervisor_phone'] ?? '');
if (mb_strlen($company) < 2 || $supervisor === '' || !validateDate($start) || !validateDate($end) || strtotime($end) <= strtotime($start) || $year === '') apiJson(['success' => false, 'message' => 'Enter company, supervisor, academic year, and valid start/end dates.'], 422);
if ($supervisorEmail !== '' && !validateEmail($supervisorEmail)) apiJson(['success' => false, 'message' => 'Supervisor email is invalid.'], 422);
if ($supervisorPhone !== '' && !validatePhone($supervisorPhone)) apiJson(['success' => false, 'message' => 'Supervisor phone is invalid.'], 422);
if (!isset($_FILES['acceptance_letter']) || $_FILES['acceptance_letter']['error'] !== UPLOAD_ERR_OK) apiJson(['success' => false, 'message' => 'Upload the host organization acceptance letter.'], 422);
$upload = uploadFile($_FILES['acceptance_letter'], PLACEMENT_UPLOAD_PATH, 'placement_' . $student['student_number']);
if (empty($upload['success'])) apiJson(['success' => false, 'message' => implode(' ', $upload['errors'] ?? ['Acceptance letter upload failed.'])], 422);
try {
    db()->beginTransaction();
    $placementId = dbInsert('internship_placements', [
        'student_id' => $studentId, 'faculty_id' => (int)$student['faculty_id'],
        'company_name' => $company, 'company_address' => trim($_POST['company_address'] ?? '') ?: null,
        'supervisor_name' => $supervisor, 'supervisor_email' => $supervisorEmail ?: null,
        'supervisor_phone' => $supervisorPhone ?: null, 'start_date' => $start, 'end_date' => $end,
        'academic_year' => $year, 'acceptance_letter' => $upload['filename'],
        'additional_notes' => trim($_POST['additional_notes'] ?? '') ?: null,
        'status' => 'pending', 'submitted_at' => date('Y-m-d H:i:s'),
    ]);
    logAction((int)$user['sub'], 'submitted_placement', 'placement', $placementId, "Submitted mobile placement at {$company} ({$year})");
    db()->commit();
    if (function_exists('notifyPlacementSubmitted')) notifyPlacementSubmitted($placementId, $studentId);
    apiJson(['success' => true, 'message' => 'Placement submitted for review.', 'placement_id' => (int)$placementId], 201);
} catch (Throwable $error) {
    if (db()->getConnection()->inTransaction()) db()->rollBack();
    if (!empty($upload['path']) && is_file($upload['path'])) @unlink($upload['path']);
    error_log('Mobile placement submission failed: ' . $error->getMessage());
    apiJson(['success' => false, 'message' => 'Placement could not be submitted.'], 500);
}