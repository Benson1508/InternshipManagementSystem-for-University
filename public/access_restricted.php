<?php
// public/access_restricted.php - Explain post-internship account restrictions

define('REQUIRE_LOGIN', true);
define('SKIP_PASSWORD_CHECK', true);

require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/auth_check.php';
require_once dirname(__DIR__) . '/includes/participant_access.php';

$pageTitle = 'Access Paused';
$accessLock = getParticipantAccessLock((int)$_SESSION['user_id'], $_SESSION['role']);
if ($accessLock === null) {
    $dashboardMap = [
        'admin' => BASE_URL . '/admin/dashboard.php',
        'student' => BASE_URL . '/student/dashboard.php',
        'employer' => BASE_URL . '/employer/dashboard.php',
        'supervisor' => BASE_URL . '/supervisor/dashboard.php',
    ];
    redirect($dashboardMap[$_SESSION['role']] ?? BASE_URL . '/public/index.php');
    exit;
}

require_once dirname(__DIR__) . '/includes/header.php';
?>

<section style="max-width: 760px; margin: 48px auto; padding: 32px; background: var(--card-bg); border: 1px solid var(--border-color); border-radius: 12px;">
    <?php displayFlash(); ?>
    <h1>Access Paused</h1>
    <p>The internship ended on
        <strong><?php echo htmlspecialchars(formatDate($accessLock['last_end_date'], 'd M Y')); ?></strong>.
        The 14-day period for submitting outstanding documents has ended.
    </p>
    <p>To continue using the system, contact your university main administrator or faculty administrator and ask them to grant additional access time. Once approved, sign in again to continue.</p>
    <a class="btn btn-primary" href="<?php echo BASE_URL; ?>/auth/logout.php">Sign out</a>
</section>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
