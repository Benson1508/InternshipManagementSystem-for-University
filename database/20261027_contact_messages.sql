CREATE TABLE contact_messages (
    contact_message_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    sender_email VARCHAR(254) NOT NULL,
    message TEXT NOT NULL,
    is_read TINYINT(1) NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL,
    PRIMARY KEY (contact_message_id),
    KEY idx_contact_messages_unread_created (is_read, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE contact_message_replies (
    contact_reply_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    contact_message_id BIGINT UNSIGNED NOT NULL,
    admin_user_id BIGINT UNSIGNED NOT NULL,
    reply_body TEXT NOT NULL,
    email_status VARCHAR(16) NOT NULL DEFAULT 'pending',
    created_at DATETIME NOT NULL,
    PRIMARY KEY (contact_reply_id),
    KEY idx_contact_replies_message_created (contact_message_id, created_at),
    KEY idx_contact_replies_admin (admin_user_id),
    CONSTRAINT fk_contact_replies_message
        FOREIGN KEY (contact_message_id)
        REFERENCES contact_messages (contact_message_id)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
