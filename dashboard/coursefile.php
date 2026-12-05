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
$email = isset($_SESSION['email']) ? $_SESSION['email'] : '';
$data = ensure_course_status($db, $sid);
include("../header/header.php");

?>

<!DOCTYPE html>
<html>
<head>
  <title>Course File</title>
<meta name="viewport" content="width=device-width, initial-scale=1">
<link rel="stylesheet" type="text/css" href="../css/bootstrap.min.css">
<style>
#sidebar
{
    padding-left: 10px;
}
#sidebar.active {
  margin-left: -270px;
}
ul
{
    list-style: none;
}
body {
  font-family: "Lato", sans-serif;
}

.sidenav {
  height: 100%;
  width: 230px;
  position: fixed;
  z-index: 1;
  top: 0;
  left: 0;
  background-color: #111;
  overflow-x: hidden;
  padding-top: 20px;
}

.sidenav a {
  padding: 6px 8px 6px 16px;
  height: 20px;
  text-decoration: none;
  font-size: 15px;
  color: #fff;
  display: block;
}

.sidenav a:hover {
  color: #f1f1f1;
  background-color: green; 
}

.main {
  margin-left: 230px; /* Same as the width of the sidenav */
  font-size: 15px; /* Increased text to enable scrolling */
  padding: 0px 10px;
}

@media screen and (max-height: 450px) {
  .sidenav {padding-top: 15px;}
  .sidenav a {font-size: 1px;}
}
th,td
{
   border: 1px solid black;
   text-align: center;
}
.account_options
{
  border: 1px solid black;
  text-align: center;
}
.account_options ul
{
  padding: 0;
  margin-top: 20px;
}
.account_options li
{
  margin-top: 10px;
}
</style>
</head>
<body>

<div class="container">
  <section class="sjec-assessment-launch" aria-labelledby="assessment-launch-title">
    <div class="sjec-assessment-launch__copy">
      <h1 id="assessment-launch-title">Assessment workspace</h1>
    </div>
    <div class="sjec-assessment-launch__actions">
      <a class="sjec-assessment-launch__primary" href="../assessment/workflow.php">Open assessment workflow <span aria-hidden="true">→</span></a>
      <a class="sjec-assessment-launch__secondary" href="../assessment/index.php">Course documents</a>
    </div>
  </section>
  <style>
    .sjec-assessment-launch{display:flex;align-items:center;justify-content:space-between;gap:24px;margin:28px 0 20px;padding:26px 30px;border:1px solid #d8e6df;border-left:5px solid #18865c;border-radius:14px;background:linear-gradient(115deg,#f1faf5,#fff 75%);box-shadow:0 8px 24px rgba(24,56,42,.06)}
    .sjec-assessment-launch__copy{max-width:650px}.sjec-assessment-launch h1{margin:7px 0 8px;color:#173d2d;font-size:25px;font-weight:750}
    .sjec-assessment-launch__actions{display:flex;flex-wrap:wrap;align-items:center;gap:12px}.sjec-assessment-launch__primary,.sjec-assessment-launch__secondary{display:inline-flex;align-items:center;justify-content:center;gap:12px;padding:12px 17px;border-radius:8px;font-weight:700;text-decoration:none!important;white-space:nowrap}.sjec-assessment-launch__primary{background:#167950;color:#fff}.sjec-assessment-launch__primary:hover{background:#105f3e;color:#fff}.sjec-assessment-launch__secondary{border:1px solid #cfdcd5;color:#315347;background:#fff}.sjec-assessment-launch__secondary:hover{border-color:#167950;color:#167950}
    @media(max-width:760px){.sjec-assessment-launch{align-items:flex-start;flex-direction:column;padding:21px}.sjec-assessment-launch__actions{width:100%}.sjec-assessment-launch__primary,.sjec-assessment-launch__secondary{flex:1}}
  </style>
  <div class="row">
    <div class="col-sm-12">
      <!-- <img src="download.png" style="margin-left: 350px; margin-top: 250px;"> -->
      <div class="container" style="margin-top: 20px;">
        <div class="row">
          <div class="col-sm-6">
            <table class="table table-striped" id="myTable" style="width: 500px;" align="center">
              <col width="100px"> 
              <col width="30px">
              <!-- <col width="80px"> -->
              <!-- <col width="20px"> -->
              <tr>
                <th><font size="4px">Course file</font></th>
                <th><font size="4px">Status</font></th>
              </tr>
                <tr>
                    
                    <td><font size="4px">Individual time table</font></td>
                    <td>
                      <?php if ($data['individual_time_table']=="Completed") echo "<img src='../icons/checked.svg'>";
                          else if(substr($data['individual_time_table'], 0, 5) == "_req_") echo "<img src='../icons/alert.svg'>"; ?>
                    </td>
                  </tr>
                <tr>
                  <!-- <img src="../icons/checked.svg"> -->
                    
                    <td><font size="4px">Class time table</font></td>
                    <td>
                      <?php if ($data['class_time_table']=="Completed") echo "<img src='../icons/checked.svg'>";
                          else if(substr($data['class_time_table'], 0, 5) == "_req_") echo "<img src='../icons/alert.svg'>"; ?>
                    </td>
                  </tr>
                  <tr>
                    
                    <td><font size="4px">Course Plan</font></td>
                    <td>
                      <?php if ($data['course_plan']=="Completed") echo "<img src='../icons/checked.svg'>";
                          else if(substr($data['course_plan'], 0, 5) == "_req_") echo "<img src='../icons/alert.svg'>"; ?>
                    </td>
                  </tr>
                  <tr>
                    
                    <td><font size="4px">Lesson Plan</font></td>
                    <td>
                      <?php if ($data['lesson_plan']=="Completed") echo "<img src='../icons/checked.svg'>";
                          else if(substr($data['lesson_plan'], 0, 5) == "_req_") echo "<img src='../icons/alert.svg'>"; ?>
                    </td>
                  </tr>
                  <tr>
                    
                    <td><font size="4px">Assignment</font></td>
                    <td>
                      <?php if ($data['assignment']=="Completed") echo "<img src='../icons/checked.svg'>";
                          else if(substr($data['assignment'], 0, 5) == "_req_") echo "<img src='../icons/alert.svg'>"; ?>
                    </td>
                  </tr>
                  <tr>
                    
                    <td><font size="4px">Mid Question paper</font></td>
                    <td>
                      <?php if ($data['mid']=="Completed") echo "<img src='../icons/checked.svg'>";
                          else if(substr($data['mid'], 0, 5) == "_req_") echo "<img src='../icons/alert.svg'>"; ?>
                    </td>
                  </tr>
                  <tr>
                    
                    <td><font size="4px">Remedial classes</font></td>
                    <td>
                      <?php if ($data['remedial']=="Completed") echo "<img src='../icons/checked.svg'>";
                          else if(substr($data['remedial'], 0, 5) == "_req_") echo "<img src='../icons/alert.svg'>"; ?>
                    </td>
                  </tr>
                  <tr>
                    
                    <td><font size="4px">Tutorial</font></td>
                    <td>
                      <?php if ($data['tutorial']=="Completed") echo "<img src='../icons/checked.svg'>";
                          else if(substr($data['tutorial'], 0, 5) == "_req_") echo "<img src='../icons/alert.svg'>"; ?>
                    </td>
                  </tr>
                  <tr>
                    
                    <td><font size="4px">Quiz</font></td>
                    <td>
                      <?php if ($data['quiz']=="Completed") echo "<img src='../icons/checked.svg'>";
                          else if(substr($data['quiz'], 0, 5) == "_req_") echo "<img src='../icons/alert.svg'>"; ?>
                    </td>
                  </tr>

                  <tr>
                    
                    <td><font size="4px">Notes</font></td>
                    <td>
                      <?php if ($data['notes']=="Completed") echo "<img src='../icons/checked.svg'>";
                          else if(substr($data['notes'], 0, 5) == "_req_") echo "<img src='../icons/alert.svg'>"; ?>
                    </td>
                  </tr> 
                  <tr>
                    
                    <td><font size="4px">CO-PO Attainment</font></td>
                    <td>
                      <?php if ($data['co_po']=="Completed") echo "<img src='../icons/checked.svg'>";
                          else if(substr($data['co_po'], 0, 5) == "_req_") echo "<img src='../icons/alert.svg'>"; ?>
                    </td>
                  </tr> 
                <!-- </tr> -->
              </table>
          </div>
          <div class="col-sm-6">
            <div class="account_options">
              <h3>Hi <?php echo $_SESSION['name'] ?></h3>
              <ul>
                <li><a href="../login/otp.php?email=<?php echo $email ?>">Change Password</a></li>
                <li><a href="../login/logout.php">Logout</a></li>
              </ul>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>
</div>
   
</body>
</html> 
