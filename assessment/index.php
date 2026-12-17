<?php
session_start();
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/lib/schema.php';

sb_require_auth(null, '../login/index_login.php');

$userId = (int)$_SESSION['userid'];
$userType = isset($_SESSION['usertype']) ? (string)$_SESSION['usertype'] : '';

if ($userType === 'admin' && isset($_GET['sid'])) {
    $_SESSION['sid'] = (int)$_GET['sid'];
}
if (empty($_SESSION['sid'])) {
    header($userType === 'admin' ? 'Location: admin.php' : 'Location: ../dashboard/index.php');
    exit;
}

$sid = (int)$_SESSION['sid'];
$courseAccess = sb_verify_course_access($supabase, $sid);
if (!$courseAccess) {
    header('Location: ../dashboard/index.php');
    exit;
}

$categories = array(
    'co_po_pso' => 'CO-PO / PSO Mapping Matrix',
    'ia1_marks' => 'IA-1 Marks (per-question mapped marks)',
    'ia2_marks' => 'IA-2 Marks (per-question mapped marks)',
    'assignments' => 'Assignments',
    'other_assessment' => 'Other Assessment Sheets',
    'semester_end_exam' => 'Semester End Exam',
    'course_end_survey' => 'Course End Survey'
);
$templateDownloads = array(
    'co_po_pso' => array(
        'file' => 'CO-PO_MappingMatrix.xlsx',
        'label' => 'Download CO-PO / PSO mapping template'
    ),
    'course_end_survey' => array(
        'file' => 'IndirectAttainment.xlsx',
        'label' => 'Download indirect attainment template'
    )
);
$allowedExtensions = array('pdf', 'xls', 'xlsx', 'xlsm');
$maxFileSize = 20 * 1024 * 1024;
$message = '';
$messageType = 'success';

try {
    assessment_require_schema($supabase);
} catch (Throwable $exception) {
    http_response_code(500);
    exit('Assessment tables are missing in Supabase.');
}

if (empty($_SESSION['assessment_csrf'])) {
    $_SESSION['assessment_csrf'] = bin2hex(random_bytes(32));
}

if (isset($_GET['download'])) {
    $fileId = (int)$_GET['download'];
    try {
        $fileRecord = $supabase->selectOne('assessment_files', array(
            'select' => 'id,original_name,stored_name,file_type,storage_bucket,storage_path',
            'id' => 'eq.' . $fileId,
            'sid' => 'eq.' . $sid,
        ));
    } catch (Throwable $exception) {
        $fileRecord = null;
    }

    if (!$fileRecord || empty($fileRecord['storage_path'])) {
        http_response_code(404);
        exit('Assessment file not found.');
    }

    try {
        $bucket = !empty($fileRecord['storage_bucket']) ? (string)$fileRecord['storage_bucket'] : 'course-files';
        $downloaded = $supabase->storageDownload($bucket, (string)$fileRecord['storage_path']);
        $originalName = basename(str_replace('\\', '/', (string)$fileRecord['original_name']));
        $fallbackName = preg_replace('/[^A-Za-z0-9._-]/', '_', $originalName);
        $contentType = !empty($fileRecord['file_type']) ? (string)$fileRecord['file_type'] : $downloaded['content_type'];
        header('Content-Type: ' . $contentType);
        header('Content-Length: ' . $downloaded['content_length']);
        header('Content-Disposition: attachment; filename="' . $fallbackName . '"; filename*=UTF-8\'\'' . rawurlencode($originalName));
        header('X-Content-Type-Options: nosniff');
        echo $downloaded['body'];
        exit;
    } catch (Throwable $exception) {
        error_log('Assessment file download failed: ' . $exception->getMessage());
        http_response_code(404);
        exit('Assessment file not found in Supabase Storage.');
    }
}

if (isset($_GET['delete'])) {
    $fileId = (int)$_GET['delete'];
    if ($fileId > 0) {
        try {
            $fileRecord = $supabase->selectOne('assessment_files', array(
                'select' => 'id,storage_bucket,storage_path',
                'id' => 'eq.' . $fileId,
                'sid' => 'eq.' . $sid,
            ));
            if ($fileRecord) {
                $bucket = !empty($fileRecord['storage_bucket']) ? (string)$fileRecord['storage_bucket'] : 'course-files';
                if (!empty($fileRecord['storage_path'])) {
                    $supabase->storageDelete($bucket, (string)$fileRecord['storage_path']);
                }
                $supabase->delete('assessment_files', array('id' => 'eq.' . $fileId, 'sid' => 'eq.' . $sid));
            }
            header('Location: index.php?deleted=1');
            exit;
        } catch (Throwable $exception) {
            error_log('Assessment file delete failed: ' . $exception->getMessage());
            $message = 'The file could not be deleted: ' . $exception->getMessage();
            $messageType = 'danger';
        }
    }
}

if (isset($_GET['template'])) {
    $templateKey = isset($templateDownloads[$_GET['template']]) ? $_GET['template'] : '';
    if ($templateKey === '') {
        http_response_code(404);
        exit('Assessment template not found.');
    }

    $templatePath = __DIR__ . DIRECTORY_SEPARATOR . 'templates' . DIRECTORY_SEPARATOR . $templateDownloads[$templateKey]['file'];
    if (!is_file($templatePath)) {
        http_response_code(404);
        exit('Assessment template not found.');
    }

    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Length: ' . filesize($templatePath));
    header('Content-Disposition: attachment; filename="' . $templateDownloads[$templateKey]['file'] . '"');
    header('X-Content-Type-Options: nosniff');
    readfile($templatePath);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postedToken = isset($_POST['csrf_token']) ? (string)$_POST['csrf_token'] : '';
    $category = isset($_POST['category']) ? (string)$_POST['category'] : '';
    $upload = isset($_FILES['assessment_file']) ? $_FILES['assessment_file'] : null;

    if (!hash_equals($_SESSION['assessment_csrf'], $postedToken)) {
        $message = 'Your form expired. Refresh the page and try again.';
        $messageType = 'danger';
    } elseif (!isset($categories[$category])) {
        $message = 'Choose a valid assessment category.';
        $messageType = 'danger';
    } elseif (!$upload || !isset($upload['error']) || $upload['error'] !== UPLOAD_ERR_OK) {
        $message = 'Choose a PDF or Excel file to upload.';
        $messageType = 'danger';
    } elseif ($upload['size'] <= 0 || $upload['size'] > $maxFileSize) {
        $message = 'The file must be smaller than 20 MB.';
        $messageType = 'danger';
    } else {
        $originalName = basename(str_replace('\\', '/', (string)$upload['name']));
        $extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
        $signature = is_uploaded_file($upload['tmp_name']) ? file_get_contents($upload['tmp_name'], false, null, 0, 8) : false;
        $validSignature = false;

        if ($extension === 'pdf') {
            $validSignature = is_string($signature) && strpos($signature, '%PDF-') === 0;
        } elseif ($extension === 'xls') {
            $validSignature = is_string($signature) && substr($signature, 0, 8) === "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1";
        } elseif ($extension === 'xlsx' || $extension === 'xlsm') {
            $validSignature = is_string($signature) && substr($signature, 0, 2) === 'PK';
        }

        if (!in_array($extension, $allowedExtensions, true) || !$validSignature) {
            $message = 'Only valid PDF, XLS, XLSX, and XLSM files are accepted.';
            $messageType = 'danger';
        } else {
            $storedName = bin2hex(random_bytes(16)) . '.' . $extension;
            $storagePath = $sid . '/assessment_docs/' . $category . '/' . $storedName;
            $mimeType = sb_mime_type_for_extension($extension);
            $sha256 = hash_file('sha256', $upload['tmp_name']);
            $fileSize = (int)$upload['size'];

            try {
                $existingDup = $supabase->selectOne('assessment_files', array(
                    'select' => 'id,original_name',
                    'sid' => 'eq.' . $sid,
                    'category' => 'eq.' . $category,
                    'sha256' => 'eq.' . $sha256,
                ));
                if ($existingDup) {
                    $message = 'This file (“' . $existingDup['original_name'] . '”) is already uploaded in this category.';
                    $messageType = 'danger';
                } else {
                    $supabase->storageUpload('course-files', $storagePath, $upload['tmp_name'], $mimeType, false);
                    try {
                        $supabase->insert('assessment_files', array(
                            'sid' => $sid,
                            'category' => $category,
                            'original_name' => substr($originalName, 0, 255),
                            'stored_name' => $storedName,
                            'file_type' => $mimeType,
                            'file_size' => $fileSize,
                            'storage_bucket' => 'course-files',
                            'storage_path' => $storagePath,
                            'sha256' => $sha256,
                            'uploaded_by' => $userId,
                        ));
                    } catch (Throwable $dbErr) {
                        try {
                            $supabase->storageDelete('course-files', $storagePath);
                        } catch (Throwable $ignore) {
                        }
                        throw $dbErr;
                    }
                    $_SESSION['assessment_csrf'] = bin2hex(random_bytes(32));
                    header('Location: index.php?uploaded=1');
                    exit;
                }
            } catch (Throwable $exception) {
                error_log('Assessment document upload failed: ' . $exception->getMessage());
                $message = 'The upload failed: ' . $exception->getMessage();
                $messageType = 'danger';
            }
        }
    }
}

if (isset($_GET['uploaded'])) {
    $message = 'Your assessment sheet was uploaded and stored in Supabase Storage.';
} elseif (isset($_GET['deleted'])) {
    $message = 'Assessment file deleted from Supabase Storage.';
}

$filesByCategory = array_fill_keys(array_keys($categories), array());
try {
    $rows = $supabase->select('assessment_files', array(
        'select' => 'id,category,original_name,file_size,uploaded_at',
        'sid' => 'eq.' . $sid,
        'order' => 'uploaded_at.desc,id.desc',
    ));
    foreach ($rows as $fileRecord) {
        if (isset($filesByCategory[$fileRecord['category']])) {
            $filesByCategory[$fileRecord['category']][] = $fileRecord;
        }
    }
} catch (Throwable $exception) {
    error_log('Fetch assessment files failed: ' . $exception->getMessage());
}

function assessment_h($value)
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

if ($userType === 'admin') {
    include('../header/admin_header.php');
} else {
    include('../header/header.php');
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Course Documents</title>
    <link rel="stylesheet" href="../css/bootstrap.min.css">
    <link rel="stylesheet" href="../css/assessment-workflow.css">
    <link rel="stylesheet" href="../css/drag-upload.css">
    <script src="../js/drag-upload.js"></script>
    <style>
        .assessment-page { max-width: 1100px; margin: 28px auto; padding: 0 18px 40px; }
        @media (min-width: 801px) { body:has(#sidebar) .assessment-page { margin-left: max(294px, calc((100% - 1100px) / 2)); margin-right: 20px; } }
        @media (max-width: 800px) { body:has(#sidebar) .assessment-page { margin: 20px 12px; padding: 0 8px 30px; } }
        .assessment-intro { margin-bottom: 22px; }
        .assessment-card { background: #fff; border: 1px solid #d9e0e8; border-radius: 8px; box-shadow: 0 4px 12px rgba(20, 40, 70, .08); margin-bottom: 18px; padding: 20px; }
        .assessment-card h3 { color: #283b68; font-size: 20px; margin: 0 0 14px; }
        .assessment-upload { display: flex; flex-wrap: wrap; align-items: center; gap: 10px; }
        .assessment-upload .sjc-dropzone { width: 100%; }
        .assessment-files { margin: 14px 0 0; padding-left: 20px; }
        .assessment-files li { margin: 6px 0; overflow-wrap: anywhere; }
        .assessment-hint { color: #536273; }
        .assessment-template-download { display: flex; justify-content: flex-end; margin-top: 12px; }
    </style>
</head>
<body>
<main class="assessment-page">
    <div class="assessment-intro">
        <h2>Course documents</h2>
    </div>

    <section class="workflow-start-card">
        <h3>Assessment workspace</h3>
        <a class="btn btn-success" href="workflow.php<?php echo $userType === 'admin' ? '?sid=' . (int)$sid : ''; ?>">Open workspace</a>
    </section>

    <?php if ($message !== '') { ?>
        <div class="alert alert-<?php echo assessment_h($messageType); ?>" role="alert"><?php echo assessment_h($message); ?></div>
    <?php } ?>

    <?php foreach ($categories as $categoryKey => $categoryLabel) { ?>
        <section class="assessment-card">
            <h3><?php echo assessment_h($categoryLabel); ?></h3>
            <form class="assessment-upload sjc-upload-form" data-auto-upload="1" method="post" enctype="multipart/form-data">
                <input type="hidden" name="csrf_token" value="<?php echo assessment_h($_SESSION['assessment_csrf']); ?>">
                <input type="hidden" name="category" value="<?php echo assessment_h($categoryKey); ?>">
                <input type="hidden" name="MAX_FILE_SIZE" value="<?php echo $maxFileSize; ?>">
                <label class="sjc-dropzone" for="assessment_file_<?php echo assessment_h($categoryKey); ?>">
                    <strong>Drop a file here or choose a file</strong>
                    <span class="sjc-upload-status">PDF, XLS, XLSX, or XLSM. Maximum size: 20 MB.</span>
                    <input id="assessment_file_<?php echo assessment_h($categoryKey); ?>" type="file" name="assessment_file" accept=".pdf,.xls,.xlsx,.xlsm" required>
                </label>
            </form>

            <?php if (isset($templateDownloads[$categoryKey])) { ?>
                <div class="assessment-template-download">
                    <a class="btn btn-default btn-sm" href="index.php?template=<?php echo rawurlencode($categoryKey); ?>"><?php echo assessment_h($templateDownloads[$categoryKey]['label']); ?></a>
                </div>
            <?php } ?>

            <?php if (count($filesByCategory[$categoryKey]) > 0) { ?>
                <ul class="assessment-files">
                    <?php foreach ($filesByCategory[$categoryKey] as $fileRecord) { ?>
                        <li>
                            <a href="index.php?download=<?php echo (int)$fileRecord['id']; ?>"><?php echo assessment_h($fileRecord['original_name']); ?></a>
                            <small class="assessment-hint"><?php echo number_format(((int)$fileRecord['file_size']) / 1024, 1); ?> KB · Uploaded <?php echo assessment_h($fileRecord['uploaded_at']); ?></small>
                            <a href="index.php?delete=<?php echo (int)$fileRecord['id']; ?>" class="text-danger" style="margin-left:8px;" onclick="return confirm('Delete this file from Supabase Storage?');">Delete</a>
                        </li>
                    <?php } ?>
                </ul>
            <?php } else { ?>
                <p class="assessment-hint" style="margin: 14px 0 0;">No files uploaded for this assessment yet.</p>
            <?php } ?>
        </section>
    <?php } ?>
</main>
</body>
</html>
