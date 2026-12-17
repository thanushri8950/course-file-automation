<?php
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}
require_once __DIR__ . '/../db.php';
sb_require_auth(null, '../login/index_login.php');

$sid = isset($_SESSION['sid']) ? (int)$_SESSION['sid'] : 0;
$mid = isset($_GET['mid']) ? (string)$_GET['mid'] : '1';
$courseAccess = sb_verify_course_access($supabase, $sid);
if (!$courseAccess) {
    exit('Course access denied.');
}

$targets = array();
try {
    $rows = $supabase->rpc('get_peer_review_targets', array('p_sid' => $sid));
    if (is_array($rows)) {
        $targets = $rows;
    }
} catch (Throwable $exception) {
    error_log('get_peer_review_targets failed: ' . $exception->getMessage());
}
?>
<!DOCTYPE html>
<html>
    <head>
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <link rel="stylesheet" href="https://maxcdn.bootstrapcdn.com/bootstrap/4.4.1/css/bootstrap.min.css">
        <style>
            table button {
                color: white; border: none; outline: none; border-radius: 20px;
                height: 30px; width: 100px; background-color: rgba(25, 181, 254, 1);
            }
        </style>
    </head>
    <body>
        <div class="row" style="margin-top:30px;">
            <div class="col-sm-8">
                <table class="table table-striped" style="text-align: center; width:500px; margin-left: 30px;">
                    <thead>
                    <tr>
                        <th style="text-align: center;">Faculty Name</th>
                        <th style="width: 40px;">Action</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($targets as $data) { ?>
                    <tr>
                        <td><?php echo htmlspecialchars($data['faculty_name'], ENT_QUOTES, 'UTF-8'); ?></td>
                        <td style="width: 40px;"><button onclick='window.parent.location.href="midpapers.php?mid=<?php echo rawurlencode($mid); ?>&send_to_sid=<?php echo (int)$data['sid']; ?>"'>Send</button></td>
                    </tr>
                    <?php } ?>
                    </tbody>
                </table>
            </div>
            <div class="col-sm-2"></div>
        </div>
    </body>
</html>
