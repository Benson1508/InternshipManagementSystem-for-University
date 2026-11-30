<?php
// admin/reset_admin_password.php
// ONE-TIME password reset tool. DELETE THIS FILE after use.

require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/config/database.php';

// ============================================
// SETTINGS — change these to match what you want
// ============================================
$adminEmail = 'bensonkutto1508@gmail.com';
$newPassword = 'benson15082002';
// ============================================

$hash = password_hash($newPassword, PASSWORD_DEFAULT);

echo "<pre style='font-family:monospace; font-size:14px; padding:20px;'>";
echo "Resetting password for: {$adminEmail}\n";
echo "New password: {$newPassword}\n";
echo "New hash: {$hash}\n\n";

// Check the user exists
$user = dbFetchOne(
    "SELECT user_id, email, role, status, is_deleted 
     FROM users 
     WHERE email = ?",
    [$adminEmail]
);

if (!$user) {
    echo " User not found with email: {$adminEmail}\n";
    echo "Check the email and try again.\n";
    exit;
}

echo "Found user:\n";
print_r($user);
echo "\n";

// Update the password
$result = dbUpdate(
    'users',
    [
        'password_hash' => $hash,
        'force_password_change' => 0,
        'is_deleted' => 0,
        'status' => 'active'
    ],
    'user_id = ?',
    [$user['user_id']]
);

if ($result) {
    echo " Password updated successfully!\n\n";
    echo "You can now log in at:\n";
    echo BASE_URL . "/auth/login.php\n\n";
    echo "Email: {$adminEmail}\n";
    echo "Password: {$newPassword}\n\n";
    echo "  DELETE THIS FILE NOW: " . __FILE__ . "\n";
} else {
    echo " Failed to update password.\n";
}
echo "</pre>";
?>