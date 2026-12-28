<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/layout.php';
$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $email = strtolower(trim((string) ($_POST['email'] ?? '')));
    $statement = db()->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
    $statement->execute([$email]);
    $user = $statement->fetch();
    if ($user) {
        $token = bin2hex(random_bytes(32));
        $update = db()->prepare(
            'UPDATE users SET reset_token = ?, reset_expires_at = DATE_ADD(NOW(), INTERVAL 30 MINUTE) WHERE id = ?'
        );
        $update->execute([hash('sha256', $token), (int) $user['id']]);
        audit_log((int) $user['id'], 'password_reset_requested', 'user', (int) $user['id']);
        // Local preview: do not send email credentials here. Configure mail transport for production.
        $message = 'If the account exists, reset instructions will be sent.';
    } else {
        $message = 'If the account exists, reset instructions will be sent.';
    }
}
nex_header('Reset NEX password', 'auth');
?>
<section class="page auth-page">
  <div class="auth-card card">
    <div class="eyebrow">Account recovery</div><h1>Reset password.</h1>
    <?php if ($message): ?><div class="auth-success"><?= htmlspecialchars($message) ?></div><?php endif; ?>
    <form method="post" class="auth-form"><?= csrf_field() ?>
      <div class="field"><label for="email">Email</label><input id="email" name="email" type="email" required></div>
      <button class="primary-button" type="submit">Request reset</button>
    </form>
  </div>
</section>
<?php nex_footer(); ?>
