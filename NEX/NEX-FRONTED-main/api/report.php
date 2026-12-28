<?php
declare(strict_types=1);
header('Content-Type: application/json');
require_once __DIR__ . '/../includes/bootstrap.php';
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); echo json_encode(['ok'=>false,'error'=>'Method not allowed']); exit; }
verify_csrf();
$entryId = filter_input(INPUT_POST, 'entry_id', FILTER_VALIDATE_INT);
$reason = substr(trim((string) ($_POST['reason'] ?? '')), 0, 80);
$details = substr(trim((string) ($_POST['details'] ?? '')), 0, 500);
$user = current_user();
if (!$entryId || !$reason) { http_response_code(422); echo json_encode(['ok'=>false,'error'=>'Entry and reason required']); exit; }
$statement = db()->prepare('INSERT INTO reports (reporter_id, entry_id, reason, details) VALUES (?, ?, ?, ?)');
$statement->execute([$user['id'] ?? null, $entryId, $reason, $details]);
audit_log($user['id'] ?? null, 'report', 'entry', $entryId, ['reason'=>$reason]);
echo json_encode(['ok'=>true,'message'=>'Report submitted for review']);
