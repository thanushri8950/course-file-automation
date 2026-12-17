<?php
session_start();
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/lib/schema.php';
require_once __DIR__ . '/lib/XlsxWorkbook.php';
require_once __DIR__ . '/lib/SimplePdf.php';

sb_require_auth(null, '../login/index_login.php');

$userId = (int)$_SESSION['userid'];
$userType = isset($_SESSION['usertype']) ? (string)$_SESSION['usertype'] : '';
$sid = ($userType === 'admin' && isset($_GET['sid'])) ? (int)$_GET['sid'] : (isset($_SESSION['sid']) ? (int)$_SESSION['sid'] : 0);
$runId = isset($_GET['run']) ? (int)$_GET['run'] : 0;
$format = isset($_GET['format']) ? (string)$_GET['format'] : '';

try {
    assessment_require_schema($supabase);
} catch (Throwable $exception) {
    http_response_code(500);
    exit('Assessment tables are missing in Supabase.');
}

$allowed = sb_verify_course_access($supabase, $sid);
if (!$allowed) {
    http_response_code(403);
    exit('You do not have access to this course.');
}

$runRow = $supabase->selectOne('assessment_runs', array(
    'select' => 'id,source_name,created_at,assessment_run_state(status,course_code),subjects!inner(academic_year,subject_name,year,semester,department,branch,section)',
    'id' => 'eq.' . $runId,
    'sid' => 'eq.' . $sid,
));
if (!$runRow) {
    http_response_code(404);
    exit('Assessment run not found.');
}

$stateStatus = isset($runRow['assessment_run_state']['status']) ? (string)$runRow['assessment_run_state']['status'] : '';
if ($stateStatus !== 'complete') {
    http_response_code(409);
    exit('This is an incomplete assessment draft. Upload and validate all required files before downloading a final report.');
}

$subj = isset($runRow['subjects']) && is_array($runRow['subjects']) ? $runRow['subjects'] : $allowed;
$run = array(
    'id' => (int)$runRow['id'],
    'source_name' => $runRow['source_name'],
    'created_at' => $runRow['created_at'],
    'course_code' => isset($runRow['assessment_run_state']['course_code']) ? (string)$runRow['assessment_run_state']['course_code'] : '',
    'academic_year' => $subj['academic_year'],
    'subject_name' => $subj['subject_name'],
    'year' => $subj['year'],
    'semester' => $subj['semester'],
    'department' => $subj['department'],
    'branch' => $subj['branch'],
    'section' => $subj['section'],
);

// Recompute/refresh server-side attainment results in PostgreSQL before generating report.
try {
    $supabase->rpc('recalculate_assessment_run', array('p_run_id' => $runId));
} catch (Throwable $exception) {
    error_log('Report recalculate_assessment_run notice: ' . $exception->getMessage());
}

$outcomesById = array();
$outcomeRows = $supabase->select('assessment_outcomes', array(
    'select' => 'id,code,kind',
    'run_id' => 'eq.' . $runId,
));
foreach ($outcomeRows as $orow) {
    $outcomesById[(int)$orow['id']] = $orow;
}

$results = array();
$resultRows = $supabase->select('assessment_results', array(
    'select' => 'outcome_id,measure,attainment,coverage',
    'run_id' => 'eq.' . $runId,
    'order' => 'measure.asc',
));
foreach ($resultRows as $row) {
    $oid = (int)$row['outcome_id'];
    if (!isset($outcomesById[$oid])) continue;
    $out = $outcomesById[$oid];
    $results[$out['kind']][$out['code']][$row['measure']] = $row;
}
foreach ($results as $kind => &$byCode) {
    ksort($byCode);
}
unset($byCode);

$items = $supabase->select('assessment_item_metrics_view', array(
    'select' => 'item_code,assessment_type,category,co_code,max_marks,marked_students,reached_threshold,percent_reaching_60,attainment_level',
    'run_id' => 'eq.' . $runId,
    'order' => 'co_code.asc,assessment_type.asc,item_code.asc',
));

$mappings = array();
$mapRows = $supabase->select('assessment_mappings', array(
    'select' => 'co_id,target_outcome_id,weight',
    'run_id' => 'eq.' . $runId,
));
foreach ($mapRows as $mr) {
    $cid = (int)$mr['co_id'];
    $tid = (int)$mr['target_outcome_id'];
    $mappings[] = array(
        'co_code' => isset($outcomesById[$cid]['code']) ? $outcomesById[$cid]['code'] : '',
        'target_code' => isset($outcomesById[$tid]['code']) ? $outcomesById[$tid]['code'] : '',
        'weight' => $mr['weight'],
    );
}
usort($mappings, function ($a, $b) {
    $cmp = strcmp($a['co_code'], $b['co_code']);
    return $cmp !== 0 ? $cmp : strcmp($a['target_code'], $b['target_code']);
});

$isSyntheticDemo = stripos((string)$run['subject_name'], 'DEMO ONLY') === 0;
$reportSheets = array();
$summaryRows = array(array('ST JOSEPH ENGINEERING COLLEGE (SJEC)'), array('COURSE ATTAINMENT REPORT'));
if ($isSyntheticDemo) $summaryRows[] = array('DEMO ONLY - SYNTHETIC DATA - DO NOT USE FOR OFFICIAL REPORTING');
$summaryRows = array_merge($summaryRows, array(
    array('Course', $run['subject_name']), array('Course code', $run['course_code']),
    array('Academic year', $run['academic_year']), array('Year / semester', $run['year'] . ' / ' . $run['semester']),
    array('Department', $run['department']), array('Section / branch', $run['section']),
    array('Input filenames', $run['source_name']), array('Run number', (int)$run['id']), array('Calculated at', $run['created_at'])
));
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
    $count = (int)$item['marked_students'];
    $reached = (int)$item['reached_threshold'];
    $percent = $item['percent_reaching_60'] !== null ? (float)$item['percent_reaching_60'] : '—';
    $level = $item['attainment_level'] !== null ? (int)$item['attainment_level'] : '—';
    $itemSheet[] = array($item['item_code'], $item['assessment_type'], $item['category'], $item['co_code'], (float)$item['max_marks'], $count, $reached, $percent, $level);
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
        http_response_code(500);
        exit('Could not create the Excel report.');
    } finally {
        if (is_file($temp)) unlink($temp);
    }
    exit;
}
if ($format === 'pdf') {
    $lines = array('ST JOSEPH ENGINEERING COLLEGE (SJEC)', 'COURSE ATTAINMENT REPORT');
    if ($isSyntheticDemo) $lines[] = 'DEMO ONLY - SYNTHETIC DATA - DO NOT USE FOR OFFICIAL REPORTING';
    $lines = array_merge($lines, array($courseLabel, 'Course code: ' . $run['course_code'], 'Academic year: ' . $run['academic_year'] . ' · Year ' . $run['year'] . ' · Semester ' . $run['semester'], 'Department: ' . $run['department'] . ' · Section: ' . $run['section'], 'Run #' . (int)$runId . ' · ' . $run['created_at'], 'Input files: ' . $run['source_name'], '', 'COURSE OUTCOME ATTAINMENT', 'CO | Formative | Summative | Direct (50/50) | Indirect survey'));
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
    echo $pdf;
    exit;
}
http_response_code(400);
exit('Choose format=xlsx or format=pdf.');
