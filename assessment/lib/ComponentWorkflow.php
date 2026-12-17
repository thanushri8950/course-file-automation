<?php

require_once __DIR__ . '/ComponentWorkbook.php';

function assessment_component_definitions()
{
    return array(
        'ia1' => array('label' => 'IA 1', 'code' => 'IA1', 'type' => 'FORMATIVE', 'format' => 'OBE_ANALYSIS: row 5 questions, row 6 maxima, student rows 7 onward'),
        'ia2' => array('label' => 'IA 2', 'code' => 'IA2', 'type' => 'FORMATIVE', 'format' => 'OBE_ANALYSIS: row 5 questions, row 6 maxima, student rows 7 onward'),
        'assignment' => array('label' => 'Assignment / AGMT', 'code' => 'AGMT', 'type' => 'FORMATIVE', 'format' => 'OBE_ANALYSIS: row 5 question, row 6 max, student rows 7 onward'),
        'oaa' => array('label' => 'Other assessment (OA / OAA)', 'code' => 'OAA', 'type' => 'FORMATIVE', 'format' => 'OBE_ANALYSIS: row 5 question, row 6 max, student rows 7 onward'),
        'see' => array('label' => 'Summative assessment / SEE', 'code' => 'SEE', 'type' => 'SUMMATIVE', 'format' => 'CIE_QP_REPORT with CLO, Max Marks, and student rows'),
        'survey' => array('label' => 'Course-end survey', 'code' => 'SURVEY', 'type' => '', 'format' => 'Course End Survey (CES) sheet or Survey template'),
        'mapping' => array('label' => 'CO–PO / PSO mapping', 'code' => 'MAPPING', 'type' => '', 'format' => '22AIM43 mapping pack: CO-to-PO/PSO + question-to-CO; includes course-plan lab marks')
    );
}

function assessment_required_components()
{
    return array('ia1', 'ia2', 'assignment', 'oaa', 'see', 'survey', 'mapping');
}

function assessment_component_directory()
{
    // Keep student workbooks outside the web document root. .htaccess is not
    // honoured by PHP's built-in development server.
    $configured = getenv('SJEC_ASSESSMENT_STORAGE');
    $base = ($configured !== false && trim($configured) !== '')
        ? rtrim($configured, DIRECTORY_SEPARATOR)
        : rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'sjec-course-file-automation';
    return $base . DIRECTORY_SEPARATOR . 'staging';
}

function assessment_component_private_root()
{
    return dirname(assessment_component_directory());
}

function assessment_component_filename($storedName)
{
    if (!preg_match('/^[a-f0-9]{32}\.(?:xls|xlsx)$/', (string)$storedName)) throw new RuntimeException('The staged workbook reference is invalid.');
    return assessment_component_directory() . DIRECTORY_SEPARATOR . $storedName;
}

function assessment_parse_component($path, $slot)
{
    $definitions = assessment_component_definitions();
    if (!isset($definitions[$slot])) throw new RuntimeException('Unknown assessment component.');
    $definition = $definitions[$slot];
    if ($slot === 'survey') return AssessmentComponentWorkbook::parseSurvey($path);
    if ($slot === 'mapping') return AssessmentComponentWorkbook::parseMappings($path);
    return AssessmentComponentWorkbook::parseAssessment($path, $definition['code'], $definition['type']);
}

function assessment_parse_staged_component(array $file, $slot)
{
    $path = assessment_component_filename($file['stored_name']);
    if (!is_file($path) || !is_readable($path)) throw new RuntimeException('A saved ' . $slot . ' workbook is missing from private storage. Replace it before continuing.');
    $actualHash = hash_file('sha256', $path);
    if (!$actualHash || !hash_equals((string)$file['sha256'], $actualHash)) throw new RuntimeException('A saved ' . $slot . ' workbook failed its integrity check. Replace it before continuing.');
    return assessment_parse_component($path, $slot);
}

function assessment_merge_component_files(array $files, $requireQuestionMappings = false)
{
    $parts = array();
    foreach ($files as $slot => $file) {
        $parts[$slot] = assessment_parse_staged_component($file, $slot);
    }
    return AssessmentComponentWorkbook::combine($parts, $requireQuestionMappings);
}

function assessment_missing_components(array $files)
{
    $missing = array();
    $definitions = assessment_component_definitions();
    foreach (assessment_required_components() as $slot) if (!isset($files[$slot])) $missing[] = $definitions[$slot]['label'];
    return $missing;
}

function assessment_component_status(mysqli $db, $runId)
{
    $components = array();
    $query = $db->prepare('SELECT component_code, original_name, stored_name, file_size, uploaded_at, sha256 FROM assessment_run_files WHERE run_id = ? ORDER BY component_code');
    if (!$query) throw new RuntimeException('Could not load uploaded component status.');
    $runId = (int)$runId;
    $query->bind_param('i', $runId);
    if (!$query->execute()) throw new RuntimeException('Could not load uploaded component status.');
    $result = $query->get_result();
    $slots = array('IA1' => 'ia1', 'IA2' => 'ia2', 'AGMT' => 'assignment', 'OAA' => 'oaa', 'SEE' => 'see', 'SURVEY' => 'survey', 'MAPPING' => 'mapping');
    while ($row = $result->fetch_assoc()) {
        if (isset($slots[$row['component_code']])) $components[$slots[$row['component_code']]] = $row;
    }
    $query->close();
    return $components;
}

function assessment_run_is_complete(mysqli $db, $runId)
{
    $query = $db->prepare("SELECT status FROM assessment_run_state WHERE run_id = ?");
    if (!$query) return false;
    $runId = (int)$runId; $query->bind_param('i', $runId); $query->execute();
    $row = $query->get_result()->fetch_assoc(); $query->close();
    return $row && $row['status'] === 'complete';
}
