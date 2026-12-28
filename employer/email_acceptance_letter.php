<?php
// employer/email_acceptance_letter.php - Review and confirm an acceptance-letter email.

$pageTitle = 'Review Acceptance Email';
$pageSubtitle = 'Verify the recipient and email before sending';

define('REQUIRE_LOGIN', true);
define('REQUIRE_ROLE', 'employer');

require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/auth_check.php';
require_once dirname(__DIR__) . '/includes/acceptance_letter.php';
require_once dirname(__DIR__) . '/includes/acceptance_template.php';
require_once dirname(__DIR__) . '/includes/mailer.php';

$sourceInput = $_SERVER['REQUEST_METHOD'] === 'POST'
    ? ($_POST['letter_source'] ?? 'system')
    : ($_GET['source'] ?? 'system');
if (!is_string($sourceInput) || !in_array($sourceInput, ['system', 'template'], true)) {
    http_response_code(400);
    exit('Invalid acceptance-letter source.');
}
$letterSource = $sourceInput;

$applicationIdInput = $_GET['id'] ?? null;
$applicationId = is_scalar($applicationIdInput)
    ? filter_var($applicationIdInput, FILTER_VALIDATE_INT)
    : false;

if ($applicationId === false || $applicationId === null || $applicationId <= 0) {
    setFlash('error', 'Invalid application.');
    redirect(BASE_URL . '/employer/dashboard.php');
    exit;
}

$applicationId = (int)$applicationId;
$app = dbFetchOne(
    "SELECT a.application_id, a.status, a.acceptance_letter_path,
            s.user_id AS student_user_id, s.full_name AS student_name, s.email AS student_email,
            o.title AS opportunity_title,
            e.employer_id, e.company_name
     FROM applications a
     JOIN internship_opportunities o ON o.opportunity_id = a.opportunity_id
     JOIN students s ON s.student_id = a.student_id
     JOIN employers e ON e.employer_id = o.employer_id
     WHERE a.application_id = ? AND e.user_id = ?",
    [$applicationId, (int)$_SESSION['user_id']]
);

if (!$app) {
    http_response_code(404);
    exit('Application not found.');
}

if ($app['status'] !== 'approved') {
    setFlash('error', 'Only approved applications can email acceptance letters.');
    redirect(BASE_URL . '/employer/view_application.php?id=' . $applicationId);
    exit;
}

$letterRelativePath = $applicationId . '/acceptance_letter.pdf';
$systemLetterPath = APPLICATION_UPLOAD_PATH . DIRECTORY_SEPARATOR
    . $applicationId . DIRECTORY_SEPARATOR . 'acceptance_letter.pdf';
$templateInfo = employerAcceptanceTemplateInfo((int)$app['employer_id']);
$templateAvailable = $templateInfo && !empty($templateInfo['readable']);
$letterPath = '';
$letterAvailable = false;
$preparationError = '';

if ($letterSource === 'template') {
    if (!$templateAvailable) {
        $preparationError = 'Upload a company template before selecting this option.';
    } else {
        try {
            $letterResult = generateEmployerAcceptanceTemplatePdf($applicationId, (int)$app['employer_id']);
            $letterPath = $letterResult['path'] ?? '';
            $letterAvailable = !empty($letterResult['success'])
                && is_file($letterPath)
                && is_readable($letterPath);
        } catch (Throwable $exception) {
            error_log('Company acceptance template PDF generation failed for application #' . $applicationId . ': ' . $exception->getMessage());
            $preparationError = 'The company template could not be prepared as a PDF. Check that the template is valid and try again.';
        }
    }
} else {
    $letterPath = $systemLetterPath;
    $letterAvailable = $app['acceptance_letter_path'] === $letterRelativePath
        && is_file($letterPath)
        && is_readable($letterPath);
    if (!$letterAvailable) {
        try {
            $letterResult = generateAcceptanceLetter($applicationId);
        } catch (Throwable $exception) {
            error_log('Acceptance letter generation failed while preparing email for application #' . $applicationId . ': ' . $exception->getMessage());
            $letterResult = ['success' => false];
        }

        $letterAvailable = !empty($letterResult['success'])
            && is_file($letterPath)
            && is_readable($letterPath);
        if ($letterAvailable) {
            $app['acceptance_letter_path'] = $letterRelativePath;
        } else {
            error_log('Acceptance letter unavailable for application #' . $applicationId . ': ' . ($letterResult['message'] ?? 'file missing'));
            $preparationError = 'The acceptance letter could not be prepared. Please try again or contact the administrator.';
        }
    }
}

$sourceQuery = ['id' => $applicationId, 'source' => $letterSource];
$returnUrl = BASE_URL . '/employer/email_acceptance_letter.php?' . http_build_query($sourceQuery);
$previewUrl = BASE_URL . '/employer/email_acceptance_letter.php?'
    . http_build_query($sourceQuery + ['preview' => 1]);
$pdfUrl = BASE_URL . '/employer/email_acceptance_letter.php?'
    . http_build_query($sourceQuery + ['pdf' => 1]);
$downloadUrl = BASE_URL . '/employer/email_acceptance_letter.php?'
    . http_build_query($sourceQuery + ['download' => 1]);

$sendAcceptancePdf = static function ($disposition) use ($letterPath, $applicationId, $letterSource) {
    header('Content-Type: application/pdf');
    header('Content-Disposition: ' . $disposition . '; filename="acceptance-letter-' . $applicationId . '-' . $letterSource . '.pdf"');
    header('Content-Length: ' . filesize($letterPath));
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, no-store, max-age=0');
    readfile($letterPath);
    exit;
};

if (($_GET['download'] ?? '') === '1') {
    if (!$letterAvailable) {
        http_response_code(404);
        exit('Acceptance letter not found.');
    }
    $sendAcceptancePdf('attachment');
}

if (($_GET['pdf'] ?? '') === '1') {
    if (!$letterAvailable) {
        http_response_code(404);
        exit('Acceptance letter not found.');
    }
    $sendAcceptancePdf('inline');
}

if (($_GET['preview'] ?? '') === '1') {
    if (!$letterAvailable) {
        http_response_code(404);
        exit('Acceptance letter not found.');
    }

    $pageTitle = 'Acceptance Letter Preview';
    $pageSubtitle = 'View the PDF that will be attached to the email';
    header('Cache-Control: private, no-store, max-age=0');
    require_once dirname(__DIR__) . '/includes/header.php';
    ?>

    <main class="acceptance-letter-preview">
        <div class="preview-toolbar">
            <a class="btn btn-secondary" href="<?php echo htmlspecialchars($returnUrl, ENT_QUOTES, 'UTF-8'); ?>">
                &larr; Return to email review
            </a>
            <a class="btn btn-secondary" href="<?php echo htmlspecialchars($pdfUrl, ENT_QUOTES, 'UTF-8'); ?>"
               target="_blank" rel="noopener">
                Open PDF in new tab
            </a>
            <a class="btn btn-primary" href="<?php echo htmlspecialchars($downloadUrl, ENT_QUOTES, 'UTF-8'); ?>">
                Download PDF
            </a>
        </div>
        <iframe
            class="acceptance-letter-frame"
            title="Acceptance letter PDF"
            src="<?php echo htmlspecialchars($pdfUrl, ENT_QUOTES, 'UTF-8'); ?>"></iframe>
        <p class="preview-fallback">
            If the embedded viewer is blank, use <strong>Open PDF in new tab</strong> above to view the same PDF directly.
        </p>
    </main>

    <style>
        .acceptance-letter-preview { max-width: 1100px; margin: 0 auto; }
        .preview-toolbar { display: flex; justify-content: space-between; gap: 12px; margin-bottom: 16px; }
        .acceptance-letter-frame { display: block; width: 100%; height: 78vh; border: 1px solid var(--border-color); background: #fff; }
        .preview-fallback { margin-top: 10px; color: var(--secondary-text); font-size: 13px; }
        @media (max-width: 600px) {
            .preview-toolbar { flex-direction: column; }
            .acceptance-letter-frame { height: 68vh; }
        }
    </style>

    <?php
    require_once dirname(__DIR__) . '/includes/footer.php';
    exit;
}

$emailValid = is_string($app['student_email'])
    && filter_var($app['student_email'], FILTER_VALIDATE_EMAIL) !== false;
$studentApplicationsUrl = BASE_URL . '/student/my_applications.php';
$emailSubject = 'Acceptance letter — ' . $app['opportunity_title'];
$emailBody = '<p>Dear ' . htmlspecialchars($app['student_name'], ENT_QUOTES, 'UTF-8') . ',</p>'
    . '<p>Your acceptance letter for <strong>' . htmlspecialchars($app['opportunity_title'], ENT_QUOTES, 'UTF-8')
    . '</strong> at <strong>' . htmlspecialchars($app['company_name'], ENT_QUOTES, 'UTF-8')
    . '</strong> is attached.</p>'
    . '<p>You can also access the letter from <a href="' . htmlspecialchars($studentApplicationsUrl, ENT_QUOTES, 'UTF-8')
    . '">My Applications</a>.</p>';
$emailText = 'Dear ' . $app['student_name'] . ",\n\n"
    . 'Your acceptance letter for ' . $app['opportunity_title'] . ' at ' . $app['company_name']
    . " is attached.\n\nYou can also access it from My Applications after logging in.";
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validateCsrf()) {
        // The CSRF helper sets the user-facing error message.
    } elseif (($_POST['preview_selected'] ?? '') === '1') {
        if ($letterAvailable) {
            redirect(BASE_URL . '/employer/email_acceptance_letter.php?'
                . http_build_query($sourceQuery + ['preview' => 1]));
            exit;
        }
    } elseif (($_POST['confirm_send'] ?? '') !== '1') {
        setFlash('error', 'Confirm that you have reviewed the recipient and email before sending.');
    } elseif (!$emailValid) {
        setFlash('error', 'The student does not have a valid email address on their profile.');
    } elseif (!$letterAvailable) {
        setFlash('error', $preparationError ?: 'The acceptance letter is not available to attach.');
    } else {
        if (!sendEmail(
            $app['student_email'],
            $emailSubject,
            $emailBody,
            $emailText,
            [$letterPath]
        )) {
            setFlash('error', 'The email could not be sent. Check the email configuration and try again.');
        } else {
            try {
                logAction(
                    (int)$_SESSION['user_id'],
                    'sent_acceptance_letter',
                    'application',
                    $applicationId,
                    'Emailed acceptance letter to ' . $app['student_email']
                );
            } catch (Throwable $exception) {
                error_log('Could not log acceptance letter email for application #' . $applicationId . ': ' . $exception->getMessage());
            }

            try {
                if (!createNotification(
                    (int)$app['student_user_id'],
                    'Your employer emailed you the acceptance letter for "' . $app['opportunity_title'] . '".',
                    $studentApplicationsUrl
                )) {
                    error_log('Acceptance letter email notification could not be recorded for application #' . $applicationId);
                }
            } catch (Throwable $exception) {
                error_log('Acceptance letter email notification failed for application #' . $applicationId . ': ' . $exception->getMessage());
            }

            setFlash('success', 'Acceptance letter emailed to ' . $app['student_email'] . '.');
            redirect(BASE_URL . '/employer/view_application.php?id=' . $applicationId);
            exit;
        }
    }
}

require_once dirname(__DIR__) . '/includes/header.php';
?>

<main class="acceptance-email-page">
    <a class="back-link" href="<?php echo BASE_URL; ?>/employer/view_application.php?id=<?php echo $applicationId; ?>">
        &larr; Return to application
    </a>

    <section class="card email-review-card">
        <div class="card-header">
            <h2 class="card-title">Review acceptance email</h2>
        </div>
        <div class="card-body">
            <p class="review-instructions">
                Verify the recipient, message, and selected acceptance letter below before sending.
            </p>

            <?php if ($preparationError !== ''): ?>
                <div class="alert alert-danger" role="alert"><?php echo htmlspecialchars($preparationError, ENT_QUOTES, 'UTF-8'); ?></div>
            <?php endif; ?>
            <?php if (!$emailValid): ?>
                <div class="alert alert-danger" role="alert">
                    The student profile does not contain a valid email address. Update it before sending.
                </div>
            <?php endif; ?>

            <dl class="email-review-details">
                <div>
                    <dt>To</dt>
                    <dd><?php echo htmlspecialchars($app['student_email'], ENT_QUOTES, 'UTF-8'); ?></dd>
                </div>
                <div>
                    <dt>Subject</dt>
                    <dd><?php echo htmlspecialchars($emailSubject, ENT_QUOTES, 'UTF-8'); ?></dd>
                </div>
                <div>
                    <dt>Attachment</dt>
                    <dd>
                        <?php if ($letterAvailable): ?>
                            <a href="<?php echo htmlspecialchars($previewUrl, ENT_QUOTES, 'UTF-8'); ?>"
                               target="_blank" rel="noopener">
                                Preview <?php echo $letterSource === 'template' ? 'company-template' : 'system-generated'; ?> PDF
                            </a>
                        <?php else: ?>
                            Acceptance letter unavailable
                        <?php endif; ?>
                    </dd>
                </div>
            </dl>

            <div class="email-message-preview">
                <h3>Email message</h3>
                <?php echo $emailBody; ?>
            </div>

            <form method="post" action="<?php echo BASE_URL; ?>/employer/email_acceptance_letter.php?id=<?php echo $applicationId; ?>">
                <?php echo csrfField(); ?>
                <fieldset class="letter-source-options">
                    <legend>Acceptance letter source</legend>
                    <label>
                        <input type="radio" name="letter_source" value="system"
                            <?php echo $letterSource === 'system' ? 'checked' : ''; ?>>
                        <span>Use the system-generated acceptance letter</span>
                    </label>
                    <label>
                        <input type="radio" name="letter_source" value="template"
                            <?php echo $letterSource === 'template' ? 'checked' : ''; ?>
                            <?php echo !$templateAvailable ? 'disabled' : ''; ?>>
                        <span>Use the company template (DOCX or PDF)<?php echo !$templateAvailable ? ' (not uploaded)' : ''; ?></span>
                    </label>
                    <a href="<?php echo BASE_URL; ?>/employer/acceptance_template.php">Manage company template</a>
                </fieldset>
                <button type="submit" name="preview_selected" value="1" class="btn btn-secondary" formnovalidate
                    >
                    Preview selected letter
                </button>
                <label class="email-confirmation">
                    <input type="checkbox" name="confirm_send" value="1" required
                        <?php echo (!$emailValid || !$letterAvailable) ? 'disabled' : ''; ?>>
                    <span>I have verified the recipient, message, and attached acceptance letter.</span>
                </label>
                <button type="submit" class="btn btn-primary"
                    <?php echo (!$emailValid || !$letterAvailable) ? 'disabled' : ''; ?>>
                    Confirm and send email
                </button>
            </form>
        </div>
    </section>
</main>

<style>
    .acceptance-email-page { max-width: 900px; margin: 0 auto; }
    .back-link { display: inline-block; margin-bottom: 16px; color: var(--accent-color); text-decoration: none; }
    .back-link:hover { text-decoration: underline; }
    .email-review-card { background: var(--card-bg); border: 1px solid var(--border-color); border-radius: 12px; }
    .email-review-card .card-header { padding: 14px 22px; background: var(--page-bg); border-bottom: 1px solid var(--border-color); }
    .email-review-card .card-body { padding: 22px; }
    .review-instructions { margin: 0 0 18px; color: var(--secondary-text); }
    .email-review-details { margin: 0 0 20px; border: 1px solid var(--border-color); border-radius: 8px; overflow: hidden; }
    .email-review-details > div { display: grid; grid-template-columns: 120px minmax(0, 1fr); gap: 12px; padding: 12px 14px; border-bottom: 1px solid var(--border-color); }
    .email-review-details > div:last-child { border-bottom: 0; }
    .email-review-details dt { font-weight: 600; color: var(--secondary-text); }
    .email-review-details dd { margin: 0; color: var(--primary-text); overflow-wrap: anywhere; }
    .email-message-preview { margin-bottom: 20px; padding: 18px; border: 1px solid var(--border-color); border-radius: 8px; background: var(--page-bg); color: var(--primary-text); }
    .email-message-preview h3 { margin: 0 0 14px; font-size: 15px; }
    .email-message-preview p:last-child { margin-bottom: 0; }
    .letter-source-options { display: grid; gap: 10px; margin: 0 0 20px; padding: 14px; border: 1px solid var(--border-color); border-radius: 8px; }
    .letter-source-options legend { padding: 0 6px; font-weight: 600; color: var(--primary-text); }
    .letter-source-options label { display: flex; gap: 9px; align-items: flex-start; color: var(--primary-text); }
    .letter-source-options a { justify-self: start; }
    .email-confirmation { display: flex; align-items: flex-start; gap: 10px; margin: 0 0 16px; color: var(--primary-text); }
    .email-confirmation input { margin-top: 4px; }
    @media (max-width: 600px) {
        .email-review-details > div { grid-template-columns: 1fr; gap: 4px; }
        .email-review-card .card-body { padding: 16px; }
    }
</style>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
