<?php
$pageTitle = 'Reset Password';
require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/password_helper.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$token = trim((string)($_POST['token'] ?? $_POST['code'] ?? $_GET['token'] ?? $_GET['code'] ?? ''));
$errors = [];
$success = false;
$tokenValid = preg_match('/^\d{6}$/', $token) === 1 && validateResetToken($token) !== false;
$isCodeSubmission = $_SERVER['REQUEST_METHOD'] === 'POST'
    && !isset($_POST['new_password'])
    && !empty(trim((string)($_POST['code'] ?? '')));

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$isCodeSubmission) {
    if (!validateCsrf()) {
        $errors[] = 'Security validation failed. Please try again.';
    } elseif (!$tokenValid) {
        $errors[] = 'This reset code is invalid or has expired. Request a new code.';
    } else {
        $newPassword = (string)($_POST['new_password'] ?? '');
        $confirmPassword = (string)($_POST['confirm_password'] ?? '');
        if ($newPassword !== $confirmPassword) {
            $errors[] = 'The passwords do not match.';
        } else {
            $result = completePasswordReset($token, $newPassword);
            if ($result['success']) {
                setFlash('success', $result['message']);
                redirect(BASE_URL . '/auth/login.php');
                exit;
            }
            $errors = $result['errors'] ?? [$result['message']];
        }
    }
}

require_once dirname(__DIR__) . '/includes/header.php';
?>

<div class="reset-page">
    <section class="reset-panel">
        <div class="reset-heading">
            <h1>Reset password</h1>
            <p>Account security</p>
        </div>
        <?php if ($tokenValid): ?>
            <p class="reset-intro">Enter and confirm your new password.</p>
            <?php if ($errors): ?>
                <div class="reset-error" role="alert">
                    <?php foreach ($errors as $error): ?>
                        <p><?php echo htmlspecialchars($error); ?></p>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
            <form method="POST" action="">
                <?php echo csrfField(); ?>
                <input type="hidden" name="token" value="<?php echo htmlspecialchars($token); ?>">
                <div class="reset-field">
                    <label for="new_password">New password</label>
                    <input id="new_password" name="new_password" type="password" autocomplete="new-password" required>
                </div>
                <div class="reset-field">
                    <label for="confirm_password">Confirm password</label>
                    <input id="confirm_password" name="confirm_password" type="password" autocomplete="new-password" required>
                </div>
                <p class="reset-rules">Use at least 8 characters with uppercase, lowercase, number, and special characters.</p>
                <button type="submit" class="reset-primary">Set new password</button>
            </form>
        <?php else: ?>
            <?php if ($_SERVER['REQUEST_METHOD'] === 'POST'): ?>
                <p class="reset-intro">The code is invalid or has expired.</p>
            <?php else: ?>
                <p class="reset-intro">Enter the six-digit code sent to your email.</p>
            <?php endif; ?>
            <form method="POST" action="">
                <?php echo csrfField(); ?>
                <div class="reset-field">
                    <label for="code">Reset code</label>
                    <input id="code" name="code" type="text" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" maxlength="6" placeholder="000000" required>
                </div>
                <p class="reset-expiry">The code expires in 15 minutes.</p>
                <button type="submit" class="reset-primary">Continue</button>
            </form>
            <a class="reset-link" href="<?php echo BASE_URL; ?>/auth/forgot_password.php">Request a new reset code</a>
        <?php endif; ?>
        <a class="back-link" href="<?php echo BASE_URL; ?>/auth/login.php">Back to login</a>
    </section>
</div>

<style>
    .reset-page {
        min-height: calc(100vh - 180px);
        display: flex;
        align-items: center;
        justify-content: center;
        padding: 40px 16px;
        background: #F7F8FA;
    }
    .reset-panel {
        width: 100%;
        max-width: 420px;
        background: #FFFFFF;
        border: 1px solid #E3E6EA;
        border-radius: 10px;
        padding: 32px;
        box-sizing: border-box;
        box-shadow: 0 8px 24px rgba(28, 43, 58, 0.08);
    }
    .reset-heading { margin-bottom: 20px; }
    .reset-heading h1 {
        color: #1C2B3A;
        font-family: inherit;
        font-size: 24px;
        line-height: 1.2;
        margin: 0 0 6px;
    }
    .reset-heading p {
        color: #7A8491;
        font-size: 12px;
        margin: 0;
        text-transform: uppercase;
        letter-spacing: 0.8px;
    }
    .reset-intro { color: #5E6B72; font-size: 14px; line-height: 1.5; margin: 0 0 18px; }
    .reset-field { margin-top: 16px; }
    .reset-panel label { color: #344150; display: block; font-size: 13px; font-weight: 700; margin: 0 0 7px; }
    .reset-panel input {
        width: 100%;
        border: 1px solid #D5DAE1;
        border-radius: 6px;
        box-sizing: border-box;
        color: #1C2B3A;
        font: inherit;
        font-size: 15px;
        padding: 11px 12px;
        outline: none;
    }
    .reset-panel input:focus { border-color: #7A8491; box-shadow: 0 0 0 3px #EEF0F3; }
    #code { font-size: 20px; letter-spacing: 8px; text-align: center; }
    .reset-rules, .reset-expiry { color: #7A8491; font-size: 12px; line-height: 1.5; margin: 12px 0 0; }
    .reset-primary {
        width: 100%;
        border: 0;
        border-radius: 6px;
        background: #344150;
        color: #FFFFFF;
        cursor: pointer;
        font: inherit;
        font-size: 14px;
        font-weight: 700;
        margin-top: 20px;
        padding: 12px 14px;
    }
    .reset-primary:hover { background: #263441; }
    .reset-error {
        background: #FFF4F2;
        border-left: 3px solid #B85C4A;
        border-radius: 4px;
        color: #8A4436;
        margin: 12px 0;
        padding: 8px 10px;
    }
    .reset-error p { font-size: 13px; margin: 3px 0; }
    .reset-link, .back-link {
        display: block;
        color: #596579;
        font-size: 13px;
        font-weight: 700;
        margin-top: 16px;
        text-align: center;
        text-decoration: none;
    }
    .reset-link:hover, .back-link:hover { color: #263441; text-decoration: underline; }
    @media (max-width: 480px) {
        .reset-page { align-items: flex-start; padding: 24px 12px; }
        .reset-panel { padding: 24px 20px; }
    }
</style>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
