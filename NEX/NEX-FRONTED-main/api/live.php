<?php
declare(strict_types=1);
header('Content-Type: text/event-stream');
header('Cache-Control: no-cache');
header('X-Accel-Buffering: no');
require_once __DIR__ . '/../config/db.php';

$maxEvents = 12;
for ($cycle = 0; $cycle < $maxEvents; $cycle++) {
    $stats = db()->query(
        'SELECT
            (SELECT COUNT(*) FROM competitions WHERE status = "LIVE") AS live_competitions,
            (SELECT COUNT(*) FROM entries WHERE status = "ACTIVE") AS entries,
            (SELECT COALESCE(SUM(vote_count),0) FROM entries) AS total_votes,
            (SELECT COUNT(*) FROM votes WHERE created_at >= CURRENT_TIMESTAMP - INTERVAL 60 SECOND) AS recent_votes'
    )->fetch();
    echo "event: nex-live\n";
    echo 'data: ' . json_encode($stats, JSON_UNESCAPED_SLASHES) . "\n\n";
    if (function_exists('ob_flush')) { @ob_flush(); }
    flush();
    sleep(5);
    if (connection_aborted()) break;
}
