CREATE TABLE IF NOT EXISTS supervisor_messages (
  message_id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  assignment_id int(11) NOT NULL,
  internship_id int(11) NOT NULL,
  student_id int(11) NOT NULL,
  supervisor_id int(11) NOT NULL,
  message_body text NOT NULL,
  created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  read_at datetime DEFAULT NULL,
  PRIMARY KEY (message_id),
  KEY idx_supervisor_messages_inbox (supervisor_id, read_at, created_at),
  KEY idx_supervisor_messages_student (student_id, created_at),
  CONSTRAINT fk_supervisor_messages_assignment FOREIGN KEY (assignment_id) REFERENCES supervisor_assignments (assignment_id) ON DELETE CASCADE,
  CONSTRAINT fk_supervisor_messages_internship FOREIGN KEY (internship_id) REFERENCES internships (internship_id) ON DELETE CASCADE,
  CONSTRAINT fk_supervisor_messages_student FOREIGN KEY (student_id) REFERENCES students (student_id) ON DELETE CASCADE,
  CONSTRAINT fk_supervisor_messages_supervisor FOREIGN KEY (supervisor_id) REFERENCES university_supervisors (supervisor_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
