<?php
session_start();
require_once __DIR__ . '/../db.php';

sb_require_auth('admin', '../login/index_login.php');

$courses = array();
try {
    $courses = $supabase->select('subjects', array(
        'select' => 'sid,academic_year,subject_name,year,semester,department,section,faculty_name,users!subjects_fid_fkey(name)',
        'order' => 'academic_year.desc,year.asc,semester.asc,section.asc,subject_name.asc',
    ));
} catch (Throwable $exception) {
    error_log('Assessment admin list failed: ' . $exception->getMessage());
}

function assessment_admin_h($value)
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

include('../header/admin_header.php');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Assessment Management</title>
    <link rel="stylesheet" href="../css/bootstrap.min.css">
    <style>
        .assessment-admin { width: min(calc(100% - 320px), 1320px); margin: 28px 24px 48px 294px; }
        @media (max-width: 800px) { .assessment-admin { width: auto; margin: 24px 14px 40px; } }
        .assessment-admin h2 { color: #283b68; margin-bottom: 10px; }
        .assessment-admin .table-wrap { overflow-x: auto; }
        .assessment-admin table { background: #fff; }
        .assessment-admin th { background: #eef2f7; }
    </style>
</head>
<body>
<main class="assessment-admin">
    <h2>Assessment management</h2>
    <div class="table-wrap">
        <table class="table table-striped table-bordered">
            <thead>
                <tr>
                    <th>Academic Year</th>
                    <th>Course</th>
                    <th>Year / Semester</th>
                    <th>Department</th>
                    <th>Section / Branch</th>
                    <th>Faculty</th>
                    <th>Action</th>
                </tr>
            </thead>
            <tbody>
                <?php if (count($courses) > 0) { ?>
                    <?php foreach ($courses as $course) {
                        $accName = isset($course['users']['name']) ? $course['users']['name'] : '';
                        $facName = trim((string)$course['faculty_name']) !== '' ? $course['faculty_name'] : $accName;
                    ?>
                        <tr>
                            <td data-label="Academic year"><?php echo assessment_admin_h($course['academic_year']); ?></td>
                            <td data-label="Course"><?php echo assessment_admin_h($course['subject_name']); ?></td>
                            <td data-label="Year / semester"><?php echo assessment_admin_h($course['year']); ?> / <?php echo assessment_admin_h($course['semester']); ?></td>
                            <td data-label="Department"><?php echo assessment_admin_h($course['department']); ?></td>
                            <td data-label="Section / branch"><?php echo assessment_admin_h($course['section']); ?></td>
                            <td data-label="Faculty"><?php echo assessment_admin_h($facName); ?></td>
                            <td data-label="Action"><a class="btn btn-primary btn-sm" href="index.php?sid=<?php echo (int)$course['sid']; ?>">Open assessment sheet</a></td>
                        </tr>
                    <?php } ?>
                <?php } else { ?>
                    <tr><td colspan="7" class="text-center">No courses have been assigned yet.</td></tr>
                <?php } ?>
            </tbody>
        </table>
    </div>
</main>
</body>
</html>
