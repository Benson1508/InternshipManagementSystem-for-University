<?php
$allowedOrigins = [
    'http://localhost',
    'http://localhost:8081',
    'http://localhost:19006',
    'http://127.0.0.1:8081',
    'http://10.0.2.2',
    'exp://127.0.0.1:8081',
];
$configuredOrigins = trim((string)getenv('CORS_ALLOWED_ORIGINS'));
if ($configuredOrigins === '' && is_readable(dirname(__DIR__, 2) . '/.env')) {
    $environment = @parse_ini_file(dirname(__DIR__, 2) . '/.env', false, INI_SCANNER_RAW);
    if (is_array($environment) && isset($environment['CORS_ALLOWED_ORIGINS'])) {
        $configuredOrigins = trim((string)$environment['CORS_ALLOWED_ORIGINS']);
    }
}
if ($configuredOrigins !== '') {
    foreach (array_filter(array_map('trim', explode(',', $configuredOrigins))) as $configuredOrigin) {
        $allowedOrigins[] = rtrim($configuredOrigin, '/');
    }
}
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
if ($origin === '' || in_array($origin, $allowedOrigins, true)) {
    if ($origin !== '') {
        header('Access-Control-Allow-Origin: ' . $origin);
    }
}
header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Authorization');
header('Access-Control-Allow-Methods: GET, POST, PUT, OPTIONS');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}