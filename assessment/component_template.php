<?php
session_start();
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/lib/XlsxWorkbook.php';

if (!isset($_SESSION['userid']) || !in_array(isset($_SESSION['usertype']) ? $_SESSION['usertype'] : '', array('admin', 'faculty'), true)) {
    http_response_code(403); exit('Sign in to download a template.');
}
$userId = (int)$_SESSION['userid'];
$userType = $_SESSION['usertype'];
$sid = ($userType === 'admin' && isset($_GET['sid'])) ? (int)$_GET['sid'] : (isset($_SESSION['sid']) ? (int)$_SESSION['sid'] : 0);
$access = $db->prepare($userType === 'admin' ? 'SELECT sid FROM subjects WHERE sid = ?' : 'SELECT sid FROM subjects WHERE sid = ? AND fid = ?');
if ($userType === 'admin') $access->bind_param('i', $sid); else $access->bind_param('ii', $sid, $userId);
$access->execute(); $allowed = $access->get_result()->fetch_assoc(); $access->close();
if (!$allowed) { http_response_code(403); exit('You do not have access to this course.'); }

$kind = isset($_GET['kind']) ? $_GET['kind'] : '';
if ($kind === 'mapping') {
    $sheets = array('Mappings' => array(array('CO', 'Outcome', 'Weight')));
    $filename = 'SJEC-CO-PO-PSO-mapping-template.xlsx';
} elseif ($kind === 'survey') {
    $sheets = array('Survey' => array(array('USN', 'CO', 'Rating')));
    $filename = 'SJEC-course-end-survey-template.xlsx';
} else {
    http_response_code(404); exit('Assessment template not found.');
}

$temp = tempnam(sys_get_temp_dir(), 'sjec-input-template-');
try {
    AssessmentXlsxWorkbook::writeToFile($sheets, $temp);
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Length: ' . filesize($temp));
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('X-Content-Type-Options: nosniff');
    readfile($temp);
} catch (Throwable $exception) {
    error_log('Assessment component template creation failed: ' . $exception->getMessage());
    http_response_code(500); exit('Could not create the Excel template.');
} finally {
    if (is_file($temp)) unlink($temp);
}
