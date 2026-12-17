<?php
/** Read-only check against Supabase REST/Postgres schema. */
function assessment_require_schema(SupabaseClient $supabase)
{
    try {
        $supabase->select('assessment_runs', array('select' => 'id', 'limit' => '1'));
        $supabase->select('assessment_run_state', array('select' => 'run_id', 'limit' => '1'));
        $supabase->select('assessment_files', array('select' => 'id', 'limit' => '1'));
    } catch (Throwable $exception) {
        throw new RuntimeException('Assessment tables are missing or inaccessible in Supabase: ' . $exception->getMessage());
    }
}
