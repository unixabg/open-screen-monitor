<?php
namespace OSM\Tools;

class Route {
	public $js = '';
	public $css = '';
	public $title = 'Open Screen Monitor';
	public $leftHeader = '';
	public $renderRaw = false;
	//the top right box (version, schema, Home, Logout, picture); off for pages students see
	public $showHeaderLinks = true;

	public function getRoutePath(){
		$path = get_class($this);
		$path = substr($path, strlen('OSM\\Route\\'));
		$path = '/?route='.$path;
		return $path;
	}

	public function urlRoot(){
		$https = ($_SERVER['HTTPS'] ?? '') != '';
		return ($https ? 'https' : 'http').'://'.$_SERVER['HTTP_HOST'].'/';
	}

	public function requireLogin($redirect = true){
                $validuntil = $_SESSION['validuntil'] ?? 0;
                if ($validuntil < time()){
			if ($redirect){
				//remember where they were headed so login can return them there
				$_SESSION['loginredirect'] = $this->getRoutePath();
				header('Location: '.$this->urlRoot());
				die();
			} else {
	                        http_response_code(403);
	                        die('Authentication Required');
			}
                }
	}

	public function requireCurrentGoogle(){
		if (!isset($_SESSION['token']) || !\OSM\Tools\Google::checkToken($_SESSION['token'])) {
			$_SESSION['loginredirect'] = $this->getRoutePath();
			header('Location: '.\OSM\Tools\Google::getLoginLink());
			die();
		}
	}

	public function isAdmin(){
		return ($_SESSION['admin'] ?? false);
	}

	//log a refused request to tbl_log (type "access.denied", target = route name) and stop
	//search the Log Viewer for type access.denied to see who tried what
	public function denyAccess($message = 'Permission Denied', $details = ''){
		$route = substr(get_class($this), strlen('OSM\\Route\\'));
		\OSM\Tools\Log::add('access.denied', $route, $details);
		die($message);
	}

	public function requireAdmin(){
		$this->requireLogin();
		if (!$this->isAdmin()){
			$this->denyAccess();
		}
	}

	public function redirect($route,$raw = false){
		if (!$raw){
			$route = '/index.php'.($route == '' ? '' : '?route='.$route);
		}
		header('Location: '.$route);
		die();
	}

	public function sendAndClose($data){
		//close all output buffers just in case
		while(ob_get_level() > 0){ob_end_flush();}

		//this tells php to keep going after the client disconnects
		ignore_user_abort(true);
		//the client shouldn't disconnect untless it is told to and it knows it has all the data
		header("Connection: close");
		header("Content-Length: ".strlen($data));
		echo $data;

		//The work after this (logging, a screenscrape trigger waiting up to
		//screenscrapeTriggerWait seconds for screenshots) must not hold up the device.
		//Release the PHP session: index.php starts one for every request and holds its lock
		//until the request ends, and the extension's requests share one session cookie, so
		//its next upload (carrying the screenshot a trigger is waiting for) would queue
		//behind this request. Extension routes do not use $_SESSION.
		if (session_status() == PHP_SESSION_ACTIVE){session_write_close();}
		//and hand the response to the client now rather than when the script ends
		flush();
		if (function_exists('fastcgi_finish_request')){fastcgi_finish_request();}
	}

	public function render(){
		//skip this function (ie: extension & api)
		if ($this->renderRaw){
			$this->action();
			die();
		}

		//get the html here so if a redirect needs to happen we haven't already sent anything.
		//We also are doing it via output buffering so we can use echo in the action and not keep a running variable;
		ob_start();
		$this->action();
		$html = ob_get_clean();

		echo '<html>';
		echo '<head>';
			echo '<script src="https://ajax.googleapis.com/ajax/libs/jquery/3.7.1/jquery.min.js"></script>';

			//bootstrap (depends on jquery);
			echo '<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" integrity="sha384-T3c6CoIi6uLrA9TneNEoa7RxnatzjcDSCmG1MXxSR1GAsXEV/Dwwykc2MPK8M2HN" crossorigin="anonymous">';
			echo '<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.min.js" integrity="sha384-BBtl+eGJRgqQAUMxJ7pMwbEyER4l1g+O15P+16Ep7Q9Q+zqX6gSbd85u4mG4QzX+" crossorigin="anonymous"></script>';

			//fontawesome
			//echo '<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@fortawesome/fontawesome-free@6.4.2/css/fontawesome.min.css" integrity="sha384-BY+fdrpOd3gfeRvTSMT+VUZmA728cfF9Z2G42xpaRkUGu2i3DyzpTURDo5A6CaLK" crossorigin="anonymous">';

			//google fonts
			//echo '<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:opsz,wght,FILL,GRAD@24,400,0,0" />';
			echo '<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined" />';

			//google charts
			echo '<script type="text/javascript" src="https://www.gstatic.com/charts/loader.js"></script>';

			echo '<style>';
			echo '* {margin:0;padding:0;}';
			echo 'html, body {height: 100%;}';
			echo 'html, body, div, h1 {margin: 0;padding: 0;border: 0 none;}';

			echo '.header {display:flex;flex-direction:row;justify-content: space-between;}';

			//table format
			echo 'table {border-collapse: collapse;border-spacing: 0;border: 1px solid #ddd;}';
			echo 'th, td {text-align: left;border: 1px solid #ddd;padding: 16px;}';
			echo 'tr:nth-child(even) {background-color: #f2f2f2;}';

			echo $this->css;
			echo '</style>';

			echo '<script>'.$this->js.'</script>';
			echo '<title>'.$this->title.'</title>';
		echo '</head>';
		echo '<body>';
			echo '<div class="header">';
				echo '<div class="leftHeader">'.$this->leftHeader.'</div>';
				echo '<h1 style="text-align:center;">'.htmlentities($this->title).'</h1>';
				if ($this->showHeaderLinks){
				echo '<div style="display:flex; float:right; padding-top:5px; padding-right:10px;"><div>';
					$appliedSchema = intval(\OSM\Tools\DB::select('tbl_config',['where'=>'name = :name','bindings'=>[':name'=>'dbSchemaVersion']])[0]['value'] ?? 0);
					$requiredSchema = \OSM\Route\Admin\Upgrade::DB_SCHEMA_VERSION;
					echo 'Version '.Config::get('version').' | Schema v'.$appliedSchema;
					if ($appliedSchema < $requiredSchema){
						echo ' <a href="/?route=Admin\\Upgrade" style="color:red;font-weight:bold;">(update required)</a>';
					}
					echo '<br /><a href="/">Home</a> ';
					if (isset($_SESSION['token'])){
						echo '| <a href="/?logout">Logout</a>';
					}
					echo '</div>';
					if ($email = ($_SESSION['email'] ?? '')){
						if ($picture = TempDB::get('googlePicture/'.bin2hex($email))){
							echo '<img style="padding-left:5px;max-height:50px;" src="data:img/jpeg;base64,'.base64_encode($picture).'" />';
						}
					}
				echo '</div>';
				} else {
					//keeps the title centered
					echo '<div></div>';
				}
			echo '</div>';
			echo '<div class="content">';
			echo $html;
			echo '</div>';
		echo '</body>';
		echo '</html>';
	}

	public function myLabs(){
		$labs = [];
		if ($email = ($_SESSION['email'] ?? false)){
			$rows = \OSM\Tools\DB::select('tbl_lab_permission',['fields'=>['username'=>$email]]);
			foreach($rows as $row){
				$labs[] = $row['groupid'];
			}
		}
		return $labs;
	}

	public function labs(){
		return $this->deviceParse('labs');
	}

	public function deviceNames(){
		return $this->deviceParse('deviceNames');
	}

	public function niceName($deviceid){
		$rows = \OSM\Tools\DB::select('tbl_lab_device',['where'=>'deviceid = :deviceid','bindings'=>[':deviceid'=>$deviceid]]);
		foreach($rows as $row){
			$niceName = [];
			foreach($row as $i => $value) {
				if (in_array($i,['deviceid','path','lastSynced'])){continue;}
				if ($value == ''){continue;}
				$niceName[] = $value;
			}
			$result = implode(' - ',$niceName);
			if ($result == ''){return $row['deviceid'];}
			return $result.' - '.substr($row['deviceid'],0,8);
		}
		return '';
	}

	private function deviceParse($mode){
		$toReturn = [];
		$rows = \OSM\Tools\DB::select('tbl_lab_device',['order'=>'path']);
		foreach($rows as $row){
			$niceName = [];
			foreach($row as $i => $value) {
				if (in_array($i,['deviceid','path','lastSynced'])){continue;}
				if ($value == ''){continue;}
				$niceName[] = $value;
			}
			$row['niceName'] = implode(' - ',$niceName);
			if ($row['niceName'] == ''){
				$row['niceName'] = $row['deviceid'];
			} else {
				$row['niceName'] .= ' - '.substr($row['deviceid'],0,8);
			}

			if ($mode == 'labs'){
				$toReturn[ $row['path'] ][ $row['deviceid'] ] = $row;
			} elseif ($mode == 'deviceNames'){
				$toReturn[ $row['deviceid'] ] = $row['niceName'];
			}
		}
		return $toReturn;
	}

	public function inSubnet($ip, $subnet){
		$subnet = explode('/', $subnet);

		$bits = intval($subnet[1] ?? 32);
		if ($bits < 0 || 32 < $bits){$bits = 32;}

		$subnet = ip2long($subnet[0]);
		$ip = ip2long($ip);
		$mask = -1 << (32 - $bits);
		$subnet &= $mask;
		return ($ip & $mask) == $subnet;
	}

	public function testURL($data, $value){
		if (substr($value,0,7) == 'simple:') {
			$value = substr($value,7);

			$value = str_replace('.','\.',$value);
			$value = '/^https?:\/\/([a-z0-9\-\.]*\.)?'.$value.'\//';
			return preg_match($value,$data['url']);
		} elseif (substr($value,0,6) == 'regex:') {
			$value = substr($value,6);
			$value = str_replace('/','\/',$value);
			$value = '/'.$value.'/';
			return preg_match($value,$data['url']);
		} else {
			return (stripos($data['url'],$value) === 0);
		}
	}

	//the first $length characters of UTF-8 text, without cutting a character in half; uses
	//PCRE rather than mb_substr(), as the mbstring extension is not one OSM installs
	public static function shorten($text, $length){
		$text = (string)$text;
		$short = @preg_replace('/^(.{0,'.intval($length).'}).*$/su', '$1', $text);
		//not valid UTF-8 (text from the database always is): cut by bytes and replace the
		//non-ASCII bytes, so the result is still safe to put in JSON
		if ($short === null){
			$short = preg_replace('/[\x80-\xFF]/', '?', substr($text, 0, intval($length)));
		}
		return $short;
	}

	public function testString($data, $value){
		if (substr($value,0,6) == 'regex:') {
			$value = substr($value,6);
			$value = str_replace('/','\/',$value);
			$value = '/'.$value.'/';
			return preg_match($value,$data);
		} else {
			return ($data == $value);
		}
	}

	//Subject of a TRIGGER alert email. It names the student, so Gmail and other clients that
	//thread by subject keep each student's alerts in a thread of their own instead of one
	//thread for everyone. The address comes from the extension: anything that is not a
	//printable character is dropped, so it cannot add a header to the email.
	public static function triggerSubject($username){
		$username = preg_replace('/[^\x21-\x7E]/', '', (string)$username);
		$username = substr($username, 0, 128);
		return 'OSM Trigger Alert: '.($username == '' ? 'unknown user' : $username);
	}

	//Whether a TRIGGER alert email may go out now for this user and rule, given
	//triggerEmailInterval; when it may, starts the interval. Always true when the interval is 0.
	public static function triggerEmailAllowed($username, $ruleID){
		$interval = intval(\OSM\Tools\Config::get('triggerEmailInterval'));
		if ($interval <= 0){return true;}
		//md5: TempDB keys keep only [0-9a-zA-Z/-*], which would merge a.b@ and ab@
		$key = 'triggeremail/'.md5(strtolower((string)$username)).'-'.intval($ruleID);
		if (\OSM\Tools\TempDB::get($key) !== null){return false;}
		\OSM\Tools\TempDB::set($key, '1', $interval);
		return true;
	}
}
