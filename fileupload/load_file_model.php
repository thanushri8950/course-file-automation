<?php
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}
require_once __DIR__ . '/../db.php';
sb_require_auth(null, '../login/index_login.php');

$page = isset($_GET['page']) ? (string)$_GET['page'] : '';
$fileId = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$sid = isset($_SESSION['sid']) ? (int)$_SESSION['sid'] : 0;

$fileRec = null;
if ($fileId > 0 && $sid > 0) {
    try {
        $fileRec = $supabase->selectOne('course_files', array(
            'select' => 'id,original_name,file_type,file_size,uploaded_at',
            'id' => 'eq.' . $fileId,
            'sid' => 'eq.' . $sid,
        ));
    } catch (Throwable $exception) {
        $fileRec = null;
    }
}

$viewUrl = $fileRec ? ('download.php?id=' . (int)$fileRec['id']) : 'defaults/no_file_uploaded.png';
$downloadUrl = $fileRec ? ('download.php?id=' . (int)$fileRec['id'] . '&download=1') : '#';
$isImageOrPdf = $fileRec && (strpos((string)$fileRec['file_type'], 'pdf') !== false || strpos((string)$fileRec['file_type'], 'image/') === 0);
?>
<div aria-hidden="true" id="myModalLabel" aria-labelledby="myModalLabel" class="modal fade" role="dialog" tabindex="-1">
    <div class="modal-dialog modal-lg" role="document">
        <div class="modal-content">
            <div class="modal-body mb-0 p-0">
                <?php if ($fileRec && !$isImageOrPdf) { ?>
                    <div style="padding:40px;text-align:center;">
                        <h4><?php echo htmlspecialchars($fileRec['original_name'], ENT_QUOTES, 'UTF-8'); ?></h4>
                        <p>Preview in browser is not supported for this Office document type. Use <strong>Download</strong> below to open it.</p>
                    </div>
                <?php } else { ?>
                    <iframe src="<?php echo htmlspecialchars($viewUrl, ENT_QUOTES, 'UTF-8'); ?>" frameborder="0"></iframe>
                <?php } ?>
            </div>
            <div class="modal-footer">
                <?php if ($fileRec) { ?>
                <form method="post" action="index.php?page=<?php echo rawurlencode($page); ?>" style="position: absolute; left: 15px;">
                    <input type="hidden" name="file_id" value="<?php echo (int)$fileRec['id']; ?>">
                    <input type="text" name="new_name" style="outline: none; border: 0; border-bottom: 1px solid black;" placeholder="Rename File" required>
                    <input type="submit" name="rename" value="Rename" class="btn btn-outline-primary btn-rounded btn-md ml-4 text-center">
                </form>
                <a class="btn btn-primary" href="<?php echo htmlspecialchars($downloadUrl, ENT_QUOTES, 'UTF-8'); ?>" target="_blank">Download</a>
                <button class="btn btn-danger" type="button" onclick="window.location.href='index.php?page=<?php echo rawurlencode($page); ?>&delete_id=<?php echo (int)$fileRec['id']; ?>'">Delete</button>
                <?php } ?>
                <button class="btn btn-default" data-dismiss="modal" type="button">Close</button>
            </div>
        </div>
    </div>
</div>
