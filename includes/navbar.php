<?php
// includes/navbar.php - Navigation bar for the system
if (!defined('BASE_PATH')) {
    require_once dirname(__DIR__) . '/config/config.php';
}

$siteSettings = getSiteSettings();
$siteName     = $siteSettings['site_name'] ?? DEFAULT_SITE_NAME;

$logoUrl = function_exists('getSiteLogoUrl')
    ? getSiteLogoUrl()
    : (ASSETS_URL . '/images/' . DEFAULT_LOGO_PATH);

$currentPage = basename($_SERVER['PHP_SELF']);
$currentDir  = basename(dirname($_SERVER['PHP_SELF']));
$facultySupervisor = null;
if (isFacultyAdmin() && ($_SESSION['role'] ?? '') === 'admin') {
    $facultySupervisor = dbFetchOne(
        "SELECT supervisor_id
         FROM university_supervisors
         WHERE user_id = ? AND faculty_id = ? AND status = 'active'",
        [(int)$_SESSION['user_id'], (int)getFacultyScope()]
    );
}

$unreadCount = 0;
if (isLoggedIn()) {
    $unreadCount = getUnreadNotificationCount($_SESSION['user_id']);
}

$displayName = 'User';
$displayAvatarUrl = null;   // filled below per role

if (isLoggedIn()) {
    if ($_SESSION['role'] === 'student') {
        $student = dbFetchOne(
            "SELECT full_name, profile_photo FROM students WHERE user_id = ?",
            [$_SESSION['user_id']]
        );
        $displayName = $student['full_name'] ?? 'Student';

        if (!empty($student['profile_photo'])) {
            $abs = AVATAR_UPLOAD_PATH . '/' . $student['profile_photo'];
            if (file_exists($abs)) {
                $displayAvatarUrl = AVATAR_UPLOAD_URL . '/' . rawurlencode($student['profile_photo']);
            }
        }

    } elseif ($_SESSION['role'] === 'employer') {
        $navbarEmployer = dbFetchOne(
            "SELECT contact_name FROM employers WHERE user_id = ?",
            [$_SESSION['user_id']]
        );
        $displayName = $navbarEmployer['contact_name'] ?? 'Employer';

    } elseif ($_SESSION['role'] === 'admin') {
        // Fetch full_name + email + profile_photo from users.
        // Prefer full_name; fall back to email local part; then "Administrator".
        $adminUser = dbFetchOne(
            "SELECT email, full_name, profile_photo FROM users WHERE user_id = ?",
            [$_SESSION['user_id']]
        );

        if ($adminUser && !empty($adminUser['full_name'])) {
            $displayName = $adminUser['full_name'];
        } elseif ($adminUser && !empty($adminUser['email'])) {
            $localPart = strstr($adminUser['email'], '@', true);
            $displayName = $localPart
                ? ucwords(str_replace(['.', '_', '-'], ' ', $localPart))
                : 'Administrator';
        } else {
            $displayName = 'Administrator';
        }

        if (!empty($adminUser['profile_photo'])) {
            $abs = AVATAR_UPLOAD_PATH . '/' . $adminUser['profile_photo'];
            if (file_exists($abs)) {
                $displayAvatarUrl = AVATAR_UPLOAD_URL . '/' . rawurlencode($adminUser['profile_photo']);
            }
        }

    } elseif ($_SESSION['role'] === 'supervisor') {
        // Prefer the university_supervisors row: title + full_name.
        // The profile photo is stored on the supervisor's users row.
        $sup = dbFetchOne(
            "SELECT us.full_name, us.title, u.email, u.full_name AS account_name,
                    u.profile_photo
             FROM university_supervisors us
             LEFT JOIN users u ON u.user_id = us.user_id
             WHERE us.user_id = ?",
            [$_SESSION['user_id']]
        );

        if ($sup && !empty($sup['profile_photo'])) {
            $avatarFile = basename($sup['profile_photo']);
            if (is_file(AVATAR_UPLOAD_PATH . '/' . $avatarFile)) {
                $displayAvatarUrl = AVATAR_UPLOAD_URL . '/' . rawurlencode($avatarFile);
            }
        }

        if ($sup && !empty($sup['full_name'])) {
            $title = trim($sup['title'] ?? '');
            $displayName = $title !== ''
                ? $title . ' ' . $sup['full_name']
                : $sup['full_name'];
        } else {
            if ($sup && !empty($sup['account_name'])) {
                $displayName = $sup['account_name'];
            } elseif ($sup && !empty($sup['email'])) {
                $localPart = strstr($sup['email'], '@', true);
                $displayName = $localPart
                    ? ucwords(str_replace(['.', '_', '-'], ' ', $localPart))
                    : 'Supervisor';
            } else {
                $displayName = 'Supervisor';
            }
        }
    }
}

// ============================================
// Notifications Link Availability
// Resolves relative to BASE_PATH without /public/
// ============================================
$notificationsUrl = null;
if (isLoggedIn()) {
    $role = $_SESSION['role'];
    $candidate = BASE_PATH . '/' . $role . '/notifications.php';
    if (file_exists($candidate)) {
        $notificationsUrl = BASE_URL . '/' . $role . '/notifications.php';
    }
}

// ============================================
// Placements — pending count for admin badge
// ============================================
$pendingPlacementsCount = 0;
if (isLoggedIn() && isAdmin()) {
    $facultyScope = getFacultyScope();
    if ($facultyScope !== null) {
        $pendingPlacementsCount = dbCount(
            'internship_placements',
            'status = "pending" AND faculty_id = ' . intval($facultyScope)
        );
    } else {
        $pendingPlacementsCount = dbCount('internship_placements', 'status = "pending"');
    }
}

// ============================================
// Applications — pending count for employer badge
// ============================================
$pendingApplicationsCount = 0;
if (isLoggedIn() && $_SESSION['role'] === 'employer') {
    $emp = dbFetchOne(
        "SELECT employer_id FROM employers WHERE user_id = ?",
        [$_SESSION['user_id']]
    );
    if ($emp) {
        $pendingApplicationsCount = dbFetchValue(
            "SELECT COUNT(*) FROM applications a
             JOIN internship_opportunities o ON a.opportunity_id = o.opportunity_id
             WHERE o.employer_id = ? AND a.status = 'submitted'",
            [(int)$emp['employer_id']]
        ) ?: 0;
    }
}

function navIcon($name) {
    $paths = [
        'dashboard' => '<rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/>',
        'users'     => '<circle cx="9" cy="7" r="4"/><path d="M2 21v-2a5 5 0 0 1 5-5h4a5 5 0 0 1 5 5v2"/><circle cx="18" cy="8" r="3"/><path d="M22 21v-2a4 4 0 0 0-3-3.9"/>',
        'briefcase' => '<rect x="3" y="7" width="18" height="13" rx="2"/><path d="M8 7V5a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/>',
        'calendar'  => '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 10h18"/><path d="M8 14h3v3H8z"/>',
        'clipboard' => '<rect x="6" y="4" width="12" height="17" rx="2"/><rect x="9" y="2" width="6" height="4" rx="1"/>',
        'edit'      => '<path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L8 18l-4 1 1-4Z"/>',
        'eye'       => '<path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/>',
        'trash'     => '<path d="M3 6h18"/><path d="M8 6V4h8v2"/><path d="m19 6-1 14H6L5 6"/><path d="M10 11v5M14 11v5"/>',
        'pause'     => '<rect x="6" y="4" width="4" height="16" rx="1"/><rect x="14" y="4" width="4" height="16" rx="1"/>',
        'play'      => '<path d="m7 4 14 8-14 8Z"/>',
        'chart'     => '<path d="M3 3v18h18"/><path d="M7 15l4-4 3 3 5-6"/>',
        'gear'      => '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 0 0 .3 1.9l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1.7 1.7 0 0 0-1.9-.3 1.7 1.7 0 0 0-1 1.5V21a2 2 0 1 1-4 0v-.1a1.7 1.7 0 0 0-1-1.6 1.7 1.7 0 0 0-1.9.3l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1a1.7 1.7 0 0 0 .3-1.9 1.7 1.7 0 0 0-1.5-1H3a2 2 0 1 1 0-4h.1a1.7 1.7 0 0 0 1.6-1 1.7 1.7 0 0 0-.3-1.9l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1a1.7 1.7 0 0 0 1.9.3H9a1.7 1.7 0 0 0 1-1.5V3a2 2 0 1 1 4 0v.1a1.7 1.7 0 0 0 1 1.5 1.7 1.7 0 0 0 1.9-.3l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1a1.7 1.7 0 0 0-.3 1.9V9a1.7 1.7 0 0 0 1.5 1H21a2 2 0 1 1 0 4h-.1a1.7 1.7 0 0 0-1.5 1Z"/>',
        'bell'      => '<path d="M6 8a6 6 0 0 1 12 0c0 5 2 6 2 6H4s2-1 2-6"/><path d="M10 21a2 2 0 0 0 4 0"/>',
        'graduate'  => '<path d="M2 9l10-5 10 5-10 5-10-5Z"/><path d="M6 11v5c0 1.5 2.7 3 6 3s6-1.5 6-3v-5"/>',
        'book'      => '<path d="M4 4h11a3 3 0 0 1 3 3v13H7a3 3 0 0 1-3-3Z"/><path d="M15 4v13"/>',
        'user'      => '<circle cx="12" cy="8" r="4"/><path d="M4 21v-1a6 6 0 0 1 6-6h4a6 6 0 0 1 6 6v1"/>',
        'file'      => '<path d="M8 3h6l5 5v11a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2Z"/><path d="M14 3v5h5"/>',
        'star'      => '<path d="M12 3l2.7 5.6 6.1.9-4.4 4.3 1 6.1L12 17l-5.4 2.9 1-6.1-4.4-4.3 6.1-.9Z"/>',
        'help'      => '<circle cx="12" cy="12" r="9"/><path d="M9.6 9a2.5 2.5 0 1 1 4.3 1.8c-1.1 1.1-1.9 1.3-1.9 3"/><path d="M12 17h.01"/>',
        'bookopen'  => '<path d="M12 6c-2-1.3-5-2-8-2v14c3 0 6 .7 8 2 2-1.3 5-2 8-2V4c-3 0-6 .7-8 2Z"/><path d="M12 6v14"/>',
        'key'       => '<circle cx="8" cy="15" r="4"/><path d="M10.5 12.5 20 3"/><path d="M17 6l3 3"/><path d="M14 9l2.5 2.5"/>',
        'logout'    => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><path d="M16 17l5-5-5-5"/><path d="M21 12H9"/>',
    ];
    $path = $paths[$name] ?? '';
    return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">' . $path . '</svg>';
}

$usersGroupIsCurrent = $currentDir === 'users'
    || $currentDir === 'students'
    || ($currentDir === 'employers' && $currentPage === 'list_employers.php')
    || ($currentDir === 'supervisor' && ($currentPage === 'dashboard.php' || $currentPage === 'my_students.php'))
    || ($currentDir === 'supervisors' && in_array($currentPage, [
        'list_supervisors.php',
        'add_supervisor.php',
        'bulk_upload.php',
    ], true));
$currentEvaluationFormType = '';
if ($currentPage === 'form_templates.php') {
    $currentEvaluationFormType = 'presentation';
    $requestedEvaluationFormType = $_GET['form_type'] ?? $_POST['form_type'] ?? null;
    if (is_string($requestedEvaluationFormType)
        && in_array($requestedEvaluationFormType, ['employer', 'university_supervisor', 'presentation'], true)) {
        $currentEvaluationFormType = $requestedEvaluationFormType;
    }
}
$actionsGroupIsCurrent = in_array($currentPage, [
    'logbook_template.php',
    'list_applications.php',
    'marks.php',
    'presentation_scoresheet.php',
    'form_templates.php',
    'start_pending.php',
    'schedule_period.php',
    'attendance.php',
    'attendance_student.php',
    'communications.php',
    'list_assignments.php',
    'assign_supervisor.php',
    'view_assignment.php',
    'auto_assign_supervisors.php',
    'extend_period.php',
    'participant_access.php',
    'list_faculties.php',
    'add_faculty.php',
    'edit_faculty.php',
    'add_employer.php',
], true);
$internshipsGroupIsCurrent = $currentDir === 'internships'
    || $currentDir === 'opportunities';
$presentationsGroupIsCurrent = in_array($currentPage, [
    'presentation_marks.php',
], true);
?>

<nav class="navbar" role="navigation" aria-label="Main navigation">
    <div class="navbar-container">
        
        <!-- Left: Brand and Mobile Toggle -->
        <div class="navbar-left">
            <button class="navbar-toggle" id="navbarToggle" aria-label="Toggle navigation" aria-controls="navbarNav" aria-expanded="false">
                <span class="toggle-icon"></span>
            </button>
            
            <a href="<?php echo BASE_URL; ?>/public/index.php" class="navbar-brand">
                <?php if ($logoUrl): ?>
                    <img src="<?php echo htmlspecialchars($logoUrl); ?>"
                         alt="<?php echo htmlspecialchars($siteName); ?>"
                         class="navbar-logo">
                <?php else: ?>
                    <span class="navbar-logo navbar-logo-fallback"><?php echo htmlspecialchars(strtoupper(substr($siteName, 0, 2))); ?></span>
                <?php endif; ?>
                <span class="navbar-brand-text"><?php echo htmlspecialchars($siteName); ?></span>
            </a>
        </div>
        
        <!-- Center: Navigation Links -->
        <ul class="navbar-nav<?php echo isAdmin() ? ' admin-sidebar-nav' : ''; ?>" id="navbarNav"
            <?php echo isAdmin() ? 'aria-label="Admin menu"' : ''; ?>>
            <?php if (isLoggedIn()): ?>
                <?php if (!isAdmin()): ?>
                <li class="nav-item">
                    <a href="<?php echo BASE_URL; ?>/<?php echo $_SESSION['role']; ?>/dashboard.php" 
                       class="nav-link <?php echo ($currentDir === $_SESSION['role'] && $currentPage === 'dashboard.php') ? 'active' : ''; ?>">
                        <span class="nav-icon"><?php echo navIcon('dashboard'); ?></span>
                        Dashboard
                    </a>
                </li>
                <?php endif; ?>
                
                <?php if (isAdmin()): ?>
                    <li class="admin-nav-single" data-admin-nav-single>
                        <a href="<?php echo BASE_URL; ?>/admin/dashboard.php"
                           class="nav-link <?php echo $currentPage === 'dashboard.php' ? 'active' : ''; ?>"
                           <?php echo $currentPage === 'dashboard.php' ? 'aria-current="page"' : ''; ?>>
                            <span class="nav-icon"><?php echo navIcon('dashboard'); ?></span>
                            Dashboard
                        </a>
                    </li>

                    <li class="admin-menu-search">
                        <label class="sr-only" for="adminMenuSearch">Search menu</label>
                        <input type="search" id="adminMenuSearch" placeholder="Search menu" autocomplete="off">
                        <span class="sr-only" id="adminMenuSearchStatus" aria-live="polite"></span>
                    </li>
                    <li class="admin-menu-no-results" id="adminMenuNoResults" hidden>No menu items match your search.</li>

                    <li class="nav-item admin-nav-group" data-admin-nav-group data-group-key="users">
                        <button class="nav-link admin-nav-heading" type="button" aria-controls="adminNavUsers"
                                aria-expanded="<?php echo $usersGroupIsCurrent ? 'true' : 'false'; ?>">
                            <span class="nav-icon"><?php echo navIcon('users'); ?></span>
                            <span class="admin-nav-heading-label">Users</span>
                            <span class="admin-nav-arrow" aria-hidden="true"></span>
                        </button>
                        <ul class="admin-nav-links" id="adminNavUsers" <?php echo $usersGroupIsCurrent ? '' : 'hidden'; ?>>
                            <li class="admin-nav-link-item"><a href="<?php echo BASE_URL; ?>/admin/users/list_users.php" class="nav-link <?php echo $currentDir === 'users' && $currentPage === 'list_users.php' ? 'active' : ''; ?>" <?php echo $currentDir === 'users' && $currentPage === 'list_users.php' ? 'aria-current="page"' : ''; ?>><?php echo isMainAdmin() ? 'All Users' : 'Faculty Users'; ?></a></li>
                            <li class="admin-nav-link-item"><a href="<?php echo BASE_URL; ?>/admin/users/add_user.php" class="nav-link <?php echo $currentPage === 'add_user.php' && $currentDir === 'users' ? 'active' : ''; ?>" <?php echo $currentPage === 'add_user.php' && $currentDir === 'users' ? 'aria-current="page"' : ''; ?>>Add User</a></li>
                            <li class="admin-nav-link-item"><a href="<?php echo BASE_URL; ?>/admin/students/list_students.php" class="nav-link <?php echo $currentPage === 'list_students.php' ? 'active' : ''; ?>" <?php echo $currentPage === 'list_students.php' ? 'aria-current="page"' : ''; ?>>Students</a></li>
                            <li class="admin-nav-link-item"><a href="<?php echo BASE_URL; ?>/admin/students/bulk_upload.php" class="nav-link <?php echo $currentPage === 'bulk_upload.php' && $currentDir === 'students' ? 'active' : ''; ?>" <?php echo $currentPage === 'bulk_upload.php' && $currentDir === 'students' ? 'aria-current="page"' : ''; ?>>Bulk Upload Students</a></li>
                            <?php if ($facultySupervisor): ?>
                            <li class="admin-nav-link-item"><a href="<?php echo BASE_URL; ?>/supervisor/my_students.php" class="nav-link <?php echo $currentDir === 'supervisor' && $currentPage === 'my_students.php' ? 'active' : ''; ?>" <?php echo $currentDir === 'supervisor' && $currentPage === 'my_students.php' ? 'aria-current="page"' : ''; ?>>My Supervised Students</a></li>
                            <?php endif; ?>
                            <?php if (($_SESSION['role'] ?? '') === 'supervisor'): ?>
                            <li class="admin-nav-link-item"><a href="<?php echo BASE_URL; ?>/supervisor/dashboard.php" class="nav-link <?php echo $currentDir === 'supervisor' && $currentPage === 'dashboard.php' ? 'active' : ''; ?>" <?php echo $currentDir === 'supervisor' && $currentPage === 'dashboard.php' ? 'aria-current="page"' : ''; ?>>My Supervision Work</a></li>
                            <?php endif; ?>
                            <?php if (isMainAdmin()): ?>
                            <li class="admin-nav-link-item"><a href="<?php echo BASE_URL; ?>/admin/employers/list_employers.php" class="nav-link <?php echo $currentPage === 'list_employers.php' ? 'active' : ''; ?>" <?php echo $currentPage === 'list_employers.php' ? 'aria-current="page"' : ''; ?>>Employers</a></li>
                            <li class="admin-nav-link-item"><a href="<?php echo BASE_URL; ?>/admin/supervisors/list_supervisors.php" class="nav-link <?php echo $currentPage === 'list_supervisors.php' ? 'active' : ''; ?>" <?php echo $currentPage === 'list_supervisors.php' ? 'aria-current="page"' : ''; ?>>Lecturers</a></li>
                            <li class="admin-nav-link-item"><a href="<?php echo BASE_URL; ?>/admin/supervisors/add_supervisor.php" class="nav-link <?php echo $currentPage === 'add_supervisor.php' ? 'active' : ''; ?>" <?php echo $currentPage === 'add_supervisor.php' ? 'aria-current="page"' : ''; ?>>Add Lecturer</a></li>
                            <li class="admin-nav-link-item"><a href="<?php echo BASE_URL; ?>/admin/supervisors/bulk_upload.php" class="nav-link <?php echo $currentPage === 'bulk_upload.php' && $currentDir === 'supervisors' ? 'active' : ''; ?>" <?php echo $currentPage === 'bulk_upload.php' && $currentDir === 'supervisors' ? 'aria-current="page"' : ''; ?>>Bulk Upload Lecturers</a></li>
                            <?php endif; ?>
                        </ul>
                    </li>

                    <li class="nav-item admin-nav-group" data-admin-nav-group data-group-key="actions">
                        <button class="nav-link admin-nav-heading" type="button" aria-controls="adminNavActions"
                                aria-expanded="<?php echo $actionsGroupIsCurrent ? 'true' : 'false'; ?>">
                            <span class="nav-icon"><?php echo navIcon('calendar'); ?></span>
                            <span class="admin-nav-heading-label">Actions</span>
                            <span class="admin-nav-arrow" aria-hidden="true"></span>
                        </button>
                        <ul class="admin-nav-links" id="adminNavActions" <?php echo $actionsGroupIsCurrent ? '' : 'hidden'; ?>>
                            <li class="admin-nav-link-item"><a href="<?php echo BASE_URL; ?>/admin/applications/list_applications.php?status=submitted" class="nav-link <?php echo $currentDir === 'applications' && $currentPage === 'list_applications.php' ? 'active' : ''; ?>" <?php echo $currentDir === 'applications' && $currentPage === 'list_applications.php' ? 'aria-current="page"' : ''; ?>>View Student Applications</a></li>
                            <?php if (isMainAdmin() || isFacultyAdmin()): ?>
                            <li class="admin-nav-link-item"><a href="<?php echo BASE_URL; ?>/admin/supervisors/list_assignments.php" class="nav-link <?php echo $currentPage === 'list_assignments.php' ? 'active' : ''; ?>" <?php echo $currentPage === 'list_assignments.php' ? 'aria-current="page"' : ''; ?>>Manage Lecturer Assignments</a></li>
                            <li class="admin-nav-link-item"><a href="<?php echo BASE_URL; ?>/admin/supervisors/auto_assign_supervisors.php" class="nav-link <?php echo $currentPage === 'auto_assign_supervisors.php' ? 'active' : ''; ?>" <?php echo $currentPage === 'auto_assign_supervisors.php' ? 'aria-current="page"' : ''; ?>>Assign Lecturers Automatically</a></li>
                            <li class="admin-nav-link-item"><a href="<?php echo BASE_URL; ?>/admin/supervisors/extend_period.php" class="nav-link <?php echo $currentPage === 'extend_period.php' ? 'active' : ''; ?>" <?php echo $currentPage === 'extend_period.php' ? 'aria-current="page"' : ''; ?>>Set Supervision Period</a></li>
                            <?php endif; ?>
                            <?php if (isMainAdmin()): ?>
                            <li class="admin-nav-link-item"><a href="<?php echo BASE_URL; ?>/admin/faculties/list_faculties.php" class="nav-link <?php echo $currentPage === 'list_faculties.php' ? 'active' : ''; ?>" <?php echo $currentPage === 'list_faculties.php' ? 'aria-current="page"' : ''; ?>>Faculties</a></li>
                            <li class="admin-nav-link-item"><a href="<?php echo BASE_URL; ?>/admin/employers/add_employer.php?partner=1" class="nav-link <?php echo $currentPage === 'add_employer.php' ? 'active' : ''; ?>" <?php echo $currentPage === 'add_employer.php' ? 'aria-current="page"' : ''; ?>>Add Partner Company</a></li>
                            <?php endif; ?>
                            <li class="admin-nav-link-item"><a href="<?php echo BASE_URL; ?>/admin/logbook_template.php" class="nav-link <?php echo $currentPage === 'logbook_template.php' ? 'active' : ''; ?>" <?php echo $currentPage === 'logbook_template.php' ? 'aria-current="page"' : ''; ?>>Faculty Logbook Format</a></li>
                            <li class="admin-nav-link-item"><a href="<?php echo BASE_URL; ?>/admin/evaluations/presentation_scoresheet.php" class="nav-link <?php echo $currentPage === 'presentation_scoresheet.php' ? 'active' : ''; ?>" <?php echo $currentPage === 'presentation_scoresheet.php' ? 'aria-current="page"' : ''; ?>>View Presentation Scoresheets</a></li>
                            <li class="admin-nav-link-item"><a href="<?php echo BASE_URL; ?>/admin/evaluations/form_templates.php?form_type=employer" class="nav-link <?php echo $currentEvaluationFormType === 'employer' ? 'active' : ''; ?>" <?php echo $currentEvaluationFormType === 'employer' ? 'aria-current="page"' : ''; ?>>Edit Employer Evaluation Form</a></li>
                            <li class="admin-nav-link-item"><a href="<?php echo BASE_URL; ?>/admin/evaluations/form_templates.php?form_type=university_supervisor" class="nav-link <?php echo $currentEvaluationFormType === 'university_supervisor' ? 'active' : ''; ?>" <?php echo $currentEvaluationFormType === 'university_supervisor' ? 'aria-current="page"' : ''; ?>>Edit University Supervisor Evaluation Form</a></li>
                            <li class="admin-nav-link-item"><a href="<?php echo BASE_URL; ?>/admin/evaluations/form_templates.php?form_type=presentation" class="nav-link <?php echo $currentEvaluationFormType === 'presentation' ? 'active' : ''; ?>" <?php echo $currentEvaluationFormType === 'presentation' ? 'aria-current="page"' : ''; ?>>Edit Presentation Scoresheet</a></li>
                            <li class="admin-nav-link-item"><a href="<?php echo BASE_URL; ?>/admin/internships/schedule_period.php" class="nav-link <?php echo $currentPage === 'schedule_period.php' ? 'active' : ''; ?>" <?php echo $currentPage === 'schedule_period.php' ? 'aria-current="page"' : ''; ?>>Schedule &amp; Attendance Settings</a></li>
                            <li class="admin-nav-link-item"><a href="<?php echo BASE_URL; ?>/admin/attendance.php" class="nav-link <?php echo $currentPage === 'attendance.php' && $currentDir === 'admin' ? 'active' : ''; ?>" <?php echo $currentPage === 'attendance.php' && $currentDir === 'admin' ? 'aria-current="page"' : ''; ?>>Attendance Reports</a></li>
                            <li class="admin-nav-link-item"><a href="<?php echo BASE_URL; ?>/admin/internships/start_pending.php" class="nav-link <?php echo $currentPage === 'start_pending.php' ? 'active' : ''; ?>" <?php echo $currentPage === 'start_pending.php' ? 'aria-current="page"' : ''; ?>>Start Internship</a></li>
                            <li class="admin-nav-link-item"><a href="<?php echo BASE_URL; ?>/admin/communications.php" class="nav-link <?php echo $currentPage === 'communications.php' ? 'active' : ''; ?>" <?php echo $currentPage === 'communications.php' ? 'aria-current="page"' : ''; ?>>Communications</a></li>
                            <?php if (isMainAdmin()): ?>
                            <li class="admin-nav-link-item"><a href="<?php echo BASE_URL; ?>/admin/participant_access.php" class="nav-link <?php echo $currentPage === 'participant_access.php' ? 'active' : ''; ?>" <?php echo $currentPage === 'participant_access.php' ? 'aria-current="page"' : ''; ?>>Post-Internship Access</a></li>
                            <?php endif; ?>
                        </ul>
                    </li>

                    <li class="nav-item admin-nav-group" data-admin-nav-group data-group-key="internships">
                        <button class="nav-link admin-nav-heading" type="button" aria-controls="adminNavInternships"
                                aria-expanded="<?php echo $internshipsGroupIsCurrent ? 'true' : 'false'; ?>">
                            <span class="nav-icon"><?php echo navIcon('briefcase'); ?></span>
                            <span class="admin-nav-heading-label">Internships</span>
                            <span class="admin-nav-arrow" aria-hidden="true"></span>
                        </button>
                        <ul class="admin-nav-links" id="adminNavInternships" <?php echo $internshipsGroupIsCurrent ? '' : 'hidden'; ?>>
                            <li class="admin-nav-link-item"><a href="<?php echo BASE_URL; ?>/admin/internships/list_internships.php" class="nav-link <?php echo $currentPage === 'list_internships.php' ? 'active' : ''; ?>" <?php echo $currentPage === 'list_internships.php' ? 'aria-current="page"' : ''; ?>>All Internships</a></li>
                            <?php if (isMainAdmin()): ?>
                            <li class="admin-nav-link-item"><a href="<?php echo BASE_URL; ?>/admin/opportunities/list_opportunities.php" class="nav-link <?php echo $currentPage === 'list_opportunities.php' ? 'active' : ''; ?>" <?php echo $currentPage === 'list_opportunities.php' ? 'aria-current="page"' : ''; ?>>Opportunities</a></li>
                            <?php endif; ?>
                        </ul>
                    </li>

                    <li class="nav-item admin-nav-group" data-admin-nav-group data-group-key="placements">
                        <button class="nav-link admin-nav-heading" type="button" aria-controls="adminNavPlacements"
                                aria-expanded="<?php echo $currentDir === 'placements' ? 'true' : 'false'; ?>">
                            <span class="nav-icon"><?php echo navIcon('clipboard'); ?></span>
                            <span class="admin-nav-heading-label">Placements</span>
                            <?php if ($pendingPlacementsCount > 0): ?><span class="nav-badge"><?php echo $pendingPlacementsCount; ?></span><?php endif; ?>
                            <span class="admin-nav-arrow" aria-hidden="true"></span>
                        </button>
                        <ul class="admin-nav-links" id="adminNavPlacements" <?php echo $currentDir === 'placements' ? '' : 'hidden'; ?>>
                            <li class="admin-nav-link-item"><a href="<?php echo BASE_URL; ?>/admin/placements/list_placements.php" class="nav-link <?php echo $currentDir === 'placements' && empty($_GET['status']) ? 'active' : ''; ?>" <?php echo $currentDir === 'placements' && empty($_GET['status']) ? 'aria-current="page"' : ''; ?>>All Placements</a></li>
                            <li class="admin-nav-link-item"><a href="<?php echo BASE_URL; ?>/admin/placements/list_placements.php?status=pending" class="nav-link <?php echo $currentDir === 'placements' && ($_GET['status'] ?? '') === 'pending' ? 'active' : ''; ?>" <?php echo $currentDir === 'placements' && ($_GET['status'] ?? '') === 'pending' ? 'aria-current="page"' : ''; ?>>Pending Review</a></li>
                            <li class="admin-nav-link-item"><a href="<?php echo BASE_URL; ?>/admin/placements/list_placements.php?status=approved" class="nav-link <?php echo $currentDir === 'placements' && ($_GET['status'] ?? '') === 'approved' ? 'active' : ''; ?>" <?php echo $currentDir === 'placements' && ($_GET['status'] ?? '') === 'approved' ? 'aria-current="page"' : ''; ?>>Approved</a></li>
                            <li class="admin-nav-link-item"><a href="<?php echo BASE_URL; ?>/admin/placements/list_placements.php?status=rejected" class="nav-link <?php echo $currentDir === 'placements' && ($_GET['status'] ?? '') === 'rejected' ? 'active' : ''; ?>" <?php echo $currentDir === 'placements' && ($_GET['status'] ?? '') === 'rejected' ? 'aria-current="page"' : ''; ?>>Rejected</a></li>
                        </ul>
                    </li>

                    <li class="nav-item admin-nav-group" data-admin-nav-group data-group-key="presentations">
                        <button class="nav-link admin-nav-heading" type="button" aria-controls="adminNavPresentations"
                                aria-expanded="<?php echo $presentationsGroupIsCurrent ? 'true' : 'false'; ?>">
                            <span class="nav-icon"><?php echo navIcon('star'); ?></span>
                            <span class="admin-nav-heading-label">Presentations</span>
                            <span class="admin-nav-arrow" aria-hidden="true"></span>
                        </button>
                        <ul class="admin-nav-links" id="adminNavPresentations" <?php echo $presentationsGroupIsCurrent ? '' : 'hidden'; ?>>
                            <?php if (isMainAdmin()): ?>
                            <li class="admin-nav-link-item"><a href="<?php echo BASE_URL; ?>/supervisor/presentation_marks.php" class="nav-link <?php echo $currentPage === 'presentation_marks.php' ? 'active' : ''; ?>" <?php echo $currentPage === 'presentation_marks.php' ? 'aria-current="page"' : ''; ?>>Score Presentation</a></li>
                            <?php endif; ?>
                            <?php if (($_SESSION['role'] ?? '') === 'supervisor' && ($_SESSION['admin_scope'] ?? null) === 'faculty'): ?>
                            <li class="admin-nav-link-item"><a href="<?php echo BASE_URL; ?>/supervisor/presentation_marks.php" class="nav-link <?php echo $currentDir === 'supervisor' && $currentPage === 'presentation_marks.php' ? 'active' : ''; ?>" <?php echo $currentDir === 'supervisor' && $currentPage === 'presentation_marks.php' ? 'aria-current="page"' : ''; ?>>Presentation Scoresheet</a></li>
                            <?php endif; ?>
                        </ul>
                    </li>

                    <li class="nav-item admin-nav-group" data-admin-nav-group data-group-key="evaluations">
                        <button class="nav-link admin-nav-heading" type="button" aria-controls="adminNavEvaluations"
                                aria-expanded="<?php echo $currentDir === 'evaluations' ? 'true' : 'false'; ?>">
                            <span class="nav-icon"><?php echo navIcon('bookopen'); ?></span>
                            <span class="admin-nav-heading-label">Evaluations and marks</span>
                            <span class="admin-nav-arrow" aria-hidden="true"></span>
                        </button>
                        <ul class="admin-nav-links" id="adminNavEvaluations" <?php echo $currentDir === 'evaluations' ? '' : 'hidden'; ?>>
                            <li class="admin-nav-link-item"><a href="<?php echo BASE_URL; ?>/admin/evaluations/university_supervisor_evaluations.php" class="nav-link <?php echo $currentPage === 'university_supervisor_evaluations.php' ? 'active' : ''; ?>" <?php echo $currentPage === 'university_supervisor_evaluations.php' ? 'aria-current="page"' : ''; ?>>Lecturer Evaluations</a></li>
                            <li class="admin-nav-link-item"><a href="<?php echo BASE_URL; ?>/admin/evaluations/list_evaluations.php" class="nav-link <?php echo $currentPage === 'list_evaluations.php' ? 'active' : ''; ?>" <?php echo $currentPage === 'list_evaluations.php' ? 'aria-current="page"' : ''; ?>>Employer Evaluations</a></li>
                            <li class="admin-nav-link-item"><a href="<?php echo BASE_URL; ?>/admin/evaluations/marks.php" class="nav-link <?php echo $currentPage === 'marks.php' ? 'active' : ''; ?>" <?php echo $currentPage === 'marks.php' ? 'aria-current="page"' : ''; ?>>Coursework Marks</a></li>
                            <li class="admin-nav-link-item"><a href="<?php echo BASE_URL; ?>/admin/evaluations/marks_register.php" class="nav-link <?php echo $currentPage === 'marks_register.php' ? 'active' : ''; ?>" <?php echo $currentPage === 'marks_register.php' ? 'aria-current="page"' : ''; ?>>Combined Marks Register</a></li>
                            <?php if (($_SESSION['role'] ?? '') === 'supervisor' && ($_SESSION['admin_scope'] ?? null) === 'faculty'): ?>
                            <li class="admin-nav-link-item"><a href="<?php echo BASE_URL; ?>/supervisor/coursework_marks.php" class="nav-link <?php echo $currentDir === 'supervisor' && $currentPage === 'coursework_marks.php' ? 'active' : ''; ?>" <?php echo $currentDir === 'supervisor' && $currentPage === 'coursework_marks.php' ? 'aria-current="page"' : ''; ?>>Submit Coursework Marks</a></li>
                            <?php endif; ?>
                        </ul>
                    </li>

                    <li class="admin-nav-single" data-admin-nav-single>
                        <a href="<?php echo BASE_URL; ?>/admin/reports/list_reports.php"
                           class="nav-link <?php echo $currentDir === 'reports' ? 'active' : ''; ?>"
                           <?php echo $currentPage === 'list_reports.php' ? 'aria-current="page"' : ''; ?>>
                            <span class="nav-icon"><?php echo navIcon('file'); ?></span>
                            Reports
                        </a>
                    </li>
                    <li class="admin-nav-single" data-admin-nav-single>
                        <a href="<?php echo BASE_URL; ?>/admin/student_support.php"
                           class="nav-link <?php echo $currentPage === 'student_support.php' ? 'active' : ''; ?>"
                           <?php echo $currentPage === 'student_support.php' ? 'aria-current="page"' : ''; ?>>
                            <span class="nav-icon"><?php echo navIcon('help'); ?></span>
                            Student Support
                        </a>
                    </li>
                    <li class="admin-nav-single" data-admin-nav-single>
                        <a href="<?php echo BASE_URL; ?>/admin/analytics.php"
                           class="nav-link <?php echo $currentPage === 'analytics.php' ? 'active' : ''; ?>"
                           <?php echo $currentPage === 'analytics.php' ? 'aria-current="page"' : ''; ?>>
                            <span class="nav-icon"><?php echo navIcon('chart'); ?></span>
                            Analytics
                        </a>
                    </li>

                    <?php if (isMainAdmin()): ?>
                    <li class="admin-nav-single admin-nav-settings" data-admin-nav-single>
                        <a href="<?php echo BASE_URL; ?>/admin/settings/site_settings.php"
                           class="nav-link <?php echo $currentPage === 'site_settings.php' ? 'active' : ''; ?>"
                           <?php echo $currentPage === 'site_settings.php' ? 'aria-current="page"' : ''; ?>>
                            <span class="nav-icon"><?php echo navIcon('gear'); ?></span>
                            Settings
                        </a>
                    </li>
                    <?php endif; ?>
                    
                <?php elseif ($_SESSION['role'] === 'employer'): ?>
                    <!-- Applications link with badge -->
                    <li class="nav-item">
                        <a href="<?php echo BASE_URL; ?>/employer/applications.php"
                           class="nav-link <?php echo ($currentPage === 'applications.php' || $currentPage === 'view_application.php') ? 'active' : ''; ?>">
                            <span class="nav-icon"><?php echo navIcon('file'); ?></span>
                            Applications
                            <?php if ($pendingApplicationsCount > 0): ?>
                                <span class="nav-badge"><?php echo $pendingApplicationsCount; ?></span>
                            <?php endif; ?>
                        </a>
                    </li>

                    <!-- Opportunities dropdown for employers -->
                    <li class="nav-item dropdown">
                        <a href="#"
                           class="nav-link dropdown-toggle <?php echo ($currentDir === 'opportunities') ? 'active' : ''; ?>"
                           data-dropdown="empOpportunityMenu">
                            <span class="nav-icon"><?php echo navIcon('briefcase'); ?></span>
                            Opportunities
                            <span class="dropdown-arrow">▼</span>
                        </a>
                        <ul class="dropdown-menu" id="empOpportunityMenu">
                            <li>
                                <a href="<?php echo BASE_URL; ?>/employer/opportunities/list_opportunities.php">
                                    My Opportunities
                                </a>
                            </li>
                            <li>
                                <a href="<?php echo BASE_URL; ?>/employer/opportunities/add_opportunity.php">
                                     Post New Opportunity
                                </a>
                            </li>
                        </ul>
                    </li>

                    <li class="nav-item">
                        <a href="<?php echo BASE_URL; ?>/employer/my_students.php" 
                           class="nav-link <?php echo ($currentPage === 'my_students.php') ? 'active' : ''; ?>">
                            <span class="nav-icon"><?php echo navIcon('graduate'); ?></span>
                            My Students
                        </a>
                    </li>

                    <li class="nav-item">
                        <a href="<?php echo BASE_URL; ?>/employer/profile.php"
                           class="nav-link <?php echo ($currentPage === 'profile.php') ? 'active' : ''; ?>">
                            <span class="nav-icon"><?php echo navIcon('user'); ?></span>
                            Company Profile
                        </a>
                    </li>

                    <li class="nav-item">
                        <a href="<?php echo BASE_URL; ?>/employer/coursework_marks.php"
                           class="nav-link <?php echo ($currentPage === 'coursework_marks.php') ? 'active' : ''; ?>">
                            <span class="nav-icon"><?php echo navIcon('clipboard'); ?></span>
                            Coursework Marks
                        </a>
                    </li>
                    
                    <li class="nav-item">
                        <a href="<?php echo BASE_URL; ?>/employer/evaluate_student.php" 
                           class="nav-link <?php echo ($currentPage === 'evaluate_student.php') ? 'active' : ''; ?>">
                            <span class="nav-icon"><?php echo navIcon('clipboard'); ?></span>
                            Evaluate Student
                        </a>
                    </li>
                    
                    <li class="nav-item">
                        <a href="<?php echo BASE_URL; ?>/employer/evaluation_history.php" 
                           class="nav-link <?php echo ($currentPage === 'evaluation_history.php') ? 'active' : ''; ?>">
                            <span class="nav-icon"><?php echo navIcon('book'); ?></span>
                            History
                        </a>
                    </li>
                    
                <?php elseif ($_SESSION['role'] === 'student'): ?>
                    <li class="nav-item dropdown">
                        <a href="#" class="nav-link dropdown-toggle <?php echo (in_array($currentPage, ['submit_placement.php', 'my_placements.php'])) ? 'active' : ''; ?>"
                           data-dropdown="studentPlacementMenu">
                            <span class="nav-icon"><?php echo navIcon('clipboard'); ?></span>
                            Placement
                            <span class="dropdown-arrow">▼</span>
                        </a>
                        <ul class="dropdown-menu" id="studentPlacementMenu">
                            <li><a href="<?php echo BASE_URL; ?>/student/submit_placement.php">Submit Placement</a></li>
                            <li><a href="<?php echo BASE_URL; ?>/student/my_placements.php">My Placements</a></li>
                        </ul>
                    </li>
                    
                    <li class="nav-item">
                        <a href="<?php echo BASE_URL; ?>/student/browse_opportunities.php" 
                           class="nav-link <?php echo ($currentPage === 'browse_opportunities.php') ? 'active' : ''; ?>">
                            <span class="nav-icon"><?php echo navIcon('briefcase'); ?></span>
                            Opportunities
                        </a>
                    </li>
                    
                    <li class="nav-item">
                        <a href="<?php echo BASE_URL; ?>/student/my_applications.php"
                           class="nav-link <?php echo ($currentPage === 'my_applications.php' || $currentPage === 'apply_opportunity.php') ? 'active' : ''; ?>">
                            <span class="nav-icon"><?php echo navIcon('file'); ?></span>
                            My Applications
                        </a>
                    </li>
                    
                    <li class="nav-item">
                        <a href="<?php echo BASE_URL; ?>/student/submit_report.php" 
                           class="nav-link <?php echo ($currentPage === 'submit_report.php') ? 'active' : ''; ?>">
                            <span class="nav-icon"><?php echo navIcon('file'); ?></span>
                            Submit Report
                        </a>
                    </li>

                    <li class="nav-item">
                        <a href="<?php echo BASE_URL; ?>/student/weekly_logbook.php"
                           class="nav-link <?php echo ($currentPage === 'weekly_logbook.php' || $currentPage === 'view_weekly_logbook.php') ? 'active' : ''; ?>">
                            <span class="nav-icon"><?php echo navIcon('book'); ?></span>
                            Weekly Logbook
                        </a>
                    </li>

                    <li class="nav-item">
                        <a href="<?php echo BASE_URL; ?>/student/my_logbooks.php"
                           class="nav-link <?php echo ($currentPage === 'my_logbooks.php' || $currentPage === 'download_weekly_logbooks.php') ? 'active' : ''; ?>">
                            <span class="nav-icon"><?php echo navIcon('bookopen'); ?></span>
                            My Logbooks
                        </a>
                    </li>

                    <li class="nav-item">
                        <a href="<?php echo BASE_URL; ?>/student/my_supervisor.php"
                           class="nav-link <?php echo $currentPage === 'my_supervisor.php' ? 'active' : ''; ?>">
                            <span class="nav-icon"><?php echo navIcon('user'); ?></span>
                            My Supervisor
                        </a>
                    </li>

                    <li class="nav-item">
                        <a href="<?php echo BASE_URL; ?>/student/attendance.php"
                           class="nav-link <?php echo $currentPage === 'attendance.php' && $currentDir === 'student' ? 'active' : ''; ?>">
                            <span class="nav-icon"><?php echo navIcon('clipboard'); ?></span>
                            Attendance
                        </a>
                    </li>
                    
                    <li class="nav-item">
                        <a href="<?php echo BASE_URL; ?>/student/my_reports.php" 
                           class="nav-link <?php echo ($currentPage === 'my_reports.php') ? 'active' : ''; ?>">
                            <span class="nav-icon"><?php echo navIcon('book'); ?></span>
                            My Reports
                        </a>
                    </li>
                    
                    <li class="nav-item">
                        <a href="<?php echo BASE_URL; ?>/student/my_evaluation.php" 
                           class="nav-link <?php echo ($currentPage === 'my_evaluation.php') ? 'active' : ''; ?>">
                            <span class="nav-icon"><?php echo navIcon('star'); ?></span>
                            My Evaluation
                        </a>
                    </li>

                    <li class="nav-item">
                        <a href="<?php echo BASE_URL; ?>/student/portfolio.php"
                           class="nav-link <?php echo ($currentPage === 'portfolio.php') ? 'active' : ''; ?>">
                            <span class="nav-icon"><?php echo navIcon('folder'); ?></span>
                            Portfolio
                        </a>
                    </li>

                    <li class="nav-item">
                        <a href="<?php echo BASE_URL; ?>/student/support.php"
                           class="nav-link <?php echo ($currentPage === 'support.php') ? 'active' : ''; ?>">
                            <span class="nav-icon"><?php echo navIcon('help'); ?></span>
                            Support
                        </a>
                    </li>

                    <li class="nav-item">
                        <a href="<?php echo BASE_URL; ?>/student/results.php"
                           class="nav-link <?php echo ($currentPage === 'results.php') ? 'active' : ''; ?>">
                            <span class="nav-icon"><?php echo navIcon('clipboard'); ?></span>
                            My Results
                        </a>
                    </li>
                    
                    <li class="nav-item">
                        <a href="<?php echo BASE_URL; ?>/student/guidelines.php" 
                           class="nav-link <?php echo ($currentPage === 'guidelines.php') ? 'active' : ''; ?>">
                            <span class="nav-icon"><?php echo navIcon('bookopen'); ?></span>
                            Guidelines
                        </a>
                    </li>

                <?php elseif ($_SESSION['role'] === 'supervisor'): ?>
                    <li class="nav-item">
                        <a href="<?php echo BASE_URL; ?>/supervisor/weekly_logbooks.php"
                           class="nav-link <?php echo ($currentPage === 'weekly_logbooks.php' || $currentPage === 'view_weekly_logbook.php' || $currentPage === 'download_weekly_logbook.php') ? 'active' : ''; ?>">
                            <span class="nav-icon"><?php echo navIcon('book'); ?></span>
                            Weekly Logbooks
                        </a>
                    </li>

                    <li class="nav-item">
                        <a href="<?php echo BASE_URL; ?>/supervisor/my_students.php"
                           class="nav-link <?php echo ($currentPage === 'my_students.php' || $currentPage === 'confirm_supervision.php') ? 'active' : ''; ?>">
                            <span class="nav-icon"><?php echo navIcon('graduate'); ?></span>
                            My Students
                        </a>
                    </li>

                    <li class="nav-item">
                        <a href="<?php echo BASE_URL; ?>/supervisor/student_messages.php"
                           class="nav-link <?php echo $currentPage === 'student_messages.php' ? 'active' : ''; ?>">
                            <span class="nav-icon"><?php echo navIcon('file'); ?></span>
                            Student Messages
                        </a>
                    </li>

                    <li class="nav-item">
                        <a href="<?php echo BASE_URL; ?>/supervisor/attendance_review.php"
                           class="nav-link <?php echo $currentPage === 'attendance_review.php' ? 'active' : ''; ?>">
                            <span class="nav-icon"><?php echo navIcon('clipboard'); ?></span>
                            Attendance Review
                        </a>
                    </li>

                    <?php if (empty($_SESSION['admin_scope'])): ?>
                    <li class="nav-item">
                        <a href="<?php echo BASE_URL; ?>/supervisor/coursework_marks.php"
                           class="nav-link <?php echo $currentPage === 'coursework_marks.php' ? 'active' : ''; ?>">
                            <span class="nav-icon"><?php echo navIcon('clipboard'); ?></span>
                            Coursework Marks
                        </a>
                    </li>
                    <li class="nav-item">
                        <a href="<?php echo BASE_URL; ?>/supervisor/presentation_marks.php"
                           class="nav-link <?php echo $currentPage === 'presentation_marks.php' ? 'active' : ''; ?>">
                            <span class="nav-icon"><?php echo navIcon('star'); ?></span>
                            Presentation Marks
                        </a>
                    </li>
                    <?php endif; ?>

                    <li class="nav-item">
                        <a href="<?php echo BASE_URL; ?>/supervisor/profile.php"
                           class="nav-link <?php echo ($currentPage === 'profile.php') ? 'active' : ''; ?>">
                            <span class="nav-icon"><?php echo navIcon('user'); ?></span>
                            Profile
                        </a>
                    </li>
                <?php endif; ?>
                
            <?php else: ?>
                <li class="nav-item">
                    <a href="<?php echo BASE_URL; ?>/public/index.php" 
                       class="nav-link <?php echo ($currentPage === 'index.php') ? 'active' : ''; ?>">
                        Home
                    </a>
                </li>
                <li class="nav-item">
                    <a href="<?php echo BASE_URL; ?>/public/partners.php" 
                       class="nav-link <?php echo ($currentPage === 'partners.php') ? 'active' : ''; ?>">
                        Partner Companies
                    </a>
                </li>
            <?php endif; ?>
        </ul>
        
        <!-- Right: User Actions -->
        <div class="navbar-right">
            <?php if (isLoggedIn()): ?>
                <div class="nav-notifications">
                    <?php if ($notificationsUrl): ?>
                        <a href="<?php echo htmlspecialchars($notificationsUrl); ?>" class="notification-btn" aria-label="Notifications">
                            <span class="notification-icon"><?php echo navIcon('bell'); ?></span>
                            <?php if ($unreadCount > 0): ?>
                                <span class="notification-badge"><?php echo $unreadCount > 9 ? '9+' : $unreadCount; ?></span>
                            <?php endif; ?>
                        </a>
                    <?php else: ?>
                        <button class="notification-btn" disabled title="Notifications coming soon">
                            <span class="notification-icon"><?php echo navIcon('bell'); ?></span>
                        </button>
                    <?php endif; ?>
                </div>
                
                <div class="nav-user">
                    <button class="user-dropdown-btn" id="userDropdownBtn" aria-label="User menu" aria-controls="userDropdownMenu" aria-expanded="false">
                        <span class="user-avatar">
                            <?php if (!empty($displayAvatarUrl)): ?>
                                <img src="<?php echo htmlspecialchars($displayAvatarUrl); ?>"
                                     alt=""
                                     style="width:100%;height:100%;border-radius:50%;object-fit:cover;display:block;">
                            <?php else: ?>
                                <?php echo strtoupper(substr($displayName, 0, 1)); ?>
                            <?php endif; ?>
                        </span>
                        <span class="user-name"><?php echo htmlspecialchars($displayName); ?></span>
                        <span class="dropdown-arrow">▼</span>
                    </button>
                    
                    <div class="user-dropdown-menu" id="userDropdownMenu">
                        <div class="dropdown-header">
                            <div class="dropdown-user-info">
                                <div class="dropdown-user-name"><?php echo htmlspecialchars($displayName); ?></div>
                                <div class="dropdown-user-role"><?php echo htmlspecialchars(getRoleLabel($_SESSION['role'])); ?></div>
                                <div class="dropdown-user-email"><?php echo htmlspecialchars($_SESSION['email'] ?? ''); ?></div>
                            </div>
                        </div>
                        
                        <div class="dropdown-divider"></div>
                        
                        <a href="<?php echo BASE_URL; ?>/<?php echo $_SESSION['role']; ?>/dashboard.php" class="dropdown-item">
                            <span class="dropdown-icon"><?php echo navIcon('dashboard'); ?></span> Dashboard
                        </a>

                        <?php if (isAdmin()): ?>
                            <a href="<?php echo BASE_URL; ?>/admin/profile.php" class="dropdown-item">
                                <span class="dropdown-icon"><?php echo navIcon('user'); ?></span> My Profile
                            </a>
                        <?php endif; ?>
                        
                        <?php if ($_SESSION['role'] === 'student'): ?>
                            <a href="<?php echo BASE_URL; ?>/student/profile.php" class="dropdown-item">
                                <span class="dropdown-icon"><?php echo navIcon('user'); ?></span> My Profile
                            </a>
                            <a href="<?php echo BASE_URL; ?>/student/my_placements.php" class="dropdown-item">
                                <span class="dropdown-icon"><?php echo navIcon('clipboard'); ?></span> My Placements
                            </a>
                            <a href="<?php echo BASE_URL; ?>/student/my_applications.php" class="dropdown-item">
                                <span class="dropdown-icon"><?php echo navIcon('file'); ?></span> My Applications
                            </a>
                        <?php endif; ?>
                        
                        <?php if ($_SESSION['role'] === 'employer'): ?>
                            <a href="<?php echo BASE_URL; ?>/employer/applications.php" class="dropdown-item">
                                <span class="dropdown-icon"><?php echo navIcon('file'); ?></span> Applications
                                <?php if ($pendingApplicationsCount > 0): ?>
                                    <span class="badge badge-warning"><?php echo $pendingApplicationsCount; ?></span>
                                <?php endif; ?>
                            </a>
                            <a href="<?php echo BASE_URL; ?>/employer/opportunities/list_opportunities.php" class="dropdown-item">
                                <span class="dropdown-icon"><?php echo navIcon('briefcase'); ?></span> My Opportunities
                            </a>
                            <a href="<?php echo BASE_URL; ?>/employer/opportunities/add_opportunity.php" class="dropdown-item">
                                <span class="dropdown-icon"><?php echo navIcon('edit'); ?></span> Post Opportunity
                            </a>
                        <?php endif; ?>

                        <?php if ($_SESSION['role'] === 'supervisor'): ?>
                            <a href="<?php echo BASE_URL; ?>/supervisor/my_students.php" class="dropdown-item">
                                <span class="dropdown-icon"><?php echo navIcon('graduate'); ?></span> My Students
                            </a>
                            <a href="<?php echo BASE_URL; ?>/supervisor/profile.php" class="dropdown-item">
                                <span class="dropdown-icon"><?php echo navIcon('user'); ?></span> My Profile
                            </a>
                        <?php endif; ?>
                        
                        <?php if (isAdmin()): ?>
                            <a href="<?php echo BASE_URL; ?>/admin/placements/list_placements.php" class="dropdown-item">
                                <span class="dropdown-icon"><?php echo navIcon('clipboard'); ?></span> Placements
                                <?php if ($pendingPlacementsCount > 0): ?>
                                    <span class="badge badge-warning"><?php echo $pendingPlacementsCount; ?></span>
                                <?php endif; ?>
                            </a>
                        <?php endif; ?>
                        
                        <?php if (isMainAdmin()): ?>
                            <a href="<?php echo BASE_URL; ?>/admin/settings/site_settings.php" class="dropdown-item">
                                <span class="dropdown-icon"><?php echo navIcon('gear'); ?></span> Site Settings
                            </a>
                        <?php endif; ?>
                        
                        <div class="dropdown-divider"></div>
                        
                        <a href="<?php echo BASE_URL; ?>/auth/change_password.php" class="dropdown-item">
                            <span class="dropdown-icon"><?php echo navIcon('key'); ?></span> Change Password
                        </a>
                        
                        <div class="dropdown-divider"></div>
                        
                        <a href="<?php echo BASE_URL; ?>/auth/logout.php" class="dropdown-item dropdown-item-danger">
                            <span class="dropdown-icon"><?php echo navIcon('logout'); ?></span> Logout
                        </a>
                    </div>
                </div>
                
            <?php else: ?>
                <a href="<?php echo BASE_URL; ?>/auth/login.php" class="btn btn-primary btn-sm">Login</a>
            <?php endif; ?>
        </div>
        
    </div>
</nav>

<style>
    .navbar {
        background: var(--header-bg, #FFFFFF);
        border-bottom: 1px solid var(--header-border, #E3E9F0);
        padding: 0 24px;
        height: 68px;
        display: flex;
        align-items: center;
        position: sticky;
        top: 0;
        z-index: 1000;
        box-shadow: 0 1px 3px rgba(0,0,0,0.08);
    }
    
    .navbar-container {
        display: flex;
        align-items: center;
        justify-content: space-between;
        width: 100%;
        max-width: 1440px;
        margin: 0 auto;
    }
    
    .navbar-left {
        display: flex;
        align-items: center;
        gap: 12px;
    }
    
    .navbar-toggle {
        display: none;
        background: none;
        border: none;
        font-size: 24px;
        cursor: pointer;
        color: var(--primary-text, #2F3B52);
        padding: 4px 8px;
        border-radius: 4px;
        transition: background 0.2s ease;
    }
    
    .navbar-toggle:hover {
        background: var(--page-bg, #F7F9FC);
    }
    
    .navbar-brand {
        display: flex;
        align-items: center;
        gap: 10px;
        text-decoration: none;
    }
    
    .navbar-logo {
        height: 40px;
        width: auto;
        object-fit: contain;
    }
    
    .navbar-logo-fallback {
        height: 40px;
        width: 40px;
        border-radius: 8px;
        background: var(--accent-color, #3E6291);
        color: white;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 15px;
        font-weight: 700;
        flex-shrink: 0;
    }
    
    .navbar-brand-text {
        font-size: 19px;
        font-weight: 700;
        color: var(--brand-text, #3E6291);
        letter-spacing: -0.01em;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
        max-width: 260px;
    }
    
    .navbar-nav {
        display: flex;
        align-items: center;
        list-style: none;
        margin: 0;
        padding: 0;
        gap: 4px;
        flex: 1;
        justify-content: center;
    }
    
    .nav-item {
        position: relative;
    }
    
    .nav-link {
        display: flex;
        align-items: center;
        gap: 6px;
        padding: 8px 14px;
        color: var(--nav-link, #4A5A72);
        text-decoration: none;
        font-size: 14px;
        font-weight: 500;
        border-radius: 6px;
        transition: all 0.2s ease;
        white-space: nowrap;
    }
    
    .nav-link:hover {
        background: var(--page-bg, #F7F9FC);
        color: var(--nav-hover, #3E6291);
    }
    
    .nav-link.active {
        background: var(--accent-light, #E4ECF7);
        color: var(--accent-color, #3E6291);
    }
    
    .nav-icon {
        width: 16px;
        height: 16px;
        display: inline-flex;
        flex-shrink: 0;
    }
    .nav-icon svg {
        width: 100%;
        height: 100%;
    }
    
    .nav-badge {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        background: var(--danger, #D08770);
        color: white;
        font-size: 10px;
        font-weight: 700;
        min-width: 18px;
        height: 18px;
        border-radius: 50px;
        padding: 0 5px;
        margin-left: 4px;
    }
    
    .dropdown-toggle {
        cursor: pointer;
    }
    
    .dropdown-arrow {
        font-size: 10px;
        margin-left: 4px;
        transition: transform 0.2s ease;
    }
    
    .dropdown-toggle:hover .dropdown-arrow,
    .dropdown-toggle.active .dropdown-arrow {
        transform: rotate(180deg);
    }
    
    .dropdown-menu {
        display: none;
        position: absolute;
        top: calc(100% + 8px);
        left: 0;
        min-width: 220px;
        background: var(--card-bg, #FFFFFF);
        border: 1px solid var(--border-color, #E3E9F0);
        border-radius: 8px;
        box-shadow: 0 8px 24px rgba(0,0,0,0.12);
        padding: 6px 0;
        z-index: 1001;
        list-style: none;
    }
    
    .dropdown-menu.show {
        display: block;
        animation: dropdownFade 0.15s ease;
    }
    
    @keyframes dropdownFade {
        from {
            opacity: 0;
            transform: translateY(-8px);
        }
        to {
            opacity: 1;
            transform: translateY(0);
        }
    }
    
    .dropdown-menu li {
        display: block;
    }
    
    .dropdown-menu a {
        display: flex;
        align-items: center;
        justify-content: space-between;
        padding: 8px 18px;
        color: var(--primary-text, #2F3B52);
        text-decoration: none;
        font-size: 14px;
        transition: background 0.15s ease;
    }
    
    .dropdown-menu a:hover {
        background: var(--page-bg, #F7F9FC);
        color: var(--accent-color, #3E6291);
    }
    
    .dropdown-menu .badge {
        margin-left: 8px;
        font-size: 10px;
        padding: 2px 8px;
        border-radius: 50px;
        font-weight: 600;
    }
    
    .badge-warning {
        background: #FDF7EB;
        color: #8A6D2A;
    }
    
    .navbar-right {
        display: flex;
        align-items: center;
        gap: 12px;
    }
    
    .nav-notifications {
        position: relative;
    }
    
    .notification-btn {
        background: none;
        border: none;
        cursor: pointer;
        padding: 6px 8px;
        border-radius: 6px;
        transition: background 0.2s ease;
        position: relative;
        color: var(--primary-text, #2F3B52);
        display: flex;
        align-items: center;
        text-decoration: none;
    }
    .notification-btn[disabled] {
        opacity: 0.5;
        cursor: not-allowed;
    }
    .notification-icon {
        width: 20px;
        height: 20px;
        display: inline-flex;
    }
    .notification-icon svg {
        width: 100%;
        height: 100%;
    }
    
    .notification-btn:hover:not([disabled]) {
        background: var(--page-bg, #F7F9FC);
    }
    
    .notification-badge {
        position: absolute;
        top: 2px;
        right: 2px;
        background: var(--danger, #D08770);
        color: white;
        font-size: 10px;
        font-weight: 700;
        min-width: 18px;
        height: 18px;
        border-radius: 50%;
        display: flex;
        align-items: center;
        justify-content: center;
        padding: 0 4px;
        border: 2px solid var(--header-bg, #FFFFFF);
    }
    
    .nav-user {
        position: relative;
    }
    
    .user-dropdown-btn {
        display: flex;
        align-items: center;
        gap: 8px;
        background: none;
        border: none;
        cursor: pointer;
        padding: 6px 12px 6px 8px;
        border-radius: 50px;
        transition: background 0.2s ease;
        color: var(--primary-text, #2F3B52);
    }
    
    .user-dropdown-btn:hover {
        background: var(--page-bg, #F7F9FC);
    }
    
    .user-avatar {
        width: 32px;
        height: 32px;
        border-radius: 50%;
        background: var(--accent-color, #3E6291);
        color: white;
        display: flex;
        align-items: center;
        justify-content: center;
        font-weight: 600;
        font-size: 14px;
        flex-shrink: 0;
        overflow: hidden;
    }
    
    .user-name {
        font-size: 14px;
        font-weight: 500;
        color: var(--primary-text, #2F3B52);
    }
    
    .user-dropdown-menu {
        display: none;
        position: absolute;
        top: calc(100% + 8px);
        right: 0;
        min-width: 260px;
        background: var(--card-bg, #FFFFFF);
        border: 1px solid var(--border-color, #E3E9F0);
        border-radius: 8px;
        box-shadow: 0 8px 24px rgba(0,0,0,0.12);
        padding: 8px 0;
        z-index: 1001;
    }
    
    .user-dropdown-menu.show {
        display: block;
        animation: dropdownFade 0.15s ease;
    }
    
    .dropdown-header {
        padding: 8px 18px 12px;
    }
    
    .dropdown-user-info {
        display: flex;
        flex-direction: column;
        gap: 2px;
    }
    
    .dropdown-user-name {
        font-weight: 600;
        font-size: 15px;
        color: var(--primary-text, #2F3B52);
    }
    
    .dropdown-user-role {
        font-size: 12px;
        color: var(--secondary-text, #6B7789);
        text-transform: capitalize;
    }
    
    .dropdown-user-email {
        font-size: 12px;
        color: var(--secondary-text, #6B7789);
    }
    
    .dropdown-divider {
        height: 1px;
        background: var(--border-color, #E3E9F0);
        margin: 4px 0;
    }
    
    .dropdown-item {
        display: flex;
        align-items: center;
        gap: 10px;
        padding: 8px 18px;
        color: var(--primary-text, #2F3B52);
        text-decoration: none;
        font-size: 14px;
        transition: background 0.15s ease;
    }
    
    .dropdown-item:hover {
        background: var(--page-bg, #F7F9FC);
        color: var(--accent-color, #3E6291);
    }
    
    .dropdown-item-danger {
        color: var(--danger, #D08770);
    }
    
    .dropdown-item-danger:hover {
        background: #FDF0ED;
        color: #C0705A;
    }
    
    .dropdown-icon {
        width: 16px;
        height: 16px;
        display: inline-flex;
        flex-shrink: 0;
    }
    .dropdown-icon svg {
        width: 100%;
        height: 100%;
    }
    
    .dropdown-item .badge {
        margin-left: auto;
        font-size: 10px;
        padding: 2px 8px;
        border-radius: 50px;
        font-weight: 600;
    }
    
    .btn {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 6px 16px;
        border-radius: 6px;
        font-size: 13px;
        font-weight: 500;
        text-decoration: none;
        border: 1px solid transparent;
        cursor: pointer;
        transition: all 0.2s ease;
        font-family: inherit;
        line-height: 1.4;
    }
    
    .btn-primary {
        background: var(--accent-color, #3E6291);
        color: white;
        border-color: var(--accent-color, #3E6291);
    }
    
    .btn-primary:hover {
        background: var(--accent-dark, #2A4A6F);
        border-color: var(--accent-dark, #2A4A6F);
        color: white;
    }
    
    .btn-secondary {
        background: var(--page-bg, #F7F9FC);
        color: var(--primary-text, #2F3B52);
        border-color: var(--border-color, #E3E9F0);
    }
    
    .btn-secondary:hover {
        background: var(--border-color, #E3E9F0);
    }
    
    .btn-sm {
        padding: 4px 12px;
        font-size: 12px;
    }
    
    @media (max-width: 1200px) {
        .navbar-brand-text {
            font-size: 17px;
        }
        .nav-link {
            padding: 6px 10px;
            font-size: 13px;
        }
    }
    
    @media (max-width: 1024px) {
        .navbar-nav {
            gap: 2px;
        }
        .nav-link {
            padding: 6px 8px;
            font-size: 12px;
        }
        .nav-icon {
            width: 14px;
            height: 14px;
        }
    }
    
    @media (max-width: 768px) {
        .navbar {
            padding: 0 16px;
        }
        
        .navbar-toggle {
            display: block;
        }
        
        .navbar-nav {
            display: none;
            position: absolute;
            top: 100%;
            left: 0;
            right: 0;
            flex-direction: column;
            background: var(--card-bg, #FFFFFF);
            border-bottom: 1px solid var(--border-color, #E3E9F0);
            padding: 8px 16px 16px;
            gap: 2px;
            box-shadow: 0 4px 12px rgba(0,0,0,0.08);
            max-height: calc(100vh - 68px);
            overflow-y: auto;
        }
        
        .navbar-nav.show {
            display: flex;
        }
        
        .nav-item {
            width: 100%;
        }
        
        .nav-link {
            padding: 10px 14px;
            width: 100%;
            justify-content: flex-start;
            font-size: 14px;
        }
        
        .dropdown-menu {
            position: static;
            box-shadow: none;
            border: none;
            border-left: 3px solid var(--accent-color, #3E6291);
            margin: 2px 0 2px 12px;
            border-radius: 0;
            padding-left: 8px;
        }
        
        .dropdown-menu a {
            padding: 8px 14px;
        }
        
        .user-name {
            display: none;
        }
        
        .navbar-brand-text {
            font-size: 16px;
        }
        
        .navbar-logo {
            height: 32px;
        }
        
        .navbar-right .btn {
            padding: 4px 10px;
            font-size: 11px;
        }
    }
    
    @media (max-width: 480px) {
        .navbar {
            padding: 0 12px;
            height: 60px;
        }
        
        .navbar-brand-text {
            font-size: 14px;
        }
        
        .navbar-logo {
            height: 28px;
        }
        
        .user-dropdown-btn {
            padding: 4px 8px;
        }
        
        .user-avatar {
            width: 28px;
            height: 28px;
            font-size: 12px;
        }
        
        .user-dropdown-menu {
            right: -12px;
            min-width: 240px;
        }
    }

    body.role-admin {
        --sidebar-bg: #F5EBFF;
        --sidebar-text: #334155;
        --primary: #4338CA;
        --on-primary: #FFFFFF;
        --page-bg: #F4F4FB;
        --card-bg: #FFFFFF;
        --border: #E4E4F0;
        --text: #1E1B4B;
        --tint-indigo: #EEF0FF;
        --tint-blue: #E6F3FF;
        --tint-purple: #F5EBFF;
        --tint-amber: #FFF1DC;
        --primary-text: var(--text);
        --secondary-text: var(--sidebar-text);
        --border-color: var(--border);
        --accent-color: var(--primary);
        --accent-light: var(--tint-indigo);
        --accent-dark: var(--primary);
        --header-bg: var(--sidebar-bg);
        --header-border: var(--border);
        --brand-text: var(--text);
        --nav-link: var(--sidebar-text);
        --nav-hover: var(--primary);
        font-size: 15px;
    }

    body.role-admin .navbar {
        width: calc(100% - 264px);
        height: 64px;
        margin-left: 264px;
        padding: 0 24px;
        background: var(--sidebar-bg);
        border-bottom-color: var(--border);
        box-shadow: none;
    }

    body.role-admin .navbar-container {
        max-width: none;
        margin: 0;
    }

    body.role-admin .navbar-brand-text { color: var(--text); }
    body.role-admin .navbar-nav {
        position: fixed;
        top: 0;
        bottom: 0;
        left: 0;
        z-index: 1100;
        display: flex;
        width: 264px;
        height: 100vh;
        flex: none;
        flex-direction: column;
        align-items: stretch;
        justify-content: flex-start;
        gap: 8px;
        overflow-x: hidden;
        overflow-y: auto;
        padding: 24px 16px 16px;
        background: var(--sidebar-bg);
        border-right: 1px solid var(--border);
        box-shadow: none;
    }

    body.role-admin .navbar-nav > li { width: 100%; flex: 0 0 auto; }
    body.role-admin .nav-link {
        min-height: 40px;
        justify-content: flex-start;
        padding: 8px 12px;
        color: var(--sidebar-text);
        font-size: 14px;
        white-space: normal;
        border-radius: 8px;
    }
    body.role-admin .navbar-nav .nav-link:hover { background: var(--page-bg); color: var(--primary); }
    body.role-admin .navbar-nav .nav-link.active {
        background: var(--primary);
        color: var(--on-primary);
        border-left: 3px solid var(--primary);
        font-weight: 600;
    }
    body.role-admin .navbar-nav .nav-icon { width: 18px; height: 18px; }
    body.role-admin .nav-icon svg { width: 100%; height: 100%; }
    body.role-admin .nav-badge {
        color: var(--text);
        background: var(--tint-amber);
        border: 1px solid var(--border);
    }

    body.role-admin .admin-nav-group { position: static; }
    body.role-admin .admin-nav-heading {
        width: 100%;
        min-height: 40px;
        gap: 8px;
        padding: 8px;
        color: var(--sidebar-text);
        background: transparent;
        border: 0;
        cursor: pointer;
        font: inherit;
        font-size: 14px;
        font-weight: 600;
        text-align: left;
    }
    body.role-admin .admin-nav-heading:hover,
    body.role-admin .admin-nav-heading[aria-expanded="true"] {
        color: var(--primary);
        background: var(--page-bg);
    }
    body.role-admin .admin-nav-heading-label { flex: 1; }
    body.role-admin .admin-nav-arrow {
        width: 8px;
        height: 8px;
        flex: 0 0 8px;
        border-right: 1.5px solid currentColor;
        border-bottom: 1.5px solid currentColor;
        transform: rotate(45deg);
        transition: transform 0.15s ease;
    }
    body.role-admin .admin-nav-heading[aria-expanded="true"] .admin-nav-arrow {
        transform: rotate(225deg);
    }
    body.role-admin .admin-nav-links {
        display: flex;
        flex-direction: column;
        gap: 4px;
        margin: 0;
        padding: 4px 0 0;
        list-style: none;
    }
    body.role-admin .admin-nav-links[hidden] { display: none; }
    body.role-admin .admin-nav-link-item { list-style: none; }
    body.role-admin .admin-nav-links .nav-link {
        min-height: 40px;
        padding: 8px 8px 8px 32px;
        border-left: 3px solid transparent;
        font-weight: 400;
    }
    body.role-admin .admin-nav-links .nav-link.active { border-left-color: var(--primary); }
    body.role-admin .admin-nav-single { list-style: none; }
    body.role-admin .admin-nav-settings {
        margin-top: auto;
        padding-top: 16px;
        border-top: 1px solid var(--border);
    }

    body.role-admin .admin-menu-search { padding: 8px 0; }
    body.role-admin .admin-sidebar-nav .sr-only {
        position: absolute;
        width: 1px;
        height: 1px;
        padding: 0;
        margin: -1px;
        overflow: hidden;
        clip: rect(0, 0, 0, 0);
        white-space: nowrap;
        border: 0;
    }
    body.role-admin .admin-menu-no-results {
        padding: 8px 12px;
        color: var(--sidebar-text);
        font-size: 14px;
    }
    body.role-admin .admin-menu-search input {
        width: 100%;
        min-height: 40px;
        padding: 8px 12px;
        color: var(--text);
        background: var(--card-bg);
        border: 1px solid var(--border);
        border-radius: 8px;
        font: inherit;
    }
    body.role-admin .admin-menu-search input::placeholder { color: var(--sidebar-text); opacity: 1; }
    body.role-admin .navbar a:focus-visible,
    body.role-admin .navbar button:focus-visible,
    body.role-admin .admin-menu-search input:focus-visible {
        outline: 3px solid var(--primary);
        outline-offset: 2px;
    }
    body.role-admin .btn-primary,
    body.role-admin .btn-primary:hover { color: var(--on-primary); }
    body.role-admin .alert-warning {
        background: var(--tint-amber);
        border-left-color: var(--primary);
        color: var(--text);
    }
    body.role-admin .badge-warning,
    body.role-admin .nav-badge {
        background: var(--tint-amber);
        border-color: var(--border);
        color: var(--text);
    }
    body.role-admin .badge-secondary {
        background: var(--page-bg);
        color: var(--text);
    }
    body.role-admin .sidebar-badge {
        background: var(--tint-blue);
        color: var(--text);
    }
    body.role-admin .page-wrapper :focus-visible {
        outline: 3px solid var(--primary);
        outline-offset: 2px;
    }
    body.role-admin .navbar-right { margin-left: auto; gap: 16px; }
    body.role-admin .navbar-toggle { display: none; }
    body.role-admin .page-wrapper { margin-left: 264px; }
    body.role-admin .site-footer { margin-left: 264px; }

    @media (max-width: 768px) {
        body.role-admin .navbar {
            width: 100%;
            margin-left: 0;
        }
        body.role-admin .navbar-toggle {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 40px;
            min-height: 40px;
            color: var(--sidebar-text);
            border: 1px solid var(--border);
            border-radius: 8px;
        }
        body.role-admin .navbar-nav {
            top: 64px;
            bottom: 0;
            height: auto;
            max-height: calc(100vh - 64px);
            visibility: hidden;
            transform: translateX(-100%);
            transition: transform 0.2s ease, visibility 0.2s ease;
        }
        body.role-admin .navbar-nav.show {
            visibility: visible;
            transform: translateX(0);
        }
        body.role-admin .page-wrapper,
        body.role-admin .site-footer { margin-left: 0; }
    }

    @media (max-width: 480px) {
        body.role-admin .navbar { height: 60px; }
        body.role-admin .navbar-nav {
            top: 60px;
            max-height: calc(100vh - 60px);
        }
    }

</style>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const navbarToggle = document.getElementById('navbarToggle');
    const navbarNav = document.getElementById('navbarNav');
    const isAdminSidebar = navbarNav && navbarNav.classList.contains('admin-sidebar-nav');
    const setNavbarOpen = function(isOpen) {
        if (navbarNav) {
            navbarNav.classList.toggle('show', isOpen);
            if (isAdminSidebar) {
                navbarNav.setAttribute('aria-hidden', String(window.innerWidth <= 768 && !isOpen));
            }
        }
        if (navbarToggle) navbarToggle.setAttribute('aria-expanded', String(isOpen));
    };

    if (navbarNav) setNavbarOpen(false);
    
    if (navbarToggle && navbarNav) {
        navbarToggle.addEventListener('click', function(e) {
            e.stopPropagation();
            setNavbarOpen(!navbarNav.classList.contains('show'));
        });
        
        document.addEventListener('click', function(e) {
            if (!navbarToggle.contains(e.target) && !navbarNav.contains(e.target)) {
                setNavbarOpen(false);
            }
        });

        navbarNav.querySelectorAll('a:not(.dropdown-toggle)').forEach(function(link) {
            link.addEventListener('click', function() {
                setNavbarOpen(false);
            });
        });
        
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                setNavbarOpen(false);
                if (isAdminSidebar && window.innerWidth <= 768) navbarToggle.focus();
            }
        });
        
        window.addEventListener('resize', function() {
            if (window.innerWidth > 768) {
                setNavbarOpen(false);
            }
        });
    }

    if (isAdminSidebar) {
        const storageKey = 'imsAdminSidebarGroups:v1';
        const groupState = {};
        const navGroups = navbarNav.querySelectorAll('[data-admin-nav-group]');

        try {
            const storedState = window.localStorage.getItem(storageKey);
            if (storedState) {
                const parsedState = JSON.parse(storedState);
                if (parsedState && typeof parsedState === 'object' && !Array.isArray(parsedState)) {
                    Object.keys(parsedState).forEach(function(key) {
                        if (typeof parsedState[key] === 'boolean') groupState[key] = parsedState[key];
                    });
                }
            }
        } catch (error) {
            console.warn('Could not read the saved admin menu state.', error);
        }

        const persistGroupState = function() {
            try {
                window.localStorage.setItem(storageKey, JSON.stringify(groupState));
            } catch (error) {
                console.warn('Could not save the admin menu state.', error);
            }
        };

        const setGroupOpen = function(group, isOpen) {
            const toggle = group.querySelector('.admin-nav-heading');
            const links = group.querySelector('.admin-nav-links');
            toggle.setAttribute('aria-expanded', String(isOpen));
            links.hidden = !isOpen;
        };

        navGroups.forEach(function(group) {
            const toggle = group.querySelector('.admin-nav-heading');
            const groupKey = group.getAttribute('data-group-key');
            const defaultOpen = toggle.getAttribute('aria-expanded') === 'true';
            const initialOpen = typeof groupState[groupKey] === 'boolean'
                ? groupState[groupKey]
                : defaultOpen;
            groupState[groupKey] = initialOpen;
            setGroupOpen(group, initialOpen);

            toggle.addEventListener('click', function() {
                const isOpen = toggle.getAttribute('aria-expanded') !== 'true';
                groupState[groupKey] = isOpen;
                setGroupOpen(group, isOpen);
                persistGroupState();
            });
        });

        const menuSearch = document.getElementById('adminMenuSearch');
        const searchStatus = document.getElementById('adminMenuSearchStatus');
        const noSearchResults = document.getElementById('adminMenuNoResults');

        const filterMenu = function() {
            const query = menuSearch.value.trim().toLowerCase();
            let visibleResultCount = 0;

            navbarNav.querySelectorAll('[data-admin-nav-single]').forEach(function(item) {
                const matches = !query || item.textContent.toLowerCase().indexOf(query) !== -1;
                item.hidden = !matches;
                if (query && matches) visibleResultCount++;
            });

            navGroups.forEach(function(group) {
                const heading = group.querySelector('.admin-nav-heading-label');
                const headingMatches = query && heading.textContent.toLowerCase().indexOf(query) !== -1;
                const links = group.querySelectorAll('.admin-nav-link-item');
                let matchingLinkCount = 0;

                links.forEach(function(item) {
                    const matches = !query || headingMatches || item.textContent.toLowerCase().indexOf(query) !== -1;
                    item.hidden = !matches;
                    if (query && matches) matchingLinkCount++;
                });

                const groupMatches = !query || headingMatches || matchingLinkCount > 0;
                group.hidden = !groupMatches;

                if (query) {
                    visibleResultCount += matchingLinkCount;
                    if (headingMatches && matchingLinkCount === 0) visibleResultCount++;
                    setGroupOpen(group, groupMatches);
                } else {
                    setGroupOpen(group, groupState[group.getAttribute('data-group-key')]);
                }
            });

            noSearchResults.hidden = !query || visibleResultCount > 0;
            searchStatus.textContent = query
                ? (visibleResultCount > 0 ? visibleResultCount + ' matching menu items.' : 'No matching menu items.')
                : '';
        };

        menuSearch.addEventListener('input', filterMenu);
    }
    
    const dropdownToggles = document.querySelectorAll('.dropdown-toggle');
    dropdownToggles.forEach(function(toggle) {
        const targetId = toggle.getAttribute('data-dropdown');
        const menu = document.getElementById(targetId);
        toggle.setAttribute('aria-controls', targetId);
        toggle.setAttribute('aria-expanded', 'false');
        if (menu) menu.setAttribute('aria-hidden', 'true');

        toggle.addEventListener('click', function(e) {
            e.preventDefault();
            e.stopPropagation();
            
            const targetMenu = document.getElementById(this.getAttribute('data-dropdown'));
            
            document.querySelectorAll('.dropdown-menu').forEach(function(menu) {
                if (menu !== targetMenu) {
                    menu.classList.remove('show');
                    menu.setAttribute('aria-hidden', 'true');
                    const menuToggle = document.querySelector('[data-dropdown="' + menu.id + '"]');
                    if (menuToggle) menuToggle.setAttribute('aria-expanded', 'false');
                }
            });
            
            if (targetMenu) {
                const isOpen = !targetMenu.classList.contains('show');
                targetMenu.classList.toggle('show', isOpen);
                targetMenu.setAttribute('aria-hidden', String(!isOpen));
                this.setAttribute('aria-expanded', String(isOpen));
            }
        });
    });

    const userBtn = document.getElementById('userDropdownBtn');
    const userMenu = document.getElementById('userDropdownMenu');
    
    if (userBtn && userMenu) {
        userMenu.setAttribute('aria-hidden', 'true');
        userBtn.addEventListener('click', function(e) {
            e.stopPropagation();
            
            document.querySelectorAll('.dropdown-menu').forEach(function(menu) {
                menu.classList.remove('show');
                menu.setAttribute('aria-hidden', 'true');
                const menuToggle = document.querySelector('[data-dropdown="' + menu.id + '"]');
                if (menuToggle) menuToggle.setAttribute('aria-expanded', 'false');
            });
            
            const isOpen = !userMenu.classList.contains('show');
            userMenu.classList.toggle('show', isOpen);
            userMenu.setAttribute('aria-hidden', String(!isOpen));
            userBtn.setAttribute('aria-expanded', String(isOpen));
        });
    }

    document.addEventListener('click', function() {
        document.querySelectorAll('.dropdown-menu, .user-dropdown-menu').forEach(function(menu) {
            menu.classList.remove('show');
            menu.setAttribute('aria-hidden', 'true');
        });
        dropdownToggles.forEach(function(toggle) {
            toggle.setAttribute('aria-expanded', 'false');
        });
        if (userBtn) userBtn.setAttribute('aria-expanded', 'false');
    });

    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape') {
            document.querySelectorAll('.dropdown-menu, .user-dropdown-menu').forEach(function(menu) {
                menu.classList.remove('show');
                menu.setAttribute('aria-hidden', 'true');
            });
            dropdownToggles.forEach(function(toggle) {
                toggle.setAttribute('aria-expanded', 'false');
            });
            if (userBtn) userBtn.setAttribute('aria-expanded', 'false');
        }
    });
});
</script>