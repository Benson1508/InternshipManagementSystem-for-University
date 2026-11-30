<?php
require_once dirname(__DIR__) . '/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    apiJson(['success' => false, 'message' => 'GET is required.'], 405);
}

$search = trim((string)($_GET['search'] ?? ''));
$where = "o.status = 'open' AND (o.application_deadline IS NULL OR o.application_deadline >= CURDATE())";
$params = [];
if ($search !== '') {
    $where .= ' AND (o.title LIKE ? OR o.description LIKE ? OR e.company_name LIKE ? OR o.location LIKE ?)';
    $term = '%' . $search . '%';
    array_push($params, $term, $term, $term, $term);
}

$opportunities = dbFetchAll(
    "SELECT o.opportunity_id, o.title, o.description, o.academic_year,
            o.slots_available, o.start_date, o.end_date, o.location,
            e.company_name, e.industry
     FROM internship_opportunities o
     JOIN employers e ON e.employer_id = o.employer_id
     WHERE {$where}
     ORDER BY o.created_at DESC",
    $params
);

apiJson(['success' => true, 'opportunities' => $opportunities]);
