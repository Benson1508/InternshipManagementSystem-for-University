<?php
declare(strict_types=1);
header('Content-Type: application/json');
header('Cache-Control: no-store');
try {
    require_once __DIR__ . '/config/db.php';
    db()->query('SELECT 1')->fetch();
    echo json_encode(['ok'=>true,'database'=>'connected','timestamp'=>date(DATE_ATOM)]);
} catch (Throwable $exception) {
    http_response_code(503);
    echo json_encode(['ok'=>false,'database'=>'unavailable']);
}
