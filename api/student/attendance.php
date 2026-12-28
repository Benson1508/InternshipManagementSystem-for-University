<?php
require_once dirname(__DIR__) . '/bootstrap.php';
require_once dirname(__DIR__) . '/middleware/verify_token.php';

$user = requireApiUser();
if (($user['role'] ?? '') !== 'student') apiJson(['success' => false, 'message' => 'Student access required.'], 403);
$student = dbFetchOne('SELECT student_id FROM students WHERE user_id = ?', [(int)$user['sub']]);
if (!$student) apiJson(['success' => false, 'message' => 'Student profile not found.'], 404);
$studentId = (int)$student['student_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $body = apiRequestBody();
    $attendanceDate = trim((string)($body['attendance_date'] ?? ''));
    $requestType = trim((string)($body['request_type'] ?? 'excused'));
    $note = trim((string)($body['request_note'] ?? ''));
    if (!validateDate($attendanceDate) || mb_strlen($note) < 5) {
        apiJson(['success' => false, 'message' => 'Provide a valid date and explanation.'], 422);
    }
    if (!in_array($requestType, ['time_correction', 'excused'], true)) $requestType = 'excused';
    $internship = dbFetchOne(
        "SELECT i.internship_id, i.employer_id FROM internships i
         WHERE i.student_id = ? AND i.status = 'in_progress' AND i.is_deleted = 0
         ORDER BY i.start_date DESC LIMIT 1",
        [$studentId]
    );
    if (!$internship) apiJson(['success' => false, 'message' => 'No active internship is available for this request.'], 422);
    $attendance = dbFetchOne(
        'SELECT attendance_id FROM internship_attendance WHERE student_id = ? AND attendance_date = ?',
        [$studentId, $attendanceDate]
    );
    $requestId = dbInsert('attendance_correction_requests', [
        'attendance_id' => $attendance ? (int)$attendance['attendance_id'] : null,
        'student_id' => $studentId,
        'internship_id' => (int)$internship['internship_id'],
        'employer_id' => (int)$internship['employer_id'],
        'attendance_date' => $attendanceDate,
        'request_type' => $requestType,
        'requested_check_in_time' => $requestType === 'time_correction' ? trim((string)($body['check_in_time'] ?? '')) ?: null : null,
        'requested_check_out_time' => $requestType === 'time_correction' ? trim((string)($body['check_out_time'] ?? '')) ?: null : null,
        'request_note' => $note,
        'status' => 'pending',
        'created_at' => date('Y-m-d H:i:s'),
    ]);
    apiJson(['success' => true, 'message' => 'Attendance correction request submitted.', 'request_id' => (int)$requestId], 201);
}

$records = dbFetchAll(
    'SELECT attendance_date, check_in_at, check_out_at, status, review_decision, review_note
     FROM internship_attendance WHERE student_id = ? ORDER BY attendance_date DESC LIMIT 31',
    [$studentId]
);
$requests = dbFetchAll(
    'SELECT request_id, attendance_date, request_type, status, review_note, created_at
     FROM attendance_correction_requests WHERE student_id = ? ORDER BY created_at DESC',
    [$studentId]
);
$fullDays = 0;
$halfDays = 0;
$needsReview = 0;
foreach ($records as $record) {
    if ($record['status'] === 'full_day') $fullDays++;
    if ($record['status'] === 'half_day') $halfDays++;
    if ($record['status'] === 'needs_review') $needsReview++;
}
$summary = [
    'full_days' => $fullDays,
    'half_days' => $halfDays,
    'needs_review' => $needsReview,
    'records_count' => count($records),
];
apiJson(['success' => true, 'summary' => $summary, 'records' => $records, 'requests' => $requests]);
