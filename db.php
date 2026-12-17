<?php
require_once __DIR__ . '/lib/SupabaseClient.php';

try {
    $supabase = SupabaseClient::fromEnv();
} catch (Throwable $exception) {
    error_log('SJEC Course File Supabase configuration error: ' . $exception->getMessage());
    http_response_code(503);
    exit('Supabase configuration is missing. Set SUPABASE_URL and SUPABASE_PUBLISHABLE_KEY in the environment or .env, then refresh.');
}

// Keep $db pointing to the SupabaseClient instance so shared includes have one handle.
$db = $supabase;

if (!function_exists('sb_token')) {
function sb_token()
{
    if (session_status() === PHP_SESSION_ACTIVE && !empty($_SESSION['sb_access_token'])) {
        return (string)$_SESSION['sb_access_token'];
    }
    return '';
}
}

if (!function_exists('sb_require_auth')) {
function sb_require_auth($requiredRole = null, $redirectPath = '../login/index_login.php')
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start();
    }
    if (empty($_SESSION['userid']) || empty($_SESSION['sb_access_token'])) {
        header('Location: ' . $redirectPath);
        exit;
    }
    if ($requiredRole !== null && (!isset($_SESSION['usertype']) || $_SESSION['usertype'] !== $requiredRole)) {
        header('Location: ' . $redirectPath);
        exit;
    }
}
}

if (!function_exists('sb_verify_course_access')) {
function sb_verify_course_access(SupabaseClient $supabase, $sid)
{
    $sid = (int)$sid;
    if ($sid <= 0 || sb_token() === '') {
        return null;
    }
    try {
        // RLS on public.subjects restricts rows to admin or the owning faculty (fid = current_app_userid()).
        return $supabase->selectOne('subjects', array(
            'sid' => 'eq.' . $sid,
            'select' => '*',
        ));
    } catch (Throwable $exception) {
        error_log('Course access check failed: ' . $exception->getMessage());
        return null;
    }
}
}

if (!function_exists('sb_mime_type_for_extension')) {
function sb_mime_type_for_extension($extension)
{
    $map = array(
        'pdf' => 'application/pdf',
        'doc' => 'application/msword',
        'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'xls' => 'application/vnd.ms-excel',
        'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'xlsm' => 'application/vnd.ms-excel.sheet.macroEnabled.12',
        'ppt' => 'application/vnd.ms-powerpoint',
        'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png' => 'image/png',
        'gif' => 'image/gif',
    );
    $ext = strtolower((string)$extension);
    return isset($map[$ext]) ? $map[$ext] : 'application/octet-stream';
}
}

if (!function_exists('ensure_course_status')) {
function ensure_course_status(SupabaseClient $supabase, $sid)
{
    $sid = (int)$sid;
    $columns = array(
        'individual_time_table', 'class_time_table', 'course_plan', 'lesson_plan',
        'assignment', 'mid', 'remedial', 'tutorial', 'quiz', 'co_po', 'notes'
    );
    if ($sid <= 0 || sb_token() === '') {
        return array_fill_keys($columns, '');
    }
    try {
        $row = $supabase->rpc('ensure_course_status', array('p_sid' => $sid));
        if (is_array($row) && isset($row['sid'])) {
            return $row;
        }
    } catch (Throwable $exception) {
        error_log('ensure_course_status RPC failed: ' . $exception->getMessage());
    }
    return array_fill_keys($columns, '');
}
}

if (!function_exists('ensure_all_course_statuses')) {
function ensure_all_course_statuses(SupabaseClient $supabase)
{
    if (sb_token() === '') {
        return;
    }
    try {
        $supabase->rpc('ensure_all_course_statuses', array());
    } catch (Throwable $exception) {
        error_log('ensure_all_course_statuses RPC failed: ' . $exception->getMessage());
    }
}
}
