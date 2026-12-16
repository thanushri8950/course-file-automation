<?php
include("../header/admin_header.php");
require "../db.php";

$userMessage = '';
$userMessageType = 'success';
$otpEmail = '';
if (isset($_POST['adduser'])) {
  $usertype = isset($_POST['usertype']) ? $_POST['usertype'] : '';
  $username = trim(isset($_POST['username']) ? $_POST['username'] : '');
  $name = trim(isset($_POST['name']) ? $_POST['name'] : '');
  $email = trim(isset($_POST['email']) ? $_POST['email'] : '');

  if (!in_array($usertype, array('faculty', 'admin'), true) || $username === '' || strlen($username) > 255 || $name === '' || strlen($name) > 255 || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 40) {
    $userMessage = 'Enter a valid role, username, name, and email address (maximum 40 characters).';
    $userMessageType = 'danger';
  } else {
    $duplicate = $db->prepare('SELECT username, email FROM users WHERE username = ? OR email = ? LIMIT 2');
    if (!$duplicate) {
      error_log('Add User duplicate check prepare failed: ' . $db->error);
      $userMessage = 'database error';
      $userMessageType = 'danger';
    } else {
      $duplicate->bind_param('ss', $username, $email);
      if (!$duplicate->execute()) {
        error_log('Add User duplicate check failed: ' . $duplicate->error);
        $userMessage = 'database error';
        $userMessageType = 'danger';
      } else {
        $rows = $duplicate->get_result();
        $takenUsername = false;
        $takenEmail = false;
        while ($existing = $rows->fetch_assoc()) {
          $takenUsername = $takenUsername || strcasecmp($existing['username'], $username) === 0;
          $takenEmail = $takenEmail || strcasecmp($existing['email'], $email) === 0;
        }
        if ($takenUsername || $takenEmail) {
          $userMessage = $takenUsername && $takenEmail ? 'username taken and email taken' : ($takenUsername ? 'username taken' : 'email taken');
          $userMessageType = 'danger';
        } else {
          $initialPassword = password_hash('password', PASSWORD_DEFAULT);
          $insert = $db->prepare("INSERT INTO users (username, name, password, usertype, email, otp, reset_time) VALUES (?, ?, ?, ?, ?, 0, 0)");
          if ($insert) {
            $insert->bind_param('sssss', $username, $name, $initialPassword, $usertype, $email);
            if ($insert->execute()) {
              $userMessage = 'Account created. The local demo password is “password”.';
              $otpEmail = $email;
            } elseif ((int)$db->errno === 1062) {
              $userMessage = 'username taken or email taken';
              $userMessageType = 'danger';
            } else {
              error_log('Add User insert failed: ' . $db->error);
              $userMessage = 'database error';
              $userMessageType = 'danger';
            }
            $insert->close();
          } else {
            error_log('Add User insert prepare failed: ' . $db->error);
            $userMessage = 'database error';
            $userMessageType = 'danger';
          }
        }
      }
      $duplicate->close();
    }
  }
}
?>

<!DOCTYPE html>
<html>
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<script src="https://ajax.googleapis.com/ajax/libs/jquery/3.4.1/jquery.min.js"></script>

<head>
<style>
  #sidebar
  {
      padding-left: 10px;
      margin-left: 0px;
  }
  #sidebar.active {
    margin-left: -280px;
  }
  ul
  {
      list-style: none;
  }
body {
  margin: 0;
  font-family: "Lato", sans-serif;

}
.sidebar {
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


body{
color: white;
font-size: 17px;
   font-family:sans-serif;
}
.contact{
max-width: 350px;
margin: auto;
border-radius: 5px;

background-color: rgba(0,0,0,0.6);
padding: 20px;
}
select{
width: 100%;
padding: 12px 20px;
margin: 8px 0;
display: inline-block;
border: 1px solid #ccc;
border-radius: 4px;
box-sizing: border-box;

}
input[type=submit]
{
width: 100%;
background-color: #ff4000;
color:white;
padding:14px 20px;
margin: 8px 0;
border: none;
border-radius: 4px;
cursor: pointer;
}
.usertype
{
  width: 100%;
  padding: 12px 20px;
  margin: 8px 0;
  display: none;
  border: 1px solid #ccc;
  border-radius: 4px;
  box-sizing: border-box;
}
.text
{
  width: 100%;
  padding: 12px 20px;
  margin: 8px 0;
  border: 1px solid #ccc;
  border-radius: 4px;
  box-sizing: border-box;
}
</style>
<body>

<h1 style="text-align: center;font-family:sans-serif;color: black">Add User</h1>
<div class="contact">
<?php if ($userMessage !== '') { ?><div class="alert alert-<?php echo htmlspecialchars($userMessageType, ENT_QUOTES, 'UTF-8'); ?>" role="alert"><?php echo htmlspecialchars($userMessage, ENT_QUOTES, 'UTF-8'); ?></div><?php } ?>
<form method="post" >
  Usertype : 
  <select name="usertype" id="select">
    <option value="faculty">Faculty</option>
    <option value="admin">Admin</option>
  </select>
<br>
Username :
<input type="text" class="text" name="username">
<br>
Name :
<input type="text" class="text" name="name">
<br>
Email :
<input type="text" class="text" name="email">
<br>

<input type="submit"  name="adduser" value="Submit">        
</form>
<?php if ($otpEmail !== '') { ?>
<script>
(function () {
  var request = new XMLHttpRequest();
  request.open('GET', '../PHPMailer/index.php?email=' + encodeURIComponent(<?php echo json_encode($otpEmail); ?>), true);
  request.send();
})();
</script>
<?php } ?>

</body>
</html>
