Name: KUTTO BENSON
RegNo. 24/U/2675/GIW/PS
StudNo. 2401002675



# Internship Management System

A server-rendered PHP/MySQL application for managing the internship lifecycle across students, employers, university supervisors, and administrators.

## Features

- Admin-managed student accounts, profiles, opportunity browsing, applications, placements, reports, and evaluations
- Employer opportunity management, application review, student evaluation, and notifications
- Supervisor assignments, student oversight, and bulk supervisor imports from CSV/XLSX/DOCX
- Employer and university supervisor evaluations routed to faculty administrators for approval; main administrators can view and export only faculty-approved results
- Administrator management of users, faculties, employers, internships, placements, reports, evaluations, audit logs, and site settings
- PDF generation for evaluations and acceptance letters, plus report cover-page merging
- Optional SMTP email notifications with in-app notification and error-log fallbacks

## Stack and Requirements

- PHP 7.4 or newer
- Apache with PHP enabled (XAMPP is supported)
- MySQL or MariaDB with the PDO MySQL extension
- PHP extensions: `fileinfo`, `mbstring`, `xml`, `zip`, and `gd` as required by enabled features
- Composer
- A browser with cookies and sessions enabled

Composer packages used by the current code are Dompdf, FPDI, PhpSpreadsheet, and PHPMailer. PHP's `ZipArchive` and `SimpleXML` extensions are also used directly for imports and exports.

## Quick Start with XAMPP

1. Place the repository under `C:\xampp\htdocs\InternshipManagementSystem`.
2. Start Apache and MySQL from the XAMPP Control Panel.
3. From the project root, install PHP dependencies:

   ```powershell
   php composer.phar install --no-security-blocking
   ```

   The current XAMPP PHP 8.0 setup uses the compatible Dompdf 2.x line. Upgrade
   to PHP 8.1 or newer before moving to a newer Dompdf release; the legacy line
   is retained only for compatibility with this local runtime.

4. Create a MySQL database named `internship_management` and a local database user with access to it.
5. Review `config/config.php` and `config/database.php`, then set the database, SMTP, JWT, and admin access values for the local environment. `.env.example` is a configuration template; the current PHP code does not load `.env` automatically.
6. Make sure the runtime directories are writable by PHP:

   - `cache/`
   - `logs/`
   - `public/uploads/`
   - `public/uploads/applications/`
   - `public/uploads/avatars/`
   - `public/uploads/evaluations/`
   - `public/uploads/placements/`
   - `public/uploads/reports/`
   - `public/uploads/resumes/`
   - `public/uploads/site/`

7. Open the application at:

   `http://localhost/InternshipManagementSystem/public/index.php`

   The login page is at `http://localhost/InternshipManagementSystem/auth/login.php`.

8. To complete internships automatically on their end date, create a daily Windows Task Scheduler task. Set the program to `C:\xampp\php\php.exe` and the argument to `"C:\xampp\htdocs\IMS\cron\complete_due_internships.php"`. Schedule it shortly after midnight. The admin internship list also completes any overdue internships when opened.

9. Run `database/20261027_supervision_expiry_notifications.sql` once to add the supervision expiry notification tracking column. Then create a daily Windows Task Scheduler task that runs `C:\xampp\php\php.exe` with the argument `"C:\xampp\htdocs\IMS\cron\notify_expired_supervisions.php"` shortly after midnight. This job sends each main administrator and the student's faculty administrator an in-app notification when a supervision period has ended without confirmation. The supervisor's web and mobile confirmation flows also block confirmations after the period end date.

10. Run `database/20261027_participant_access_extensions.sql` once to enable time-limited access extensions. Keep the daily `complete_due_internships.php` task enabled: completed internships retain participant access for 14 days after the latest internship end date, then students, employers, and university supervisors are blocked from protected system pages and mobile API actions. Main and faculty administrators remain unrestricted and can grant a participant additional access time from **Admin Navbar → Actions → Post-Internship Access** by selecting an expiry date/time and recording a reason. The participant receives an in-app notification and, when SMTP is configured, an email with the access expiry and reason.

11. Run `database/20261027_contact_messages.sql` once to create the Contact Us inbox. Public contact submissions are saved for administrators even if email notification delivery fails. Administrators can review the messages from **Admin Dashboard → Contact Us Inbox**, reply by email, and retry replies that could not be delivered.

12. Run `database/20261028_add_upcoming_internship_cycles.sql` once to enable **Assignments → Upcoming Internship** and cycle-based internship records. Main administrators can record the academic year, target year of study, internship dates, requirements, and student guidance. Saving a cycle emails non-deleted registered student accounts with an email address; the cycle archive shows delivery totals. When starting pending internships, select the matching cycle to save the academic year and year-of-study snapshot on each internship. Cycle pages link to the archived student records; records without a linked cycle remain searchable by academic year in **Internships → All Internships**.

13. Run `database/20261029_faculty_logbook_templates.sql` once to enable faculty-specific weekly logbook formats. Faculty administrators can edit sections and questions from **Faculty Admin Dashboard → Logbook Format**. Students use the format for their faculty, and saved changes also update how existing weekly logbooks are displayed.

14. Run `database/20261029_university_supervisor_evaluations.sql` once to enable the Internship Supervision Score Sheet. University supervisors record a first and a second supervision score sheet for each assigned student; faculty administrators review and approve or return each round for revision. Main administrators see only faculty-approved scores. The University Supervisor Scores page exports all results visible to the current administrator as an Excel-compatible CSV file. Existing installations must also run `database/20261030_university_supervisor_evaluation_rounds.sql` once; existing score sheets are retained as the first supervision.

15. Employer and university supervisor evaluation results are submitted to the student's faculty administrator for review. Students do not see evaluation scores or comments. Main administrators can view and download only results approved by faculty administrators; the main dashboard provides approved-results CSV downloads and the combined marks register. The register shows the approved **1st Lecturer supervision**, **2nd Lecturer supervision**, **Employer marks**, and **Combined average** for each student internship. The combined average is calculated from both approved lecturer scores and the approved employer score, and appears only after all three assessments are approved. Evaluation documents are blocked from direct public access and are served only through an authenticated, scope-checked download route.

## Database Status

`database/schema.sql` and `database/seed.sql` are currently empty in this repository. No usable database schema or default accounts can be installed until those files are populated. The PHP code expects tables including `users`, `students`, `employers`, `faculties`, `internships`, `internship_opportunities`, `applications`, `evaluations`, `internship_reports`, `placements`, `notifications`, `audit_logs`, and `site_settings`.

Do not expose the application to users until a reviewed schema, seed data, and non-default credentials are available.

## Main URLs

- Public site: `/public/index.php`
- Student area: `/student/`
- Employer area: `/employer/`
- Supervisor area: `/supervisor/`
- Administrator area: `/admin/`
- Authentication: `/auth/`
- JSON/API endpoints: `/api/`

## Configuration Notes

The current implementation defines database and SMTP constants in `config/config.php`, while `config/database.php` contains its own database connection defaults. Keep these values aligned during local setup. The application auto-detects its base URL from the incoming HTTP request and supports the XAMPP subfolder path.

Never commit `.env`, real SMTP credentials, JWT secrets, admin access keys, generated PDFs, resumes, reports, or other uploaded files. The repository `.gitignore` excludes these local and runtime artifacts.

For development, error display is enabled in `config/config.php`. Disable display errors and use a strong unique `ADMIN_ACCESS_KEY` and `JWT_SECRET` before deploying anywhere public.
