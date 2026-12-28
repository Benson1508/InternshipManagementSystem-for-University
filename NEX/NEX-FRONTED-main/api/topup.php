<?php
declare(strict_types=1);
header('Content-Type: application/json');
require_once __DIR__ . '/../includes/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Method not allowed']);
    exit;
}

verify_csrf();
$user = require_user();
$amountMinor = (int) round((float) ($_POST['amount'] ?? 0) * 100);
$reference = trim((string) ($_POST['reference'] ?? ''));
if ($amountMinor < 100) {
    http_response_code(422);
    echo json_encode(['ok' => false, 'error' => 'Enter at least $1.00']);
    exit;
}
if ($amountMinor > 1000000) {
    http_response_code(422);
    echo json_encode(['ok' => false, 'error' => 'Maximum sandbox top-up is $10,000']);
    exit;
}
if ($reference === '') $reference = 'SANDBOX-' . bin2hex(random_bytes(8));

$pdo = db();
try {
    $pdo->beginTransaction();
    $locked = $pdo->prepare('SELECT balance_minor FROM users WHERE id = ? FOR UPDATE');
    $locked->execute([(int) $user['id']]);
    $balance = (int) $locked->fetchColumn();
    $newBalance = $balance + $amountMinor;
    $update = $pdo->prepare('UPDATE users SET balance_minor = ? WHERE id = ?');
    $update->execute([$newBalance, (int) $user['id']]);

    $ledger = $pdo->prepare(
        'INSERT INTO ledger
         (user_id, entry_type, amount_minor, balance_after_minor, reference, description, status, provider)
         VALUES (?, "CREDIT", ?, ?, ?, "Sandbox wallet top-up", "POSTED", "SANDBOX")'
    );
    $ledger->execute([(int) $user['id'], $amountMinor, $newBalance, substr($reference, 0, 100)]);
    $pdo->commit();

    audit_log((int) $user['id'], 'wallet_topup', 'wallet', (int) $user['id'], [
        'amount_minor' => $amountMinor,
        'reference' => $reference,
    ]);
    echo json_encode([
        'ok' => true,
        'message' => 'Wallet topped up successfully',
        'balance_minor' => $newBalance,
    ]);
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Top-up could not be completed']);
}
