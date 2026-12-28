<?php

$pageTitle = 'Acceptance Letter Template';
$pageSubtitle = 'Upload and manage your company DOCX or PDF template';

define('REQUIRE_LOGIN', true);
define('REQUIRE_ROLE', 'employer');

require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/auth_check.php';
require_once dirname(__DIR__) . '/includes/acceptance_template.php';

$employer = dbFetchOne(
    'SELECT employer_id, company_name FROM employers WHERE user_id = ?',
    [(int)$_SESSION['user_id']]
);

if (!$employer) {
    setFlash('error', 'Employer profile not found.');
    redirect(BASE_URL . '/auth/logout.php');
    exit;
}

$employerId = (int)$employer['employer_id'];
$templateInfo = employerAcceptanceTemplateInfo($employerId);
$errors = [];

if (($_GET['download'] ?? '') === '1') {
    if (!$templateInfo || empty($templateInfo['readable'])) {
        http_response_code(404);
        exit('Acceptance-letter template not found.');
    }

    $mimeType = $templateInfo['extension'] === 'pdf'
        ? 'application/pdf'
        : 'application/vnd.openxmlformats-officedocument.wordprocessingml.document';
    header('Content-Type: ' . $mimeType);
    header('Content-Disposition: attachment; filename="acceptance-letter-template.' . $templateInfo['extension'] . '"');
    header('Content-Length: ' . filesize($templateInfo['path']));
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, no-store, max-age=0');
    readfile($templateInfo['path']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = is_string($_POST['action'] ?? null) ? $_POST['action'] : '';
    if (!validateCsrf()) {
        $errors[] = 'Security validation failed. Please try again.';
    } elseif ($action === 'upload') {
        try {
            saveEmployerAcceptanceTemplate($_FILES['template_file'] ?? null, $employerId);
            setFlash('success', 'Your acceptance-letter template was saved.');
            redirect(BASE_URL . '/employer/acceptance_template.php');
            exit;
        } catch (InvalidArgumentException $exception) {
            $errors[] = $exception->getMessage();
        } catch (Throwable $exception) {
            error_log('Employer acceptance template upload failed for employer #' . $employerId . ': ' . $exception->getMessage());
            $errors[] = 'The template could not be saved. Please try again or contact the administrator.';
        }
    } elseif ($action === 'remove') {
        if (!$templateInfo) {
            $errors[] = 'There is no acceptance-letter template to remove.';
        } else {
            $removedAll = true;
            foreach (['docx', 'pdf'] as $extension) {
                $path = employerAcceptanceTemplatePath($employerId, $extension);
                if (is_file($path) && !unlink($path)) {
                    $removedAll = false;
                }
            }
            if (!$removedAll) {
                error_log('Employer acceptance template removal failed for employer #' . $employerId);
                $errors[] = 'The template could not be fully removed. Please try again or contact the administrator.';
            } else {
                setFlash('success', 'Your acceptance-letter template was removed.');
                redirect(BASE_URL . '/employer/acceptance_template.php');
                exit;
            }
        }
    } else {
        $errors[] = 'Invalid template action.';
    }
}

$templateInfo = employerAcceptanceTemplateInfo($employerId);
$templateAvailable = $templateInfo && !empty($templateInfo['readable']);
$templateDownloadUrl = BASE_URL . '/employer/acceptance_template.php?download=1';
$pdfTkAvailable = acceptanceTemplatePdfTkAvailable();

require_once dirname(__DIR__) . '/includes/header.php';
?>

<main class="acceptance-template-page">
    <a class="back-link" href="<?php echo BASE_URL; ?>/employer/dashboard.php">&larr; Return to dashboard</a>

    <?php if ($errors): ?>
        <div class="alert alert-danger" role="alert">
            <strong>Please correct the following:</strong>
            <ul><?php foreach ($errors as $error): ?><li><?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></li><?php endforeach; ?></ul>
        </div>
    <?php endif; ?>

    <section class="card">
        <div class="card-header">
            <h2 class="card-title">Company acceptance-letter template</h2>
        </div>
        <div class="card-body">
            <p>
                Upload one DOCX or PDF template for <?php echo htmlspecialchars((string)($employer['company_name'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>.
                DOCX templates and properly fielded PDFs are personalized; static PDFs are attached as uploaded.
            </p>

            <?php if ($templateAvailable): ?>
                <div class="template-current">
                    <span>Your company <?php echo strtoupper(htmlspecialchars($templateInfo['extension'], ENT_QUOTES, 'UTF-8')); ?> template is ready to use.</span>
                    <a class="btn btn-sm btn-secondary" href="<?php echo htmlspecialchars($templateDownloadUrl, ENT_QUOTES, 'UTF-8'); ?>">
                        Download current template
                    </a>
                    <form method="post" action="<?php echo BASE_URL; ?>/employer/acceptance_template.php"
                          onsubmit="return confirm('Remove your company acceptance-letter template?');">
                        <?php echo csrfField(); ?>
                        <input type="hidden" name="action" value="remove">
                        <button class="btn btn-sm btn-danger" type="submit">Remove template</button>
                    </form>
                </div>
            <?php else: ?>
                <p class="template-empty">No company template is currently uploaded. The system-generated PDF remains available.</p>
            <?php endif; ?>

            <h3>Required placeholders</h3>
            <p>For DOCX templates, include each exact token below and keep it as plain text in a single run:</p>
            <ul class="placeholder-list">
                <li><code>{{student_name}}</code></li>
                <li><code>{{current_date}}</code></li>
                <li><code>{{company_name}}</code></li>
                <li><code>{{opportunity_title}}</code></li>
            </ul>
            <p>For fillable PDFs, create text fields with these exact field names (without braces):</p>
            <ul class="placeholder-list">
                <li><code>student_name</code></li>
                <li><code>current_date</code></li>
                <li><code>company_name</code></li>
                <li><code>opportunity_title</code></li>
            </ul>
            <p>PDFs without these fillable text fields are used as uploaded and are not personalized.</p>

            <details>
                <summary>Optional placeholders you can use</summary>
                <p>For DOCX, use these tokens with braces. For fillable PDF templates, use the same names without braces.</p>
                <p class="optional-placeholders">
                    <?php foreach (acceptanceTemplateSupportedVariables() as $variable): ?>
                        <?php if (!in_array($variable, acceptanceTemplateRequiredVariables(), true)): ?>
                            <code>{{<?php echo htmlspecialchars($variable, ENT_QUOTES, 'UTF-8'); ?>}}</code>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </p>
            </details>

            <form method="post" enctype="multipart/form-data" class="template-upload-form">
                <?php echo csrfField(); ?>
                <input type="hidden" name="action" value="upload">
                <input type="hidden" name="MAX_FILE_SIZE" value="5242880">
                <label for="template_file">DOCX or PDF template (maximum 5 MB)</label>
                <input id="template_file" name="template_file" type="file"
                       accept=".docx,.pdf,application/pdf,application/vnd.openxmlformats-officedocument.wordprocessingml.document" required>
                <button class="btn btn-primary" type="submit">
                    <?php echo $templateAvailable ? 'Replace template' : 'Upload template'; ?>
                </button>
            </form>

            <p class="template-note">
                Templates and generated PDFs are stored in a private server directory. PDF form-field population requires
                PDFtk Server on the server. <?php echo $pdfTkAvailable ? 'PDFtk is available.' : 'PDFtk is not currently available, so PDFs will be attached unchanged.'; ?>
                DOCX conversion requires PHP GD; PNG and JPEG logos are supported.
            </p>
        </div>
    </section>
</main>

<style>
    .acceptance-template-page { max-width: 900px; margin: 0 auto; }
    .back-link { display: inline-block; margin-bottom: 16px; color: var(--accent-color); text-decoration: none; }
    .template-current { display: flex; flex-wrap: wrap; align-items: center; gap: 10px; padding: 14px; margin: 18px 0; border: 1px solid var(--border-color); border-radius: 8px; }
    .template-current span { flex: 1 1 220px; color: var(--primary-text); font-weight: 600; }
    .template-current form { margin: 0; }
    .template-empty, .template-note { color: var(--secondary-text); }
    .placeholder-list { display: grid; gap: 6px; }
    .optional-placeholders { display: flex; flex-wrap: wrap; gap: 8px; }
    .template-upload-form { display: grid; gap: 10px; margin-top: 20px; padding: 16px; border: 1px solid var(--border-color); border-radius: 8px; }
    .template-upload-form input[type="file"] { max-width: 100%; }
    .template-upload-form button { justify-self: start; }
    .template-note { margin: 16px 0 0; font-size: 13px; }
</style>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
