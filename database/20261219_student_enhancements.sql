ALTER TABLE students
  ADD COLUMN IF NOT EXISTS emergency_contact_name varchar(150) NULL AFTER profile_photo,
  ADD COLUMN IF NOT EXISTS emergency_contact_phone varchar(20) NULL AFTER emergency_contact_name,
  ADD COLUMN IF NOT EXISTS skills text NULL AFTER emergency_contact_phone,
  ADD COLUMN IF NOT EXISTS interests text NULL AFTER skills;

CREATE TABLE IF NOT EXISTS student_saved_opportunities (
  save_id int(11) NOT NULL AUTO_INCREMENT,
  student_id int(11) NOT NULL,
  opportunity_id int(11) NOT NULL,
  created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (save_id),
  UNIQUE KEY uq_student_saved_opportunity (student_id, opportunity_id),
  KEY idx_saved_student_created (student_id, created_at),
  CONSTRAINT fk_saved_opportunity_student FOREIGN KEY (student_id) REFERENCES students (student_id) ON DELETE CASCADE,
  CONSTRAINT fk_saved_opportunity_opportunity FOREIGN KEY (opportunity_id) REFERENCES internship_opportunities (opportunity_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS student_logbook_drafts (
  draft_id int(11) NOT NULL AUTO_INCREMENT,
  student_id int(11) NOT NULL,
  internship_id int(11) NOT NULL,
  week_number int(11) NOT NULL,
  record_date date NOT NULL,
  payload mediumtext NOT NULL,
  updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (draft_id),
  UNIQUE KEY uq_student_logbook_draft (student_id, internship_id, week_number),
  KEY idx_logbook_draft_student_date (student_id, record_date),
  CONSTRAINT fk_logbook_draft_student FOREIGN KEY (student_id) REFERENCES students (student_id) ON DELETE CASCADE,
  CONSTRAINT fk_logbook_draft_internship FOREIGN KEY (internship_id) REFERENCES internships (internship_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS student_report_versions (
  version_id int(11) NOT NULL AUTO_INCREMENT,
  report_id int(11) NOT NULL,
  student_id int(11) NOT NULL,
  file_path varchar(255) NOT NULL,
  original_name varchar(255) DEFAULT NULL,
  change_note varchar(255) DEFAULT NULL,
  created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (version_id),
  KEY idx_report_versions_report_created (report_id, created_at),
  CONSTRAINT fk_report_version_report FOREIGN KEY (report_id) REFERENCES internship_reports (report_id) ON DELETE CASCADE,
  CONSTRAINT fk_report_version_student FOREIGN KEY (student_id) REFERENCES students (student_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS student_support_requests (
  request_id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  student_id int(11) NOT NULL,
  subject varchar(180) NOT NULL,
  category varchar(50) NOT NULL DEFAULT 'technical',
  message text NOT NULL,
  status enum('open','in_progress','resolved','closed') NOT NULL DEFAULT 'open',
  admin_response text DEFAULT NULL,
  created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (request_id),
  KEY idx_support_student_status_created (student_id, status, created_at),
  CONSTRAINT fk_support_request_student FOREIGN KEY (student_id) REFERENCES students (student_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS student_portfolio_entries (
  entry_id int(11) NOT NULL AUTO_INCREMENT,
  student_id int(11) NOT NULL,
  internship_id int(11) DEFAULT NULL,
  entry_type enum('achievement','project','skill','certificate','reflection') NOT NULL DEFAULT 'achievement',
  title varchar(180) NOT NULL,
  description text NOT NULL,
  evidence_path varchar(255) DEFAULT NULL,
  occurred_on date DEFAULT NULL,
  created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (entry_id),
  KEY idx_portfolio_student_created (student_id, created_at),
  KEY idx_portfolio_internship (internship_id),
  CONSTRAINT fk_portfolio_student FOREIGN KEY (student_id) REFERENCES students (student_id) ON DELETE CASCADE,
  CONSTRAINT fk_portfolio_internship FOREIGN KEY (internship_id) REFERENCES internships (internship_id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
