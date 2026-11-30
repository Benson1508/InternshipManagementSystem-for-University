<?php
require_once dirname(__DIR__) . '/bootstrap.php';
require_once dirname(__DIR__) . '/middleware/verify_token.php';
require_once dirname(__DIR__, 2) . '/includes/password_helper.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    apiJson(['success' => false, 'message' => 'POST is required.'], 405);
}

$token = requireApiUser(true);
$body = apiRequestBody();
$currentPassword = (string)($body['current_password'] ?? '');
$newPassword = (string)($body['new_password'] ?? '');

if ($currentPassword === '' || $newPassword === '') {
    apiJson(['success' => false, 'message' => 'Current and new passwords are required.'], 422);
}

$strength = validatePasswordStrength($newPassword);
if (!$strength['valid']) {
    apiJson(['success' => false, 'message' => implode(' ', $strength['errors'])], 422);
}

if (!verifyUserPassword((int)$token['sub'], $currentPassword)) {
    apiJson(['success' => false, 'message' => 'Current password is incorrect.'], 422);
}

$updated = dbUpdate('users', [
    'password_hash' => password_hash($newPassword, PASSWORD_DEFAULT),
    'force_password_change' => 0,
], 'user_id = ?', [(int)$token['sub']]);

if (!$updated) {
    apiJson(['success' => false, 'message' => 'Password could not be changed.'], 500);
}

logAction((int)$token['sub'], 'changed_password', 'user', (int)$token['sub'], 'Password changed through mobile API');
apiJson(['success' => true, 'message' => 'Password changed successfully.']);