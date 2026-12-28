<?php
// admin/employers/add_employer.php - Add new employer

// Define page title
$isPartnerCompany = isset($_GET['partner']) && $_GET['partner'] === '1';
$pageTitle = $isPartnerCompany ? 'Add Partner Company' : 'Add Employer';
$pageSubtitle = $isPartnerCompany
    ? 'Register a partner company for student opportunities'
    : 'Register a new employer company in the system';

// Define required permissions
define('REQUIRE_LOGIN', true);
define('REQUIRE_MAIN_ADMIN', true);

// Include configuration and functions
require_once dirname(__DIR__, 2) . '/config/config.php';
require_once dirname(__DIR__, 2) . '/config/database.php';
require_once dirname(__DIR__, 2) . '/includes/functions.php';
require_once dirname(__DIR__, 2) . '/includes/auth_check.php';
require_once dirname(__DIR__, 2) . '/includes/mailer.php';
require_once dirname(__DIR__, 2) . '/includes/attendance.php';

$employerLocationSchemaReady = attendanceEmployerLocationColumnsExist();
$latitudeInput = is_scalar($_POST['latitude'] ?? null) ? trim((string)$_POST['latitude']) : '';
$longitudeInput = is_scalar($_POST['longitude'] ?? null) ? trim((string)$_POST['longitude']) : '';
$radiusInput = is_scalar($_POST['allowed_radius_m'] ?? null) ? trim((string)$_POST['allowed_radius_m']) : '200';

// Initialize variables
$errors = [];
$success = false;
$tempPassword = '';
$newEmployerId = null;
$passwordEmailSent = false;

// Process form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Validate CSRF token
    if (!validateCsrf()) {
        $errors[] = 'Security validation failed. Please try again.';
    } else {
        // Get form data
        $company_name = trim($_POST['company_name'] ?? '');
        $industry = trim($_POST['industry'] ?? '');
        $contact_name = trim($_POST['contact_name'] ?? '');
        $contact_email = strtolower(trim($_POST['contact_email'] ?? ''));
        $industrial_supervisor_email = strtolower(trim($_POST['industrial_supervisor_email'] ?? ''));
        $password_delivery = $_POST['password_delivery'] ?? 'company';
        $contact_phone = trim($_POST['contact_phone'] ?? '');
        $website = trim($_POST['website'] ?? '');
        $address = trim($_POST['address'] ?? '');
        $consent_listed = isset($_POST['consent_listed']) ? 1 : 0;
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
        if (!in_array($password_delivery, ['company', 'supervisor'], true)) {
            $errors[] = 'Choose a valid temporary password delivery address.';
        } elseif ($password_delivery === 'supervisor' && $industrial_supervisor_email === '') {
            $errors[] = 'An industrial supervisor email is required when sending the temporary password to the supervisor.';
        }
        $loginEmail = $password_delivery === 'supervisor' ? $industrial_supervisor_email : strtolower($contact_email);
        
        if (empty($contact_phone)) {
            $errors[] = 'Contact phone is required.';
        } elseif (!validatePhone($contact_phone)) {
            $errors[] = 'Please enter a valid phone number.';
        }
        
        // Check whether the selected account email is already in use.
        if (empty($errors)) {
            $existingUser = getUserByEmail($loginEmail);
            if ($existingUser) {
                $errors[] = 'A user with the selected login email already exists.';
            }
        }
        
        // If no errors, create the employer
        if (empty($errors)) {
            try {
                // Start transaction
                dbBeginTransaction();
                
                // Create user account with temporary password
                $userResult = createUserWithTempPassword(
                    $loginEmail,
                    'employer',
                    ['created_by' => $_SESSION['user_id']]
                );
                
                if (!$userResult) {
                    throw new Exception('Failed to create user account.');
                }
                
                $userId = $userResult['user_id'];
                $tempPassword = $userResult['temp_password'];
                
                // Create employer record
                $employerData = [
                    'user_id' => $userId,
                    'company_name' => $company_name,
                    'industry' => $industry,
                    'contact_name' => $contact_name,
                    'contact_email' => $contact_email,
                    'industrial_supervisor_email' => $industrial_supervisor_email ?: null,
                    'contact_phone' => $contact_phone,
                    'website' => $website ?: null,
                    'address' => $address ?: null,
                    'consent_listed' => $consent_listed,
                    'added_by_admin_id' => $_SESSION['user_id'],
                    'created_at' => date('Y-m-d H:i:s')
                ];
                if ($attendanceLocation !== null) {
                    $employerData = array_merge($employerData, $attendanceLocation);
                }
                
                $employerId = dbInsert('employers', $employerData);
                
                if (!$employerId) {
                    throw new Exception('Failed to create employer record.');
                }
                
                $newEmployerId = $employerId;
                
                // Log the action
                logAction(
                    $_SESSION['user_id'],
                    'created_employer',
                    'employer',
                    $employerId,
                    "Created employer: {$company_name} (Email: {$contact_email})"
                );
                
                // Commit transaction
                dbCommit();
                
                $success = true;
                
                // Send welcome email with temporary password
                $passwordEmailSent = sendWelcomeEmail(
                    $loginEmail,
                    $contact_name,
                    'employer',
                    $tempPassword
                );
                if (!$passwordEmailSent) {
                    error_log('Employer temporary password email could not be sent to ' . $loginEmail);
                }
                
                // Clear form data for new entry
                $_POST = [];
                
            } catch (Exception $e) {
                dbRollback();
                $errors[] = 'An error occurred while creating the employer: ' . $e->getMessage();
                error_log('Error creating employer: ' . $e->getMessage());
            }
        }
    }
}

// Get industries for dropdown
$industries = dbFetchAll(
    "SELECT DISTINCT industry FROM employers WHERE industry IS NOT NULL AND industry != '' ORDER BY industry"
);

// Include header
$extraHeadHtml = $employerLocationSchemaReady
    ? '<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=" crossorigin="anonymous">'
    : '';
require_once dirname(__DIR__, 2) . '/includes/header.php';
?>

<!-- ============================================ -->
<!-- ADD EMPLOYER FORM -->
<!-- ============================================ -->

<div class="add-employer-page">
    
    <!-- Success Message -->
    <?php if ($success && $newEmployerId): ?>
        <div class="alert alert-success">
            <div class="alert-content">
                <span class="alert-icon"></span>
                <div>
                    <strong><?php echo $isPartnerCompany ? 'Partner company added successfully!' : 'Employer created successfully!'; ?></strong>
                    <p>The employer account has been created. The temporary password was <?php echo $passwordEmailSent ? 'sent to' : 'not sent to'; ?> <strong><?php echo htmlspecialchars($loginEmail); ?></strong>. It is also shown below for secure delivery.</p>
                    
                    <div class="temp-password-box">
                        <span class="temp-password-label">One-Time Password:</span>
                        <span class="temp-password-value"><?php echo htmlspecialchars($tempPassword); ?></span>
                        <button class="btn btn-sm btn-primary" onclick="copyPassword()"> Copy</button>
                    </div>
                    
                    <div class="alert-actions">
                        <a href="<?php echo BASE_URL; ?>/admin/users/view_user.php?id=<?php echo (int)$userId; ?>"
                           class="btn btn-primary btn-sm">
                            View Employer
                        </a>
                        <a href="<?php echo BASE_URL; ?>/admin/employers/add_employer.php"
                           class="btn btn-secondary btn-sm">
                            Add Another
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
    
    <!-- Add Employer Form -->
    <div class="card">
        <div class="card-header">
            <h3 class="card-title"><?php echo $isPartnerCompany ? 'Partner Company Details' : 'Employer Registration'; ?></h3>
            <span class="card-subtitle">Fill in the employer details below</span>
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
                           value="<?php echo htmlspecialchars($_POST['company_name'] ?? ''); ?>"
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
                           value="<?php echo htmlspecialchars($_POST['industry'] ?? ''); ?>"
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
                           value="<?php echo htmlspecialchars($_POST['contact_name'] ?? ''); ?>"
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
                           value="<?php echo htmlspecialchars($_POST['contact_email'] ?? ''); ?>"
                           required>
                    <div class="form-hint">Used as the account login email when company delivery is selected.</div>
                </div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label class="form-label" for="industrial_supervisor_email">Industrial Supervisor Email</label>
                    <input type="email"
                           id="industrial_supervisor_email"
                           name="industrial_supervisor_email"
                           class="form-control"
                           value="<?php echo htmlspecialchars($_POST['industrial_supervisor_email'] ?? ''); ?>">
                </div>
                <div class="form-group">
                    <label class="form-label" for="password_delivery">Send one-time password to</label>
                    <select id="password_delivery" name="password_delivery" class="form-control" required>
                        <option value="company" <?php echo ($_POST['password_delivery'] ?? 'company') === 'company' ? 'selected' : ''; ?>>Company email</option>
                        <option value="supervisor" <?php echo ($_POST['password_delivery'] ?? '') === 'supervisor' ? 'selected' : ''; ?>>Industrial supervisor email</option>
                    </select>
                    <div class="form-hint">The selected address will also be the account login email. The user must change the one-time password after signing in.</div>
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
                           value="<?php echo htmlspecialchars($_POST['contact_phone'] ?? ''); ?>"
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
                           value="<?php echo htmlspecialchars($_POST['website'] ?? ''); ?>"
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
                          placeholder="Street, City, Country"><?php echo htmlspecialchars($_POST['address'] ?? ''); ?></textarea>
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
            
            <!-- Consent Listed -->
            <div class="form-group checkbox-group">
                <label class="checkbox-label">
                    <input type="checkbox" 
                           name="consent_listed" 
                           value="1" 
                           <?php echo isset($_POST['consent_listed']) || ($_SERVER['REQUEST_METHOD'] !== 'POST' && $isPartnerCompany) ? 'checked' : ''; ?>>
                           <span>List this company on the public partner companies page</span>
                </label>
                <div class="form-hint">If checked, this company will appear on the public partners page for students to see.</div>
            </div>
            
            <!-- Form Actions -->
            <div class="form-actions">
                <button type="submit" class="btn btn-primary">
                    <span class="btn-icon"></span> <?php echo $isPartnerCompany ? 'Add Partner Company' : 'Create Employer'; ?>
                </button>
                <a href="<?php echo BASE_URL; ?>/admin/employers/list_employers.php" class="btn btn-secondary">
                    Cancel
                </a>
            </div>
        </form>
    </div>
    
    <!-- Info Card -->
    <div class="info-card">
        <div class="info-icon"></div>
        <div class="info-content">
            <h4>What happens next?</h4>
            <ul>
                <li>A user account will be created for the employer</li>
                <li>A one-time password will be generated and emailed to the selected address</li>
                <li>The selected email address will be used to sign in</li>
                <li>The employer will be prompted to change the password on first login</li>
            </ul>
        </div>
    </div>
</div>

<!-- ============================================ -->
<!-- STYLES -->
<!-- ============================================ -->
<style>
    /* ==========================================
       ADD EMPLOYER PAGE
       ========================================== */
    .add-employer-page {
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
    
    /* ==========================================
       CHECKBOX
       ========================================== */
    .checkbox-group {
        padding: 12px 0;
        border-top: 1px solid var(--border-color);
        border-bottom: 1px solid var(--border-color);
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
    
    /* ==========================================
       TEMP PASSWORD BOX
       ========================================== */
    .temp-password-box {
        display: flex;
        align-items: center;
        gap: 12px;
        background: var(--page-bg);
        padding: 10px 16px;
        border-radius: 8px;
        margin: 12px 0;
        border: 1px dashed var(--accent-color);
        flex-wrap: wrap;
    }
    
    .temp-password-label {
        font-weight: 600;
        color: var(--primary-text);
    }
    
    .temp-password-value {
        font-family: monospace;
        font-size: 18px;
        font-weight: 700;
        color: var(--accent-color);
        letter-spacing: 1px;
        background: var(--card-bg);
        padding: 4px 12px;
        border-radius: 4px;
        border: 1px solid var(--border-color);
    }
    
    .alert-actions {
        display: flex;
        gap: 10px;
        margin-top: 12px;
        flex-wrap: wrap;
    }
    
    /* ==========================================
       INFO CARD
       ========================================== */
    .info-card {
        display: flex;
        align-items: flex-start;
        gap: 14px;
        background: #EBF2FA;
        border-radius: 12px;
        padding: 16px 20px;
        margin-top: 20px;
        border: 1px solid rgba(62, 98, 145, 0.2);
    }
    
    .info-icon {
        font-size: 24px;
        flex-shrink: 0;
    }
    
    .info-content h4 {
        font-size: 15px;
        font-weight: 600;
        color: var(--primary-text);
        margin: 0 0 6px 0;
    }
    
    .info-content ul {
        margin: 0;
        padding: 0 0 0 20px;
        font-size: 14px;
        color: var(--secondary-text);
    }
    
    .info-content ul li {
        margin-bottom: 4px;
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
        
        .temp-password-box {
            flex-direction: column;
            align-items: flex-start;
        }
        
        .temp-password-value {
            font-size: 16px;
            width: 100%;
            text-align: center;
        }
        
        .alert-actions {
            flex-direction: column;
        }
        
        .alert-actions .btn {
            width: 100%;
            justify-content: center;
        }
        
        .info-card {
            flex-direction: column;
        }
    }
    
    @media (max-width: 480px) {
        .form-control {
            font-size: 13px;
            padding: 8px 12px;
        }
        
        .temp-password-value {
            font-size: 14px;
            word-break: break-all;
        }
    }
</style>

<!-- ============================================ -->
<!-- JAVASCRIPT -->
<!-- ============================================ -->
<script>
function copyPassword() {
    var password = document.querySelector('.temp-password-value');
    if (password) {
        var text = password.textContent;
        navigator.clipboard.writeText(text).then(function() {
            // Show feedback
            var btn = document.querySelector('.temp-password-box .btn');
            var originalText = btn.textContent;
            btn.textContent = ' Copied!';
            setTimeout(function() {
                btn.textContent = originalText;
            }, 2000);
        }).catch(function() {
            // Fallback
            var textarea = document.createElement('textarea');
            textarea.value = text;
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
}
</script>

<?php if ($employerLocationSchemaReady): ?>
    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=" crossorigin="anonymous"></script>
    <script src="<?php echo htmlspecialchars(ASSETS_URL . '/js/employer-location-picker.js'); ?>"></script>
<?php endif; ?>

<?php
require_once dirname(__DIR__, 2) . '/includes/footer.php';
?>