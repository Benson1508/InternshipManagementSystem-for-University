CREATE TABLE IF NOT EXISTS supervisor_message_replies (
  reply_id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  message_id bigint(20) unsigned NOT NULL,
  supervisor_id int(11) NOT NULL,
  reply_body text NOT NULL,
  created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (reply_id),
  KEY idx_supervisor_message_replies_thread (message_id, created_at),
  CONSTRAINT fk_supervisor_message_replies_message FOREIGN KEY (message_id) REFERENCES supervisor_messages (message_id) ON DELETE CASCADE,
  CONSTRAINT fk_supervisor_message_replies_supervisor FOREIGN KEY (supervisor_id) REFERENCES university_supervisors (supervisor_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
