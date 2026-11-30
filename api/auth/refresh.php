<?php
require_once dirname(__DIR__) . '/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
	apiJson(['success' => false, 'message' => 'POST is required.'], 405);
}

$body = apiRequestBody();
$payload = apiReadToken($body['refresh_token'] ?? '', 'refresh');
if (!$payload) {
	apiJson(['success' => false, 'message' => 'Refresh token is invalid or expired. Please sign in again.'], 401);
}

$user = dbFetchOne(
	'SELECT user_id, email, role, admin_scope, faculty_id, status, is_deleted, force_password_change FROM users WHERE user_id = ?',
	[(int)$payload['sub']]
);
if (!$user || $user['status'] !== 'active' || (int)$user['is_deleted'] !== 0 || $user['role'] !== $payload['role']) {
	apiJson(['success' => false, 'message' => 'Account is disabled or unavailable. Please sign in again.'], 401);
}

apiJson([
	'success' => true,
	'token' => apiToken($user),
	'refresh_token' => apiToken($user, 'refresh'),
]);
