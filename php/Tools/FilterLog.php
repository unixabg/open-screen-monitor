<?php
namespace OSM\Tools;

//Writes browsing history rows (tbl_filter_log).
//
//ruleid records what decided the row's action:
//  > 0   the id of the server filter rule (tbl_filter_entry) that matched
//  -1    a group's own allow/block list (filterlist-defaultallow / -defaultdeny)
//   0    no rule: the default action
//  NULL  rows written before schema 10, when this was not recorded
class FilterLog {
	const GROUP_LIST = -1;

	//request types recorded as historyBackgroundRequests says when they are allowed
	const BACKGROUND_TYPES = ['xmlhttprequest'];

	//what of a filtered request goes in the browsing history: the URL to record, or null to
	//record nothing. Only allowed background requests are ever shortened or left out;
	//$debug = a history investigation matches this request (Extension\Filter decides that)
	public static function historyURL(array $data, string $action, bool $debug){
		$url = substr((string)($data['url'] ?? ''),0,2047);
		if ($action != 'ALLOW' || !in_array($data['type'] ?? '', self::BACKGROUND_TYPES) || $debug){
			return $url;
		}
		$mode = Config::get('historyBackgroundRequests');
		if ($mode == 'none'){return null;}
		if ($mode != 'hosts'){return $url;}

		//hosts: just scheme://host/, once per host per page load. The page load is the
		//last main_frame from this user and device (notePageLoad); with none seen yet,
		//once per host per hour
		$parts = parse_url((string)($data['url'] ?? ''));
		if (empty($parts['host'])){return null;}
		$host = strtolower(($parts['scheme'] ?? 'https').'://'.$parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '').'/');
		$session = self::pageSession($data);
		$page = (string)(TempDB::get('historypage/'.$session) ?? '');
		$key = 'historyhost/'.$session.'-'.md5($host);
		if (TempDB::get($key) === $page){return null;}
		TempDB::set($key, $page, 3600);
		return $host;
	}

	//a main_frame request starts a new page load for historyURL's hosts mode
	public static function notePageLoad(array $data){
		if (($data['type'] ?? '') != 'main_frame' || Config::get('historyBackgroundRequests') != 'hosts'){return;}
		TempDB::set('historypage/'.self::pageSession($data), uniqid('', true), 3600);
	}

	private static function pageSession(array $data){
		return md5(($data['email'] ?? '').'|'.($data['deviceID'] ?? '').'|'.($data['sessionID'] ?? ''));
	}

	//whether tbl_filter_log has ruleid yet; null until an insert finds out
	private static $hasRuleID = null;

	//Insert a history row. Until schema 10 is applied (code deployed, Admin > Upgrade not
	//yet run) the column does not exist: the row is then written without it, so history
	//keeps being logged in between.
	public static function insert($fields){
		if (self::$hasRuleID === false){unset($fields['ruleid']);}
		try {
			DB::insert('tbl_filter_log', $fields);
			if (array_key_exists('ruleid', $fields)){self::$hasRuleID = true;}
		} catch (\PDOException $e){
			//1054: unknown column
			if (($e->errorInfo[1] ?? 0) != 1054 || !array_key_exists('ruleid', $fields)){throw $e;}
			self::$hasRuleID = false;
			unset($fields['ruleid']);
			DB::insert('tbl_filter_log', $fields);
		}
	}

	//whether ruleid can be searched (schema 10 applied)
	public static function hasRuleID(){
		if (self::$hasRuleID === null){
			self::$hasRuleID = count(DB::selectRaw("SHOW COLUMNS FROM tbl_filter_log LIKE 'ruleid'")) > 0;
		}
		return self::$hasRuleID;
	}
}
