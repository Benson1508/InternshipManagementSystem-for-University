<?php
declare(strict_types=1);
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/layout.php';

$filter = strtolower(trim((string) filter_input(INPUT_GET, 'filter') ?: 'all'));
$filter = in_array($filter, ['all', 'live', 'upcoming', 'mine'], true) ? $filter : 'all';
$currentUser = current_user();

$competitionStatement = db()->query(
    'SELECT id, name, category, status, prize_pool_minor
     FROM competitions
     ORDER BY FIELD(status, "LIVE", "OPEN", "UPCOMING"), id'
);
$competitions = $competitionStatement->fetchAll();
$filteredCompetitions = array_values(array_filter($competitions, function (array $item) use ($filter, $currentUser): bool {
    if ($filter === 'live') return $item['status'] === 'LIVE';
    if ($filter === 'upcoming') return $item['status'] === 'UPCOMING';
    if ($filter === 'mine' && $currentUser) {
        $statement = db()->prepare('SELECT 1 FROM entries WHERE competition_id = ? AND user_id = ? LIMIT 1');
        $statement->execute([(int) $item['id'], (int) $currentUser['id']]);
        return (bool) $statement->fetchColumn();
    }
    if ($filter === 'mine') return false;
    return true;
}));

$requestedCompetitionId = filter_input(INPUT_GET, 'competition', FILTER_VALIDATE_INT);
$competition = null;
if ($requestedCompetitionId) {
    $selectedCompetition = db()->prepare(
        'SELECT * FROM competitions
         WHERE id = ? AND status IN ("LIVE", "OPEN", "UPCOMING")
         LIMIT 1'
    );
    $selectedCompetition->execute([$requestedCompetitionId]);
    $competition = $selectedCompetition->fetch() ?: null;
}
if (!$competition) {
    $competition = $filteredCompetitions[0] ?? null;
    if ($competition) {
        $competition = db()->prepare('SELECT * FROM competitions WHERE id = ? LIMIT 1');
        $competition->execute([(int) $filteredCompetitions[0]['id']]);
        $competition = $competition->fetch() ?: null;
    }
}
$entries = [];
if ($competition) {
    if ($filter === 'mine' && $currentUser) {
        $statement = db()->prepare(
            'SELECT e.*, u.handle, u.display_name, u.avatar_initials
             FROM entries e JOIN users u ON u.id = e.user_id
             WHERE e.competition_id = ? AND e.user_id = ?
             ORDER BY e.rank_position ASC, e.vote_count DESC'
        );
        $statement->execute([(int) $competition['id'], (int) $currentUser['id']]);
    } else {
        $statement = db()->prepare(
            'SELECT e.*, u.handle, u.display_name, u.avatar_initials
             FROM entries e JOIN users u ON u.id = e.user_id
             WHERE e.competition_id = ?
             ORDER BY e.rank_position ASC, e.vote_count DESC'
        );
        $statement->execute([(int) $competition['id']]);
    }
    $entries = $statement->fetchAll();
}

nex_header('NEX - Ranks', 'ranks');
?>
<section class="page">
  <div class="page-heading">
    <div>
      <div class="eyebrow">Live competitions</div>
      <h1>Rankings</h1>
      <p>Watch the leaderboard move in real time.</p>
    </div>
    <button class="secondary-button" type="button" data-refresh-ranks>Refresh</button>
  </div>

  <div class="filters" aria-label="Competition filters">
    <a class="filter<?= $filter === 'all' ? ' active' : '' ?>" href="ranks.php?filter=all">All competitions</a>
    <a class="filter<?= $filter === 'live' ? ' active' : '' ?>" href="ranks.php?filter=live">Live</a>
    <a class="filter<?= $filter === 'upcoming' ? ' active' : '' ?>" href="ranks.php?filter=upcoming">Upcoming</a>
    <a class="filter<?= $filter === 'mine' ? ' active' : '' ?>" href="<?= $currentUser ? 'ranks.php?filter=mine' : 'auth.php' ?>">My entries</a>
  </div>

  <?php if ($filteredCompetitions): ?>
  <div class="competition-selector" aria-label="Choose competition">
    <?php foreach ($filteredCompetitions as $item): ?>
    <a class="competition-chip<?= $competition && (int) $competition['id'] === (int) $item['id'] ? ' active' : '' ?>"
       href="ranks.php?filter=<?= htmlspecialchars($filter) ?>&competition=<?= (int) $item['id'] ?>">
      <span><?= htmlspecialchars($item['name']) ?></span>
      <small><?= htmlspecialchars($item['status']) ?></small>
    </a>
    <?php endforeach; ?>
  </div>
  <?php elseif ($filter === 'mine' && $currentUser): ?>
  <div class="empty-leaderboard">
    <span>✦</span>
    <h3>You have no entries yet.</h3>
    <p>Choose a live competition and take the stage.</p>
    <a class="primary-button" href="upload.php">Create an entry</a>
  </div>
  <?php endif; ?>

  <div class="card" style="padding:18px">
    <?php if ($competition): ?>
    <div class="page-heading" style="margin-bottom:14px">
      <div>
        <div class="competition-status<?= $competition['status'] === 'LIVE' ? ' is-live' : '' ?>">
          <?= $competition['status'] === 'LIVE' ? '<i></i>' : '' ?>
          <?= htmlspecialchars($competition['status']) ?>
        </div>
        <h2 style="margin:8px 0 4px"><?= htmlspecialchars($competition['name']) ?></h2>
        <p style="margin:0;color:var(--secondary)">
          <?= htmlspecialchars($competition['category']) ?> · $<?= number_format((int) $competition['prize_pool_minor'] / 100, 2) ?> prize pool
        </p>
      </div>
    </div>
    <?php if ($entries): ?>
    <div class="leaderboard">
      <?php foreach ($entries as $entry): ?>
      <div class="leader-row<?= (int) $entry['rank_position'] === 1 ? ' top' : '' ?>">
        <div class="leader-position">#<?= (int) $entry['rank_position'] ?></div>
        <div class="avatar"><?= htmlspecialchars($entry['avatar_initials']) ?></div>
        <div><strong><?= htmlspecialchars($entry['display_name']) ?></strong><br>
        <small style="color:var(--secondary)"><?= htmlspecialchars($entry['handle']) ?></small></div>
        <div class="leader-score"><strong><?= number_format((int) $entry['vote_count'] / 1000, 1) ?>K</strong><small>votes</small></div>
      </div>
      <?php endforeach; ?>
    </div>
    <?php else: ?>
    <div class="empty-leaderboard">
      <span>✦</span>
      <h3>The stage is open.</h3>
      <p>Be one of the first creators to enter <?= htmlspecialchars($competition['name']) ?>.</p>
      <a class="primary-button" href="upload.php">Create an entry</a>
    </div>
    <?php endif; ?>
    <?php else: ?>
    <p>No live competitions.</p>
    <?php endif; ?>
  </div>
</section>
<?php nex_footer('ranks'); ?>
