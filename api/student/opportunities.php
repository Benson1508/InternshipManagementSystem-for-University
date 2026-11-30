<?php
require_once dirname(__DIR__) . '/bootstrap.php';
require_once dirname(__DIR__) . '/middleware/verify_token.php';
$user = requireApiUser();
if (($user['role'] ?? '') !== 'student') apiJson(['success' => false, 'message' => 'Student access required.'], 403);
$student = dbFetchOne('SELECT student_id FROM students WHERE user_id = ?', [(int)$user['sub']]);
if (!$student) apiJson(['success' => false, 'message' => 'Student profile not found.'], 404);
$search = trim($_GET['search'] ?? '');
$hasApplicationUrlColumn = (bool)dbFetchValue(
	"SELECT COUNT(*) FROM information_schema.columns
	 WHERE table_schema = DATABASE()
	   AND table_name = 'internship_opportunities'
	   AND column_name = 'application_url'"
);
$applicationUrlField = $hasApplicationUrlColumn ? 'o.application_url' : 'NULL AS application_url';
$params = [];
$where = "o.status = 'open' AND (o.application_deadline IS NULL OR o.application_deadline >= CURDATE())";
if ($search !== '') {
	$where .= ' AND (o.title LIKE ? OR o.description LIKE ? OR e.company_name LIKE ?)';
	$needle = '%' . $search . '%';
	array_push($params, $needle, $needle, $needle);
}
$opportunities = dbFetchAll(
	"SELECT o.opportunity_id, o.title, o.description, o.slots_available, o.academic_year,
			o.start_date, o.end_date, o.location, o.application_deadline, {$applicationUrlField},
			e.company_name, e.industry,
			(SELECT COUNT(*) FROM internships i WHERE i.opportunity_id = o.opportunity_id AND i.is_deleted = 0) AS assigned_count,
			(SELECT a.status FROM applications a WHERE a.opportunity_id = o.opportunity_id AND a.student_id = ? LIMIT 1) AS application_status
	 FROM internship_opportunities o JOIN employers e ON o.employer_id = e.employer_id
	 WHERE {$where} ORDER BY o.created_at DESC",
	array_merge([(int)$student['student_id']], $params)
);
$hasActiveInternship = (bool)dbFetchOne(
	"SELECT internship_id FROM internships WHERE student_id = ? AND status IN ('pending', 'in_progress') AND is_deleted = 0 LIMIT 1",
	[(int)$student['student_id']]
);
foreach ($opportunities as &$opportunity) {
	$opportunity['available_slots'] = max(0, (int)$opportunity['slots_available'] - (int)$opportunity['assigned_count']);
	$opportunity['can_apply'] = !$hasActiveInternship && empty($opportunity['application_status']) && $opportunity['available_slots'] > 0;
}
unset($opportunity);
apiJson(['success' => true, 'opportunities' => $opportunities, 'has_active_internship' => $hasActiveInternship]);
