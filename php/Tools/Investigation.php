<?php
namespace OSM\Tools;

//Investigations admins start at Admin > Investigations (tbl_investigation, schema 14). Each
//runs from its start to its end, for one of two kinds:
//  history: every background request of a user and/or site is recorded in the browsing
//           history in full, whatever historyBackgroundRequests says (see FilterLog)
//  watch:   the first words of a student's hidden pages (screenscrapeWatchURLs) go to the
//           activity log as screenscrape.watch (see Route\Extension\Screenscrape)
//The filter reads the running ones from a small cache file, not the database: it is written
//whenever an investigation changes, and read again at least once a minute.
class Investigation {
	const KINDS = [
		'history' => 'Record every background request',
		'watch' => 'Keep the words of hidden pages',
	];

	//how long a new or extended investigation may run
	const MAX_DAYS = 90;

	//the cache file is read again after this many seconds, so a schema upgrade or a change
	//made outside the page is picked up within a minute
	const CACHE_SECONDS = 60;

	private static $running = null;

	public static function cachePath(){
		return $GLOBALS['dataDir'].'/clients/investigations.json';
	}

	//write the investigations that have not ended to the cache file
	public static function refreshCache(){
		try {
			//times are written and compared with PHP's clock everywhere, never the database's,
			//so the two being set to different time zones cannot shift an end
			$rows = DB::selectRaw('SELECT id, kind, username, site, starts, ends FROM tbl_investigation WHERE ends > :now', [':now' => date('Y-m-d H:i:s')]);
		} catch (\Throwable $e){
			//before schema 14
			$rows = [];
		}
		$rows = array_map(fn($r) => [
			'id' => intval($r['id']),
			'kind' => (string)$r['kind'],
			'username' => trim((string)$r['username']),
			'site' => trim((string)$r['site']),
			'starts' => (int)strtotime($r['starts']),
			'ends' => (int)strtotime($r['ends']),
		], $rows);

		//write to a temp file and rename it over the cache, so a reader never sees half a file
		$path = self::cachePath();
		$temp = $path.'.'.getmypid().'.tmp';
		if (@file_put_contents($temp, json_encode($rows)) !== false){
			@rename($temp, $path);
		}
		self::$running = $rows;
		return $rows;
	}

	//the investigations of $kind running now
	public static function running($kind){
		if (self::$running === null){
			$path = self::cachePath();
			$fresh = is_file($path) && (time() - filemtime($path)) < self::CACHE_SECONDS;
			$rows = $fresh ? json_decode((string)@file_get_contents($path), true) : null;
			self::$running = is_array($rows) ? $rows : self::refreshCache();
		}
		$now = time();
		return array_values(array_filter(self::$running, fn($r) => $r['kind'] == $kind && $r['starts'] <= $now && $r['ends'] > $now));
	}

	//a running watch investigation for this student
	public static function isWatched($email){
		foreach(self::running('watch') as $r){
			if ($r['username'] !== '' && strcasecmp($r['username'], (string)$email) == 0){return true;}
		}
		return false;
	}

	//what is wrong with an investigation, or '' if nothing; $ends is a timestamp
	public static function problem($kind, $username, $site, $ends){
		if (!isset(self::KINDS[$kind])){return 'Choose what to investigate.';}
		if ($username !== '' && !filter_var($username, FILTER_VALIDATE_EMAIL)){
			return 'The user must be a full email address, e.g. student@example.com.';
		}
		if ($kind == 'watch'){
			if ($username === ''){return 'Watching hidden pages needs a user.';}
			if ($site !== ''){return 'Watching hidden pages is for a user only; leave the site empty.';}
		} else {
			if ($username === '' && $site === ''){return 'Give a user, a site, or both.';}
			if (substr($site,0,6) == 'regex:' && @preg_match('/'.str_replace('/','\/',substr($site,6)).'/', '') === false){
				return 'The site regex does not compile.';
			}
		}
		if (!$ends || $ends <= time()){return 'The end must be in the future.';}
		if ($ends > time() + self::MAX_DAYS * 86400){return 'An investigation can run at most '.self::MAX_DAYS.' days; extend it later if needed.';}
		return '';
	}
}
