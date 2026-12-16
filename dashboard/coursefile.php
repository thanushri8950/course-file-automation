<?php
session_start();

require "../db.php";

if(!isset($_SESSION['userid'])) { header("Location:../login/index_login.php"); exit; }

if (isset($_GET['sid']))
{
  $sid = (int)$_GET['sid'];
  if (isset($_SESSION['usertype']) && $_SESSION['usertype'] === 'admin') {
    $query = $db->prepare("SELECT sid, subject_name FROM subjects WHERE sid = ?");
    $query->bind_param('i', $sid);
  } else {
    $query = $db->prepare("SELECT sid, subject_name FROM subjects WHERE sid = ? AND fid = ?");
    $userId = (int)$_SESSION['userid'];
    $query->bind_param('ii', $sid, $userId);
  }
  $query->execute();
  $course = $query->get_result()->fetch_assoc();
  $query->close();

  if (!$course) {
    header("Location:../dashboard/index.php");
    exit;
  }
  $_SESSION['sid'] = $sid;
  $_SESSION['subject_name'] = $course['subject_name'];
  header("Location:coursefile.php");
  exit;
}
if (empty($_SESSION['sid'])) { header("Location:../dashboard/index.php"); exit; }
$sid = (int)$_SESSION['sid'];
$courseTitle = isset($_SESSION['subject_name']) ? (string)$_SESSION['subject_name'] : 'Course workspace';
$data = ensure_course_status($db, $sid);
$statusItems = array(
  array('label' => 'Individual time table', 'field' => 'individual_time_table', 'icon' => 'IT'),
  array('label' => 'Class time table', 'field' => 'class_time_table', 'icon' => 'CT'),
  array('label' => 'Course plan', 'field' => 'course_plan', 'icon' => 'CP'),
  array('label' => 'Lesson plan', 'field' => 'lesson_plan', 'icon' => 'LP'),
  array('label' => 'Assignment', 'field' => 'assignment', 'icon' => 'AS'),
  array('label' => 'Mid question paper', 'field' => 'mid', 'icon' => 'MQ'),
  array('label' => 'Remedial classes', 'field' => 'remedial', 'icon' => 'RC'),
  array('label' => 'Tutorial', 'field' => 'tutorial', 'icon' => 'TU'),
  array('label' => 'Quiz', 'field' => 'quiz', 'icon' => 'QZ'),
  array('label' => 'Notes', 'field' => 'notes', 'icon' => 'NT'),
  array('label' => 'CO-PO attainment', 'field' => 'co_po', 'icon' => 'CO')
);
$completedCount = 0;
foreach ($statusItems as $item) {
  if (isset($data[$item['field']]) && $data[$item['field']] === 'Completed') $completedCount++;
}
include("../header/header.php");

?>

<!DOCTYPE html>
<html>
<head>
  <title>Course File</title>
<meta name="viewport" content="width=device-width, initial-scale=1">
<link rel="stylesheet" type="text/css" href="../css/bootstrap.min.css">
<style>
.sjc-coursefile-page {
  width: calc(100% - 270px) !important;
  max-width: none !important;
  margin: 0 0 0 270px;
  padding: 30px clamp(18px, 3vw, 42px) 48px;
}
body:has(#sidebar.active) .sjc-coursefile-page {
  width: 100% !important;
  margin-left: 0;
}
.sjec-assessment-launch {
  display: flex; align-items: center; justify-content: space-between; gap: 24px;
  margin: 0 0 20px; padding: 25px 28px;
  border: 1px solid #dce9e2; border-left: 5px solid #18865c; border-radius: 15px;
  background: linear-gradient(115deg, #eff9f3, #fff 72%);
  box-shadow: 0 8px 24px rgba(24,56,42,.06);
}
.sjec-assessment-launch__copy { min-width: 0; }
.sjec-assessment-launch__eyebrow { margin: 0 0 5px; color: #167950; font-size: 11px; font-weight: 800; letter-spacing: .12em; text-transform: uppercase; }
.sjec-assessment-launch h1 { margin: 0; color: #173d2d; font-size: clamp(23px,2.3vw,30px); font-weight: 750; }
.sjec-assessment-launch__subtitle { margin: 7px 0 0; color: #66756d; font-size: 14px; }
.sjec-assessment-launch__actions { display: flex; flex-wrap: wrap; align-items: center; gap: 10px; }
.sjec-assessment-launch__primary, .sjec-assessment-launch__secondary {
  display: inline-flex; align-items: center; justify-content: center; gap: 10px;
  padding: 11px 15px; border-radius: 9px; font-weight: 700; text-decoration: none !important; white-space: nowrap;
}
.sjec-assessment-launch__primary { color: #fff; background: #167950; }
.sjec-assessment-launch__primary:hover { color: #fff; background: #105f3e; }
.sjec-assessment-launch__secondary { color: #315347; border: 1px solid #cfdcd5; background: #fff; }
.sjec-assessment-launch__secondary:hover { color: #167950; border-color: #167950; }
.sjc-coursefile-status-card { overflow: hidden; border: 1px solid #e1e6ef; border-radius: 15px; background: #fff; box-shadow: 0 8px 26px rgba(23,27,89,.055); }
.sjc-coursefile-status-heading { display: flex; align-items: center; justify-content: space-between; gap: 18px; padding: 22px 26px; border-bottom: 1px solid #e9edf3; }
.sjc-coursefile-status-heading h2 { margin: 0; color: #171b59; font-size: 21px; font-weight: 750; }
.sjc-coursefile-status-heading p { margin: 5px 0 0; color: #6e7484; font-size: 14px; }
.sjc-coursefile-progress { display: flex; align-items: baseline; gap: 7px; padding: 9px 13px; border: 1px solid #dcebe3; border-radius: 999px; background: #f2faf5; color: #176b4b; white-space: nowrap; }
.sjc-coursefile-progress strong { font-size: 17px; }
.sjc-coursefile-progress span { font-size: 12px; font-weight: 650; }
.sjc-coursefile-table-wrap { width: 100%; overflow-x: auto; }
.sjc-coursefile-table { width: 100%; margin: 0; border-collapse: collapse; }
.sjc-coursefile-table th { padding: 13px 24px; color: #6e7484; background: #f8f9fc; font-size: 11px; font-weight: 800; letter-spacing: .08em; text-align: left; text-transform: uppercase; }
.sjc-coursefile-table th:last-child, .sjc-coursefile-table td:last-child { width: 210px; text-align: right; }
.sjc-coursefile-table td { padding: 13px 24px; border-top: 1px solid #edf0f5; color: #293044; font-size: 14px; text-align: left; }
.sjc-coursefile-table tbody tr:hover { background: #fafbfd; }
.sjc-coursefile-name { display: flex; align-items: center; gap: 12px; font-weight: 650; }
.sjc-coursefile-icon { display: grid; width: 32px; height: 32px; flex: 0 0 32px; place-items: center; border-radius: 9px; color: #315e9b; background: #edf3fb; font-size: 13px; font-weight: 800; }
.sjc-status-pill { display: inline-flex; align-items: center; justify-content: center; gap: 7px; min-width: 126px; padding: 6px 10px; border-radius: 999px; font-size: 12px; font-weight: 750; }
.sjc-status-pill__icon { display: inline-grid; width: 17px; height: 17px; place-items: center; border-radius: 50%; font-size: 11px; }
.sjc-status-pill--complete { color: #146b4b; background: #eaf7f0; }
.sjc-status-pill--complete .sjc-status-pill__icon { color: #fff; background: #20885f; }
.sjc-status-pill--attention { color: #8d5b08; background: #fff6e5; }
.sjc-status-pill--attention .sjc-status-pill__icon { color: #fff; background: #d69a2d; }
.sjc-status-pill--pending { color: #626c7c; background: #f0f2f6; }
.sjc-status-pill--pending .sjc-status-pill__icon { color: #626c7c; background: #dfe3ea; }
@media (max-width: 800px) {
  .sjc-coursefile-page { width: 100% !important; margin: 0; padding: 22px 14px 36px; }
  .sjec-assessment-launch { align-items: flex-start; flex-direction: column; padding: 21px; }
  .sjec-assessment-launch__actions { width: 100%; }
  .sjec-assessment-launch__primary, .sjec-assessment-launch__secondary { flex: 1; }
}
@media (max-width: 560px) {
  .sjc-coursefile-status-heading { align-items: flex-start; flex-direction: column; padding: 18px; }
  .sjc-coursefile-table, .sjc-coursefile-table tbody, .sjc-coursefile-table tr, .sjc-coursefile-table td { display: block; width: 100%; }
  .sjc-coursefile-table thead { display: none; }
  .sjc-coursefile-table tbody tr { padding: 9px 16px; border-top: 1px solid #edf0f5; }
  .sjc-coursefile-table td, .sjc-coursefile-table td:last-child { display: flex; align-items: center; justify-content: space-between; gap: 12px; width: 100%; padding: 7px 0; border: 0; text-align: right; }
  .sjc-coursefile-table td:first-child { justify-content: flex-start; text-align: left; }
  .sjc-coursefile-table td:last-child::before { content: "Status"; color: #6e7484; font-size: 11px; font-weight: 800; text-transform: uppercase; }
  .sjc-status-pill { min-width: 116px; }
}
</style>
</head>
<body>

<main class="sjc-coursefile-page">
  <section class="sjec-assessment-launch" aria-labelledby="assessment-launch-title">
    <div class="sjec-assessment-launch__copy">
      <p class="sjec-assessment-launch__eyebrow">Course workspace</p>
      <h1 id="assessment-launch-title"><?php echo htmlspecialchars($courseTitle, ENT_QUOTES, 'UTF-8'); ?></h1>
      <p class="sjec-assessment-launch__subtitle">Course file documents and assessment tools for your selected subject.</p>
    </div>
    <div class="sjec-assessment-launch__actions">
      <a class="sjec-assessment-launch__primary" href="../assessment/workflow.php">Open assessment workflow <span aria-hidden="true">→</span></a>
      <a class="sjec-assessment-launch__secondary" href="../assessment/index.php">Course documents</a>
    </div>
  </section>

  <section class="sjc-coursefile-status-card" aria-labelledby="coursefile-status-title">
    <div class="sjc-coursefile-status-heading">
      <div>
        <h2 id="coursefile-status-title">Course file checklist</h2>
        <p>Track the documents prepared for this course.</p>
      </div>
      <div class="sjc-coursefile-progress" aria-label="<?php echo $completedCount; ?> of <?php echo count($statusItems); ?> documents complete">
        <strong><?php echo $completedCount; ?>/<?php echo count($statusItems); ?></strong>
        <span>complete</span>
      </div>
    </div>
    <div class="sjc-coursefile-table-wrap">
      <table class="sjc-coursefile-table">
        <thead>
          <tr><th scope="col">Course file</th><th scope="col">Status</th></tr>
        </thead>
        <tbody>
          <?php foreach ($statusItems as $item):
            $statusValue = isset($data[$item['field']]) ? (string)$data[$item['field']] : '';
            if ($statusValue === 'Completed') {
              $statusClass = 'complete'; $statusLabel = 'Completed'; $statusIcon = '✓';
            } elseif (strncmp($statusValue, '_req_', 5) === 0) {
              $statusClass = 'attention'; $statusLabel = 'Needs attention'; $statusIcon = '!';
            } else {
              $statusClass = 'pending'; $statusLabel = 'Pending'; $statusIcon = '·';
            }
          ?>
          <tr>
            <td>
              <span class="sjc-coursefile-name">
                <span class="sjc-coursefile-icon" aria-hidden="true"><?php echo htmlspecialchars($item['icon'], ENT_QUOTES, 'UTF-8'); ?></span>
                <?php echo htmlspecialchars($item['label'], ENT_QUOTES, 'UTF-8'); ?>
              </span>
            </td>
            <td><span class="sjc-status-pill sjc-status-pill--<?php echo $statusClass; ?>"><span class="sjc-status-pill__icon" aria-hidden="true"><?php echo $statusIcon; ?></span><?php echo $statusLabel; ?></span></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </section>
</main>
   
</body>
</html> 
