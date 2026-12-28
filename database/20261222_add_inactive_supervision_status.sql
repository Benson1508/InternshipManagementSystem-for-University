ALTER TABLE supervision_periods
  MODIFY status ENUM('pending', 'done', 'inactive') NOT NULL DEFAULT 'pending';
