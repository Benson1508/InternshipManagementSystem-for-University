<?php
require_once dirname(__DIR__) . '/bootstrap.php';
require_once dirname(__DIR__) . '/middleware/verify_token.php';
require_once dirname(__DIR__, 2) . '/includes/internship_periods.php';
$user = requireApiUser();
if (($user['role'] ?? '') !== 'student') apiJson(['success' => false, 'message' => 'Student access required.'], 403);
$student = dbFetchOne('SELECT student_id, student_number, faculty_id FROM students WHERE user_id = ?', [(int)$user['sub']]);
if (!$student) apiJson(['success' => false, 'message' => 'Student profile not found.'], 404);
$studentId = (int)$student['student_id'];
$scheduleTableReady = internshipPeriodScheduleTableExists();
$currentPeriod = $scheduleTableReady ? getCurrentInternshipPeriod() : null;
$scheduledPeriodReady = $currentPeriod
    && validateDate($currentPeriod['start_date'])
    && validateDate($currentPeriod['end_date'])
    && strtotime($currentPeriod['end_date']) > strtotime($currentPeriod['start_date']);

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $approvedPlacement = dbFetchOne(
        "SELECT placement_id, resubmission_allowed
         FROM internship_placements
         WHERE student_id = ? AND status = 'approved'
         ORDER BY placement_id DESC
         LIMIT 1",
        [$studentId]
    );
    $pendingPlacement = dbFetchOne(
        "SELECT placement_id FROM internship_placements
         WHERE student_id = ? AND status = 'pending'
         LIMIT 1",
        [$studentId]
    );
    $placements = dbFetchAll(
        'SELECT placement_id, company_name, company_address, supervisor_name, supervisor_email, supervisor_phone, start_date, end_date, academic_year, additional_notes, status, admin_remarks, submitted_at, reviewed_at FROM internship_placements WHERE student_id = ? ORDER BY submitted_at DESC',
        [$studentId]
    );
    apiJson([
        'success' => true,
        'placements' => $placements,
        'pending' => (bool)$pendingPlacement,
        'current_academic_year' => $scheduledPeriodReady
            ? getAcademicYear($currentPeriod['start_date'])
            : getCurrentCalendarAcademicYear(),
        'scheduled_period' => $scheduledPeriodReady ? [
            'start_date' => $currentPeriod['start_date'],
            'end_date' => $currentPeriod['end_date'],
        ] : null,
        'preparation_checklist' => [
            ['key' => 'acceptance_letter', 'label' => 'Acceptance letter from host organization', 'complete' => (bool)$placements],
            ['key' => 'period', 'label' => 'Admin-scheduled internship period', 'complete' => (bool)$scheduledPeriodReady],
            ['key' => 'approval', 'label' => 'University placement approval', 'complete' => (bool)array_filter($placements, static fn($p) => ($p['status'] ?? '') === 'approved')],
        ],
        'can_submit_placement' => !$pendingPlacement
            && (!$approvedPlacement || (int)$approvedPlacement['resubmission_allowed'] === 1),
    ]);
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') apiJson(['success' => false, 'message' => 'POST is required.'], 405);
if (dbFetchOne("SELECT placement_id FROM internship_placements WHERE student_id = ? AND status = 'pending' LIMIT 1", [$studentId])) apiJson(['success' => false, 'message' => 'You already have a pending placement submission.'], 422);
$approvedPlacement = dbFetchOne(
    "SELECT placement_id, resubmission_allowed
     FROM internship_placements
     WHERE student_id = ? AND status = 'approved'
     ORDER BY placement_id DESC
     LIMIT 1",
    [$studentId]
);
if ($approvedPlacement && (int)$approvedPlacement['resubmission_allowed'] !== 1) {
    apiJson(['success' => false, 'message' => 'Your placement has already been approved. Contact your administrator if you need to change your placement and resubmit your acceptance letter.'], 422);
}
$company = is_string($_POST['company_name'] ?? null) ? trim($_POST['company_name']) : '';
$address = is_string($_POST['company_address'] ?? null) ? trim($_POST['company_address']) : '';
if (mb_strlen($company) < 2 || $address === '' || mb_strlen($address) > 255) {
    apiJson(['success' => false, 'message' => 'Enter the host organization name and address.'], 422);
}
if (!isset($_FILES['acceptance_letter']) || $_FILES['acceptance_letter']['error'] !== UPLOAD_ERR_OK) apiJson(['success' => false, 'message' => 'Upload the host organization acceptance letter.'], 422);
$upload = uploadFile($_FILES['acceptance_letter'], PLACEMENT_UPLOAD_PATH, 'placement_' . $student['student_number']);
if (empty($upload['success'])) apiJson(['success' => false, 'message' => implode(' ', $upload['errors'] ?? ['Acceptance letter upload failed.'])], 422);
try {
    db()->beginTransaction();
    dbFetchOne('SELECT student_id FROM students WHERE student_id = ? FOR UPDATE', [$studentId]);
    $pendingPlacement = dbFetchOne(
        "SELECT placement_id FROM internship_placements
         WHERE student_id = ? AND status = 'pending'
         LIMIT 1 FOR UPDATE",
        [$studentId]
    );
    $approvedPlacement = dbFetchOne(
        "SELECT placement_id, resubmission_allowed
         FROM internship_placements
         WHERE student_id = ? AND status = 'approved'
         ORDER BY placement_id DESC
         LIMIT 1 FOR UPDATE",
        [$studentId]
    );
    if ($pendingPlacement || ($approvedPlacement && (int)$approvedPlacement['resubmission_allowed'] !== 1)) {
        db()->rollBack();
        if (!empty($upload['path']) && is_file($upload['path'])) @unlink($upload['path']);
        apiJson([
            'success' => false,
            'message' => $pendingPlacement
                ? 'You already have a pending placement submission.'
                : 'Your placement has already been approved. Contact your administrator if you need to change your placement and resubmit your acceptance letter.',
        ], 422);
    }

    $scheduledPeriod = $scheduleTableReady ? dbFetchOne(
        "SELECT schedule_id, start_date, end_date
         FROM internship_period_schedules
         WHERE is_current = 1
         ORDER BY schedule_id DESC
         LIMIT 1
         FOR UPDATE"
    ) : null;
    $start = null;
    $end = null;
    $year = null;
    if ($scheduledPeriod) {
        if (
            !validateDate($scheduledPeriod['start_date'])
            || !validateDate($scheduledPeriod['end_date'])
            || strtotime($scheduledPeriod['end_date']) <= strtotime($scheduledPeriod['start_date'])
        ) {
            throw new RuntimeException('The active internship period has invalid dates.');
        }
        $start = $scheduledPeriod['start_date'];
        $end = $scheduledPeriod['end_date'];
        $year = getAcademicYear($start);
    }

    $placementId = dbInsert('internship_placements', [
        'student_id' => $studentId, 'faculty_id' => (int)$student['faculty_id'],
        'company_name' => $company, 'company_address' => $address,
        'supervisor_name' => null, 'supervisor_email' => null,
        'supervisor_phone' => null, 'start_date' => $start, 'end_date' => $end,
        'academic_year' => $year, 'acceptance_letter' => $upload['filename'],
        'additional_notes' => null,
        'status' => 'pending', 'submitted_at' => date('Y-m-d H:i:s'),
    ]);
    if ($approvedPlacement) {
        $permissionConsumed = dbUpdate(
            'internship_placements',
            ['resubmission_allowed' => 0],
            'placement_id = ? AND resubmission_allowed = ?',
            [$approvedPlacement['placement_id'], 1]
        );
        if (!$permissionConsumed || dbFetchOne(
            'SELECT placement_id FROM internship_placements WHERE placement_id = ? AND resubmission_allowed = ?',
            [$approvedPlacement['placement_id'], 1]
        )) {
            throw new Exception('Failed to consume the placement resubmission permission.');
        }
    }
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