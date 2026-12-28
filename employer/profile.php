<?php
$pageTitle = 'Company Profile';
$pageSubtitle = 'Manage your public company information and verification status';

define('REQUIRE_LOGIN', true);
define('REQUIRE_ROLE', 'employer');

require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/auth_check.php';

$employer = dbFetchOne(
    "SELECT e.*, u.email AS login_email
     FROM employers e
     JOIN users u ON u.user_id = e.user_id
     WHERE e.user_id = ?",
    [$_SESSION['user_id']]
);

if (!$employer) {
    setFlash('error', 'Employer profile not found.');
    redirect(BASE_URL . '/auth/logout.php');
    exit;
}

$errors = [];
$values = [
    'company_name' => $employer['company_name'] ?? '',
    'industry' => $employer['industry'] ?? '',
    'contact_name' => $employer['contact_name'] ?? '',
    'contact_email' => $employer['contact_email'] ?? '',
    'contact_phone' => $employer['contact_phone'] ?? '',
    'website' => $employer['website'] ?? '',
    'address' => $employer['address'] ?? '',
    'company_description' => $employer['company_description'] ?? '',
    'consent_listed' => (int)($employer['consent_listed'] ?? 0),
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach ($values as $field => $currentValue) {
        if ($field === 'consent_listed') {
            $values[$field] = isset($_POST[$field]) ? 1 : 0;
        } else {
            $postedValue = $_POST[$field] ?? '';
            $values[$field] = is_string($postedValue) ? trim($postedValue) : '';
        }
    }

    $action = is_string($_POST['action'] ?? null) ? $_POST['action'] : 'save';
    if (!in_array($action, ['save', 'request_verification'], true)) {
        $errors[] = 'Invalid profile action.';
    }
    if (!validateCsrf()) {
        $errors[] = 'Security validation failed. Please try again.';
    }

    foreach ([
        'company_name' => 150,
        'industry' => 100,
        'contact_name' => 150,
        'contact_email' => 150,
        'contact_phone' => 20,
        'website' => 150,
        'address' => 255,
    ] as $field => $maxLength) {
        if (strlen($values[$field]) > $maxLength) {
            $errors[] = ucfirst(str_replace('_', ' ', $field)) . ' must be ' . $maxLength . ' characters or fewer.';
        }
    }
    if (strlen($values['company_description']) > 5000) {
        $errors[] = 'Company description must be 5,000 characters or fewer.';
    }
    if ($values['company_name'] === '') {
        $errors[] = 'Company name is required.';
    }
    if ($values['industry'] === '') {
        $errors[] = 'Industry is required.';
    }
    if ($values['contact_name'] === '') {
        $errors[] = 'Contact name is required.';
    }
    if (!validateEmail($values['contact_email'])) {
        $errors[] = 'Enter a valid company contact email.';
    }
    if (!validatePhone($values['contact_phone'])) {
        $errors[] = 'Enter a valid company contact phone number.';
    }
    if ($values['website'] !== '') {
        $websiteParts = parse_url($values['website']);
        if (!filter_var($values['website'], FILTER_VALIDATE_URL)
            || !is_array($websiteParts)
            || !in_array(strtolower($websiteParts['scheme'] ?? ''), ['http', 'https'], true)) {
            $errors[] = 'Enter a valid website URL beginning with http:// or https://.';
        }
    }

    if ($action === 'request_verification') {
        foreach ([
            'website' => 'Website',
            'address' => 'Address',
            'company_description' => 'Company description',
        ] as $field => $label) {
            if ($values[$field] === '') {
                $errors[] = $label . ' is required before requesting verification.';
            }
        }
    }

    if (!$errors) {
        $materialFields = [
            'company_name',
            'industry',
            'contact_name',
            'contact_email',
            'contact_phone',
            'website',
            'address',
            'company_description',
        ];
        $materialChanged = false;
        foreach ($materialFields as $field) {
            if ((string)$values[$field] !== (string)($employer[$field] ?? '')) {
                $materialChanged = true;
                break;
            }
        }

        $verificationStatus = $employer['profile_verification_status'] ?? 'unverified';
        $verificationWasReset = false;
        $reviewFields = [];
        if ($action === 'request_verification') {
            $verificationStatus = 'pending';
            $reviewFields = [
                'profile_reviewed_by' => null,
                'profile_reviewed_at' => null,
                'profile_review_reason' => null,
            ];
        } elseif ($materialChanged && in_array($verificationStatus, ['verified', 'pending'], true)) {
            $verificationStatus = 'unverified';
            $verificationWasReset = true;
            $reviewFields = [
                'profile_reviewed_by' => null,
                'profile_reviewed_at' => null,
                'profile_review_reason' => null,
            ];
        }

        try {
            dbBeginTransaction();
            dbUpdate(
                'employers',
                array_merge([
                    'company_name' => $values['company_name'],
                    'industry' => $values['industry'],
                    'contact_name' => $values['contact_name'],
                    'contact_email' => $values['contact_email'],
                    'contact_phone' => $values['contact_phone'],
                    'website' => $values['website'] ?: null,
                    'address' => $values['address'] ?: null,
                    'company_description' => $values['company_description'] ?: null,
                    'consent_listed' => $values['consent_listed'],
                    'profile_verification_status' => $verificationStatus,
                ], $reviewFields),
                'employer_id = ? AND user_id = ?',
                [(int)$employer['employer_id'], (int)$_SESSION['user_id']]
            );
            logAction(
                (int)$_SESSION['user_id'],
                $action === 'request_verification' ? 'requested_company_verification' : 'updated_company_profile',
                'employer',
                (int)$employer['employer_id'],
                $action === 'request_verification'
                    ? 'Requested verification for ' . $values['company_name']
                    : 'Updated company profile for ' . $values['company_name']
            );
            if (!dbCommit()) {
                throw new RuntimeException('Failed to save company profile.');
            }

            if ($action === 'request_verification') {
                $admins = [];
                $failedNotifications = 0;
                try {
                    $admins = dbFetchAll(
                        "SELECT user_id FROM users
                         WHERE role = 'admin' AND admin_scope = 'main'
                           AND status = 'active' AND is_deleted = 0"
                    );
                    foreach ($admins as $admin) {
                        if (!createNotification(
                            (int)$admin['user_id'],
                            $values['company_name'] . ' requested company profile verification.',
                            BASE_URL . '/admin/employers/edit_employer.php?id=' . (int)$employer['employer_id']
                        )) {
                            $failedNotifications++;
                        }
                    }
                } catch (Exception $notificationException) {
                    $failedNotifications++;
                    error_log('Employer verification notification query failed: ' . $notificationException->getMessage());
                }
                if (!$admins || $failedNotifications > 0) {
                    error_log('Employer verification notification delivery incomplete for employer #' . (int)$employer['employer_id']);
                    setFlash('warning', 'Your profile is pending review, but administrators could not all be notified. Please contact the faculty administrator.');
                } else {
                    setFlash('success', 'Your profile was saved and sent for verification review.');
                }
            } else {
                setFlash('success', $verificationWasReset
                    ? 'Your profile was saved. Updated company details need verification again.'
                    : 'Your company profile was saved.');
            }
            redirect(BASE_URL . '/employer/profile.php');
            exit;
        } catch (Exception $exception) {
            if (db()->getConnection()->inTransaction()) {
                dbRollback();
            }
            error_log('Employer profile update failed: ' . $exception->getMessage());
            $errors[] = 'An error occurred while saving your profile. Please try again.';
        }
    }
}

$verificationStatus = $employer['profile_verification_status'] ?? 'unverified';
$verificationLabels = [
    'unverified' => 'Not verified',
    'pending' => 'Awaiting review',
    'verified' => 'Verified',
    'rejected' => 'Changes requested',
];

require_once dirname(__DIR__) . '/includes/header.php';
?>

<div class="employer-profile-page">
    <section class="profile-verification-card">
        <div>
            <span class="profile-status status-<?php echo htmlspecialchars($verificationStatus); ?>">
                <?php echo htmlspecialchars($verificationLabels[$verificationStatus] ?? 'Not verified'); ?>
            </span>
            <h2>Company profile verification</h2>
            <?php if ($verificationStatus === 'pending'): ?>
                <p>Your profile is in the review queue. You will be notified when a decision is made.</p>
            <?php elseif ($verificationStatus === 'verified'): ?>
                <p>Your company profile has been verified by an administrator.</p>
            <?php elseif ($verificationStatus === 'rejected' && !empty($employer['profile_review_reason'])): ?>
                <p><strong>Administrator feedback:</strong> <?php echo nl2br(htmlspecialchars($employer['profile_review_reason'])); ?></p>
            <?php else: ?>
                <p>Complete the company details below to request verification and build trust with students.</p>
            <?php endif; ?>
            <?php if (!empty($employer['profile_reviewed_at'])): ?>
                <small>Last reviewed <?php echo formatDateTime($employer['profile_reviewed_at']); ?></small>
            <?php endif; ?>
        </div>
    </section>

    <?php if ($errors): ?>
        <div class="alert alert-danger">
            <strong>Please correct the following:</strong>
            <ul><?php foreach ($errors as $error): ?><li><?php echo htmlspecialchars($error); ?></li><?php endforeach; ?></ul>
        </div>
    <?php endif; ?>

    <div class="card">
        <div class="card-header">
            <h2 class="card-title">Company information</h2>
            <span class="card-subtitle">Your login email is managed separately by the administrator.</span>
        </div>
        <form method="POST" class="employer-profile-form">
            <?php echo csrfField(); ?>
            <div class="profile-form-grid">
                <div class="form-group">
                    <label class="form-label" for="company_name">Company name</label>
                    <input class="form-control" id="company_name" name="company_name" maxlength="150" required value="<?php echo htmlspecialchars($values['company_name']); ?>">
                </div>
                <div class="form-group">
                    <label class="form-label" for="industry">Industry</label>
                    <input class="form-control" id="industry" name="industry" maxlength="100" required value="<?php echo htmlspecialchars($values['industry']); ?>">
                </div>
                <div class="form-group">
                    <label class="form-label" for="contact_name">Contact name</label>
                    <input class="form-control" id="contact_name" name="contact_name" maxlength="150" required value="<?php echo htmlspecialchars($values['contact_name']); ?>">
                </div>
                <div class="form-group">
                    <label class="form-label" for="contact_email">Company email</label>
                    <input class="form-control" id="contact_email" name="contact_email" type="email" maxlength="150" required value="<?php echo htmlspecialchars($values['contact_email']); ?>">
                </div>
                <div class="form-group">
                    <label class="form-label" for="contact_phone">Company phone</label>
                    <input class="form-control" id="contact_phone" name="contact_phone" type="tel" maxlength="20" required value="<?php echo htmlspecialchars($values['contact_phone']); ?>">
                </div>
                <div class="form-group">
                    <label class="form-label" for="website">Website</label>
                    <input class="form-control" id="website" name="website" type="url" maxlength="150" placeholder="https://example.com" value="<?php echo htmlspecialchars($values['website']); ?>">
                </div>
                <div class="form-group profile-form-full">
                    <label class="form-label" for="address">Location / address</label>
                    <input class="form-control" id="address" name="address" maxlength="255" value="<?php echo htmlspecialchars($values['address']); ?>">
                </div>
                <div class="form-group profile-form-full">
                    <label class="form-label" for="company_description">Company description</label>
                    <textarea class="form-control" id="company_description" name="company_description" maxlength="5000" rows="5"><?php echo htmlspecialchars($values['company_description']); ?></textarea>
                    <small>Describe your organization and the experience students can gain (up to 5,000 characters).</small>
                </div>
                <label class="profile-listing-consent profile-form-full">
                    <input type="checkbox" name="consent_listed" value="1" <?php echo $values['consent_listed'] ? 'checked' : ''; ?>>
                    <span>Allow my company to appear in the public partner directory.</span>
                </label>
            </div>
            <div class="profile-form-actions">
                <button class="btn btn-secondary" type="submit" name="action" value="save">Save profile</button>
                <?php if ($verificationStatus !== 'pending'): ?>
                    <button class="btn btn-primary" type="submit" name="action" value="request_verification">Save and request verification</button>
                <?php endif; ?>
            </div>
        </form>
    </div>
</div>

<style>
    .employer-profile-page { max-width: 1000px; margin: 0 auto; display: grid; gap: 18px; }
    .profile-verification-card { padding: 22px; background: var(--card-bg); border: 1px solid var(--border-color); border-radius: 12px; }
    .profile-verification-card h2 { margin: 10px 0 6px; color: var(--primary-text); }
    .profile-verification-card p { margin: 0 0 8px; color: var(--secondary-text); }
    .profile-status { display: inline-flex; border-radius: 999px; padding: 4px 11px; font-size: 12px; font-weight: 700; }
    .status-pending { background: #fff4d6; color: #795b00; }
    .status-verified { background: #e4f4eb; color: #24633c; }
    .status-rejected { background: #fde9e7; color: #8a3026; }
    .status-unverified { background: #eef1f5; color: #4c5968; }
    .employer-profile-form { padding: 20px; }
    .profile-form-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 16px; }
    .profile-form-full { grid-column: 1 / -1; }
    .profile-listing-consent { display: flex; align-items: center; gap: 10px; }
    .profile-form-actions { display: flex; flex-wrap: wrap; justify-content: flex-end; gap: 10px; padding-top: 20px; }
    @media (max-width: 700px) { .profile-form-grid { grid-template-columns: 1fr; } .profile-form-full { grid-column: auto; } }
</style>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
