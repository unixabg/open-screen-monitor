<?php
namespace OSM\Tools;

class Config {
	private static $config;
	//the defaults above, before the values saved in tbl_config are laid over them
	private static $defaults;

	public static function getDefaults(){
		self::get();
		return self::$defaults;
	}

	public static function get($name = null){
		if (is_null(self::$config)){
			//Don't modify these values in this script. Use config.json in $dataDir instead.
			self::$config = [];

			//set system wide version for php scripts
			self::$config['version']='0.4.1.3-next';

			//set the default time chrome will wait between phone home attempst to the upload script
			self::$config['uploadRefreshTime']=9000;

			//a link shown on the block page, e.g. a form to ask for a site to be reviewed; empty
			//shows none. {url}, {username} and {reason} in it are replaced with the blocked
			//page's details (URL encoded), e.g. to prefill a Google Form
			self::$config['blockPageLink']='';
			self::$config['blockPageLinkText']='';

			//a REWRITE rule shows the student a notification ("OSM: page rewritten", the rule's
			//number and comment), at most once per this many seconds per rule; 0 = never
			self::$config['rewriteNotifyInterval']=600;

			//a TRIGGER rule emails at most once per this many seconds for the same user and rule
			//(URL and screenscrape triggers alike); matches in between are still logged in the
			//browsing history. Per rule, so one noisy rule cannot hold back another rule's alert
			//for the same student. 0 = email every match
			self::$config['triggerEmailInterval'] = 0;

			//a device running an older extension than the one built with Admin > Build Extension
			//is asked to update itself, at most once per this many seconds; 0 = never ask
			self::$config['extensionUpdateCheckInterval'] = 3600;

			//allowed background requests (xmlhttprequest) in the browsing history: "all" (every
			//request, the full URL), "hosts" (each host once per page load, host only, e.g.
			//https://docs.google.com/) or "none". They are most of the history (often 80% or
			//more) and rarely needed. Everything OSM acts on (blocks, rewrites, triggers), and
			//every page, frame and page-text check, is recorded whatever this says
			self::$config['historyBackgroundRequests'] = 'all';

			//while debugging, record every background request for a user, a site or both, in
			//full, until a set time, whatever historyBackgroundRequests says. A list of
			//{"user": "student@example.com", "site": "regex:(?i)instructure\\.com",
			// "until": "2026-12-05 15:00"}; site uses the same patterns as a rule's URL.
			//Entries past their "until" are ignored
			self::$config['historyDebug'] = [];

			//set the default time chrome will scan the active tab for flagged words
			self::$config['screenscrapeTime']=20000;

			//set lock file timeout to avoid locking on stale lock request
			self::$config['lockTimeout']=300;

			//how long a user that is pulled into a class is in there before it times out
			self::$config['userGroupTimeout'] = 28800; //60*60*8

			//how long a user that is pulled into bypass is in there before it times out
			self::$config['bypassTimeout'] = 28800; //60*60*8

			//how long a web session lasts before it times out
			self::$config['sessionTimeout'] = 28800; //60*60*8

			//set the OSM lab filter message
			self::$config['filterMessage'] = [
			        'title' => 'OSM Server says ... ',
			        'message' => [
			                'newtab' => 'A lab filter violation was detected on the url request of: ',
			                'opentab' => 'A lab filter violation was detected on an existing tab url of: '
			        ]
			];

			self::$config['deviceLastUserLookback'] = 7;
			self::$config['showStartupNotification'] = false;
			self::$config['showNonEnterpriseDevices'] = false;
			self::$config['filterResourceTypes'] = ["main_frame","sub_frame","xmlhttprequest","trigger_exempt"];
			self::$config['filterViaServer'] = false;
			//browsing history searches stop after this many seconds instead of running on in the
			//database after the page has given up (PHP stops the page after 300 seconds)
			self::$config['filterLogQueryTimeout'] = 120;
			//admins see a reminder on the home page when browsing history in the database goes back
			//more than this many days (archive it with contrib/osm-archive.sh); 0 = no reminder
			self::$config['filterLogWarnDays'] = 90;
			self::$config['filterViaServerGroupIgnoreNonEnterprise'] = true;
			self::$config['filterviaserverShowBlockPage'] = false;
			self::$config['filterviaserverDefaultFilterTypes'] = ['main_frame','sub_frame'];
			self::$config['filterviaserverDefaultTriggerTypes'] = ['main_frame','sub_frame'];
			self::$config['enableGoogleClassroom'] = false;
			self::$config['enableOneRoster'] = false;
			self::$config['enableLab'] = true;
			self::$config['screenscrape'] = false;
			//keep the first words of the page text in blank-type tabs (a cloaked tab shows about:blank)
			//for these users only, as screenscrape.watch entries in the admin log; empty = off
			//a screenscrape TRIGGER email waits up to this many seconds for screenshots taken after
			//the trigger (the one just after it, and one screenscrapeTriggerSecondDelay seconds
			//later), then sends with what it has; 0 = send at once with the last screenshot only
			self::$config['screenscrapeTriggerWait'] = 60;
			self::$config['screenscrapeTriggerSecondDelay'] = 15;
			self::$config['screenscrapeWatchUsers'] = [];
			self::$config['screenscrapeWatchWords'] = 100;
			self::$config['screenscrapeWatchURLs'] = ['about:','data:','blob:'];
			self::$config['cacheCleanupOnStartup'] = false;
			self::$config['cacheCleanupTime'] = 0;
			self::$config['cacheCleanupExclude'] = [];
			//how long a cache clear from Admin > Clear User Cache waits for an offline user to check in
			self::$config['cacheClearPendingTimeout'] = 604800; //60*60*24*7
			//log a denied extension check-in (allowedUserDomains) at most once per this many seconds
			//for the same user, device and session; 0 logs every attempt
			self::$config['uploadDeniedLogInterval'] = 3600;
			self::$config['disableGroups'] = false;
			self::$config['debug'] = true;
			self::$config['oneRosterUserIgnore'] = [];
			self::$config['apiSecrets'] = [];
			self::$config['allTeachersGetBypass'] = true;
			//comma separated list of allowed email domains e.g. example.com,example.org
			self::$config['allowedUserDomains'] = '';
			//email address to receive security alert notifications
			self::$config['securityAlertEmail'] = '';
			//enable email alerts for security events (email mismatch detection)
			self::$config['enableSecurityAlerts'] = false;
			//send security alert email every N mismatch detections
			self::$config['securityAlertFrequency'] = 10;

			self::$defaults = self::$config;

			//overlay settings from database
			$query = DB::select('tbl_config');
			foreach($query as $row){
				$configname = $row['name'];
				$configvalue = json_decode($row['value'],true);

				//only pull values for keys we have already defined
				if (!isset(self::$config[ $configname ])){continue;}

				self::$config[ $configname ] = $configvalue;
			}

		}

		return is_null($name) ? self::$config : self::$config[$name];
	}

	public static function getGroup($groupID){
		$config = [
			'forceSingleWindow' => false,
			'forceMaximizedWindow' => false,
			'filtermode' => 'defaultallow',
			'filterlist-defaultdeny' => '',
			'filterlist-defaultallow' => '',
			'lastUpdated' => 0,
		];

		$rows = DB::select('tbl_group_config',['fields'=>['groupid'=>$groupID]]);
		foreach($rows as $row){
			if (isset($config[ $row['name'] ])){
				$config[ $row['name'] ] = $row['value'];
			}
		}

		$config['filterID'] = $groupID;

		return $config;
	}

	public static function getGroupFromSession($sessionID){
		//check for if we config non-enterprise devices
		$deviceID = \OSM\Tools\TempDB::get('deviceID/'.$sessionID);
		if ($deviceID == 'non-enterprise-device' && \OSM\Tools\Config::get('filterViaServerGroupIgnoreNonEnterprise')){
			\OSM\Tools\TempDB::del('groupID/'.$sessionID);
			return false;
		}


		$email = \OSM\Tools\TempDB::get('email/'.$sessionID);

		//look for a temp bypass
		//this doesn't get set so that when the bypass is over,
		//it instantly goes back to where it should have been
		if ($bypass = \OSM\Tools\TempDB::get('bypass/'.bin2hex($email))){
			return self::getGroup('bypass{'.$bypass.'}');
		}

		//return group if set
		if ($groupID = \OSM\Tools\TempDB::get('groupID/'.$sessionID)){
			return self::getGroup($groupID);
		}

		//look for a default group id by client and set
		if ($groupID = \OSM\Tools\TempDB::get('groupID-userDefault/'.bin2hex($email))){
			\OSM\Tools\TempDB::set('groupID/'.$sessionID, $groupID, \OSM\Tools\Config::get('userGroupTimeout'));
			return self::getGroup($groupID);
		}

		//otherwise look for a device group
		$deviceID = \OSM\Tools\TempDB::get('deviceID/'.$sessionID);
		$lab = \OSM\Tools\TempDB::get('lab/'.bin2hex($deviceID));
		if ($lab == ''){
			$rows = \OSM\Tools\DB::select('tbl_lab_device',['fields'=>['deviceid'=>$deviceID]]);
			$lab = ($rows[0]['path'] ?? '');
			if ($lab != ''){
				\OSM\Tools\TempDB::set('lab/'.bin2hex($deviceID), $lab, \OSM\Tools\Config::get('userGroupTimeout'));
			}
		}
		if ($lab != ''){
			return self::getGroup('lab{'.$lab.'}');
		}

		//todo figure out default
		return false;
	}

	public static function filterPath(){
		//put in clients folder so might be ramdisked
		return $GLOBALS['dataDir'].'/clients/filter.json';
	}

	public static function refreshFilter(){
		$data = [
			'apps' => [],
			'entries' => [],
		];

		$rows = \OSM\Tools\DB::selectRaw('select * from tbl_filter_entry_group');
		foreach ($rows as $row){
			$data['apps'][ $row['appName'] ][] = $row['filterID'];
		}

		$data['entries'] = \OSM\Tools\DB::selectRaw('select * from tbl_filter_entry where enabled = 1 order by priority desc, appName asc, id asc');
		//rules saved before the rule editor trimmed its fields (or added in the database by
		//hand) can hold a stray space or tab that keeps them from ever matching; match them as
		//if it were not there
		foreach ($data['entries'] as $i => $entry){
			foreach ($entry as $name => $value){
				if (is_string($value)){$data['entries'][$i][$name] = trim($value);}
			}
		}

		//write to a temp file and rename it over the cache. rename() is atomic, so a filter
		//request reading at the same moment sees either the old file or the new one, never
		//an empty or half-written file. if the write fails (e.g. clients/ is full) the old
		//cache is left in place and the fresh rules are still returned to the caller
		$path = static::filterPath();
		$tmp = $path.'.tmp.'.getmypid().'.'.mt_rand();
		$json = json_encode($data,\JSON_PRETTY_PRINT);
		try {
			if (file_put_contents($tmp,$json) === strlen($json)){
				rename($tmp,$path);
			}
		} catch (\Throwable $e) {
			//fall through; cleanup below
		}
		if (file_exists($tmp)){
			unlink($tmp);
		}

		return $data;
	}

	public static function getFilter(){
		$path = static::filterPath();
		$filter = file_exists($path) ? json_decode(file_get_contents($path),true) : null;

		//missing or unreadable cache: rebuild it from the database
		if (!is_array($filter) || !isset($filter['entries'])){
			$filter = static::refreshFilter();
		}
		return $filter;
	}
}
