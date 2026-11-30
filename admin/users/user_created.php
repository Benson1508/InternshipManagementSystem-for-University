<?php
// admin/users/user_created.php - Show temporary password after creating a user
//
// The plaintext temp password is only in $_SESSION for the lifetime of this
// page load — it is read once, then immediately cleared. After the admin
// leaves this page (or refreshes), the password is gone forever.

// Define page title
$pageTitle = 'User Created';
$pageSubtitle = 'Share the temporary password securely';

// Define required permissions
define('REQUIRE_LOGIN', true);
define('REQUIRE_ADMIN', true);

// Include configuration and functions
require_once dirname(__DIR__, 2) . '/config/config.php';
require_once dirname(__DIR__, 2) . '/config/database.php';
require_once dirname(__DIR__, 2) . '/includes/functions.php';
require_once dirname(__DIR__, 2) . '/includes/auth_check.php';
require_once dirname(__DIR__, 2) . '/includes/audit_log.php';

// Get user ID
$userId = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($userId <= 0) {
    setFlash('error', 'Invalid user ID.');
    redirect(BASE_URL . '/admin/users/list_users.php');
}

// Read the temp password from session (one-time only)
$tempPassword = $_SESSION['created_user_temp_password'] ?? null;
$createdRole  = $_SESSION['created_user_role']          ?? null;

// Clear them from session so the password can never be re-displayed
unset($_SESSION['created_user_temp_password']);
unset($_SESSION['created_user_id']);
unset($_SESSION['created_user_role']);

// If the session didn't carry a password (e.g. page was refreshed), redirect
if (!$tempPassword) {
    setFlash(
        'warning',
        'The temporary password is no longer available (it can only be shown once). ' .
        'If the user lost it, use the Reset Password action to generate a new one.'
    );
    redirect(BASE_URL . '/admin/users/view_user.php?id=' . $userId);
}

// Load the created user
$user = dbFetchOne(
    "SELECT user_id, email, role, admin_scope, status, force_password_change 
     FROM users 
     WHERE user_id = ? AND is_deleted = 0",
    [$userId]
);

if (!$user) {
    setFlash('error', 'User not found.');
    redirect(BASE_URL . '/admin/users/list_users.php');
}

// Friendly display name (role-specific)
$displayName = $user['email'];
if ($user['role'] === 'student') {
    $student = dbFetchOne("SELECT full_name FROM students WHERE user_id = ?", [$userId]);
    if ($student) $displayName = $student['full_name'];
} elseif ($user['role'] === 'employer') {
    $employer = dbFetchOne("SELECT company_name FROM employers WHERE user_id = ?", [$userId]);
    if ($employer) $displayName = $employer['company_name'];
}

// Include header
require_once dirname(__DIR__, 2) . '/includes/header.php';
?>

<!-- ============================================ -->
<!-- USER CREATED — SHOW TEMP PASSWORD -->
<!-- ============================================ -->

<div class="user-created-page">

    <!-- Success banner -->
    <div class="success-banner">
        <div class="success-icon"></div>
        <div class="success-text">
            <h2>User Created Successfully</h2>
            <p>
                The <strong><?php echo htmlspecialchars($user['role'] === 'admin' && $user['admin_scope'] === 'faculty' ? 'Faculty Administrator' : ($user['role'] === 'admin' ? 'Main Administrator' : getRoleLabel($user['role']))); ?></strong> account 
                for <strong><?php echo htmlspecialchars($displayName); ?></strong> has been created.
            </p>
        </div>
    </div>

    <!-- The one-time temp password -->
    <div class="card temp-password-card">
        <div class="card-header">
            <h3 class="card-title"> Temporary Password</h3>
            <span class="card-subtitle">Shown once — copy now</span>
        </div>
        <div class="card-body">

            <div class="warning-banner">
                <span class="warning-icon"></span>
                <div>
                    <strong>This password will not be shown again.</strong>
                    <p>
                        Copy it now and share it with the user through a secure channel.
                        A welcome email is also sent automatically when email delivery is available.
                    </p>
                </div>
            </div>

            <div class="password-display">
                <div class="password-label">
                    Temporary Password for <?php echo htmlspecialchars($user['email']); ?>
                </div>
                <div class="password-value" id="tempPassword"><?php echo htmlspecialchars($tempPassword); ?></div>
                <button type="button" class="btn btn-primary" onclick="copyPassword()" id="copyBtn">
                     Copy to Clipboard
                </button>
            </div>

            <div class="password-notes">
                <h4>What happens next</h4>
                <ul>
                    <li>The user logs in with their email and this temporary password.</li>
                    <li>They are <strong>immediately redirected</strong> to a Change Password screen.</li>
                    <li>They cannot access any dashboard until they set a new password.</li>
                    <li>Once they change it, this temporary password stops working forever.</li>
                </ul>
            </div>
        </div>
    </div>

    <!-- Actions -->
    <div class="actions-card">
        <h3>What would you like to do next?</h3>
        <div class="actions-grid">
            <a href="<?php echo BASE_URL; ?>/admin/users/view_user.php?id=<?php echo $user['user_id']; ?>"
               class="action-tile">
                <div class="action-tile-icon"></div>
                <div class="action-tile-title">View User</div>
                <div class="action-tile-desc">See the full profile</div>
            </a>

            <a href="<?php echo BASE_URL; ?>/admin/users/add_user.php"
               class="action-tile">
                <div class="action-tile-icon"></div>
                <div class="action-tile-title">Add Another User</div>
                <div class="action-tile-desc">Create a new account</div>
            </a>

            <a href="<?php echo BASE_URL; ?>/admin/users/list_users.php"
               class="action-tile">
                <div class="action-tile-icon"></div>
                <div class="action-tile-title">All Users</div>
                <div class="action-tile-desc">Browse the directory</div>
            </a>

            <a href="<?php echo BASE_URL; ?>/admin/dashboard.php"
               class="action-tile">
                <div class="action-tile-icon"></div>
                <div class="action-tile-title">Dashboard</div>
                <div class="action-tile-desc">Back to home</div>
            </a>
        </div>
    </div>

</div>

<!-- ============================================ -->
<!-- STYLES -->
<!-- ============================================ -->
<style>
    .user-created-page { max-width: 800px; margin: 0 auto; }

    /* Success banner */
    .success-banner {
        display: flex;
        align-items: center;
        gap: 20px;
        padding: 24px 28px;
        background: linear-gradient(135deg, #EDF7F3, #F0FAF9);
        border: 1px solid var(--success);
        border-radius: 12px;
        margin-bottom: 24px;
    }

    .success-icon {
        font-size: 48px;
        flex-shrink: 0;
        line-height: 1;
    }

    .success-text h2 {
        font-size: 22px;
        font-weight: 700;
        color: #2D6B56;
        margin: 0 0 4px 0;
    }

    .success-text p {
        font-size: 15px;
        color: var(--secondary-text);
        margin: 0;
    }

    /* Temp password card */
    .temp-password-card {
        border: 2px solid var(--accent-color);
    }

    .temp-password-card .card-header {
        background: linear-gradient(135deg, var(--accent-light), #FFFFFF);
    }

    .warning-banner {
        display: flex;
        gap: 14px;
        align-items: flex-start;
        padding: 14px 18px;
        background: #FDF7EB;
        border: 1px solid var(--warning);
        border-radius: 8px;
        margin-bottom: 20px;
    }

    .warning-icon {
        font-size: 24px;
        flex-shrink: 0;
    }

    .warning-banner strong {
        display: block;
        color: #8A6D2A;
        font-size: 14px;
        margin-bottom: 4px;
    }

    .warning-banner p {
        color: #8A6D2A;
        font-size: 13px;
        margin: 0;
        line-height: 1.5;
    }

    /* Password display */
    .password-display {
        text-align: center;
        padding: 24px;
        background: var(--page-bg);
        border-radius: 12px;
        border: 2px dashed var(--accent-color);
        margin-bottom: 20px;
    }

    .password-label {
        font-size: 13px;
        color: var(--secondary-text);
        margin-bottom: 12px;
        text-transform: uppercase;
        letter-spacing: 0.5px;
        font-weight: 600;
    }

    .password-value {
        font-family: 'Consolas', 'Monaco', 'Courier New', monospace;
        font-size: 28px;
        font-weight: 700;
        color: var(--accent-color);
        letter-spacing: 2px;
        background: white;
        padding: 16px 20px;
        border-radius: 8px;
        border: 1px solid var(--border-color);
        display: inline-block;
        margin-bottom: 16px;
        user-select: all;
        word-break: break-all;
        max-width: 100%;
    }

    /* Password notes */
    .password-notes {
        padding: 16px 20px;
        background: #EBF2FA;
        border-radius: 8px;
        border: 1px solid rgba(62, 98, 145, 0.2);
    }

    .password-notes h4 {
        font-size: 14px;
        font-weight: 600;
        color: var(--primary-text);
        margin: 0 0 8px 0;
    }

    .password-notes ul {
        margin: 0;
        padding: 0 0 0 20px;
        font-size: 14px;
        color: var(--secondary-text);
    }

    .password-notes ul li {
        margin-bottom: 4px;
        line-height: 1.5;
    }

    /* Actions */
    .actions-card {
        background: var(--card-bg);
        border: 1px solid var(--border-color);
        border-radius: 12px;
        padding: 24px 28px;
        box-shadow: 0 1px 3px rgba(0,0,0,0.06);
    }

    .actions-card h3 {
        font-size: 16px;
        font-weight: 600;
        color: var(--primary-text);
        margin: 0 0 16px 0;
    }

    .actions-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(160px, 1fr));
        gap: 12px;
    }

    .action-tile {
        display: flex;
        flex-direction: column;
        align-items: center;
        text-align: center;
        padding: 20px 14px;
        background: var(--page-bg);
        border: 1px solid var(--border-color);
        border-radius: 10px;
        text-decoration: none;
        color: var(--primary-text);
        transition: all 0.3s ease;
    }

    .action-tile:hover {
        border-color: var(--accent-color);
        background: var(--accent-light);
        transform: translateY(-2px);
        box-shadow: 0 4px 12px rgba(0,0,0,0.06);
    }

    .action-tile-icon {
        font-size: 32px;
        margin-bottom: 8px;
    }

    .action-tile-title {
        font-size: 14px;
        font-weight: 600;
        color: var(--primary-text);
        margin-bottom: 2px;
    }

    .action-tile-desc {
        font-size: 12px;
        color: var(--secondary-text);
    }

    /* Card */
    .card {
        background: var(--card-bg);
        border-radius: 12px;
        border: 1px solid var(--border-color);
        box-shadow: 0 1px 3px rgba(0,0,0,0.06);
        margin-bottom: 20px;
        overflow: hidden;
    }

    .card-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        padding: 14px 20px;
        border-bottom: 1px solid var(--border-color);
        gap: 8px;
        flex-wrap: wrap;
    }

    .card-title {
        font-size: 15px;
        font-weight: 600;
        color: var(--primary-text);
        margin: 0;
    }

    .card-subtitle {
        font-size: 12px;
        color: var(--secondary-text);
    }

    .card-body {
        padding: 20px 24px;
    }

    /* Buttons */
    .btn {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        padding: 12px 24px;
        border-radius: 8px;
        font-size: 15px;
        font-weight: 600;
        text-decoration: none;
        border: 1px solid transparent;
        cursor: pointer;
        transition: all 0.2s ease;
        font-family: inherit;
        line-height: 1.4;
    }

    .btn-primary {
        background: var(--accent-color);
        color: white;
        border-color: var(--accent-color);
    }

    .btn-primary:hover {
        background: var(--accent-dark);
        border-color: var(--accent-dark);
    }

    .btn-primary.copied {
        background: var(--success);
        border-color: var(--success);
    }

    /* Responsive */
    @media (max-width: 768px) {
        .success-banner { flex-direction: column; text-align: center; }
        .password-value { font-size: 20px; padding: 12px 14px; }
        .actions-grid { grid-template-columns: 1fr 1fr; }
        .card-body { padding: 16px; }
    }

    @media (max-width: 480px) {
        .actions-grid { grid-template-columns: 1fr; }
        .password-value { font-size: 16px; letter-spacing: 1px; }
        .success-icon { font-size: 40px; }
        .success-text h2 { font-size: 18px; }
    }
</style>

<!-- ============================================ -->
<!-- JAVASCRIPT -->
<!-- ============================================ -->
<script>
function copyPassword() {
    var passwordEl = document.getElementById('tempPassword');
    var btn        = document.getElementById('copyBtn');
    var text       = passwordEl.textContent.trim();

    function onSuccess() {
        var original = btn.innerHTML;
        btn.classList.add('copied');
        btn.innerHTML = ' Copied!';
        setTimeout(function() {
            btn.classList.remove('copied');
            btn.innerHTML = original;
        }, 2500);
    }

    if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(text).then(onSuccess).catch(function() {
            fallbackCopy(text, onSuccess);
        });
    } else {
        fallbackCopy(text, onSuccess);
    }
}

function fallbackCopy(text, callback) {
    var textarea = document.createElement('textarea');
    textarea.value = text;
    textarea.style.position = 'fixed';
    textarea.style.top = '-1000px';
    document.body.appendChild(textarea);
    textarea.select();
    try {
        document.execCommand('copy');
        callback();
    } catch (e) {
        alert('Could not copy automatically. Please select the password and copy it manually.');
    }
    document.body.removeChild(textarea);
}

// Warn if the admin tries to leave without copying
var copied = false;
document.getElementById('copyBtn').addEventListener('click', function() {
    copied = true;
});

window.addEventListener('beforeunload', function(e) {
    if (!copied) {
        e.preventDefault();
        e.returnValue = 'You haven\'t copied the temporary password yet. It will not be shown again.';
        return e.returnValue;
    }
});
</script>

<?php
require_once dirname(__DIR__, 2) . '/includes/footer.php';
?>