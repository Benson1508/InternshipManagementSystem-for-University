SET @application_url_column_exists = (
    SELECT COUNT(*)
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'internship_opportunities'
      AND COLUMN_NAME = 'application_url'
);
SET @application_url_migration = IF(
    @application_url_column_exists = 0,
    'ALTER TABLE internship_opportunities ADD COLUMN application_url VARCHAR(2048) NULL AFTER application_deadline',
    'SELECT 1'
);
PREPARE application_url_statement FROM @application_url_migration;
EXECUTE application_url_statement;
DEALLOCATE PREPARE application_url_statement;
