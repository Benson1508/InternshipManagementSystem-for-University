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
                   AND column_name IN ('reminder_sent_at', 'started_notifications_sent_at')"
            ) !== 2) {
            throw new RuntimeException('Shared internship period automation database updates are not installed.');
        }

        $today = date('Y-m-d');
        $reminderWindowEnd = date('Y-m-d', strtotime($today . ' +2 days'));
        $reminderMessage = 'Your internship is scheduled to begin in two days. Prepare to attend your placement and complete your weekly logbook throughout the internship. Submit each logbook on the system as instructed.';
        $remindersQueued = 0;
        $notificationsCreated = 0;
        $startEmailsQueued = 0;
        $started = 0;

        dbBeginTransaction();
        try {
            $period = dbFetchOne(
                "SELECT schedule_id, start_date, end_date, started_at, reminder_sent_at,
                        started_notifications_sent_at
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
                $startUpdate = dbExecute(
                    "UPDATE internship_period_schedules
                     SET started_at = ?, started_by = NULL
                     WHERE schedule_id = ? AND is_current = 1 AND started_at IS NULL",
                    [$startedAt, (int)$period['schedule_id']]
                );
                if ($startUpdate->rowCount() !== 1) {
                    throw new RuntimeException('Could not automatically start the shared internship period.');
                }
                $period['started_at'] = $startedAt;
                $started = 1;
            }

            if ($period && $period['start_date'] <= $today
                && !empty($period['started_at'])
                && empty($period['started_notifications_sent_at'])) {
                $recipients = dbFetchAll(
                    "SELECT user_id, email, full_name, role
                     FROM users
                     WHERE role IN ('admin', 'employer', 'student', 'supervisor')
                       AND status = 'active'
                       AND is_deleted = 0
                     ORDER BY user_id"
                );
                $dashboardPaths = [
                    'admin' => '/admin/dashboard.php',
                    'employer' => '/employer/dashboard.php',
                    'student' => '/student/dashboard.php',
                    'supervisor' => '/supervisor/dashboard.php',
                ];
                $scheduledDate = formatDate($period['start_date'], 'd M Y');
                $subject = 'The internship period has started';
                $notificationMessage = 'The shared internship period has started. Scheduled start date: ' .
                    $scheduledDate . '. Visit your dashboard for details.';

                foreach ($recipients as $recipient) {
                    $userId = (int)$recipient['user_id'];
                    $dashboardPath = $dashboardPaths[$recipient['role']] ?? null;
                    if ($dashboardPath === null) {
                        throw new RuntimeException('An active user has no supported dashboard role.');
                    }
                    $dashboardUrl = BASE_URL . $dashboardPath;

                    $notificationId = dbInsert('notifications', [
                        'user_id' => $userId,
                        'message' => $notificationMessage,
                        'link' => $dashboardUrl,
                        'is_read' => 0,
                        'created_at' => date('Y-m-d H:i:s'),
                    ]);
                    if (!$notificationId) {
                        throw new RuntimeException('Could not create an internship-start dashboard notification.');
                    }
                    $notificationsCreated++;

                    if (filter_var($recipient['email'], FILTER_VALIDATE_EMAIL)) {
                        $recipientName = trim((string)$recipient['full_name']);
                        if ($recipientName === '') {
                            $recipientName = 'there';
                        }
                        $safeName = htmlspecialchars($recipientName, ENT_QUOTES, 'UTF-8');
                        $safeDate = htmlspecialchars($scheduledDate, ENT_QUOTES, 'UTF-8');
                        $safeDashboardUrl = htmlspecialchars($dashboardUrl, ENT_QUOTES, 'UTF-8');
                        $body = '<p>Hello ' . $safeName . ',</p>' .
                            '<p>The shared internship period has started. Scheduled start date: <strong>' .
                            $safeDate . '</strong>.</p>' .
                            '<p>View your dashboard: <a href="' . $safeDashboardUrl . '">' .
                            $safeDashboardUrl . '</a></p>';
                        $altBody = 'Hello ' . $recipientName . ",\n\n" .
                            'The shared internship period has started. Scheduled start date: ' .
                            $scheduledDate . ".\n\n" . $dashboardUrl;
                        if (queueEmail($recipient['email'], $subject, $body, $altBody) <= 0) {
                            throw new RuntimeException('Could not queue an internship-start email.');
                        }
                        $startEmailsQueued++;
                    } else {
                        error_log('Internship-start email skipped for user ' . $userId . ': invalid email address.');
                    }
                }

                $notificationMarkerUpdate = dbExecute(
                    "UPDATE internship_period_schedules
                     SET started_notifications_sent_at = ?
                     WHERE schedule_id = ? AND started_notifications_sent_at IS NULL",
                    [date('Y-m-d H:i:s'), (int)$period['schedule_id']]
                );
                if ($notificationMarkerUpdate->rowCount() !== 1) {
                    throw new RuntimeException('Could not mark internship-start notifications as queued.');
                }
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
            'start_emails_queued' => $startEmailsQueued,
            'periods_started' => $started,
        ];
    }
}
