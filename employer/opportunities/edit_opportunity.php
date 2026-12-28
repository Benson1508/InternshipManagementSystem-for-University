<?php
// employer/opportunities/edit_opportunity.php
// Edit an existing opportunity, toggle open/closed, or delete.

$pageTitle = 'Edit Opportunity';
$pageSubtitle = 'Update the details of your posted opportunity';

define('REQUIRE_LOGIN', true);
define('REQUIRE_ROLE', 'employer');

require_once dirname(__DIR__, 2) . '/config/config.php';
require_once dirname(__DIR__, 2) . '/config/database.php';
require_once dirname(__DIR__, 2) . '/includes/functions.php';
require_once dirname(__DIR__, 2) . '/includes/auth_check.php';

if (!function_exists('logAction')) {
    require_once dirname(__DIR__, 2) . '/includes/audit_log.php';
}

// ============================================
// Load employer
// ============================================
$employer = dbFetchOne(
    "SELECT employer_id, company_name, contact_name
     FROM employers
     WHERE user_id = ?",
    [$_SESSION['user_id']]
);

if (!$employer) {
    setFlash('error', 'Employer profile not found.');
    redirect(BASE_URL . '/auth/logout.php');
    exit;
}

$employerId = (int)$employer['employer_id'];

// ============================================
// Load the opportunity — must belong to this employer
// ============================================
$opportunityId = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($opportunityId <= 0) {
    setFlash('error', 'Invalid opportunity ID.');
    redirect(BASE_URL . '/employer/opportunities/list_opportunities.php');
    exit;
}

$opp = dbFetchOne(
    "SELECT * FROM internship_opportunities
     WHERE opportunity_id = ? AND employer_id = ?",
    [$opportunityId, $employerId]
);

if (!$opp) {
    setFlash('error', 'Opportunity not found.');
    redirect(BASE_URL . '/employer/opportunities/list_opportunities.php');
    exit;
}

// ============================================
// Quick close/open via ?action=close|open
// (the list page uses this for the "Close" button)
// ============================================
$quickAction = isset($_GET['action']) ? trim($_GET['action']) : '';
if (in_array($quickAction, ['close','open'], true) && $_SERVER['REQUEST_METHOD'] === 'GET') {
    $newStatus = $quickAction === 'close' ? 'closed' : 'open';
    if ($opp['status'] !== $newStatus) {
        dbUpdate('internship_opportunities', ['status' => $newStatus], 'opportunity_id = ?', [$opportunityId]);

        if (function_exists('logAction')) {
            logAction(
                $_SESSION['user_id'],
                $quickAction === 'close' ? 'closed_opportunity' : 'reopened_opportunity',
                'opportunity',
                $opportunityId,
                "{$opp['title']} — status changed to {$newStatus}"
            );
        }

        setFlash('success', 'Opportunity ' . ($quickAction === 'close' ? 'closed.' : 'reopened.'));
    }
    redirect(BASE_URL . '/employer/opportunities/edit_opportunity.php?id=' . $opportunityId);
    exit;
}

// ============================================
// How many applications does this opportunity have?
// (Used to decide whether deletion is safe.)
// ============================================
$applicationCount = dbFetchValue(
    "SELECT COUNT(*) FROM applications WHERE opportunity_id = ?",
    [$opportunityId]
) ?: 0;

$assignedCount = dbFetchValue(
    "SELECT COUNT(*) FROM internships
     WHERE opportunity_id = ? AND is_deleted = 0",
    [$opportunityId]
) ?: 0;

// ============================================
// Form state
// ============================================
$errors = [];
$values = [
    'title'            => $opp['title'],
    'description'      => $opp['description'],
    'slots_available'  => (int)$opp['slots_available'],
    'academic_year'    => $opp['academic_year'],
    'start_date'       => $opp['start_date'],
    'end_date'         => $opp['end_date'],
    'location'         => $opp['location'],
    'supervisor_name'  => $opp['supervisor_name'],
    'supervisor_email' => $opp['supervisor_email'],
    'status'           => $opp['status'],
];
$today = date('Y-m-d');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validateCsrf()) {
        $errors[] = 'Security validation failed. Please try again.';
    } else {
        $action = $_POST['action'] ?? 'save';

        // ============================================
        // DELETE
        // ============================================
        if ($action === 'delete') {
            if ($applicationCount > 0 || $assignedCount > 0) {
                $errors[] = 'This opportunity cannot be deleted because it has '
                          . ($applicationCount ? "{$applicationCount} application(s)" : '')
                          . ($applicationCount && $assignedCount ? ' and ' : '')
                          . ($assignedCount ? "{$assignedCount} assigned internship(s)" : '')
                          . '. Close it instead to keep the history.';
            } else {
                try {
                    dbDelete('internship_opportunities', 'opportunity_id = ? AND employer_id = ?',
                        [$opportunityId, $employerId]);

                    if (function_exists('logAction')) {
                        logAction(
                            $_SESSION['user_id'],
                            'deleted_opportunity',
                            'opportunity',
                            $opportunityId,
                            "Deleted opportunity: {$opp['title']}"
                        );
                    }

                    setFlash('success', 'Opportunity deleted.');
                    redirect(BASE_URL . '/employer/opportunities/list_opportunities.php');
                    exit;

                } catch (Throwable $e) {
                    error_log('Error deleting opportunity: ' . $e->getMessage());
                    $errors[] = 'An error occurred while deleting the opportunity.';
                }
            }
        }

        // ============================================
        // SAVE
        // ============================================
        if ($action === 'save' && empty($errors)) {
            // Collect inputs
            foreach ($values as $k => $_) {
                if (isset($_POST[$k])) {
                    $values[$k] = trim((string)$_POST[$k]);
                }
            }
            $values['slots_available'] = (int)($values['slots_available'] ?: 1);

            // ---------- Validation ----------
            if ($values['title'] === '') {
                $errors[] = 'Position title is required.';
            } elseif (mb_strlen($values['title']) > 150) {
                $errors[] = 'Title must be 150 characters or fewer.';
            }

            if ($values['description'] === '') {
                $errors[] = 'Description is required.';
            }

            if ($values['slots_available'] < 1 || $values['slots_available'] > 100) {
                $errors[] = 'Slots available must be between 1 and 100.';
            }

            if ($values['academic_year'] === '') {
                $errors[] = 'Academic year is required.';
            }

            if ($values['start_date'] === '' || !validateDate($values['start_date'])) {
                $errors[] = 'Valid start date is required.';
            } elseif ($values['start_date'] !== $opp['start_date'] && !validateDateNotInPast($values['start_date'])) {
                $errors[] = 'Start date cannot be in the past.';
            }

            if ($values['end_date'] === '' || !validateDate($values['end_date'])) {
                $errors[] = 'Valid end date is required.';
            } elseif ($values['end_date'] !== $opp['end_date'] && !validateDateNotInPast($values['end_date'])) {
                $errors[] = 'End date cannot be in the past.';
            }

            if (!empty($values['start_date']) && !empty($values['end_date'])
                && strtotime($values['end_date']) <= strtotime($values['start_date'])) {
                $errors[] = 'End date must be after start date.';
            }

            if ($values['location'] === '') {
                $errors[] = 'Location is required.';
            }

            if ($values['supervisor_name'] === '') {
                $errors[] = 'Supervisor name is required.';
            }

            if ($values['supervisor_email'] === '' || !validateEmail($values['supervisor_email'])) {
                $errors[] = 'Valid supervisor email is required.';
            }

            if (!in_array($values['status'], ['open','closed'], true)) {
                $errors[] = 'Invalid status.';
            }

            // ---------- Update ----------
            if (empty($errors)) {
                try {
                    dbUpdate(
                        'internship_opportunities',
                        [
                            'title'             => $values['title'],
                            'description'       => $values['description'],
                            'slots_available'   => (int)$values['slots_available'],
                            'academic_year'     => $values['academic_year'],
                            'start_date'        => $values['start_date'],
                            'end_date'          => $values['end_date'],
                            'location'          => $values['location'],
                            'supervisor_name'   => $values['supervisor_name'],
                            'supervisor_email'  => $values['supervisor_email'],
                            'status'            => $values['status'],
                        ],
                        'opportunity_id = ? AND employer_id = ?',
                        [$opportunityId, $employerId]
                    );

                    if (function_exists('logAction')) {
                        logAction(
                            $_SESSION['user_id'],
                            'updated_opportunity',
                            'opportunity',
                            $opportunityId,
                            "Updated opportunity: {$values['title']}"
                        );
                    }

                    setFlash('success', 'Opportunity updated successfully.');
                    redirect(BASE_URL . '/employer/opportunities/edit_opportunity.php?id=' . $opportunityId);
                    exit;

                } catch (Throwable $e) {
                    error_log('Error updating opportunity: ' . $e->getMessage());
                    $errors[] = 'An error occurred while saving the opportunity.';
                }
            }
        }
    }
}

// Academic years dropdown options
$yearsList = [];
$currentYear = (int)date('Y');
for ($i = -1; $i <= 2; $i++) {
    $y = $currentYear + $i;
    $yearsList[] = $y . '/' . ($y + 1);
}
if ($values['academic_year'] !== '' && !in_array($values['academic_year'], $yearsList, true)) {
    $yearsList[] = $values['academic_year'];
}

// Refresh status for the display banner (in case a POST changed it)
$opp['status'] = $values['status'];

require_once dirname(__DIR__, 2) . '/includes/header.php';
?>

<div class="emp-edit-opp-page">

    <a href="<?php echo BASE_URL; ?>/employer/opportunities/list_opportunities.php" class="back-link">
        ← Back to My Opportunities
    </a>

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

    <!-- Status banner -->
    <div class="status-banner status-<?php echo htmlspecialchars($opp['status']); ?>">
        <span class="banner-icon"><?php echo $opp['status'] === 'open' ? '' : ''; ?></span>
        <div class="banner-text">
            <strong>
                <?php echo $opp['status'] === 'open' ? 'This opportunity is OPEN' : 'This opportunity is CLOSED'; ?>
            </strong>
            <p>
                <?php if ($opp['status'] === 'open'): ?>
                    Students can currently see and apply to this position.
                <?php else: ?>
                    Students cannot see or apply to this position. Reopen it anytime.
                <?php endif; ?>
            </p>
        </div>

        <!-- Quick toggle -->
        <form method="GET" action="" class="banner-toggle">
            <?php if ($opp['status'] === 'open'): ?>
                <input type="hidden" name="id" value="<?php echo $opportunityId; ?>">
                <input type="hidden" name="action" value="close">
                <button type="submit" class="btn btn-secondary btn-sm"
                        onclick="return confirm('Close this opportunity? Students will no longer be able to apply.');">
                     Close Opportunity
                </button>
            <?php else: ?>
                <input type="hidden" name="id" value="<?php echo $opportunityId; ?>">
                <input type="hidden" name="action" value="open">
                <button type="submit" class="btn btn-primary btn-sm">
                     Reopen Opportunity
                </button>
            <?php endif; ?>
        </form>
    </div>

    <!-- Stats about this opportunity -->
    <div class="opp-stats">
        <div class="opp-stat">
            <div class="opp-stat-num"><?php echo $applicationCount; ?></div>
            <div class="opp-stat-lbl">Application<?php echo $applicationCount === 1 ? '' : 's'; ?></div>
        </div>
        <div class="opp-stat">
            <div class="opp-stat-num"><?php echo $assignedCount; ?></div>
            <div class="opp-stat-lbl">Assigned Student<?php echo $assignedCount === 1 ? '' : 's'; ?></div>
        </div>
        <div class="opp-stat">
            <div class="opp-stat-num"><?php echo (int)$opp['slots_available']; ?></div>
            <div class="opp-stat-lbl">Slots Available</div>
        </div>
    </div>

    <form method="POST" action="" class="opp-form">
        <?php echo csrfField(); ?>
        <input type="hidden" name="action" value="save">

        <!-- Position details -->
        <div class="form-card">
            <div class="card-section-title">Position Details</div>

            <div class="form-group">
                <label class="form-label" for="title">
                    Position Title <span class="required">*</span>
                </label>
                <input type="text" id="title" name="title" class="form-control"
                       value="<?php echo htmlspecialchars($values['title']); ?>"
                       maxlength="150" required>
            </div>

            <div class="form-group">
                <label class="form-label" for="description">
                    Description <span class="required">*</span>
                </label>
                <textarea id="description" name="description" class="form-control" rows="6"
                          required><?php echo htmlspecialchars($values['description']); ?></textarea>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label class="form-label" for="slots_available">
                        Slots Available <span class="required">*</span>
                    </label>
                    <input type="number" id="slots_available" name="slots_available" class="form-control"
                           value="<?php echo (int)$values['slots_available']; ?>"
                           min="1" max="100" required>
                </div>

                <div class="form-group">
                    <label class="form-label" for="academic_year">
                        Academic Year <span class="required">*</span>
                    </label>
                    <select id="academic_year" name="academic_year" class="form-control" required>
                        <?php foreach ($yearsList as $y): ?>
                            <option value="<?php echo htmlspecialchars($y); ?>"
                                    <?php echo ($values['academic_year'] === $y) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($y); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="form-group">
                <label class="form-label" for="status">
                    Status <span class="required">*</span>
                </label>
                <select id="status" name="status" class="form-control" required>
                    <option value="open"   <?php echo ($values['status'] === 'open')   ? 'selected' : ''; ?>> Open — students can apply</option>
                    <option value="closed" <?php echo ($values['status'] === 'closed') ? 'selected' : ''; ?>> Closed — hidden from students</option>
                </select>
                <div class="form-hint">
                    Closing is preferable to deleting — existing applications stay linked.
                </div>
            </div>
        </div>

        <!-- Placement details -->
        <div class="form-card">
            <div class="card-section-title">Placement Details</div>

            <div class="form-row">
                <div class="form-group">
                    <label class="form-label" for="start_date">
                        Start Date <span class="required">*</span>
                    </label>
                    <input type="date" id="start_date" name="start_date" class="form-control"
                           min="<?php echo htmlspecialchars($opp['start_date'] < $today && $values['start_date'] === $opp['start_date'] ? $opp['start_date'] : $today); ?>"
                           value="<?php echo htmlspecialchars($values['start_date']); ?>"
                           data-original-value="<?php echo htmlspecialchars($opp['start_date']); ?>" required>
                </div>

                <div class="form-group">
                    <label class="form-label" for="end_date">
                        End Date <span class="required">*</span>
                    </label>
                    <input type="date" id="end_date" name="end_date" class="form-control"
                           min="<?php echo htmlspecialchars($opp['end_date'] < $today && $values['end_date'] === $opp['end_date'] ? $opp['end_date'] : $today); ?>"
                           value="<?php echo htmlspecialchars($values['end_date']); ?>"
                           data-original-value="<?php echo htmlspecialchars($opp['end_date']); ?>" required>
                </div>
            </div>

            <div class="form-group">
                <label class="form-label" for="location">
                    Location <span class="required">*</span>
                </label>
                <input type="text" id="location" name="location" class="form-control"
                       value="<?php echo htmlspecialchars($values['location']); ?>" required>
            </div>
        </div>

        <!-- Supervisor -->
        <div class="form-card">
            <div class="card-section-title">Supervisor</div>

            <div class="form-row">
                <div class="form-group">
                    <label class="form-label" for="supervisor_name">
                        Supervisor Name <span class="required">*</span>
                    </label>
                    <input type="text" id="supervisor_name" name="supervisor_name" class="form-control"
                           value="<?php echo htmlspecialchars($values['supervisor_name']); ?>" required>
                </div>

                <div class="form-group">
                    <label class="form-label" for="supervisor_email">
                        Supervisor Email <span class="required">*</span>
                    </label>
                    <input type="email" id="supervisor_email" name="supervisor_email" class="form-control"
                           value="<?php echo htmlspecialchars($values['supervisor_email']); ?>" required>
                </div>
            </div>
        </div>

        <!-- Actions -->
        <div class="form-actions">
            <button type="submit" class="btn btn-primary">
                 Save Changes
            </button>
            <a href="<?php echo BASE_URL; ?>/employer/opportunities/list_opportunities.php"
               class="btn btn-secondary">
                Cancel
            </a>
        </div>
    </form>

    <!-- Danger zone -->
    <div class="danger-zone">
        <div class="dz-header">
            <h3> Danger Zone</h3>
        </div>
        <div class="dz-body">
            <?php if ($applicationCount > 0 || $assignedCount > 0): ?>
                <p>
                    This opportunity has
                    <?php if ($applicationCount): ?>
                        <strong><?php echo $applicationCount; ?> application<?php echo $applicationCount === 1 ? '' : 's'; ?></strong><?php echo $assignedCount ? ' and ' : ''; ?>
                    <?php endif; ?>
                    <?php if ($assignedCount): ?>
                        <strong><?php echo $assignedCount; ?> assigned internship<?php echo $assignedCount === 1 ? '' : 's'; ?></strong>
                    <?php endif; ?>
                    linked to it. It cannot be deleted without losing that history.
                    <strong>Close it instead</strong> — students will stop seeing it, but existing applications stay intact.
                </p>
            <?php else: ?>
                <p>
                    This opportunity has no applications or internships linked to it.
                    Deleting will permanently remove it.
                </p>
                <form method="POST" action=""
                      onsubmit="return confirm('Delete this opportunity permanently? This cannot be undone.');">
                    <?php echo csrfField(); ?>
                    <input type="hidden" name="action" value="delete">
                    <button type="submit" class="btn btn-danger">
                         Delete Opportunity
                    </button>
                </form>
            <?php endif; ?>
        </div>
    </div>
</div>

<style>
    .emp-edit-opp-page { max-width: 780px; margin: 0 auto; }

    .back-link {
        display: inline-block; margin-bottom: 16px;
        color: var(--accent-color); text-decoration: none;
        font-size: 14px; font-weight: 500;
    }
    .back-link:hover { text-decoration: underline; }

    /* Status banner */
    .status-banner {
        display: flex; align-items: center; gap: 16px;
        padding: 16px 22px; border-radius: 12px;
        border-left: 4px solid transparent;
        margin-bottom: 20px;
        flex-wrap: wrap;
    }
    .status-banner.status-open   { background: #EDF7F3; border-left-color: #7FB69E; }
    .status-banner.status-closed { background: var(--page-bg); border-left-color: var(--secondary-text); }

    .banner-icon { font-size: 28px; flex-shrink: 0; }
    .banner-text { flex: 1; min-width: 220px; }
    .banner-text strong { display: block; font-size: 15px; margin-bottom: 4px; color: var(--primary-text); }
    .banner-text p { margin: 0; font-size: 13.5px; color: var(--secondary-text); line-height: 1.5; }
    .banner-toggle { margin-left: auto; }

    /* Stats */
    .opp-stats {
        display: grid; grid-template-columns: repeat(3, 1fr);
        gap: 12px; margin-bottom: 20px;
    }
    .opp-stat {
        background: var(--card-bg); border: 1px solid var(--border-color);
        border-radius: 10px; padding: 14px 16px; text-align: center;
    }
    .opp-stat-num {
        font-size: 24px; font-weight: 700; color: var(--primary-text);
        line-height: 1.1;
    }
    .opp-stat-lbl {
        font-size: 12px; color: var(--secondary-text); margin-top: 4px;
        text-transform: uppercase; letter-spacing: 0.4px; font-weight: 600;
    }

    /* Form */
    .opp-form { display: flex; flex-direction: column; gap: 20px; }

    .form-card {
        background: var(--card-bg);
        border: 1px solid var(--border-color);
        border-radius: 12px;
        padding: 22px 24px;
    }
    .card-section-title {
        font-size: 13px; font-weight: 700;
        color: var(--accent-color);
        text-transform: uppercase; letter-spacing: 0.5px;
        margin: 0 0 16px 0;
        padding-bottom: 8px;
        border-bottom: 2px solid var(--accent-light, #E4ECF7);
    }

    .form-group { display: flex; flex-direction: column; gap: 4px; margin-bottom: 16px; }
    .form-group:last-child { margin-bottom: 0; }
    .form-label { font-size: 14px; font-weight: 600; color: var(--primary-text); }
    .required { color: var(--danger); }
    .form-hint { font-size: 12px; color: var(--secondary-text); margin-top: 2px; }

    .form-control {
        padding: 10px 14px;
        border: 1px solid var(--border-color);
        border-radius: 8px;
        font-size: 14px;
        font-family: inherit;
        background: white;
        color: var(--primary-text);
        width: 100%;
        transition: all 0.15s ease;
    }
    .form-control:focus {
        outline: none;
        border-color: var(--accent-color);
        box-shadow: 0 0 0 3px rgba(62, 98, 145, 0.1);
    }
    textarea.form-control { resize: vertical; font-family: inherit; min-height: 120px; }
    select.form-control { cursor: pointer; }

    .form-row { display: grid; grid-template-columns: 1fr 1fr; gap: 16px; }

    .form-actions {
        display: flex; gap: 12px; flex-wrap: wrap;
        padding-top: 8px;
        border-top: 1px solid var(--border-color);
        margin-top: 4px;
    }

    /* Danger zone */
    .danger-zone {
        margin-top: 26px;
        border: 1px solid #E8C5BC;
        border-radius: 12px;
        overflow: hidden;
        background: #FDF9F7;
    }
    .dz-header {
        background: #FDF0ED;
        padding: 12px 20px;
        border-bottom: 1px solid #E8C5BC;
    }
    .dz-header h3 {
        font-size: 14px; font-weight: 700;
        color: #8A4A3A; margin: 0;
        text-transform: uppercase; letter-spacing: 0.4px;
    }
    .dz-body { padding: 18px 20px; }
    .dz-body p {
        font-size: 13.5px; color: var(--primary-text);
        margin: 0 0 12px 0; line-height: 1.6;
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
    .btn-danger    { background: #D08770; color: white; border-color: #D08770; }
    .btn-danger:hover { background: #C0705A; border-color: #C0705A; }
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
        .emp-edit-opp-page { padding: 0 12px; }
        .form-card { padding: 18px 16px; }
        .form-row { grid-template-columns: 1fr; gap: 12px; }
        .form-actions { flex-direction: column; }
        .form-actions .btn { width: 100%; justify-content: center; }
        .status-banner { flex-direction: column; align-items: flex-start; }
        .banner-toggle { margin-left: 0; width: 100%; }
        .banner-toggle .btn { width: 100%; justify-content: center; }
        .opp-stats { grid-template-columns: 1fr 1fr; }
    }
</style>

<script>
(function () {
    var today = '<?php echo htmlspecialchars($today, ENT_QUOTES, 'UTF-8'); ?>';
    document.querySelectorAll('input[type="date"][data-original-value]').forEach(function (input) {
        var originalDate = input.getAttribute('data-original-value');
        input.addEventListener('focus', function () { input.min = today; });
        input.addEventListener('input', function () { input.min = today; });
        input.addEventListener('change', function () { input.min = today; });
        input.addEventListener('blur', function () {
            if (originalDate && originalDate < today && input.value === originalDate) input.min = originalDate;
        });
    });
})();
</script>

<?php require_once dirname(__DIR__, 2) . '/includes/footer.php'; ?>