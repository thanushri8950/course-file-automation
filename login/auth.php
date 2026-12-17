<?php
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

require_once __DIR__ . '/../db.php';

if (isset($_POST['login'])) {
    $username = isset($_POST['username']) ? trim((string)$_POST['username']) : '';
    $password = isset($_POST['password']) ? (string)$_POST['password'] : '';

    if ($username === '' || $password === '') {
        header('Location: index_login.php?error=invalid_details');
        exit;
    }

    try {
        $auth = $supabase->loginWithPassword($username, $password);
        $profile = isset($auth['profile']) && is_array($auth['profile']) ? $auth['profile'] : array();
        $userType = isset($profile['usertype']) ? (string)$profile['usertype'] : '';

        if (empty($auth['access_token']) || empty($profile['userid']) || !in_array($userType, array('admin', 'faculty'), true)) {
            header('Location: index_login.php?error=invalid_details');
            exit;
        }

        session_regenerate_id(true);
        $_SESSION['userid'] = (int)$profile['userid'];
        $_SESSION['auth_user_id'] = isset($profile['auth_user_id']) ? (string)$profile['auth_user_id'] : '';
        $_SESSION['username'] = (string)$profile['username'];
        $_SESSION['name'] = (string)$profile['name'];
        $_SESSION['email'] = (string)$profile['email'];
        $_SESSION['usertype'] = $userType;
        $_SESSION['sb_access_token'] = (string)$auth['access_token'];
        $_SESSION['sb_refresh_token'] = isset($auth['refresh_token']) ? (string)$auth['refresh_token'] : '';
        $_SESSION['sb_expires_at'] = isset($auth['expires_at']) ? (int)$auth['expires_at'] : 0;

        if ($userType === 'admin') {
            $_SESSION['admin_name'] = (string)$profile['name'];
            $_SESSION['is_admin'] = true;
            header('Location: ../admin/');
        } else {
            unset($_SESSION['admin_name'], $_SESSION['is_admin']);
            header('Location: ../dashboard/');
        }
        exit;
    } catch (Throwable $exception) {
        error_log('Supabase login failed: ' . $exception->getMessage());
        header('Location: index_login.php?error=invalid_details');
        exit;
    }
}

header('Location: index_login.php');
exit;
