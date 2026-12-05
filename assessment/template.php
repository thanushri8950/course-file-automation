<?php
session_start();
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/lib/XlsxWorkbook.php';

if (!isset($_SESSION['userid'])) { header('Location:../login/index_login.php'); exit; }
$userId = (int)$_SESSION['userid'];
$userType = isset($_SESSION['usertype']) ? $_SESSION['usertype'] : '';
$sid = ($userType === 'admin' && isset($_GET['sid'])) ? (int)$_GET['sid'] : (isset($_SESSION['sid']) ? (int)$_SESSION['sid'] : 0);
$access = $db->prepare($userType === 'admin' ? 'SELECT sid FROM subjects WHERE sid = ?' : 'SELECT sid FROM subjects WHERE sid = ? AND fid = ?');
if ($userType === 'admin') $access->bind_param('i', $sid); else $access->bind_param('ii', $sid, $userId);
$access->execute(); $allowed = $access->get_result()->fetch_assoc(); $access->close();
if (!$allowed) { http_response_code(403); exit('You do not have access to this course.'); }

$sheetData = array(
    'Students' => array(array('USN', 'Name')),
    'Items' => array(array('Item Code', 'Type', 'Category', 'CO', 'Max Marks')),
    'Marks' => array(array('USN', 'Item Code', 'Marks')),
    'Mappings' => array(array('CO', 'Outcome', 'Weight')),
    'Survey' => array(array('USN', 'CO', 'Rating'))
);
$temp = tempnam(sys_get_temp_dir(), 'sjec-template-');
try {
    AssessmentXlsxWorkbook::writeToFile($sheetData, $temp);
    $filename = 'SJEC-assessment-input-template.xlsx';
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Length: ' . filesize($temp));
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('X-Content-Type-Options: nosniff');
    readfile($temp);
} catch (Throwable $exception) {
    http_response_code(500);
    exit('Could not create the workbook template.');
} finally {
    if (is_file($temp)) unlink($temp);
}
?>
