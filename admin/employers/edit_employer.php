<?php
// admin/employers/edit_employer.php - Edit employer details

// Define page title
$pageTitle = 'Edit Employer';
$pageSubtitle = 'Update employer company information';

// Define required permissions
define('REQUIRE_LOGIN', true);
define('REQUIRE_MAIN_ADMIN', true);

// Include configuration and functions
require_once dirname(__DIR__, 2) . '/config/config.php';
require_once dirname(__DIR__, 2) . '/config/database.php';
require_once dirname(__DIR__, 2) . '/includes/functions.php';
require_once dirname(__DIR__, 2) . '/includes/auth_check.php';
require_once dirname(__DIR__, 2) . '/includes/attendance.php';

// Get employer ID from URL
$employerId = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if ($employerId <= 0) {
    setFlash('error', 'Invalid employer ID.');
    redirect(BASE_URL . '/admin/employers/list_employers.php');
}

// Get employer details
$employer = dbFetchOne(
    "SELECT e.*, u.email, u.status as user_status, u.force_password_change 
     FROM employers e
     JOIN users u ON e.user_id = u.user_id
     WHERE e.employer_id = ?",
    [$employerId]
);

if (!$employer) {
    setFlash('error', 'Employer not found.');
    redirect(BASE_URL . '/admin/employers/list_employers.php');
}

// Initialize variables
$errors = [];
$success = false;
$employerLocationSchemaReady = attendanceEmployerLocationColumnsExist();
$latitudeInput = is_scalar($_POST['latitude'] ?? null)
    ? trim((string)$_POST['latitude'])
    : (string)($employer['latitude'] ?? '');
$longitudeInput = is_scalar($_POST['longitude'] ?? null)
    ? trim((string)$_POST['longitude'])
    : (string)($employer['longitude'] ?? '');
$radiusInput = is_scalar($_POST['allowed_radius_m'] ?? null)
    ? trim((string)$_POST['allowed_radius_m'])
    : (string)($employer['allowed_radius_m'] ?? '200');

// Review profile verification separately from account/profile edits.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'review_profile') {
    $decision = is_string($_POST['verification_status'] ?? null) ? $_POST['verification_status'] : '';
    $reason = is_string($_POST['profile_review_reason'] ?? null) ? trim($_POST['profile_review_reason']) : '';

    if (!validateCsrf()) {
        setFlash('error', 'Security validation failed. Please try again.');
    } elseif (($employer['profile_verification_status'] ?? 'unverified') !== 'pending') {
        setFlash('error', 'Only a pending company profile can be reviewed.');
    } elseif (!in_array($decision, ['verified', 'rejected'], true)) {
        setFlash('error', 'Choose a valid verification decision.');
    } elseif ($decision === 'rejected' && $reason === '') {
        setFlash('error', 'Provide feedback when requesting profile changes.');
    } elseif (strlen($reason) > 5000) {
        setFlash('error', 'Review feedback must be 5,000 characters or fewer.');
    } else {
        try {
            dbBeginTransaction();
            $reviewStatement = db()->prepare(
                'UPDATE employers
                 SET profile_verification_status = ?, profile_reviewed_by = ?,
                     profile_reviewed_at = ?, profile_review_reason = ?
                 WHERE employer_id = ? AND profile_verification_status = ?'
            );
            $reviewStatement->execute([
                $decision,
                (int)$_SESSION['user_id'],
                date('Y-m-d H:i:s'),
                $decision === 'rejected' ? $reason : null,
                $employerId,
                'pending',
            ]);
            if ($reviewStatement->rowCount() !== 1) {
                throw new RuntimeException('This profile was reviewed by another administrator.');
            }
            logAction(
                (int)$_SESSION['user_id'],
                $decision === 'verified' ? 'verified_employer_profile' : 'requested_employer_profile_changes',
                'employer',
                $employerId,
                $decision === 'rejected' ? $reason : 'Verified company profile for ' . $employer['company_name']
            );
            if (!dbCommit()) {
                throw new RuntimeException('Failed to save profile verification decision.');
            }

            $notificationId = false;
            try {
                $notificationId = createNotification(
                    (int)$employer['user_id'],
                    $decision === 'verified'
                        ? 'Your company profile has been verified.'
                        : 'Your company profile needs changes before it can be verified. Feedback: ' . $reason,
                    BASE_URL . '/employer/profile.php'
                );
            } catch (Exception $notificationException) {
                error_log('Employer profile review notification failed: ' . $notificationException->getMessage());
            }
            if (!$notificationId) {
                error_log('Employer profile review notification failed for employer #' . $employerId);
                setFlash('warning', 'The review decision was saved, but the employer could not be notified.');
            } else {
                setFlash('success', $decision === 'verified'
                    ? 'Company profile verified.'
                    : 'Profile feedback sent to the employer.');
            }
            redirect(BASE_URL . '/admin/employers/edit_employer.php?id=' . $employerId);
            exit;
        } catch (Exception $exception) {
            if (db()->getConnection()->inTransaction()) {
                dbRollback();
            }
            error_log('Employer profile review failed: ' . $exception->getMessage());
            setFlash('error', 'An error occurred while reviewing this company profile.');
        }
    }
}

// Process employer account/profile edits.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') !== 'review_profile') {
    // Validate CSRF token
    if (!validateCsrf()) {
        $errors[] = 'Security validation failed. Please try again.';
    } else {
        // Get form data
        $company_name = trim($_POST['company_name'] ?? '');
        $industry = trim($_POST['industry'] ?? '');
        $contact_name = trim($_POST['contact_name'] ?? '');
        $contact_email = trim($_POST['contact_email'] ?? '');
        $industrial_supervisor_email = strtolower(trim($_POST['industrial_supervisor_email'] ?? ''));
        $login_email = strtolower(trim($_POST['login_email'] ?? ''));
        $contact_phone = trim($_POST['contact_phone'] ?? '');
        $website = trim($_POST['website'] ?? '');
        $address = trim($_POST['address'] ?? '');
        $consent_listed = isset($_POST['consent_listed']) ? 1 : 0;
        $user_status = $_POST['user_status'] ?? 'active';
        $attendanceLocation = null;
        if ($employerLocationSchemaReady) {
            try {
                $attendanceLocation = normalizeEmployerAttendanceLocation(
                    $_POST['latitude'] ?? '',
                    $_POST['longitude'] ?? '',
                    $_POST['allowed_radius_m'] ?? ''
                );
            } catch (InvalidArgumentException $exception) {
                $errors[] = $exception->getMessage();
            }
        }
        
        // Validation
        if (empty($company_name)) {
            $errors[] = 'Company name is required.';
        }
        
        if (empty($industry)) {
            $errors[] = 'Industry is required.';
        }
        
        if (empty($contact_name)) {
            $errors[] = 'Contact name is required.';
        }
        
        if (empty($contact_email)) {
            $errors[] = 'Contact email is required.';
        } elseif (!validateEmail($contact_email)) {
            $errors[] = 'Please enter a valid email address.';
        }

        if ($industrial_supervisor_email !== '' && !validateEmail($industrial_supervisor_email)) {
            $errors[] = 'Please enter a valid industrial supervisor email address.';
        }

        if ($login_email === '') {
            $errors[] = 'Login email is required.';
        } elseif (!validateEmail($login_email)) {
            $errors[] = 'Please enter a valid login email address.';
        }
        
        if (empty($contact_phone)) {
            $errors[] = 'Contact phone is required.';
        } elseif (!validatePhone($contact_phone)) {
            $errors[] = 'Please enter a valid phone number.';
        }
        
        // Check if email already exists for another user
        if (empty($errors) && $login_email !== strtolower($employer['email'])) {
            $existingUser = getUserByEmail($login_email);
            if ($existingUser && $existingUser['user_id'] != $employer['user_id']) {
                $errors[] = 'A user with this login email already exists.';
            }
        }
        
        // If no errors, update the employer
        if (empty($errors)) {
            try {
                // Start transaction
                dbBeginTransaction();
                
                // Update user account
                $userUpdateData = [
                    'email' => $login_email,
                    'status' => $user_status
                ];
                
                dbUpdate(
                    'users',
                    $userUpdateData,
                    'user_id = ?',
                    [$employer['user_id']]
                );
                
                // Update employer record
                $employerUpdateData = [
                    'company_name' => $company_name,
                    'industry' => $industry,
                    'contact_name' => $contact_name,
                    'contact_email' => $contact_email,
                    'industrial_supervisor_email' => $industrial_supervisor_email ?: null,
                    'contact_phone' => $contact_phone,
                    'website' => $website ?: null,
                    'address' => $address ?: null,
                    'consent_listed' => $consent_listed
                ];
                if ($attendanceLocation !== null) {
                    $employerUpdateData = array_merge($employerUpdateData, $attendanceLocation);
                }
                
                dbUpdate(
                    'employers',
                    $employerUpdateData,
                    'employer_id = ?',
                    [$employerId]
                );
                
                // Log the action
                logAction(
                    $_SESSION['user_id'],
                    'updated_employer',
                    'employer',
                    $employerId,
                    "Updated employer: {$company_name} (Email: {$contact_email})"
                );
                
                // Commit transaction
                dbCommit();
                
                $success = true;
                
                // Refresh employer data
                $employer = dbFetchOne(
                    "SELECT e.*, u.email, u.status as user_status, u.force_password_change 
                     FROM employers e
                     JOIN users u ON e.user_id = u.user_id
                     WHERE e.employer_id = ?",
                    [$employerId]
                );
                
                setFlash('success', 'Employer updated successfully!');
                
            } catch (Exception $e) {
                dbRollback();
                $errors[] = 'An error occurred while updating the employer: ' . $e->getMessage();
                error_log('Error updating employer: ' . $e->getMessage());
            }
        }
    }
}

// Get industries for dropdown
$industries = dbFetchAll(
    "SELECT DISTINCT industry FROM employers WHERE industry IS NOT NULL AND industry != '' ORDER BY industry"
);

// Get status options
$statusOptions = [
    'active' => 'Active',
    'disabled' => 'Disabled'
];

$extraHeadHtml = $employerLocationSchemaReady
    ? '<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=" crossorigin="anonymous">'
    : '';
// Include header
require_once dirname(__DIR__, 2) . '/includes/header.php';
?>

<!-- ============================================ -->
<!-- EDIT EMPLOYER FORM -->
<!-- ============================================ -->

<div class="edit-employer-page">
    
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
    
    <!-- Success Message -->
    <?php if ($success): ?>
        <div class="alert alert-success">
            <div class="alert-content">
                <span class="alert-icon"></span>
                <div>
                    <strong>Employer updated successfully!</strong>
                    <p>The employer information has been updated.</p>
                    <div class="alert-actions">
                        <a href="<?php echo BASE_URL; ?>/admin/users/view_user.php?id=<?php echo (int)$employer['user_id']; ?>"
                           class="btn btn-primary btn-sm">
                            View Employer
                        </a>
                        <a href="<?php echo BASE_URL; ?>/admin/employers/list_employers.php"
                           class="btn btn-secondary btn-sm">
                            View All Employers
                        </a>
                    </div>
                </div>
            </div>
        </div>
    <?php endif; ?>
    
    <!-- Edit Employer Form -->
    <div class="card">
        <div class="card-header">
            <h3 class="card-title"> Edit Employer</h3>
            <span class="card-subtitle">Update <?php echo htmlspecialchars($employer['company_name']); ?>'s information</span>
        </div>
        
        <form method="POST" action="" class="employer-form">
            <?php echo csrfField(); ?>
            
            <div class="form-row">
                <!-- Company Name -->
                <div class="form-group">
                    <label class="form-label" for="company_name">
                        Company Name <span class="required">*</span>
                    </label>
                    <input type="text" 
                           id="company_name" 
                           name="company_name" 
                           class="form-control <?php echo isset($errors) && in_array('Company name is required.', $errors) ? 'error' : ''; ?>"
                           value="<?php echo htmlspecialchars($employer['company_name']); ?>"
                           required>
                </div>
                
                <!-- Industry -->
                <div class="form-group">
                    <label class="form-label" for="industry">
                        Industry <span class="required">*</span>
                    </label>
                    <input type="text" 
                           id="industry" 
                           name="industry" 
                           class="form-control <?php echo isset($errors) && in_array('Industry is required.', $errors) ? 'error' : ''; ?>"
                           value="<?php echo htmlspecialchars($employer['industry']); ?>"
                           list="industry-list"
                           required>
                    <datalist id="industry-list">
                        <?php foreach ($industries as $ind): ?>
                            <option value="<?php echo htmlspecialchars($ind['industry']); ?>">
                        <?php endforeach; ?>
                        <option value="Technology">
                        <option value="Education">
                        <option value="Healthcare">
                        <option value="Finance">
                        <option value="Manufacturing">
                        <option value="Retail">
                        <option value="Hospitality">
                        <option value="Construction">
                        <option value="Transportation">
                        <option value="Media">
                        <option value="Energy">
                        <option value="Agriculture">
                        <option value="Government">
                        <option value="Non-profit">
                    </datalist>
                </div>
            </div>
            
            <div class="form-row">
                <!-- Contact Name -->
                <div class="form-group">
                    <label class="form-label" for="contact_name">
                        Contact Name <span class="required">*</span>
                    </label>
                    <input type="text" 
                           id="contact_name" 
                           name="contact_name" 
                           class="form-control <?php echo isset($errors) && in_array('Contact name is required.', $errors) ? 'error' : ''; ?>"
                           value="<?php echo htmlspecialchars($employer['contact_name']); ?>"
                           required>
                </div>
                
                <!-- Contact Email -->
                <div class="form-group">
                    <label class="form-label" for="contact_email">
                        Company Email <span class="required">*</span>
                    </label>
                    <input type="email" 
                           id="contact_email" 
                           name="contact_email" 
                           class="form-control <?php echo isset($errors) && (in_array('Contact email is required.', $errors) || in_array('Please enter a valid email address.', $errors)) ? 'error' : ''; ?>"
                           value="<?php echo htmlspecialchars($employer['contact_email']); ?>"
                           required>
                    <div class="form-hint">Company contact email.</div>
                </div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label class="form-label" for="industrial_supervisor_email">Industrial Supervisor Email</label>
                    <input type="email"
                           id="industrial_supervisor_email"
                           name="industrial_supervisor_email"
                           class="form-control"
                           value="<?php echo htmlspecialchars($_POST['industrial_supervisor_email'] ?? $employer['industrial_supervisor_email'] ?? ''); ?>">
                </div>
                <div class="form-group">
                    <label class="form-label" for="login_email">Account Login Email <span class="required">*</span></label>
                    <input type="email"
                           id="login_email"
                           name="login_email"
                           class="form-control"
                           value="<?php echo htmlspecialchars($_POST['login_email'] ?? $employer['email']); ?>"
                           required>
                    <div class="form-hint">This may be the company email or industrial supervisor email, depending on the chosen password delivery address.</div>
                </div>
            </div>
            
            <div class="form-row">
                <!-- Contact Phone -->
                <div class="form-group">
                    <label class="form-label" for="contact_phone">
                        Contact Phone <span class="required">*</span>
                    </label>
                    <input type="tel" 
                           id="contact_phone" 
                           name="contact_phone" 
                           class="form-control <?php echo isset($errors) && (in_array('Contact phone is required.', $errors) || in_array('Please enter a valid phone number.', $errors)) ? 'error' : ''; ?>"
                           value="<?php echo htmlspecialchars($employer['contact_phone']); ?>"
                           placeholder="0712345678"
                           inputmode="numeric"
                           pattern="[0-9]{10}"
                           minlength="10"
                           maxlength="10"
                           title="Enter exactly 10 digits"
                           required>
                </div>
                
                <!-- Website -->
                <div class="form-group">
                    <label class="form-label" for="website">Website</label>
                    <input type="url" 
                           id="website" 
                           name="website" 
                           class="form-control"
                           value="<?php echo htmlspecialchars($employer['website'] ?? ''); ?>"
                           placeholder="https://www.example.com">
                </div>
            </div>
            
            <!-- Address -->
            <div class="form-group">
                <label class="form-label" for="address">Address</label>
                <textarea id="address" 
                          name="address" 
                          class="form-control" 
                          rows="2"
                          placeholder="Street, City, Country"><?php echo htmlspecialchars($employer['address'] ?? ''); ?></textarea>
            </div>

            <?php if ($employerLocationSchemaReady): ?>
                <div class="form-group employer-attendance-location">
                    <h3>Attendance location (optional)</h3>
                    <p>Search for the company to set its attendance point automatically, or click the map to choose a point. Leave coordinates blank if no attendance location is configured.</p>
                    <div class="location-search-actions">
                        <button class="btn btn-secondary" type="button" id="employer-location-search">Search company location</button>
                        <small>Search sends the company name and address to OpenStreetMap's location search service.</small>
                    </div>
                    <div id="employer-location-search-results" class="location-search-results" aria-live="polite"></div>
                    <div id="employer-location-map" role="application" aria-label="Map picker for employer attendance location" style="height: 320px; width: 100%; border: 1px solid #E3E9F0; border-radius: 8px;"></div>
                    <p id="employer-location-map-status" role="status">Choose a point on the map or enter coordinates below.</p>
                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label" for="latitude">Latitude</label>
                            <input class="form-control" type="number" id="latitude" name="latitude" min="-90" max="90" step="any" value="<?php echo htmlspecialchars($latitudeInput); ?>">
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="longitude">Longitude</label>
                            <input class="form-control" type="number" id="longitude" name="longitude" min="-180" max="180" step="any" value="<?php echo htmlspecialchars($longitudeInput); ?>">
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="allowed_radius_m">Allowed radius (metres)</label>
                            <input class="form-control" type="number" id="allowed_radius_m" name="allowed_radius_m" min="1" max="5000" step="1" value="<?php echo htmlspecialchars($radiusInput); ?>">
                        </div>
                    </div>
                </div>
            <?php endif; ?>
            
            <div class="form-row">
                <!-- Consent Listed -->
                <div class="form-group checkbox-group">
                    <label class="checkbox-label">
                        <input type="checkbox" 
                               name="consent_listed" 
                               value="1" 
                               <?php echo $employer['consent_listed'] ? 'checked' : ''; ?>>
                        <span>Consent to be listed on the public partner companies page</span>
                    </label>
                    <div class="form-hint">If checked, this company will appear on the public partners page for students to see.</div>
                </div>
                
                <!-- Account Status -->
                <div class="form-group">
                    <label class="form-label" for="user_status">Account Status</label>
                    <select id="user_status" name="user_status" class="form-control">
                        <?php foreach ($statusOptions as $value => $label): ?>
                            <option value="<?php echo $value; ?>" 
                                    <?php echo ($employer['user_status'] === $value) ? 'selected' : ''; ?>>
                                <?php echo $label; ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <div class="form-hint">Set to 'Disabled' to prevent the employer from logging in</div>
                </div>
            </div>
            
            <!-- Account Info -->
            <div class="account-info">
                <div class="account-info-item">
                    <span class="account-info-label">User ID:</span>
                    <span class="account-info-value"><?php echo $employer['user_id']; ?></span>
                </div>
                <div class="account-info-item">
                    <span class="account-info-label">Force Password Change:</span>
                    <span class="account-info-value <?php echo $employer['force_password_change'] ? 'text-warning' : 'text-success'; ?>">
                        <?php echo $employer['force_password_change'] ? 'Yes' : 'No'; ?>
                    </span>
                </div>
                <div class="account-info-item">
                    <span class="account-info-label">Created:</span>
                    <span class="account-info-value"><?php echo formatDate($employer['created_at'], 'd M Y H:i'); ?></span>
                </div>
            </div>
            
            <!-- Reset Password Section -->
            <div class="reset-password-section">
                <h4> Reset Password</h4>
                <p>Generate a new temporary password for this employer. This will force them to change their password on next login.</p>
                <button type="button" class="btn btn-warning" onclick="resetPassword(<?php echo $employer['user_id']; ?>, <?php echo $employerId; ?>)">
                    Reset Password
                </button>
                <div id="resetPasswordResult" style="margin-top: 10px;"></div>
            </div>
            
            <!-- Form Actions -->
            <div class="form-actions">
                <button type="submit" class="btn btn-primary">
                    <span class="btn-icon"></span> Save Changes
                </button>
                <a href="<?php echo BASE_URL; ?>/admin/employers/list_employers.php" class="btn btn-secondary">
                    Cancel
                </a>
            </div>
        </form>
    </div>
</div>

<?php if (($employer['profile_verification_status'] ?? 'unverified') === 'pending'): ?>
    <div class="card employer-verification-review">
        <div class="card-header">
            <h3 class="card-title">Company profile verification</h3>
            <span class="status-badge pending">Awaiting review</span>
        </div>
        <div class="verification-profile-summary">
            <p><strong>Industry:</strong> <?php echo htmlspecialchars($employer['industry'] ?? ''); ?></p>
            <p><strong>Website:</strong>
                <?php if (!empty($employer['website'])): ?>
                    <a href="<?php echo htmlspecialchars($employer['website']); ?>" target="_blank" rel="noopener noreferrer"><?php echo htmlspecialchars($employer['website']); ?></a>
                <?php else: ?>Not provided<?php endif; ?>
            </p>
            <p><strong>Address:</strong> <?php echo htmlspecialchars($employer['address'] ?? 'Not provided'); ?></p>
            <p><strong>Description:</strong><br><?php echo nl2br(htmlspecialchars($employer['company_description'] ?? 'Not provided')); ?></p>
        </div>
        <form method="POST" class="verification-review-form">
            <?php echo csrfField(); ?>
            <input type="hidden" name="action" value="review_profile">
            <label class="form-label" for="verification_status">Decision</label>
            <select class="form-control" id="verification_status" name="verification_status" required>
                <option value="verified">Verify profile</option>
                <option value="rejected">Request changes</option>
            </select>
            <label class="form-label" for="profile_review_reason">Feedback (required when requesting changes)</label>
            <textarea class="form-control" id="profile_review_reason" name="profile_review_reason" rows="4" maxlength="5000"></textarea>
            <div class="form-actions">
                <button class="btn btn-primary" type="submit">Save review decision</button>
            </div>
        </form>
    </div>
<?php endif; ?>

<!-- ============================================ -->
<!-- STYLES -->
<!-- ============================================ -->
<style>
    .employer-verification-review { max-width: 900px; margin: 20px auto; }
    .verification-profile-summary { padding: 18px 22px 4px; color: var(--primary-text); }
    .verification-profile-summary p { margin: 0 0 10px; }
    .verification-review-form { display: grid; gap: 10px; padding: 16px 22px 22px; }
    /* ==========================================
       EDIT EMPLOYER PAGE
       ========================================== */
    .edit-employer-page {
        max-width: 900px;
        margin: 0 auto;
    }
    
    /* ==========================================
       FORM
       ========================================== */
    .employer-form {
        display: flex;
        flex-direction: column;
        gap: 16px;
    }
    
    .form-row {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 16px;
    }

    .location-search-actions {
        display: flex;
        align-items: center;
        flex-wrap: wrap;
        gap: 10px;
    }

    .location-search-actions small { color: var(--secondary-text); }
    .location-search-results { display: grid; gap: 6px; margin-bottom: 12px; }
    .location-search-result { justify-content: flex-start; text-align: left; white-space: normal; }
    
    .form-group {
        display: flex;
        flex-direction: column;
        gap: 4px;
    }
    
    .form-label {
        font-size: 14px;
        font-weight: 600;
        color: var(--primary-text);
    }
    
    .required {
        color: var(--danger);
    }
    
    .form-hint {
        font-size: 12px;
        color: var(--secondary-text);
        margin-top: 2px;
    }
    
    .form-control {
        padding: 10px 14px;
        border: 1px solid var(--border-color);
        border-radius: 8px;
        font-size: 14px;
        font-family: inherit;
        transition: all 0.2s ease;
        background: white;
        color: var(--primary-text);
        width: 100%;
    }
    
    .form-control:focus {
        outline: none;
        border-color: var(--accent-color);
        box-shadow: 0 0 0 3px rgba(62, 98, 145, 0.1);
    }
    
    .form-control.error {
        border-color: var(--danger);
    }
    
    textarea.form-control {
        resize: vertical;
        min-height: 60px;
        font-family: inherit;
    }
    
    select.form-control {
        cursor: pointer;
    }
    
    /* ==========================================
       CHECKBOX
       ========================================== */
    .checkbox-group {
        display: flex;
        flex-direction: column;
        gap: 4px;
        padding-top: 4px;
    }
    
    .checkbox-label {
        display: flex;
        align-items: center;
        gap: 10px;
        font-size: 14px;
        color: var(--primary-text);
        cursor: pointer;
    }
    
    .checkbox-label input[type="checkbox"] {
        width: 18px;
        height: 18px;
        cursor: pointer;
        accent-color: var(--accent-color);
    }
    
    /* ==========================================
       ACCOUNT INFO
       ========================================== */
    .account-info {
        display: flex;
        gap: 24px;
        flex-wrap: wrap;
        padding: 12px 16px;
        background: var(--page-bg);
        border-radius: 8px;
        border: 1px solid var(--border-color);
    }
    
    .account-info-item {
        display: flex;
        gap: 6px;
        font-size: 14px;
    }
    
    .account-info-label {
        color: var(--secondary-text);
        font-weight: 500;
    }
    
    .account-info-value {
        color: var(--primary-text);
        font-weight: 500;
    }
    
    .text-warning {
        color: var(--warning);
    }
    
    .text-success {
        color: var(--success);
    }
    
    /* ==========================================
       RESET PASSWORD SECTION
       ========================================== */
    .reset-password-section {
        padding: 16px;
        background: #FDF7EB;
        border-radius: 8px;
        border: 1px solid #E4B75B;
        display: flex;
        flex-direction: column;
        gap: 8px;
    }
    
    .reset-password-section h4 {
        font-size: 15px;
        font-weight: 600;
        color: var(--primary-text);
        margin: 0;
    }
    
    .reset-password-section p {
        font-size: 14px;
        color: var(--secondary-text);
        margin: 0;
    }
    
    .btn-warning {
        background: var(--warning);
        color: var(--primary-text);
        border-color: var(--warning);
        align-self: flex-start;
    }
    
    .btn-warning:hover {
        background: #D4A94A;
        border-color: #D4A94A;
    }
    
    /* ==========================================
       FORM ACTIONS
       ========================================== */
    .form-actions {
        display: flex;
        gap: 12px;
        padding-top: 16px;
        border-top: 1px solid var(--border-color);
        flex-wrap: wrap;
    }
    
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
    
    .btn-primary {
        background: var(--accent-color);
        color: white;
        border-color: var(--accent-color);
    }
    
    .btn-primary:hover {
        background: var(--accent-dark);
        border-color: var(--accent-dark);
        color: white;
    }
    
    .btn-secondary {
        background: var(--page-bg);
        color: var(--primary-text);
        border-color: var(--border-color);
    }
    
    .btn-secondary:hover {
        background: var(--border-color);
    }
    
    .btn-sm {
        padding: 6px 14px;
        font-size: 12px;
    }
    
    .btn-icon {
        font-size: 16px;
    }
    
    /* ==========================================
       ALERT
       ========================================== */
    .alert {
        padding: 16px 20px;
        border-radius: 12px;
        margin-bottom: 20px;
        border-left: 4px solid transparent;
    }
    
    .alert-success {
        background: #EDF7F3;
        border-left-color: var(--success);
        color: #2D6B56;
    }
    
    .alert-danger {
        background: #FDF0ED;
        border-left-color: var(--danger);
        color: #8A4A3A;
    }
    
    .alert-content {
        display: flex;
        gap: 12px;
        align-items: flex-start;
    }
    
    .alert-icon {
        font-size: 24px;
        flex-shrink: 0;
    }
    
    .alert-content ul {
        margin: 6px 0 0 20px;
        padding: 0;
    }
    
    .alert-content ul li {
        margin-bottom: 2px;
    }
    
    .alert-actions {
        display: flex;
        gap: 10px;
        margin-top: 12px;
        flex-wrap: wrap;
    }
    
    /* ==========================================
       RESPONSIVE
       ========================================== */
    @media (max-width: 768px) {
        .form-row {
            grid-template-columns: 1fr;
            gap: 12px;
        }
        
        .form-actions {
            flex-direction: column;
        }
        
        .form-actions .btn {
            width: 100%;
            justify-content: center;
        }
        
        .alert-content {
            flex-direction: column;
        }
        
        .alert-actions {
            flex-direction: column;
        }
        
        .alert-actions .btn {
            width: 100%;
            justify-content: center;
        }
        
        .account-info {
            flex-direction: column;
            gap: 6px;
        }
        
        .reset-password-section .btn {
            width: 100%;
            justify-content: center;
        }
    }
    
    @media (max-width: 480px) {
        .form-control {
            font-size: 13px;
            padding: 8px 12px;
        }
    }
</style>

<!-- ============================================ -->
<!-- JAVASCRIPT -->
<!-- ============================================ -->
<script>
function resetPassword(userId, employerId) {
    if (!confirm('Are you sure you want to reset the password for this employer? They will be forced to change it on next login.')) {
        return;
    }
    
    var resultDiv = document.getElementById('resetPasswordResult');
    resultDiv.innerHTML = '<div class="alert alert-info">Generating new password...</div>';
    
    // Disable the button
    var btn = document.querySelector('.reset-password-section .btn');
    btn.disabled = true;
    btn.textContent = 'Processing...';
    
    // AJAX request
    var xhr = new XMLHttpRequest();
    xhr.open('POST', '<?php echo BASE_URL; ?>/admin/users/ajax_reset_password.php', true);
    xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
    xhr.onload = function() {
        btn.disabled = false;
        btn.textContent = 'Reset Password';
        
        if (xhr.status === 200) {
            try {
                var response = JSON.parse(xhr.responseText);
                if (response.success) {
                    resultDiv.innerHTML = 
                        '<div class="alert alert-success">' +
                            '<div class="alert-content">' +
                                '<span class="alert-icon"></span>' +
                                '<div>' +
                                    '<strong>Password reset successfully!</strong>' +
                                    '<div class="temp-password-box">' +
                                        '<span class="temp-password-label">New Temporary Password:</span>' +
                                        '<span class="temp-password-value">' + response.password + '</span>' +
                                        '<button class="btn btn-sm btn-primary" onclick="copyPassword(\'' + response.password + '\')"> Copy</button>' +
                                    '</div>' +
                                    '<div class="alert-actions">' +
                                        '<button class="btn btn-sm btn-secondary" onclick="document.getElementById(\'resetPasswordResult\').innerHTML = \'\'">Dismiss</button>' +
                                    '</div>' +
                                '</div>' +
                            '</div>' +
                        '</div>';
                } else {
                    resultDiv.innerHTML = '<div class="alert alert-danger"> ' + response.message + '</div>';
                }
            } catch (e) {
                resultDiv.innerHTML = '<div class="alert alert-danger"> An error occurred. Please try again.</div>';
            }
        } else {
            resultDiv.innerHTML = '<div class="alert alert-danger"> Server error. Please try again.</div>';
        }
    };
    xhr.onerror = function() {
        btn.disabled = false;
        btn.textContent = 'Reset Password';
        resultDiv.innerHTML = '<div class="alert alert-danger"> Network error. Please try again.</div>';
    };
    xhr.send('user_id=' + userId + '&employer_id=' + employerId + '&csrf_token=<?php echo generateCsrfToken(); ?>');
}

function copyPassword(password) {
    navigator.clipboard.writeText(password).then(function() {
        var btn = document.querySelector('.temp-password-box .btn');
        var originalText = btn.textContent;
        btn.textContent = ' Copied!';
        setTimeout(function() {
            btn.textContent = originalText;
        }, 2000);
    }).catch(function() {
        // Fallback
        var textarea = document.createElement('textarea');
        textarea.value = password;
        document.body.appendChild(textarea);
        textarea.select();
        document.execCommand('copy');
        document.body.removeChild(textarea);
        var btn = document.querySelector('.temp-password-box .btn');
        var originalText = btn.textContent;
        btn.textContent = ' Copied!';
        setTimeout(function() {
            btn.textContent = originalText;
        }, 2000);
    });
}
</script>

<?php if ($employerLocationSchemaReady): ?>
    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=" crossorigin="anonymous"></script>
    <script src="<?php echo htmlspecialchars(ASSETS_URL . '/js/employer-location-picker.js'); ?>"></script>
<?php endif; ?>

<?php
// Include footer
require_once dirname(__DIR__, 2) . '/includes/footer.php';
?>