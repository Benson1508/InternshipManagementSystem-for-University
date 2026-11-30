<?php
function requireApiUser($allowForcedPasswordChange = false) {
    $authorization = $_SERVER['HTTP_AUTHORIZATION']
        ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION']
        ?? $_SERVER['HTTP_X_AUTHORIZATION']
        ?? '';

    if ($authorization === '' && function_exists('getallheaders')) {
        foreach (getallheaders() as $name => $value) {
            if (strcasecmp($name, 'Authorization') === 0 || strcasecmp($name, 'X-Authorization') === 0) {
                $authorization = $value;
                break;
            }
        }
    }

    if (!preg_match('/^Bearer\s+(.+)$/i', $authorization, $matches)) {
        apiJson(['success' => false, 'message' => 'Authentication required.'], 401);
    }

    $payload = apiReadToken($matches[1], 'access');
    if (!$payload) {
        apiJson(['success' => false, 'message' => 'Invalid or expired access token.'], 401);
    }

    $account = dbFetchOne(
        'SELECT role, status, is_deleted, force_password_change, admin_scope, faculty_id
         FROM users WHERE user_id = ?',
        [(int)$payload['sub']]
    );
    if (!$account || $account['status'] !== 'active' || (int)$account['is_deleted'] !== 0) {
        apiJson(['success' => false, 'message' => 'Account is disabled or unavailable.'], 401);
    }
    if ($account['role'] !== $payload['role']) {
        apiJson(['success' => false, 'message' => 'Account permissions changed. Sign in again.'], 401);
    }
    $isFacultyAdministrator = $account['role'] === 'supervisor'
        && $account['admin_scope'] === 'faculty';
    if (in_array($account['role'], ['student', 'employer', 'supervisor'], true)
        && !$isFacultyAdministrator) {
        require_once dirname(__DIR__, 2) . '/includes/participant_access.php';
        if (getParticipantAccessLock((int)$payload['sub'], $account['role']) !== null) {
            apiJson([
                'success' => false,
                'access_locked' => true,
                'message' => 'The 14-day post-internship submission period has ended. Contact your university administrator to request more time.',
            ], 423);
        }
    }
    $hasAdminAccess = $account['role'] === 'admin';
    if ($account['role'] === 'admin') {
        if (!in_array($account['admin_scope'], ['main', 'faculty'], true)) {
            apiJson(['success' => false, 'message' => 'Administrator access is not configured correctly.'], 403);
        }
        if ($account['admin_scope'] === 'faculty') {
            $facultyId = (int)($account['faculty_id'] ?? 0);
            if ($facultyId <= 0 || !dbFetchOne('SELECT faculty_id FROM faculties WHERE faculty_id = ?', [$facultyId])) {
                apiJson(['success' => false, 'message' => 'This faculty administrator is not assigned to a valid faculty.'], 403);
            }
            $payload['faculty_id'] = $facultyId;
        } else {
            $payload['faculty_id'] = null;
        }
        $payload['admin_scope'] = $account['admin_scope'];
    } elseif ($account['role'] === 'supervisor' && $account['admin_scope'] === 'faculty') {
        $facultyId = (int)($account['faculty_id'] ?? 0);
        $supervisor = dbFetchOne(
            "SELECT supervisor_id FROM university_supervisors
             WHERE user_id = ? AND status = 'active'",
            [(int)$payload['sub']]
        );
        if ($facultyId <= 0 || !$supervisor || !dbFetchOne('SELECT faculty_id FROM faculties WHERE faculty_id = ?', [$facultyId])) {
            apiJson(['success' => false, 'message' => 'This supervisor administrator is not assigned to a valid faculty.'], 403);
        }
        $payload['admin_scope'] = 'faculty';
        $payload['faculty_id'] = $facultyId;
        $hasAdminAccess = true;
    } else {
        if ($account['admin_scope'] !== null && $account['admin_scope'] !== '') {
            apiJson(['success' => false, 'message' => 'Administrator access is not configured correctly.'], 403);
        }
        $payload['admin_scope'] = null;
        $payload['faculty_id'] = null;
    }
    $payload['is_admin'] = $hasAdminAccess;
    $payload['force_password_change'] = (int)$account['force_password_change'];

    if (!$allowForcedPasswordChange && !empty($payload['force_password_change'])) {
        apiJson([
            'success' => false,
            'force_password_change' => true,
            'message' => 'Password change required before continuing.',
        ], 403);
    }

    return $payload;
}