<?php
if (session_status() !== PHP_SESSION_ACTIVE) session_start();
require_once __DIR__ . '/../db.php';
sb_require_auth(null, '../login/index_login.php');

$sid = isset($_SESSION['sid']) ? (int)$_SESSION['sid'] : 0;
$courseAccess = sb_verify_course_access($supabase, $sid);
if (!$courseAccess) {
    header('Location: ../dashboard/index.php');
    exit;
}

if (isset($_GET['create_roleplay'])) {
    $name = trim((string)$_GET['create_roleplay']);
    if ($name !== '') {
        try {
            $supabase->insert('roleplay', array(
                'sid' => $sid,
                'modified' => gmdate('Y-m-d'),
                'name' => $name,
                'data' => '',
            ));
        } catch (Throwable $exception) {
            error_log('Create roleplay failed: ' . $exception->getMessage());
        }
    }
    header('Location: index.php');
    exit;
}

if (isset($_GET['del_rid'])) {
    $rid = (int)$_GET['del_rid'];
    if ($rid > 0) {
        try {
            $supabase->delete('roleplay', array('id' => 'eq.' . $rid, 'sid' => 'eq.' . $sid));
        } catch (Throwable $exception) {
            error_log('Delete roleplay failed: ' . $exception->getMessage());
        }
    }
    header('Location: index.php');
    exit;
}

$roleplays = array();
try {
    $roleplays = $supabase->select('roleplay', array(
        'select' => 'id,modified,name',
        'sid' => 'eq.' . $sid,
        'order' => 'id.desc',
    ));
} catch (Throwable $exception) {
    error_log('Fetch roleplay failed: ' . $exception->getMessage());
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
            .view button
            {
                color: white;
                border: none;
                outline: none;
                border-radius: 20px;
                height: 30px;
                width: 250px;
                background-color: rgba(25, 181, 254, 1);
            }
            table button
            {
                color: white;
                border: none;
                outline: none;
                border-radius: 20px;
                height: 30px;
                width: 100px;
                background-color: rgba(25, 181, 254, 1);
            }
            th,td
            {
                text-align: center;
            }
        </style>
    </head>
    <body>
        <div class="container">
        <h3 style="text-align: center;">Role Play</h3>
            <div class="row" style="margin: 0;margin-top: 30px;">
                <div class="col-sm-2"></div>
                <div class="col-sm-8">
                    <div class="row">
                        <div class="col-sm-5" style="margin-left: 30px;">    
                            <input type="text" id="roleplay_name" placeholder="Roleplay Name" style="width: 100%;outline: none;border: none;border-bottom: 1px solid black;" name="">
                        </div>
                        <div class="col-sm-3">
                            <div class="view">
                                <button onclick="window.location.href='index.php?create_roleplay='+$('#roleplay_name').val()">New Role Play</button>
                            </div>
                        </div>
                        <div class="col-sm-2"></div>
                    </div>
                </div>
                <div class="col-sm-2"></div>
            </div>            
        </div>

        <div class="row" style="margin: 0;margin-top:30px;">
            <div class="col-sm-2"></div>
            <div class="col-sm-8">
                <table class="table table-striped">
                    <thead>
                    <tr>
                        <th style="text-align: center;">Date</th>
                        <th>Topic</th>
                        <!-- <th>Certificate id</th> -->
                        <!-- <th>Last Modified</th> -->
                        <th colspan="2" style="text-align: center;">Action</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php 
                    foreach ($roleplays as $data) {
                    ?>
                    <tr>
                        <td><?php echo htmlspecialchars($data['modified'], ENT_QUOTES, 'UTF-8'); ?></td>
                        <td><?php echo htmlspecialchars($data['name'], ENT_QUOTES, 'UTF-8'); ?></td>
                        <td style="padding-left: 0;padding-right: 0;"><button onclick="document.location.href='roleplay.php?rid=<?php echo (int)$data['id'] ?>'">View</button></td>
                        <td style="padding-left: 0;padding-right: 0;"><button onclick="document.location.href='index.php?del_rid=<?php echo (int)$data['id'] ?>'">Delete</button></td>
                    </tr>
                    <?php } ?>
                    </tbody>
                </table>
            </div>
            <div class="col-sm-2"></div>
            
        </div>
    </body>
</html>