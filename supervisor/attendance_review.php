<?php
$pageTitle = 'Attendance Review';
$pageSubtitle = 'Review flagged attendance and student correction requests';

define('REQUIRE_LOGIN', true);
define('REQUIRE_ROLE', 'supervisor');

require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/auth_check.php';
require_once dirname(__DIR__) . '/includes/audit_log.php';
require_once dirname(__DIR__) . '/includes/attendance.php';

$facultyAdmin = isFacultyAdmin();
$facultyId = $facultyAdmin ? getFacultyScope() : null;
$reviewer = null;
if (!$facultyAdmin) {
    $reviewer = dbFetchOne(
        "SELECT supervisor_id, full_name, title
         FROM university_supervisors
         WHERE user_id = ? AND status = 'active'",
        [(int)$_SESSION['user_id']]
    );
    if (!$reviewer) {
        setFlash('error', 'Supervisor profile not found or inactive.');
        redirect(BASE_URL . '/auth/logout.php');
        exit;
    }
}

$attendanceSchemaReady = attendanceWorkflowSchemaReady();
$scopePredicate = $facultyAdmin
    ? 's.faculty_id = ?'
    : "EXISTS (
        SELECT 1
        FROM supervisor_assignments sa_scope
        WHERE sa_scope.internship_id = i.internship_id
          AND sa_scope.supervisor_id = ?
          AND sa_scope.status IN ('active', 'completed')
    )";
$scopeValue = $facultyAdmin ? (int)$facultyId : (int)$reviewer['supervisor_id'];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validateCsrf()) {
        $errors[] = 'Security validation failed. Please refresh and try again.';
    }
    if (!$attendanceSchemaReady) {
        $errors[] = 'Attendance review is not enabled. Contact an administrator.';
    }
    $action = isset($_POST['action']) && is_string($_POST['action']) ? $_POST['action'] : '';
    $decision = isset($_POST['decision']) && is_string($_POST['decision']) ? $_POST['decision'] : '';
    $note = isset($_POST['review_note']) && is_string($_POST['review_note']) ? trim($_POST['review_note']) : '';
    $recordId = filter_var($_POST['record_id'] ?? null, FILTER_VALIDATE_INT);
    if (!in_array($decision, ['approved', 'rejected'], true)) {
        $errors[] = 'Choose approve or reject.';
    }
    if ($note !== '' && mb_strlen($note) > 2000) {
        $errors[] = 'Review notes must be 2,000 characters or fewer.';
    }
    if ($decision === 'rejected' && $note === '') {
        $errors[] = 'Enter a reason when rejecting an attendance record or correction request.';
    }
    if ($recordId === false || $recordId <= 0) {
        $errors[] = 'The selected review record is invalid.';
    }
    if (!in_array($action, ['review_attendance', 'review_correction'], true)) {
        $errors[] = 'Choose a valid review action.';
    }

    if (!$errors) {
        $transactionStarted = false;
        try {
            dbBeginTransaction();
            $transactionStarted = true;
            $now = attendanceKampalaNow()->format('Y-m-d H:i:s');

            if ($action === 'review_attendance') {
                $attendance = dbFetchOne(
                    "SELECT a.attendance_id, a.student_id, a.internship_id, a.employer_id,
                            a.attendance_date, a.status, a.review_decision, a.review_note,
                            a.check_in_at, a.check_out_at, s.full_name, s.student_number,
                            e.company_name
                     FROM internship_attendance a
                     JOIN internships i ON i.internship_id = a.internship_id
                                        AND i.student_id = a.student_id
                                        AND i.employer_id = a.employer_id
                     JOIN students s ON s.student_id = a.student_id
                     JOIN employers e ON e.employer_id = i.employer_id
                     WHERE a.attendance_id = ?
                       AND a.status = 'needs_review'
                       AND a.review_decision = 'pending'
                       AND {$scopePredicate}
                     FOR UPDATE",
                    [(int)$recordId, $scopeValue]
                );
                if (!$attendance) {
                    throw new RuntimeException('This attendance record is no longer awaiting your review.');
                }
                if ($decision === 'approved' && !$attendance['check_in_at'] && !$attendance['check_out_at']) {
                    throw new RuntimeException('The attendance record has no check-in or check-out to approve.');
                }
                $newStatus = $decision === 'rejected'
                    ? 'absent'
                    : ($attendance['check_in_at'] && $attendance['check_out_at'] ? 'full_day' : 'half_day');
                $reviewNote = $note !== '' ? $note : 'Approved after supervisor review.';
                dbUpdate(
                    'internship_attendance',
                    [
                        'status' => $newStatus,
                        'review_decision' => $decision,
                        'review_note' => $reviewNote,
                        'reviewed_by' => (int)$_SESSION['user_id'],
                        'reviewed_at' => $now,
                    ],
                    'attendance_id = ?',
                    [(int)$attendance['attendance_id']]
                );
                $auditId = logAction(
                    (int)$_SESSION['user_id'],
                    $decision === 'approved' ? 'approved_attendance_review' : 'rejected_attendance_review',
                    'internship_attendance',
                    (int)$attendance['attendance_id'],
                    [
                        'student_id' => (int)$attendance['student_id'],
                        'attendance_date' => $attendance['attendance_date'],
                        'previous_status' => $attendance['status'],
                        'new_status' => $newStatus,
                        'review_decision' => $decision,
                        'review_note' => $reviewNote,
                    ]
                );
                if (!$auditId) {
                    throw new RuntimeException('The attendance review could not be audited; no changes were saved.');
                }
            } else {
                $correction = dbFetchOne(
                    "SELECT c.request_id, c.attendance_id, c.student_id, c.internship_id,
                            c.employer_id, c.attendance_date, c.request_type,
                            c.requested_check_in_time, c.requested_check_out_time,
                            c.request_note, s.full_name, s.student_number, e.company_name,
                            e.allowed_radius_m
                     FROM attendance_correction_requests c
                     JOIN internships i ON i.internship_id = c.internship_id
                                        AND i.student_id = c.student_id
                                        AND i.employer_id = c.employer_id
                     JOIN students s ON s.student_id = c.student_id
                     JOIN employers e ON e.employer_id = i.employer_id
                     WHERE c.request_id = ? AND c.status = 'pending'
                       AND {$scopePredicate}
                     FOR UPDATE",
                    [(int)$recordId, $scopeValue]
                );
                if (!$correction) {
                    throw new RuntimeException('This correction request is no longer awaiting your review.');
                }

                $attendance = dbFetchOne(
                    'SELECT attendance_id, internship_id, status, review_decision, check_in_at, check_out_at
                     FROM internship_attendance
                     WHERE student_id = ? AND attendance_date = ?
                     FOR UPDATE',
                    [(int)$correction['student_id'], $correction['attendance_date']]
                );
                if ($decision === 'approved') {
                    if ($attendance && (int)$attendance['internship_id'] !== (int)$correction['internship_id']) {
                        throw new RuntimeException('This attendance date belongs to a different internship.');
                    }
                    if ($attendance && $attendance['review_decision'] === 'pending') {
                        throw new RuntimeException('Review the flagged location record before deciding this correction request.');
                    }
                    if ($correction['request_type'] === 'excused') {
                        $newStatus = 'excused';
                        $newCheckIn = $attendance ? $attendance['check_in_at'] : null;
                        $newCheckOut = $attendance ? $attendance['check_out_at'] : null;
                        $reviewNote = 'Excused day approved from correction request #' . (int)$correction['request_id'] .
                            ($note !== '' ? ': ' . $note : '.');
                    } else {
                        if ($attendance && $attendance['status'] === 'excused') {
                            throw new RuntimeException('This attendance date is already marked excused.');
                        }
                        $newCheckIn = $correction['requested_check_in_time'] !== null
                            ? $correction['attendance_date'] . ' ' . $correction['requested_check_in_time']
                            : ($attendance['check_in_at'] ?? null);
                        $newCheckOut = $correction['requested_check_out_time'] !== null
                            ? $correction['attendance_date'] . ' ' . $correction['requested_check_out_time']
                            : ($attendance['check_out_at'] ?? null);
                        if (!$newCheckIn && !$newCheckOut) {
                            throw new RuntimeException('The requested correction does not contain a check-in or check-out time.');
                        }
                        if ($newCheckIn && $newCheckOut && $newCheckIn >= $newCheckOut) {
                            throw new RuntimeException('The corrected check-out time must be later than check-in.');
                        }
                        $newStatus = $newCheckIn && $newCheckOut ? 'full_day' : 'half_day';
                        $reviewNote = 'Time correction approved from request #' . (int)$correction['request_id'] .
                            ($note !== '' ? ': ' . $note : '.');
                    }

                    if ($attendance) {
                        dbUpdate(
                            'internship_attendance',
                            [
                                'check_in_at' => $newCheckIn,
                                'check_out_at' => $newCheckOut,
                                'status' => $newStatus,
                                'review_decision' => 'approved',
                                'review_note' => $reviewNote,
                                'reviewed_by' => (int)$_SESSION['user_id'],
                                'reviewed_at' => $now,
                            ],
                            'attendance_id = ?',
                            [(int)$attendance['attendance_id']]
                        );
                    } else {
                        $createdAttendanceId = dbInsert('internship_attendance', [
                            'student_id' => (int)$correction['student_id'],
                            'internship_id' => (int)$correction['internship_id'],
                            'employer_id' => (int)$correction['employer_id'],
                            'attendance_date' => $correction['attendance_date'],
                            'check_in_at' => $newCheckIn,
                            'check_out_at' => $newCheckOut,
                            'allowed_radius_m' => (int)$correction['allowed_radius_m'],
                            'status' => $newStatus,
                            'review_decision' => 'approved',
                            'review_note' => $reviewNote,
                            'reviewed_by' => (int)$_SESSION['user_id'],
                            'reviewed_at' => $now,
                            'created_at' => $now,
                        ]);
                        if (!$createdAttendanceId) {
                            throw new RuntimeException('The approved attendance correction could not be saved.');
                        }
                    }
                } else {
                    $reviewNote = $note;
                }

                dbUpdate(
                    'attendance_correction_requests',
                    [
                        'status' => $decision,
                        'review_note' => $reviewNote,
                        'reviewed_by' => (int)$_SESSION['user_id'],
                        'reviewed_at' => $now,
                    ],
                    'request_id = ?',
                    [(int)$correction['request_id']]
                );
                $auditId = logAction(
                    (int)$_SESSION['user_id'],
                    $decision === 'approved' ? 'approved_attendance_correction' : 'rejected_attendance_correction',
                    'attendance_correction_request',
                    (int)$correction['request_id'],
                    [
                        'student_id' => (int)$correction['student_id'],
                        'attendance_date' => $correction['attendance_date'],
                        'request_type' => $correction['request_type'],
                        'requested_check_in_time' => $correction['requested_check_in_time'],
                        'requested_check_out_time' => $correction['requested_check_out_time'],
                        'request_note' => $correction['request_note'],
                        'decision' => $decision,
                        'review_note' => $reviewNote,
                        'resulting_status' => $decision === 'approved' ? $newStatus : null,
                    ]
                );
                if (!$auditId) {
                    throw new RuntimeException('The correction review could not be audited; no changes were saved.');
                }
            }

            if (!dbCommit()) {
                throw new RuntimeException('The attendance review could not be saved.');
            }
            $transactionStarted = false;
            setFlash('success', $decision === 'approved' ? 'Attendance review approved.' : 'Attendance review rejected.');
            redirect(BASE_URL . '/supervisor/attendance_review.php');
            exit;
        } catch (Throwable $error) {
            if ($transactionStarted) {
                dbRollback();
            }
            error_log('Attendance review action failed: ' . $error->getMessage());
            $errors[] = $error instanceof RuntimeException
                ? $error->getMessage()
                : 'The attendance review could not be saved. No changes were made.';
        }
    }
}

$flaggedAttendance = [];
$pendingCorrections = [];
if ($attendanceSchemaReady) {
    $flaggedAttendance = dbFetchAll(
        "SELECT a.attendance_id, a.attendance_date, a.check_in_at, a.check_out_at,
                a.check_in_distance_m, a.check_out_distance_m, a.allowed_radius_m,
                a.review_note, s.full_name AS student_name, s.student_number,
                s.course, e.company_name
         FROM internship_attendance a
         JOIN internships i ON i.internship_id = a.internship_id
                            AND i.student_id = a.student_id
                            AND i.employer_id = a.employer_id
         JOIN students s ON s.student_id = a.student_id
         JOIN employers e ON e.employer_id = i.employer_id
         WHERE a.status = 'needs_review' AND a.review_decision = 'pending'
           AND {$scopePredicate}
         ORDER BY a.attendance_date DESC, s.full_name
         LIMIT 200",
        [$scopeValue]
    );
    $pendingCorrections = dbFetchAll(
        "SELECT c.request_id, c.attendance_date, c.request_type,
                c.requested_check_in_time, c.requested_check_out_time,
                c.request_note, s.full_name AS student_name, s.student_number,
                s.course, e.company_name
         FROM attendance_correction_requests c
         JOIN internships i ON i.internship_id = c.internship_id
                            AND i.student_id = c.student_id
                            AND i.employer_id = c.employer_id
         JOIN students s ON s.student_id = c.student_id
         JOIN employers e ON e.employer_id = i.employer_id
         WHERE c.status = 'pending'
           AND {$scopePredicate}
         ORDER BY c.attendance_date DESC, s.full_name
         LIMIT 200",
        [$scopeValue]
    );
}

require_once dirname(__DIR__) . '/includes/header.php';
?>

<main class="attendance-review-page">
    <?php displayFlash(); ?>
    <?php if ($errors): ?>
        <div class="alert alert-danger" role="alert">
            <?php foreach (array_unique($errors) as $error): ?><p><?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></p><?php endforeach; ?>
        </div>
    <?php endif; ?>
    <?php if (!$attendanceSchemaReady): ?>
        <div class="alert alert-warning">Attendance review is not enabled. Contact an administrator.</div>
    <?php else: ?>
        <?php if (!$facultyAdmin): ?>
            <p class="review-scope-note">You can review attendance only for students assigned to you.</p>
        <?php else: ?>
            <p class="review-scope-note">You can review attendance for students in your faculty.</p>
        <?php endif; ?>

        <section class="review-card">
            <h1>Attendance needing review</h1>
            <?php if (!$flaggedAttendance): ?>
                <p class="review-empty">No flagged attendance is waiting for review.</p>
            <?php else: ?>
                <?php foreach ($flaggedAttendance as $entry): ?>
                    <article class="review-item">
                        <div class="review-details">
                            <strong><?php echo htmlspecialchars($entry['student_name'], ENT_QUOTES, 'UTF-8'); ?></strong>
                            <span><?php echo htmlspecialchars($entry['student_number']); ?> · <?php echo htmlspecialchars($entry['course']); ?></span>
                            <span><?php echo htmlspecialchars($entry['company_name'], ENT_QUOTES, 'UTF-8'); ?> · <?php echo htmlspecialchars(formatDate($entry['attendance_date'], 'd M Y')); ?></span>
                            <span>
                                Check in: <?php echo $entry['check_in_at'] ? htmlspecialchars(substr($entry['check_in_at'], 11, 5)) . ' (' . number_format((float)$entry['check_in_distance_m'], 0) . ' m' : '—'; ?>
                                <?php echo $entry['check_in_at'] ? ')' : ''; ?> ·
                                Check out: <?php echo $entry['check_out_at'] ? htmlspecialchars(substr($entry['check_out_at'], 11, 5)) . ' (' . number_format((float)$entry['check_out_distance_m'], 0) . ' m' : '—'; ?>
                                <?php echo $entry['check_out_at'] ? ')' : ''; ?>
                            </span>
                            <span>Allowed radius: <?php echo (int)$entry['allowed_radius_m']; ?> m</span>
                            <?php if ($entry['review_note']): ?><span class="review-note"><?php echo htmlspecialchars($entry['review_note'], ENT_QUOTES, 'UTF-8'); ?></span><?php endif; ?>
                        </div>
                        <form method="POST" class="review-form">
                            <?php echo csrfField(); ?>
                            <input type="hidden" name="action" value="review_attendance">
                            <input type="hidden" name="record_id" value="<?php echo (int)$entry['attendance_id']; ?>">
                            <label>Review note
                                <textarea name="review_note" rows="2" maxlength="2000"></textarea>
                            </label>
                            <div class="review-actions">
                                <button class="btn btn-primary" type="submit" name="decision" value="approved">Approve attendance</button>
                                <button class="btn btn-secondary" type="submit" name="decision" value="rejected" onclick="return confirm('Reject this attendance and mark it absent? A reason is required.');">Reject</button>
                            </div>
                        </form>
                    </article>
                <?php endforeach; ?>
            <?php endif; ?>
        </section>

        <section class="review-card">
            <h2>Correction requests</h2>
            <?php if (!$pendingCorrections): ?>
                <p class="review-empty">No student correction requests are waiting for review.</p>
            <?php else: ?>
                <?php foreach ($pendingCorrections as $request): ?>
                    <article class="review-item">
                        <div class="review-details">
                            <strong><?php echo htmlspecialchars($request['student_name'], ENT_QUOTES, 'UTF-8'); ?></strong>
                            <span><?php echo htmlspecialchars($request['student_number']); ?> · <?php echo htmlspecialchars($request['course']); ?></span>
                            <span><?php echo htmlspecialchars($request['company_name'], ENT_QUOTES, 'UTF-8'); ?> · <?php echo htmlspecialchars(formatDate($request['attendance_date'], 'd M Y')); ?></span>
                            <span>Request: <?php echo $request['request_type'] === 'excused' ? 'Excused day' : 'Attendance time correction'; ?></span>
                            <?php if ($request['requested_check_in_time'] || $request['requested_check_out_time']): ?>
                                <span>Requested check in: <?php echo $request['requested_check_in_time'] ? htmlspecialchars(substr($request['requested_check_in_time'], 0, 5)) : 'No change'; ?> ·
                                    check out: <?php echo $request['requested_check_out_time'] ? htmlspecialchars(substr($request['requested_check_out_time'], 0, 5)) : 'No change'; ?></span>
                            <?php endif; ?>
                            <p class="review-note"><?php echo nl2br(htmlspecialchars($request['request_note'], ENT_QUOTES, 'UTF-8')); ?></p>
                        </div>
                        <form method="POST" class="review-form">
                            <?php echo csrfField(); ?>
                            <input type="hidden" name="action" value="review_correction">
                            <input type="hidden" name="record_id" value="<?php echo (int)$request['request_id']; ?>">
                            <label>Review note
                                <textarea name="review_note" rows="2" maxlength="2000"></textarea>
                            </label>
                            <div class="review-actions">
                                <button class="btn btn-primary" type="submit" name="decision" value="approved">Approve request</button>
                                <button class="btn btn-secondary" type="submit" name="decision" value="rejected" onclick="return confirm('Reject this correction request? A reason is required.');">Reject request</button>
                            </div>
                        </form>
                    </article>
                <?php endforeach; ?>
            <?php endif; ?>
        </section>
    <?php endif; ?>
</main>

<style>
    .attendance-review-page { max-width: 1100px; margin: 0 auto; padding: 8px 0 32px; }
    .review-scope-note, .review-empty { color: var(--secondary-text); line-height: 1.5; }
    .review-card { background: var(--card-bg); border: 1px solid var(--border-color); border-radius: 12px; margin: 18px 0; padding: 24px; }
    .review-card h1, .review-card h2 { color: var(--primary-text); font-size: 21px; margin: 0 0 16px; }
    .review-item { border-top: 1px solid var(--border-color); display: grid; gap: 20px; grid-template-columns: minmax(0, 1fr) minmax(260px, 0.75fr); padding: 18px 0; }
    .review-details { color: var(--secondary-text); display: grid; font-size: 13px; gap: 6px; line-height: 1.5; }
    .review-details strong { color: var(--primary-text); font-size: 16px; }
    .review-note { color: var(--primary-text); margin: 5px 0 0; white-space: pre-wrap; }
    .review-form { display: grid; gap: 10px; }
    .review-form label { color: var(--primary-text); display: grid; font-size: 13px; font-weight: 600; gap: 6px; }
    .review-form textarea { border: 1px solid var(--border-color); border-radius: 7px; padding: 9px; resize: vertical; }
    .review-actions { display: flex; flex-wrap: wrap; gap: 8px; }
    @media (max-width: 720px) {
        .attendance-review-page { padding: 0 12px 24px; }
        .review-card { padding: 18px 14px; }
        .review-item { grid-template-columns: 1fr; }
    }
</style>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
