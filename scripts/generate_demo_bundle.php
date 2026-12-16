<?php
require_once __DIR__ . '/../assessment/lib/XlsxWorkbook.php';
require_once __DIR__ . '/../assessment/lib/ComponentWorkbook.php';
require_once __DIR__ . '/../assessment/lib/Calculator.php';

$output = dirname(__DIR__) . '/demo-data';
if (!is_dir($output) && !mkdir($output, 0755, true) && !is_dir($output)) {
    throw new RuntimeException('Could not create demo-data directory.');
}
$courseCode = '22DMO54';
$courseTitle = 'DEMO ONLY - Intro to Computing';
$usns = array('22DMO001', '22DMO002', '22DMO003', '22DMO004');
$components = array(
    'ia1' => array('IA1', 'FORMATIVE'),
    'ia2' => array('IA2', 'FORMATIVE'),
    'assignment' => array('AGMT', 'FORMATIVE'),
    'oaa' => array('OAA', 'FORMATIVE'),
    'see' => array('SEE', 'SUMMATIVE')
);
$markSets = array('CO1' => array(9, 8, 7, 6), 'CO2' => array(10, 8, 6, 4));
$parts = array();
foreach ($components as $slot => $definition) {
    $rows = array(
        array('Course Code: ' . $courseCode),
        array('Course Name: ' . $courseTitle . ' Department: ICBS'),
        array(), array(), array(), array(),
        array('USN', 'Q1-CO1', 'Q2-CO2'),
        array(),
        array('', 'CO1', 'CO2'),
        array('Maximum marks', 10, 10)
    );
    foreach ($usns as $index => $usn) {
        $rows[] = array($usn, $markSets['CO1'][$index], $markSets['CO2'][$index]);
    }
    $path = $output . '/' . $slot . '.xlsx';
    AssessmentXlsxWorkbook::writeToFile(array('OBE_ANALYSIS' => $rows), $path);
    $parts[$slot] = AssessmentComponentWorkbook::parseAssessment($path, $definition[0], $definition[1]);
}
$surveyRows = array(
    array('USN', 'CO', 'Rating', 'Course Code: ' . $courseCode),
    array('', '', '', 'Course Name: ' . $courseTitle . ' Department: ICBS')
);
$ratingSets = array('CO1' => array(5, 4, 4, 3), 'CO2' => array(4, 4, 3, 2));
foreach ($usns as $index => $usn) {
    foreach (array('CO1', 'CO2') as $co) $surveyRows[] = array($usn, $co, $ratingSets[$co][$index]);
}
$surveyPath = $output . '/survey.xlsx';
AssessmentXlsxWorkbook::writeToFile(array('Survey' => $surveyRows), $surveyPath);
$parts['survey'] = AssessmentComponentWorkbook::parseSurvey($surveyPath);

$mappingRows = array(
    array('CO', 'Outcome', 'Weight', 'Course Code: ' . $courseCode),
    array('', '', '', 'Course Name: ' . $courseTitle . ' Department: ICBS'),
    array('CO1', 'PO1', 3),
    array('CO1', 'PO2', 2),
    array('CO2', 'PO1', 2),
    array('CO2', 'PSO1', 3)
);
$mappingPath = $output . '/mapping.xlsx';
AssessmentXlsxWorkbook::writeToFile(array('Mappings' => $mappingRows), $mappingPath);
$parts['mapping'] = AssessmentComponentWorkbook::parseMappings($mappingPath);

$bundle = AssessmentComponentWorkbook::combine($parts);
$calculated = AssessmentAttainmentCalculator::calculate($bundle);
foreach (array('CO1', 'CO2') as $co) {
    foreach (array('formative', 'summative', 'direct', 'indirect') as $measure) {
        if (!isset($calculated['cos'][$co][$measure]) || $calculated['cos'][$co][$measure] === null) {
            throw new RuntimeException('The synthetic demo bundle did not produce ' . $measure . ' data for ' . $co . '.');
        }
    }
}
foreach ($calculated['program_outcomes'] as $code => $result) {
    if ($result['direct'] === null || $result['indirect'] === null) throw new RuntimeException('The synthetic demo bundle did not produce complete output for ' . $code . '.');
}
file_put_contents($output . '/DEMO_ONLY.txt', "Synthetic assessment bundle for product demonstration only.\nCourse: {$courseTitle}\nCourse code: {$courseCode}\nAll student IDs, marks, survey ratings, and attainment results are invented. Do not use for official academic reporting.\nUpload the five component workbooks plus survey.xlsx and mapping.xlsx through the assessment workflow.\n");
echo 'Created and validated seven synthetic workbooks in demo-data/. No real student data is included.' . PHP_EOL;
