<?php
if (session_status() !== PHP_SESSION_ACTIVE) session_start();

if (!isset($_SESSION['userid']) || !isset($_SESSION['usertype']) || $_SESSION['usertype'] !== 'admin') {
    header("Location:../login/index_login.php");
    exit;
}

if (isset($_SESSION['is_admin'])) if ($_SESSION['is_admin']) $_SESSION['name'] = $_SESSION['admin_name'];
$name = isset($_SESSION['name']) ? $_SESSION['name'] : '';
$adminCurrentPage = basename(isset($_SERVER['PHP_SELF']) ? $_SERVER['PHP_SELF'] : '');
$adminHomeActive = $adminCurrentPage === 'index.php';
$adminLecturerActive = in_array($adminCurrentPage, array('editable.php', 'faculty.php'), true);

?>
		<script src="../js/jquery.min.js"></script>
		<link rel="stylesheet" href="https://stackpath.bootstrapcdn.com/font-awesome/4.7.0/css/font-awesome.min.css">
		<link rel="stylesheet" href="../header/sidebar.css">
		<link rel="stylesheet" href="../header/header.css">
		<link rel="stylesheet" href="../header/sjc-theme.css?v=20261206-final">
		<style type="text/css">
			.header
			{
				height: 60px;
				padding-left: 40px;
				background-color: rgb(52, 69, 180);
			}
			.header h2 .logo {
			  color: #fff;
			}

			.header h1 .logo span {
			  font-size: 14px;
			  color: #44bef1;
			  display: block;
			}
			.header .menu ul
			{
				margin: 0;
			}
			.menu_items li
			{
				padding-top: 25px;
			}
			.header .menu li
			{
				display: block;
				float: left;
			}
			.header .menu li>a
			{
				color: white;
				text-decoration: none;
				font-size: 20px;
			}
		</style>
		<div>

		    <div class="header">
			  	
			  	<div class="menu">
			  		<ul>
					<li><h2 style="margin: 0!important;padding: 0;"><span class="logo sjc-brand" role="img" aria-label="SJEC Course Files"><img class="sjc-brand__logo" src="../sjec_logo.gif" alt=""><span class="sjc-brand__text"><strong>SJEC</strong><small>Course Files</small></span></span></h2></li>
			  			<!-- <li style="color: white;font-size: 50px;font-weight: 100;">|</li> -->
			  			<!-- <div class="menu_items">
				  			<li style="margin-left: 50px;"><a href="../dashboard">Dashboard</a></li>
			  			</div> -->
			  			<li style="float: right;color: white; font-size: 20px;margin-right: 10px;padding: 15px;"><a href="../login/logout.php"><i class="fa fa-sign-out" aria-hidden="true"></i> Logout</a></li>

			  			<li style="float: right;color: white; font-size: 20px;margin-right: 10px;padding: 15px;"><i class="fa fa-user" aria-hidden="true"></i> &nbsp;<?php echo $name ?></li>
			  		</ul>
			  	</div>
		    	
		    </div>

			<div class="wrapper d-flex align-items-stretch">
				<nav id="sidebar">
					<div class="custom-menu">
						<button type="button" id="sidebarCollapse" class="btn btn-primary">
				          <i class="fa fa-bars"></i>
			          <span class="sjc-menu-label">Menu</span>
				        </button>
			        </div>
					<div class="p-4">
							<h1><span class="logo" role="img" aria-label="SJEC Course Files"><img src="../sjec_logo.gif" alt=""><span>SJEC<span>Course Files</span></span></span></h1>
		        <ul class="list-unstyled components mb-5">
		          <li class="<?php echo $adminHomeActive ? 'active' : ''; ?>"><a href="../admin/index.php"><span class="fa fa-home mr-3"></span> Home</a></li>
		          
		          <li class="<?php echo $adminLecturerActive ? 'active' : ''; ?>"><a href="../admin/editable.php">Edit Lecturer</a></li>
		          <li><a href="../admin/assign.php">Assign Lecturer</a></li>
		          <li><a href="../admin/verify.php">Review All</a></li>
		          <li><a href="../admin/adduser.php">Add User</a></li>
		          <li><a href="../assessment/admin.php">Course Assessment Sheet</a></li>
				  
		        </ul>

		      </div>
	    	</nav>
	    </div>
	</div>
    <div id="sjc-sidebar-backdrop" aria-hidden="true"></div>

    <script>
		const $sjcSidebar = $('#sidebar');
		const $sjcBody = $('body');
		const $sjcBackdrop = $('#sjc-sidebar-backdrop');
		const sjcIsNarrow = () => window.matchMedia('(max-width: 800px)').matches;
		const closeSjcSidebar = () => {
		  $sjcSidebar.addClass('active');
		  $sjcBody.removeClass('sjc-sidebar-open');
		};
		if (sjcIsNarrow()) closeSjcSidebar();
		else $sjcSidebar.removeClass('active');
    	var fullHeight = function() {

		$('.js-fullheight').css('height', $(window).height());
		$(window).resize(function(){
			$('.js-fullheight').css('height', $(window).height());
		});

	};
	fullHeight();

	$('#sidebarCollapse').on('click', function () {
      $sjcSidebar.toggleClass('active');
      $sjcBody.toggleClass('sjc-sidebar-open', sjcIsNarrow() && !$sjcSidebar.hasClass('active'));
  });
		$sjcBackdrop.on('click', closeSjcSidebar);
		$('#sidebar a').on('click', function () {
		  if (sjcIsNarrow()) closeSjcSidebar();
		});
    </script>
