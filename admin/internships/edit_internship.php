<?php
// admin/internships/edit_internship.php - Edit internship placement details

$pageTitle = 'Edit Internship';
$pageSubtitle = 'Update the placement details and workplace supervisor';

define('REQUIRE_LOGIN', true);
define('REQUIRE_ADMIN', true);

require_once dirname(__DIR__, 2) . '/config/config.php';
require_once dirname(__DIR__, 2) . '/config/database.php';
require_once dirname(__DIR__, 2) . '/includes/functions.php';
require_once dirname(__DIR__, 2) . '/includes/auth_check.php';
require_once dirname(__DIR__, 2) . '/includes/audit_log.php';

$internshipId = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if ($internshipId <= 0) {
    setFlash('error', 'Invalid internship ID.');
    redirect(BASE_URL . '/admin/internships/list_internships.php');
    exit;
}

$internship = dbFetchOne(
    "SELECT i.*, s.full_name AS student_name, s.student_number, s.faculty_id,
            f.faculty_name, e.company_name
     FROM internships i
     JOIN students s ON i.student_id = s.student_id
     JOIN faculties f ON s.faculty_id = f.faculty_id
     JOIN employers e ON i.employer_id = e.employer_id
     WHERE i.internship_id = ? AND i.is_deleted = 0",
    [$internshipId]
);

if (!$internship) {
    setFlash('error', 'Internship not found.');
    redirect(BASE_URL . '/admin/internships/list_internships.php');
    exit;
}

$facultyScope = getFacultyScope();
if ($facultyScope !== null && (int)$internship['faculty_id'] !== (int)$facultyScope) {
    setFlash('error', 'You do not have permission to edit that internship.');
    redirect(BASE_URL . '/admin/internships/list_internships.php');
    exit;
}

$errors = [];
$today = date('Y-m-d');
$form = [
    'title' => $internship['title'],
    'description' => $internship['description'] ?? '',
    'academic_year' => $internship['academic_year'],
    'start_date' => $internship['start_date'],
    'end_date' => $internship['end_date'],
    'location' => $internship['location'],
    'supervisor_name' => $internship['supervisor_name'],
    'supervisor_email' => $internship['supervisor_email'],
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach ($form as $field => $value) {
        $form[$field] = trim($_POST[$field] ?? '');
    }

    if (!validateCsrf()) {
        $errors[] = 'Security validation failed. Please try again.';
    } else {
        foreach (['title', 'academic_year', 'start_date', 'end_date', 'location', 'supervisor_name', 'supervisor_email'] as $requiredField) {
            if ($form[$requiredField] === '') {
                $errors[] = ucfirst(str_replace('_', ' ', $requiredField)) . ' is required.';
            }
        }

        if ($form['start_date'] !== '' && !validateDate($form['start_date'])) {
            $errors[] = 'Invalid start date format.';
        } elseif ($form['start_date'] !== $internship['start_date'] && !validateDateNotInPast($form['start_date'])) {
            $errors[] = 'Start date cannot be in the past.';
        }
        if ($form['end_date'] !== '' && !validateDate($form['end_date'])) {
            $errors[] = 'Invalid end date format.';
        } elseif ($form['end_date'] !== $internship['end_date'] && !validateDateNotInPast($form['end_date'])) {
            $errors[] = 'End date cannot be in the past.';
        }
        if ($form['start_date'] !== '' && $form['end_date'] !== ''
            && validateDate($form['start_date']) && validateDate($form['end_date'])
            && strtotime($form['end_date']) <= strtotime($form['start_date'])) {
            $errors[] = 'End date must be after the start date.';
        }
        if ($form['supervisor_email'] !== '' && !validateEmail($form['supervisor_email'])) {
            $errors[] = 'Please enter a valid supervisor email.';
        }
        if (strlen($form['title']) > 255) {
            $errors[] = 'Internship title cannot exceed 255 characters.';
        }
        if (strlen($form['academic_year']) > 20) {
            $errors[] = 'Academic year cannot exceed 20 characters.';
        }
        if (strlen($form['description']) > 10000) {
            $errors[] = 'Description cannot exceed 10000 characters.';
        }

        if (empty($errors)) {
            try {
                dbBeginTransaction();

                $currentScope = dbFetchOne(
                    "SELECT s.faculty_id
                     FROM internships i
                     JOIN students s ON i.student_id = s.student_id
                     WHERE i.internship_id = ? AND i.is_deleted = 0",
                    [$internshipId]
                );
                if (!$currentScope || ($facultyScope !== null && (int)$currentScope['faculty_id'] !== (int)$facultyScope)) {
                    throw new Exception('You do not have permission to edit that internship.');
                }

                $result = dbUpdate(
                    'internships',
                    [
                        'title' => $form['title'],
                        'description' => $form['description'],
                        'academic_year' => $form['academic_year'],
                        'start_date' => $form['start_date'],
                        'end_date' => $form['end_date'],
                        'location' => $form['location'],
                        'supervisor_name' => $form['supervisor_name'],
                        'supervisor_email' => $form['supervisor_email'],
                    ],
                    'internship_id = ? AND is_deleted = 0',
                    [$internshipId]
                );

                if ($result === false) {
                    throw new Exception('The internship could not be updated.');
                }

                logAction(
                    $_SESSION['user_id'],
                    'updated_internship',
                    'internship',
                    $internshipId,
                    "Updated internship details for {$internship['student_name']} at {$internship['company_name']}"
                );

                dbCommit();
                setFlash('success', 'Internship updated successfully.');
                redirect(BASE_URL . '/admin/internships/view_internship.php?id=' . $internshipId);
                exit;
            } catch (Exception $e) {
                dbRollback();
                error_log('Error updating internship: ' . $e->getMessage());
                $errors[] = $e->getMessage() === 'You do not have permission to edit that internship.'
                    ? $e->getMessage()
                    : 'An error occurred while updating the internship.';
            }
        }
    }
}

require_once dirname(__DIR__, 2) . '/includes/header.php';
?>

<div class="edit-internship-page">
    <div class="page-header-actions">
        <a href="<?php echo BASE_URL; ?>/admin/internships/view_internship.php?id=<?php echo $internshipId; ?>" class="btn btn-secondary">Back to Details</a>
    </div>

    <?php if (!empty($errors)): ?>
        <div class="alert alert-danger">
            <div class="alert-content">
                <div>
                    <strong>Please fix the following errors:</strong>
                    <ul>
                        <?php foreach ($errors as $error): ?>
                            <li><?php echo htmlspecialchars($error); ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <div class="card">
        <div class="card-header">
            <h3 class="card-title">Placement Details</h3>
            <span class="card-subtitle">
                <?php echo htmlspecialchars($internship['student_name']); ?> at <?php echo htmlspecialchars($internship['company_name']); ?>
            </span>
        </div>
        <form method="POST" action="" class="internship-form">
            <?php echo csrfField(); ?>

            <div class="form-group">
                <label class="form-label" for="title">Internship Title <span class="required">*</span></label>
                <input type="text" id="title" name="title" class="form-control" maxlength="255" value="<?php echo htmlspecialchars($form['title']); ?>" required>
            </div>

            <div class="form-group">
                <label class="form-label" for="description">Description</label>
                <textarea id="description" name="description" class="form-control" rows="5" maxlength="10000"><?php echo htmlspecialchars($form['description']); ?></textarea>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label class="form-label" for="academic_year">Academic Year <span class="required">*</span></label>
                    <input type="text" id="academic_year" name="academic_year" class="form-control" maxlength="20" value="<?php echo htmlspecialchars($form['academic_year']); ?>" required>
                </div>
                <div class="form-group">
                    <label class="form-label" for="location">Location <span class="required">*</span></label>
                    <input type="text" id="location" name="location" class="form-control" value="<?php echo htmlspecialchars($form['location']); ?>" required>
                </div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label class="form-label" for="start_date">Start Date <span class="required">*</span></label>
                    <input type="date" id="start_date" name="start_date" class="form-control" min="<?php echo htmlspecialchars($internship['start_date'] < $today && $form['start_date'] === $internship['start_date'] ? $internship['start_date'] : $today); ?>" value="<?php echo htmlspecialchars($form['start_date']); ?>" data-original-value="<?php echo htmlspecialchars($internship['start_date']); ?>" required>
                </div>
                <div class="form-group">
                    <label class="form-label" for="end_date">End Date <span class="required">*</span></label>
                    <input type="date" id="end_date" name="end_date" class="form-control" min="<?php echo htmlspecialchars($internship['end_date'] < $today && $form['end_date'] === $internship['end_date'] ? $internship['end_date'] : $today); ?>" value="<?php echo htmlspecialchars($form['end_date']); ?>" data-original-value="<?php echo htmlspecialchars($internship['end_date']); ?>" required>
                </div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label class="form-label" for="supervisor_name">Workplace Supervisor <span class="required">*</span></label>
                    <input type="text" id="supervisor_name" name="supervisor_name" class="form-control" value="<?php echo htmlspecialchars($form['supervisor_name']); ?>" required>
                </div>
                <div class="form-group">
                    <label class="form-label" for="supervisor_email">Supervisor Email <span class="required">*</span></label>
                    <input type="email" id="supervisor_email" name="supervisor_email" class="form-control" value="<?php echo htmlspecialchars($form['supervisor_email']); ?>" required>
                </div>
            </div>

            <div class="form-actions">
                <a href="<?php echo BASE_URL; ?>/admin/internships/view_internship.php?id=<?php echo $internshipId; ?>" class="btn btn-secondary">Cancel</a>
                <button type="submit" class="btn btn-primary">Save Changes</button>
            </div>
        </form>
    </div>
</div>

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

<style>
    .edit-internship-page { max-width: 900px; margin: 0 auto; }
    .page-header-actions { display: flex; justify-content: flex-end; margin-bottom: 16px; }
    .internship-form { padding: 20px; }
    .internship-form .form-group { margin-bottom: 18px; }
    .form-row { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 18px; }
    .form-actions { display: flex; justify-content: flex-end; gap: 10px; padding-top: 8px; }
    @media (max-width: 640px) { .form-row { grid-template-columns: 1fr; gap: 0; } .form-actions { flex-wrap: wrap; } }
</style>