<?php
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

require_once __DIR__ . '/../db.php';

$token = sb_token();
if ($token !== '') {
    try {
        $supabase->logout($token);
    } catch (Throwable $exception) {
        error_log('Supabase logout notice: ' . $exception->getMessage());
    }
}

$_SESSION = array();
if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
}
session_destroy();

header('Location: ../login/index_login.php?error=logout_success');
exit;
