<?php
declare(strict_types=1);
header('Content-Type: application/json');
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Method not allowed']);
    exit;
}
verify_csrf();

$rateKey = 'vote:' . ($_SERVER['REMOTE_ADDR'] ?? 'unknown');
$_SESSION['rate_limit'][$rateKey] ??= ['count' => 0, 'time' => time()];
if (time() - $_SESSION['rate_limit'][$rateKey]['time'] > 60) {
    $_SESSION['rate_limit'][$rateKey] = ['count' => 0, 'time' => time()];
}
$_SESSION['rate_limit'][$rateKey]['count']++;
if ($_SESSION['rate_limit'][$rateKey]['count'] > 30) {
    http_response_code(429);
    echo json_encode(['ok' => false, 'error' => 'Too many votes. Try again shortly.']);
    exit;
}

$entryId = filter_input(INPUT_POST, 'entry_id', FILTER_VALIDATE_INT);
$userId = filter_input(INPUT_POST, 'user_id', FILTER_VALIDATE_INT) ?: 1;
if (!$entryId) {
    http_response_code(422);
    echo json_encode(['ok' => false, 'error' => 'Invalid entry']);
    exit;
}

try {
    $pdo = db();
    $pdo->beginTransaction();

    $lookup = $pdo->prepare(
        'SELECT competition_id FROM entries WHERE id = ? AND status = "ACTIVE"'
    );
    $lookup->execute([$entryId]);
    $competitionId = $lookup->fetchColumn();
    if ($competitionId === false) {
        $pdo->rollBack();
        http_response_code(404);
        echo json_encode(['ok' => false, 'error' => 'Entry not found']);
        exit;
    }

    $lockCompetition = $pdo->prepare(
        'SELECT id FROM competitions WHERE id = ? AND status = "LIVE" FOR UPDATE'
    );
    $lockCompetition->execute([(int) $competitionId]);
    if ($lockCompetition->fetchColumn() === false) {
        $pdo->rollBack();
        http_response_code(409);
        echo json_encode(['ok' => false, 'error' => 'This competition is not accepting votes']);
        exit;
    }

    $insert = $pdo->prepare(
        'INSERT IGNORE INTO votes (entry_id, user_id, weight) VALUES (?, ?, 1)'
    );
    $insert->execute([$entryId, $userId]);

    if ($insert->rowCount() !== 1) {
        $pdo->rollBack();
        echo json_encode(['ok' => false, 'error' => 'Vote already locked in']);
        exit;
    }

    $update = $pdo->prepare('UPDATE entries SET vote_count = vote_count + 1 WHERE id = ?');
    $update->execute([$entryId]);

    $rankedEntries = $pdo->prepare(
        'SELECT id FROM entries
         WHERE competition_id = ? AND status = "ACTIVE"
         ORDER BY vote_count DESC, id ASC'
    );
    $rankedEntries->execute([(int) $competitionId]);
    $updateRank = $pdo->prepare('UPDATE entries SET rank_position = ? WHERE id = ?');
    foreach ($rankedEntries->fetchAll(PDO::FETCH_COLUMN) as $index => $rankedEntryId) {
        $updateRank->execute([$index + 1, (int) $rankedEntryId]);
    }

    $statement = $pdo->prepare(
        'SELECT vote_count, rank_position FROM entries WHERE id = ?'
    );
    $statement->execute([$entryId]);
    $entry = $statement->fetch();
    $pdo->commit();

    echo json_encode([
        'ok' => true,
        'message' => 'Vote locked in',
        'vote_count' => (int) $entry['vote_count'],
        'rank_position' => $entry['rank_position'],
    ]);
} catch (Throwable $error) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Vote could not be saved']);
}
