<?php
// auth/forgot_password.php - Password reset request

// Define page title
$pageTitle = 'Forgot Password';

// Include configuration and functions
require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/functions.php';

// Check if user is already logged in
if (isLoggedIn()) {
    $dashboardMap = [
        'admin' => BASE_URL . '/public/admin/dashboard.php',
        'employer' => BASE_URL . '/employer/dashboard.php',
        'student' => BASE_URL . '/public/student/dashboard.php'
    ];
    $redirect = isset($dashboardMap[$_SESSION['role']]) ? 
                $dashboardMap[$_SESSION['role']] : 
                BASE_URL . '/public/index.php';
    redirect($redirect);
}

// Initialize variables
$errors = [];
$success = false;
$email = '';

// Process form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Validate CSRF token
    if (!validateCsrf()) {
        $errors[] = 'Security validation failed. Please try again.';
    } else {
        $email = trim($_POST['email'] ?? '');
        
        if (empty($email)) {
            $errors[] = 'Please enter your email address.';
        } elseif (!validateEmail($email)) {
            $errors[] = 'Please enter a valid email address.';
        }
        
        if (empty($errors)) {
            // Check if user exists
            $user = getUserByEmail($email);
            
            if ($user) {
                // Generate reset token
                $token = generateResetToken($user['user_id']);
                
                if ($token) {
                    // Get user name for email
                    $name = '';
                    if ($user['role'] === 'student') {
                        $student = dbFetchOne(
                            "SELECT full_name FROM students WHERE user_id = ?",
                            [$user['user_id']]
                        );
                        $name = $student['full_name'] ?? 'User';
                    } elseif ($user['role'] === 'employer') {
                        $employer = dbFetchOne(
                            "SELECT contact_name FROM employers WHERE user_id = ?",
                            [$user['user_id']]
                        );
                        $name = $employer['contact_name'] ?? 'User';
                    } else {
                        $name = 'Administrator';
                    }
                    
                    // Send reset email
                    if (function_exists('sendPasswordResetEmail')) {
                        sendPasswordResetEmail($email, $name, $token);
                    }
                    
                    $success = true;
                    
                    // Log the action
                    logAction(
                        $user['user_id'],
                        'requested_password_reset',
                        'user',
                        $user['user_id'],
                        "Password reset requested for email: {$email}"
                    );
                    
                    setFlash('success', 'A one-time password reset code has been sent to your email.');
                } else {
                    $errors[] = 'An error occurred. Please try again.';
                }
            } else {
                // Don't reveal if email exists or not for security
                $success = true;
                setFlash('success', 'If an account exists with this email, a one-time password reset code has been sent.');
            }
        }
    }
}

// If success, redirect to the code entry screen
if ($success) {
    redirect(BASE_URL . '/auth/reset_password.php');
}

// Include header
require_once dirname(__DIR__) . '/includes/header.php';
?>

<!-- ============================================ -->
<!-- FORGOT PASSWORD -->
<!-- ============================================ -->

<div class="forgot-password-page">
    
    <div class="forgot-container">
        
        <!-- Logo/Brand -->
        <div class="forgot-brand">
            <img src="<?php echo ASSETS_URL; ?>/images/<?php echo htmlspecialchars(getSiteLogo()); ?>" 
                 alt="<?php echo htmlspecialchars(getSiteName()); ?>" 
                 class="forgot-logo"
                 onerror="this.src='<?php echo ASSETS_URL; ?>/images/default-logo.png'">
            <h1 class="forgot-title"><?php echo htmlspecialchars(getSiteName()); ?></h1>
            <p class="forgot-subtitle">Reset Your Password</p>
        </div>
        
        <!-- Forgot Password Form -->
        <div class="forgot-card">
            
            <!-- Flash Messages -->
            <?php displayFlash(); ?>
            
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
            
            <div class="forgot-info">
                <p>Enter your email address. If an account matches, we will send you a six-digit reset code.</p>
            </div>
            
            <form method="POST" action="" class="forgot-form">
                <?php echo csrfField(); ?>
                
                <div class="form-group">
                    <label class="form-label" for="email">Email Address</label>
                    <input type="email" 
                           id="email" 
                           name="email" 
                           class="form-control"
                           value="<?php echo htmlspecialchars($email); ?>"
                           placeholder="you@example.com"
                           required>
                </div>
                
                <button type="submit" class="btn btn-primary btn-reset">
                     Send Reset Code
                </button>
                
                <div class="forgot-footer">
                    <a href="<?php echo BASE_URL; ?>/auth/login.php" class="back-link">
                        ← Back to Login
                    </a>
                </div>
            </form>
            
        </div>
        
        <!-- Footer Note -->
        <div class="forgot-note">
            <p>If you don't receive the email, please check your spam folder or contact support.</p>
        </div>
        
    </div>
</div>

<!-- ============================================ -->
<!-- FORGOT PASSWORD STYLES -->
<!-- ============================================ -->
<style>
    /* ==========================================
       FORGOT PASSWORD PAGE
       ========================================== */
    .forgot-password-page {
        min-height: 100vh;
        display: flex;
        align-items: center;
        justify-content: center;
        background: linear-gradient(135deg, #EAF2FB 0%, #F7FAFD 100%);
        padding: 20px;
    }
    
    .forgot-container {
        width: 100%;
        max-width: 420px;
    }
    
    /* ==========================================
       FORGOT BRAND
       ========================================== */
    .forgot-brand {
        text-align: center;
        margin-bottom: 30px;
    }
    
    .forgot-logo {
        height: 60px;
        width: auto;
        object-fit: contain;
        margin-bottom: 12px;
    }
    
    .forgot-title {
        font-size: 24px;
        font-weight: 700;
        color: #3E6291;
        margin: 0;
        letter-spacing: -0.5px;
    }
    
    .forgot-subtitle {
        font-size: 16px;
        color: #6B7789;
        margin: 4px 0 0 0;
    }
    
    /* ==========================================
       FORGOT CARD
       ========================================== */
    .forgot-card {
        background: #FFFFFF;
        border-radius: 16px;
        box-shadow: 0 8px 40px rgba(0,0,0,0.08);
        padding: 32px 28px;
        border: 1px solid #E3E9F0;
    }
    
    /* ==========================================
       FORGOT INFO
       ========================================== */
    .forgot-info {
        text-align: center;
        margin-bottom: 24px;
    }
    
    .forgot-info p {
        font-size: 14px;
        color: #6B7789;
        margin: 0;
        line-height: 1.6;
    }
    
    /* ==========================================
       FORM
       ========================================== */
    .forgot-form {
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
        display: block;
        font-size: 13px;
        font-weight: 600;
        color: #2F3B52;
        margin-bottom: 4px;
    }
    
    .form-control {
        width: 100%;
        padding: 10px 14px;
        border: 1px solid #E3E9F0;
        border-radius: 8px;
        font-size: 14px;
        font-family: inherit;
        transition: all 0.2s ease;
        background: #FFFFFF;
        color: #2F3B52;
    }
    
    .form-control:focus {
        outline: none;
        border-color: #3E6291;
        box-shadow: 0 0 0 3px rgba(62, 98, 145, 0.1);
    }
    
    /* ==========================================
       BUTTON
       ========================================== */
    .btn-reset {
        width: 100%;
        justify-content: center;
        padding: 12px;
        font-size: 15px;
        border-radius: 8px;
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
    
    /* ==========================================
       FORGOT FOOTER
       ========================================== */
    .forgot-footer {
        display: flex;
        justify-content: center;
        align-items: center;
        gap: 8px;
        font-size: 13px;
        flex-wrap: wrap;
        padding-top: 8px;
    }
    
    .back-link {
        color: #6B7789;
        text-decoration: none;
        transition: all 0.2s ease;
    }
    
    .back-link:hover {
        color: #3E6291;
        text-decoration: underline;
    }
    
    .forgot-divider {
        color: #E3E9F0;
    }
    
    /* ==========================================
       FORGOT NOTE
       ========================================== */
    .forgot-note {
        text-align: center;
        margin-top: 20px;
        font-size: 13px;
        color: #6B7789;
    }
    
    /* ==========================================
       ALERT
       ========================================== */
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
    
    .alert-success {
        background: #EDF7F3;
        border-left-color: #7FB69E;
        color: #2D6B56;
    }
    
    .alert-content {
        display: flex;
        gap: 12px;
        align-items: flex-start;
    }
    
    .alert-icon {
        font-size: 20px;
        flex-shrink: 0;
    }
    
    .alert-content ul {
        margin: 6px 0 0 20px;
        padding: 0;
    }
    
    .alert-content ul li {
        margin-bottom: 2px;
    }
    
    /* ==========================================
       RESPONSIVE
       ========================================== */
    @media (max-width: 480px) {
        .forgot-card {
            padding: 24px 16px;
        }
        
        .forgot-title {
            font-size: 20px;
        }
        
        .forgot-logo {
            height: 48px;
        }
        
        .form-control {
            font-size: 13px;
            padding: 8px 12px;
        }
        
        .btn-reset {
            font-size: 14px;
            padding: 10px;
        }
        
        .forgot-footer {
            font-size: 12px;
            flex-direction: column;
            gap: 4px;
        }
        
        .forgot-divider {
            display: none;
        }
    }
</style>

<?php
// Include footer
require_once dirname(__DIR__) . '/includes/footer.php';
?>