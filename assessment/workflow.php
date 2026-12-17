<?php
session_start();
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/lib/schema.php';
require_once __DIR__ . '/lib/InputWorkbook.php';
require_once __DIR__ . '/lib/LegacyDbmsWorkbook.php';
require_once __DIR__ . '/lib/Calculator.php';
require_once __DIR__ . '/lib/ComponentWorkflow.php';

sb_require_auth(null, '../login/index_login.php');

$userId = (int)$_SESSION['userid'];
$userType = isset($_SESSION['usertype']) ? (string)$_SESSION['usertype'] : '';
$sid = ($userType === 'admin' && isset($_GET['sid'])) ? (int)$_GET['sid'] : (isset($_SESSION['sid']) ? (int)$_SESSION['sid'] : 0);
if ($userType === 'admin' && $sid > 0) {
    $_SESSION['sid'] = $sid;
}

$course = sb_verify_course_access($supabase, $sid);
if (!$course) {
    http_response_code(403);
    exit('You do not have access to this course.');
}

try {
    assessment_require_schema($supabase);
} catch (Throwable $exception) {
    http_response_code(500);
    exit('Assessment tables are missing in Supabase.');
}

if (empty($_SESSION['assessment_workflow_csrf'])) {
    $_SESSION['assessment_workflow_csrf'] = bin2hex(random_bytes(32));
}
$message = '';
$messageType = 'danger';

function workflow_h($value) { return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8'); }

function workflow_normalize_academic_year($value)
{
    if (!preg_match('/(20\d{2})\s*[-–]\s*(\d{2}|20\d{2})/', (string)$value, $match)) return '';
    $start = (int)$match[1];
    $end = (int)$match[2];
    if ($end < 100) $end += 2000;
    return $start . '-' . $end;
}

function workflow_validate_legacy_source(array $data, array $course, array $calculated)
{
    if (!isset($data['source_format']) || $data['source_format'] !== 'SJEC DBMS workbook') return;
    $courseName = strtolower((string)$course['subject_name']);
    $sourceName = strtolower((string)$data['source_course_title']);
    $looksLikeDatabaseCourse = (strpos($courseName, 'database') !== false || strpos($courseName, 'dbms') !== false)
        && (strpos($sourceName, 'database') !== false || strpos($sourceName, 'dbms') !== false);
    if (!$looksLikeDatabaseCourse) throw new RuntimeException('This workbook is for a Database Management System course. Open the matching DBMS course before importing it.');
    $sourceYear = workflow_normalize_academic_year($data['source_academic_year']);
    $targetYear = workflow_normalize_academic_year($course['academic_year']);
    if ($sourceYear === '' || $sourceYear !== $targetYear) {
        throw new RuntimeException('Workbook academic year (' . workflow_h($data['source_academic_year']) . ') does not match this course offering (' . workflow_h($course['academic_year']) . '). Select or create the matching academic-year course before import.');
    }
    foreach ($data['source_expected_direct'] as $code => $expected) {
        $actual = isset($calculated['cos'][$code]['direct']) ? (float)$calculated['cos'][$code]['direct'] : null;
        if ($actual === null || abs($actual - $expected) > 0.06) {
            throw new RuntimeException('Calculated direct attainment for ' . workflow_h($code) . ' differs from the workbook summary. Review its CO mapping and marks; nothing was saved.');
        }
    }
    foreach ($data['source_expected_indirect'] as $code => $expected) {
        $actual = isset($calculated['cos'][$code]['indirect']) ? (float)$calculated['cos'][$code]['indirect'] : null;
        if ($actual === null || abs($actual - $expected) > 0.001) {
            throw new RuntimeException('Calculated survey attainment for ' . workflow_h($code) . ' differs from the workbook summary. Review its rating counts; nothing was saved.');
        }
    }
    foreach ($data['source_expected_program'] as $code => $measures) {
        foreach ($measures as $measure => $expected) {
            $actual = isset($calculated['program_outcomes'][$code][$measure]) ? (float)$calculated['program_outcomes'][$code][$measure] : null;
            if ($actual === null || abs($actual - $expected) > 0.06) {
                throw new RuntimeException('Calculated ' . workflow_h($measure) . ' attainment for ' . workflow_h($code) . ' differs from the workbook summary. Review its CO mapping weights; nothing was saved.');
            }
        }
    }
}

function workflow_validate_course_bundle(array $data, array $course)
{
    if (empty($data['source_course_title'])) return;
    $normalize = function ($value) {
        $value = strtolower((string)$value);
        $value = preg_replace('/\b(22[a-z]{2,}\d{2,})\b/i', '', $value);
        return trim(preg_replace('/[^a-z0-9]+/i', '', $value));
    };
    $source = $normalize($data['source_course_title']);
    $assigned = $normalize($course['subject_name']);
    if ($source !== '' && $assigned !== '' && strpos($source, $assigned) === false && strpos($assigned, $source) === false) {
        throw new RuntimeException('This workbook is for "' . workflow_h($data['source_course_title']) . '", not the selected course "' . workflow_h($course['subject_name']) . '". Open the matching course before uploading.');
    }
}

function persist_assessment_run(SupabaseClient $supabase, array $data, $sid, $sourceName, $existingRunId = 0)
{
    $sid = (int)$sid;
    $runId = (int)$existingRunId;
    $sourceName = substr((string)$sourceName, 0, 255);
    $courseCode = isset($data['source_course_code']) ? (string)$data['source_course_code'] : '';

    $studentsPayload = array();
    foreach ($data['students'] as $usn => $name) {
        $studentsPayload[] = array('usn' => (string)$usn, 'name' => (string)$name);
    }

    $outcomesPayload = array();
    foreach ($data['co_codes'] as $code) {
        $outcomesPayload[] = array('code' => (string)$code, 'kind' => 'CO', 'description' => '');
    }
    foreach ($data['program_codes'] as $code => $kind) {
        $outcomesPayload[] = array('code' => (string)$code, 'kind' => (string)$kind, 'description' => '');
    }

    $itemsPayload = array();
    foreach ($data['items'] as $code => $item) {
        $itemsPayload[] = array(
            'item_code' => (string)$code,
            'type' => (string)$item['type'],
            'category' => (string)$item['category'],
            'co' => (string)$item['co'],
            'max' => (float)$item['max'],
        );
    }

    $marksPayload = array();
    foreach ($data['marks'] as $mark) {
        $marksPayload[] = array(
            'usn' => (string)$mark['usn'],
            'item_code' => (string)$mark['item_code'],
            'marks' => (float)$mark['marks'],
        );
    }

    $mappingsPayload = array();
    foreach ($data['mappings'] as $mapping) {
        $mappingsPayload[] = array(
            'co' => (string)$mapping['co'],
            'target' => (string)$mapping['target'],
            'weight' => (float)$mapping['weight'],
        );
    }

    $ratingsPayload = array();
    foreach ($data['ratings'] as $rating) {
        $ratingsPayload[] = array(
            'usn' => (string)$rating['usn'],
            'co' => (string)$rating['co'],
            'rating' => (int)$rating['rating'],
        );
    }

    $aggPayload = array();
    if (!empty($data['survey_aggregates'])) {
        foreach ($data['survey_aggregates'] as $agg) {
            $aggPayload[] = array(
                'co' => (string)$agg['co'],
                'rating' => (int)$agg['rating'],
                'count' => (int)$agg['count'],
            );
        }
    }

    $payload = array(
        'students' => $studentsPayload,
        'outcomes' => $outcomesPayload,
        'items' => $itemsPayload,
        'marks' => $marksPayload,
        'mappings' => $mappingsPayload,
        'ratings' => $ratingsPayload,
        'survey_aggregates' => $aggPayload,
    );

    // Persists all normalized tables and executes PostgreSQL recalculate_assessment_run() atomically.
    $savedRunId = $supabase->rpc('persist_assessment_run_payload', array(
        'p_sid' => $sid,
        'p_run_id' => $runId,
        'p_source_name' => $sourceName,
        'p_course_code' => $courseCode,
        'p_payload' => $payload,
    ));

    return (int)$savedRunId;
}

function workflow_create_draft(SupabaseClient $supabase, $sid, $userId)
{
    $sid = (int)$sid;
    $userId = (int)$userId;
    $inserted = $supabase->insert('assessment_runs', array(
        'sid' => $sid,
        'source_name' => 'Assessment file collection',
        'created_by' => $userId,
    ));
    if (empty($inserted[0]['id'])) {
        throw new RuntimeException('Could not start an assessment run.');
    }
    $runId = (int)$inserted[0]['id'];
    try {
        $supabase->insert('assessment_run_state', array(
            'run_id' => $runId,
            'status' => 'draft',
            'course_code' => '',
        ));
    } catch (Throwable $exception) {
        try {
            $supabase->delete('assessment_runs', array('id' => 'eq.' . $runId));
        } catch (Throwable $ignore) {
        }
        throw new RuntimeException('Could not start an assessment run: ' . $exception->getMessage());
    }
    return $runId;
}

function workflow_assert_final_bundle(array $data, array $calculated)
{
    foreach ($calculated['items'] as $code => $item) {
        if ((int)$item['marks_count'] === 0) throw new RuntimeException($code . ' has no attempted marks. Add at least one numeric mark (zero is valid) or correct the workbook column before finalizing.');
    }
    foreach (isset($data['required_co_codes']) ? $data['required_co_codes'] : $data['co_codes'] as $co) {
        if (!isset($calculated['cos'][$co])) throw new RuntimeException('No marks were found for ' . $co . '.');
        foreach (array('formative', 'summative', 'direct', 'indirect') as $measure) {
            if ($calculated['cos'][$co][$measure] === null) throw new RuntimeException($co . ' is missing required ' . $measure . ' data. Check its assessment and survey files.');
        }
        $mapped = false;
        foreach ($data['mappings'] as $mapping) if ($mapping['co'] === $co) { $mapped = true; break; }
        if (!$mapped) throw new RuntimeException($co . ' has no PO/PSO mapping. Add its mapping before finalizing.');
    }
    if (!$calculated['program_outcomes']) throw new RuntimeException('No PO/PSO results could be calculated from the mapping matrix.');
    foreach ($calculated['program_outcomes'] as $code => $result) {
        if ($result['direct'] === null || $result['indirect'] === null) throw new RuntimeException($code . ' is missing direct or indirect mapped CO results.');
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = isset($_POST['csrf_token']) ? (string)$_POST['csrf_token'] : '';
    try {
        if (!hash_equals($_SESSION['assessment_workflow_csrf'], $token)) throw new RuntimeException('The form expired. Refresh and try again.');
        $action = isset($_POST['workflow_action']) ? (string)$_POST['workflow_action'] : '';
        if ($action === 'start_component_run') {
            $runId = workflow_create_draft($supabase, $sid, $userId);
            header('Location: workflow.php?sid=' . $sid . '&run=' . $runId);
            exit;
        }
        if ($action === 'upload_component') {
            $definitions = assessment_component_definitions();
            $slot = isset($_POST['component_code']) ? (string)$_POST['component_code'] : '';
            if (!isset($definitions[$slot])) throw new RuntimeException('Choose a valid assessment component.');
            $runId = isset($_POST['run_id']) ? (int)$_POST['run_id'] : 0;
            if ($runId <= 0) throw new RuntimeException('Start an assessment run before uploading a component.');

            $draft = $supabase->selectOne('assessment_runs', array(
                'select' => 'id,sid,assessment_run_state(status)',
                'id' => 'eq.' . $runId,
                'sid' => 'eq.' . $sid,
            ));
            $draftStatus = isset($draft['assessment_run_state']['status']) ? (string)$draft['assessment_run_state']['status'] : '';
            if (!$draft || $draftStatus !== 'draft') {
                throw new RuntimeException('This assessment run is unavailable or finalized. Start a new run to make changes.');
            }

            $upload = isset($_FILES['component_file']) ? $_FILES['component_file'] : null;
            if (!$upload || $upload['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($upload['tmp_name'])) {
                throw new RuntimeException('Choose a valid Excel file for ' . $definitions[$slot]['label'] . '.');
            }
            if ($upload['size'] <= 0 || $upload['size'] > 20 * 1024 * 1024) {
                throw new RuntimeException('Each workbook must be smaller than 20 MB.');
            }
            $originalName = basename(str_replace('\\', '/', (string)$upload['name']));
            $extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
            if (!in_array($extension, array('xls', 'xlsx'), true)) {
                throw new RuntimeException('Choose an .xls or .xlsx workbook.');
            }

            $candidatePart = assessment_parse_component($upload['tmp_name'], $slot);
            $currentFiles = assessment_component_status($supabase, $runId);
            $candidateParts = array();
            foreach ($currentFiles as $oldSlot => $oldFile) {
                if ($oldSlot === $slot) continue;
                $candidateParts[$oldSlot] = assessment_parse_staged_component($supabase, $oldFile, $oldSlot);
            }
            $candidateParts[$slot] = $candidatePart;
            $candidateData = AssessmentComponentWorkbook::combine($candidateParts);
            workflow_validate_course_bundle($candidateData, $course);
            $detectedCourseCode = (string)$candidateData['source_course_code'];

            $storedName = bin2hex(random_bytes(16)) . '.' . $extension;
            $storagePath = $sid . '/runs/' . $runId . '/' . $storedName;
            $mimeType = sb_mime_type_for_extension($extension);
            $sha256 = hash_file('sha256', $upload['tmp_name']);
            $fileSize = (int)$upload['size'];
            $code = $definitions[$slot]['code'];

            $supabase->storageUpload('assessment-workbooks', $storagePath, $upload['tmp_name'], $mimeType, false);
            try {
                $supabase->insert(
                    'assessment_run_files',
                    array(
                        'run_id' => $runId,
                        'component_code' => $code,
                        'original_name' => substr($originalName, 0, 255),
                        'stored_name' => $storedName,
                        'storage_bucket' => 'assessment-workbooks',
                        'storage_path' => $storagePath,
                        'sha256' => $sha256,
                        'file_size' => $fileSize,
                        'uploaded_by' => $userId,
                        'uploaded_at' => gmdate('c'),
                    ),
                    array('upsert' => true, 'on_conflict' => 'run_id,component_code')
                );
                $supabase->update('assessment_run_state', array(
                    'run_id' => 'eq.' . $runId,
                    'status' => 'eq.draft',
                ), array(
                    'course_code' => $detectedCourseCode,
                    'updated_at' => gmdate('c'),
                ));

                if (isset($currentFiles[$slot]) && !empty($currentFiles[$slot]['storage_path'])) {
                    $oldBucket = !empty($currentFiles[$slot]['storage_bucket']) ? (string)$currentFiles[$slot]['storage_bucket'] : 'assessment-workbooks';
                    try {
                        $supabase->storageDelete($oldBucket, (string)$currentFiles[$slot]['storage_path']);
                    } catch (Throwable $cleanupErr) {
                        error_log('Old staged workbook delete notice: ' . $cleanupErr->getMessage());
                    }
                }
            } catch (Throwable $saveException) {
                try {
                    $supabase->storageDelete('assessment-workbooks', $storagePath);
                } catch (Throwable $ignore) {
                }
                throw $saveException;
            }

            $savedFiles = assessment_component_status($supabase, $runId);
            $missing = assessment_missing_components($savedFiles);
            if (!$missing) {
                $data = assessment_merge_component_files($supabase, $savedFiles);
                workflow_validate_course_bundle($data, $course);
                $calculated = AssessmentAttainmentCalculator::calculate($data);
                workflow_assert_final_bundle($data, $calculated);
                $sourceNames = array();
                foreach ($savedFiles as $file) $sourceNames[] = $file['original_name'];
                persist_assessment_run($supabase, $data, $sid, implode(' + ', $sourceNames), $runId);
                header('Location: workflow.php?sid=' . $sid . '&run=' . $runId . '&imported=1');
                exit;
            }
            header('Location: workflow.php?sid=' . $sid . '&run=' . $runId . '&saved=' . rawurlencode($definitions[$slot]['label']));
            exit;
        }
        if ($action === 'finalize_component_run') {
            $runId = isset($_POST['run_id']) ? (int)$_POST['run_id'] : 0;
            $draft = $supabase->selectOne('assessment_runs', array(
                'select' => 'id,sid,assessment_run_state(status)',
                'id' => 'eq.' . $runId,
                'sid' => 'eq.' . $sid,
            ));
            $draftStatus = isset($draft['assessment_run_state']['status']) ? (string)$draft['assessment_run_state']['status'] : '';
            if (!$draft || $draftStatus !== 'draft') {
                throw new RuntimeException('This assessment run is unavailable or already finalized.');
            }
            $files = assessment_component_status($supabase, $runId);
            $missing = assessment_missing_components($files);
            if ($missing) throw new RuntimeException('Upload the remaining required components: ' . implode(', ', $missing) . '.');
            $data = assessment_merge_component_files($supabase, $files);
            workflow_validate_course_bundle($data, $course);
            $calculated = AssessmentAttainmentCalculator::calculate($data);
            workflow_assert_final_bundle($data, $calculated);
            $sourceNames = array();
            foreach ($files as $file) $sourceNames[] = $file['original_name'];
            persist_assessment_run($supabase, $data, $sid, implode(' + ', $sourceNames), $runId);
            header('Location: workflow.php?sid=' . $sid . '&run=' . $runId . '&imported=1');
            exit;
        }
        $upload = isset($_FILES['input_workbook']) ? $_FILES['input_workbook'] : null;
        if (!$upload || $upload['error'] !== UPLOAD_ERR_OK) throw new RuntimeException('Choose one .xlsx input workbook.');
        if ($upload['size'] <= 0 || $upload['size'] > 20 * 1024 * 1024) throw new RuntimeException('The workbook must be smaller than 20 MB.');
        $sourceName = basename(str_replace('\\', '/', (string)$upload['name']));
        if (strtolower(pathinfo($sourceName, PATHINFO_EXTENSION)) !== 'xlsx' || !is_uploaded_file($upload['tmp_name'])) throw new RuntimeException('Choose an .xlsx assessment workbook.');
        $data = AssessmentLegacyDbmsWorkbook::supports($upload['tmp_name'])
            ? AssessmentLegacyDbmsWorkbook::parse($upload['tmp_name'])
            : AssessmentInputWorkbook::parse($upload['tmp_name']);
        $calculated = AssessmentAttainmentCalculator::calculate($data);
        workflow_validate_legacy_source($data, $course, $calculated);
        $runId = persist_assessment_run($supabase, $data, $sid, $sourceName);
        $_SESSION['assessment_workflow_csrf'] = bin2hex(random_bytes(32));
        header('Location: workflow.php?sid=' . $sid . '&run=' . $runId . '&imported=1');
        exit;
    } catch (Throwable $exception) {
        error_log('Assessment workbook import failed: ' . $exception->getMessage());
        $message = $exception->getMessage();
        if (isset($_POST['run_id'])) $_GET['run'] = (int)$_POST['run_id'];
    }
}

$runs = array();
try {
    $runRows = $supabase->select('assessment_runs', array(
        'select' => 'id,source_name,created_at,assessment_run_state(status)',
        'sid' => 'eq.' . $sid,
        'order' => 'id.desc',
        'limit' => '10',
    ));
    foreach ($runRows as $runRow) {
        $runRow['workflow_status'] = isset($runRow['assessment_run_state']['status']) ? $runRow['assessment_run_state']['status'] : 'complete';
        $runs[] = $runRow;
    }
} catch (Throwable $exception) {
    error_log('Fetch assessment runs failed: ' . $exception->getMessage());
}

$selectedRun = null; $coResults = array(); $programResults = array(); $itemResults = array(); $mappingRows = array();
$draftFiles = array(); $draftMissing = array(); $draftPreviewError = '';
$runId = isset($_GET['run']) ? (int)$_GET['run'] : 0;
if ($runId > 0) {
    try {
        $selectedRunRow = $supabase->selectOne('assessment_runs', array(
            'select' => 'id,source_name,created_at,assessment_run_state(status,course_code)',
            'id' => 'eq.' . $runId,
            'sid' => 'eq.' . $sid,
        ));
    } catch (Throwable $exception) {
        $selectedRunRow = null;
    }
    if (!$selectedRunRow) {
        http_response_code(404);
        exit('Assessment run not found for this course.');
    }
    $selectedRun = array(
        'id' => (int)$selectedRunRow['id'],
        'source_name' => $selectedRunRow['source_name'],
        'created_at' => $selectedRunRow['created_at'],
        'workflow_status' => isset($selectedRunRow['assessment_run_state']['status']) ? $selectedRunRow['assessment_run_state']['status'] : 'complete',
        'source_course_code' => isset($selectedRunRow['assessment_run_state']['course_code']) ? (string)$selectedRunRow['assessment_run_state']['course_code'] : '',
    );

    if ($selectedRun['workflow_status'] === 'draft') {
        $draftFiles = assessment_component_status($supabase, $runId);
        $draftMissing = assessment_missing_components($draftFiles);
        if ($draftFiles) {
            try {
                $previewData = assessment_merge_component_files($supabase, $draftFiles);
                $preview = AssessmentAttainmentCalculator::calculate($previewData);
                foreach ($preview['cos'] as $code => $values) foreach ($values as $m => $value) if ($value !== null && in_array($m, array('formative', 'summative', 'direct', 'indirect'), true)) $coResults[$code][$m] = array('attainment' => $value);
                foreach ($preview['program_outcomes'] as $code => $values) foreach ($values as $m => $value) if ($value !== null && in_array($m, array('direct', 'indirect'), true)) $programResults[$code][$m] = array('attainment' => $value, 'coverage' => $values[$m . '_coverage']);
                foreach ($preview['items'] as $item) $itemResults[] = array('item_code' => $item['item_code'], 'assessment_type' => $item['type'], 'category' => $item['category'], 'co_code' => $item['co'], 'max_marks' => $item['max'], 'marked_students' => $item['marks_count'], 'reached_threshold' => $item['reached_count'], 'percent_at_least_60' => $item['percent_at_least_60'], 'attainment_level' => $item['attainment']);
                foreach ($previewData['mappings'] as $mapping) $mappingRows[] = array('co_code' => $mapping['co'], 'target_code' => $mapping['target'], 'weight' => $mapping['weight']);
            } catch (Throwable $previewException) {
                $draftPreviewError = $previewException->getMessage();
            }
        }
    } else {
        $draftFiles = array(); $draftMissing = array(); $draftPreviewError = '';
        $outcomesById = array();
        $outcomeRows = $supabase->select('assessment_outcomes', array(
            'select' => 'id,code,kind',
            'run_id' => 'eq.' . $runId,
        ));
        foreach ($outcomeRows as $orow) {
            $outcomesById[(int)$orow['id']] = $orow;
        }

        $resultRows = $supabase->select('assessment_results', array(
            'select' => 'outcome_id,measure,attainment,coverage',
            'run_id' => 'eq.' . $runId,
            'order' => 'measure.asc',
        ));
        foreach ($resultRows as $row) {
            $oid = (int)$row['outcome_id'];
            if (!isset($outcomesById[$oid])) continue;
            $out = $outcomesById[$oid];
            if ($out['kind'] === 'CO') {
                $coResults[$out['code']][$row['measure']] = $row;
            } else {
                $programResults[$out['code']][$row['measure']] = $row;
            }
        }
        ksort($coResults);
        ksort($programResults);

        $itemResults = $supabase->select('assessment_item_metrics_view', array(
            'select' => 'item_code,assessment_type,category,co_code,max_marks,marked_students,reached_threshold,percent_reaching_60,attainment_level',
            'run_id' => 'eq.' . $runId,
            'order' => 'co_code.asc,assessment_type.asc,item_code.asc',
        ));

        $mapRows = $supabase->select('assessment_mappings', array(
            'select' => 'co_id,target_outcome_id,weight',
            'run_id' => 'eq.' . $runId,
        ));
        foreach ($mapRows as $mr) {
            $cid = (int)$mr['co_id'];
            $tid = (int)$mr['target_outcome_id'];
            $mappingRows[] = array(
                'co_code' => isset($outcomesById[$cid]['code']) ? $outcomesById[$cid]['code'] : '',
                'target_code' => isset($outcomesById[$tid]['code']) ? $outcomesById[$tid]['code'] : '',
                'weight' => $mr['weight'],
            );
        }
        usort($mappingRows, function ($a, $b) {
            $cmp = strcmp($a['co_code'], $b['co_code']);
            return $cmp !== 0 ? $cmp : strcmp($a['target_code'], $b['target_code']);
        });
    }
}

if ($userType === 'admin') include('../header/admin_header.php'); else include('../header/header.php');
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Assessment workflow</title>
    <link rel="stylesheet" href="../css/bootstrap.min.css">
    <link rel="stylesheet" href="../css/drag-upload.css">
    <link rel="stylesheet" href="../css/assessment-workflow.css">
    <script src="../js/drag-upload.js"></script>
</head>
<body>
<main class="assessment-workflow">
    <div class="workflow-brand-bar"><a href="<?php echo $userType === 'admin' ? '../admin/' : '../dashboard/'; ?>"><img src="../sjec_logo.gif" alt="SJEC crest"><span><strong>St Joseph Engineering College</strong><small>Course File Automation</small></span></a><a class="workflow-signout" href="../login/logout.php">Sign out</a></div>
    <header class="workflow-heading">
        <span class="workflow-eyebrow">SJEC</span>
        <h1>Assessment workspace</h1>
        <div class="workflow-course"><strong><?php echo workflow_h($course['subject_name']); ?></strong><span><?php echo workflow_h($course['course_code']); ?> · <?php echo workflow_h($course['academic_year']); ?> · Semester <?php echo (int)$course['semester']; ?> · <?php echo workflow_h($course['department']); ?> · <?php echo workflow_h($course['section']); ?></span></div>
    </header>

    <?php if ($message !== '') { ?><div class="alert alert-danger" role="alert"><?php echo workflow_h($message); ?></div><?php } ?>
    <?php if (isset($_GET['imported'])) { ?><div class="alert alert-success" role="status">All required files validated. Assessment calculations were computed and saved in PostgreSQL.</div><?php } ?>
    <?php if (isset($_GET['saved'])) { ?><div class="alert alert-success" role="status"><?php echo workflow_h($_GET['saved']); ?> saved in Supabase Storage. The draft is ready for the next file.</div><?php } ?>

    <?php if (!$selectedRun) { ?>
    <section class="workflow-panel workflow-import">
        <div><h2>New assessment run</h2><p>Start a course run, then add each assessment file. Results are finalized after all required inputs validate.</p></div>
        <form method="post">
            <input type="hidden" name="csrf_token" value="<?php echo workflow_h($_SESSION['assessment_workflow_csrf']); ?>">
            <input type="hidden" name="workflow_action" value="start_component_run">
            <button class="btn btn-primary" type="submit">Start new assessment</button>
        </form>
        <details class="workflow-details"><summary>Import an existing complete workbook</summary>
            <p>Use the standard assessment template or supported legacy workbook.</p>
            <a class="btn btn-default" href="template.php?sid=<?php echo (int)$sid; ?>">Download Excel template</a>
            <form class="sjc-upload-form workflow-upload" data-auto-upload="1" method="post" enctype="multipart/form-data">
                <input type="hidden" name="csrf_token" value="<?php echo workflow_h($_SESSION['assessment_workflow_csrf']); ?>">
                <label for="assessment_workbook" class="sjc-dropzone"><strong>Drop complete workbook or choose a file</strong><span class="sjc-upload-status">.xlsx · 20 MB maximum</span><input id="assessment_workbook" type="file" name="input_workbook" accept=".xlsx,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet"></label>
            </form>
        </details>
    </section>
    <?php } ?>

    <section class="workflow-panel">
        <div class="workflow-section-heading"><h2>Previous assessments</h2></div>
        <?php if (!$runs) { ?><p class="workflow-empty">No saved assessments.</p><?php } else { ?>
            <div class="table-responsive"><table class="table table-striped workflow-table"><thead><tr><th>Run</th><th>Workbook / files</th><th>Status</th><th>Date</th><th></th></tr></thead><tbody>
            <?php foreach ($runs as $run) { ?><tr><td>#<?php echo (int)$run['id']; ?></td><td><?php echo workflow_h($run['source_name']); ?></td><td><?php echo $run['workflow_status'] === 'complete' ? 'Complete' : 'In progress'; ?></td><td><?php echo workflow_h($run['created_at']); ?></td><td><a href="workflow.php?sid=<?php echo (int)$sid; ?>&amp;run=<?php echo (int)$run['id']; ?>">Open</a></td></tr><?php } ?>
            </tbody></table></div>
        <?php } ?>
    </section>

    <?php if ($selectedRun) { ?>
    <section class="workflow-panel workflow-results" id="results">
        <div class="workflow-section-heading"><h2><?php echo $selectedRun['workflow_status'] === 'complete' ? 'Results' : 'Assessment files'; ?> · Run #<?php echo (int)$selectedRun['id']; ?></h2><span class="workflow-muted"><?php echo workflow_h($selectedRun['source_name']); ?> · <?php echo workflow_h($selectedRun['created_at']); ?></span></div>
        <?php if ($selectedRun['workflow_status'] === 'draft') { $slots = assessment_component_definitions(); $uploadedCount = count($draftFiles); ?>
        <div class="alert alert-info" role="status"><strong><?php echo $uploadedCount; ?> of <?php echo count($slots); ?> components uploaded.</strong><?php if ($selectedRun['source_course_code'] !== '') { ?> Detected course code: <strong><?php echo workflow_h($selectedRun['source_course_code']); ?></strong>.<?php } ?> Direct, indirect, and PO/PSO final results will appear after all required files are supplied and validated. Blanks and dashes are unattempted; numeric zero is an attempted mark.</div>
        <?php if ($draftMissing) { ?><p>Next, upload: <?php echo workflow_h(implode(', ', $draftMissing)); ?>.</p><?php } ?>
        <?php if ($draftPreviewError !== '') { ?><div class="alert alert-warning" role="status">Preview unavailable: <?php echo workflow_h($draftPreviewError); ?></div><?php } ?>
        <div class="component-upload-grid">
            <?php foreach ($slots as $slot => $definition) { $saved = isset($draftFiles[$slot]) ? $draftFiles[$slot] : null; ?>
            <article class="component-upload-card">
                <h3><?php echo workflow_h($definition['label']); ?></h3>
                <p><?php echo $saved ? 'Uploaded: ' . workflow_h($saved['original_name']) : 'Required input · ' . workflow_h($definition['format']); ?></p>
                <?php if ($slot === 'survey' || $slot === 'mapping') { ?><a href="component_template.php?sid=<?php echo (int)$sid; ?>&amp;kind=<?php echo workflow_h($slot); ?>">Download <?php echo $slot === 'survey' ? 'survey' : 'mapping'; ?> template</a><?php } ?>
                <?php if ($saved) { ?><small><?php echo number_format(((int)$saved['file_size']) / 1024, 1); ?> KB · <?php echo workflow_h($saved['uploaded_at']); ?></small><?php } ?>
                <form class="sjc-upload-form" data-auto-upload="1" method="post" enctype="multipart/form-data">
                    <input type="hidden" name="csrf_token" value="<?php echo workflow_h($_SESSION['assessment_workflow_csrf']); ?>">
                    <input type="hidden" name="workflow_action" value="upload_component">
                    <input type="hidden" name="component_code" value="<?php echo workflow_h($slot); ?>">
                    <input type="hidden" name="run_id" value="<?php echo (int)$selectedRun['id']; ?>">
                    <label for="component_<?php echo workflow_h($slot); ?>" class="sjc-dropzone"><strong><?php echo $saved ? 'Drop replacement or choose file' : 'Drop file or choose file'; ?></strong><span class="sjc-upload-status">.xls or .xlsx · 20 MB maximum</span><input id="component_<?php echo workflow_h($slot); ?>" type="file" name="component_file" accept=".xls,.xlsx,application/vnd.ms-excel,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" required></label>
                </form>
            </article>
            <?php } ?>
        </div>
        <?php if (!$draftMissing) { ?><form method="post" class="workflow-finalize"><input type="hidden" name="csrf_token" value="<?php echo workflow_h($_SESSION['assessment_workflow_csrf']); ?>"><input type="hidden" name="workflow_action" value="finalize_component_run"><input type="hidden" name="run_id" value="<?php echo (int)$selectedRun['id']; ?>"><button class="btn btn-success" type="submit">Validate and calculate final report</button></form><?php } ?>
        <?php } else { ?>
        <div class="workflow-report-actions"><a class="btn btn-primary" href="report.php?sid=<?php echo (int)$sid; ?>&amp;run=<?php echo (int)$selectedRun['id']; ?>&amp;format=xlsx">Download Excel report</a><a class="btn btn-success" href="report.php?sid=<?php echo (int)$sid; ?>&amp;run=<?php echo (int)$selectedRun['id']; ?>&amp;format=pdf">Download PDF report</a></div>
        <?php } ?>
        <h3>CO attainment</h3>
        <?php if ($selectedRun['workflow_status'] === 'draft') { ?><p class="workflow-component-preview">Formative values below are a preview only. No final direct, indirect, PO or PSO result is published from an incomplete run.</p><?php } ?>
        <div class="table-responsive"><table class="table table-bordered workflow-table"><thead><tr><th>CO</th><th>Formative</th><th>Summative</th><th>Direct</th><th>Indirect</th></tr></thead><tbody>
        <?php foreach ($coResults as $code => $values) { ?><tr><th><?php echo workflow_h($code); ?></th><td><?php echo isset($values['formative']) ? number_format((float)$values['formative']['attainment'], 2) : '—'; ?></td><td><?php echo isset($values['summative']) ? number_format((float)$values['summative']['attainment'], 2) : '—'; ?></td><td><?php echo isset($values['direct']) ? number_format((float)$values['direct']['attainment'], 2) : '—'; ?></td><td><?php echo isset($values['indirect']) ? number_format((float)$values['indirect']['attainment'], 2) : '—'; ?></td></tr><?php } ?>
        </tbody></table></div>
        <?php if ($selectedRun['workflow_status'] === 'complete') { ?><h3>PO / PSO attainment</h3>
        <div class="table-responsive"><table class="table table-bordered workflow-table"><thead><tr><th>Outcome</th><th>Direct</th><th>Indirect</th><th>Mapped COs used</th></tr></thead><tbody>
        <?php foreach ($programResults as $code => $values) { $directCoverage = isset($values['direct']) ? (int)$values['direct']['coverage'] : 0; $indirectCoverage = isset($values['indirect']) ? (int)$values['indirect']['coverage'] : 0; ?>
        <tr><th><?php echo workflow_h($code); ?></th><td><?php echo isset($values['direct']) ? number_format((float)$values['direct']['attainment'], 2) : '—'; ?></td><td><?php echo isset($values['indirect']) ? number_format((float)$values['indirect']['attainment'], 2) : '—'; ?></td><td><?php echo max($directCoverage, $indirectCoverage); ?></td></tr><?php } ?>
        </tbody></table></div>
        <?php } ?>
        <details class="workflow-details"><summary>Assessment and mapping details</summary>
            <div class="table-responsive"><table class="table table-condensed workflow-table"><thead><tr><th>Item</th><th>CO</th><th>Type</th><th>Maximum</th><th>Students</th><th>Threshold met</th><th>Rate</th><th>Level</th></tr></thead><tbody>
            <?php foreach ($itemResults as $item) { $count = (int)$item['marked_students']; $qualified = (int)$item['reached_threshold']; ?>
            <tr><td><?php echo workflow_h($item['item_code']); ?></td><td><?php echo workflow_h($item['co_code']); ?></td><td><?php echo workflow_h($item['assessment_type']); ?></td><td><?php echo workflow_h($item['max_marks']); ?></td><td><?php echo $count; ?></td><td><?php echo $qualified; ?></td><td><?php echo $count ? number_format($qualified * 100 / $count, 2) . '%' : '—'; ?></td><td><?php if (!$count) echo '—'; else { $pct = $qualified * 100 / $count; echo ($pct < 50 ? 0 : ($pct < 60 ? 1 : ($pct < 70 ? 2 : 3))); } ?></td></tr>
            <?php } ?>
            </tbody></table></div>
            <div class="table-responsive"><table class="table table-condensed workflow-table"><thead><tr><th>CO</th><th>PO / PSO</th><th>Weight</th></tr></thead><tbody>
            <?php foreach ($mappingRows as $mapping) { ?><tr><td><?php echo workflow_h($mapping['co_code']); ?></td><td><?php echo workflow_h($mapping['target_code']); ?></td><td><?php echo workflow_h($mapping['weight']); ?></td></tr><?php } ?>
            </tbody></table></div>
        </details>
    </section>
    <?php } ?>

</main>
</body>
</html>
