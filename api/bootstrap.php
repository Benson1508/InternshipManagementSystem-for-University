<?php
// Shared API bootstrap for the mobile client.
require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once __DIR__ . '/middleware/cors.php';

function apiJson($payload, $status = 200) {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload, JSON_UNESCAPED_SLASHES);
    exit;
}

function apiRequestBody() {
    $raw = file_get_contents('php://input');
    $body = json_decode($raw, true);
    return is_array($body) ? $body : $_POST;
}

function apiToken($user, $tokenType = 'access') {
    $header = rtrim(strtr(base64_encode(json_encode(['alg' => 'HS256', 'typ' => 'JWT'])), '+/', '-_'), '=');
    $ttl = $tokenType === 'refresh' ? JWT_REFRESH_EXPIRY : JWT_EXPIRY;
    $payload = rtrim(strtr(base64_encode(json_encode([
        'sub' => (int)$user['user_id'],
        'role' => $user['role'],
        'admin_scope' => $user['admin_scope'] ?? null,
        'faculty_id' => isset($user['faculty_id']) ? (int)$user['faculty_id'] : null,
        'force_password_change' => (int)($user['force_password_change'] ?? 0),
        'token_use' => $tokenType,
        'iat' => time(),
        'exp' => time() + $ttl,
    ])), '+/', '-_'), '=');
    $signature = hash_hmac('sha256', $header . '.' . $payload, JWT_SECRET, true);
    return $header . '.' . $payload . '.' . rtrim(strtr(base64_encode($signature), '+/', '-_'), '=');
}

function apiReadToken($token, $expectedType = 'access', $allowExpired = false) {
    $parts = explode('.', (string)$token);
    if (count($parts) !== 3) return null;

    $decoded = base64_decode(strtr($parts[1], '-_', '+/'));
    $payload = json_decode($decoded ?: '', true);
    $signature = rtrim(strtr(base64_encode(hash_hmac('sha256', $parts[0] . '.' . $parts[1], JWT_SECRET, true)), '+/', '-_'), '=');
    if (!is_array($payload) || !hash_equals($signature, $parts[2]) || empty($payload['sub'])) return null;
    if (!$allowExpired && (int)($payload['exp'] ?? 0) < time()) return null;

    $actualType = $payload['token_use'] ?? 'access';
    if ($actualType !== $expectedType) return null;
    return $payload;
}