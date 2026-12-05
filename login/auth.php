<?php

session_start();

require("../db.php");

if (isset($_POST['login']))
{
	$username = isset($_POST['username']) ? trim($_POST['username']) : '';
	$password = isset($_POST['password']) ? (string)$_POST['password'] : '';
	$query = $db->prepare("SELECT userid, username, name, email, password, usertype FROM users WHERE username = ? LIMIT 1");
	if ($query) {
		$query->bind_param('s', $username);
		$query->execute();
		$result = $query->get_result();
		$row = $result ? $result->fetch_assoc() : null;
		$query->close();
	} else {
		$row = null;
	}

	// Existing sample accounts use plain-text passwords; keep them working while
	// comparing the submitted password without placing it in a SQL query.
	$passwordMatches = $row && (password_verify($password, (string)$row['password']) || hash_equals((string)$row['password'], $password));
	if ($passwordMatches && in_array($row['usertype'], array('faculty', 'admin'), true)) {
		session_regenerate_id(true);
		$_SESSION['userid'] = (int)$row['userid'];
		$_SESSION['username'] = $row['username'];
		$_SESSION['name'] = $row['name'];
		$_SESSION['email'] = $row['email'];
		$_SESSION['usertype'] = $row['usertype'];

		if ($row['usertype'] === 'admin') {
			$_SESSION['admin_name'] = $row['name'];
			$_SESSION['is_admin'] = true;
			header("Location:../admin/");
		} else {
			header("Location:../dashboard/");
		}
		exit;
	}
	header("Location:index_login.php?error=invalid_details");
	exit;
}

?>
