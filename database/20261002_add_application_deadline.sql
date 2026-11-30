SET @deadline_column_exists = (
    SELECT COUNT(*)
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'internship_opportunities'
      AND COLUMN_NAME = 'application_deadline'
);
SET @deadline_migration = IF(
    @deadline_column_exists = 0,
    'ALTER TABLE internship_opportunities ADD COLUMN application_deadline DATE NULL AFTER end_date',
    'SELECT 1'
);
PREPARE deadline_statement FROM @deadline_migration;
EXECUTE deadline_statement;
DEALLOCATE PREPARE deadline_statement;
