<?php
$pageTitle = 'Bulk Upload Students';
$pageSubtitle = 'Create student accounts from a CSV or Excel file';

define('REQUIRE_LOGIN', true);
define('REQUIRE_ADMIN', true);

require_once dirname(__DIR__, 2) . '/config/config.php';
require_once dirname(__DIR__, 2) . '/config/database.php';
require_once dirname(__DIR__, 2) . '/includes/functions.php';
require_once dirname(__DIR__, 2) . '/includes/auth_check.php';
require_once dirname(__DIR__, 2) . '/includes/audit_log.php';
require_once dirname(__DIR__, 2) . '/includes/student_import.php';

$facultyScope = getFacultyScope();
$isMainAdmin = ($facultyScope === null);
$faculties = $isMainAdmin
    ? dbFetchAll('SELECT faculty_id, faculty_name FROM faculties ORDER BY faculty_name')
    : dbFetchAll('SELECT faculty_id, faculty_name FROM faculties WHERE faculty_id = ?', [$facultyScope]);

$errors = [];
$uploadError = '';
$step = 'upload';
$result = null;
$defaultFacultyId = $isMainAdmin ? 0 : (int)$facultyScope;
$importedRows = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'upload') {
    if (!validateCsrf()) {
        $errors[] = 'Security validation failed. Please try again.';
    }

    if ($isMainAdmin) {
        $defaultFacultyId = (int)($_POST['default_faculty_id'] ?? 0);
        if ($defaultFacultyId > 0 && !dbFetchOne('SELECT faculty_id FROM faculties WHERE faculty_id = ?', [$defaultFacultyId])) {
            $errors[] = 'Choose a valid faculty.';
        }
    }

    if (!$errors) {
        if (!isset($_FILES['import_file']) || $_FILES['import_file']['error'] === UPLOAD_ERR_NO_FILE) {
            $uploadError = 'Choose a CSV or Excel file to upload.';
        } elseif ($_FILES['import_file']['error'] !== UPLOAD_ERR_OK) {
            $uploadError = 'The upload failed. Please try again with a smaller file.';
        } elseif ($_FILES['import_file']['size'] > 5 * 1024 * 1024) {
            $uploadError = 'The file must be no larger than 5 MB.';
        } else {
            $extension = strtolower(pathinfo($_FILES['import_file']['name'], PATHINFO_EXTENSION));
            try {
                $result = parseStudentImportFile(
                    $_FILES['import_file']['tmp_name'],
                    $extension,
                    $defaultFacultyId,
                    $facultyScope
                );
                $previewToken = bin2hex(random_bytes(24));
                $_SESSION['student_import_previews'][$previewToken] = $result;
                $step = 'preview';
            } catch (Throwable $e) {
                error_log('Student file preview failed: ' . $e->getMessage());
                $uploadError = $e instanceof StudentImportException
                    ? $e->getMessage()
                    : 'The CSV or Excel file could not be processed. Please check the file and try again.';
            }
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'import') {
    if (!validateCsrf()) {
        $errors[] = 'Security validation failed. Please try again.';
    }

    $previewToken = (string)($_POST['preview_token'] ?? '');
    $preview = $_SESSION['student_import_previews'][$previewToken] ?? null;
    if (!$errors && (!preg_match('/^[a-f0-9]{48}$/', $previewToken) || !is_array($preview) || empty($preview['rows']))) {
        $errors[] = 'The preview has expired. Upload the file again.';
    }

    if (!$errors) {
        try {
            $importedRows = importStudentRows($preview['rows'], (int)$_SESSION['user_id']);
            unset($_SESSION['student_import_previews'][$previewToken]);
            $_SESSION['bulk_imported_students'] = $importedRows;
            redirect(BASE_URL . '/admin/students/bulk_upload.php?done=1');
            exit;
        } catch (Throwable $e) {
            error_log('Bulk student import failed: ' . $e->getMessage());
            $errors[] = $e instanceof StudentImportException
                ? $e->getMessage()
                : 'The import could not be completed. No students were created; please review the file and try again.';
            $result = $preview;
            $step = 'preview';
        }
    }
}

if ($step === 'upload' && isset($_GET['done']) && $_GET['done'] === '1') {
    $importedRows = $_SESSION['bulk_imported_students'] ?? [];
    unset($_SESSION['bulk_imported_students']);
    $step = 'done';
}

require_once dirname(__DIR__, 2) . '/includes/header.php';
?>

<div class="bulk-upload-page">
    <?php if ($step === 'done'): ?>
        <?php
        $emailSentCount = count(array_filter($importedRows, static function ($row) { return !empty($row['email_sent']); }));
        $emailFailedCount = count($importedRows) - $emailSentCount;
        ?>
        <div class="page-intro">
            <h1><?php echo count($importedRows); ?> student<?php echo count($importedRows) === 1 ? '' : 's'; ?> imported</h1>
            <p>Password delivery: <?php echo $emailSentCount; ?> email<?php echo $emailSentCount === 1 ? '' : 's'; ?> sent, <?php echo $emailFailedCount; ?> failed. Save the password CSV now; temporary passwords are shown only once.</p>
        </div>
        <?php if ($importedRows): ?>
            <div class="results-actions">
                <button type="button" class="btn btn-primary" onclick="downloadPasswordsCSV()">Download Passwords (CSV)</button>
            </div>
            <div class="card table-wrapper">
                <table id="resultsTable">
                    <thead><tr><th>Name</th><th>Email</th><th>Password Email</th><th>Temporary Password</th></tr></thead>
                    <tbody>
                    <?php foreach ($importedRows as $row): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($row['full_name']); ?></td>
                            <td><?php echo htmlspecialchars($row['email']); ?></td>
                            <td><?php echo !empty($row['email_sent']) ? 'Sent' : 'Failed - use password CSV'; ?></td>
                            <td><code><?php echo htmlspecialchars($row['temp_password']); ?></code></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <script>
            var importedStudents = <?php echo json_encode($importedRows, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
            function downloadPasswordsCSV() {
                var rows = [['Full Name', 'Email', 'Temporary Password']];
                importedStudents.forEach(function (student) {
                    rows.push([student.full_name, student.email, student.temp_password]);
                });
                var csv = rows.map(function (row) {
                    return row.map(function (value) {
                        var text = String(value == null ? '' : value);
                        return '"' + text.replace(/"/g, '""') + '"';
                    }).join(',');
                }).join('\r\n');
                var link = document.createElement('a');
                link.href = URL.createObjectURL(new Blob(["\uFEFF" + csv], {type: 'text/csv;charset=utf-8'}));
                link.download = 'student_temporary_passwords_' + new Date().toISOString().slice(0, 10) + '.csv';
                document.body.appendChild(link);
                link.click();
                document.body.removeChild(link);
                URL.revokeObjectURL(link.href);
            }
            </script>
        <?php else: ?>
            <div class="alert alert-warning">No student accounts were created.</div>
        <?php endif; ?>
        <a class="btn btn-secondary" href="<?php echo BASE_URL; ?>/admin/students/bulk_upload.php">Upload Another File</a>
        <a class="btn btn-secondary" href="<?php echo BASE_URL; ?>/admin/students/list_students.php">View Students</a>

    <?php elseif ($step === 'preview' && $result): ?>
        <div class="page-intro">
            <h1>Preview Student Import</h1>
            <p>Review the rows before creating accounts. Rows with errors will not be imported.</p>
        </div>
        <?php if ($errors || $uploadError): ?>
            <div class="alert alert-danger"><?php echo htmlspecialchars(implode(' ', $errors) . ' ' . $uploadError); ?></div>
        <?php endif; ?>
        <div class="summary-grid">
            <div class="summary-card"><strong><?php echo (int)$result['row_count']; ?></strong><span>Rows found</span></div>
            <div class="summary-card"><strong><?php echo (int)$result['ready_count']; ?></strong><span>Ready to import</span></div>
            <div class="summary-card"><strong><?php echo (int)$result['error_count']; ?></strong><span>Skipped</span></div>
        </div>
        <div class="card table-wrapper">
            <table>
                <thead><tr><th>File Row</th><th>Name</th><th>Email</th><th>Student Number</th><th>Registration Number</th><th>Course</th><th>Faculty</th><th>Phone</th><th>Result</th></tr></thead>
                <tbody>
                <?php foreach ($result['rows'] as $row): ?>
                    <tr>
                        <td><?php echo (int)$row['line_number']; ?></td>
                        <td><?php echo htmlspecialchars($row['full_name']); ?></td>
                        <td><?php echo htmlspecialchars($row['email']); ?></td>
                        <td><?php echo htmlspecialchars($row['student_number']); ?></td>
                        <td><?php echo htmlspecialchars($row['registration_number']); ?></td>
                        <td><?php echo htmlspecialchars($row['course']); ?></td>
                        <td><?php echo htmlspecialchars($row['faculty_name']); ?></td>
                        <td><?php echo htmlspecialchars($row['phone']); ?></td>
                        <td><?php echo $row['status'] === 'ready' ? 'Ready' : htmlspecialchars($row['message']); ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php if ($result['ready_count'] > 0): ?>
            <form method="POST" action="">
                <?php echo csrfField(); ?>
                <input type="hidden" name="action" value="import">
                <input type="hidden" name="preview_token" value="<?php echo htmlspecialchars($previewToken ?? ''); ?>">
                <button type="submit" class="btn btn-primary" onclick="return confirm('Create <?php echo (int)$result['ready_count']; ?> student account(s) and email their temporary passwords?')">
                    Import <?php echo (int)$result['ready_count']; ?> Students
                </button>
                <a class="btn btn-secondary" href="<?php echo BASE_URL; ?>/admin/students/bulk_upload.php">Cancel</a>
            </form>
        <?php else: ?>
            <div class="alert alert-warning">There are no valid rows to import.</div>
            <a class="btn btn-secondary" href="<?php echo BASE_URL; ?>/admin/students/bulk_upload.php">Upload Another File</a>
        <?php endif; ?>

    <?php else: ?>
        <div class="page-intro">
            <h1>Bulk Upload Students</h1>
            <p>Upload a CSV or Excel workbook to create student accounts. Each student receives a temporary password by email and must change it after signing in.</p>
        </div>
        <?php if ($errors || $uploadError): ?>
            <div class="alert alert-danger"><?php echo htmlspecialchars(implode(' ', $errors) . ' ' . $uploadError); ?></div>
        <?php endif; ?>
        <div class="alert alert-info">
            Required columns: <strong>Full Name, Email, Student Number, Registration Number, Course, Phone</strong>.
            Add a Faculty column or select a default faculty below.
            For Excel files, put the headers and student rows on the first worksheet and replace formulas with their values.
            Keep student numbers and phone numbers as text or format them as 10 digits to preserve leading zeroes.
            Student numbers and phone numbers must each be 10 digits; registration number must match the system format.
        </div>
        <div class="card">
            <form method="POST" enctype="multipart/form-data">
                <?php echo csrfField(); ?>
                <input type="hidden" name="action" value="upload">
                <div class="form-group">
                    <label for="import_file">CSV or Excel file (maximum 5 MB, 500 rows)</label>
                    <input type="file" name="import_file" id="import_file"
                           accept=".csv,.xlsx,.xls,text/csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,application/vnd.ms-excel" required>
                </div>
                <?php if ($isMainAdmin): ?>
                    <div class="form-group">
                        <label for="default_faculty_id">Default faculty (used when the Faculty column is blank)</label>
                        <select name="default_faculty_id" id="default_faculty_id">
                            <option value="0">Choose in uploaded file</option>
                            <?php foreach ($faculties as $faculty): ?>
                                <option value="<?php echo (int)$faculty['faculty_id']; ?>" <?php echo $defaultFacultyId === (int)$faculty['faculty_id'] ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($faculty['faculty_name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                <?php else: ?>
                    <p>Students will be assigned to your faculty: <strong><?php echo htmlspecialchars($faculties[0]['faculty_name'] ?? ''); ?></strong>.</p>
                <?php endif; ?>
                <button type="submit" class="btn btn-primary">Preview File</button>
                <button type="button" class="btn btn-secondary" onclick="downloadStudentTemplate()">Download Sample CSV</button>
            </form>
        </div>
        <script>
        function downloadStudentTemplate() {
            var content = [
                ['Full Name', 'Email', 'Student Number', 'Registration Number', 'Course', 'Faculty', 'Phone'],
                ['Jane Doe', 'jane.doe@example.com', '1234567890', '24/U/2675/GIW/PS', 'Information Systems', <?php echo json_encode($faculties[0]['faculty_name'] ?? 'Faculty'); ?>, '0700000000']
            ].map(function (row) {
                return row.map(function (value) { return '"' + value.replace(/"/g, '""') + '"'; }).join(',');
            }).join('\r\n');
            var link = document.createElement('a');
            link.href = URL.createObjectURL(new Blob(["\uFEFF" + content], {type: 'text/csv;charset=utf-8'}));
            link.download = 'student_import_template.csv';
            document.body.appendChild(link);
            link.click();
            document.body.removeChild(link);
            URL.revokeObjectURL(link.href);
        }
        </script>
    <?php endif; ?>
</div>

<style>
.bulk-upload-page{max-width:1200px;margin:0 auto}.page-intro{margin-bottom:20px}.page-intro h1{margin:0 0 8px}.page-intro p{margin:0;line-height:1.6}
.card{background:var(--card-bg);border:1px solid var(--border-color);border-radius:12px;padding:22px;margin:18px 0}
.form-group{display:flex;flex-direction:column;gap:8px;margin-bottom:18px}.form-group input,.form-group select{max-width:520px;padding:10px}
.summary-grid{display:flex;gap:12px;margin:16px 0}.summary-card{background:var(--card-bg);border:1px solid var(--border-color);border-radius:8px;padding:14px 20px;display:flex;gap:10px}
.table-wrapper{overflow-x:auto}table{width:100%;border-collapse:collapse}th,td{text-align:left;padding:10px;border-bottom:1px solid var(--border-color);vertical-align:top}
.results-actions{margin:15px 0}.alert{padding:12px 16px;margin:14px 0;border-radius:8px}.alert-info{background:#eef6ff}.alert-danger{background:#fff0f0}.alert-warning{background:#fff7e6}
</style>

<?php require_once dirname(__DIR__, 2) . '/includes/footer.php'; ?>
