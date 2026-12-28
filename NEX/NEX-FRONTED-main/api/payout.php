<?php
declare(strict_types=1);
header('Content-Type: application/json');
require_once __DIR__ . '/../includes/bootstrap.php';
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); echo json_encode(['ok'=>false,'error'=>'Method not allowed']); exit; }
verify_csrf();
$user=require_user();
$amountMinor=(int) round((float) ($_POST['amount'] ?? 0) * 100);
$destination=substr(trim((string) ($_POST['destination'] ?? '')),0,150);
if ($amountMinor < 100 || !$destination) { http_response_code(422); echo json_encode(['ok'=>false,'error'=>'Enter at least $1 and a destination']); exit; }
$pdo=db(); $pdo->beginTransaction();
$statement=$pdo->prepare('SELECT balance_minor FROM users WHERE id=? FOR UPDATE');
$statement->execute([(int)$user['id']]); $balance=(int)$statement->fetchColumn();
if ($amountMinor > $balance) { $pdo->rollBack(); http_response_code(409); echo json_encode(['ok'=>false,'error'=>'Insufficient balance']); exit; }
$reference='PAYOUT-' . bin2hex(random_bytes(12));
$insert=$pdo->prepare('INSERT INTO payout_requests (user_id,amount_minor,destination,provider) VALUES (?,?,?,\"SANDBOX\")');
$insert->execute([(int)$user['id'],$amountMinor,$destination]);
$pdo->commit();
echo json_encode(['ok'=>true,'message'=>'Sandbox payout requested','reference'=>$reference]);
