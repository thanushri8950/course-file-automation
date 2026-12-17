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

if (isset($_GET['create'])) {
    try {
        $supabase->insert('remedial', array(
            'sid' => $sid,
            'date' => gmdate('Y-m-d'),
            'remedial' => '',
        ));
    } catch (Throwable $exception) {
        error_log('Create remedial failed: ' . $exception->getMessage());
    }
    header('Location: index.php');
    exit;
}

if (isset($_GET['del_rid'])) {
    $rid = (int)$_GET['del_rid'];
    if ($rid > 0) {
        try {
            $supabase->delete('remedial', array('id' => 'eq.' . $rid, 'sid' => 'eq.' . $sid));
        } catch (Throwable $exception) {
            error_log('Delete remedial failed: ' . $exception->getMessage());
        }
    }
    header('Location: index.php');
    exit;
}

$remedials = array();
try {
    $remedials = $supabase->select('remedial', array(
        'select' => 'id,date',
        'sid' => 'eq.' . $sid,
        'order' => 'id.desc',
    ));
} catch (Throwable $exception) {
    error_log('Fetch remedial failed: ' . $exception->getMessage());
}

$statusRow = ensure_course_status($supabase, $sid);
$sta = isset($statusRow['remedial']) ? (string)$statusRow['remedial'] : '';

if (isset($_GET['send'])) {
    $value = (substr($sta, 0, 5) !== '_req_') ? ('_req_' . $sta) : substr($sta, 5);
    try {
        $supabase->update('status', array('sid' => 'eq.' . $sid), array('remedial' => $value));
    } catch (Throwable $exception) {
        error_log('Remedial status update failed: ' . $exception->getMessage());
    }
    header('Location: index.php');
    exit;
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
        <h3 style="text-align: center;">Remedial Classes</h3>
            <div class="row" style="margin-top: 30px;">
                <div class="col-sm-2"></div>
                <div class="col-sm-8">
                    <div class="row">
                        <div class="col-sm-4"></div>
                        <div class="col-sm-3">
                            <div class="view">
                                <button onclick="window.location.href='index.php?create'">New Remedial Form</button>
                            </div>
                        </div>
                        <div class="col-sm-5"></div>
                    </div>
                </div>
                <div class="col-sm-2"></div>
            </div>            
        </div>

        <div class="row" style="margin-top:30px;">
            <div class="col-sm-2"></div>
            <div class="col-sm-8">
                <table class="table table-striped">
                    <thead>
                    <tr>
                        <th style="text-align: center;">Date</th>
                        <!-- <th>Contest</th> -->
                        <!-- <th>Certificate id</th> -->
                        <!-- <th>Last Modified</th> -->
                        <th colspan="2" style="text-align: center;">Action</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php 
                    foreach ($remedials as $data) {
                    ?>
                    <tr>
                        <td><?php echo htmlspecialchars($data['date'], ENT_QUOTES, 'UTF-8'); ?></td>
                        <td style="padding-left: 0;padding-right: 0;"><button onclick="document.location.href='remedial.php?rid=<?php echo (int)$data['id'] ?>'">View</button></td>
                        <td style="padding-left: 0;padding-right: 0;"><button onclick="document.location.href='index.php?del_rid=<?php echo (int)$data['id'] ?>'">Delete</button></td>
                    </tr>
                    <?php } ?>
                    </tbody>
                </table>
            </div>
            <div class="col-sm-2"></div>
            
        </div>


        <!-- Sent to Admin -->


        <style type="text/css">
            #sta
            {
                position: fixed;
                bottom: 30px;
                right: 30px;
                text-align: center;
            }
            #sta_btn
            {
                border-radius: 50%;
                /*background-color: rgb(52, 69, 200);*/
                height: 50px;
                width: 50px;
                padding-top: 10px;
                border: 1px solid black;
                cursor: pointer;    
            }
            #sta_head
            {
                position: fixed;
                text-align: left;
                padding: 5px;
                background-color: white;
                bottom: 40px;
                right: 100px;
                width: 250px;
                border: 1px solid black;
                border-radius: 5px;
            }
            #sta_desc
            {
                position: fixed;
                text-align: left;
                padding: 5px 5px 70px 5px;
                background-color: white;
                bottom: 40px;
                right: 100px;
                width: 250px;
                border: 1px solid black;
                border-radius: 5px;
            }
            #sta_msg
            {
                display: none;
            }
        </style>

        <div id="sta">
            <div id="sta_btn"><i class="fa fa-paper-plane-o fa-2x" aria-hidden='true'></i></div>
            <div id="sta_msg">
                <div id="sta_desc">
                    <div id="sta_head">
                        Status : 
                        <?php
                            if(substr($sta, 0, 5) == "_req_") echo "Requested"; 
                            else if(strpos($sta, 'Completed') !== false) echo "Completed"; 
                            else echo "Remarks Given by Admin";
                        ?>
                        <br>
                        <button style="float: right; margin-right: 10px;"  onclick="window.location.href='<?php echo "index.php?send" ?>' "><?php if(substr($sta, 0, 5) != "_req_") echo "Send"; else echo "Unsend"; ?> Request</button>
                    </div>
                    <?php 
                        if(substr($sta, 0, 5) == "_req_") echo substr($sta, 5);
                        else echo $sta;
                    ?>
                </div>
            </div>
        </div>
        <script>
            $('#sta').click(()=> {
                $('#sta_msg').toggle();
            });
        </script>
        <!-- end  -->

    </body>
</html>
