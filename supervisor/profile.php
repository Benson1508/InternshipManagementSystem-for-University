<?php
// supervisor/profile.php
// View supervisor details and manage their own profile photo.

$pageTitle = 'My Profile';
$pageSubtitle = 'Your university supervisor details';

define('REQUIRE_LOGIN', true);
define('REQUIRE_ROLE', 'supervisor');

require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/auth_check.php';

// ============================================
// Load this supervisor with faculty + login account info
// ============================================
$supervisor = dbFetchOne(
    "SELECT us.*,
            f.faculty_name,
            u.email AS login_email,
            u.status AS user_status,
            u.profile_photo,
            u.force_password_change,
            u.created_at AS account_created_at
     FROM university_supervisors us
     LEFT JOIN faculties f ON us.faculty_id = f.faculty_id
     LEFT JOIN users u     ON us.user_id    = u.user_id
     WHERE us.user_id = ?",
    [$_SESSION['user_id']]
);

if (!$supervisor) {
    setFlash('error', 'Supervisor profile not found.');
    redirect(BASE_URL . '/auth/logout.php');
    exit;
}

$errors = [];
$avatarUrl = null;
if (!empty($supervisor['profile_photo'])) {
    $photoPath = AVATAR_UPLOAD_PATH . '/' . basename($supervisor['profile_photo']);
    if (is_file($photoPath)) {
        $avatarUrl = AVATAR_UPLOAD_URL . '/' . rawurlencode(basename($supervisor['profile_photo']));
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST'
    && isset($_FILES['profile_photo'])
    && $_FILES['profile_photo']['error'] !== UPLOAD_ERR_NO_FILE
) {
    if (!validateCsrf()) {
        $errors[] = 'Security validation failed. Please try again.';
    } else {
        $file = $_FILES['profile_photo'];
        if ($file['error'] !== UPLOAD_ERR_OK) {
            $errors[] = 'Photo upload failed. Please try again.';
        } elseif ($file['size'] <= 0 || $file['size'] > MAX_FILE_SIZE) {
            $errors[] = 'Choose an image smaller than ' . (MAX_FILE_SIZE / 1024 / 1024) . 'MB.';
        } else {
            $imageInfo = @getimagesize($file['tmp_name']);
            $extensionByMime = [
                'image/jpeg' => 'jpg',
                'image/png' => 'png',
                'image/gif' => 'gif',
                'image/webp' => 'webp',
            ];
            $mime = $imageInfo['mime'] ?? '';

            if (!$imageInfo || !isset($extensionByMime[$mime])) {
                $errors[] = 'Choose a valid JPG, PNG, GIF, or WEBP image.';
            } else {
                $uploadDirectory = AVATAR_UPLOAD_PATH;
                if (!is_dir($uploadDirectory)
                    && !mkdir($uploadDirectory, 0755, true)
                    && !is_dir($uploadDirectory)) {
                    $errors[] = 'The profile photo storage directory is unavailable.';
                    error_log('Unable to create supervisor avatar directory: ' . $uploadDirectory);
                } else {
                    $filename = 'avatar_supervisor_' . (int)$supervisor['user_id'] . '_'
                        . time() . '_' . bin2hex(random_bytes(4)) . '.' . $extensionByMime[$mime];
                    $targetPath = $uploadDirectory . '/' . $filename;

                    if (!move_uploaded_file($file['tmp_name'], $targetPath)) {
                        $errors[] = 'The profile photo could not be saved. Please try again.';
                    } else {
                        try {
                            dbUpdate(
                                'users',
                                ['profile_photo' => $filename],
                                'user_id = ?',
                                [(int)$supervisor['user_id']]
                            );
                        } catch (Throwable $e) {
                            if (is_file($targetPath) && !unlink($targetPath)) {
                                error_log('Unable to remove failed supervisor avatar upload: ' . $targetPath);
                            }
                            error_log('Error updating supervisor profile photo: ' . $e->getMessage());
                            $errors[] = 'The profile photo could not be updated. Please try again.';
                        }

                        if (!$errors) {
                            $oldPhoto = basename((string)($supervisor['profile_photo'] ?? ''));
                            if ($oldPhoto !== '' && $oldPhoto !== $filename) {
                                $oldPath = $uploadDirectory . '/' . $oldPhoto;
                                if (is_file($oldPath) && !unlink($oldPath)) {
                                    error_log('Unable to remove previous supervisor avatar: ' . $oldPath);
                                }
                            }

                            try {
                                logAction(
                                    (int)$supervisor['user_id'],
                                    'uploaded_profile_photo',
                                    'supervisor',
                                    (int)$supervisor['supervisor_id'],
                                    'Supervisor uploaded a profile photo.'
                                );
                            } catch (Throwable $e) {
                                error_log('Unable to audit supervisor profile photo upload: ' . $e->getMessage());
                            }

                            setFlash('success', 'Profile photo updated successfully.');
                            redirect(BASE_URL . '/supervisor/profile.php');
                            exit;
                        }
                    }
                }
            }
        }
    }
}

// ============================================
// Quick stats — how many students this supervisor has, how many periods pending/done
// ============================================
$supervisorId = (int)$supervisor['supervisor_id'];

$stats = dbFetchOne(
    "SELECT
        (SELECT COUNT(*) FROM supervisor_assignments sa
         WHERE sa.supervisor_id = ? AND sa.status = 'active') AS active_assignments,
        (SELECT COUNT(*) FROM supervision_periods sp
         JOIN supervisor_assignments sa ON sp.assignment_id = sa.assignment_id
         WHERE sa.supervisor_id = ? AND sp.status = 'pending') AS pending_periods,
        (SELECT COUNT(*) FROM supervision_periods sp
         JOIN supervisor_assignments sa ON sp.assignment_id = sa.assignment_id
         WHERE sa.supervisor_id = ? AND sp.status = 'done') AS done_periods",
    [$supervisorId, $supervisorId, $supervisorId]
);

$displayName = trim(($supervisor['title'] ?? '') . ' ' . ($supervisor['full_name'] ?? ''));
$initial     = strtoupper(substr($supervisor['full_name'] ?? 'S', 0, 1));

require_once dirname(__DIR__) . '/includes/header.php';
?>

<div class="supervisor-profile-page">

    <div class="page-intro">
        <div class="intro-text">
            <h1>My Profile</h1>
            <p>
                Your details as a university supervisor. Contact an administrator if any of
                this information needs updating.
            </p>
        </div>
        <a href="<?php echo BASE_URL; ?>/supervisor/dashboard.php" class="btn btn-secondary">
            ← Dashboard
        </a>
    </div>

    <?php if ($errors): ?>
        <div class="alert alert-danger" role="alert">
            <ul><?php foreach ($errors as $error): ?><li><?php echo htmlspecialchars($error); ?></li><?php endforeach; ?></ul>
        </div>
    <?php endif; ?>

    <!-- Identity card -->
    <div class="card identity-card">
        <div class="identity-body">
            <div class="identity-avatar">
                <?php if ($avatarUrl): ?>
                    <img src="<?php echo htmlspecialchars($avatarUrl); ?>" alt="Profile photo">
                <?php else: ?>
                    <?php echo htmlspecialchars($initial); ?>
                <?php endif; ?>
            </div>
            <div class="identity-text">
                <h2><?php echo htmlspecialchars($displayName); ?></h2>
                <?php if (!empty($supervisor['department'])): ?>
                    <p class="identity-sub"><?php echo htmlspecialchars($supervisor['department']); ?></p>
                <?php endif; ?>
                <?php if (!empty($supervisor['faculty_name'])): ?>
                    <p class="identity-sub"> <?php echo htmlspecialchars($supervisor['faculty_name']); ?></p>
                <?php endif; ?>
            </div>
            <div class="identity-status">
                <?php if (($supervisor['status'] ?? 'active') === 'active'): ?>
                    <span class="status-pill active"> Active</span>
                <?php else: ?>
                    <span class="status-pill inactive"> Inactive</span>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <h3 class="card-title">Profile Photo</h3>
        </div>
        <div class="card-body">
            <form method="POST" action="" enctype="multipart/form-data" class="photo-upload-form">
                <?php echo csrfField(); ?>
                <div class="form-group">
                    <label class="form-label" for="profile_photo">Choose a photo</label>
                    <input type="file" id="profile_photo" name="profile_photo" class="form-control"
                           accept="image/jpeg,image/png,image/gif,image/webp" required>
                    <p class="form-hint">JPG, PNG, GIF, or WEBP. Maximum size: 5MB.</p>
                </div>
                <button type="submit" class="btn btn-primary">Upload Photo</button>
            </form>
        </div>
    </div>

    <!-- Quick stats -->
    <div class="stats-strip">
        <div class="stat-block">
            <div class="stat-number"><?php echo (int)$stats['active_assignments']; ?></div>
            <div class="stat-label">Active assignments</div>
        </div>
        <div class="stat-block pending-block">
            <div class="stat-number"><?php echo (int)$stats['pending_periods']; ?></div>
            <div class="stat-label">Pending supervisions</div>
        </div>
        <div class="stat-block done-block">
            <div class="stat-number"><?php echo (int)$stats['done_periods']; ?></div>
            <div class="stat-label">Confirmed supervisions</div>
        </div>
    </div>

    <!-- Detail rows -->
    <div class="card">
        <div class="card-header">
            <h3 class="card-title">Contact Details</h3>
        </div>
        <div class="card-body">
            <div class="detail-row">
                <span class="detail-label">Title</span>
                <span class="detail-value">
                    <?php echo htmlspecialchars($supervisor['title'] ?: '—'); ?>
                </span>
            </div>
            <div class="detail-row">
                <span class="detail-label">Full Name</span>
                <span class="detail-value">
                    <strong><?php echo htmlspecialchars($supervisor['full_name']); ?></strong>
                </span>
            </div>
            <div class="detail-row">
                <span class="detail-label">Email</span>
                <span class="detail-value">
                    <a href="mailto:<?php echo htmlspecialchars($supervisor['email']); ?>">
                        <?php echo htmlspecialchars($supervisor['email']); ?>
                    </a>
                </span>
            </div>
            <?php if (!empty($supervisor['phone'])): ?>
            <div class="detail-row">
                <span class="detail-label">Phone</span>
                <span class="detail-value"><?php echo htmlspecialchars($supervisor['phone']); ?></span>
            </div>
            <?php endif; ?>
            <?php if (!empty($supervisor['staff_id'])): ?>
            <div class="detail-row">
                <span class="detail-label">Staff ID</span>
                <span class="detail-value"><?php echo htmlspecialchars($supervisor['staff_id']); ?></span>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <h3 class="card-title">Academic Details</h3>
        </div>
        <div class="card-body">
            <div class="detail-row">
                <span class="detail-label">Department</span>
                <span class="detail-value">
                    <?php echo htmlspecialchars($supervisor['department'] ?: '—'); ?>
                </span>
            </div>
            <div class="detail-row">
                <span class="detail-label">Faculty</span>
                <span class="detail-value">
                    <?php echo htmlspecialchars($supervisor['faculty_name'] ?: '— Not assigned —'); ?>
                </span>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <h3 class="card-title">Login Account</h3>
        </div>
        <div class="card-body">
            <div class="detail-row">
                <span class="detail-label">Login Email</span>
                <span class="detail-value"><?php echo htmlspecialchars($supervisor['login_email'] ?? '—'); ?></span>
            </div>
            <div class="detail-row">
                <span class="detail-label">Account Status</span>
                <span class="detail-value">
                    <?php
                    $userStatus = $supervisor['user_status'] ?? 'unknown';
                    echo htmlspecialchars(ucfirst($userStatus));
                    ?>
                </span>
            </div>
            <?php if (!empty($supervisor['account_created_at'])): ?>
            <div class="detail-row">
                <span class="detail-label">Account Created</span>
                <span class="detail-value">
                    <?php echo formatDate($supervisor['account_created_at'], 'd M Y'); ?>
                </span>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Action strip -->
    <div class="action-strip">
        <div class="action-strip-body">
            <strong>Need to change your password?</strong>
            <p>
                You can update your own login password at any time. If you need to change any
                other detail on this page (name, phone, department), contact an administrator.
            </p>
        </div>
        <a href="<?php echo BASE_URL; ?>/auth/change_password.php" class="btn btn-primary">
             Change Password
        </a>
    </div>

</div>

<style>
    .supervisor-profile-page { max-width: 820px; margin: 0 auto; }

    .page-intro {
        display: flex; justify-content: space-between;
        align-items: flex-start; gap: 16px;
        margin-bottom: 20px; flex-wrap: wrap;
    }
    .intro-text h1 {
        font-size: 22px; font-weight: 700;
        color: var(--primary-text); margin: 0 0 6px 0;
    }
    .intro-text p {
        font-size: 14px; color: var(--secondary-text);
        margin: 0; line-height: 1.6;
    }

    /* Identity card */
    .identity-card { margin-bottom: 20px; }
    .identity-body {
        display: flex; align-items: center; gap: 18px;
        padding: 22px 24px; flex-wrap: wrap;
    }
    .identity-avatar {
        width: 64px; height: 64px; border-radius: 50%;
        background: var(--accent-color); color: white;
        display: flex; align-items: center; justify-content: center;
        font-size: 26px; font-weight: 700; flex-shrink: 0; overflow: hidden;
    }
    .identity-avatar img {
        display: block; width: 100%; height: 100%; object-fit: cover;
    }
    .identity-text { flex: 1; min-width: 220px; }
    .identity-text h2 {
        font-size: 20px; font-weight: 700;
        color: var(--primary-text); margin: 0 0 4px 0;
    }
    .identity-sub {
        font-size: 13px; color: var(--secondary-text);
        margin: 0 0 2px 0;
    }
    .identity-status { flex-shrink: 0; }
    .status-pill {
        display: inline-block;
        padding: 5px 14px; border-radius: 50px;
        font-size: 12px; font-weight: 700;
    }
    .status-pill.active   { background: #EDF7F3; color: #2D6B56; }
    .status-pill.inactive { background: #F0F1F3; color: #5A6472; }

    /* Stats strip */
    .stats-strip {
        display: flex; flex-wrap: wrap;
        background: var(--card-bg);
        border: 1px solid var(--border-color);
        border-radius: 10px;
        margin-bottom: 20px;
        overflow: hidden;
    }
    .stat-block {
        flex: 1 1 0; min-width: 140px;
        padding: 16px 20px;
        border-right: 1px solid var(--border-color);
    }
    .stat-block:last-child { border-right: none; }
    .stat-block.pending-block { background: #FDF9EF; }
    .stat-block.pending-block .stat-number { color: #8A6D2A; }
    .stat-block.done-block    { background: #F1F8F4; }
    .stat-block.done-block .stat-number    { color: #2D6B56; }
    .stat-number {
        font-size: 24px; font-weight: 700;
        color: var(--primary-text); line-height: 1.2;
    }
    .stat-label {
        font-size: 12.5px; color: var(--secondary-text);
        margin-top: 4px;
    }

    /* Card */
    .card {
        background: var(--card-bg);
        border: 1px solid var(--border-color);
        border-radius: 12px;
        box-shadow: 0 1px 3px rgba(0,0,0,0.06);
        margin-bottom: 20px;
        overflow: hidden;
    }
    .card-header {
        padding: 14px 22px; background: var(--page-bg);
        border-bottom: 1px solid var(--border-color);
    }
    .card-title {
        font-size: 15px; font-weight: 600;
        color: var(--primary-text); margin: 0;
    }
    .card-body { padding: 16px 22px; }
    .photo-upload-form { max-width: 500px; }
    .form-group { margin-bottom: 14px; }
    .form-label { display: block; margin-bottom: 7px; font-weight: 600; }
    .form-control { width: 100%; }
    .form-hint { margin: 6px 0 0; color: var(--secondary-text); font-size: 12px; }
    .alert { padding: 12px 16px; margin-bottom: 16px; border-radius: 8px; }
    .alert-success { background: #EDF7F3; color: #2D6B56; }
    .alert-danger { background: #FDF0ED; color: #8A4A3A; }

    /* Detail rows */
    .detail-row {
        display: flex; justify-content: space-between;
        gap: 12px; padding: 10px 0;
        border-bottom: 1px solid var(--border-color);
        font-size: 14px;
    }
    .detail-row:last-child { border-bottom: none; }
    .detail-label {
        color: var(--secondary-text); font-weight: 500;
        flex-shrink: 0;
    }
    .detail-value {
        color: var(--primary-text); font-weight: 500;
        text-align: right; word-break: break-word;
    }
    .detail-value a {
        color: var(--accent-color); text-decoration: none;
    }
    .detail-value a:hover { text-decoration: underline; }

    /* Action strip */
    .action-strip {
        display: flex; align-items: center; gap: 16px;
        padding: 18px 22px;
        background: #EBF2FA;
        border: 1px solid rgba(62, 98, 145, 0.25);
        border-radius: 12px;
        flex-wrap: wrap;
    }
    .action-strip-body { flex: 1; min-width: 220px; }
    .action-strip-body strong {
        display: block; font-size: 15px;
        color: #2A4A6F; margin-bottom: 4px;
    }
    .action-strip-body p {
        margin: 0; font-size: 13px;
        color: var(--secondary-text); line-height: 1.55;
    }

    /* Buttons */
    .btn {
        display: inline-flex; align-items: center; gap: 6px;
        padding: 10px 22px; border-radius: 8px;
        font-size: 14px; font-weight: 600;
        text-decoration: none; border: 1px solid transparent;
        cursor: pointer; transition: all 0.15s ease;
        font-family: inherit; line-height: 1.4;
        white-space: nowrap;
    }
    .btn-primary   { background: var(--accent-color); color: white; border-color: var(--accent-color); }
    .btn-primary:hover { background: var(--accent-dark); border-color: var(--accent-dark); }
    .btn-secondary { background: var(--page-bg); color: var(--primary-text); border-color: var(--border-color); }
    .btn-secondary:hover { background: var(--border-color); }

    @media (max-width: 640px) {
        .supervisor-profile-page { padding: 0 12px; }
        .identity-body { padding: 18px 16px; }
        .card-body { padding: 14px 16px; }
        .card-header { padding: 12px 16px; }
        .detail-row { flex-direction: column; align-items: flex-start; gap: 2px; }
        .detail-value { text-align: left; }
        .page-intro { flex-direction: column; }
        .page-intro .btn { width: 100%; justify-content: center; }
        .action-strip { flex-direction: column; align-items: stretch; }
        .action-strip .btn { width: 100%; justify-content: center; }
        .stats-strip { flex-direction: column; }
        .stat-block { border-right: none; border-bottom: 1px solid var(--border-color); }
        .stat-block:last-child { border-bottom: none; }
    }
</style>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>