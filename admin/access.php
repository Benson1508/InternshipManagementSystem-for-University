<?php
// admin/access.php - Direct admin access page
//
// PURPOSE: Quick login page for the main admin during development/testing.
// SECURITY: This page requires a secret key defined in config.php.
//           Remove or disable it entirely before going to production.

// Define page title
$pageTitle = 'Admin Access';

// Include configuration and functions
require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/auth_check.php';

// ============================================
// SECURITY: Require access key from config
// ============================================
if (!defined('ADMIN_ACCESS_KEY')) {
    die('ADMIN_ACCESS_KEY is not defined in config.php. Access denied.');
}

// Initialize variables
$errors = [];
$success = false;
$debugInfo = null;

// ============================================
// PROCESS ACCESS REQUEST
// ============================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Validate CSRF token
    if (!validateCsrf()) {
        $errors[] = 'Security validation failed. Please try again.';
    } else {
        $accessKey = $_POST['access_key'] ?? '';
        $adminEmail = trim($_POST['admin_email'] ?? '');

        // Debug info — shows exactly what was typed vs what's in config
        if (isDevelopment()) {
            $debugInfo = [
                'entered_length' => strlen($accessKey),
                'config_length' => strlen(ADMIN_ACCESS_KEY),
                'entered_preview' => substr($accessKey, 0, 3) . '...' . substr($accessKey, -3),
                'config_preview' => substr(ADMIN_ACCESS_KEY, 0, 3) . '...' . substr(ADMIN_ACCESS_KEY, -3),
                'match' => hash_equals(ADMIN_ACCESS_KEY, $accessKey) ? 'YES' : 'NO',
            ];
        }

        // Validate access key
        if (empty($accessKey)) {
            $errors[] = 'Access key is required.';
        } elseif (!hash_equals(ADMIN_ACCESS_KEY, $accessKey)) {
            $errors[] = 'Invalid access key.';
            error_log("Failed admin access attempt from IP: " . ($_SERVER['REMOTE_ADDR'] ?? 'unknown'));
        }

        // Validate admin email
        if (empty($adminEmail)) {
            $errors[] = 'Admin email is required.';
        } elseif (!validateEmail($adminEmail)) {
            $errors[] = 'Please enter a valid email address.';
        }

        // If no errors, verify the admin user and log them in
        if (empty($errors)) {
            $user = dbFetchOne(
                "SELECT user_id, email, role, admin_scope, faculty_id, status, force_password_change
                 FROM users
                 WHERE email = ? AND role = 'admin' AND is_deleted = 0",
                [$adminEmail]
            );

            if (!$user) {
                $errors[] = 'No admin account found with that email.';
            } elseif ($user['status'] !== 'active') {
                $errors[] = 'This admin account is not active.';
            } else {
                // Log the admin in
                setupUserSession($user['user_id']);

                // Log the direct access
                logAction(
                    $user['user_id'],
                    'admin_direct_access',
                    'user',
                    $user['user_id'],
                    "Admin logged in via access.php from IP: " . ($_SERVER['REMOTE_ADDR'] ?? 'unknown')
                );

                $success = true;

                setFlash('success', 'Admin access granted. Welcome back!');
                redirect(BASE_URL . '/admin/dashboard.php');
            }
        }
    }
}

// Include header
require_once dirname(__DIR__) . '/includes/header.php';
?>

<!-- ============================================ -->
<!-- ADMIN ACCESS PAGE -->
<!-- ============================================ -->

<div class="access-page">

    <div class="access-container">

        <!-- Brand -->
        <div class="access-brand">
            <div class="access-icon"></div>
            <h1 class="access-title">Admin Access</h1>
            <p class="access-subtitle">Direct administrator login</p>
        </div>

        <!-- Access Card -->
        <div class="access-card">

            <!-- Flash Messages -->
            <?php displayFlash(); ?>

            <!-- Warning Banner -->
            <div class="access-warning">
                <span class="warning-icon"></span>
                <div>
                    <strong>Restricted Area</strong>
                    <p>This page is for authorized administrators only. All access attempts are logged.</p>
                </div>
            </div>

            <!-- Error Messages -->
            <?php if (!empty($errors)): ?>
                <div class="alert alert-danger">
                    <div class="alert-content">
                        <span class="alert-icon"></span>
                        <div>
                            <strong>Access Denied:</strong>
                            <ul>
                                <?php foreach ($errors as $error): ?>
                                    <li><?php echo htmlspecialchars($error); ?></li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                    </div>
                </div>
            <?php endif; ?>

            <!-- Debug Info (Dev only) -->
            <?php if ($debugInfo): ?>
                <div class="alert alert-warning" style="font-family: monospace; font-size: 12px;">
                    <div class="alert-content">
                        <span class="alert-icon"></span>
                        <div>
                            <strong>Debug Info (dev only):</strong>
                            <ul style="margin-top:6px;">
                                <li>You typed <strong><?php echo $debugInfo['entered_length']; ?></strong> characters: 
                                    <code><?php echo htmlspecialchars($debugInfo['entered_preview']); ?></code></li>
                                <li>Config has <strong><?php echo $debugInfo['config_length']; ?></strong> characters: 
                                    <code><?php echo htmlspecialchars($debugInfo['config_preview']); ?></code></li>
                                <li>Match: <strong><?php echo $debugInfo['match']; ?></strong></li>
                            </ul>
                        </div>
                    </div>
                </div>
            <?php endif; ?>

            <!-- Access Form -->
            <form method="POST" action="" class="access-form" autocomplete="off">
                <?php echo csrfField(); ?>

                <div class="form-group">
                    <label class="form-label" for="admin_email">
                        Admin Email <span class="required">*</span>
                    </label>
                    <input type="email"
                           id="admin_email"
                           name="admin_email"
                           class="form-control"
                           value="<?php echo htmlspecialchars($_POST['admin_email'] ?? ''); ?>"
                           placeholder="admin@example.com"
                           required
                           autofocus>
                    <div class="form-hint">Enter the email of an existing admin account</div>
                </div>

                <div class="form-group">
                    <label class="form-label" for="access_key">
                        Access Key <span class="required">*</span>
                    </label>
                    <div class="password-wrapper">
                        <input type="password"
                               id="access_key"
                               name="access_key"
                               class="form-control"
                               placeholder="Enter the admin access key"
                               autocomplete="new-password"
                               autocorrect="off"
                               autocapitalize="off"
                               spellcheck="false"
                               required>
                        <button type="button" class="password-toggle"></button>
                    </div>
                    <div class="form-hint">
                        Key from <code>config/config.php</code> → <code>ADMIN_ACCESS_KEY</code>
                    </div>
                </div>

                <button type="submit" class="btn btn-primary btn-access">
                     Grant Admin Access
                </button>

                <div class="access-footer">
                    <a href="<?php echo BASE_URL; ?>/auth/login.php" class="back-link">
                        ← Back to Regular Login
                    </a>
                </div>
            </form>
        </div>

        <!-- Setup Helper -->
        <?php if (isDevelopment()): ?>
        <div class="access-note">
            <p><strong>Quick Setup Reminder:</strong></p>
            <ol>
                <li>Open <code>config/config.php</code></li>
                <li>Find: <code>define('ADMIN_ACCESS_KEY', '...');</code></li>
                <li>Copy the exact text between the quotes</li>
                <li>Paste it into the Access Key field above (no spaces, case-sensitive)</li>
            </ol>
            <p class="note-warning"> Remove this file before going to production.</p>
        </div>
        <?php endif; ?>

    </div>
</div>

<!-- ============================================ -->
<!-- STYLES -->
<!-- ============================================ -->
<style>
    .access-page {
        min-height: 100vh;
        display: flex;
        align-items: center;
        justify-content: center;
        background: linear-gradient(135deg, #EAF2FB 0%, #F7FAFD 100%);
        padding: 20px;
    }

    .access-container {
        width: 100%;
        max-width: 480px;
    }

    .access-brand {
        text-align: center;
        margin-bottom: 24px;
    }

    .access-icon {
        font-size: 48px;
        margin-bottom: 8px;
    }

    .access-title {
        font-size: 26px;
        font-weight: 700;
        color: #3E6291;
        margin: 0;
        letter-spacing: -0.5px;
    }

    .access-subtitle {
        font-size: 14px;
        color: #6B7789;
        margin: 4px 0 0 0;
    }

    .access-card {
        background: #FFFFFF;
        border-radius: 16px;
        box-shadow: 0 8px 40px rgba(0,0,0,0.08);
        padding: 28px 24px;
        border: 1px solid #E3E9F0;
    }

    .access-warning {
        display: flex;
        gap: 12px;
        align-items: flex-start;
        padding: 12px 16px;
        background: #FDF7EB;
        border: 1px solid #E4B75B;
        border-radius: 8px;
        margin-bottom: 20px;
    }

    .warning-icon {
        font-size: 20px;
        flex-shrink: 0;
    }

    .access-warning strong {
        display: block;
        font-size: 14px;
        color: #8A6D2A;
        margin-bottom: 2px;
    }

    .access-warning p {
        font-size: 13px;
        color: #8A6D2A;
        margin: 0;
        line-height: 1.5;
    }

    .access-form {
        display: flex;
        flex-direction: column;
        gap: 16px;
    }

    .form-group {
        display: flex;
        flex-direction: column;
        gap: 4px;
    }

    .form-label {
        font-size: 13px;
        font-weight: 600;
        color: #2F3B52;
    }

    .required {
        color: #D08770;
    }

    .form-hint {
        font-size: 12px;
        color: #6B7789;
        margin-top: 2px;
    }

    .form-hint code {
        background: #F7F9FC;
        padding: 1px 5px;
        border-radius: 3px;
        font-size: 11px;
        color: #3E6291;
        border: 1px solid #E3E9F0;
    }

    .form-control {
        padding: 10px 14px;
        border: 1px solid #E3E9F0;
        border-radius: 8px;
        font-size: 14px;
        font-family: inherit;
        transition: all 0.2s ease;
        background: #FFFFFF;
        color: #2F3B52;
        width: 100%;
    }

    .form-control:focus {
        outline: none;
        border-color: #3E6291;
        box-shadow: 0 0 0 3px rgba(62, 98, 145, 0.1);
    }

    .password-wrapper {
        position: relative;
    }

    .password-wrapper .form-control {
        padding-right: 44px;
    }

    .password-toggle {
        position: absolute;
        right: 4px;
        top: 50%;
        transform: translateY(-50%);
        background: none;
        border: none;
        padding: 8px 12px;
        cursor: pointer;
        font-size: 18px;
        color: #6B7789;
        border-radius: 6px;
        transition: all 0.2s ease;
    }

    .password-toggle:hover {
        background: #F7F9FC;
    }

    .btn-access {
        width: 100%;
        justify-content: center;
        padding: 12px;
        font-size: 15px;
        border-radius: 8px;
        margin-top: 4px;
    }

    .btn-primary {
        background: #3E6291;
        color: white;
        border: 1px solid #3E6291;
        cursor: pointer;
        transition: all 0.2s ease;
        font-family: inherit;
        font-weight: 500;
        display: inline-flex;
        align-items: center;
        gap: 6px;
    }

    .btn-primary:hover {
        background: #2A4A6F;
        border-color: #2A4A6F;
    }

    .access-footer {
        text-align: center;
        padding-top: 8px;
    }

    .back-link {
        font-size: 13px;
        color: #6B7789;
        text-decoration: none;
        transition: all 0.2s ease;
    }

    .back-link:hover {
        color: #3E6291;
        text-decoration: underline;
    }

    .access-note {
        margin-top: 20px;
        padding: 16px 20px;
        background: #EBF2FA;
        border-radius: 12px;
        border: 1px solid rgba(62, 98, 145, 0.2);
        font-size: 13px;
        color: #2F3B52;
    }

    .access-note p {
        margin: 0 0 8px 0;
    }

    .access-note ol {
        margin: 0 0 8px 0;
        padding-left: 20px;
    }

    .access-note li {
        margin-bottom: 4px;
        line-height: 1.5;
    }

    .access-note code {
        background: #FFFFFF;
        padding: 2px 6px;
        border-radius: 4px;
        font-size: 12px;
        color: #3E6291;
        border: 1px solid #E3E9F0;
    }

    .note-warning {
        color: #8A4A3A;
        font-size: 12px;
        margin-top: 8px !important;
    }

    .alert {
        padding: 12px 16px;
        border-radius: 8px;
        margin-bottom: 16px;
        border-left: 4px solid transparent;
        font-size: 14px;
    }

    .alert-danger {
        background: #FDF0ED;
        border-left-color: #D08770;
        color: #8A4A3A;
    }

    .alert-warning {
        background: #FDF7EB;
        border-left-color: #E4B75B;
        color: #8A6D2A;
    }

    .alert-success {
        background: #EDF7F3;
        border-left-color: #7FB69E;
        color: #2D6B56;
    }

    .alert-content {
        display: flex;
        gap: 10px;
        align-items: flex-start;
    }

    .alert-icon {
        font-size: 18px;
        flex-shrink: 0;
    }

    .alert-content ul {
        margin: 4px 0 0 18px;
        padding: 0;
    }

    .alert-content ul li {
        margin-bottom: 2px;
    }

    @media (max-width: 480px) {
        .access-card { padding: 20px 16px; }
        .access-title { font-size: 22px; }
        .access-icon { font-size: 40px; }
        .form-control { font-size: 13px; padding: 9px 12px; }
        .btn-access { font-size: 14px; padding: 10px; }
    }
</style>

<!-- ============================================ -->
<!-- JAVASCRIPT -->
<!-- ============================================ -->
<?php
// Include footer
require_once dirname(__DIR__) . '/includes/footer.php';
?>