<?php
// student/notifications.php - Student notifications view page
require_once dirname(__DIR__) . '/config/config.php';

// Ensure user is logged in as a student
if (!isLoggedIn() || $_SESSION['role'] !== 'student') {
    header('Location: ' . BASE_URL . '/auth/login.php');
    exit;
}

$pageTitle = 'Notifications';
include_once BASE_PATH . '/includes/header.php';

// Fetch notifications for the current student
$notifications = dbFetchAll(
    "SELECT * FROM notifications WHERE user_id = ? ORDER BY created_at DESC",
    [$_SESSION['user_id']]
);

// Mark unread notifications as read upon viewing
dbExecute(
    "UPDATE notifications SET is_read = 1 WHERE user_id = ? AND is_read = 0",
    [$_SESSION['user_id']]
);
?>

<div class="notifications-wrapper">
    <div class="notifications-header">
        <div>
            <h2 class="notifications-title">My Notifications</h2>
            <p class="notifications-subtitle">Stay updated on your placement status and account alerts</p>
        </div>
        <?php if (!empty($notifications)): ?>
            <span class="badge-count"><?php echo count($notifications); ?> Total</span>
        <?php endif; ?>
    </div>

    <?php if (!empty($notifications)): ?>
        <div class="notifications-list">
            <?php foreach ($notifications as $notification): 
                $isUnread = empty($notification['is_read']);
                $title = !empty($notification['title']) ? $notification['title'] : 'Notification';
            ?>
                <div class="notification-card <?php echo $isUnread ? 'unread' : ''; ?>">
                    <div class="notification-icon-wrapper">
                        <svg class="notification-svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"></path>
                            <path d="M13.73 21a2 2 0 0 1-3.46 0"></path>
                        </svg>
                    </div>
                    <div class="notification-content">
                        <div class="notification-meta">
                            <h4 class="notification-item-title"><?php echo htmlspecialchars($title); ?></h4>
                            <span class="notification-time">
                                <?php echo htmlspecialchars(date('M d, Y • h:i A', strtotime($notification['created_at']))); ?>
                            </span>
                        </div>
                        <p class="notification-message">
                            <?php echo htmlspecialchars($notification['message'] ?? ''); ?>
                        </p>
                        <a class="notification-open-link"
                           href="<?php
                               $notificationLink = (string)($notification['link'] ?? '');
                               $openNotificationUrl = strpos($notificationLink, BASE_URL . '/notifications/announcement.php?') === 0
                                   ? $notificationLink
                                   : BASE_URL . '/notifications/view.php?id=' . (int)$notification['notification_id'];
                               echo htmlspecialchars($openNotificationUrl, ENT_QUOTES, 'UTF-8');
                           ?>">
                            Open message
                        </a>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php else: ?>
        <div class="empty-notifications">
            <svg class="empty-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
                <path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"></path>
                <path d="M13.73 21a2 2 0 0 1-3.46 0"></path>
            </svg>
            <h3>No notifications yet</h3>
            <p>We'll notify you when there are updates on your placements or reports.</p>
        </div>
    <?php endif; ?>
</div>

<style>
    .notifications-wrapper {
        max-width: 860px;
        margin: 2rem auto;
        padding: 0 1rem;
    }

    .notifications-header {
        display: flex;
        justify-content: space-between;
        align-items: flex-start;
        margin-bottom: 1.5rem;
        padding-bottom: 1rem;
        border-bottom: 1px solid var(--border-color, #E3E9F0);
    }

    .notifications-title {
        font-size: 1.5rem;
        font-weight: 700;
        color: var(--primary-text, #2F3B52);
        margin: 0 0 0.25rem 0;
    }

    .notifications-subtitle {
        font-size: 0.875rem;
        color: var(--secondary-text, #6B7789);
        margin: 0;
    }

    .badge-count {
        background: var(--accent-light, #E4ECF7);
        color: var(--accent-color, #3E6291);
        font-size: 0.75rem;
        font-weight: 600;
        padding: 0.25rem 0.75rem;
        border-radius: 50px;
    }

    .notifications-list {
        display: flex;
        flex-direction: column;
        gap: 0.875rem;
    }

    .notification-card {
        display: flex;
        align-items: flex-start;
        gap: 1rem;
        background: var(--card-bg, #FFFFFF);
        border: 1px solid var(--border-color, #E3E9F0);
        border-radius: 10px;
        padding: 1.125rem;
        transition: all 0.2s ease;
        box-shadow: 0 1px 3px rgba(0,0,0,0.04);
    }

    .notification-card:hover {
        border-color: var(--accent-color, #3E6291);
        box-shadow: 0 4px 12px rgba(0,0,0,0.06);
    }

    .notification-card.unread {
        border-left: 4px solid var(--accent-color, #3E6291);
        background: #FAFBFD;
    }

    .notification-icon-wrapper {
        width: 38px;
        height: 38px;
        border-radius: 8px;
        background: var(--accent-light, #E4ECF7);
        color: var(--accent-color, #3E6291);
        display: flex;
        align-items: center;
        justify-content: center;
        flex-shrink: 0;
    }

    .notification-svg {
        width: 18px;
        height: 18px;
    }

    .notification-content {
        flex: 1;
    }

    .notification-meta {
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 1rem;
        margin-bottom: 0.35rem;
        flex-wrap: wrap;
    }

    .notification-item-title {
        font-size: 0.95rem;
        font-weight: 600;
        color: var(--primary-text, #2F3B52);
        margin: 0;
    }

    .notification-time {
        font-size: 0.78rem;
        color: var(--secondary-text, #6B7789);
        white-space: nowrap;
    }

    .notification-message {
        font-size: 0.875rem;
        color: var(--primary-text, #4A5A72);
        margin: 0;
        line-height: 1.45;
    }

    .notification-open-link {
        display: inline-block;
        margin-top: 0.65rem;
        color: var(--primary-text, #2F3B52);
        font-size: 0.82rem;
        font-weight: 600;
        text-decoration: underline;
        text-underline-offset: 2px;
    }

    .empty-notifications {
        text-align: center;
        padding: 3rem 1.5rem;
        background: var(--card-bg, #FFFFFF);
        border: 1px solid var(--border-color, #E3E9F0);
        border-radius: 10px;
    }

    .empty-icon {
        width: 48px;
        height: 48px;
        color: var(--secondary-text, #6B7789);
        margin-bottom: 1rem;
        opacity: 0.6;
    }

    .empty-notifications h3 {
        font-size: 1.1rem;
        color: var(--primary-text, #2F3B52);
        margin: 0 0 0.25rem 0;
    }

    .empty-notifications p {
        font-size: 0.875rem;
        color: var(--secondary-text, #6B7789);
        margin: 0;
    }
</style>

<?php include_once BASE_PATH . '/includes/footer.php'; ?>