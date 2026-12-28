<?php
// auth/logout.php - User logout
// After logout, the user is sent to login.php with a "logged out" flash
// message that stays visible for a few seconds, then auto-redirects to
// the home page (public/index.php).

// Include configuration and functions
require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/functions.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// If user is logged in, perform logout
if (isLoggedIn()) {

    // Clear remember me token from database
    if (isset($_COOKIE['remember_token'])) {
        $token = $_COOKIE['remember_token'];
        dbDelete('user_tokens', 'token = ?', [$token]);
        $secureCookie = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
        setcookie('remember_token', '', [
            'expires' => time() - 3600,
            'path' => '/',
            'secure' => $secureCookie,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }

    // Log the logout action
    if (function_exists('logAction')) {
        logAction(
            $_SESSION['user_id'] ?? null,
            'user_logout',
            'user',
            $_SESSION['user_id'] ?? 0,
            "User logged out"
        );
    }

    // Clear all session data
    $_SESSION = array();

    // Destroy the session
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_unset();
        session_destroy();
    }
}

// Restart a fresh session to store the flash message
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Flash message for login page
setFlash('success', 'You have been logged out successfully.');

// Mark this as a "post-logout" visit so login.php knows to auto-redirect
$_SESSION['post_logout_redirect'] = true;

// Redirect to login page
redirect(BASE_URL . '/auth/login.php?from=logout');
exit;
?>