<?php
declare(strict_types=1);
header('Content-Type: application/json');
require_once __DIR__ . '/../includes/bootstrap.php';
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); echo json_encode(['ok'=>false,'error'=>'Method not allowed']); exit; }
verify_csrf();
$user = require_user();
$creatorId = filter_input(INPUT_POST, 'creator_id', FILTER_VALIDATE_INT);
if (!$creatorId || $creatorId === (int) $user['id']) { http_response_code(422); echo json_encode(['ok'=>false,'error'=>'Invalid creator']); exit; }
$pdo=db();
$check=$pdo->prepare('SELECT 1 FROM follows WHERE follower_id=? AND creator_id=?');
$check->execute([(int)$user['id'],$creatorId]);
if ($check->fetch()) {
    $delete=$pdo->prepare('DELETE FROM follows WHERE follower_id=? AND creator_id=?');
    $delete->execute([(int)$user['id'],$creatorId]); $following=false;
} else {
    $insert=$pdo->prepare('INSERT INTO follows (follower_id, creator_id) VALUES (?, ?)');
    $insert->execute([(int)$user['id'],$creatorId]); $following=true;
}
echo json_encode(['ok'=>true,'following'=>$following]);
