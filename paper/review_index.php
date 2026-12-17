<?php
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}
require_once __DIR__ . '/../db.php';
sb_require_auth(null, '../login/index_login.php');

$sid = isset($_SESSION['sid']) ? (int)$_SESSION['sid'] : 0;
$courseAccess = sb_verify_course_access($supabase, $sid);
if (!$courseAccess) {
    header('Location: ../dashboard/index.php');
    exit;
}

if (isset($_GET['delete']) && isset($_GET['rid'])) {
    $rid = (int)$_GET['rid'];
    if ($rid > 0) {
        try {
            $supabase->delete('review', array('id' => 'eq.' . $rid, 'from_sid' => 'eq.' . $sid));
        } catch (Throwable $exception) {
            error_log('Delete review failed: ' . $exception->getMessage());
        }
    }
    header('Location: review_index.php');
    exit;
}

$received = array();
$sent = array();
try {
    $rows = $supabase->rpc('get_course_reviews', array('p_sid' => $sid));
    if (is_array($rows)) {
        foreach ($rows as $row) {
            if (isset($row['direction']) && $row['direction'] === 'received') {
                $received[] = $row;
            } else {
                $sent[] = $row;
            }
        }
    }
} catch (Throwable $exception) {
    error_log('get_course_reviews failed: ' . $exception->getMessage());
}

include('../header/header.php');
?>
<!DOCTYPE html>
<html>
    <head>
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <link rel="stylesheet" href="https://maxcdn.bootstrapcdn.com/bootstrap/4.4.1/css/bootstrap.min.css">
        <script src="https://ajax.googleapis.com/ajax/libs/jquery/3.4.1/jquery.min.js"></script>
        <script src="https://cdnjs.cloudflare.com/ajax/libs/popper.js/1.16.0/umd/popper.min.js"></script>
        <script src="https://maxcdn.bootstrapcdn.com/bootstrap/4.4.1/js/bootstrap.min.js"></script>
        <style>
            #sidebar { padding-left: 10px; margin-left: -250px; }
            #sidebar.active { margin-left: -505px; }
            ul { list-style: none; }
            table button { color: white; border: none; outline: none; border-radius: 20px; height: 30px; width: 100px; background-color: rgba(25, 181, 254, 1); }
            th,td { text-align: center; }
        </style>
    </head>
    <body>
        <h3 align="center" style="margin-top:30px;">Review</h3>
        <div class="row" style="margin: 0; margin-top:30px;">
            <div class="col-sm-2"></div>
            <div class="col-sm-8">
                <h4 style="text-align: center;">Received</h4>
                <table class="table table-striped">
                    <thead>
                    <tr>
                        <th style="text-align: center;">Type</th>
                        <th>Faculty Name</th>
                        <th>Status</th>
                        <th colspan="1" style="text-align: center;">Action</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($received as $data) {
                        $status = ((int)$data['review_length'] > 0) ? 'Reviewed' : 'Pending';
                    ?>
                    <tr>
                        <td><?php echo 'Mid ' . htmlspecialchars($data['type'], ENT_QUOTES, 'UTF-8'); ?></td>
                        <td><?php echo htmlspecialchars($data['peer_name'], ENT_QUOTES, 'UTF-8'); ?></td>
                        <td><?php echo $status; ?></td>
                        <td style="padding-left: 0;padding-right: 0;"><button onclick="document.location.href='review.php?rid=<?php echo (int)$data['id']; ?>'">Review</button></td>
                    </tr>
                    <?php } ?>
                    </tbody>
                </table>
            </div>
            <div class="col-sm-2"></div>
        </div>

        <div class="row" style="margin: 0; margin-top:30px;">
            <div class="col-sm-2"></div>
            <div class="col-sm-8">
                <h4 style="text-align: center;">Sent</h4>
                <table class="table table-striped">
                    <thead>
                    <tr>
                        <th style="text-align: center;">Type</th>
                        <th>Faculty Name</th>
                        <th>Status</th>
                        <th colspan="1" style="text-align: center;">Action</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($sent as $data) {
                        $status = ((int)$data['review_length'] > 0) ? 'Reviewed' : 'Pending';
                    ?>
                    <tr>
                        <td><?php echo 'Mid ' . htmlspecialchars($data['type'], ENT_QUOTES, 'UTF-8'); ?></td>
                        <td><?php echo htmlspecialchars($data['peer_name'], ENT_QUOTES, 'UTF-8'); ?></td>
                        <td><?php echo $status; ?></td>
                        <td style="padding-left: 0;padding-right: 0;">
                            <button onclick="document.location.href='review.php?rid=<?php echo (int)$data['id']; ?>'">View</button>
                            <button onclick="document.location.href='review_index.php?delete=1&rid=<?php echo (int)$data['id']; ?>'">Delete</button>
                        </td>
                    </tr>
                    <?php } ?>
                    </tbody>
                </table>
            </div>
            <div class="col-sm-2"></div>
        </div>
    </body>
</html>
