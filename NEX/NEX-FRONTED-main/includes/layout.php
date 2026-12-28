<?php
require_once __DIR__ . '/bootstrap.php';

function nex_header(string $title, string $page): void {
    $basePath = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'])), '/');
    $path = basename(parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?: '');
    $activePage = $page ?: $path;
    $headerUser = current_user();
    $profileName = $headerUser['display_name'] ?? 'Guest';
    $profileInitials = $headerUser['avatar_initials'] ?? 'NX';
    ?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="csrf-token" content="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
  <meta name="description" content="NEX live talent competitions, creator discovery, voting and rewards.">
  <meta property="og:title" content="<?= htmlspecialchars($title, ENT_QUOTES, 'UTF-8') ?>">
  <meta property="og:description" content="Discover talent. Vote with weight. Take the stage.">
  <meta property="og:type" content="website">
  <title><?= htmlspecialchars($title, ENT_QUOTES, 'UTF-8') ?></title>
  <link rel="stylesheet" href="<?= htmlspecialchars($basePath, ENT_QUOTES, 'UTF-8') ?>/assets/styles.css">
</head>
<body data-page="<?= htmlspecialchars($page, ENT_QUOTES, 'UTF-8') ?>">
  <main class="shell">
    <header class="topbar">
      <a class="brand" href="<?= htmlspecialchars($basePath, ENT_QUOTES, 'UTF-8') ?>/index.php"><span class="cowrie"></span><span>NEX</span></a>
      <nav class="desktop-nav" aria-label="Primary navigation">
        <a class="<?= $activePage === 'home' ? 'active' : '' ?>" href="<?= htmlspecialchars($basePath, ENT_QUOTES, 'UTF-8') ?>/index.php">Discover</a>
        <a class="<?= $activePage === 'ranks' ? 'active' : '' ?>" href="<?= htmlspecialchars($basePath, ENT_QUOTES, 'UTF-8') ?>/ranks.php">Competitions</a>
        <a class="<?= $activePage === 'wallet' ? 'active' : '' ?>" href="<?= htmlspecialchars($basePath, ENT_QUOTES, 'UTF-8') ?>/wallet.php">Wallet</a>
      </nav>
      <div class="top-actions">
        <button class="header-action search-action" type="button" data-header-search aria-label="Search">
          <span aria-hidden="true">⌕</span><span class="action-label">Search</span>
        </button>
        <button class="icon-button notification-button" type="button" data-toast="Notifications" aria-label="Notifications">
          <span aria-hidden="true">♢</span><span class="notification-dot"></span>
        </button>
        <a class="header-profile" href="<?= htmlspecialchars($basePath, ENT_QUOTES, 'UTF-8') ?>/<?= $headerUser ? 'profile.php' : 'auth.php' ?>" aria-label="<?= $headerUser ? 'Profile' : 'Sign in' ?>">
          <span class="header-avatar"><?= htmlspecialchars($profileInitials) ?></span><span class="profile-copy"><strong><?= htmlspecialchars(explode(' ', $profileName)[0]) ?></strong><small><?= $headerUser ? 'Creator' : 'Sign in' ?></small></span>
        </a>
      </div>
    </header>
    <?php
}

function nex_footer(string $active = 'home'): void {
    $basePath = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'])), '/');
    ?>
    <footer class="site-footer">
      <div class="footer-main">
        <div class="footer-brand">
          <a class="brand" href="<?= htmlspecialchars($basePath, ENT_QUOTES, 'UTF-8') ?>/index.php"><span class="cowrie"></span><span>NEX</span></a>
          <p>Discover talent. Vote with weight. Take the stage.</p>
        </div>
        <div class="footer-links">
          <div>
            <strong>Platform</strong>
            <a href="<?= htmlspecialchars($basePath, ENT_QUOTES, 'UTF-8') ?>/index.php">Discover</a>
            <a href="<?= htmlspecialchars($basePath, ENT_QUOTES, 'UTF-8') ?>/ranks.php">Competitions</a>
            <a href="<?= htmlspecialchars($basePath, ENT_QUOTES, 'UTF-8') ?>/upload.php">Create</a>
          </div>
          <div>
            <strong>Account</strong>
            <a href="<?= htmlspecialchars($basePath, ENT_QUOTES, 'UTF-8') ?>/profile.php">Profile</a>
            <a href="<?= htmlspecialchars($basePath, ENT_QUOTES, 'UTF-8') ?>/wallet.php">Wallet</a>
            <button type="button" data-toast="Notifications">Notifications</button>
          </div>
          <div>
            <strong>NEX</strong>
            <button type="button" data-toast="Competition rules">Rules</button>
            <button type="button" data-toast="Help center">Help center</button>
            <button type="button" data-toast="Safety center">Safety</button>
          </div>
        </div>
      </div>
      <div class="footer-bottom">
        <span>© <?= date('Y') ?> NEX</span>
        <div><button type="button" data-toast="Privacy policy">Privacy</button><button type="button" data-toast="Terms of use">Terms</button></div>
        <span class="footer-status"><i></i> All systems live</span>
      </div>
    </footer>
  </main>
  <div class="toast" id="toast"></div>
  <script src="<?= htmlspecialchars($basePath, ENT_QUOTES, 'UTF-8') ?>/assets/app.js"></script>
</body>
</html>
    <?php
}
