<?php
// admin/supervisors/bulk_upload.php
// Import university supervisors from a CSV, XLSX, or DOCX file.

$pageTitle = 'Bulk Upload Supervisors';
$pageSubtitle = 'Import multiple supervisors from a document';

define('REQUIRE_LOGIN', true);
define('REQUIRE_MAIN_ADMIN', true);

require_once dirname(__DIR__, 2) . '/config/config.php';
require_once dirname(__DIR__, 2) . '/config/database.php';
require_once dirname(__DIR__, 2) . '/includes/functions.php';
require_once dirname(__DIR__, 2) . '/includes/auth_check.php';
require_once dirname(__DIR__, 2) . '/includes/audit_log.php';
require_once dirname(__DIR__, 2) . '/includes/supervisor_import.php';

// ============================================
// Faculties for the "default faculty" dropdown
// ============================================
$faculties = dbFetchAll(
    "SELECT faculty_id, faculty_name FROM faculties ORDER BY faculty_name"
);

// ============================================
// Page state
// ============================================
$step        = 'upload';      // 'upload' | 'preview' | 'done'
$errors      = [];
$uploadError = null;
$result      = null;          // parse result
$defaultFacultyId = 0;

// ============================================
// Handle file upload (Step 1 -> 2)
// ============================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'upload') {

    if (!validateCsrf()) {
        $errors[] = 'Security validation failed. Please try again.';
    }

    $defaultFacultyId = isset($_POST['default_faculty_id']) ? (int)$_POST['default_faculty_id'] : 0;

    if (empty($errors)) {
        if (!isset($_FILES['import_file']) || $_FILES['import_file']['error'] === UPLOAD_ERR_NO_FILE) {
            $uploadError = 'Please choose a file to upload.';
        } elseif ($_FILES['import_file']['error'] === UPLOAD_ERR_INI_SIZE
               || $_FILES['import_file']['error'] === UPLOAD_ERR_FORM_SIZE) {
            $uploadError = 'File is larger than the server allows. Please upload a smaller file.';
        } elseif ($_FILES['import_file']['error'] !== UPLOAD_ERR_OK) {
            $uploadError = 'File upload failed (error code ' . $_FILES['import_file']['error'] . ').';
        } else {
            $file = $_FILES['import_file'];
            $ext  = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));

            $allowedExt = ['csv', 'xlsx', 'xls', 'docx'];
            if (!in_array($ext, $allowedExt, true)) {
                $uploadError = 'Unsupported file type. Please upload one of: ' . strtoupper(implode(', ', $allowedExt)) . '.';
            } elseif ($file['size'] > 5 * 1024 * 1024) {
                $uploadError = 'File is larger than 5MB.';
            } else {
                try {
                    $result = parseSupervisorFile($file['tmp_name'], $ext);
                    $step   = 'preview';
                } catch (Throwable $e) {
                    $uploadError = $e->getMessage();
                }
            }
        }
    }
}

// ============================================
// Handle import (Step 2 -> 3)
// ============================================
$importedRows = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'import') {

    if (!validateCsrf()) {
        $errors[] = 'Security validation failed. Please try again.';
    }

    $defaultFacultyId = isset($_POST['default_faculty_id']) ? (int)$_POST['default_faculty_id'] : 0;

    $payloadRaw = $_POST['preview_payload'] ?? '';
    $payload    = json_decode(base64_decode($payloadRaw), true);

    if (!is_array($payload) || empty($payload['rows'])) {
        $errors[] = 'No preview data was received. Please upload the file again.';
    } else {
        try {
            $importedRows = importSupervisorRows($payload['rows'], $defaultFacultyId, $_SESSION['user_id']);

            // Store for the "done" view
            $_SESSION['bulk_imported_supervisors'] = $importedRows;

            // Redirect so a refresh doesn't re-import
            redirect(BASE_URL . '/admin/supervisors/bulk_upload.php?done=1');
            exit;

        } catch (Throwable $e) {
            error_log('Bulk import transaction failed: ' . $e->getMessage());
            $errors[] = 'An error occurred while importing. No supervisors were created.';
        }
    }
}

// ============================================
// Display: "done" step (after redirect)
// ============================================
if ($step === 'upload' && isset($_GET['done']) && $_GET['done'] === '1') {
    $importedRows = $_SESSION['bulk_imported_supervisors'] ?? [];
    unset($_SESSION['bulk_imported_supervisors']);
    $step = 'done';
}

require_once dirname(__DIR__, 2) . '/includes/header.php';
?>

<div class="bulk-upload-page">

    <?php if ($step === 'done'): ?>
        <?php
        $emailSentCount = count(array_filter($importedRows, function ($row) { return !empty($row['email_sent']); }));
        $emailFailedCount = count($importedRows) - $emailSentCount;
        ?>

        <!-- ============================================
             STEP 3 — Results page with temp passwords
             ============================================ -->
        <div class="done-panel">
            <div class="done-icon"></div>
            <div class="done-body">
                <h2>
                    <?php echo count($importedRows); ?>
                    supervisor<?php echo count($importedRows) === 1 ? '' : 's'; ?> imported
                </h2>
                <p>
                    Password email delivery: <?php echo $emailSentCount; ?> sent, <?php echo $emailFailedCount; ?> failed.
                    Download the password CSV for any failed delivery.
                </p>

                <?php if (empty($importedRows)): ?>
                    <div class="alert alert-warning" style="margin-top:16px;">
                        No supervisors were created. This can happen if all rows were duplicates or had errors.
                    </div>
                <?php else: ?>
                    <div class="results-actions" style="margin-top:16px;">
                        <button type="button" class="btn btn-primary" onclick="downloadPasswordsCSV()">
                             Download Passwords (CSV)
                        </button>
                        <button type="button" class="btn btn-secondary" onclick="copyPasswordsTable()">
                             Copy Table
                        </button>
                    </div>

                    <div class="table-wrapper" style="margin-top:20px;">
                        <table id="resultsTable">
                            <thead>
                                <tr>
                                    <th>#</th>
                                    <th>Name</th>
                                    <th>Email</th>
                                    <th>Staff ID</th>
                                    <th>Password email</th>
                                    <th>Temporary Password</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($importedRows as $i => $r): ?>
                                    <tr>
                                        <td><?php echo $i + 1; ?></td>
                                        <td>
                                            <?php
                                            $display = trim(($r['title'] ?? '') . ' ' . $r['full_name']);
                                            echo htmlspecialchars($display);
                                            ?>
                                        </td>
                                        <td><?php echo htmlspecialchars($r['email']); ?></td>
                                        <td><?php echo htmlspecialchars($r['staff_id'] ?? ''); ?></td>
                                        <td class="<?php echo !empty($r['email_sent']) ? 'email-sent' : 'email-failed'; ?>">
                                            <?php echo !empty($r['email_sent']) ? 'Sent' : 'Failed - use CSV'; ?>
                                        </td>
                                        <td>
                                            <code class="tp-inline"><?php echo htmlspecialchars($r['temp_password']); ?></code>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>

                <div class="done-actions" style="margin-top:22px;">
                    <a href="<?php echo BASE_URL; ?>/admin/supervisors/list_supervisors.php"
                       class="btn btn-primary">
                        View All Supervisors
                    </a>
                    <a href="<?php echo BASE_URL; ?>/admin/supervisors/bulk_upload.php"
                       class="btn btn-secondary">
                        Upload Another File
                    </a>
                    <a href="<?php echo BASE_URL; ?>/admin/dashboard.php"
                       class="btn btn-secondary">
                        Back to Dashboard
                    </a>
                </div>
            </div>
        </div>

        <script>
        var importedPasswords = <?php echo json_encode($importedRows); ?>;

        function downloadPasswordsCSV() {
            var rows = [["Full Name", "Email", "Staff ID", "Temporary Password"]];
            importedPasswords.forEach(function(r) {
                var name = ((r.title ? r.title + ' ' : '') + (r.full_name || '')).trim();
                rows.push([name, r.email || '', r.staff_id || '', r.temp_password || '']);
            });

            var csv = rows.map(function(row) {
                return row.map(function(cell) {
                    var s = String(cell == null ? '' : cell);
                    if (s.indexOf(',') !== -1 || s.indexOf('"') !== -1 || s.indexOf('\n') !== -1) {
                        s = '"' + s.replace(/"/g, '""') + '"';
                    }
                    return s;
                }).join(',');
            }).join('\r\n');

            var blob = new Blob(["\uFEFF" + csv], { type: 'text/csv;charset=utf-8' });
            var url  = URL.createObjectURL(blob);
            var a    = document.createElement('a');
            a.href     = url;
            a.download = 'supervisor_passwords_' + new Date().toISOString().slice(0,10) + '.csv';
            document.body.appendChild(a);
            a.click();
            document.body.removeChild(a);
            URL.revokeObjectURL(url);
        }

        function copyPasswordsTable() {
            var lines = [];
            importedPasswords.forEach(function(r) {
                var name = ((r.title ? r.title + ' ' : '') + (r.full_name || '')).trim();
                lines.push(name + '\t' + (r.email || '') + '\t' + (r.temp_password || ''));
            });
            var text = lines.join('\n');

            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(text).then(function() {
                    alert('Copied ' + importedPasswords.length + ' rows to clipboard.');
                });
            } else {
                alert('Copy not supported in this browser. Please use Download instead.');
            }
        }
        </script>

    <?php elseif ($step === 'preview' && $result): ?>

        <!-- ============================================
             STEP 2 — Preview before import
             ============================================ -->
        <a href="<?php echo BASE_URL; ?>/admin/supervisors/bulk_upload.php" class="back-link">
            ← Upload a different file
        </a>

        <div class="page-intro">
            <h1>Preview Import</h1>
            <p>
                Review the parsed rows below. Only rows marked <strong> Ready</strong> will be imported.
                Duplicates and errors are skipped.
            </p>
        </div>

        <!-- Summary -->
        <div class="summary-grid">
            <div class="summary-card summary-total">
                <div class="summary-num"><?php echo (int)$result['row_count']; ?></div>
                <div class="summary-lbl">Rows found</div>
            </div>
            <div class="summary-card summary-ready">
                <div class="summary-num"><?php echo (int)$result['ready_count']; ?></div>
                <div class="summary-lbl">Ready to import</div>
            </div>
            <div class="summary-card summary-error">
                <div class="summary-num"><?php echo (int)$result['error_count']; ?></div>
                <div class="summary-lbl">Skipped</div>
            </div>
        </div>

        <!-- Detected headers -->
        <details class="detected-headers">
            <summary>Detected columns and field mapping</summary>
            <div class="dh-body">
                <div>
                    <strong>Headers found:</strong>
                    <code><?php echo htmlspecialchars(implode(' | ', $result['headers'])); ?></code>
                </div>
                <div style="margin-top:8px;">
                    <strong>Mapped to:</strong>
                    <ul>
                        <?php foreach ($result['row_map'] as $field => $idx): ?>
                            <li>
                                <strong><?php echo htmlspecialchars($field); ?></strong>
                                ← column <?php echo (int)$idx; ?>
                                ("<?php echo htmlspecialchars($result['headers'][$idx] ?? '?'); ?>")
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            </div>
        </details>

        <!-- Preview table -->
        <div class="card">
            <div class="table-wrapper">
                <table class="preview-table">
                    <thead>
                        <tr>
                            <th>Row</th>
                            <th>Title</th>
                            <th>Full Name</th>
                            <th>Email</th>
                            <th>Phone</th>
                            <th>Staff ID</th>
                            <th>Department</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($result['rows'] as $r): ?>
                            <tr class="row-<?php echo htmlspecialchars($r['status']); ?>">
                                <td><?php echo (int)$r['row_number']; ?></td>
                                <td><?php echo htmlspecialchars($r['title']); ?></td>
                                <td><strong><?php echo htmlspecialchars($r['full_name']); ?></strong></td>
                                <td><?php echo htmlspecialchars($r['email']); ?></td>
                                <td><?php echo htmlspecialchars($r['phone']); ?></td>
                                <td><?php echo htmlspecialchars($r['staff_id']); ?></td>
                                <td><?php echo htmlspecialchars($r['department']); ?></td>
                                <td>
                                    <?php if ($r['status'] === 'ready'): ?>
                                        <span class="status-badge ready"> Ready</span>
                                    <?php elseif ($r['status'] === 'duplicate'): ?>
                                        <span class="status-badge duplicate"> Duplicate</span>
                                        <div class="row-message"><?php echo htmlspecialchars($r['message']); ?></div>
                                    <?php else: ?>
                                        <span class="status-badge error"> Error</span>
                                        <div class="row-message"><?php echo htmlspecialchars($r['message']); ?></div>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Import form -->
        <?php if ($result['ready_count'] > 0): ?>
            <form method="POST" action="" class="import-form">
                <?php echo csrfField(); ?>
                <input type="hidden" name="action" value="import">
                <input type="hidden" name="default_faculty_id" value="<?php echo (int)$defaultFacultyId; ?>">
                <input type="hidden" name="preview_payload"
                       value="<?php echo htmlspecialchars(base64_encode(json_encode(['rows' => $result['rows']]))); ?>">

                <div class="import-panel">
                    <div class="import-info">
                        <strong><?php echo (int)$result['ready_count']; ?> supervisor<?php echo $result['ready_count'] === 1 ? '' : 's'; ?> will be created</strong>
                        <p>
                            Each one gets a login account with a temporary password. After importing,
                            you'll see the passwords once — download or copy them and share with each supervisor.
                        </p>
                    </div>
                    <div class="import-actions">
                        <button type="submit" class="btn btn-primary">
                             Import <?php echo (int)$result['ready_count']; ?> Supervisor<?php echo $result['ready_count'] === 1 ? '' : 's'; ?>
                        </button>
                        <a href="<?php echo BASE_URL; ?>/admin/supervisors/bulk_upload.php"
                           class="btn btn-secondary">Cancel</a>
                    </div>
                </div>
            </form>
        <?php else: ?>
            <div class="alert alert-warning">
                <strong>Nothing to import.</strong>
                All rows were either duplicates or contained errors.
            </div>
            <a href="<?php echo BASE_URL; ?>/admin/supervisors/bulk_upload.php"
               class="btn btn-secondary">Upload Another File</a>
        <?php endif; ?>

    <?php else: ?>

        <!-- ============================================
             STEP 1 — Upload form
             ============================================ -->
        <div class="page-intro">
            <h1>Bulk Upload Supervisors</h1>
            <p>
                Import many university supervisors at once from a CSV, Excel, or Word document.
                You'll see a preview of every parsed row before anything is saved.
            </p>
        </div>

        <?php if (!empty($errors)): ?>
            <div class="alert alert-danger">
                <div class="alert-content">
                    <span class="alert-icon"></span>
                    <div>
                        <strong>Please fix the following:</strong>
                        <ul>
                            <?php foreach ($errors as $e): ?>
                                <li><?php echo htmlspecialchars($e); ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <?php if ($uploadError): ?>
            <div class="alert alert-danger">
                <div class="alert-content">
                    <span class="alert-icon"></span>
                    <div>
                        <strong>Upload failed:</strong>
                        <p><?php echo htmlspecialchars($uploadError); ?></p>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <!-- Instructions -->
        <div class="instructions">
            <div class="instr-header"> File format</div>
            <div class="instr-body">
                <p>The file must have a table with these columns:</p>
                <ul>
                    <li><strong>Full Name</strong> (or "Name", "Lecturer", "Supervisor") — required</li>
                    <li><strong>Email</strong> (or "Email Address", "E-mail") — required</li>
                    <li><strong>Phone</strong> — optional</li>
                    <li><strong>Staff ID</strong> — optional</li>
                    <li><strong>Department</strong> — optional</li>
                    <li><strong>Title</strong> — optional (Dr., Prof., etc. — or include it in the name column)</li>
                </ul>
                <p style="margin-bottom:0;">
                    <strong>Supported formats:</strong> CSV, Excel (.xlsx / .xls), Word with a table (.docx)
                </p>

                <div class="template-download">
                    <span>Need a starting point?</span>
                    <button type="button" class="link-btn" onclick="downloadTemplate()">
                        ⬇ Download sample CSV template
                    </button>
                </div>
            </div>
        </div>

        <!-- Upload form -->
        <div class="card">
            <form method="POST" action="" enctype="multipart/form-data" class="upload-form">
                <?php echo csrfField(); ?>
                <input type="hidden" name="action" value="upload">

                <div class="form-group">
                    <label class="form-label" for="import_file">
                        Choose a file <span class="required">*</span>
                    </label>
                    <input type="file"
                           id="import_file"
                           name="import_file"
                           class="form-control-file"
                           accept=".csv,.xlsx,.xls,.docx"
                           required>
                    <div class="form-hint">
                        Maximum file size: 5 MB
                    </div>
                </div>

                <div class="form-group">
                    <label class="form-label" for="default_faculty_id">
                        Default Faculty
                    </label>
                    <select id="default_faculty_id" name="default_faculty_id" class="form-control">
                        <option value="">— Not assigned —</option>
                        <?php foreach ($faculties as $f): ?>
                            <option value="<?php echo (int)$f['faculty_id']; ?>">
                                <?php echo htmlspecialchars($f['faculty_name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <div class="form-hint">
                        If your file has a "Faculty" column, that overrides this. Otherwise this is applied to every imported supervisor.
                    </div>
                </div>

                <div class="form-actions">
                    <button type="submit" class="btn btn-primary">
                         Parse File
                    </button>
                    <a href="<?php echo BASE_URL; ?>/admin/supervisors/list_supervisors.php"
                       class="btn btn-secondary">Cancel</a>
                </div>
            </form>
        </div>

        <script>
        function downloadTemplate() {
            var csv = [
                ['Full Name', 'Email', 'Phone', 'Staff ID', 'Department', 'Title'],
                ['Dr. Jane Doe',   'jane.doe@uni.ac.ug',   '0700000000', 'STF-001', 'Computer Science', 'Dr.'],
                ['Prof. John Smith','john.smith@uni.ac.ug','0700000001', 'STF-002', 'Mathematics',      'Prof.'],
                ['Mary Johnson',   'mary.johnson@uni.ac.ug','0700000002','STF-003', 'Physics',          '']
            ];

            var rows = csv.map(function(row) {
                return row.map(function(cell) {
                    var s = String(cell == null ? '' : cell);
                    if (s.indexOf(',') !== -1 || s.indexOf('"') !== -1) {
                        s = '"' + s.replace(/"/g, '""') + '"';
                    }
                    return s;
                }).join(',');
            }).join('\r\n');

            var blob = new Blob(["\uFEFF" + rows], { type: 'text/csv;charset=utf-8' });
            var url  = URL.createObjectURL(blob);
            var a    = document.createElement('a');
            a.href     = url;
            a.download = 'supervisor_template.csv';
            document.body.appendChild(a);
            a.click();
            document.body.removeChild(a);
            URL.revokeObjectURL(url);
        }
        </script>

    <?php endif; ?>
</div>

<!-- ============================================ -->
<!-- STYLES -->
<!-- ============================================ -->
<style>
    .bulk-upload-page { max-width: 1050px; margin: 0 auto; }

    .back-link {
        display: inline-block; margin-bottom: 16px;
        color: var(--accent-color); text-decoration: none;
        font-size: 14px; font-weight: 500;
    }
    .back-link:hover { text-decoration: underline; }

    .page-intro { margin-bottom: 22px; }
    .page-intro h1 { font-size: 22px; font-weight: 700; color: var(--primary-text); margin: 0 0 6px 0; }
    .page-intro p  { font-size: 14px; color: var(--secondary-text); margin: 0; line-height: 1.6; }

    /* Instructions */
    .instructions {
        border: 1px solid #E4B75B;
        border-radius: 12px;
        overflow: hidden;
        margin-bottom: 20px;
        background: #FDF9EF;
    }
    .instr-header {
        background: #FDF7EB;
        padding: 12px 20px;
        font-weight: 700;
        color: #8A6D2A;
        border-bottom: 1px solid #E4B75B;
        font-size: 14px;
    }
    .instr-body { padding: 16px 20px; font-size: 14px; color: var(--primary-text); }
    .instr-body p { margin: 0 0 10px 0; line-height: 1.6; }
    .instr-body ul { margin: 0 0 10px 20px; padding: 0; }
    .instr-body li { margin-bottom: 4px; line-height: 1.55; }

    .template-download {
        margin-top: 12px;
        padding-top: 12px;
        border-top: 1px solid #E4B75B;
        font-size: 13.5px;
        color: var(--secondary-text);
    }
    .link-btn {
        background: none; border: none; padding: 0; margin-left: 6px;
        color: var(--accent-color); font-weight: 600;
        cursor: pointer; font-size: 13.5px;
        text-decoration: underline; font-family: inherit;
    }

    /* Card */
    .card {
        background: var(--card-bg); border: 1px solid var(--border-color);
        border-radius: 12px; padding: 24px 26px;
        box-shadow: 0 1px 3px rgba(0,0,0,0.06);
        margin-bottom: 20px;
    }

    /* Upload form */
    .upload-form { display: flex; flex-direction: column; gap: 18px; }
    .form-group { display: flex; flex-direction: column; gap: 4px; }
    .form-label { font-size: 14px; font-weight: 600; color: var(--primary-text); }
    .required { color: var(--danger); }
    .form-hint { font-size: 12px; color: var(--secondary-text); margin-top: 2px; }

    .form-control {
        padding: 10px 14px; border: 1px solid var(--border-color);
        border-radius: 8px; font-size: 14px; font-family: inherit;
        background: white; color: var(--primary-text); width: 100%;
    }
    .form-control:focus {
        outline: none; border-color: var(--accent-color);
        box-shadow: 0 0 0 3px rgba(62, 98, 145, 0.1);
    }
    select.form-control { cursor: pointer; }

    .form-control-file {
        display: block; padding: 8px 0;
        font-size: 14px; color: var(--primary-text); cursor: pointer;
    }
    .form-control-file::-webkit-file-upload-button {
        padding: 8px 16px; border: 1px solid var(--border-color);
        border-radius: 6px; background: var(--page-bg);
        color: var(--primary-text); cursor: pointer;
        font-family: inherit; font-size: 13px;
    }

    .form-actions {
        display: flex; gap: 12px; flex-wrap: wrap;
        padding-top: 16px; border-top: 1px solid var(--border-color);
    }

    /* Summary cards */
    .summary-grid {
        display: grid; grid-template-columns: repeat(3, 1fr);
        gap: 14px; margin-bottom: 20px;
    }
    .summary-card {
        background: var(--card-bg); border: 1px solid var(--border-color);
        border-radius: 10px; padding: 18px 20px; text-align: center;
    }
    .summary-num { font-size: 28px; font-weight: 700; line-height: 1.1; }
    .summary-lbl { font-size: 12px; margin-top: 6px; text-transform: uppercase; letter-spacing: 0.4px; font-weight: 600; }
    .summary-total .summary-num { color: var(--primary-text); }
    .summary-total .summary-lbl { color: var(--secondary-text); }
    .summary-ready { background: #EDF7F3; border-color: #7FB69E; }
    .summary-ready .summary-num { color: #2D6B56; }
    .summary-ready .summary-lbl { color: #2D6B56; }
    .summary-error { background: #FDF0ED; border-color: #D08770; }
    .summary-error .summary-num { color: #8A4A3A; }
    .summary-error .summary-lbl { color: #8A4A3A; }

    /* Detected headers accordion */
    .detected-headers {
        background: var(--card-bg); border: 1px solid var(--border-color);
        border-radius: 10px; padding: 0; margin-bottom: 20px;
    }
    .detected-headers summary {
        cursor: pointer; padding: 12px 18px;
        font-weight: 600; font-size: 13.5px;
        color: var(--primary-text);
    }
    .detected-headers summary:hover { background: var(--page-bg); }
    .dh-body {
        padding: 0 18px 16px 18px;
        font-size: 13px; color: var(--secondary-text);
        border-top: 1px solid var(--border-color);
    }
    .dh-body code {
        background: var(--page-bg); padding: 3px 8px; border-radius: 4px;
        color: var(--primary-text); display: inline-block; margin-top: 4px;
    }
    .dh-body ul { margin: 6px 0 0 20px; padding: 0; }

    /* Preview table */
    .table-wrapper { overflow-x: auto; }
    table { width: 100%; border-collapse: collapse; font-size: 13px; }
    table thead th {
        text-align: left; padding: 10px 12px;
        background: var(--page-bg); color: var(--secondary-text);
        font-weight: 600; font-size: 11px;
        text-transform: uppercase; letter-spacing: 0.3px;
        border-bottom: 2px solid var(--border-color);
    }
    table tbody td {
        padding: 10px 12px; border-bottom: 1px solid var(--border-color);
        color: var(--primary-text); vertical-align: middle;
    }
    tr.row-error td       { background: #FDF9F7; }
    tr.row-duplicate td   { background: #FDF9EF; }

    .status-badge {
        display: inline-block; padding: 3px 10px;
        border-radius: 50px; font-size: 11px; font-weight: 700;
        white-space: nowrap;
    }
    .status-badge.ready     { background: #EDF7F3; color: #2D6B56; }
    .status-badge.duplicate { background: #FDF7EB; color: #8A6D2A; }
    .status-badge.error     { background: #FDF0ED; color: #8A4A3A; }
    .row-message { font-size: 11px; color: var(--secondary-text); margin-top: 4px; }

    /* Import panel */
    .import-panel {
        display: flex; justify-content: space-between; align-items: center;
        gap: 20px; padding: 20px 24px;
        background: #F0FAF9; border: 1px solid #7FB69E;
        border-left: 4px solid #0F8B85;
        border-radius: 12px;
        flex-wrap: wrap;
    }
    .import-info { flex: 1; min-width: 240px; }
    .import-info strong {
        display: block; font-size: 15px; color: #0F8B85; margin-bottom: 4px;
    }
    .import-info p {
        margin: 0; font-size: 13.5px; color: var(--secondary-text); line-height: 1.5;
    }
    .import-actions { display: flex; gap: 10px; flex-wrap: wrap; }

    /* Done panel */
    .done-panel {
        display: flex; gap: 22px; align-items: flex-start;
        padding: 28px 30px;
        background: #EDF7F3;
        border: 1px solid #7FB69E;
        border-left: 5px solid #7FB69E;
        border-radius: 12px;
        flex-wrap: wrap;
    }
    .done-icon { font-size: 44px; flex-shrink: 0; }
    .done-body { flex: 1; min-width: 280px; }
    .done-body h2 {
        font-size: 22px; font-weight: 700; color: #2D6B56;
        margin: 0 0 8px 0;
    }
    .done-body > p {
        font-size: 14px; color: #2F3B52; margin: 0 0 4px 0;
        line-height: 1.6;
    }
    .email-sent { color: #2D6B56; font-weight: 700; }
    .email-failed { color: #8A4A3A; font-weight: 700; }
    .done-actions { display: flex; gap: 10px; flex-wrap: wrap; }
    .results-actions { display: flex; gap: 10px; flex-wrap: wrap; }

    .tp-inline {
        background: var(--page-bg); padding: 3px 10px;
        border-radius: 4px; font-family: 'Monaco', 'Courier New', monospace;
        font-size: 12.5px; color: var(--primary-text);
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

    /* Alerts */
    .alert {
        padding: 16px 20px; border-radius: 12px;
        margin-bottom: 20px; border-left: 4px solid transparent;
        font-size: 14px;
    }
    .alert-danger  { background: #FDF0ED; border-left-color: #D08770; color: #8A4A3A; }
    .alert-warning { background: #FDF7EB; border-left-color: #E4B75B; color: #8A6D2A; }
    .alert-content { display: flex; gap: 12px; align-items: flex-start; }
    .alert-icon { font-size: 22px; flex-shrink: 0; }
    .alert ul { margin: 6px 0 0 20px; padding: 0; }

    /* Responsive */
    @media (max-width: 768px) {
        .bulk-upload-page { padding: 0 12px; }
        .card { padding: 18px 16px; }
        .summary-grid { grid-template-columns: 1fr 1fr 1fr; gap: 8px; }
        .summary-num { font-size: 22px; }
        .summary-lbl { font-size: 10px; }
        .import-panel { flex-direction: column; align-items: stretch; }
        .import-actions { flex-direction: column; }
        .import-actions .btn { width: 100%; justify-content: center; }
        .done-panel { flex-direction: column; }
        .done-actions { flex-direction: column; }
        .done-actions .btn { width: 100%; justify-content: center; }
        .results-actions { flex-direction: column; }
        .results-actions .btn { width: 100%; justify-content: center; }
    }
</style>

<?php require_once dirname(__DIR__, 2) . '/includes/footer.php'; ?>