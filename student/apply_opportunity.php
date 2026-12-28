<?php
// student/apply_opportunity.php - Apply for an internship opportunity
// Flow (Design B):
//   1. Student fills form + uploads required documents
//   2. We insert an `applications` row and one `application_documents` row per file
//   3. Employer is notified
//   4. Internship is NOT created here — only on employer approval

$pageTitle = 'Apply for Opportunity';

define('REQUIRE_LOGIN', true);
define('REQUIRE_ROLE', 'student');

require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/auth_check.php';
require_once dirname(__DIR__) . '/includes/notify.php';

// ============================================
// Where application documents live
// ============================================
if (!defined('APPLICATION_UPLOAD_PATH')) {
    define('APPLICATION_UPLOAD_PATH', PUBLIC_PATH . '/uploads/applications');
}
if (!defined('APPLICATION_UPLOAD_URL')) {
    define('APPLICATION_UPLOAD_URL', PUBLIC_URL . '/uploads/applications');
}

// ============================================
// Input validation
// ============================================
$opportunityId = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if ($opportunityId <= 0) {
    setFlash('error', 'Invalid opportunity specified.');
    redirect(BASE_URL . '/student/browse_opportunities.php');
    exit;
}

// ============================================
// Load student
// ============================================
$student = dbFetchOne(
    "SELECT student_id, full_name, student_number, course, faculty_id,
            user_id, email
     FROM students
     WHERE user_id = ?",
    [$_SESSION['user_id']]
);

if (!$student) {
    setFlash('error', 'Student profile not found.');
    redirect(BASE_URL . '/auth/logout.php');
    exit;
}

$studentId = (int)$student['student_id'];

// ============================================
// Block if the student has a pending placement or a started internship.
// ============================================
$hasActiveInternship = dbFetchOne(
    "SELECT internship_id FROM internships
     WHERE student_id = ? AND status IN ('pending','in_progress','active') AND is_deleted = 0",
    [$studentId]
);

if ($hasActiveInternship) {
    setFlash('error', 'You already have a pending or started internship placement.');
    redirect(BASE_URL . '/student/browse_opportunities.php');
    exit;
}

$hasApprovedPlacement = dbFetchOne(
    "SELECT placement_id FROM internship_placements
     WHERE student_id = ? AND status = 'approved'
     LIMIT 1",
    [$studentId]
);
if ($hasApprovedPlacement) {
    setFlash('error', 'Your acceptance letter has already been approved. Contact your administrator if you need to change your placement; you cannot apply for another opportunity.');
    redirect(BASE_URL . '/student/my_placements.php');
    exit;
}

// ============================================
// Load opportunity
// ============================================
$opportunity = dbFetchOne(
    "SELECT o.*,
            e.company_name,
            e.industry,
            e.contact_name AS employer_contact,
            e.contact_email AS employer_email,
            (SELECT COUNT(*) FROM internships i
             WHERE i.opportunity_id = o.opportunity_id AND i.is_deleted = 0) AS assigned_count
     FROM internship_opportunities o
     JOIN employers e ON o.employer_id = e.employer_id
     WHERE o.opportunity_id = ? AND o.status = 'open'
       AND (o.application_deadline IS NULL OR o.application_deadline >= CURDATE())",
    [$opportunityId]
);

if (!$opportunity) {
    setFlash('error', 'Opportunity not found or no longer open for applications.');
    redirect(BASE_URL . '/student/browse_opportunities.php');
    exit;
}

// ============================================
// Slots
// ============================================
$availableSlots = (int)$opportunity['slots_available'] - (int)$opportunity['assigned_count'];
if ($availableSlots <= 0) {
    setFlash('error', 'This opportunity has no remaining available slots.');
    redirect(BASE_URL . '/student/browse_opportunities.php');
    exit;
}

// ============================================
// Has the student already applied?
// ============================================
$existingApplication = dbFetchOne(
    "SELECT application_id, status FROM applications
     WHERE opportunity_id = ? AND student_id = ?",
    [$opportunityId, $studentId]
);

if ($existingApplication) {
    setFlash('warning', 'You have already applied for this opportunity. Track it under My Applications.');
    redirect(BASE_URL . '/student/my_applications.php');
    exit;
}

// ============================================
// Prepare for form re-render on error
// ============================================
$errors        = [];
$coverNote     = '';

// ============================================
// Validation rules for uploads
// ============================================
// Required uploads: academic_details, application_letter, id_document
// Optional: cv, other
$requiredDocs = [
    'academic_details'   => 'Academic Details (transcript / results slip)',
    'application_letter' => 'Application Letter',
    'id_document'        => 'ID Document (National ID / Student ID)',
];

$optionalDocs = [
    'cv'    => 'Curriculum Vitae (optional)',
    'other' => 'Other supporting document (optional)',
];

$allowedExt  = ['pdf', 'doc', 'docx', 'jpg', 'jpeg', 'png'];
$allowedMime = [
    'application/pdf',
    'application/msword',
    'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    'image/jpeg',
    'image/png',
];
$maxSize = defined('MAX_FILE_SIZE') ? MAX_FILE_SIZE : 5 * 1024 * 1024; // 5MB

// ============================================
// Handle POST
// ============================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!validateCsrf()) {
        $errors[] = 'Security validation failed. Please try again.';
    } else {
        $coverNote = trim($_POST['cover_note'] ?? '');

        if (mb_strlen($coverNote) > 3000) {
            $errors[] = 'Cover note must be 3000 characters or fewer.';
        }

        // ----- Validate required uploads -----
        $validatedFiles = [];  // type => [ 'tmp' => ..., 'name' => ..., 'size' => ..., 'ext' => ... ]

        foreach ($requiredDocs as $type => $label) {
            if (!isset($_FILES[$type]) || $_FILES[$type]['error'] === UPLOAD_ERR_NO_FILE) {
                $errors[] = "{$label} is required.";
                continue;
            }

            $file = $_FILES[$type];

            if ($file['error'] !== UPLOAD_ERR_OK) {
                $errors[] = "{$label}: upload error code {$file['error']}.";
                continue;
            }

            if ($file['size'] > $maxSize) {
                $errors[] = "{$label}: file exceeds " . ($maxSize / 1024 / 1024) . "MB.";
                continue;
            }

            $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
            if (!in_array($ext, $allowedExt, true)) {
                $errors[] = "{$label}: only " . strtoupper(implode(', ', $allowedExt)) . " allowed.";
                continue;
            }

            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            $mime  = finfo_file($finfo, $file['tmp_name']);
            finfo_close($finfo);

            if (!in_array($mime, $allowedMime, true)) {
                $errors[] = "{$label}: invalid file type.";
                continue;
            }

            $validatedFiles[$type] = [
                'tmp'  => $file['tmp_name'],
                'name' => $file['name'],
                'size' => $file['size'],
                'ext'  => $ext,
            ];
        }

        // ----- Validate optional uploads -----
        foreach ($optionalDocs as $type => $label) {
            if (!isset($_FILES[$type]) || $_FILES[$type]['error'] === UPLOAD_ERR_NO_FILE) {
                continue;
            }

            $file = $_FILES[$type];

            if ($file['error'] !== UPLOAD_ERR_OK) {
                $errors[] = "{$label}: upload error code {$file['error']}.";
                continue;
            }

            if ($file['size'] > $maxSize) {
                $errors[] = "{$label}: file exceeds " . ($maxSize / 1024 / 1024) . "MB.";
                continue;
            }

            $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
            if (!in_array($ext, $allowedExt, true)) {
                $errors[] = "{$label}: only " . strtoupper(implode(', ', $allowedExt)) . " allowed.";
                continue;
            }

            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            $mime  = finfo_file($finfo, $file['tmp_name']);
            finfo_close($finfo);

            if (!in_array($mime, $allowedMime, true)) {
                $errors[] = "{$label}: invalid file type.";
                continue;
            }

            $validatedFiles[$type] = [
                'tmp'  => $file['tmp_name'],
                'name' => $file['name'],
                'size' => $file['size'],
                'ext'  => $ext,
            ];
        }

        // ----- Insert -----
        if (empty($errors)) {
            try {
                dbBeginTransaction();

                dbFetchOne(
                    'SELECT student_id FROM students WHERE student_id = ? FOR UPDATE',
                    [$studentId]
                );
                if (dbFetchOne(
                    "SELECT internship_id FROM internships
                     WHERE student_id = ? AND status IN ('pending','in_progress','active')
                       AND is_deleted = 0
                     LIMIT 1 FOR UPDATE",
                    [$studentId]
                )) {
                    throw new DomainException('You already have a pending or started internship placement and cannot apply for another opportunity.');
                }
                if (dbFetchOne(
                    "SELECT placement_id FROM internship_placements
                     WHERE student_id = ? AND status = 'approved'
                     LIMIT 1",
                    [$studentId]
                )) {
                    throw new DomainException('Your acceptance letter has already been approved. Contact your administrator if you need to change your placement; you cannot apply for another opportunity.');
                }

                // 1. Insert the application row first (we need its ID for the folder name)
                $applicationId = dbInsert('applications', [
                    'opportunity_id' => $opportunityId,
                    'student_id'     => $studentId,
                    'cover_note'     => $coverNote ?: null,
                    'status'         => 'submitted',
                    'submitted_at'   => date('Y-m-d H:i:s'),
                ]);

                if (!$applicationId) {
                    throw new Exception('Failed to create application record.');
                }

                // 2. Create the folder for this application
                $appFolder = APPLICATION_UPLOAD_PATH . '/' . $applicationId;
                if (!file_exists($appFolder)) {
                    if (!@mkdir($appFolder, 0755, true)) {
                        throw new Exception('Could not create the application upload folder.');
                    }
                }

                // 3. Move each file in
                foreach ($validatedFiles as $type => $info) {
                    $safeName = $type . '_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $info['ext'];
                    $dest     = $appFolder . '/' . $safeName;

                    if (!move_uploaded_file($info['tmp'], $dest)) {
                        throw new Exception("Failed to save {$type} file.");
                    }

                    dbInsert('application_documents', [
                        'application_id' => $applicationId,
                        'document_type'  => $type,
                        'file_path'      => $applicationId . '/' . $safeName,
                        'original_name'  => $info['name'],
                        'uploaded_at'    => date('Y-m-d H:i:s'),
                    ]);
                }

                // 4. Status log
                dbInsert('application_status_log', [
                    'application_id' => $applicationId,
                    'old_status'     => null,
                    'new_status'     => 'submitted',
                    'changed_by'     => $_SESSION['user_id'],
                    'note'           => 'Application submitted by student.',
                    'changed_at'     => date('Y-m-d H:i:s'),
                ]);

                // 5. Audit log
                if (function_exists('logAction')) {
                    logAction(
                        $_SESSION['user_id'],
                        'submitted_application',
                        'application',
                        $applicationId,
                        "Applied for opportunity #{$opportunityId} ({$opportunity['title']})"
                    );
                }

                dbCommit();

                // 6. Notify the employer (best-effort — don't fail the whole request if it errors)
                try {
                    $employerUser = dbFetchOne(
                        "SELECT user_id FROM employers WHERE employer_id = ?",
                        [$opportunity['employer_id']]
                    );
                    if ($employerUser && function_exists('notifyApplicationReceived')) {
                        notifyApplicationReceived(
                            $applicationId,
                            $employerUser['user_id'],
                            $student['full_name'],
                            $opportunity['title']
                        );
                    }
                } catch (Throwable $e) {
                    error_log('notifyApplicationReceived failed: ' . $e->getMessage());
                }

                setFlash('success', 'Application submitted successfully! You can track its progress under "My Applications".');
                redirect(BASE_URL . '/student/my_applications.php');
                exit;

            } catch (Throwable $e) {
                dbRollback();

                // Best-effort: clean up any files that were already moved
                if (isset($appFolder) && file_exists($appFolder)) {
                    foreach (glob($appFolder . '/*') as $f) {
                        @unlink($f);
                    }
                    @rmdir($appFolder);
                }

                if ($e instanceof DomainException) {
                    $errors[] = $e->getMessage();
                } else {
                    error_log('Error submitting application: ' . $e->getMessage());
                    $errors[] = 'An error occurred while submitting your application. Please try again.';
                }
            }
        }
    }
}

require_once dirname(__DIR__) . '/includes/header.php';
?>

<div class="apply-opportunity-page">

    <a href="<?php echo BASE_URL; ?>/student/browse_opportunities.php" class="back-link">
        ← Back to Opportunities
    </a>

    <!-- Opportunity summary -->
    <div class="opportunity-card">
        <h1 class="opportunity-title">
            Apply for <?php echo htmlspecialchars($opportunity['title']); ?>
        </h1>
        <p class="opportunity-company">
            at <strong><?php echo htmlspecialchars($opportunity['company_name']); ?></strong>
            <?php if (!empty($opportunity['industry'])): ?>
                · <?php echo htmlspecialchars($opportunity['industry']); ?>
            <?php endif; ?>
        </p>

        <?php if (!empty($opportunity['description'])): ?>
            <p class="opportunity-desc"><?php echo nl2br(htmlspecialchars($opportunity['description'])); ?></p>
        <?php endif; ?>

        <div class="summary-grid">
            <div class="summary-item">
                <div class="summary-label">Academic Year</div>
                <div class="summary-value"><?php echo htmlspecialchars($opportunity['academic_year']); ?></div>
            </div>
            <?php if (!empty($opportunity['location'])): ?>
            <div class="summary-item">
                <div class="summary-label">Location</div>
                <div class="summary-value"><?php echo htmlspecialchars($opportunity['location']); ?></div>
            </div>
            <?php endif; ?>
            <?php if (!empty($opportunity['start_date'])): ?>
            <div class="summary-item">
                <div class="summary-label">Start Date</div>
                <div class="summary-value"><?php echo formatDate($opportunity['start_date'], 'd M Y'); ?></div>
            </div>
            <?php endif; ?>
            <?php if (!empty($opportunity['end_date'])): ?>
            <div class="summary-item">
                <div class="summary-label">End Date</div>
                <div class="summary-value"><?php echo formatDate($opportunity['end_date'], 'd M Y'); ?></div>
            </div>
            <?php endif; ?>
            <div class="summary-item">
                <div class="summary-label">Available Slots</div>
                <div class="summary-value"><?php echo (int)$availableSlots; ?></div>
            </div>
        </div>
    </div>

    <!-- Errors -->
    <?php if (!empty($errors)): ?>
        <div class="alert alert-danger">
            <strong>Please fix the following:</strong>
            <ul>
                <?php foreach ($errors as $err): ?>
                    <li><?php echo htmlspecialchars($err); ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <!-- Application form -->
    <div class="form-card">
        <div class="form-card-header">
            <h2>Your Application</h2>
            <p>Complete the form below and attach the required documents. All fields marked <span class="req">*</span> are required.</p>
        </div>

        <form method="POST" action="" enctype="multipart/form-data" class="application-form">
            <?php echo csrfField(); ?>

            <!-- Cover note -->
            <div class="form-group">
                <label class="form-label" for="cover_note">
                    Cover Note <span class="form-hint">(optional but recommended)</span>
                </label>
                <textarea id="cover_note"
                          name="cover_note"
                          class="form-control"
                          rows="5"
                          maxlength="3000"
                          placeholder="Briefly introduce yourself and why you're a good fit for this position..."><?php echo htmlspecialchars($coverNote); ?></textarea>
                <div class="form-hint">Maximum 3000 characters.</div>
            </div>

            <!-- Required uploads -->
            <h3 class="section-heading">Required Documents</h3>

            <?php foreach ($requiredDocs as $type => $label): ?>
                <div class="form-group file-group">
                    <label class="form-label" for="<?php echo $type; ?>">
                        <?php echo htmlspecialchars($label); ?> <span class="req">*</span>
                    </label>
                    <input type="file"
                           id="<?php echo $type; ?>"
                           name="<?php echo $type; ?>"
                           class="form-control-file"
                           accept=".pdf,.doc,.docx,.jpg,.jpeg,.png"
                           required>
                    <div class="form-hint">
                        PDF, DOC, DOCX, JPG, or PNG. Max <?php echo ($maxSize / 1024 / 1024); ?>MB.
                    </div>
                </div>
            <?php endforeach; ?>

            <!-- Optional uploads -->
            <h3 class="section-heading">Optional Documents</h3>

            <?php foreach ($optionalDocs as $type => $label): ?>
                <div class="form-group file-group">
                    <label class="form-label" for="<?php echo $type; ?>">
                        <?php echo htmlspecialchars($label); ?>
                    </label>
                    <input type="file"
                           id="<?php echo $type; ?>"
                           name="<?php echo $type; ?>"
                           class="form-control-file"
                           accept=".pdf,.doc,.docx,.jpg,.jpeg,.png">
                    <div class="form-hint">
                        PDF, DOC, DOCX, JPG, or PNG. Max <?php echo ($maxSize / 1024 / 1024); ?>MB.
                    </div>
                </div>
            <?php endforeach; ?>

            <!-- Actions -->
            <div class="form-actions">
                <button type="submit" class="btn btn-primary">
                     Submit Application
                </button>
                <a href="<?php echo BASE_URL; ?>/student/browse_opportunities.php"
                   class="btn btn-secondary">
                    Cancel
                </a>
            </div>
        </form>
    </div>
</div>

<style>
    .apply-opportunity-page { max-width: 800px; margin: 24px auto; }

    .back-link {
        display: inline-block;
        margin-bottom: 16px;
        color: var(--accent-color);
        text-decoration: none;
        font-size: 14px;
        font-weight: 500;
    }
    .back-link:hover { text-decoration: underline; }

    /* Opportunity card */
    .opportunity-card {
        background: linear-gradient(135deg, var(--accent-light, #E4ECF7), var(--page-bg));
        border: 1px solid var(--border-color);
        border-radius: 12px;
        padding: 24px 28px;
        margin-bottom: 20px;
    }
    .opportunity-title {
        font-size: 22px;
        font-weight: 700;
        color: var(--primary-text);
        margin: 0 0 4px 0;
    }
    .opportunity-company {
        font-size: 14px;
        color: var(--secondary-text);
        margin: 0 0 12px 0;
    }
    .opportunity-desc {
        font-size: 14px;
        color: var(--primary-text);
        line-height: 1.6;
        margin: 0 0 16px 0;
    }
    .summary-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(140px, 1fr));
        gap: 12px;
        margin-top: 8px;
    }
    .summary-item {
        background: rgba(255,255,255,0.6);
        border: 1px solid var(--border-color);
        border-radius: 8px;
        padding: 10px 12px;
    }
    .summary-label {
        font-size: 11px;
        color: var(--secondary-text);
        text-transform: uppercase;
        letter-spacing: 0.4px;
        font-weight: 600;
    }
    .summary-value {
        font-size: 14px;
        color: var(--primary-text);
        font-weight: 600;
        margin-top: 2px;
    }

    /* Form card */
    .form-card {
        background: var(--card-bg);
        border: 1px solid var(--border-color);
        border-radius: 12px;
        padding: 24px 28px;
        margin-bottom: 20px;
    }
    .form-card-header h2 {
        font-size: 18px;
        font-weight: 700;
        color: var(--primary-text);
        margin: 0 0 4px 0;
    }
    .form-card-header p {
        font-size: 13px;
        color: var(--secondary-text);
        margin: 0 0 20px 0;
    }

    .section-heading {
        font-size: 14px;
        font-weight: 700;
        color: var(--primary-text);
        text-transform: uppercase;
        letter-spacing: 0.4px;
        margin: 24px 0 12px 0;
        padding-bottom: 6px;
        border-bottom: 2px solid var(--border-color);
    }

    .form-group { display: flex; flex-direction: column; gap: 4px; margin-bottom: 16px; }
    .form-label {
        font-size: 14px;
        font-weight: 600;
        color: var(--primary-text);
    }
    .form-label .form-hint {
        font-weight: 400;
        font-size: 12px;
        color: var(--secondary-text);
    }
    .req { color: var(--danger); font-weight: 700; }

    .form-control {
        padding: 10px 14px;
        border: 1px solid var(--border-color);
        border-radius: 8px;
        font-size: 14px;
        font-family: inherit;
        background: white;
        color: var(--primary-text);
        width: 100%;
        transition: all 0.2s ease;
    }
    .form-control:focus {
        outline: none;
        border-color: var(--accent-color);
        box-shadow: 0 0 0 3px rgba(62, 98, 145, 0.1);
    }
    textarea.form-control { resize: vertical; font-family: inherit; }

    .form-control-file {
        display: block;
        padding: 8px 0;
        font-size: 14px;
        color: var(--primary-text);
        cursor: pointer;
        width: 100%;
    }
    .form-control-file::-webkit-file-upload-button {
        padding: 8px 16px;
        border: 1px solid var(--border-color);
        border-radius: 6px;
        background: var(--page-bg);
        color: var(--primary-text);
        cursor: pointer;
        font-family: inherit;
        font-size: 13px;
    }
    .form-control-file::-webkit-file-upload-button:hover { background: var(--border-color); }

    .form-hint { font-size: 12px; color: var(--secondary-text); margin-top: 2px; }

    /* Actions */
    .form-actions {
        display: flex;
        gap: 12px;
        padding-top: 20px;
        margin-top: 20px;
        border-top: 1px solid var(--border-color);
        flex-wrap: wrap;
    }

    /* Buttons */
    .btn {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 10px 24px;
        border-radius: 8px;
        font-size: 14px;
        font-weight: 500;
        text-decoration: none;
        border: 1px solid transparent;
        cursor: pointer;
        transition: all 0.2s ease;
        font-family: inherit;
        line-height: 1.4;
    }
    .btn-primary   { background: var(--accent-color); color: white; border-color: var(--accent-color); }
    .btn-primary:hover { background: var(--accent-dark); border-color: var(--accent-dark); color: white; }
    .btn-secondary { background: var(--page-bg); color: var(--primary-text); border-color: var(--border-color); }
    .btn-secondary:hover { background: var(--border-color); }

    /* Alerts */
    .alert {
        padding: 16px 20px;
        border-radius: 12px;
        margin-bottom: 20px;
        border-left: 4px solid transparent;
        font-size: 14px;
    }
    .alert-danger {
        background: #FDF0ED;
        border-left-color: var(--danger);
        color: #8A4A3A;
    }
    .alert-danger ul { margin: 8px 0 0 20px; padding: 0; }
    .alert-danger ul li { margin-bottom: 4px; }

    /* Responsive */
    @media (max-width: 640px) {
        .apply-opportunity-page { margin: 12px auto; padding: 0 12px; }
        .opportunity-card, .form-card { padding: 18px 16px; }
        .form-actions { flex-direction: column; }
        .form-actions .btn { width: 100%; justify-content: center; }
    }
</style>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>