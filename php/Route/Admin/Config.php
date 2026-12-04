<?php
namespace OSM\Route\Admin;

class Config extends \OSM\Tools\Route {
	//where the full explanation of each setting lives
	const README = 'https://github.com/unixabg/open-screen-monitor/blob/next/README.md';

	//a line to get started with each setting; the README has the details
	const HELP = [
		'allowedUserDomains' => 'Email domains allowed to check in, comma separated, e.g. "example.com,example.org". Empty allows all.',
		'allTeachersGetBypass' => 'Every teacher may monitor bypass groups.',
		'apiSecrets' => 'Keys that may call the Monitor API, e.g. ["long-random-key"]. Keep them secret.',
		'blockPageLink' => 'A link on the block page, e.g. a review request form. {url}, {username} and {reason} are filled in. Empty: no link.',
		'blockPageLinkText' => 'The link\'s text; with no link, shown as a plain message, e.g. "Please notify your instructor if this block needs to be reviewed."',
		'bypassTimeout' => 'Seconds a bypass group lasts (28800 = 8 hours).',
		'cacheCleanupExclude' => 'Origins whose cookies survive cache clears, e.g. ["https://accounts.google.com"].',
		'cacheCleanupOnStartup' => 'Clear browser cache, cookies and site data once per browser session.',
		'cacheCleanupTime' => 'Also clear the cache (not cookies) every this many seconds; 0 = off.',
		'cacheClearPendingTimeout' => 'Seconds a Clear User Cache waits for an offline user to check in (604800 = 7 days).',
		'debug' => 'Write every check-in, screenshots included, to disk. For setting up only: turn off in production.',
		'deviceLastUserLookback' => 'Days Device Last User looks back.',
		'disableGroups' => 'Tell devices to ignore lab and class groups.',
		'enableGoogleClassroom' => 'Show Google Classroom classes on the home page.',
		'enableLab' => 'Show device labs on the home page.',
		'enableOneRoster' => 'Sync OneRoster rosters and show their classes.',
		'enableSecurityAlerts' => 'Email securityAlertEmail when a device reports a signed-in account that does not match.',
		'extensionUpdateCheckInterval' => 'Tell a device with an older extension to update, at most once per this many seconds; 0 = never.',
		'filterLogQueryTimeout' => 'Seconds before a browsing history search is stopped, with a message to narrow it.',
		'filterLogWarnDays' => 'Remind admins on the home page when history goes back more than this many days; 0 = no reminder.',
		'filterMessage' => 'Title and text of the notification when a lab filter blocks a tab: {"title":…, "message":{"newtab":…, "opentab":…}}.',
		'filterResourceTypes' => 'Request types devices send for filtering, e.g. ["main_frame","sub_frame","xmlhttprequest","trigger_exempt"].',
		'filterViaServer' => 'Filter on the server: devices ask the server about each request.',
		'filterViaServerGroupIgnoreNonEnterprise' => 'Non-enterprise devices (personal Chrome) get no lab or class group.',
		'filterviaserverDefaultFilterTypes' => 'Request types a rule with no Resource Type applies to.',
		'filterviaserverDefaultTriggerTypes' => 'Request types a TRIGGER rule with no Resource Type applies to.',
		'filterviaserverShowBlockPage' => 'Not used by this version of OSM.',
		'historyBackgroundRequests' => 'Allowed background requests in history: "all", "hosts" (each host once per page load) or "none". Blocks are always recorded.',
		'historyDebug' => 'Record every background request for a user and/or site until a time, e.g. [{"user":"student@example.com","until":"2026-12-05 15:00"}].',
		'lockTimeout' => 'Seconds a teacher\'s lock on a device lasts if not released.',
		'oneRosterUserIgnore' => 'Users the OneRoster sync skips, e.g. ["teacher@example.com"].',
		'rewriteNotifyInterval' => 'A REWRITE rule notifies the student at most once per this many seconds per rule; 0 = never.',
		'screenscrape' => 'Read the text of the page on screen and check it against page-text rules.',
		'screenscrapeTime' => 'Milliseconds between page-text checks (20000 = 20 seconds).',
		'screenscrapeTriggerSecondDelay' => 'Seconds after the first screenshot following a trigger to take a second one.',
		'screenscrapeTriggerWait' => 'Seconds a page-text trigger email waits for screenshots taken after it; 0 = send at once.',
		'screenscrapeWatchURLs' => 'Address prefixes treated as hidden pages for screenscrapeWatchUsers; ordinary websites are never kept.',
		'screenscrapeWatchUsers' => 'Students whose hidden pages\' first words go to the admin log, e.g. ["student@example.com"]. Remove when done.',
		'screenscrapeWatchWords' => 'How many words screenscrapeWatchUsers keeps per page.',
		'securityAlertEmail' => 'Address for security alert emails.',
		'securityAlertFrequency' => 'Email a security alert on the first mismatch, then every this many.',
		'sessionTimeout' => 'Seconds a staff sign-in lasts (28800 = 8 hours).',
		'showNonEnterpriseDevices' => 'Offer a catch-all for non-enterprise devices on the home page.',
		'showStartupNotification' => 'Show students a notification when the extension starts.',
		'triggerEmailInterval' => 'A TRIGGER rule emails at most once per this many seconds per user and rule; 0 = every match.',
		'uploadDeniedLogInterval' => 'Log a refused or unreadable check-in at most once per this many seconds per user and device; 0 = every time.',
		'uploadRefreshTime' => 'Milliseconds between device check-ins (9000 = 9 seconds).',
		'userGroupTimeout' => 'Seconds a user group session lasts (28800 = 8 hours).',
	];

	//settings with more than a table row in the README
	const README_SECTION = [
		'historyBackgroundRequests' => 'browsing-history-volume',
		'historyDebug' => 'browsing-history-volume',
	];

	public function action(){
		$this->requireAdmin();

		$config = \OSM\Tools\Config::get();
		$defaults = \OSM\Tools\Config::getDefaults();
		//unset variables that shouldn't be set by user
		unset($config['version']);

		//the settings with a value saved in tbl_config (the rest follow their defaults)
		$saved = array_flip(array_column(\OSM\Tools\DB::select('tbl_config'), 'name'));

		//remove every saved value that is the same as its default, so those settings follow
		//the defaults again (an older editor saved every setting on every save)
		if (isset($_POST['cleardefaults'])){
			$cleared = [];
			foreach($config as $key=>$value){
				if (isset($saved[$key]) && json_encode($value) === json_encode($defaults[$key] ?? null)){
					\OSM\Tools\DB::delete('tbl_config',['fields'=>['name'=>$key]]);
					$cleared[] = $key;
				}
			}
			if (!empty($cleared)){
				\OSM\Tools\Log::add('config.change', 'same as default', ['changed'=>[], 'default'=>$cleared]);
			}
			$_SESSION['configSaved'] = [[], $cleared];
			$this->redirect('Admin\\Config');
		}

		$errors = [];
		$posted = [];
		if (isset($_POST['config']) && is_array($_POST['config'])){
			$changes = [];
			$resets = [];
			foreach($config as $key=>$value){
				if (!isset($_POST['config'][$key])){continue;}
				$raw = (string)$_POST['config'][$key];
				$posted[$key] = $raw;

				if (isset($_POST['reset'][$key])){
					$resets[] = $key;
					continue;
				}

				$new = json_decode($raw, true);
				if ($new === null && json_last_error() !== JSON_ERROR_NONE){
					$errors[$key] = 'is not valid JSON ('.json_last_error_msg().'). Text needs double quotes, e.g. "hosts".';
					continue;
				}
				//only what changed is checked and saved, so untouched settings keep following
				//the defaults, and an old value that fails a check does not block other changes
				if (json_encode($new) === json_encode($value)){continue;}
				$problem = self::check($key, $new, $defaults[$key] ?? null);
				if ($problem != ''){
					$errors[$key] = $problem;
					continue;
				}
				$changes[$key] = $new;
			}

			//nothing is saved while anything is wrong
			if (empty($errors)){
				foreach($changes as $key=>$new){
					\OSM\Tools\DB::replace('tbl_config',[
						'name' => $key,
						'value' => json_encode($new),
					]);
				}
				foreach($resets as $key){
					\OSM\Tools\DB::delete('tbl_config',['fields'=>['name'=>$key]]);
				}
				$done = array_merge(array_keys($changes), $resets);
				if (!empty($done)){
					//names only: some values (apiSecrets) are secrets
					\OSM\Tools\Log::add('config.change', implode(',', $done), ['changed'=>array_keys($changes), 'default'=>$resets]);
				}
				$_SESSION['configSaved'] = [array_keys($changes), $resets];
				$this->redirect('Admin\\Config');
			}
		}

		$this->css = '
			.config textarea {width:400px;height:100px;}
			.config td {vertical-align:top;padding:4px 8px;}
			.config .help {max-width:420px;font-size:90%;}
			.config .default {color:#666;}
			.config .changed {color:#a60;font-weight:bold;}
			.config .error {color:#c00;font-weight:bold;}
			.config .warning {color:#a60;}
			.configmessage {padding:8px;margin:8px 0;border:1px solid;}
			.configmessage.bad {border-color:#c00;color:#c00;}
			.configmessage.good {border-color:#080;color:#080;}
		';

		echo '<h2>Config Editor</h2>';
		echo '<p>Each value is JSON: text in double quotes ("hosts"), numbers and true/false bare, lists in [ ]. '
			.'Only the settings you change are saved. Full descriptions are in the <a href="'.self::README.'#configuration" target="_blank" rel="noopener">README</a>.</p>';

		if (!empty($errors)){
			echo '<div class="configmessage bad">Nothing was saved. Fix these and save again:<ul>';
			foreach($errors as $key=>$error){
				echo '<li><b>'.htmlentities($key).'</b> '.htmlentities($error).'</li>';
			}
			echo '</ul></div>';
		} elseif (isset($_SESSION['configSaved'])){
			[$changed, $reset] = $_SESSION['configSaved'];
			unset($_SESSION['configSaved']);
			if (empty($changed) && empty($reset)){
				echo '<div class="configmessage good">Nothing changed.</div>';
			} else {
				echo '<div class="configmessage good">';
				if (!empty($changed)){echo 'Saved: '.htmlentities(implode(', ', $changed)).'. ';}
				if (!empty($reset)){echo 'Back to default: '.htmlentities(implode(', ', $reset)).'.';}
				echo '</div>';
			}
		}

		echo '<form method="post">';
		echo '<table class="config">';
		ksort($config);
		foreach($config as $key=>$value){
			$default = $defaults[$key] ?? null;
			$isChanged = json_encode($value) !== json_encode($default);
			//after a failed save, show what was typed, so it can be corrected
			$shown = $posted[$key] ?? json_encode($value, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
			$name = htmlentities($key);
			$anchor = self::README_SECTION[$key] ?? 'configuration';

			echo '<tr>';
			echo '<td><b>'.$name.'</b>';
			if (isset($errors[$key])){
				echo '<br /><span class="error">'.htmlentities($errors[$key]).'</span>';
			} elseif (($problem = self::check($key, $value, $default)) != ''){
				//a value saved before these checks, or by hand in the database
				echo '<br /><span class="warning">The saved value '.htmlentities($problem).'</span>';
			}
			echo '</td>';
			echo '<td><textarea name="config['.$name.']">'.htmlentities($shown).'</textarea></td>';
			echo '<td class="help">'.htmlentities(self::HELP[$key] ?? '')
				.' <a href="'.self::README.'#'.$anchor.'" target="_blank" rel="noopener">More</a>'
				.'<br /><span class="default">Default: '.htmlentities(json_encode($default, JSON_UNESCAPED_SLASHES)).'</span>';
			if ($isChanged){
				echo '<br /><span class="changed">Changed</span> <label><input type="checkbox" name="reset['.$name.']" value="1" /> use default</label>';
			} elseif (isset($saved[$key])){
				echo '<br /><span class="default">Saved, same as the default</span> <label><input type="checkbox" name="reset['.$name.']" value="1" /> follow the default</label>';
			}
			echo '</td>';
			echo '</tr>';
		}
		echo '</table>';
		echo '<br /><input type="submit" value="Save Config"/>';
		echo '</form>';

		$sameAsDefault = 0;
		foreach($config as $key=>$value){
			if (isset($saved[$key]) && json_encode($value) === json_encode($defaults[$key] ?? null)){$sameAsDefault++;}
		}
		if ($sameAsDefault > 0){
			echo '<form method="post" style="margin-top:16px;">';
			echo '<p>'.$sameAsDefault.' setting'.($sameAsDefault == 1 ? ' has' : 's have').' a saved value that is the same as the default. '
				.'Saved values stay as they are when a later version of OSM changes a default; clearing them lets these settings follow the defaults again. Their values do not change.</p>';
			echo '<input type="submit" name="cleardefaults" value="Clear saved values that are the same as the default"/>';
			echo '</form>';
		}
	}

	//what is wrong with a new value for $key, or '' if nothing
	private static function check($key, $value, $default){
		//the same kind of value as the default
		$kind = fn($v) => is_bool($v) ? 'true or false' : (is_int($v) ? 'a whole number' : (is_float($v) ? 'a number' : (is_string($v) ? 'text in double quotes' : (is_array($v) ? (array_is_list($v) ? 'a list in [ ]' : 'an object in { }') : 'null'))));
		if (!is_null($default)){
			$ok = is_bool($default) ? is_bool($value)
				: (is_int($default) ? is_int($value)
				: (is_float($default) ? (is_int($value) || is_float($value))
				: (is_string($default) ? is_string($value)
				: (is_array($default) ? is_array($value) : true))));
			if (!$ok){
				return 'must be '.$kind($default).', not '.$kind($value).'.';
			}
		}
		if ((is_int($value) || is_float($value)) && $value < 0){
			return 'cannot be negative.';
		}

		switch($key){
			case 'historyBackgroundRequests':
				if (!in_array($value, ['all','hosts','none'], true)){
					return 'must be "all", "hosts" or "none".';
				}
				break;
			case 'historyDebug':
				foreach(array_values($value) as $i=>$entry){
					$n = 'entry '.($i + 1);
					if (!is_array($entry) || array_is_list($entry)){
						return $n.' must be { } with "user" and/or "site", and "until".';
					}
					$unknown = array_diff(array_keys($entry), ['user','site','until']);
					if (!empty($unknown)){
						return $n.' has unknown "'.implode('", "', $unknown).'"; use "user", "site" and "until".';
					}
					if (trim((string)($entry['user'] ?? '')) === '' && trim((string)($entry['site'] ?? '')) === ''){
						return $n.' needs a "user", a "site", or both.';
					}
					if (!isset($entry['until']) || !is_string($entry['until']) || strtotime($entry['until']) === false){
						return $n.' needs "until" as a date and time, e.g. "2026-12-05 15:00".';
					}
					$site = (string)($entry['site'] ?? '');
					if (substr($site,0,6) == 'regex:' && @preg_match('/'.str_replace('/','\/',substr($site,6)).'/', '') === false){
						return $n.'\'s "site" regex does not compile.';
					}
				}
				break;
			case 'filterMessage':
				if (!is_string($value['title'] ?? null) || !is_string($value['message']['newtab'] ?? null) || !is_string($value['message']['opentab'] ?? null)){
					return 'must keep its shape: {"title": "...", "message": {"newtab": "...", "opentab": "..."}}.';
				}
				break;
			case 'blockPageLink':
				if ($value !== '' && !preg_match('#^https?://\S+$#i', $value)){
					return 'must be empty or start with https:// or http://.';
				}
				break;
			case 'securityAlertEmail':
				if ($value !== '' && !filter_var($value, FILTER_VALIDATE_EMAIL)){
					return 'must be empty or an email address.';
				}
				break;
			case 'uploadRefreshTime':
			case 'screenscrapeTime':
				if ($value < 1000){
					return 'is in milliseconds and must be at least 1000 (1 second).';
				}
				break;
			case 'apiSecrets':
			case 'cacheCleanupExclude':
			case 'filterResourceTypes':
			case 'filterviaserverDefaultFilterTypes':
			case 'filterviaserverDefaultTriggerTypes':
			case 'oneRosterUserIgnore':
			case 'screenscrapeWatchURLs':
			case 'screenscrapeWatchUsers':
				if (!array_is_list($value) || count(array_filter($value, 'is_string')) != count($value)){
					return 'must be a list of text, e.g. ["one","two"].';
				}
				break;
		}
		return '';
	}
}
