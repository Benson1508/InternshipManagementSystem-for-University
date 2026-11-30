<?php
require_once dirname(__DIR__) . '/bootstrap.php';
require_once dirname(__DIR__) . '/middleware/verify_token.php';

$token = requireApiUser();
if (($token['role'] ?? '') !== 'supervisor') {
    apiJson(['success' => false, 'message' => 'Supervisor access required.'], 403);
}

$profile = dbFetchOne(
    "SELECT us.supervisor_id, us.full_name, us.title, us.email, us.phone,
            us.staff_id, us.department, us.status, us.created_at,
            u.email AS login_email, u.status AS account_status, u.profile_photo,
            u.created_at AS account_created_at, f.faculty_name
     FROM university_supervisors us
     LEFT JOIN users u ON u.user_id = us.user_id
     LEFT JOIN faculties f ON f.faculty_id = us.faculty_id
     WHERE us.user_id = ?",
    [(int)$token['sub']]
);
if (!$profile) {
    apiJson(['success' => false, 'message' => 'Supervisor profile not found.'], 404);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $input = json_decode(file_get_contents('php://input'), true);
    if (($input['action'] ?? '') === 'delete_profile_photo') {
        dbUpdate('users', ['profile_photo' => null], 'user_id = ?', [(int)$token['sub']]);
        $oldPhoto = basename((string)($profile['profile_photo'] ?? ''));
        if ($oldPhoto !== '' && is_file(AVATAR_UPLOAD_PATH . '/' . $oldPhoto)) {
            unlink(AVATAR_UPLOAD_PATH . '/' . $oldPhoto);
        }
        logAction((int)$token['sub'], 'removed_profile_photo', 'supervisor', (int)$profile['supervisor_id'], 'Removed profile photo from mobile app');
        apiJson(['success' => true, 'message' => 'Profile photo removed.']);
    }

    if (!isset($_FILES['profile_photo']) || $_FILES['profile_photo']['error'] !== UPLOAD_ERR_OK) {
        apiJson(['success' => false, 'message' => 'Select a profile photo to upload.'], 422);
    }

    $file = $_FILES['profile_photo'];
    if ((int)$file['size'] <= 0 || (int)$file['size'] > MAX_FILE_SIZE) {
        apiJson(['success' => false, 'message' => 'Choose an image smaller than 5 MB.'], 422);
    }
    $image = @getimagesize($file['tmp_name']);
    $extensions = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/gif' => 'gif',
        'image/webp' => 'webp',
    ];
    if (!$image || !isset($extensions[$image['mime']])) {
        apiJson(['success' => false, 'message' => 'Only JPG, PNG, GIF, and WEBP images are allowed.'], 422);
    }

    $filename = 'avatar_supervisor_' . (int)$token['sub'] . '_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $extensions[$image['mime']];
    $path = AVATAR_UPLOAD_PATH . '/' . $filename;
    if (!is_dir(AVATAR_UPLOAD_PATH) && !mkdir(AVATAR_UPLOAD_PATH, 0755, true) && !is_dir(AVATAR_UPLOAD_PATH)) {
        apiJson(['success' => false, 'message' => 'Profile photo storage is unavailable.'], 500);
    }
    if (!move_uploaded_file($file['tmp_name'], $path)) {
        apiJson(['success' => false, 'message' => 'Could not save the profile photo.'], 500);
    }

    try {
        dbUpdate('users', ['profile_photo' => $filename], 'user_id = ?', [(int)$token['sub']]);
    } catch (PDOException $error) {
        if (is_file($path)) unlink($path);
        error_log('Mobile supervisor profile photo update failed: ' . $error->getMessage());
        apiJson(['success' => false, 'message' => 'Profile photo could not be updated.'], 500);
    }

    $oldPhoto = basename((string)($profile['profile_photo'] ?? ''));
    if ($oldPhoto !== '' && is_file(AVATAR_UPLOAD_PATH . '/' . $oldPhoto)) {
        unlink(AVATAR_UPLOAD_PATH . '/' . $oldPhoto);
    }
    logAction((int)$token['sub'], 'uploaded_profile_photo', 'supervisor', (int)$profile['supervisor_id'], 'Updated profile photo from mobile app');
    apiJson(['success' => true, 'message' => 'Profile photo updated.', 'profile_photo' => $filename]);
}
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    apiJson(['success' => false, 'message' => 'GET or POST is required.'], 405);
}

$stats = dbFetchOne(
    "SELECT
       (SELECT COUNT(*) FROM supervisor_assignments WHERE supervisor_id = ? AND status = 'active') AS active_assignments,
       (SELECT COUNT(*) FROM supervision_periods sp JOIN supervisor_assignments sa ON sa.assignment_id = sp.assignment_id WHERE sa.supervisor_id = ? AND sp.status = 'pending') AS pending_periods,
       (SELECT COUNT(*) FROM supervision_periods sp JOIN supervisor_assignments sa ON sa.assignment_id = sp.assignment_id WHERE sa.supervisor_id = ? AND sp.status = 'done') AS done_periods",
    [(int)$profile['supervisor_id'], (int)$profile['supervisor_id'], (int)$profile['supervisor_id']]
);

apiJson(['success' => true, 'profile' => $profile, 'stats' => $stats]);
