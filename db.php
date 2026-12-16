<?php
// Use TCP explicitly so PHP does not depend on a MySQL socket path that can
// differ between XAMPP and Homebrew installations.
$dbHost = getenv('COURSEPLAN_DB_HOST') ?: '127.0.0.1';
$dbUser = getenv('COURSEPLAN_DB_USER');
$dbPassword = getenv('COURSEPLAN_DB_PASSWORD');
$dbName = getenv('COURSEPLAN_DB_NAME');
$dbPort = (int)(getenv('COURSEPLAN_DB_PORT') ?: 3306);
if ($dbUser === false || $dbPassword === false || $dbName === false || $dbUser === '' || $dbName === '') {
    error_log('SJEC Course File database credentials are missing from the process environment.');
    http_response_code(503);
    exit('Set COURSEPLAN_DB_USER, COURSEPLAN_DB_PASSWORD, and COURSEPLAN_DB_NAME in the PHP environment, then refresh.');
}

mysqli_report(MYSQLI_REPORT_OFF);
$db = @mysqli_connect($dbHost, $dbUser, $dbPassword, $dbName, $dbPort);
if (!$db) {
    error_log('SJEC Course File database connection failed: ' . mysqli_connect_error());
    http_response_code(503);
    exit('The course database is unavailable. Check that MySQL is running and the COURSEPLAN_DB_* values are correct.');
}
if (!mysqli_set_charset($db, 'utf8mb4')) {
    error_log('SJEC Course File could not set the database connection charset: ' . mysqli_error($db));
}

/**
 * Ensure a course has a status row before a page reads or updates its progress.
 * Older database dumps may contain subjects without matching status rows.
 */
if (!function_exists('ensure_course_status')) {
function ensure_course_status($db, $sid)
{
    $sid = (int)$sid;
    $columns = array(
        'individual_time_table', 'class_time_table', 'course_plan', 'lesson_plan',
        'assignment', 'mid', 'remedial', 'tutorial', 'quiz', 'co_po', 'notes'
    );

    if ($sid <= 0) {
        return array_fill_keys($columns, '');
    }

    $insert = $db->prepare(
        "INSERT IGNORE INTO status (sid, individual_time_table, class_time_table, course_plan, lesson_plan, assignment, mid, remedial, tutorial, quiz, co_po, notes) " .
        "VALUES (?, '', '', '', '', '', '', '', '', '', '', '')"
    );
    if ($insert) {
        $insert->bind_param('i', $sid);
        $insert->execute();
        $insert->close();
    }

    $query = $db->prepare("SELECT * FROM status WHERE sid = ?");
    if ($query) {
        $query->bind_param('i', $sid);
        $query->execute();
        $result = $query->get_result();
        $status = $result ? $result->fetch_assoc() : null;
        $query->close();
        if ($status) {
            return $status;
        }
    }

    return array_fill_keys($columns, '');
}
}

/** Backfill status rows for the admin report, which displays every course. */
if (!function_exists('ensure_all_course_statuses')) {
function ensure_all_course_statuses($db)
{
    $db->query(
        "INSERT IGNORE INTO status (sid, individual_time_table, class_time_table, course_plan, lesson_plan, assignment, mid, remedial, tutorial, quiz, co_po, notes) " .
        "SELECT sid, '', '', '', '', '', '', '', '', '', '', '' FROM subjects"
    );
}
}
?>
