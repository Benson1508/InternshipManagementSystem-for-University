CREATE TABLE IF NOT EXISTS participant_access_group_grants (
    grant_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    role VARCHAR(20) NOT NULL,
    faculty_id BIGINT UNSIGNED NULL,
    access_until DATETIME NOT NULL,
    reason TEXT NOT NULL,
    granted_by INT NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (grant_id),
    KEY idx_participant_access_group_role_scope_until (role, faculty_id, access_until),
    KEY idx_participant_access_group_granted_by (granted_by)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
