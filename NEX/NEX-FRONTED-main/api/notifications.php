<?php
declare(strict_types=1);
header('Content-Type: application/json');
require_once __DIR__ . '/../includes/bootstrap.php';
$user=current_user();
if (!$user) { echo json_encode(['ok'=>true,'items'=>[]]); exit; }
$statement=db()->prepare('SELECT id,type,title,body,link,is_read,created_at FROM notifications WHERE user_id=? ORDER BY created_at DESC LIMIT 30');
$statement->execute([(int)$user['id']]); echo json_encode(['ok'=>true,'items'=>$statement->fetchAll()]);
