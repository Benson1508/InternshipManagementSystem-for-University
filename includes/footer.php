<?php
// includes/footer.php - Master footer for all pages
// NOTE: this file is a partial include — it must be loaded AFTER header.php
// on a real page (e.g. index.php), not opened directly in the browser.

// Prevent direct access
if (!defined('BASE_PATH')) {
    require_once dirname(__DIR__) . '/config/config.php';
}

// Get site settings
$siteSettings = function_exists('getSiteSettings') ? getSiteSettings() : [];
$siteName = $siteSettings['site_name'] ?? (defined('DEFAULT_SITE_NAME') ? DEFAULT_SITE_NAME : 'Internship Management System');

// Get current year for copyright
$currentYear = date('Y');

// Safe wrappers so this file never fatals if loaded without header.php/functions.php
if (!function_exists('isLoggedIn')) {
    function isLoggedIn() { return isset($_SESSION['user_id']); }
}
if (!function_exists('hasRole')) {
    function hasRole($role) { return isset($_SESSION['role']) && $_SESSION['role'] === $role; }
}
?>
</main> <!-- End of main-content -->
</div> <!-- End of page-wrapper -->

<!-- ============================================ -->
<!-- FOOTER -->
<!-- ============================================ -->
<footer class="site-footer">
    <div class="footer-container">

        <!-- Main footer grid -->
        <div class="footer-main">

            <!-- Brand / About -->
            <div class="footer-col footer-brand-col">
                <a href="<?php echo BASE_URL; ?>/public/index.php" class="footer-logo">
                    <?php echo htmlspecialchars($siteName); ?>
                </a>
                <p class="footer-tagline">
                    Connecting students with industry partners for meaningful,
                    well-supervised internship placements.
                </p>
            </div>

            <!-- Quick Links -->
            <div class="footer-col">
                <h4 class="footer-heading">Quick Links</h4>
                <ul class="footer-links">
                    <li><a href="<?php echo BASE_URL; ?>/public/index.php">Home</a></li>
                    <li><a href="<?php echo BASE_URL; ?>/public/partners.php">Partner Companies</a></li>
                    <?php if (isLoggedIn() && hasRole('student')): ?>
                        <li><a href="<?php echo BASE_URL; ?>/public/student/guidelines.php">Guidelines</a></li>
                    <?php endif; ?>
                    <?php if (!isLoggedIn()): ?>
                        <li><a href="<?php echo BASE_URL; ?>/auth/login.php">Login</a></li>
                    <?php endif; ?>
                </ul>
            </div>

            <!-- Legal -->
            <div class="footer-col">
                <h4 class="footer-heading">Legal</h4>
                <ul class="footer-links">
                    <li><a href="<?php echo BASE_URL; ?>/public/privacy.php">Privacy Policy</a></li>
                    <li><a href="<?php echo BASE_URL; ?>/public/terms.php">Terms of Service</a></li>
                </ul>
            </div>

            <!-- Support -->
            <div class="footer-col">
                <h4 class="footer-heading">Support</h4>
                <ul class="footer-links">
                    <li><a href="<?php echo BASE_URL; ?>/public/contact.php">Contact Us</a></li>
                    <li><a href="#" onclick="window.scrollTo({top:0, behavior:'smooth'}); return false;">Back to Top ↑</a></li>
                </ul>
            </div>

        </div>

        <!-- Bottom bar - Centered Copyright -->
        <div class="footer-bottom">
            <div class="footer-bottom-center">
                <span class="footer-copyright">
                    &copy; <?php echo $currentYear; ?>
                    <?php echo htmlspecialchars($siteName); ?>. All rights reserved.
                </span>
                <?php if (isLoggedIn()): ?>
                    <span class="footer-divider">|</span>
                    <span class="footer-user-info">
                        Logged in as <?php echo htmlspecialchars($_SESSION['role'] ?? 'User'); ?>
                    </span>
                <?php endif; ?>
            </div>
        </div>

    </div>
</footer>

<style>
    .password-wrapper { position: relative; }
    .password-wrapper input[type="password"],
    .password-wrapper input[type="text"] { padding-right: 44px; }
    .password-toggle {
        align-items: center;
        display: flex;
        height: 34px;
        justify-content: center;
        position: absolute;
        right: 4px;
        top: 50%;
        transform: translateY(-50%);
        background: transparent;
        border: 0;
        border-radius: 4px;
        color: #526174;
        cursor: pointer;
        padding: 0;
        width: 34px;
    }
    .password-toggle svg { display: block; height: 18px; width: 18px; }
    .password-toggle:hover { background: rgba(82, 97, 116, 0.08); }
    .password-toggle:focus-visible { outline: 2px solid #3E6291; outline-offset: 1px; }
</style>

<!-- ============================================ -->
<!-- JAVASCRIPT - Master scripts -->
<!-- ============================================ -->
<script>
    // ==========================================
    // DOM Ready Helper
    // ==========================================
    document.addEventListener('DOMContentLoaded', function() {

        document.querySelectorAll('.btn[title]').forEach(function(button) {
            const label = button.getAttribute('title');
            if (!button.textContent.trim() && label) {
                button.textContent = label;
            }
            if (label && !button.hasAttribute('aria-label')) {
                button.setAttribute('aria-label', label);
            }
        });

        // ==========================================
        // Mobile Menu Toggle
        // ==========================================
        const menuToggle = document.getElementById('menuToggle');
        const sidebar = document.querySelector('.sidebar');
        const sidebarOverlay = document.getElementById('sidebarOverlay');

        if (menuToggle && sidebar && sidebarOverlay) {
            function toggleSidebar() {
                sidebar.classList.toggle('open');
                sidebarOverlay.classList.toggle('show');
                document.body.style.overflow = sidebar.classList.contains('open') ? 'hidden' : '';
            }

            menuToggle.addEventListener('click', function(e) {
                e.stopPropagation();
                toggleSidebar();
            });

            sidebarOverlay.addEventListener('click', function() {
                toggleSidebar();
            });

            document.addEventListener('keydown', function(e) {
                if (e.key === 'Escape' && sidebar.classList.contains('open')) {
                    toggleSidebar();
                }
            });

            window.addEventListener('resize', function() {
                if (window.innerWidth > 768 && sidebar.classList.contains('open')) {
                    sidebar.classList.remove('open');
                    sidebarOverlay.classList.remove('show');
                    document.body.style.overflow = '';
                }
            });
        }

        // ==========================================
        // User Dropdown Toggle
        // ==========================================
        const userMenuBtn = document.getElementById('userMenuBtn');
        const userDropdown = document.getElementById('userDropdown');

        if (userMenuBtn && userDropdown) {
            userMenuBtn.addEventListener('click', function(e) {
                e.stopPropagation();
                userDropdown.classList.toggle('show');
            });

            document.addEventListener('click', function(e) {
                if (!userMenuBtn.contains(e.target) && !userDropdown.contains(e.target)) {
                    userDropdown.classList.remove('show');
                }
            });

            document.addEventListener('keydown', function(e) {
                if (e.key === 'Escape' && userDropdown.classList.contains('show')) {
                    userDropdown.classList.remove('show');
                }
            });
        }

        // ==========================================
        // Notification Bell
        // ==========================================
        const notificationBtn = document.getElementById('notificationBtn');
        if (notificationBtn) {
            notificationBtn.addEventListener('click', function(e) {
                e.preventDefault();
                <?php if (isLoggedIn()): ?>
                    window.location.href = '<?php echo BASE_URL; ?>/public/<?php echo $_SESSION['role']; ?>/notifications.php';
                <?php endif; ?>
            });
        }

        // ==========================================
        // Auto-dismiss Alerts
        // ==========================================
        document.querySelectorAll('.alert').forEach(function(alert) {
            const closeBtn = alert.querySelector('.close-btn');
            if (closeBtn) {
                closeBtn.addEventListener('click', function() {
                    alert.style.transition = 'opacity 0.3s ease';
                    alert.style.opacity = '0';
                    setTimeout(function() {
                        alert.style.display = 'none';
                    }, 300);
                });
            }

            if (alert.classList.contains('alert-success')) {
                setTimeout(function() {
                    alert.style.transition = 'opacity 0.5s ease';
                    alert.style.opacity = '0';
                    setTimeout(function() {
                        alert.style.display = 'none';
                    }, 500);
                }, 5000);
            }
        });

        // ==========================================
        // Confirm Dialog Helper
        // ==========================================
        window.confirmAction = function(message, url) {
            if (confirm(message || 'Are you sure you want to proceed?')) {
                window.location.href = url;
            }
            return false;
        };

        // ==========================================
        // Form Validation Helpers
        // ==========================================
        window.validateStudentNumber = function(value) {
            return /^\d{10}$/.test(value);
        };

        window.validateRegistrationNumber = function(value) {
            return /^\d{2}\/U\/\d{3,4}\/[A-Z]{2,4}(\/[A-Z]{2})?$/.test(value);
        };

        window.validateEmail = function(value) {
            return /^[a-zA-Z0-9._%+-]+@[a-zA-Z0-9.-]+\.[a-zA-Z]{2,}$/.test(value);
        };

        // ==========================================
        // Password Visibility Toggles
        // ==========================================
        var eyeIcon = '<svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12Z" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/><circle cx="12" cy="12" r="3" stroke="currentColor" stroke-width="1.8"/></svg>';
        var eyeOffIcon = '<svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="m3 3 18 18M10.6 10.6a2 2 0 0 0 2.8 2.8M9.9 5.2A10.8 10.8 0 0 1 12 5c6.4 0 10 7 10 7a15.4 15.4 0 0 1-3.1 3.9M6.2 6.2C3.5 8.1 2 12 2 12s3.6 7 10 7a10.5 10.5 0 0 0 3.1-.5" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>';
        document.querySelectorAll('input[type="password"]').forEach(function(input) {
            var wrapper = input.closest('.password-wrapper');
            if (!wrapper) {
                wrapper = document.createElement('div');
                wrapper.className = 'password-wrapper';
                input.parentNode.insertBefore(wrapper, input);
                wrapper.appendChild(input);
            }

            var toggle = wrapper.querySelector('.password-toggle');
            if (!toggle) {
                toggle = document.createElement('button');
                toggle.type = 'button';
                toggle.className = 'password-toggle';
                wrapper.appendChild(toggle);
            }

            toggle.removeAttribute('onclick');
            toggle.setAttribute('aria-label', 'Show password');
            toggle.setAttribute('aria-pressed', 'false');
            toggle.innerHTML = eyeIcon;
            toggle.addEventListener('click', function() {
                var isVisible = input.type === 'password';
                input.type = isVisible ? 'text' : 'password';
                toggle.innerHTML = isVisible ? eyeOffIcon : eyeIcon;
                toggle.setAttribute('aria-label', isVisible ? 'Hide password' : 'Show password');
                toggle.setAttribute('aria-pressed', isVisible ? 'true' : 'false');
            });
        });

        // ==========================================
        // Password Strength Indicator
        // ==========================================
        window.checkPasswordStrength = function(password) {
            let strength = 0;
            let message = '';
            let color = '';

            if (password.length === 0) {
                return { score: 0, message: '', color: '' };
            }

            if (password.length >= 8) strength += 1;
            if (password.length >= 12) strength += 1;
            if (/[a-z]/.test(password)) strength += 1;
            if (/[A-Z]/.test(password)) strength += 1;
            if (/[0-9]/.test(password)) strength += 1;
            if (/[^a-zA-Z0-9]/.test(password)) strength += 1;

            if (strength <= 2) {
                message = 'Weak';
                color = '#D08770';
            } else if (strength <= 4) {
                message = 'Fair';
                color = '#E4B75B';
            } else if (strength <= 6) {
                message = 'Good';
                color = '#7FB69E';
            } else {
                message = 'Strong';
                color = '#4F9A94';
            }

            return { score: strength, message: message, color: color };
        };

        document.querySelectorAll('input[type="password"]').forEach(function(input) {
            const strengthIndicator = document.createElement('div');
            strengthIndicator.className = 'password-strength';
            strengthIndicator.style.cssText = 'font-size: 12px; margin-top: 4px; min-height: 20px;';
            const strengthAnchor = input.closest('.password-wrapper') || input;
            strengthAnchor.parentNode.insertBefore(strengthIndicator, strengthAnchor.nextSibling);

            input.addEventListener('input', function() {
                const result = window.checkPasswordStrength(this.value);
                if (result.message) {
                    strengthIndicator.textContent = 'Strength: ' + result.message;
                    strengthIndicator.style.color = result.color;
                } else {
                    strengthIndicator.textContent = '';
                }
            });
        });

        // ==========================================
        // File Input Preview
        // ==========================================
        document.querySelectorAll('input[type="file"]').forEach(function(input) {
            input.addEventListener('change', function() {
                const fileName = this.files[0] ? this.files[0].name : 'No file chosen';
                const fileSize = this.files[0] ? (this.files[0].size / 1024 / 1024).toFixed(2) + ' MB' : '';

                let fileInfo = this.parentNode.querySelector('.file-info');
                if (!fileInfo) {
                    fileInfo = document.createElement('div');
                    fileInfo.className = 'file-info';
                    fileInfo.style.cssText = 'font-size: 12px; color: #6B7789; margin-top: 4px;';
                    this.parentNode.appendChild(fileInfo);
                }

                if (this.files[0]) {
                    fileInfo.textContent = 'Selected: ' + fileName + ' (' + fileSize + ')';
                    fileInfo.style.color = '#2F3B52';
                } else {
                    fileInfo.textContent = 'No file selected';
                    fileInfo.style.color = '#6B7789';
                }
            });
        });

        // ==========================================
        // Table Row Click
        // ==========================================
        document.querySelectorAll('.clickable-row').forEach(function(row) {
            row.addEventListener('click', function() {
                const url = this.dataset.href;
                if (url) {
                    window.location.href = url;
                }
            });
            row.style.cursor = 'pointer';
        });

        // ==========================================
        // Print Function
        // ==========================================
        window.printPage = function() {
            window.print();
        };

        // ==========================================
        // Copy to Clipboard
        // ==========================================
        window.copyToClipboard = function(text) {
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(text).then(function() {
                    showToast('Copied to clipboard!', 'success');
                }).catch(function() {
                    fallbackCopy(text);
                });
            } else {
                fallbackCopy(text);
            }
        };

        function fallbackCopy(text) {
            const textarea = document.createElement('textarea');
            textarea.value = text;
            textarea.style.position = 'fixed';
            textarea.style.opacity = '0';
            document.body.appendChild(textarea);
            textarea.select();
            try {
                document.execCommand('copy');
                showToast('Copied to clipboard!', 'success');
            } catch (e) {
                showToast('Failed to copy!', 'error');
            }
            document.body.removeChild(textarea);
        }

        // ==========================================
        // Toast Notification System
        // ==========================================
        window.showToast = function(message, type) {
            type = type || 'info';

            const toast = document.createElement('div');
            toast.className = 'toast-notification';
            toast.style.cssText = `
                position: fixed;
                bottom: 24px;
                right: 24px;
                background: ${type === 'success' ? '#7FB69E' : type === 'error' ? '#D08770' : '#3E6291'};
                color: white;
                padding: 12px 20px;
                border-radius: 8px;
                box-shadow: 0 4px 12px rgba(0,0,0,0.15);
                font-size: 14px;
                z-index: 9999;
                max-width: 400px;
                transform: translateY(100px);
                opacity: 0;
                transition: all 0.3s ease;
                font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            `;
            toast.textContent = message;
            document.body.appendChild(toast);

            requestAnimationFrame(function() {
                toast.style.transform = 'translateY(0)';
                toast.style.opacity = '1';
            });

            setTimeout(function() {
                toast.style.transform = 'translateY(100px)';
                toast.style.opacity = '0';
                setTimeout(function() {
                    document.body.removeChild(toast);
                }, 300);
            }, 3000);
        };

        // ==========================================
        // Keyboard Shortcuts
        // ==========================================
        document.addEventListener('keydown', function(e) {
            if (e.altKey && e.key === 'd') {
                <?php if (isLoggedIn()): ?>
                    window.location.href = '<?php echo BASE_URL; ?>/public/<?php echo $_SESSION['role']; ?>/dashboard.php';
                <?php endif; ?>
                e.preventDefault();
            }

            if (e.altKey && e.key === 'p') {
                <?php if (isLoggedIn() && hasRole('student')): ?>
                    window.location.href = '<?php echo BASE_URL; ?>/public/student/profile.php';
                <?php endif; ?>
                e.preventDefault();
            }

            if (e.altKey && e.key === 'l') {
                <?php if (isLoggedIn()): ?>
                    if (confirm('Are you sure you want to logout?')) {
                        window.location.href = '<?php echo BASE_URL; ?>/auth/logout.php';
                    }
                <?php endif; ?>
                e.preventDefault();
            }

            if (e.key === 'Escape') {
                document.querySelectorAll('.dropdown-menu.show').forEach(function(dropdown) {
                    dropdown.classList.remove('show');
                });
                document.querySelectorAll('.modal.show').forEach(function(modal) {
                    modal.classList.remove('show');
                });
            }
        });

        // ==========================================
        // Auto Logout Warning
        // ==========================================
        <?php if (isLoggedIn()): ?>
        let inactivityTimer;
        const INACTIVITY_TIMEOUT = 300000;

        function resetInactivityTimer() {
            clearTimeout(inactivityTimer);
            inactivityTimer = setTimeout(function() {
                if (confirm('Your session will expire soon due to inactivity. Click OK to stay logged in.')) {
                    fetch('<?php echo BASE_URL; ?>/public/auth/refresh_session.php', {
                        method: 'POST',
                        headers: {
                            'X-Requested-With': 'XMLHttpRequest'
                        }
                    }).then(function() {
                        resetInactivityTimer();
                    }).catch(function() {
                        window.location.href = '<?php echo BASE_URL; ?>/public/auth/refresh_session.php';
                    });
                } else {
                    window.location.href = '<?php echo BASE_URL; ?>/auth/logout.php';
                }
            }, INACTIVITY_TIMEOUT);
        }

        document.addEventListener('mousemove', resetInactivityTimer);
        document.addEventListener('keydown', resetInactivityTimer);
        document.addEventListener('click', resetInactivityTimer);
        document.addEventListener('scroll', resetInactivityTimer);
        resetInactivityTimer();
        <?php endif; ?>

        console.log(' Footer scripts loaded successfully');
    });
</script>

<!-- ============================================ -->
<!-- FOOTER STYLES -->
<!-- ============================================ -->
<style>
    /* ==========================================
       FOOTER
       ========================================== */
    .site-footer {
        background: var(--card-bg, #FFFFFF);
        border-top: 1px solid var(--border-color, #E2E6EC);
        margin-top: auto;
        flex-shrink: 0;
    }

    .footer-container {
        max-width: 1440px;
        margin: 0 auto;
        padding: 40px 32px 20px;
    }

    /* ---- Main grid ---- */
    .footer-main {
        display: grid;
        grid-template-columns: 1.6fr 1fr 1fr 1fr;
        gap: 32px;
        padding-bottom: 28px;
    }

    .footer-col {
        display: flex;
        flex-direction: column;
    }

    .footer-brand-col {
        padding-right: 24px;
    }

    .footer-logo {
        font-size: 18px;
        font-weight: 700;
        color: var(--accent-color, #2C5AA0);
        text-decoration: none;
        letter-spacing: -0.01em;
        margin-bottom: 10px;
    }

    .footer-logo:hover {
        text-decoration: none;
        opacity: 0.85;
    }

    .footer-tagline {
        font-size: 13px;
        line-height: 1.6;
        color: var(--secondary-text, #6B7789);
        margin: 0;
        max-width: 320px;
    }

    .footer-heading {
        font-size: 13px;
        font-weight: 600;
        text-transform: uppercase;
        letter-spacing: 0.04em;
        color: var(--secondary-text, #6B7789);
        margin: 0 0 14px;
    }

    .footer-links {
        list-style: none;
        margin: 0;
        padding: 0;
        display: flex;
        flex-direction: column;
        gap: 10px;
    }

    .footer-links a {
        font-size: 13.5px;
        color: var(--secondary-text, #6B7789);
        text-decoration: none;
        transition: var(--transition, all 0.2s ease);
    }

    .footer-links a:hover {
        color: var(--accent-color, #2C5AA0);
        transform: translateX(2px);
    }

    /* ---- Bottom bar - Centered ---- */
    .footer-bottom {
        display: flex;
        align-items: center;
        justify-content: center;
        padding-top: 20px;
        border-top: 1px solid var(--border-color, #E2E6EC);
        font-size: 13px;
        color: var(--secondary-text, #6B7789);
        text-align: center;
    }

    .footer-bottom-center {
        display: flex;
        align-items: center;
        gap: 12px;
        flex-wrap: wrap;
        justify-content: center;
    }

    .footer-copyright {
        color: var(--secondary-text, #6B7789);
    }

    .footer-divider {
        color: var(--border-color, #E2E6EC);
        user-select: none;
    }

    .footer-user-info {
        font-size: 12px;
        color: var(--secondary-text, #6B7789);
    }

    /* ==========================================
       RESPONSIVE FOOTER
       ========================================== */
    @media (max-width: 900px) {
        .footer-main {
            grid-template-columns: 1fr 1fr;
            row-gap: 28px;
        }

        .footer-brand-col {
            grid-column: 1 / -1;
            padding-right: 0;
        }
    }

    @media (max-width: 600px) {
        .footer-container {
            padding: 32px 20px 16px;
        }

        .footer-main {
            grid-template-columns: 1fr;
            text-align: center;
        }

        .footer-tagline {
            max-width: none;
            margin-left: auto;
            margin-right: auto;
        }

        .footer-bottom {
            flex-direction: column;
            text-align: center;
        }

        .footer-bottom-center {
            flex-direction: column;
            gap: 6px;
        }

        .footer-divider {
            display: none;
        }
    }

    /* ==========================================
       DARK MODE READY (Phase 2)
       ========================================== */
    @media (prefers-color-scheme: dark) {
        /* Will be implemented in Phase 2 */
    }
</style>

</body>
</html>