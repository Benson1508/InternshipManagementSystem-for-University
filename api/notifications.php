<?php
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/middleware/verify_token.php';
require_once dirname(__DIR__) . '/includes/notify.php';
$user = requireApiUser();
$userId = (int)$user['sub'];

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
	$onlyUnread = (($_GET['filter'] ?? '') === 'unread');
	$where = $onlyUnread ? ' AND is_read = 0' : '';
	$notifications = dbFetchAll(
		"SELECT notification_id, message, link, is_read, created_at
		 FROM notifications WHERE user_id = ?{$where} ORDER BY created_at DESC",
		[$userId]
	);
	apiJson(['success' => true, 'notifications' => $notifications, 'unread_count' => (int)getUnreadNotificationCount($userId)]);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
	$body = apiRequestBody();
	if (($body['action'] ?? '') === 'delete_all') {
		$count = deleteAllNotifications($userId);
		apiJson(['success' => true, 'message' => 'Notifications deleted.', 'count' => (int)$count]);
	} elseif (($body['action'] ?? '') === 'delete') {
		$notificationId = (int)($body['notification_id'] ?? 0);
		if ($notificationId <= 0) {
			apiJson(['success' => false, 'message' => 'A valid notification_id is required.'], 422);
		}
		deleteNotification($notificationId, $userId);
	} elseif (!empty($body['mark_all_read'])) {
		markAllNotificationsRead($userId);
	} elseif (!empty($body['notification_id'])) {
		markNotificationRead((int)$body['notification_id'], $userId);
	} else {
		apiJson(['success' => false, 'message' => 'Notification ID or mark_all_read is required.'], 422);
	}
	apiJson(['success' => true, 'message' => 'Notification updated.']);
}

apiJson(['success' => false, 'message' => 'Method not allowed.'], 405);
