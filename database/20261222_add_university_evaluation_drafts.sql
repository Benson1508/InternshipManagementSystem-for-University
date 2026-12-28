ALTER TABLE university_supervisor_evaluations
    MODIFY COLUMN status ENUM('draft', 'pending', 'approved', 'rejected') NOT NULL DEFAULT 'pending';
