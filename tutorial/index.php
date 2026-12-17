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

$count = 0;
$remedial = '';
try {
    $row = $supabase->selectOne('tutorial', array('select' => 'data', 'sid' => 'eq.' . $sid));
    if ($row) {
        $remedial = (string)$row['data'];
        $count = 1;
    }
} catch (Throwable $exception) {
    error_log('Fetch tutorial failed: ' . $exception->getMessage());
}

if (isset($_POST['save_tutorial'])) {
    $data = isset($_POST['data']) ? (string)$_POST['data'] : '';
    try {
        $supabase->insert('tutorial', array('sid' => $sid, 'data' => $data), array('upsert' => true, 'on_conflict' => 'sid'));
    } catch (Throwable $exception) {
        error_log('Save tutorial failed: ' . $exception->getMessage());
    }
    header('Location: index.php');
    exit;
}

$statusRow = ensure_course_status($supabase, $sid);
$sta = isset($statusRow['tutorial']) ? (string)$statusRow['tutorial'] : '';

if (isset($_GET['send'])) {
    $value = (substr($sta, 0, 5) !== '_req_') ? ('_req_' . $sta) : substr($sta, 5);
    try {
        $supabase->update('status', array('sid' => 'eq.' . $sid), array('tutorial' => $value));
    } catch (Throwable $exception) {
        error_log('Tutorial status update failed: ' . $exception->getMessage());
    }
    header('Location: index.php');
    exit;
}

include('../header/header.php');
?>

<!DOCTYPE html>
<html>

<head>
    <script type="text/javascript" src="../js/jquery.min.js"></script>

    <style>
        #sidebar
        {
            padding-left: 10px;
        }
        #sidebar.active {
          margin-left: -285px;
        }
        ul
        {
            list-style: none;
        }
        table,
        td {
            border: 1px solid black;
            text-align: center;
            font-family: arial, sans-serif;
            /*margin-left: 10%;*/
            /* border:2px solid #009879;*/
            border-collapse: collapse;
        }
        table {
            /*border: 3px solid #85144b;*/
        }
        th {
            background-color: #009879;
            color: #ffffff;
        }
        .button {
            position: absolute;
            transform: translate(-50%, -50%);
            margin-left: 51%;
        }
        .btn {
            border: 1px solid black;
            padding: 6px 10px;
            color: white;
            text-decoration: none;
            background-color: #009479;
            border-radius: 30px;
        }
        .btn:hover {
            background-color: #85144b;
        }
        input {
            background-color: #F5FFFA;
        }
        img {
            margin-left: 10%;
        }
        p {
            font-family: sans-serif;
            font-size: 19px;
            font-weight: bold;
            margin-left: 5%;
        }
        u {
            border-bottom: 2px solid #000;
        }
        ul {
            margin-left: 5%;
            font-family: sans-serif;
            font-size: 15.5px;
            margin-top: -30%%;
            font-weight: bold;
        }
        .ins {
            width: 76.6%;
            padding: 10px;
            margin-left: 10%;
            background: linear-gradient(to left, pink, skyblue);
            border: 4px solid #85144b;
        }
        #store
        {
            text-align: center;
            margin-top: 10px;
        }
    </style>
</head>

<body>
    <h1 style="text-align:center;font-weight: bold;font-family: 'Ultra', sans-serif; ">Tutorial Classes</h1>
    <div class="button">
        <button onclick="myCreateFunction()" class='btn'>Create row</button>
        <button onclick="myDeleteFunction()" class='btn'>Delete row</button>
        <input type="button" onclick="copy()" value=" Save " class='btn'>
    </div>
    <br>
    <?php 
      if ($count) echo "<div id='store'>".$remedial."</div>";
      else {
    ?>
    <div id="store">
        <table id="myTable" align="center">
            <tr>
                <th>Date</th>
                <th>Topic</th>
                <th>Description</th>
                <th>Course Outcome</th>
                <th>Level of Attainment</th>
            </tr>
            <tr>
                <td><input type="text" onchange='update(this)'></td>
                <td><input type="text" onchange='update(this)'></td>
                <td><input type="text" onchange='update(this)'></td>
                <td><input type="text" onchange='update(this)'></td>
                <td><input type="text" onchange='update(this)'></td>
            </tr>
        </table>
    </div>
    <?php } ?>
    <br>
    <br>

    <script>
        function myCreateFunction() 
        {
            var table = document.getElementById("myTable");
            var row = table.insertRow(-1);
            var cell1 = row.insertCell(0);
            var cell2 = row.insertCell(1);
            var cell3 = row.insertCell(2);
            var cell4 = row.insertCell(3);
            var cell5 = row.insertCell(4);
            cell1.innerHTML = "<input type='text' onchange='update(this)'>";
            cell2.innerHTML = "<input type='text' onchange='update(this)'>";
            cell3.innerHTML = "<input type='text' onchange='update(this)'>";
            cell4.innerHTML = "<input type='text' onchange='update(this)'>";
            cell5.innerHTML = "<input type='text' onchange='update(this)'>";
        }

        /*function myDeleteFunction() {
          document.getElementById("myTable").deleteRow(-1);
        }*/
        function update(obj) 
        {
          if ($(obj).is("input")) $(obj).attr("value",$(obj).val());
          if ($(obj).is("textarea")) $(obj).text(obj.value);
        }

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
        function myDeleteFunction() {
            var table = document.getElementById("myTable");
            if (table.rows.length > 1) table.deleteRow(-1);
        }
        function copy()
        {
            var copy = $('#store').html();
            // $('#p2').html(copy);
            redirectPost("index.php",{save_tutorial : "yes", data : copy });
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
                padding: 5px 5px 55px 5px;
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