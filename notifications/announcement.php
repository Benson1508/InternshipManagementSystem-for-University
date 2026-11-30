<?php
$pageTitle = 'Announcement';

define('REQUIRE_LOGIN', true);

require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/auth_check.php';
require_once dirname(__DIR__) . '/includes/notify.php';

$role = (string)($_SESSION['role'] ?? '');
$announcementId = (int)($_GET['id'] ?? 0);
$announcement = null;

if ($announcementId > 0 && $role === 'student') {
    $announcement = dbFetchOne(
        "SELECT a.announcement_id, a.title, a.message, a.audience, a.created_at
         FROM communications_announcements a
         JOIN students s ON s.faculty_id = a.faculty_id OR a.faculty_id IS NULL
         JOIN users u ON u.user_id = s.user_id
         WHERE a.announcement_id = ? AND s.user_id = ?
           AND a.audience IN ('students', 'all')
         LIMIT 1",
        [$announcementId, (int)$_SESSION['user_id']]
    );
}
if ($announcementId > 0 && $role === 'supervisor') {
    $announcement = dbFetchOne(
        "SELECT a.announcement_id, a.title, a.message, a.audience, a.created_at
         FROM communications_announcements a
         JOIN university_supervisors us ON us.faculty_id = a.faculty_id OR a.faculty_id IS NULL
         WHERE a.announcement_id = ? AND us.user_id = ? AND us.status = 'active'
           AND a.audience IN ('supervisors', 'all')
         LIMIT 1",
        [$announcementId, (int)$_SESSION['user_id']]
    );
}

$inboxPath = in_array($role, ['student', 'supervisor'], true)
    ? '/' . $role . '/notifications.php'
    : '/';

if (!$announcement) {
    setFlash('error', 'That announcement could not be found.');
    redirect(BASE_URL . $inboxPath);
    exit;
}

$notification = dbFetchOne(
    'SELECT notification_id
     FROM notifications
     WHERE user_id = ? AND link = ?
     ORDER BY notification_id DESC
     LIMIT 1',
    [(int)$_SESSION['user_id'], BASE_URL . '/notifications/announcement.php?id=' . $announcementId]
);
if ($notification) {
    markNotificationRead((int)$notification['notification_id'], (int)$_SESSION['user_id']);
}

require_once dirname(__DIR__) . '/includes/header.php';
?>

<section class="announcement-detail">
    <header class="announcement-detail-header">
        <div>
            <p>Announcement</p>
            <h1><?php echo htmlspecialchars($announcement['title'], ENT_QUOTES, 'UTF-8'); ?></h1>
            <time datetime="<?php echo htmlspecialchars(date(DATE_ATOM, strtotime($announcement['created_at'])), ENT_QUOTES, 'UTF-8'); ?>">
                <?php echo htmlspecialchars(formatDateTime($announcement['created_at']), ENT_QUOTES, 'UTF-8'); ?>
            </time>
        </div>
        <a class="btn btn-secondary" href="<?php echo BASE_URL . $inboxPath; ?>">Back to notifications</a>
    </header>
    <article class="announcement-detail-message">
        <?php echo nl2br(htmlspecialchars($announcement['message'], ENT_QUOTES, 'UTF-8')); ?>
    </article>
    <p class="announcement-no-reply">This is an information announcement. No reply is required.</p>
</section>

<style>
    .announcement-detail { max-width: 850px; margin: 24px auto; }
    .announcement-detail-header { display: flex; justify-content: space-between; align-items: flex-start; gap: 16px; flex-wrap: wrap; margin-bottom: 20px; }
    .announcement-detail-header p { color: var(--secondary-text); font-size: 13px; margin: 0 0 5px; }
    .announcement-detail-header h1 { color: var(--primary-text); font-size: 24px; margin: 0 0 8px; }
    .announcement-detail-header time { color: var(--secondary-text); font-size: 13px; }
    .announcement-detail-message { background: var(--card-bg); border: 1px solid var(--border-color); border-radius: 10px; color: var(--primary-text); font-size: 16px; line-height: 1.7; padding: 24px; }
    .announcement-no-reply { color: var(--secondary-text); font-size: 13px; margin-top: 12px; }
    @media (max-width: 600px) { .announcement-detail { margin: 16px 12px; } .announcement-detail-message { padding: 18px; } }
</style>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
