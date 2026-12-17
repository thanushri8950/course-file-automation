<?php
require_once __DIR__ . '/../header/admin_header.php';

$userMessage = '';
$userMessageType = 'success';
$existingUsers = array();

if (isset($_POST['adduser'])) {
  $usertype = isset($_POST['usertype']) ? (string)$_POST['usertype'] : '';
  $username = trim(isset($_POST['username']) ? (string)$_POST['username'] : '');
  $name = trim(isset($_POST['name']) ? (string)$_POST['name'] : '');
  $email = strtolower(trim(isset($_POST['email']) ? (string)$_POST['email'] : ''));

  if (!in_array($usertype, array('faculty', 'admin'), true) || $username === '' || strlen($username) > 255 || $name === '' || strlen($name) > 255 || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 255) {
    $userMessage = 'Enter a valid role, username, name, and email address.';
    $userMessageType = 'danger';
  } else {
    try {
      $created = $supabase->adminCreateUser($usertype, $username, $name, $email, 'password');
      $createdName = isset($created['user']['username']) ? (string)$created['user']['username'] : $username;
      $userMessage = 'Account created in Supabase Auth for “' . $createdName . '”. Initial password is “password”.';
      $userMessageType = 'success';
    } catch (SupabaseApiException $exception) {
      $userMessage = $exception->getMessage();
      $userMessageType = 'danger';
    } catch (Throwable $exception) {
      error_log('Add User failed: ' . $exception->getMessage());
      $userMessage = 'database error';
      $userMessageType = 'danger';
    }
  }
}

try {
  $existingUsers = $supabase->select('users', array(
    'select' => 'userid,username,name,email,usertype,auth_user_id',
    'order' => 'userid.desc',
    'limit' => '25',
  ));
} catch (Throwable $exception) {
  error_log('Fetch users failed: ' . $exception->getMessage());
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
</div>
<?php if (count($existingUsers) > 0) { ?>
<div style="max-width:760px;margin:24px auto;background:#fff;color:#252a3a;padding:18px;border-radius:8px;box-shadow:0 4px 12px rgba(0,0,0,.15);">
  <h3 style="margin-top:0;color:#171b59;">Registered Users</h3>
  <table class="table table-striped" style="width:100%;margin-bottom:0;">
    <thead><tr><th>ID</th><th>Name</th><th>Username</th><th>Email</th><th>Role</th></tr></thead>
    <tbody>
    <?php foreach ($existingUsers as $u) { ?>
      <tr>
        <td><?php echo (int)$u['userid']; ?></td>
        <td><?php echo htmlspecialchars($u['name'], ENT_QUOTES, 'UTF-8'); ?></td>
        <td><?php echo htmlspecialchars($u['username'], ENT_QUOTES, 'UTF-8'); ?></td>
        <td><?php echo htmlspecialchars($u['email'], ENT_QUOTES, 'UTF-8'); ?></td>
        <td><?php echo htmlspecialchars($u['usertype'], ENT_QUOTES, 'UTF-8'); ?></td>
      </tr>
    <?php } ?>
    </tbody>
  </table>
</div>
<?php } ?>

</body>
</html>
