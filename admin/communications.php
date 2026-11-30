<?php
$pageTitle = 'Communications';
$pageSubtitle = 'Send announcements to students and supervisors';

define('REQUIRE_LOGIN', true);
define('REQUIRE_ADMIN', true);

require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/auth_check.php';
require_once dirname(__DIR__) . '/includes/audit_log.php';
require_once dirname(__DIR__) . '/includes/email_queue.php';

$facultyId = getFacultyScope();
$errors = [];
$title = trim((string)($_POST['title'] ?? ''));
$message = trim((string)($_POST['message'] ?? ''));
$audience = trim((string)($_POST['audience'] ?? 'students'));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validateCsrf()) {
        $errors[] = 'Security validation failed. Refresh the page and try again.';
    }
    if (!in_array($audience, ['students', 'supervisors', 'all'], true)) {
        $errors[] = 'Choose a valid audience.';
    }
    if ($title === '' || strlen($title) > 180) {
        $errors[] = 'Enter a title of no more than 180 characters.';
    }
    if ($message === '' || strlen($message) > 20000) {
        $errors[] = 'Enter a message of no more than 20,000 characters.';
    }

    if (!$errors) {
        $audienceQueries = [];
        if ($audience === 'students' || $audience === 'all') {
            $sql = "SELECT u.user_id, u.email, s.full_name AS display_name, 'student' AS user_audience
                    FROM users u
                    JOIN students s ON s.user_id = u.user_id
                    WHERE u.role = 'student' AND u.status = 'active' AND u.is_deleted = 0";
            $params = [];
            if ($facultyId !== null) {
                $sql .= ' AND s.faculty_id = ?';
                $params[] = $facultyId;
            }
            $audienceQueries[] = [$sql, $params];
        }
        if ($audience === 'supervisors' || $audience === 'all') {
            $sql = "SELECT u.user_id, u.email,
                           COALESCE(NULLIF(TRIM(CONCAT_WS(' ', us.title, us.full_name)), ''), u.email) AS display_name,
                           'supervisor' AS user_audience
                    FROM users u
                    JOIN university_supervisors us ON us.user_id = u.user_id
                    WHERE u.role = 'supervisor' AND u.status = 'active' AND u.is_deleted = 0
                      AND us.status = 'active'";
            $params = [];
            if ($facultyId !== null) {
                $sql .= ' AND us.faculty_id = ?';
                $params[] = $facultyId;
            }
            $audienceQueries[] = [$sql, $params];
        }

        $recipients = [];
        foreach ($audienceQueries as [$sql, $params]) {
            $recipients = array_merge($recipients, dbFetchAll($sql, $params));
        }

        if (!$recipients) {
            $errors[] = 'There are no active recipients in the selected audience.';
        } elseif (!emailDeliveryQueueTableExists()) {
            $errors[] = 'Email delivery is not configured. Install database/20261126_add_email_delivery_queue.sql first.';
        } else {
            $transactionStarted = false;
            try {
                dbBeginTransaction();
                $transactionStarted = true;
                $announcementId = (int)dbInsert('communications_announcements', [
                    'title' => $title,
                    'message' => $message,
                    'audience' => $audience,
                    'faculty_id' => $facultyId,
                    'created_by' => (int)$_SESSION['user_id'],
                    'recipient_count' => count($recipients),
                    'created_at' => date('Y-m-d H:i:s'),
                ]);
                if ($announcementId <= 0) {
                    throw new RuntimeException('The announcement could not be saved.');
                }

                $sentNotifications = 0;
                $queuedEmails = 0;
                $failedEmails = 0;
                $announcementUrl = BASE_URL . '/notifications/announcement.php?id=' . $announcementId;
                foreach ($recipients as $recipient) {
                    $recipientName = trim((string)$recipient['display_name']);
                    if ($recipientName === '') {
                        $recipientName = 'there';
                    }
                    dbInsert('notifications', [
                        'user_id' => (int)$recipient['user_id'],
                        'message' => 'Announcement: ' . $title,
                        'link' => $announcementUrl,
                        'is_read' => 0,
                        'created_at' => date('Y-m-d H:i:s'),
                    ]);
                    $sentNotifications++;

                    if (!empty($recipient['email']) && filter_var($recipient['email'], FILTER_VALIDATE_EMAIL)) {
                        $safeName = htmlspecialchars($recipientName, ENT_QUOTES, 'UTF-8');
                        $safeTitle = htmlspecialchars($title, ENT_QUOTES, 'UTF-8');
                        $safeMessage = nl2br(htmlspecialchars($message, ENT_QUOTES, 'UTF-8'));
                        $safeUrl = htmlspecialchars($announcementUrl, ENT_QUOTES, 'UTF-8');
                        $emailBody = '<p>Hello ' . $safeName . ',</p><h2>' . $safeTitle .
                            '</h2><p>' . $safeMessage . '</p><p><a href="' . $safeUrl .
                            '">View announcement</a></p>';
                        $emailText = 'Hello ' . $recipientName . ",\n\n" . $title . "\n\n" .
                            $message . "\n\nView announcement: " . $announcementUrl;
                        if (queueEmail($recipient['email'], 'Announcement: ' . $title, $emailBody, $emailText) > 0) {
                            $queuedEmails++;
                        } else {
                            $failedEmails++;
                        }
                    }
                }

                logAction(
                    (int)$_SESSION['user_id'],
                    'sent_announcement',
                    'communications_announcement',
                    $announcementId,
                    'Sent announcement "' . $title . '" to ' . $audience . ' (' . count($recipients) . ' recipients).'
                );
                if (!dbCommit()) {
                    throw new RuntimeException('The announcement could not be committed.');
                }
                $transactionStarted = false;

                $summary = 'Announcement sent to ' . count($recipients) . ' recipient(s). ' .
                    $sentNotifications . ' dashboard notifications created; ' .
                    $queuedEmails . ' emails queued';
                if ($failedEmails > 0) {
                    $summary .= ', ' . $failedEmails . ' emails could not be queued';
                }
                $summary .= '. Emails are delivered by the scheduled mail worker.';
                setFlash($failedEmails > 0 ? 'warning' : 'success', $summary);
                redirect(BASE_URL . '/admin/communications.php');
                exit;
            } catch (Throwable $error) {
                if ($transactionStarted) {
                    dbRollback();
                }
                error_log('Announcement sending failed: ' . $error->getMessage());
                $errors[] = $error instanceof RuntimeException
                    ? $error->getMessage()
                    : 'The announcement could not be sent. No notifications or emails were recorded.';
            }
        }
    }
}

$recentSql = 'SELECT announcement_id, title, audience, recipient_count, created_at
              FROM communications_announcements';
$recentParams = [];
if ($facultyId !== null) {
    $recentSql .= ' WHERE faculty_id = ?';
    $recentParams[] = $facultyId;
}
$recentSql .= ' ORDER BY created_at DESC LIMIT 10';
$recentAnnouncements = dbFetchAll($recentSql, $recentParams);

require_once dirname(__DIR__) . '/includes/header.php';
?>

<section class="communications-page">
    <header class="communications-header">
        <div>
            <h1>Communications</h1>
            <p>Send announcements to students, supervisors, or both. Recipients receive a dashboard notification and an email. Replies are not required.</p>
        </div>
    </header>

    <?php displayFlash(); ?>
    <?php if ($errors): ?>
        <div class="alert alert-danger" role="alert">
            <?php foreach (array_unique($errors) as $error): ?>
                <p><?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></p>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <div class="communications-card">
        <h2>New announcement</h2>
        <form method="POST" action="<?php echo BASE_URL; ?>/admin/communications.php">
            <?php echo csrfField(); ?>
            <div class="form-group">
                <label for="audience">Audience</label>
                <select class="form-control" id="audience" name="audience" required>
                    <option value="students" <?php echo $audience === 'students' ? 'selected' : ''; ?>>Students</option>
                    <option value="supervisors" <?php echo $audience === 'supervisors' ? 'selected' : ''; ?>>Supervisors</option>
                    <option value="all" <?php echo $audience === 'all' ? 'selected' : ''; ?>>Students and supervisors</option>
                </select>
                <?php if ($facultyId !== null): ?>
                    <small>This faculty admin's communications are limited to users in their faculty.</small>
                <?php endif; ?>
            </div>
            <div class="form-group">
                <label for="title">Announcement title</label>
                <input class="form-control" id="title" name="title" maxlength="180" required
                       value="<?php echo htmlspecialchars($title, ENT_QUOTES, 'UTF-8'); ?>">
            </div>
            <div class="form-group">
                <label for="message">Message</label>
                <textarea class="form-control" id="message" name="message" rows="7" maxlength="20000" required><?php echo htmlspecialchars($message, ENT_QUOTES, 'UTF-8'); ?></textarea>
            </div>
            <button class="btn btn-primary" type="submit"
                    onclick="return confirm('Send this announcement to the selected audience by dashboard notification and email?');">
                Send announcement
            </button>
        </form>
    </div>

    <div class="communications-card communications-history">
        <h2>Recent announcements</h2>
        <?php if ($recentAnnouncements): ?>
            <div class="communications-table-wrap">
                <table class="communications-table">
                    <thead><tr><th>Title</th><th>Audience</th><th>Recipients</th><th>Sent</th></tr></thead>
                    <tbody>
                    <?php foreach ($recentAnnouncements as $announcement): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($announcement['title'], ENT_QUOTES, 'UTF-8'); ?></td>
                            <td><?php echo htmlspecialchars(ucfirst($announcement['audience'] === 'all' ? 'students and supervisors' : $announcement['audience']), ENT_QUOTES, 'UTF-8'); ?></td>
                            <td><?php echo number_format((int)$announcement['recipient_count']); ?></td>
                            <td><?php echo htmlspecialchars(formatDateTime($announcement['created_at']), ENT_QUOTES, 'UTF-8'); ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php else: ?>
            <p class="communications-empty">No announcements have been sent yet.</p>
        <?php endif; ?>
    </div>
</section>

<style>
    .communications-page { max-width: 1000px; margin: 0 auto; }
    .communications-header { margin-bottom: 20px; }
    .communications-header h1 { margin: 0 0 7px; color: var(--primary-text); font-size: 24px; }
    .communications-header p { color: var(--secondary-text); line-height: 1.6; margin: 0; }
    .communications-card { background: var(--card-bg); border: 1px solid var(--border-color); border-radius: 10px; padding: 22px; margin-bottom: 20px; }
    .communications-card h2 { color: var(--primary-text); font-size: 17px; margin: 0 0 18px; }
    .communications-card .form-group { margin-bottom: 16px; }
    .communications-card label { display: block; margin-bottom: 6px; color: var(--primary-text); font-size: 13px; font-weight: 600; }
    .communications-card small { display: block; margin-top: 6px; color: var(--secondary-text); }
    .communications-table-wrap { overflow-x: auto; }
    .communications-table { width: 100%; border-collapse: collapse; text-align: left; }
    .communications-table th, .communications-table td { border-bottom: 1px solid var(--border-color); padding: 12px; }
    .communications-table th { color: var(--secondary-text); font-size: 12px; text-transform: uppercase; }
    .communications-empty { color: var(--secondary-text); margin: 0; }
    @media (max-width: 600px) { .communications-page { padding: 0 12px; } .communications-card { padding: 18px; } }
</style>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
