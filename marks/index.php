<?php
session_start();
require("../db.php");
require("xlsx.php");
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT); // db.php turns this off; this page needs exceptions to detect failed saves
$db->set_charset("utf8mb4"); // store names/accents correctly in the utf8mb4 marks tables

if (!isset($_SESSION['userid'])) {
    header("Location:../login/index_login.php");
    exit;
}
$userId = (int)$_SESSION['userid'];
$userType = isset($_SESSION['usertype']) ? $_SESSION['usertype'] : '';

if ($userType === 'admin' && isset($_GET['sid'])) {
    $_SESSION['sid'] = (int)$_GET['sid'];
}
if (empty($_SESSION['sid'])) {
    header($userType === 'admin' ? "Location:../assessment/admin.php" : "Location:../dashboard/index.php");
    exit;
}
$sid = (int)$_SESSION['sid'];

// Faculty may only open their own courses; admins may open any.
if ($userType === 'admin') {
    $check = $db->prepare("SELECT sid, subject_name, academic_year, section FROM subjects WHERE sid = ?");
    $check->bind_param('i', $sid);
} else {
    $check = $db->prepare("SELECT sid, subject_name, academic_year, section FROM subjects WHERE sid = ? AND fid = ?");
    $check->bind_param('ii', $sid, $userId);
}
$check->execute();
$course = $check->get_result()->fetch_assoc();
$check->close();
if (!$course) {
    header("Location:../dashboard/index.php");
    exit;
}

function marks_h($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
function marks_num($v) { return rtrim(rtrim(number_format((float)$v, 2, '.', ''), '0'), '.'); }

// Create the marks tables on first use (same approach as assessment/index.php).
try {
    if ($db->multi_query(file_get_contents(__DIR__ . '/schema.sql'))) {
        do { if ($r = $db->store_result()) $r->free(); } while ($db->more_results() && $db->next_result());
    }
} catch (mysqli_sql_exception $e) {
    http_response_code(500);
    exit('Could not prepare the marks tables. Check that the database user can create tables.');
}

if (empty($_SESSION['marks_csrf'])) {
    $_SESSION['marks_csrf'] = bin2hex(random_bytes(32));
}

/** Load an assessment (must belong to this course) with its questions. */
function marks_load_assessment($db, $sid, $aid)
{
    $st = $db->prepare("SELECT id, name FROM marks_assessment WHERE id = ? AND sid = ?");
    $st->bind_param('ii', $aid, $sid);
    $st->execute();
    $a = $st->get_result()->fetch_assoc();
    $st->close();
    if (!$a) return null;
    $st = $db->prepare("SELECT id, q_no, max_marks, co_no FROM marks_question WHERE assessment_id = ? ORDER BY id");
    $st->bind_param('i', $aid);
    $st->execute();
    $a['questions'] = $st->get_result()->fetch_all(MYSQLI_ASSOC);
    $st->close();
    return $a;
}

function marks_students($db, $sid)
{
    $st = $db->prepare("SELECT id, usn, name FROM marks_student WHERE sid = ? ORDER BY usn");
    $st->bind_param('i', $sid);
    $st->execute();
    $rows = $st->get_result()->fetch_all(MYSQLI_ASSOC);
    $st->close();
    return $rows;
}

/** Marks as [student_id][question_id] => value. */
function marks_values($db, $aid)
{
    $st = $db->prepare("SELECT e.student_id, e.question_id, e.marks FROM marks_entry e JOIN marks_question q ON q.id = e.question_id WHERE q.assessment_id = ?");
    $st->bind_param('i', $aid);
    $st->execute();
    $out = array();
    foreach ($st->get_result() as $r) $out[$r['student_id']][$r['question_id']] = (float)$r['marks'];
    $st->close();
    return $out;
}

/** Rows for one assessment's Excel sheet. */
function marks_sheet_rows($course, $a, $students, $values)
{
    $qs = $a['questions'];
    $cos = array();
    foreach ($qs as $q) if ($q['co_no'] !== null) $cos[(int)$q['co_no']] = true;
    ksort($cos);

    $rows = array(
        array($course['subject_name'] . ' - ' . $a['name'], 'Academic year ' . $course['academic_year'], $course['section'] !== '' ? 'Section ' . $course['section'] : ''),
        array()
    );
    $head = array('USN', 'Name');
    $maxRow = array('', 'Max marks');
    $coRow = array('', 'CO');
    $total = 0;
    foreach ($qs as $q) {
        $head[] = $q['q_no'];
        $maxRow[] = (float)$q['max_marks'];
        $coRow[] = $q['co_no'] !== null ? 'CO' . $q['co_no'] : '';
        $total += (float)$q['max_marks'];
    }
    array_push($head, 'Total', 'Percentage');
    array_push($maxRow, $total, '');
    array_push($coRow, '', '');
    foreach (array_keys($cos) as $co) { $head[] = "CO$co total"; $maxRow[] = ''; $coRow[] = ''; }
    $rows[] = $head; $rows[] = $maxRow; $rows[] = $coRow;

    foreach ($students as $s) {
        $row = array($s['usn'], $s['name']);
        $sum = 0; $coSum = array();
        foreach ($qs as $q) {
            $v = isset($values[$s['id']][$q['id']]) ? $values[$s['id']][$q['id']] : null;
            $row[] = $v;
            if ($v !== null) {
                $sum += $v;
                if ($q['co_no'] !== null) $coSum[(int)$q['co_no']] = (isset($coSum[(int)$q['co_no']]) ? $coSum[(int)$q['co_no']] : 0) + $v;
            }
        }
        $row[] = $sum;
        $row[] = $total > 0 ? round($sum * 100 / $total, 2) : '';
        foreach (array_keys($cos) as $co) $row[] = isset($coSum[$co]) ? $coSum[$co] : 0;
        $rows[] = $row;
    }
    return $rows;
}

// ---- download ----
if (isset($_GET['download'])) {
    $students = marks_students($db, $sid);
    $sheets = array();
    if ($_GET['download'] === 'all') {
        $st = $db->prepare("SELECT id FROM marks_assessment WHERE sid = ? ORDER BY id");
        $st->bind_param('i', $sid);
        $st->execute();
        $ids = array_column($st->get_result()->fetch_all(MYSQLI_ASSOC), 'id');
        $st->close();
    } else {
        $ids = array((int)$_GET['download']);
    }
    foreach ($ids as $aid) {
        $a = marks_load_assessment($db, $sid, (int)$aid);
        if ($a) $sheets[$a['name']] = marks_sheet_rows($course, $a, $students, marks_values($db, $a['id']));
    }
    if (!$sheets) { http_response_code(404); exit('No marks found to download.'); }
    $file = xlsx_build($sheets);
    $label = preg_replace('/[^A-Za-z0-9._-]+/', '_', $course['subject_name'] . '_' . $course['academic_year'] . '_marks');
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="' . $label . '.xlsx"');
    header('Content-Length: ' . filesize($file));
    readfile($file);
    unlink($file);
    exit;
}

// ---- actions ----
$message = ''; $messageType = 'success';
$selected = isset($_GET['a']) ? (int)$_GET['a'] : 0;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['marks_csrf'], (string)$_POST['csrf_token'])) {
        $message = 'Your session expired. Please try again.'; $messageType = 'danger';
    } else {
        $action = isset($_POST['action']) ? $_POST['action'] : '';
        try {
            if ($action === 'add_students') {
                $added = 0;
                $st = $db->prepare("INSERT INTO marks_student (sid, usn, name) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE name = VALUES(name)");
                foreach (preg_split('/\R/', (string)$_POST['students']) as $line) {
                    $line = trim($line);
                    if ($line === '') continue;
                    $parts = preg_split('/\s*[,\t]\s*/', $line, 2);
                    $usn = strtoupper(trim($parts[0]));
                    $name = isset($parts[1]) ? trim($parts[1]) : '';
                    if ($usn === '' || strlen($usn) > 30) continue;
                    $st->bind_param('iss', $sid, $usn, $name);
                    $st->execute();
                    $added++;
                }
                $st->close();
                $message = "$added student(s) saved.";
            } elseif ($action === 'delete_student') {
                $st = $db->prepare("DELETE FROM marks_student WHERE id = ? AND sid = ?");
                $st->bind_param('ii', $_POST['student_id'], $sid);
                $st->execute(); $st->close();
                $message = 'Student removed.';
            } elseif ($action === 'create_assessment') {
                $name = trim((string)$_POST['name']);
                $questions = array();
                foreach (preg_split('/\R/', (string)$_POST['questions']) as $line) {
                    if (trim($line) === '') continue;
                    $p = array_map('trim', explode(',', $line));
                    if (count($p) < 2 || $p[0] === '' || !is_numeric($p[1]) || $p[1] < 0 || $p[1] > 1000) throw new RuntimeException("Bad question line: $line (use: Q1,5,CO1)");
                    $co = null;
                    if (isset($p[2]) && $p[2] !== '') {
                        if (!preg_match('/^(?:CO)?(\d{1,2})$/i', $p[2], $m)) throw new RuntimeException("Bad CO in line: $line");
                        $co = (int)$m[1];
                    }
                    $questions[] = array(substr($p[0], 0, 10), (float)$p[1], $co);
                }
                if ($name === '' || !$questions) throw new RuntimeException('Enter an assessment name and at least one question.');
                $db->begin_transaction();
                $st = $db->prepare("INSERT INTO marks_assessment (sid, name) VALUES (?, ?)");
                $st->bind_param('is', $sid, $name);
                $st->execute();
                $selected = $db->insert_id;
                $st->close();
                $st = $db->prepare("INSERT INTO marks_question (assessment_id, q_no, max_marks, co_no) VALUES (?, ?, ?, ?)");
                foreach ($questions as $q) {
                    $st->bind_param('isdi', $selected, $q[0], $q[1], $q[2]);
                    $st->execute();
                }
                $st->close();
                $db->commit();
                $message = 'Assessment created. Enter the marks below.';
            } elseif ($action === 'delete_assessment') {
                $st = $db->prepare("DELETE FROM marks_assessment WHERE id = ? AND sid = ?");
                $st->bind_param('ii', $_POST['assessment_id'], $sid);
                $st->execute(); $st->close();
                $selected = 0;
                $message = 'Assessment deleted.';
            } elseif ($action === 'save_marks') {
                $a = marks_load_assessment($db, $sid, (int)$_POST['assessment_id']);
                if (!$a) throw new RuntimeException('Assessment not found.');
                $selected = $a['id'];
                $maxByQ = array();
                foreach ($a['questions'] as $q) $maxByQ[$q['id']] = (float)$q['max_marks'];
                $valid = array();
                foreach (marks_students($db, $sid) as $s) $valid[$s['id']] = true;
                $set = $db->prepare("INSERT INTO marks_entry (student_id, question_id, marks) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE marks = VALUES(marks)");
                $del = $db->prepare("DELETE FROM marks_entry WHERE student_id = ? AND question_id = ?");
                $db->begin_transaction();
                $saved = 0;
                $input = isset($_POST['m']) && is_array($_POST['m']) ? $_POST['m'] : array();
                foreach ($input as $studentId => $byQ) {
                    if (!isset($valid[(int)$studentId]) || !is_array($byQ)) continue;
                    foreach ($byQ as $qid => $val) {
                        $studentId = (int)$studentId; $qid = (int)$qid;
                        if (!isset($maxByQ[$qid])) continue;
                        $val = trim((string)$val);
                        if ($val === '') { $del->bind_param('ii', $studentId, $qid); $del->execute(); continue; }
                        if (!is_numeric($val) || $val < 0 || $val > $maxByQ[$qid]) {
                            throw new RuntimeException("Marks must be between 0 and the question's maximum ({$maxByQ[$qid]}). Nothing was saved.");
                        }
                        $v = (float)$val;
                        $set->bind_param('iid', $studentId, $qid, $v);
                        $set->execute();
                        $saved++;
                    }
                }
                $db->commit();
                $message = "Marks saved ($saved entries).";
            }
        } catch (mysqli_sql_exception $e) { // must come first: it extends RuntimeException
            try { $db->rollback(); } catch (Throwable $t) {}
            $message = ($e->getCode() == 1062) ? 'An assessment with that name already exists.' : 'Could not save. Please try again.';
            $messageType = 'danger';
        } catch (RuntimeException $e) {
            try { $db->rollback(); } catch (Throwable $t) {}
            $message = $e->getMessage(); $messageType = 'danger';
        }
    }
}

$students = marks_students($db, $sid);
$st = $db->prepare("SELECT id, name FROM marks_assessment WHERE sid = ? ORDER BY id");
$st->bind_param('i', $sid);
$st->execute();
$assessments = $st->get_result()->fetch_all(MYSQLI_ASSOC);
$st->close();
if (!$selected && $assessments) $selected = (int)$assessments[0]['id'];
$current = $selected ? marks_load_assessment($db, $sid, $selected) : null;
$values = $current ? marks_values($db, $current['id']) : array();

include($userType === 'admin' ? "../header/admin_header.php" : "../header/header.php");
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Student Marks</title>
<link rel="stylesheet" href="../css/bootstrap.min.css">
<style>
 .marks-page { max-width: 1200px; margin: 28px auto; padding: 0 18px 40px; }
 .marks-card { background:#fff; border:1px solid #d9e0e8; border-radius:8px; box-shadow:0 4px 12px rgba(20,40,70,.08); margin-bottom:18px; padding:20px; }
 .marks-card h3 { color:#283b68; font-size:20px; margin:0 0 14px; }
 .marks-hint { color:#536273; }
 .marks-grid { overflow-x:auto; }
 .marks-grid input[type=text] { width:64px; text-align:right; }
 .marks-grid th, .marks-grid td { white-space:nowrap; }
</style>
</head>
<body>
<main class="marks-page">
 <h2>Student Marks <small><?php echo marks_h($course['subject_name'] . ' - ' . $course['academic_year'] . ($course['section'] !== '' ? ' - ' . $course['section'] : '')); ?></small></h2>
 <?php if ($message !== '') { ?><div class="alert alert-<?php echo marks_h($messageType); ?>" role="alert"><?php echo marks_h($message); ?></div><?php } ?>

 <section class="marks-card">
  <h3>1. Students</h3>
  <form method="post">
   <input type="hidden" name="csrf_token" value="<?php echo marks_h($_SESSION['marks_csrf']); ?>">
   <input type="hidden" name="action" value="add_students">
   <p class="marks-hint">One student per line: <code>USN, Name</code>. Re-adding a USN updates the name.</p>
   <textarea class="form-control" name="students" rows="4" placeholder="4SO23CS001, Asha Rao&#10;4SO23CS002, Ravi Kumar"></textarea>
   <button class="btn btn-primary" style="margin-top:10px" type="submit">Save students</button>
  </form>
  <?php if ($students) { ?>
   <p class="marks-hint" style="margin-top:12px"><?php echo count($students); ?> student(s):</p>
   <ul>
   <?php foreach ($students as $s) { ?>
    <li><?php echo marks_h($s['usn'] . ' - ' . $s['name']); ?>
     <form method="post" style="display:inline" onsubmit="return confirm('Remove this student and their marks?');">
      <input type="hidden" name="csrf_token" value="<?php echo marks_h($_SESSION['marks_csrf']); ?>">
      <input type="hidden" name="action" value="delete_student">
      <input type="hidden" name="student_id" value="<?php echo (int)$s['id']; ?>">
      <button class="btn btn-link btn-xs" type="submit">remove</button>
     </form></li>
   <?php } ?>
   </ul>
  <?php } ?>
 </section>

 <section class="marks-card">
  <h3>2. Create an assessment</h3>
  <form method="post">
   <input type="hidden" name="csrf_token" value="<?php echo marks_h($_SESSION['marks_csrf']); ?>">
   <input type="hidden" name="action" value="create_assessment">
   <input class="form-control" name="name" maxlength="100" placeholder="e.g. IA-1" required style="max-width:300px">
   <p class="marks-hint" style="margin-top:10px">One question per line: <code>Question, Max marks, CO</code> (CO is optional).</p>
   <textarea class="form-control" name="questions" rows="4" placeholder="Q1,5,CO1&#10;Q2,5,CO2&#10;Q3,10,CO3" required></textarea>
   <button class="btn btn-primary" style="margin-top:10px" type="submit">Create assessment</button>
  </form>
 </section>

 <section class="marks-card">
  <h3>3. Enter marks</h3>
  <?php if (!$assessments) { ?>
   <p class="marks-hint">Create an assessment first.</p>
  <?php } else { ?>
   <p>
   <?php foreach ($assessments as $a) { ?>
    <a class="btn btn-<?php echo $a['id'] == $selected ? 'primary' : 'default'; ?> btn-sm" href="index.php?a=<?php echo (int)$a['id']; ?>"><?php echo marks_h($a['name']); ?></a>
   <?php } ?>
   </p>
   <?php if ($current && !$students) { ?>
    <p class="marks-hint">Add students first.</p>
   <?php } elseif ($current) { ?>
    <form method="post">
     <input type="hidden" name="csrf_token" value="<?php echo marks_h($_SESSION['marks_csrf']); ?>">
     <input type="hidden" name="action" value="save_marks">
     <input type="hidden" name="assessment_id" value="<?php echo (int)$current['id']; ?>">
     <div class="marks-grid">
      <table class="table table-bordered table-condensed">
       <thead>
        <tr><th>USN</th><th>Name</th>
         <?php foreach ($current['questions'] as $q) { ?><th><?php echo marks_h($q['q_no']); ?><br><small>/<?php echo marks_h(marks_num($q['max_marks'])); ?><?php echo $q['co_no'] !== null ? ' CO' . (int)$q['co_no'] : ''; ?></small></th><?php } ?>
        </tr>
       </thead>
       <tbody>
        <?php foreach ($students as $s) { ?>
         <tr><td><?php echo marks_h($s['usn']); ?></td><td><?php echo marks_h($s['name']); ?></td>
          <?php foreach ($current['questions'] as $q) { $v = isset($values[$s['id']][$q['id']]) ? marks_num($values[$s['id']][$q['id']]) : ''; ?>
           <td><input type="text" inputmode="decimal" name="m[<?php echo (int)$s['id']; ?>][<?php echo (int)$q['id']; ?>]" value="<?php echo marks_h($v); ?>"></td>
          <?php } ?>
         </tr>
        <?php } ?>
       </tbody>
      </table>
     </div>
     <button class="btn btn-success" type="submit">Save marks</button>
     <a class="btn btn-default" href="index.php?download=<?php echo (int)$current['id']; ?>">Download <?php echo marks_h($current['name']); ?> (Excel)</a>
     <a class="btn btn-default" href="index.php?download=all">Download all assessments (Excel)</a>
    </form>
    <form method="post" style="margin-top:12px" onsubmit="return confirm('Delete this assessment and all its marks?');">
     <input type="hidden" name="csrf_token" value="<?php echo marks_h($_SESSION['marks_csrf']); ?>">
     <input type="hidden" name="action" value="delete_assessment">
     <input type="hidden" name="assessment_id" value="<?php echo (int)$current['id']; ?>">
     <button class="btn btn-link" type="submit">Delete this assessment</button>
    </form>
   <?php } ?>
  <?php } ?>
 </section>
</main>
</body>
</html>
