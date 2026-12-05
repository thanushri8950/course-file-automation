<?php

function ensure_assessment_workflow_schema(mysqli $db)
{
    static $ready = false;
    if ($ready) return;
    $path = dirname(__DIR__) . '/migration_workflow.sql';
    $sql = file_get_contents($path);
    if ($sql === false || !$db->multi_query($sql)) {
        error_log('Assessment workflow schema setup failed: ' . $db->error);
        throw new RuntimeException('Assessment storage could not be initialized. Check the database and migration file.');
    }
    do {
        $result = $db->store_result();
        if ($result) $result->free();
    } while ($db->more_results() && $db->next_result());
    if ($db->errno) {
        error_log('Assessment workflow schema setup failed: ' . $db->error);
        throw new RuntimeException('Assessment storage could not be initialized. Check the database migration.');
    }
    $ready = true;
}
