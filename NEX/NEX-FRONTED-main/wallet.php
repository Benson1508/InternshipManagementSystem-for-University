<?php
declare(strict_types=1);
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/layout.php';
$user=require_user();

$ledger = db()->prepare(
    'SELECT * FROM ledger WHERE user_id = ? ORDER BY created_at DESC LIMIT 20'
);
$ledger->execute([(int)$user['id']]);
$ledgerRows=$ledger->fetchAll();

if (!$ledgerRows) {
    $transactions = db()->prepare(
        'SELECT * FROM wallet_transactions WHERE user_id = ? ORDER BY created_at DESC LIMIT 10'
    );
    $transactions->execute([(int)$user['id']]);
    $transactions=$transactions->fetchAll();
} else {
    $transactions=$ledgerRows;
}

nex_header('NEX - Wallet', 'wallet');
?>
<section class="page">
  <div class="page-heading">
    <div><div class="eyebrow">NEX account</div><h1>Wallet</h1></div>
    <button class="secondary-button" type="button" data-toast="Balance hidden">••••</button>
  </div>

  <div class="wallet-grid">
    <section class="card balance-card">
      <span class="eyebrow">Available balance</span>
      <h2 id="walletBalance">$<?= number_format((int) $user['balance_minor'] / 100, 2) ?></h2>
      <p>USD · Available for transfer or prizes</p>
      <div class="wallet-actions">
        <button class="primary-button" type="button" data-open-topup>Add money</button>
        <button class="secondary-button" type="button" data-open-payout>Payout sandbox</button>
      </div>
    </section>

    <section class="card payout-panel" id="topupPanel" hidden>
      <h3>Add money — sandbox</h3>
      <form id="topupForm" class="payout-form">
        <?= csrf_field() ?>
        <div class="field"><label for="topupAmount">Amount (USD)</label><input id="topupAmount" name="amount" type="number" min="1" step="0.01" value="50" required></div>
        <div class="field"><label for="topupReference">Payment reference</label><input id="topupReference" name="reference" maxlength="100" placeholder="Sandbox reference" required></div>
        <button class="primary-button" type="submit">Add money</button>
      </form>
    </section>
    <section class="card payout-panel" id="payoutPanel" hidden>
      <h3>Request payout — sandbox</h3>
      <form id="payoutForm" class="payout-form">
        <?= csrf_field() ?>
        <div class="field"><label for="payoutAmount">Amount (USD)</label><input id="payoutAmount" name="amount" type="number" min="1" step="0.01" value="25"></div>
        <div class="field"><label for="payoutDestination">Payout destination</label><input id="payoutDestination" name="destination" placeholder="Sandbox account" required></div>
        <button class="primary-button" type="submit">Request payout</button>
      </form>
    </section>
    <div class="stat-grid">
      <section class="card stat-card"><small>Total earned</small><strong>$1,240</strong></section>
      <section class="card stat-card"><small>Pending</small><strong>$86.20</strong></section>
      <section class="card stat-card"><small>Competitions</small><strong>14</strong></section>
      <section class="card stat-card"><small>Wins</small><strong>3</strong></section>
    </div>
  </div>

  <section class="card activity-card">
    <h3>Recent activity</h3>
    <?php foreach ($transactions as $transaction): ?>
    <?php $amount = (int) $transaction['amount_minor']; ?>
    <div class="activity-row">
      <div class="activity-icon"><?= $amount >= 0 ? '↗' : '↘' ?></div>
      <div><strong><?= htmlspecialchars($transaction['description']) ?></strong><br>
      <small><?= date('M j', strtotime($transaction['created_at'])) ?></small></div>
      <strong style="color:<?= $amount >= 0 ? 'var(--success)' : 'var(--warning)' ?>">
        <?= $amount >= 0 ? '+' : '-' ?>$<?= number_format(abs($amount) / 100, 2) ?>
      </strong>
    </div>
    <?php endforeach; ?>
  </section>
</section>
<?php nex_footer('wallet'); ?>
