<?php
require_once dirname(__DIR__) . '/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    apiJson(['success' => false, 'message' => 'POST is required.'], 405);
}

$body = apiRequestBody();
$studentNumber = trim($body['student_number'] ?? '');
$email = trim($body['email'] ?? '');
$accountType = $body['account_type'] ?? null;
$password = (string)($body['password'] ?? '');

if (($studentNumber === '' && $email === '') || $password === '') {
    apiJson(['success' => false, 'message' => 'Student number or email and password are required.'], 422);
}

if ($studentNumber !== '' && $email !== '') {
    apiJson(['success' => false, 'message' => 'Submit either a student number or an email address, not both.'], 422);
}

if ($accountType === 'student' && $studentNumber === '') {
    apiJson(['success' => false, 'message' => 'Student login requires a student number.'], 422);
}
if ($accountType === 'staff' && $email === '') {
    apiJson(['success' => false, 'message' => 'Admin or employer login requires an email address.'], 422);
}

if ($studentNumber !== '') {
    if (!validateStudentNumber($studentNumber)) {
        apiJson(['success' => false, 'message' => 'Student number must be exactly 10 digits.'], 422);
    }
    $user = getUserByStudentNumber($studentNumber);
} else {
    if (!validateEmail($email)) {
        apiJson(['success' => false, 'message' => 'Please provide a valid email address.'], 422);
    }
    $user = getUserByEmail($email);
}

if (!$user || ($user['status'] ?? '') !== 'active' || !verifyUserPassword($user['user_id'], $password)) {
    apiJson(['success' => false, 'message' => 'Invalid credentials.'], 401);
}

if ($accountType === 'student' && ($user['role'] ?? '') !== 'student') {
    apiJson(['success' => false, 'message' => 'Use the admin or employer login tab for this account.'], 403);
}
if ($accountType === 'staff' && !in_array($user['role'] ?? '', ['admin', 'employer', 'supervisor'], true)) {
    apiJson(['success' => false, 'message' => 'Use the student login tab for this account.'], 403);
}

apiJson([
    'success' => true,
    'token' => apiToken($user),
    'refresh_token' => apiToken($user, 'refresh'),
    'user' => [
        'id' => (int)$user['user_id'],
        'role' => $user['role'],
        'is_admin' => $user['role'] === 'admin' || (
            $user['role'] === 'supervisor'
            && ($user['admin_scope'] ?? null) === 'faculty'
            && !empty($user['faculty_id'])
            && dbFetchOne(
                "SELECT supervisor_id FROM university_supervisors
                 WHERE user_id = ? AND status = 'active'",
                [(int)$user['user_id']]
            )
        ),
        'email' => $user['email'] ?? null,
        'force_password_change' => (int)($user['force_password_change'] ?? 0),
    ],
]);