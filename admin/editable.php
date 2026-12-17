<?php
require_once __DIR__ . '/../header/admin_header.php';

$selectedYear = isset($_GET['acyear']) ? trim((string)$_GET['acyear']) : '';
$notice = isset($_GET['updated']) ? 'Faculty details updated for this subject.' : '';

if (isset($_GET['del_sid'])) {
  $sidToDelete = (int)$_GET['del_sid'];
  if ($sidToDelete > 0) {
    try {
      $supabase->delete('subjects', array('sid' => 'eq.' . $sidToDelete));
    } catch (Throwable $exception) {
      error_log('Delete course failed: ' . $exception->getMessage());
    }
  }
}

$ay = array();
$res = array();
try {
  $yearRows = $supabase->select('subjects', array('select' => 'academic_year', 'order' => 'academic_year.desc'));
  $seenYears = array();
  foreach ($yearRows as $yr) {
    if (!empty($yr['academic_year']) && !isset($seenYears[$yr['academic_year']])) {
      $seenYears[$yr['academic_year']] = true;
      $ay[] = $yr['academic_year'];
    }
  }
  if ($selectedYear !== '') {
    $res = $supabase->select('subjects', array(
      'select' => '*,users!subjects_fid_fkey(userid,name)',
      'academic_year' => 'eq.' . $selectedYear,
      'order' => 'section.asc',
    ));
  }
} catch (Throwable $exception) {
  error_log('Editable courses load failed: ' . $exception->getMessage());
}
?>

<!DOCTYPE html>
<html>
<head>
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
<style>
  #sidebar
  {
      padding-left: 10px;
      margin-left: 0px;
  }
  #sidebar.active {
    margin-left: -270px;
  }
  ul
  {
      list-style: none;
  }
body {
  margin: 0;
  font-family: "Helvetica Neue", Arial, sans-serif;
}

.sidebar {
  /*margin-top: -2%;*/
  margin-top: 0;
  padding: 0;
  width: 200px;
  background-color: #2c3e50;
  position: fixed;
  height: 100%;
  overflow: auto;
}

.sidebar a {
  display: block;
  color: white;
  padding: 16px;
  text-decoration: none;
}
 

.sidebar a.active {
  background-color: black;
  color: white;
}
.sidebar a.active2 {
  background-color: green;
  color: white;
}

.sidebar a:hover:not(.active) {
  background-color: #72587F;
  color: white;
}

div.content {
  margin-left: 200px;
  padding: 1px 16px;
  height: 1000px;
}

@media screen and (max-width: 700px) {
  .sidebar {
    width: 100%;
    height: auto;
    position: relative;
  }
  .sidebar a {float: left;}
  div.content {margin-left: 0;}
}

@media screen and (max-width: 400px) {
  .sidebar a {
    text-align: center;
    float: none;
  }
}
button
{
   /* #4CAF50 (or 0x4CAF50) named as Fruit Salad HEX triplet: 4C, AF and 50.rgb value is (76,175,80). */

/*position from left side*/
  width: 65px;
  padding-top: 6px;
  padding-bottom: 6px;
  font-size: 15px;
  padding-left: 7px;
  border-radius: 5px;
}
.btn{
  color: white;
  background-color: limegreen;
  border: none;
  outline: none;
}
.btn:hover{
background-color:  green;

}
.btn2{
  color: white;
  background-color:  #ff4000;
  border: none;
  outline: none;
}
.btn2:hover{
background-color: red;
}
input[name="get"]
{
  height: 40px;
  width: 80px;
}

/* Keep the admin home page centered and readable at narrow widths. */
.sjc-admin-page { width: calc(100% - 270px); max-width: 1050px; margin: 0 0 0 270px; padding: 34px clamp(14px, 3vw, 32px) 48px; }
.sjc-admin-page > .sjc-admin-heading { margin: 0 auto 22px; text-align: center; }
.sjc-admin-page > .sjc-year-filter-card { display: flex; width: min(100%, 520px); margin: 0 auto 24px; padding: 22px; justify-content: center; }
.sjc-year-filter__field { width: min(100%, 390px); }
.sjc-year-filter__field label { display: block; margin-bottom: 8px; text-align: center; }
.sjc-year-filter__field select { display: block; width: 100%; min-height: 48px; margin: 0; text-align: center; }
.sjc-admin-page > .sjc-admin-empty { width: min(100%, 760px); margin: 0 auto; text-align: center; }
.sjc-admin-table-card { width: 100%; margin: 0 auto; padding: clamp(16px, 2.2vw, 26px); }
.sjc-admin-table-card > .sjc-admin-heading { margin: 0 auto 20px; text-align: center; }
.sjc-admin-table { width: 100%; margin: 0; border-collapse: separate; border-spacing: 0; table-layout: auto; }
.sjc-admin-table th { padding: 13px 10px; color: #fff; background: #171b59; text-align: left; white-space: nowrap; }
.sjc-admin-table td { padding: 11px 10px; border-bottom: 1px solid #e5e8ef; vertical-align: middle; }
.sjc-admin-table tbody tr:nth-child(even) { background: #f8fafd; }
.sjc-admin-table .sjc-admin-actions { min-width: 224px; white-space: nowrap; }
.sjc-admin-table .sjc-admin-actions button { display: inline-flex; align-items: center; justify-content: center; width: auto; min-width: 64px; min-height: 36px; margin: 2px; padding: 7px 10px; border: 0; border-radius: 7px; color: #fff; font-size: 12px; }
.sjc-admin-table .sjc-admin-actions .btn { background: #3477bd; }
.sjc-admin-table .sjc-admin-actions .btn2 { background: #ba4451; }

@media (max-width: 1080px) {
  .sjc-admin-page { max-width: none; padding-right: 16px; padding-left: 16px; }
  .sjc-admin-page > .sjc-admin-table-card { max-width: 780px; }
  .sjc-admin-table, .sjc-admin-table tbody, .sjc-admin-table tr, .sjc-admin-table td { display: block; width: 100%; }
  .sjc-admin-table thead { display: none; }
  .sjc-admin-table tbody tr { margin: 0 0 14px; padding: 8px 14px; border: 1px solid #e5e8ef; border-radius: 12px; background: #fff !important; box-shadow: 0 4px 14px rgba(23,27,89,.06); }
  .sjc-admin-table td { display: grid; grid-template-columns: minmax(110px, 34%) minmax(0, 1fr); gap: 12px; padding: 9px 0; border: 0; overflow-wrap: anywhere; text-align: left; }
  .sjc-admin-table td::before { content: attr(data-label); color: #6e7484; font-size: 12px; font-weight: 700; }
  .sjc-admin-table td.sjc-admin-actions { display: flex; align-items: center; justify-content: center; flex-wrap: wrap; gap: 8px; min-width: 0; padding-top: 12px; border-top: 1px solid #e5e8ef; white-space: normal; }
  .sjc-admin-table td.sjc-admin-actions::before { flex: 0 0 100%; width: 100%; text-align: center; }
  .sjc-admin-table .sjc-admin-actions button { flex: 0 0 auto; }
}
@media (max-width: 480px) {
  .sjc-admin-page { padding: 24px 12px 36px; }
  .sjc-admin-page > .sjc-year-filter-card { padding: 17px; }
  .sjc-admin-table-card { padding: 13px; }
  .sjc-admin-table tbody tr { padding: 8px 11px; }
  .sjc-admin-table td { grid-template-columns: 96px minmax(0, 1fr); gap: 8px; }
  .sjc-admin-table .sjc-admin-actions button { min-width: 68px; }
}
@media (max-width: 800px) {
  .sjc-admin-page { width: 100%; margin: 0 auto; }
}

</style>
</head>
<body>


<main class="sjc-admin-page">
<div class="sjc-admin-heading">
  <h1>Course files</h1>
  <p>Choose an academic year to view and manage its course assignments.</p>
</div>
<form method="get" class="sjc-year-filter-card sjc-year-filter">
  <div class="sjc-year-filter__field">
  <label for="academic-year-select">Academic year</label>
  <select id="academic-year-select" name="acyear" required onchange="this.form.submit()">
    <option value="">Select academic year</option>
    <?php foreach ($ay as $ayValue) { ?>
      <option value="<?php echo htmlspecialchars($ayValue, ENT_QUOTES, 'UTF-8') ?>" <?php echo ($selectedYear === $ayValue) ? 'selected' : ''; ?>><?php echo htmlspecialchars($ayValue, ENT_QUOTES, 'UTF-8') ?></option>
    <?php } ?>
  </select>
  </div>
</form>
<?php if ($notice !== '') { ?><div class="alert alert-success"><?php echo htmlspecialchars($notice, ENT_QUOTES, 'UTF-8'); ?></div><?php } ?>
<?php if ($selectedYear === '') { ?>
  <p class="sjc-admin-empty">Select an academic year above to display its courses.</p>
<?php } else { ?>
<section class="sjc-admin-table-card">
  <div class="sjc-admin-heading"><h2><?php echo htmlspecialchars($selectedYear, ENT_QUOTES, 'UTF-8'); ?></h2><p>Course assignments for this academic year.</p></div>
  <div class="sjc-admin-table-wrap">
<table class="sjc-admin-table">

  <thead><tr>
    <th>Faculty</th>
    <th>Edit Faculty Details</th>
    <th>Subject</th>
    <th>Department</th>
    <th>Year</th>
    <th>Semester</th>
    <th>Section / Branch</th>
    <th colspan="3">Actions</th>
  </tr></thead>
  <tbody>

  <?php foreach ($res as $row) {
    $accountName = isset($row['users']['name']) ? $row['users']['name'] : '';
    $displayFacultyName = trim((string)$row['faculty_name']) !== '' ? $row['faculty_name'] : $accountName;
  ?>
  <tr>
    <td data-label="Faculty"><?php echo htmlspecialchars($displayFacultyName, ENT_QUOTES, 'UTF-8') ?></td>
    <td data-label="Faculty details"><a href="faculty.php?sid=<?php echo (int)$row['sid'] ?>&amp;acyear=<?php echo rawurlencode($selectedYear) ?>">Edit details</a></td>
    <td data-label="Subject"><?php echo htmlspecialchars($row['subject_name'], ENT_QUOTES, 'UTF-8') ?></td>
    <td data-label="Department"><?php echo htmlspecialchars($row['department'], ENT_QUOTES, 'UTF-8') ?></td>
    <td data-label="Year"><?php echo (int)$row['year'] ?></td>
    <td data-label="Semester"><?php echo (int)$row['semester'] ?></td>
    <td data-label="Section / Branch"><?php echo htmlspecialchars($row['section'], ENT_QUOTES, 'UTF-8') ?></td>
    <td colspan="3" data-label="Actions" class="sjc-admin-actions">
      <button type="button" onclick="window.location.href = '../dashboard/coursefile.php?sid=<?php echo (int)$row['sid'] ?>'" class="btn">View</button>
      <button type="button" onclick="window.location.href = 'table.php?sid=<?php echo (int)$row['sid'] ?>'" class="btn">Review</button>
      <button type="button" onclick="window.location.href = 'editable.php?del_sid=<?php echo (int)$row['sid'] ?>&amp;acyear=<?php echo rawurlencode($selectedYear) ?>&amp;get=Show'" class="btn2">Delete</button>
    </td>
  </tr>
  <?php } ?>
  </tbody>
</table>
  </div>
</section>
<?php } ?>
</main>

</body>
</html>
