<?php
// auth/change_password.php - Change user password

// Define page title
$pageTitle = 'Change Password';

// Include configuration and functions
require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/auth_check.php';

// Check if user is logged in
if (!isLoggedIn()) {
    setFlash('warning', 'Please login to change your password.');
    redirect(BASE_URL . '/auth/login.php');
}

$userId = $_SESSION['user_id'];
$roleDashboardMap = [
    'admin' => BASE_URL . '/admin/dashboard.php',
    'employer' => BASE_URL . '/employer/dashboard.php',
    'student' => BASE_URL . '/student/dashboard.php',
    'supervisor' => BASE_URL . '/supervisor/dashboard.php',
];
$dashboardUrl = $roleDashboardMap[$_SESSION['role'] ?? ''] ?? BASE_URL . '/public/index.php';

/**
 * Safely pull a value out of an array with a fallback — avoids
 * "undefined array key" warnings if a column is missing/renamed.
 */
function sval($arr, $key, $default = '') {
    if (!is_array($arr)) return $default;
    return array_key_exists($key, $arr) && $arr[$key] !== null ? $arr[$key] : $default;
}

// ============================================
// ACCOUNT IDENTITY — shown so the user can confirm
// they're resetting the right account before proceeding
// ============================================
$accountRow = dbFetchOne(
    "SELECT user_id, email, role, status, created_at FROM users WHERE user_id = ?",
    [$userId]
);
$account = array_merge([
    'user_id'    => $userId,
    'email'      => $_SESSION['email'] ?? '',
    'role'       => $_SESSION['role'] ?? '',
    'status'     => 'active',
    'created_at' => null,
], is_array($accountRow) ? $accountRow : []);

// Student-specific identity fields (student number, registration number)
$studentIdentity = null;
if (($account['role'] ?? '') === 'student') {
    $studentRow = dbFetchOne(
        "SELECT student_number, registration_number, full_name, course
         FROM students WHERE user_id = ?",
        [$userId]
    );
    if (is_array($studentRow)) {
        $studentIdentity = array_merge([
            'student_number'      => '',
            'registration_number' => '',
            'full_name'           => '',
            'course'              => '',
        ], $studentRow);
    }
}

// Initialize variables
$errors = [];
$success = false;

// Process form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Validate CSRF token
    if (!validateCsrf()) {
        $errors[] = 'Security validation failed. Please try again.';
    } else {
        $current_password = $_POST['current_password'] ?? '';
        $new_password = $_POST['new_password'] ?? '';
        $confirm_password = $_POST['confirm_password'] ?? '';
        
        // Validation
        if (empty($current_password)) {
            $errors[] = 'Please enter your current password.';
        }
        
        if (empty($new_password)) {
            $errors[] = 'Please enter a new password.';
        }
        
        if (empty($confirm_password)) {
            $errors[] = 'Please confirm your new password.';
        }
        
        if (empty($errors) && $new_password !== $confirm_password) {
            $errors[] = 'Passwords do not match.';
        }
        
        // Verify current password
        if (empty($errors) && !verifyUserPassword($userId, $current_password)) {
            $errors[] = 'Current password is incorrect.';
        }
        
        // Validate new password strength
        if (empty($errors)) {
            $validation = validatePasswordStrength($new_password);
            if (!$validation['valid']) {
                $errors = array_merge($errors, $validation['errors']);
            }
        }
        
        // If no errors, change password
        if (empty($errors)) {
            $wasForcedPasswordChange = needsPasswordChange();
            if (changeUserPassword($userId, $new_password)) {
                $_SESSION['force_password_change'] = 0;
                $success = true;
                setFlash('success', 'Password changed successfully!');
                
                // Clear any remember me tokens
                dbDelete('user_tokens', 'user_id = ?', [$userId]);

                if ($wasForcedPasswordChange) {
                    redirect($dashboardUrl);
                }
            } else {
                $errors[] = 'An error occurred while changing your password. Please try again.';
            }
        }
    }
}

// Include header
require_once dirname(__DIR__) . '/includes/header.php';
?>

<!-- ============================================ -->
<!-- CHANGE PASSWORD -->
<!-- ============================================ -->

<div class="change-password-page">

    <!-- Account Information -->
    <!-- Lets the user confirm they're resetting the right account
         before they proceed. Sensitive fields are intentionally left out. -->
    <div class="card account-card">
        <div class="card-header">
            <h3 class="card-title"> Account Information</h3>
            <span class="card-subtitle">Confirm these are your details before changing your password</span>
        </div>
        <div class="account-info">
            <?php if ($studentIdentity): ?>
                <?php if (sval($studentIdentity, 'full_name') !== ''): ?>
                    <div class="account-item">
                        <span class="account-label">Full Name</span>
                        <span class="account-value"><?php echo htmlspecialchars(sval($studentIdentity, 'full_name')); ?></span>
                    </div>
                <?php endif; ?>
                <div class="account-item">
                    <span class="account-label">Student Number</span>
                    <span class="account-value"><?php echo htmlspecialchars(sval($studentIdentity, 'student_number', 'N/A')); ?></span>
                </div>
                <div class="account-item">
                    <span class="account-label">Registration Number</span>
                    <span class="account-value"><?php echo htmlspecialchars(sval($studentIdentity, 'registration_number', 'N/A')); ?></span>
                </div>
                <?php if (sval($studentIdentity, 'course') !== ''): ?>
                    <div class="account-item">
                        <span class="account-label">Course</span>
                        <span class="account-value"><?php echo htmlspecialchars(sval($studentIdentity, 'course')); ?></span>
                    </div>
                <?php endif; ?>
            <?php endif; ?>
            <div class="account-item">
                <span class="account-label">Current Email</span>
                <span class="account-value"><?php echo htmlspecialchars(sval($account, 'email')); ?></span>
            </div>
            <div class="account-item">
                <span class="account-label">Account Role</span>
                <span class="account-value"><?php echo htmlspecialchars(ucfirst(sval($account, 'role', 'user'))); ?></span>
            </div>
            <div class="account-item">
                <span class="account-label">Account Status</span>
                <span class="account-value status-badge <?php echo htmlspecialchars(sval($account, 'status', 'active')); ?>">
                    <?php echo ucfirst(htmlspecialchars(sval($account, 'status', 'active'))); ?>
                </span>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <h3 class="card-title"> Change Password</h3>
            <span class="card-subtitle">Update your account password</span>
        </div>
        
        <!-- Success Message -->
        <?php if ($success): ?>
            <div class="alert alert-success">
                <div class="alert-content">
                    <span class="alert-icon"></span>
                    <div>
                        <strong>Password changed successfully!</strong>
                        <p>Your password has been updated. You can now use your new password to login.</p>
                        <div class="alert-actions">
                            <a href="<?php echo htmlspecialchars($dashboardUrl); ?>" class="btn btn-primary btn-sm">
                                Go to Dashboard
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        <?php endif; ?>
        
        <!-- Error Messages -->
        <?php if (!empty($errors)): ?>
            <div class="alert alert-danger">
                <div class="alert-content">
                    <span class="alert-icon"></span>
                    <div>
                        <strong>Please fix the following errors:</strong>
                        <ul>
                            <?php foreach ($errors as $error): ?>
                                <li><?php echo htmlspecialchars($error); ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                </div>
            </div>
        <?php endif; ?>
        
        <!-- Change Password Form -->
        <?php if (!$success): ?>
        <form method="POST" action="" class="password-form">
            <?php echo csrfField(); ?>
            
            <div class="form-group">
                <label class="form-label" for="current_password">
                    Current Password <span class="required">*</span>
                </label>
                <div class="password-wrapper">
                    <input type="password" 
                           id="current_password" 
                           name="current_password" 
                           class="form-control"
                           placeholder="Enter your current password"
                           required
                           autofocus>
                    <button type="button" class="password-toggle" onclick="togglePassword('current_password')">
                        
                    </button>
                </div>
            </div>
            
            <div class="form-group">
                <label class="form-label" for="new_password">
                    New Password <span class="required">*</span>
                </label>
                <div class="password-wrapper">
                    <input type="password" 
                           id="new_password" 
                           name="new_password" 
                           class="form-control"
                           placeholder="Enter your new password"
                           required
                           oninput="checkPasswordStrength(this.value)">
                    <button type="button" class="password-toggle" onclick="togglePassword('new_password')">
                        
                    </button>
                </div>
                <div id="password-strength" class="password-strength"></div>
                <div class="form-hint">
                    Password must be at least 8 characters and include uppercase, lowercase, and numbers.
                </div>
            </div>
            
            <div class="form-group">
                <label class="form-label" for="confirm_password">
                    Confirm New Password <span class="required">*</span>
                </label>
                <div class="password-wrapper">
                    <input type="password" 
                           id="confirm_password" 
                           name="confirm_password" 
                           class="form-control"
                           placeholder="Confirm your new password"
                           required>
                    <button type="button" class="password-toggle" onclick="togglePassword('confirm_password')">
                        
                    </button>
                </div>
            </div>
            
            <!-- Password Requirements -->
            <div class="requirements-box">
                <h4> Password Requirements</h4>
                <ul id="requirements-list">
                    <li id="req-length" class="requirement-item">
                        <span class="req-icon" aria-hidden="true"></span>
                        At least 8 characters
                    </li>
                    <li id="req-uppercase" class="requirement-item">
                        <span class="req-icon" aria-hidden="true"></span>
                        At least one uppercase letter
                    </li>
                    <li id="req-lowercase" class="requirement-item">
                        <span class="req-icon" aria-hidden="true"></span>
                        At least one lowercase letter
                    </li>
                    <li id="req-number" class="requirement-item">
                        <span class="req-icon" aria-hidden="true"></span>
                        At least one number
                    </li>
                    <li id="req-special" class="requirement-item">
                        <span class="req-icon" aria-hidden="true"></span>
                        At least one special character (optional)
                    </li>
                </ul>
            </div>
            
            <div class="form-actions">
                <button type="submit" class="btn btn-primary">
                    <span class="btn-icon"></span> Change Password
                </button>
                <a href="<?php echo htmlspecialchars($dashboardUrl); ?>" class="btn btn-secondary">
                    Cancel
                </a>
            </div>
        </form>
        <?php endif; ?>
    </div>
    
    <!-- Security Tips -->
    <div class="security-tips">
        <div class="tip-icon"></div>
        <div class="tip-content">
            <h4>Password Security Tips</h4>
            <ul>
                <li>Use a unique password that you don't use for other accounts</li>
                <li>Make it at least 12 characters long for better security</li>
                <li>Use a combination of letters, numbers, and special characters</li>
                <li>Avoid using personal information like your name or birthdate</li>
                <li>Consider using a password manager to generate and store strong passwords</li>
            </ul>
        </div>
    </div>
</div>

<!-- ============================================ -->
<!-- STYLES -->
<!-- ============================================ -->
<style>
    /* ==========================================
       CHANGE PASSWORD PAGE
       ========================================== */
    .change-password-page {
        max-width: 600px;
        margin: 0 auto;
    }
    
    /* ==========================================
       CARD
       ========================================== */
    .card {
        background: var(--card-bg, #FFFFFF);
        border-radius: 12px;
        border: 1px solid var(--border-color, #E3E9F0);
        box-shadow: 0 1px 3px rgba(0,0,0,0.06);
        padding: 20px 24px;
        margin-bottom: 20px;
    }
    
    .card-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin-bottom: 16px;
        padding-bottom: 12px;
        border-bottom: 1px solid var(--border-color, #E3E9F0);
        flex-wrap: wrap;
        gap: 8px;
    }
    
    .card-title {
        font-size: 16px;
        font-weight: 600;
        color: var(--primary-text, #2F3B52);
        margin: 0;
    }
    
    .card-subtitle {
        font-size: 13px;
        color: var(--secondary-text, #6B7789);
    }

    /* ==========================================
       ACCOUNT INFORMATION
       ========================================== */
    .account-card {
        background: linear-gradient(135deg, var(--accent-light, #EBF2FA), var(--page-bg, #F7F9FC));
    }

    .account-info {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 8px 24px;
    }

    .account-item {
        display: flex;
        justify-content: space-between;
        align-items: center;
        padding: 8px 0;
        border-bottom: 1px solid var(--border-color, #E3E9F0);
        font-size: 14px;
        gap: 12px;
    }

    .account-item:last-child { border-bottom: none; }

    .account-label {
        color: var(--secondary-text, #6B7789);
        font-weight: 500;
        flex-shrink: 0;
    }

    .account-value {
        color: var(--primary-text, #2F3B52);
        font-weight: 600;
        text-align: right;
        word-break: break-word;
    }

    .status-badge {
        display: inline-block;
        padding: 2px 10px;
        border-radius: 50px;
        font-size: 11px;
        font-weight: 600;
        text-transform: capitalize;
    }
    .status-badge.active   { background: #EDF7F3; color: #2D6B56; }
    .status-badge.disabled { background: #FDF0ED; color: #8A4A3A; }
    .status-badge.pending  { background: #FDF7EB; color: #8A6D2A; }
    
    /* ==========================================
       FORM
       ========================================== */
    .password-form {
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
        font-size: 14px;
        font-weight: 600;
        color: var(--primary-text, #2F3B52);
    }
    
    .required {
        color: var(--danger, #D08770);
    }
    
    .form-hint {
        font-size: 12px;
        color: var(--secondary-text, #6B7789);
        margin-top: 2px;
    }
    
    .form-control {
        padding: 10px 14px;
        border: 1px solid var(--border-color, #E3E9F0);
        border-radius: 8px;
        font-size: 14px;
        font-family: inherit;
        transition: all 0.2s ease;
        background: white;
        color: var(--primary-text, #2F3B52);
        width: 100%;
    }
    
    .form-control:focus {
        outline: none;
        border-color: var(--accent-color, #3E6291);
        box-shadow: 0 0 0 3px rgba(62, 98, 145, 0.1);
    }
    
    /* ==========================================
       PASSWORD TOGGLE
       ========================================== */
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
        color: var(--secondary-text, #6B7789);
        border-radius: 6px;
        transition: all 0.2s ease;
    }
    
    .password-toggle:hover {
        background: var(--page-bg, #F7F9FC);
    }
    
    /* ==========================================
       PASSWORD STRENGTH
       ========================================== */
    .password-strength {
        font-size: 13px;
        margin-top: 4px;
        min-height: 20px;
    }
    
    .password-strength.weak {
        color: #D08770;
    }
    
    .password-strength.fair {
        color: #E4B75B;
    }
    
    .password-strength.good {
        color: #7FB69E;
    }
    
    .password-strength.strong {
        color: #4F9A94;
    }
    
    /* ==========================================
       REQUIREMENTS
       ========================================== */
    .requirements-box {
        padding: 12px 16px;
        background: var(--page-bg, #F7F9FC);
        border-radius: 8px;
        border: 1px solid var(--border-color, #E3E9F0);
    }
    
    .requirements-box h4 {
        font-size: 14px;
        font-weight: 600;
        color: var(--secondary-text, #6B7789);
        margin: 0 0 8px 0;
    }
    
    .requirements-box ul {
        margin: 0;
        padding: 0;
        list-style: none;
    }
    
    .requirement-item {
        display: flex;
        align-items: center;
        gap: 8px;
        padding: 2px 0;
        font-size: 13px;
        color: var(--secondary-text, #6B7789);
        transition: all 0.2s ease;
    }
    
    .requirement-item.met {
        color: var(--success, #7FB69E);
    }
    
    .requirement-item .req-icon {
        display: inline-block;
        width: 12px;
        height: 12px;
        margin-right: 5px;
        border: 1px solid currentColor;
        border-radius: 3px;
        vertical-align: -1px;
        box-sizing: border-box;
    }

    .requirement-item.met .req-icon {
        border-color: var(--success, #7FB69E);
        background: var(--success, #7FB69E);
    }

    .requirement-item.met .req-icon::after {
        content: '';
        display: block;
        width: 4px;
        height: 7px;
        margin: 0 auto;
        border: solid #fff;
        border-width: 0 1.5px 1.5px 0;
        transform: rotate(45deg);
    }
    
    /* ==========================================
       FORM ACTIONS
       ========================================== */
    .form-actions {
        display: flex;
        gap: 12px;
        padding-top: 16px;
        border-top: 1px solid var(--border-color, #E3E9F0);
        flex-wrap: wrap;
    }
    
    .btn {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 10px 24px;
        border-radius: 8px;
        font-size: 14px;
        font-weight: 500;
        text-decoration: none;
        border: 1px solid transparent;
        cursor: pointer;
        transition: all 0.2s ease;
        font-family: inherit;
        line-height: 1.4;
    }
    
    .btn-primary {
        background: var(--accent-color, #3E6291);
        color: white;
        border-color: var(--accent-color, #3E6291);
    }
    
    .btn-primary:hover {
        background: var(--accent-dark, #2A4A6F);
        border-color: var(--accent-dark, #2A4A6F);
        color: white;
    }
    
    .btn-secondary {
        background: var(--page-bg, #F7F9FC);
        color: var(--primary-text, #2F3B52);
        border-color: var(--border-color, #E3E9F0);
    }
    
    .btn-secondary:hover {
        background: var(--border-color, #E3E9F0);
    }
    
    .btn-sm {
        padding: 6px 14px;
        font-size: 12px;
    }
    
    .btn-icon {
        font-size: 16px;
    }
    
    /* ==========================================
       ALERT
       ========================================== */
    .alert {
        padding: 16px 20px;
        border-radius: 12px;
        margin-bottom: 20px;
        border-left: 4px solid transparent;
    }
    
    .alert-success {
        background: #EDF7F3;
        border-left-color: var(--success, #7FB69E);
        color: #2D6B56;
    }
    
    .alert-danger {
        background: #FDF0ED;
        border-left-color: var(--danger, #D08770);
        color: #8A4A3A;
    }
    
    .alert-content {
        display: flex;
        gap: 12px;
        align-items: flex-start;
    }
    
    .alert-icon {
        font-size: 24px;
        flex-shrink: 0;
    }
    
    .alert-content ul {
        margin: 6px 0 0 20px;
        padding: 0;
    }
    
    .alert-content ul li {
        margin-bottom: 2px;
    }
    
    .alert-actions {
        display: flex;
        gap: 10px;
        margin-top: 12px;
        flex-wrap: wrap;
    }
    
    /* ==========================================
       SECURITY TIPS
       ========================================== */
    .security-tips {
        display: flex;
        align-items: flex-start;
        gap: 14px;
        background: #EBF2FA;
        border-radius: 12px;
        padding: 16px 20px;
        border: 1px solid rgba(62, 98, 145, 0.2);
    }
    
    .tip-icon {
        font-size: 28px;
        flex-shrink: 0;
    }
    
    .tip-content h4 {
        font-size: 15px;
        font-weight: 600;
        color: var(--primary-text, #2F3B52);
        margin: 0 0 6px 0;
    }
    
    .tip-content ul {
        margin: 0;
        padding: 0 0 0 20px;
        font-size: 14px;
        color: var(--secondary-text, #6B7789);
    }
    
    .tip-content ul li {
        margin-bottom: 4px;
    }
    
    /* ==========================================
       RESPONSIVE
       ========================================== */
    @media (max-width: 768px) {
        .change-password-page {
            padding: 0 8px;
        }
        
        .card {
            padding: 16px;
        }
        
        .card-header {
            flex-direction: column;
            align-items: flex-start;
        }

        .account-info {
            grid-template-columns: 1fr;
        }

        .account-item {
            flex-direction: column;
            align-items: flex-start;
            gap: 2px;
        }

        .account-value {
            text-align: left;
        }
        
        .form-actions {
            flex-direction: column;
        }
        
        .form-actions .btn {
            width: 100%;
            justify-content: center;
        }
        
        .alert-content {
            flex-direction: column;
        }
        
        .alert-actions {
            flex-direction: column;
        }
        
        .alert-actions .btn {
            width: 100%;
            justify-content: center;
        }
        
        .security-tips {
            flex-direction: column;
        }
    }
    
    @media (max-width: 480px) {
        .form-control {
            font-size: 13px;
            padding: 8px 12px;
        }
        
        .card {
            padding: 12px;
        }
    }
</style>

<!-- ============================================ -->
<!-- JAVASCRIPT -->
<!-- ============================================ -->
<script>
// Toggle password visibility
function togglePassword(inputId) {
    var input = document.getElementById(inputId);
    var toggleBtn = input.parentElement.querySelector('.password-toggle');
    
    if (input.type === 'password') {
        input.type = 'text';
        toggleBtn.textContent = '';
    } else {
        input.type = 'password';
        toggleBtn.textContent = '';
    }
}

// Check password strength and requirements
function checkPasswordStrength(password) {
    var strengthDiv = document.getElementById('password-strength');
    
    if (password.length === 0) {
        strengthDiv.textContent = '';
        strengthDiv.className = 'password-strength';
        updateRequirements(password);
        return;
    }
    
    // Check strength
    var score = 0;
    if (password.length >= 8) score++;
    if (password.length >= 12) score++;
    if (/[a-z]/.test(password)) score++;
    if (/[A-Z]/.test(password)) score++;
    if (/[0-9]/.test(password)) score++;
    if (/[^a-zA-Z0-9]/.test(password)) score++;
    
    var label, className;
    if (score <= 2) {
        label = 'Weak';
        className = 'weak';
    } else if (score <= 4) {
        label = 'Fair';
        className = 'fair';
    } else if (score <= 6) {
        label = 'Good';
        className = 'good';
    } else {
        label = 'Strong';
        className = 'strong';
    }
    
    strengthDiv.textContent = 'Strength: ' + label;
    strengthDiv.className = 'password-strength ' + className;
    
    // Update requirements
    updateRequirements(password);
}

// Update password requirements list
function updateRequirements(password) {
    var requirements = [
        { id: 'req-length', check: password.length >= 8 },
        { id: 'req-uppercase', check: /[A-Z]/.test(password) },
        { id: 'req-lowercase', check: /[a-z]/.test(password) },
        { id: 'req-number', check: /[0-9]/.test(password) },
        { id: 'req-special', check: /[^a-zA-Z0-9]/.test(password) }
    ];
    
    requirements.forEach(function(req) {
        var element = document.getElementById(req.id);
        if (element) {
            if (req.check) {
                element.classList.add('met');
            } else {
                element.classList.remove('met');
            }
        }
    });
}

// Initialize requirements on page load
document.addEventListener('DOMContentLoaded', function() {
    // Check if there's a password value already (after form error)
    var newPassword = document.getElementById('new_password');
    if (newPassword && newPassword.value) {
        checkPasswordStrength(newPassword.value);
    }
});
</script>

<?php
// Include footer
require_once dirname(__DIR__) . '/includes/footer.php';
?>