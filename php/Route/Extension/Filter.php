<?php
namespace OSM\Route\Extension;

class Filter extends \OSM\Tools\Route {
	public $renderRaw = true;

	public function action(){
		//in case the http timeout kills the connection, still log it
		ignore_user_abort(1);

		$now = time();
		$dataDir = $GLOBALS['dataDir'];

		//allow custom hooking here
		//make sure to set restrictive permissions on this file
		if (file_exists($dataDir.'/custom/filter-prepend.php')){
			include($dataDir.'/custom/filter-prepend.php');
		}

		//validate data
		$post = (\OSM\Tools\ExtensionData::decode($_POST['data'] ?? '[]') ?? []);
		$data = [];
		$fields = ['email','deviceID','sessionID','type','url','initiator','filterID'];
		foreach($fields as $field){
			$data[$field] = $post[$field] ?? '';
		}

		//remove later
		if ($data['email'] == ''){$data['email'] = ($post['username']??'unknown').'@'.($post['domain']??'unknown');}


		// check allowed user domains
		$allowedUserDomains = \OSM\Tools\Config::get('allowedUserDomains');
		if ($allowedUserDomains != '') {
			$domains = array_map('trim', explode(',', $allowedUserDomains));
			$emailDomain = substr($data['email'], strrpos($data['email'], '@') + 1);
			if ($data['email'] == 'unknown' || !in_array($emailDomain, $domains)) {
				\OSM\Tools\Log::add('filter.denied', $data['email']);
				http_response_code(403);
				die();
			}
		}

		//validate sessionID
		$data['sessionID'] = preg_replace('/[^0-9a-z\-]/','',$data['sessionID']);

		if ($data['url'] == ''){
			http_response_code(404);
			die();
		}

		//determine action
		$toReturn = [];
		$action = '';
		$parameters = '';
		//the matching rule's comment is shown on the block page; its pattern is not,
		//so students are not shown (or able to decode from the link) the filter's word list
		$comment = '';

		$defaultTypes = \OSM\Tools\Config::get('filterviaserverDefaultFilterTypes');

		//get group settings
		//this may need to be switched to a cache file like entries below
		$group = \OSM\Tools\Config::getGroup($data['filterID']);

		//what decided the action, for the browsing history (see Tools\FilterLog)
		$ruleID = 0;
		//the rule that matched (REWRITE needs its URL and Rewrite to)
		$matched = [];

		//first check whitelist
		$filter = \OSM\Tools\Config::getFilter();
		foreach($filter['entries'] as $entry){
			if (!in_array($entry['action'],['ALLOW','BLOCK','BLOCKPAGE','BLOCKNOTIFY','REWRITE'])){continue;}

			if ($entry['resourceType'] == '') {
				if (!in_array($data['type'],$defaultTypes)){continue;}
			} else {
				if ($entry['resourceType'] != $data['type']){continue;}
			}

			if ($entry['username'] != '' && !$this->testString($data['email'], $entry['username'])){continue;}

			if ($entry['initiator'] != '' && !$this->testString($data['initiator'], $entry['initiator'])){continue;}

			if ($entry['appName'] != ''){
				//an app's rules apply only to groups that turned the app on (the monitor's Web Filter)
				if (!in_array($data['filterID'], ($filter['apps'][$entry['appName']]??[]))){continue;}
				//allowing apps only means something when the group allows only selected apps;
				//blocking apps ("Block for this class") apply in either mode
				if ($entry['action'] == 'ALLOW' && $group['filtermode'] == 'defaultallow'){continue;}
			}

			if ($this->testURL($data,$entry['url'])){
				$action = $entry['action'];
				$comment = $entry['comment'];
				$ruleID = intval($entry['id']);
				$matched = $entry;
				break;
			}
		}

		//then check for default
		if ($action == ''){
			if ($data['filterID'] == '' || $data['filterID'] == '__OSMDEFAULT__'){
				$action = 'ALLOW';
			} else {
				$list = $group['filterlist-'.$group['filtermode']] ?? '';
				$list = explode("\n",$list);
				$found = false;
				foreach($list as $url){
					if ($url != '' && $this->testURL($data,$url)){$found = true;break;}
				}
				if ($group['filtermode'] == 'defaultdeny'){
					$action = ($found  ? 'ALLOW' : 'BLOCKPAGE');
				} else {
					$action = ($found ? 'BLOCKPAGE' : 'ALLOW');
				}
				//on the group's list decides it; off the list is the group's default
				if ($found){$ruleID = \OSM\Tools\FilterLog::GROUP_LIST;}
			}
		}

		//REWRITE: send the request to the rule's Rewrite to address, made from the request's
		//address with the rule's regex ($1, $2.. are its groups). See rewriteURL.
		if ($action == 'REWRITE'){
			$newURL = self::rewriteURL($data['url'], $matched['url'] ?? '', $matched['rewrite'] ?? '');
			if ($newURL === null){
				$action = 'ALLOW';
			} else {
				$toReturn['commands'][] = ['action'=>'BLOCKPAGE','data'=>$newURL];
				$toReturn['return']['cancel'] = true;

				//tell the student, at most once per rewriteNotifyInterval seconds per rule, so
				//a page that is rewritten again and again does not stack up notifications
				$interval = intval(\OSM\Tools\Config::get('rewriteNotifyInterval'));
				$session = \OSM\Tools\ExtensionData::sessionKey($data['sessionID'], $data['deviceID'], $data['email']);
				$key = 'rewritenotify/'.$session.'-'.$ruleID;
				if ($interval > 0 && $session != '' && \OSM\Tools\TempDB::get($key) === null){
					\OSM\Tools\TempDB::set($key, '1', $interval);
					$message = 'Rule #'.$ruleID.' rewrote this page.';
					$ruleComment = trim($matched['comment'] ?? '');
					if ($ruleComment != ''){$message .= ' '.$ruleComment;}
					$toReturn['commands'][] = ['action'=>'NOTIFY','data'=>[
						'requireInteraction'=>false,
						'type'=>'basic',
						'iconUrl'=>'icon.png',
						'title'=>'OSM: page rewritten',
						'message'=>self::shorten($message, 250),
					]];
				}
			}
		}

		//handle action
		if ($action == 'ALLOW'){
			//do nothing
		} elseif ($action == 'BLOCK') {
			$toReturn['commands'][] = ['action'=>'BLOCK'];
		} elseif ($action == 'BLOCKPAGE'){
			$toReturn['commands'][] = [
				'action'=>'BLOCKPAGE',
				'data'=>$this->urlRoot().'?block&data='.urlencode(base64_encode(gzcompress(json_encode([
					'url' => $data['url'],
					'type' => $data['type'],
					'username' => $data['email'],
					'comment' => $comment,
					'rule' => $ruleID,
					'deviceID' => $data['deviceID'],
					'filterID' => $data['filterID'],
				]),9))),
			];
			$toReturn['return']['cancel'] = true;
		} elseif ($action == 'BLOCKNOTIFY') {
			//show notification instead
			$toReturn['commands'][] = ['action'=>'BLOCK'];
			$toReturn['commands'][] = ['action'=>'NOTIFY','data'=>[
				'requireInteraction'=>false,
				'type'=>'basic',
				'iconUrl'=>'icon.png',
				'title'=>'Blocked Tab',
				'message'=>'Tab was blocked with the url '.$data['url'].' by OSM filter.',
			]];
		}

		//send it back
		$this->sendAndClose(json_encode($toReturn));

		//log it; allowed background requests as historyBackgroundRequests says
		\OSM\Tools\FilterLog::notePageLoad($data);
		$historyURL = \OSM\Tools\FilterLog::historyURL($data, $action, $this->historyDebug($data));
		if ($historyURL !== null){
			\OSM\Tools\FilterLog::insert([
				'date' => date('Y-m-d',$now),
				'time' => date('H:i:s',$now),
				'ip' => $_SERVER['REMOTE_ADDR'],
				'username' => $data['email'],
				'deviceid' => $data['deviceID'],
				'action' => $action,
				'type' => $data['type'],
				'url' => $historyURL,
				'initiator' => substr($data['initiator'],0,1023),
				'ruleid' => $ruleID,
			]);
		}

		//look for email triggers
		$defaultTypes = \OSM\Tools\Config::get('filterviaserverDefaultTriggerTypes');
		foreach($filter['entries'] as $entry){
			if (!in_array($entry['action'],['TRIGGER','TRIGGER_EXEMPT'])){continue;}

			if ($entry['resourceType'] == '') {
				if (!in_array($data['type'],$defaultTypes)){continue;}
			} else {
				if ($entry['resourceType'] != $data['type']){continue;}
			}

			if (!in_array($entry['username'],['',$data['email']])){continue;}

			if ($entry['initiator'] != '' && !$this->testString($data['initiator'], $entry['initiator'])){continue;}

			if ($this->testURL($data,$entry['url'])){
				// Log action to log file
				\OSM\Tools\FilterLog::insert([
					'date' => date('Y-m-d',$now),
					'time' => date('H:i:s',$now),
					'ip' => $_SERVER['REMOTE_ADDR'],
					'username' => $data['email'],
					'deviceid' => $data['deviceID'],
					'action' => $entry['action'],
					'type' => substr('trigger word: '.$entry['url'],0,63),
					//which rule fired, shown with the rule's comment in the browsing history
					//(initiator too, for rows read without ruleid, e.g. restored archives)
					'initiator' => 'rule:'.$entry['id'],
					'url' => substr($data['url'],0,2047),
					'ruleid' => intval($entry['id']),
				]);

				if ($entry['action'] == 'TRIGGER_EXEMPT'){
					break;
				} elseif ($entry['action'] == 'TRIGGER' && self::triggerEmailAllowed($data['email'], $entry['id'])){
					$email = $entry['appName'];

					$uid = md5(uniqid(time()));
					// header
					$header = "From: Open Screen Monitor <".$email.">\r\n";
					$header .= "MIME-Version: 1.0\r\n";
					$header .= "Content-Type: multipart/mixed; boundary=\"".$uid."\"\r\n\r\n";
					// message & attachment
					$raw = "--".$uid."\r\n";
					$raw .= "Content-type:text/plain; charset=iso-8859-1\r\n";
					$raw .= "Content-Transfer-Encoding: 7bit\r\n\r\n";
					$raw .= "User: ".$data['email']
						."\nDevice: ".$this->niceName($data['deviceID'])
						."\nDevice Address: ".str_replace(".",'-',$_SERVER['REMOTE_ADDR'])
						."\nTriggered on keyword or url of: ".$data['url']
						."\r\n\r\n";
					//the last screenshot this client uploaded (Upload stores it under the session key, not the bare sessionID)
					$screenshot = \OSM\Tools\TempDB::get('screenshot/'.\OSM\Tools\ExtensionData::sessionKey($post['sessionID'] ?? '', $post['deviceID'] ?? '', $post['email'] ?? ''));
					if ($screenshot != '') {
						$raw .= "--".$uid."\r\n";
						$raw .= "Content-Type: image/jpeg; name=\"screenshot.jpg\"\r\n";
						$raw .= "Content-Transfer-Encoding: base64\r\n";
						$raw .= "Content-Disposition: attachment; filename=\"screenshot.jpg\"\r\n\r\n";
						$raw .= chunk_split(base64_encode($screenshot))."\r\n\r\n";
					}
					$raw .= "--".$uid."--";
					mail($email, self::triggerSubject($data['email']), $raw, $header);
				}
			}
		}
	}

	//The address a REWRITE rule sends $url to: the rule's regex (its URL, which must start
	//with regex:) applied to $url with $rewrite as the replacement, so $1, $2.. are the
	//regex's groups, e.g. URL regex:^https://old\.example\.com/(.*) with Rewrite to
	//https://new.example.com/$1. Null, so the request is allowed unchanged, when the result
	//is not an http(s) address, is the same address, or would match the rule again (which
	//would send the tab round in a loop), or when the rule is not a usable regex rewrite.
	public static function rewriteURL($url, $pattern, $rewrite){
		if (substr($pattern,0,6) != 'regex:' || trim($rewrite) == ''){return null;}
		$regex = '/'.str_replace('/','\/',substr($pattern,6)).'/';
		try {
			$new = preg_replace($regex, $rewrite, $url, 1);
			if (!is_string($new) || $new === $url || !preg_match('#^https?://[^\s/]+#i', $new)){return null;}
			if (preg_match($regex, $new)){return null;}
		} catch (\Throwable $e){
			return null;
		}
		return $new;
	}

	//a historyDebug entry that is still running and matches this request's user and site
	private function historyDebug($data){
		$entries = \OSM\Tools\Config::get('historyDebug');
		if (!is_array($entries) || empty($entries)){return false;}
		foreach($entries as $entry){
			if (!is_array($entry)){continue;}
			$until = strtotime((string)($entry['until'] ?? ''));
			if (!$until || time() > $until){continue;}
			$user = trim((string)($entry['user'] ?? ''));
			$site = trim((string)($entry['site'] ?? ''));
			if ($user === '' && $site === ''){continue;}
			if ($user !== '' && strcasecmp($user, (string)($data['email'] ?? '')) != 0){continue;}
			if ($site !== '' && !$this->testURL($data, $site)){continue;}
			return true;
		}
		return false;
	}

}
