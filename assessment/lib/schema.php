<?php
/** Read-only check. Schema installation is an explicit one-time CLI step. */
function assessment_require_schema(mysqli $db)
{
    $tables = array('assessment_runs','assessment_students','assessment_run_students','assessment_outcomes','assessment_items','assessment_marks','assessment_mappings','assessment_survey_ratings','assessment_survey_aggregates','assessment_results','assessment_run_files','assessment_run_state','assessment_files');
    $placeholders = implode(',', array_fill(0, count($tables), '?'));
    $query = $db->prepare('SELECT COUNT(*) AS table_count FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name IN (' . $placeholders . ')');
    if (!$query) throw new RuntimeException('Database setup is incomplete. Run php scripts/setup_assessment_schema.php once.');
    $types = str_repeat('s', count($tables));
    $arguments = array($types);
    foreach ($tables as $index => $table) $arguments[] = &$tables[$index];
    call_user_func_array(array($query, 'bind_param'), $arguments);
    if (!$query->execute()) { $query->close(); throw new RuntimeException('Database setup is incomplete. Run php scripts/setup_assessment_schema.php once.'); }
    $row = $query->get_result()->fetch_assoc();
    $query->close();
    if (!$row || (int)$row['table_count'] !== count($tables)) throw new RuntimeException('Database setup is incomplete. Run php scripts/setup_assessment_schema.php once.');
}
