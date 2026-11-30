<?php
// admin/settings/site_settings.php - Site Settings Management

// Define page title
$pageTitle = 'Site Settings';
$pageSubtitle = 'Manage site identity and appearance';

// Define required permissions
define('REQUIRE_LOGIN', true);
define('REQUIRE_MAIN_ADMIN', true);

// Include configuration and functions
require_once dirname(__DIR__, 2) . '/config/config.php';
require_once dirname(__DIR__, 2) . '/config/database.php';
require_once dirname(__DIR__, 2) . '/includes/functions.php';
require_once dirname(__DIR__, 2) . '/includes/auth_check.php';
require_once dirname(__DIR__, 2) . '/includes/audit_log.php';

// Load settings helper
require_once dirname(__DIR__, 2) . '/includes/settings_helper.php';

// Get current settings
$settings = getSiteSettings();

// Initialize variables
$errors = [];
$success = false;
$successMessage = '';

// Process form submission for updating settings
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if (!validateCsrf()) {
        $errors[] = 'Security validation failed. Please try again.';
    } else {
        $action = $_POST['action'];

        if ($action === 'update_settings') {
            $site_name  = trim($_POST['site_name'] ?? '');
            $site_motto = trim($_POST['site_motto'] ?? '');

            if (empty($site_name)) {
                $errors[] = 'Site name is required.';
            } elseif (strlen($site_name) < 3) {
                $errors[] = 'Site name must be at least 3 characters long.';
            }

            if (empty($errors)) {
                $updateData = [
                    'site_name'  => $site_name,
                    'site_motto' => $site_motto
                ];

                if (updateSiteSettings($updateData, $_SESSION['user_id'])) {
                    $success = true;
                    $successMessage = 'Site settings updated successfully!';
                    $settings = getSiteSettings(true);
                } else {
                    $errors[] = 'Failed to update site settings. Please try again.';
                }
            }

        } elseif ($action === 'reset_settings') {
            if (resetSiteSettings($_SESSION['user_id'])) {
                $success = true;
                $successMessage = 'Site settings reset to defaults successfully!';
                $settings = getSiteSettings(true);
            } else {
                $errors[] = 'Failed to reset site settings. Please try again.';
            }
        } elseif ($action === 'delete_logo') {
            if (deleteSiteLogo($_SESSION['user_id'])) {
                $success = true;
                $successMessage = 'Logo deleted successfully!';
                $settings = getSiteSettings(true);
            } else {
                $errors[] = 'Failed to delete logo.';
            }
        }
    }
}

// Process logo upload
if ($_SERVER['REQUEST_METHOD'] === 'POST'
    && isset($_FILES['site_logo'])
    && $_FILES['site_logo']['error'] !== UPLOAD_ERR_NO_FILE
) {
    if (!validateCsrf()) {
        $errors[] = 'Security validation failed. Please try again.';
    } else {
        $result = uploadSiteLogo($_FILES['site_logo'], $_SESSION['user_id']);

        if ($result['success']) {
            $success = true;
            $successMessage = $result['message'];
            $settings = getSiteSettings(true);
        } else {
            $errors[] = $result['message'];
        }
    }
}

// Include header
require_once dirname(__DIR__, 2) . '/includes/header.php';
?>

<!-- ============================================ -->
<!-- SITE SETTINGS -->
<!-- ============================================ -->

<div class="site-settings-page">

    <!-- Success Message -->
    <?php if ($success): ?>
        <div class="alert alert-success">
            <div class="alert-content">
                <span class="alert-icon"></span>
                <div>
                    <strong>Success!</strong>
                    <p><?php echo htmlspecialchars($successMessage); ?></p>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <!-- Error Messages -->
    <?php if (!empty($errors)): ?>
        <div class="alert alert-danger">
            <div class="alert-content">
                <span class="alert-icon"></span>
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

    <!-- Site Settings Form -->
    <div class="card">
        <div class="card-header">
            <h3 class="card-title"> Site Settings</h3>
            <span class="card-subtitle">Configure your site's identity and appearance</span>
        </div>

        <form method="POST" action="" class="settings-form" enctype="multipart/form-data">
            <?php echo csrfField(); ?>
            <input type="hidden" name="action" value="update_settings">

            <div class="form-group">
                <label class="form-label" for="site_name">
                    Site Name <span class="required">*</span>
                </label>
                <input type="text"
                       id="site_name"
                       name="site_name"
                       class="form-control"
                       value="<?php echo htmlspecialchars($settings['site_name'] ?? DEFAULT_SITE_NAME); ?>"
                       required>
                <div class="form-hint">This name appears in the header and browser title bar</div>
            </div>

            <div class="form-group">
                <label class="form-label" for="site_motto">Site Motto</label>
                <input type="text"
                       id="site_motto"
                       name="site_motto"
                       class="form-control"
                       value="<?php echo htmlspecialchars($settings['site_motto'] ?? ''); ?>"
                       placeholder="Enter a catchy motto for your site">
                <div class="form-hint">This appears below the site name in the header</div>
            </div>

            <div class="form-actions">
                <button type="submit" class="btn btn-primary">
                    <span class="btn-icon"></span> Save Settings
                </button>
                <button type="button" class="btn btn-warning" onclick="resetSettings()">
                    <span class="btn-icon"></span> Reset to Defaults
                </button>
            </div>
        </form>
    </div>

    <!-- Logo Management -->
    <div class="card">
        <div class="card-header">
            <h3 class="card-title"> Logo Management</h3>
            <span class="card-subtitle">Upload or change your site logo</span>
        </div>

        <div class="logo-section">
            <div class="logo-preview">
                <h4>Current Logo</h4>
                <div class="logo-display">
                    <img src="<?php echo htmlspecialchars(getSiteLogoUrl()); ?>"
                         alt="<?php echo htmlspecialchars($settings['site_name'] ?? DEFAULT_SITE_NAME); ?>"
                         class="site-logo-preview"
                         onerror="this.src='<?php echo ASSETS_URL; ?>/images/default-logo.png'">
                </div>
                <div class="logo-info">
                    <p><strong>Current file:</strong> <?php echo htmlspecialchars($settings['site_logo_path'] ?? DEFAULT_LOGO_PATH); ?></p>
                    <?php if (($settings['site_logo_path'] ?? DEFAULT_LOGO_PATH) !== DEFAULT_LOGO_PATH): ?>
                        <p><strong>Custom logo</strong> (not default)</p>
                    <?php else: ?>
                        <p><em>Using default logo</em></p>
                    <?php endif; ?>
                </div>
            </div>

            <div class="logo-upload">
                <h4>Upload New Logo</h4>
                <form method="POST" action="" enctype="multipart/form-data" class="logo-upload-form">
                    <?php echo csrfField(); ?>
                    <input type="hidden" name="action" value="upload_logo">

                    <div class="form-group">
                        <label class="form-label" for="site_logo">Choose Logo Image</label>
                        <input type="file"
                               id="site_logo"
                               name="site_logo"
                               class="form-control-file"
                               accept="image/jpeg,image/png,image/gif,image/svg+xml,image/webp">
                        <div class="form-hint">
                            Recommended size: 200x200px or larger.
                            Allowed formats: JPG, PNG, GIF, SVG, WEBP.
                            Max size: 5MB.
                        </div>
                    </div>

                    <div class="form-actions">
                        <button type="submit" class="btn btn-primary">
                            <span class="btn-icon"></span> Upload Logo
                        </button>
                        <?php if (($settings['site_logo_path'] ?? DEFAULT_LOGO_PATH) !== DEFAULT_LOGO_PATH): ?>
                            <button type="button" class="btn btn-danger" onclick="deleteLogo()">
                                <span class="btn-icon"></span> Delete Logo
                            </button>
                        <?php endif; ?>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Current Settings Preview -->
    <div class="card">
        <div class="card-header">
            <h3 class="card-title"> Live Preview</h3>
            <span class="card-subtitle">See how your site looks with current settings</span>
        </div>

        <div class="preview-section">
            <div class="preview-header">
                <div class="preview-logo">
                    <img src="<?php echo htmlspecialchars(getSiteLogoUrl()); ?>"
                         alt="<?php echo htmlspecialchars($settings['site_name'] ?? DEFAULT_SITE_NAME); ?>"
                         class="preview-logo-img"
                         onerror="this.src='<?php echo ASSETS_URL; ?>/images/default-logo.png'">
                </div>
                <div class="preview-brand">
                    <div class="preview-name"><?php echo htmlspecialchars($settings['site_name'] ?? DEFAULT_SITE_NAME); ?></div>
                    <?php if (!empty($settings['site_motto'])): ?>
                        <div class="preview-motto"><?php echo htmlspecialchars($settings['site_motto']); ?></div>
                    <?php endif; ?>
                </div>
            </div>
            <div class="preview-note">
                <p>This is a preview of how your header will appear. The actual site may vary based on theme.</p>
            </div>
        </div>
    </div>

    <!-- Reset Settings Form (Hidden) -->
    <form id="resetForm" method="POST" action="" style="display: none;">
        <?php echo csrfField(); ?>
        <input type="hidden" name="action" value="reset_settings">
    </form>

    <!-- Delete Logo Form (Hidden) -->
    <form id="deleteLogoForm" method="POST" action="" style="display: none;">
        <?php echo csrfField(); ?>
        <input type="hidden" name="action" value="delete_logo">
    </form>

    <!-- Info Card -->
    <div class="info-card">
        <div class="info-icon">ℹ</div>
        <div class="info-content">
            <h4>About Site Settings</h4>
            <ul>
                <li><strong>Site Name:</strong> Appears in the header, browser title, and throughout the system</li>
                <li><strong>Site Motto:</strong> A short tagline that appears below the site name</li>
                <li><strong>Logo:</strong> Upload a custom logo to replace the default. Recommended size: 200x200px</li>
                <li><strong>Reset to Defaults:</strong> Restores the original site name, motto, and logo</li>
                <li>Changes take effect immediately across the entire site</li>
            </ul>
        </div>
    </div>
</div>

<!-- ============================================ -->
<!-- STYLES -->
<!-- ============================================ -->
<style>
    .site-settings-page { max-width: 900px; margin: 0 auto; }

    .settings-form { display: flex; flex-direction: column; gap: 16px; }
    .form-group { display: flex; flex-direction: column; gap: 4px; }
    .form-label { font-size: 14px; font-weight: 600; color: var(--primary-text); }
    .required { color: var(--danger); }
    .form-hint { font-size: 12px; color: var(--secondary-text); margin-top: 2px; }

    .form-control {
        padding: 10px 14px; border: 1px solid var(--border-color);
        border-radius: 8px; font-size: 14px; font-family: inherit;
        background: white; color: var(--primary-text); width: 100%;
        transition: all 0.2s ease;
    }
    .form-control:focus {
        outline: none; border-color: var(--accent-color);
        box-shadow: 0 0 0 3px rgba(62, 98, 145, 0.1);
    }

    .form-control-file {
        display: block; padding: 8px 0; font-size: 14px;
        color: var(--primary-text); cursor: pointer; width: 100%;
    }
    .form-control-file::-webkit-file-upload-button {
        padding: 8px 16px; border: 1px solid var(--border-color);
        border-radius: 6px; background: var(--page-bg);
        color: var(--primary-text); cursor: pointer;
        font-family: inherit; font-size: 13px;
        transition: all 0.2s ease;
    }
    .form-control-file::-webkit-file-upload-button:hover {
        background: var(--border-color);
    }

    .card {
        background: var(--card-bg); border-radius: 12px;
        border: 1px solid var(--border-color);
        box-shadow: 0 1px 3px rgba(0,0,0,0.06);
        padding: 20px 24px; margin-bottom: 20px;
    }
    .card-header {
        display: flex; justify-content: space-between; align-items: center;
        margin-bottom: 16px; padding-bottom: 12px;
        border-bottom: 1px solid var(--border-color);
        flex-wrap: wrap; gap: 8px;
    }
    .card-title { font-size: 16px; font-weight: 600; color: var(--primary-text); margin: 0; }
    .card-subtitle { font-size: 13px; color: var(--secondary-text); }

    .form-actions {
        display: flex; gap: 12px; padding-top: 12px;
        border-top: 1px solid var(--border-color); flex-wrap: wrap;
    }

    .btn {
        display: inline-flex; align-items: center; gap: 6px;
        padding: 10px 24px; border-radius: 8px;
        font-size: 14px; font-weight: 500;
        text-decoration: none; border: 1px solid transparent;
        cursor: pointer; transition: all 0.2s ease;
        font-family: inherit; line-height: 1.4;
    }
    .btn-primary { background: var(--accent-color); color: white; border-color: var(--accent-color); }
    .btn-primary:hover { background: var(--accent-dark); border-color: var(--accent-dark); }
    .btn-warning { background: var(--warning); color: var(--primary-text); border-color: var(--warning); }
    .btn-warning:hover { background: #D4A94A; }
    .btn-danger  { background: var(--danger); color: white; border-color: var(--danger); }
    .btn-danger:hover { background: #C0705A; }
    .btn-icon { font-size: 16px; }

    .logo-section { display: grid; grid-template-columns: 1fr 1fr; gap: 24px; }
    .logo-preview { display: flex; flex-direction: column; gap: 12px; }
    .logo-preview h4,
    .logo-upload h4 {
        font-size: 14px; font-weight: 600;
        color: var(--secondary-text);
        margin: 0; text-transform: uppercase; letter-spacing: 0.3px;
    }
    .logo-display {
        padding: 20px; background: var(--page-bg); border-radius: 8px;
        border: 1px solid var(--border-color);
        display: flex; align-items: center; justify-content: center;
        min-height: 150px;
    }
    .site-logo-preview { max-height: 120px; max-width: 200px; object-fit: contain; }
    .logo-info { font-size: 13px; color: var(--secondary-text); line-height: 1.6; }
    .logo-info p { margin: 4px 0; }
    .logo-upload { display: flex; flex-direction: column; gap: 12px; }
    .logo-upload-form { display: flex; flex-direction: column; gap: 12px; }

    .preview-section {
        padding: 20px; background: var(--page-bg);
        border-radius: 8px; border: 1px solid var(--border-color);
    }
    .preview-header {
        display: flex; align-items: center; gap: 16px;
        padding: 12px 20px; background: white;
        border-radius: 8px; border: 1px solid var(--border-color);
    }
    .preview-logo { flex-shrink: 0; }
    .preview-logo-img { height: 40px; width: auto; object-fit: contain; }
    .preview-brand { display: flex; flex-direction: column; }
    .preview-name {
        font-size: 18px; font-weight: 700;
        color: var(--brand-text, #3E6291);
    }
    .preview-motto {
        font-size: 11px; color: var(--secondary-text);
        font-weight: 400;
    }
    .preview-note {
        margin-top: 12px; font-size: 13px;
        color: var(--secondary-text);
        font-style: italic; text-align: center;
    }

    .alert {
        padding: 16px 20px; border-radius: 12px;
        margin-bottom: 20px; border-left: 4px solid transparent;
    }
    .alert-success { background: #EDF7F3; border-left-color: var(--success); color: #2D6B56; }
    .alert-danger  { background: #FDF0ED; border-left-color: var(--danger);  color: #8A4A3A; }
    .alert-content { display: flex; gap: 12px; align-items: flex-start; }
    .alert-icon { font-size: 24px; flex-shrink: 0; }
    .alert-content ul { margin: 6px 0 0 20px; padding: 0; }
    .alert-content ul li { margin-bottom: 2px; }
    .alert-content p { margin: 4px 0 0 0; }

    .info-card {
        display: flex; align-items: flex-start; gap: 14px;
        background: #EBF2FA; border-radius: 12px;
        padding: 16px 20px; margin-top: 20px;
        border: 1px solid rgba(62, 98, 145, 0.2);
    }
    .info-icon { font-size: 24px; flex-shrink: 0; }
    .info-content h4 {
        font-size: 15px; font-weight: 600;
        color: var(--primary-text); margin: 0 0 6px 0;
    }
    .info-content ul {
        margin: 0; padding: 0 0 0 20px;
        font-size: 14px; color: var(--secondary-text);
    }
    .info-content ul li { margin-bottom: 4px; }

    @media (max-width: 768px) {
        .logo-section { grid-template-columns: 1fr; gap: 20px; }
        .form-actions { flex-direction: column; }
        .form-actions .btn { width: 100%; justify-content: center; }
        .card { padding: 16px; }
        .card-header { flex-direction: column; align-items: flex-start; }
        .alert-content { flex-direction: column; }
        .preview-header { flex-wrap: wrap; }
        .info-card { flex-direction: column; }
    }
    @media (max-width: 480px) {
        .form-control { font-size: 13px; padding: 8px 12px; }
        .card { padding: 12px; }
        .logo-display { min-height: 100px; }
        .site-logo-preview { max-height: 80px; }
    }
</style>

<!-- ============================================ -->
<!-- JAVASCRIPT -->
<!-- ============================================ -->
<script>
function resetSettings() {
    if (confirm('Are you sure you want to reset all site settings to their default values? This action cannot be undone.')) {
        document.getElementById('resetForm').submit();
    }
}

function deleteLogo() {
    if (confirm('Are you sure you want to delete the custom logo? The default logo will be used.')) {
        document.getElementById('deleteLogoForm').submit();
    }
}

document.addEventListener('DOMContentLoaded', function() {
    var fileInput = document.getElementById('site_logo');
    if (fileInput) {
        fileInput.addEventListener('change', function(e) {
            var fileName = this.files[0] ? this.files[0].name : '';
            var fileSize = this.files[0] ? (this.files[0].size / 1024 / 1024).toFixed(2) + ' MB' : '';

            if (fileName) {
                var reader = new FileReader();
                reader.onload = function(e) {
                    var previewImg = document.querySelector('.site-logo-preview');
                    if (previewImg) previewImg.src = e.target.result;
                };
                reader.readAsDataURL(this.files[0]);

                var hint = fileInput.parentElement.querySelector('.form-hint');
                if (hint) {
                    hint.textContent = 'Selected: ' + fileName + ' (' + fileSize + ')';
                    hint.style.color = 'var(--accent-color)';
                }
            }
        });
    }
});
</script>

<?php
require_once dirname(__DIR__, 2) . '/includes/footer.php';
?>