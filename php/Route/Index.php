<?php
namespace OSM\Route;

class Index extends \OSM\Tools\Route {
	function action(){
		$validuntil = $_SESSION['validuntil'] ?? 0;
		if (time() < $validuntil){
			//Dismiss on an announcement: remember it for this user, then reload the page so a
			//refresh does not post it again
			if (isset($_POST['dismissAnnouncement'])){
				\OSM\Tools\Announcements::dismiss($_POST['dismissAnnouncement'], $_SESSION['email'] ?? '');
				header('Location: /');
				die();
			}

			$this->css = \OSM\Tools\Announcements::CSS.'
				.columns {display:flex;justify-content:space-around;}
				.columns ul li {width:500px;}
				.welcome {padding-bottom:20px;}
				.historysize {padding:0 0 30px 0;}
				.historysize .warn {color:#b00;font-weight:bold;}
			';
			echo '<h2 class="welcome">Hello '.htmlentities($_SESSION['name'].' ('.$_SESSION['email'].')').'</h2>';

			echo \OSM\Tools\Announcements::html($_SESSION['email'] ?? '', $_SESSION['admin'] ?? false);

			//session expires while the page sits open, so bounce to login at that moment
			//rather than letting the user click stale links
			echo '<script>setTimeout(function(){window.location="/";},'.(($validuntil - time()) * 1000).');</script>';

			if ($_SESSION['admin'] ?? false){
				echo \OSM\Tools\FilterLogStats::html();
			}

			echo '<div class="columns">';

			$allTeachersGetBypass = \OSM\Tools\Config::get('allTeachersGetBypass');

			//user is authenticated
			//the user is at the home (show labs) screen
			if (\OSM\Tools\Config::get('enableLab')){
				echo '<div>';
				$labs = $this->labs();

				echo '<h3>Here are the labs you have access to:</h3>';
				echo '<ul class="list-group">';
				if ($_SESSION['admin']) {
					//show all devices
					foreach (array_keys($labs) as $lab) {
						echo '<li class="list-group-item"><a href="/?route=Monitor\\Lab&lab='.urlencode($lab).'">'.htmlentities($lab).'</a> - ('.count($labs[$lab]).' devices)</li>';
					}
				} else {
					//show just what they can access
					foreach ($this->myLabs() as $permission) {
						if (!isset($labs[$permission])){continue;}
						echo '<li class="list-group-item"><a href="/?route=Monitor\\Lab&lab='.urlencode($permission).'">'.htmlentities($permission).'</a> - ('.count($labs[$permission]).' devices)</li>';
						if ($allTeachersGetBypass) {$_SESSION['bypass'] = true;}
					}
				}
				echo '</ul>';
				echo '</div>';
			}
			if (\OSM\Tools\Config::get('enableOneRoster')){
				echo '<div>';
				echo '<h3>Here are the classes you have access to:</h3>';

				//students per class, counted in the database. Staff with the oneroster
				//permission see every class; a teacher only the classes they teach
				if ($_SESSION['oneroster'] ?? false){
					$counts = \OSM\Tools\DB::selectRaw('SELECT class, COUNT(*) AS students FROM tbl_oneroster WHERE role = "student" GROUP BY class');
					$teacherRows = \OSM\Tools\DB::selectRaw('SELECT class, email, name FROM tbl_oneroster WHERE role = "teacher"');
				} else {
					$teacherRows = \OSM\Tools\DB::selectRaw('SELECT class, email, name FROM tbl_oneroster WHERE role = "teacher" AND email = :email',[':email'=>$_SESSION['email']]);
					$counts = [];
					$myClasses = array_values(array_unique(array_column($teacherRows,'class')));
					if (!empty($myClasses)){
						$bindings = [];
						foreach($myClasses as $i => $className){$bindings[':class'.$i] = $className;}
						$counts = \OSM\Tools\DB::selectRaw('SELECT class, COUNT(*) AS students FROM tbl_oneroster WHERE role = "student" AND class IN ('.implode(',',array_keys($bindings)).') GROUP BY class', $bindings);
					}
				}
				$studentCounts = array_column($counts, 'students', 'class');
				$teachersByClass = [];
				foreach($teacherRows as $row){
					$teachersByClass[ $row['class'] ][ $row['email'] ] = $row['name'];
				}

				$teachers = [];
				foreach($studentCounts as $className => $studentCount){
					$studentCount = intval($studentCount);
					if ($studentCount == 0){continue;}

					$classTeachers = $teachersByClass[$className] ?? [];
					foreach($classTeachers as $email => $name){
						$teachers[$name][$className] = $studentCount;
					}

					//only staff with the oneroster permission see classes nobody teaches
					if (count($classTeachers) == 0 && ($_SESSION['oneroster'] ?? false)){
						$teachers[ '_MISSING_TEACHER_' ][$className] = $studentCount;
					}
				}


				ksort($teachers);
				foreach($teachers as $name => $classes){
					echo '<br /><h4>'.htmlentities($name).'</h4>';
					echo '<ul class="list-group">';
					ksort($classes);
					foreach($classes as $className => $count){
						echo '<li class="list-group-item"><a href="/?route=Monitor\\Oneroster&class='.urlencode($className).'">'.htmlentities($className).'</a> - ('.$count.' students)</li>';
						if ($allTeachersGetBypass) {$_SESSION['bypass'] = true;}
					}
					echo '</ul>';
				}

				echo '</div>';
			}
			if (\OSM\Tools\Config::get('enableGoogleClassroom')){
				echo '<div>';
				//sync courses
				$this->requireCurrentGoogle();
				$context = stream_context_create(['http' =>[
					'method'=>'GET',
					'header'=>'Authorization: Bearer '.$_SESSION['token']->access_token,
					'ignore_errors'=>true,
				]]);

				//links below are a reference for request and response
				//https://developers.google.com/classroom/reference/rest/v1/courses/list
				$courses = array();
				$url = 'https://classroom.googleapis.com/v1/courses?pageSize=100&courseStates=ACTIVE'.($_SESSION['admin'] ? '':'&teacherId=me');
				$data = file_get_contents($url, false, $context);
				if (isset($http_response_header[0]) && strpos($http_response_header[0],'401') !== false){
					$this->requireCurrentGoogle();
				}
				if (!empty($data)) {
					$data = json_decode($data,true);
					$courses = $data['courses'] ?? [];
					while (isset($data['nextPageToken']) && $data['nextPageToken'] != '') {
						$data = file_get_contents($url.'&pageToken='.urlencode($data['nextPageToken']), false, $context);
						if (!empty($data)) {
							$data = json_decode($data,true);
							if (!empty($data['courses'])) {
								$courses = array_merge($courses,$data['courses']);
							} else {
								break;
							}
						}
					}
					echo 'Here are your Google Classroom classes: <ul style="text-align:left;">';
					$_courses = [];
					foreach ($courses as $course) {
						$_courses[$course['id']]=$course['name'];
					}
					asort($_courses);
					//save names so we can use them when a user activates a lab
					$_SESSION['userLabNames'] = $_courses;
					foreach($_courses as $id=>$name){
						echo '<li><a href="/?route=Monitor\\Googleclassroom&class='.urlencode($id).'">'.htmlentities($name).'</a></li>';
						if ($allTeachersGetBypass) {$_SESSION['bypass'] = true;}
					}
					echo '</ul>';
				} else {
					echo '<p>Google Classroom access is required for your account to list courses. Please contact your administrator.</p>';
				}
				echo '</div>';
			}
			echo '<div>';
			echo '<h3>Admin Tools</h3>';
			echo '<ul class="list-group">';
			echo '<li class="list-group-item"><a href="/?route=Admin\Devicelastuser">Find Last User for Device</a></li>';
			if ($_SESSION['bypass']){
				echo '<li class="list-group-item"><a href="/?route=Admin\Bypass">Bypass</a></li>';
			}
			if ($_SESSION['admin']){
				echo '<li class="list-group-item"><a href="/?route=Admin\Announcements">Announcements</a></li>';
				echo '<li class="list-group-item"><a href="/?route=Admin\Investigations">Investigations</a></li>';
				echo '<li class="list-group-item"><a href="/?route=Admin\Clearcache">Clear User Cache</a></li>';
				echo '<li class="list-group-item"><a href="/?route=Admin\Config">Config Editor</a></li>';
				echo '<li class="list-group-item"><a href="/?route=Admin\Buildextension">Build Extension</a></li>';
				echo '<li class="list-group-item"><a href="/?route=Admin\Extensionversions">Extension Versions</a></li>';
				echo '<li class="list-group-item"><a href="/?route=Admin\Permissions">Permissions</a></li>';
				echo '<li class="list-group-item"><a href="/?route=Admin\Serverfilter">Server Filter Lists</a></li>';
				if (\OSM\Tools\Config::get('enableLab')) {
					echo '<li class="list-group-item"><a href="/?route=Admin\Syncdevices" >Sync Devices</a></li>';
				}
				if (\OSM\Tools\Config::get('enableOneRoster')) {
					echo '<li class="list-group-item"><a href="/?route=Admin\Synconeroster" >Sync One Roster</a></li>';
				}
				echo '<li class="list-group-item"><a href="/?route=Admin\Usagereport" >Usage Report</a></li>';
				echo '<li class="list-group-item"><a href="/?route=Admin\Userusagereport" >User Usage Report</a></li>';
				echo '<li class="list-group-item"><a href="/?route=Admin\Logviewer">View Log</a></li>';
				echo '<li class="list-group-item"><a href="/?route=Monitor\Filterlog">View Browsing History</a></li>';
				if (\OSM\Tools\Config::get('showNonEnterpriseDevices')){
					echo '<li class="list-group-item"><a href="/?non-enterprise-device">Non Enterprise Devices</a></li>';
				}
				echo '<li class="list-group-item"><a href="/?route=Admin\Showall">Show All</a></li>';
			}
			echo '</ul>';
			echo '</div>';
			echo '</div>';
		} else {
			//user needs to login, show them the login screen
			echo '<h1>Login</h1>';
			echo '<center><div id="myGoogleSignin"></div></center>';
			echo '<a href="'.\OSM\Tools\Google::getLoginLink().'"><img src="google_signin.png" alt="Google Signin" /></a><br />';
		}
	}
}


