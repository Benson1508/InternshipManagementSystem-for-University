<?php
declare(strict_types=1);
header('Content-Type: application/json');
require_once __DIR__ . '/../config/db.php';

$competitionId = filter_input(INPUT_GET, 'competition', FILTER_VALIDATE_INT) ?: 1;
$limit = min(max(filter_input(INPUT_GET, 'limit', FILTER_VALIDATE_INT) ?: 20, 1), 100);
$offset = max(filter_input(INPUT_GET, 'offset', FILTER_VALIDATE_INT) ?: 0, 0);

$statement = db()->prepare(
    'SELECT e.id, e.caption, e.vote_count, e.rank_position,
            u.id AS user_id, u.handle, u.display_name, u.avatar_initials
     FROM entries e
     JOIN users u ON u.id = e.user_id
     WHERE e.competition_id = ? AND e.status = "ACTIVE"
     ORDER BY e.rank_position ASC, e.vote_count DESC
     LIMIT ? OFFSET ?'
);
$statement->bindValue(1, $competitionId, PDO::PARAM_INT);
$statement->bindValue(2, $limit, PDO::PARAM_INT);
$statement->bindValue(3, $offset, PDO::PARAM_INT);
$statement->execute();
$items = $statement->fetchAll();

$competition = db()->prepare('SELECT id, name, category, status, prize_pool_minor FROM competitions WHERE id = ?');
$competition->execute([$competitionId]);
echo json_encode(['ok' => true, 'competition' => $competition->fetch(), 'items' => $items]);
