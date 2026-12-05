<?php
session_start();
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/lib/schema.php';
require_once __DIR__ . '/lib/InputWorkbook.php';
require_once __DIR__ . '/lib/LegacyDbmsWorkbook.php';
require_once __DIR__ . '/lib/Calculator.php';

if (!isset($_SESSION['userid']) || !in_array(isset($_SESSION['usertype']) ? $_SESSION['usertype'] : '', array('admin', 'faculty'), true)) {
    header('Location:../login/index_login.php'); exit;
}
$userId = (int)$_SESSION['userid'];
$userType = $_SESSION['usertype'];
$sid = ($userType === 'admin' && isset($_GET['sid'])) ? (int)$_GET['sid'] : (isset($_SESSION['sid']) ? (int)$_SESSION['sid'] : 0);
if ($userType === 'admin' && $sid > 0) $_SESSION['sid'] = $sid;
$courseQuery = $db->prepare($userType === 'admin' ? 'SELECT sid, academic_year, subject_name, year, semester, department, branch, section FROM subjects WHERE sid = ?' : 'SELECT sid, academic_year, subject_name, year, semester, department, branch, section FROM subjects WHERE sid = ? AND fid = ?');
if ($userType === 'admin') $courseQuery->bind_param('i', $sid); else $courseQuery->bind_param('ii', $sid, $userId);
$courseQuery->execute(); $course = $courseQuery->get_result()->fetch_assoc(); $courseQuery->close();
if (!$course) { http_response_code(403); exit('You do not have access to this course.'); }

try {
    ensure_assessment_workflow_schema($db);
} catch (Throwable $exception) {
    http_response_code(500);
    exit('Assessment storage could not be initialized. Check the database migration and XAMPP MySQL.');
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
    if (empty($data['source_format'])) return;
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

function persist_assessment_run(mysqli $db, array $data, array $calculated, $sid, $userId, $sourceName)
{
    $sid = (int)$sid; $userId = (int)$userId;
    $sourceName = substr(basename(str_replace('\\', '/', $sourceName)), 0, 255);
    $db->begin_transaction();
    try {
        $run = $db->prepare('INSERT INTO assessment_runs (sid, source_name, created_by) VALUES (?, ?, ?)');
        if (!$run) throw new RuntimeException('Could not prepare the assessment run.');
        $run->bind_param('isi', $sid, $sourceName, $userId);
        if (!$run->execute()) throw new RuntimeException('Could not save the assessment run.');
        $runId = (int)$run->insert_id; $run->close();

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
        $db->commit();
        return $runId;
    } catch (Throwable $exception) {
        $db->rollback();
        throw $exception;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = isset($_POST['csrf_token']) ? $_POST['csrf_token'] : '';
    $upload = isset($_FILES['input_workbook']) ? $_FILES['input_workbook'] : null;
    try {
        if (!hash_equals($_SESSION['assessment_workflow_csrf'], $token)) throw new RuntimeException('The form expired. Refresh and try again.');
        if (!$upload || $upload['error'] !== UPLOAD_ERR_OK) throw new RuntimeException('Choose one .xlsx input workbook.');
        if ($upload['size'] <= 0 || $upload['size'] > 20 * 1024 * 1024) throw new RuntimeException('The workbook must be smaller than 20 MB.');
        $sourceName = basename(str_replace('\\', '/', $upload['name']));
        if (strtolower(pathinfo($sourceName, PATHINFO_EXTENSION)) !== 'xlsx' || !is_uploaded_file($upload['tmp_name'])) throw new RuntimeException('Choose an .xlsx assessment workbook.');
        $data = AssessmentLegacyDbmsWorkbook::supports($upload['tmp_name'])
            ? AssessmentLegacyDbmsWorkbook::parse($upload['tmp_name'])
            : AssessmentInputWorkbook::parse($upload['tmp_name']);
        $calculated = AssessmentAttainmentCalculator::calculate($data);
        workflow_validate_legacy_source($data, $course, $calculated);
        $runId = persist_assessment_run($db, $data, $calculated, $sid, $userId, $sourceName);
        $_SESSION['assessment_workflow_csrf'] = bin2hex(random_bytes(32));
        header('Location:workflow.php?sid=' . $sid . '&run=' . $runId . '&imported=1'); exit;
    } catch (Throwable $exception) {
        error_log('Assessment workbook import failed: ' . $exception->getMessage());
        $message = $exception->getMessage();
    }
}

$runs = array();
$runList = $db->prepare('SELECT id, source_name, created_at FROM assessment_runs WHERE sid = ? ORDER BY id DESC LIMIT 10');
$runList->bind_param('i', $sid); $runList->execute(); $runRows = $runList->get_result();
while ($runRow = $runRows->fetch_assoc()) $runs[] = $runRow;
$runList->close();

$selectedRun = null; $coResults = array(); $programResults = array(); $itemResults = array(); $mappingRows = array();
$runId = isset($_GET['run']) ? (int)$_GET['run'] : 0;
if ($runId > 0) {
    $runQuery = $db->prepare('SELECT id, source_name, created_at FROM assessment_runs WHERE id = ? AND sid = ?');
    $runQuery->bind_param('ii', $runId, $sid); $runQuery->execute(); $selectedRun = $runQuery->get_result()->fetch_assoc(); $runQuery->close();
    if (!$selectedRun) { http_response_code(404); exit('Assessment run not found for this course.'); }
    $resultsQuery = $db->prepare('SELECT o.code, o.kind, r.measure, r.attainment, r.coverage FROM assessment_results r JOIN assessment_outcomes o ON o.id = r.outcome_id WHERE r.run_id = ? ORDER BY o.kind, o.code, r.measure');
    $resultsQuery->bind_param('i', $runId); $resultsQuery->execute(); $resultRows = $resultsQuery->get_result();
    while ($row = $resultRows->fetch_assoc()) {
        if ($row['kind'] === 'CO') $coResults[$row['code']][$row['measure']] = $row;
        else $programResults[$row['code']][$row['measure']] = $row;
    }
    $resultsQuery->close();
    $itemsQuery = $db->prepare('SELECT i.item_code, i.assessment_type, i.category, o.code AS co_code, i.max_marks, COUNT(m.student_id) AS marked_students, SUM(CASE WHEN m.marks >= i.max_marks * 0.60 THEN 1 ELSE 0 END) AS reached_threshold FROM assessment_items i JOIN assessment_outcomes o ON o.id = i.co_id LEFT JOIN assessment_marks m ON m.run_id = i.run_id AND m.item_id = i.id WHERE i.run_id = ? GROUP BY i.id ORDER BY o.code, i.assessment_type, i.item_code');
    $itemsQuery->bind_param('i', $runId); $itemsQuery->execute(); $itemsRows = $itemsQuery->get_result();
    while ($row = $itemsRows->fetch_assoc()) $itemResults[] = $row;
    $itemsQuery->close();
    $mapQuery = $db->prepare('SELECT co.code AS co_code, target.code AS target_code, m.weight FROM assessment_mappings m JOIN assessment_outcomes co ON co.id = m.co_id JOIN assessment_outcomes target ON target.id = m.target_outcome_id WHERE m.run_id = ? ORDER BY co.code, target.code');
    $mapQuery->bind_param('i', $runId); $mapQuery->execute(); $mapRows = $mapQuery->get_result();
    while ($row = $mapRows->fetch_assoc()) $mappingRows[] = $row;
    $mapQuery->close();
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
    <header class="workflow-heading">
        <span class="workflow-eyebrow">SJEC</span>
        <h1>Assessment workspace</h1>
        <div class="workflow-course"><strong><?php echo workflow_h($course['subject_name']); ?></strong><span><?php echo workflow_h($course['academic_year']); ?> · Semester <?php echo (int)$course['semester']; ?> · <?php echo workflow_h($course['department']); ?> · <?php echo workflow_h($course['section']); ?></span></div>
    </header>

    <?php if ($message !== '') { ?><div class="alert alert-danger" role="alert"><?php echo workflow_h($message); ?></div><?php } ?>
    <?php if (isset($_GET['imported'])) { ?><div class="alert alert-success" role="status">Assessment calculated successfully.</div><?php } ?>

    <section class="workflow-panel workflow-import">
        <div><h2>New assessment</h2></div>
        <div class="workflow-actions">
            <a class="btn btn-default" href="template.php?sid=<?php echo (int)$sid; ?>">Excel template</a>
            <form class="sjc-upload-form workflow-upload" data-auto-upload="1" method="post" enctype="multipart/form-data">
                <input type="hidden" name="csrf_token" value="<?php echo workflow_h($_SESSION['assessment_workflow_csrf']); ?>">
                <label for="assessment_workbook" class="sjc-dropzone">
                    <strong>Drop Excel file here or choose a file</strong>
                    <span class="sjc-upload-status">.xlsx · 20 MB maximum</span>
                    <input id="assessment_workbook" type="file" name="input_workbook" accept=".xlsx,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" required>
                </label>
            </form>
        </div>
    </section>

    <section class="workflow-panel">
        <div class="workflow-section-heading"><h2>Previous assessments</h2></div>
        <?php if (!$runs) { ?><p class="workflow-empty">No saved assessments.</p><?php } else { ?>
            <div class="table-responsive"><table class="table table-striped workflow-table"><thead><tr><th>Run</th><th>Workbook</th><th>Date</th><th></th></tr></thead><tbody>
            <?php foreach ($runs as $run) { ?><tr><td>#<?php echo (int)$run['id']; ?></td><td><?php echo workflow_h($run['source_name']); ?></td><td><?php echo workflow_h($run['created_at']); ?></td><td><a href="workflow.php?sid=<?php echo (int)$sid; ?>&amp;run=<?php echo (int)$run['id']; ?>">Open</a></td></tr><?php } ?>
            </tbody></table></div>
        <?php } ?>
    </section>

    <?php if ($selectedRun) { ?>
    <section class="workflow-panel workflow-results" id="results">
        <div class="workflow-section-heading"><h2>Results · Run #<?php echo (int)$selectedRun['id']; ?></h2><span class="workflow-muted"><?php echo workflow_h($selectedRun['source_name']); ?> · <?php echo workflow_h($selectedRun['created_at']); ?></span></div>
        <div class="workflow-report-actions"><a class="btn btn-primary" href="report.php?sid=<?php echo (int)$sid; ?>&amp;run=<?php echo (int)$selectedRun['id']; ?>&amp;format=xlsx">Download Excel report</a><a class="btn btn-success" href="report.php?sid=<?php echo (int)$sid; ?>&amp;run=<?php echo (int)$selectedRun['id']; ?>&amp;format=pdf">Download PDF report</a></div>
        <h3>CO attainment</h3>
        <div class="table-responsive"><table class="table table-bordered workflow-table"><thead><tr><th>CO</th><th>Formative</th><th>Summative</th><th>Direct</th><th>Indirect</th></tr></thead><tbody>
        <?php foreach ($coResults as $code => $values) { ?><tr><th><?php echo workflow_h($code); ?></th><td><?php echo isset($values['formative']) ? number_format((float)$values['formative']['attainment'], 2) : '—'; ?></td><td><?php echo isset($values['summative']) ? number_format((float)$values['summative']['attainment'], 2) : '—'; ?></td><td><?php echo isset($values['direct']) ? number_format((float)$values['direct']['attainment'], 2) : '—'; ?></td><td><?php echo isset($values['indirect']) ? number_format((float)$values['indirect']['attainment'], 2) : '—'; ?></td></tr><?php } ?>
        </tbody></table></div>
        <h3>PO / PSO attainment</h3>
        <div class="table-responsive"><table class="table table-bordered workflow-table"><thead><tr><th>Outcome</th><th>Direct</th><th>Indirect</th><th>Mapped COs used</th></tr></thead><tbody>
        <?php foreach ($programResults as $code => $values) { $directCoverage = isset($values['direct']) ? (int)$values['direct']['coverage'] : 0; $indirectCoverage = isset($values['indirect']) ? (int)$values['indirect']['coverage'] : 0; ?>
        <tr><th><?php echo workflow_h($code); ?></th><td><?php echo isset($values['direct']) ? number_format((float)$values['direct']['attainment'], 2) : '—'; ?></td><td><?php echo isset($values['indirect']) ? number_format((float)$values['indirect']['attainment'], 2) : '—'; ?></td><td><?php echo max($directCoverage, $indirectCoverage); ?></td></tr><?php } ?>
        </tbody></table></div>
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
