<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/layout.php';

$error = '';
$mode = ($_GET['mode'] ?? 'login') === 'register' ? 'register' : 'login';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $mode = ($_POST['mode'] ?? 'login') === 'register' ? 'register' : 'login';
    $email = strtolower(trim((string) ($_POST['email'] ?? '')));
    $password = (string) ($_POST['password'] ?? '');

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Enter a valid email address.';
    } elseif (strlen($password) < 8) {
        $error = 'Password must be at least 8 characters.';
    } else {
        $statement = db()->prepare('SELECT * FROM users WHERE email = ? AND is_active = 1 LIMIT 1');
        $statement->execute([$email]);
        $user = $statement->fetch();

        if ($mode === 'register') {
            if ($user) {
                $error = 'An account already exists for this email.';
            } else {
                $handle = '@' . preg_replace('/[^a-z0-9]+/', '.', strtolower((string) ($_POST['handle'] ?? explode('@', $email)[0])));
                $displayName = trim((string) ($_POST['display_name'] ?? explode('@', $email)[0]));
                $handle = substr(rtrim($handle, '.'), 0, 50);
                $displayName = substr($displayName ?: 'NEX Creator', 0, 100);
                try {
                    $insert = db()->prepare(
                        'INSERT INTO users (handle, display_name, email, password_hash, location, avatar_initials)
                         VALUES (?, ?, ?, ?, ?, ?)'
                    );
                    $insert->execute([
                        $handle,
                        $displayName,
                        $email,
                        password_hash($password, PASSWORD_DEFAULT),
                        trim((string) ($_POST['location'] ?? '')),
                        strtoupper(substr(preg_replace('/[^A-Za-z]/', '', $displayName), 0, 2)) ?: 'NX',
                    ]);
                    $_SESSION['user_id'] = (int) db()->lastInsertId();
                    session_regenerate_id(true);
                    audit_log((int) $_SESSION['user_id'], 'register', 'user', (int) $_SESSION['user_id']);
                    header('Location: index.php');
                    exit;
                } catch (Throwable $exception) {
                    $error = 'That handle or email is already in use.';
                }
            }
        } elseif (!$user || !password_verify($password, (string) $user['password_hash'])) {
            $error = 'Email or password is incorrect.';
        } else {
            $_SESSION['user_id'] = (int) $user['id'];
            session_regenerate_id(true);
            audit_log((int) $user['id'], 'login', 'user', (int) $user['id']);
            header('Location: index.php');
            exit;
        }
    }
}

nex_header($mode === 'register' ? 'Create NEX account' : 'Sign in to NEX', 'auth');
?>
<section class="page auth-page">
  <div class="auth-card card">
    <div class="eyebrow"><?= $mode === 'register' ? 'Join NEX' : 'Welcome back' ?></div>
    <h1><?= $mode === 'register' ? 'Take the stage.' : 'Sign in.' ?></h1>
    <p><?= $mode === 'register' ? 'Create your account and enter the next live moment.' : 'Continue discovering talent and supporting creators.' ?></p>
    <?php if ($error): ?><div class="auth-error" role="alert"><?= htmlspecialchars($error) ?></div><?php endif; ?>
    <form method="post" class="auth-form">
      <?= csrf_field() ?>
      <input type="hidden" name="mode" value="<?= htmlspecialchars($mode) ?>">
      <?php if ($mode === 'register'): ?>
      <div class="field"><label for="display_name">Display name</label><input id="display_name" name="display_name" required maxlength="100"></div>
      <div class="field"><label for="handle">Handle</label><input id="handle" name="handle" maxlength="50" placeholder="maya.moves"></div>
      <div class="field"><label for="location">Location</label><input id="location" name="location" maxlength="150"></div>
      <?php endif; ?>
      <div class="field"><label for="email">Email</label><input id="email" name="email" type="email" required autocomplete="email"></div>
      <div class="field"><label for="password">Password</label><input id="password" name="password" type="password" required minlength="8" autocomplete="<?= $mode === 'register' ? 'new-password' : 'current-password' ?>"></div>
      <button class="primary-button" type="submit"><?= $mode === 'register' ? 'Create account' : 'Sign in' ?></button>
    </form>
    <p class="auth-switch">
      <?php if ($mode === 'register'): ?>Already have an account? <a href="auth.php">Sign in</a>
      <?php else: ?>New to NEX? <a href="auth.php?mode=register">Create account</a><?php endif; ?>
    </p>
  </div>
</section>
<?php nex_footer(); ?>
