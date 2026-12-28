<?php
declare(strict_types=1);

$pdo = new PDO('mysql:host=127.0.0.1;port=3306;charset=utf8mb4', 'root', '', [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
]);

$schema = file_get_contents(__DIR__ . '/config/schema.sql');
$seed = file_get_contents(__DIR__ . '/config/seed.sql');

$pdo->exec($schema);
$pdo->exec($seed);

echo 'NEX database installed successfully.';
