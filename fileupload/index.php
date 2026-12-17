<?php
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}
require_once __DIR__ . '/../db.php';
sb_require_auth(null, '../login/index_login.php');

$userId = (int)$_SESSION['userid'];
$sid = isset($_SESSION['sid']) ? (int)$_SESSION['sid'] : 0;
$page = isset($_GET['page']) ? (string)$_GET['page'] : '';
$validPages = array('individual_timetable', 'class_timetable', 'course_plan', 'lesson_plan', 'notes', 'co_po_attainment', 'bright_student', 'old_question_papers');
if (!in_array($page, $validPages, true)) {
    http_response_code(400);
    exit('Invalid course file category.');
}

$courseAccess = sb_verify_course_access($supabase, $sid);
if (!$courseAccess) {
    header('Location: ../dashboard/index.php');
    exit;
}

$pagename = ucwords(str_replace('_', ' ', $page));
$statusColumnMap = array(
    'individual_timetable' => 'individual_time_table',
    'class_timetable' => 'class_time_table',
    'course_plan' => 'course_plan',
    'lesson_plan' => 'lesson_plan',
    'notes' => 'notes',
    'co_po_attainment' => 'co_po',
);

$statusRow = ensure_course_status($supabase, $sid);
$sta = isset($statusColumnMap[$page]) && isset($statusRow[$statusColumnMap[$page]]) ? (string)$statusRow[$statusColumnMap[$page]] : '';

if (isset($_GET['send']) && isset($statusColumnMap[$page])) {
    $col = $statusColumnMap[$page];
    $value = (substr($sta, 0, 5) !== '_req_') ? ('_req_' . $sta) : substr($sta, 5);
    try {
        $supabase->update('status', array('sid' => 'eq.' . $sid), array($col => $value));
    } catch (Throwable $exception) {
        error_log('Status update failed: ' . $exception->getMessage());
    }
    header('Location: index.php?page=' . rawurlencode($page));
    exit;
}

$uploadError = '';
$uploadSuccess = '';
if (isset($_GET['uploaded'])) {
    $uploadSuccess = 'File uploaded and persisted in Supabase Storage.';
} elseif (isset($_GET['deleted'])) {
    $uploadSuccess = 'File deleted from Supabase Storage and database.';
} elseif (isset($_GET['renamed'])) {
    $uploadSuccess = 'File renamed successfully.';
}

if (isset($_POST['new_file'])) {
    $upload = isset($_FILES['file']) ? $_FILES['file'] : null;
    $allowedTypes = array('pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'jpg', 'jpeg', 'png', 'gif');
    if (!$upload || !isset($upload['error']) || $upload['error'] !== UPLOAD_ERR_OK || $upload['size'] <= 0 || $upload['size'] > 20 * 1024 * 1024) {
        $uploadError = 'Choose a valid file smaller than 20 MB and try again.';
    } else {
        $originalName = basename(str_replace('\\', '/', (string)$upload['name']));
        $extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
        if (!in_array($extension, $allowedTypes, true) || !is_uploaded_file($upload['tmp_name'])) {
            $uploadError = 'This file type is not supported. Use PDF, Office documents, or an image.';
        } else {
            $sha256 = hash_file('sha256', $upload['tmp_name']);
            $fileSize = (int)$upload['size'];
            $mimeType = sb_mime_type_for_extension($extension);
            $safeBase = trim(substr(preg_replace('/[^A-Za-z0-9_-]+/', '_', pathinfo($originalName, PATHINFO_FILENAME)), 0, 80), '_-');
            if ($safeBase === '') {
                $safeBase = 'course_file';
            }
            $storagePath = $sid . '/course_file/' . $page . '/' . bin2hex(random_bytes(16)) . '_' . $safeBase . '.' . $extension;

            try {
                // Prevent duplicate file entry for identical content in the same course/category.
                $existingDup = $supabase->selectOne('course_files', array(
                    'select' => 'id,original_name',
                    'sid' => 'eq.' . $sid,
                    'module' => 'eq.course_file',
                    'category' => 'eq.' . $page,
                    'sha256' => 'eq.' . $sha256,
                ));
                if ($existingDup) {
                    $uploadError = 'This exact file (“' . $existingDup['original_name'] . '”) is already uploaded in this section.';
                } else {
                    $supabase->storageUpload('course-files', $storagePath, $upload['tmp_name'], $mimeType, false);
                    try {
                        $supabase->insert('course_files', array(
                            'sid' => $sid,
                            'faculty_id' => $userId,
                            'module' => 'course_file',
                            'category' => $page,
                            'slot' => '',
                            'original_name' => substr($originalName, 0, 255),
                            'file_type' => $mimeType,
                            'file_size' => $fileSize,
                            'storage_bucket' => 'course-files',
                            'storage_path' => $storagePath,
                            'sha256' => $sha256,
                        ));
                    } catch (Throwable $dbException) {
                        // Roll back storage object so DB and Storage remain consistent.
                        try {
                            $supabase->storageDelete('course-files', $storagePath);
                        } catch (Throwable $cleanupErr) {
                            error_log('Storage rollback failed: ' . $cleanupErr->getMessage());
                        }
                        throw $dbException;
                    }
                    header('Location: index.php?page=' . rawurlencode($page) . '&uploaded=1');
                    exit;
                }
            } catch (Throwable $exception) {
                error_log('Course file upload failed: ' . $exception->getMessage());
                $uploadError = 'Upload failed: ' . $exception->getMessage();
            }
        }
    }
}

if (isset($_GET['delete_id'])) {
    $deleteId = (int)$_GET['delete_id'];
    if ($deleteId > 0) {
        try {
            $fileRec = $supabase->selectOne('course_files', array(
                'select' => 'id,storage_bucket,storage_path',
                'id' => 'eq.' . $deleteId,
                'sid' => 'eq.' . $sid,
                'module' => 'eq.course_file',
                'category' => 'eq.' . $page,
            ));
            if ($fileRec) {
                $bucket = !empty($fileRec['storage_bucket']) ? (string)$fileRec['storage_bucket'] : 'course-files';
                $supabase->storageDelete($bucket, (string)$fileRec['storage_path']);
                $supabase->delete('course_files', array('id' => 'eq.' . $deleteId, 'sid' => 'eq.' . $sid));
            }
            header('Location: index.php?page=' . rawurlencode($page) . '&deleted=1');
            exit;
        } catch (Throwable $exception) {
            error_log('Course file delete failed: ' . $exception->getMessage());
            $uploadError = 'Could not delete file: ' . $exception->getMessage();
        }
    }
}

if (isset($_POST['rename'])) {
    $fileId = isset($_POST['file_id']) ? (int)$_POST['file_id'] : 0;
    $newNameInput = trim(isset($_POST['new_name']) ? (string)$_POST['new_name'] : '');
    if ($fileId > 0 && $newNameInput !== '') {
        try {
            $fileRec = $supabase->selectOne('course_files', array(
                'select' => 'id,original_name',
                'id' => 'eq.' . $fileId,
                'sid' => 'eq.' . $sid,
            ));
            if ($fileRec) {
                $ext = pathinfo((string)$fileRec['original_name'], PATHINFO_EXTENSION);
                $safeNew = trim(preg_replace('/[^A-Za-z0-9._ -]+/', '_', pathinfo($newNameInput, PATHINFO_FILENAME)));
                if ($safeNew !== '') {
                    $finalName = $ext !== '' ? ($safeNew . '.' . $ext) : $safeNew;
                    $supabase->update('course_files', array('id' => 'eq.' . $fileId, 'sid' => 'eq.' . $sid), array(
                        'original_name' => substr($finalName, 0, 255),
                    ));
                    header('Location: index.php?page=' . rawurlencode($page) . '&renamed=1');
                    exit;
                }
            }
        } catch (Throwable $exception) {
            error_log('File rename failed: ' . $exception->getMessage());
            $uploadError = 'Could not rename file.';
        }
    }
}

$files = array();
try {
    $files = $supabase->select('course_files', array(
        'select' => 'id,original_name,file_type,file_size,uploaded_at',
        'sid' => 'eq.' . $sid,
        'module' => 'eq.course_file',
        'category' => 'eq.' . $page,
        'order' => 'uploaded_at.desc,id.desc',
    ));
} catch (Throwable $exception) {
    error_log('List course files failed: ' . $exception->getMessage());
    $uploadError = $uploadError !== '' ? $uploadError : 'Could not load uploaded files from Supabase.';
}

include('../header/header.php');
?>
<!DOCTYPE html>
<html>
    <head>
        <title>File Upload</title>
        <link rel="stylesheet" type="text/css" href="../css/bootstrap.css">
        <link rel="stylesheet" type="text/css" href="../css/drag-upload.css">
        <script type="text/javascript" src="../js/drag-upload.js"></script>
        <script type="text/javascript" src="../js/jquery-1.9.1.min.js"></script>
        <script type="text/javascript" src="../js/jquery.min.js"></script>
        <script type="text/javascript" src="../js/bootstrap.min.js"></script>

        <style type="text/css">
            .card_box
            {
                height: 220px;
                width: 180px;
                padding: 0;
                margin-left: 60px;
                margin-bottom: 40px;
                text-align: center;
            }
            .card_box img
            {
                cursor: pointer;
                height: 150px;
                width: 150px;
            }
            .card_upload {
                background-color: white;
                border-radius: 7px;
                box-shadow: 0 15px 20px rgba(0,0,0,0.3);
                padding: 15px 20px;
                width: 520px;
            }
            #sidebar { padding-left: 20px; }
            #sidebar.active { margin-left: -275px; }
            ul { list-style: none; }
            .modal-dialog { width: 90%; }
            iframe { height:600px; width: 100%; overflow: hidden; }
        </style>
    </head>
    <body>
        <?php if (!isset($statusColumnMap[$page])) { ?>
            <style type="text/css">#sta { display: none; }</style>
        <?php } ?>

        <h3 style="margin: 0;margin-top: 20px;text-align: center; padding-bottom: 30px;"><?php echo htmlspecialchars($pagename, ENT_QUOTES, 'UTF-8'); ?></h3>
        <div class="container card_upload">
            <?php if ($uploadSuccess !== '') { ?><div class="alert alert-success" role="status"><?php echo htmlspecialchars($uploadSuccess, ENT_QUOTES, 'UTF-8'); ?></div><?php } ?>
            <?php if ($uploadError !== '') { ?><div class="alert alert-danger" role="alert"><?php echo htmlspecialchars($uploadError, ENT_QUOTES, 'UTF-8'); ?></div><?php } ?>
            <form class="sjc-upload-form" data-auto-upload="1" method="post" action="index.php?page=<?php echo rawurlencode($page); ?>" enctype="multipart/form-data">
                <label class="sjc-dropzone" for="new_file_select">
                    <strong>Drop a file here or choose a file</strong>
                    <span class="sjc-upload-status">PDF, Word, Excel, PowerPoint, or images. Maximum size: 20 MB.</span>
                    <input type="file" name="file" id="new_file_select" accept=".pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.jpg,.jpeg,.png,.gif" required>
                </label>
                <input type="hidden" name="new_file" value="1">
                <input id="newfile_submit" type="submit" name="new_file_btn" value="Upload" hidden>
            </form>
        </div>

        <div class="container mt-4" style="margin-top: 40px;">
            <div class="row">
                <?php if (count($files) === 0) { ?>
                    <p style="text-align:center;color:#666;">No files uploaded in this section yet.</p>
                <?php } ?>
                <?php foreach ($files as $fileRec) { ?>
                <div class="col-sm-4 card_box">
                    <img src="defaults/file.png" alt="File" onclick="loadmodel(<?php echo (int)$fileRec['id']; ?>)">
                    <p style="text-align: center;padding-top: 8px;margin-bottom:2px;word-break:break-word;"><?php echo htmlspecialchars($fileRec['original_name'], ENT_QUOTES, 'UTF-8'); ?></p>
                    <small style="color:#666;"><?php echo number_format(((int)$fileRec['file_size']) / 1024, 1); ?> KB</small>
                </div>
                <?php } ?>
            </div>
        </div>

        <div id="file_view_model"></div>

        <style type="text/css">
            #sta { position: fixed; bottom: 30px; right: 30px; text-align: center; }
            #sta_btn { border-radius: 50%; height: 50px; width: 50px; padding-top: 10px; border: 1px solid black; cursor: pointer; }
            #sta_head { position: fixed; text-align: left; padding: 5px; background-color: white; bottom: 40px; right: 100px; width: 250px; border: 1px solid black; border-radius: 5px; }
            #sta_desc { position: fixed; text-align: left; padding: 5px 5px 55px 5px; background-color: white; bottom: 40px; right: 100px; width: 250px; border: 1px solid black; border-radius: 5px; }
            #sta_msg { display: none; }
        </style>

        <div id="sta">
            <div id="sta_btn"><i class="fa fa-paper-plane-o fa-2x" aria-hidden='true'></i></div>
            <div id="sta_msg">
                <div id="sta_desc">
                    <div id="sta_head">
                        Status :
                        <?php
                            if (substr($sta, 0, 5) == "_req_") echo "Requested";
                            elseif (strpos($sta, 'Completed') !== false) echo "Completed";
                            else echo "Remarks Given by Admin";
                        ?>
                        <br>
                        <button style="float: right; margin-right: 10px;" onclick="window.location.href='<?php echo "index.php?page=" . rawurlencode($page) . "&send=1"; ?>'"><?php echo (substr($sta, 0, 5) != "_req_") ? "Send" : "Unsend"; ?> Request</button>
                    </div>
                    <?php
                        if (substr($sta, 0, 5) == "_req_") echo htmlspecialchars(substr($sta, 5), ENT_QUOTES, 'UTF-8');
                        else echo htmlspecialchars($sta, ENT_QUOTES, 'UTF-8');
                    ?>
                </div>
            </div>
        </div>
        <script>
            $('#sta').click(() => { $('#sta_msg').toggle(); });
            function loadmodel(fileId) {
                $('#file_view_model').load("load_file_model.php?page=<?php echo rawurlencode($page); ?>&id=" + encodeURIComponent(fileId), {}, () => {
                    $('#myModalLabel').modal('show');
                });
            }
        </script>
    </body>
</html>
