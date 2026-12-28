<?php
declare(strict_types=1);
header('Content-Type: application/json');
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Method not allowed']);
    exit;
}
verify_csrf();
$user = require_user();

$caption = trim((string) ($_POST['caption'] ?? ''));
$competitionId = filter_input(INPUT_POST, 'competition_id', FILTER_VALIDATE_INT) ?: 1;
$caption = mb_substr($caption, 0, 150);

if (!isset($_FILES['video']) || $_FILES['video']['error'] !== UPLOAD_ERR_OK) {
    http_response_code(422);
    echo json_encode(['ok' => false, 'error' => 'Choose a video file']);
    exit;
}

$video = $_FILES['video'];
if ($video['size'] > 100 * 1024 * 1024) {
    http_response_code(413);
    echo json_encode(['ok' => false, 'error' => 'Video exceeds the 100 MB limit']);
    exit;
}
$allowedTypes = ['video/mp4', 'video/quicktime', 'video/webm'];
$finfo = new finfo(FILEINFO_MIME_TYPE);
$mime = $finfo->file($video['tmp_name']);
if (!in_array($mime, $allowedTypes, true)) {
    http_response_code(422);
    echo json_encode(['ok' => false, 'error' => 'Unsupported video type']);
    exit;
}

$extension = match ($mime) {
    'video/quicktime' => 'mov',
    'video/webm' => 'webm',
    default => 'mp4',
};
$uploadDir = dirname(__DIR__) . '/uploads';
if (!is_dir($uploadDir) && !mkdir($uploadDir, 0775, true)) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Upload folder unavailable']);
    exit;
}

$fileName = bin2hex(random_bytes(16)) . '.' . $extension;
$target = $uploadDir . '/' . $fileName;

if (!move_uploaded_file($video['tmp_name'], $target)) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Upload failed']);
    exit;
}

try {
    $pdo = db();
    $statement = $pdo->prepare(
        'INSERT INTO entries (user_id, competition_id, caption, video_path)
         VALUES (?, ?, ?, ?)'
    );
    $statement->execute([(int) $user['id'], $competitionId, $caption, 'uploads/' . $fileName]);

    echo json_encode([
        'ok' => true,
        'message' => 'Entry submitted successfully',
        'entry_id' => (int) $pdo->lastInsertId(),
    ]);
} catch (Throwable $error) {
    @unlink($target);
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Entry could not be saved']);
}
