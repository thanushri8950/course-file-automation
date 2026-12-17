<?php
session_start();
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/lib/schema.php';
require_once __DIR__ . '/lib/XlsxWorkbook.php';
require_once __DIR__ . '/lib/SimplePdf.php';
if (!isset($_SESSION['userid']) || !in_array(isset($_SESSION['usertype']) ? $_SESSION['usertype'] : '', array('admin', 'faculty'), true)) { header('Location:../login/index_login.php'); exit; }
$userId = (int)$_SESSION['userid']; $userType = $_SESSION['usertype'];
$sid = ($userType === 'admin' && isset($_GET['sid'])) ? (int)$_GET['sid'] : (isset($_SESSION['sid']) ? (int)$_SESSION['sid'] : 0);
$runId = isset($_GET['run']) ? (int)$_GET['run'] : 0;
$format = isset($_GET['format']) ? $_GET['format'] : '';
try { assessment_require_schema($db); } catch (Throwable $exception) { http_response_code(500); exit('Assessment tables are missing. Run php scripts/setup_assessment_schema.php once.'); }
$access = $db->prepare($userType === 'admin' ? 'SELECT sid FROM subjects WHERE sid = ?' : 'SELECT sid FROM subjects WHERE sid = ? AND fid = ?');
if ($userType === 'admin') $access->bind_param('i', $sid); else $access->bind_param('ii', $sid, $userId);
$access->execute(); $allowed = $access->get_result()->fetch_assoc(); $access->close();
if (!$allowed) { http_response_code(403); exit('You do not have access to this course.'); }
$runQuery = $db->prepare('SELECT r.id, r.source_name, r.created_at, st.course_code, s.academic_year, s.subject_name, s.year, s.semester, s.department, s.branch, s.section FROM assessment_runs r JOIN assessment_run_state st ON st.run_id = r.id JOIN subjects s ON s.sid = r.sid WHERE r.id = ? AND r.sid = ?');
$runQuery->bind_param('ii', $runId, $sid); $runQuery->execute(); $run = $runQuery->get_result()->fetch_assoc(); $runQuery->close();
if (!$run) { http_response_code(404); exit('Assessment run not found.'); }
$stateQuery = $db->prepare("SELECT status FROM assessment_run_state WHERE run_id = ?");
if ($stateQuery) {
    $stateQuery->bind_param('i', $runId); $stateQuery->execute(); $state = $stateQuery->get_result()->fetch_assoc(); $stateQuery->close();
    if (!$state || $state['status'] !== 'complete') { http_response_code(409); exit('This is an incomplete assessment draft. Upload and validate all required files before downloading a final report.'); }
}
$results = array(); $resultQuery = $db->prepare('SELECT o.code, o.kind, r.measure, r.attainment, r.coverage FROM assessment_results r JOIN assessment_outcomes o ON o.id = r.outcome_id WHERE r.run_id = ? ORDER BY o.kind, o.code, r.measure');
$resultQuery->bind_param('i', $runId); $resultQuery->execute(); $resultRows = $resultQuery->get_result();
while ($row = $resultRows->fetch_assoc()) $results[$row['kind']][$row['code']][$row['measure']] = $row;
$resultQuery->close();
$items = array(); $itemsQuery = $db->prepare('SELECT i.item_code, i.assessment_type, i.category, o.code AS co_code, i.max_marks, COUNT(m.student_id) AS marked_students, SUM(CASE WHEN m.marks >= i.max_marks * 0.60 THEN 1 ELSE 0 END) AS reached_threshold FROM assessment_items i JOIN assessment_outcomes o ON o.id = i.co_id LEFT JOIN assessment_marks m ON m.run_id = i.run_id AND m.item_id = i.id WHERE i.run_id = ? GROUP BY i.id ORDER BY o.code, i.assessment_type, i.item_code');
$itemsQuery->bind_param('i', $runId); $itemsQuery->execute(); $itemRows = $itemsQuery->get_result(); while ($row = $itemRows->fetch_assoc()) $items[] = $row; $itemsQuery->close();
$mappings = array(); $mappingQuery = $db->prepare('SELECT co.code AS co_code, target.code AS target_code, m.weight FROM assessment_mappings m JOIN assessment_outcomes co ON co.id = m.co_id JOIN assessment_outcomes target ON target.id = m.target_outcome_id WHERE m.run_id = ? ORDER BY co.code, target.code');
$mappingQuery->bind_param('i', $runId); $mappingQuery->execute(); $mappingRows = $mappingQuery->get_result(); while ($row = $mappingRows->fetch_assoc()) $mappings[] = $row; $mappingQuery->close();

$isSyntheticDemo = stripos((string)$run['subject_name'], 'DEMO ONLY') === 0;
$isDbmsReferenceWorkbook = stripos((string)$run['source_name'], 'DBMS Course Assessment Sheet') !== false;
$missingDirectCos = array();
foreach (isset($results['CO']) ? $results['CO'] : array() as $code => $measures) {
    if (!isset($measures['direct'])) $missingDirectCos[] = $code;
}
$reportSheets = array();
$summaryRows = array(array('ST JOSEPH ENGINEERING COLLEGE (SJEC)'), array('COURSE ATTAINMENT REPORT'));
if ($isSyntheticDemo) $summaryRows[] = array('DEMO ONLY - SYNTHETIC DATA - DO NOT USE FOR OFFICIAL REPORTING');
$summaryRows = array_merge($summaryRows, array(
    array('Course', $run['subject_name']), array('Course code', $run['course_code']),
    array('Academic year', $run['academic_year']), array('Year / semester', $run['year'] . ' / ' . $run['semester']),
    array('Department', $run['department']), array('Section / branch', $run['section']),
    array('Calculation method', 'Question attainment uses the 60% threshold and 0–3 bands; direct CO attainment is 50% formative + 50% summative; PO/PSO is the weighted average of mapped CO results.'),
    array('Input filenames', $run['source_name']), array('Run number', (int)$run['id']), array('Calculated at', $run['created_at'])
));
if ($missingDirectCos) $summaryRows[] = array('Coverage note', 'Direct attainment is unavailable for: ' . implode(', ', $missingDirectCos) . '. SEE question mapping or marks were missing.');
if ($isDbmsReferenceWorkbook) $summaryRows[] = array('Source review', 'Lab IA and Lab Performance marks were read from this course workbook and included in formative attainment. Its note says 20/80 while displayed CO totals use 50/50; its Lab Performance maxima total 25 while the component summary uses 30. This report follows the displayed 50/50 totals and the 30-mark component summary; confirm both with the course owner.');
$reportSheets['Summary'] = $summaryRows;
$coSheet = array(array('CO', 'Formative', 'Summative', 'Direct CO', 'Indirect survey', 'Formative mark entries', 'Summative mark entries', 'Survey ratings'));
$measureValue = function ($outcomeKind, $code, $measure) use ($results) {
    return isset($results[$outcomeKind][$code][$measure]) ? (float)$results[$outcomeKind][$code][$measure]['attainment'] : '—';
};
$measureCoverage = function ($outcomeKind, $code, $measure) use ($results) {
    return isset($results[$outcomeKind][$code][$measure]) ? (int)$results[$outcomeKind][$code][$measure]['coverage'] : 0;
};
foreach (isset($results['CO']) ? $results['CO'] : array() as $code => $measures) {
    $coSheet[] = array($code, $measureValue('CO', $code, 'formative'), $measureValue('CO', $code, 'summative'), $measureValue('CO', $code, 'direct'), $measureValue('CO', $code, 'indirect'), $measureCoverage('CO', $code, 'formative'), $measureCoverage('CO', $code, 'summative'), $measureCoverage('CO', $code, 'indirect'));
}
$reportSheets['CO Attainment'] = $coSheet;
$programSheet = array(array('Outcome', 'Kind', 'Direct', 'Indirect', 'Direct mapped COs used', 'Indirect mapped COs used'));
foreach (array('PO', 'PSO') as $kind) foreach (isset($results[$kind]) ? $results[$kind] : array() as $code => $measures) {
    $programSheet[] = array($code, $kind, $measureValue($kind, $code, 'direct'), $measureValue($kind, $code, 'indirect'), $measureCoverage($kind, $code, 'direct'), $measureCoverage($kind, $code, 'indirect'));
}
$reportSheets['PO PSO Attainment'] = $programSheet;
$itemSheet = array(array('Item Code', 'Type', 'Category', 'CO', 'Max Marks', 'Marks entered', 'Students reaching 60%', 'Percent reaching 60%', 'Attainment level'));
foreach ($items as $item) {
    $count = (int)$item['marked_students']; $reached = (int)$item['reached_threshold']; $percent = $count ? $reached * 100 / $count : null;
    $level = $percent === null ? '—' : ($percent < 50 ? 0 : ($percent < 60 ? 1 : ($percent < 70 ? 2 : 3)));
    $itemSheet[] = array($item['item_code'], $item['assessment_type'], $item['category'], $item['co_code'], (float)$item['max_marks'], $count, $reached, $percent === null ? '—' : round($percent, 2), $level);
}
$reportSheets['Assessment Items'] = $itemSheet;
$mappingSheet = array(array('CO', 'PO / PSO', 'Mapping weight'));
foreach ($mappings as $mapping) $mappingSheet[] = array($mapping['co_code'], $mapping['target_code'], (float)$mapping['weight']);
$reportSheets['CO Mapping'] = $mappingSheet;

$courseLabel = $run['subject_name'] . ' · ' . $run['academic_year'] . ' · Semester ' . $run['semester'];
$filenameBase = 'SJEC-attainment-' . (int)$sid . '-run-' . (int)$runId;
if ($format === 'xlsx') {
    $temp = tempnam(sys_get_temp_dir(), 'sjec-report-');
    try {
        AssessmentXlsxWorkbook::writeToFile($reportSheets, $temp);
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Length: ' . filesize($temp));
        header('Content-Disposition: attachment; filename="' . $filenameBase . '.xlsx"');
        header('X-Content-Type-Options: nosniff');
        readfile($temp);
    } catch (Throwable $exception) {
        error_log('Assessment Excel report creation failed: ' . $exception->getMessage());
        http_response_code(500); exit('Could not create the Excel report.');
    } finally { if (is_file($temp)) unlink($temp); }
    exit;
}
if ($format === 'pdf') {
    $lines = array('ST JOSEPH ENGINEERING COLLEGE (SJEC)', 'COURSE ATTAINMENT REPORT');
    if ($isSyntheticDemo) $lines[] = 'DEMO ONLY - SYNTHETIC DATA - DO NOT USE FOR OFFICIAL REPORTING';
    $lines = array_merge($lines, array($courseLabel, 'Course code: ' . $run['course_code'], 'Academic year: ' . $run['academic_year'] . ' · Year ' . $run['year'] . ' · Semester ' . $run['semester'], 'Department: ' . $run['department'] . ' · Section: ' . $run['section'], 'Run #' . (int)$runId . ' · ' . $run['created_at'], 'Input files: ' . $run['source_name'], 'Question threshold: 60%; direct CO: equal formative/summative; PO/PSO: weighted CO average.'));
    if ($missingDirectCos) $lines[] = 'Coverage warning: no direct result for ' . implode(', ', $missingDirectCos) . ' because SEE data/mapping is missing.';
    if ($isDbmsReferenceWorkbook) $lines[] = 'Source review: Lab IA and Lab Performance marks were included from the course workbook. Its note says 20/80 but displayed totals use 50/50; its Lab Performance maxima total 25 while the component summary uses 30. Confirm these source discrepancies with the course owner.';
    $lines = array_merge($lines, array('', 'COURSE OUTCOME ATTAINMENT', 'CO | Formative | Summative | Direct (50/50) | Indirect survey'));
    foreach (isset($results['CO']) ? $results['CO'] : array() as $code => $measures) {
        $fmt = function ($kind, $measure) use ($measureValue, $code) { $value = $measureValue($kind, $code, $measure); return is_numeric($value) ? number_format((float)$value, 2) : 'N/A'; };
        $lines[] = $code . ' | ' . $fmt('CO', 'formative') . ' | ' . $fmt('CO', 'summative') . ' | ' . $fmt('CO', 'direct') . ' | ' . $fmt('CO', 'indirect');
    }
    $lines[] = ''; $lines[] = 'PROGRAM OUTCOME ATTAINMENT'; $lines[] = 'Outcome | Direct | Indirect';
    foreach (array('PO', 'PSO') as $kind) foreach (isset($results[$kind]) ? $results[$kind] : array() as $code => $measures) {
        $direct = $measureValue($kind, $code, 'direct'); $indirect = $measureValue($kind, $code, 'indirect');
        $lines[] = $code . ' | ' . (is_numeric($direct) ? number_format((float)$direct, 2) : 'N/A') . ' | ' . (is_numeric($indirect) ? number_format((float)$indirect, 2) : 'N/A');
    }
    $lines[] = ''; $lines[] = 'CO-PO/PSO MAPPING WEIGHTS';
    foreach ($mappings as $mapping) $lines[] = $mapping['co_code'] . ' -> ' . $mapping['target_code'] . ' (weight ' . $mapping['weight'] . ')';
    $lines[] = ''; $lines[] = 'This report contains aggregate outcomes and does not include individual student names or marks.';
    $pdf = AssessmentSimplePdf::render($lines);
    header('Content-Type: application/pdf'); header('Content-Length: ' . strlen($pdf));
    header('Content-Disposition: attachment; filename="' . $filenameBase . '.pdf"'); header('X-Content-Type-Options: nosniff');
    echo $pdf; exit;
}
http_response_code(400);
exit('Choose format=xlsx or format=pdf.');
