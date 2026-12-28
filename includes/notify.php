<?php
// includes/notify.php - Notification and email system
// Handles creating notifications and sending emails for system events

// Prevent direct access
if (!defined('BASE_PATH')) {
    require_once dirname(__DIR__) . '/config/config.php';
}

// Load mailer for email functions (guarded)
if (function_exists('isDevelopment') && !function_exists('sendEmail')) {
    $__mailer = INCLUDES_PATH . '/mailer.php';
    if (file_exists($__mailer)) {
        require_once $__mailer;
    }
    unset($__mailer);
}

// ============================================
// CORE NOTIFICATION FUNCTIONS
// ============================================

if (!function_exists('createNotification')) {
    function createNotification($userId, $message, $link = null, $type = 'info') {
        try {
            if (empty($userId)) {
                error_log("Notification: Missing user_id");
                return false;
            }

            $user = dbFetchOne("SELECT user_id FROM users WHERE user_id = ? AND is_deleted = 0", [$userId]);
            if (!$user) {
                error_log("Notification: User ID $userId does not exist");
                return false;
            }

            $notificationId = dbInsert('notifications', [
                'user_id'    => $userId,
                'message'    => $message,
                'link'       => $link,
                'is_read'    => 0,
                'created_at' => date('Y-m-d H:i:s')
            ]);

            return $notificationId;

        } catch (Exception $e) {
            error_log("Error creating notification: " . $e->getMessage());
            return false;
        }
    }
}

if (!function_exists('createBulkNotifications')) {
    function createBulkNotifications($userIds, $message, $link = null, $type = 'info') {
        $success = 0;
        $failed  = 0;

        foreach ($userIds as $userId) {
            if (createNotification($userId, $message, $link, $type)) {
                $success++;
            } else {
                $failed++;
            }
        }

        return [
            'success' => $success,
            'failed'  => $failed,
            'total'   => count($userIds)
        ];
    }
}

if (!function_exists('markNotificationRead')) {
    function markNotificationRead($notificationId, $userId) {
        try {
            return dbUpdate(
                'notifications',
                ['is_read' => 1],
                'notification_id = ? AND user_id = ?',
                [$notificationId, $userId]
            );
        } catch (Exception $e) {
            error_log("Error marking notification as read: " . $e->getMessage());
            return false;
        }
    }
}

if (!function_exists('markAllNotificationsRead')) {
    function markAllNotificationsRead($userId) {
        try {
            $stmt = db()->prepare("UPDATE notifications SET is_read = 1 WHERE user_id = ? AND is_read = 0");
            $stmt->execute([$userId]);
            return $stmt->rowCount();
        } catch (Exception $e) {
            error_log("Error marking all notifications as read: " . $e->getMessage());
            return 0;
        }
    }
}

if (!function_exists('getUnreadNotificationCount')) {
    function getUnreadNotificationCount($userId) {
        try {
            return dbCount('notifications', 'user_id = ? AND is_read = 0', [$userId]);
        } catch (Exception $e) {
            error_log("Error getting unread notification count: " . $e->getMessage());
            return 0;
        }
    }
}

if (!function_exists('getUserNotifications')) {
    function getUserNotifications($userId, $limit = 20, $offset = 0, $onlyUnread = false) {
        try {
            $where  = 'user_id = ?';
            $params = [$userId];

            if ($onlyUnread) {
                $where .= ' AND is_read = 0';
            }

            return dbFetchAll(
                "SELECT * FROM notifications 
                 WHERE $where 
                 ORDER BY created_at DESC 
                 LIMIT ? OFFSET ?",
                array_merge($params, [$limit, $offset])
            );
        } catch (Exception $e) {
            error_log("Error getting user notifications: " . $e->getMessage());
            return [];
        }
    }
}

if (!function_exists('deleteNotification')) {
    function deleteNotification($notificationId, $userId) {
        try {
            return dbDelete(
                'notifications',
                'notification_id = ? AND user_id = ?',
                [$notificationId, $userId]
            );
        } catch (Exception $e) {
            error_log("Error deleting notification: " . $e->getMessage());
            return false;
        }
    }
}

if (!function_exists('deleteAllNotifications')) {
    function deleteAllNotifications($userId) {
        try {
            $stmt = db()->prepare("DELETE FROM notifications WHERE user_id = ?");
            $stmt->execute([$userId]);
            return $stmt->rowCount();
        } catch (Exception $e) {
            error_log("Error deleting all notifications: " . $e->getMessage());
            return 0;
        }
    }
}

// ============================================
// SPECIFIC NOTIFICATION FUNCTIONS
// ============================================

if (!function_exists('notifyEvaluationSubmitted')) {
    function notifyEvaluationSubmitted($evaluationId, $studentId, $employerId, $adminId = null) {
        try {
            $student = dbFetchOne(
                "SELECT s.full_name, s.email, s.user_id, s.faculty_id
                 FROM students s
                 WHERE s.student_id = ?",
                [$studentId]
            );
            $employer = dbFetchOne(
                "SELECT company_name, contact_name FROM employers WHERE employer_id = ?",
                [$employerId]
            );

            if (!$student || !$employer) {
                error_log("Notification: Student or employer not found for evaluation $evaluationId");
                return false;
            }

            // 1. Notify student
            createNotification(
                $student['user_id'],
                "Your evaluation from {$employer['company_name']} has been submitted and is pending review.",
                BASE_URL . '/student/my_evaluation.php?id=' . $evaluationId,
                'info'
            );

            // 2. Notify admins
            $adminUsers = [];
            if ($adminId) {
                $admin = dbFetchOne("SELECT user_id FROM users WHERE user_id = ? AND role = 'admin'", [$adminId]);
                if ($admin) $adminUsers[] = $adminId;
            } else {
                $admins = dbFetchAll(
                    "SELECT user_id FROM users WHERE role = 'admin' AND is_deleted = 0 AND status = 'active'"
                );
                $adminUsers = array_column($admins, 'user_id');
            }

            $adminMessage = "New evaluation submitted for {$student['full_name']} from {$employer['company_name']}. Pending review.";
            $adminLink    = BASE_URL . '/admin/evaluations/view_evaluation.php?id=' . $evaluationId;

            foreach ($adminUsers as $adminUserId) {
                createNotification($adminUserId, $adminMessage, $adminLink, 'warning');
            }

            return true;

        } catch (Exception $e) {
            error_log("Error in notifyEvaluationSubmitted: " . $e->getMessage());
            return false;
        }
    }
}

if (!function_exists('notifyEvaluationApproved')) {
    function notifyEvaluationApproved($evaluationId, $studentId, $employerName) {
        try {
            $student = dbFetchOne(
                "SELECT full_name, email, user_id FROM students WHERE student_id = ?",
                [$studentId]
            );

            if (!$student) {
                error_log("Notification: Student not found for evaluation $evaluationId");
                return false;
            }

            createNotification(
                $student['user_id'],
                "Your evaluation from {$employerName} has been reviewed by the faculty administrator. Evaluation results are confidential and are not available to students.",
                BASE_URL . '/student/my_evaluation.php?id=' . $evaluationId,
                'success'
            );

            return true;

        } catch (Exception $e) {
            error_log("Error in notifyEvaluationApproved: " . $e->getMessage());
            return false;
        }
    }
}

if (!function_exists('notifyReportSubmitted')) {
    function notifyReportSubmitted($reportId, $studentId) {
        try {
            $student = dbFetchOne(
                "SELECT s.full_name, s.email, s.user_id, s.faculty_id
                 FROM students s
                 WHERE s.student_id = ?",
                [$studentId]
            );
            $report = dbFetchOne(
                "SELECT title FROM internship_reports WHERE report_id = ?",
                [$reportId]
            );

            if (!$student || !$report) {
                error_log("Notification: Student or report not found for report $reportId");
                return false;
            }

            // Confirm to student
            createNotification(
                $student['user_id'],
                "Your report '{$report['title']}' has been submitted successfully.",
                BASE_URL . '/student/my_reports.php',
                'success'
            );

            // Notify admins
            $adminUsers = dbFetchAll(
                "SELECT user_id FROM users WHERE role = 'admin' AND is_deleted = 0 AND status = 'active'"
            );

            $adminMessage = "New report submitted by {$student['full_name']}: '{$report['title']}'. Pending review.";
            $adminLink    = BASE_URL . '/admin/reports/view_report.php?id=' . $reportId;

            foreach ($adminUsers as $admin) {
                createNotification($admin['user_id'], $adminMessage, $adminLink, 'warning');
            }

            return true;

        } catch (Exception $e) {
            error_log("Error in notifyReportSubmitted: " . $e->getMessage());
            return false;
        }
    }
}

if (!function_exists('notifyInternshipAssigned')) {
    function notifyInternshipAssigned($internshipId, $studentId, $companyName, $title, $startDate) {
        try {
            $student = dbFetchOne(
                "SELECT full_name, email, user_id FROM students WHERE student_id = ?",
                [$studentId]
            );

            if (!$student) {
                error_log("Notification: Student not found for internship $internshipId");
                return false;
            }

            createNotification(
                $student['user_id'],
                "You have been assigned to an internship at {$companyName}: '{$title}' starting {$startDate}.",
                BASE_URL . '/student/dashboard.php',
                'success'
            );

            return true;

        } catch (Exception $e) {
            error_log("Error in notifyInternshipAssigned: " . $e->getMessage());
            return false;
        }
    }
}

if (!function_exists('notifyNewUserRegistration')) {
    function notifyNewUserRegistration($userId, $role, $name, $email) {
        try {
            $admins = dbFetchAll(
                "SELECT user_id, email FROM users 
                 WHERE role = 'admin' AND admin_scope = 'main' 
                 AND is_deleted = 0 AND status = 'active'"
            );

            foreach ($admins as $admin) {
                createNotification(
                    $admin['user_id'],
                    "New {$role} registration: {$name} ({$email})",
                    BASE_URL . '/admin/users/view_user.php?id=' . $userId,
                    'info'
                );
            }

            return true;

        } catch (Exception $e) {
            error_log("Error in notifyNewUserRegistration: " . $e->getMessage());
            return false;
        }
    }
}

if (!function_exists('notifyEvaluationReminder')) {
    function notifyEvaluationReminder($employerId, $studentId, $internshipTitle) {
        try {
            $employer = dbFetchOne(
                "SELECT e.contact_name, e.contact_email, e.user_id, e.company_name
                 FROM employers e
                 WHERE e.employer_id = ?",
                [$employerId]
            );
            $student = dbFetchOne(
                "SELECT full_name FROM students WHERE student_id = ?",
                [$studentId]
            );

            if (!$employer || !$student) {
                error_log("Notification: Employer or student not found for reminder");
                return false;
            }

            createNotification(
                $employer['user_id'],
                "Reminder: Please submit evaluation for {$student['full_name']} ({$internshipTitle})",
                BASE_URL . '/employer/evaluate_student.php',
                'warning'
            );

            return true;

        } catch (Exception $e) {
            error_log("Error in notifyEvaluationReminder: " . $e->getMessage());
            return false;
        }
    }
}

// ============================================
// PLACEMENT NOTIFICATION FUNCTIONS
// ============================================

/**
 * Notify admins that a new internship placement has been submitted.
 * Notifies:
 *   - The submitting student (confirmation)
 *   - Every Main Admin
 *   - Every Faculty Admin of the student's faculty
 */
if (!function_exists('notifyPlacementSubmitted')) {
    function notifyPlacementSubmitted($placementId, $studentId) {
        try {
            $student = dbFetchOne(
                "SELECT s.full_name, s.student_number, s.user_id, s.faculty_id
                 FROM students s
                 WHERE s.student_id = ?",
                [$studentId]
            );
            $placement = dbFetchOne(
                "SELECT company_name, start_date 
                 FROM internship_placements 
                 WHERE placement_id = ?",
                [$placementId]
            );

            if (!$student || !$placement) {
                error_log("notifyPlacementSubmitted: student or placement not found (placement=$placementId)");
                return false;
            }

            // 1. Confirm to the student
            createNotification(
                $student['user_id'],
                "Your placement at {$placement['company_name']} has been submitted and is pending review.",
                BASE_URL . '/student/my_placements.php',
                'success'
            );

            $adminMessage = "New internship placement submitted by {$student['full_name']} "
                          . "({$student['student_number']}) at {$placement['company_name']}.";
            $adminLink    = BASE_URL . '/admin/placements/view_placement.php?id=' . $placementId;

            // 2. Notify every Main Admin
            $mainAdmins = dbFetchAll(
                "SELECT user_id FROM users 
                 WHERE role = 'admin' AND admin_scope = 'main' 
                 AND is_deleted = 0 AND status = 'active'"
            );
            foreach ($mainAdmins as $admin) {
                createNotification($admin['user_id'], $adminMessage, $adminLink, 'warning');
            }

            // 3. Notify every Faculty Admin of this student's faculty
            $facultyAdmins = dbFetchAll(
                "SELECT user_id FROM users 
                 WHERE role = 'admin' AND admin_scope = 'faculty' 
                 AND faculty_id = ? AND is_deleted = 0 AND status = 'active'",
                [$student['faculty_id']]
            );
            foreach ($facultyAdmins as $admin) {
                createNotification($admin['user_id'], $adminMessage, $adminLink, 'warning');
            }

            return true;

        } catch (Exception $e) {
            error_log("Error in notifyPlacementSubmitted: " . $e->getMessage());
            return false;
        }
    }
}

/**
 * Notify the student when their placement has been approved or rejected.
 */
if (!function_exists('notifyPlacementReviewed')) {
    function notifyPlacementReviewed($placementId, $studentId, $status, $remarks = null) {
        try {
            $student = dbFetchOne(
                "SELECT full_name, user_id FROM students WHERE student_id = ?",
                [$studentId]
            );
            if (!$student) {
                error_log("notifyPlacementReviewed: student not found ($studentId)");
                return false;
            }

            $verb = $status === 'approved' ? 'approved' : 'rejected';
            $message = "Your internship placement has been {$verb}.";
            if ($status === 'rejected' && !empty($remarks)) {
                $message .= " Reason: {$remarks}";
            }

            createNotification(
                $student['user_id'],
                $message,
                BASE_URL . '/student/my_placements.php',
                $status === 'approved' ? 'success' : 'error'
            );

            return true;

        } catch (Exception $e) {
            error_log("Error in notifyPlacementReviewed: " . $e->getMessage());
            return false;
        }
    }
}

// ============================================
// APPLICATION NOTIFICATION FUNCTIONS
// ============================================

/**
 * Fires when a student submits an application to an opportunity.
 * Notifies the employer who posted the opportunity.
 *
 * @param int    $applicationId       the new application's ID
 * @param int    $employerUserId      the employer's users.user_id (NOT employer_id)
 * @param string $studentName         the student's full name
 * @param string $opportunityTitle    the opportunity's title
 */
if (!function_exists('notifyApplicationReceived')) {
    function notifyApplicationReceived($applicationId, $employerUserId, $studentName, $opportunityTitle) {
        $applicationId = (int)$applicationId;

        if (empty($employerUserId) || empty($studentName) || empty($opportunityTitle)) {
            error_log("notifyApplicationReceived: missing required arguments");
            return false;
        }

        $message = "{$studentName} applied for \"{$opportunityTitle}\".";
        $applicationPath = '/employer/view_application.php?id=' . $applicationId;
        $link = BASE_URL . $applicationPath;

        // 1. In-app notification
        $inserted = false;
        try {
            $inserted = createNotification($employerUserId, $message, $applicationPath, 'info');
        } catch (Exception $e) {
            error_log('notifyApplicationReceived (notification row) failed: ' . $e->getMessage());
        }

        // 2. Email (best-effort)
        try {
            $employer = dbFetchOne(
                "SELECT u.email AS user_email, e.company_name, e.contact_name
                 FROM users u
                 JOIN employers e ON e.user_id = u.user_id
                 WHERE u.user_id = ?",
                [$employerUserId]
            );

            if ($employer && !empty($employer['user_email']) && function_exists('sendEmail')) {
                $siteName = function_exists('getSiteName') ? getSiteName() : DEFAULT_SITE_NAME;

                $subject = 'New application received — ' . $opportunityTitle;
                $body    = "Hello " . ($employer['contact_name'] ?: 'there') . ",\n\n"
                         . "{$studentName} has submitted an application for your opportunity:\n\n"
                         . "  {$opportunityTitle}\n\n"
                         . "Log in to your dashboard to review the application and its attached documents:\n\n"
                         . "  {$link}\n\n"
                         . "— {$siteName}";

                sendEmail($employer['user_email'], $subject, nl2br(htmlspecialchars($body)));
            }
        } catch (Exception $e) {
            error_log('notifyApplicationReceived (email) failed: ' . $e->getMessage());
        }

        return $inserted;
    }
}

/**
 * Fires when an employer approves an application.
 * Notifies the student.
 *
 * @param int    $applicationId
 * @param int    $studentUserId       the student's users.user_id (NOT student_id)
 * @param string $companyName
 * @param string $opportunityTitle
 */
if (!function_exists('notifyApplicationApproved')) {
    function notifyApplicationApproved($applicationId, $studentUserId, $companyName, $opportunityTitle) {
        $applicationId = (int)$applicationId;

        if (empty($studentUserId) || empty($companyName) || empty($opportunityTitle)) {
            error_log("notifyApplicationApproved: missing required arguments");
            return false;
        }

        $message = " Your application for \"{$opportunityTitle}\" at {$companyName} has been approved.";
        $link    = BASE_URL . '/student/my_applications.php';

        // 1. In-app notification
        $inserted = false;
        try {
            $inserted = createNotification($studentUserId, $message, $link, 'success');
        } catch (Exception $e) {
            error_log('notifyApplicationApproved (notification row) failed: ' . $e->getMessage());
        }

        // 2. Email (best-effort)
        try {
            $student = dbFetchOne(
                "SELECT email, full_name FROM students WHERE user_id = ?",
                [$studentUserId]
            );

            if ($student && !empty($student['email']) && function_exists('sendEmail')) {
                $siteName = function_exists('getSiteName') ? getSiteName() : DEFAULT_SITE_NAME;

                $subject = 'Your application was approved — ' . $opportunityTitle;
                $body    = "Dear " . ($student['full_name'] ?: 'Student') . ",\n\n"
                         . "We're pleased to inform you that your application for:\n\n"
                         . "  {$opportunityTitle}\n"
                         . "  at {$companyName}\n\n"
                         . "has been approved. Your official acceptance letter is now available on your dashboard.\n\n"
                         . "Log in to download it:\n\n"
                         . "  {$link}\n\n"
                         . "Congratulations!\n\n"
                         . "— {$siteName}";

                sendEmail($student['email'], $subject, nl2br(htmlspecialchars($body)));
            }
        } catch (Exception $e) {
            error_log('notifyApplicationApproved (email) failed: ' . $e->getMessage());
        }

        return $inserted;
    }
}

/**
 * Fires when an employer rejects an application.
 * Notifies the student with the reason.
 *
 * @param int    $applicationId
 * @param int    $studentUserId       the student's users.user_id (NOT student_id)
 * @param string $companyName
 * @param string $opportunityTitle
 * @param string $reason              optional free-text reason
 */
if (!function_exists('notifyApplicationRejected')) {
    function notifyApplicationRejected($applicationId, $studentUserId, $companyName, $opportunityTitle, $reason = '') {
        $applicationId = (int)$applicationId;

        if (empty($studentUserId) || empty($companyName) || empty($opportunityTitle)) {
            error_log("notifyApplicationRejected: missing required arguments");
            return false;
        }

        $message = "Your application for \"{$opportunityTitle}\" at {$companyName} was not successful.";
        if (!empty($reason)) {
            $message .= " Reason: {$reason}";
        }

        $link = BASE_URL . '/student/my_applications.php';

        // 1. In-app notification
        $inserted = false;
        try {
            $inserted = createNotification($studentUserId, $message, $link, 'error');
        } catch (Exception $e) {
            error_log('notifyApplicationRejected (notification row) failed: ' . $e->getMessage());
        }

        // 2. Email (best-effort)
        try {
            $student = dbFetchOne(
                "SELECT email, full_name FROM students WHERE user_id = ?",
                [$studentUserId]
            );

            if ($student && !empty($student['email']) && function_exists('sendEmail')) {
                $siteName = function_exists('getSiteName') ? getSiteName() : DEFAULT_SITE_NAME;

                $subject = 'Update on your application — ' . $opportunityTitle;

                $body = "Dear " . ($student['full_name'] ?: 'Student') . ",\n\n"
                      . "Thank you for applying for the position of {$opportunityTitle} at {$companyName}.\n\n"
                      . "After careful review, we regret to inform you that your application was not successful at this time.\n\n";

                if (!empty($reason)) {
                    $body .= "Feedback from the employer:\n  " . $reason . "\n\n";
                }

                $body .= "We encourage you to keep exploring other opportunities on your dashboard.\n\n"
                       . "— {$siteName}";

                sendEmail($student['email'], $subject, nl2br(htmlspecialchars($body)));
            }
        } catch (Exception $e) {
            error_log('notifyApplicationRejected (email) failed: ' . $e->getMessage());
        }

        return $inserted;
    }
}

// ============================================
// SUPERVISOR NOTIFICATION FUNCTIONS  ← NEW
// ============================================

/**
 * Fires when an administrator assigns a university supervisor to an internship.
 * Notifies the supervisor.
 *
 * @param int    $supervisorUserId    the supervisor's users.user_id (NOT supervisor_id)
 * @param string $studentName
 * @param string $companyName
 * @param string $periodStart         optional — first supervision start date (Y-m-d)
 * @param string $periodEnd           optional — first supervision expected end date (Y-m-d)
 */
if (!function_exists('notifySupervisorAssigned')) {
    function notifySupervisorAssigned($supervisorUserId, $studentName, $companyName, $periodStart = null, $periodEnd = null) {
        if (empty($supervisorUserId) || empty($studentName) || empty($companyName)) {
            error_log('notifySupervisorAssigned: missing required arguments');
            return false;
        }

        $message = "You have been assigned to supervise {$studentName}'s internship at {$companyName}.";

        if (!empty($periodStart) && !empty($periodEnd)) {
            $start = function_exists('formatDate') ? formatDate($periodStart, 'd M Y') : $periodStart;
            $end   = function_exists('formatDate') ? formatDate($periodEnd,   'd M Y') : $periodEnd;
            $message .= " First supervision: {$start} – {$end}.";
        }

        $link = BASE_URL . '/supervisor/dashboard.php';

        try {
            return createNotification($supervisorUserId, $message, $link, 'info');
        } catch (Exception $e) {
            error_log('notifySupervisorAssigned failed: ' . $e->getMessage());
            return false;
        }
    }
}

if (!function_exists('notifyStudentSupervisorAssigned')) {
    function notifyStudentSupervisorAssigned(
        $studentUserId,
        $studentEmail,
        $studentName,
        $supervisorName,
        $supervisorPhone,
        $supervisorEmail,
        $internshipTitle,
        $companyName
    ) {
        $delivery = [
            'dashboard' => false,
            'email_queued' => false,
        ];
        $supervisorName = trim((string)$supervisorName) ?: 'Supervisor';
        $supervisorPhone = trim((string)$supervisorPhone) ?: 'Not provided';
        $supervisorEmail = trim((string)$supervisorEmail) ?: 'Not provided';
        $dashboardPrefix = 'Supervisor: ';
        $dashboardSuffix = '; phone: ' . $supervisorPhone . '; email: ' . $supervisorEmail;
        $availableNameLength = max(
            0,
            255 - mb_strlen($dashboardPrefix . $dashboardSuffix, 'UTF-8')
        );
        $dashboardSupervisorName = $supervisorName;
        if (mb_strlen($dashboardSupervisorName, 'UTF-8') > $availableNameLength) {
            if ($availableNameLength > 3) {
                $dashboardSupervisorName = mb_substr(
                    $dashboardSupervisorName,
                    0,
                    $availableNameLength - 3,
                    'UTF-8'
                ) . '...';
            } else {
                $dashboardSupervisorName = mb_substr(
                    $dashboardSupervisorName,
                    0,
                    $availableNameLength,
                    'UTF-8'
                );
            }
        }
        $dashboardMessage = $dashboardPrefix . $dashboardSupervisorName . $dashboardSuffix;
        $dashboardUrl = BASE_URL . '/student/dashboard.php';

        if ((int)$studentUserId <= 0) {
            error_log('Supervisor assignment dashboard notification failed: invalid student user ID.');
        } else {
            try {
                $delivery['dashboard'] = (bool)createNotification(
                    (int)$studentUserId,
                    $dashboardMessage,
                    $dashboardUrl
                );
                if (!$delivery['dashboard']) {
                    error_log('Supervisor assignment dashboard notification failed for student user #' . (int)$studentUserId . '.');
                }
            } catch (Throwable $error) {
                error_log(
                    'Supervisor assignment dashboard notification failed for student user #' .
                    (int)$studentUserId . ': ' . $error->getMessage()
                );
            }
        }

        if (!filter_var($studentEmail, FILTER_VALIDATE_EMAIL)) {
            error_log('Supervisor assignment email not queued: invalid student email for user #' . (int)$studentUserId . '.');
            return $delivery;
        }

        require_once __DIR__ . '/email_queue.php';

        $recipientName = trim((string)$studentName) ?: 'Student';
        $safeRecipientName = htmlspecialchars($recipientName, ENT_QUOTES, 'UTF-8');
        $safeSupervisorName = htmlspecialchars($supervisorName, ENT_QUOTES, 'UTF-8');
        $safeSupervisorPhone = htmlspecialchars($supervisorPhone, ENT_QUOTES, 'UTF-8');
        $safeSupervisorEmail = htmlspecialchars($supervisorEmail, ENT_QUOTES, 'UTF-8');
        $safeInternshipTitle = htmlspecialchars((string)$internshipTitle, ENT_QUOTES, 'UTF-8');
        $safeCompanyName = htmlspecialchars((string)$companyName, ENT_QUOTES, 'UTF-8');
        $safeDashboardUrl = htmlspecialchars($dashboardUrl, ENT_QUOTES, 'UTF-8');
        $emailBody = '<p>Hello ' . $safeRecipientName . ',</p>' .
            '<p>A university supervisor has been assigned to your internship ' .
            '<strong>' . $safeInternshipTitle . '</strong> at <strong>' . $safeCompanyName . '</strong>.</p>' .
            '<p><strong>Supervisor:</strong> ' . $safeSupervisorName . '<br>' .
            '<strong>Contact:</strong> ' . $safeSupervisorPhone . '<br>' .
            '<strong>Email:</strong> ' . $safeSupervisorEmail . '</p>' .
            '<p><a href="' . $safeDashboardUrl . '">View your dashboard</a></p>';
        $altBody = 'Hello ' . $recipientName . ",\n\nA university supervisor has been assigned to your internship " .
            $internshipTitle . ' at ' . $companyName . ".\n" .
            'Supervisor: ' . $supervisorName . "\n" .
            'Contact: ' . $supervisorPhone . "\n" .
            'Email: ' . $supervisorEmail . "\n\n" .
            'View your dashboard: ' . $dashboardUrl;

        try {
            $delivery['email_queued'] = queueEmail(
                $studentEmail,
                'Your internship supervisor has been assigned',
                $emailBody,
                $altBody
            ) > 0;
            if (!$delivery['email_queued']) {
                error_log('Supervisor assignment email could not be queued for student user #' . (int)$studentUserId . '.');
            }
        } catch (Throwable $error) {
            error_log(
                'Supervisor assignment email could not be queued for student user #' .
                (int)$studentUserId . ': ' . $error->getMessage()
            );
        }

        return $delivery;
    }
}

/**
 * Fires when an administrator reopens a supervision period the supervisor
 * had previously confirmed. Notifies the supervisor so they know it needs
 * action again.
 *
 * @param int    $supervisorUserId    the supervisor's users.user_id (NOT supervisor_id)
 * @param string $studentName
 * @param string $periodLabel         e.g. "First Supervision"
 */
if (!function_exists('notifySupervisorReopened')) {
    function notifySupervisorReopened($supervisorUserId, $studentName, $periodLabel) {
        if (empty($supervisorUserId) || empty($studentName) || empty($periodLabel)) {
            error_log('notifySupervisorReopened: missing required arguments');
            return false;
        }

        $message = "The {$periodLabel} for {$studentName} was reopened by an administrator. "
                 . "Please review and confirm it again from your dashboard.";

        $link = BASE_URL . '/supervisor/dashboard.php';

        try {
            return createNotification($supervisorUserId, $message, $link, 'warning');
        } catch (Exception $e) {
            error_log('notifySupervisorReopened failed: ' . $e->getMessage());
            return false;
        }
    }
}

if (!function_exists('notifySupervisionConfirmed')) {
    function notifySupervisionConfirmed($adminUserId, $supervisorName, $studentName, $periodLabel) {
        if (empty($adminUserId) || empty($supervisorName) || empty($studentName) || empty($periodLabel)) {
            error_log('notifySupervisionConfirmed: missing required arguments');
            return false;
        }

        $message = "{$supervisorName} confirmed {$periodLabel} for {$studentName}.";
        $link = BASE_URL . '/admin/supervisors/list_assignments.php';

        try {
            return createNotification($adminUserId, $message, $link, 'success');
        } catch (Throwable $error) {
            error_log('notifySupervisionConfirmed failed: ' . $error->getMessage());
            return false;
        }
    }
}

// ============================================
// EMAIL WRAPPERS (only if mailer.php loaded)
// ============================================

if (!function_exists('sendEvaluationSubmittedNotification') && function_exists('sendTemplateEmail')) {
    function sendEvaluationSubmittedNotification($toEmail, $toName, $employerName, $evaluationId) {
        $subject = 'New Evaluation Submitted - ' . getSiteName();
        $data = [
            'site_name'       => getSiteName(),
            'name'            => $toName,
            'employer_name'   => $employerName,
            'evaluation_link' => BASE_URL . '/admin/evaluations/view_evaluation.php?id=' . $evaluationId,
            'status'          => 'pending'
        ];
        return sendTemplateEmail('evaluation_notification_admin', $data, $toEmail, $subject);
    }
}

if (!function_exists('sendEvaluationPendingEmail') && function_exists('sendTemplateEmail')) {
    function sendEvaluationPendingEmail($toEmail, $toName, $employerName) {
        $subject = 'Evaluation Received - Under Review - ' . getSiteName();
        $data = [
            'site_name'     => getSiteName(),
            'name'          => $toName,
            'employer_name' => $employerName,
            'status'        => 'pending'
        ];
        return sendTemplateEmail('evaluation_notification', $data, $toEmail, $subject);
    }
}

if (!function_exists('sendEvaluationApprovedEmail') && function_exists('sendTemplateEmail')) {
    function sendEvaluationApprovedEmail($toEmail, $toName, $employerName, $evaluationId) {
        $subject = 'Your Evaluation Has Been Approved - ' . getSiteName();
        $data = [
            'site_name'       => getSiteName(),
            'name'            => $toName,
            'employer_name'   => $employerName,
            'evaluation_link' => BASE_URL . '/student/my_evaluation.php?id=' . $evaluationId,
            'status'          => 'approved'
        ];
        return sendTemplateEmail('evaluation_notification', $data, $toEmail, $subject);
    }
}

if (!function_exists('sendReportSubmittedNotification') && function_exists('sendTemplateEmail')) {
    function sendReportSubmittedNotification($toEmail, $toName, $studentName, $reportTitle, $reportId) {
        $subject = 'New Internship Report Submitted - ' . getSiteName();
        $data = [
            'site_name'    => getSiteName(),
            'name'         => $toName,
            'student_name' => $studentName,
            'report_title' => $reportTitle,
            'report_link'  => BASE_URL . '/admin/reports/view_report.php?id=' . $reportId
        ];
        return sendTemplateEmail('report_notification', $data, $toEmail, $subject);
    }
}

if (!function_exists('sendInternshipAssignedEmail') && function_exists('sendTemplateEmail')) {
    function sendInternshipAssignedEmail($toEmail, $toName, $companyName, $title, $startDate) {
        $subject = 'Internship Assignment - ' . getSiteName();
        $data = [
            'site_name'        => getSiteName(),
            'name'             => $toName,
            'company_name'     => $companyName,
            'internship_title' => $title,
            'start_date'       => formatDate($startDate),
            'dashboard_link'   => BASE_URL . '/student/dashboard.php'
        ];
        return sendTemplateEmail('internship_assigned', $data, $toEmail, $subject);
    }
}

// ============================================
// END OF NOTIFY
// ============================================