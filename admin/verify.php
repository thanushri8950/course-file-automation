<?php
session_start();
require "../db.php";

if (!isset($_SESSION['userid']) || !isset($_SESSION['usertype']) || $_SESSION['usertype'] !== 'admin') {
	header("Location:../login/index_login.php");
	exit;
}

ensure_all_course_statuses($db);
$selectedYear = isset($_GET['acyear']) ? trim((string)$_GET['acyear']) : '';
$res = null;

if ($selectedYear !== '') {
	$query = $db->prepare("SELECT u.name AS account_name, s.*, COALESCE(NULLIF(s.faculty_name, ''), u.name) AS faculty_display_name, ss.* FROM users u INNER JOIN subjects s ON s.fid = u.userid INNER JOIN status ss ON s.sid = ss.sid WHERE s.academic_year = ? ORDER BY s.section");
	$query->bind_param('s', $selectedYear);
	$query->execute();
	$res = $query->get_result();
	$query->close();
}

$ay = mysqli_query($db, "SELECT DISTINCT academic_year FROM subjects ORDER BY academic_year DESC");

function admin_review_h($value)
{
	return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function admin_review_status($value)
{
	if ($value === 'Completed') {
		return '<span class="sjc-review-complete" title="Completed" aria-label="Completed">&#10003;</span>';
	}
	return '<span class="sjc-review-pending" title="Pending" aria-label="Pending">&mdash;</span>';
}

include("../header/admin_header.php");
?>
<!DOCTYPE html>
<html lang="en">
<head>
	<meta charset="utf-8">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<title>Admin Review | SJEC Course Files</title>
</head>
<body>
<main class="sjc-admin-page sjc-review-page">
	<div class="sjc-admin-heading">
		<h1>Admin Review</h1>
		<p>Review course file completion for the selected academic year.</p>
	</div>

	<form method="get" action="verify.php" class="sjc-year-filter-card sjc-year-filter">
		<div class="sjc-year-filter__field">
			<label for="academic-year-select">Academic year</label>
			<select id="academic-year-select" name="acyear" required onchange="this.form.submit()">
				<option value="">Select academic year</option>
				<?php while ($yearRow = mysqli_fetch_assoc($ay)) { ?>
					<option value="<?php echo admin_review_h($yearRow['academic_year']); ?>" <?php echo $selectedYear === $yearRow['academic_year'] ? 'selected' : ''; ?>><?php echo admin_review_h($yearRow['academic_year']); ?></option>
				<?php } ?>
			</select>
		</div>
	</form>

	<?php if ($selectedYear === '') { ?>
		<p class="sjc-admin-empty">Select an academic year above to review its courses.</p>
	<?php } else { ?>
		<section class="sjc-admin-table-card sjc-review-card">
			<div class="sjc-admin-heading">
				<h2><?php echo admin_review_h($selectedYear); ?></h2>
				<p>Course file completion status</p>
			</div>
			<div class="sjc-admin-table-wrap">
				<table class="sjc-admin-table sjc-review-table">
					<thead><tr>
						<th>Year</th><th>Subject</th><th>Department</th><th>Section / Branch</th><th>Faculty name</th>
						<th>Individual timetable</th><th>Class timetable</th><th>Course plan</th><th>Lesson plan</th><th>Assignment</th>
						<th>Mid</th><th>Tutorial</th><th>Quiz</th><th>Remedial</th><th>CO-PO</th><th>Notes</th>
					</tr></thead>
					<tbody>
					<?php if ($res && mysqli_num_rows($res) > 0) { while ($row = mysqli_fetch_assoc($res)) { ?>
						<tr>
							<td data-label="Year"><?php echo (int)$row['year']; ?></td>
							<td data-label="Subject"><?php echo admin_review_h($row['subject_name']); ?></td>
							<td data-label="Department"><?php echo admin_review_h($row['department']); ?></td>
							<td data-label="Section / Branch"><?php echo admin_review_h($row['section']); ?></td>
							<td data-label="Faculty name"><?php echo admin_review_h($row['faculty_display_name']); ?></td>
							<td data-label="Individual timetable"><?php echo admin_review_status($row['individual_time_table']); ?></td>
							<td data-label="Class timetable"><?php echo admin_review_status($row['class_time_table']); ?></td>
							<td data-label="Course plan"><?php echo admin_review_status($row['course_plan']); ?></td>
							<td data-label="Lesson plan"><?php echo admin_review_status($row['lesson_plan']); ?></td>
							<td data-label="Assignment"><?php echo admin_review_status($row['assignment']); ?></td>
							<td data-label="Mid"><?php echo admin_review_status($row['mid']); ?></td>
							<td data-label="Tutorial"><?php echo admin_review_status($row['tutorial']); ?></td>
							<td data-label="Quiz"><?php echo admin_review_status($row['quiz']); ?></td>
							<td data-label="Remedial"><?php echo admin_review_status($row['remedial']); ?></td>
							<td data-label="CO-PO"><?php echo admin_review_status($row['co_po']); ?></td>
							<td data-label="Notes"><?php echo admin_review_status($row['notes']); ?></td>
						</tr>
					<?php } } else { ?>
						<tr><td colspan="16" class="sjc-review-no-results">No courses were found for this academic year.</td></tr>
					<?php } ?>
					</tbody>
				</table>
			</div>
		</section>
	<?php } ?>
</main>
</body>
</html>
