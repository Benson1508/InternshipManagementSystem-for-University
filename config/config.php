<?php
// config/config.php - Site-wide configuration and constants

// ============================================
// ENVIRONMENT
// ============================================
$environment = [];
$environmentFile = dirname(__DIR__) . '/.env';
if (is_readable($environmentFile)) {
    $parsedEnvironment = @parse_ini_file($environmentFile, false, INI_SCANNER_RAW);
    if (is_array($parsedEnvironment)) {
        $environment = $parsedEnvironment;
    }
}
$environmentValue = function ($name, $fallback = '') use ($environment) {
    $value = getenv($name);
    if ($value === false || $value === '') {
        $value = $environment[$name] ?? $fallback;
    }
    return $value;
};

$appEnvironment = strtolower(trim((string)$environmentValue('APP_ENV', 'development')));
$appDebug = filter_var($environmentValue('APP_DEBUG', 'true'), FILTER_VALIDATE_BOOLEAN);

// ============================================
// ERROR REPORTING
// ============================================
if ($appDebug) {
    error_reporting(E_ALL);
    ini_set('display_errors', 1);
    ini_set('display_startup_errors', 1);
} else {
    error_reporting(E_ALL & ~E_DEPRECATED & ~E_STRICT);
    ini_set('display_errors', 0);
    ini_set('display_startup_errors', 0);
}

// ============================================
// SESSION CONFIGURATION
// ============================================
ini_set('session.cookie_httponly', 1);
ini_set('session.use_strict_mode', 1);
ini_set('session.cookie_samesite', 'Lax');
ini_set('session.use_only_cookies', 1);

// Auto-detect HTTPS
ini_set('session.cookie_secure', (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') ? 1 : 0);

// ============================================
// SITE DEFAULTS
// ============================================
define('DEFAULT_SITE_NAME', 'Internship Management System');
define('DEFAULT_LOGO_PATH', 'default-logo.png');
define('DEFAULT_MOTTO', 'Connecting Students with Opportunities');

// ============================================
// ADMIN DIRECT ACCESS KEY
// ============================================
define(
    'ADMIN_ACCESS_KEY',
    trim((string)$environmentValue(
        'ADMIN_ACCESS_KEY',
        $appEnvironment === 'development' ? 'BensonAdminAccess2025' : ''
    ))
);

// ============================================
// PATH CONSTANTS
// ============================================
define('BASE_PATH', dirname(__DIR__));
define('PUBLIC_PATH', BASE_PATH . '/public');
define('INCLUDES_PATH', BASE_PATH . '/includes');
define('UPLOAD_PATH', PUBLIC_PATH . '/uploads');
define('PDFTK_BINARY', trim((string)$environmentValue('PDFTK_BINARY', 'pdftk')));

define('REPORT_UPLOAD_PATH',     UPLOAD_PATH . '/reports');
define('EVALUATION_UPLOAD_PATH', UPLOAD_PATH . '/evaluations');
define('RESUME_UPLOAD_PATH',     UPLOAD_PATH . '/resumes');
define('SITE_UPLOAD_PATH',       UPLOAD_PATH . '/site');
define('PLACEMENT_UPLOAD_PATH',  UPLOAD_PATH . '/placements');
define('AVATAR_UPLOAD_PATH',     UPLOAD_PATH . '/avatars');   // ← NEW

// ============================================
// URL CONSTANTS
// ============================================
$protocol = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https://' : 'http://';
$host = $_SERVER['HTTP_HOST'] ?? 'localhost';

// Auto-detect subfolder (e.g. "/InternshipManagementSystem")
$docRoot     = isset($_SERVER['DOCUMENT_ROOT']) ? realpath($_SERVER['DOCUMENT_ROOT']) : '';
$projectRoot = realpath(BASE_PATH);
$subfolder   = '';
if ($docRoot && $projectRoot && strpos($projectRoot, $docRoot) === 0) {
    $subfolder = substr($projectRoot, strlen($docRoot));
    $subfolder = str_replace('\\', '/', $subfolder);
    $subfolder = rtrim($subfolder, '/');
}

define('BASE_URL', $protocol . $host . $subfolder);
define('PUBLIC_URL', BASE_URL . '/public');
define('ASSETS_URL', PUBLIC_URL . '/assets');

// Profile photo upload location (shared by students, admins, employers)
define('AVATAR_UPLOAD_URL', PUBLIC_URL . '/uploads/avatars');   // ← NEW

// ============================================
// FILE UPLOAD CONSTANTS
// ============================================
define('MAX_FILE_SIZE', 5242880); // 5MB
define('ALLOWED_EXTENSIONS', ['pdf', 'docx', 'doc', 'jpg', 'jpeg', 'png']);
define('ALLOWED_MIME_TYPES', [
    'application/pdf',
    'application/msword',
    'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    'image/jpeg',
    'image/png'
]);

// ============================================
// VALIDATION REGEX PATTERNS
// ============================================
define('STUDENT_NUMBER_REGEX',      '/^\\d{10}$/');
define('REGISTRATION_NUMBER_REGEX', '/^\\d{2}\\/U\\/\\d{3,4}\\/[A-Z]{2,4}(\\/[A-Z]{2})?$/');
define('EMAIL_REGEX',               '/^[a-zA-Z0-9._%+-]+@[a-zA-Z0-9.-]+\.[a-zA-Z]{2,}$/');

// ============================================
// PASSWORD CONSTANTS
// ============================================
define('PASSWORD_MIN_LENGTH', 8);
define('PASSWORD_MAX_LENGTH', 72);

// ============================================
// JWT CONFIGURATION (for future API)
// ============================================
define(
    'JWT_SECRET',
    trim((string)$environmentValue(
        'JWT_SECRET',
        $appEnvironment === 'development' ? 'development-only-change-this-secret' : ''
    ))
);
define('JWT_EXPIRY', 7200);
define('JWT_REFRESH_EXPIRY', 604800);

// ============================================
// TIMEZONE
// ============================================
date_default_timezone_set(trim((string)$environmentValue('APP_TIMEZONE', 'Africa/Nairobi')));

// ============================================
// EMAIL/SMTP CONFIGURATION
// ============================================
$smtpEnvironment = [];
$smtpEnvironmentFile = BASE_PATH . '/.env';
if (is_readable($smtpEnvironmentFile)) {
    $parsedEnvironment = @parse_ini_file($smtpEnvironmentFile, false, INI_SCANNER_RAW);
    if (is_array($parsedEnvironment)) $smtpEnvironment = $parsedEnvironment;
}
$smtpSetting = function ($name, $fallback) use ($smtpEnvironment) {
    $value = getenv($name);
    if ($value === false || $value === '') $value = $smtpEnvironment[$name] ?? $fallback;
    return $value;
};

$smtpHost = trim((string)$smtpSetting('SMTP_HOST', 'smtp.gmail.com'));
$smtpPort = (int)$smtpSetting('SMTP_PORT', 587);
$smtpUsername = trim((string)$smtpSetting('SMTP_USERNAME', ''));
$smtpPassword = trim((string)$smtpSetting('SMTP_PASSWORD', ''));
$smtpFromEmail = trim((string)$smtpSetting('SMTP_FROM_EMAIL', $smtpUsername));
$smtpEncryption = strtolower(trim((string)$smtpSetting('SMTP_ENCRYPTION', 'tls')));

if ($smtpHost === 'smtp.gmail.com') {
    $smtpPassword = str_replace(' ', '', $smtpPassword);
}

define('SMTP_HOST', $smtpHost);
define('SMTP_PORT', $smtpPort);
define('SMTP_USERNAME', $smtpUsername);
define('SMTP_PASSWORD', $smtpPassword);
define('SMTP_FROM_EMAIL', $smtpFromEmail);
define('SMTP_FROM_NAME', trim((string)$smtpSetting('SMTP_FROM_NAME', 'Internship Management System')));
define('SMTP_ENCRYPTION', $smtpEncryption);
define(
    'SMTP_CONFIGURED',
    SMTP_HOST !== ''
    && SMTP_PORT > 0
    && filter_var(SMTP_USERNAME, FILTER_VALIDATE_EMAIL) !== false
    && SMTP_PASSWORD !== ''
    && SMTP_PASSWORD !== 'your-app-password'
    && filter_var(SMTP_FROM_EMAIL, FILTER_VALIDATE_EMAIL) !== false
    && in_array(SMTP_ENCRYPTION, ['tls', 'ssl'], true)
);
unset($smtpEnvironment, $smtpEnvironmentFile, $parsedEnvironment, $smtpSetting);
unset($smtpHost, $smtpPort, $smtpUsername, $smtpPassword, $smtpFromEmail, $smtpEncryption);

// ============================================
// SECURITY CONSTANTS
// ============================================
define('CSRF_TOKEN_LENGTH', 32);
define('MAX_LOGIN_ATTEMPTS', 5);
define('LOGIN_LOCKOUT_TIME', 900);
define('SESSION_TIMEOUT',    3600);

// ============================================
// DATABASE CONSTANTS
// ============================================
define('DB_HOST', trim((string)$environmentValue('DB_HOST', 'localhost')));
define('DB_PORT', (int)$environmentValue('DB_PORT', 3306));
define('DB_NAME', trim((string)$environmentValue('DB_NAME', 'internship_management')));
define('DB_USER', trim((string)$environmentValue('DB_USER', 'root')));
define('DB_PASS', (string)$environmentValue('DB_PASS', ''));
define('DB_CHARSET', trim((string)$environmentValue('DB_CHARSET', 'utf8mb4')));

// ============================================
// ROLE CONSTANTS
// ============================================
define('ROLE_ADMIN',    'admin');
define('ROLE_EMPLOYER', 'employer');
define('ROLE_STUDENT',  'student');
define('ADMIN_SCOPE_MAIN',    'main');
define('ADMIN_SCOPE_FACULTY', 'faculty');

// ============================================
// STATUS CONSTANTS
// ============================================
define('USER_STATUS_ACTIVE',   'active');
define('USER_STATUS_DISABLED', 'disabled');

define('INTERNSHIP_STATUS_PENDING',     'pending');
define('INTERNSHIP_STATUS_IN_PROGRESS', 'in_progress');
define('INTERNSHIP_STATUS_COMPLETED',   'completed');

define('EVALUATION_STATUS_PENDING',  'pending');
define('EVALUATION_STATUS_APPROVED', 'approved');
define('EVALUATION_STATUS_REJECTED', 'rejected');

define('REPORT_STATUS_SUBMITTED', 'submitted');
define('REPORT_STATUS_REVIEWED',  'reviewed');

define('OPPORTUNITY_STATUS_OPEN',   'open');
define('OPPORTUNITY_STATUS_CLOSED', 'closed');

// Placement statuses
define('PLACEMENT_STATUS_PENDING',  'pending');
define('PLACEMENT_STATUS_APPROVED', 'approved');
define('PLACEMENT_STATUS_REJECTED', 'rejected');

// ============================================
// HELPER FUNCTIONS
// ============================================

function getBaseUrl() {
    return BASE_URL;
}

function getPublicUrl() {
    return PUBLIC_URL;
}

function assetUrl($path) {
    return ASSETS_URL . '/' . ltrim($path, '/');
}

function uploadUrl($path) {
    return PUBLIC_URL . '/uploads/' . ltrim($path, '/');
}

function generateCsrfToken() {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(CSRF_TOKEN_LENGTH));
    }
    return $_SESSION['csrf_token'];
}

function verifyCsrfToken($token) {
    return isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}

function generateTempPassword($length = 12) {
    $chars = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';
    $password = '';
    for ($i = 0; $i < $length; $i++) {
        $password .= $chars[random_int(0, strlen($chars) - 1)];
    }
    return $password;
}

function isPasswordStrong($password) {
    if (strlen($password) < PASSWORD_MIN_LENGTH) {
        return false;
    }
    if (!preg_match('/[A-Z]/', $password)) return false;
    if (!preg_match('/[a-z]/', $password)) return false;
    if (!preg_match('/[0-9]/', $password)) return false;
    return true;
}

function sanitizeInput($input) {
    if (is_array($input)) {
        return array_map('sanitizeInput', $input);
    }
    return htmlspecialchars(trim($input), ENT_QUOTES, 'UTF-8');
}

function redirect($url) {
    header('Location: ' . $url);
    exit();
}

function setFlashMessage($type, $message) {
    $_SESSION['flash'] = [
        'type'    => $type,
        'message' => $message
    ];
}

function getFlashMessage() {
    if (isset($_SESSION['flash'])) {
        $flash = $_SESSION['flash'];
        unset($_SESSION['flash']);
        return $flash;
    }
    return null;
}

// ============================================
// ENSURE UPLOAD DIRECTORIES EXIST
// ============================================
function ensureUploadDirectories() {
    $dirs = [
        REPORT_UPLOAD_PATH,
        EVALUATION_UPLOAD_PATH,
        RESUME_UPLOAD_PATH,
        SITE_UPLOAD_PATH,
        PLACEMENT_UPLOAD_PATH,
        AVATAR_UPLOAD_PATH,   // ← NEW
    ];

    foreach ($dirs as $dir) {
        if (!file_exists($dir)) {
            mkdir($dir, 0755, true);
        }
    }
}
ensureUploadDirectories();
$GLOBALS['appEnvironment'] = $appEnvironment;

if (!headers_sent()) {
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
        header('Strict-Transport-Security: max-age=31536000');
    }
}

// ============================================
// SESSION START
// ============================================
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// ============================================
// CHECK SESSION TIMEOUT
// ============================================
if (isset($_SESSION['last_activity']) && (time() - $_SESSION['last_activity'] > SESSION_TIMEOUT)) {
    session_unset();
    session_destroy();
    session_start();
    setFlashMessage('warning', 'Your session has expired. Please login again.');
}
$_SESSION['last_activity'] = time();

// ============================================
// ENVIRONMENT CHECK
// ============================================
function isDevelopment() {
    $serverName = strtolower((string)($_SERVER['SERVER_NAME'] ?? $_SERVER['HTTP_HOST'] ?? ''));
    $serverName = preg_replace('/:\d+$/', '', $serverName);
    return $serverName === 'localhost'
        || $serverName === '127.0.0.1'
        || strpos($serverName, '.test') !== false
        || (isset($GLOBALS['appEnvironment']) && $GLOBALS['appEnvironment'] === 'development');
}

// ============================================
// ERROR HANDLING
// ============================================
function customErrorHandler($errno, $errstr, $errfile, $errline) {
    if (!isDevelopment()) {
        error_log("Error: $errstr in $errfile on line $errline");
        return true;
    }
    return false;
}
set_error_handler('customErrorHandler');

// ============================================
// LOAD DATABASE CONFIGURATION
// ============================================
if (file_exists(__DIR__ . '/database.php')) {
    require_once __DIR__ . '/database.php';
}

// ============================================
// LOAD CORE HELPER FILES (guarded — no redeclare conflicts)
// ============================================
// Each helper file wraps every function in `if (!function_exists(...))`,
// so loading them here is safe even if a page also includes them directly.
$__helperFiles = [
    'functions',
    'password_helper',
    'audit_log',
    'settings_helper',
    'notify',
];

foreach ($__helperFiles as $__helper) {
    $__file = INCLUDES_PATH . '/' . $__helper . '.php';
    if (file_exists($__file)) {
        require_once $__file;
    }
}
unset($__helperFiles, $__helper, $__file);

// ============================================
// END OF CONFIG
// ============================================
?>