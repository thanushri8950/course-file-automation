<?php
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}
require_once __DIR__ . '/../db.php';
include('header.php');

$email = isset($_GET['email']) ? trim((string)$_GET['email']) : '';
$statusMessage = '';
$statusType = 'info';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['send_reset'])) {
    $email = isset($_POST['email']) ? trim((string)$_POST['email']) : '';
    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $statusMessage = 'Enter a valid email address.';
        $statusType = 'danger';
    } else {
        try {
            $supabase->requestPasswordReset($email);
            $statusMessage = 'If an account matches this email, Supabase Auth has sent a password reset link.';
            $statusType = 'success';
        } catch (Throwable $exception) {
            error_log('Password reset request failed: ' . $exception->getMessage());
            $statusMessage = 'Password recovery could not be started right now. Contact an administrator to reset your password.';
            $statusType = 'danger';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
    <head>
        <meta charset="utf-8">
        <meta http-equiv="X-UA-Compatible" content="IE=edge">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>Reset Password | SJEC Course File</title>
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
            .modal-login { width: 360px; }
            .modal-login .modal-content {
                color: #555;
                border-radius: 5px;
                margin-bottom: 15px;
                background: #fff;
                border: 1px solid #f3f3f3;
                box-shadow: 0px 2px 2px rgba(0, 0, 0, 0.3);
                padding: 25px;
            }
            .modal-login .modal-header { border-bottom: none; justify-content: right; }
            .modal-login h4 { color: #636363; text-align: center; font-size: 24px; margin-top: 0; }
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
                                <h4 class="modal-title">Reset Password</h4>
                            </div>
                            <div class="modal-body">
                                <?php if ($statusMessage !== '') { ?>
                                    <div class="alert alert-<?php echo htmlspecialchars($statusType, ENT_QUOTES, 'UTF-8'); ?>" role="alert">
                                        <?php echo htmlspecialchars($statusMessage, ENT_QUOTES, 'UTF-8'); ?>
                                    </div>
                                <?php } ?>
                                <form action="" method="post">
                                    <div class="form-group">
                                        <div class="input-group">
                                            <span class="input-group-addon"><i class="fa fa-envelope"></i></span>
                                            <input type="email" class="form-control" name="email" placeholder="Email" required value="<?php echo htmlspecialchars($email, ENT_QUOTES, 'UTF-8'); ?>">
                                        </div>
                                    </div>
                                    <div class="form-group">
                                        <button type="submit" name="send_reset" class="btn btn-primary btn-block btn-lg">Send Reset Email</button>
                                    </div>
                                    <p class="text-center" style="margin:0;"><a href="index_login.php">Back to Sign in</a></p>
                                </form>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </body>
</html>
