<?php
// includes/sidebar.php - Sidebar navigation for logged-in users
// This is loaded by header.php and should not be included directly

// Prevent direct access
if (!defined('BASE_PATH')) {
    require_once dirname(__DIR__) . '/config/config.php';
}

// Only show sidebar if user is logged in
if (!isLoggedIn()) {
    return;
}

$role = $_SESSION['role'] ?? '';
$currentPage = basename($_SERVER['PHP_SELF']);
$currentDir = basename(dirname($_SERVER['PHP_SELF']));

// Get unread notification count
$unreadCount = getUnreadNotificationCount($_SESSION['user_id']);

// Get pending counts for admin
$pendingEvals = 0;
$pendingReports = 0;
if (isAdmin()) {
    $facultyScope = getFacultyScope();
    if ($facultyScope !== null) {
        $pendingEvals = dbFetchValue(
            "SELECT COUNT(*) FROM evaluations e
             JOIN students s ON s.student_id = e.student_id
             WHERE e.status = 'pending' AND s.faculty_id = ?",
            [$facultyScope]
        );
        $pendingReports = dbFetchValue(
            "SELECT COUNT(*) FROM internship_reports r
             JOIN students s ON s.student_id = r.student_id
             WHERE r.status = 'submitted' AND s.faculty_id = ?",
            [$facultyScope]
        );
    } else {
        $pendingEvals = dbCount('evaluations', 'status = "pending"');
        $pendingReports = dbCount('internship_reports', 'status = "submitted"');
    }
}

// Helper function to check if sidebar item is active
function isSidebarActive($page, $dir = null) {
    global $currentPage, $currentDir;
    if ($dir && $currentDir !== $dir) return false;
    if ($currentPage === $page) return true;
    return false;
}
?>

<!-- ============================================ -->
<!-- SIDEBAR -->
<!-- ============================================ -->
<aside class="sidebar" role="navigation" aria-label="Sidebar navigation">
    <nav class="sidebar-nav">
        
        <!-- ========================================== -->
        <!-- DASHBOARD - Common to all roles -->
        <!-- ========================================== -->
        <div class="sidebar-section">
            <a href="<?php echo BASE_URL; ?>/public/<?php echo $role; ?>/dashboard.php" 
               class="sidebar-link <?php echo isSidebarActive('dashboard.php') ? 'active' : ''; ?>">
                <span class="sidebar-icon"></span>
                <span class="sidebar-label">Dashboard</span>
            </a>
        </div>

        <!-- ========================================== -->
        <!-- ADMIN SIDEBAR -->
        <!-- ========================================== -->
        <?php if (isAdmin()): ?>
        
        <div class="sidebar-divider"></div>
        <div class="sidebar-section-title">Management</div>

        <?php $unreadContactCount = (int)(dbFetchValue('SELECT COUNT(*) FROM contact_messages WHERE is_read = 0') ?: 0); ?>
        <div class="sidebar-section">
            <a href="<?php echo BASE_URL; ?>/admin/contact_messages.php"
               class="sidebar-link <?php echo isSidebarActive('contact_messages.php', 'admin') ? 'active' : ''; ?>">
                <span class="sidebar-icon"></span>
                <span class="sidebar-label">Contact Us Inbox</span>
                <?php if ($unreadContactCount > 0): ?>
                    <span class="sidebar-badge warning"><?php echo number_format($unreadContactCount); ?></span>
                <?php endif; ?>
            </a>
        </div>
        
        <!-- Users -->
        <div class="sidebar-group <?php echo ($currentDir === 'users' || $currentDir === 'supervisors' || $currentPage === 'list_students.php' || $currentPage === 'list_employers.php') ? 'open' : ''; ?>">
            <a href="#" class="sidebar-link sidebar-toggle" data-target="usersMenu">
                <span class="sidebar-icon"></span>
                <span class="sidebar-label">Users</span>
                <span class="sidebar-arrow">▼</span>
            </a>
            <ul class="sidebar-submenu" id="usersMenu">
                <li>
                    <a href="<?php echo BASE_URL; ?>/public/admin/users/list_users.php" 
                       class="sidebar-sublink <?php echo isSidebarActive('list_users.php', 'users') ? 'active' : ''; ?>">
                        All Users
                    </a>
                </li>
                <li>
                    <a href="<?php echo BASE_URL; ?>/public/admin/users/add_user.php" 
                       class="sidebar-sublink <?php echo isSidebarActive('add_user.php', 'users') ? 'active' : ''; ?>">
                         Add User
                    </a>
                </li>
                <li>
                    <a href="<?php echo BASE_URL; ?>/public/admin/students/list_students.php" 
                       class="sidebar-sublink <?php echo isSidebarActive('list_students.php', 'students') ? 'active' : ''; ?>">
                        Students
                    </a>
                </li>
                <li>
                    <a href="<?php echo BASE_URL; ?>/public/admin/students/bulk_upload.php"
                       class="sidebar-sublink <?php echo isSidebarActive('bulk_upload.php', 'students') ? 'active' : ''; ?>">
                        Bulk Upload Students
                    </a>
                </li>
                <?php if (isMainAdmin()): ?>
                <li>
                    <a href="<?php echo BASE_URL; ?>/public/admin/supervisors/list_supervisors.php"
                       class="sidebar-sublink <?php echo isSidebarActive('list_supervisors.php', 'supervisors') ? 'active' : ''; ?>">
                        University Supervisors &amp; Faculty Admin Access
                    </a>
                </li>
                <li>
                    <a href="<?php echo BASE_URL; ?>/public/admin/employers/list_employers.php" 
                       class="sidebar-sublink <?php echo isSidebarActive('list_employers.php', 'employers') ? 'active' : ''; ?>">
                        Employers
                    </a>
                </li>
                <li>
                    <a href="<?php echo BASE_URL; ?>/public/admin/faculties/list_faculties.php" 
                       class="sidebar-sublink <?php echo isSidebarActive('list_faculties.php', 'faculties') ? 'active' : ''; ?>">
                        Faculties
                    </a>
                </li>
                <?php endif; ?>
            </ul>
        </div>
        <?php if (($_SESSION['role'] ?? '') === 'supervisor'): ?>
        <div class="sidebar-section">
            <a href="<?php echo BASE_URL; ?>/public/supervisor/dashboard.php"
               class="sidebar-link <?php echo isSidebarActive('dashboard.php', 'supervisor') ? 'active' : ''; ?>">
                <span class="sidebar-icon"></span>
                <span class="sidebar-label">My Supervision Work</span>
            </a>
        </div>
        <?php endif; ?>
        
        <!-- Internships -->
        <div class="sidebar-group <?php echo ($currentDir === 'internships' || $currentDir === 'opportunities') ? 'open' : ''; ?>">
            <a href="#" class="sidebar-link sidebar-toggle" data-target="internshipsMenu">
                <span class="sidebar-icon"></span>
                <span class="sidebar-label">Internships</span>
                <span class="sidebar-arrow">▼</span>
            </a>
            <ul class="sidebar-submenu" id="internshipsMenu">
                <li>
                    <a href="<?php echo BASE_URL; ?>/public/admin/internships/list_internships.php" 
                       class="sidebar-sublink <?php echo isSidebarActive('list_internships.php', 'internships') ? 'active' : ''; ?>">
                        All Internships
                    </a>
                </li>
                <li>
                    <a href="<?php echo BASE_URL; ?>/public/admin/internships/assign_internship.php" 
                       class="sidebar-sublink <?php echo isSidebarActive('assign_internship.php', 'internships') ? 'active' : ''; ?>">
                         Assign Internship
                    </a>
                </li>
                <li>
                    <a href="<?php echo BASE_URL; ?>/public/admin/internships/bulk_assign.php"
                       class="sidebar-sublink <?php echo isSidebarActive('bulk_assign.php', 'internships') ? 'active' : ''; ?>">
                        Bulk Enroll Students
                    </a>
                </li>
                <?php if (isMainAdmin()): ?>
                <li>
                    <a href="<?php echo BASE_URL; ?>/public/admin/opportunities/list_opportunities.php" 
                       class="sidebar-sublink <?php echo isSidebarActive('list_opportunities.php', 'opportunities') ? 'active' : ''; ?>">
                        Opportunities
                    </a>
                </li>
                <li>
                    <a href="<?php echo BASE_URL; ?>/public/admin/opportunities/add_opportunity.php" 
                       class="sidebar-sublink <?php echo isSidebarActive('add_opportunity.php', 'opportunities') ? 'active' : ''; ?>">
                         Post Opportunity
                    </a>
                </li>
                <?php endif; ?>
            </ul>
        </div>

        <div class="sidebar-section">
            <a href="<?php echo BASE_URL; ?>/public/admin/placements/list_placements.php"
               class="sidebar-link <?php echo isSidebarActive('list_placements.php', 'placements') ? 'active' : ''; ?>">
                <span class="sidebar-icon"></span>
                <span class="sidebar-label">Placements</span>
            </a>
        </div>
        
        <!-- Reviews -->
        <div class="sidebar-group <?php echo ($currentDir === 'evaluations' || $currentDir === 'reports') ? 'open' : ''; ?>">
            <a href="#" class="sidebar-link sidebar-toggle" data-target="reviewsMenu">
                <span class="sidebar-icon"></span>
                <span class="sidebar-label">Reviews</span>
                <?php if ($pendingEvals > 0 || $pendingReports > 0): ?>
                    <span class="sidebar-badge warning"><?php echo $pendingEvals + $pendingReports; ?></span>
                <?php endif; ?>
                <span class="sidebar-arrow">▼</span>
            </a>
            <ul class="sidebar-submenu" id="reviewsMenu">
                <li>
                    <a href="<?php echo BASE_URL; ?>/public/admin/evaluations/list_evaluations.php" 
                       class="sidebar-sublink <?php echo isSidebarActive('list_evaluations.php', 'evaluations') ? 'active' : ''; ?>">
                        Evaluations
                        <?php if ($pendingEvals > 0): ?>
                            <span class="sidebar-badge warning"><?php echo $pendingEvals; ?></span>
                        <?php endif; ?>
                    </a>
                </li>
                <li>
                    <a href="<?php echo BASE_URL; ?>/public/admin/reports/list_reports.php" 
                       class="sidebar-sublink <?php echo isSidebarActive('list_reports.php', 'reports') ? 'active' : ''; ?>">
                        Reports
                        <?php if ($pendingReports > 0): ?>
                            <span class="sidebar-badge warning"><?php echo $pendingReports; ?></span>
                        <?php endif; ?>
                    </a>
                </li>
            </ul>
        </div>
        
        <!-- Analytics -->
        <div class="sidebar-section">
            <a href="<?php echo BASE_URL; ?>/public/admin/analytics.php" 
               class="sidebar-link <?php echo isSidebarActive('analytics.php') ? 'active' : ''; ?>">
                <span class="sidebar-icon"></span>
                <span class="sidebar-label">Analytics</span>
            </a>
        </div>
        
        <!-- Settings (Main Admin Only) -->
        <?php if (isMainAdmin()): ?>
            <div class="sidebar-divider"></div>
            <div class="sidebar-section-title">System</div>
            
            <div class="sidebar-section">
                <a href="<?php echo BASE_URL; ?>/public/admin/settings/site_settings.php" 
                   class="sidebar-link <?php echo isSidebarActive('site_settings.php', 'settings') ? 'active' : ''; ?>">
                    <span class="sidebar-icon"></span>
                    <span class="sidebar-label">Site Settings</span>
                </a>
            </div>
            
            <div class="sidebar-section">
                <a href="<?php echo BASE_URL; ?>/public/admin/audit_logs.php" 
                   class="sidebar-link <?php echo isSidebarActive('audit_logs.php') ? 'active' : ''; ?>">
                    <span class="sidebar-icon"></span>
                    <span class="sidebar-label">Audit Logs</span>
                </a>
            </div>
        <?php endif; ?>

        <!-- ========================================== -->
        <!-- EMPLOYER SIDEBAR -->
        <!-- ========================================== -->
        <?php elseif ($role === 'employer'): ?>
        
        <div class="sidebar-divider"></div>
        <div class="sidebar-section-title">My Dashboard</div>
        
        <div class="sidebar-section">
            <a href="<?php echo BASE_URL; ?>/employer/my_students.php" 
               class="sidebar-link <?php echo isSidebarActive('my_students.php') ? 'active' : ''; ?>">
                <span class="sidebar-icon">‍</span>
                <span class="sidebar-label">My Students</span>
                <?php 
                $employerId = dbFetchValue("SELECT employer_id FROM employers WHERE user_id = ?", [$_SESSION['user_id']]);
                if ($employerId) {
                    $studentCount = dbCount('internships', 'employer_id = ? AND status != "completed" AND is_deleted = 0', [$employerId]);
                    if ($studentCount > 0) {
                        echo '<span class="sidebar-badge">' . $studentCount . '</span>';
                    }
                }
                ?>
            </a>
        </div>
        
        <div class="sidebar-section">
            <a href="<?php echo BASE_URL; ?>/employer/evaluate_student.php" 
               class="sidebar-link <?php echo isSidebarActive('evaluate_student.php') ? 'active' : ''; ?>">
                <span class="sidebar-icon"></span>
                <span class="sidebar-label">Evaluate Student</span>
            </a>
        </div>
        
        <div class="sidebar-section">
            <a href="<?php echo BASE_URL; ?>/employer/evaluation_history.php" 
               class="sidebar-link <?php echo isSidebarActive('evaluation_history.php') ? 'active' : ''; ?>">
                <span class="sidebar-icon"></span>
                <span class="sidebar-label">Evaluation History</span>
            </a>
        </div>

        <!-- ========================================== -->
        <!-- STUDENT SIDEBAR -->
        <!-- ========================================== -->
        <?php elseif ($role === 'student'): ?>
        
        <div class="sidebar-divider"></div>
        <div class="sidebar-section-title">My Account</div>
        
        <div class="sidebar-section">
            <a href="<?php echo BASE_URL; ?>/public/student/profile.php" 
               class="sidebar-link <?php echo isSidebarActive('profile.php') ? 'active' : ''; ?>">
                <span class="sidebar-icon"></span>
                <span class="sidebar-label">My Profile</span>
            </a>
        </div>
        
        <div class="sidebar-divider"></div>
        <div class="sidebar-section-title">Internships</div>
        
        <div class="sidebar-section">
            <a href="<?php echo BASE_URL; ?>/public/student/browse_opportunities.php" 
               class="sidebar-link <?php echo isSidebarActive('browse_opportunities.php') ? 'active' : ''; ?>">
                <span class="sidebar-icon"></span>
                <span class="sidebar-label">Opportunities</span>
                <?php 
                $openCount = dbCount(
                    'internship_opportunities',
                    'status = "open" AND (application_deadline IS NULL OR application_deadline >= CURDATE())'
                );
                if ($openCount > 0) {
                    echo '<span class="sidebar-badge success">' . $openCount . '</span>';
                }
                ?>
            </a>
        </div>
        
        <div class="sidebar-section">
            <a href="<?php echo BASE_URL; ?>/public/student/submit_report.php" 
               class="sidebar-link <?php echo isSidebarActive('submit_report.php') ? 'active' : ''; ?>">
                <span class="sidebar-icon"></span>
                <span class="sidebar-label">Submit Report</span>
            </a>
        </div>
        
        <div class="sidebar-section">
            <a href="<?php echo BASE_URL; ?>/public/student/my_reports.php" 
               class="sidebar-link <?php echo isSidebarActive('my_reports.php') ? 'active' : ''; ?>">
                <span class="sidebar-icon"></span>
                <span class="sidebar-label">My Reports</span>
            </a>
        </div>
        
        <div class="sidebar-section">
            <a href="<?php echo BASE_URL; ?>/public/student/my_evaluation.php" 
               class="sidebar-link <?php echo isSidebarActive('my_evaluation.php') ? 'active' : ''; ?>">
                <span class="sidebar-icon">⭐</span>
                <span class="sidebar-label">My Evaluation</span>
            </a>
        </div>
        
        <div class="sidebar-divider"></div>
        <div class="sidebar-section-title">Resources</div>
        
        <div class="sidebar-section">
            <a href="<?php echo BASE_URL; ?>/public/student/guidelines.php" 
               class="sidebar-link <?php echo isSidebarActive('guidelines.php') ? 'active' : ''; ?>">
                <span class="sidebar-icon"></span>
                <span class="sidebar-label">Guidelines</span>
            </a>
        </div>
        
        <?php endif; ?>
        
        <!-- ========================================== -->
        <!-- COMMON - Logout (visible in all roles) -->
        <!-- ========================================== -->
        <div class="sidebar-divider"></div>
        
        <div class="sidebar-section sidebar-bottom">
            <a href="<?php echo BASE_URL; ?>/auth/change_password.php" 
               class="sidebar-link <?php echo isSidebarActive('change_password.php', 'auth') ? 'active' : ''; ?>">
                <span class="sidebar-icon"></span>
                <span class="sidebar-label">Change Password</span>
            </a>
        </div>
        
        <div class="sidebar-section">
                <a href="<?php echo BASE_URL; ?>/auth/logout.php" 
               class="sidebar-link sidebar-logout">
                <span class="sidebar-icon"></span>
                <span class="sidebar-label">Logout</span>
            </a>
        </div>
        
    </nav>
</aside>

<!-- ============================================ -->
<!-- SIDEBAR STYLES -->
<!-- ============================================ -->
<style>
    /* ==========================================
       SIDEBAR
       ========================================== */
    .sidebar {
        width: 260px;
        background: var(--sidebar-bg, #F4F7FB);
        border-right: 1px solid var(--border-color, #E3E9F0);
        padding: 20px 0;
        flex-shrink: 0;
        overflow-y: auto;
        height: calc(100vh - 68px);
        position: sticky;
        top: 68px;
        transition: all 0.3s ease;
        z-index: 999;
    }
    
    .sidebar-nav {
        display: flex;
        flex-direction: column;
        gap: 2px;
        padding: 0 12px;
    }
    
    /* ==========================================
       SIDEBAR SECTIONS
       ========================================== */
    .sidebar-section {
        display: flex;
        flex-direction: column;
    }
    
    .sidebar-section-title {
        font-size: 11px;
        font-weight: 600;
        color: var(--secondary-text, #6B7789);
        text-transform: uppercase;
        letter-spacing: 0.5px;
        padding: 12px 12px 6px;
        margin-top: 4px;
    }
    
    .sidebar-divider {
        height: 1px;
        background: var(--border-color, #E3E9F0);
        margin: 8px 12px;
    }
    
    /* ==========================================
       SIDEBAR LINKS
       ========================================== */
    .sidebar-link {
        display: flex;
        align-items: center;
        gap: 12px;
        padding: 10px 14px;
        color: var(--secondary-text, #6B7789);
        text-decoration: none;
        border-radius: var(--radius-sm, 4px);
        transition: all 0.2s ease;
        font-size: 14px;
        font-weight: 500;
        cursor: pointer;
        border: none;
        background: none;
        width: 100%;
        text-align: left;
        position: relative;
    }
    
    .sidebar-link:hover {
        background: var(--accent-light, #E4ECF7);
        color: var(--accent-color, #3E6291);
    }
    
    .sidebar-link.active {
        background: var(--accent-light, #E4ECF7);
        color: var(--accent-color, #3E6291);
        font-weight: 600;
    }
    
    .sidebar-link.active::before {
        content: '';
        position: absolute;
        left: 0;
        top: 50%;
        transform: translateY(-50%);
        width: 3px;
        height: 24px;
        background: var(--accent-color, #3E6291);
        border-radius: 0 3px 3px 0;
    }
    
    .sidebar-icon {
        font-size: 18px;
        width: 24px;
        text-align: center;
        flex-shrink: 0;
    }
    
    .sidebar-label {
        flex: 1;
    }
    
    .sidebar-arrow {
        font-size: 10px;
        transition: transform 0.2s ease;
        margin-left: auto;
    }
    
    .sidebar-group.open .sidebar-arrow {
        transform: rotate(180deg);
    }
    
    /* ==========================================
       SIDEBAR BADGES
       ========================================== */
    .sidebar-badge {
        font-size: 10px;
        font-weight: 700;
        padding: 2px 8px;
        border-radius: 50px;
        background: var(--accent-color, #3E6291);
        color: white;
        margin-left: auto;
        min-width: 20px;
        text-align: center;
    }
    
    .sidebar-badge.warning {
        background: var(--warning, #E4B75B);
        color: var(--primary-text, #2F3B52);
    }
    
    .sidebar-badge.success {
        background: var(--success, #7FB69E);
        color: white;
    }
    
    .sidebar-badge.danger {
        background: var(--danger, #D08770);
        color: white;
    }
    
    /* ==========================================
       SIDEBAR SUBMENU
       ========================================== */
    .sidebar-group {
        display: flex;
        flex-direction: column;
    }
    
    .sidebar-submenu {
        display: none;
        list-style: none;
        margin: 0;
        padding: 2px 0 2px 24px;
        flex-direction: column;
        gap: 1px;
    }
    
    .sidebar-group.open .sidebar-submenu {
        display: flex;
    }
    
    .sidebar-sublink {
        display: flex;
        align-items: center;
        justify-content: space-between;
        padding: 7px 14px;
        color: var(--secondary-text, #6B7789);
        text-decoration: none;
        border-radius: var(--radius-sm, 4px);
        font-size: 13px;
        transition: all 0.2s ease;
        font-weight: 400;
    }
    
    .sidebar-sublink:hover {
        background: var(--accent-light, #E4ECF7);
        color: var(--accent-color, #3E6291);
    }
    
    .sidebar-sublink.active {
        background: var(--accent-light, #E4ECF7);
        color: var(--accent-color, #3E6291);
        font-weight: 500;
    }
    
    .sidebar-sublink .sidebar-badge {
        font-size: 9px;
        padding: 1px 6px;
        min-width: 16px;
    }
    
    /* ==========================================
       LOGOUT LINK
       ========================================== */
    .sidebar-logout {
        color: var(--danger, #D08770);
    }
    
    .sidebar-logout:hover {
        background: #FDF0ED;
        color: #C0705A;
    }
    
    /* ==========================================
       SIDEBAR BOTTOM (pushes content down)
       ========================================== */
    .sidebar-bottom {
        margin-top: auto;
    }
    
    /* ==========================================
       SCROLLBAR STYLING
       ========================================== */
    .sidebar::-webkit-scrollbar {
        width: 4px;
    }
    
    .sidebar::-webkit-scrollbar-track {
        background: transparent;
    }
    
    .sidebar::-webkit-scrollbar-thumb {
        background: var(--border-color, #E3E9F0);
        border-radius: 2px;
    }
    
    .sidebar::-webkit-scrollbar-thumb:hover {
        background: var(--secondary-text, #6B7789);
    }
    
    /* ==========================================
       RESPONSIVE
       ========================================== */
    @media (max-width: 768px) {
        .sidebar {
            position: fixed;
            top: 68px;
            left: -280px;
            width: 280px;
            height: calc(100vh - 68px);
            box-shadow: 0 4px 24px rgba(0,0,0,0.12);
            transition: left 0.25s ease;
            background: var(--card-bg, #FFFFFF);
            z-index: 1000;
        }
        
        .sidebar.open {
            left: 0;
        }
        
        /* Sidebar overlay for mobile */
        .sidebar-overlay {
            display: none;
            position: fixed;
            top: 68px;
            left: 0;
            right: 0;
            bottom: 0;
            background: rgba(0,0,0,0.3);
            z-index: 999;
        }
        
        .sidebar-overlay.show {
            display: block;
        }
    }
    
    /* ==========================================
       DARK MODE READY (Phase 2)
       ========================================== */
    @media (prefers-color-scheme: dark) {
        /* Will be implemented in Phase 2 */
    }
</style>

<!-- ============================================ -->
<!-- SIDEBAR JAVASCRIPT -->
<!-- ============================================ -->
<script>
document.addEventListener('DOMContentLoaded', function() {
    // ==========================================
    // Toggle sidebar submenus
    // ==========================================
    document.querySelectorAll('.sidebar-toggle').forEach(function(toggle) {
        toggle.addEventListener('click', function(e) {
            e.preventDefault();
            
            const targetId = this.getAttribute('data-target');
            const group = this.closest('.sidebar-group');
            
            if (group) {
                group.classList.toggle('open');
            }
        });
    });
    
    // ==========================================
    // Auto-expand active submenu
    // ==========================================
    document.querySelectorAll('.sidebar-sublink.active').forEach(function(activeLink) {
        const group = activeLink.closest('.sidebar-group');
        if (group) {
            group.classList.add('open');
        }
    });
    
    // ==========================================
    // Mobile sidebar toggle (handled in navbar.js)
    // ==========================================
    // The sidebar open/close is controlled by the navbar toggle
    // The overlay is also handled there
});
</script>