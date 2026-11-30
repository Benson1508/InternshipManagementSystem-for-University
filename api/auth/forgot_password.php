<?php
require_once dirname(__DIR__) . '/bootstrap.php';
require_once dirname(__DIR__, 2) . '/includes/password_helper.php';
require_once dirname(__DIR__, 2) . '/includes/mailer.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    apiJson(['success' => false, 'message' => 'POST is required.'], 405);
}

$body = apiRequestBody();
$emailValue = $body['email'] ?? null;
$email = is_scalar($emailValue) ? strtolower(trim((string)$emailValue)) : '';
if (!validateEmail($email)) {
    apiJson(['success' => false, 'message' => 'Enter a valid email address.'], 422);
}

$user = dbFetchOne(
    "SELECT user_id, email, role FROM users
     WHERE email = ? AND is_deleted = 0 AND status = 'active'",
    [$email]
);

if ($user) {
    $resetToken = generateResetToken((int)$user['user_id']);
    if ($resetToken) {
        $name = 'User';
        if ($user['role'] === 'student') {
            $profile = dbFetchOne('SELECT full_name FROM students WHERE user_id = ?', [(int)$user['user_id']]);
            $name = $profile['full_name'] ?? $name;
        } elseif ($user['role'] === 'employer') {
            $profile = dbFetchOne('SELECT contact_name FROM employers WHERE user_id = ?', [(int)$user['user_id']]);
            $name = $profile['contact_name'] ?? $name;
        } elseif ($user['role'] === 'supervisor') {
            $profile = dbFetchOne('SELECT full_name FROM university_supervisors WHERE user_id = ?', [(int)$user['user_id']]);
            $name = $profile['full_name'] ?? $name;
        } else {
            $name = 'Administrator';
        }

        sendPasswordResetEmail($email, $name, $resetToken);
        logAction((int)$user['user_id'], 'requested_password_reset', 'user', (int)$user['user_id'], 'Password reset requested through mobile app');
    }
}

apiJson([
    'success' => true,
    'message' => 'If an active account exists for that email, a one-time password reset code has been sent. The code expires in 15 minutes.',
]);
