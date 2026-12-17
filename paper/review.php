<?php
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}
require_once __DIR__ . '/../db.php';
sb_require_auth(null, '../login/index_login.php');

$rid = isset($_GET['rid']) ? (int)$_GET['rid'] : 0;
$mid_path = 'defaults/upload_file.jpg';

if ($rid > 0) {
    try {
        $rev = $supabase->selectOne('review', array(
            'select' => 'id,from_sid,type',
            'id' => 'eq.' . $rid,
        ));
        if ($rev) {
            $midCat = ((string)$rev['type'] === '2') ? 'mid2' : 'mid1';
            $paperFile = $supabase->selectOne('course_files', array(
                'select' => 'id',
                'sid' => 'eq.' . (int)$rev['from_sid'],
                'module' => 'eq.midpapers',
                'category' => 'eq.' . $midCat,
                'slot' => 'eq.paper',
            ));
            if ($paperFile) {
                $mid_path = '../fileupload/download.php?id=' . (int)$paperFile['id'];
            }
        }
    } catch (Throwable $exception) {
        error_log('Review paper lookup failed: ' . $exception->getMessage());
    }
}

include('../header/header.php');
?>
<!DOCTYPE html>
<html>
<head>
    <title>Peer Review</title>
    <style type="text/css">
        #sidebar { padding-left: 20px; }
        #sidebar.active { margin-left: -290px; }
        ul { list-style: none; }
        iframe { float: left; height: 800px; width: 49%; }
    </style>
</head>
<body>
    <iframe src="<?php echo htmlspecialchars($mid_path, ENT_QUOTES, 'UTF-8'); ?>" scrolling="hidden" frameborder="0"></iframe>
    <iframe src="review_page.php?rid=<?php echo (int)$rid; ?>"></iframe>
</body>
</html>
