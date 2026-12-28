<?php
declare(strict_types=1);
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/layout.php';
$user=require_user();

$entries = db()->prepare(
    'SELECT e.*, c.name AS competition_name
     FROM entries e JOIN competitions c ON c.id = e.competition_id
     WHERE e.user_id = ? ORDER BY e.created_at DESC LIMIT 6'
);
$entries->execute([(int)$user['id']]);
$entries=$entries->fetchAll();

nex_header('NEX - Profile', 'profile');
?>
<section class="page">
  <div class="profile-header">
    <div class="avatar"><?= htmlspecialchars($user['avatar_initials']) ?></div>
    <div>
      <div class="eyebrow">Creator</div>
      <h1><?= htmlspecialchars($user['display_name']) ?></h1>
      <p><?= htmlspecialchars($user['handle']) ?> · <?= htmlspecialchars($user['location']) ?></p>
    </div>
    <button class="primary-button" type="button" data-toast="Edit profile opened">Edit profile</button>
  </div>

  <div class="profile-stats">
    <section class="card stat-card"><small>Followers</small><strong><?= number_format((int) $user['followers'] / 1000, 1) ?>K</strong></section>
    <section class="card stat-card"><small>Entries</small><strong><?= count($entries) ?></strong></section>
    <section class="card stat-card"><small>Top 3 wins</small><strong>3</strong></section>
  </div>

  <div class="filters">
    <button class="filter active" type="button">Active</button>
    <button class="filter" type="button">Past entries</button>
    <button class="filter" type="button">Top 3 wins</button>
  </div>

  <div class="profile-grid">
    <?php foreach ($entries as $entry): ?>
    <article class="entry-card">
      <strong><?= htmlspecialchars($entry['competition_name']) ?></strong>
      <small>#<?= (int) $entry['rank_position'] ?> · <?= number_format((int) $entry['vote_count']) ?> votes</small>
    </article>
    <?php endforeach; ?>
  </div>
</section>
<?php nex_footer('profile'); ?>
