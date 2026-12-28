<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';
$admin = require_admin();
require_once __DIR__ . '/includes/layout.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? '');
    $pdo = db();
    if ($action === 'create_competition') {
        $statement = $pdo->prepare(
            'INSERT INTO competitions (name, category, status, prize_pool_minor, voting_ends_at)
             VALUES (?, ?, ?, ?, ?)'
        );
        $statement->execute([
            substr(trim((string) $_POST['name']), 0, 120),
            substr(trim((string) $_POST['category']), 0, 80),
            (string) ($_POST['status'] ?? 'UPCOMING'),
            (int) ((float) ($_POST['prize_pool'] ?? 0) * 100),
            $_POST['voting_ends_at'] ?: null,
        ]);
        audit_log((int) $admin['id'], 'create', 'competition', (int) $pdo->lastInsertId());
    } elseif ($action === 'moderate_entry') {
        $entryId = (int) ($_POST['entry_id'] ?? 0);
        $status = (string) ($_POST['status'] ?? 'REMOVED');
        $statement = $pdo->prepare('UPDATE entries SET status = ? WHERE id = ?');
        $statement->execute([$status, $entryId]);
        audit_log((int) $admin['id'], 'moderate', 'entry', $entryId, ['status' => $status]);
    } elseif ($action === 'resolve_report') {
        $reportId = (int) ($_POST['report_id'] ?? 0);
        $statement = $pdo->prepare(
            'UPDATE reports SET status = "RESOLVED", moderator_id = ?, resolved_at = NOW() WHERE id = ?'
        );
        $statement->execute([(int) $admin['id'], $reportId]);
        audit_log((int) $admin['id'], 'resolve', 'report', $reportId);
    }
    header('Location: admin.php');
    exit;
}

$stats = db()->query(
    'SELECT
      (SELECT COUNT(*) FROM users) AS users,
      (SELECT COUNT(*) FROM entries) AS entries,
      (SELECT COUNT(*) FROM competitions) AS competitions,
      (SELECT COUNT(*) FROM reports WHERE status = "OPEN") AS open_reports,
      (SELECT COUNT(*) FROM payout_requests WHERE status = "PENDING") AS pending_payouts'
)->fetch();
$competitions = db()->query('SELECT * FROM competitions ORDER BY created_at DESC LIMIT 20')->fetchAll();
$entries = db()->query(
    'SELECT e.*, u.display_name, u.handle FROM entries e
     JOIN users u ON u.id=e.user_id ORDER BY e.created_at DESC LIMIT 30'
)->fetchAll();
$reports = db()->query(
    'SELECT r.*, u.handle AS reporter_handle
     FROM reports r LEFT JOIN users u ON u.id=r.reporter_id
     WHERE r.status="OPEN" ORDER BY r.created_at DESC LIMIT 30'
)->fetchAll();

nex_header('NEX Administration', 'admin');
?>
<section class="page admin-page">
  <div class="page-heading"><div><div class="eyebrow">NEX Control</div><h1>Administration</h1></div></div>
  <div class="admin-stats">
    <?php foreach ($stats as $label => $value): ?>
    <section class="card stat-card"><small><?= htmlspecialchars(str_replace('_', ' ', $label)) ?></small><strong><?= number_format((int) $value) ?></strong></section>
    <?php endforeach; ?>
  </div>

  <div class="admin-grid">
    <section class="card admin-panel">
      <h2>Create competition</h2>
      <form method="post" class="auth-form">
        <?= csrf_field() ?><input type="hidden" name="action" value="create_competition">
        <div class="field"><label>Name</label><input name="name" required maxlength="120"></div>
        <div class="field"><label>Category</label><input name="category" required maxlength="80"></div>
        <div class="field"><label>Status</label><select name="status"><option>UPCOMING</option><option>LIVE</option><option>COMPLETED</option></select></div>
        <div class="field"><label>Prize pool (USD)</label><input name="prize_pool" type="number" min="0" step="0.01" value="100"></div>
        <div class="field"><label>Voting closes</label><input name="voting_ends_at" type="datetime-local"></div>
        <button class="primary-button" type="submit">Create competition</button>
      </form>
    </section>
    <section class="card admin-panel">
      <h2>Open reports</h2>
      <?php if (!$reports): ?><p class="muted-copy">No open reports.</p><?php endif; ?>
      <?php foreach ($reports as $report): ?>
      <div class="admin-row">
        <div><strong><?= htmlspecialchars($report['reason']) ?></strong><small><?= htmlspecialchars($report['details']) ?></small></div>
        <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="resolve_report"><input type="hidden" name="report_id" value="<?= (int) $report['id'] ?>"><button class="secondary-button" type="submit">Resolve</button></form>
      </div>
      <?php endforeach; ?>
    </section>
  </div>

  <section class="card admin-panel admin-table">
    <h2>Recent entries</h2>
    <?php foreach ($entries as $entry): ?>
    <div class="admin-row">
      <div><strong><?= htmlspecialchars($entry['display_name']) ?></strong><small><?= htmlspecialchars($entry['caption']) ?> · <?= (int) $entry['vote_count'] ?> votes · <?= htmlspecialchars($entry['status']) ?></small></div>
      <form method="post" class="inline-form"><?= csrf_field() ?><input type="hidden" name="action" value="moderate_entry"><input type="hidden" name="entry_id" value="<?= (int) $entry['id'] ?>"><select name="status"><option>ACTIVE</option><option>REMOVED</option><option>QUARANTINE</option></select><button class="secondary-button" type="submit">Apply</button></form>
    </div>
    <?php endforeach; ?>
  </section>
</section>
<?php nex_footer(); ?>
