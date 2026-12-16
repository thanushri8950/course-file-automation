<?php
if (PHP_SAPI !== 'cli') { http_response_code(403); exit("Run this setup from the command line.\n"); }
require_once __DIR__ . '/../db.php';
$path = __DIR__ . '/../assessment/migration_workflow.sql';
$sql = file_get_contents($path);
if ($sql === false) { fwrite(STDERR, "Cannot read the assessment schema migration.\n"); exit(1); }
if (!$db->multi_query($sql)) { fwrite(STDERR, "Migration failed: " . $db->error . "\n"); exit(1); }
do {
    $result = $db->store_result();
    if ($result) $result->free();
} while ($db->more_results() && $db->next_result());
if ($db->errno) { fwrite(STDERR, "Migration failed: " . $db->error . "\n"); exit(1); }
echo "Assessment tables installed.\n";
