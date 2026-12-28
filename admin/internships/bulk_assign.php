<?php
$pageTitle = 'Schedule Internships';
$pageSubtitle = 'Schedule an open internship opportunity for eligible students in one batch';

define('REQUIRE_LOGIN', true);
define('REQUIRE_ADMIN', true);

require_once dirname(__DIR__, 2) . '/config/config.php';
require_once dirname(__DIR__, 2) . '/config/database.php';
require_once dirname(__DIR__, 2) . '/includes/functions.php';
require_once dirname(__DIR__, 2) . '/includes/auth_check.php';
require_once dirname(__DIR__, 2) . '/includes/audit_log.php';
require_once dirname(__DIR__, 2) . '/includes/notify.php';
require_once dirname(__DIR__, 2) . '/includes/internship_periods.php';

$sharedInternshipPeriod = getCurrentInternshipPeriod();

class BulkAssignmentException extends RuntimeException {}

$facultyScope = getFacultyScope();
$isMainAdmin = ($facultyScope === null);
$errors = [];
$successMessage = '';
$assignedCount = 0;
$skippedCapacity = 0;
$selectedOpportunityId = (int)($_POST['opportunity_id'] ?? $_GET['opportunity_id'] ?? 0);

$eligibleSql = "SELECT s.student_id, s.full_name, s.student_number
                FROM students s
                JOIN users u ON u.user_id = s.user_id
                WHERE u.status = 'active' AND u.is_deleted = 0
                  AND NOT EXISTS (
                      SELECT 1 FROM internships i
                      WHERE i.student_id = s.student_id
                        AND i.status IN ('pending', 'in_progress')
                        AND i.is_deleted = 0
                  )";
$eligibleParams = [];
if ($facultyScope !== null) {
    $eligibleSql .= ' AND s.faculty_id = ?';
    $eligibleParams[] = $facultyScope;
}
$eligibleSql .= ' ORDER BY s.student_id';

$eligibleCount = count(dbFetchAll($eligibleSql, $eligibleParams));

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'bulk_assign') {
    if (!validateCsrf()) {
        $errors[] = 'Security validation failed. Please refresh and try again.';
    }

    if (!$errors && $selectedOpportunityId <= 0) {
        $errors[] = 'Select an open opportunity.';
    }

    if (!$errors) {
        try {
            dbBeginTransaction();
            $opportunity = dbFetchOne(
                "SELECT opportunity_id, employer_id, title, description, slots_available,
                        academic_year, start_date, end_date, location, supervisor_name,
                        supervisor_email, status,
                        (SELECT company_name FROM employers WHERE employers.employer_id = internship_opportunities.employer_id) AS company_name
                 FROM internship_opportunities
                 WHERE opportunity_id = ? FOR UPDATE",
                [$selectedOpportunityId]
            );

            if (!$opportunity || $opportunity['status'] !== 'open') {
                throw new BulkAssignmentException('This opportunity is no longer open. Refresh and select an available opportunity.');
            }
            if ((int)$opportunity['slots_available'] <= 0) {
                throw new BulkAssignmentException('This opportunity has no remaining slots.');
            }
            if (
                empty($opportunity['start_date']) ||
                empty($opportunity['end_date']) ||
                !validateDate($opportunity['start_date']) ||
                !validateDate($opportunity['end_date']) ||
                strtotime($opportunity['end_date']) <= strtotime($opportunity['start_date']) ||
                trim((string)$opportunity['location']) === '' ||
                trim((string)$opportunity['supervisor_name']) === '' ||
                !validateEmail($opportunity['supervisor_email'])
            ) {
                throw new BulkAssignmentException('This opportunity is missing valid dates, location, or workplace supervisor details. Update the opportunity before assigning students.');
            }
            $assignmentStartDate = $sharedInternshipPeriod['start_date'] ?? $opportunity['start_date'];
            $assignmentEndDate = $sharedInternshipPeriod['end_date'] ?? $opportunity['end_date'];
            if (!validateDateNotInPast($assignmentStartDate) || !validateDateNotInPast($assignmentEndDate)) {
                throw new BulkAssignmentException('The internship period must start and end today or later. Update the internship period before assigning students.');
            }
            if ($facultyScope !== null && $eligibleCount === 0) {
                throw new BulkAssignmentException('There are no eligible students in your faculty to assign.');
            }

            $students = dbFetchAll($eligibleSql . ' FOR UPDATE', $eligibleParams);
            $capacity = (int)$opportunity['slots_available'];
            $assignedCount = min(count($students), $capacity);
            $skippedCapacity = max(0, count($students) - $capacity);

            if ($assignedCount === 0) {
                throw new BulkAssignmentException('There are no eligible active students without a pending or in-progress internship.');
            }

            $assignedStudents = [];
            foreach (array_slice($students, 0, $capacity) as $student) {
                $insertId = dbInsert('internships', [
                    'student_id' => (int)$student['student_id'],
                    'employer_id' => (int)$opportunity['employer_id'],
                    'opportunity_id' => (int)$opportunity['opportunity_id'],
                    'title' => $opportunity['title'],
                    'description' => $opportunity['description'],
                    'academic_year' => $opportunity['academic_year'],
                    'start_date' => $assignmentStartDate,
                    'end_date' => $assignmentEndDate,
                    'location' => $opportunity['location'],
                    'supervisor_name' => $opportunity['supervisor_name'],
                    'supervisor_email' => $opportunity['supervisor_email'],
                    'status' => 'pending',
                    'is_deleted' => 0,
                    'created_at' => date('Y-m-d H:i:s'),
                ]);
                if (!$insertId) {
                    throw new BulkAssignmentException('An internship record could not be created. The entire assignment was cancelled.');
                }

                $slotUpdate = db()->prepare(
                    "UPDATE internship_opportunities
                     SET slots_available = slots_available - 1
                     WHERE opportunity_id = ? AND status = 'open' AND slots_available > 0"
                );
                $slotUpdate->execute([(int)$opportunity['opportunity_id']]);
                if ($slotUpdate->rowCount() !== 1) {
                    throw new BulkAssignmentException('Opportunity capacity changed during assignment. The entire assignment was cancelled.');
                }

                logAction(
                    (int)$_SESSION['user_id'],
                    'assigned_internship',
                    'internship',
                    (int)$insertId,
                    "Bulk assigned {$student['full_name']} ({$student['student_number']}) to {$opportunity['title']}"
                );
                $assignedStudents[] = [
                    'internship_id' => (int)$insertId,
                    'student_id' => (int)$student['student_id'],
                ];
            }

            if (!dbCommit()) {
                throw new RuntimeException('Could not commit the internship assignment transaction.');
            }
            foreach ($assignedStudents as $assigned) {
                notifyInternshipAssigned(
                    $assigned['internship_id'],
                    $assigned['student_id'],
                    $opportunity['company_name'],
                    $opportunity['title'],
                    $opportunity['start_date']
                );
            }

            $successMessage = $assignedCount . ' student' . ($assignedCount === 1 ? '' : 's') . ' assigned. '
                . ($skippedCapacity > 0 ? $skippedCapacity . ' eligible student' . ($skippedCapacity === 1 ? ' was' : 's were') . ' not assigned because the opportunity had no remaining slots. ' : '')
                . 'Assignments are pending; use “Start All Pending” when you are ready to activate them.';
        } catch (Throwable $e) {
            if (db()->inTransaction()) {
                dbRollback();
            }
            error_log('Bulk internship assignment failed: ' . $e->getMessage());
            $errors[] = $e instanceof BulkAssignmentException
                ? $e->getMessage()
                : 'The bulk assignment failed and no students were assigned. Please try again.';
            $assignedCount = 0;
            $skippedCapacity = 0;
        }
    }
}

$opportunities = dbFetchAll(
    "SELECT o.opportunity_id, o.title, o.slots_available, o.academic_year, o.start_date,
            o.end_date, e.company_name
     FROM internship_opportunities o
     JOIN employers e ON e.employer_id = o.employer_id
     WHERE o.status = 'open' AND o.slots_available > 0
     ORDER BY o.created_at DESC"
);

require_once dirname(__DIR__, 2) . '/includes/header.php';
?>

<div class="bulk-assign-page">
    <div class="page-intro">
        <h1>Schedule Internships</h1>
        <p>Choose an open opportunity to schedule for eligible students in one batch. The system assigns students who have no pending or in-progress internship, up to the opportunity's remaining slots.</p>
    </div>
    <?php if ($errors): ?>
        <div class="alert alert-danger">
            <?php foreach ($errors as $error): ?><p><?php echo htmlspecialchars($error); ?></p><?php endforeach; ?>
        </div>
    <?php endif; ?>
    <?php if ($successMessage !== ''): ?>
        <div class="alert alert-success">
            <p><?php echo htmlspecialchars($successMessage); ?></p>
            <a href="<?php echo BASE_URL; ?>/admin/internships/list_internships.php">View internships</a>
        </div>
    <?php endif; ?>
    <div class="summary-card">
        <strong><?php echo (int)$eligibleCount; ?></strong>
        <span>eligible active students<?php echo $isMainAdmin ? '' : ' in your faculty'; ?></span>
    </div>
    <?php if (!$opportunities): ?>
        <div class="alert alert-warning">No open opportunities with available slots were found. Add or reopen an opportunity before bulk enrollment.</div>
    <?php else: ?>
        <div class="card">
            <form method="POST" action="">
                <?php echo csrfField(); ?>
                <input type="hidden" name="action" value="bulk_assign">
                <div class="form-group">
                    <label for="opportunity_id">Open opportunity</label>
                    <select id="opportunity_id" name="opportunity_id" required>
                        <option value="">Select an opportunity</option>
                        <?php foreach ($opportunities as $opportunity): ?>
                            <option value="<?php echo (int)$opportunity['opportunity_id']; ?>" <?php echo $selectedOpportunityId === (int)$opportunity['opportunity_id'] ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($opportunity['title'] . ' - ' . $opportunity['company_name']); ?>
                                (<?php echo (int)$opportunity['slots_available']; ?> slots; <?php echo htmlspecialchars($opportunity['academic_year']); ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="alert alert-info">
                    Students are assigned in student record order. Assignments are created as <strong>Pending</strong>;
                    this does not change completed placements or students who already have a pending/in-progress placement.
                    If there are fewer slots than eligible students, the remaining students are left unassigned.
                    <?php if ($sharedInternshipPeriod): ?>
                        <br>The system-wide internship period
                        (<?php echo htmlspecialchars(formatDate($sharedInternshipPeriod['start_date'], 'd M Y')); ?>–<?php echo htmlspecialchars(formatDate($sharedInternshipPeriod['end_date'], 'd M Y')); ?>)
                        will be used for all created placements.
                    <?php endif; ?>
                </div>
                <button type="submit" class="btn btn-primary" <?php echo $eligibleCount === 0 ? 'disabled' : ''; ?>
                        onclick="return confirm('Assign eligible students to the selected opportunity, up to its available slot count?')">
                    Assign Eligible Students
                </button>
                <a href="<?php echo BASE_URL; ?>/admin/internships/list_internships.php" class="btn btn-secondary">Cancel</a>
            </form>
        </div>
    <?php endif; ?>
</div>

<style>
.bulk-assign-page{max-width:850px;margin:0 auto}.page-intro{margin-bottom:20px}.page-intro h1{margin:0 0 8px}.page-intro p{line-height:1.6}
.summary-card,.card{background:var(--card-bg);border:1px solid var(--border-color);border-radius:10px;padding:18px;margin:16px 0}
.summary-card{display:inline-flex;gap:10px;align-items:center}.summary-card strong{font-size:24px}.form-group{display:flex;flex-direction:column;gap:8px;margin-bottom:16px}
.form-group select{padding:10px;max-width:650px}.alert{padding:12px 16px;margin:14px 0;border-radius:8px}.alert-info{background:#eef6ff}.alert-danger{background:#fff0f0}.alert-warning{background:#fff7e6}.alert-success{background:#eef9f0}
</style>

<?php require_once dirname(__DIR__, 2) . '/includes/footer.php'; ?>
