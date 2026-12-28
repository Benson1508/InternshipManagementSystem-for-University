<?php
// auth/login.php - User login with role-based authentication

// Define page title
$pageTitle = 'Login';

// Include configuration and functions
require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/auth_check.php';

// ============================================
// ROLE -> DASHBOARD MAP
// Single source of truth so we can't forget a role again.
// ============================================
$roleDashboardMap = [
    'admin'      => BASE_URL . '/admin/dashboard.php',
    'employer'   => BASE_URL . '/employer/dashboard.php',
    'student'    => BASE_URL . '/student/dashboard.php',
    'supervisor' => BASE_URL . '/supervisor/dashboard.php',
];

// Check if user is already logged in
if (isLoggedIn()) {
    $redirect = $roleDashboardMap[$_SESSION['role']] ?? BASE_URL . '/public/index.php';
    redirect($redirect);
}

// ============================================
// SITE BRANDING (logo + name + motto) — same source as navbar
// ============================================
$siteSettings = getSiteSettings();
$siteName     = $siteSettings['site_name'] ?? DEFAULT_SITE_NAME;

$brandLogoUrl = function_exists('getSiteLogoUrl')
    ? getSiteLogoUrl()
    : (ASSETS_URL . '/images/' . DEFAULT_LOGO_PATH);

// Cache-buster so a re-uploaded logo isn't served stale from browser cache
$brandLogoVersion = urlencode($siteSettings['updated_at'] ?? '');
$brandLogoUrlFull = $brandLogoUrl . ($brandLogoVersion !== '' ? '?v=' . $brandLogoVersion : '');

// ============================================
// POST-LOGOUT AUTO-REDIRECT TO HOME
// ============================================
$autoRedirectHome = false;
if (isset($_GET['from']) && $_GET['from'] === 'logout') {
    $autoRedirectHome = true;
    unset($_SESSION['post_logout_redirect']);
}

// Initialize variables
$errors = [];
$email = '';
$student_number = '';
$activeTab = isset($_GET['tab']) ? $_GET['tab'] : 'student';

// Process login
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $loginType = isset($_POST['login_type']) ? $_POST['login_type'] : 'student';
    $activeTab = $loginType;

    if (!validateCsrf()) {
        $errors[] = 'Security validation failed. Please try again.';
    } elseif (isLoginBlocked()) {
        $errors[] = 'Too many failed login attempts. Please try again later.';
    } else {
        if ($loginType === 'student') {
            $student_number = trim($_POST['student_number'] ?? '');
            $password = $_POST['password'] ?? '';

            if (empty($student_number)) {
                $errors[] = 'Please enter your student number.';
            } elseif (!validateStudentNumber($student_number)) {
                $errors[] = 'Invalid student number format. Must be 10 digits.';
            }

            if (empty($password)) {
                $errors[] = 'Please enter your password.';
            }

            if (empty($errors)) {
                $user = getUserByStudentNumber($student_number);

                if ($user && $user['status'] === 'active') {
                    if (verifyUserPassword($user['user_id'], $password)) {
                        setupUserSession($user['user_id']);
                        trackLoginAttempt($student_number, true);

                        $redirect = isset($_SESSION['redirect_after_login'])
                                    ? $_SESSION['redirect_after_login']
                                    : $roleDashboardMap[$user['role']];
                        unset($_SESSION['redirect_after_login']);
                        redirect($redirect);
                    } else {
                        $errors[] = 'Invalid student number or password.';
                        trackLoginAttempt($student_number, false);
                    }
                } elseif ($user && $user['status'] === 'disabled') {
                    $errors[] = 'Your account has been disabled. Please contact the administrator.';
                } else {
                    $errors[] = 'Invalid student number or password.';
                    trackLoginAttempt($student_number, false);
                }
            }
        } else {
            $email = trim($_POST['email'] ?? '');
            $password = $_POST['password'] ?? '';
            $remember = isset($_POST['remember']) ? true : false;

            if (empty($email)) {
                $errors[] = 'Please enter your email address.';
            } elseif (!validateEmail($email)) {
                $errors[] = 'Please enter a valid email address.';
            }

            if (empty($password)) {
                $errors[] = 'Please enter your password.';
            }

            if (empty($errors)) {
                $user = getUserByEmail($email);

                if ($user && $user['status'] === 'active') {
                    if (verifyUserPassword($user['user_id'], $password)) {
                        setupUserSession($user['user_id']);
                        trackLoginAttempt($email, true);

                        if ($remember) {
                            $token = bin2hex(random_bytes(32));
                            $expires = date('Y-m-d H:i:s', strtotime('+30 days'));

                            dbInsert('user_tokens', [
                                'user_id'    => $user['user_id'],
                                'token'      => $token,
                                'expires_at' => $expires,
                                'created_at' => date('Y-m-d H:i:s')
                            ]);

                            $secureCookie = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
                            setcookie('remember_token', $token, [
                                'expires' => time() + 2592000,
                                'path' => '/',
                                'secure' => $secureCookie,
                                'httponly' => true,
                                'samesite' => 'Lax',
                            ]);
                        }

                        $redirect = isset($_SESSION['redirect_after_login'])
                                    ? $_SESSION['redirect_after_login']
                                    : ($roleDashboardMap[$user['role']] ?? BASE_URL . '/public/index.php');
                        unset($_SESSION['redirect_after_login']);
                        redirect($redirect);
                    } else {
                        $errors[] = 'Invalid email or password.';
                        trackLoginAttempt($email, false);
                    }
                } elseif ($user && $user['status'] === 'disabled') {
                    $errors[] = 'Your account has been disabled. Please contact the administrator.';
                } else {
                    $errors[] = 'Invalid email or password.';
                    trackLoginAttempt($email, false);
                }
            }
        }
    }
}

if (!empty($errors)) {
    setFlash('error', implode('<br>', $errors));
}

require_once dirname(__DIR__) . '/includes/header.php';
?>

<div class="login-page">
    <div class="login-container">

        <!-- Logo/Brand — same source as navbar, with cache-buster -->
        <div class="login-brand">
            <img src="<?php echo htmlspecialchars($brandLogoUrlFull); ?>"
                 alt="<?php echo htmlspecialchars($siteName); ?>"
                 class="login-logo"
                 onerror="this.src='<?php echo ASSETS_URL; ?>/images/<?php echo htmlspecialchars(DEFAULT_LOGO_PATH); ?>'">
            <h1 class="login-title"><?php echo htmlspecialchars($siteName); ?></h1>
            <?php if (getSiteMotto()): ?>
                <p class="login-motto"><?php echo htmlspecialchars(getSiteMotto()); ?></p>
            <?php endif; ?>
        </div>

        <!-- Post-logout redirect notice -->
        <?php if ($autoRedirectHome): ?>
            <div id="redirectNotice" class="redirect-notice">
                <span class="redirect-icon"></span>
                <span id="redirectNoticeText">Redirecting to home page in 4s…</span>
            </div>
        <?php endif; ?>

        <div class="login-card">

            <?php displayFlash(); ?>

            <div class="login-tabs">
                <button class="tab-btn <?php echo $activeTab === 'student' ? 'active' : ''; ?>"
                        data-tab="student"
                        onclick="switchTab('student')">
                    ‍ Student
                </button>
                <button class="tab-btn <?php echo $activeTab === 'admin' ? 'active' : ''; ?>"
                        data-tab="admin"
                        onclick="switchTab('admin')">
                     Admin / Employer
                </button>
            </div>

            <div id="student-form" class="login-form <?php echo $activeTab === 'student' ? 'active' : ''; ?>">
                <form method="POST" action="">
                    <?php echo csrfField(); ?>
                    <input type="hidden" name="login_type" value="student">

                    <div class="form-group">
                        <label class="form-label" for="student_number">
                            Student Number
                        </label>
                        <input type="text"
                               id="student_number"
                               name="student_number"
                               class="form-control"
                               value="<?php echo htmlspecialchars($student_number); ?>"
                               placeholder="e.g., 2401002675"
                               required>
                        <div class="form-hint">Enter your 10-digit student number</div>
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="password">Password</label>
                        <div class="password-wrapper">
                            <input type="password"
                                   id="password"
                                   name="password"
                                   class="form-control"
                                   placeholder="Enter your password"
                                   required>
                            <button type="button" class="password-toggle" aria-label="Show password" aria-pressed="false" onclick="togglePassword()"></button>
                        </div>
                    </div>

                    <button type="submit" class="btn btn-primary btn-login">
                         Login as Student
                    </button>

                    <div class="login-footer">
                        <a href="<?php echo BASE_URL; ?>/auth/forgot_password.php" class="forgot-link">
                            Forgot Password?
                        </a>
                    </div>
                </form>
            </div>

            <div id="admin-form" class="login-form <?php echo $activeTab === 'admin' ? 'active' : ''; ?>">
                <form method="POST" action="">
                    <?php echo csrfField(); ?>
                    <input type="hidden" name="login_type" value="admin">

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

                    <div class="form-group">
                        <label class="form-label" for="admin_password">Password</label>
                        <div class="password-wrapper">
                            <input type="password"
                                   id="admin_password"
                                   name="password"
                                   class="form-control"
                                   placeholder="Enter your password"
                                   required>
                            <button type="button" class="password-toggle" aria-label="Show password" aria-pressed="false" onclick="toggleAdminPassword()"></button>
                        </div>
                    </div>

                    <div class="form-group remember-group">
                        <label class="checkbox-label">
                            <input type="checkbox" name="remember" value="1">
                            <span>Remember me</span>
                        </label>
                    </div>

                    <button type="submit" class="btn btn-primary btn-login">
                         Login
                    </button>

                    <div class="login-footer">
                        <a href="<?php echo BASE_URL; ?>/auth/forgot_password.php" class="forgot-link">
                            Forgot Password?
                        </a>
                    </div>
                </form>
            </div>

        </div>

        <div class="login-note">
            <p>Student accounts are created by the system administrator. Contact your administrator for your sign-in details.</p>
            <p class="note-small">Employers, administrators, and university supervisors are also added by the system administrator.</p>
        </div>

    </div>
</div>

<style>
    .login-page {
        min-height: 100vh;
        display: flex;
        align-items: center;
        justify-content: center;
        background: linear-gradient(135deg, #EAF2FB 0%, #F7FAFD 100%);
        padding: 20px;
    }

    .login-container { width: 100%; max-width: 420px; }

    .login-brand { text-align: center; margin-bottom: 30px; }

    .login-logo {
        height: 60px;
        width: auto;
        object-fit: contain;
        margin-bottom: 12px;
    }

    .login-title {
        font-size: 24px;
        font-weight: 700;
        color: #3E6291;
        margin: 0;
        letter-spacing: -0.5px;
    }

    .login-motto { font-size: 14px; color: #6B7789; margin: 4px 0 0 0; }

    .redirect-notice {
        display: flex; align-items: center; justify-content: center;
        gap: 8px; padding: 10px 16px;
        background: #EBF2FA; border: 1px solid #3E6291;
        border-radius: 8px; margin-bottom: 16px;
        font-size: 13px; color: #2A4A6F; font-weight: 500;
    }
    .redirect-icon { font-size: 16px; }

    .login-card {
        background: #FFFFFF;
        border-radius: 16px;
        box-shadow: 0 8px 40px rgba(0,0,0,0.08);
        padding: 32px 28px;
        border: 1px solid #E3E9F0;
    }

    .login-tabs {
        display: grid; grid-template-columns: 1fr 1fr;
        gap: 4px; background: #F7F9FC;
        border-radius: 10px; padding: 4px; margin-bottom: 24px;
    }

    .tab-btn {
        padding: 10px 16px; border: none;
        border-radius: 8px; background: transparent;
        color: #6B7789; font-size: 14px; font-weight: 500;
        cursor: pointer; transition: all 0.2s ease; font-family: inherit;
    }
    .tab-btn:hover { color: #2F3B52; }
    .tab-btn.active {
        background: #FFFFFF; color: #3E6291;
        box-shadow: 0 2px 8px rgba(0,0,0,0.06);
    }

    .login-form { display: none; }
    .login-form.active { display: block; animation: fadeIn 0.3s ease; }

    @keyframes fadeIn {
        from { opacity: 0; transform: translateY(10px); }
        to { opacity: 1; transform: translateY(0); }
    }

    .form-group { margin-bottom: 16px; }
    .form-label {
        display: block; font-size: 13px; font-weight: 600;
        color: #2F3B52; margin-bottom: 4px;
    }

    .form-control {
        width: 100%; padding: 10px 14px;
        border: 1px solid #E3E9F0; border-radius: 8px;
        font-size: 14px; font-family: inherit;
        transition: all 0.2s ease; background: #FFFFFF; color: #2F3B52;
    }
    .form-control:focus {
        outline: none; border-color: #3E6291;
        box-shadow: 0 0 0 3px rgba(62, 98, 145, 0.1);
    }

    .form-hint { font-size: 12px; color: #6B7789; margin-top: 4px; }

    .password-wrapper { position: relative; }
    .password-wrapper .form-control { padding-right: 44px; }
    .password-toggle {
        display: flex; align-items: center; justify-content: center;
        position: absolute; right: 4px; top: 50%;
        transform: translateY(-50%);
        background: none; border: none;
        padding: 0; cursor: pointer;
        width: 34px; height: 34px; color: #6B7789;
        border-radius: 6px; transition: all 0.2s ease;
    }
    .password-toggle svg { display: block; height: 18px; width: 18px; }
    .password-toggle:hover { background: #F7F9FC; }

    .remember-group { margin-bottom: 20px; }
    .checkbox-label {
        display: flex; align-items: center; gap: 8px;
        font-size: 14px; color: #2F3B52; cursor: pointer;
    }
    .checkbox-label input[type="checkbox"] {
        width: 16px; height: 16px; cursor: pointer;
        accent-color: #3E6291;
    }

    .btn-login {
        width: 100%; justify-content: center;
        padding: 12px; font-size: 15px;
        border-radius: 8px; margin-bottom: 16px;
    }
    .btn-primary {
        background: #3E6291; color: white;
        border: 1px solid #3E6291; cursor: pointer;
        transition: all 0.2s ease; font-family: inherit;
        font-weight: 500; display: inline-flex;
        align-items: center; gap: 6px;
    }
    .btn-primary:hover { background: #2A4A6F; border-color: #2A4A6F; }

    .login-footer {
        display: flex; justify-content: center; align-items: center;
        gap: 8px; font-size: 13px; flex-wrap: wrap;
    }
    .forgot-link {
        color: #6B7789; text-decoration: none; transition: all 0.2s ease;
    }
    .forgot-link:hover {
        color: #3E6291; text-decoration: underline;
    }

    .login-note {
        text-align: center; margin-top: 20px;
        font-size: 14px; color: #6B7789;
    }
    .login-note a {
        color: #3E6291; text-decoration: none; font-weight: 500;
    }
    .login-note a:hover { text-decoration: underline; }
    .note-small { font-size: 12px; color: #9BA8B9; margin-top: 4px; }

    .alert {
        padding: 12px 16px; border-radius: 8px;
        margin-bottom: 16px; border-left: 4px solid transparent;
        font-size: 14px;
    }
    .alert-danger { background: #FDF0ED; border-left-color: #D08770; color: #8A4A3A; }
    .alert-success { background: #EDF7F3; border-left-color: #7FB69E; color: #2D6B56; }
    .alert-warning { background: #FDF7EB; border-left-color: #E4B75B; color: #8A6D2A; }
    .alert .close-btn {
        margin-left: auto; background: none; border: none;
        font-size: 18px; cursor: pointer; color: inherit; opacity: 0.6;
    }

    @media (max-width: 480px) {
        .login-card { padding: 24px 16px; }
        .login-title { font-size: 20px; }
        .login-logo { height: 48px; }
        .tab-btn { font-size: 13px; padding: 8px 12px; }
        .form-control { font-size: 13px; padding: 8px 12px; }
        .btn-login { font-size: 14px; padding: 10px; }
        .login-footer { font-size: 12px; }
    }
</style>

<script>
function switchTab(tab) {
    document.querySelectorAll('.tab-btn').forEach(function(btn) {
        btn.classList.remove('active');
    });
    document.querySelector('.tab-btn[data-tab="' + tab + '"]').classList.add('active');

    document.querySelectorAll('.login-form').forEach(function(form) {
        form.classList.remove('active');
    });
    document.getElementById(tab + '-form').classList.add('active');

    var url = new URL(window.location.href);
    url.searchParams.set('tab', tab);
    window.history.replaceState({}, '', url);
}

var passwordEyeIcon = '<svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12Z" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/><circle cx="12" cy="12" r="3" stroke="currentColor" stroke-width="1.8"/></svg>';
var passwordEyeOffIcon = '<svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="m3 3 18 18M10.6 10.6a2 2 0 0 0 2.8 2.8M9.9 5.2A10.8 10.8 0 0 1 12 5c6.4 0 10 7 10 7a15.4 15.4 0 0 1-3.1 3.9M6.2 6.2C3.5 8.1 2 12 2 12s3.6 7 10 7a10.5 10.5 0 0 0 3.1-.5" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>';

function setPasswordToggleIcon(toggleBtn, visible) {
    toggleBtn.innerHTML = visible ? passwordEyeOffIcon : passwordEyeIcon;
    toggleBtn.setAttribute('aria-label', visible ? 'Hide password' : 'Show password');
    toggleBtn.setAttribute('aria-pressed', visible ? 'true' : 'false');
}

document.querySelectorAll('.password-toggle').forEach(function(toggleBtn) {
    setPasswordToggleIcon(toggleBtn, false);
});

function togglePassword() {
    var passwordInput = document.getElementById('password');
    var toggleBtn = document.querySelector('#student-form .password-toggle');
    if (passwordInput.type === 'password') {
        passwordInput.type = 'text';
        setPasswordToggleIcon(toggleBtn, true);
    } else {
        passwordInput.type = 'password';
        setPasswordToggleIcon(toggleBtn, false);
    }
}

function toggleAdminPassword() {
    var passwordInput = document.getElementById('admin_password');
    var toggleBtn = document.querySelector('#admin-form .password-toggle');
    if (passwordInput.type === 'password') {
        passwordInput.type = 'text';
        setPasswordToggleIcon(toggleBtn, true);
    } else {
        passwordInput.type = 'password';
        setPasswordToggleIcon(toggleBtn, false);
    }
}

document.addEventListener('DOMContentLoaded', function() {
    document.querySelectorAll('.alert').forEach(function(alert) {
        var closeBtn = alert.querySelector('.close-btn');
        if (closeBtn) {
            closeBtn.addEventListener('click', function() {
                alert.style.display = 'none';
            });
        }
    });
});
</script>

<?php if ($autoRedirectHome): ?>
<script>
    (function() {
        var seconds = 4;
        var textEl = document.getElementById('redirectNoticeText');
        var noticeEl = document.getElementById('redirectNotice');

        function redirectHome() {
            window.location.href = '<?php echo BASE_URL; ?>/public/index.php';
        }

        if (textEl) {
            textEl.textContent = 'Redirecting to home page in ' + seconds + 's…';

            var timer = setInterval(function() {
                seconds--;
                if (seconds <= 0) {
                    clearInterval(timer);
                    if (noticeEl) {
                        noticeEl.innerHTML = '<span class="redirect-icon"></span> Taking you home…';
                    }
                    redirectHome();
                } else {
                    textEl.textContent = 'Redirecting to home page in ' + seconds + 's…';
                }
            }, 1000);
        } else {
            setTimeout(redirectHome, seconds * 1000);
        }
    })();
</script>
<?php endif; ?>