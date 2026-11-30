<?php
// admin/notifications.php - Admin notification inbox

$pageTitle = 'Notifications';
$pageSubtitle = 'Your recent alerts and updates';

define('REQUIRE_LOGIN', true);
define('REQUIRE_ADMIN', true);

require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/auth_check.php';
require_once dirname(__DIR__) . '/includes/notify.php';

$userId = (int)$_SESSION['user_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validateCsrf()) {
        setFlash('error', 'Security validation failed. Please try again.');
        redirect(BASE_URL . '/admin/notifications.php');
        exit;
    }

    $action = $_POST['action'] ?? '';

    if ($action === 'mark_read') {
        $notificationId = (int)($_POST['notification_id'] ?? 0);
        if ($notificationId > 0) {
            markNotificationRead($notificationId, $userId);
        }

        $redirectTo = $_POST['redirect_to'] ?? '';
        if ($redirectTo !== '' && strpos($redirectTo, BASE_URL . '/') === 0) {
            redirect($redirectTo);
            exit;
        }
        if (strpos($redirectTo, '/admin/supervisors/view_assignment.php?') === 0) {
            redirect(BASE_URL . $redirectTo);
            exit;
        }

        setFlash('success', 'Notification marked as read.');
    } elseif ($action === 'mark_all_read') {
        $count = markAllNotificationsRead($userId);
        setFlash('success', $count > 0
            ? "Marked {$count} notification" . ($count === 1 ? '' : 's') . ' as read.'
            : 'No unread notifications to mark.');
    } elseif ($action === 'delete') {
        $notificationId = (int)($_POST['notification_id'] ?? 0);
        if ($notificationId > 0) {
            deleteNotification($notificationId, $userId);
            setFlash('success', 'Notification deleted.');
        }
    } elseif ($action === 'delete_all') {
        $count = deleteAllNotifications($userId);
        setFlash('success', $count > 0
            ? "Deleted {$count} notification" . ($count === 1 ? '' : 's') . '.'
            : 'No notifications to delete.');
    } else {
        setFlash('error', 'Invalid notification action.');
    }

    redirect(BASE_URL . '/admin/notifications.php');
    exit;
}

$filter = isset($_GET['filter']) ? trim($_GET['filter']) : 'all';
if (!in_array($filter, ['all', 'unread'], true)) {
    $filter = 'all';
}

$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 20;
$unreadCount = getUnreadNotificationCount($userId);
$totalCount = (int)(dbFetchValue(
    'SELECT COUNT(*) FROM notifications WHERE user_id = ?',
    [$userId]
) ?: 0);
$filteredCount = $filter === 'unread' ? $unreadCount : $totalCount;
$totalPages = max(1, (int)ceil($filteredCount / $perPage));
$page = min($page, $totalPages);
$notifications = getUserNotifications(
    $userId,
    $perPage,
    ($page - 1) * $perPage,
    $filter === 'unread'
);

require_once dirname(__DIR__) . '/includes/header.php';
?>

<section class="admin-notifications" style="max-width: 1000px; margin: 0 auto;">
    <div style="display: flex; justify-content: space-between; align-items: center; gap: 16px; flex-wrap: wrap;">
        <div>
            <h1>Notifications</h1>
            <p><?php echo $unreadCount > 0
                ? 'You have ' . (int)$unreadCount . ' unread notification' . ($unreadCount === 1 ? '' : 's') . '.'
                : "You're all caught up."; ?></p>
        </div>
        <a class="btn btn-secondary" href="<?php echo BASE_URL; ?>/admin/dashboard.php">Back to Dashboard</a>
    </div>

    <div style="display: flex; justify-content: space-between; align-items: center; gap: 12px; margin: 20px 0;">
        <nav aria-label="Notification filter">
            <a class="btn <?php echo $filter === 'all' ? 'btn-primary' : 'btn-secondary'; ?>"
               href="<?php echo BASE_URL; ?>/admin/notifications.php">All (<?php echo $totalCount; ?>)</a>
            <a class="btn <?php echo $filter === 'unread' ? 'btn-primary' : 'btn-secondary'; ?>"
               href="<?php echo BASE_URL; ?>/admin/notifications.php?filter=unread">Unread (<?php echo $unreadCount; ?>)</a>
        </nav>
        <?php if ($totalCount > 0): ?>
            <div style="display: flex; gap: 8px; flex-wrap: wrap;">
                <?php if ($unreadCount > 0): ?>
                    <form method="POST">
                        <?php echo csrfField(); ?>
                        <input type="hidden" name="action" value="mark_all_read">
                        <button class="btn btn-secondary" type="submit">Mark all as read</button>
                    </form>
                <?php endif; ?>
                <form method="POST" onsubmit="return confirm('Delete all notifications? This cannot be undone.');">
                    <?php echo csrfField(); ?>
                    <input type="hidden" name="action" value="delete_all">
                    <button class="btn btn-secondary" type="submit">Clear all</button>
                </form>
            </div>
        <?php endif; ?>
    </div>

    <?php if (!$notifications): ?>
        <div class="card"><div class="card-body"><p>No notifications to display.</p></div></div>
    <?php else: ?>
        <?php foreach ($notifications as $notification):
            $notificationId = (int)$notification['notification_id'];
            $openUrl = $notification['link'];
            if (stripos($notification['message'], 'internship period') !== false) {
                $openUrl = BASE_URL . '/notifications/view.php?id=' . $notificationId;
            }
        ?>
            <article class="card" style="margin-bottom: 12px;">
                <div class="card-body" style="display: flex; justify-content: space-between; gap: 16px; align-items: flex-start;">
                    <div>
                        <p><?php echo htmlspecialchars($notification['message']); ?></p>
                        <small><?php echo htmlspecialchars(formatDate($notification['created_at'], 'd M Y H:i')); ?>
                            <?php if (!(int)$notification['is_read']): ?> · Unread<?php endif; ?>
                        </small>
                        <?php if (!empty($notification['link'])): ?>
                            <div style="margin-top: 12px;">
                                <form method="POST">
                                    <?php echo csrfField(); ?>
                                    <input type="hidden" name="action" value="mark_read">
                                    <input type="hidden" name="notification_id" value="<?php echo $notificationId; ?>">
                                    <input type="hidden" name="redirect_to" value="<?php echo htmlspecialchars($openUrl, ENT_QUOTES, 'UTF-8'); ?>">
                                    <button class="btn btn-primary btn-sm" type="submit">View</button>
                                </form>
                            </div>
                        <?php endif; ?>
                    </div>
                    <form method="POST" onsubmit="return confirm('Delete this notification?');">
                        <?php echo csrfField(); ?>
                        <input type="hidden" name="action" value="delete">
                        <input type="hidden" name="notification_id" value="<?php echo (int)$notification['notification_id']; ?>">
                        <button class="btn btn-secondary btn-sm" type="submit">Delete</button>
                    </form>
                </div>
            </article>
        <?php endforeach; ?>
    <?php endif; ?>
</section>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
