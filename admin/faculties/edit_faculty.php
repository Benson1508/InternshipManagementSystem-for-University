<?php
$pageTitle = 'Edit Faculty';
$pageSubtitle = 'Update a faculty name';

define('REQUIRE_LOGIN', true);
define('REQUIRE_MAIN_ADMIN', true);

require_once dirname(__DIR__, 2) . '/config/config.php';
require_once dirname(__DIR__, 2) . '/config/database.php';
require_once dirname(__DIR__, 2) . '/includes/functions.php';
require_once dirname(__DIR__, 2) . '/includes/auth_check.php';

$facultyId = (int)($_GET['id'] ?? $_POST['faculty_id'] ?? 0);
$faculty = $facultyId > 0
    ? dbFetchOne('SELECT faculty_id, faculty_name FROM faculties WHERE faculty_id = ?', [$facultyId])
    : null;

if (!$faculty) {
    setFlash('error', 'The selected faculty could not be found.');
    redirect(BASE_URL . '/admin/faculties/list_faculties.php');
}

$errors = [];
$facultyName = $faculty['faculty_name'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $facultyName = trim($_POST['faculty_name'] ?? '');

    if (!validateCsrf()) {
        $errors[] = 'Security validation failed. Please try again.';
    } elseif ($facultyName === '') {
        $errors[] = 'Faculty name is required.';
    } elseif (strlen($facultyName) < 3) {
        $errors[] = 'Faculty name must be at least 3 characters long.';
    } elseif (dbFetchOne(
        'SELECT faculty_id FROM faculties WHERE LOWER(faculty_name) = LOWER(?) AND faculty_id <> ?',
        [$facultyName, $facultyId]
    )) {
        $errors[] = 'A faculty with this name already exists.';
    }

    if (!$errors) {
        try {
            dbBeginTransaction();
            if (!dbUpdate('faculties', ['faculty_name' => $facultyName], 'faculty_id = ?', [$facultyId])) {
                throw new RuntimeException('Faculty update query failed.');
            }
            logAction(
                (int)$_SESSION['user_id'],
                'updated_faculty',
                'faculty',
                $facultyId,
                'Updated faculty name to: ' . $facultyName
            );
            if (!dbCommit()) {
                throw new RuntimeException('Faculty update transaction could not be committed.');
            }
            setFlash('success', 'Faculty updated successfully.');
            redirect(BASE_URL . '/admin/faculties/list_faculties.php');
        } catch (Throwable $e) {
            if (db()->inTransaction()) {
                dbRollback();
            }
            error_log('Error updating faculty ' . $facultyId . ': ' . $e->getMessage());
            $errors[] = 'The faculty could not be updated. Please try again.';
        }
    }
}

require_once dirname(__DIR__, 2) . '/includes/header.php';
?>

<div class="card" style="max-width: 700px; margin: 0 auto;">
    <div class="card-header">
        <h3 class="card-title">Edit Faculty</h3>
        <a href="<?php echo BASE_URL; ?>/admin/faculties/list_faculties.php" class="btn btn-sm btn-secondary">
            Back to Faculties
        </a>
    </div>

    <?php if ($errors): ?>
        <div class="alert alert-danger" role="alert">
            <?php foreach ($errors as $error): ?>
                <p><?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></p>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <form method="POST" action="" class="form">
        <?php echo csrfField(); ?>
        <input type="hidden" name="faculty_id" value="<?php echo $facultyId; ?>">
        <div class="form-group">
            <label class="form-label" for="faculty_name">Faculty Name</label>
            <input type="text" id="faculty_name" name="faculty_name" class="form-control"
                   value="<?php echo htmlspecialchars($facultyName, ENT_QUOTES, 'UTF-8'); ?>"
                   required minlength="3" autofocus>
        </div>
        <div class="form-actions">
            <button type="submit" class="btn btn-primary">Save Changes</button>
            <a href="<?php echo BASE_URL; ?>/admin/faculties/list_faculties.php" class="btn btn-secondary">Cancel</a>
        </div>
    </form>
</div>

<?php require_once dirname(__DIR__, 2) . '/includes/footer.php'; ?>
