<?php
$pageTitle = 'Notifications';
$pageSubtitle = 'Application updates and employer reminders';

define('REQUIRE_LOGIN', true);
define('REQUIRE_ROLE', 'employer');

require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/auth_check.php';

$userId = (int)$_SESSION['user_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validateCsrf()) {
        setFlash('error', 'Security validation failed. Please try again.');
        redirect(BASE_URL . '/employer/notifications.php');
        exit;
    }

    $action = is_string($_POST['action'] ?? null) ? $_POST['action'] : '';
    if ($action === 'mark_read') {
        $notificationId = filter_var($_POST['notification_id'] ?? null, FILTER_VALIDATE_INT);
        if ($notificationId === false || $notificationId <= 0) {
            setFlash('error', 'Invalid notification.');
            redirect(BASE_URL . '/employer/notifications.php');
            exit;
        }

        $notification = dbFetchOne(
            'SELECT link FROM notifications WHERE notification_id = ? AND user_id = ?',
            [(int)$notificationId, $userId]
        );
        if (!$notification) {
            setFlash('error', 'Notification not found.');
            redirect(BASE_URL . '/employer/notifications.php');
            exit;
        }
        $targetUrl = $notification['link'] ?? '';
        $baseParts = parse_url(BASE_URL);
        $targetParts = is_string($targetUrl) ? parse_url($targetUrl) : false;
        $basePath = rtrim($baseParts['path'] ?? '', '/');
        $basePathPrefix = $basePath === '' ? '/' : $basePath . '/';
        $targetPath = $targetParts['path'] ?? '';
        $decodedTargetPath = rawurldecode($targetPath);
        $hasSafePathSegments = !preg_match('#(^|/)\.{1,2}(/|$)|\\\\#', $decodedTargetPath);

        // Rebase saved links on the current host; API-created notifications may have another host.
        $isLocalPath = is_string($targetPath)
            && strpos($targetPath, $basePathPrefix) === 0
            && strpos($decodedTargetPath, $basePathPrefix) === 0
            && $hasSafePathSegments;

        $localUrl = null;
        if ($isLocalPath) {
            $relativePath = substr($targetPath, strlen($basePath));
            $localUrl = BASE_URL . $relativePath;
            if (isset($targetParts['query']) && $targetParts['query'] !== '') {
                $localUrl .= '?' . $targetParts['query'];
            }
        } elseif (is_string($targetPath)
            && $hasSafePathSegments
            && substr($decodedTargetPath, -strlen('/employer/view_application.php')) === '/employer/view_application.php') {
            $queryParams = [];
            parse_str($targetParts['query'] ?? '', $queryParams);
            $applicationId = filter_var($queryParams['id'] ?? null, FILTER_VALIDATE_INT);
            if ($applicationId !== false && $applicationId > 0) {
                $localUrl = BASE_URL . '/employer/view_application.php?id=' . (int)$applicationId;
            }
        }

        if ($localUrl !== null) {
            if (!markNotificationRead((int)$notificationId, $userId)) {
                setFlash('error', 'Could not mark the notification as read. Please try again.');
                redirect(BASE_URL . '/employer/notifications.php');
                exit;
            }

            redirect($localUrl);
            exit;
        }

        setFlash('error', 'This notification does not contain a valid in-app destination.');
        redirect(BASE_URL . '/employer/notifications.php');
        exit;
    }
    if ($action === 'mark_all_read') {
        if (!markAllNotificationsRead($userId)) {
            setFlash('error', 'Could not mark your notifications as read. Please try again.');
            redirect(BASE_URL . '/employer/notifications.php');
            exit;
        }
        setFlash('success', 'Your notifications have been marked as read.');
    }
    redirect(BASE_URL . '/employer/notifications.php');
    exit;
}

$filter = isset($_GET['filter']) && is_string($_GET['filter']) ? $_GET['filter'] : 'all';
if (!in_array($filter, ['all', 'unread'], true)) {
    $filter = 'all';
}
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 20;
$unreadCount = getUnreadNotificationCount($userId);
$totalCount = (int)(dbFetchValue(
    'SELECT COUNT(*) FROM notifications WHERE user_id = ?' . ($filter === 'unread' ? ' AND is_read = 0' : ''),
    [$userId]
) ?: 0);
$totalPages = max(1, (int)ceil($totalCount / $perPage));
$page = min($page, $totalPages);
$notifications = dbFetchAll(
    'SELECT notification_id, message, link, is_read, created_at
     FROM notifications
     WHERE user_id = ?' . ($filter === 'unread' ? ' AND is_read = 0' : '') . '
     ORDER BY created_at DESC, notification_id DESC
     LIMIT ? OFFSET ?',
    [$userId, $perPage, ($page - 1) * $perPage]
);

require_once dirname(__DIR__) . '/includes/header.php';
?>

<div class="employer-notifications">
    <div class="notifications-toolbar">
        <div class="notification-filters">
            <a class="<?php echo $filter === 'all' ? 'active' : ''; ?>" href="?filter=all">All</a>
            <a class="<?php echo $filter === 'unread' ? 'active' : ''; ?>" href="?filter=unread">Unread (<?php echo $unreadCount; ?>)</a>
        </div>
        <?php if ($unreadCount > 0): ?>
            <form method="POST">
                <?php echo csrfField(); ?>
                <input type="hidden" name="action" value="mark_all_read">
                <button class="btn btn-secondary btn-sm" type="submit">Mark all read</button>
            </form>
        <?php endif; ?>
    </div>

    <?php if ($notifications): ?>
        <div class="notification-list">
            <?php foreach ($notifications as $notification): ?>
                <article class="notification-item <?php echo (int)$notification['is_read'] === 0 ? 'unread' : ''; ?>">
                    <div class="notification-message"><?php echo nl2br(htmlspecialchars($notification['message'])); ?></div>
                    <div class="notification-meta"><?php echo htmlspecialchars(formatDateTime($notification['created_at'])); ?></div>
                    <?php if (!empty($notification['link'])): ?>
                        <form method="POST">
                            <?php echo csrfField(); ?>
                            <input type="hidden" name="action" value="mark_read">
                            <input type="hidden" name="notification_id" value="<?php echo (int)$notification['notification_id']; ?>">
                            <button class="btn btn-primary btn-sm" type="submit">Open</button>
                        </form>
                    <?php elseif ((int)$notification['is_read'] === 0): ?>
                        <form method="POST">
                            <?php echo csrfField(); ?>
                            <input type="hidden" name="action" value="mark_read">
                            <input type="hidden" name="notification_id" value="<?php echo (int)$notification['notification_id']; ?>">
                            <button class="btn btn-secondary btn-sm" type="submit">Mark read</button>
                        </form>
                    <?php endif; ?>
                </article>
            <?php endforeach; ?>
        </div>
        <?php if ($totalPages > 1): ?>
            <nav class="notification-pagination" aria-label="Notification pages">
                <?php if ($page > 1): ?><a href="?filter=<?php echo urlencode($filter); ?>&page=<?php echo $page - 1; ?>">Previous</a><?php endif; ?>
                <span>Page <?php echo $page; ?> of <?php echo $totalPages; ?></span>
                <?php if ($page < $totalPages): ?><a href="?filter=<?php echo urlencode($filter); ?>&page=<?php echo $page + 1; ?>">Next</a><?php endif; ?>
            </nav>
        <?php endif; ?>
    <?php else: ?>
        <div class="notifications-empty">
            <h2><?php echo $filter === 'unread' ? 'No unread notifications' : 'No notifications yet'; ?></h2>
            <p>Application updates and important internship reminders will appear here.</p>
        </div>
    <?php endif; ?>
</div>

<style>
    .employer-notifications { max-width: 900px; margin: 0 auto; }
    .notifications-toolbar { display:flex; justify-content:space-between; align-items:center; gap:12px; margin-bottom:16px; }
    .notification-filters { display:flex; gap:8px; }
    .notification-filters a, .notification-pagination a { color:var(--accent-color); font-weight:600; text-decoration:none; padding:8px 10px; }
    .notification-filters a.active { background:var(--accent-light); border-radius:7px; }
    .notification-list { display:grid; gap:10px; }
    .notification-item { background:var(--card-bg); border:1px solid var(--border-color); border-radius:10px; padding:16px; }
    .notification-item.unread { border-left:4px solid var(--accent-color); }
    .notification-message { color:var(--primary-text); line-height:1.5; }
    .notification-meta { color:var(--secondary-text); font-size:12px; margin:8px 0; }
    .notification-item form { display:inline-block; }
    .notifications-empty { background:var(--card-bg); border:1px solid var(--border-color); border-radius:10px; padding:36px 20px; text-align:center; }
    .notifications-empty p { color:var(--secondary-text); }
    .notification-pagination { display:flex; justify-content:center; align-items:center; gap:16px; margin:18px 0; }
    @media(max-width:600px) { .notifications-toolbar { align-items:flex-start; flex-direction:column; } }
</style>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
