<?php
require_once dirname(__DIR__) . '/bootstrap.php';
require_once dirname(__DIR__) . '/middleware/verify_token.php';

$token = requireApiUser();
if (($token['role'] ?? '') !== 'student') {
    apiJson(['success' => false, 'message' => 'Student access required.'], 403);
}

$student = dbFetchOne(
    "SELECT s.student_id, s.student_number, s.full_name, s.course, s.profile_photo, f.faculty_name,
            u.email, u.status
     FROM students s
     JOIN users u ON s.user_id = u.user_id
     JOIN faculties f ON s.faculty_id = f.faculty_id
     WHERE s.user_id = ?",
    [(int)$token['sub']]
);

if (!$student) {
    apiJson(['success' => false, 'message' => 'Student profile not found.'], 404);
}

$studentId = (int)$student['student_id'];
$applications = dbFetchAll(
    "SELECT a.application_id, a.status, a.submitted_at, o.title, e.company_name
     FROM applications a
     JOIN internship_opportunities o ON a.opportunity_id = o.opportunity_id
     JOIN employers e ON o.employer_id = e.employer_id
     WHERE a.student_id = ? ORDER BY a.submitted_at DESC LIMIT 5",
    [$studentId]
);

$counts = dbFetchAll(
    "SELECT status, COUNT(*) AS total FROM applications WHERE student_id = ? GROUP BY status",
    [$studentId]
);
$applicationCount = 0;
foreach ($counts as $count) {
    $applicationCount += (int)$count['total'];
}

$reportCount = (int)dbFetchValue('SELECT COUNT(*) FROM internship_reports WHERE student_id = ?', [$studentId]);
$evaluationCount = (int)dbFetchValue('SELECT COUNT(*) FROM evaluations WHERE student_id = ?', [$studentId]);
$unreadCount = (int)getUnreadNotificationCount((int)$token['sub']);
$internship = dbFetchOne(
    "SELECT status FROM internships
     WHERE student_id = ? AND is_deleted = 0
     ORDER BY created_at DESC LIMIT 1",
    [$studentId]
);
$journey = [
    'status' => 'Getting started',
    'progress' => 10,
];
if (($internship['status'] ?? '') === 'pending') {
    $journey = ['status' => 'Placement pending', 'progress' => 40];
} elseif (($internship['status'] ?? '') === 'in_progress') {
    $journey = ['status' => 'Placement in progress', 'progress' => 70];
} elseif (($internship['status'] ?? '') === 'completed') {
    $journey = ['status' => 'Internship completed', 'progress' => 100];
}

apiJson([
    'success' => true,
    'student' => $student,
    'stats' => [
        'applications' => $applicationCount,
        'reports' => $reportCount,
        'evaluations' => $evaluationCount,
        'unread_notifications' => $unreadCount,
    ],
    'journey' => $journey,
    'applications' => $applications,
]);