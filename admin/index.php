<?php
session_start();
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../assessment/lib/schema.php';
if (!isset($_SESSION['userid']) || !isset($_SESSION['usertype']) || $_SESSION['usertype'] !== 'admin') {
    header('Location:../login/index_login.php');
    exit;
}
function admin_home_count(mysqli $db, $sql) {
    $query = $db->prepare($sql);
    if (!$query || !$query->execute()) return 0;
    $row = $query->get_result()->fetch_assoc();
    $query->close();
    return $row ? (int)$row['total'] : 0;
}
$userCount = admin_home_count($db, 'SELECT COUNT(*) AS total FROM users');
$courseCount = admin_home_count($db, 'SELECT COUNT(*) AS total FROM subjects');
$runCount = admin_home_count($db, "SELECT COUNT(*) AS total FROM assessment_run_state WHERE status = 'complete'");
include __DIR__ . '/../header/admin_header.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Admin Home | SJEC Course File</title>
    <link rel="stylesheet" href="../css/bootstrap.min.css">
    <style>
        .admin-home { width: calc(100% - 320px); max-width: 1320px; margin: 28px 24px 48px 294px; color: #252a3a; }
        .admin-home h1 { color: #171b59; margin: 0 0 6px; font-size: 30px; }
        .admin-home-intro { margin: 0 0 22px; color: #6e7484; }
        .admin-stats { display:grid; grid-template-columns:repeat(auto-fit,minmax(180px,1fr)); gap:16px; margin:20px 0; }
        .admin-stat,.admin-shortcut { padding:20px; border:1px solid #e5e8ef; border-radius:12px; background:#fff; box-shadow:0 5px 18px rgba(23,27,89,.05); }
        .admin-stat span { display:block; color:#6e7484; font-size:13px; }
        .admin-stat strong { display:block; margin-top:4px; color:#171b59; font-size:30px; }
        .admin-shortcuts { display:grid; grid-template-columns:repeat(auto-fit,minmax(220px,1fr)); gap:14px; }
        .admin-shortcut a { color:#3477bd; font-weight:700; }
        .admin-shortcut p { margin:8px 0 0; color:#6e7484; }
        @media(max-width:800px) { .admin-home { width:auto; margin:24px 14px 40px; } }
    </style>
</head>
<body>
<main class="admin-home">
    <h1>Admin dashboard</h1>
    <p class="admin-home-intro">Manage faculty, course assignments, and assessment runs.</p>
    <section class="admin-stats" aria-label="Project statistics">
        <article class="admin-stat"><span>Users</span><strong><?php echo $userCount; ?></strong></article>
        <article class="admin-stat"><span>Courses</span><strong><?php echo $courseCount; ?></strong></article>
        <article class="admin-stat"><span>Completed assessment runs</span><strong><?php echo $runCount; ?></strong></article>
    </section>
    <section class="admin-shortcuts" aria-label="Admin actions">
        <article class="admin-shortcut"><a href="adduser.php">Add User</a><p>Create a faculty login for the demo.</p></article>
        <article class="admin-shortcut"><a href="assign.php">Assign Lecturer</a><p>Assign a course code, academic year, and faculty member.</p></article>
        <article class="admin-shortcut"><a href="editable.php">Manage Courses</a><p>Review existing course assignments.</p></article>
        <article class="admin-shortcut"><a href="../assessment/admin.php">Course Assessments</a><p>Open a course assessment workspace.</p></article>
    </section>
</main>
</body>
</html>
