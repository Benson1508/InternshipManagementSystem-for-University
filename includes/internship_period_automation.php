<?php

if (!function_exists('processSharedInternshipPeriodAutomation')) {
    function processSharedInternshipPeriodAutomation() {
        if (!internshipPeriodScheduleTableExists()
            || !internshipPeriodStartColumnsExist()
            || (int)dbFetchValue(
                "SELECT COUNT(*)
                 FROM information_schema.columns
                 WHERE table_schema = DATABASE()
                   AND table_name = 'internship_period_schedules'
                   AND column_name = 'reminder_sent_at'"
            ) !== 1) {
            throw new RuntimeException('Shared internship period automation database updates are not installed.');
        }

        $today = date('Y-m-d');
        $reminderWindowEnd = date('Y-m-d', strtotime($today . ' +2 days'));
        $reminderMessage = 'Your internship is scheduled to begin in two days. Prepare to attend your placement and complete your weekly logbook throughout the internship. Submit each logbook on the system as instructed.';
        $remindersQueued = 0;
        $notificationsCreated = 0;
        $started = 0;

        dbBeginTransaction();
        try {
            $period = dbFetchOne(
                "SELECT schedule_id, start_date, end_date, started_at, reminder_sent_at
                 FROM internship_period_schedules
                 WHERE is_current = 1
                 ORDER BY schedule_id DESC
                 LIMIT 1
                 FOR UPDATE"
            );

            if ($period && empty($period['reminder_sent_at'])
                && $period['start_date'] > $today
                && $period['start_date'] <= $reminderWindowEnd) {
                $recipients = dbFetchAll(
                    "SELECT u.user_id, u.email, s.full_name AS display_name,
                            s.faculty_id, 'student' AS audience
                     FROM users u
                     JOIN students s ON s.user_id = u.user_id
                     WHERE u.role = 'student' AND u.status = 'active' AND u.is_deleted = 0
                     UNION ALL
                     SELECT u.user_id, u.email,
                            COALESCE(NULLIF(TRIM(CONCAT_WS(' ', us.title, us.full_name)), ''), u.email) AS display_name,
                            us.faculty_id, 'supervisor' AS audience
                     FROM users u
                     JOIN university_supervisors us ON us.user_id = u.user_id
                     WHERE u.role = 'supervisor' AND u.status = 'active' AND u.is_deleted = 0
                     ORDER BY audience, user_id"
                );

                $reminderSubject = 'Internship begins in two days';
                $scheduledDate = formatDate($period['start_date'], 'd M Y');
                $dashboardLink = BASE_URL . '/notifications/view.php?id=';
                foreach ($recipients as $recipient) {
                    $recipientName = trim((string)$recipient['display_name']);
                    if ($recipientName === '') {
                        $recipientName = 'there';
                    }
                    $message = 'Hello ' . $recipientName . ', ' . $reminderMessage .
                        ' The scheduled start date is ' . $scheduledDate . '.';
                    $notificationMessage = substr($message, 0, 255);
                    try {
                        $notificationId = (int)dbInsert('notifications', [
                            'user_id' => (int)$recipient['user_id'],
                            'message' => $notificationMessage,
                            'link' => null,
                            'is_read' => 0,
                            'created_at' => date('Y-m-d H:i:s'),
                        ]);
                        if ($notificationId > 0) {
                            dbUpdate(
                                'notifications',
                                ['link' => $dashboardLink . $notificationId],
                                'notification_id = ? AND user_id = ?',
                                [$notificationId, (int)$recipient['user_id']]
                            );
                            $notificationsCreated++;
                        }
                    } catch (Throwable $notificationError) {
                        error_log('Internship reminder notification failed for user ' .
                            (int)$recipient['user_id'] . ': ' . $notificationError->getMessage());
                    }

                    if (!empty($recipient['email']) && filter_var($recipient['email'], FILTER_VALIDATE_EMAIL)) {
                        try {
                            $safeName = htmlspecialchars($recipientName, ENT_QUOTES, 'UTF-8');
                            $safeMessage = htmlspecialchars($reminderMessage, ENT_QUOTES, 'UTF-8');
                            $safeDate = htmlspecialchars($scheduledDate, ENT_QUOTES, 'UTF-8');
                            $dashboardUrl = BASE_URL . '/' .
                                ($recipient['audience'] === 'supervisor' ? 'supervisor' : 'student') . '/dashboard.php';
                            $body = '<p>Hello ' . $safeName . ',</p><p>' . $safeMessage . '</p>' .
                                '<p>Scheduled start date: <strong>' . $safeDate . '</strong>.</p>' .
                                '<p>View your dashboard: <a href="' . htmlspecialchars($dashboardUrl, ENT_QUOTES, 'UTF-8') .
                                '">' . htmlspecialchars($dashboardUrl, ENT_QUOTES, 'UTF-8') . '</a></p>';
                            $altBody = 'Hello ' . $recipientName . ",\n\n" . $reminderMessage .
                                "\nScheduled start date: " . $scheduledDate . "\n\n" . $dashboardUrl;
                            if (queueEmail($recipient['email'], $reminderSubject, $body, $altBody) > 0) {
                                $remindersQueued++;
                            }
                        } catch (Throwable $queueError) {
                            error_log('Internship reminder email could not be queued for user ' .
                                (int)$recipient['user_id'] . ': ' . $queueError->getMessage());
                        }
                    }
                }

                dbUpdate(
                    'internship_period_schedules',
                    ['reminder_sent_at' => date('Y-m-d H:i:s')],
                    'schedule_id = ? AND reminder_sent_at IS NULL',
                    [(int)$period['schedule_id']]
                );
            }

            if ($period && empty($period['started_at']) && $period['start_date'] <= $today) {
                $startedAt = $period['start_date'] . ' 00:00:00';
                dbUpdate(
                    'internship_period_schedules',
                    ['started_at' => $startedAt, 'started_by' => null],
                    'schedule_id = ? AND is_current = 1 AND started_at IS NULL',
                    [(int)$period['schedule_id']]
                );
                $started = 1;
            }

            if (!dbCommit()) {
                throw new RuntimeException('Could not commit shared internship period automation.');
            }
        } catch (Throwable $error) {
            dbRollback();
            throw $error;
        }

        return [
            'reminders_queued' => $remindersQueued,
            'notifications_created' => $notificationsCreated,
            'periods_started' => $started,
        ];
    }
}
