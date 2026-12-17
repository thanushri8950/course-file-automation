<?php
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}
require_once __DIR__ . '/../db.php';

sb_require_auth(null, 'index_login.php');

$resetError = '';
$resetSuccess = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['change'])) {
    $password1 = isset($_POST['password1']) ? (string)$_POST['password1'] : '';
    $password2 = isset($_POST['password2']) ? (string)$_POST['password2'] : '';
    if (strlen($password1) < 6) {
        $resetError = 'Password must be at least 6 characters.';
    } elseif ($password1 !== $password2) {
        $resetError = 'The passwords do not match. Enter them again.';
    } else {
        try {
            $supabase->updateOwnPassword(sb_token(), $password1);
            header('Location: logout.php');
            exit;
        } catch (Throwable $exception) {
            error_log('Password update failed: ' . $exception->getMessage());
            $resetError = 'The password could not be updated: ' . $exception->getMessage();
        }
    }
}

include('header.php');
?>
<!DOCTYPE html>
<html lang="en">
    <head>
        <meta charset="utf-8">
        <meta http-equiv="X-UA-Compatible" content="IE=edge">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>Change Password | SJEC Course File</title>
        <link href="https://fonts.googleapis.com/css?family=Roboto|Varela+Round" rel="stylesheet">
        <link rel="stylesheet" href="https://maxcdn.bootstrapcdn.com/font-awesome/4.7.0/css/font-awesome.min.css">
        <link rel="stylesheet" href="https://maxcdn.bootstrapcdn.com/bootstrap/3.3.7/css/bootstrap.min.css">
        <link rel="stylesheet" href="animate.css">
        <script src="https://ajax.googleapis.com/ajax/libs/jquery/1.12.4/jquery.min.js"></script>
        <script src="https://maxcdn.bootstrapcdn.com/bootstrap/3.3.7/js/bootstrap.min.js"></script>
        <style type="text/css">
            body {
                font-family: 'Varela Round', sans-serif;
                background: linear-gradient(to right, #667db6, #0082c8, #0082c8, #667db6);
            }
            .modal-login { width: 350px; }
            .modal-login .modal-content {
                color: #999;
                border-radius: 5px;
                margin-bottom: 15px;
                background: #fff;
                border: 1px solid #f3f3f3;
                box-shadow: 0px 2px 2px rgba(0, 0, 0, 0.3);
                padding: 25px;
            }
            .modal-login .modal-header { border-bottom: none; justify-content: right; }
            .modal-login h4 { color: #636363; text-align: center; font-size: 26px; margin-top: 0; }
            .modal-login .form-group { margin-bottom: 20px; }
            .modal-login .btn {
                font-size: 16px;
                font-weight: bold;
                background: #19aa8d;
                border-radius: 3px;
                border: none;
                min-width: 140px;
                outline: none !important;
            }
            .modal-login .btn:hover, .modal-login .btn:focus { background: #179b81; }
        </style>
    </head>
    <body>
        <div class="title animated fadeInDown"><h2 style="text-align:center; color: #fff;"><b>COURSE FILE</b></h2></div>
        <div class="container-fluid">
            <div class="row">
                <div>
                    <div class="modal-dialog modal-login animated fadeInUp faster">
                        <div class="modal-content">
                            <div class="modal-header">
                                <h4 class="modal-title">Change Password</h4>
                            </div>
                            <div class="modal-body">
                                <?php if ($resetError !== '') { ?><p class="text-danger" role="alert"><?php echo htmlspecialchars($resetError, ENT_QUOTES, 'UTF-8'); ?></p><?php } ?>
                                <form action="" method="post">
                                    <div class="form-group">
                                        <div class="input-group">
                                            <span class="input-group-addon"><i class="fa fa-lock"></i></span>
                                            <input type="password" class="form-control" name="password1" placeholder="New Password" minlength="6" required>
                                        </div>
                                    </div>
                                    <div class="form-group">
                                        <div class="input-group">
                                            <span class="input-group-addon"><i class="fa fa-lock"></i></span>
                                            <input type="password" class="form-control" name="password2" placeholder="Confirm Password" minlength="6" required>
                                        </div>
                                    </div>
                                    <div class="form-group">
                                        <button type="submit" name="change" class="btn btn-primary btn-block btn-lg">Change Password</button>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </body>
</html>
