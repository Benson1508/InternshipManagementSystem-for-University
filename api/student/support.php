<?php
require_once dirname(__DIR__) . '/bootstrap.php';
require_once dirname(__DIR__) . '/middleware/verify_token.php';
require_once dirname(__DIR__, 2) . '/includes/notify.php';

$user = requireApiUser();
if (($user['role'] ?? '') !== 'student') {
    apiJson(['success' => false, 'message' => 'Student access required.'], 403);
}
$student = dbFetchOne('SELECT student_id, faculty_id FROM students WHERE user_id = ?', [(int)$user['sub']]);
if (!$student) {
    apiJson(['success' => false, 'message' => 'Student profile not found.'], 404);
}
$studentId = (int)$student['student_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $body = apiRequestBody();
    $subject = trim((string)($body['subject'] ?? ''));
    $category = trim((string)($body['category'] ?? 'technical'));
    $message = trim((string)($body['message'] ?? ''));
    if (mb_strlen($subject) < 5 || mb_strlen($message) < 10) {
        apiJson(['success' => false, 'message' => 'Enter a subject and a detailed message.'], 422);
    }
    if ((int)$student['faculty_id'] <= 0) {
        apiJson(['success' => false, 'message' => 'Your student profile is not assigned to a faculty. Contact an administrator.'], 422);
    }
    $allowedCategories = ['technical', 'placement', 'application', 'attendance', 'academic', 'other'];
    if (!in_array($category, $allowedCategories, true)) $category = 'other';
    $requestId = dbInsert('student_support_requests', [
        'student_id' => $studentId,
        'faculty_id' => (int)$student['faculty_id'],
        'subject' => $subject,
        'category' => $category,
        'message' => $message,
        'status' => 'open',
        'created_at' => date('Y-m-d H:i:s'),
    ]);
    if (!$requestId) apiJson(['success' => false, 'message' => 'Support request could not be created.'], 500);
    logAction((int)$user['sub'], 'submitted_support_request', 'student_support_request', (int)$requestId, 'Submitted student support request');
    $facultyAdmins = dbFetchAll(
        "SELECT u.user_id
         FROM students s
         JOIN users u ON u.faculty_id = s.faculty_id
         WHERE s.student_id = ?
           AND u.role IN ('admin', 'supervisor')
           AND u.admin_scope = 'faculty'
           AND u.status = 'active' AND u.is_deleted = 0",
        [$studentId]
    );
    if (!$facultyAdmins) {
        $facultyAdmins = dbFetchAll(
            "SELECT user_id FROM users
             WHERE role = 'admin' AND admin_scope = 'main'
               AND status = 'active' AND is_deleted = 0"
        );
    }
    foreach ($facultyAdmins as $facultyAdmin) {
        createNotification(
            (int)$facultyAdmin['user_id'],
            'New student support request: ' . $subject,
            BASE_URL . '/admin/student_support.php?id=' . (int)$requestId,
            'info'
        );
    }
    apiJson(['success' => true, 'message' => 'Support request submitted.', 'request_id' => (int)$requestId], 201);
}

$requests = dbFetchAll(
    'SELECT request_id, subject, category, message, status, admin_response, created_at, updated_at
     FROM student_support_requests
     WHERE student_id = ?
     ORDER BY created_at DESC',
    [$studentId]
);
foreach ($requests as &$request) {
    $request['replies'] = dbFetchAll(
        'SELECT r.reply_id, r.reply_body, r.created_at, u.full_name AS admin_name
         FROM student_support_replies r
         JOIN users u ON u.user_id = r.admin_user_id
         WHERE r.request_id = ?
         ORDER BY r.created_at ASC, r.reply_id ASC',
        [(int)$request['request_id']]
    );
}
unset($request);
$faqs = [
    ['question' => 'How do I apply for an internship?', 'answer' => 'Open Opportunities, choose an open placement, and submit the application through IMS.'],
    ['question' => 'When can I submit a weekly logbook?', 'answer' => 'Submit logbooks only while your internship is active and has an assigned supervisor.'],
    ['question' => 'Why is my report not visible?', 'answer' => 'Your internship must be active, approved, or in progress before a report can be submitted.'],
    ['question' => 'What should I do if attendance is outside the location radius?', 'answer' => 'Record the event and submit a correction or explain the location discrepancy to your supervisor.'],
];
apiJson(['success' => true, 'requests' => $requests, 'faqs' => $faqs]);
