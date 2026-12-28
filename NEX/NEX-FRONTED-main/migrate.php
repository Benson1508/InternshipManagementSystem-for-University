<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    http_response_code(405);
    echo 'Send POST to run migrations.';
    exit;
}

$statements = [
    "ALTER TABLE users ADD COLUMN role VARCHAR(20) NOT NULL DEFAULT 'USER'",
    "ALTER TABLE users ADD COLUMN is_active TINYINT(1) NOT NULL DEFAULT 1",
    "ALTER TABLE users ADD COLUMN email_verified_at DATETIME NULL",
    "ALTER TABLE users ADD COLUMN reset_token VARCHAR(64) NULL",
    "ALTER TABLE users ADD COLUMN reset_expires_at DATETIME NULL",
    "CREATE TABLE IF NOT EXISTS reports (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        reporter_id BIGINT UNSIGNED NULL,
        entry_id BIGINT UNSIGNED NULL,
        reason VARCHAR(80) NOT NULL,
        details VARCHAR(500) NOT NULL DEFAULT '',
        status VARCHAR(20) NOT NULL DEFAULT 'OPEN',
        moderator_id BIGINT UNSIGNED NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        resolved_at DATETIME NULL
    ) ENGINE=InnoDB",
    "CREATE TABLE IF NOT EXISTS follows (
        follower_id BIGINT UNSIGNED NOT NULL,
        creator_id BIGINT UNSIGNED NOT NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (follower_id, creator_id)
    ) ENGINE=InnoDB",
    "CREATE TABLE IF NOT EXISTS notifications (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        user_id BIGINT UNSIGNED NOT NULL,
        type VARCHAR(40) NOT NULL,
        title VARCHAR(120) NOT NULL,
        body VARCHAR(500) NOT NULL DEFAULT '',
        link VARCHAR(255) NULL,
        is_read TINYINT(1) NOT NULL DEFAULT 0,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB",
    "CREATE TABLE IF NOT EXISTS audit_log (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        user_id BIGINT UNSIGNED NULL,
        action VARCHAR(80) NOT NULL,
        entity_type VARCHAR(40) NOT NULL,
        entity_id BIGINT UNSIGNED NULL,
        details JSON NULL,
        ip_address VARCHAR(45) NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB",
    "CREATE TABLE IF NOT EXISTS ledger (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        user_id BIGINT UNSIGNED NOT NULL,
        entry_type VARCHAR(20) NOT NULL,
        amount_minor BIGINT NOT NULL,
        balance_after_minor BIGINT NOT NULL,
        reference VARCHAR(100) NOT NULL,
        description VARCHAR(255) NOT NULL,
        status VARCHAR(20) NOT NULL DEFAULT 'POSTED',
        provider VARCHAR(40) NOT NULL DEFAULT 'LOCAL',
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY unique_ledger_reference (reference)
    ) ENGINE=InnoDB",
    "CREATE TABLE IF NOT EXISTS payout_requests (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        user_id BIGINT UNSIGNED NOT NULL,
        amount_minor BIGINT UNSIGNED NOT NULL,
        destination VARCHAR(150) NOT NULL,
        status VARCHAR(20) NOT NULL DEFAULT 'PENDING',
        provider VARCHAR(40) NOT NULL DEFAULT 'SANDBOX',
        provider_reference VARCHAR(100) NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        reviewed_at DATETIME NULL
    ) ENGINE=InnoDB",
];

$pdo = db();
$added = 0;
$skipped = 0;
foreach ($statements as $statement) {
    try {
        $pdo->exec($statement);
        $added++;
    } catch (PDOException $exception) {
        if (str_contains($exception->getMessage(), 'Duplicate column') ||
            str_contains($exception->getMessage(), 'already exists')) {
            $skipped++;
        } else {
            http_response_code(500);
            echo 'Migration failed: ' . htmlspecialchars($exception->getMessage());
            exit;
        }
    }
}
$pdo->exec("UPDATE users SET role = 'ADMIN' WHERE id = 1");
echo json_encode(['ok' => true, 'applied' => $added, 'already_present' => $skipped]);
