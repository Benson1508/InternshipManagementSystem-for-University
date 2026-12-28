<?php
// admin/supervisors/assign_supervisor.php
// Assign a university supervisor to an internship, and set up two supervision periods.

$pageTitle = 'Assign Supervisor';
$pageSubtitle = 'Link a university supervisor to a student internship';

define('REQUIRE_LOGIN', true);
define('REQUIRE_ADMIN', true);

require_once dirname(__DIR__, 2) . '/config/config.php';
require_once dirname(__DIR__, 2) . '/config/database.php';
require_once dirname(__DIR__, 2) . '/includes/functions.php';
require_once dirname(__DIR__, 2) . '/includes/auth_check.php';
require_once dirname(__DIR__, 2) . '/includes/audit_log.php';
require_once dirname(__DIR__, 2) . '/includes/notify.php';

$facultyScope = getFacultyScope();

// ============================================
// Mode detection: editing an existing assignment?
// ============================================
$assignmentId = isset($_GET['assignment_id']) ? (int)$_GET['assignment_id'] : 0;
$isEdit       = ($assignmentId > 0);

// Preselected from list page
$preselectedSupervisorId = isset($_GET['supervisor_id']) ? (int)$_GET['supervisor_id'] : 0;
$preselectedInternshipId = isset($_GET['internship_id']) ? (int)$_GET['internship_id'] : 0;

// ============================================
// Load existing assignment if editing
// ============================================
$existingAssignment = null;
$existingPeriods    = [];

if ($isEdit) {
    $assignmentFacultyCondition = $facultyScope !== null ? ' AND s.faculty_id = ?' : '';
    $assignmentParams = [$assignmentId];
    if ($facultyScope !== null) {
        $assignmentParams[] = (int)$facultyScope;
    }

    $existingAssignment = dbFetchOne(
        "SELECT sa.*,
                us.full_name AS supervisor_name, us.email AS supervisor_email,
                us.title     AS supervisor_title,
                i.title      AS internship_title,
                s.full_name  AS student_name, s.student_number,
                e.company_name
         FROM supervisor_assignments sa
         JOIN university_supervisors us ON sa.supervisor_id = us.supervisor_id
         JOIN internships i              ON sa.internship_id = i.internship_id
         JOIN students s                 ON i.student_id    = s.student_id
         JOIN employers e                ON i.employer_id   = e.employer_id
         WHERE sa.assignment_id = ? $assignmentFacultyCondition",
        $assignmentParams
    );

    if (!$existingAssignment) {
        setFlash('error', 'Assignment not found.');
        redirect(BASE_URL . '/admin/supervisors/list_assignments.php');
        exit;
    }

    $existingPeriods = dbFetchAll(
        "SELECT * FROM supervision_periods
         WHERE assignment_id = ?
         ORDER BY period_number ASC",
        [$assignmentId]
    );
}

// ============================================
// Load dropdown data — supervisors (active only)
// ============================================
$supervisorFacultyCondition = $facultyScope !== null ? ' AND faculty_id = ?' : '';
$supervisorParams = $facultyScope !== null ? [(int)$facultyScope] : [];
$supervisors = dbFetchAll(
    "SELECT supervisor_id, user_id, full_name, email, title, department
     FROM university_supervisors
     WHERE status = 'active' $supervisorFacultyCondition
     ORDER BY full_name ASC",
    $supervisorParams
);

// ============================================
// Load dropdown data — internships without an active assignment,
//   PLUS the internship of an existing assignment we're editing.
// ============================================
$internshipFacultyCondition = $facultyScope !== null ? ' AND s.faculty_id = ?' : '';
$internshipParams = $facultyScope !== null ? [(int)$facultyScope] : [];
$internships = dbFetchAll(
    "SELECT i.internship_id, i.title, i.start_date, i.end_date, i.status,
            s.full_name AS student_name, s.student_number, s.course,
            e.company_name,
            (SELECT COUNT(*) FROM supervisor_assignments sa
             WHERE sa.internship_id = i.internship_id AND sa.status = 'active') AS active_assignments
     FROM internships i
     JOIN students s  ON i.student_id  = s.student_id
     JOIN employers e ON i.employer_id = e.employer_id
     WHERE i.is_deleted = 0 $internshipFacultyCondition
     ORDER BY i.created_at DESC",
    $internshipParams
);

// ============================================
// Form state
// ============================================
$errors = [];

$values = [
    'supervisor_id'   => $preselectedSupervisorId,
    'internship_id'   => $preselectedInternshipId,
    'notes'           => '',
    // Period 1
    'p1_label'        => 'First Supervision',
    'p1_start'        => '',
    'p1_end'          => '',
    // Period 2
    'p2_label'        => 'Second Supervision',
    'p2_start'        => '',
    'p2_end'          => '',
];

// If editing, load current values
if ($isEdit) {
    $values['supervisor_id'] = (int)$existingAssignment['supervisor_id'];
    $values['internship_id'] = (int)$existingAssignment['internship_id'];
    $values['notes']         = $existingAssignment['notes'] ?? '';

    foreach ($existingPeriods as $p) {
        $n = (int)$p['period_number'];
        if ($n === 1) {
            $values['p1_label'] = $p['period_label'];
            $values['p1_start'] = $p['start_date'];
            $values['p1_end']   = $p['expected_end_date'];
        } elseif ($n === 2) {
            $values['p2_label'] = $p['period_label'];
            $values['p2_start'] = $p['start_date'];
            $values['p2_end']   = $p['expected_end_date'];
        }
    }
}

$originalDateValues = [
    'p1_start' => $values['p1_start'],
    'p1_end' => $values['p1_end'],
    'p2_start' => $values['p2_start'],
    'p2_end' => $values['p2_end'],
];
$today = date('Y-m-d');

// ============================================
// Handle POST — save
// ============================================
$success = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validateCsrf()) {
        $errors[] = 'Security validation failed. Please try again.';
    } else {
        // Collect inputs
        $values['supervisor_id'] = (int)($_POST['supervisor_id'] ?? 0);
        $values['internship_id'] = (int)($_POST['internship_id'] ?? 0);
        $values['notes']         = trim($_POST['notes'] ?? '');

        $values['p1_label'] = trim($_POST['p1_label'] ?? 'First Supervision');
        $values['p1_start'] = trim($_POST['p1_start'] ?? '');
        $values['p1_end']   = trim($_POST['p1_end']   ?? '');

        $values['p2_label'] = trim($_POST['p2_label'] ?? 'Second Supervision');
        $values['p2_start'] = trim($_POST['p2_start'] ?? '');
        $values['p2_end']   = trim($_POST['p2_end']   ?? '');

        // ---------- Validation ----------
        if ($values['supervisor_id'] <= 0) {
            $errors[] = 'Please select a supervisor.';
        } else {
            $supervisorFacultyCondition = $facultyScope !== null ? ' AND faculty_id = ?' : '';
            $supervisorParams = [$values['supervisor_id']];
            if ($facultyScope !== null) {
                $supervisorParams[] = (int)$facultyScope;
            }
            $sup = dbFetchOne(
                "SELECT supervisor_id FROM university_supervisors
                 WHERE supervisor_id = ? AND status = 'active' $supervisorFacultyCondition",
                $supervisorParams
            );
            if (!$sup) $errors[] = 'The selected supervisor is not active.';
        }

        if ($values['internship_id'] <= 0) {
            $errors[] = 'Please select an internship.';
        } else {
            $internshipFacultyCondition = $facultyScope !== null ? ' AND s.faculty_id = ?' : '';
            $internshipParams = [$values['internship_id']];
            if ($facultyScope !== null) {
                $internshipParams[] = (int)$facultyScope;
            }
            $internship = dbFetchOne(
                "SELECT i.internship_id, i.start_date, i.end_date
                 FROM internships i
                 JOIN students s ON s.student_id = i.student_id
                 WHERE i.internship_id = ? AND i.is_deleted = 0 $internshipFacultyCondition",
                $internshipParams
            );
            if (!$internship) {
                $errors[] = 'The selected internship does not exist.';
            }
        }

        // Duplicate check (only when creating a new assignment)
        if (!$isEdit && empty($errors)) {
            $dupe = dbFetchOne(
                "SELECT assignment_id FROM supervisor_assignments
                 WHERE supervisor_id = ? AND internship_id = ?",
                [$values['supervisor_id'], $values['internship_id']]
            );
            if ($dupe) {
                $errors[] = 'This supervisor is already assigned to this internship.';
            }
        }

        // Period 1 validation
        if ($values['p1_label'] === '') {
            $errors[] = 'First supervision label is required.';
        }
        if ($values['p1_start'] === '' || !validateDate($values['p1_start'])) {
            $errors[] = 'Valid start date is required for the first supervision.';
        } elseif ($values['p1_start'] !== $originalDateValues['p1_start'] && !validateDateNotInPast($values['p1_start'])) {
            $errors[] = 'First supervision start date cannot be in the past.';
        }
        if ($values['p1_end'] === '' || !validateDate($values['p1_end'])) {
            $errors[] = 'Valid end date is required for the first supervision.';
        } elseif ($values['p1_end'] !== $originalDateValues['p1_end'] && !validateDateNotInPast($values['p1_end'])) {
            $errors[] = 'First supervision end date cannot be in the past.';
        }
        if (!empty($values['p1_start']) && !empty($values['p1_end'])
            && strtotime($values['p1_end']) < strtotime($values['p1_start'])) {
            $errors[] = 'First supervision end date must be on or after its start date.';
        }

        // Period 2 validation (optional — allow empty)
        $hasP2 = ($values['p2_start'] !== '' || $values['p2_end'] !== '');
        if ($hasP2) {
            if ($values['p2_label'] === '') {
                $errors[] = 'Second supervision label is required if a period is entered.';
            }
            if ($values['p2_start'] === '' || !validateDate($values['p2_start'])) {
                $errors[] = 'Valid start date is required for the second supervision.';
            } elseif ($values['p2_start'] !== $originalDateValues['p2_start'] && !validateDateNotInPast($values['p2_start'])) {
                $errors[] = 'Second supervision start date cannot be in the past.';
            }
            if ($values['p2_end'] === '' || !validateDate($values['p2_end'])) {
                $errors[] = 'Valid end date is required for the second supervision.';
            } elseif ($values['p2_end'] !== $originalDateValues['p2_end'] && !validateDateNotInPast($values['p2_end'])) {
                $errors[] = 'Second supervision end date cannot be in the past.';
            }
            if (!empty($values['p2_start']) && !empty($values['p2_end'])
                && strtotime($values['p2_end']) < strtotime($values['p2_start'])) {
                $errors[] = 'Second supervision end date must be on or after its start date.';
            }
        }

        // ---------- Save ----------
        if (empty($errors)) {
            try {
                dbBeginTransaction();

                if ($isEdit) {
                    // Update the assignment record
                    dbUpdate(
                        'supervisor_assignments',
                        [
                            'supervisor_id' => $values['supervisor_id'],
                            'internship_id' => $values['internship_id'],
                            'notes'         => $values['notes'] ?: null,
                        ],
                        'assignment_id = ?',
                        [$assignmentId]
                    );

                    $savedAssignmentId = $assignmentId;

                    // Update period 1
                    dbUpdate(
                        'supervision_periods',
                        [
                            'period_label'      => $values['p1_label'],
                            'start_date'        => $values['p1_start'],
                            'expected_end_date' => $values['p1_end'],
                            'expired_notified_at' => null,
                        ],
                        'assignment_id = ? AND period_number = 1',
                        [$assignmentId]
                    );

                    // Update or delete period 2
                    if ($hasP2) {
                        $p2 = dbFetchOne(
                            "SELECT period_id FROM supervision_periods
                             WHERE assignment_id = ? AND period_number = 2",
                            [$assignmentId]
                        );
                        if ($p2) {
                            dbUpdate(
                                'supervision_periods',
                                [
                                    'period_label'      => $values['p2_label'],
                                    'start_date'        => $values['p2_start'],
                                    'expected_end_date' => $values['p2_end'],
                                    'expired_notified_at' => null,
                                ],
                                'period_id = ?',
                                [$p2['period_id']]
                            );
                        } else {
                            dbInsert('supervision_periods', [
                                'assignment_id'     => $assignmentId,
                                'period_number'     => 2,
                                'period_label'      => $values['p2_label'],
                                'start_date'        => $values['p2_start'],
                                'expected_end_date' => $values['p2_end'],
                                'status'            => 'pending',
                                'created_at'        => date('Y-m-d H:i:s'),
                            ]);
                        }
                    } else {
                        dbDelete('supervision_periods', 'assignment_id = ? AND period_number = 2', [$assignmentId]);
                    }

                    logAction(
                        $_SESSION['user_id'],
                        'updated_supervisor_assignment',
                        'supervisor_assignment',
                        $assignmentId,
                        "Updated assignment for internship #{$values['internship_id']}"
                    );

                } else {
                    // New assignment
                    $savedAssignmentId = dbInsert('supervisor_assignments', [
                        'supervisor_id' => $values['supervisor_id'],
                        'internship_id' => $values['internship_id'],
                        'assigned_by'   => $_SESSION['user_id'],
                        'assigned_at'   => date('Y-m-d H:i:s'),
                        'status'        => 'active',
                        'notes'         => $values['notes'] ?: null,
                    ]);

                    if (!$savedAssignmentId) {
                        throw new Exception('Failed to create assignment.');
                    }

                    // Period 1
                    dbInsert('supervision_periods', [
                        'assignment_id'     => $savedAssignmentId,
                        'period_number'     => 1,
                        'period_label'      => $values['p1_label'],
                        'start_date'        => $values['p1_start'],
                        'expected_end_date' => $values['p1_end'],
                        'status'            => 'pending',
                        'created_at'        => date('Y-m-d H:i:s'),
                    ]);

                    // Period 2 (optional)
                    if ($hasP2) {
                        dbInsert('supervision_periods', [
                            'assignment_id'     => $savedAssignmentId,
                            'period_number'     => 2,
                            'period_label'      => $values['p2_label'],
                            'start_date'        => $values['p2_start'],
                            'expected_end_date' => $values['p2_end'],
                            'status'            => 'pending',
                            'created_at'        => date('Y-m-d H:i:s'),
                        ]);
                    }

                    logAction(
                        $_SESSION['user_id'],
                        'assigned_supervisor',
                        'supervisor_assignment',
                        $savedAssignmentId,
                        "Assigned supervisor #{$values['supervisor_id']} to internship #{$values['internship_id']}"
                    );
                }

                dbCommit();

                $notifyStudent = !$isEdit
                    || (int)$existingAssignment['supervisor_id'] !== $values['supervisor_id']
                    || (int)$existingAssignment['internship_id'] !== $values['internship_id'];
                $studentNotificationDelivery = null;
                if ($notifyStudent || !$isEdit) {
                    try {
                        $assignmentContacts = dbFetchOne(
                            "SELECT s.user_id AS student_user_id, student_user.email AS student_email,
                                    s.full_name AS student_name,
                                    us.user_id AS supervisor_user_id, us.full_name AS supervisor_name,
                                    us.phone AS supervisor_phone, us.email AS supervisor_email,
                                    i.title AS internship_title, e.company_name
                             FROM supervisor_assignments sa
                             JOIN internships i ON i.internship_id = sa.internship_id
                             JOIN students s ON s.student_id = i.student_id
                             JOIN users student_user ON student_user.user_id = s.user_id
                             JOIN university_supervisors us ON us.supervisor_id = sa.supervisor_id
                             JOIN employers e ON e.employer_id = i.employer_id
                             WHERE sa.assignment_id = ?",
                            [(int)$savedAssignmentId]
                        );
                        if (!$assignmentContacts) {
                            throw new RuntimeException('Could not load student and supervisor details after assignment.');
                        }

                        if ($notifyStudent) {
                            $studentNotificationDelivery = notifyStudentSupervisorAssigned(
                                (int)$assignmentContacts['student_user_id'],
                                (string)$assignmentContacts['student_email'],
                                (string)$assignmentContacts['student_name'],
                                (string)$assignmentContacts['supervisor_name'],
                                (string)($assignmentContacts['supervisor_phone'] ?? ''),
                                (string)$assignmentContacts['supervisor_email'],
                                (string)$assignmentContacts['internship_title'],
                                (string)$assignmentContacts['company_name']
                            );
                        }

                        if (!$isEdit && function_exists('notifySupervisorAssigned')) {
                            notifySupervisorAssigned(
                                (int)$assignmentContacts['supervisor_user_id'],
                                $assignmentContacts['student_name'],
                                $assignmentContacts['company_name'],
                                $values['p1_start'],
                                $values['p1_end']
                            );
                        }
                    } catch (Throwable $error) {
                        error_log('Supervisor assignment notification failed: ' . $error->getMessage());
                        if ($notifyStudent) {
                            $studentNotificationDelivery = [
                                'dashboard' => false,
                                'email_queued' => false,
                            ];
                        }
                    }
                }

                $flashType = 'success';
                $flashMessage = $isEdit ? 'Assignment updated.' : 'Supervisor assigned successfully.';
                if ($notifyStudent) {
                    if (
                        $studentNotificationDelivery
                        && $studentNotificationDelivery['dashboard']
                        && $studentNotificationDelivery['email_queued']
                    ) {
                        $flashMessage .= ' The student was notified on the dashboard and an email was queued.';
                    } else {
                        $failedChannels = [];
                        if (!$studentNotificationDelivery || !$studentNotificationDelivery['dashboard']) {
                            $failedChannels[] = 'dashboard';
                        }
                        if (!$studentNotificationDelivery || !$studentNotificationDelivery['email_queued']) {
                            $failedChannels[] = 'email';
                        }
                        $flashType = 'warning';
                        $flashMessage .= ' Student notification failed for ' .
                            implode(' and ', $failedChannels) . '. Check the application logs.';
                    }
                }
                setFlash($flashType, $flashMessage);
                redirect(BASE_URL . '/admin/supervisors/view_assignment.php?id=' . $savedAssignmentId);
                exit;

            } catch (Throwable $e) {
                dbRollback();
                error_log('Error saving assignment: ' . $e->getMessage());
                $errors[] = 'An error occurred while saving the assignment.';
            }
        }
    }
}

require_once dirname(__DIR__, 2) . '/includes/header.php';
?>

<div class="assign-page">

    <?php if ($isEdit): ?>
        <a href="<?php echo BASE_URL; ?>/admin/supervisors/view_assignment.php?id=<?php echo (int)$assignmentId; ?>"
           class="back-link">← Back to Assignment</a>
    <?php else: ?>
        <a href="<?php echo BASE_URL; ?>/admin/supervisors/list_assignments.php"
           class="back-link">← Back to Assignments</a>
    <?php endif; ?>

    <?php if (!empty($errors)): ?>
        <div class="alert alert-danger">
            <strong>Please fix the following:</strong>
            <ul>
                <?php foreach ($errors as $e): ?>
                    <li><?php echo htmlspecialchars($e); ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <div class="page-intro">
        <h1><?php echo $isEdit ? 'Edit Assignment' : 'Assign University Supervisor'; ?></h1>
        <p>
            <?php if ($isEdit): ?>
                Adjust the supervisor or the supervision periods for this student's internship.
            <?php else: ?>
                Pick a supervisor and an internship. Two supervision periods will be created automatically
                (First Supervision and Second Supervision) which the supervisor can confirm from their dashboard.
            <?php endif; ?>
        </p>
    </div>

    <form method="POST" action="" class="assign-form">
        <?php echo csrfField(); ?>

        <!-- ============================================
             Supervisor + Internship
             ============================================ -->
        <div class="card">
            <div class="section-title">Assignment</div>

            <div class="form-group">
                <label class="form-label" for="supervisor_id">
                    University Supervisor <span class="required">*</span>
                </label>
                <select id="supervisor_id" name="supervisor_id" class="form-control" required>
                    <option value="">Select a supervisor...</option>
                    <?php foreach ($supervisors as $s):
                        $display = trim(($s['title'] ?? '') . ' ' . $s['full_name']);
                        $sub = array_filter([$s['department'] ?? '', $s['email'] ?? '']);
                    ?>
                        <option value="<?php echo (int)$s['supervisor_id']; ?>"
                                <?php echo ($values['supervisor_id'] === (int)$s['supervisor_id']) ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($display); ?>
                            <?php if (!empty($sub)): ?>
                                — <?php echo htmlspecialchars(implode(' · ', $sub)); ?>
                            <?php endif; ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <div class="form-hint">
                    Only active supervisors appear here.
                    <a href="<?php echo BASE_URL; ?>/admin/supervisors/add_supervisor.php">Add new</a>
                </div>
            </div>

            <div class="form-group">
                <label class="form-label" for="internship_id">
                    Internship <span class="required">*</span>
                </label>
                <select id="internship_id" name="internship_id" class="form-control" required onchange="autofillPeriods()">
                    <option value="">Select an internship...</option>
                    <?php foreach ($internships as $i):
                        $alreadyAssigned = ((int)$i['active_assignments'] > 0);
                        $isCurrent = ($values['internship_id'] === (int)$i['internship_id']);
                        // Show all internships, but flag ones already taken
                    ?>
                        <option value="<?php echo (int)$i['internship_id']; ?>"
                                data-start="<?php echo htmlspecialchars($i['start_date']); ?>"
                                data-end="<?php echo htmlspecialchars($i['end_date']); ?>"
                                <?php echo $isCurrent ? 'selected' : ''; ?>
                                <?php echo (!$isCurrent && $alreadyAssigned) ? 'disabled' : ''; ?>>
                            <?php echo htmlspecialchars($i['student_name']); ?>
                            (<?php echo htmlspecialchars($i['student_number']); ?>)
                            — <?php echo htmlspecialchars($i['title']); ?>
                            @ <?php echo htmlspecialchars($i['company_name']); ?>
                            <?php if (!$isCurrent && $alreadyAssigned): ?>
                                [already assigned]
                            <?php endif; ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <div class="form-hint">
                    Only one supervisor per internship. Internships with an active assignment are greyed out.
                </div>
            </div>

            <div class="form-group">
                <label class="form-label" for="notes">Notes</label>
                <textarea id="notes" name="notes" class="form-control" rows="2"
                          placeholder="Optional. Any note about this supervision."><?php echo htmlspecialchars($values['notes']); ?></textarea>
            </div>
        </div>

        <!-- ============================================
             Supervision Periods
             ============================================ -->
        <div class="card">
            <div class="section-title">Supervision Periods</div>
            <p class="section-note">
                Two periods by default. The supervisor confirms each from their dashboard.
                If you don't want a second period, leave both dates empty.
            </p>

            <!-- Period 1 -->
            <div class="period-box">
                <div class="period-head">
                    <span class="period-num">1</span>
                    <span class="period-title">First Supervision</span>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label" for="p1_label">
                            Label <span class="required">*</span>
                        </label>
                        <input type="text" id="p1_label" name="p1_label" class="form-control"
                               value="<?php echo htmlspecialchars($values['p1_label']); ?>"
                               maxlength="50" required>
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="p1_start">
                            Start Date <span class="required">*</span>
                        </label>
                        <input type="date" id="p1_start" name="p1_start" class="form-control"
                               min="<?php echo htmlspecialchars($originalDateValues['p1_start'] !== '' && $originalDateValues['p1_start'] < $today && $values['p1_start'] === $originalDateValues['p1_start'] ? $originalDateValues['p1_start'] : $today); ?>"
                               data-original-value="<?php echo htmlspecialchars($originalDateValues['p1_start']); ?>"
                               value="<?php echo htmlspecialchars($values['p1_start']); ?>" required>
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="p1_end">
                            Expected End Date <span class="required">*</span>
                        </label>
                        <input type="date" id="p1_end" name="p1_end" class="form-control"
                               min="<?php echo htmlspecialchars($originalDateValues['p1_end'] !== '' && $originalDateValues['p1_end'] < $today && $values['p1_end'] === $originalDateValues['p1_end'] ? $originalDateValues['p1_end'] : $today); ?>"
                               data-original-value="<?php echo htmlspecialchars($originalDateValues['p1_end']); ?>"
                               value="<?php echo htmlspecialchars($values['p1_end']); ?>" required>
                    </div>
                </div>
            </div>

            <!-- Period 2 -->
            <div class="period-box">
                <div class="period-head">
                    <span class="period-num">2</span>
                    <span class="period-title">Second Supervision</span>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label" for="p2_label">Label</label>
                        <input type="text" id="p2_label" name="p2_label" class="form-control"
                               value="<?php echo htmlspecialchars($values['p2_label']); ?>"
                               maxlength="50">
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="p2_start">Start Date</label>
                        <input type="date" id="p2_start" name="p2_start" class="form-control"
                               min="<?php echo htmlspecialchars($originalDateValues['p2_start'] !== '' && $originalDateValues['p2_start'] < $today && $values['p2_start'] === $originalDateValues['p2_start'] ? $originalDateValues['p2_start'] : $today); ?>"
                               data-original-value="<?php echo htmlspecialchars($originalDateValues['p2_start']); ?>"
                               value="<?php echo htmlspecialchars($values['p2_start']); ?>">
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="p2_end">Expected End Date</label>
                        <input type="date" id="p2_end" name="p2_end" class="form-control"
                               min="<?php echo htmlspecialchars($originalDateValues['p2_end'] !== '' && $originalDateValues['p2_end'] < $today && $values['p2_end'] === $originalDateValues['p2_end'] ? $originalDateValues['p2_end'] : $today); ?>"
                               data-original-value="<?php echo htmlspecialchars($originalDateValues['p2_end']); ?>"
                               value="<?php echo htmlspecialchars($values['p2_end']); ?>">
                    </div>
                </div>
            </div>

            <button type="button" class="btn btn-secondary btn-sm" onclick="autofillPeriods()">
                 Auto-fill dates from the selected internship
            </button>
        </div>

        <!-- Actions -->
        <div class="form-actions">
            <button type="submit" class="btn btn-primary">
                <?php echo $isEdit ? ' Save Changes' : ' Create Assignment'; ?>
            </button>
            <?php if ($isEdit): ?>
                <a href="<?php echo BASE_URL; ?>/admin/supervisors/view_assignment.php?id=<?php echo (int)$assignmentId; ?>"
                   class="btn btn-secondary">Cancel</a>
            <?php else: ?>
                <a href="<?php echo BASE_URL; ?>/admin/supervisors/list_supervisors.php"
                   class="btn btn-secondary">Cancel</a>
            <?php endif; ?>
        </div>
    </form>
</div>

<script>
function autofillPeriods() {
    var sel = document.getElementById('internship_id');
    var opt = sel.options[sel.selectedIndex];
    if (!opt || !opt.value) return;

    var start = opt.getAttribute('data-start');
    var end   = opt.getAttribute('data-end');
    if (!start || !end) return;

    var startDate = new Date(start);
    var endDate   = new Date(end);

    // Midpoint between start and end
    var mid = new Date((startDate.getTime() + endDate.getTime()) / 2);

    // Midpoint minus one day = end of period 1
    var midMinus = new Date(mid.getTime() - 24 * 60 * 60 * 1000);
    // Midpoint plus one day = start of period 2
    var midPlus  = new Date(mid.getTime() + 24 * 60 * 60 * 1000);

    function iso(d) {
        return d.toISOString().split('T')[0];
    }

    document.getElementById('p1_start').value = iso(startDate);
    document.getElementById('p1_end').value   = iso(midMinus);
    document.getElementById('p2_start').value = iso(midPlus);
    document.getElementById('p2_end').value   = iso(endDate);
}

(function () {
    var today = '<?php echo htmlspecialchars($today, ENT_QUOTES, 'UTF-8'); ?>';
    document.querySelectorAll('input[type="date"][data-original-value]').forEach(function (input) {
        var originalDate = input.getAttribute('data-original-value');
        input.addEventListener('focus', function () {
            input.min = today;
        });
        input.addEventListener('input', function () {
            input.min = today;
        });
        input.addEventListener('change', function () {
            input.min = today;
        });
        input.addEventListener('blur', function () {
            if (originalDate && originalDate < today && input.value === originalDate) {
                input.min = originalDate;
            }
        });
    });
})();
</script>

<style>
    .assign-page { max-width: 900px; margin: 0 auto; }

    .back-link {
        display: inline-block; margin-bottom: 16px;
        color: var(--accent-color); text-decoration: none;
        font-size: 14px; font-weight: 500;
    }
    .back-link:hover { text-decoration: underline; }

    .page-intro { margin-bottom: 22px; }
    .page-intro h1 { font-size: 22px; font-weight: 700; color: var(--primary-text); margin: 0 0 6px 0; }
    .page-intro p  { font-size: 14px; color: var(--secondary-text); margin: 0; line-height: 1.6; }

    .assign-form { display: flex; flex-direction: column; gap: 20px; }

    .card {
        background: var(--card-bg); border: 1px solid var(--border-color);
        border-radius: 12px; padding: 22px 24px;
        box-shadow: 0 1px 3px rgba(0,0,0,0.06);
    }

    .section-title {
        font-size: 13px; font-weight: 700;
        color: var(--accent-color);
        text-transform: uppercase; letter-spacing: 0.5px;
        margin: 0 0 14px 0;
        padding-bottom: 8px;
        border-bottom: 2px solid var(--accent-light, #E4ECF7);
    }
    .section-note {
        font-size: 13px; color: var(--secondary-text);
        margin: -6px 0 16px 0; line-height: 1.6;
    }

    .form-group { display: flex; flex-direction: column; gap: 4px; margin-bottom: 16px; }
    .form-group:last-child { margin-bottom: 0; }
    .form-label { font-size: 14px; font-weight: 600; color: var(--primary-text); }
    .required { color: var(--danger); }
    .form-hint { font-size: 12px; color: var(--secondary-text); margin-top: 2px; }
    .form-hint a { color: var(--accent-color); text-decoration: none; }
    .form-hint a:hover { text-decoration: underline; }

    .form-control {
        padding: 10px 14px; border: 1px solid var(--border-color);
        border-radius: 8px; font-size: 14px; font-family: inherit;
        background: white; color: var(--primary-text); width: 100%;
    }
    .form-control:focus {
        outline: none; border-color: var(--accent-color);
        box-shadow: 0 0 0 3px rgba(62, 98, 145, 0.1);
    }
    textarea.form-control { resize: vertical; font-family: inherit; }
    select.form-control { cursor: pointer; }

    /* Period boxes */
    .period-box {
        background: var(--page-bg);
        border-radius: 10px;
        padding: 16px 18px;
        margin-bottom: 16px;
    }
    .period-head {
        display: flex; align-items: center; gap: 10px;
        margin-bottom: 12px;
    }
    .period-num {
        width: 26px; height: 26px;
        border-radius: 50%;
        background: var(--accent-color);
        color: white;
        display: flex; align-items: center; justify-content: center;
        font-size: 13px; font-weight: 700;
        flex-shrink: 0;
    }
    .period-title {
        font-size: 14px; font-weight: 700;
        color: var(--primary-text);
    }
    .form-row {
        display: grid;
        grid-template-columns: 1.2fr 1fr 1fr;
        gap: 14px;
    }

    /* Actions */
    .form-actions {
        display: flex; gap: 12px; flex-wrap: wrap;
        padding-top: 8px;
        border-top: 1px solid var(--border-color);
        margin-top: 4px;
    }

    /* Buttons */
    .btn {
        display: inline-flex; align-items: center; gap: 6px;
        padding: 11px 22px; border-radius: 8px;
        font-size: 14px; font-weight: 600;
        text-decoration: none; border: 1px solid transparent;
        cursor: pointer; transition: all 0.15s ease;
        font-family: inherit; line-height: 1.4;
    }
    .btn-primary   { background: var(--accent-color); color: white; border-color: var(--accent-color); }
    .btn-primary:hover { background: var(--accent-dark); border-color: var(--accent-dark); }
    .btn-secondary { background: var(--page-bg); color: var(--primary-text); border-color: var(--border-color); }
    .btn-secondary:hover { background: var(--border-color); }
    .btn-sm { padding: 7px 14px; font-size: 12.5px; }

    /* Alerts */
    .alert {
        padding: 16px 20px; border-radius: 12px;
        margin-bottom: 20px; border-left: 4px solid transparent;
        font-size: 14px;
    }
    .alert-danger { background: #FDF0ED; border-left-color: var(--danger); color: #8A4A3A; }
    .alert ul { margin: 8px 0 0 20px; padding: 0; }

    @media (max-width: 640px) {
        .assign-page { padding: 0 12px; }
        .card { padding: 18px 16px; }
        .form-row { grid-template-columns: 1fr; gap: 12px; }
        .form-actions { flex-direction: column; }
        .form-actions .btn { width: 100%; justify-content: center; }
    }
</style>

<?php require_once dirname(__DIR__, 2) . '/includes/footer.php'; ?>