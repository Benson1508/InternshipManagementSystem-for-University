<?php
require_once dirname(__DIR__) . '/bootstrap.php';
require_once dirname(__DIR__) . '/middleware/verify_token.php';
require_once dirname(__DIR__, 2) . '/includes/mailer.php';

$admin = requireApiUser();
if (empty($admin['is_admin'])) apiJson(['success' => false, 'message' => 'Administrator access required.'], 403);

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $messageId = max(0, (int)($_GET['id'] ?? 0));
    $unreadCount = (int)(dbFetchValue('SELECT COUNT(*) FROM contact_messages WHERE is_read = 0') ?: 0);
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
    if ($messageId > 0) {
        $selectedMessage = dbFetchOne(
            'SELECT * FROM contact_messages WHERE contact_message_id = ?',
            [$messageId]
        );
        if (!$selectedMessage) apiJson(['success' => false, 'message' => 'Contact message not found.'], 404);
        if (!(int)$selectedMessage['is_read']) $unreadCount = max(0, $unreadCount - 1);
        dbUpdate('contact_messages', ['is_read' => 1], 'contact_message_id = ?', [$messageId]);
        $selectedMessage['is_read'] = 1;
        $replies = dbFetchAll(
            "SELECT cr.*, u.email AS admin_email
             FROM contact_message_replies cr
             LEFT JOIN users u ON cr.admin_user_id = u.user_id
             WHERE cr.contact_message_id = ?
             ORDER BY cr.created_at ASC, cr.contact_reply_id ASC",
            [$messageId]
        );
    }
    apiJson([
        'success' => true,
        'messages' => $messages,
        'unread_count' => $unreadCount,
        'selected_message' => $selectedMessage,
        'replies' => $replies,
    ]);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') apiJson(['success' => false, 'message' => 'GET or POST is required.'], 405);
$body = apiRequestBody();
$messageId = max(0, (int)($body['contact_message_id'] ?? 0));
$action = $body['action'] ?? '';
$contactMessage = $messageId > 0
    ? dbFetchOne('SELECT * FROM contact_messages WHERE contact_message_id = ?', [$messageId])
    : null;
if (!$contactMessage) apiJson(['success' => false, 'message' => 'Contact message not found.'], 404);

if ($action === 'reply') {
    $replyBody = trim((string)($body['reply'] ?? ''));
    if ($replyBody === '' || mb_strlen($replyBody) > 10000) {
        apiJson(['success' => false, 'message' => 'Enter a reply of no more than 10,000 characters.'], 422);
    }
    $replyId = (int)dbInsert('contact_message_replies', [
        'contact_message_id' => $messageId,
        'admin_user_id' => (int)$admin['sub'],
        'reply_body' => $replyBody,
        'email_status' => 'pending',
        'created_at' => date('Y-m-d H:i:s'),
    ]);
} elseif ($action === 'retry_reply') {
    $replyId = max(0, (int)($body['reply_id'] ?? 0));
    $reply = dbFetchOne(
        "SELECT * FROM contact_message_replies
         WHERE contact_reply_id = ? AND contact_message_id = ? AND email_status = 'failed'",
        [$replyId, $messageId]
    );
    if (!$reply) apiJson(['success' => false, 'message' => 'That reply is not available for retry.'], 422);
    $replyBody = $reply['reply_body'];
    dbUpdate(
        'contact_message_replies',
        ['email_status' => 'pending'],
        'contact_reply_id = ? AND contact_message_id = ?',
        [$replyId, $messageId]
    );
} else {
    apiJson(['success' => false, 'message' => 'Invalid contact inbox action.'], 422);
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
    [$replyId, $messageId]
);
if ($sent) {
    dbUpdate('contact_messages', ['is_read' => 1], 'contact_message_id = ?', [$messageId]);
    apiJson(['success' => true, 'message' => 'Your reply was emailed to ' . $contactMessage['sender_email'] . '.', 'email_status' => 'sent']);
}

error_log('Contact message reply email failed for reply ' . $replyId . '.');
apiJson([
    'success' => true,
    'message' => 'The reply was saved, but its email could not be delivered. Use Retry email on the saved reply to try again.',
    'email_status' => 'failed',
]);
