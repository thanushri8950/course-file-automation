<?php
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}
require_once __DIR__ . '/../db.php';
sb_require_auth(null, '../login/index_login.php');

$fileId = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$download = isset($_GET['download']) && $_GET['download'] === '1';

if ($fileId <= 0) {
    http_response_code(400);
    exit('Invalid file identifier.');
}

try {
    $file = $supabase->selectOne('course_files', array(
        'select' => 'id,sid,original_name,file_type,file_size,storage_bucket,storage_path',
        'id' => 'eq.' . $fileId,
    ));
    if (!$file || empty($file['storage_path'])) {
        http_response_code(404);
        exit('File not found.');
    }

    $bucket = !empty($file['storage_bucket']) ? (string)$file['storage_bucket'] : 'course-files';
    $downloaded = $supabase->storageDownload($bucket, (string)$file['storage_path']);
    $originalName = basename(str_replace('\\', '/', (string)$file['original_name']));
    $fallbackName = preg_replace('/[^A-Za-z0-9._-]/', '_', $originalName);
    $contentType = !empty($file['file_type']) ? (string)$file['file_type'] : $downloaded['content_type'];
    $disposition = $download ? 'attachment' : 'inline';

    header('Content-Type: ' . $contentType);
    header('Content-Length: ' . $downloaded['content_length']);
    header('Content-Disposition: ' . $disposition . '; filename="' . $fallbackName . '"; filename*=UTF-8\'\'' . rawurlencode($originalName));
    header('X-Content-Type-Options: nosniff');
    echo $downloaded['body'];
    exit;
} catch (SupabaseApiException $exception) {
    http_response_code($exception->getHttpStatus() >= 400 ? $exception->getHttpStatus() : 404);
    exit('Unable to retrieve file from Supabase Storage.');
} catch (Throwable $exception) {
    error_log('File download failed: ' . $exception->getMessage());
    http_response_code(500);
    exit('Unable to retrieve file.');
}
