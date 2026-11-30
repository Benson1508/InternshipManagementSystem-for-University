<?php
require_once dirname(__DIR__) . '/bootstrap.php';
require_once dirname(__DIR__, 2) . '/includes/password_helper.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    apiJson(['success' => false, 'message' => 'POST is required.'], 405);
}

$body = apiRequestBody();
$code = trim((string)($body['code'] ?? ''));
$newPassword = (string)($body['new_password'] ?? '');

if (!preg_match('/^\d{6}$/', $code)) {
    apiJson(['success' => false, 'message' => 'Enter the six-digit reset code.'], 422);
}

if ($newPassword === '') {
    apiJson(['success' => false, 'message' => 'Enter a new password.'], 422);
}

$result = completePasswordReset($code, $newPassword);
if (!$result['success']) {
    apiJson(['success' => false, 'message' => $result['message'] ?? 'Password could not be reset.'], 422);
}

apiJson(['success' => true, 'message' => $result['message']]);
