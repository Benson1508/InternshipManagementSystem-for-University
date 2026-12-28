<?php
declare(strict_types=1);
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/layout.php';

$entries = db()->query(
    'SELECT e.id, e.vote_count, e.rank_position, u.handle, u.display_name, u.avatar_initials,
            c.id AS competition_id, c.name AS competition_name, c.category
     FROM entries e
     JOIN users u ON u.id = e.user_id
     JOIN competitions c ON c.id = e.competition_id
     WHERE c.status = "LIVE" AND e.status = "ACTIVE"
     ORDER BY e.vote_count DESC
     LIMIT 8'
)->fetchAll();

$competitions = db()->query(
    'SELECT c.*, COUNT(DISTINCT e.id) AS entry_count, COALESCE(SUM(e.vote_count), 0) AS vote_total
     FROM competitions c
     LEFT JOIN entries e ON e.competition_id = c.id AND e.status = "ACTIVE"
     WHERE c.status IN ("LIVE", "OPEN", "UPCOMING")
     GROUP BY c.id
     ORDER BY FIELD(c.status, "LIVE", "OPEN", "UPCOMING"), c.voting_ends_at IS NULL, c.voting_ends_at
     LIMIT 6'
)->fetchAll();

$stats = db()->query(
    'SELECT
       (SELECT COUNT(*) FROM competitions WHERE status = "LIVE") AS live_competitions,
       (SELECT COUNT(*) FROM users) AS creators,
       (SELECT COUNT(*) FROM votes WHERE created_at >= CURRENT_DATE()) AS votes_today'
)->fetch();

$recentActivity = db()->query(
    'SELECT v.created_at, u.display_name, e.caption, c.name AS competition_name
     FROM votes v
     JOIN users u ON u.id = v.user_id
     JOIN entries e ON e.id = v.entry_id
     JOIN competitions c ON c.id = e.competition_id
     ORDER BY v.created_at DESC
     LIMIT 4'
)->fetchAll();

nex_header('NEX - Home', 'home');
?>
<section class="page">
  <div class="home-welcome">
    <div>
      <div class="eyebrow">Talent · Vote · Earn</div>
      <h1>Find your next<br><span>obsession.</span></h1>
      <p>Fresh talent, live competition, and a stage that never sleeps.</p>
    </div>
    <label class="search-box">
      <span aria-hidden="true">⌕</span>
      <input id="creatorSearch" type="search" placeholder="Search creators or categories" autocomplete="off">
      <kbd>/</kbd>
    </label>
  </div>

  <div class="pulse-stats" aria-label="NEX live statistics">
    <div><span class="pulse-dot"></span><strong><?= number_format((int) $stats['live_competitions']) ?></strong><small>Live competitions</small></div>
    <div><strong><?= number_format((int) $stats['creators']) ?></strong><small>Creators on NEX</small></div>
    <div><strong id="votesToday" data-value="<?= (int) $stats['votes_today'] ?>"><?= number_format((int) $stats['votes_today']) ?></strong><small>Votes today</small></div>
    <span class="updated-label">LIVE DATA</span>
  </div>

  <div class="section-heading">
    <div><div class="eyebrow">The moment is yours</div><h2>In the spotlight</h2></div>
    <a class="text-link" href="ranks.php">Explore rankings <span>↗</span></a>
  </div>
  <div class="feed-layout">
    <article class="video-stage">
      <div class="stage-content">
        <?php $main = $entries[1] ?? $entries[0] ?? null; ?>
        <?php if ($main): ?>
        <div class="hero-label"><span class="live"><span class="live-dot"></span> LIVE IN THE ARENA</span><span class="hero-category"><?= htmlspecialchars($main['category']) ?> COMPETITION</span></div>
        <h2><?= htmlspecialchars($main['display_name']) ?><br><span>is on fire.</span></h2>
        <p><?= htmlspecialchars($main['category']) ?> creator <?= htmlspecialchars($main['handle']) ?> is making a run for the top. Your vote could change everything.</p>
        <div class="creator-row">
          <div class="avatar avatar-halo"><?= htmlspecialchars($main['avatar_initials']) ?></div>
          <div>
            <div class="creator-name"><?= htmlspecialchars($main['handle']) ?></div>
            <div class="creator-meta"><?= htmlspecialchars($main['category']) ?> · #<?= htmlspecialchars(str_replace(' ', '', $main['competition_name'])) ?></div>
          </div>
          <div class="stage-equalizer" aria-hidden="true"><i></i><i></i><i></i><i></i><i></i></div>
        </div>
        <div class="vote-card">
          <div class="rank" id="rank">#<?= (int) $main['rank_position'] ?></div>
          <div class="vote-info">
            <strong id="votes"><?= number_format((int) $main['vote_count']) ?> votes</strong>
            <span id="rankText">Rank #<?= (int) $main['rank_position'] ?> · <?= htmlspecialchars($main['competition_name']) ?></span>
          </div>
          <button class="primary-button" id="voteButton" type="button" data-entry-id="<?= (int) $main['id'] ?>">VOTE</button>
        </div>
        <?php else: ?>
        <div class="hero-label"><span class="live">NEX LIVE</span></div>
        <h2>Your next<br><span>favorite starts here.</span></h2>
        <p>Discover rising talent and find a live competition to follow.</p>
        <a class="primary-button" href="ranks.php">Explore competitions</a>
        <?php endif; ?>
      </div>
      <div class="stage-orbit stage-orbit-one"></div>
      <div class="stage-orbit stage-orbit-two"></div>
    </article>

    <aside class="feed-side">
      <section class="card mini-card">
        <div class="mini-card-heading"><h3>Creators moving up</h3><span class="live-count"><i></i> LIVE</span></div>
        <?php foreach (array_slice($entries, 0, 4) as $index => $entry): ?>
        <div class="mini-row">
          <div class="avatar"><?= htmlspecialchars($entry['avatar_initials']) ?></div>
          <div class="mini-creator"><strong><?= htmlspecialchars($entry['display_name']) ?></strong><br>
          <small><?= htmlspecialchars($entry['category']) ?> · #<?= (int) $entry['rank_position'] ?></small></div>
          <span class="mini-rank">#<?= (int) $entry['rank_position'] ?></span>
        </div>
        <?php endforeach; ?>
        <?php if (!$entries): ?><p class="muted-copy">The arena is warming up. Check back soon.</p><?php endif; ?>
        <a class="mini-footer-link" href="ranks.php">See full leaderboard <span>→</span></a>
      </section>
      <section class="card mini-card">
        <div class="mini-card-heading"><h3>Happening now</h3><span class="activity-icon-small">✦</span></div>
        <?php foreach ($recentActivity as $activity): ?>
        <div class="activity-feed-row">
          <span class="activity-feed-icon">↑</span>
          <p><strong><?= htmlspecialchars($activity['display_name']) ?></strong> voted in <strong><?= htmlspecialchars($activity['competition_name']) ?></strong><small><?= date('g:i a', strtotime($activity['created_at'])) ?></small></p>
        </div>
        <?php endforeach; ?>
        <?php if (!$recentActivity): ?><p class="muted-copy">Be the first to make some noise today.</p><?php endif; ?>
      </section>
    </aside>
  </div>

  <section class="content-section">
    <div class="section-heading">
      <div><div class="eyebrow">Pick your stage</div><h2>Competitions with momentum</h2></div>
      <a class="text-link" href="ranks.php">All competitions <span>↗</span></a>
    </div>
    <div class="competition-grid">
      <?php foreach ($competitions as $index => $competition): ?>
      <a class="competition-card competition-tone-<?= $index % 3 ?>" href="ranks.php?competition=<?= (int) $competition['id'] ?>">
        <div class="competition-card-top">
          <span class="competition-status<?= $competition['status'] === 'LIVE' ? ' is-live' : '' ?>">
            <?php if ($competition['status'] === 'LIVE'): ?><i></i><?php endif; ?>
            <?= htmlspecialchars($competition['status']) ?>
          </span>
          <span class="competition-arrow">↗</span>
        </div>
        <div>
          <span class="competition-category"><?= htmlspecialchars($competition['category']) ?></span>
          <h3><?= htmlspecialchars($competition['name']) ?></h3>
          <div class="competition-meta">
            <span>$<?= number_format((int) $competition['prize_pool_minor'] / 100) ?> <small>prize pool</small></span>
            <span><?= (int) $competition['entry_count'] ?> <small>entries</small></span>
          </div>
          <div class="competition-card-footer">
            <span><?= number_format((int) $competition['vote_total']) ?> votes</span>
            <?php if ($competition['voting_ends_at']): ?>
            <span data-countdown="<?= (int) strtotime($competition['voting_ends_at']) ?>">--:-- left</span>
            <?php else: ?><span>Join the stage →</span><?php endif; ?>
          </div>
        </div>
      </a>
      <?php endforeach; ?>
      <?php if (!$competitions): ?><div class="empty-card">New competitions are on the way. Come back soon.</div><?php endif; ?>
    </div>
  </section>

  <section class="content-section talent-section">
    <div class="section-heading">
      <div><div class="eyebrow">Made for your feed</div><h2>Meet the rising talent</h2></div>
      <div class="filters talent-filters" data-filter-group="talent">
        <button class="filter active" type="button" data-filter="all">For you</button>
        <button class="filter" type="button" data-filter="dance">Dance</button>
        <button class="filter" type="button" data-filter="music">Music</button>
        <button class="filter" type="button" data-filter="other">More</button>
      </div>
    </div>
    <div class="talent-grid" id="talentGrid">
      <?php foreach ($entries as $index => $entry):
        $category = strtolower($entry['category']);
        $filterCategory = str_contains($category, 'dance') ? 'dance' : (str_contains($category, 'music') ? 'music' : 'other');
      ?>
      <a class="talent-card talent-tone-<?= $index % 4 ?>" href="ranks.php?competition=<?= (int) $entry['competition_id'] ?>"
         data-talent-card data-category="<?= htmlspecialchars($filterCategory) ?>"
         data-search="<?= htmlspecialchars(strtolower($entry['display_name'] . ' ' . $entry['handle'] . ' ' . $entry['category'])) ?>">
        <div class="talent-card-art"><span class="talent-art-mark"><?= htmlspecialchars($entry['avatar_initials']) ?></span><span class="talent-play">▶</span></div>
        <div class="talent-card-copy">
          <span class="talent-kicker">RANK #<?= (int) $entry['rank_position'] ?> · <?= htmlspecialchars($entry['category']) ?></span>
          <strong><?= htmlspecialchars($entry['display_name']) ?></strong>
          <span><?= htmlspecialchars($entry['handle']) ?></span>
          <div class="talent-card-stats"><span>✦ <?= number_format((int) $entry['vote_count']) ?> votes</span><span>View entry →</span></div>
        </div>
      </a>
      <?php endforeach; ?>
      <?php if (!$entries): ?><div class="empty-card">Creators will appear here when the next entries go live.</div><?php endif; ?>
    </div>
    <p class="search-empty" id="searchEmpty" hidden>No creators match the selected filter or search. Try a different one.</p>
  </section>

  <section class="join-banner">
    <div class="join-spark">✦</div>
    <div><span class="eyebrow">Your moment is waiting</span><h2>Ready to take the stage?</h2><p>Share your talent with the NEX community.</p></div>
    <a class="primary-button" href="upload.php">Create your entry <span>↗</span></a>
  </section>
</section>
<?php nex_footer('home'); ?>
