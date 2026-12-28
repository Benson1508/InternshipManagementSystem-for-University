<?php
require_once dirname(__DIR__) . '/bootstrap.php';
require_once dirname(__DIR__) . '/middleware/verify_token.php';
require_once dirname(__DIR__, 2) . '/includes/notify.php';

$token = requireApiUser();
if (empty($token['is_admin'])) apiJson(['success' => false, 'message' => 'Administrator access required.'], 403);
$facultyScope = ($token['admin_scope'] ?? null) === 'faculty' ? (int)($token['faculty_id'] ?? 0) : null;

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $scopeSql = $facultyScope === null ? '' : ' WHERE faculty_id = ' . $facultyScope;
    $employerSql = $facultyScope === null
        ? 'SELECT employer_id, company_name FROM employers ORDER BY company_name'
        : "SELECT DISTINCT e.employer_id, e.company_name FROM employers e
           WHERE EXISTS (
               SELECT 1 FROM internship_opportunities o
               WHERE o.employer_id = e.employer_id AND o.status = 'open'
                 AND (o.application_deadline IS NULL OR o.application_deadline >= CURDATE())
           ) OR EXISTS (
               SELECT 1 FROM internships i
               JOIN students s ON s.student_id = i.student_id
               WHERE i.employer_id = e.employer_id AND i.is_deleted = 0 AND s.faculty_id = {$facultyScope}
           )
           ORDER BY e.company_name";
    $eligibleStudentFilter = "u.status = 'active' AND u.is_deleted = 0
        AND NOT EXISTS (
            SELECT 1 FROM internships i
            WHERE i.student_id = s.student_id
              AND i.status IN ('pending', 'in_progress')
              AND i.is_deleted = 0
        )";
    $eligibleStudentParams = [];
    if ($facultyScope !== null) {
        $eligibleStudentFilter .= ' AND s.faculty_id = ?';
        $eligibleStudentParams[] = $facultyScope;
    }
    apiJson([
        'success' => true,
        'faculties' => dbFetchAll('SELECT faculty_id, faculty_name FROM faculties' . $scopeSql . ' ORDER BY faculty_name'),
        'courses' => dbFetchAll("SELECT DISTINCT course FROM students WHERE TRIM(course) <> '' ORDER BY course"),
        'employers' => dbFetchAll($employerSql),
        'students' => dbFetchAll('SELECT student_id, full_name, student_number, faculty_id FROM students' . $scopeSql . ' ORDER BY full_name LIMIT 100'),
        'opportunities' => dbFetchAll(
            "SELECT o.opportunity_id, o.title, o.employer_id, o.slots_available, o.academic_year, e.company_name
             FROM internship_opportunities o
             JOIN employers e ON e.employer_id = o.employer_id
             WHERE o.status = 'open' AND o.slots_available > 0
               AND (o.application_deadline IS NULL OR o.application_deadline >= CURDATE())
             ORDER BY o.title"
        ),
        'eligible_student_count' => (int)dbFetchValue(
            "SELECT COUNT(*) FROM students s JOIN users u ON u.user_id = s.user_id WHERE {$eligibleStudentFilter}",
            $eligibleStudentParams
        ),
        'permissions' => [
            'can_manage_faculties' => $facultyScope === null,
            'can_create_employers' => $facultyScope === null,
            'can_manage_supervisors' => $facultyScope === null,
            'can_manage_opportunities' => $facultyScope === null,
        ],
        'placements' => dbFetchAll(
            "SELECT p.placement_id, p.status, p.submitted_at, s.full_name AS student_name, s.student_number
             FROM internship_placements p JOIN students s ON p.student_id = s.student_id
             " . ($facultyScope === null ? '' : 'WHERE s.faculty_id = ' . $facultyScope) . " ORDER BY p.submitted_at DESC LIMIT 100"
        ),
    ]);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') apiJson(['success' => false, 'message' => 'POST is required.'], 405);
$body = apiRequestBody();
$action = $body['action'] ?? '';

try {
    if ($action === 'bulk_assign') {
        $opportunityId = (int)($body['opportunity_id'] ?? 0);
        if ($opportunityId <= 0) apiJson(['success' => false, 'message' => 'Select an open opportunity.'], 422);

        $eligibleSql = "SELECT s.student_id, s.full_name, s.student_number
                        FROM students s
                        JOIN users u ON u.user_id = s.user_id
                        WHERE u.status = 'active' AND u.is_deleted = 0
                          AND NOT EXISTS (
                              SELECT 1 FROM internships i
                              WHERE i.student_id = s.student_id
                                AND i.status IN ('pending', 'in_progress')
                                AND i.is_deleted = 0
                          )";
        $eligibleParams = [];
        if ($facultyScope !== null) {
            $eligibleSql .= ' AND s.faculty_id = ?';
            $eligibleParams[] = $facultyScope;
        }

        db()->beginTransaction();
        $opportunity = dbFetchOne(
            "SELECT o.opportunity_id, o.employer_id, o.title, o.description,
                    o.slots_available, o.academic_year, o.start_date, o.end_date,
                    o.location, o.supervisor_name, o.supervisor_email, o.status,
                    e.company_name
             FROM internship_opportunities o
             JOIN employers e ON e.employer_id = o.employer_id
             WHERE o.opportunity_id = ?
               AND (o.application_deadline IS NULL OR o.application_deadline >= CURDATE())
             FOR UPDATE",
            [$opportunityId]
        );
        if (!$opportunity || $opportunity['status'] !== 'open') {
            db()->rollBack();
            apiJson(['success' => false, 'message' => 'This opportunity is no longer open. Refresh and select an available opportunity.'], 422);
        }
        if ((int)$opportunity['slots_available'] <= 0) {
            db()->rollBack();
            apiJson(['success' => false, 'message' => 'This opportunity has no remaining slots.'], 422);
        }
        if (
            empty($opportunity['start_date'])
            || empty($opportunity['end_date'])
            || !validateDate($opportunity['start_date'])
            || !validateDate($opportunity['end_date'])
            || !validateDateNotInPast($opportunity['start_date'])
            || !validateDateNotInPast($opportunity['end_date'])
            || strtotime($opportunity['end_date']) <= strtotime($opportunity['start_date'])
            || trim((string)$opportunity['location']) === ''
            || trim((string)$opportunity['supervisor_name']) === ''
            || !validateEmail($opportunity['supervisor_email'])
        ) {
            db()->rollBack();
            apiJson(['success' => false, 'message' => 'This opportunity needs valid dates, a location, and workplace supervisor details before students can be assigned.'], 422);
        }

        $students = dbFetchAll($eligibleSql . ' ORDER BY s.student_id FOR UPDATE', $eligibleParams);
        if (!$students) {
            db()->rollBack();
            apiJson(['success' => false, 'message' => 'There are no eligible active students without a pending or in-progress internship.'], 422);
        }
        $capacity = (int)$opportunity['slots_available'];
        $assignedStudents = array_slice($students, 0, $capacity);
        $skippedCount = max(0, count($students) - count($assignedStudents));
        $notifications = [];
        foreach ($assignedStudents as $student) {
            $internshipId = (int)dbInsert('internships', [
                'student_id' => (int)$student['student_id'],
                'employer_id' => (int)$opportunity['employer_id'],
                'opportunity_id' => (int)$opportunity['opportunity_id'],
                'title' => $opportunity['title'],
                'description' => $opportunity['description'],
                'academic_year' => $opportunity['academic_year'],
                'start_date' => $opportunity['start_date'],
                'end_date' => $opportunity['end_date'],
                'location' => $opportunity['location'],
                'supervisor_name' => $opportunity['supervisor_name'],
                'supervisor_email' => $opportunity['supervisor_email'],
                'status' => 'pending',
                'is_deleted' => 0,
                'created_at' => date('Y-m-d H:i:s'),
            ]);
            if ($internshipId <= 0) throw new RuntimeException('An internship record could not be created.');

            $slotUpdate = db()->prepare(
                "UPDATE internship_opportunities
                 SET slots_available = slots_available - 1
                 WHERE opportunity_id = ? AND status = 'open' AND slots_available > 0
                   AND (application_deadline IS NULL OR application_deadline >= CURDATE())"
            );
            $slotUpdate->execute([(int)$opportunity['opportunity_id']]);
            if ($slotUpdate->rowCount() !== 1) throw new RuntimeException('Opportunity capacity changed during assignment.');

            logAction(
                (int)$token['sub'],
                'assigned_internship',
                'internship',
                $internshipId,
                "Bulk assigned {$student['full_name']} ({$student['student_number']}) to {$opportunity['title']}"
            );
            $notifications[] = ['internship_id' => $internshipId, 'student_id' => (int)$student['student_id']];
        }
        db()->commit();

        foreach ($notifications as $notification) {
            if (function_exists('notifyInternshipAssigned')) {
                notifyInternshipAssigned(
                    $notification['internship_id'],
                    $notification['student_id'],
                    $opportunity['company_name'],
                    $opportunity['title'],
                    $opportunity['start_date']
                );
            }
        }
        $assignedCount = count($assignedStudents);
        apiJson([
            'success' => true,
            'message' => $assignedCount . ' student' . ($assignedCount === 1 ? '' : 's') . ' assigned as pending. Use Start All Pending when ready to activate them.'
                . ($skippedCount > 0 ? ' ' . $skippedCount . ' eligible student(s) were not assigned because the opportunity had no remaining slots.' : ''),
            'assigned_count' => $assignedCount,
            'skipped_count' => $skippedCount,
        ]);
    }

    if ($action === 'create_faculty') {
        if ($facultyScope !== null) apiJson(['success' => false, 'message' => 'Only main admins can create faculties.'], 403);
        $name = trim($body['faculty_name'] ?? '');
        if (mb_strlen($name) < 3) apiJson(['success' => false, 'message' => 'Faculty name must be at least 3 characters.'], 422);
        if (dbFetchOne('SELECT faculty_id FROM faculties WHERE faculty_name = ?', [$name])) apiJson(['success' => false, 'message' => 'That faculty already exists.'], 422);
        $id = dbInsert('faculties', ['faculty_name' => $name, 'created_at' => date('Y-m-d H:i:s')]);
        logAction((int)$token['sub'], 'created_faculty', 'faculty', $id, "Created faculty: {$name}");
        apiJson(['success' => true, 'message' => 'Faculty created.', 'id' => (int)$id], 201);
    }

    if ($action === 'create_user') {
        $role = $body['role'] ?? '';
        $email = trim($body['email'] ?? '');
        if (!in_array($role, ['employer', 'student'], true) || !validateEmail($email)) apiJson(['success' => false, 'message' => 'Select student or employer and provide a valid email. Administrator access can only be granted to university supervisors.'], 422);
        if (getUserByEmail($email)) apiJson(['success' => false, 'message' => 'A user with this email already exists.'], 422);
        $userData = ['created_by' => (int)$token['sub']];
        $studentData = null;
        $employerData = null;
        if ($role === 'student') {
            $studentFaculty = (int)($body['faculty_id'] ?? 0);
            if ($facultyScope !== null) $studentFaculty = $facultyScope;
            $studentNumber = trim($body['student_number'] ?? '');
            $registrationNumber = strtoupper(trim($body['registration_number'] ?? ''));
            $fullName = trim($body['full_name'] ?? '');
            $course = trim($body['course'] ?? '');
            $phone = trim($body['phone'] ?? '');
            if (!validateStudentNumber($studentNumber) || !validateRegistrationNumber($registrationNumber) || $fullName === '' || $course === '' || !$studentFaculty || !validatePhone($phone)) apiJson(['success' => false, 'message' => 'Complete all student fields and select a valid faculty.'], 422);
            if (dbFetchOne('SELECT student_id FROM students WHERE student_number = ?', [$studentNumber]) || dbFetchOne('SELECT student_id FROM students WHERE registration_number = ?', [$registrationNumber])) apiJson(['success' => false, 'message' => 'Student or registration number already exists.'], 422);
            if (!dbFetchOne('SELECT faculty_id FROM faculties WHERE faculty_id = ?', [$studentFaculty])) apiJson(['success' => false, 'message' => 'Faculty not found.'], 422);
            $studentData = ['student_number' => $studentNumber, 'registration_number' => $registrationNumber, 'full_name' => $fullName, 'course' => $course, 'faculty_id' => $studentFaculty, 'phone' => $phone, 'email' => $email, 'created_at' => date('Y-m-d H:i:s')];
        } elseif ($role === 'employer') {
            if ($facultyScope !== null) apiJson(['success' => false, 'message' => 'Faculty admins cannot create employers.'], 403);
            $company = trim($body['company_name'] ?? '');
            $industry = trim($body['industry'] ?? '');
            $contactName = trim($body['contact_name'] ?? '');
            $phone = trim($body['phone'] ?? '');
            if ($company === '' || $industry === '' || $contactName === '' || !validatePhone($phone)) apiJson(['success' => false, 'message' => 'Company, industry, contact name, and valid phone are required.'], 422);
            $employerData = ['company_name' => $company, 'industry' => $industry, 'contact_name' => $contactName, 'contact_email' => $email, 'contact_phone' => $phone, 'website' => trim($body['website'] ?? '') ?: null, 'address' => trim($body['address'] ?? '') ?: null, 'consent_listed' => !empty($body['consent_listed']) ? 1 : 0, 'added_by_admin_id' => (int)$token['sub'], 'created_at' => date('Y-m-d H:i:s')];
        }
        db()->beginTransaction();
        $created = createUserWithTempPassword($email, $role, $userData);
        $userId = (int)$created['user_id'];
        if ($studentData !== null) dbInsert('students', ['user_id' => $userId] + $studentData);
        if ($employerData !== null) dbInsert('employers', ['user_id' => $userId] + $employerData);
        logAction((int)$token['sub'], 'created_user', 'user', $userId, "Created {$role}: {$email}");
        db()->commit();
        apiJson(['success' => true, 'message' => 'User created. Share the temporary password securely.', 'temporary_password' => $created['temp_password'], 'user_id' => $userId], 201);
    }

    if ($action === 'create_supervisor') {
        $name = trim($body['full_name'] ?? '');
        $email = strtolower(trim($body['email'] ?? ''));
        $faculty = (int)($body['faculty_id'] ?? 0);
        if ($facultyScope !== null) apiJson(['success' => false, 'message' => 'Only main admins can add university supervisors.'], 403);
        if ($name === '' || !validateEmail($email) || getUserByEmail($email)) apiJson(['success' => false, 'message' => 'Provide a name and a unique valid email.'], 422);
        if ($faculty && !dbFetchOne('SELECT faculty_id FROM faculties WHERE faculty_id = ?', [$faculty])) apiJson(['success' => false, 'message' => 'Faculty not found.'], 422);
        db()->beginTransaction();
        $created = createUserWithTempPassword($email, 'supervisor', ['full_name' => trim(($body['title'] ?? '') . ' ' . $name), 'created_by' => (int)$token['sub']]);
        $staffId = trim($body['staff_id'] ?? '') ?: generateStaffId();
        $supervisorId = dbInsert('university_supervisors', ['user_id' => (int)$created['user_id'], 'full_name' => $name, 'staff_id' => $staffId, 'email' => $email, 'phone' => trim($body['phone'] ?? '') ?: null, 'department' => trim($body['department'] ?? '') ?: null, 'faculty_id' => $faculty ?: null, 'title' => trim($body['title'] ?? '') ?: null, 'status' => 'active', 'created_at' => date('Y-m-d H:i:s')]);
        logAction((int)$token['sub'], 'created_supervisor', 'supervisor', $supervisorId, 'Created supervisor ' . $email);
        db()->commit();
        require_once BASE_PATH . '/includes/mailer.php';
        sendWelcomeEmail(
            $email,
            trim(($body['title'] ?? '') . ' ' . $name),
            'supervisor',
            $created['temp_password'],
            null,
            $staffId
        );
        apiJson(['success' => true, 'message' => 'Supervisor created. Share the temporary password securely.', 'staff_id' => $staffId, 'temporary_password' => $created['temp_password']], 201);
    }

    if ($action === 'create_opportunity') {
        if ($facultyScope !== null) apiJson(['success' => false, 'message' => 'Only main admins can create internship opportunities.'], 403);
        $employerMode = $body['employer_mode'] ?? 'existing';
        $employerId = (int)($body['employer_id'] ?? 0);
        $temporaryPassword = null;
        $newEmployer = null;
        if ($employerMode === 'new') {
            $companyName = trim($body['company_name'] ?? '');
            $industry = trim($body['industry'] ?? '');
            $contactName = trim($body['contact_name'] ?? '');
            $contactEmail = strtolower(trim($body['contact_email'] ?? ''));
            $contactPhone = trim($body['contact_phone'] ?? '');
            if ($companyName === '' || $industry === '' || $contactName === '' || !validateEmail($contactEmail) || !validatePhone($contactPhone)) {
                apiJson(['success' => false, 'message' => 'Complete the organization, industry, contact name, valid email, and valid phone.'], 422);
            }
            if (getUserByEmail($contactEmail)) apiJson(['success' => false, 'message' => 'That contact email is already registered. Select the existing employer instead.'], 422);
            $newEmployer = [
                'company_name' => $companyName,
                'industry' => $industry,
                'contact_name' => $contactName,
                'contact_email' => $contactEmail,
                'contact_phone' => $contactPhone,
                'website' => trim($body['website'] ?? '') ?: null,
                'address' => trim($body['address'] ?? '') ?: null,
                'consent_listed' => !empty($body['consent_listed']) ? 1 : 0,
            ];
        } elseif ($employerMode !== 'existing' || !$employerId || !dbFetchOne('SELECT employer_id FROM employers WHERE employer_id = ?', [$employerId])) {
            apiJson(['success' => false, 'message' => 'Select a valid existing employer or choose New organization.'], 422);
        }

        $start = trim($body['start_date'] ?? '');
        $end = trim($body['end_date'] ?? '');
        $applicationDeadline = trim($body['application_deadline'] ?? '');
        $applicationUrl = trim($body['application_url'] ?? '');
        $academicYear = trim($body['academic_year'] ?? '');
        if (!preg_match('/^(\d{4})\/(\d{4})$/', $academicYear, $yearParts) || (int)$yearParts[1] < 2026 || (int)$yearParts[2] !== (int)$yearParts[1] + 1) {
            apiJson(['success' => false, 'message' => 'Select an academic year from 2026/2027 onward.'], 422);
        }
        if (trim($body['title'] ?? '') === '' || mb_strlen(trim($body['description'] ?? '')) < 20 || !validateDateNotInPast($start) || !validateDateNotInPast($end) || strtotime($end) <= strtotime($start) || trim($body['location'] ?? '') === '' || trim($body['supervisor_name'] ?? '') === '' || !validateEmail($body['supervisor_email'] ?? '')) apiJson(['success' => false, 'message' => 'Complete the position, description, academic year, valid start/end dates that are today or later, location, and supervisor fields.'], 422);
        if (!validateDateNotInPast($applicationDeadline)) apiJson(['success' => false, 'message' => 'Choose an application deadline that is today or later.'], 422);
        if ($applicationUrl !== '') {
            $applicationUrlParts = parse_url($applicationUrl);
            if (filter_var($applicationUrl, FILTER_VALIDATE_URL) === false
                || strlen($applicationUrl) > 2048
                || !is_array($applicationUrlParts)
                || !isset($applicationUrlParts['scheme'])
                || !in_array(strtolower($applicationUrlParts['scheme']), ['http', 'https'], true)) {
                apiJson(['success' => false, 'message' => 'Enter a valid application link beginning with http:// or https://.'], 422);
            }
        }
        $slots = (int)($body['slots_available'] ?? 0);
        if ($slots < 1 || $slots > 100) apiJson(['success' => false, 'message' => 'Slots must be between 1 and 100.'], 422);

        db()->beginTransaction();
        if ($newEmployer !== null) {
            $created = createUserWithTempPassword($newEmployer['contact_email'], 'employer', ['created_by' => (int)$token['sub']]);
            if (!$created) throw new Exception('Employer account could not be created.');
            $temporaryPassword = $created['temp_password'] ?? null;
            $employerId = (int)dbInsert('employers', [
                'user_id' => (int)$created['user_id'],
                'company_name' => $newEmployer['company_name'],
                'industry' => $newEmployer['industry'],
                'contact_name' => $newEmployer['contact_name'],
                'contact_email' => $newEmployer['contact_email'],
                'contact_phone' => $newEmployer['contact_phone'],
                'website' => $newEmployer['website'],
                'address' => $newEmployer['address'],
                'consent_listed' => $newEmployer['consent_listed'],
                'added_by_admin_id' => (int)$token['sub'],
                'created_at' => date('Y-m-d H:i:s'),
            ]);
            logAction((int)$token['sub'], 'created_employer', 'employer', $employerId, 'Created organization while posting opportunity: ' . $newEmployer['company_name']);
        }
        $id = dbInsert('internship_opportunities', ['employer_id' => $employerId, 'title' => trim($body['title']), 'description' => trim($body['description']), 'slots_available' => $slots, 'academic_year' => $academicYear, 'application_deadline' => $applicationDeadline, 'application_url' => $applicationUrl ?: null, 'start_date' => $start, 'end_date' => $end, 'location' => trim($body['location']), 'supervisor_name' => trim($body['supervisor_name']), 'supervisor_email' => trim($body['supervisor_email']), 'status' => 'open', 'posted_by' => (int)$token['sub'], 'created_at' => date('Y-m-d H:i:s')]);
        logAction((int)$token['sub'], 'created_opportunity', 'opportunity', $id, 'Created mobile opportunity');
        db()->commit();
        apiJson(['success' => true, 'message' => $temporaryPassword ? 'Opportunity posted and organization account created.' : 'Opportunity posted.', 'id' => (int)$id, 'temporary_password' => $temporaryPassword], 201);
    }

    if ($action === 'assign_internship') {
        $studentId = (int)($body['student_id'] ?? 0);
        $employerId = (int)($body['employer_id'] ?? 0);
        $startDate = trim($body['start_date'] ?? '');
        $endDate = trim($body['end_date'] ?? '');
        $title = trim($body['title'] ?? '');
        $supervisorEmail = trim($body['supervisor_email'] ?? '');
        if (!$studentId || !$employerId || $title === '' || empty($body['academic_year']) || !validateDateNotInPast($startDate) || !validateDateNotInPast($endDate) || strtotime($endDate) <= strtotime($startDate) || empty($body['location']) || empty($body['supervisor_name']) || !validateEmail($supervisorEmail)) apiJson(['success' => false, 'message' => 'Complete all required internship fields with dates that are today or later, and provide a valid supervisor email.'], 422);
        if ($facultyScope !== null && !dbFetchOne('SELECT student_id FROM students WHERE student_id = ? AND faculty_id = ?', [$studentId, $facultyScope])) apiJson(['success' => false, 'message' => 'Student is outside your faculty.'], 403);
        if (!dbFetchOne('SELECT employer_id FROM employers WHERE employer_id = ?', [$employerId])) apiJson(['success' => false, 'message' => 'Employer not found.'], 422);
        if (dbFetchOne("SELECT internship_id FROM internships WHERE student_id = ? AND status IN ('pending','in_progress') AND is_deleted = 0", [$studentId])) apiJson(['success' => false, 'message' => 'Student already has a pending or active internship.'], 422);
        $opportunityId = !empty($body['opportunity_id']) ? (int)$body['opportunity_id'] : null;
        if ($opportunityId) {
            $opportunity = dbFetchOne("SELECT slots_available, status, employer_id FROM internship_opportunities WHERE opportunity_id = ? AND (application_deadline IS NULL OR application_deadline >= CURDATE())", [$opportunityId]);
            $assigned = (int)dbFetchValue('SELECT COUNT(*) FROM internships WHERE opportunity_id = ? AND is_deleted = 0', [$opportunityId]);
            if (!$opportunity || $opportunity['status'] !== 'open' || (int)$opportunity['employer_id'] !== $employerId || (int)$opportunity['slots_available'] <= $assigned) apiJson(['success' => false, 'message' => 'Selected opportunity is unavailable or has no slots.'], 422);
        }
        db()->beginTransaction();
        $id = dbInsert('internships', ['student_id' => $studentId, 'employer_id' => $employerId, 'opportunity_id' => $opportunityId, 'title' => $title, 'description' => trim($body['description'] ?? ''), 'academic_year' => trim($body['academic_year']), 'start_date' => $startDate, 'end_date' => $endDate, 'location' => trim($body['location']), 'supervisor_name' => trim($body['supervisor_name']), 'supervisor_email' => $supervisorEmail, 'status' => 'pending', 'is_deleted' => 0, 'created_at' => date('Y-m-d H:i:s')]);
        if ($opportunityId) dbExecute('UPDATE internship_opportunities SET slots_available = slots_available - 1 WHERE opportunity_id = ? AND slots_available > 0 AND (application_deadline IS NULL OR application_deadline >= CURDATE())', [$opportunityId]);
        logAction((int)$token['sub'], 'assigned_internship', 'internship', $id, 'Assigned mobile internship');
        db()->commit();
        if (function_exists('notifyInternshipAssigned')) {
            $studentRecord = dbFetchOne('SELECT company_name FROM employers WHERE employer_id = ?', [$employerId]);
            notifyInternshipAssigned($id, $studentId, $studentRecord['company_name'] ?? 'your employer', $title, $startDate);
        }
        apiJson(['success' => true, 'message' => 'Internship assigned.', 'id' => (int)$id], 201);
    }

    if ($action === 'review_placement') {
        $placementId = (int)($body['placement_id'] ?? 0);
        $decision = $body['decision'] ?? '';
        $placement = dbFetchOne("SELECT p.placement_id, p.student_id, s.full_name, s.faculty_id FROM internship_placements p JOIN students s ON p.student_id = s.student_id WHERE p.placement_id = ?", [$placementId]);
        if (!$placement || ($facultyScope !== null && (int)$placement['faculty_id'] !== $facultyScope)) apiJson(['success' => false, 'message' => 'Placement is outside your scope.'], 403);
        if (!in_array($decision, ['approved', 'rejected'], true)) apiJson(['success' => false, 'message' => 'Invalid placement decision.'], 422);
        $remarks = trim($body['remarks'] ?? '');
        if ($decision === 'rejected' && $remarks === '') apiJson(['success' => false, 'message' => 'Rejection remarks are required.'], 422);
        if (!dbFetchOne("SELECT placement_id FROM internship_placements WHERE placement_id = ? AND status = 'pending'", [$placementId])) apiJson(['success' => false, 'message' => 'Only pending placements can be reviewed.'], 422);
        db()->beginTransaction();
        dbFetchOne('SELECT student_id FROM students WHERE student_id = ? FOR UPDATE', [(int)$placement['student_id']]);
        dbUpdate('internship_placements', ['status' => $decision, 'admin_remarks' => $remarks ?: null, 'reviewed_by' => (int)$token['sub'], 'reviewed_at' => date('Y-m-d H:i:s')], 'placement_id = ? AND status = ?', [$placementId, 'pending']);
        logAction((int)$token['sub'], $decision . '_placement', 'placement', $placementId, 'Mobile placement review');
        db()->commit();
        if (function_exists('notifyPlacementReviewed')) notifyPlacementReviewed($placementId, (int)$placement['student_id'], $decision, $decision === 'rejected' ? $remarks : null);
        apiJson(['success' => true, 'message' => 'Placement reviewed.']);
    }
    apiJson(['success' => false, 'message' => 'Unknown management action.'], 422);
} catch (Throwable $error) {
    if (db()->getConnection()->inTransaction()) db()->rollBack();
    error_log('Admin API action error: ' . $error->getMessage());
    apiJson(['success' => false, 'message' => 'The admin action could not be completed.'], 500);
}