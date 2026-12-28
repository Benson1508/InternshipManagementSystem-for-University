<?php
$pageTitle = 'Bulk Upload Employers';
$pageSubtitle = 'Create employer accounts from a CSV file';

define('REQUIRE_LOGIN', true);
define('REQUIRE_MAIN_ADMIN', true);

require_once dirname(__DIR__, 2) . '/config/config.php';
require_once dirname(__DIR__, 2) . '/config/database.php';
require_once dirname(__DIR__, 2) . '/includes/functions.php';
require_once dirname(__DIR__, 2) . '/includes/auth_check.php';
require_once dirname(__DIR__, 2) . '/includes/audit_log.php';
require_once dirname(__DIR__, 2) . '/includes/employer_import.php';

$errors = [];
$uploadError = '';
$step = 'upload';
$result = null;
$importedRows = [];
$passwordDelivery = $_POST['password_delivery'] ?? 'company';
$previewToken = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'upload') {
    if (!validateCsrf()) {
        $errors[] = 'Security validation failed. Please try again.';
    }

    $passwordDelivery = (string)($_POST['password_delivery'] ?? 'company');
    if (!in_array($passwordDelivery, ['company', 'supervisor'], true)) {
        $errors[] = 'Choose a valid one-time password delivery address.';
    }

    if (!$errors) {
        if (!isset($_FILES['import_file']) || $_FILES['import_file']['error'] === UPLOAD_ERR_NO_FILE) {
            $uploadError = 'Choose a CSV file to upload.';
        } elseif ($_FILES['import_file']['error'] !== UPLOAD_ERR_OK) {
            $uploadError = 'The upload failed. Please try again with a smaller CSV file.';
        } elseif ($_FILES['import_file']['size'] > 5 * 1024 * 1024) {
            $uploadError = 'The CSV file must be no larger than 5 MB.';
        } elseif (strtolower(pathinfo($_FILES['import_file']['name'], PATHINFO_EXTENSION)) !== 'csv') {
            $uploadError = 'Only CSV files are supported.';
        } else {
            try {
                $result = parseEmployerCsv($_FILES['import_file']['tmp_name'], $passwordDelivery);
                $previewToken = bin2hex(random_bytes(24));
                $_SESSION['employer_import_previews'][$previewToken] = $result;
                $step = 'preview';
            } catch (Throwable $e) {
                error_log('Employer CSV preview failed: ' . $e->getMessage());
                $uploadError = $e instanceof EmployerImportException
                    ? $e->getMessage()
                    : 'The CSV could not be processed. Please check the file and try again.';
            }
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'import') {
    if (!validateCsrf()) {
        $errors[] = 'Security validation failed. Please try again.';
    }

    $previewToken = (string)($_POST['preview_token'] ?? '');
    $preview = $_SESSION['employer_import_previews'][$previewToken] ?? null;
    if (!$errors && (!preg_match('/^[a-f0-9]{48}$/', $previewToken) || !is_array($preview) || empty($preview['rows']))) {
        $errors[] = 'The preview has expired. Upload the CSV again.';
    }

    if (!$errors) {
        try {
            $importedRows = importEmployerRows($preview['rows'], $preview['password_delivery'], (int)$_SESSION['user_id']);
            unset($_SESSION['employer_import_previews'][$previewToken]);
            $_SESSION['bulk_imported_employers'] = $importedRows;
            redirect(BASE_URL . '/admin/employers/bulk_upload.php?done=1');
            exit;
        } catch (Throwable $e) {
            error_log('Bulk employer import failed: ' . $e->getMessage());
            $errors[] = $e instanceof EmployerImportException
                ? $e->getMessage()
                : 'The import could not be completed. No employers were created; review the CSV and try again.';
            $result = $preview;
            $passwordDelivery = $preview['password_delivery'] ?? 'company';
            $step = 'preview';
        }
    }
}

if ($step === 'upload' && isset($_GET['done']) && $_GET['done'] === '1') {
    $importedRows = $_SESSION['bulk_imported_employers'] ?? [];
    unset($_SESSION['bulk_imported_employers']);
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
            <h1><?php echo count($importedRows); ?> employer<?php echo count($importedRows) === 1 ? '' : 's'; ?> imported</h1>
            <p>One-time password delivery: <?php echo $emailSentCount; ?> email<?php echo $emailSentCount === 1 ? '' : 's'; ?> sent, <?php echo $emailFailedCount; ?> failed. Temporary passwords are shown only once; download the file and store it securely.</p>
        </div>
        <?php if ($importedRows): ?>
            <div class="results-actions">
                <button type="button" class="btn btn-primary" onclick="downloadEmployerPasswords()">Download Passwords (CSV)</button>
            </div>
            <div class="card table-wrapper">
                <table>
                    <thead><tr><th>Company</th><th>Company Email</th><th>Login Email</th><th>Password Email</th><th>One-time Password</th></tr></thead>
                    <tbody>
                    <?php foreach ($importedRows as $row): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($row['company_name']); ?></td>
                            <td><?php echo htmlspecialchars($row['company_email']); ?></td>
                            <td><?php echo htmlspecialchars($row['login_email']); ?></td>
                            <td><?php echo !empty($row['email_sent']) ? 'Sent' : 'Failed - use password CSV'; ?></td>
                            <td><code><?php echo htmlspecialchars($row['temp_password']); ?></code></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <script>
            var importedEmployers = <?php echo json_encode($importedRows, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
            function downloadEmployerPasswords() {
                var rows = [['Company', 'Company Email', 'Login Email', 'One-time Password']];
                importedEmployers.forEach(function (employer) {
                    rows.push([employer.company_name, employer.company_email, employer.login_email, employer.temp_password]);
                });
                var csv = rows.map(function (row) {
                    return row.map(function (value) {
                        var text = String(value == null ? '' : value);
                        return '"' + text.replace(/"/g, '""') + '"';
                    }).join(',');
                }).join('\r\n');
                var link = document.createElement('a');
                link.href = URL.createObjectURL(new Blob(["\uFEFF" + csv], {type: 'text/csv;charset=utf-8'}));
                link.download = 'employer_one_time_passwords.csv';
                document.body.appendChild(link);
                link.click();
                document.body.removeChild(link);
                URL.revokeObjectURL(link.href);
            }
            </script>
        <?php endif; ?>
        <a class="btn btn-secondary" href="<?php echo BASE_URL; ?>/admin/employers/list_employers.php">View Employers</a>

    <?php elseif ($step === 'preview' && $result): ?>
        <div class="page-intro">
            <h1>Preview Employer Import</h1>
            <p><?php echo (int)$result['ready_count']; ?> ready, <?php echo (int)$result['error_count']; ?> with errors. Rows with errors will not be imported.</p>
        </div>
        <?php if ($errors): ?>
            <div class="alert alert-danger"><?php echo htmlspecialchars(implode(' ', $errors)); ?></div>
        <?php endif; ?>
        <div class="card table-wrapper">
            <table>
                <thead><tr><th>Row</th><th>Company</th><th>Industry</th><th>Contact</th><th>Company Email</th><th>Supervisor Email</th><th>Login Email</th><th>Attendance latitude</th><th>Attendance longitude</th><th>Radius (m)</th><th>Status</th></tr></thead>
                <tbody>
                <?php foreach ($result['rows'] as $row): ?>
                    <tr>
                        <td><?php echo (int)$row['line_number']; ?></td>
                        <td><?php echo htmlspecialchars($row['company_name']); ?></td>
                        <td><?php echo htmlspecialchars($row['industry']); ?></td>
                        <td><?php echo htmlspecialchars($row['contact_name']); ?></td>
                        <td><?php echo htmlspecialchars($row['contact_email']); ?></td>
                        <td><?php echo htmlspecialchars($row['industrial_supervisor_email']); ?></td>
                        <td><?php echo htmlspecialchars($row['login_email']); ?></td>
                        <td><?php echo $row['latitude'] === null ? '' : htmlspecialchars((string)$row['latitude']); ?></td>
                        <td><?php echo $row['longitude'] === null ? '' : htmlspecialchars((string)$row['longitude']); ?></td>
                        <td><?php echo htmlspecialchars((string)$row['allowed_radius_m']); ?></td>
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
                <input type="hidden" name="preview_token" value="<?php echo htmlspecialchars($previewToken); ?>">
                <button type="submit" class="btn btn-primary" onclick="return confirm('Create <?php echo (int)$result['ready_count']; ?> employer account(s) and email their one-time passwords?')">
                    Import <?php echo (int)$result['ready_count']; ?> Employers
                </button>
                <a class="btn btn-secondary" href="<?php echo BASE_URL; ?>/admin/employers/bulk_upload.php">Cancel</a>
            </form>
        <?php else: ?>
            <div class="alert alert-warning">There are no valid rows to import.</div>
            <a class="btn btn-secondary" href="<?php echo BASE_URL; ?>/admin/employers/bulk_upload.php">Upload Another CSV</a>
        <?php endif; ?>

    <?php else: ?>
        <div class="page-intro">
            <h1>Bulk Upload Employers</h1>
            <p>Upload a CSV to create multiple employer accounts. Each account receives a generated one-time password by email and must change it after signing in.</p>
        </div>
        <?php if ($errors || $uploadError): ?>
            <div class="alert alert-danger"><?php echo htmlspecialchars(implode(' ', $errors) . ' ' . $uploadError); ?></div>
        <?php endif; ?>
        <div class="alert alert-info">
            Required CSV columns: <strong>Company Name, Industry, Contact Name, Company Email, Contact Phone</strong>.
            Industrial Supervisor Email is optional when sending passwords to company email and required when sending them to supervisors.
            Optional columns: Website, Address, Consent Listed, Latitude, Longitude, Allowed Radius (m).
            Latitude and longitude must be supplied together. The allowed radius defaults to 200 metres.
        </div>
        <div class="card">
            <form method="POST" enctype="multipart/form-data">
                <?php echo csrfField(); ?>
                <input type="hidden" name="action" value="upload">
                <div class="form-group">
                    <label for="import_file">CSV file (maximum 5 MB, 500 rows)</label>
                    <input type="file" name="import_file" id="import_file" accept=".csv,text/csv" required>
                </div>
                <div class="form-group">
                    <label for="password_delivery">Send one-time passwords to</label>
                    <select name="password_delivery" id="password_delivery" required>
                        <option value="company" <?php echo $passwordDelivery === 'company' ? 'selected' : ''; ?>>Company email</option>
                        <option value="supervisor" <?php echo $passwordDelivery === 'supervisor' ? 'selected' : ''; ?>>Industrial supervisor email</option>
                    </select>
                </div>
                <button type="submit" class="btn btn-primary">Preview CSV</button>
                <button type="button" class="btn btn-secondary" onclick="downloadEmployerTemplate()">Download Sample CSV</button>
            </form>
        </div>
        <script>
        function downloadEmployerTemplate() {
            var content = [
                ['Company Name', 'Industry', 'Contact Name', 'Company Email', 'Industrial Supervisor Email', 'Contact Phone', 'Website', 'Address', 'Consent Listed', 'Latitude', 'Longitude', 'Allowed Radius (m)'],
                ['Example Company Ltd', 'Technology', 'Jane Doe', 'company@example.com', 'jane.doe@example.com', '0700000000', 'https://example.com', 'Kampala', 'no', '', '', '']
            ].map(function (row) {
                return row.map(function (value) { return '"' + value.replace(/"/g, '""') + '"'; }).join(',');
            }).join('\r\n');
            var link = document.createElement('a');
            link.href = URL.createObjectURL(new Blob(["\uFEFF" + content], {type: 'text/csv;charset=utf-8'}));
            link.download = 'employer_import_template.csv';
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
.table-wrapper{overflow-x:auto}table{width:100%;border-collapse:collapse}th,td{text-align:left;padding:10px;border-bottom:1px solid var(--border-color);vertical-align:top}
.results-actions{margin:15px 0}.alert{padding:12px 16px;margin:14px 0;border-radius:8px}.alert-info{background:#eef6ff}.alert-danger{background:#fff0f0}.alert-warning{background:#fff7e6}
</style>

<?php require_once dirname(__DIR__, 2) . '/includes/footer.php'; ?>
