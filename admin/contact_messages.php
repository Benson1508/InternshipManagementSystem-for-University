<?php
// admin/contact_messages.php - Contact Us inbox and reply management

define('REQUIRE_LOGIN', true);
define('REQUIRE_ADMIN', true);

require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/auth_check.php';
require_once dirname(__DIR__) . '/includes/mailer.php';

$pageTitle = 'Contact Us Inbox';
$pageSubtitle = 'Review messages sent through the public contact form';
$contactMessageId = max(0, (int)($_GET['id'] ?? $_POST['contact_message_id'] ?? 0));
$inboxUrl = BASE_URL . '/admin/contact_messages.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validateCsrf()) {
        setFlash('error', 'Security validation failed. Please try again.');
        redirect($contactMessageId > 0 ? $inboxUrl . '?id=' . $contactMessageId : $inboxUrl);
        exit;
    }

    $action = $_POST['action'] ?? '';
    $contactMessage = $contactMessageId > 0
        ? dbFetchOne('SELECT * FROM contact_messages WHERE contact_message_id = ?', [$contactMessageId])
        : null;

    if (!$contactMessage) {
        setFlash('error', 'The selected contact message could not be found.');
        redirect($inboxUrl);
        exit;
    }

    if ($action === 'reply') {
        $replyBody = trim($_POST['reply'] ?? '');
        if ($replyBody === '' || mb_strlen($replyBody) > 10000) {
            setFlash('error', 'Enter a reply of no more than 10,000 characters.');
            redirect($inboxUrl . '?id=' . $contactMessageId);
            exit;
        }

        $replyId = dbInsert('contact_message_replies', [
            'contact_message_id' => $contactMessageId,
            'admin_user_id' => (int)$_SESSION['user_id'],
            'reply_body' => $replyBody,
            'email_status' => 'pending',
            'created_at' => date('Y-m-d H:i:s')
        ]);
    } elseif ($action === 'retry_reply') {
        $replyId = max(0, (int)($_POST['reply_id'] ?? 0));
        $reply = dbFetchOne(
            "SELECT * FROM contact_message_replies
             WHERE contact_reply_id = ? AND contact_message_id = ? AND email_status = 'failed'",
            [$replyId, $contactMessageId]
        );
        if (!$reply) {
            setFlash('error', 'That reply is not available for retry.');
            redirect($inboxUrl . '?id=' . $contactMessageId);
            exit;
        }
        $replyBody = $reply['reply_body'];
        dbUpdate(
            'contact_message_replies',
            ['email_status' => 'pending'],
            'contact_reply_id = ? AND contact_message_id = ?',
            [$replyId, $contactMessageId]
        );
    } else {
        setFlash('error', 'Invalid contact inbox action.');
        redirect($inboxUrl . '?id=' . $contactMessageId);
        exit;
    }

    $safeReply = nl2br(htmlspecialchars($replyBody, ENT_QUOTES, 'UTF-8'));
    $plainReply = "Reply from the Internship Management System support team:\n\n{$replyBody}";
    $sent = sendEmail(
        $contactMessage['sender_email'],
        'Re: Contact Us message',
        '<p>' . $safeReply . '</p>',
        $plainReply
    );

    dbUpdate(
        'contact_message_replies',
        ['email_status' => $sent ? 'sent' : 'failed'],
        'contact_reply_id = ? AND contact_message_id = ?',
        [$replyId, $contactMessageId]
    );
    if ($sent) {
        dbUpdate(
            'contact_messages',
            ['is_read' => 1],
            'contact_message_id = ?',
            [$contactMessageId]
        );
        setFlash('success', 'Your reply was emailed to ' . $contactMessage['sender_email'] . '.');
    } else {
        error_log('Contact message reply email failed for reply ' . (int)$replyId . '.');
        setFlash('error', 'The reply was saved, but its email could not be delivered. Use Retry email on the saved reply to try again.');
    }

    redirect($inboxUrl . '?id=' . $contactMessageId);
    exit;
}

$unreadCount = (int)(dbFetchValue(
    'SELECT COUNT(*) FROM contact_messages WHERE is_read = 0'
) ?: 0);
$messageCount = (int)(dbFetchValue('SELECT COUNT(*) FROM contact_messages') ?: 0);
$messages = dbFetchAll(
    "SELECT cm.contact_message_id, cm.sender_email, cm.message, cm.is_read, cm.created_at,
            EXISTS(
                SELECT 1 FROM contact_message_replies cr
                WHERE cr.contact_message_id = cm.contact_message_id
                  AND cr.email_status = 'sent'
            ) AS has_sent_reply
     FROM contact_messages cm
     ORDER BY cm.created_at DESC
     LIMIT 100"
);

$selectedMessage = null;
$replies = [];
if ($contactMessageId > 0) {
    $selectedMessage = dbFetchOne(
        'SELECT * FROM contact_messages WHERE contact_message_id = ?',
        [$contactMessageId]
    );
    if ($selectedMessage) {
        if (!(int)$selectedMessage['is_read']) {
            $unreadCount = max(0, $unreadCount - 1);
        }
        dbUpdate(
            'contact_messages',
            ['is_read' => 1],
            'contact_message_id = ?',
            [$contactMessageId]
        );
        $selectedMessage['is_read'] = 1;
        $replies = dbFetchAll(
            "SELECT cr.*, u.email AS admin_email
             FROM contact_message_replies cr
             LEFT JOIN users u ON cr.admin_user_id = u.user_id
             WHERE cr.contact_message_id = ?
             ORDER BY cr.created_at ASC, cr.contact_reply_id ASC",
            [$contactMessageId]
        );
    }
}

require_once dirname(__DIR__) . '/includes/header.php';
?>

<section class="admin-contact-inbox" style="max-width: 1200px; margin: 0 auto;">
    <?php displayFlash(); ?>

    <div style="display: flex; justify-content: space-between; align-items: flex-start; gap: 16px; flex-wrap: wrap; margin-bottom: 20px;">
        <div>
            <h1>Contact Us Inbox</h1>
            <p><?php echo number_format($messageCount); ?> message(s),
                <?php echo number_format($unreadCount); ?> unread.</p>
        </div>
        <a class="btn btn-secondary" href="<?php echo BASE_URL; ?>/admin/dashboard.php">Back to Dashboard</a>
    </div>

    <div class="dashboard-row" style="align-items: flex-start;">
        <div class="dashboard-col" style="min-width: 280px; max-width: 390px;">
            <div class="card">
                <div class="card-header">
                    <h2 class="card-title">Messages</h2>
                </div>
                <div class="card-body" style="padding: 0;">
                    <?php if (!$messages): ?>
                        <p style="padding: 20px;">There are no contact messages yet.</p>
                    <?php else: ?>
                        <?php foreach ($messages as $messageRow): ?>
                            <a href="<?php echo $inboxUrl; ?>?id=<?php echo (int)$messageRow['contact_message_id']; ?>"
                               style="display: block; padding: 14px 18px; border-bottom: 1px solid var(--border-color); text-decoration: none; color: inherit; <?php echo (int)$messageRow['is_read'] ? '' : 'background: var(--accent-light);'; ?>">
                                <div style="display: flex; justify-content: space-between; gap: 8px;">
                                    <strong><?php echo htmlspecialchars($messageRow['sender_email'], ENT_QUOTES, 'UTF-8'); ?></strong>
                                    <?php if (!(int)$messageRow['is_read']): ?><span class="sidebar-badge">New</span><?php endif; ?>
                                </div>
                                <small><?php echo htmlspecialchars(formatDate($messageRow['created_at'], 'd M Y H:i')); ?>
                                    · <?php echo (int)$messageRow['has_sent_reply'] ? 'Replied' : 'Awaiting reply'; ?></small>
                                <p style="margin: 8px 0 0;"><?php
                                    $preview = preg_replace('/\s+/', ' ', $messageRow['message']);
                                    echo htmlspecialchars(mb_substr($preview, 0, 100), ENT_QUOTES, 'UTF-8');
                                    echo mb_strlen($preview) > 100 ? '…' : '';
                                ?></p>
                            </a>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div class="dashboard-col" style="min-width: 320px; flex: 1;">
            <?php if (!$selectedMessage): ?>
                <div class="card"><div class="card-body"><p>Select a message to view its conversation and reply.</p></div></div>
            <?php else: ?>
                <div class="card" style="margin-bottom: 16px;">
                    <div class="card-header">
                        <div>
                            <h2 class="card-title">Message from <?php echo htmlspecialchars($selectedMessage['sender_email'], ENT_QUOTES, 'UTF-8'); ?></h2>
                            <small><?php echo htmlspecialchars(formatDate($selectedMessage['created_at'], 'd M Y H:i')); ?></small>
                        </div>
                    </div>
                    <div class="card-body">
                        <div style="white-space: normal; overflow-wrap: anywhere;"><?php
                            echo nl2br(htmlspecialchars($selectedMessage['message'], ENT_QUOTES, 'UTF-8'));
                        ?></div>
                    </div>
                </div>

                <div class="card" style="margin-bottom: 16px;">
                    <div class="card-header"><h3 class="card-title">Conversation</h3></div>
                    <div class="card-body">
                        <?php if (!$replies): ?>
                            <p>No replies have been sent yet.</p>
                        <?php else: ?>
                            <?php foreach ($replies as $reply): ?>
                                <article style="padding: 14px 0; border-bottom: 1px solid var(--border-color);">
                                    <div style="display: flex; justify-content: space-between; gap: 10px; flex-wrap: wrap;">
                                        <strong>Admin reply</strong>
                                        <small><?php echo htmlspecialchars(formatDate($reply['created_at'], 'd M Y H:i')); ?>
                                            · <?php echo htmlspecialchars(ucfirst($reply['email_status'])); ?></small>
                                    </div>
                                    <div style="margin-top: 8px; overflow-wrap: anywhere;"><?php
                                        echo nl2br(htmlspecialchars($reply['reply_body'], ENT_QUOTES, 'UTF-8'));
                                    ?></div>
                                    <?php if ($reply['email_status'] === 'failed'): ?>
                                        <form method="POST" style="margin-top: 10px;">
                                            <?php echo csrfField(); ?>
                                            <input type="hidden" name="action" value="retry_reply">
                                            <input type="hidden" name="contact_message_id" value="<?php echo (int)$contactMessageId; ?>">
                                            <input type="hidden" name="reply_id" value="<?php echo (int)$reply['contact_reply_id']; ?>">
                                            <button class="btn btn-secondary btn-sm" type="submit">Retry email</button>
                                        </form>
                                    <?php endif; ?>
                                </article>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="card">
                    <div class="card-header"><h3 class="card-title">Send a reply</h3></div>
                    <div class="card-body">
                        <form method="POST" action="<?php echo $inboxUrl; ?>?id=<?php echo (int)$contactMessageId; ?>">
                            <?php echo csrfField(); ?>
                            <input type="hidden" name="action" value="reply">
                            <input type="hidden" name="contact_message_id" value="<?php echo (int)$contactMessageId; ?>">
                            <div class="form-group">
                                <label class="form-label" for="reply">Reply to <?php echo htmlspecialchars($selectedMessage['sender_email'], ENT_QUOTES, 'UTF-8'); ?></label>
                                <textarea class="form-control" id="reply" name="reply" rows="6" maxlength="10000" required></textarea>
                            </div>
                            <button class="btn btn-primary" type="submit" style="margin-top: 14px;">Send email reply</button>
                        </form>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </div>
</section>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
