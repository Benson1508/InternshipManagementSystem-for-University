<?php
require_once dirname(__DIR__) . '/bootstrap.php';
require_once dirname(__DIR__) . '/middleware/verify_token.php';
$user = requireApiUser();
if (($user['role'] ?? '') !== 'student') apiJson(['success' => false, 'message' => 'Student access required.'], 403);
$student = dbFetchOne(
	"SELECT s.student_id, s.student_number, s.registration_number, s.full_name, s.course,
			s.faculty_id, s.phone, s.email, s.resume_path, s.profile_photo,
			s.emergency_contact_name, s.emergency_contact_phone, s.skills, s.interests,
			f.faculty_name, u.email AS account_email
	 FROM students s JOIN faculties f ON s.faculty_id = f.faculty_id
	 JOIN users u ON s.user_id = u.user_id WHERE s.user_id = ?",
	[(int)$user['sub']]
);
if (!$student) apiJson(['success' => false, 'message' => 'Student profile not found.'], 404);
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
	$readinessFields = [
		'full_name' => 'Full name',
		'email' => 'Email',
		'phone' => 'Phone',
		'course' => 'Course',
		'profile_photo' => 'Profile photo',
		'resume_path' => 'Resume',
		'emergency_contact_name' => 'Emergency contact',
		'emergency_contact_phone' => 'Emergency phone',
		'skills' => 'Skills',
	];
	$items = [];
	$complete = 0;
	foreach ($readinessFields as $field => $label) {
		$done = trim((string)($student[$field] ?? '')) !== '';
		if ($done) $complete++;
		$items[] = ['key' => $field, 'label' => $label, 'complete' => $done];
	}
	$readiness = ['percentage' => (int)round(($complete / count($items)) * 100), 'items' => $items];
	apiJson(['success' => true, 'profile' => $student, 'faculties' => dbFetchAll('SELECT faculty_id, faculty_name FROM faculties ORDER BY faculty_name'), 'readiness' => $readiness]);
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST' && $_SERVER['REQUEST_METHOD'] !== 'PUT') apiJson(['success' => false, 'message' => 'POST or PUT is required.'], 405);
$hasPhotoUpload = isset($_FILES['profile_photo']) && $_FILES['profile_photo']['error'] !== UPLOAD_ERR_NO_FILE;
if ($hasPhotoUpload) {
	$file = $_FILES['profile_photo'];
	if ($file['error'] !== UPLOAD_ERR_OK) apiJson(['success' => false, 'message' => 'Photo upload failed.'], 422);
	if ($file['size'] > MAX_FILE_SIZE) apiJson(['success' => false, 'message' => 'Photo exceeds the 5 MB limit.'], 422);
	$image = @getimagesize($file['tmp_name']);
	$extensions = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif', 'image/webp' => 'webp'];
	if (!$image || !isset($extensions[$image['mime']])) apiJson(['success' => false, 'message' => 'Only JPG, PNG, GIF, and WEBP images are allowed.'], 422);
	$filename = 'avatar_' . (int)$student['student_id'] . '_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $extensions[$image['mime']];
	$path = AVATAR_UPLOAD_PATH . '/' . $filename;
	if (!is_dir(AVATAR_UPLOAD_PATH) && !mkdir(AVATAR_UPLOAD_PATH, 0755, true) && !is_dir(AVATAR_UPLOAD_PATH)) {
		apiJson(['success' => false, 'message' => 'Photo upload directory is unavailable.'], 500);
	}
	if (!move_uploaded_file($file['tmp_name'], $path)) apiJson(['success' => false, 'message' => 'Could not save profile photo.'], 500);
	try {
		$oldPhoto = (string)($student['profile_photo'] ?? '');
		dbUpdate('students', ['profile_photo' => $filename], 'student_id = ?', [(int)$student['student_id']]);
		if ($oldPhoto !== '') {
			$oldPath = AVATAR_UPLOAD_PATH . '/' . basename($oldPhoto);
			if (is_file($oldPath)) @unlink($oldPath);
		}
		logAction((int)$user['sub'], 'uploaded_profile_photo', 'student', (int)$student['student_id'], 'Updated profile photo from mobile app');
		apiJson(['success' => true, 'message' => 'Profile photo updated.', 'profile_photo' => $filename]);
	} catch (Throwable $error) {
		if (is_file($path)) @unlink($path);
		error_log('Mobile student profile photo upload failed: ' . $error->getMessage());
		apiJson(['success' => false, 'message' => 'Profile photo could not be saved.'], 500);
	}
}
$hasResumeUpload = isset($_FILES['resume']) && $_FILES['resume']['error'] !== UPLOAD_ERR_NO_FILE;
if ($hasResumeUpload) {
	$upload = uploadFile($_FILES['resume'], RESUME_UPLOAD_PATH, $student['student_number'] ?: ('student' . $student['student_id']));
	if (empty($upload['success'])) apiJson(['success' => false, 'message' => implode(' ', $upload['errors'] ?? ['Resume upload failed.'])], 422);
	try {
		dbUpdate('students', ['resume_path' => $upload['filename']], 'student_id = ?', [(int)$student['student_id']]);
		if (!empty($student['resume_path'])) {
			$oldPath = RESUME_UPLOAD_PATH . '/' . basename((string)$student['resume_path']);
			if (is_file($oldPath)) @unlink($oldPath);
		}
		logAction((int)$user['sub'], 'uploaded_resume', 'student', (int)$student['student_id'], 'Uploaded resume from mobile app');
		apiJson(['success' => true, 'message' => 'Resume uploaded successfully.', 'resume_path' => $upload['filename']]);
	} catch (Throwable $error) {
		if (!empty($upload['path']) && is_file($upload['path'])) @unlink($upload['path']);
		error_log('Mobile resume upload failed: ' . $error->getMessage());
		apiJson(['success' => false, 'message' => 'Resume could not be saved.'], 500);
	}
}
$body = apiRequestBody();
if (($body['action'] ?? '') === 'delete_profile_photo') {
	$currentPhoto = (string)($student['profile_photo'] ?? '');
	if ($currentPhoto !== '') {
		dbUpdate('students', ['profile_photo' => null], 'student_id = ?', [(int)$student['student_id']]);
		$oldPath = AVATAR_UPLOAD_PATH . '/' . basename($currentPhoto);
		if (is_file($oldPath)) @unlink($oldPath);
		logAction((int)$user['sub'], 'deleted_profile_photo', 'student', (int)$student['student_id'], 'Removed profile photo from mobile app');
	}
	apiJson(['success' => true, 'message' => 'Profile photo removed.']);
}
$name = trim($body['full_name'] ?? '');
$email = trim($body['email'] ?? '');
$phone = trim($body['phone'] ?? '');
$course = trim($body['course'] ?? '');
$facultyId = (int)($body['faculty_id'] ?? 0);
$emergencyName = trim($body['emergency_contact_name'] ?? '');
$emergencyPhone = trim($body['emergency_contact_phone'] ?? '');
$skills = trim($body['skills'] ?? '');
$interests = trim($body['interests'] ?? '');
if ($name === '' || !validateEmail($email) || !validatePhone($phone) || $course === '' || !$facultyId) apiJson(['success' => false, 'message' => 'Enter a valid name, email, phone, course, and faculty.'], 422);
if ($emergencyPhone !== '' && !validatePhone($emergencyPhone)) apiJson(['success' => false, 'message' => 'Emergency contact phone must be exactly 10 digits.'], 422);
$duplicate = getUserByEmail($email);
if ($duplicate && (int)$duplicate['user_id'] !== (int)$user['sub']) apiJson(['success' => false, 'message' => 'That email is already in use.'], 422);
if (!dbFetchOne('SELECT faculty_id FROM faculties WHERE faculty_id = ?', [$facultyId])) apiJson(['success' => false, 'message' => 'Select a valid faculty.'], 422);
try {
	db()->beginTransaction();
	dbUpdate('users', ['email' => $email], 'user_id = ?', [(int)$user['sub']]);
	dbUpdate('students', [
		'full_name' => $name,
		'email' => $email,
		'phone' => $phone,
		'course' => $course,
		'faculty_id' => $facultyId,
		'emergency_contact_name' => $emergencyName ?: null,
		'emergency_contact_phone' => $emergencyPhone ?: null,
		'skills' => $skills ?: null,
		'interests' => $interests ?: null,
	], 'student_id = ?', [(int)$student['student_id']]);
	logAction((int)$user['sub'], 'updated_profile', 'student', (int)$student['student_id'], 'Updated profile from mobile app');
	db()->commit();
	apiJson(['success' => true, 'message' => 'Profile updated.']);
} catch (Throwable $error) {
	if (db()->getConnection()->inTransaction()) db()->rollBack();
	error_log('Mobile profile update failed: ' . $error->getMessage());
	apiJson(['success' => false, 'message' => 'Profile could not be updated.'], 500);
}
