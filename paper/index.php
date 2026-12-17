<?php
session_start();
require_once __DIR__ . '/../db.php';
sb_require_auth(null, '../login/index_login.php');

if (isset($_GET['del_paper_id'])) {
    $delId = (int)$_GET['del_paper_id'];
    if ($delId > 0) {
        try {
            $supabase->delete('papers', array(
                'id' => 'eq.' . $delId,
                'user_id' => 'eq.' . (int)$_SESSION['userid'],
            ));
        } catch (Throwable $exception) {
            error_log('Delete paper failed: ' . $exception->getMessage());
        }
    }
}

$id = (int)$_SESSION['userid'];
$rows = array();
try {
    $rows = $supabase->select('papers', array(
        'select' => 'id,type,modified',
        'user_id' => 'eq.' . $id,
        'order' => 'modified.desc',
    ));
} catch (Throwable $exception) {
    error_log('List papers failed: ' . $exception->getMessage());
}

include('../header/header.php');
?>


<!doctype html>
<html>
    <head> 
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <link rel="stylesheet" href="https://maxcdn.bootstrapcdn.com/bootstrap/4.4.1/css/bootstrap.min.css">
        <script src="https://ajax.googleapis.com/ajax/libs/jquery/3.4.1/jquery.min.js"></script>
        <script src="https://cdnjs.cloudflare.com/ajax/libs/popper.js/1.16.0/umd/popper.min.js"></script>
        <script src="https://maxcdn.bootstrapcdn.com/bootstrap/4.4.1/js/bootstrap.min.js"></script>

        <style>
            #sidebar
            {
                padding-left: 10px;
                margin-left: -250px;
            }
            #sidebar.active {
              margin-left: -505px;
            }
            ul
            {
                list-style: none;
            }
            .input input
            {
                outline: none;
                border: none;
                border: 1px solid black;
                border-radius: 20px;
                /* width: 300px; */
                width: 100%;
                padding: 2px 7px;
            }
            button
            {
                border: none;
                outline: none;
                border-radius: 20px;
                height: 30px;
                width: 100px;
                background-color: rgba(25, 181, 254, 1);
            }
        </style>
    </head>
    <body>
        <div class="container">
        <h3 style="text-align: center;">Open Book Test</h3>
                       
        <div align="center" class="view" style="margin-top: 30px;">
            <button onclick="window.location.href='paper.php'">New Paper</button>
        </div>
        </div>

        <div class="row" style="margin-top:30px;">
            <div class="col-sm-2"></div>
            <div class="col-sm-8">
                <table class="table table-striped">
                    <thead>
                    <tr>
                        <th>Paper</th>
                        <!-- <th>Contest</th> -->
                        <!-- <th>Certificate id</th> -->
                        <th>Last Modified</th>
                        <th>Action</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php 
                    foreach ($rows as $data) {
                    ?>
                    <tr>
                        <td><?php echo htmlspecialchars($data['type'], ENT_QUOTES, 'UTF-8'); ?></td>
                        <td><?php echo htmlspecialchars($data['modified'], ENT_QUOTES, 'UTF-8'); ?></td>
                        <td style="padding-left: 0;padding-right: 0;"><button onclick="document.location.href='paperview.php?paper_id=<?php echo (int)$data['id'] ?>'">View</button></td>
                        <td style="padding-left: 0;padding-right: 0;"><button onclick="document.location.href='paper.php?paper_id=<?php echo (int)$data['id'] ?>'">Edit</button></td>
                        <td style="padding-left: 0;padding-right: 0;"><button onclick="document.location.href='index.php?del_paper_id=<?php echo (int)$data['id'] ?>'">Delete</button></td>
                    </tr>
                    <?php } ?>
                    </tbody>
                </table>
            </div>
            <div class="col-sm-2"></div>
            
        </div>
    </body>
</html>