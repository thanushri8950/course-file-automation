<?php

require_once __DIR__ . '/ComponentWorkbook.php';

function assessment_component_definitions()
{
    return array(
        'ia1' => array('label' => 'IA 1', 'code' => 'IA1', 'type' => 'FORMATIVE', 'format' => 'OBE_ANALYSIS'),
        'ia2' => array('label' => 'IA 2', 'code' => 'IA2', 'type' => 'FORMATIVE', 'format' => 'OBE_ANALYSIS'),
        'assignment' => array('label' => 'Assignment / AGMT', 'code' => 'AGMT', 'type' => 'FORMATIVE', 'format' => 'OBE_ANALYSIS'),
        'oaa' => array('label' => 'Other assessment (OA / OAA)', 'code' => 'OAA', 'type' => 'FORMATIVE', 'format' => 'OBE_ANALYSIS'),
        'see' => array('label' => 'Summative assessment / SEE', 'code' => 'SEE', 'type' => 'SUMMATIVE', 'format' => 'OBE_ANALYSIS'),
        'survey' => array('label' => 'Course-end survey', 'code' => 'SURVEY', 'type' => '', 'format' => 'Survey or Sheet1'),
        'mapping' => array('label' => 'CO–PO / PSO mapping', 'code' => 'MAPPING', 'type' => '', 'format' => 'Mapping matrix or Mappings sheet')
    );
}

function assessment_required_components()
{
    return array('ia1', 'ia2', 'assignment', 'oaa', 'see', 'survey', 'mapping');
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

function assessment_parse_staged_component(SupabaseClient $supabase, array $file, $slot)
{
    $bucket = !empty($file['storage_bucket']) ? (string)$file['storage_bucket'] : 'assessment-workbooks';
    $storagePath = isset($file['storage_path']) ? (string)$file['storage_path'] : '';
    if ($storagePath === '') {
        throw new RuntimeException('A saved ' . $slot . ' workbook is missing its Supabase Storage path. Replace it before continuing.');
    }

    $downloaded = $supabase->storageDownload($bucket, $storagePath);
    $actualHash = hash('sha256', $downloaded['body']);
    if (!$actualHash || !hash_equals((string)$file['sha256'], $actualHash)) {
        throw new RuntimeException('A saved ' . $slot . ' workbook failed its integrity check. Replace it before continuing.');
    }

    $ext = strtolower(pathinfo((string)$file['stored_name'], PATHINFO_EXTENSION));
    if (!in_array($ext, array('xls', 'xlsx'), true)) {
        $ext = 'xlsx';
    }
    $tempFile = tempnam(sys_get_temp_dir(), 'sjec-sb-wb-');
    if ($tempFile === false) {
        throw new RuntimeException('Could not allocate temporary buffer for workbook parsing.');
    }
    $tempWithExt = $tempFile . '.' . $ext;
    @unlink($tempFile);
    file_put_contents($tempWithExt, $downloaded['body']);
    try {
        return assessment_parse_component($tempWithExt, $slot);
    } finally {
        if (is_file($tempWithExt)) {
            @unlink($tempWithExt);
        }
    }
}

function assessment_merge_component_files(SupabaseClient $supabase, array $files)
{
    $parts = array();
    foreach ($files as $slot => $file) {
        $parts[$slot] = assessment_parse_staged_component($supabase, $file, $slot);
    }
    return AssessmentComponentWorkbook::combine($parts);
}

function assessment_missing_components(array $files)
{
    $missing = array();
    $definitions = assessment_component_definitions();
    foreach (assessment_required_components() as $slot) {
        if (!isset($files[$slot])) {
            $missing[] = $definitions[$slot]['label'];
        }
    }
    return $missing;
}

function assessment_component_status(SupabaseClient $supabase, $runId)
{
    $components = array();
    $runId = (int)$runId;
    $rows = $supabase->select('assessment_run_files', array(
        'select' => 'id,component_code,original_name,stored_name,storage_bucket,storage_path,file_size,uploaded_at,sha256',
        'run_id' => 'eq.' . $runId,
        'order' => 'component_code.asc',
    ));
    $slots = array('IA1' => 'ia1', 'IA2' => 'ia2', 'AGMT' => 'assignment', 'OAA' => 'oaa', 'SEE' => 'see', 'SURVEY' => 'survey', 'MAPPING' => 'mapping');
    foreach ($rows as $row) {
        if (isset($slots[$row['component_code']])) {
            $components[$slots[$row['component_code']]] = $row;
        }
    }
    return $components;
}

function assessment_run_is_complete(SupabaseClient $supabase, $runId)
{
    $runId = (int)$runId;
    $row = $supabase->selectOne('assessment_run_state', array(
        'select' => 'status',
        'run_id' => 'eq.' . $runId,
    ));
    return $row && $row['status'] === 'complete';
}
