Name: KUTTO BENSON
RegNo. 24/U/2675/GIW/PS
StudNo. 2401002675



# Internship Management System

A server-rendered PHP/MySQL application for managing the internship lifecycle across students, employers, university supervisors, and administrators.

## Features

- Admin-managed student accounts, profiles, opportunity browsing, applications, placements, reports, and evaluations
- Bulk student roster imports from CSV and Excel workbooks (.xlsx/.xls)
- Employer opportunity management, application review, student evaluation, and notifications
- Supervisor assignments, student oversight, and bulk supervisor imports from CSV/XLSX/DOCX
- Employer evaluations routed to faculty administrators for approval; lecturer supervision sheets save as drafts and their coursework marks are submitted separately
- Administrator management of users, faculties, employers, internships, placements, reports, evaluations, audit logs, and site settings
- Employer attendance geofences, shared check-in/check-out windows, public holidays, and minimum attendance settings
- PDF generation for evaluations and acceptance letters, plus report cover-page merging
- Optional SMTP email notifications with in-app notification and error-log fallbacks

## Stack and Requirements

- PHP 7.4 or newer
- Apache with PHP enabled (XAMPP is supported)
- MySQL or MariaDB with the PDO MySQL extension
- PHP extensions: `fileinfo`, `mbstring`, `xml`, `zip`, and `gd` as required by enabled features
- Composer
- A browser with cookies and sessions enabled

Composer packages used by the current code are Dompdf, FPDI, PhpSpreadsheet, PhpWord, and PHPMailer. PHP's `ZipArchive` and `SimpleXML` extensions are also used directly for imports and exports.

## Quick Start with XAMPP

1. Place the repository under `C:\xampp\htdocs\IMS`.
2. Start Apache and MySQL from the XAMPP Control Panel.
3. From the project root, install PHP dependencies:

   ```powershell
   php composer.phar install --no-security-blocking
   ```

   The current XAMPP PHP 8.0 setup uses the compatible Dompdf 2.x line. Upgrade
   to PHP 8.1 or newer before moving to a newer Dompdf release; the legacy line
   is retained only for compatibility with this local runtime.

4. Create a MySQL database named `internship_management` and a local database user with access to it.
5. Copy `.env.example` to `.env`, then set the database, SMTP, JWT, and admin access values for the local environment. `config/config.php` loads this file; set `PDFTK_BINARY` there if PDFtk Server is not on the system `PATH`.
6. Make sure the runtime directories are writable by PHP:

   - `cache/`
   - `logs/`
   - `temp/`
   - `uploads/employer_acceptance_templates/`
   - `public/uploads/`
   - `public/uploads/applications/`
   - `public/uploads/avatars/`
   - `public/uploads/evaluations/`
   - `public/uploads/placements/`
   - `public/uploads/reports/`
   - `public/uploads/resumes/`
   - `public/uploads/site/`

7. Open the application at:

   `http://localhost/IMS/public/index.php`

   The login page is at `http://localhost/IMS/auth/login.php`.

8. To complete internships automatically on their end date, create a daily Windows Task Scheduler task. Set the program to `C:\xampp\php\php.exe` and the argument to `"C:\xampp\htdocs\IMS\cron\complete_due_internships.php"`. Schedule it shortly after midnight. The admin internship list also completes any overdue internships when opened.

   Existing databases should also run `database/20261023_employer_supervisor_email.sql` to add the industrial supervisor email field used by employer creation and editing.
   Existing databases must also run `database/20261221_allow_pending_placement_schedule.sql` before students submit placements. It allows supervisor details, internship dates, and academic year to remain unset until administrators assign them.
   To automatically start the shared internship period and notify users, run `database/20261222_add_shared_start_notifications.sql` after the shared-internship reminder migration. Create a Windows Task Scheduler task that runs `C:\xampp\php\php.exe` with the argument `"C:\xampp\htdocs\IMS\cron\send_queued_emails.php"` every minute. This worker starts the current period on its scheduled date, posts dashboard notifications to active users, queues email notifications, and delivers queued email when SMTP is configured. Starting an individual internship also creates a dashboard notification for its student and queues a start email for delivery by this worker. Supervisor assignment also notifies the student on the dashboard and queues an email with the supervisor's name, contact, and email address.

9. Run `database/20261027_supervision_expiry_notifications.sql` and `database/20261222_add_inactive_supervision_status.sql` once to add supervision expiry tracking and the inactive period status. The every-minute `cron/send_queued_emails.php` worker marks expired, unconfirmed periods inactive and sends in-app notifications to the relevant administrators and supervisor. The daily `cron/notify_expired_supervisions.php` task may also remain enabled; processing is idempotent. Only an administrator can extend an expired period from its assignment details.

10. Run `database/20261027_participant_access_extensions.sql` once to enable time-limited access extensions. Keep the daily `complete_due_internships.php` task enabled: completed internships retain participant access for 14 days after the latest internship end date, then students, employers, and university supervisors are blocked from protected system pages and mobile API actions. Main and faculty administrators remain unrestricted and can grant a participant additional access time from **Admin Navbar → Actions → Post-Internship Access** by selecting an expiry date/time and recording a reason. The participant receives an in-app notification and, when SMTP is configured, an email with the access expiry and reason.

11. Run `database/20261027_contact_messages.sql` once to create the Contact Us inbox. Public contact submissions are saved for administrators even if email notification delivery fails. Administrators can review the messages from **Admin Dashboard → Contact Us Inbox**, reply by email, and retry replies that could not be delivered.

12. Run `database/20261028_add_upcoming_internship_cycles.sql` once to enable **Assignments → Upcoming Internship** and cycle-based internship records. Main administrators can record the academic year, target year of study, internship dates, requirements, and student guidance. Saving a cycle emails non-deleted registered student accounts with an email address; the cycle archive shows delivery totals. When starting pending internships, select the matching cycle to save the academic year and year-of-study snapshot on each internship. Cycle pages link to the archived student records; records without a linked cycle remain searchable by academic year in **Internships → All Internships**.

13. Run `database/20261029_faculty_logbook_templates.sql` once to enable faculty-specific weekly logbook formats. Faculty administrators can edit sections and questions from **Faculty Admin Dashboard → Logbook Format**. Students use the format for their faculty, and saved changes also update how existing weekly logbooks are displayed.

14. Run `database/20261029_university_supervisor_evaluations.sql` once to enable the Internship Supervision Score Sheet. University supervisors can save a first and a second supervision score sheet as drafts for each assigned student. Saving also creates or updates an unlocked Coursework Marks draft; lecturers submit that mark separately from **Coursework Marks**. Saving does not send the supervision sheet to faculty review. Existing installations must also run `database/20261030_university_supervisor_evaluation_rounds.sql` once; existing score sheets are retained as the first supervision.

15. Employer evaluation results are submitted to the student's faculty administrator for review. Newly saved lecturer supervision sheets remain drafts and are not included in faculty review or approved-score exports. Students do not see evaluation scores or comments. Main administrators can view and download lecturer results approved by faculty administrators; the main dashboard provides approved-results CSV downloads and the combined marks register. The register shows approved **1st Lecturer supervision**, **2nd Lecturer supervision**, **Employer marks**, and **Combined average** for each student internship. The combined average is calculated from both approved lecturer scores and the approved employer score, and appears only after all three assessments are approved. Evaluation documents are blocked from direct public access and are served only through an authenticated, scope-checked download route.

16. After importing `database/20261023_industry_supervisor_assessment.sql`, `database/20261029_university_supervisor_evaluations.sql` (and `database/20261030_university_supervisor_evaluation_rounds.sql` where needed), `database/20261210_add_internship_marks.sql`, and `database/20261210_add_presentation_scoresheet_rubric.sql`, run `database/20261211_add_evaluation_form_templates.sql`, `database/20261212_expand_evaluation_form_templates.sql`, and `database/20261222_add_university_evaluation_drafts.sql` once to enable versioned, editable evaluation form templates, store section-level scores, and allow lecturer evaluation drafts. Main administrators can publish global or faculty-specific forms, and faculty administrators can publish forms for their faculty, from **Admin Navbar → Actions → Evaluation Form Templates**. Admins can add, remove, reorder, and edit sections and their allocations; the overall totals remain fixed at 40 for employer and university-supervisor forms and 60 for presentation forms. Evaluators enter numeric section scores from zero to each allocation. Published versions apply to future submissions; prior evaluations retain their original form and responses. On **Admin Navbar → Actions → Manage Internship Scoresheets**, use **Publish all eligible results** to publish every unpublished result with all required locked marks in the current administrator scope.

17. Run `database/20261216_add_location_based_attendance.sql` once to add optional employer attendance coordinates (200 m default radius), attendance windows (07:00–10:00 check-in and 16:00–19:00 check-out), the 75% minimum, public-holiday storage, and the attendance table. Configure an employer's coordinates from **Admin Navbar → Users → Employers → Edit Employer** using the map picker or coordinate fields. Configure the schedule and holidays from **Admin Navbar → Actions → Schedule & Attendance Settings**. The map uses Leaflet and OpenStreetMap tiles and needs network access.
18. After the first attendance migration, run `database/20261217_attendance_workflow.sql` once to enable attendance review decisions and student correction requests. Students check in and out from **Student Dashboard → Attendance**; the responsive page requests location only when a student taps a check-in/check-out button and requires HTTPS (except on localhost). During the configured check-in window on working days, the web student area requires a recorded check-in before access; weekends, public holidays, unavailable attendance setup/location, and times outside the check-in window are exempt. If device location cannot be captured, a pending excused-day request lets the student continue while the supervisor reviews it. Supervisors review flagged records and corrections from **Supervisor Navbar → Attendance Review**. Main and faculty administrators can open **Admin Navbar → Actions → Attendance Reports** for filtered reports, student day details, CSV downloads, and charts. Faculty administrators are limited to their faculty. Daily absences are derived from eligible working days and are not inserted as synthetic attendance records. The admin web and mobile dashboards also show attendance summary metrics.
19. Run `database/20261219_employer_dashboard_enhancements.sql` once on existing installations to add company profile verification fields and evaluation rejection feedback. Employers can update their company profile and request verification; main administrators review requests from **Employers → Edit Employer**. The public partner directory shows verified companies and company descriptions. Returned employer evaluations include administrator feedback and can be revised and resubmitted. The employer dashboard also includes application and opportunity metrics, student progress snapshots, and an action queue.

20. Employers can manage one private reusable DOCX or PDF acceptance-letter template from **Employer Dashboard → Acceptance Letter Template**. DOCX templates use `{{student_name}}`, `{{current_date}}`, `{{company_name}}`, and `{{opportunity_title}}`. Fillable PDF templates use text fields named `student_name`, `current_date`, `company_name`, and `opportunity_title`; PDFs without those fields are attached unchanged. PDF field population requires PDFtk Server on the host (configure `PDFTK_BINARY` in `.env` if it is not on `PATH`). Employers can choose the system PDF or company template, preview the selected PDF, and confirm before sending. DOCX conversion is local and requires PHP GD, Zip, XML, and writable `uploads/employer_acceptance_templates/` and `temp/` directories. No database migration is needed for this feature.

21. Run `database/20261224_add_supervisor_messages.sql` once on existing installations. Students can view supervisor contact details and send messages from **Student Navbar → My Supervisor**. New messages appear in the supervisor's dashboard and **Student Messages** inbox.

22. Students can open **Student Dashboard → My submitted logbooks** or **Student Navbar → My Logbooks** to review weekly logbooks, including completed internships, and download every week for an internship together as a PDF. No database migration is needed.

23. After `database/20261224_add_supervisor_messages.sql`, run `database/20261225_add_supervisor_message_replies.sql` once on existing installations. Supervisors can reply to student messages from **Supervisor Navbar → Student Messages**; replies appear in the student's **My Supervisor** conversation and create a dashboard notification.

## Database Status

`database/schema.sql` contains the exported table structure for the current system. Import it before applying the numbered migrations in `database/`. `database/seed.sql` intentionally does not create a default administrator account or credentials. Create accounts only through a reviewed deployment process.

Do not expose the application to users until the schema and migrations are reviewed and unique, non-default credentials are configured.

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
