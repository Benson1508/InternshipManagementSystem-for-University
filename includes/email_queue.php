<?php

if (!function_exists('emailDeliveryQueueTableExists')) {
    function emailDeliveryQueueTableExists() {
        static $exists = null;
        if ($exists === null) {
            $exists = (bool)dbFetchValue(
                "SELECT COUNT(*)
                 FROM information_schema.tables
                 WHERE table_schema = DATABASE()
                   AND table_name = 'email_delivery_queue'"
            );
        }
        return $exists;
    }
}

if (!function_exists('queueEmail')) {
    function queueEmail($recipientEmail, $subject, $body, $altBody = '') {
        if (!emailDeliveryQueueTableExists()) {
            throw new RuntimeException('The email delivery queue database update is not installed.');
        }

        if (!filter_var($recipientEmail, FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException('Cannot queue an email for an invalid address.');
        }

        return (int)dbInsert('email_delivery_queue', [
            'recipient_email' => $recipientEmail,
            'subject' => $subject,
            'body' => $body,
            'alt_body' => $altBody,
            'status' => 'pending',
            'available_at' => date('Y-m-d H:i:s'),
            'created_at' => date('Y-m-d H:i:s'),
        ]);
    }
}
