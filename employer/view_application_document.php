<?php
// employer/view_application_document.php - Preview or download an application document.

$pageTitle = 'Application Document';
$pageSubtitle = 'Preview the applicant\'s document';

define('REQUIRE_LOGIN', true);
define('REQUIRE_ROLE', 'employer');

require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/auth_check.php';

$documentIdInput = $_GET['id'] ?? null;
$documentId = is_scalar($documentIdInput)
    ? filter_var($documentIdInput, FILTER_VALIDATE_INT)
    : false;
if ($documentId === false || $documentId === null || $documentId <= 0) {
    http_response_code(404);
    exit('Application document not found.');
}

$document = dbFetchOne(
    "SELECT d.document_id, d.application_id, d.file_path, d.original_name,
            o.title AS opportunity_title
     FROM application_documents d
     JOIN applications a ON a.application_id = d.application_id
     JOIN internship_opportunities o ON o.opportunity_id = a.opportunity_id
     JOIN employers e ON e.employer_id = o.employer_id
     WHERE d.document_id = ? AND e.user_id = ?",
    [(int)$documentId, (int)$_SESSION['user_id']]
);

if (!$document) {
    http_response_code(404);
    exit('Application document not found.');
}

$storedParts = explode('/', str_replace('\\', '/', (string)$document['file_path']));
$applicationId = (int)$document['application_id'];
if (count($storedParts) !== 2
    || $storedParts[0] !== (string)$applicationId
    || $storedParts[1] === ''
    || $storedParts[1] === '.'
    || $storedParts[1] === '..') {
    http_response_code(404);
    exit('Application document not found.');
}

$storageRoot = realpath(PUBLIC_PATH . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'applications');
$applicationDirectory = $storageRoot !== false
    ? realpath($storageRoot . DIRECTORY_SEPARATOR . $applicationId)
    : false;
$filePath = $applicationDirectory !== false
    ? realpath($applicationDirectory . DIRECTORY_SEPARATOR . $storedParts[1])
    : false;

if ($filePath === false
    || dirname($filePath) !== $applicationDirectory
    || !is_readable($filePath)) {
    http_response_code(404);
    exit('Application document not found.');
}

$extension = strtolower(pathinfo($storedParts[1], PATHINFO_EXTENSION));
$mimeTypes = [
    'pdf' => 'application/pdf',
    'doc' => 'application/msword',
    'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    'jpg' => 'image/jpeg',
    'jpeg' => 'image/jpeg',
    'png' => 'image/png',
];

if (!isset($mimeTypes[$extension])) {
    http_response_code(415);
    exit('Unsupported application document type.');
}

$originalName = trim((string)($document['original_name'] ?? ''));
if ($originalName === '') {
    $originalName = $storedParts[1];
}
$safeFileName = preg_replace('/[^A-Za-z0-9._-]/', '_', basename($originalName));
if ($safeFileName === '') {
    $safeFileName = 'application-document.' . $extension;
}

$sendFile = static function ($disposition) use ($filePath, $mimeTypes, $extension, $safeFileName) {
    if ($extension === 'pdf' && $disposition === 'inline') {
        header_remove('X-Frame-Options');
    }
    header('Content-Type: ' . $mimeTypes[$extension]);
    header('Content-Disposition: ' . $disposition . '; filename="' . $safeFileName . '"');
    header('Content-Length: ' . filesize($filePath));
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, no-store, max-age=0');
    readfile($filePath);
    exit;
};

if (($_GET['download'] ?? '') === '1') {
    $sendFile('attachment');
}

if (($_GET['raw'] ?? '') === '1') {
    if (!in_array($extension, ['pdf', 'docx', 'jpg', 'jpeg', 'png'], true)) {
        http_response_code(400);
        exit('Invalid document preview request.');
    }
    $sendFile('inline');
}

if (!in_array($extension, ['pdf', 'doc', 'docx', 'jpg', 'jpeg', 'png'], true)) {
    http_response_code(415);
    exit('Unsupported application document type.');
}

header('Cache-Control: private, no-store, max-age=0');
$returnUrl = BASE_URL . '/employer/view_application.php?id=' . $applicationId;
$downloadUrl = BASE_URL . '/employer/view_application_document.php?'
    . http_build_query(['id' => (int)$documentId, 'download' => 1]);
$rawUrl = BASE_URL . '/employer/view_application_document.php?'
    . http_build_query(['id' => (int)$documentId, 'raw' => 1]);

require_once dirname(__DIR__) . '/includes/header.php';
?>

<main class="application-document-preview">
    <div class="document-preview-toolbar">
        <div>
            <h2><?php echo htmlspecialchars($originalName, ENT_QUOTES, 'UTF-8'); ?></h2>
            <p><?php echo htmlspecialchars($document['opportunity_title'], ENT_QUOTES, 'UTF-8'); ?></p>
        </div>
        <div class="document-preview-actions">
            <a class="btn btn-secondary" href="<?php echo htmlspecialchars($returnUrl, ENT_QUOTES, 'UTF-8'); ?>">
                Return to application
            </a>
            <a class="btn btn-primary" href="<?php echo htmlspecialchars($downloadUrl, ENT_QUOTES, 'UTF-8'); ?>">
                Download original
            </a>
        </div>
    </div>

    <?php if ($extension === 'docx'): ?>
        <section class="document-preview-panel">
            <p id="document-preview-status" role="status">Preparing document preview...</p>
            <iframe
                id="document-preview-frame"
                title="<?php echo htmlspecialchars($originalName, ENT_QUOTES, 'UTF-8'); ?>"
                sandbox=""
                referrerpolicy="no-referrer"
                hidden></iframe>
            <div id="document-preview-source"
                 data-file-url="<?php echo htmlspecialchars($rawUrl, ENT_QUOTES, 'UTF-8'); ?>"></div>
        </section>
    <?php elseif ($extension === 'pdf'): ?>
        <section class="document-preview-panel">
            <iframe
                class="document-preview-file-frame"
                title="<?php echo htmlspecialchars($originalName, ENT_QUOTES, 'UTF-8'); ?>"
                src="<?php echo htmlspecialchars($rawUrl, ENT_QUOTES, 'UTF-8'); ?>"></iframe>
        </section>
    <?php elseif (in_array($extension, ['jpg', 'jpeg', 'png'], true)): ?>
        <section class="document-preview-panel document-image-panel">
            <img class="document-image-preview"
                 src="<?php echo htmlspecialchars($rawUrl, ENT_QUOTES, 'UTF-8'); ?>"
                 alt="<?php echo htmlspecialchars($originalName, ENT_QUOTES, 'UTF-8'); ?>">
        </section>
    <?php else: ?>
        <section class="document-preview-panel preview-unavailable">
            <h3>This Word document cannot be previewed in the browser.</h3>
            <p>Download the original .doc file to view it in a word processor.</p>
        </section>
    <?php endif; ?>
</main>

<style>
    .application-document-preview { max-width: 1100px; margin: 0 auto; }
    .document-preview-toolbar {
        display: flex; justify-content: space-between; align-items: center;
        gap: 16px; margin-bottom: 18px; padding: 18px 22px;
        background: var(--card-bg); border: 1px solid var(--border-color); border-radius: 12px;
    }
    .document-preview-actions { display: flex; flex-wrap: wrap; gap: 8px; }
    .document-preview-toolbar h2 { margin: 0; color: var(--primary-text); font-size: 18px; }
    .document-preview-toolbar p { margin: 5px 0 0; color: var(--secondary-text); font-size: 13px; }
    .document-preview-panel {
        min-height: 65vh; padding: 18px; background: var(--card-bg);
        border: 1px solid var(--border-color); border-radius: 12px;
    }
    #document-preview-status { color: var(--secondary-text); }
    #document-preview-frame {
        display: block; width: 100%; min-height: 70vh;
        border: 1px solid var(--border-color); background: #fff;
    }
    #document-preview-frame[hidden] { display: none; }
    .document-preview-file-frame { display: block; width: 100%; min-height: 70vh; border: 0; background: #fff; }
    .document-image-panel { display: grid; place-items: center; }
    .document-image-preview { display: block; max-width: 100%; max-height: 75vh; object-fit: contain; }
    .preview-unavailable { min-height: auto; }
    .preview-unavailable h3 { margin-top: 0; color: var(--primary-text); }
    .preview-unavailable p { margin-bottom: 0; color: var(--secondary-text); }
    @media (max-width: 600px) {
        .document-preview-toolbar { align-items: flex-start; flex-direction: column; }
        .document-preview-actions { width: 100%; }
        #document-preview-frame { min-height: 60vh; }
        .document-preview-file-frame { min-height: 60vh; }
    }
</style>

<?php if ($extension === 'docx'): ?>
    <script src="<?php echo ASSETS_URL; ?>/js/mammoth.browser.min.js" defer></script>
    <script src="<?php echo ASSETS_URL; ?>/js/application-document-preview.js" defer></script>
<?php endif; ?>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
