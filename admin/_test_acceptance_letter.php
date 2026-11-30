<?php
// admin/_test_acceptance_letter.php
// TEMPORARY test harness for the acceptance letter generator.
// DELETE this file once Round 2 is verified.

define('REQUIRE_LOGIN', true);
define('REQUIRE_ADMIN', true);

require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/auth_check.php';
require_once dirname(__DIR__) . '/includes/acceptance_letter.php';

header('Content-Type: text/plain; charset=utf-8');

echo "Acceptance Letter — Round 2 Test\n";
echo "================================\n\n";

// 1. Which approved applications exist?
$rows = dbFetchAll(
    "SELECT a.application_id, a.status, s.full_name AS student_name,
            o.title AS position, e.company_name
     FROM applications a
     JOIN students s                 ON a.student_id     = s.student_id
     JOIN internship_opportunities o ON a.opportunity_id = o.opportunity_id
     JOIN employers e                ON o.employer_id    = e.employer_id
     ORDER BY a.application_id DESC
     LIMIT 20"
);

if (empty($rows)) {
    echo "No applications in the database yet.\n";
    echo "Create one first (any status), then re-run this test.\n";
    exit;
}

echo "Applications found:\n";
foreach ($rows as $r) {
    echo "  #{$r['application_id']}  [{$r['status']}]  {$r['student_name']}  →  {$r['position']} @ {$r['company_name']}\n";
}
echo "\n";

// 2. Try to generate one for the first APPROVED application
$approvedId = null;
foreach ($rows as $r) {
    if ($r['status'] === 'approved') {
        $approvedId = (int)$r['application_id'];
        break;
    }
}

if ($approvedId === null) {
    echo "No approved application found.\n";
    echo "Manually set one row to status='approved' first:\n";
    echo "    UPDATE applications SET status='approved', reviewed_at=NOW() WHERE application_id = <id>;\n";
    exit;
}

echo "Generating acceptance letter for application #$approvedId ...\n\n";

$result = generateAcceptanceLetter($approvedId);

echo "Result:\n";
print_r($result);

if ($result['success']) {
    echo "\n SUCCESS\n";
    echo "Open the PDF at: {$result['url']}\n";
    echo "Also check on disk: " . APPLICATION_UPLOAD_PATH . "/{$result['path']}\n";
} else {
    echo "\n FAILED: {$result['message']}\n";
}