<?php
require_once dirname(__DIR__) . '/bootstrap.php';
require_once dirname(__DIR__) . '/middleware/verify_token.php';
$user = requireApiUser();
if (($user['role'] ?? '') !== 'student') apiJson(['success' => false, 'message' => 'Student access required.'], 403);
$student = dbFetchOne('SELECT student_id FROM students WHERE user_id = ?', [(int)$user['sub']]);
if (!$student) apiJson(['success' => false, 'message' => 'Student profile not found.'], 404);
$search = trim($_GET['search'] ?? '');
$industry = trim($_GET['industry'] ?? '');
$location = trim($_GET['location'] ?? '');
$savedOnly = ($_GET['saved'] ?? '') === '1';
$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
if ($method === 'POST') {
	$body = apiRequestBody();
	$opportunityId = (int)($body['opportunity_id'] ?? 0);
	if ($opportunityId <= 0) apiJson(['success' => false, 'message' => 'Opportunity is required.'], 422);
	if (!dbFetchOne('SELECT opportunity_id FROM internship_opportunities WHERE opportunity_id = ?', [$opportunityId])) {
		apiJson(['success' => false, 'message' => 'Opportunity not found.'], 404);
	}
	$existing = dbFetchOne(
		'SELECT save_id FROM student_saved_opportunities WHERE student_id = ? AND opportunity_id = ?',
		[(int)$student['student_id'], $opportunityId]
	);
	if ($existing) {
		dbDelete('student_saved_opportunities', 'save_id = ?', [(int)$existing['save_id']]);
		apiJson(['success' => true, 'saved' => false, 'message' => 'Opportunity removed from saved items.']);
	}
	dbInsert('student_saved_opportunities', ['student_id' => (int)$student['student_id'], 'opportunity_id' => $opportunityId, 'created_at' => date('Y-m-d H:i:s')]);
	apiJson(['success' => true, 'saved' => true, 'message' => 'Opportunity saved.']);
}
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
$ifIndustry = '';
if ($industry !== '') {
	$where .= ' AND e.industry = ?';
	$params[] = $industry;
}
if ($location !== '') {
	$where .= ' AND o.location LIKE ?';
	$params[] = '%' . $location . '%';
}
if ($savedOnly) {
	$where .= ' AND EXISTS (SELECT 1 FROM student_saved_opportunities s WHERE s.opportunity_id = o.opportunity_id AND s.student_id = ?)';
	$params[] = (int)$student['student_id'];
}
$opportunities = dbFetchAll(
	"SELECT o.opportunity_id, o.title, o.description, o.slots_available, o.academic_year,
			o.start_date, o.end_date, o.location, o.application_deadline, {$applicationUrlField},
			e.company_name, e.industry,
			(SELECT COUNT(*) FROM internships i WHERE i.opportunity_id = o.opportunity_id AND i.is_deleted = 0) AS assigned_count,
			(SELECT a.status FROM applications a WHERE a.opportunity_id = o.opportunity_id AND a.student_id = ? LIMIT 1) AS application_status,
			EXISTS (SELECT 1 FROM student_saved_opportunities s WHERE s.opportunity_id = o.opportunity_id AND s.student_id = ?) AS is_saved
	 FROM internship_opportunities o JOIN employers e ON o.employer_id = e.employer_id
	 WHERE {$where} ORDER BY o.created_at DESC",
	array_merge([(int)$student['student_id'], (int)$student['student_id']], $params)
);
$hasActiveInternship = (bool)dbFetchOne(
	"SELECT internship_id FROM internships WHERE student_id = ? AND status IN ('pending', 'in_progress', 'active') AND is_deleted = 0 LIMIT 1",
	[(int)$student['student_id']]
);
foreach ($opportunities as &$opportunity) {
	$opportunity['available_slots'] = max(0, (int)$opportunity['slots_available'] - (int)$opportunity['assigned_count']);
	$opportunity['can_apply'] = !$hasActiveInternship && empty($opportunity['application_status']) && $opportunity['available_slots'] > 0;
	$opportunity['days_until_deadline'] = $opportunity['application_deadline']
		? (int)round((strtotime((string)$opportunity['application_deadline']) - strtotime('today')) / 86400)
		: null;
	$opportunity['is_saved'] = (bool)$opportunity['is_saved'];
}
unset($opportunity);
$industries = dbFetchAll(
	"SELECT DISTINCT e.industry
	 FROM internship_opportunities o JOIN employers e ON o.employer_id = e.employer_id
	 WHERE o.status = 'open' AND e.industry IS NOT NULL AND e.industry != ''
	 ORDER BY e.industry"
);
apiJson(['success' => true, 'opportunities' => $opportunities, 'industries' => $industries, 'has_active_internship' => $hasActiveInternship]);
