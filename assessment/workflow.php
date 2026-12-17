<?php
session_start();
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/lib/schema.php';
require_once __DIR__ . '/lib/InputWorkbook.php';
require_once __DIR__ . '/lib/LegacyDbmsWorkbook.php';
require_once __DIR__ . '/lib/Calculator.php';
require_once __DIR__ . '/lib/ComponentWorkflow.php';

if (!isset($_SESSION['userid']) || !in_array(isset($_SESSION['usertype']) ? $_SESSION['usertype'] : '', array('admin', 'faculty'), true)) {
    header('Location:../login/index_login.php'); exit;
}
$userId = (int)$_SESSION['userid'];
$userType = $_SESSION['usertype'];
$sid = ($userType === 'admin' && isset($_GET['sid'])) ? (int)$_GET['sid'] : (isset($_SESSION['sid']) ? (int)$_SESSION['sid'] : 0);
if ($userType === 'admin' && $sid > 0) $_SESSION['sid'] = $sid;
$courseQuery = $db->prepare($userType === 'admin' ? 'SELECT sid, course_code, academic_year, subject_name, year, semester, department, branch, section FROM subjects WHERE sid = ?' : 'SELECT sid, course_code, academic_year, subject_name, year, semester, department, branch, section FROM subjects WHERE sid = ? AND fid = ?');
if ($userType === 'admin') $courseQuery->bind_param('i', $sid); else $courseQuery->bind_param('ii', $sid, $userId);
$courseQuery->execute(); $course = $courseQuery->get_result()->fetch_assoc(); $courseQuery->close();
if (!$course) { http_response_code(403); exit('You do not have access to this course.'); }

try {
    assessment_require_schema($db);
} catch (Throwable $exception) {
    http_response_code(500);
    exit('Assessment tables are missing. Run php scripts/setup_assessment_schema.php once, then reload this page.');
}

if (empty($_SESSION['assessment_workflow_csrf'])) $_SESSION['assessment_workflow_csrf'] = bin2hex(random_bytes(32));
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
    if (empty($data['source_expected_direct']) && empty($data['source_expected_indirect'])) return array();
    $notices = array();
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
    $sourceCode = strtoupper(trim((string)$data['source_course_code']));
    $targetCode = strtoupper(trim((string)$course['course_code']));
    if ($sourceCode !== '' && $targetCode !== '' && $sourceCode !== $targetCode) {
        throw new RuntimeException('Workbook course code ' . workflow_h($sourceCode) . ' does not match the selected course ' . workflow_h($targetCode) . '. Open the 22AIM43 course offering before importing this workbook.');
    }
    foreach (isset($data['source_expected_direct']) ? $data['source_expected_direct'] : array() as $code => $expected) {
        $actual = isset($calculated['cos'][$code]['direct']) ? (float)$calculated['cos'][$code]['direct'] : null;
        if ($actual === null || abs($actual - $expected) > 0.06) {
            $notices[] = $code;
        }
    }
    foreach (isset($data['source_expected_indirect']) ? $data['source_expected_indirect'] : array() as $code => $expected) {
        $actual = isset($calculated['cos'][$code]['indirect']) ? (float)$calculated['cos'][$code]['indirect'] : null;
        if ($actual === null || abs($actual - $expected) > 0.001) {
            throw new RuntimeException('Calculated survey attainment for ' . workflow_h($code) . ' differs from the workbook summary. Review its rating counts; nothing was saved.');
        }
    }
    return $notices;
}

function workflow_validate_course_bundle(array $data, array $course)
{
    $sourceCode = strtoupper(trim((string)(isset($data['source_course_code']) ? $data['source_course_code'] : '')));
    $targetCode = strtoupper(trim((string)(isset($course['course_code']) ? $course['course_code'] : '')));
    if ($sourceCode !== '' && $targetCode !== '' && $sourceCode !== $targetCode) {
        throw new RuntimeException('Workbook course code ' . workflow_h($sourceCode) . ' does not match the selected course ' . workflow_h($targetCode) . '. Open the matching course offering before uploading.');
    }
    if (!empty($data['source_academic_year'])) {
        $sourceYear = workflow_normalize_academic_year($data['source_academic_year']);
        $targetYear = workflow_normalize_academic_year($course['academic_year']);
        if ($sourceYear !== '' && $targetYear !== '' && $sourceYear !== $targetYear) {
            throw new RuntimeException('Workbook academic year (' . workflow_h($data['source_academic_year']) . ') does not match this course offering (' . workflow_h($course['academic_year']) . '). Ask the admin to open or assign the 22AIM43 offering for 2025–2026, then start a new assessment run.');
        }
    }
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

function persist_assessment_run(mysqli $db, array $data, array $calculated, $sid, $userId, $sourceName, $existingRunId = 0)
{
    $sid = (int)$sid; $userId = (int)$userId;
    $sourceName = substr((string)$sourceName, 0, 255);
    $db->begin_transaction();
    try {
        $runId = (int)$existingRunId;
        if ($runId > 0) {
            $state = $db->prepare("SELECT r.sid, st.status FROM assessment_runs r JOIN assessment_run_state st ON st.run_id = r.id WHERE r.id = ? FOR UPDATE");
            if (!$state) throw new RuntimeException('Could not verify the assessment draft.');
            $state->bind_param('i', $runId); $state->execute(); $savedState = $state->get_result()->fetch_assoc(); $state->close();
            if (!$savedState || (int)$savedState['sid'] !== $sid || $savedState['status'] !== 'draft') throw new RuntimeException('This assessment draft is unavailable or has already been finalized.');
            $clear = $db->prepare('DELETE FROM assessment_outcomes WHERE run_id = ?');
            $clear->bind_param('i', $runId); if (!$clear->execute()) throw new RuntimeException('Could not replace the draft calculation.'); $clear->close();
            $clearStudents = $db->prepare('DELETE FROM assessment_run_students WHERE run_id = ?');
            $clearStudents->bind_param('i', $runId); if (!$clearStudents->execute()) throw new RuntimeException('Could not replace draft student links.'); $clearStudents->close();
            $updateRun = $db->prepare('UPDATE assessment_runs SET source_name = ? WHERE id = ? AND sid = ?');
            $updateRun->bind_param('sii', $sourceName, $runId, $sid);
            if (!$updateRun->execute()) throw new RuntimeException('Could not update the assessment run.');
            $updateRun->close();
        } else {
            $run = $db->prepare('INSERT INTO assessment_runs (sid, source_name, created_by) VALUES (?, ?, ?)');
            if (!$run) throw new RuntimeException('Could not prepare the assessment run.');
            $run->bind_param('isi', $sid, $sourceName, $userId);
            if (!$run->execute()) throw new RuntimeException('Could not save the assessment run.');
            $runId = (int)$run->insert_id; $run->close();
        }

        $studentUpsert = $db->prepare('INSERT INTO assessment_students (student_usn, student_name) VALUES (?, ?) ON DUPLICATE KEY UPDATE student_name = VALUES(student_name)');
        $studentFind = $db->prepare('SELECT id FROM assessment_students WHERE student_usn = ?');
        $enroll = $db->prepare('INSERT INTO assessment_run_students (run_id, student_id) VALUES (?, ?)');
        $studentIds = array();
        foreach ($data['students'] as $usn => $name) {
            $studentUpsert->bind_param('ss', $usn, $name);
            if (!$studentUpsert->execute()) throw new RuntimeException('Could not save a student record.');
            $studentFind->bind_param('s', $usn); $studentFind->execute();
            $studentRow = $studentFind->get_result()->fetch_assoc();
            if (!$studentRow) throw new RuntimeException('Could not find a saved student record.');
            $studentIds[$usn] = (int)$studentRow['id'];
            $enroll->bind_param('ii', $runId, $studentIds[$usn]);
            if (!$enroll->execute()) throw new RuntimeException('Could not link a student to this assessment run.');
        }
        $studentUpsert->close(); $studentFind->close(); $enroll->close();

        $outcomeInsert = $db->prepare('INSERT INTO assessment_outcomes (run_id, code, kind, description) VALUES (?, ?, ?, ?)');
        $outcomeIds = array();
        $outcomes = array();
        foreach ($data['co_codes'] as $code) $outcomes[$code] = 'CO';
        foreach ($data['program_codes'] as $code => $kind) $outcomes[$code] = $kind;
        foreach ($outcomes as $code => $kind) {
            $description = '';
            $outcomeInsert->bind_param('isss', $runId, $code, $kind, $description);
            if (!$outcomeInsert->execute()) throw new RuntimeException('Could not save outcome ' . $code . '.');
            $outcomeIds[$code] = (int)$outcomeInsert->insert_id;
        }
        $outcomeInsert->close();

        $itemInsert = $db->prepare('INSERT INTO assessment_items (run_id, item_code, assessment_type, category, co_id, max_marks) VALUES (?, ?, ?, ?, ?, ?)');
        $itemIds = array();
        foreach ($data['items'] as $code => $item) {
            $coId = $outcomeIds[$item['co']]; $maxMarks = (float)$item['max'];
            $itemInsert->bind_param('isssid', $runId, $code, $item['type'], $item['category'], $coId, $maxMarks);
            if (!$itemInsert->execute()) throw new RuntimeException('Could not save assessment item ' . $code . '.');
            $itemIds[$code] = (int)$itemInsert->insert_id;
        }
        $itemInsert->close();

        $markInsert = $db->prepare('INSERT INTO assessment_marks (run_id, item_id, student_id, marks) VALUES (?, ?, ?, ?)');
        foreach ($data['marks'] as $mark) {
            $itemId = $itemIds[$mark['item_code']]; $studentId = $studentIds[$mark['usn']]; $score = (float)$mark['marks'];
            $markInsert->bind_param('iiid', $runId, $itemId, $studentId, $score);
            if (!$markInsert->execute()) throw new RuntimeException('Could not save a mark. Check for duplicate or invalid mark rows.');
        }
        $markInsert->close();

        $mappingInsert = $db->prepare('INSERT INTO assessment_mappings (run_id, co_id, target_outcome_id, weight) VALUES (?, ?, ?, ?)');
        foreach ($data['mappings'] as $mapping) {
            $coId = $outcomeIds[$mapping['co']]; $targetId = $outcomeIds[$mapping['target']]; $weight = (float)$mapping['weight'];
            $mappingInsert->bind_param('iiid', $runId, $coId, $targetId, $weight);
            if (!$mappingInsert->execute()) throw new RuntimeException('Could not save the CO-to-PO/PSO mapping.');
        }
        $mappingInsert->close();

        $surveyInsert = $db->prepare('INSERT INTO assessment_survey_ratings (run_id, student_id, co_id, rating) VALUES (?, ?, ?, ?)');
        foreach ($data['ratings'] as $rating) {
            $studentId = $studentIds[$rating['usn']]; $coId = $outcomeIds[$rating['co']]; $ratingValue = (int)$rating['rating'];
            $surveyInsert->bind_param('iiii', $runId, $studentId, $coId, $ratingValue);
            if (!$surveyInsert->execute()) throw new RuntimeException('Could not save a course-end survey rating.');
        }
        $surveyInsert->close();

        if (!empty($data['survey_aggregates'])) {
            $aggregateInsert = $db->prepare('INSERT INTO assessment_survey_aggregates (run_id, co_id, rating, response_count) VALUES (?, ?, ?, ?)');
            foreach ($data['survey_aggregates'] as $aggregate) {
                $coId = $outcomeIds[$aggregate['co']]; $ratingValue = (int)$aggregate['rating']; $responseCount = (int)$aggregate['count'];
                $aggregateInsert->bind_param('iiii', $runId, $coId, $ratingValue, $responseCount);
                if (!$aggregateInsert->execute()) throw new RuntimeException('Could not save the aggregated course-end survey responses.');
            }
            $aggregateInsert->close();
        }

        $resultInsert = $db->prepare('INSERT INTO assessment_results (run_id, outcome_id, measure, attainment, coverage) VALUES (?, ?, ?, ?, ?)');
        foreach ($calculated['cos'] as $code => $result) {
            foreach (array('formative', 'summative', 'direct', 'indirect') as $measure) {
                if ($result[$measure] === null) continue;
                $outcomeId = $outcomeIds[$code]; $value = (float)$result[$measure];
                if ($measure === 'formative') $coverage = (int)$result['formative_coverage'];
                elseif ($measure === 'summative') $coverage = (int)$result['summative_coverage'];
                elseif ($measure === 'direct') $coverage = (int)$result['formative_coverage'] + (int)$result['summative_coverage'];
                else $coverage = (int)$result['survey_count'];
                $resultInsert->bind_param('iisdi', $runId, $outcomeId, $measure, $value, $coverage);
                if (!$resultInsert->execute()) throw new RuntimeException('Could not save the calculated CO result.');
            }
        }
        foreach ($calculated['program_outcomes'] as $code => $result) {
            foreach (array('direct', 'indirect') as $measure) {
                if ($result[$measure] === null) continue;
                $outcomeId = $outcomeIds[$code]; $value = (float)$result[$measure]; $coverage = (int)$result[$measure . '_coverage'];
                $resultInsert->bind_param('iisdi', $runId, $outcomeId, $measure, $value, $coverage);
                if (!$resultInsert->execute()) throw new RuntimeException('Could not save the calculated PO/PSO result.');
            }
        }
        $resultInsert->close();
        $stateUpdate = $db->prepare("INSERT INTO assessment_run_state (run_id, status, course_code) VALUES (?, 'complete', ?) ON DUPLICATE KEY UPDATE status = 'complete', course_code = VALUES(course_code)");
        $courseCode = isset($data['source_course_code']) ? (string)$data['source_course_code'] : '';
        $stateUpdate->bind_param('is', $runId, $courseCode);
        if (!$stateUpdate->execute()) throw new RuntimeException('Could not finalize the assessment run.');
        $stateUpdate->close();
        if (!$db->commit()) throw new RuntimeException('The assessment results could not be committed to the database.');
        return $runId;
    } catch (Throwable $exception) {
        $db->rollback();
        throw $exception;
    }
}

function workflow_create_draft(mysqli $db, $sid, $userId)
{
    $sourceName = 'Assessment file collection';
    $insert = $db->prepare('INSERT INTO assessment_runs (sid, source_name, created_by) VALUES (?, ?, ?)');
    $sid = (int)$sid; $userId = (int)$userId;
    $insert->bind_param('isi', $sid, $sourceName, $userId);
    if (!$insert->execute()) throw new RuntimeException('Could not start an assessment run.');
    $runId = (int)$insert->insert_id; $insert->close();
    $state = $db->prepare("INSERT INTO assessment_run_state (run_id, status, course_code) VALUES (?, 'draft', '')");
    $state->bind_param('i', $runId);
    if (!$state->execute()) {
        $state->close();
        $delete = $db->prepare('DELETE FROM assessment_runs WHERE id = ?'); $delete->bind_param('i', $runId); $delete->execute(); $delete->close();
        throw new RuntimeException('Could not start an assessment run.');
    }
    $state->close();
    return $runId;
}

function workflow_assert_final_bundle(array $data, array $calculated)
{
    $coverageGaps = array();
    if (!empty($data['unmapped_questions'])) throw new RuntimeException('Map every assessment question to its course outcome before finalizing. ' . implode(', ', array_slice($data['unmapped_questions'], 0, 10)) . '.');
    foreach ($calculated['items'] as $code => $item) {
        if ((int)$item['marks_count'] === 0) throw new RuntimeException($code . ' has no attempted marks. Add at least one numeric mark (zero is valid) or correct the workbook column before finalizing.');
    }
    foreach (isset($data['required_co_codes']) ? $data['required_co_codes'] : $data['co_codes'] as $co) {
        if (!isset($calculated['cos'][$co])) throw new RuntimeException('No marks were found for ' . $co . '.');
        foreach (array('formative', 'indirect') as $measure) if ($calculated['cos'][$co][$measure] === null) throw new RuntimeException($co . ' is missing required ' . $measure . ' data. Check its assessment and survey files.');
        if ($calculated['cos'][$co]['summative'] === null) $coverageGaps[] = $co . ' has no SEE question mapped to it';
        $mapped = false;
        foreach ($data['mappings'] as $mapping) if ($mapping['co'] === $co) { $mapped = true; break; }
        if (!$mapped) throw new RuntimeException($co . ' has no PO/PSO mapping. Add its mapping before finalizing.');
    }
    if (!$calculated['program_outcomes']) throw new RuntimeException('No PO/PSO results could be calculated from the mapping matrix.');
    foreach ($calculated['program_outcomes'] as $code => $result) {
        if ($result['indirect'] === null) throw new RuntimeException($code . ' has no indirect mapped CO results.');
        if ($result['direct'] === null) $coverageGaps[] = $code . ' has no mapped direct CO result';
    }
    return array_values(array_unique($coverageGaps));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = isset($_POST['csrf_token']) ? $_POST['csrf_token'] : '';
    try {
        if (!hash_equals($_SESSION['assessment_workflow_csrf'], $token)) throw new RuntimeException('The form expired. Refresh and try again.');
        $action = isset($_POST['workflow_action']) ? $_POST['workflow_action'] : '';
        if ($action === 'start_component_run') {
            $runId = workflow_create_draft($db, $sid, $userId);
            header('Location:workflow.php?sid=' . $sid . '&run=' . $runId); exit;
        }
        if ($action === 'upload_component') {
            $definitions = assessment_component_definitions();
            $slot = isset($_POST['component_code']) ? $_POST['component_code'] : '';
            if (!isset($definitions[$slot])) throw new RuntimeException('Choose a valid assessment component.');
            $runId = isset($_POST['run_id']) ? (int)$_POST['run_id'] : 0;
            if ($runId <= 0) throw new RuntimeException('Start an assessment run before uploading a component.');
            $statusCheck = $db->prepare("SELECT r.sid, st.status FROM assessment_runs r JOIN assessment_run_state st ON st.run_id = r.id WHERE r.id = ?");
            $statusCheck->bind_param('i', $runId); $statusCheck->execute(); $draft = $statusCheck->get_result()->fetch_assoc(); $statusCheck->close();
            if (!$draft || (int)$draft['sid'] !== (int)$sid || $draft['status'] !== 'draft') throw new RuntimeException('This assessment run is unavailable or finalized. Start a new run to make changes.');
            $upload = isset($_FILES['component_file']) ? $_FILES['component_file'] : null;
            if (!$upload || $upload['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($upload['tmp_name'])) throw new RuntimeException('Choose a valid Excel file for ' . $definitions[$slot]['label'] . '.');
            if ($upload['size'] <= 0 || $upload['size'] > 20 * 1024 * 1024) throw new RuntimeException('Each workbook must be smaller than 20 MB.');
            $extension = strtolower(pathinfo(basename(str_replace('\\', '/', $upload['name'])), PATHINFO_EXTENSION));
            if (!in_array($extension, array('xls', 'xlsx'), true)) throw new RuntimeException('Choose an .xls or .xlsx workbook.');
            $candidatePart = assessment_parse_component($upload['tmp_name'], $slot);
            $currentFiles = assessment_component_status($db, $runId);
            $candidateParts = array();
            foreach ($currentFiles as $oldCode => $oldFile) {
                $oldSlot = strtolower($oldCode);
                if ($oldSlot === $slot) continue;
                $candidateParts[$oldSlot] = assessment_parse_staged_component($oldFile, $oldSlot);
            }
            $candidateParts[$slot] = $candidatePart;
            // Accept each upload into the draft; run full question-to-CO checks on Submit.
            $candidateData = AssessmentComponentWorkbook::combine($candidateParts);
            workflow_validate_course_bundle($candidateData, $course);
            $detectedCourseCode = (string)$candidateData['source_course_code'];
            $directory = assessment_component_directory();
            if (!is_dir($directory) && !@mkdir($directory, 0700, true) && !is_dir($directory)) throw new RuntimeException('The private assessment upload folder is not writable.');
            $storedName = bin2hex(random_bytes(16)) . '.' . $extension;
            $storedPath = assessment_component_filename($storedName);
            if (!move_uploaded_file($upload['tmp_name'], $storedPath)) throw new RuntimeException('The workbook could not be saved securely. Check the assessment upload folder permissions.');
            @chmod($storedPath, 0600);
            try {
                $originalName = substr(basename(str_replace('\\', '/', $upload['name'])), 0, 255);
                $sha256 = hash_file('sha256', $storedPath);
                $fileSize = (int)filesize($storedPath);
                $db->begin_transaction();
                $upsert = $db->prepare('INSERT INTO assessment_run_files (run_id, component_code, original_name, stored_name, sha256, file_size, uploaded_by) VALUES (?, ?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE original_name = VALUES(original_name), stored_name = VALUES(stored_name), sha256 = VALUES(sha256), file_size = VALUES(file_size), uploaded_by = VALUES(uploaded_by), uploaded_at = CURRENT_TIMESTAMP');
                $code = $definitions[$slot]['code'];
                if (!$upsert) throw new RuntimeException('The upload status could not be prepared.');
                $upsert->bind_param('issssii', $runId, $code, $originalName, $storedName, $sha256, $fileSize, $userId);
                if (!$upsert->execute()) throw new RuntimeException('The upload status could not be saved.');
                $upsert->close();
                $stateUpdate = $db->prepare("UPDATE assessment_run_state SET course_code = ? WHERE run_id = ? AND status = 'draft'");
                if (!$stateUpdate) throw new RuntimeException('The assessment course code could not be saved.');
                $stateUpdate->bind_param('si', $detectedCourseCode, $runId);
                if (!$stateUpdate->execute()) throw new RuntimeException('The assessment course code could not be saved.');
                $stateUpdate->close();
                if (!$db->commit()) throw new RuntimeException('The upload status could not be committed.');
                if (isset($currentFiles[$slot])) {
                    $oldPath = assessment_component_filename($currentFiles[$slot]['stored_name']);
                    if (is_file($oldPath)) @unlink($oldPath);
                }
            } catch (Throwable $saveException) {
                $db->rollback();
                if (is_file($storedPath)) @unlink($storedPath);
                throw $saveException;
            }
            $savedFiles = assessment_component_status($db, $runId);
            $missing = assessment_missing_components($savedFiles);
            header('Location:workflow.php?sid=' . $sid . '&run=' . $runId . ($missing ? '&saved=' . rawurlencode($definitions[$slot]['label']) : '&ready=1')); exit;
        }
        if ($action === 'finalize_component_run') {
            $runId = isset($_POST['run_id']) ? (int)$_POST['run_id'] : 0;
            $stateCheck = $db->prepare("SELECT r.sid, st.status FROM assessment_runs r JOIN assessment_run_state st ON st.run_id = r.id WHERE r.id = ?");
            $stateCheck->bind_param('i', $runId); $stateCheck->execute(); $draft = $stateCheck->get_result()->fetch_assoc(); $stateCheck->close();
            if (!$draft || (int)$draft['sid'] !== (int)$sid || $draft['status'] !== 'draft') throw new RuntimeException('This assessment run is unavailable or already finalized.');
            $files = assessment_component_status($db, $runId);
            $missing = assessment_missing_components($files);
            if ($missing) throw new RuntimeException('Upload the remaining required components: ' . implode(', ', $missing) . '.');
            $data = assessment_merge_component_files($files, true);
            workflow_validate_course_bundle($data, $course);
            $calculated = AssessmentAttainmentCalculator::calculate($data);
            $coverageGaps = workflow_assert_final_bundle($data, $calculated);
            $summaryMismatches = workflow_validate_legacy_source($data, $course, $calculated);
            $sourceNames = array(); foreach ($files as $file) $sourceNames[] = $file['original_name'];
            persist_assessment_run($db, $data, $calculated, $sid, $userId, implode(' + ', $sourceNames), $runId);
            header('Location:workflow.php?sid=' . $sid . '&run=' . $runId . '&imported=1' . ($coverageGaps ? '&partial=1' : '') . ($summaryMismatches ? '&compare=' . rawurlencode(implode(',', $summaryMismatches)) : '')); exit;
        }
        $upload = isset($_FILES['input_workbook']) ? $_FILES['input_workbook'] : null;
        if (!$upload || $upload['error'] !== UPLOAD_ERR_OK) throw new RuntimeException('Choose one .xlsx input workbook.');
        if ($upload['size'] <= 0 || $upload['size'] > 20 * 1024 * 1024) throw new RuntimeException('The workbook must be smaller than 20 MB.');
        $sourceName = basename(str_replace('\\', '/', $upload['name']));
        if (strtolower(pathinfo($sourceName, PATHINFO_EXTENSION)) !== 'xlsx' || !is_uploaded_file($upload['tmp_name'])) throw new RuntimeException('Choose an .xlsx assessment workbook.');
        $data = AssessmentLegacyDbmsWorkbook::supports($upload['tmp_name'])
            ? AssessmentLegacyDbmsWorkbook::parse($upload['tmp_name'])
            : AssessmentInputWorkbook::parse($upload['tmp_name']);
        $calculated = AssessmentAttainmentCalculator::calculate($data);
        $summaryMismatches = workflow_validate_legacy_source($data, $course, $calculated);
        $runId = isset($_POST['run_id']) ? (int)$_POST['run_id'] : 0;
        if ($runId > 0) {
            $stateCheck = $db->prepare("SELECT r.sid, st.status FROM assessment_runs r JOIN assessment_run_state st ON st.run_id = r.id WHERE r.id = ?");
            if (!$stateCheck) throw new RuntimeException('Could not verify the assessment draft.');
            $stateCheck->bind_param('i', $runId); $stateCheck->execute(); $draft = $stateCheck->get_result()->fetch_assoc(); $stateCheck->close();
            if (!$draft || (int)$draft['sid'] !== (int)$sid || $draft['status'] !== 'draft') throw new RuntimeException('Choose an open draft for this course before importing the workbook.');
        }
        $partial = false;
        foreach ($calculated['cos'] as $result) if ($result['direct'] === null) $partial = true;
        foreach ($calculated['program_outcomes'] as $result) if ($result['mapped_cos'] > 0 && $result['direct'] === null) $partial = true;
        $runId = persist_assessment_run($db, $data, $calculated, $sid, $userId, $sourceName, $runId);
        $_SESSION['assessment_workflow_csrf'] = bin2hex(random_bytes(32));
        header('Location:workflow.php?sid=' . $sid . '&run=' . $runId . '&imported=1' . ($partial ? '&partial=1' : '') . ($summaryMismatches ? '&compare=1' : '') . (!empty($data['source_notices']) ? '&datafix=1' : '')); exit;
    } catch (Throwable $exception) {
        error_log('Assessment workbook import failed: ' . $exception->getMessage());
        $message = $exception->getMessage();
        if (isset($_POST['run_id'])) $_GET['run'] = (int)$_POST['run_id'];
    }
}

// Open the latest draft directly, or start a fresh draft after a completed run.
if ($_SERVER['REQUEST_METHOD'] === 'GET' && (!isset($_GET['run']) || (int)$_GET['run'] <= 0)) {
    $draftQuery = $db->prepare("SELECT r.id FROM assessment_runs r JOIN assessment_run_state st ON st.run_id = r.id WHERE r.sid = ? AND st.status = 'draft' ORDER BY r.id DESC LIMIT 1");
    if (!$draftQuery) throw new RuntimeException('Could not open the assessment workspace.');
    $draftQuery->bind_param('i', $sid);
    $draftQuery->execute();
    $draftRow = $draftQuery->get_result()->fetch_assoc();
    $draftQuery->close();
    $runId = $draftRow ? (int)$draftRow['id'] : workflow_create_draft($db, $sid, $userId);
    header('Location:workflow.php?sid=' . $sid . '&run=' . $runId);
    exit;
}

$selectedRun = null; $coResults = array(); $programResults = array(); $itemResults = array(); $mappingRows = array();
$draftFiles = array(); $draftMissing = array(); $draftPreviewError = ''; $draftUnmapped = array(); $draftMissingSeeCos = array();
$runId = isset($_GET['run']) ? (int)$_GET['run'] : 0;
if ($runId > 0) {
    $runQuery = $db->prepare("SELECT r.id, r.source_name, r.created_at, COALESCE(st.status, 'complete') AS workflow_status, COALESCE(st.course_code, '') AS source_course_code FROM assessment_runs r LEFT JOIN assessment_run_state st ON st.run_id = r.id WHERE r.id = ? AND r.sid = ?");
    $runQuery->bind_param('ii', $runId, $sid); $runQuery->execute(); $selectedRun = $runQuery->get_result()->fetch_assoc(); $runQuery->close();
    if (!$selectedRun) { http_response_code(404); exit('Assessment run not found for this course.'); }
    if ($selectedRun['workflow_status'] === 'draft') {
        $draftFiles = assessment_component_status($db, $runId);
        $draftMissing = assessment_missing_components($draftFiles);
        if ($draftFiles) {
            try {
                $previewData = assessment_merge_component_files($draftFiles);
                $draftUnmapped = isset($previewData['unmapped_questions']) ? $previewData['unmapped_questions'] : array();
                $preview = AssessmentAttainmentCalculator::calculate($previewData);
                foreach ($preview['cos'] as $code => $values) if ($values['formative'] !== null && $values['summative'] === null) $draftMissingSeeCos[] = $code;
                foreach ($preview['cos'] as $code => $values) foreach ($values as $measure => $value) if ($value !== null && in_array($measure, array('formative', 'summative', 'direct', 'indirect'), true)) $coResults[$code][$measure] = array('attainment' => $value);
                foreach ($preview['program_outcomes'] as $code => $values) foreach ($values as $measure => $value) if ($value !== null && in_array($measure, array('direct', 'indirect'), true)) $programResults[$code][$measure] = array('attainment' => $value, 'coverage' => $values[$measure . '_coverage']);
                foreach ($preview['items'] as $item) $itemResults[] = array('item_code' => $item['item_code'], 'assessment_type' => $item['type'], 'category' => $item['category'], 'co_code' => $item['co'], 'max_marks' => $item['max'], 'marked_students' => $item['marks_count'], 'reached_threshold' => $item['reached_count'], 'percent_at_least_60' => $item['percent_at_least_60'], 'attainment_level' => $item['attainment']);
                foreach ($previewData['mappings'] as $mapping) $mappingRows[] = array('co_code' => $mapping['co'], 'target_code' => $mapping['target'], 'weight' => $mapping['weight']);
            } catch (Throwable $previewException) {
                $draftPreviewError = $previewException->getMessage();
            }
        }
    } else {
        $draftFiles = array(); $draftMissing = array(); $draftPreviewError = '';
        $resultsQuery = $db->prepare('SELECT o.code, o.kind, r.measure, r.attainment, r.coverage FROM assessment_results r JOIN assessment_outcomes o ON o.id = r.outcome_id WHERE r.run_id = ? ORDER BY o.kind, o.code, r.measure');
        $resultsQuery->bind_param('i', $runId); $resultsQuery->execute(); $resultRows = $resultsQuery->get_result();
        while ($row = $resultRows->fetch_assoc()) {
            if ($row['kind'] === 'CO') $coResults[$row['code']][$row['measure']] = $row;
            else $programResults[$row['code']][$row['measure']] = $row;
        }
        $resultsQuery->close();
        foreach ($coResults as $code => $measures) if (isset($measures['formative']) && !isset($measures['summative'])) $draftMissingSeeCos[] = $code;
        $itemsQuery = $db->prepare('SELECT i.item_code, i.assessment_type, i.category, o.code AS co_code, i.max_marks, COUNT(m.student_id) AS marked_students, SUM(CASE WHEN m.marks >= i.max_marks * 0.60 THEN 1 ELSE 0 END) AS reached_threshold FROM assessment_items i JOIN assessment_outcomes o ON o.id = i.co_id LEFT JOIN assessment_marks m ON m.run_id = i.run_id AND m.item_id = i.id WHERE i.run_id = ? GROUP BY i.id ORDER BY o.code, i.assessment_type, i.item_code');
        $itemsQuery->bind_param('i', $runId); $itemsQuery->execute(); $itemsRows = $itemsQuery->get_result();
        while ($row = $itemsRows->fetch_assoc()) $itemResults[] = $row;
        $itemsQuery->close();
        $mapQuery = $db->prepare('SELECT co.code AS co_code, target.code AS target_code, m.weight FROM assessment_mappings m JOIN assessment_outcomes co ON co.id = m.co_id JOIN assessment_outcomes target ON target.id = m.target_outcome_id WHERE m.run_id = ? ORDER BY co.code, target.code');
        $mapQuery->bind_param('i', $runId); $mapQuery->execute(); $mapRows = $mapQuery->get_result();
        while ($row = $mapRows->fetch_assoc()) $mappingRows[] = $row;
        $mapQuery->close();
    }
} else {
    $draftFiles = array(); $draftMissing = array(); $draftPreviewError = '';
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
        <h1>Course assessment components</h1>
        <div class="workflow-course"><strong><?php echo workflow_h($course['subject_name']); ?></strong><span><?php echo workflow_h($course['course_code']); ?> · <?php echo workflow_h($course['academic_year']); ?> · Semester <?php echo (int)$course['semester']; ?> · <?php echo workflow_h($course['department']); ?> · <?php echo workflow_h($course['section']); ?></span></div>
    </header>

    <?php if ($message !== '') { ?><div class="alert alert-danger" role="alert"><?php echo workflow_h($message); ?></div><?php } ?>
    <?php if (isset($_GET['imported'])) { ?><div class="alert alert-success" role="status">Assessment validated and attainment calculated. Download the Excel or PDF report below.</div><?php } ?>
    <?php if (isset($_GET['partial'])) { ?><div class="alert alert-warning" role="status"><strong>Report calculated with a documented coverage gap.</strong> At least one outcome has no complete direct coverage. Missing values are shown as unavailable, and PO/PSO direct results use only mapped COs with available direct attainment. Inspect coverage counts before presenting this as a complete official result.</div><?php } ?>
    <?php if (isset($_GET['compare'])) { ?><div class="alert alert-warning" role="status"><strong>Recalculated CO totals differ from the course workbook summary for <?php echo workflow_h($_GET['compare'] === '1' ? 'one or more outcomes' : $_GET['compare']); ?>.</strong> The app uses the uploaded question marks and CO mappings. Check these figures and the workbook's own 20/80 versus 50/50 note with the course owner before treating the report as official.</div><?php } ?>
    <?php if (isset($_GET['datafix'])) { ?><div class="alert alert-info" role="status">The source workbook has two internal inconsistencies: Lab Performance lists maxima totaling 25 while its CO summary uses 30, and its note says 20/80 while the displayed CO totals use 50/50. The importer used 10 marks for each lab component and the 50/50 formula. Confirm both with the course owner before treating this as official.</div><?php } ?>
    <?php if (isset($_GET['saved'])) { ?><div class="alert alert-success" role="status"><?php echo workflow_h($_GET['saved']); ?> saved. The draft is ready for the next file.</div><?php } ?>

    <?php if ($selectedRun) { ?>
    <section class="workflow-panel workflow-results" id="results">
        <div class="workflow-section-heading"><h2><?php echo $selectedRun['workflow_status'] === 'complete' ? 'CO &amp; PO / PSO attainment' : 'Course assessment components'; ?></h2></div>
        <?php if ($selectedRun['workflow_status'] === 'draft') { $slots = assessment_component_definitions(); $uploadedCount = count($draftFiles); ?>
        <div class="alert alert-info" role="status"><strong><?php echo $uploadedCount; ?> of <?php echo count($slots); ?> components uploaded.</strong> Add all seven files, then submit to calculate CO and PO / PSO attainment. Replace any file if you need to correct it.</div>
        <?php if (isset($_GET['ready'])) { ?><div class="alert alert-success" role="status">All seven components are uploaded. Submit to calculate the attainment.</div><?php } ?>
        <?php if ($draftMissing) { ?><p>Next, upload: <?php echo workflow_h(implode(', ', $draftMissing)); ?>.</p><?php } ?>
        <div class="component-upload-grid">
            <?php foreach ($slots as $slot => $definition) { $saved = isset($draftFiles[$slot]) ? $draftFiles[$slot] : null; ?>
            <article class="component-upload-card">
                <h3><?php echo workflow_h($definition['label']); ?></h3>
                <p><?php echo $saved ? 'Uploaded: ' . workflow_h($saved['original_name']) : 'Required input · ' . workflow_h($definition['format']); ?></p>
                <?php if ($slot === 'mapping') { ?><a href="component_template.php?sid=<?php echo (int)$sid; ?>&amp;kind=mapping"><strong>Download CO-PO / PSO mapping template</strong></a><small>Use the supplied course matrix workbook to enter the CO-to-PO/PSO mapping.</small><?php } elseif ($slot === 'survey') { ?><a href="component_template.php?sid=<?php echo (int)$sid; ?>&amp;kind=survey"><strong>Download course-end survey template</strong></a><?php } ?>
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
        <?php if ($draftMissing) { ?><button class="btn btn-success" type="button" disabled aria-disabled="true">Submit and calculate attainment</button><p class="workflow-muted">Upload the remaining components to enable submission.</p><?php } else { ?><form method="post" class="workflow-finalize"><input type="hidden" name="csrf_token" value="<?php echo workflow_h($_SESSION['assessment_workflow_csrf']); ?>"><input type="hidden" name="workflow_action" value="finalize_component_run"><input type="hidden" name="run_id" value="<?php echo (int)$selectedRun['id']; ?>"><button class="btn btn-success" type="submit">Submit and calculate attainment</button></form><?php } ?>
        <?php } else { ?>
        <?php if ($draftMissingSeeCos) { ?><div class="alert alert-warning" role="status"><strong>SEE coverage gap:</strong> no mapped SEE question was found for <?php echo workflow_h(implode(', ', $draftMissingSeeCos)); ?>. The report shows those summative/direct values as unavailable.</div><?php } ?>
        <div class="workflow-report-actions"><a class="btn btn-primary" href="report.php?sid=<?php echo (int)$sid; ?>&amp;run=<?php echo (int)$selectedRun['id']; ?>&amp;format=xlsx">Download Excel report</a><a class="btn btn-success" href="report.php?sid=<?php echo (int)$sid; ?>&amp;run=<?php echo (int)$selectedRun['id']; ?>&amp;format=pdf">Download PDF report</a></div>
        <h3>CO attainment</h3>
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
        <?php } ?>
    </section>
    <?php } ?>

</main>
</body>
</html>
