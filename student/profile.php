<?php
// student/profile.php - Student Profile Management

$pageTitle = 'My Profile';
$pageSubtitle = 'View and update your personal information';

define('REQUIRE_LOGIN', true);
define('REQUIRE_ROLE', 'student');

require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/auth_check.php';

/**
 * Safely pull a value out of an array with a fallback.
 */
function sval($arr, $key, $default = '') {
    if (!is_array($arr)) return $default;
    return array_key_exists($key, $arr) && $arr[$key] !== null ? $arr[$key] : $default;
}

// ============================================
// Where profile photos live
// ============================================
if (!defined('AVATAR_UPLOAD_PATH')) {
    define('AVATAR_UPLOAD_PATH', PUBLIC_PATH . '/uploads/avatars');
}
if (!defined('AVATAR_UPLOAD_URL')) {
    define('AVATAR_UPLOAD_URL', PUBLIC_URL . '/uploads/avatars');
}

// Ensure the folder exists
if (!file_exists(AVATAR_UPLOAD_PATH)) {
    @mkdir(AVATAR_UPLOAD_PATH, 0755, true);
}

// ============================================
// Default shape every part of this view relies on
// ============================================
$studentDefaults = [
    'student_id'            => 0,
    'user_id'               => $_SESSION['user_id'] ?? 0,
    'student_number'        => '',
    'registration_number'   => '',
    'full_name'             => $_SESSION['email'] ?? 'Student',
    'course'                => '',
    'faculty_id'            => 0,
    'faculty_name'          => '',
    'phone'                 => '',
    'email'                 => '',
    'user_email'            => $_SESSION['email'] ?? '',
    'resume_path'           => null,
    'profile_photo'         => null,
    'created_at'            => null,
    'user_status'           => 'active',
    'force_password_change' => 0,
];

// ============================================
// Get student details
// ============================================
$studentRow = dbFetchOne(
    "SELECT s.*,
            u.email  AS user_email,
            u.status AS user_status,
            u.force_password_change,
            f.faculty_name
     FROM students s
     LEFT JOIN users u     ON s.user_id    = u.user_id
     LEFT JOIN faculties f ON s.faculty_id = f.faculty_id
     WHERE s.user_id = ?",
    [$_SESSION['user_id']]
);

if (!$studentRow || !is_array($studentRow)) {
    setFlash('error', 'Student profile not found. Please contact the administrator.');
    redirect(BASE_URL . '/auth/logout.php');
    exit;
}

$student = array_merge($studentDefaults, $studentRow);

if (sval($student, 'email') === '' && sval($student, 'user_email') !== '') {
    $student['email'] = $student['user_email'];
}

$studentId = (int)sval($student, 'student_id', 0);

// ============================================
// Helper — build the avatar URL
// ============================================
function studentAvatarUrl($student) {
    $photo = sval($student, 'profile_photo', null);
    if (!empty($photo)) {
        $abs = AVATAR_UPLOAD_PATH . '/' . $photo;
        if (file_exists($abs)) {
            return AVATAR_UPLOAD_URL . '/' . rawurlencode($photo);
        }
    }
    return null;
}

$avatarUrl = studentAvatarUrl($student);

$faculties = dbFetchAll("SELECT faculty_id, faculty_name FROM faculties ORDER BY faculty_name");

$errors  = [];
$success = false;

// ============================================
// Profile update
// ============================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !isset($_POST['action'])) {
    if (!validateCsrf()) {
        $errors[] = 'Security validation failed. Please try again.';
    } else {
        $full_name  = trim($_POST['full_name'] ?? '');
        $email      = trim($_POST['email'] ?? '');
        $phone      = trim($_POST['phone'] ?? '');
        $course     = trim($_POST['course'] ?? '');
        $faculty_id = isset($_POST['faculty_id']) ? (int)$_POST['faculty_id'] : 0;
        $emergency_contact_name = trim($_POST['emergency_contact_name'] ?? '');
        $emergency_contact_phone = trim($_POST['emergency_contact_phone'] ?? '');
        $skills = trim($_POST['skills'] ?? '');
        $interests = trim($_POST['interests'] ?? '');

        if (empty($full_name)) $errors[] = 'Full name is required.';
        if (empty($email)) {
            $errors[] = 'Email is required.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || !validateEmail($email)) {
            $errors[] = 'Please enter a valid email address (e.g. name@example.com).';
        }
        if (empty($phone)) {
            $errors[] = 'Phone number is required.';
        } elseif (!validatePhone($phone)) {
            $errors[] = 'Phone number must be exactly 10 digits.';
        }
        if (empty($course))     $errors[] = 'Course is required.';
        if (empty($faculty_id)) $errors[] = 'Please select a faculty.';
        if ($emergency_contact_phone !== '' && !validatePhone($emergency_contact_phone)) {
            $errors[] = 'Emergency contact phone must be exactly 10 digits.';
        }

        if (empty($errors) && $email !== sval($student, 'email')) {
            $existingUser = getUserByEmail($email);
            if ($existingUser && $existingUser['user_id'] != $_SESSION['user_id']) {
                $errors[] = 'A user with this email already exists.';
            }
        }

        if (empty($errors)) {
            try {
                dbBeginTransaction();

                dbUpdate('users',
                    ['email' => $email],
                    'user_id = ?',
                    [$_SESSION['user_id']]
                );

                dbUpdate('students',
                    [
                        'full_name'  => $full_name,
                        'phone'      => $phone,
                        'course'     => $course,
                        'faculty_id' => $faculty_id,
                        'email'      => $email,
                        'emergency_contact_name' => $emergency_contact_name ?: null,
                        'emergency_contact_phone' => $emergency_contact_phone ?: null,
                        'skills' => $skills ?: null,
                        'interests' => $interests ?: null,
                    ],
                    'student_id = ?',
                    [$studentId]
                );

                logAction(
                    $_SESSION['user_id'],
                    'updated_profile',
                    'student',
                    $studentId,
                    "Updated profile information"
                );

                dbCommit();

                $success = true;
                setFlash('success', 'Profile updated successfully!');

                $studentRow = dbFetchOne(
                    "SELECT s.*,
                            u.email  AS user_email,
                            u.status AS user_status,
                            u.force_password_change,
                            f.faculty_name
                     FROM students s
                     LEFT JOIN users u     ON s.user_id    = u.user_id
                     LEFT JOIN faculties f ON s.faculty_id = f.faculty_id
                     WHERE s.user_id = ?",
                    [$_SESSION['user_id']]
                );

                $student = array_merge($studentDefaults, is_array($studentRow) ? $studentRow : []);
                if (sval($student, 'email') === '' && sval($student, 'user_email') !== '') {
                    $student['email'] = $student['user_email'];
                }
                $studentId = (int)sval($student, 'student_id', 0);
                $avatarUrl = studentAvatarUrl($student);

            } catch (Exception $e) {
                dbRollback();
                $errors[] = 'An error occurred while updating your profile.';
                error_log('Error updating student profile: ' . $e->getMessage());
            }
        }
    }
}

// ============================================
// Profile photo upload
// ============================================
if ($_SERVER['REQUEST_METHOD'] === 'POST'
    && isset($_FILES['profile_photo'])
    && $_FILES['profile_photo']['error'] !== UPLOAD_ERR_NO_FILE
) {
    if (!validateCsrf()) {
        $errors[] = 'Security validation failed. Please try again.';
    } else {
        $file = $_FILES['profile_photo'];

        // Validate
        if ($file['error'] !== UPLOAD_ERR_OK) {
            $errors[] = 'Upload failed with error code ' . $file['error'] . '.';
        } elseif ($file['size'] > MAX_FILE_SIZE) {
            $errors[] = 'Photo exceeds the 5MB limit.';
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
                    $ext = $extMap[$imageInfo['mime']] ?? 'jpg';
                    $filename = 'avatar_' . $studentId . '_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
                    $targetPath = AVATAR_UPLOAD_PATH . '/' . $filename;

                    if (!file_exists(AVATAR_UPLOAD_PATH)) {
                        @mkdir(AVATAR_UPLOAD_PATH, 0755, true);
                    }

                    if (move_uploaded_file($file['tmp_name'], $targetPath)) {
                        // Delete the old photo (if any, and not a default)
                        $oldPhoto = sval($student, 'profile_photo', null);
                        if (!empty($oldPhoto)) {
                            $oldAbs = AVATAR_UPLOAD_PATH . '/' . $oldPhoto;
                            if (file_exists($oldAbs)) @unlink($oldAbs);
                        }

                        dbUpdate('students',
                            ['profile_photo' => $filename],
                            'student_id = ?',
                            [$studentId]
                        );

                        logAction(
                            $_SESSION['user_id'],
                            'uploaded_profile_photo',
                            'student',
                            $studentId,
                            "Uploaded profile photo: {$filename}"
                        );

                        $success = true;
                        setFlash('success', 'Profile photo updated successfully!');
                        $student['profile_photo'] = $filename;
                        $avatarUrl = studentAvatarUrl($student);
                    } else {
                        $errors[] = 'Failed to save the uploaded photo.';
                    }
                }
            }
        }
    }
}

// ============================================
// Profile photo removal
// ============================================
if ($_SERVER['REQUEST_METHOD'] === 'POST'
    && isset($_POST['action'])
    && $_POST['action'] === 'delete_profile_photo'
) {
    if (!validateCsrf()) {
        $errors[] = 'Security validation failed. Please try again.';
    } else {
        $currentPhoto = sval($student, 'profile_photo', null);
        if (!empty($currentPhoto)) {
            $abs = AVATAR_UPLOAD_PATH . '/' . $currentPhoto;
            if (file_exists($abs)) @unlink($abs);

            dbUpdate('students',
                ['profile_photo' => null],
                'student_id = ?',
                [$studentId]
            );

            logAction(
                $_SESSION['user_id'],
                'deleted_profile_photo',
                'student',
                $studentId,
                "Deleted profile photo"
            );

            $success = true;
            setFlash('success', 'Profile photo removed.');
            $student['profile_photo'] = null;
            $avatarUrl = null;
        }
    }
}

// ============================================
// Resume upload
// ============================================
if ($_SERVER['REQUEST_METHOD'] === 'POST'
    && isset($_FILES['resume'])
    && $_FILES['resume']['error'] !== UPLOAD_ERR_NO_FILE
) {
    if (!validateCsrf()) {
        $errors[] = 'Security validation failed. Please try again.';
    } else {
        $uploadResult = uploadFile(
            $_FILES['resume'],
            RESUME_UPLOAD_PATH,
            sval($student, 'student_number') ?: ('student' . $studentId)
        );

        if (!empty($uploadResult['success'])) {
            $oldResumePath = sval($student, 'resume_path', null);
            if (!empty($oldResumePath)) {
                $oldPath = RESUME_UPLOAD_PATH . '/' . $oldResumePath;
                if (file_exists($oldPath)) @unlink($oldPath);
            }

            dbUpdate('students',
                ['resume_path' => $uploadResult['filename']],
                'student_id = ?',
                [$studentId]
            );

            logAction(
                $_SESSION['user_id'],
                'uploaded_resume',
                'student',
                $studentId,
                "Uploaded resume: {$uploadResult['filename']}"
            );

            $success = true;
            setFlash('success', 'Resume uploaded successfully!');
            $student['resume_path'] = $uploadResult['filename'];
        } else {
            $uploadErrors = $uploadResult['errors'] ?? ['Failed to upload resume.'];
            $errors = array_merge($errors, $uploadErrors);
        }
    }
}

// ============================================
// Resume deletion
// ============================================
if ($_SERVER['REQUEST_METHOD'] === 'POST'
    && isset($_POST['action'])
    && $_POST['action'] === 'delete_resume'
) {
    if (!validateCsrf()) {
        $errors[] = 'Security validation failed. Please try again.';
    } else {
        $currentResumePath = sval($student, 'resume_path', null);
        if (!empty($currentResumePath)) {
            $filePath = RESUME_UPLOAD_PATH . '/' . $currentResumePath;
            if (file_exists($filePath)) @unlink($filePath);

            dbUpdate('students',
                ['resume_path' => null],
                'student_id = ?',
                [$studentId]
            );

            logAction(
                $_SESSION['user_id'],
                'deleted_resume',
                'student',
                $studentId,
                "Deleted resume"
            );

            $success = true;
            setFlash('success', 'Resume deleted successfully!');
            $student['resume_path'] = null;
        }
    }
}

require_once dirname(__DIR__) . '/includes/header.php';
?>

<div class="student-profile-page">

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
                    <?php
                    $initialSource = sval($student, 'full_name') !== '' ? sval($student, 'full_name') : 'S';
                    echo htmlspecialchars(strtoupper(substr($initialSource, 0, 1)));
                    ?>
                </div>
            <?php endif; ?>
        </div>
        <div class="profile-info">
            <h2><?php echo htmlspecialchars(sval($student, 'full_name', 'Student')); ?></h2>
            <p>
                <?php if (sval($student, 'student_number') !== ''): ?>
                    <span class="profile-meta"> <?php echo htmlspecialchars(sval($student, 'student_number')); ?></span>
                <?php endif; ?>
                <?php if (sval($student, 'course') !== ''): ?>
                    <span class="profile-meta"> <?php echo htmlspecialchars(sval($student, 'course')); ?></span>
                <?php endif; ?>
                <?php if (sval($student, 'faculty_name') !== ''): ?>
                    <span class="profile-meta"> <?php echo htmlspecialchars(sval($student, 'faculty_name')); ?></span>
                <?php endif; ?>
                <span class="profile-status <?php echo htmlspecialchars(sval($student, 'user_status', 'active')); ?>">
                    <?php echo ucfirst(htmlspecialchars(sval($student, 'user_status', 'active'))); ?>
                </span>
            </p>
        </div>
    </div>

    <!-- Profile Photo Upload -->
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
                        <span><?php
                            $initialSource = sval($student, 'full_name') !== '' ? sval($student, 'full_name') : 'S';
                            echo htmlspecialchars(strtoupper(substr($initialSource, 0, 1)));
                        ?></span>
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

    <!-- Profile Form -->
    <div class="card">
        <div class="card-header">
            <h3 class="card-title"> Edit Profile</h3>
            <span class="card-subtitle">Update your personal information</span>
        </div>

        <form method="POST" action="" class="profile-form">
            <?php echo csrfField(); ?>

            <div class="form-row">
                <div class="form-group">
                    <label class="form-label" for="full_name">
                        Full Name <span class="required">*</span>
                    </label>
                    <input type="text" id="full_name" name="full_name"
                           class="form-control"
                           value="<?php echo htmlspecialchars(sval($student, 'full_name')); ?>"
                           required>
                </div>

                <div class="form-group">
                    <label class="form-label" for="email">
                        Email Address <span class="required">*</span>
                    </label>
                    <input type="email" id="email" name="email"
                           class="form-control"
                           value="<?php echo htmlspecialchars(sval($student, 'email')); ?>"
                           placeholder="name@example.com"
                           pattern="[^\s@]+@[^\s@]+\.[^\s@]+"
                           title="Enter a valid email address, e.g. name@example.com"
                           required>
                    <div class="form-hint">Format: name@example.com</div>
                </div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label class="form-label" for="phone">
                        Phone Number <span class="required">*</span>
                    </label>
                    <input type="tel" id="phone" name="phone"
                           class="form-control"
                           value="<?php echo htmlspecialchars(sval($student, 'phone')); ?>"
                              placeholder="0712345678"
                              inputmode="numeric"
                              pattern="[0-9]{10}"
                              minlength="10"
                              maxlength="10"
                              title="Enter exactly 10 digits"
                           required>
                          <div class="form-hint">Enter exactly 10 digits, e.g. 0712345678</div>
                </div>

                <div class="form-group">
                    <label class="form-label" for="course">
                        Course <span class="required">*</span>
                    </label>
                    <input type="text" id="course" name="course"
                           class="form-control"
                           value="<?php echo htmlspecialchars(sval($student, 'course')); ?>"
                           required>
                </div>
                <div class="form-group">
                    <label class="form-label" for="emergency_contact_name">Emergency Contact Name</label>
                    <input type="text" id="emergency_contact_name" name="emergency_contact_name" class="form-control"
                           value="<?php echo htmlspecialchars(sval($student, 'emergency_contact_name')); ?>">
                </div>
                <div class="form-group">
                    <label class="form-label" for="emergency_contact_phone">Emergency Contact Phone</label>
                    <input type="tel" id="emergency_contact_phone" name="emergency_contact_phone" class="form-control"
                           value="<?php echo htmlspecialchars(sval($student, 'emergency_contact_phone')); ?>"
                           maxlength="10" pattern="[0-9]{10}" inputmode="numeric">
                </div>
                <div class="form-group">
                    <label class="form-label" for="skills">Skills</label>
                    <textarea id="skills" name="skills" class="form-control" rows="3"><?php echo htmlspecialchars(sval($student, 'skills')); ?></textarea>
                </div>
                <div class="form-group">
                    <label class="form-label" for="interests">Industry Interests</label>
                    <textarea id="interests" name="interests" class="form-control" rows="3"><?php echo htmlspecialchars(sval($student, 'interests')); ?></textarea>
                </div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label class="form-label" for="faculty_id">
                        Faculty <span class="required">*</span>
                    </label>
                    <select id="faculty_id" name="faculty_id" class="form-control" required>
                        <option value="">Select a faculty...</option>
                        <?php $currentFacultyId = (int)sval($student, 'faculty_id', 0); ?>
                        <?php foreach ($faculties as $fac): ?>
                            <option value="<?php echo (int)$fac['faculty_id']; ?>"
                                    <?php echo ($currentFacultyId === (int)$fac['faculty_id']) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($fac['faculty_name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label class="form-label">Student Number</label>
                    <input type="text" class="form-control"
                           value="<?php echo htmlspecialchars(sval($student, 'student_number')); ?>"
                           disabled>
                    <div class="form-hint">Student number cannot be changed</div>
                </div>
            </div>

            <div class="form-actions">
                <button type="submit" class="btn btn-primary">
                    <span class="btn-icon"></span> Save Changes
                </button>
            </div>
        </form>
    </div>

    <!-- Resume Management -->
    <div class="card">
        <div class="card-header">
            <h3 class="card-title"> Resume / CV</h3>
            <span class="card-subtitle">Upload or update your resume</span>
        </div>

        <div class="resume-section">
            <?php $resumePath = sval($student, 'resume_path', null); ?>
            <?php if (!empty($resumePath)): ?>
                <div class="resume-current">
                    <div class="resume-info">
                        <span class="resume-icon"></span>
                        <div>
                            <div class="resume-name"><?php echo htmlspecialchars($resumePath); ?></div>
                            <div class="resume-size">
                                <?php
                                $filePath = RESUME_UPLOAD_PATH . '/' . $resumePath;
                                if (file_exists($filePath)) {
                                    echo htmlspecialchars(getFileSize(filesize($filePath)));
                                }
                                ?>
                            </div>
                        </div>
                    </div>
                    <div class="resume-actions">
                        <a href="<?php echo PUBLIC_URL; ?>/uploads/resumes/<?php echo rawurlencode($resumePath); ?>"
                           target="_blank" class="btn btn-sm btn-secondary">
                             View
                        </a>
                        <form method="POST" action="" style="display: inline;">
                            <?php echo csrfField(); ?>
                            <input type="hidden" name="action" value="delete_resume">
                            <button type="submit" class="btn btn-sm btn-danger"
                                    onclick="return confirm('Are you sure you want to delete your resume?')">
                                 Delete
                            </button>
                        </form>
                    </div>
                </div>
            <?php else: ?>
                <div class="resume-empty">
                    <p>No resume uploaded yet.</p>
                </div>
            <?php endif; ?>

            <form method="POST" action="" enctype="multipart/form-data" class="resume-upload-form">
                <?php echo csrfField(); ?>

                <div class="form-group">
                    <label class="form-label" for="resume">Upload New Resume</label>
                    <input type="file" id="resume" name="resume"
                           class="form-control-file"
                           accept=".pdf,.doc,.docx">
                    <div class="form-hint">Allowed formats: PDF, DOC, DOCX. Max size: 5MB.</div>
                </div>

                <button type="submit" class="btn btn-primary">
                    <span class="btn-icon"></span> Upload Resume
                </button>
            </form>
        </div>
    </div>

    <!-- Account Information -->
    <div class="card">
        <div class="card-header">
            <h3 class="card-title"> Account Information</h3>
        </div>
        <div class="account-info">
            <div class="account-item">
                <span class="account-label">Student Number</span>
                <span class="account-value"><?php echo htmlspecialchars(sval($student, 'student_number', 'N/A')); ?></span>
            </div>
            <div class="account-item">
                <span class="account-label">Current Email</span>
                <span class="account-value"><?php echo htmlspecialchars(sval($student, 'email', 'N/A')); ?></span>
            </div>
            <div class="account-item">
                <span class="account-label">User ID</span>
                <span class="account-value"><?php echo (int)($_SESSION['user_id'] ?? 0); ?></span>
            </div>
            <div class="account-item">
                <span class="account-label">Student ID</span>
                <span class="account-value"><?php echo (int)sval($student, 'student_id', 0); ?></span>
            </div>
            <div class="account-item">
                <span class="account-label">Registration Number</span>
                <span class="account-value"><?php echo htmlspecialchars(sval($student, 'registration_number', 'N/A')); ?></span>
            </div>
            <div class="account-item">
                <span class="account-label">Account Status</span>
                <span class="account-value status-badge <?php echo htmlspecialchars(sval($student, 'user_status', 'active')); ?>">
                    <?php echo ucfirst(htmlspecialchars(sval($student, 'user_status', 'active'))); ?>
                </span>
            </div>
            <div class="account-item">
                <span class="account-label">Force Password Change</span>
                <?php $forcePwChange = sval($student, 'force_password_change', 0); ?>
                <span class="account-value <?php echo $forcePwChange ? 'text-warning' : 'text-success'; ?>">
                    <?php echo $forcePwChange ? 'Yes' : 'No'; ?>
                </span>
            </div>
            <div class="account-item">
                <span class="account-label">Member Since</span>
                <span class="account-value">
                    <?php
                    $createdAt = sval($student, 'created_at', null);
                    echo $createdAt ? htmlspecialchars(formatDate($createdAt, 'd M Y')) : 'N/A';
                    ?>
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
    .student-profile-page { max-width: 900px; margin: 0 auto; }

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

    /* Profile photo section */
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

    .profile-form { display: flex; flex-direction: column; gap: 16px; }
    .form-row { display: grid; grid-template-columns: 1fr 1fr; gap: 16px; }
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
    select.form-control { cursor: pointer; }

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
    .btn-sm { padding: 6px 14px; font-size: 12px; }
    .btn-icon { font-size: 16px; }

    .resume-section { display: flex; flex-direction: column; gap: 16px; }
    .resume-current {
        display: flex; justify-content: space-between; align-items: center;
        padding: 12px 16px; background: #EDF7F3;
        border-radius: 8px; border: 1px solid #7FB69E;
        flex-wrap: wrap; gap: 8px;
    }
    .resume-info { display: flex; align-items: center; gap: 12px; }
    .resume-icon { font-size: 28px; }
    .resume-name { font-weight: 500; color: var(--primary-text); word-break: break-all; }
    .resume-size { font-size: 12px; color: var(--secondary-text); }
    .resume-actions { display: flex; gap: 8px; flex-wrap: wrap; }
    .resume-empty {
        padding: 12px 16px; background: var(--page-bg);
        border-radius: 8px; color: var(--secondary-text); text-align: center;
    }
    .resume-upload-form { display: flex; flex-direction: column; gap: 12px; }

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
        .form-row { grid-template-columns: 1fr; gap: 12px; }
        .account-info { grid-template-columns: 1fr; }
        .resume-current { flex-direction: column; align-items: flex-start; }
        .resume-actions { width: 100%; }
        .resume-actions .btn { flex: 1; justify-content: center; }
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
        .form-control { font-size: 13px; padding: 8px 12px; }
        .card { padding: 12px; }
    }
</style>

<script>
(function () {
    // Phone input formatting (unchanged from before)
    var phoneInput = document.getElementById('phone');
    if (phoneInput) {
        phoneInput.addEventListener('input', function () {
            var value = this.value;
            var hasPlus = value.trim().charAt(0) === '+';
            var digits = value.replace(/\D/g, '');
            if (hasPlus) {
                this.value = '+' + digits.slice(0, 15);
            } else {
                this.value = digits.slice(0, 10);
            }
        });
        phoneInput.addEventListener('keypress', function (e) {
            if (e.key.length !== 1) return;
            var isDigit = /[0-9]/.test(e.key);
            var isLeadingPlus = e.key === '+' && this.selectionStart === 0 && this.value.indexOf('+') === -1;
            if (!isDigit && !isLeadingPlus) e.preventDefault();
        });
        phoneInput.addEventListener('paste', function (e) {
            e.preventDefault();
            var pasted = (e.clipboardData || window.clipboardData).getData('text').trim();
            var hasPlus = pasted.charAt(0) === '+';
            var digits = pasted.replace(/\D/g, '');
            this.value = hasPlus ? ('+' + digits.slice(0, 15)) : digits.slice(0, 10);
        });
    }

    // Email validation on blur (unchanged)
    var emailInput = document.getElementById('email');
    if (emailInput) {
        emailInput.addEventListener('blur', function () {
            var valid = /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(this.value.trim());
            this.style.borderColor = (this.value.trim() === '' || valid) ? '' : 'var(--danger)';
        });
    }

    // Live preview for the profile photo picker
    var photoInput = document.getElementById('profile_photo');
    var previewEl = document.getElementById('photoPreview');
    if (photoInput && previewEl) {
        photoInput.addEventListener('change', function () {
            if (!this.files || !this.files[0]) return;
            var file = this.files[0];

            // Basic client-side size check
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
                    // Replace the initial-letter div with an <img>
                    var img = document.createElement('img');
                    img.id = 'photoPreview';
                    img.className = 'photo-preview';
                    img.alt = 'Profile photo preview';
                    img.src = ev.target.result;
                    previewEl.replaceWith(img);
                    previewEl = img;
                }
            };
            reader.readAsDataURL(file);
        });
    }
})();
</script>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>