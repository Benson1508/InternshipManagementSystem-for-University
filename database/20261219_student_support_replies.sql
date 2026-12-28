ALTER TABLE student_support_requests
  ADD COLUMN IF NOT EXISTS faculty_id int(11) NULL AFTER student_id;

UPDATE student_support_requests sr
JOIN students s ON s.student_id = sr.student_id
SET sr.faculty_id = s.faculty_id
WHERE sr.faculty_id IS NULL;

ALTER TABLE student_support_requests
  ADD INDEX IF NOT EXISTS idx_support_faculty_status_created (faculty_id, status, created_at);

CREATE TABLE IF NOT EXISTS student_support_replies (
  reply_id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  request_id bigint(20) unsigned NOT NULL,
  admin_user_id int(11) NOT NULL,
  reply_body text NOT NULL,
  created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (reply_id),
  KEY idx_support_replies_request_created (request_id, created_at),
  KEY idx_support_replies_admin (admin_user_id),
  CONSTRAINT fk_support_reply_request FOREIGN KEY (request_id) REFERENCES student_support_requests (request_id) ON DELETE CASCADE,
  CONSTRAINT fk_support_reply_admin FOREIGN KEY (admin_user_id) REFERENCES users (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
