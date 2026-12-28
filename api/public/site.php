<?php
require_once dirname(__DIR__) . '/bootstrap.php';
require_once dirname(__DIR__, 2) . '/includes/settings_helper.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    apiJson(['success' => false, 'message' => 'GET is required.'], 405);
}

$settings = getSiteSettings();
$activeInternships = (int)dbFetchValue(
    "SELECT COUNT(*) FROM internships
     WHERE status IN ('pending', 'in_progress')
       AND start_date <= CURDATE()
       AND end_date >= CURDATE()
       AND is_deleted = 0"
);

apiJson([
    'success' => true,
    'site' => [
        'name' => $settings['site_name'] ?? DEFAULT_SITE_NAME,
        'motto' => $settings['site_motto'] ?? DEFAULT_MOTTO,
        'logo_url' => getSiteLogoUrl(),
    ],
    'stats' => [
        'total_students' => (int)dbCount('students'),
        'total_employers' => (int)dbCount('employers'),
        'total_internships' => (int)dbCount('internships', 'is_deleted = 0'),
        'active_internships' => $activeInternships,
        'completed_internships' => (int)dbCount('internships', 'status = ? AND is_deleted = 0', ['completed']),
    ],
    'featured_opportunities' => dbFetchAll(
        "SELECT o.opportunity_id, o.title, o.description, o.academic_year,
                o.slots_available, e.company_name
         FROM internship_opportunities o
         JOIN employers e ON e.employer_id = o.employer_id
         WHERE o.status = 'open'
           AND (o.application_deadline IS NULL OR o.application_deadline >= CURDATE())
         ORDER BY o.created_at DESC
         LIMIT 3"
    ),
    'partners' => dbFetchAll(
        "SELECT company_name, industry, website FROM employers
         WHERE consent_listed = 1
            OR EXISTS (
                SELECT 1 FROM internship_opportunities o
                WHERE o.employer_id = employers.employer_id AND o.status = 'open'
                  AND (o.application_deadline IS NULL OR o.application_deadline >= CURDATE())
            )
         ORDER BY company_name
         LIMIT 6"
    ),
]);
