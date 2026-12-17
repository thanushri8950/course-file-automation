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

if (isset($_POST['save_quiz'])) {
    $name = trim(isset($_POST['qname']) ? (string)$_POST['qname'] : '');
    $link = trim(isset($_POST['qlink']) ? (string)$_POST['qlink'] : '');
    if ($name !== '' && $link !== '') {
        try {
            $supabase->insert('quiz', array(
                'sid' => $sid,
                'name' => $name,
                'link' => $link,
            ));
        } catch (Throwable $exception) {
            error_log('Save quiz failed: ' . $exception->getMessage());
        }
    }
    header('Location: index.php');
    exit;
}

if (isset($_GET['del_quiz_link'])) {
    $qid = (int)$_GET['del_quiz_link'];
    if ($qid > 0) {
        try {
            $supabase->delete('quiz', array('id' => 'eq.' . $qid, 'sid' => 'eq.' . $sid));
        } catch (Throwable $exception) {
            error_log('Delete quiz failed: ' . $exception->getMessage());
        }
    }
    header('Location: index.php');
    exit;
}

$quizzes = array();
try {
    $quizzes = $supabase->select('quiz', array(
        'select' => 'id,name,link',
        'sid' => 'eq.' . $sid,
        'order' => 'id.desc',
    ));
} catch (Throwable $exception) {
    error_log('Fetch quiz failed: ' . $exception->getMessage());
}

$statusRow = ensure_course_status($supabase, $sid);
$sta = isset($statusRow['quiz']) ? (string)$statusRow['quiz'] : '';

if (isset($_GET['send'])) {
    $value = (substr($sta, 0, 5) !== '_req_') ? ('_req_' . $sta) : substr($sta, 5);
    try {
        $supabase->update('status', array('sid' => 'eq.' . $sid), array('quiz' => $value));
    } catch (Throwable $exception) {
        error_log('Quiz status update failed: ' . $exception->getMessage());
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
                width: 150px;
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
            <div class="row" style="margin-top: 30px;">
                <div class="col-sm-2"></div>
                <div class="col-sm-8">
                    <div class="row">
                        <!-- <div class="col-sm-3"></div> -->
                        <div class="col-sm-12">
                            <div class="view">
                                <input type="text" style="width: 250px;" id="new_name" placeholder="Quiz Name">
                                <input type="text" style="width: 300px;" id="new_link" placeholder="Quiz Link">
                                <button id="save_new_link" onclick="save_link()">Link Quiz</button>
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
                        <th style="text-align: center;">Name</th>
                        <!-- <th>Contest</th> -->
                        <!-- <th>Certificate id</th> -->
                        <!-- <th>Last Modified</th> -->
                        <th colspan="2" style="text-align: center;">Action</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php 
                    foreach ($quizzes as $data) {
                        $rawLink = (string)$data['link'];
                        $hrefLink = (preg_match('/^https?:\/\//i', $rawLink)) ? $rawLink : ('http://' . $rawLink);
                    ?>
                    <tr>
                        <td><?php echo htmlspecialchars($data['name'], ENT_QUOTES, 'UTF-8'); ?></td>
                        <td style="padding-left: 0;padding-right: 0;"><button onclick="window.open(<?php echo htmlspecialchars(json_encode($hrefLink), ENT_QUOTES, 'UTF-8'); ?>, '_blank')">View</button></td>
                        <td style="padding-left: 0;padding-right: 0;"><button onclick="document.location.href='index.php?del_quiz_link=<?php echo (int)$data['id'] ?>'">Delete</button></td>
                    </tr>
                    <?php } ?>
                    </tbody>
                </table>
            </div>
            <div class="col-sm-2"></div>
            
        </div>

        <script>
            function redirectPost(url, data) {
                var form = document.createElement('form');
                document.body.appendChild(form);
                form.method = 'post';
                form.action = url;
                for (var name in data) {
                    var input = document.createElement('input');
                    input.type = 'hidden';
                    input.name = name;
                    input.value = data[name];
                    form.appendChild(input);
                }
                form.submit();
            }
            function save_link()
            {
                $('#save_new_link').focus();
                var name = $('#new_name').val();
                var link = $('#new_link').val();
                // var copy = $('#paper').html();
                // $('#p2').html(copy);
                redirectPost("index.php",{save_quiz : "yes", qname : name, qlink : link });
            }
        </script>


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