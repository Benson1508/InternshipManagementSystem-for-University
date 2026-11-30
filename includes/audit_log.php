<?php
// includes/audit_log.php - Audit logging functions

// Prevent direct access
if (!defined('BASE_PATH')) {
    require_once dirname(__DIR__) . '/config/config.php';
}

// ============================================
// LOG ACTION
// Wrapped in function_exists so it never clashes with the version
// already defined in includes/functions.php
// ============================================
if (!function_exists('logAction')) {
    function logAction($actorId, $action, $entityType, $entityId, $details = null) {
        try {
            if (empty($actorId) || empty($action) || empty($entityType) || empty($entityId)) {
                error_log("Audit log: Missing required fields. actorId: $actorId, action: $action, entityType: $entityType, entityId: $entityId");
                return false;
            }

            $actor = dbFetchOne("SELECT user_id FROM users WHERE user_id = ? AND is_deleted = 0", [$actorId]);
            if (!$actor) {
                error_log("Audit log: Actor ID $actorId does not exist or is deleted");
                return false;
            }

            $logData = [
                'actor_id'    => $actorId,
                'action'      => $action,
                'entity_type' => $entityType,
                'entity_id'   => $entityId,
                'created_at'  => date('Y-m-d H:i:s')
            ];

            if ($details !== null) {
                $logData['details'] = (is_array($details) || is_object($details))
                    ? json_encode($details)
                    : $details;
            }

            $logId = dbInsert('audit_logs', $logData);

            if ($logId) {
                $criticalActions = [
                    'created_user', 'deleted_user', 'changed_password',
                    'approved_evaluation', 'rejected_evaluation',
                    'promoted_to_admin', 'demoted_from_admin'
                ];
                if (in_array($action, $criticalActions)) {
                    error_log("AUDIT: [$action] User $actorId on $entityType:$entityId - " . ($details ?? ''));
                }
            }

            return $logId;

        } catch (Exception $e) {
            error_log("Audit log error: " . $e->getMessage());
            return false;
        }
    }
}

// ============================================
// GET AUDIT LOGS FOR ENTITY
// ============================================
if (!function_exists('getAuditLogsForEntity')) {
    function getAuditLogsForEntity($entityType, $entityId, $limit = 50, $offset = 0) {
        try {
            $logs = dbFetchAll(
                "SELECT al.*, u.email as actor_email, u.role as actor_role
                 FROM audit_logs al
                 LEFT JOIN users u ON al.actor_id = u.user_id
                 WHERE al.entity_type = ? AND al.entity_id = ?
                 ORDER BY al.created_at DESC
                 LIMIT ? OFFSET ?",
                [$entityType, $entityId, $limit, $offset]
            );

            foreach ($logs as &$log) {
                if (!empty($log['details'])) {
                    $decoded = json_decode($log['details'], true);
                    if ($decoded !== null) {
                        $log['details'] = $decoded;
                    }
                }
            }

            return $logs;

        } catch (Exception $e) {
            error_log("Error fetching audit logs: " . $e->getMessage());
            return [];
        }
    }
}

// ============================================
// GET AUDIT LOGS FOR USER
// ============================================
if (!function_exists('getAuditLogsForUser')) {
    function getAuditLogsForUser($userId, $limit = 50, $offset = 0) {
        try {
            return dbFetchAll(
                "SELECT al.*, u.email as actor_email, u.role as actor_role
                 FROM audit_logs al
                 LEFT JOIN users u ON al.actor_id = u.user_id
                 WHERE al.actor_id = ?
                 ORDER BY al.created_at DESC
                 LIMIT ? OFFSET ?",
                [$userId, $limit, $offset]
            );
        } catch (Exception $e) {
            error_log("Error fetching user audit logs: " . $e->getMessage());
            return [];
        }
    }
}

// ============================================
// GET AUDIT LOGS (with filters)
// ============================================
if (!function_exists('getAuditLogs')) {
    function getAuditLogs($filters = [], $limit = 100, $offset = 0) {
        try {
            $whereConditions = [];
            $params = [];

            if (!empty($filters['action'])) {
                $whereConditions[] = "al.action = ?";
                $params[] = $filters['action'];
            }
            if (!empty($filters['entity_type'])) {
                $whereConditions[] = "al.entity_type = ?";
                $params[] = $filters['entity_type'];
            }
            if (!empty($filters['entity_id'])) {
                $whereConditions[] = "al.entity_id = ?";
                $params[] = $filters['entity_id'];
            }
            if (!empty($filters['actor_id'])) {
                $whereConditions[] = "al.actor_id = ?";
                $params[] = $filters['actor_id'];
            }
            if (!empty($filters['from_date'])) {
                $whereConditions[] = "al.created_at >= ?";
                $params[] = $filters['from_date'];
            }
            if (!empty($filters['to_date'])) {
                $whereConditions[] = "al.created_at <= ?";
                $params[] = $filters['to_date'] . ' 23:59:59';
            }

            $whereSql = empty($whereConditions) ? '' : 'WHERE ' . implode(' AND ', $whereConditions);

            $logs = dbFetchAll(
                "SELECT al.*, u.email as actor_email, u.role as actor_role
                 FROM audit_logs al
                 LEFT JOIN users u ON al.actor_id = u.user_id
                 $whereSql
                 ORDER BY al.created_at DESC
                 LIMIT ? OFFSET ?",
                array_merge($params, [$limit, $offset])
            );

            foreach ($logs as &$log) {
                if (!empty($log['details'])) {
                    $decoded = json_decode($log['details'], true);
                    if ($decoded !== null) {
                        $log['details'] = $decoded;
                    }
                }
            }

            return $logs;

        } catch (Exception $e) {
            error_log("Error fetching filtered audit logs: " . $e->getMessage());
            return [];
        }
    }
}

// ============================================
// COUNT AUDIT LOGS
// ============================================
if (!function_exists('countAuditLogs')) {
    function countAuditLogs($filters = []) {
        try {
            $whereConditions = [];
            $params = [];

            if (!empty($filters['action'])) {
                $whereConditions[] = "al.action = ?";
                $params[] = $filters['action'];
            }
            if (!empty($filters['entity_type'])) {
                $whereConditions[] = "al.entity_type = ?";
                $params[] = $filters['entity_type'];
            }
            if (!empty($filters['entity_id'])) {
                $whereConditions[] = "al.entity_id = ?";
                $params[] = $filters['entity_id'];
            }
            if (!empty($filters['actor_id'])) {
                $whereConditions[] = "al.actor_id = ?";
                $params[] = $filters['actor_id'];
            }
            if (!empty($filters['from_date'])) {
                $whereConditions[] = "al.created_at >= ?";
                $params[] = $filters['from_date'];
            }
            if (!empty($filters['to_date'])) {
                $whereConditions[] = "al.created_at <= ?";
                $params[] = $filters['to_date'] . ' 23:59:59';
            }

            $whereSql = empty($whereConditions) ? '' : 'WHERE ' . implode(' AND ', $whereConditions);

            return dbFetchValue(
                "SELECT COUNT(*) FROM audit_logs al $whereSql",
                $params
            ) ?: 0;

        } catch (Exception $e) {
            error_log("Error counting audit logs: " . $e->getMessage());
            return 0;
        }
    }
}

// ============================================
// GET RECENT AUDIT LOGS (for dashboard)
// ============================================
if (!function_exists('getRecentAuditLogs')) {
    function getRecentAuditLogs($limit = 10) {
        try {
            $logs = dbFetchAll(
                "SELECT al.*, u.email as actor_email, u.role as actor_role
                 FROM audit_logs al
                 LEFT JOIN users u ON al.actor_id = u.user_id
                 ORDER BY al.created_at DESC
                 LIMIT ?",
                [$limit]
            );

            foreach ($logs as &$log) {
                if (!empty($log['details'])) {
                    $decoded = json_decode($log['details'], true);
                    if ($decoded !== null) {
                        $log['details'] = $decoded;
                    }
                }
            }

            return $logs;

        } catch (Exception $e) {
            error_log("Error fetching recent audit logs: " . $e->getMessage());
            return [];
        }
    }
}

// ============================================
// GET AUDIT LOG STATISTICS
// ============================================
if (!function_exists('getAuditLogStatistics')) {
    function getAuditLogStatistics($days = 30) {
        try {
            $stats = [];

            $stats['total'] = dbFetchValue(
                "SELECT COUNT(*) FROM audit_logs WHERE created_at >= DATE_SUB(NOW(), INTERVAL ? DAY)",
                [$days]
            ) ?: 0;

            $stats['actions'] = dbFetchAll(
                "SELECT action, COUNT(*) as count
                 FROM audit_logs
                 WHERE created_at >= DATE_SUB(NOW(), INTERVAL ? DAY)
                 GROUP BY action
                 ORDER BY count DESC",
                [$days]
            );

            $stats['entity_types'] = dbFetchAll(
                "SELECT entity_type, COUNT(*) as count
                 FROM audit_logs
                 WHERE created_at >= DATE_SUB(NOW(), INTERVAL ? DAY)
                 GROUP BY entity_type
                 ORDER BY count DESC",
                [$days]
            );

            $stats['daily'] = dbFetchAll(
                "SELECT DATE(created_at) as date, COUNT(*) as count
                 FROM audit_logs
                 WHERE created_at >= DATE_SUB(NOW(), INTERVAL ? DAY)
                 GROUP BY DATE(created_at)
                 ORDER BY date ASC",
                [$days]
            );

            $stats['top_actors'] = dbFetchAll(
                "SELECT al.actor_id, u.email, COUNT(*) as count
                 FROM audit_logs al
                 LEFT JOIN users u ON al.actor_id = u.user_id
                 WHERE al.created_at >= DATE_SUB(NOW(), INTERVAL ? DAY)
                 GROUP BY al.actor_id
                 ORDER BY count DESC
                 LIMIT 10",
                [$days]
            );

            return $stats;

        } catch (Exception $e) {
            error_log("Error getting audit log statistics: " . $e->getMessage());
            return [];
        }
    }
}

// ============================================
// CLEAN OLD AUDIT LOGS
// ============================================
if (!function_exists('cleanAuditLogs')) {
    function cleanAuditLogs($days = 90) {
        try {
            $result = dbDelete(
                'audit_logs',
                'created_at < DATE_SUB(NOW(), INTERVAL ? DAY)',
                [$days]
            );

            if ($result) {
                error_log("Audit logs older than $days days have been cleaned");
            }

            return $result;

        } catch (Exception $e) {
            error_log("Error cleaning audit logs: " . $e->getMessage());
            return 0;
        }
    }
}

// ============================================
// EXPORT AUDIT LOGS TO CSV
// ============================================
if (!function_exists('exportAuditLogsToCSV')) {
    function exportAuditLogsToCSV($filters = [], $filename = 'audit_logs.csv') {
        try {
            $logs = getAuditLogs($filters, 10000, 0);

            if (empty($logs)) {
                echo "No audit logs found to export.";
                return;
            }

            header('Content-Type: text/csv');
            header('Content-Disposition: attachment; filename="' . $filename . '"');

            $output = fopen('php://output', 'w');

            fputcsv($output, [
                'Log ID', 'Actor Email', 'Action', 'Entity Type', 'Entity ID',
                'Details', 'Created At'
            ]);

            foreach ($logs as $log) {
                $details = is_array($log['details']) ? json_encode($log['details']) : $log['details'];
                fputcsv($output, [
                    $log['log_id'],
                    $log['actor_email'] ?? 'Unknown',
                    $log['action'],
                    $log['entity_type'],
                    $log['entity_id'],
                    $details,
                    $log['created_at']
                ]);
            }

            fclose($output);
            exit;

        } catch (Exception $e) {
            error_log("Error exporting audit logs: " . $e->getMessage());
            echo "Error exporting logs.";
        }
    }
}

// ============================================
// CONVENIENCE FUNCTIONS FOR COMMON ACTIONS
// ============================================

if (!function_exists('logUserCreation')) {
    function logUserCreation($actorId, $newUserId, $role, $email) {
        return logAction($actorId, 'created_user', 'user', $newUserId,
            "Created {$role} account with email: {$email}");
    }
}

if (!function_exists('logUserDeletion')) {
    function logUserDeletion($actorId, $userId, $email) {
        return logAction($actorId, 'deleted_user', 'user', $userId,
            "Soft deleted user with email: {$email}");
    }
}

if (!function_exists('logRoleChange')) {
    function logRoleChange($actorId, $userId, $oldRole, $newRole) {
        return logAction($actorId, 'changed_role', 'user', $userId,
            "Role changed from {$oldRole} to {$newRole}");
    }
}

if (!function_exists('logAdminPromotion')) {
    function logAdminPromotion($actorId, $userId, $scope, $facultyId = null) {
        $details = "Promoted to admin with scope: {$scope}";
        if ($facultyId) {
            $details .= ", faculty_id: {$facultyId}";
        }
        return logAction($actorId, 'promoted_to_admin', 'user', $userId, $details);
    }
}

if (!function_exists('logEvaluationApproval')) {
    function logEvaluationApproval($adminId, $evaluationId, $studentId, $employerId) {
        return logAction($adminId, 'approved_evaluation', 'evaluation', $evaluationId,
            "Approved evaluation for student_id: {$studentId}, employer_id: {$employerId}");
    }
}

if (!function_exists('logEvaluationRejection')) {
    function logEvaluationRejection($adminId, $evaluationId, $reason = null) {
        $details = "Rejected evaluation";
        if ($reason) {
            $details .= " - Reason: {$reason}";
        }
        return logAction($adminId, 'rejected_evaluation', 'evaluation', $evaluationId, $details);
    }
}

if (!function_exists('logInternshipAssignment')) {
    function logInternshipAssignment($actorId, $internshipId, $studentId, $employerId) {
        return logAction($actorId, 'assigned_internship', 'internship', $internshipId,
            "Assigned student_id: {$studentId} to employer_id: {$employerId}");
    }
}

if (!function_exists('logInternshipStatusChange')) {
    function logInternshipStatusChange($actorId, $internshipId, $oldStatus, $newStatus) {
        return logAction($actorId, 'changed_internship_status', 'internship', $internshipId,
            "Status changed from {$oldStatus} to {$newStatus}");
    }
}

if (!function_exists('logPasswordChange')) {
    function logPasswordChange($actorId, $userId) {
        return logAction($actorId, 'changed_password', 'user', $userId, "Password changed");
    }
}

if (!function_exists('logSiteSettingsChange')) {
    function logSiteSettingsChange($actorId, $changedFields) {
        return logAction($actorId, 'changed_site_settings', 'site_settings', 1,
            "Changed fields: " . implode(', ', $changedFields));
    }
}

if (!function_exists('logFileUpload')) {
    function logFileUpload($actorId, $entityType, $entityId, $filename, $fileType) {
        return logAction($actorId, 'uploaded_file', $entityType, $entityId,
            "Uploaded {$fileType}: {$filename}");
    }
}

if (!function_exists('logFileDeletion')) {
    function logFileDeletion($actorId, $entityType, $entityId, $filename, $fileType) {
        return logAction($actorId, 'deleted_file', $entityType, $entityId,
            "Deleted {$fileType}: {$filename}");
    }
}

if (!function_exists('logBulkExport')) {
    function logBulkExport($actorId, $exportType, $count, $format = 'PDF') {
        return logAction($actorId, 'bulk_export', $exportType, 0,
            "Exported {$count} {$exportType} records in {$format} format");
    }
}

// ============================================
// END OF AUDIT LOG
// ============================================
?>