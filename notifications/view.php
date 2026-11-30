<?php
$pageTitle = 'Notification';

define('REQUIRE_LOGIN', true);

require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/auth_check.php';
require_once dirname(__DIR__) . '/includes/notify.php';

$notificationId = (int)($_GET['id'] ?? 0);
$notification = $notificationId > 0
    ? dbFetchOne(
        'SELECT notification_id, message, created_at
         FROM notifications
         WHERE notification_id = ? AND user_id = ?',
        [$notificationId, (int)$_SESSION['user_id']]
    )
    : null;

if (!$notification) {
    setFlash('error', 'That notification could not be found.');
    redirect(BASE_URL . '/' . rawurlencode((string)$_SESSION['role']) . '/notifications.php');
    exit;
}

markNotificationRead($notificationId, (int)$_SESSION['user_id']);
$inboxPath = '/' . rawurlencode((string)$_SESSION['role']) . '/notifications.php';

require_once dirname(__DIR__) . '/includes/header.php';
?>

<section class="notification-detail">
    <header class="notification-detail-header">
        <div>
            <p class="notification-detail-label">Notification</p>
            <h1>Message details</h1>
            <time datetime="<?php echo htmlspecialchars(date(DATE_ATOM, strtotime($notification['created_at']))); ?>">
                <?php echo htmlspecialchars(formatDateTime($notification['created_at'])); ?>
            </time>
        </div>
        <a class="btn btn-secondary" href="<?php echo BASE_URL . $inboxPath; ?>">Back to notifications</a>
    </header>

    <article class="notification-detail-message">
        <?php echo nl2br(htmlspecialchars($notification['message'], ENT_QUOTES, 'UTF-8')); ?>
    </article>
</section>

<style>
    .notification-detail { max-width: 820px; margin: 24px auto; }
    .notification-detail-header { display: flex; justify-content: space-between; align-items: flex-start; gap: 16px; flex-wrap: wrap; margin-bottom: 20px; }
    .notification-detail-label { color: var(--secondary-text); font-size: 13px; margin: 0 0 5px; }
    .notification-detail-header h1 { color: var(--primary-text); font-size: 24px; margin: 0 0 8px; }
    .notification-detail-header time { color: var(--secondary-text); font-size: 13px; }
    .notification-detail-message { background: var(--card-bg); border: 1px solid var(--border-color); border-radius: 10px; color: var(--primary-text); font-size: 16px; line-height: 1.7; padding: 24px; white-space: normal; }
    @media (max-width: 600px) { .notification-detail { margin: 16px 12px; } .notification-detail-message { padding: 18px; } }
</style>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
