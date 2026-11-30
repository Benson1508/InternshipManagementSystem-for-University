CREATE TABLE IF NOT EXISTS user_access_extensions (
    extension_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id INT NOT NULL,
    access_until DATETIME NOT NULL,
    reason TEXT NOT NULL,
    granted_by INT NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (extension_id),
    KEY idx_access_extensions_user_until (user_id, access_until),
    KEY idx_access_extensions_granted_by (granted_by)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
