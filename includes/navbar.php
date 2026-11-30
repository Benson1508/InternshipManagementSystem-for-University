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
        $employer = dbFetchOne(
            "SELECT contact_name FROM employers WHERE user_id = ?",
            [$_SESSION['user_id']]
        );
        $displayName = $employer['contact_name'] ?? 'Employer';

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
        'bookopen'  => '<path d="M12 6c-2-1.3-5-2-8-2v14c3 0 6 .7 8 2 2-1.3 5-2 8-2V4c-3 0-6 .7-8 2Z"/><path d="M12 6v14"/>',
        'key'       => '<circle cx="8" cy="15" r="4"/><path d="M10.5 12.5 20 3"/><path d="M17 6l3 3"/><path d="M14 9l2.5 2.5"/>',
        'logout'    => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><path d="M16 17l5-5-5-5"/><path d="M21 12H9"/>',
    ];
    $path = $paths[$name] ?? '';
    return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">' . $path . '</svg>';
}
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
        <ul class="navbar-nav" id="navbarNav">
            <?php if (isLoggedIn()): ?>
                <li class="nav-item">
                    <a href="<?php echo BASE_URL; ?>/<?php echo $_SESSION['role']; ?>/dashboard.php" 
                       class="nav-link <?php echo ($currentDir === $_SESSION['role'] && $currentPage === 'dashboard.php') ? 'active' : ''; ?>">
                        <span class="nav-icon"><?php echo navIcon('dashboard'); ?></span>
                        Dashboard
                    </a>
                </li>
                
                <?php if (isAdmin()): ?>
                    <li class="nav-item dropdown">
                        <a href="#" class="nav-link dropdown-toggle" data-dropdown="adminMenu">
                            <span class="nav-icon"><?php echo navIcon('users'); ?></span>
                            Users
                            <span class="dropdown-arrow">▼</span>
                        </a>
                        <ul class="dropdown-menu" id="adminMenu">
                            <li><a href="<?php echo BASE_URL; ?>/admin/users/list_users.php"><?php echo isMainAdmin() ? 'All Users' : 'Faculty Users'; ?></a></li>
                            <li><a href="<?php echo BASE_URL; ?>/admin/users/add_user.php">Add User</a></li>
                            <li><a href="<?php echo BASE_URL; ?>/admin/students/list_students.php">Students</a></li>
                            <li><a href="<?php echo BASE_URL; ?>/admin/students/bulk_upload.php">Bulk Upload Students</a></li>
                            <?php if (($_SESSION['role'] ?? '') === 'supervisor'): ?>
                            <li><a href="<?php echo BASE_URL; ?>/supervisor/dashboard.php">My Supervision Work</a></li>
                            <?php endif; ?>
                            <?php if (isMainAdmin()): ?>
                            <li><a href="<?php echo BASE_URL; ?>/admin/employers/list_employers.php">Employers</a></li>
                            <li><a href="<?php echo BASE_URL; ?>/admin/supervisors/list_supervisors.php">University Supervisors</a></li>
                            <li><a href="<?php echo BASE_URL; ?>/admin/supervisors/add_supervisor.php">Add Supervisor</a></li>
                            <li><a href="<?php echo BASE_URL; ?>/admin/supervisors/bulk_upload.php">Bulk Upload Supervisors</a></li>
                            <?php endif; ?>
                        </ul>
                    </li>
                    
                    <?php
                    $actionPages = [
                        'logbook_template.php',
                        'start_pending.php',
                        'schedule_period.php',
                        'communications.php',
                        'auto_assign_supervisors.php',
                        'extend_period.php',
                        'participant_access.php',
                        'list_faculties.php',
                        'add_faculty.php',
                        'edit_faculty.php',
                        'add_employer.php',
                    ];
                    $actionsActive = in_array($currentPage, $actionPages, true);
                    ?>
                    <li class="nav-item dropdown">
                        <a href="#" class="nav-link dropdown-toggle <?php echo $actionsActive ? 'active' : ''; ?>"
                           data-dropdown="actionsMenu">
                            <span class="nav-icon"><?php echo navIcon('edit'); ?></span>
                            Actions
                            <span class="dropdown-arrow">▼</span>
                        </a>
                        <ul class="dropdown-menu" id="actionsMenu">
                            <?php if (isMainAdmin()): ?>
                            <li><a href="<?php echo BASE_URL; ?>/admin/faculties/list_faculties.php">Faculties</a></li>
                            <li><a href="<?php echo BASE_URL; ?>/admin/employers/add_employer.php?partner=1">Add Partner Company</a></li>
                            <?php endif; ?>
                            <?php if (isFacultyAdmin()): ?>
                            <li><a href="<?php echo BASE_URL; ?>/admin/logbook_template.php">Faculty Logbook Format</a></li>
                            <?php endif; ?>
                            <li><a href="<?php echo BASE_URL; ?>/admin/internships/schedule_period.php">Schedule Internship Period</a></li>
                            <li><a href="<?php echo BASE_URL; ?>/admin/internships/start_pending.php">Start Internship</a></li>
                            <li><a href="<?php echo BASE_URL; ?>/admin/communications.php">Communications</a></li>
                            <?php if (isMainAdmin()): ?>
                            <li><a href="<?php echo BASE_URL; ?>/admin/supervisors/auto_assign_supervisors.php">Assign Supervisors Automatically</a></li>
                            <li><a href="<?php echo BASE_URL; ?>/admin/supervisors/extend_period.php">Extend Supervision Period</a></li>
                            <li><a href="<?php echo BASE_URL; ?>/admin/participant_access.php">Post-Internship Access</a></li>
                            <?php endif; ?>
                        </ul>
                    </li>

                    <li class="nav-item dropdown">
                        <a href="#" class="nav-link dropdown-toggle" data-dropdown="internshipMenu">
                            <span class="nav-icon"><?php echo navIcon('briefcase'); ?></span>
                            Internships
                            <span class="dropdown-arrow">▼</span>
                        </a>
                        <ul class="dropdown-menu" id="internshipMenu">
                            <li><a href="<?php echo BASE_URL; ?>/admin/internships/list_internships.php">All Internships</a></li>
                            <?php if (isMainAdmin()): ?>
                            <li><a href="<?php echo BASE_URL; ?>/admin/opportunities/list_opportunities.php">Opportunities</a></li>
                            <?php endif; ?>
                        </ul>
                    </li>
                    
                    <li class="nav-item dropdown">
                        <a href="#" class="nav-link dropdown-toggle <?php echo ($currentDir === 'placements') ? 'active' : ''; ?>"
                           data-dropdown="placementMenu">
                            <span class="nav-icon"><?php echo navIcon('clipboard'); ?></span>
                            Placements
                            <?php if ($pendingPlacementsCount > 0): ?>
                                <span class="nav-badge"><?php echo $pendingPlacementsCount; ?></span>
                            <?php endif; ?>
                            <span class="dropdown-arrow">▼</span>
                        </a>
                        <ul class="dropdown-menu" id="placementMenu">
                            <li>
                                <a href="<?php echo BASE_URL; ?>/admin/placements/list_placements.php">
                                    All Placements
                                    <?php if ($pendingPlacementsCount > 0): ?>
                                        <span class="badge badge-warning"><?php echo $pendingPlacementsCount; ?></span>
                                    <?php endif; ?>
                                </a>
                            </li>
                            <li>
                                <a href="<?php echo BASE_URL; ?>/admin/placements/list_placements.php?status=pending">
                                    Pending Review
                                    <?php if ($pendingPlacementsCount > 0): ?>
                                        <span class="badge badge-warning"><?php echo $pendingPlacementsCount; ?></span>
                                    <?php endif; ?>
                                </a>
                            </li>
                            <li><a href="<?php echo BASE_URL; ?>/admin/placements/list_placements.php?status=approved">Approved</a></li>
                            <li><a href="<?php echo BASE_URL; ?>/admin/placements/list_placements.php?status=rejected">Rejected</a></li>
                        </ul>
                    </li>
                    
                    <li class="nav-item dropdown">
                        <a href="#"
                           class="nav-link dropdown-toggle <?php echo ($currentDir === 'evaluations') ? 'active' : ''; ?>"
                           data-dropdown="reviewMenu">
                            <span class="nav-icon"><?php echo navIcon('edit'); ?></span>
                            Evaluations
                            <span class="dropdown-arrow">▼</span>
                        </a>
                        <ul class="dropdown-menu" id="reviewMenu">
                            <li>
                                <a href="<?php echo BASE_URL; ?>/admin/evaluations/university_supervisor_evaluations.php">
                                    Lecturer Evaluations
                                </a>
                            </li>
                            <li>
                                <a href="<?php echo BASE_URL; ?>/admin/evaluations/list_evaluations.php">
                                    Employer Evaluations
                                </a>
                            </li>
                            <li>
                                <a href="<?php echo BASE_URL; ?>/admin/evaluations/marks_register.php">
                                    Combined Marks Register
                                </a>
                            </li>
                        </ul>
                    </li>

                    <li class="nav-item">
                        <a href="<?php echo BASE_URL; ?>/admin/reports/list_reports.php"
                           class="nav-link <?php echo ($currentDir === 'reports') ? 'active' : ''; ?>">
                            <span class="nav-icon"><?php echo navIcon('file'); ?></span>
                            Reports
                        </a>
                    </li>
                    
                    <li class="nav-item">
                        <a href="<?php echo BASE_URL; ?>/admin/analytics.php" 
                           class="nav-link <?php echo ($currentDir === 'admin' && $currentPage === 'analytics.php') ? 'active' : ''; ?>">
                            <span class="nav-icon"><?php echo navIcon('chart'); ?></span>
                            Analytics
                        </a>
                    </li>
                    
                    <?php if (isMainAdmin()): ?>
                    <li class="nav-item">
                        <a href="<?php echo BASE_URL; ?>/admin/settings/site_settings.php" 
                           class="nav-link <?php echo ($currentDir === 'settings' && $currentPage === 'site_settings.php') ? 'active' : ''; ?>">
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
</style>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const navbarToggle = document.getElementById('navbarToggle');
    const navbarNav = document.getElementById('navbarNav');
    const setNavbarOpen = function(isOpen) {
        navbarNav.classList.toggle('show', isOpen);
        navbarToggle.setAttribute('aria-expanded', String(isOpen));
    };
    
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
            }
        });
        
        window.addEventListener('resize', function() {
            if (window.innerWidth > 768) {
                setNavbarOpen(false);
            }
        });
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