ALTER TABLE evaluations
    MODIFY COLUMN status ENUM('draft', 'pending', 'approved', 'rejected') NULL DEFAULT 'pending';
