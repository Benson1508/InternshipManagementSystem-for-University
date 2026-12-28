<?php
$pageTitle = 'Student Support Inbox';
define('REQUIRE_LOGIN', true);
define('REQUIRE_ADMIN', true);

require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/auth_check.php';
require_once dirname(__DIR__) . '/includes/notify.php';

$facultyScope = getFacultyScope();
$isMainAdmin = $facultyScope === null;
$requestId = max(0, (int)($_GET['id'] ?? $_POST['request_id'] ?? 0));
$inboxUrl = BASE_URL . '/admin/student_support.php';
$scopeSql = $facultyScope === null ? '' : ' AND sr.faculty_id = ?';
$scopeParams = $facultyScope === null ? [] : [$facultyScope];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validateCsrf()) {
        setFlash('error', 'Security validation failed. Please try again.');
        redirect($requestId ? $inboxUrl . '?id=' . $requestId : $inboxUrl);
        exit;
    }

    $selectedRequest = dbFetchOne(
        "SELECT sr.request_id, sr.student_id, sr.subject, sr.status, s.user_id AS student_user_id
         FROM student_support_requests sr
         JOIN students s ON s.student_id = sr.student_id
         WHERE sr.request_id = ?{$scopeSql}",
        array_merge([$requestId], $scopeParams)
    );
    if (!$selectedRequest) {
        setFlash('error', 'Support request not found or outside your faculty.');
        redirect($inboxUrl);
        exit;
    }

    $action = trim((string)($_POST['action'] ?? ''));
    if ($action === 'reply') {
        $replyBody = trim((string)($_POST['reply'] ?? ''));
        if ($replyBody === '' || mb_strlen($replyBody) > 10000) {
            setFlash('error', 'Enter a reply of no more than 10,000 characters.');
            redirect($inboxUrl . '?id=' . $requestId);
            exit;
        }
        $transactionStarted = false;
        try {
            dbBeginTransaction();
            $transactionStarted = true;
            $replyId = dbInsert('student_support_replies', [
                'request_id' => $requestId,
                'admin_user_id' => (int)$_SESSION['user_id'],
                'reply_body' => $replyBody,
                'created_at' => date('Y-m-d H:i:s'),
            ]);
            if (!$replyId) throw new RuntimeException('Reply could not be saved.');
            dbUpdate(
                'student_support_requests',
                ['admin_response' => $replyBody, 'status' => 'in_progress', 'updated_at' => date('Y-m-d H:i:s')],
                'request_id = ?',
                [$requestId]
            );
            if (!dbCommit()) throw new RuntimeException('Reply could not be committed.');
            $transactionStarted = false;
            logAction(
                (int)$_SESSION['user_id'],
                'replied_to_student_support_request',
                'student_support_request',
                $requestId,
                'Replied to student support request'
            );
            createNotification(
                (int)$selectedRequest['student_user_id'],
                'A faculty administrator replied to your support request: ' . $selectedRequest['subject'],
                BASE_URL . '/student/support.php',
                'info'
            );
            setFlash('success', 'Reply sent to the student through IMS.');
        } catch (Throwable $error) {
            if ($transactionStarted) dbRollback();
            error_log('Student support reply failed: ' . $error->getMessage());
            setFlash('error', 'The reply could not be saved. Please try again.');
        }
    } elseif ($action === 'set_status') {
        $status = trim((string)($_POST['status'] ?? ''));
        if (!in_array($status, ['in_progress', 'resolved', 'closed'], true)) {
            setFlash('error', 'Select a valid request status.');
            redirect($inboxUrl . '?id=' . $requestId);
            exit;
        }
        dbUpdate(
            'student_support_requests',
            ['status' => $status, 'updated_at' => date('Y-m-d H:i:s')],
            'request_id = ?',
            [$requestId]
        );
        if ($status === 'resolved' || $status === 'closed') {
            createNotification(
                (int)$selectedRequest['student_user_id'],
                'Your support request status is now ' . str_replace('_', ' ', $status) . ': ' . $selectedRequest['subject'],
                BASE_URL . '/student/support.php',
                'info'
            );
        }
        setFlash('success', 'Support request status updated.');
    } else {
        setFlash('error', 'Invalid support inbox action.');
    }
    redirect($inboxUrl . '?id=' . $requestId);
    exit;
}

$statusFilter = trim((string)($_GET['status'] ?? ''));
$where = '1 = 1' . $scopeSql;
$params = $scopeParams;
if (in_array($statusFilter, ['open', 'in_progress', 'resolved', 'closed'], true)) {
    $where .= ' AND sr.status = ?';
    $params[] = $statusFilter;
}
$requests = dbFetchAll(
    "SELECT sr.request_id, sr.subject, sr.category, sr.message, sr.status, sr.created_at, sr.updated_at,
            s.full_name AS student_name, s.student_number, f.faculty_name,
            (SELECT COUNT(*) FROM student_support_replies r WHERE r.request_id = sr.request_id) AS reply_count
     FROM student_support_requests sr
     JOIN students s ON s.student_id = sr.student_id
     JOIN faculties f ON f.faculty_id = sr.faculty_id
     WHERE {$where}
     ORDER BY FIELD(sr.status, 'open', 'in_progress', 'resolved', 'closed'), sr.updated_at DESC
     LIMIT 200",
    $params
);
$selected = null;
$replies = [];
if ($requestId > 0) {
    $selected = dbFetchOne(
        "SELECT sr.*, s.full_name AS student_name, s.student_number, s.user_id AS student_user_id,
                s.course, f.faculty_name
         FROM student_support_requests sr
         JOIN students s ON s.student_id = sr.student_id
         JOIN faculties f ON f.faculty_id = sr.faculty_id
         WHERE sr.request_id = ?{$scopeSql}",
        array_merge([$requestId], $scopeParams)
    );
    if (!$selected) {
        setFlash('error', 'Support request not found or outside your faculty.');
        redirect($inboxUrl);
        exit;
    }
    $replies = dbFetchAll(
        'SELECT r.reply_id, r.reply_body, r.created_at, u.full_name AS admin_name
         FROM student_support_replies r
         JOIN users u ON u.user_id = r.admin_user_id
         WHERE r.request_id = ?
         ORDER BY r.created_at ASC, r.reply_id ASC',
        [$requestId]
    );
}

$pageSubtitle = $isMainAdmin
    ? 'Review and reply to student support requests across faculties'
    : 'Review and reply to requests from students in your faculty';
require_once dirname(__DIR__) . '/includes/header.php';
?>
<section class="student-support-inbox" style="max-width:1280px;margin:0 auto;">
    <?php displayFlash(); ?>
    <div style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;margin-bottom:18px;">
        <div><h1>Student Support Inbox</h1><p><?php echo $isMainAdmin ? 'All faculties' : 'Your faculty only'; ?> · <?php echo count($requests); ?> request(s)</p></div>
        <a class="btn btn-secondary" href="<?php echo BASE_URL; ?>/admin/dashboard.php">Back to Dashboard</a>
    </div>
    <form method="GET" style="margin-bottom:16px;">
        <label for="status">Filter by status</label>
        <select id="status" name="status" class="form-control" onchange="this.form.submit()" style="max-width:240px;">
            <option value="">All statuses</option>
            <?php foreach (['open', 'in_progress', 'resolved', 'closed'] as $option): ?>
                <option value="<?php echo $option; ?>" <?php echo $statusFilter === $option ? 'selected' : ''; ?>><?php echo htmlspecialchars(ucfirst(str_replace('_', ' ', $option))); ?></option>
            <?php endforeach; ?>
        </select>
    </form>
    <div class="dashboard-row" style="align-items:flex-start;">
        <div class="dashboard-col" style="min-width:300px;max-width:430px;">
            <div class="card"><div class="card-header"><h2 class="card-title">Requests</h2></div><div class="card-body" style="padding:0;">
                <?php if (!$requests): ?><p style="padding:16px;">No support requests found.</p><?php endif; ?>
                <?php foreach ($requests as $row): ?>
                    <a href="<?php echo $inboxUrl . '?id=' . (int)$row['request_id'] . ($statusFilter !== '' ? '&status=' . rawurlencode($statusFilter) : ''); ?>"
                       style="display:block;padding:14px 16px;border-bottom:1px solid var(--border-color);color:inherit;text-decoration:none;<?php echo $requestId === (int)$row['request_id'] ? 'background:var(--accent-light);' : ''; ?>">
                        <div style="display:flex;justify-content:space-between;gap:8px;"><strong><?php echo htmlspecialchars($row['subject'], ENT_QUOTES, 'UTF-8'); ?></strong><span><?php echo htmlspecialchars(ucfirst(str_replace('_', ' ', $row['status']))); ?></span></div>
                        <small><?php echo htmlspecialchars($row['student_name'], ENT_QUOTES, 'UTF-8'); ?> · <?php echo htmlspecialchars($row['faculty_name'], ENT_QUOTES, 'UTF-8'); ?></small>
                        <p style="margin:6px 0 0;"><?php echo htmlspecialchars(mb_substr(preg_replace('/\s+/', ' ', $row['message']), 0, 100), ENT_QUOTES, 'UTF-8'); ?></p>
                    </a>
                <?php endforeach; ?>
            </div></div>
        </div>
        <div class="dashboard-col" style="min-width:320px;flex:1;">
            <?php if (!$selected): ?>
                <div class="card"><div class="card-body"><p>Select a student request to review and reply.</p></div></div>
            <?php else: ?>
                <div class="card"><div class="card-header"><div><h2 class="card-title"><?php echo htmlspecialchars($selected['subject'], ENT_QUOTES, 'UTF-8'); ?></h2><small><?php echo htmlspecialchars($selected['student_name'], ENT_QUOTES, 'UTF-8'); ?> · <?php echo htmlspecialchars($selected['student_number'], ENT_QUOTES, 'UTF-8'); ?> · <?php echo htmlspecialchars($selected['faculty_name'], ENT_QUOTES, 'UTF-8'); ?></small></div></div>
                    <div class="card-body"><p><strong>Category:</strong> <?php echo htmlspecialchars(ucfirst($selected['category']), ENT_QUOTES, 'UTF-8'); ?> · <strong>Status:</strong> <?php echo htmlspecialchars(ucfirst(str_replace('_', ' ', $selected['status'])), ENT_QUOTES, 'UTF-8'); ?></p><div><?php echo nl2br(htmlspecialchars($selected['message'], ENT_QUOTES, 'UTF-8')); ?></div></div>
                </div>
                <div class="card"><div class="card-header"><h3 class="card-title">Conversation</h3></div><div class="card-body">
                    <?php if (!$replies): ?><p>No replies yet.</p><?php endif; ?>
                    <?php foreach ($replies as $reply): ?>
                        <div style="border-left:3px solid #c4884b;margin:10px 0;padding:8px 12px;"><strong><?php echo htmlspecialchars($reply['admin_name'] ?: 'Faculty administrator', ENT_QUOTES, 'UTF-8'); ?></strong><small style="margin-left:8px;"><?php echo htmlspecialchars(formatDateTime($reply['created_at']), ENT_QUOTES, 'UTF-8'); ?></small><p><?php echo nl2br(htmlspecialchars($reply['reply_body'], ENT_QUOTES, 'UTF-8')); ?></p></div>
                    <?php endforeach; ?>
                    <form method="POST" action="<?php echo $inboxUrl . '?id=' . (int)$requestId; ?>">
                        <?php echo csrfField(); ?><input type="hidden" name="request_id" value="<?php echo (int)$requestId; ?>"><input type="hidden" name="action" value="reply">
                        <div class="form-group"><label for="reply">Reply to student</label><textarea id="reply" name="reply" class="form-control" rows="5" maxlength="10000" required></textarea></div>
                        <button class="btn btn-primary" type="submit">Send reply through IMS</button>
                    </form>
                    <form method="POST" action="<?php echo $inboxUrl . '?id=' . (int)$requestId; ?>" style="display:flex;gap:8px;align-items:end;margin-top:18px;">
                        <?php echo csrfField(); ?><input type="hidden" name="request_id" value="<?php echo (int)$requestId; ?>"><input type="hidden" name="action" value="set_status">
                        <div class="form-group" style="margin:0;"><label for="request-status">Update status</label><select id="request-status" name="status" class="form-control"><?php foreach (['in_progress', 'resolved', 'closed'] as $option): ?><option value="<?php echo $option; ?>" <?php echo $selected['status'] === $option ? 'selected' : ''; ?>><?php echo htmlspecialchars(ucfirst(str_replace('_', ' ', $option))); ?></option><?php endforeach; ?></select></div>
                        <button class="btn btn-secondary" type="submit">Update status</button>
                    </form>
                </div></div>
            <?php endif; ?>
        </div>
    </div>
</section>
