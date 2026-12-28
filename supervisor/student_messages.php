<?php
$pageTitle = 'Student Messages';
$pageSubtitle = 'Messages sent by your assigned students';

define('REQUIRE_LOGIN', true);
define('REQUIRE_ROLE', 'supervisor');

require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/auth_check.php';

$supervisor = dbFetchOne(
    'SELECT supervisor_id, full_name FROM university_supervisors WHERE user_id = ?',
    [(int)$_SESSION['user_id']]
);

if (!$supervisor) {
    setFlash('error', 'Supervisor profile not found. Please contact an administrator.');
    redirect(BASE_URL . '/supervisor/dashboard.php');
    exit;
}

$supervisorId = (int)$supervisor['supervisor_id'];
$errors = [];
$postedReply = isset($_POST['reply_body']) && is_string($_POST['reply_body'])
    ? trim($_POST['reply_body'])
    : '';
$postedMessageId = isset($_POST['message_id']) && is_scalar($_POST['message_id'])
    ? (int)$_POST['message_id']
    : 0;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validateCsrf()) {
        $errors[] = 'Security validation failed. Please refresh and try again.';
    }
    if (!in_array($_POST['action'] ?? '', ['reply'], true)) {
        $errors[] = 'Choose a valid message action.';
    }
    if ($postedMessageId <= 0) {
        $errors[] = 'Select a valid student message to reply to.';
    }
    if (mb_strlen($postedReply, 'UTF-8') < 5 || mb_strlen($postedReply, 'UTF-8') > 4000) {
        $errors[] = 'Your reply must be between 5 and 4,000 characters.';
    }

    if (!$errors) {
        $replyTarget = dbFetchOne(
            "SELECT m.message_id, m.student_id, s.user_id AS student_user_id,
                    s.full_name AS student_name
             FROM supervisor_messages m
             JOIN students s ON s.student_id = m.student_id
             WHERE m.message_id = ? AND m.supervisor_id = ?",
            [$postedMessageId, $supervisorId]
        );

        if (!$replyTarget) {
            $errors[] = 'This message is not available in your inbox.';
        } else {
            $transactionStarted = false;
            try {
                if (!dbBeginTransaction()) {
                    throw new RuntimeException('Supervisor reply transaction could not be started.');
                }
                $transactionStarted = true;
                $replyId = (int)dbInsert('supervisor_message_replies', [
                    'message_id' => (int)$replyTarget['message_id'],
                    'supervisor_id' => $supervisorId,
                    'reply_body' => $postedReply,
                    'created_at' => date('Y-m-d H:i:s'),
                ]);
                if ($replyId <= 0) {
                    throw new RuntimeException('Supervisor reply insert returned no reply ID.');
                }

                $notificationId = createNotification(
                    (int)$replyTarget['student_user_id'],
                    $supervisor['full_name'] . ' replied to your message.',
                    BASE_URL . '/student/my_supervisor.php?message_id=' . (int)$replyTarget['message_id']
                        . '#student-message-' . (int)$replyTarget['message_id']
                );
                if (!$notificationId) {
                    throw new RuntimeException('Student reply notification could not be created.');
                }
                if (!dbCommit()) {
                    throw new RuntimeException('Supervisor reply transaction could not be committed.');
                }
                $transactionStarted = false;

                setFlash('success', 'Your reply has been sent to the student.');
                redirect(BASE_URL . '/supervisor/student_messages.php?id=' . (int)$replyTarget['message_id']);
                exit;
            } catch (Throwable $exception) {
                if ($transactionStarted && db()->getConnection()->inTransaction()) {
                    dbRollback();
                }
                error_log('Supervisor student-message reply failed: ' . $exception->getMessage());
                $errors[] = 'Your reply could not be sent. Please try again.';
            }
        }
    }
}

$messageIdValue = $_GET['id'] ?? $postedMessageId;
$messageId = is_scalar($messageIdValue) ? (int)$messageIdValue : 0;
$selectedMessage = null;
$replies = [];

if ($messageId > 0) {
    $selectedMessage = dbFetchOne(
        "SELECT m.message_id, m.message_body, m.created_at, m.read_at,
                s.full_name AS student_name, s.student_number, s.registration_number,
                s.email AS student_email,
                i.title AS internship_title, e.company_name
         FROM supervisor_messages m
         JOIN students s ON s.student_id = m.student_id
         JOIN internships i ON i.internship_id = m.internship_id
         JOIN employers e ON e.employer_id = i.employer_id
         WHERE m.message_id = ? AND m.supervisor_id = ?",
        [$messageId, $supervisorId]
    );

    if (!$selectedMessage) {
        setFlash('error', 'Message not found.');
        redirect(BASE_URL . '/supervisor/student_messages.php');
        exit;
    }

    if (empty($selectedMessage['read_at'])) {
        dbExecute(
            'UPDATE supervisor_messages SET read_at = NOW() WHERE message_id = ? AND supervisor_id = ? AND read_at IS NULL',
            [$messageId, $supervisorId]
        );
        $selectedMessage['read_at'] = date('Y-m-d H:i:s');
    }

    $replies = dbFetchAll(
        "SELECT r.reply_id, r.reply_body, r.created_at, us.full_name AS supervisor_name
         FROM supervisor_message_replies r
         JOIN university_supervisors us ON us.supervisor_id = r.supervisor_id
         WHERE r.message_id = ? AND r.supervisor_id = ?
         ORDER BY r.created_at ASC, r.reply_id ASC",
        [$messageId, $supervisorId]
    );
}

$messages = dbFetchAll(
    "SELECT m.message_id, m.message_body, m.created_at, m.read_at,
            s.full_name AS student_name, s.student_number,
            i.title AS internship_title, e.company_name,
            (SELECT COUNT(*) FROM supervisor_message_replies r WHERE r.message_id = m.message_id) AS reply_count
     FROM supervisor_messages m
     JOIN students s ON s.student_id = m.student_id
     JOIN internships i ON i.internship_id = m.internship_id
     JOIN employers e ON e.employer_id = i.employer_id
     WHERE m.supervisor_id = ?
     ORDER BY m.created_at DESC, m.message_id DESC",
    [$supervisorId]
);

require_once dirname(__DIR__) . '/includes/header.php';
?>

<div class="student-messages-page" style="display:grid;grid-template-columns:minmax(280px, 0.8fr) minmax(0, 1.2fr);gap:1.25rem;">
    <?php foreach ($errors as $error): ?>
        <div class="alert alert-danger" style="grid-column:1 / -1;" role="alert"><?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></div>
    <?php endforeach; ?>

    <section class="card">
        <div class="card-header"><h3>Inbox (<?php echo count($messages); ?>)</h3></div>
        <div class="card-body">
            <?php if (!$messages): ?>
                <p>No student messages yet. New messages will also appear on your dashboard.</p>
            <?php else: ?>
                <?php foreach ($messages as $message): ?>
                    <a
                        href="<?php echo BASE_URL; ?>/supervisor/student_messages.php?id=<?php echo (int)$message['message_id']; ?>"
                        style="display:block;padding:0.9rem 0;border-bottom:1px solid var(--border-color);color:inherit;text-decoration:none;"
                    >
                        <strong><?php echo htmlspecialchars($message['student_name'], ENT_QUOTES, 'UTF-8'); ?></strong>
                        <?php if (empty($message['read_at'])): ?>
                            <span class="status-badge pending">Unread</span>
                        <?php endif; ?>
                        <div><?php echo htmlspecialchars($message['internship_title'], ENT_QUOTES, 'UTF-8'); ?> · <?php echo htmlspecialchars($message['company_name'], ENT_QUOTES, 'UTF-8'); ?></div>
                        <small><?php echo htmlspecialchars(formatDateTime($message['created_at']), ENT_QUOTES, 'UTF-8'); ?></small>
                        <?php if ((int)$message['reply_count'] > 0): ?>
                            <small> · <?php echo (int)$message['reply_count']; ?> repl<?php echo (int)$message['reply_count'] === 1 ? 'y' : 'ies'; ?></small>
                        <?php endif; ?>
                    </a>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </section>

    <section class="card" id="message-detail">
        <div class="card-header"><h3>Message details</h3></div>
        <div class="card-body">
            <?php if (!$selectedMessage): ?>
                <p>Select a message from your inbox to read it.</p>
            <?php else: ?>
                <p><strong>From:</strong> <?php echo htmlspecialchars($selectedMessage['student_name'], ENT_QUOTES, 'UTF-8'); ?></p>
                <p>
                    <strong>Student number:</strong> <?php echo htmlspecialchars($selectedMessage['student_number'], ENT_QUOTES, 'UTF-8'); ?>
                    <?php if (!empty($selectedMessage['registration_number'])): ?>
                        · <strong>Registration number:</strong> <?php echo htmlspecialchars($selectedMessage['registration_number'], ENT_QUOTES, 'UTF-8'); ?>
                    <?php endif; ?>
                </p>
                <?php if (!empty($selectedMessage['student_email'])): ?>
                    <p><strong>Email:</strong> <a href="mailto:<?php echo htmlspecialchars($selectedMessage['student_email'], ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars($selectedMessage['student_email'], ENT_QUOTES, 'UTF-8'); ?></a></p>
                <?php endif; ?>
                <p><strong>Internship:</strong> <?php echo htmlspecialchars($selectedMessage['internship_title'], ENT_QUOTES, 'UTF-8'); ?> at <?php echo htmlspecialchars($selectedMessage['company_name'], ENT_QUOTES, 'UTF-8'); ?></p>
                <p><strong>Received:</strong> <?php echo htmlspecialchars(formatDateTime($selectedMessage['created_at']), ENT_QUOTES, 'UTF-8'); ?></p>
                <div style="white-space:pre-wrap;overflow-wrap:anywhere;padding:1rem;background:var(--page-bg);border-radius:var(--radius-md);"><?php echo htmlspecialchars($selectedMessage['message_body'], ENT_QUOTES, 'UTF-8'); ?></div>

                <h4 style="margin-top:1.5rem;">Conversation</h4>
                <?php if (!$replies): ?>
                    <p>No reply has been sent yet.</p>
                <?php else: ?>
                    <?php foreach ($replies as $reply): ?>
                        <div style="white-space:pre-wrap;overflow-wrap:anywhere;padding:1rem;margin-bottom:0.75rem;background:var(--page-bg);border-radius:var(--radius-md);">
                            <strong><?php echo htmlspecialchars($reply['supervisor_name'], ENT_QUOTES, 'UTF-8'); ?></strong>
                            <small> · <?php echo htmlspecialchars(formatDateTime($reply['created_at']), ENT_QUOTES, 'UTF-8'); ?></small>
                            <div><?php echo htmlspecialchars($reply['reply_body'], ENT_QUOTES, 'UTF-8'); ?></div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>

                <form method="POST" action="<?php echo BASE_URL; ?>/supervisor/student_messages.php?id=<?php echo (int)$selectedMessage['message_id']; ?>">
                    <?php echo csrfField(); ?>
                    <input type="hidden" name="action" value="reply">
                    <input type="hidden" name="message_id" value="<?php echo (int)$selectedMessage['message_id']; ?>">
                    <div class="form-group">
                        <label for="reply-body">Reply to this student</label>
                        <textarea id="reply-body" name="reply_body" class="form-control" rows="5" maxlength="4000" required><?php echo htmlspecialchars($postedReply, ENT_QUOTES, 'UTF-8'); ?></textarea>
                    </div>
                    <button type="submit" class="btn btn-primary">Send reply</button>
                </form>
            <?php endif; ?>
        </div>
    </section>
</div>

<style>
@media (max-width: 760px) {
    .student-messages-page {
        grid-template-columns: 1fr !important;
    }
}
</style>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
