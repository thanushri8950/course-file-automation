<?php
if (session_status() !== PHP_SESSION_ACTIVE) session_start();
if (isset($_SESSION['userid'])) {
    $destination = isset($_SESSION['usertype']) && $_SESSION['usertype'] === 'admin' ? '../admin/' : '../dashboard/';
    header('Location: ' . $destination);
    exit;
}
$error = isset($_GET['error']) ? (string)$_GET['error'] : '';
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#171b59">
    <title>Course File Automation | SJEC</title>
    <link rel="stylesheet" href="../header/sjc-theme.css">
    <style>
        body.sjec-login { min-height:100vh; color:#252a3a; background:#f4f6fa; font-family:"Helvetica Neue",Arial,sans-serif; }
        .portal-header { display:flex; align-items:center; min-height:88px; padding:12px clamp(20px,6vw,84px); border-bottom:3px solid #f2c849; background:#171b59; color:#fff; }
        .portal-header img { width:58px; height:58px; margin-right:15px; padding:3px; border-radius:50%; background:#fff; object-fit:contain; }
        .portal-identity strong,.portal-identity span { display:block; }
        .portal-identity strong { font-size:16px; font-weight:700; }
        .portal-identity span { margin-top:4px; color:#d5dcf3; font-size:12px; }
        .portal-content { display:grid; grid-template-columns:minmax(0,1fr) minmax(320px,410px); align-items:center; gap:clamp(36px,8vw,110px); width:min(100% - 40px,1040px); min-height:calc(100vh - 91px); margin:0 auto; padding:64px 0; }
        .portal-intro { max-width:540px; }
        .portal-intro__label { margin:0 0 12px; color:#287e72; font-size:12px; font-weight:700; letter-spacing:.08em; text-transform:uppercase; }
        .portal-intro h1 { margin:0; color:#171b59; font-size:clamp(34px,4.2vw,50px); font-weight:700; letter-spacing:-.035em; line-height:1.12; }
        .portal-intro p { max-width:490px; margin:18px 0 0; color:#626c7d; font-size:16px; line-height:1.7; }
        .portal-intro__rule { width:54px; height:3px; margin-top:26px; background:#f2c849; }
        .portal-login { padding:34px; border:1px solid #e1e6ef; border-top:4px solid #3477bd; border-radius:8px; background:#fff; box-shadow:0 8px 26px rgba(23,27,89,.06); }
        .portal-login h2 { margin:0; color:#171b59; font-size:24px; font-weight:700; }
        .portal-login__help { margin:8px 0 24px; color:#6e7484; font-size:14px; line-height:1.5; }
        .portal-alert { margin:0 0 18px; padding:11px 13px; border:1px solid #ebc5c5; border-radius:5px; color:#8a2929; background:#fff7f6; font-size:13px; line-height:1.5; }
        .portal-alert.success { border-color:#b9dfcc; color:#176347; background:#f3fbf6; }
        .portal-field { margin:0 0 18px; }
        .portal-field label { display:block; margin-bottom:7px; color:#343d50; font-size:13px; font-weight:700; }
        .portal-field input { width:100%; height:44px; padding:0 12px; border:1px solid #cfd6e2; border-radius:5px; color:#252a3a; background:#fff; font:inherit; font-size:14px; }
        .portal-field input:focus { border-color:#3477bd; outline:0; box-shadow:0 0 0 3px rgba(52,119,189,.13); }
        .portal-submit { width:100%; min-height:45px; margin-top:3px; border:0; border-radius:5px; color:#fff; background:#171b59; font:inherit; font-size:14px; font-weight:700; cursor:pointer; }
        .portal-submit:hover { background:#252d79; }
        .portal-submit:focus-visible,.portal-forgot a:focus-visible { outline:3px solid rgba(52,119,189,.35); outline-offset:3px; }
        .portal-forgot { margin:17px 0 0; text-align:center; font-size:13px; }
        .portal-forgot a { color:#276aa2; font-weight:600; text-decoration:none; }
        .portal-forgot a:hover { text-decoration:underline; }
        .portal-footer { padding:16px 20px; border-top:1px solid #e1e6ef; color:#747d8d; background:#fff; font-size:12px; text-align:center; }
        @media(max-width:760px) { .portal-header { min-height:76px; padding:10px 20px; } .portal-header img { width:50px;height:50px; } .portal-content { grid-template-columns:1fr; gap:28px; width:min(100% - 32px,460px); min-height:auto; padding:42px 0; } .portal-intro h1 { font-size:36px; } .portal-intro p { margin-top:12px; font-size:15px; } .portal-intro__rule { margin-top:18px; } .portal-login { padding:27px 23px; } }
    </style>
</head>
<body class="sjec-login">
<header class="portal-header">
    <img src="../sjec_logo.gif" alt="St Joseph Engineering College crest">
    <div class="portal-identity"><strong>St Joseph Engineering College</strong><span>An Autonomous Institution · Vamanjoor, Mangaluru</span></div>
</header>
<main class="portal-content">
    <section class="portal-intro" aria-labelledby="portal-title">
        <p class="portal-intro__label">Faculty and administration</p>
        <h1 id="portal-title">Course File Automation</h1>
        <p>Access course documentation, assessment records, and outcome reports for your assigned courses.</p>
        <div class="portal-intro__rule" aria-hidden="true"></div>
    </section>
    <section class="portal-login" aria-labelledby="login-title">
        <h2 id="login-title">Sign in</h2>
        <p class="portal-login__help">Enter the account details provided by your administrator.</p>
        <?php if ($error === 'invalid_details') { ?>
            <div class="portal-alert" role="alert">Sign-in failed. Check your username and password and try again.</div>
        <?php } elseif ($error === 'logout_success') { ?>
            <div class="portal-alert success" role="status">You have been signed out successfully.</div>
        <?php } ?>
        <form action="auth.php" method="post" autocomplete="on">
            <div class="portal-field"><label for="username">Username</label><input id="username" type="text" name="username" autocomplete="username" required autofocus></div>
            <div class="portal-field"><label for="password">Password</label><input id="password" type="password" name="password" autocomplete="current-password" required></div>
            <button type="submit" name="login" value="1" class="portal-submit">Sign in</button>
        </form>
        <p class="portal-forgot"><a href="otp.php">Forgot your password?</a></p>
    </section>
</main>
<footer class="portal-footer">St Joseph Engineering College · Faculty and administration portal</footer>
</body>
</html>
