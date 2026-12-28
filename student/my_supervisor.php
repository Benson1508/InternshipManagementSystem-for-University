<?php
$pageTitle = 'My Supervisor';
$pageSubtitle = 'View your assigned supervisor and send them a message';

define('REQUIRE_LOGIN', true);
define('REQUIRE_ROLE', 'student');

require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/auth_check.php';

$mySupervisorStudent = dbFetchOne(
    'SELECT student_id, full_name FROM students WHERE user_id = ?',
    [(int)$_SESSION['user_id']]
);

if (!$mySupervisorStudent) {
    setFlash('error', 'Student profile not found. Please contact an administrator.');
    redirect(BASE_URL . '/auth/logout.php');
    exit;
}

$studentId = (int)$mySupervisorStudent['student_id'];
$errors = [];
$postedAssignmentId = (int)($_POST['assignment_id'] ?? 0);
$postedMessage = isset($_POST['message']) && is_string($_POST['message'])
    ? trim($_POST['message'])
    : '';

$assignments = dbFetchAll(
    "SELECT sa.assignment_id, sa.supervisor_id,
            i.internship_id, i.title AS internship_title, i.status AS internship_status,
            e.company_name,
            us.full_name AS supervisor_name, us.title AS supervisor_title,
            us.email AS supervisor_email, us.phone AS supervisor_phone,
            us.status AS supervisor_status,
            su.user_id AS supervisor_user_id, su.status AS supervisor_user_status,
            su.is_deleted AS supervisor_user_deleted
     FROM supervisor_assignments sa
     JOIN internships i ON i.internship_id = sa.internship_id
     JOIN employers e ON e.employer_id = i.employer_id
     JOIN university_supervisors us ON us.supervisor_id = sa.supervisor_id
     JOIN users su ON su.user_id = us.user_id
     WHERE i.student_id = ?
       AND sa.status = 'active'
       AND i.is_deleted = 0
     ORDER BY i.start_date DESC, sa.assignment_id DESC",
    [$studentId]
);

$assignmentsById = [];
foreach ($assignments as $assignment) {
    $assignmentsById[(int)$assignment['assignment_id']] = $assignment;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validateCsrf()) {
        $errors[] = 'Security validation failed. Please try again.';
    }

    if ($postedAssignmentId <= 0 || !isset($assignmentsById[$postedAssignmentId])) {
        $errors[] = 'Select a current supervisor assignment before sending a message.';
    }
    if (mb_strlen($postedMessage, 'UTF-8') < 5 || mb_strlen($postedMessage, 'UTF-8') > 4000) {
        $errors[] = 'Your message must be between 5 and 4,000 characters.';
    }

    if (!$errors) {
        $assignment = dbFetchOne(
            "SELECT sa.assignment_id, sa.supervisor_id, i.internship_id,
                    us.user_id AS supervisor_user_id
             FROM supervisor_assignments sa
             JOIN internships i ON i.internship_id = sa.internship_id
             JOIN university_supervisors us ON us.supervisor_id = sa.supervisor_id
             JOIN users su ON su.user_id = us.user_id
             WHERE sa.assignment_id = ?
               AND sa.status = 'active'
               AND i.student_id = ?
               AND i.is_deleted = 0
               AND us.status = 'active'
               AND su.status = 'active'
               AND su.is_deleted = 0",
            [$postedAssignmentId, $studentId]
        );

        if (!$assignment) {
            $errors[] = 'This supervisor is not currently available for messages. Please contact your administrator.';
        } else {
            try {
                if (!dbBeginTransaction()) {
                    throw new RuntimeException('Supervisor message transaction could not be started.');
                }
                $messageId = (int)dbInsert('supervisor_messages', [
                    'assignment_id' => (int)$assignment['assignment_id'],
                    'internship_id' => (int)$assignment['internship_id'],
                    'student_id' => $studentId,
                    'supervisor_id' => (int)$assignment['supervisor_id'],
                    'message_body' => $postedMessage,
                    'created_at' => date('Y-m-d H:i:s'),
                    'read_at' => null,
                ]);

                if ($messageId <= 0) {
                    throw new RuntimeException('Supervisor message insert returned no message ID.');
                }

                $notificationId = createNotification(
                    (int)$assignment['supervisor_user_id'],
                    'New message from ' . $mySupervisorStudent['full_name'] . ' about an internship.',
                    BASE_URL . '/supervisor/student_messages.php?id=' . $messageId
                );
                if (!$notificationId) {
                    throw new RuntimeException('Supervisor message notification could not be created.');
                }
                if (!dbCommit()) {
                    throw new RuntimeException('Supervisor message transaction could not be committed.');
                }

                setFlash('success', 'Your message has been sent to your supervisor.');
                redirect(BASE_URL . '/student/my_supervisor.php');
                exit;
            } catch (Throwable $exception) {
                if (db()->getConnection()->inTransaction()) {
                    dbRollback();
                }
                error_log('Student supervisor message failed: ' . $exception->getMessage());
                $errors[] = 'Your message could not be sent. Please try again.';
            }
        }
    }
}

$selectedStudentMessageId = isset($_GET['message_id']) && is_scalar($_GET['message_id'])
    ? (int)$_GET['message_id']
    : 0;
$threadRows = dbFetchAll(
    "SELECT m.message_id, m.message_body, m.created_at,
            i.title AS internship_title, e.company_name,
            message_supervisor.full_name AS original_supervisor_name,
            r.reply_id, r.reply_body, r.created_at AS reply_created_at,
            reply_supervisor.full_name AS reply_supervisor_name
     FROM supervisor_messages m
     JOIN internships i ON i.internship_id = m.internship_id
     JOIN employers e ON e.employer_id = i.employer_id
     JOIN university_supervisors message_supervisor
       ON message_supervisor.supervisor_id = m.supervisor_id
     LEFT JOIN supervisor_message_replies r ON r.message_id = m.message_id
     LEFT JOIN university_supervisors reply_supervisor
       ON reply_supervisor.supervisor_id = r.supervisor_id
     WHERE m.student_id = ?
     ORDER BY m.created_at DESC, m.message_id DESC, r.created_at ASC, r.reply_id ASC",
    [$studentId]
);
$messageThreads = [];
foreach ($threadRows as $threadRow) {
    $threadId = (int)$threadRow['message_id'];
    if (!isset($messageThreads[$threadId])) {
        $messageThreads[$threadId] = [
            'message_id' => $threadId,
            'message_body' => $threadRow['message_body'],
            'created_at' => $threadRow['created_at'],
            'internship_title' => $threadRow['internship_title'],
            'company_name' => $threadRow['company_name'],
            'supervisor_name' => $threadRow['original_supervisor_name'],
            'replies' => [],
        ];
    }
    if ($threadRow['reply_id'] !== null) {
        $messageThreads[$threadId]['replies'][] = [
            'reply_body' => $threadRow['reply_body'],
            'created_at' => $threadRow['reply_created_at'],
            'supervisor_name' => $threadRow['reply_supervisor_name'],
        ];
    }
}

require_once dirname(__DIR__) . '/includes/header.php';
?>

<div class="my-supervisor-page">
    <?php foreach ($errors as $error): ?>
        <div class="alert alert-danger"><?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></div>
    <?php endforeach; ?>

    <?php if (!$assignments): ?>
        <div class="card">
            <div class="card-body">
                <h3>No supervisor assigned yet</h3>
                <p>Your supervisor's contact details and messaging form will appear here once an administrator assigns a supervisor.</p>
            </div>
        </div>
    <?php else: ?>
        <?php foreach ($assignments as $assignment): ?>
            <?php
            $canMessage = $assignment['supervisor_status'] === 'active'
                && $assignment['supervisor_user_status'] === 'active'
                && (int)$assignment['supervisor_user_deleted'] === 0;
            $assignmentId = (int)$assignment['assignment_id'];
            ?>
            <section class="card" style="margin-bottom:1.25rem;">
                <div class="card-header">
                    <h3><?php echo htmlspecialchars($assignment['supervisor_title'] ? $assignment['supervisor_title'] . ' ' . $assignment['supervisor_name'] : $assignment['supervisor_name'], ENT_QUOTES, 'UTF-8'); ?></h3>
                </div>
                <div class="card-body">
                    <p>
                        <strong>Internship:</strong>
                        <?php echo htmlspecialchars($assignment['internship_title'], ENT_QUOTES, 'UTF-8'); ?>
                        at <?php echo htmlspecialchars($assignment['company_name'], ENT_QUOTES, 'UTF-8'); ?>
                    </p>
                    <p>
                        <strong>Email:</strong>
                        <?php if (!empty($assignment['supervisor_email'])): ?>
                            <a href="mailto:<?php echo htmlspecialchars($assignment['supervisor_email'], ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars($assignment['supervisor_email'], ENT_QUOTES, 'UTF-8'); ?></a>
                        <?php else: ?>
                            Not provided
                        <?php endif; ?>
                    </p>
                    <p>
                        <strong>Phone:</strong>
                        <?php if (!empty($assignment['supervisor_phone'])): ?>
                            <a href="tel:<?php echo htmlspecialchars($assignment['supervisor_phone'], ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars($assignment['supervisor_phone'], ENT_QUOTES, 'UTF-8'); ?></a>
                        <?php else: ?>
                            Not provided
                        <?php endif; ?>
                    </p>

                    <?php if ($canMessage): ?>
                        <form method="POST" action="<?php echo BASE_URL; ?>/student/my_supervisor.php">
                            <?php echo csrfField(); ?>
                            <input type="hidden" name="assignment_id" value="<?php echo $assignmentId; ?>">
                            <div class="form-group">
                                <label for="message-<?php echo $assignmentId; ?>">Message your supervisor</label>
                                <textarea
                                    id="message-<?php echo $assignmentId; ?>"
                                    name="message"
                                    class="form-control"
                                    rows="5"
                                    maxlength="4000"
                                    required
                                    <?php echo $postedAssignmentId === $assignmentId ? 'autofocus' : ''; ?>
                                ><?php echo $postedAssignmentId === $assignmentId ? htmlspecialchars($postedMessage, ENT_QUOTES, 'UTF-8') : ''; ?></textarea>
                            </div>
                            <button type="submit" class="btn btn-primary">Send message</button>
                        </form>
                    <?php else: ?>
                        <p class="alert alert-warning">Messaging is unavailable because this supervisor account is inactive. Please contact your administrator.</p>
                    <?php endif; ?>

                </div>
            </section>
        <?php endforeach; ?>
    <?php endif; ?>

    <section class="card" style="margin-bottom:1.25rem;">
        <div class="card-header"><h3>Messages with your supervisors</h3></div>
        <div class="card-body">
            <?php if (!$messageThreads): ?>
                <p>You have not sent any supervisor messages yet.</p>
            <?php else: ?>
                <?php foreach ($messageThreads as $thread): ?>
                    <?php $threadId = (int)$thread['message_id']; ?>
                    <details
                        id="student-message-<?php echo $threadId; ?>"
                        <?php echo $selectedStudentMessageId === $threadId ? 'open' : ''; ?>
                        style="padding:0.9rem 0;border-bottom:1px solid var(--border-color);"
                    >
                        <summary style="cursor:pointer;font-weight:600;">
                            <?php echo htmlspecialchars($thread['supervisor_name'], ENT_QUOTES, 'UTF-8'); ?>
                            · <?php echo htmlspecialchars($thread['internship_title'], ENT_QUOTES, 'UTF-8'); ?>
                            at <?php echo htmlspecialchars($thread['company_name'], ENT_QUOTES, 'UTF-8'); ?>
                            · <?php echo htmlspecialchars(formatDateTime($thread['created_at']), ENT_QUOTES, 'UTF-8'); ?>
                            <?php if ($thread['replies']): ?>
                                <span class="status-badge approved"><?php echo count($thread['replies']); ?> repl<?php echo count($thread['replies']) === 1 ? 'y' : 'ies'; ?></span>
                            <?php endif; ?>
                        </summary>
                        <div style="margin-top:0.75rem;">
                            <p><strong>Your message</strong></p>
                            <div style="white-space:pre-wrap;overflow-wrap:anywhere;padding:1rem;background:var(--page-bg);border-radius:var(--radius-md);"><?php echo htmlspecialchars($thread['message_body'], ENT_QUOTES, 'UTF-8'); ?></div>
                            <?php if (!$thread['replies']): ?>
                                <p class="text-muted">Your supervisor has not replied yet.</p>
                            <?php else: ?>
                                <?php foreach ($thread['replies'] as $reply): ?>
                                    <div style="white-space:pre-wrap;overflow-wrap:anywhere;padding:1rem;margin-top:0.75rem;background:var(--page-bg);border-radius:var(--radius-md);">
                                        <strong><?php echo htmlspecialchars($reply['supervisor_name'], ENT_QUOTES, 'UTF-8'); ?></strong>
                                        <small> · <?php echo htmlspecialchars(formatDateTime($reply['created_at']), ENT_QUOTES, 'UTF-8'); ?></small>
                                        <div><?php echo htmlspecialchars($reply['reply_body'], ENT_QUOTES, 'UTF-8'); ?></div>
                                    </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                    </details>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </section>
</div>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
