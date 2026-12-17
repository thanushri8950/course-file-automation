<?php
session_start();
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/lib/XlsxWorkbook.php';
require_once __DIR__ . '/lib/ComponentWorkflow.php';

if (!isset($_SESSION['userid']) || !in_array(isset($_SESSION['usertype']) ? $_SESSION['usertype'] : '', array('admin', 'faculty'), true)) {
    http_response_code(403); exit('Sign in to download a template.');
}
$userId = (int)$_SESSION['userid'];
$userType = $_SESSION['usertype'];
$sid = ($userType === 'admin' && isset($_GET['sid'])) ? (int)$_GET['sid'] : (isset($_SESSION['sid']) ? (int)$_SESSION['sid'] : 0);
$access = $db->prepare($userType === 'admin' ? 'SELECT sid, course_code, academic_year FROM subjects WHERE sid = ?' : 'SELECT sid, course_code, academic_year FROM subjects WHERE sid = ? AND fid = ?');
if ($userType === 'admin') $access->bind_param('i', $sid); else $access->bind_param('ii', $sid, $userId);
$access->execute(); $allowed = $access->get_result()->fetch_assoc(); $access->close();
if (!$allowed) { http_response_code(403); exit('You do not have access to this course.'); }

$kind = isset($_GET['kind']) ? $_GET['kind'] : '';
if ($kind === 'dbms_mapping_pack') {
    if (strtoupper((string)$allowed['course_code']) !== '22AIM43' || strpos((string)$allowed['academic_year'], '2025') === false) { http_response_code(404); exit('This mapping pack is for the 22AIM43 2025–2026 course offering.'); }
    $packPath = assessment_component_private_root() . DIRECTORY_SEPARATOR . '22AIM43-COPO-mapping-pack.xlsx';
    if (!is_file($packPath)) $packPath = rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'sjec-course-file-automation' . DIRECTORY_SEPARATOR . '22AIM43-COPO-mapping-pack.xlsx';
    if (!is_file($packPath) || !is_readable($packPath)) { http_response_code(404); exit('The private 22AIM43 mapping pack is not available. Ask the project administrator to prepare it from the approved course workbook.'); }
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Length: ' . filesize($packPath));
    header('Content-Disposition: attachment; filename="22AIM43-COPO-mapping-pack.xlsx"');
    header('X-Content-Type-Options: nosniff');
    readfile($packPath); exit;
} elseif ($kind === 'mapping') {
    $templatePath = __DIR__ . DIRECTORY_SEPARATOR . 'templates' . DIRECTORY_SEPARATOR . 'CO-PO_MappingMatrix.xlsx';
    $filename = 'CO-PO_MappingMatrix.xlsx';
} elseif ($kind === 'survey') {
    $templatePath = __DIR__ . DIRECTORY_SEPARATOR . 'templates' . DIRECTORY_SEPARATOR . 'IndirectAttainment.xlsx';
    $filename = 'IndirectAttainment.xlsx';
} else {
    http_response_code(404); exit('Assessment template not found.');
}

if (isset($templatePath)) {
    if (!is_file($templatePath) || !is_readable($templatePath)) { http_response_code(404); exit('The requested course template is not available.'); }
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Length: ' . filesize($templatePath));
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('X-Content-Type-Options: nosniff');
    readfile($templatePath); exit;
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
