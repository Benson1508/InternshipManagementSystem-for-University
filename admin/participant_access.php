<?php
// admin/participant_access.php - Grant additional access after internship grace periods

define('REQUIRE_LOGIN', true);
define('REQUIRE_ADMIN', true);

require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/auth_check.php';
require_once dirname(__DIR__) . '/includes/audit_log.php';
require_once dirname(__DIR__) . '/includes/notify.php';
require_once dirname(__DIR__) . '/includes/mailer.php';
require_once dirname(__DIR__) . '/includes/participant_access.php';

$facultyScope = getFacultyScope();
$errors = [];
$candidates = getParticipantAccessCandidates($facultyScope);
$candidatesById = [];
foreach ($candidates as $candidate) {
    $candidatesById[(int)$candidate['user_id']] = $candidate;
}
$canGrantSystemWide = isMainAdmin();
$groupGrantTableAvailable = participantAccessGroupGrantsTableExists();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (($_POST['action'] ?? '') === 'grant_group') {
        $groupRole = trim((string)($_POST['group_role'] ?? ''));
        $accessUntilInput = trim((string)($_POST['group_access_until'] ?? ''));
        $reason = trim((string)($_POST['group_reason'] ?? ''));
        $allowedGroupRoles = ['all', 'student', 'employer', 'supervisor'];

        if (!validateCsrf()) {
            $errors[] = 'Security validation failed. Refresh the page and try again.';
        }
        if (!$groupGrantTableAvailable) {
            $errors[] = 'Group access is unavailable until the database update is applied. Run database/20261029_post_internship_group_access.sql, then reload this page.';
        }
        if (!in_array($groupRole, $allowedGroupRoles, true)) {
            $errors[] = 'Choose a valid participant group.';
        }
        if ($facultyScope === null && !$canGrantSystemWide) {
            $errors[] = 'Only a main administrator can grant system-wide participant access.';
        }

        $accessUntil = DateTime::createFromFormat('!Y-m-d\TH:i', $accessUntilInput);
        $dateErrors = DateTime::getLastErrors();
        if (!$accessUntil
            || ($dateErrors !== false && ($dateErrors['warning_count'] > 0 || $dateErrors['error_count'] > 0))
            || $accessUntil->format('Y-m-d\TH:i') !== $accessUntilInput
            || $accessUntil->getTimestamp() <= time()) {
            $errors[] = 'Choose a valid future date and time for the group access grant.';
        }
        if ($reason === '' || mb_strlen($reason) > 1000) {
            $errors[] = 'Provide a reason of 1 to 1,000 characters for this group access grant.';
        }

        if (!$errors) {
            $accessUntilValue = $accessUntil->format('Y-m-d H:i:s');
            $grantId = dbInsert('participant_access_group_grants', [
                'role' => $groupRole,
                'faculty_id' => $canGrantSystemWide ? null : (int)$facultyScope,
                'access_until' => $accessUntilValue,
                'reason' => $reason,
                'granted_by' => (int)$_SESSION['user_id'],
                'created_at' => date('Y-m-d H:i:s'),
            ]);

            logAction(
                (int)$_SESSION['user_id'],
                'granted_participant_access_group',
                'participant_access_group_grant',
                $grantId,
                [
                    'role' => $groupRole,
                    'faculty_id' => $canGrantSystemWide ? null : (int)$facultyScope,
                    'access_until' => $accessUntilValue,
                    'reason' => $reason,
                ]
            );

            $groupLabels = [
                'all' => 'all participant groups',
                'student' => 'students',
                'employer' => 'employers',
                'supervisor' => 'supervisors',
            ];
            $scopeLabel = $canGrantSystemWide ? 'system-wide' : 'in your faculty';
            setFlash(
                'success',
                'Post-internship access is open for ' . $groupLabels[$groupRole] . ' ' . $scopeLabel
                    . ' until ' . formatDate($accessUntilValue, 'd M Y H:i') . '.'
            );
            redirect(BASE_URL . '/admin/participant_access.php');
            exit;
        } else {
            // Keep the submitted group-grant values available to repopulate the form.
            $submittedGroupRole = $groupRole;
            $submittedGroupAccessUntil = $accessUntilInput;
            $submittedGroupReason = $reason;
        }
    } else {
        $userId = (int)($_POST['user_id'] ?? 0);
        $accessUntilInput = trim((string)($_POST['access_until'] ?? ''));
        $reason = trim((string)($_POST['reason'] ?? ''));

        if (!validateCsrf()) {
            $errors[] = 'Security validation failed. Refresh the page and try again.';
        }

        $candidate = $candidatesById[$userId] ?? null;
        if (!$candidate) {
            $errors[] = 'This account is not currently eligible for an access extension within your administrator scope.';
        }

        $accessUntil = DateTime::createFromFormat('!Y-m-d\TH:i', $accessUntilInput);
        $dateErrors = DateTime::getLastErrors();
        if (!$accessUntil
            || ($dateErrors !== false && ($dateErrors['warning_count'] > 0 || $dateErrors['error_count'] > 0))
            || $accessUntil->format('Y-m-d\TH:i') !== $accessUntilInput
            || $accessUntil->getTimestamp() <= time()) {
            $errors[] = 'Choose a valid future date and time for the access extension.';
        }
        if ($reason === '' || mb_strlen($reason) > 1000) {
            $errors[] = 'Provide a reason of 1 to 1,000 characters for this access extension.';
        }

        if (!$errors) {
            $accessUntilValue = $accessUntil->format('Y-m-d H:i:s');
            dbInsert('user_access_extensions', [
                'user_id' => $userId,
                'access_until' => $accessUntilValue,
                'reason' => $reason,
                'granted_by' => (int)$_SESSION['user_id'],
                'created_at' => date('Y-m-d H:i:s'),
            ]);

            logAction(
                (int)$_SESSION['user_id'],
                'granted_participant_access_extension',
                'user',
                $userId,
                [
                    'access_until' => $accessUntilValue,
                    'reason' => $reason,
                ]
            );

            $formattedUntil = formatDate($accessUntilValue, 'd M Y H:i');
            createNotification(
                $userId,
                "An administrator granted you access to the system until {$formattedUntil}. Please complete your outstanding internship submissions before then.",
                null,
                'info'
            );

            $email = trim((string)($candidate['email'] ?? ''));
            $safeName = htmlspecialchars(trim($candidate['participant_name']), ENT_QUOTES, 'UTF-8');
            $safeUntil = htmlspecialchars($formattedUntil, ENT_QUOTES, 'UTF-8');
            $safeReason = nl2br(htmlspecialchars($reason, ENT_QUOTES, 'UTF-8'));
            $emailSent = filter_var($email, FILTER_VALIDATE_EMAIL)
                && sendEmail(
                    $email,
                    'Your system access has been reopened',
                    '<p>Hello ' . $safeName . ',</p>'
                        . '<p>An administrator has reopened your Internship Management System access. '
                        . 'You can use the system until <strong>' . $safeUntil . '</strong>.</p>'
                        . '<p><strong>Reason:</strong><br>' . $safeReason . '</p>'
                        . '<p>Please complete your outstanding internship submissions before your access period ends.</p>',
                    "Hello " . trim($candidate['participant_name']) . ",\n\n"
                        . "An administrator has reopened your Internship Management System access. "
                        . "You can use the system until {$formattedUntil}.\n\n"
                        . "Reason: {$reason}\n\n"
                        . "Please complete your outstanding internship submissions before your access period ends."
                );

            if ($emailSent) {
                setFlash('success', 'Additional system access has been granted to ' . $candidate['participant_name'] . ', and an email was sent to ' . $email . '.');
            } else {
                error_log('Participant access notification email could not be sent for user ' . $userId . '.');
                setFlash('warning', 'Additional system access has been granted to ' . $candidate['participant_name'] . ', but the email could not be sent. Check the participant email address and SMTP configuration.');
            }
            redirect(BASE_URL . '/admin/participant_access.php');
            exit;
        }
    }
}

$submittedGroupRole = $submittedGroupRole ?? 'all';
$submittedGroupAccessUntil = $submittedGroupAccessUntil ?? '';
$submittedGroupReason = $submittedGroupReason ?? '';

require_once dirname(__DIR__) . '/includes/header.php';
?>

<section style="max-width: 1200px; margin: 0 auto;">
    <div style="display: flex; justify-content: space-between; align-items: center; gap: 16px; flex-wrap: wrap;">
        <div>
            <h1>Post-Internship Access</h1>
            <p>Participants lose system access after their 14-day document-submission grace period. Grant a time-limited extension when needed.</p>
        </div>
        <a class="btn btn-secondary" href="<?php echo BASE_URL; ?>/admin/dashboard.php">Back to Dashboard</a>
    </div>

    <?php displayFlash(); ?>

    <?php if ($errors): ?>
        <div class="alert alert-danger" role="alert">
            <strong>Could not grant access:</strong>
            <ul><?php foreach ($errors as $error): ?><li><?php echo htmlspecialchars($error); ?></li><?php endforeach; ?></ul>
        </div>
    <?php endif; ?>

    <div class="card">
        <div class="card-body">
            <h2>Open access for a group</h2>
            <p>Temporarily reopen the system for participants whose post-internship grace period has ended. This does not change account status or other permissions.</p>
            <?php if (!$groupGrantTableAvailable): ?>
                <div class="alert alert-warning" role="alert">
                    Group access is not available until the database update is applied.
                    Run <code>database/20261029_post_internship_group_access.sql</code>, then reload this page.
                </div>
            <?php else: ?>
            <form method="POST" action="<?php echo BASE_URL; ?>/admin/participant_access.php" style="max-width: 640px; margin-bottom: 32px;">
                <?php echo csrfField(); ?>
                <input type="hidden" name="action" value="grant_group">
                <div class="form-group">
                    <label for="group-role">Participant group</label>
                    <select class="form-control" id="group-role" name="group_role" required>
                        <option value="all" <?php echo $submittedGroupRole === 'all' ? 'selected' : ''; ?>>All participants (students, employers, and supervisors)</option>
                        <option value="student" <?php echo $submittedGroupRole === 'student' ? 'selected' : ''; ?>>Students</option>
                        <option value="employer" <?php echo $submittedGroupRole === 'employer' ? 'selected' : ''; ?>>Employers</option>
                        <option value="supervisor" <?php echo $submittedGroupRole === 'supervisor' ? 'selected' : ''; ?>>Supervisors</option>
                    </select>
                    <?php if (!$canGrantSystemWide): ?>
                        <small>Access applies only to participants in your faculty.</small>
                    <?php endif; ?>
                </div>
                <div class="form-group">
                    <label for="group-access-until">Open access until</label>
                    <input class="form-control" type="datetime-local" required
                           id="group-access-until" name="group_access_until"
                           min="<?php echo date('Y-m-d\TH:i', time() + 60); ?>"
                           value="<?php echo htmlspecialchars($submittedGroupAccessUntil); ?>">
                </div>
                <div class="form-group">
                    <label for="group-reason">Reason</label>
                    <input class="form-control" type="text" required maxlength="1000"
                           id="group-reason" name="group_reason"
                           placeholder="Reason for opening access"
                           value="<?php echo htmlspecialchars($submittedGroupReason); ?>">
                </div>
                <button class="btn btn-primary" type="submit">Open Group Access</button>
            </form>
            <?php endif; ?>

            <p><strong>Grace period:</strong> 14 days after the latest completed internship ends. Group grants and individual extensions reopen access only until the date you choose.</p>
            <?php if (!$candidates): ?>
                <p>No participants in your scope are currently locked for completed internships.</p>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table">
                        <thead>
                            <tr>
                                <th>Participant</th>
                                <th>Role</th>
                                <th>Latest internship end</th>
                                <th>Submission grace ended</th>
                                <th>Grant access until</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($candidates as $candidate): ?>
                                <tr>
                                    <td>
                                        <strong><?php echo htmlspecialchars(trim($candidate['participant_name'])); ?></strong>
                                        <div><?php echo htmlspecialchars($candidate['email'] ?? ''); ?></div>
                                    </td>
                                    <td><?php echo htmlspecialchars(ucfirst($candidate['role'])); ?></td>
                                    <td><?php echo htmlspecialchars(formatDate($candidate['access_lock']['last_end_date'], 'd M Y')); ?></td>
                                    <td><?php echo htmlspecialchars(formatDate($candidate['access_lock']['grace_end_date'], 'd M Y')); ?></td>
                                    <td>
                                        <form method="POST" action="<?php echo BASE_URL; ?>/admin/participant_access.php">
                                            <?php echo csrfField(); ?>
                                            <input type="hidden" name="user_id" value="<?php echo (int)$candidate['user_id']; ?>">
                                            <label class="visually-hidden" for="until-<?php echo (int)$candidate['user_id']; ?>">Access until</label>
                                            <input class="form-control" type="datetime-local" required
                                                   id="until-<?php echo (int)$candidate['user_id']; ?>"
                                                   name="access_until"
                                                   min="<?php echo date('Y-m-d\TH:i', time() + 60); ?>">
                                            <label class="visually-hidden" for="reason-<?php echo (int)$candidate['user_id']; ?>">Reason</label>
                                            <input class="form-control" type="text" required maxlength="1000"
                                                   id="reason-<?php echo (int)$candidate['user_id']; ?>"
                                                   name="reason" placeholder="Reason for extension">
                                            <button class="btn btn-primary btn-sm" type="submit" style="margin-top: 8px;">Grant Extension</button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>
</section>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
