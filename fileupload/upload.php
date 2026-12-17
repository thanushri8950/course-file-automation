<?php
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}
require_once __DIR__ . '/../db.php';
sb_require_auth(null, '../login/index_login.php');

$sid = isset($_SESSION['sid']) ? (int)$_SESSION['sid'] : 0;
$page = isset($_POST['page']) ? (string)$_POST['page'] : '';
$validPages = array('individual_timetable', 'class_timetable', 'course_plan', 'lesson_plan', 'notes', 'co_po_attainment', 'bright_student', 'old_question_papers');
if ($sid <= 0 || !in_array($page, $validPages, true)) {
    header('Location: ../dashboard/index.php');
    exit;
}

if (isset($_POST['new_file']) && !empty($_FILES['file']['name'])) {
    $upload = $_FILES['file'];
    $allowedTypes = array('pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'jpg', 'jpeg', 'png', 'gif');
    $originalName = basename(str_replace('\\', '/', (string)$upload['name']));
    $extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
    if ($upload['error'] === UPLOAD_ERR_OK && $upload['size'] > 0 && $upload['size'] <= 20 * 1024 * 1024 && in_array($extension, $allowedTypes, true) && is_uploaded_file($upload['tmp_name'])) {
        $sha256 = hash_file('sha256', $upload['tmp_name']);
        $mimeType = sb_mime_type_for_extension($extension);
        $safeBase = trim(substr(preg_replace('/[^A-Za-z0-9_-]+/', '_', pathinfo($originalName, PATHINFO_FILENAME)), 0, 80), '_-');
        if ($safeBase === '') {
            $safeBase = 'course_file';
        }
        $storagePath = $sid . '/course_file/' . $page . '/' . bin2hex(random_bytes(16)) . '_' . $safeBase . '.' . $extension;
        try {
            $supabase->storageUpload('course-files', $storagePath, $upload['tmp_name'], $mimeType, false);
            $supabase->insert('course_files', array(
                'sid' => $sid,
                'faculty_id' => (int)$_SESSION['userid'],
                'module' => 'course_file',
                'category' => $page,
                'slot' => '',
                'original_name' => substr($originalName, 0, 255),
                'file_type' => $mimeType,
                'file_size' => (int)$upload['size'],
                'storage_bucket' => 'course-files',
                'storage_path' => $storagePath,
                'sha256' => $sha256,
            ));
        } catch (Throwable $exception) {
            error_log('fileupload/upload.php failed: ' . $exception->getMessage());
        }
    }
}

header('Location: index.php?page=' . rawurlencode($page));
exit;
