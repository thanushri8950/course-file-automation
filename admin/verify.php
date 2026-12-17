<?php
session_start();
require_once __DIR__ . '/../db.php';

sb_require_auth('admin', '../login/index_login.php');

ensure_all_course_statuses($supabase);
$selectedYear = isset($_GET['acyear']) ? trim((string)$_GET['acyear']) : '';
$res = array();
$ay = array();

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
			'select' => '*,users!subjects_fid_fkey(name),status(*)',
			'academic_year' => 'eq.' . $selectedYear,
			'order' => 'section.asc',
		));
	}
} catch (Throwable $exception) {
	error_log('Admin verify load failed: ' . $exception->getMessage());
}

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
				<?php foreach ($ay as $ayValue) { ?>
					<option value="<?php echo admin_review_h($ayValue); ?>" <?php echo $selectedYear === $ayValue ? 'selected' : ''; ?>><?php echo admin_review_h($ayValue); ?></option>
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
					<?php if (count($res) > 0) { foreach ($res as $row) {
						$accountName = isset($row['users']['name']) ? $row['users']['name'] : '';
						$facultyDisplayName = trim((string)$row['faculty_name']) !== '' ? $row['faculty_name'] : $accountName;
						$st = isset($row['status']) && is_array($row['status']) ? $row['status'] : array();
					?>
						<tr>
							<td data-label="Year"><?php echo (int)$row['year']; ?></td>
							<td data-label="Subject"><?php echo admin_review_h($row['subject_name']); ?></td>
							<td data-label="Department"><?php echo admin_review_h($row['department']); ?></td>
							<td data-label="Section / Branch"><?php echo admin_review_h($row['section']); ?></td>
							<td data-label="Faculty name"><?php echo admin_review_h($facultyDisplayName); ?></td>
							<td data-label="Individual timetable"><?php echo admin_review_status(isset($st['individual_time_table']) ? $st['individual_time_table'] : ''); ?></td>
							<td data-label="Class timetable"><?php echo admin_review_status(isset($st['class_time_table']) ? $st['class_time_table'] : ''); ?></td>
							<td data-label="Course plan"><?php echo admin_review_status(isset($st['course_plan']) ? $st['course_plan'] : ''); ?></td>
							<td data-label="Lesson plan"><?php echo admin_review_status(isset($st['lesson_plan']) ? $st['lesson_plan'] : ''); ?></td>
							<td data-label="Assignment"><?php echo admin_review_status(isset($st['assignment']) ? $st['assignment'] : ''); ?></td>
							<td data-label="Mid"><?php echo admin_review_status(isset($st['mid']) ? $st['mid'] : ''); ?></td>
							<td data-label="Tutorial"><?php echo admin_review_status(isset($st['tutorial']) ? $st['tutorial'] : ''); ?></td>
							<td data-label="Quiz"><?php echo admin_review_status(isset($st['quiz']) ? $st['quiz'] : ''); ?></td>
							<td data-label="Remedial"><?php echo admin_review_status(isset($st['remedial']) ? $st['remedial'] : ''); ?></td>
							<td data-label="CO-PO"><?php echo admin_review_status(isset($st['co_po']) ? $st['co_po'] : ''); ?></td>
							<td data-label="Notes"><?php echo admin_review_status(isset($st['notes']) ? $st['notes'] : ''); ?></td>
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
