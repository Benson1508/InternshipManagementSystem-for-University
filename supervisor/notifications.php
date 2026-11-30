<?php
// supervisor/notifications.php
// Supervisor's notification inbox — lists all notifications for this user,
// with mark-as-read and delete actions.

$pageTitle = 'Notifications';
$pageSubtitle = 'Your recent alerts and updates';

define('REQUIRE_LOGIN', true);
define('REQUIRE_ROLE', 'supervisor');

require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/auth_check.php';
require_once dirname(__DIR__) . '/includes/notify.php';

$userId = (int)$_SESSION['user_id'];

// ============================================
// Handle POST actions
// ============================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validateCsrf()) {
        setFlash('error', 'Security validation failed. Please try again.');
        redirect(BASE_URL . '/supervisor/notifications.php');
        exit;
    }

    $action = $_POST['action'] ?? '';

    if ($action === 'mark_read') {
        $nid = isset($_POST['notification_id']) ? (int)$_POST['notification_id'] : 0;
        if ($nid > 0) {
            markNotificationRead($nid, $userId);
        }
        // If the notification had a link, follow it
        $redirectTo = $_POST['redirect_to'] ?? '';
        if ($redirectTo !== '' && strpos($redirectTo, BASE_URL) === 0) {
            redirect($redirectTo);
            exit;
        }
        setFlash('success', 'Notification marked as read.');
        redirect(BASE_URL . '/supervisor/notifications.php');
        exit;
    }

    if ($action === 'mark_all_read') {
        $count = markAllNotificationsRead($userId);
        setFlash('success', $count > 0
            ? "Marked {$count} notification" . ($count === 1 ? '' : 's') . " as read."
            : 'No unread notifications to mark.');
        redirect(BASE_URL . '/supervisor/notifications.php');
        exit;
    }

    if ($action === 'delete') {
        $nid = isset($_POST['notification_id']) ? (int)$_POST['notification_id'] : 0;
        if ($nid > 0) {
            deleteNotification($nid, $userId);
            setFlash('success', 'Notification deleted.');
        }
        redirect(BASE_URL . '/supervisor/notifications.php');
        exit;
    }

    if ($action === 'delete_all') {
        $count = deleteAllNotifications($userId);
        setFlash('success', $count > 0
            ? "Deleted {$count} notification" . ($count === 1 ? '' : 's') . "."
            : 'No notifications to delete.');
        redirect(BASE_URL . '/supervisor/notifications.php');
        exit;
    }

    // Unknown action
    redirect(BASE_URL . '/supervisor/notifications.php');
    exit;
}

// ============================================
// Filters
// ============================================
$filter = isset($_GET['filter']) ? trim($_GET['filter']) : 'all';
if (!in_array($filter, ['all', 'unread'], true)) {
    $filter = 'all';
}

$page    = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$perPage = 20;
$offset  = ($page - 1) * $perPage;

// ============================================
// Counts
// ============================================
$unreadCount = getUnreadNotificationCount($userId);

$totalCount = (int)(dbFetchValue(
    "SELECT COUNT(*) FROM notifications WHERE user_id = ?",
    [$userId]
) ?: 0);

$filteredCount = ($filter === 'unread')
    ? $unreadCount
    : $totalCount;

$totalPages = $filteredCount > 0 ? (int)ceil($filteredCount / $perPage) : 1;
if ($page > $totalPages) {
    $page = $totalPages;
    $offset = ($page - 1) * $perPage;
}

// ============================================
// Fetch this page of notifications
// ============================================
$notifications = getUserNotifications(
    $userId,
    $perPage,
    $offset,
    $filter === 'unread'
);

require_once dirname(__DIR__) . '/includes/header.php';
?>

<div class="notifications-page">

    <!-- Page intro -->
    <div class="page-intro">
        <div class="intro-text">
            <h1>Notifications</h1>
            <p>
                <?php if ($unreadCount > 0): ?>
                    You have <strong><?php echo $unreadCount; ?></strong>
                    unread notification<?php echo $unreadCount === 1 ? '' : 's'; ?>.
                <?php else: ?>
                    You're all caught up.
                <?php endif; ?>
            </p>
        </div>
        <a href="<?php echo BASE_URL; ?>/supervisor/dashboard.php" class="btn btn-secondary">
            ← Dashboard
        </a>
    </div>

    <!-- Filter tabs + bulk actions -->
    <div class="notif-toolbar">
        <div class="status-tabs">
            <a href="?<?php echo http_build_query(['filter' => 'all']); ?>"
               class="tab <?php echo $filter === 'all' ? 'active' : ''; ?>">
                All <span class="tab-count"><?php echo $totalCount; ?></span>
            </a>
            <a href="?<?php echo http_build_query(['filter' => 'unread']); ?>"
               class="tab <?php echo $filter === 'unread' ? 'active' : ''; ?>">
                Unread
                <?php if ($unreadCount > 0): ?>
                    <span class="tab-count warn"><?php echo $unreadCount; ?></span>
                <?php endif; ?>
            </a>
        </div>

        <?php if ($totalCount > 0): ?>
            <div class="toolbar-actions">
                <?php if ($unreadCount > 0): ?>
                    <form method="POST" action="" style="display:inline;">
                        <?php echo csrfField(); ?>
                        <input type="hidden" name="action" value="mark_all_read">
                        <button type="submit" class="btn btn-secondary btn-sm">
                             Mark all as read
                        </button>
                    </form>
                <?php endif; ?>
                <form method="POST" action="" style="display:inline;"
                      onsubmit="return confirm('Delete ALL notifications? This cannot be undone.');">
                    <?php echo csrfField(); ?>
                    <input type="hidden" name="action" value="delete_all">
                    <button type="submit" class="btn btn-danger-outline btn-sm">
                         Clear all
                    </button>
                </form>
            </div>
        <?php endif; ?>
    </div>

    <!-- Notifications list -->
    <?php if (!empty($notifications)): ?>
        <div class="notif-list">
            <?php foreach ($notifications as $n):
                $nid     = (int)$n['notification_id'];
                $isRead  = ((int)$n['is_read'] === 1);
                $hasLink = !empty($n['link']);
                $openUrl = $n['link'];
                if (stripos($n['message'], 'internship period') !== false) {
                    $openUrl = BASE_URL . '/notifications/view.php?id=' . $nid;
                }
            ?>
                <div class="notif-item <?php echo $isRead ? 'is-read' : 'is-unread'; ?>">

                    <div class="notif-icon">
                        <?php echo $isRead ? '' : ''; ?>
                    </div>

                    <div class="notif-body">
                        <div class="notif-message">
                            <?php echo htmlspecialchars($n['message']); ?>
                        </div>
                        <div class="notif-meta">
                            <span class="notif-time">
                                 <?php echo formatDateTime($n['created_at']); ?>
                            </span>
                            <?php if (!$isRead): ?>
                                <span class="notif-unread-pill">Unread</span>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="notif-actions">
                        <?php if ($hasLink): ?>
                            <form method="POST" action="" style="display:inline;">
                                <?php echo csrfField(); ?>
                                <input type="hidden" name="action" value="mark_read">
                                <input type="hidden" name="notification_id" value="<?php echo $nid; ?>">
                                <input type="hidden" name="redirect_to" value="<?php echo htmlspecialchars($openUrl, ENT_QUOTES, 'UTF-8'); ?>">
                                <button type="submit" class="btn btn-primary btn-sm">
                                    Open →
                                </button>
                            </form>
                        <?php elseif (!$isRead): ?>
                            <form method="POST" action="" style="display:inline;">
                                <?php echo csrfField(); ?>
                                <input type="hidden" name="action" value="mark_read">
                                <input type="hidden" name="notification_id" value="<?php echo $nid; ?>">
                                <button type="submit" class="btn btn-secondary btn-sm" title="Mark as read">
                                    
                                </button>
                            </form>
                        <?php endif; ?>

                        <form method="POST" action="" style="display:inline;"
                              onsubmit="return confirm('Delete this notification?');">
                            <?php echo csrfField(); ?>
                            <input type="hidden" name="action" value="delete">
                            <input type="hidden" name="notification_id" value="<?php echo $nid; ?>">
                            <button type="submit" class="btn btn-danger-outline btn-sm" title="Delete">
                                
                            </button>
                        </form>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>

        <!-- Pagination -->
        <?php if ($totalPages > 1): ?>
            <div class="pagination">
                <?php if ($page > 1): ?>
                    <a href="?<?php echo http_build_query(['filter' => $filter, 'page' => $page - 1]); ?>"
                       class="page-link">← Prev</a>
                <?php endif; ?>

                <?php
                $startPage = max(1, $page - 2);
                $endPage   = min($totalPages, $page + 2);
                for ($p = $startPage; $p <= $endPage; $p++):
                ?>
                    <a href="?<?php echo http_build_query(['filter' => $filter, 'page' => $p]); ?>"
                       class="page-link <?php echo $p === $page ? 'active' : ''; ?>">
                        <?php echo $p; ?>
                    </a>
                <?php endfor; ?>

                <?php if ($page < $totalPages): ?>
                    <a href="?<?php echo http_build_query(['filter' => $filter, 'page' => $page + 1]); ?>"
                       class="page-link">Next →</a>
                <?php endif; ?>
            </div>
        <?php endif; ?>

    <?php else: ?>
        <!-- Empty state -->
        <div class="empty-state">
            <div class="empty-icon"></div>
            <h3>
                <?php if ($filter === 'unread'): ?>
                    No unread notifications
                <?php else: ?>
                    No notifications yet
                <?php endif; ?>
            </h3>
            <p>
                <?php if ($filter === 'unread'): ?>
                    You've read everything. Switch back to <strong>All</strong> to see your history.
                <?php else: ?>
                    When an administrator assigns you to a student, or when a supervision needs
                    attention, you'll see it here.
                <?php endif; ?>
            </p>
            <?php if ($filter === 'unread'): ?>
                <a href="?filter=all" class="btn btn-secondary">View all notifications</a>
            <?php else: ?>
                <a href="<?php echo BASE_URL; ?>/supervisor/dashboard.php" class="btn btn-secondary">
                    Back to Dashboard
                </a>
            <?php endif; ?>
        </div>
    <?php endif; ?>

</div>

<style>
    .notifications-page { max-width: 900px; margin: 0 auto; }

    .page-intro {
        display: flex; justify-content: space-between;
        align-items: flex-start; gap: 16px;
        margin-bottom: 20px; flex-wrap: wrap;
    }
    .intro-text h1 {
        font-size: 22px; font-weight: 700;
        color: var(--primary-text); margin: 0 0 6px 0;
    }
    .intro-text p {
        font-size: 14px; color: var(--secondary-text);
        margin: 0; line-height: 1.6;
    }
    .intro-text p strong { color: var(--primary-text); }

    /* Toolbar */
    .notif-toolbar {
        display: flex; justify-content: space-between;
        align-items: flex-end; gap: 14px;
        margin-bottom: 16px; flex-wrap: wrap;
        border-bottom: 1px solid var(--border-color);
    }
    .status-tabs {
        display: flex; gap: 4px;
    }
    .tab {
        padding: 10px 16px; text-decoration: none;
        color: var(--secondary-text); font-size: 14px; font-weight: 500;
        border-bottom: 2px solid transparent; margin-bottom: -1px;
        white-space: nowrap;
        transition: all 0.15s ease;
    }
    .tab:hover { color: var(--accent-color); }
    .tab.active {
        color: var(--accent-color);
        border-bottom-color: var(--accent-color);
    }
    .tab-count {
        display: inline-block; margin-left: 6px;
        background: var(--page-bg); color: var(--secondary-text);
        font-size: 11px; font-weight: 700;
        padding: 1px 8px; border-radius: 50px;
    }
    .tab-count.warn { background: #FDF7EB; color: #8A6D2A; }

    .toolbar-actions {
        display: flex; gap: 8px; flex-wrap: wrap;
        padding-bottom: 8px;
    }

    /* Notifications list */
    .notif-list {
        display: flex; flex-direction: column; gap: 10px;
        margin-bottom: 20px;
    }
    .notif-item {
        display: flex; align-items: flex-start; gap: 14px;
        padding: 14px 18px;
        background: var(--card-bg);
        border: 1px solid var(--border-color);
        border-radius: 12px;
        transition: all 0.15s ease;
    }
    .notif-item.is-unread {
        border-left: 4px solid var(--accent-color, #3E6291);
        background: #F7FAFD;
    }
    .notif-item.is-read {
        border-left: 4px solid transparent;
        opacity: 0.85;
    }
    .notif-item:hover {
        border-color: var(--accent-color);
        box-shadow: 0 4px 12px rgba(0,0,0,0.05);
    }

    .notif-icon {
        font-size: 22px; line-height: 1.1; flex-shrink: 0;
        width: 32px; height: 32px;
        display: flex; align-items: center; justify-content: center;
    }

    .notif-body { flex: 1; min-width: 0; }
    .notif-message {
        font-size: 14px; color: var(--primary-text);
        line-height: 1.55; word-break: break-word;
    }
    .notif-item.is-read .notif-message {
        color: var(--secondary-text);
    }
    .notif-meta {
        display: flex; align-items: center; gap: 10px;
        margin-top: 6px; flex-wrap: wrap;
    }
    .notif-time {
        font-size: 12px; color: var(--secondary-text);
    }
    .notif-unread-pill {
        display: inline-block;
        background: var(--accent-light, #E4ECF7);
        color: var(--accent-color, #3E6291);
        font-size: 10.5px; font-weight: 700;
        text-transform: uppercase; letter-spacing: 0.4px;
        padding: 2px 8px; border-radius: 50px;
    }

    .notif-actions {
        display: flex; gap: 6px; align-items: center; flex-shrink: 0;
    }

    /* Pagination */
    .pagination {
        display: flex; gap: 4px; justify-content: center;
        margin-top: 8px; flex-wrap: wrap;
    }
    .page-link {
        padding: 8px 14px; border-radius: 6px;
        text-decoration: none; font-size: 13px; font-weight: 500;
        color: var(--primary-text); background: var(--card-bg);
        border: 1px solid var(--border-color);
        transition: all 0.15s ease;
    }
    .page-link:hover {
        border-color: var(--accent-color); color: var(--accent-color);
    }
    .page-link.active {
        background: var(--accent-color); color: white;
        border-color: var(--accent-color);
    }

    /* Empty state */
    .empty-state {
        text-align: center; padding: 60px 24px;
        background: var(--card-bg);
        border: 1px solid var(--border-color);
        border-radius: 12px;
    }
    .empty-icon { font-size: 56px; margin-bottom: 14px; opacity: 0.55; }
    .empty-state h3 {
        font-size: 20px; color: var(--primary-text);
        margin: 0 0 8px 0;
    }
    .empty-state p {
        color: var(--secondary-text); margin: 0 auto 20px auto;
        font-size: 14px; line-height: 1.6;
        max-width: 460px;
    }

    /* Buttons */
    .btn {
        display: inline-flex; align-items: center; gap: 6px;
        padding: 9px 18px; border-radius: 8px;
        font-size: 13.5px; font-weight: 600;
        text-decoration: none; border: 1px solid transparent;
        cursor: pointer; transition: all 0.15s ease;
        font-family: inherit; line-height: 1.4;
        white-space: nowrap;
    }
    .btn-primary   { background: var(--accent-color); color: white; border-color: var(--accent-color); }
    .btn-primary:hover { background: var(--accent-dark); border-color: var(--accent-dark); }
    .btn-secondary { background: var(--page-bg); color: var(--primary-text); border-color: var(--border-color); }
    .btn-secondary:hover { background: var(--border-color); }
    .btn-danger-outline {
        background: transparent; color: #B04435;
        border-color: #E8C6BE;
    }
    .btn-danger-outline:hover {
        background: #FDF0ED; border-color: #D08770; color: #8A4A3A;
    }
    .btn-sm { padding: 6px 12px; font-size: 12.5px; }

    @media (max-width: 640px) {
        .notifications-page { padding: 0 12px; }
        .page-intro { flex-direction: column; }
        .page-intro .btn { width: 100%; justify-content: center; }
        .notif-toolbar { flex-direction: column; align-items: stretch; }
        .toolbar-actions { width: 100%; }
        .toolbar-actions form { flex: 1; }
        .toolbar-actions .btn { width: 100%; justify-content: center; }
        .notif-item { flex-direction: column; gap: 10px; }
        .notif-actions { width: 100%; justify-content: flex-start; }
        .notif-actions form { flex: 1; }
        .notif-actions .btn { width: 100%; justify-content: center; }
    }
</style>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>