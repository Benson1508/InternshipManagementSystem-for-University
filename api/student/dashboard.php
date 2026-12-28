<?php
require_once dirname(__DIR__) . '/bootstrap.php';
require_once dirname(__DIR__) . '/middleware/verify_token.php';

$token = requireApiUser();
if (($token['role'] ?? '') !== 'student') {
    apiJson(['success' => false, 'message' => 'Student access required.'], 403);
}

$student = dbFetchOne(
    "SELECT s.student_id, s.student_number, s.full_name, s.course, s.profile_photo, s.phone, s.email,
            s.resume_path, s.emergency_contact_name, s.emergency_contact_phone, s.skills, s.interests, f.faculty_name,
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
    "SELECT internship_id, status, start_date, end_date FROM internships
     WHERE student_id = ? AND is_deleted = 0
     ORDER BY created_at DESC LIMIT 1",
    [$studentId]
);
$profileFields = ['full_name', 'phone', 'email', 'course', 'resume_path', 'profile_photo'];
$profileComplete = 0;
foreach ($profileFields as $field) {
    if (!empty($student[$field])) $profileComplete++;
}
$profileComplete = (int)round(($profileComplete / count($profileFields)) * 100);

$placement = dbFetchOne(
    'SELECT status, start_date FROM internship_placements WHERE student_id = ? ORDER BY submitted_at DESC LIMIT 1',
    [$studentId]
);
$approvedApplication = (bool)dbFetchOne(
    "SELECT application_id FROM applications WHERE student_id = ? AND status = 'approved' LIMIT 1",
    [$studentId]
);
$logbookCount = (int)dbFetchValue(
    "SELECT COUNT(*) FROM internship_reports WHERE student_id = ? AND title LIKE 'Weekly Logbook - Week %'",
    [$studentId]
);

$nextSteps = [];
$nextSteps[] = [
    'key' => 'profile',
    'title' => 'Complete your profile',
    'description' => $profileComplete >= 100 ? 'Your profile is ready for applications.' : $profileComplete . '% complete',
    'complete' => $profileComplete >= 100,
    'progress' => $profileComplete,
    'route' => 'student-profile',
];
$nextSteps[] = [
    'key' => 'placement',
    'title' => 'Submit your placement',
    'description' => $placement ? 'Placement status: ' . ucfirst((string)$placement['status']) : 'Add host organization and acceptance letter',
    'complete' => ($placement['status'] ?? '') === 'approved',
    'progress' => $placement ? (($placement['status'] === 'approved') ? 100 : 70) : 0,
    'route' => 'student-placements',
];
$nextSteps[] = [
    'key' => 'application',
    'title' => 'Apply for an internship',
    'description' => $approvedApplication ? 'Application approved' : ($applicationCount ? 'Track your submitted applications' : 'Browse open opportunities'),
    'complete' => $approvedApplication,
    'progress' => $approvedApplication ? 100 : ($applicationCount ? 60 : 0),
    'route' => $applicationCount ? 'student-applications' : 'student-opportunities',
];
$nextSteps[] = [
    'key' => 'attendance',
    'title' => 'Maintain your attendance',
    'description' => ($internship['status'] ?? '') === 'in_progress' ? 'Check in and check out during your scheduled window' : 'Available during an active internship',
    'complete' => false,
    'progress' => ($internship['status'] ?? '') === 'in_progress' ? 50 : 0,
    'route' => 'student-attendance',
];
$nextSteps[] = [
    'key' => 'logbook',
    'title' => 'Submit weekly logbooks',
    'description' => $logbookCount ? $logbookCount . ' weekly logbook' . ($logbookCount === 1 ? '' : 's') . ' submitted' : 'Submit your first weekly logbook',
    'complete' => false,
    'progress' => min(100, $logbookCount * 10),
    'route' => 'student-logbooks',
];
$nextSteps[] = [
    'key' => 'reports',
    'title' => 'Upload final report',
    'description' => $reportCount ? $reportCount . ' report' . ($reportCount === 1 ? '' : 's') . ' submitted' : 'Upload the report required by your faculty',
    'complete' => false,
    'progress' => $reportCount ? 70 : 0,
    'route' => 'student-reports',
];
$nextSteps[] = [
    'key' => 'evaluation',
    'title' => 'Complete evaluation',
    'description' => $evaluationCount ? 'Evaluation record available' : 'Waiting for your employer or supervisor evaluation',
    'complete' => $evaluationCount > 0,
    'progress' => $evaluationCount ? 100 : 0,
    'route' => 'student-evaluation',
];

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
if (($placement['status'] ?? '') === 'approved' && empty($internship)) {
    $journey = ['status' => 'Placement approved', 'progress' => 55];
}
$completedSteps = 0;
foreach ($nextSteps as $step) {
    if (!empty($step['complete'])) $completedSteps++;
}
if ($completedSteps > 0) {
    $journey['progress'] = max($journey['progress'], (int)round(($completedSteps / count($nextSteps)) * 100));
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
    'next_steps' => $nextSteps,
    'applications' => $applications,
]);