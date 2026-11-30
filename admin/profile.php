<?php
// admin/profile.php - Admin Profile Management
// Lives at PROJECT ROOT under admin/ (sibling of public/).
// dirname(__DIR__) = project root, so config/ + includes/ resolve directly.

$pageTitle = 'My Profile';
$pageSubtitle = 'Manage your name, account details, and profile photo';

define('REQUIRE_LOGIN', true);
define('REQUIRE_ROLE', 'admin');

require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/auth_check.php';

// Safe array accessor
if (!function_exists('sval')) {
    function sval($arr, $key, $default = '') {
        if (!is_array($arr)) return $default;
        return array_key_exists($key, $arr) && $arr[$key] !== null ? $arr[$key] : $default;
    }
}

if (!file_exists(AVATAR_UPLOAD_PATH)) {
    @mkdir(AVATAR_UPLOAD_PATH, 0755, true);
}

$userId = (int)($_SESSION['user_id'] ?? 0);

// ============================================
// Load current admin user row
// ============================================
$userRow = dbFetchOne(
    "SELECT user_id, email, full_name, role, admin_scope, faculty_id, status,
            force_password_change, profile_photo, created_at
     FROM users
     WHERE user_id = ? AND is_deleted = 0",
    [$userId]
);

if (!$userRow) {
    setFlash('error', 'Account not found.');
    redirect(BASE_URL . '/auth/logout.php');
    exit;
}

$user = array_merge([
    'user_id'               => 0,
    'email'                 => '',
    'full_name'             => '',
    'role'                  => 'admin',
    'admin_scope'           => 'main',
    'faculty_id'            => 0,
    'status'                => 'active',
    'force_password_change' => 0,
    'profile_photo'         => null,
    'created_at'            => null,
], $userRow);

// ============================================
// Display name resolution:
//   1. users.full_name  (if set)
//   2. derived from email local part
//   3. "Administrator"
// ============================================
$displayName = 'Administrator';
if (!empty($user['full_name'])) {
    $displayName = $user['full_name'];
} elseif (!empty($user['email'])) {
    $localPart = strstr($user['email'], '@', true);
    if ($localPart) {
        $displayName = ucwords(str_replace(['.', '_', '-'], ' ', $localPart));
    }
}

// ============================================
// Avatar URL
// ============================================
$avatarUrl = null;
if (!empty($user['profile_photo'])) {
    $abs = AVATAR_UPLOAD_PATH . '/' . $user['profile_photo'];
    if (file_exists($abs)) {
        $avatarUrl = AVATAR_UPLOAD_URL . '/' . rawurlencode($user['profile_photo']);
    }
}

// ============================================
// Scope + faculty
// ============================================
$scopeLabel = ($user['admin_scope'] === 'faculty') ? 'Faculty Admin' : 'Main Admin';

$facultyName = '';
if ($user['admin_scope'] === 'faculty' && !empty($user['faculty_id'])) {
    $fac = dbFetchOne(
        "SELECT faculty_name FROM faculties WHERE faculty_id = ?",
        [(int)$user['faculty_id']]
    );
    $facultyName = $fac['faculty_name'] ?? '';
}

$errors  = [];
$success = false;

// ============================================
// Save personal details (full_name)
// ============================================
if ($_SERVER['REQUEST_METHOD'] === 'POST'
    && isset($_POST['action'])
    && $_POST['action'] === 'save_details'
) {
    if (!validateCsrf()) {
        $errors[] = 'Security validation failed. Please try again.';
    } else {
        $full_name = trim($_POST['full_name'] ?? '');

        if ($full_name === '') {
            $errors[] = 'Full name is required.';
        } elseif (mb_strlen($full_name) < 2) {
            $errors[] = 'Full name must be at least 2 characters.';
        } elseif (mb_strlen($full_name) > 150) {
            $errors[] = 'Full name must be 150 characters or fewer.';
        }

        if (empty($errors)) {
            dbUpdate(
                'users',
                ['full_name' => $full_name],
                'user_id = ?',
                [$userId]
            );

            logAction(
                $userId,
                'updated_profile',
                'user',
                $userId,
                "Admin updated their full name"
            );

            $success = true;
            setFlash('success', 'Profile details updated successfully!');
            $user['full_name'] = $full_name;
            $displayName = $full_name;
        }
    }
}

// ============================================
// Photo upload
// ============================================
if ($_SERVER['REQUEST_METHOD'] === 'POST'
    && isset($_FILES['profile_photo'])
    && $_FILES['profile_photo']['error'] !== UPLOAD_ERR_NO_FILE
) {
    if (!validateCsrf()) {
        $errors[] = 'Security validation failed. Please try again.';
    } else {
        $file = $_FILES['profile_photo'];

        if ($file['error'] !== UPLOAD_ERR_OK) {
            $errors[] = 'Upload failed with error code ' . $file['error'] . '.';
        } elseif ($file['size'] > MAX_FILE_SIZE) {
            $errors[] = 'Photo exceeds the ' . (MAX_FILE_SIZE / 1024 / 1024) . 'MB limit.';
        } else {
            $imageInfo = @getimagesize($file['tmp_name']);
            if (!$imageInfo) {
                $errors[] = 'Uploaded file is not a valid image.';
            } else {
                $allowedMimes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
                if (!in_array($imageInfo['mime'], $allowedMimes, true)) {
                    $errors[] = 'Only JPG, PNG, GIF, and WEBP images are allowed.';
                } else {
                    $extMap = [
                        'image/jpeg' => 'jpg',
                        'image/png'  => 'png',
                        'image/gif'  => 'gif',
                        'image/webp' => 'webp',
                    ];
                    $ext        = $extMap[$imageInfo['mime']] ?? 'jpg';
                    $filename   = 'avatar_admin_' . $userId . '_'
                                . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
                    $targetPath = AVATAR_UPLOAD_PATH . '/' . $filename;

                    if (move_uploaded_file($file['tmp_name'], $targetPath)) {
                        if (!empty($user['profile_photo'])) {
                            $oldAbs = AVATAR_UPLOAD_PATH . '/' . $user['profile_photo'];
                            if (file_exists($oldAbs)) @unlink($oldAbs);
                        }

                        dbUpdate(
                            'users',
                            ['profile_photo' => $filename],
                            'user_id = ?',
                            [$userId]
                        );

                        logAction(
                            $userId,
                            'uploaded_profile_photo',
                            'user',
                            $userId,
                            "Admin uploaded profile photo: {$filename}"
                        );

                        $success = true;
                        setFlash('success', 'Profile photo updated successfully!');
                        $user['profile_photo'] = $filename;
                        $avatarUrl = AVATAR_UPLOAD_URL . '/' . rawurlencode($filename);
                    } else {
                        $errors[] = 'Failed to save the uploaded photo.';
                    }
                }
            }
        }
    }
}

// ============================================
// Photo removal
// ============================================
if ($_SERVER['REQUEST_METHOD'] === 'POST'
    && isset($_POST['action'])
    && $_POST['action'] === 'delete_profile_photo'
) {
    if (!validateCsrf()) {
        $errors[] = 'Security validation failed. Please try again.';
    } else {
        if (!empty($user['profile_photo'])) {
            $abs = AVATAR_UPLOAD_PATH . '/' . $user['profile_photo'];
            if (file_exists($abs)) @unlink($abs);

            dbUpdate(
                'users',
                ['profile_photo' => null],
                'user_id = ?',
                [$userId]
            );

            logAction(
                $userId,
                'deleted_profile_photo',
                'user',
                $userId,
                "Admin deleted profile photo"
            );

            $success = true;
            setFlash('success', 'Profile photo removed.');
            $user['profile_photo'] = null;
            $avatarUrl = null;
        }
    }
}

require_once dirname(__DIR__) . '/includes/header.php';
?>

<div class="admin-profile-page">

    <?php if ($success): ?>
        <div class="alert alert-success">
            <div class="alert-content">
                <span class="alert-icon"></span>
                <div>
                    <strong>Success!</strong>
                    <p><?php echo htmlspecialchars($_SESSION['flash']['message'] ?? 'Saved successfully!'); ?></p>
                </div>
            </div>
        </div>
    <?php endif; ?>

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

    <!-- Profile Header -->
    <div class="profile-header">
        <div class="profile-avatar-wrap">
            <?php if ($avatarUrl): ?>
                <img src="<?php echo htmlspecialchars($avatarUrl); ?>"
                     alt="Profile photo"
                     class="profile-avatar-img">
            <?php else: ?>
                <div class="profile-avatar">
                    <?php echo htmlspecialchars(strtoupper(substr($displayName, 0, 1))); ?>
                </div>
            <?php endif; ?>
        </div>
        <div class="profile-info">
            <h2><?php echo htmlspecialchars($displayName); ?></h2>
            <p>
                <span class="profile-meta"> <?php echo htmlspecialchars($scopeLabel); ?></span>
                <span class="profile-meta"> <?php echo htmlspecialchars($user['email']); ?></span>
                <?php if ($facultyName): ?>
                    <span class="profile-meta"> <?php echo htmlspecialchars($facultyName); ?></span>
                <?php endif; ?>
                <span class="profile-status <?php echo htmlspecialchars($user['status']); ?>">
                    <?php echo ucfirst(htmlspecialchars($user['status'])); ?>
                </span>
            </p>
        </div>
    </div>

    <!-- Personal Details -->
    <div class="card">
        <div class="card-header">
            <h3 class="card-title"> Personal Details</h3>
            <span class="card-subtitle">Your name appears in the top bar and on your account</span>
        </div>

        <form method="POST" action="" class="details-form">
            <?php echo csrfField(); ?>
            <input type="hidden" name="action" value="save_details">

            <div class="form-group">
                <label class="form-label" for="full_name">
                    Full Name <span class="required">*</span>
                </label>
                <input type="text"
                       id="full_name"
                       name="full_name"
                       class="form-control"
                       value="<?php echo htmlspecialchars($user['full_name']); ?>"
                       placeholder="e.g. Benson Kutto"
                       maxlength="150"
                       required>
                <div class="form-hint">
                    This replaces the name shown in the navbar. Leave it empty to keep the fallback based on your email.
                </div>
            </div>

            <div class="form-group">
                <label class="form-label">Email (read-only)</label>
                <input type="email"
                       class="form-control"
                       value="<?php echo htmlspecialchars($user['email']); ?>"
                       disabled>
                <div class="form-hint">Email can only be changed by another Main Admin.</div>
            </div>

            <div class="form-actions">
                <button type="submit" class="btn btn-primary">
                    <span class="btn-icon"></span> Save Details
                </button>
            </div>
        </form>
    </div>

    <!-- Profile Photo -->
    <div class="card">
        <div class="card-header">
            <h3 class="card-title"> Profile Photo</h3>
            <span class="card-subtitle">Upload a clear photo of yourself</span>
        </div>

        <div class="photo-section">
            <div class="photo-preview-wrap">
                <?php if ($avatarUrl): ?>
                    <img id="photoPreview"
                         src="<?php echo htmlspecialchars($avatarUrl); ?>"
                         alt="Current profile photo"
                         class="photo-preview">
                <?php else: ?>
                    <div id="photoPreview" class="photo-preview photo-preview-empty">
                        <span><?php echo htmlspecialchars(strtoupper(substr($displayName, 0, 1))); ?></span>
                    </div>
                <?php endif; ?>
            </div>

            <div class="photo-form-wrap">
                <form method="POST" action="" enctype="multipart/form-data" class="photo-upload-form">
                    <?php echo csrfField(); ?>

                    <div class="form-group">
                        <label class="form-label" for="profile_photo">Choose a new photo</label>
                        <input type="file"
                               id="profile_photo"
                               name="profile_photo"
                               class="form-control-file"
                               accept="image/jpeg,image/png,image/gif,image/webp"
                               required>
                        <div class="form-hint">
                            JPG, PNG, GIF or WEBP. Max 5MB. Square photos look best (e.g. 400×400).
                        </div>
                    </div>

                    <div class="form-actions">
                        <button type="submit" class="btn btn-primary">
                            <span class="btn-icon"></span> Upload Photo
                        </button>

                        <?php if ($avatarUrl): ?>
                            <button type="submit"
                                    form="deletePhotoForm"
                                    class="btn btn-danger"
                                    onclick="return confirm('Remove your profile photo?');">
                                <span class="btn-icon"></span> Remove Photo
                            </button>
                        <?php endif; ?>
                    </div>
                </form>

                <?php if ($avatarUrl): ?>
                <form id="deletePhotoForm" method="POST" action="" style="display:none;">
                    <?php echo csrfField(); ?>
                    <input type="hidden" name="action" value="delete_profile_photo">
                </form>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Account Information -->
    <div class="card">
        <div class="card-header">
            <h3 class="card-title"> Account Information</h3>
            <span class="card-subtitle">Read-only — contact another admin to change these</span>
        </div>
        <div class="account-info">
            <div class="account-item">
                <span class="account-label">User ID</span>
                <span class="account-value"><?php echo (int)$user['user_id']; ?></span>
            </div>
            <div class="account-item">
                <span class="account-label">Full Name</span>
                <span class="account-value">
                    <?php echo $user['full_name'] !== '' ? htmlspecialchars($user['full_name']) : 'Not set'; ?>
                </span>
            </div>
            <div class="account-item">
                <span class="account-label">Email</span>
                <span class="account-value"><?php echo htmlspecialchars($user['email']); ?></span>
            </div>
            <div class="account-item">
                <span class="account-label">Role</span>
                <span class="account-value"><?php echo htmlspecialchars(getRoleLabel($user['role'])); ?></span>
            </div>
            <div class="account-item">
                <span class="account-label">Admin Scope</span>
                <span class="account-value"><?php echo htmlspecialchars($scopeLabel); ?></span>
            </div>
            <?php if ($facultyName): ?>
            <div class="account-item">
                <span class="account-label">Faculty</span>
                <span class="account-value"><?php echo htmlspecialchars($facultyName); ?></span>
            </div>
            <?php endif; ?>
            <div class="account-item">
                <span class="account-label">Account Status</span>
                <span class="account-value status-badge <?php echo htmlspecialchars($user['status']); ?>">
                    <?php echo ucfirst(htmlspecialchars($user['status'])); ?>
                </span>
            </div>
            <div class="account-item">
                <span class="account-label">Force Password Change</span>
                <span class="account-value <?php echo $user['force_password_change'] ? 'text-warning' : 'text-success'; ?>">
                    <?php echo $user['force_password_change'] ? 'Yes' : 'No'; ?>
                </span>
            </div>
            <div class="account-item">
                <span class="account-label">Member Since</span>
                <span class="account-value">
                    <?php echo $user['created_at'] ? htmlspecialchars(formatDate($user['created_at'], 'd M Y')) : 'N/A'; ?>
                </span>
            </div>
        </div>

        <div class="account-actions">
            <a href="<?php echo BASE_URL; ?>/auth/change_password.php" class="btn btn-secondary">
                 Change Password
            </a>
        </div>
    </div>
</div>

<!-- ============================================ -->
<!-- STYLES -->
<!-- ============================================ -->
<style>
    .admin-profile-page { max-width: 900px; margin: 0 auto; }

    .profile-header {
        display: flex;
        align-items: center;
        gap: 24px;
        padding: 24px 28px;
        background: linear-gradient(135deg, var(--accent-light), var(--page-bg));
        border-radius: 12px;
        border: 1px solid var(--border-color);
        margin-bottom: 24px;
    }
    .profile-avatar-wrap { flex-shrink: 0; }
    .profile-avatar {
        width: 80px; height: 80px; border-radius: 50%;
        background: var(--accent-color); color: white;
        display: flex; align-items: center; justify-content: center;
        font-size: 32px; font-weight: 700; flex-shrink: 0;
    }
    .profile-avatar-img {
        width: 80px; height: 80px; border-radius: 50%;
        object-fit: cover; flex-shrink: 0;
        border: 3px solid var(--card-bg);
        box-shadow: 0 2px 8px rgba(0,0,0,0.1);
    }
    .profile-info h2 { font-size: 24px; font-weight: 700; color: var(--primary-text); margin: 0 0 4px 0; }
    .profile-info p {
        margin: 0; display: flex; flex-wrap: wrap; gap: 8px 16px; align-items: center;
    }
    .profile-meta { font-size: 14px; color: var(--secondary-text); }
    .profile-status {
        font-size: 12px; font-weight: 600; padding: 2px 12px;
        border-radius: 50px; text-transform: capitalize;
    }
    .profile-status.active   { background: #EDF7F3; color: #2D6B56; }
    .profile-status.disabled { background: #FDF0ED; color: #8A4A3A; }

    .details-form { display: flex; flex-direction: column; gap: 16px; }

    .photo-section {
        display: grid;
        grid-template-columns: 200px 1fr;
        gap: 24px;
        align-items: start;
    }
    .photo-preview-wrap { display: flex; justify-content: center; }
    .photo-preview {
        width: 180px;
        height: 180px;
        border-radius: 16px;
        object-fit: cover;
        border: 3px solid var(--card-bg);
        box-shadow: 0 4px 12px rgba(0,0,0,0.08);
        background: var(--page-bg);
    }
    .photo-preview-empty {
        display: flex; align-items: center; justify-content: center;
        background: var(--accent-color); color: white;
        font-size: 64px; font-weight: 700;
    }
    .photo-form-wrap { display: flex; flex-direction: column; gap: 12px; }
    .photo-upload-form { display: flex; flex-direction: column; gap: 12px; }

    .form-group { display: flex; flex-direction: column; gap: 4px; }
    .form-label { font-size: 14px; font-weight: 600; color: var(--primary-text); }
    .required { color: var(--danger); }
    .form-hint { font-size: 12px; color: var(--secondary-text); margin-top: 2px; }

    .form-control {
        padding: 10px 14px; border: 1px solid var(--border-color);
        border-radius: 8px; font-size: 14px; font-family: inherit;
        transition: all 0.2s ease; background: white;
        color: var(--primary-text); width: 100%;
    }
    .form-control:focus {
        outline: none; border-color: var(--accent-color);
        box-shadow: 0 0 0 3px rgba(62, 98, 145, 0.1);
    }
    .form-control:disabled { background: var(--page-bg); cursor: not-allowed; }

    .form-control-file {
        display: block; padding: 8px 0; font-size: 14px;
        color: var(--primary-text); cursor: pointer; width: 100%;
    }
    .form-control-file::-webkit-file-upload-button {
        padding: 8px 16px; border: 1px solid var(--border-color);
        border-radius: 6px; background: var(--page-bg);
        color: var(--primary-text); cursor: pointer;
        font-family: inherit; font-size: 13px;
    }
    .form-control-file::-webkit-file-upload-button:hover { background: var(--border-color); }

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
    .btn-primary   { background: var(--accent-color); color: white; border-color: var(--accent-color); }
    .btn-primary:hover { background: var(--accent-dark); border-color: var(--accent-dark); color: white; }
    .btn-secondary { background: var(--page-bg); color: var(--primary-text); border-color: var(--border-color); }
    .btn-secondary:hover { background: var(--border-color); }
    .btn-danger    { background: var(--danger); color: white; border-color: var(--danger); }
    .btn-danger:hover { background: #C0705A; border-color: #C0705A; }
    .btn-icon { font-size: 16px; }

    .account-info {
        display: grid; grid-template-columns: 1fr 1fr;
        gap: 8px 24px; margin-bottom: 16px;
    }
    .account-item {
        display: flex; justify-content: space-between;
        padding: 6px 0; border-bottom: 1px solid var(--border-color);
        font-size: 14px;
    }
    .account-label { color: var(--secondary-text); font-weight: 500; }
    .account-value { color: var(--primary-text); font-weight: 500; word-break: break-all; }

    .status-badge {
        display: inline-block; padding: 2px 10px; border-radius: 50px;
        font-size: 12px; font-weight: 600; text-transform: capitalize;
    }
    .status-badge.active   { background: #EDF7F3; color: #2D6B56; }
    .status-badge.disabled { background: #FDF0ED; color: #8A4A3A; }
    .text-warning { color: var(--warning); }
    .text-success { color: var(--success); }
    .account-actions { padding-top: 12px; border-top: 1px solid var(--border-color); }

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

    @media (max-width: 768px) {
        .profile-header { flex-direction: column; text-align: center; }
        .profile-info p { justify-content: center; }
        .photo-section { grid-template-columns: 1fr; }
        .photo-preview-wrap { justify-content: center; }
        .account-info { grid-template-columns: 1fr; }
        .card { padding: 16px; }
        .card-header { flex-direction: column; align-items: flex-start; }
        .form-actions { flex-direction: column; }
        .form-actions .btn { width: 100%; justify-content: center; }
        .alert-content { flex-direction: column; }
    }
    @media (max-width: 480px) {
        .profile-avatar,
        .profile-avatar-img { width: 60px; height: 60px; }
        .profile-avatar { font-size: 24px; }
        .photo-preview { width: 140px; height: 140px; }
        .profile-info h2 { font-size: 20px; }
        .card { padding: 12px; }
    }
</style>

<script>
(function () {
    var photoInput = document.getElementById('profile_photo');
    var previewEl  = document.getElementById('photoPreview');
    if (!photoInput || !previewEl) return;

    photoInput.addEventListener('change', function () {
        if (!this.files || !this.files[0]) return;
        var file = this.files[0];

        if (file.size > 5 * 1024 * 1024) {
            alert('Photo is larger than 5MB. Please choose a smaller image.');
            this.value = '';
            return;
        }

        var reader = new FileReader();
        reader.onload = function (ev) {
            if (previewEl.tagName === 'IMG') {
                previewEl.src = ev.target.result;
            } else {
                var img = document.createElement('img');
                img.id        = 'photoPreview';
                img.className = 'photo-preview';
                img.alt       = 'Profile photo preview';
                img.src       = ev.target.result;
                previewEl.replaceWith(img);
                previewEl = img;
            }
        };
        reader.readAsDataURL(file);
    });
})();
</script>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>