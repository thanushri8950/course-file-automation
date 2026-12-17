<?php
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}
require_once __DIR__ . '/../db.php';
sb_require_auth(null, '../login/index_login.php');

$userId = (int)$_SESSION['userid'];
$sid = isset($_SESSION['sid']) ? (int)$_SESSION['sid'] : 0;
$courseAccess = sb_verify_course_access($supabase, $sid);
if (!$courseAccess) {
    header('Location: ../dashboard/index.php');
    exit;
}

$validCategories = array('assignment1', 'assignment2');
$validSlots = array('co', 'blooms_taxonomy', 'marks');
$allowedTypes = array('pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'jpg', 'jpeg', 'png', 'gif');
$errorMsg = '';
$successMsg = '';

if (isset($_GET['uploaded'])) {
    $successMsg = 'Assignment file uploaded and persisted in Supabase Storage.';
} elseif (isset($_GET['deleted'])) {
    $successMsg = 'Assignment file deleted from Supabase Storage and database.';
}

if (isset($_GET['delete_id'])) {
    $deleteId = (int)$_GET['delete_id'];
    if ($deleteId > 0) {
        try {
            $rec = $supabase->selectOne('course_files', array(
                'select' => 'id,storage_bucket,storage_path',
                'id' => 'eq.' . $deleteId,
                'sid' => 'eq.' . $sid,
                'module' => 'eq.assignment',
            ));
            if ($rec) {
                $bucket = !empty($rec['storage_bucket']) ? (string)$rec['storage_bucket'] : 'course-files';
                $supabase->storageDelete($bucket, (string)$rec['storage_path']);
                $supabase->delete('course_files', array('id' => 'eq.' . $deleteId, 'sid' => 'eq.' . $sid));
            }
            header('Location: assignment.php?deleted=1');
            exit;
        } catch (Throwable $exception) {
            error_log('Assignment file delete failed: ' . $exception->getMessage());
            $errorMsg = 'Could not delete file: ' . $exception->getMessage();
        }
    }
}

if (isset($_GET['delete_category']) && in_array($_GET['delete_category'], $validCategories, true)) {
    $delCat = (string)$_GET['delete_category'];
    try {
        $rows = $supabase->select('course_files', array(
            'select' => 'id,storage_bucket,storage_path',
            'sid' => 'eq.' . $sid,
            'module' => 'eq.assignment',
            'category' => 'eq.' . $delCat,
        ));
        foreach ($rows as $rec) {
            $bucket = !empty($rec['storage_bucket']) ? (string)$rec['storage_bucket'] : 'course-files';
            $supabase->storageDelete($bucket, (string)$rec['storage_path']);
            $supabase->delete('course_files', array('id' => 'eq.' . (int)$rec['id'], 'sid' => 'eq.' . $sid));
        }
        header('Location: assignment.php?deleted=1');
        exit;
    } catch (Throwable $exception) {
        error_log('Assignment category delete failed: ' . $exception->getMessage());
        $errorMsg = 'Could not delete assignment files.';
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['upload_slot'])) {
    $category = isset($_POST['category']) ? (string)$_POST['category'] : '';
    $slot = isset($_POST['slot']) ? (string)$_POST['slot'] : '';
    $upload = isset($_FILES['file']) ? $_FILES['file'] : null;

    if (!in_array($category, $validCategories, true) || !in_array($slot, $validSlots, true)) {
        $errorMsg = 'Invalid assignment slot selected.';
    } elseif (!$upload || !isset($upload['error']) || $upload['error'] !== UPLOAD_ERR_OK || $upload['size'] <= 0 || $upload['size'] > 20 * 1024 * 1024) {
        $errorMsg = 'Choose a valid file smaller than 20 MB.';
    } else {
        $originalName = basename(str_replace('\\', '/', (string)$upload['name']));
        $extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
        if (!in_array($extension, $allowedTypes, true) || !is_uploaded_file($upload['tmp_name'])) {
            $errorMsg = 'Unsupported file type.';
        } else {
            $sha256 = hash_file('sha256', $upload['tmp_name']);
            $mimeType = sb_mime_type_for_extension($extension);
            $storagePath = $sid . '/assignment/' . $category . '/' . bin2hex(random_bytes(16)) . '_' . $slot . '.' . $extension;
            try {
                $existing = $supabase->selectOne('course_files', array(
                    'select' => 'id,storage_bucket,storage_path',
                    'sid' => 'eq.' . $sid,
                    'module' => 'eq.assignment',
                    'category' => 'eq.' . $category,
                    'slot' => 'eq.' . $slot,
                ));

                $supabase->storageUpload('course-files', $storagePath, $upload['tmp_name'], $mimeType, false);
                try {
                    if ($existing) {
                        $supabase->update('course_files', array('id' => 'eq.' . (int)$existing['id']), array(
                            'faculty_id' => $userId,
                            'original_name' => substr($originalName, 0, 255),
                            'file_type' => $mimeType,
                            'file_size' => (int)$upload['size'],
                            'storage_bucket' => 'course-files',
                            'storage_path' => $storagePath,
                            'sha256' => $sha256,
                            'uploaded_at' => gmdate('c'),
                        ));
                        $oldBucket = !empty($existing['storage_bucket']) ? (string)$existing['storage_bucket'] : 'course-files';
                        try {
                            $supabase->storageDelete($oldBucket, (string)$existing['storage_path']);
                        } catch (Throwable $ignore) {
                        }
                    } else {
                        $supabase->insert('course_files', array(
                            'sid' => $sid,
                            'faculty_id' => $userId,
                            'module' => 'assignment',
                            'category' => $category,
                            'slot' => $slot,
                            'original_name' => substr($originalName, 0, 255),
                            'file_type' => $mimeType,
                            'file_size' => (int)$upload['size'],
                            'storage_bucket' => 'course-files',
                            'storage_path' => $storagePath,
                            'sha256' => $sha256,
                        ));
                    }
                } catch (Throwable $dbErr) {
                    try {
                        $supabase->storageDelete('course-files', $storagePath);
                    } catch (Throwable $ignore) {
                    }
                    throw $dbErr;
                }
                header('Location: assignment.php?uploaded=1');
                exit;
            } catch (Throwable $exception) {
                error_log('Assignment upload failed: ' . $exception->getMessage());
                $errorMsg = 'Upload failed: ' . $exception->getMessage();
            }
        }
    }
}

$statusRow = ensure_course_status($supabase, $sid);
$sta = isset($statusRow['assignment']) ? (string)$statusRow['assignment'] : '';

if (isset($_GET['send'])) {
    $value = (substr($sta, 0, 5) !== '_req_') ? ('_req_' . $sta) : substr($sta, 5);
    try {
        $supabase->update('status', array('sid' => 'eq.' . $sid), array('assignment' => $value));
    } catch (Throwable $exception) {
        error_log('Assignment status update failed: ' . $exception->getMessage());
    }
    header('Location: assignment.php');
    exit;
}

$slotFiles = array();
try {
    $rows = $supabase->select('course_files', array(
        'select' => 'id,category,slot,original_name,file_type,file_size,uploaded_at',
        'sid' => 'eq.' . $sid,
        'module' => 'eq.assignment',
        'order' => 'uploaded_at.desc',
    ));
    foreach ($rows as $row) {
        $slotFiles[$row['category']][$row['slot']] = $row;
    }
} catch (Throwable $exception) {
    error_log('Fetch assignment files failed: ' . $exception->getMessage());
}

include('../header/header.php');
?>
<!DOCTYPE html>
<html>
<head>
    <title>Assignment</title>
    <link rel="stylesheet" type="text/css" href="../css/bootstrap.css">
    <script type="text/javascript" src="../js/jquery-1.9.1.min.js"></script>
    <script type="text/javascript" src="../js/jquery.min.js"></script>
    <script type="text/javascript" src="../js/bootstrap.min.js"></script>
    <link rel="stylesheet" type="text/css" href="../css/drag-upload.css">
    <script type="text/javascript" src="../js/drag-upload.js"></script>
    <style type="text/css">
        .card { border-radius: 7px; box-shadow: 0 10px 15px rgba(0,0,0,0.3); min-height: 150px; margin-bottom: 40px; padding-bottom: 12px; }
        .card img { height: 130px; width: 130px; border-radius: 5px; margin: 10px; }
        .title { font-size: 25px; margin-top: 8px; }
        .pbutton { border: none; outline: none; color: white; min-height: 50px; width: 100%; border-radius: 10px; background-color: #3498db; padding: 6px; font-size: 13px; }
        .pbutton.has-file { background-color: #18865c; }
        .modal-dialog { width: 90%; }
        iframe { height: 600px; width: 100%; overflow: hidden; }
        #sidebar { padding-left: 20px; }
        #sidebar.active { margin-left: -275px; }
        ul { list-style: none; }
    </style>
</head>
<body>
    <div class="container" style="padding-top: 40px;">
        <?php if ($successMsg !== '') { ?><div class="alert alert-success"><?php echo htmlspecialchars($successMsg, ENT_QUOTES, 'UTF-8'); ?></div><?php } ?>
        <?php if ($errorMsg !== '') { ?><div class="alert alert-danger"><?php echo htmlspecialchars($errorMsg, ENT_QUOTES, 'UTF-8'); ?></div><?php } ?>

        <?php foreach (array('assignment1' => array('title' => 'Assignment - 1', 'num' => 1), 'assignment2' => array('title' => 'Assignment - 2', 'num' => 2)) as $cat => $meta) { ?>
        <div class="row card">
            <div class="col-sm-2">
                <img src="defaults/paper.png" alt="Assignment">
            </div>
            <div class="col-sm-10">
                <div class="title"><?php echo htmlspecialchars($meta['title'], ENT_QUOTES, 'UTF-8'); ?></div>
                <div class="modified" style="margin-bottom: 15px; color:#555;">Stored in Supabase Storage</div>

                <?php
                $coFile = isset($slotFiles[$cat]['co']) ? $slotFiles[$cat]['co'] : null;
                $btFile = isset($slotFiles[$cat]['blooms_taxonomy']) ? $slotFiles[$cat]['blooms_taxonomy'] : null;
                $mkFile = isset($slotFiles[$cat]['marks']) ? $slotFiles[$cat]['marks'] : null;
                ?>
                <div class="col-sm-2">
                    <button class="pbutton<?php echo $coFile ? ' has-file' : ''; ?>" onclick="loadmodel('<?php echo $cat; ?>', 'co', <?php echo $coFile ? (int)$coFile['id'] : 0; ?>, <?php echo htmlspecialchars(json_encode($coFile ? $coFile['original_name'] : ''), ENT_QUOTES, 'UTF-8'); ?>)">CO Attainment</button>
                </div>
                <div class="col-sm-2">
                    <button class="pbutton<?php echo $btFile ? ' has-file' : ''; ?>" onclick="loadmodel('<?php echo $cat; ?>', 'blooms_taxonomy', <?php echo $btFile ? (int)$btFile['id'] : 0; ?>, <?php echo htmlspecialchars(json_encode($btFile ? $btFile['original_name'] : ''), ENT_QUOTES, 'UTF-8'); ?>)">Bloom's Taxonomy</button>
                </div>
                <div class="col-sm-2"><button class="pbutton" onclick='window.location.href="../rubrics/index.php?assignment=<?php echo $meta['num']; ?>"'>Rubric</button></div>
                <div class="col-sm-2">
                    <button class="pbutton<?php echo $mkFile ? ' has-file' : ''; ?>" onclick="loadmodel('<?php echo $cat; ?>', 'marks', <?php echo $mkFile ? (int)$mkFile['id'] : 0; ?>, <?php echo htmlspecialchars(json_encode($mkFile ? $mkFile['original_name'] : ''), ENT_QUOTES, 'UTF-8'); ?>)">Marks</button>
                </div>
                <div class="col-sm-2"><button class="pbutton" style="background-color:#ba4451;" onclick="window.location.href='assignment.php?delete_category=<?php echo $cat; ?>'">Delete</button></div>
            </div>
        </div>
        <?php } ?>
    </div>

    <div aria-hidden="true" id="myModalLabel" aria-labelledby="myModalLabel" class="modal fade" role="dialog" tabindex="-1">
        <div class="modal-dialog modal-lg" role="document">
            <div class="modal-content">
                <div class="modal-header">
                    <button type="button" class="close" data-dismiss="modal">&times;</button>
                    <h4 class="modal-title" id="model_title">Document</h4>
                </div>
                <div class="modal-body mb-0 p-0">
                    <iframe id="model_frame" src="" frameborder="0"></iframe>
                </div>
                <div class="modal-footer">
                    <a class="btn btn-primary" href="#" id="model_download" target="_blank">Download</a>
                    <button id="model_upload" class="btn btn-success" type="button" onclick="openSlotUpload()">Upload</button>
                    <button id="model_delete" class="btn btn-danger" type="button">Delete</button>
                    <button class="btn btn-default" data-dismiss="modal" type="button">Close</button>
                </div>
            </div>
        </div>
    </div>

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
                    <button style="float: right; margin-right: 10px;" onclick="window.location.href='assignment.php?send=1'"><?php echo (substr($sta, 0, 5) != "_req_") ? "Send" : "Unsend"; ?> Request</button>
                </div>
                <?php
                    if (substr($sta, 0, 5) == "_req_") echo htmlspecialchars(substr($sta, 5), ENT_QUOTES, 'UTF-8');
                    else echo htmlspecialchars($sta, ENT_QUOTES, 'UTF-8');
                ?>
            </div>
        </div>
    </div>

    <form method="post" action="assignment.php" id="upload_pdf_form" enctype="multipart/form-data" hidden>
        <input type="hidden" name="upload_slot" value="1">
        <input type="hidden" name="category" id="upload_category" value="">
        <input type="hidden" name="slot" id="upload_slot_input" value="">
        <input class="file_select" type="file" name="file" accept=".pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.jpg,.jpeg,.png,.gif" onchange="document.getElementById('upload_pdf_form').submit();">
    </form>
    <script type="text/javascript">
        $('#sta').click(() => { $('#sta_msg').toggle(); });
        var currentCategory = '';
        var currentSlot = '';

        function openSlotUpload() {
            document.getElementById('upload_category').value = currentCategory;
            document.getElementById('upload_slot_input').value = currentSlot;
            window.sjcOpenLegacyUpload('upload_pdf_form', '.file_select', 'assignment.php');
        }

        function loadmodel(category, slot, fileId, fileName) {
            currentCategory = category;
            currentSlot = slot;
            $('#model_title').text(fileName ? fileName : (category.toUpperCase() + ' · ' + slot + ' (no file uploaded)'));
            if (fileId > 0) {
                $('#model_frame').attr('src', '../fileupload/download.php?id=' + fileId);
                $('#model_download').attr('href', '../fileupload/download.php?id=' + fileId + '&download=1').show();
                $('#model_delete').show().attr('onclick', "window.location.href='assignment.php?delete_id=" + fileId + "'");
            } else {
                $('#model_frame').attr('src', 'defaults/upload_file.jpg');
                $('#model_download').attr('href', '#').hide();
                $('#model_delete').hide();
            }
            $('#myModalLabel').modal('show');
        }
    </script>
</body>
</html>
