<?php
// includes/supervision_automation.php - Supervision period expiry handling

if (!defined('BASE_PATH')) {
    require_once dirname(__DIR__) . '/config/config.php';
}

if (!function_exists('isSupervisionPeriodExpired')) {
    function isSupervisionPeriodExpired($expectedEndDate) {
        return !empty($expectedEndDate)
            && (string)$expectedEndDate < date('Y-m-d');
    }
}

if (!function_exists('hasSupervisionPeriodStarted')) {
    function hasSupervisionPeriodStarted($startDate) {
        if (!is_string($startDate) || $startDate === '') {
            return false;
        }

        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $startDate);
        return $date instanceof DateTimeImmutable
            && $date->format('Y-m-d') === $startDate
            && $startDate <= date('Y-m-d');
    }
}

if (!function_exists('notifyExpiredSupervisionPeriods')) {
    function notifyExpiredSupervisionPeriods() {
        require_once INCLUDES_PATH . '/notify.php';
        $today = date('Y-m-d');
        $failures = [];
        $notifiedCount = 0;

        $expiredPeriods = dbFetchAll(
            "SELECT sp.period_id
             FROM supervision_periods sp
             JOIN supervisor_assignments sa ON sa.assignment_id = sp.assignment_id
             JOIN internships i ON i.internship_id = sa.internship_id
             WHERE sp.status = 'pending'
               AND sp.expected_end_date < ?
               AND sa.status = 'active'
               AND i.is_deleted = 0
             ORDER BY sp.expected_end_date, sp.period_id",
            [$today]
        );

        foreach ($expiredPeriods as $expiredPeriod) {
            $periodId = (int)$expiredPeriod['period_id'];

            try {
                dbBeginTransaction();

                $period = dbFetchOne(
                    "SELECT sp.period_id, sp.assignment_id, sp.period_label, sp.expected_end_date
                     FROM supervision_periods sp
                     JOIN supervisor_assignments sa ON sa.assignment_id = sp.assignment_id
                     JOIN internships i ON i.internship_id = sa.internship_id
                     WHERE sp.period_id = ?
                       AND sp.status = 'pending'
                       AND sp.expected_end_date < ?
                       AND sa.status = 'active'
                       AND i.is_deleted = 0
                     FOR UPDATE",
                    [$periodId, $today]
                );

                if (!$period) {
                    dbCommit();
                    continue;
                }

                if (!dbUpdate(
                    'supervision_periods',
                    ['status' => 'inactive'],
                    'period_id = ? AND status = ?',
                    [$periodId, 'pending']
                )) {
                    throw new RuntimeException("Could not deactivate expired period {$periodId}.");
                }
                dbInsert('supervision_log', [
                    'period_id' => $periodId,
                    'assignment_id' => (int)$period['assignment_id'],
                    'action' => 'expired',
                    'note' => 'Automatically marked inactive after its end date of '
                        . $period['expected_end_date'] . '.',
                    'created_at' => date('Y-m-d H:i:s'),
                ]);
                dbCommit();
            } catch (Throwable $error) {
                if (db()->getConnection()->inTransaction()) {
                    dbRollback();
                }
                $failures[] = "Period {$periodId}: " . $error->getMessage();
                error_log('Expired supervision deactivation failed: ' . end($failures));
            }
        }

        $expiredPeriods = dbFetchAll(
            "SELECT sp.period_id
             FROM supervision_periods sp
             JOIN supervisor_assignments sa ON sa.assignment_id = sp.assignment_id
             JOIN internships i ON i.internship_id = sa.internship_id
             WHERE sp.status = 'inactive'
               AND sp.expected_end_date < ?
               AND sp.expired_notified_at IS NULL
               AND sa.status = 'active'
               AND i.is_deleted = 0
             ORDER BY sp.expected_end_date, sp.period_id",
            [$today]
        );

        foreach ($expiredPeriods as $expiredPeriod) {
            $periodId = (int)$expiredPeriod['period_id'];

            try {
                dbBeginTransaction();

                $period = dbFetchOne(
                    "SELECT sp.period_id, sp.assignment_id, sp.period_label,
                            sp.expected_end_date,
                            s.full_name AS student_name, s.student_number,
                            s.faculty_id,
                            us.full_name AS supervisor_name, us.title AS supervisor_title,
                            us.user_id AS supervisor_user_id
                     FROM supervision_periods sp
                     JOIN supervisor_assignments sa ON sa.assignment_id = sp.assignment_id
                     JOIN university_supervisors us ON us.supervisor_id = sa.supervisor_id
                     JOIN internships i ON i.internship_id = sa.internship_id
                     JOIN students s ON s.student_id = i.student_id
                     WHERE sp.period_id = ?
                       AND sp.status = 'inactive'
                       AND sp.expected_end_date < ?
                       AND sp.expired_notified_at IS NULL
                       AND sa.status = 'active'
                       AND i.is_deleted = 0
                     FOR UPDATE",
                    [$periodId, $today]
                );

                if (!$period) {
                    dbCommit();
                    continue;
                }

                $admins = dbFetchAll(
                    "SELECT user_id
                     FROM users
                     WHERE (
                           (role = 'admin' AND admin_scope = 'main')
                           OR (role IN ('admin', 'supervisor') AND admin_scope = 'faculty' AND faculty_id = ?)
                       )
                       AND is_deleted = 0
                       AND status = 'active'
                     ",
                    [$period['faculty_id']]
                );

                if (!$admins) {
                    throw new RuntimeException(
                        "No active main or faculty administrators found for expired period {$periodId}."
                    );
                }

                $supervisorName = trim(
                    ($period['supervisor_title'] ?? '') . ' ' . ($period['supervisor_name'] ?? '')
                );
                $message = sprintf(
                    "%s ended on %s without confirmation for %s (%s). Assigned supervisor: %s.",
                    $period['period_label'],
                    formatDate($period['expected_end_date'], 'd M Y'),
                    $period['student_name'],
                    $period['student_number'],
                    $supervisorName !== '' ? $supervisorName : 'Unknown'
                );
                $link = '/admin/supervisors/view_assignment.php?id='
                    . (int)$period['assignment_id'];

                foreach ($admins as $admin) {
                    if (!createNotification((int)$admin['user_id'], $message, $link, 'warning')) {
                        throw new RuntimeException(
                            "Could not notify administrator {$admin['user_id']} about expired period {$periodId}."
                        );
                    }
                }

                $periodLabel = function_exists('mb_substr')
                    ? mb_substr((string)$period['period_label'], 0, 40, 'UTF-8')
                    : substr((string)$period['period_label'], 0, 40);
                $studentLabel = function_exists('mb_substr')
                    ? mb_substr((string)$period['student_name'], 0, 100, 'UTF-8')
                    : substr((string)$period['student_name'], 0, 100);
                $supervisorMessage = sprintf(
                    "%s for %s expired %s. Contact faculty admin; confirmation is closed.",
                    $periodLabel,
                    $studentLabel,
                    formatDate($period['expected_end_date'], 'd M Y')
                );
                try {
                    if (!createNotification(
                        (int)$period['supervisor_user_id'],
                        $supervisorMessage,
                        BASE_URL . '/supervisor/my_students.php?filter=inactive',
                        'warning'
                    )) {
                        error_log(
                            "Could not notify supervisor {$period['supervisor_user_id']} about expired period {$periodId}."
                        );
                    }
                } catch (Throwable $notificationError) {
                    error_log(
                        "Expired supervision reminder failed for supervisor {$period['supervisor_user_id']} "
                        . "and period {$periodId}: " . $notificationError->getMessage()
                    );
                }

                dbUpdate(
                    'supervision_periods',
                    ['expired_notified_at' => date('Y-m-d H:i:s')],
                    'period_id = ? AND status = ? AND expired_notified_at IS NULL',
                    [$periodId, 'inactive']
                );

                dbCommit();
                $notifiedCount++;
            } catch (Throwable $error) {
                if (db()->getConnection()->inTransaction()) {
                    dbRollback();
                }

                $failures[] = "Period {$periodId}: " . $error->getMessage();
                error_log('Expired supervision notification failed: ' . end($failures));
            }
        }

        if ($failures) {
            throw new RuntimeException(implode(PHP_EOL, $failures));
        }

        return $notifiedCount;
    }
}
