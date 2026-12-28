<?php
// admin/supervisors/auto_assign_supervisors.php
// Distribute active internships without supervisors across active supervisors.

$pageTitle = 'Automatic Supervisor Assignment';
$pageSubtitle = 'Balance eligible internships across available supervisors';

define('REQUIRE_LOGIN', true);
define('REQUIRE_ADMIN', true);

require_once dirname(__DIR__, 2) . '/config/config.php';
require_once dirname(__DIR__, 2) . '/config/database.php';
require_once dirname(__DIR__, 2) . '/includes/functions.php';
require_once dirname(__DIR__, 2) . '/includes/auth_check.php';
require_once dirname(__DIR__, 2) . '/includes/audit_log.php';
require_once dirname(__DIR__, 2) . '/includes/notify.php';

$facultyScope = getFacultyScope();
$facultyCondition = $facultyScope !== null ? ' AND s.faculty_id = ?' : '';
$facultyParams = $facultyScope !== null ? [(int)$facultyScope] : [];
$supervisorFacultyCondition = $facultyScope !== null ? ' AND us.faculty_id = ?' : '';
$supervisorFacultyParams = $facultyScope !== null ? [(int)$facultyScope] : [];
if ($facultyScope !== null) {
    $pageSubtitle = 'Assign unassigned internships to active supervisors in your faculty';
}

$eligibleCount = (int)(dbFetchValue(
    "SELECT COUNT(*)
     FROM internships i
     JOIN students s ON s.student_id = i.student_id
     JOIN users student_user ON student_user.user_id = s.user_id
     WHERE i.is_deleted = 0
       AND i.status IN ('pending', 'in_progress')
       AND student_user.status = 'active'
       AND student_user.is_deleted = 0
       AND i.start_date IS NOT NULL AND i.start_date <> ''
       AND i.end_date IS NOT NULL AND i.end_date <> ''
       AND NOT EXISTS (
           SELECT 1 FROM supervisor_assignments sa
           WHERE sa.internship_id = i.internship_id AND sa.status = 'active'
       )" . $facultyCondition,
    $facultyParams
) ?: 0);

$activeSupervisorCount = (int)(dbFetchValue(
    "SELECT COUNT(*)
     FROM university_supervisors us
     JOIN users supervisor_user ON supervisor_user.user_id = us.user_id
     WHERE us.status = 'active'
       AND supervisor_user.status = 'active'
       AND supervisor_user.is_deleted = 0" . $supervisorFacultyCondition,
    $supervisorFacultyParams
) ?: 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validateCsrf()) {
        redirect(BASE_URL . '/admin/supervisors/auto_assign_supervisors.php');
        exit;
    }

    $assignedCount = 0;
    $unmatchedCount = 0;
    $lastSavedAssignmentId = null;
    $notifications = [];
    $transactionStarted = false;

    try {
        dbBeginTransaction();
        $transactionStarted = true;

        $internships = dbFetchAll(
            "SELECT i.internship_id, i.title, i.start_date, i.end_date,
                    i.academic_year, s.user_id AS student_user_id,
                    student_user.email AS student_email, s.full_name AS student_name,
                    s.faculty_id AS student_faculty_id, e.company_name
             FROM internships i
             JOIN students s ON s.student_id = i.student_id
             JOIN users student_user ON student_user.user_id = s.user_id
             JOIN employers e ON e.employer_id = i.employer_id
             WHERE i.is_deleted = 0
               AND i.status IN ('pending', 'in_progress')
               AND student_user.status = 'active'
               AND student_user.is_deleted = 0
               AND i.start_date IS NOT NULL AND i.start_date <> ''
               AND i.end_date IS NOT NULL AND i.end_date <> ''
               AND NOT EXISTS (
                   SELECT 1 FROM supervisor_assignments sa
                   WHERE sa.internship_id = i.internship_id AND sa.status = 'active'
               )" . $facultyCondition . "
             ORDER BY i.internship_id
             FOR UPDATE",
            $facultyParams
        );

        $supervisors = dbFetchAll(
            "SELECT us.supervisor_id, us.user_id, us.faculty_id,
                    us.full_name, us.title, us.phone, us.email
             FROM university_supervisors us
             JOIN users supervisor_user ON supervisor_user.user_id = us.user_id
             WHERE us.status = 'active'
               AND supervisor_user.status = 'active'
               AND supervisor_user.is_deleted = 0
               " . $supervisorFacultyCondition . "
             ORDER BY us.supervisor_id",
            $supervisorFacultyParams
        );

        if (!$internships) {
            dbRollback();
            setFlash('warning', 'There are no eligible unassigned internships to process.');
            redirect(BASE_URL . '/admin/supervisors/list_assignments.php');
            exit;
        }

        if (!$supervisors) {
            dbRollback();
            setFlash(
                'error',
                $facultyScope !== null
                    ? 'No active supervisors are available in your faculty. Activate or add one first.'
                    : 'No active supervisors are available. Activate or add a supervisor first.'
            );
            redirect(BASE_URL . '/admin/supervisors/list_assignments.php');
            exit;
        }

        $supervisorLoads = [];
        foreach ($supervisors as $supervisor) {
            $supervisorLoads[(int)$supervisor['supervisor_id']] = 0;
        }
        $loadRows = dbFetchAll(
            "SELECT supervisor_id, COUNT(*) AS assignment_count
             FROM supervisor_assignments
             WHERE status = 'active'
             GROUP BY supervisor_id"
        );
        foreach ($loadRows as $loadRow) {
            $supervisorId = (int)$loadRow['supervisor_id'];
            if (array_key_exists($supervisorId, $supervisorLoads)) {
                $supervisorLoads[$supervisorId] = (int)$loadRow['assignment_count'];
            }
        }

        $internshipIds = array_map(
            static function ($internship) {
                return (int)$internship['internship_id'];
            },
            $internships
        );
        $placeholders = implode(',', array_fill(0, count($internshipIds), '?'));
        $historicalRows = dbFetchAll(
            "SELECT internship_id, supervisor_id
             FROM supervisor_assignments
             WHERE status <> 'active' AND internship_id IN ({$placeholders})",
            $internshipIds
        );
        $historicalPairs = [];
        foreach ($historicalRows as $historicalRow) {
            $historicalPairs[(int)$historicalRow['internship_id']][(int)$historicalRow['supervisor_id']] = true;
        }

        shuffle($internships);

        foreach ($internships as $internship) {
            $studentFacultyId = (int)($internship['student_faculty_id'] ?? 0);
            $facultyMatchedSupervisors = [];
            foreach ($supervisors as $supervisor) {
                $supervisorFacultyId = (int)($supervisor['faculty_id'] ?? 0);
                if ($facultyScope !== null) {
                    if ($supervisorFacultyId === (int)$facultyScope && $studentFacultyId === (int)$facultyScope) {
                        $facultyMatchedSupervisors[] = $supervisor;
                    }
                } elseif ($studentFacultyId === 0 || $supervisorFacultyId === 0 || $studentFacultyId === $supervisorFacultyId) {
                    $facultyMatchedSupervisors[] = $supervisor;
                }
            }

            $availableSupervisors = array_values(array_filter(
                $facultyMatchedSupervisors,
                static function ($supervisor) use ($historicalPairs, $internship) {
                    return empty($historicalPairs[(int)$internship['internship_id']][(int)$supervisor['supervisor_id']]);
                }
            ));

            if (!$availableSupervisors) {
                $unmatchedCount++;
                continue;
            }

            $minimumLoad = null;
            $leastLoadedSupervisors = [];
            foreach ($availableSupervisors as $supervisor) {
                $supervisorId = (int)$supervisor['supervisor_id'];
                $load = $supervisorLoads[$supervisorId];
                if ($minimumLoad === null || $load < $minimumLoad) {
                    $minimumLoad = $load;
                    $leastLoadedSupervisors = [$supervisor];
                } elseif ($load === $minimumLoad) {
                    $leastLoadedSupervisors[] = $supervisor;
                }
            }

            $selectedSupervisor = $leastLoadedSupervisors[random_int(0, count($leastLoadedSupervisors) - 1)];
            $selectedSupervisorId = (int)$selectedSupervisor['supervisor_id'];
            $savedAssignmentId = dbInsert('supervisor_assignments', [
                'supervisor_id' => $selectedSupervisorId,
                'internship_id' => (int)$internship['internship_id'],
                'assigned_by' => (int)$_SESSION['user_id'],
                'assigned_at' => date('Y-m-d H:i:s'),
                'status' => 'active',
                'notes' => 'Automatically assigned by admin.',
            ]);

            if (!$savedAssignmentId) {
                throw new RuntimeException('Failed to save a supervisor assignment.');
            }
            $lastSavedAssignmentId = (int)$savedAssignmentId;

            dbInsert('supervision_periods', [
                'assignment_id' => $savedAssignmentId,
                'period_number' => 1,
                'period_label' => 'First Supervision',
                'start_date' => $internship['start_date'],
                'expected_end_date' => $internship['end_date'],
                'status' => 'pending',
                'created_at' => date('Y-m-d H:i:s'),
            ]);

            logAction(
                (int)$_SESSION['user_id'],
                'assigned_supervisor',
                'supervisor_assignment',
                $savedAssignmentId,
                "Automatically assigned supervisor #{$selectedSupervisorId} to internship #{$internship['internship_id']}"
            );

            $supervisorLoads[$selectedSupervisorId]++;
            $assignedCount++;
            $notifications[] = [
                'user_id' => (int)$selectedSupervisor['user_id'],
                'supervisor_name' => $selectedSupervisor['full_name'],
                'supervisor_phone' => $selectedSupervisor['phone'],
                'supervisor_email' => $selectedSupervisor['email'],
                'student_user_id' => (int)$internship['student_user_id'],
                'student_email' => $internship['student_email'],
                'student_name' => $internship['student_name'],
                'internship_title' => $internship['title'],
                'company_name' => $internship['company_name'],
                'start_date' => $internship['start_date'],
                'end_date' => $internship['end_date'],
            ];
        }

        if ($lastSavedAssignmentId !== null) {
            logAction(
                (int)$_SESSION['user_id'],
                'automatically_assigned_supervisors',
                'supervisor_assignment',
                $lastSavedAssignmentId,
                "Created {$assignedCount} supervisor assignments; {$unmatchedCount} internships could not be matched."
            );
        }

        dbCommit();
        $transactionStarted = false;

        $studentDashboardNotificationFailures = 0;
        $studentEmailQueueFailures = 0;
        foreach ($notifications as $notification) {
            try {
                notifySupervisorAssigned(
                    $notification['user_id'],
                    $notification['student_name'],
                    $notification['company_name'],
                    $notification['start_date'],
                    $notification['end_date']
                );
            } catch (Throwable $e) {
                error_log('Automatic supervisor assignment notification failed: ' . $e->getMessage());
            }

            $delivery = notifyStudentSupervisorAssigned(
                $notification['student_user_id'],
                (string)$notification['student_email'],
                $notification['student_name'],
                $notification['supervisor_name'],
                (string)($notification['supervisor_phone'] ?? ''),
                $notification['supervisor_email'],
                $notification['internship_title'],
                $notification['company_name']
            );
            if (!$delivery['dashboard']) {
                $studentDashboardNotificationFailures++;
            }
            if (!$delivery['email_queued']) {
                $studentEmailQueueFailures++;
            }
        }

        if ($assignedCount > 0) {
            $message = "Automatically assigned supervisors to {$assignedCount} internship" . ($assignedCount === 1 ? '' : 's') . '.';
            if ($unmatchedCount > 0) {
                $message .= " {$unmatchedCount} internship" . ($unmatchedCount === 1 ? ' was' : 's were') . ' left unassigned because no eligible supervisor was available.';
            }
            if ($studentDashboardNotificationFailures > 0) {
                $message .= " {$studentDashboardNotificationFailures} student dashboard notification" .
                    ($studentDashboardNotificationFailures === 1 ? ' could' : 's could') . ' not be saved.';
            }
            if ($studentEmailQueueFailures > 0) {
                $message .= " {$studentEmailQueueFailures} student email" .
                    ($studentEmailQueueFailures === 1 ? ' could' : 's could') . ' not be queued.';
            }
            setFlash(
                $studentDashboardNotificationFailures > 0 || $studentEmailQueueFailures > 0 ? 'warning' : 'success',
                $message
            );
        } else {
            setFlash('warning', 'No assignments were created. No eligible supervisor was available for the unassigned internships.');
        }
    } catch (Throwable $e) {
        if ($transactionStarted) {
            dbRollback();
        }
        error_log('Automatic supervisor assignment failed: ' . $e->getMessage());
        setFlash('error', 'Automatic assignment failed; no changes were saved. Please try again or assign the internships manually.');
    }

    redirect(BASE_URL . '/admin/supervisors/list_assignments.php');
    exit;
}

require_once dirname(__DIR__, 2) . '/includes/header.php';
?>

<div class="auto-assign-page">
    <div class="page-header-actions">
        <a href="<?php echo BASE_URL; ?>/admin/supervisors/list_assignments.php" class="btn btn-secondary">Back to Assignments</a>
    </div>

    <section class="card">
        <div class="card-header">
            <h2 class="card-title">Automatically Assign Supervisors</h2>
        </div>
        <div class="card-body">
            <p class="intro">
                The system will randomly order eligible internships<?php echo $facultyScope !== null ? ' in your faculty' : ''; ?>,
                then assign each to an active supervisor with the fewest active assignments.
            </p>
            <ul class="allocation-rules">
                <li>Only active students with pending or in-progress internships and no active supervisor assignment are included.</li>
                <li>Completed internships and existing assignments are left unchanged.</li>
                <?php if ($facultyScope !== null): ?>
                    <li>Only active supervisors belonging to your faculty are eligible.</li>
                <?php else: ?>
                    <li>When both the student and supervisor have a faculty, they must match. If either faculty is unspecified, any active supervisor may be selected.</li>
                <?php endif; ?>
                <li>Internships are distributed to balance each supervisor’s total active workload.</li>
                <li>A first supervision period is created using the internship start and end dates.</li>
                <li>You can change a supervisor later by editing the assignment in the assignments list.</li>
            </ul>

            <div class="allocation-counts">
                <div><strong><?php echo $eligibleCount; ?></strong><span>Eligible internships</span></div>
                <div><strong><?php echo $activeSupervisorCount; ?></strong><span><?php echo $facultyScope !== null ? 'Active supervisors in your faculty' : 'Active supervisors'; ?></span></div>
            </div>

            <?php if ($eligibleCount === 0): ?>
                <div class="notice">There are no unassigned pending or in-progress internships available to assign.</div>
            <?php elseif ($activeSupervisorCount === 0): ?>
                <div class="notice error"><?php echo $facultyScope !== null
                    ? 'There are no active supervisors in your faculty. Activate or add one before continuing.'
                    : 'There are no active supervisors available. Activate or add a supervisor before continuing.'; ?></div>
            <?php else: ?>
                <form method="POST" action="">
                    <?php echo csrfField(); ?>
                    <button type="submit" class="btn btn-primary"
                            onclick="return confirm('Automatically assign supervisors to all eligible unassigned internships? Existing assignments will not be changed.');">
                        Assign Supervisors Automatically
                    </button>
                </form>
            <?php endif; ?>
        </div>
    </section>
</div>

<style>
    .auto-assign-page { max-width: 900px; margin: 0 auto; }
    .page-header-actions { display: flex; justify-content: flex-end; margin-bottom: 16px; }
    .intro { margin-top: 0; color: var(--secondary-text); line-height: 1.6; }
    .allocation-rules { padding-left: 22px; color: var(--primary-text); line-height: 1.8; }
    .allocation-counts { display: flex; gap: 16px; margin: 24px 0; flex-wrap: wrap; }
    .allocation-counts > div { min-width: 180px; padding: 18px 22px; border: 1px solid var(--border-color); border-radius: 10px; }
    .allocation-counts strong, .allocation-counts span { display: block; }
    .allocation-counts strong { font-size: 26px; color: var(--accent-color); }
    .allocation-counts span { margin-top: 4px; color: var(--secondary-text); font-size: 13px; }
    .notice { padding: 14px 16px; margin-bottom: 16px; border-radius: 8px; background: var(--page-bg); color: var(--secondary-text); }
    .notice.error { background: #FDF0ED; color: #8A4A3A; }
    .btn { display: inline-flex; padding: 11px 18px; border-radius: 8px; font-weight: 600; text-decoration: none; border: 1px solid transparent; cursor: pointer; }
    .btn-primary { background: var(--accent-color); color: #fff; border-color: var(--accent-color); }
    .btn-secondary { background: var(--page-bg); color: var(--primary-text); border-color: var(--border-color); }
</style>

<?php require_once dirname(__DIR__, 2) . '/includes/footer.php'; ?>
