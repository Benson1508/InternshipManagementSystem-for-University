<?php
$pageTitle = 'Student Support';
$pageSubtitle = 'Find answers and submit support requests';
define('REQUIRE_LOGIN', true);
define('REQUIRE_ROLE', 'student');
require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/auth_check.php';
require_once dirname(__DIR__) . '/includes/notify.php';

$student = dbFetchOne('SELECT student_id, faculty_id FROM students WHERE user_id = ?', [(int)$_SESSION['user_id']]);
if (!$student) {
    setFlash('error', 'Student profile not found.');
    redirect(BASE_URL . '/auth/logout.php');
}
$studentId = (int)$student['student_id'];
$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validateCsrf()) {
        $errors[] = 'Security validation failed. Please try again.';
    } else {
        $subject = trim((string)($_POST['subject'] ?? ''));
        $category = trim((string)($_POST['category'] ?? 'technical'));
        $message = trim((string)($_POST['message'] ?? ''));
        if (!in_array($category, ['technical', 'placement', 'application', 'attendance', 'academic', 'other'], true)) {
            $category = 'other';
        }
        if (mb_strlen($subject) < 5 || mb_strlen($message) < 10) {
            $errors[] = 'Enter a subject and detailed message.';
        } elseif ((int)$student['faculty_id'] <= 0) {
            $errors[] = 'Your student profile is not assigned to a faculty. Contact an administrator.';
        } else {
            $requestId = dbInsert('student_support_requests', [
                'student_id' => $studentId,
                'faculty_id' => (int)$student['faculty_id'],
                'subject' => $subject,
                'category' => $category,
                'message' => $message,
                'status' => 'open',
                'created_at' => date('Y-m-d H:i:s'),
            ]);
            if (!$requestId) {
                $errors[] = 'Your support request could not be saved. Please try again.';
            } else {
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
            setFlash('success', 'Support request submitted.');
            redirect(BASE_URL . '/student/support.php');
            }
        }
    }
}
$requests = dbFetchAll(
    'SELECT request_id, subject, category, message, status, admin_response, created_at, updated_at
     FROM student_support_requests WHERE student_id = ? ORDER BY created_at DESC',
    [$studentId]
);
foreach ($requests as &$request) {
    $request['replies'] = dbFetchAll(
        'SELECT r.reply_body, r.created_at, u.full_name AS admin_name
         FROM student_support_replies r
         JOIN users u ON u.user_id = r.admin_user_id
         WHERE r.request_id = ?
         ORDER BY r.created_at ASC, r.reply_id ASC',
        [(int)$request['request_id']]
    );
}
unset($request);
require_once dirname(__DIR__) . '/includes/header.php';
?>
<div class="support-page">
    <div class="card"><div class="card-header"><h3>Frequently asked questions</h3></div><div class="card-body">
        <p><strong>How do I apply?</strong> Open Opportunities, select an open internship, and submit your application.</p>
        <p><strong>Where is my weekly logbook?</strong> It is available during an active internship with an assigned supervisor.</p>
        <p><strong>Where are report comments?</strong> Open My Reports to view submitted reports and review remarks.</p>
    </div></div>
    <div class="card"><div class="card-header"><h3>Submit a support request</h3></div><div class="card-body">
        <?php foreach ($errors as $error): ?><div class="alert alert-danger"><?php echo htmlspecialchars($error); ?></div><?php endforeach; ?>
        <form method="POST">
            <?php echo csrfField(); ?>
            <div class="form-group"><label>Category</label><select name="category" class="form-control"><option value="technical">Technical</option><option value="placement">Placement</option><option value="application">Application</option><option value="attendance">Attendance</option><option value="academic">Academic</option><option value="other">Other</option></select></div>
            <div class="form-group"><label>Subject</label><input type="text" name="subject" class="form-control" maxlength="180" required></div>
            <div class="form-group"><label>Message</label><textarea name="message" class="form-control" rows="5" required></textarea></div>
            <button type="submit" class="btn btn-primary">Submit request</button>
        </form>
    </div></div>
    <div class="card"><div class="card-header"><h3>My requests</h3></div><div class="card-body">
        <?php if (!$requests): ?><p>No support requests submitted.</p><?php endif; ?>
        <?php foreach ($requests as $request): ?>
            <div class="support-request" style="border-bottom:1px solid #e5e7eb;padding:12px 0;">
                <strong><?php echo htmlspecialchars($request['subject']); ?></strong>
                <span class="status-badge <?php echo htmlspecialchars($request['status']); ?>"><?php echo htmlspecialchars(ucfirst(str_replace('_',' ', $request['status']))); ?></span>
                <p><?php echo nl2br(htmlspecialchars($request['message'])); ?></p>
                <?php if (empty($request['replies']) && !empty($request['admin_response'])): ?><p><strong>Response:</strong> <?php echo nl2br(htmlspecialchars($request['admin_response'], ENT_QUOTES, 'UTF-8')); ?></p><?php endif; ?>
                <?php foreach ($request['replies'] as $reply): ?>
                    <div class="support-reply" style="border-left:3px solid #c4884b;margin:10px 0;padding:8px 12px;">
                        <strong><?php echo htmlspecialchars($reply['admin_name'] ?: 'Faculty administrator', ENT_QUOTES, 'UTF-8'); ?></strong>
                        <small><?php echo htmlspecialchars(formatDateTime($reply['created_at']), ENT_QUOTES, 'UTF-8'); ?></small>
                        <p><?php echo nl2br(htmlspecialchars($reply['reply_body'], ENT_QUOTES, 'UTF-8')); ?></p>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endforeach; ?>
    </div></div>
</div>
