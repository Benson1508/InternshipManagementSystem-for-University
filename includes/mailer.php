<?php
// includes/mailer.php - Email sending functions
//
// PHPMailer is only used if it has been installed via Composer
// (vendor/autoload.php exists). If it hasn't been installed yet,
// sendEmail() simply logs the email to the PHP error log and returns
// false — nothing crashes, notifications still work in-app.

// Prevent direct access
if (!defined('BASE_PATH')) {
    require_once dirname(__DIR__) . '/config/config.php';
}

// ============================================
// LOAD PHPMailer ONLY IF COMPOSER HAS INSTALLED IT
// ============================================
$__phpMailerAvailable = false;
$__autoloadFile = BASE_PATH . '/vendor/autoload.php';

if (file_exists($__autoloadFile)) {
    require_once $__autoloadFile;

    if (class_exists('PHPMailer\\PHPMailer\\PHPMailer')) {
        $__phpMailerAvailable = true;
    }
}
unset($__autoloadFile);

// Define a constant so other files can check availability
if (!defined('PHPMAILER_AVAILABLE')) {
    define('PHPMAILER_AVAILABLE', $__phpMailerAvailable);
}

// ============================================
// MAILER CLASS
// ============================================
if (!class_exists('Mailer')) {
    class Mailer {
        private static $instance = null;
        private $mail = null;
        private $isConfigured = false;

        private function __construct() {
            if (!PHPMAILER_AVAILABLE) {
                // PHPMailer not installed — mark as unconfigured
                // sendEmail() will fall back to error_log()
                return;
            }

            if (!SMTP_CONFIGURED) {
                error_log('Mailer is not configured. Set valid SMTP credentials in the local .env file.');
                return;
            }

            try {
                $this->mail = new \PHPMailer\PHPMailer\PHPMailer(true);

                // Server settings
                $this->mail->isSMTP();
                $this->mail->Host       = SMTP_HOST;
                $this->mail->SMTPAuth   = true;
                $this->mail->Username   = SMTP_USERNAME;
                $this->mail->Password   = SMTP_PASSWORD;
                $this->mail->SMTPSecure = SMTP_ENCRYPTION === 'ssl'
                    ? \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS
                    : \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
                $this->mail->Port       = SMTP_PORT;
                $this->mail->Timeout    = 30;

                // Default from address
                $this->mail->setFrom(SMTP_FROM_EMAIL, SMTP_FROM_NAME);
                $this->mail->addReplyTo(SMTP_FROM_EMAIL, SMTP_FROM_NAME);

                // Charset + HTML
                $this->mail->CharSet = 'UTF-8';
                $this->mail->isHTML(true);

                // Debug in development
                if (function_exists('isDevelopment') && isDevelopment()) {
                    $this->mail->SMTPDebug   = \PHPMailer\PHPMailer\SMTP::DEBUG_SERVER;
                    $this->mail->Debugoutput = function($str, $level) {
                        error_log("SMTP Debug: $str");
                    };
                }

                $this->isConfigured = true;

            } catch (Exception $e) {
                error_log("Mailer configuration failed: " . $e->getMessage());
                $this->isConfigured = false;
            }
        }

        public static function getInstance() {
            if (self::$instance === null) {
                self::$instance = new self();
            }
            return self::$instance;
        }

        public function isConfigured() {
            return $this->isConfigured;
        }

        public function send($to, $subject, $body, $altBody = '', $attachments = [], $cc = [], $bcc = [], $replyTo = null) {
            // Fallback: PHPMailer not installed
            if (!$this->isConfigured || !PHPMAILER_AVAILABLE) {
                $recipient = is_array($to) ? implode(', ', $to) : $to;
                error_log("[MAILER-FALLBACK] Would send email to: {$recipient} | Subject: {$subject}");
                return false;
            }

            try {
                // Reset previous recipients / attachments
                $this->mail->clearAddresses();
                $this->mail->clearCCs();
                $this->mail->clearBCCs();
                $this->mail->clearReplyTos();
                $this->mail->clearAttachments();
                $this->mail->clearCustomHeaders();
                if ($replyTo && filter_var($replyTo, FILTER_VALIDATE_EMAIL)) {
                    $this->mail->addReplyTo($replyTo);
                } else {
                    $this->mail->addReplyTo(SMTP_FROM_EMAIL, SMTP_FROM_NAME);
                }

                // Subject
                $this->mail->Subject = $subject;

                // Body
                $this->mail->Body    = $body;
                $this->mail->AltBody = $altBody ?: strip_tags($body);

                // To
                if (is_array($to)) {
                    foreach ($to as $email) {
                        $this->mail->addAddress($email);
                    }
                } else {
                    $this->mail->addAddress($to);
                }

                // CC
                foreach ((array)$cc as $email) {
                    if (!empty($email)) $this->mail->addCC($email);
                }

                // BCC
                foreach ((array)$bcc as $email) {
                    if (!empty($email)) $this->mail->addBCC($email);
                }

                // Attachments
                foreach ((array)$attachments as $file) {
                    if (file_exists($file)) {
                        $this->mail->addAttachment($file);
                    } else {
                        error_log("Mailer: attachment not found: $file");
                    }
                }

                // Custom headers
                $this->mail->addCustomHeader('X-Mailer', 'Internship Management System');
                $this->mail->addCustomHeader('X-Priority', '3');

                return $this->mail->send();

            } catch (Exception $e) {
                error_log("Email send failed: " . $e->getMessage());
                if ($this->mail && !empty($this->mail->ErrorInfo)) {
                    error_log("Mailer error info: " . $this->mail->ErrorInfo);
                }
                return false;
            }
        }

        public function sendTemplate($template, $data, $to, $subject, $options = []) {
            $templatePath = BASE_PATH . '/emails/' . $template . '.php';
            if (!file_exists($templatePath)) {
                error_log("Email template not found: $templatePath");
                return false;
            }

            // Extract data for template
            extract($data);

            // Capture output
            ob_start();
            include $templatePath;
            $body = ob_get_clean();

            $altBody = isset($altBody) ? $altBody : strip_tags($body);

            return $this->send(
                $to,
                $subject,
                $body,
                $altBody,
                $options['attachments'] ?? [],
                $options['cc'] ?? [],
                $options['bcc'] ?? []
            );
        }
    }
}

// ============================================
// GLOBAL HELPER FUNCTIONS
// ============================================

if (!function_exists('sendEmail')) {
    function sendEmail($to, $subject, $body, $altBody = '', $attachments = [], $cc = [], $bcc = [], $replyTo = null) {
        $mailer = Mailer::getInstance();
        return $mailer->send($to, $subject, $body, $altBody, $attachments, $cc, $bcc, $replyTo);
    }
}

if (!function_exists('sendTemplateEmail')) {
    function sendTemplateEmail($template, $data, $to, $subject, $options = []) {
        $mailer = Mailer::getInstance();
        return $mailer->sendTemplate($template, $data, $to, $subject, $options);
    }
}

// ============================================
// SPECIFIC EMAIL FUNCTIONS (safe wrappers)
// ============================================

if (!function_exists('sendWelcomeEmail')) {
    function sendWelcomeEmail($email, $name, $role, $tempPassword = null, $studentNumber = null, $staffId = null, $registrationNumber = null) {
        $siteName = function_exists('getSiteName') ? getSiteName() : DEFAULT_SITE_NAME;
        $subject  = 'Welcome to ' . $siteName . ' - ' . ucfirst($role) . ' Account';

        $body = "<h2>Welcome, " . htmlspecialchars($name) . "!</h2>";
        $body .= "<p>Your " . htmlspecialchars($role) . " account has been created.</p>";
        if ($role === 'student') {
            if ($studentNumber !== null && trim((string)$studentNumber) !== '') {
                $body .= "<p><strong>Student Number (login username):</strong> "
                       . htmlspecialchars((string)$studentNumber) . "</p>";
            }
            if ($registrationNumber !== null && trim((string)$registrationNumber) !== '') {
                $body .= "<p><strong>Registration Number:</strong> "
                       . htmlspecialchars((string)$registrationNumber) . "</p>";
            }
            $loginMethod = 'your student number';
        } else {
            $body .= "<p><strong>Email (login username):</strong> "
                   . htmlspecialchars($email) . "</p>";
            if ($role === 'supervisor' && $staffId !== null && trim((string)$staffId) !== '') {
                $body .= "<p><strong>Staff ID:</strong> "
                       . htmlspecialchars((string)$staffId) . "</p>";
            }
            $loginMethod = 'your email';
        }

        if ($tempPassword) {
            $body .= "<p><strong>Temporary Password:</strong> "
                   . htmlspecialchars($tempPassword) . "</p>";
            $body .= "<p>Please log in using " . $loginMethod
                   . " and the temporary password above.</p>";
            $body .= "<p><strong>Please change your password after first login.</strong></p>";
        }

        $body .= "<p>You can log in here: <a href=\"" . BASE_URL . "/auth/login.php\">"
               . BASE_URL . "/auth/login.php</a></p>";

        return sendEmail($email, $subject, $body);
    }
}

if (!function_exists('sendPasswordResetEmail')) {
    function sendPasswordResetEmail($email, $name, $resetToken) {
        $siteName = function_exists('getSiteName') ? getSiteName() : DEFAULT_SITE_NAME;
        $subject  = 'Password Reset Request - ' . $siteName;

        $body  = "<h2>Hello, " . htmlspecialchars($name) . "</h2>";
        $body .= "<p>We received a request to reset your password.</p>";
        $body .= "<p>Use this one-time code to reset your password:</p>";
        $body .= "<p style=\"font-size:24px;font-weight:bold;letter-spacing:4px;\">" 
               . htmlspecialchars((string)$resetToken) . "</p>";
        $body .= "<p>This code expires in 15 minutes and can only be used once.</p>";
        $body .= "<p><a href=\"" . BASE_URL . "/auth/reset_password.php\">Enter your reset code</a></p>";
        $body .= "<p>This link expires in 24 hours. If you didn't request this, ignore this email.</p>";

        return sendEmail($email, $subject, $body);
    }
}

if (!function_exists('sendEvaluationSubmittedNotification')) {
    function sendEvaluationSubmittedNotification($toEmail, $toName, $employerName, $evaluationId) {
        $siteName = function_exists('getSiteName') ? getSiteName() : DEFAULT_SITE_NAME;
        $subject  = 'New Evaluation Submitted - ' . $siteName;

        $body  = "<h2>Hello, " . htmlspecialchars($toName) . "</h2>";
        $body .= "<p>A new evaluation has been submitted by <strong>"
               . htmlspecialchars($employerName) . "</strong>.</p>";
        $body .= "<p><a href=\"" . BASE_URL . "/admin/evaluations/view_evaluation.php?id="
               . (int)$evaluationId . "\">Review evaluation</a></p>";

        return sendEmail($toEmail, $subject, $body);
    }
}

if (!function_exists('sendEvaluationPendingEmail')) {
    function sendEvaluationPendingEmail($toEmail, $toName, $employerName) {
        $siteName = function_exists('getSiteName') ? getSiteName() : DEFAULT_SITE_NAME;
        $subject  = 'Evaluation Received - Under Review - ' . $siteName;

        $body  = "<h2>Hello, " . htmlspecialchars($toName) . "</h2>";
        $body .= "<p>Your evaluation from <strong>" . htmlspecialchars($employerName)
               . "</strong> has been received and is pending review.</p>";

        return sendEmail($toEmail, $subject, $body);
    }
}

if (!function_exists('sendEvaluationApprovedEmail')) {
    function sendEvaluationApprovedEmail($toEmail, $toName, $employerName, $evaluationId) {
        $siteName = function_exists('getSiteName') ? getSiteName() : DEFAULT_SITE_NAME;
        $subject  = 'Your Evaluation Has Been Approved - ' . $siteName;

        $body  = "<h2>Hello, " . htmlspecialchars($toName) . "</h2>";
        $body .= "<p>Your evaluation from <strong>" . htmlspecialchars($employerName)
               . "</strong> has been approved.</p>";
        $body .= "<p><a href=\"" . BASE_URL . "/student/my_evaluation.php?id="
               . (int)$evaluationId . "\">View evaluation</a></p>";

        return sendEmail($toEmail, $subject, $body);
    }
}

if (!function_exists('sendReportSubmittedNotification')) {
    function sendReportSubmittedNotification($toEmail, $toName, $studentName, $reportTitle, $reportId) {
        $siteName = function_exists('getSiteName') ? getSiteName() : DEFAULT_SITE_NAME;
        $subject  = 'New Internship Report Submitted - ' . $siteName;

        $body  = "<h2>Hello, " . htmlspecialchars($toName) . "</h2>";
        $body .= "<p><strong>" . htmlspecialchars($studentName)
               . "</strong> submitted a report: " . htmlspecialchars($reportTitle) . "</p>";
        $body .= "<p><a href=\"" . BASE_URL . "/admin/reports/view_report.php?id="
               . (int)$reportId . "\">Review report</a></p>";

        return sendEmail($toEmail, $subject, $body);
    }
}

if (!function_exists('sendInternshipAssignedEmail')) {
    function sendInternshipAssignedEmail($toEmail, $toName, $companyName, $title, $startDate) {
        $siteName = function_exists('getSiteName') ? getSiteName() : DEFAULT_SITE_NAME;
        $subject  = 'Internship Assignment - ' . $siteName;

        $body  = "<h2>Hello, " . htmlspecialchars($toName) . "</h2>";
        $body .= "<p>You have been assigned to <strong>" . htmlspecialchars($title)
               . "</strong> at <strong>" . htmlspecialchars($companyName) . "</strong>.</p>";
        $body .= "<p>Start date: " . htmlspecialchars($startDate) . "</p>";
        $body .= "<p><a href=\"" . BASE_URL . "/student/dashboard.php\">Go to dashboard</a></p>";

        return sendEmail($toEmail, $subject, $body);
    }
}

if (!function_exists('sendNewUserNotification')) {
    function sendNewUserNotification($toEmail, $newUserEmail, $role, $name) {
        $siteName = function_exists('getSiteName') ? getSiteName() : DEFAULT_SITE_NAME;
        $subject  = 'New User Registration - ' . $siteName;

        $body  = "<p>New " . htmlspecialchars($role) . " registration:</p>";
        $body .= "<p><strong>" . htmlspecialchars($name) . "</strong> ("
               . htmlspecialchars($newUserEmail) . ")</p>";

        return sendEmail($toEmail, $subject, $body);
    }
}

if (!function_exists('sendEvaluationReminderEmail')) {
    function sendEvaluationReminderEmail($toEmail, $toName, $studentName, $internshipTitle) {
        $siteName = function_exists('getSiteName') ? getSiteName() : DEFAULT_SITE_NAME;
        $subject  = 'Evaluation Reminder - ' . $siteName;

        $body  = "<h2>Hello, " . htmlspecialchars($toName) . "</h2>";
        $body .= "<p>Please submit the evaluation for <strong>"
               . htmlspecialchars($studentName) . "</strong> ("
               . htmlspecialchars($internshipTitle) . ").</p>";
        $body .= "<p><a href=\"" . BASE_URL . "/employer/evaluate_student.php\">Submit evaluation</a></p>";

        return sendEmail($toEmail, $subject, $body);
    }
}

if (!function_exists('sendBulkEmail')) {
    function sendBulkEmail($recipients, $subject, $body, $altBody = '', $attachments = []) {
        $success = 0;
        $failed  = 0;

        foreach ($recipients as $recipient) {
            $email = is_array($recipient) ? $recipient['email'] : $recipient;
            if (sendEmail($email, $subject, $body, $altBody, $attachments)) {
                $success++;
            } else {
                $failed++;
            }
        }

        return [
            'success' => $success,
            'failed'  => $failed,
            'total'   => count($recipients)
        ];
    }
}

// ============================================
// END OF MAILER
// ============================================
?>