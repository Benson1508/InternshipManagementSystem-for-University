<?php
require_once dirname(__DIR__) . '/bootstrap.php';
require_once dirname(__DIR__) . '/middleware/verify_token.php';
$user = requireApiUser();
if (($user['role'] ?? '') !== 'student') apiJson(['success' => false, 'message' => 'Student access required.'], 403);
$student = dbFetchOne('SELECT student_id FROM students WHERE user_id = ?', [(int)$user['sub']]);
if (!$student) apiJson(['success' => false, 'message' => 'Student profile not found.'], 404);
$applications = dbFetchAll(
    "SELECT a.application_id, a.status, a.cover_note, a.rejection_reason, a.submitted_at, a.reviewed_at,
            o.title AS opportunity_title, o.academic_year, o.start_date, o.end_date, o.location,
            e.company_name,
            (SELECT COUNT(*) FROM application_documents d WHERE d.application_id = a.application_id) AS document_count
     FROM applications a JOIN internship_opportunities o ON a.opportunity_id = o.opportunity_id
     JOIN employers e ON o.employer_id = e.employer_id
     WHERE a.student_id = ? ORDER BY a.submitted_at DESC",
    [(int)$student['student_id']]
);
foreach ($applications as &$application) {
    $status = (string)$application['status'];
    $application['timeline'] = [
        ['key' => 'submitted', 'label' => 'Submitted', 'complete' => true, 'date' => $application['submitted_at']],
        ['key' => 'under_review', 'label' => 'Under review', 'complete' => in_array($status, ['under_review', 'approved', 'rejected'], true), 'date' => $status === 'under_review' ? $application['reviewed_at'] : null],
        ['key' => 'decision', 'label' => $status === 'rejected' ? 'Not successful' : 'Decision', 'complete' => in_array($status, ['approved', 'rejected'], true), 'date' => $application['reviewed_at']],
    ];
    $application['status_log'] = dbFetchAll(
        "SELECT old_status, new_status, note, changed_at
         FROM application_status_log
         WHERE application_id = ?
         ORDER BY changed_at ASC, log_id ASC",
        [(int)$application['application_id']]
    );
}
unset($application);
apiJson(['success' => true, 'applications' => $applications]);