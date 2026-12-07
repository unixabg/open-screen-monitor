<?php
namespace OSM\Route\Admin;

//Admin > Investigations: for a set time, record every background request of a user and/or
//site in the browsing history, or keep the words of a student's hidden pages in the activity
//log (see Tools\Investigation). Investigations stay in tbl_investigation after they end, as a
//record; clean them up by hand. Actions are logged as investigation.start, .end and .extend.
//View results shows what each found (see results() and resultsLink()).
class Investigations extends \OSM\Tools\Route {
	const DURATIONS = [
		'1h' => '1 hour',
		'today' => 'until the end of today',
		'1d' => '1 day',
		'7d' => '7 days',
		'custom' => 'until…',
	];

	public function action(){
		$this->requireAdmin();

		$self = '/?route=Admin\\Investigations';

		//the table comes with schema 14
		try {
			\OSM\Tools\DB::selectRaw('SELECT 1 FROM tbl_investigation LIMIT 1');
		} catch (\Throwable $e){
			echo '<h2>Investigations</h2>';
			echo '<p>Investigations need database schema 14. <a href="/?route=Admin\\Upgrade">Update the database schema</a> first.</p>';
			return;
		}

		$errors = [];
		$form = ['kind' => 'history', 'username' => '', 'site' => '', 'duration' => '1h', 'until' => '', 'note' => ''];
		$action = $_POST['action'] ?? '';
		$me = $_SESSION['email'] ?? '';

		if ($action == 'start'){
			$form = [
				'kind' => (string)($_POST['kind'] ?? ''),
				'username' => strtolower(trim((string)($_POST['username'] ?? ''))),
				'site' => trim((string)($_POST['site'] ?? '')),
				'duration' => (string)($_POST['duration'] ?? ''),
				'until' => trim((string)($_POST['until'] ?? '')),
				'note' => trim((string)($_POST['note'] ?? '')),
			];
			$ends = self::endsAt($form['duration'], $form['until']);
			$problem = \OSM\Tools\Investigation::problem($form['kind'], $form['username'], $form['site'], $ends);
			if ($problem != ''){
				$errors[] = $problem;
			} else {
				$fields = [
					'kind' => $form['kind'],
					'username' => $form['username'],
					'site' => $form['site'],
					'starts' => date('Y-m-d H:i:s'),
					'ends' => date('Y-m-d H:i:s', $ends),
					'note' => self::shorten($form['note'], 255),
					'createdBy' => $me,
				];
				\OSM\Tools\DB::insert('tbl_investigation', $fields);
				\OSM\Tools\Log::add('investigation.start', \OSM\Tools\DB::lastInsertId(), $fields);
				\OSM\Tools\Investigation::refreshCache();
				header('Location: '.$self);
				die();
			}
		}

		if (in_array($action, ['end','extend'])){
			$id = intval($_POST['id'] ?? 0);
			$row = \OSM\Tools\DB::select('tbl_investigation', ['fields' => ['id' => $id]])[0] ?? null;
			if ($row !== null && strtotime($row['ends']) > time()){
				if ($action == 'end'){
					$now = date('Y-m-d H:i:s');
					\OSM\Tools\DB::update('tbl_investigation', ['id' => $id], ['ends' => $now, 'endedBy' => $me]);
					\OSM\Tools\Log::add('investigation.end', $id, ['ends' => ['before' => $row['ends'], 'after' => $now]]);
				} else {
					$ends = self::endsAt((string)($_POST['duration'] ?? ''), '');
					$problem = \OSM\Tools\Investigation::problem($row['kind'], $row['username'], $row['site'], $ends);
					if ($problem == ''){
						$after = date('Y-m-d H:i:s', $ends);
						\OSM\Tools\DB::update('tbl_investigation', ['id' => $id], ['ends' => $after]);
						\OSM\Tools\Log::add('investigation.extend', $id, ['ends' => ['before' => $row['ends'], 'after' => $after]]);
					}
				}
				\OSM\Tools\Investigation::refreshCache();
			}
			header('Location: '.$self);
			die();
		}

		$this->css = '
			table.results {width:100%;border-collapse:collapse;}
			table.results th, table.results td {padding:6px 8px;vertical-align:top;text-align:left;border-bottom:1px solid #eee;}
			table.results td.words {word-break:break-word;}
			.content {max-width:1200px;margin:auto;padding-top:20px;}
			form.edit {background:#f7f7f7;border:1px solid #ddd;padding:16px;margin-bottom:24px;}
			form.edit label {display:block;margin-top:10px;font-weight:bold;}
			form.edit input[type=text] {width:60%;}
			form.edit .help {color:#555;font-size:0.9em;font-weight:normal;}
			.errors {color:#b00;font-weight:bold;}
			table.list {width:100%;border-collapse:collapse;}
			table.list th, table.list td {padding:6px 8px;vertical-align:top;text-align:left;border-bottom:1px solid #eee;}
			table.list form {display:inline;margin:0;}
			.running {color:#2e7d32;font-weight:bold;}
			.ended {color:#777;}
		';

		if (isset($_GET['results'])){
			$this->results(intval($_GET['results']), $self);
			return;
		}

		echo '<h2>Investigations</h2>';
		echo '<p>Temporary, closer looks at one student or one site. Each runs until its end time, then stops by itself. '
			.'Ended investigations stay listed below as a record.</p>';
		echo '<ul>';
		echo '<li><b>Record every background request</b>: the browsing history keeps every background request of the user and/or site, with full addresses, '
			.'whatever <code>historyBackgroundRequests</code> says. For a site that is not working for someone. <b>View results</b> opens the History page searched for it.</li>';
		echo '<li><b>Keep the words of hidden pages</b>: for this student, the first words of pages without a real address '
			.'(<code>screenscrapeWatchURLs</code>, e.g. <code>about:blank</code>, often a game or proxy hidden in a blank tab) go to the activity log as '
			.'<code>screenscrape.watch</code>, which only admins can read; <b>View results</b> lists them. Needs page-text checks (screenscrape) on for the student.</li>';
		echo '</ul>';

		//start a new one
		echo '<form class="edit" method="post" action="'.htmlentities($self).'">';
		echo '<h3 style="margin-top:0;">Start an investigation</h3>';
		if (!empty($errors)){
			echo '<p class="errors">'.implode('<br />', array_map('htmlentities', $errors)).'</p>';
		}
		echo '<input type="hidden" name="action" value="start" />';
		echo '<label>What</label><select name="kind">';
		foreach(\OSM\Tools\Investigation::KINDS as $kind => $label){
			echo '<option value="'.$kind.'"'.($form['kind'] == $kind ? ' selected' : '').'>'.htmlentities($label).'</option>';
		}
		echo '</select>';
		echo '<label>User <span class="help">a full email address, e.g. student@example.com; for background requests optional if a site is given</span></label>';
		echo '<input type="text" name="username" maxlength="255" value="'.htmlentities($form['username']).'" />';
		echo '<label>Site <span class="help">background requests only; optional; like a rule&#039;s URL: <code>simple:instructure.com</code>, '
			.'<code>https://docs.google.com/</code> or <code>regex:pattern</code></span></label>';
		echo '<input type="text" name="site" maxlength="2083" value="'.htmlentities($form['site']).'" />';
		echo '<label>For</label><select name="duration">';
		foreach(self::DURATIONS as $value => $label){
			echo '<option value="'.$value.'"'.($form['duration'] == $value ? ' selected' : '').'>'.htmlentities($label).'</option>';
		}
		echo '</select> <input type="datetime-local" name="until" value="'.htmlentities($form['until']).'" /> '
			.'<span class="help">the date and time are used with "until…"; at most '.\OSM\Tools\Investigation::MAX_DAYS.' days</span>';
		echo '<label>Note <span class="help">why, e.g. a ticket number</span></label>';
		echo '<input type="text" name="note" maxlength="255" value="'.htmlentities($form['note']).'" />';
		echo '<br /><br /><input type="submit" value="Start" />';
		echo '</form>';

		//running first, then the most recently ended
		$rows = \OSM\Tools\DB::selectRaw('SELECT * FROM tbl_investigation ORDER BY (ends > :now) DESC, ends DESC LIMIT 200', [':now' => date('Y-m-d H:i:s')]);
		echo '<table class="list">';
		echo '<tr><th>#</th><th>What</th><th>User</th><th>Site</th><th>Started</th><th>Ends</th><th>Note</th><th></th></tr>';
		if (empty($rows)){
			echo '<tr><td colspan="8">No investigations yet.</td></tr>';
		}
		foreach($rows as $row){
			$running = strtotime($row['ends']) > time();
			echo '<tr>';
			echo '<td>'.intval($row['id']).'</td>';
			echo '<td>'.htmlentities(\OSM\Tools\Investigation::KINDS[$row['kind']] ?? $row['kind']).'</td>';
			echo '<td>'.htmlentities($row['username']).'</td>';
			echo '<td>'.htmlentities($row['site']).'</td>';
			echo '<td>'.htmlentities($row['starts']).'<br /><span class="ended">by '.htmlentities($row['createdBy']).'</span></td>';
			echo '<td>'.htmlentities($row['ends']).'<br />';
			if ($running){
				echo '<span class="running">running, '.htmlentities(self::left(strtotime($row['ends']) - time())).' left</span>';
			} else {
				echo '<span class="ended">ended'.($row['endedBy'] != '' ? ' early by '.htmlentities($row['endedBy']) : '').'</span>';
			}
			echo '</td>';
			echo '<td>'.htmlentities($row['note']).'</td>';
			echo '<td>';
			echo self::resultsLink($row, $self).' ';
			if ($running){
				echo '<form method="post" action="'.htmlentities($self).'"><input type="hidden" name="action" value="end" />'
					.'<input type="hidden" name="id" value="'.intval($row['id']).'" /><input type="submit" value="End now" /></form> ';
				echo '<form method="post" action="'.htmlentities($self).'"><input type="hidden" name="action" value="extend" />'
					.'<input type="hidden" name="id" value="'.intval($row['id']).'" /><select name="duration">';
				foreach(self::DURATIONS as $value => $label){
					if ($value == 'custom'){continue;}
					echo '<option value="'.$value.'">'.htmlentities($label).'</option>';
				}
				echo '</select><input type="submit" value="Set end" /></form>';
			}
			echo '</td>';
			echo '</tr>';
		}
		echo '</table>';
	}

	//What an investigation found. Watch: its screenscrape.watch entries from the activity log,
	//shown here. Background requests: a button that opens the History page searched for them.
	private static function resultsLink($row, $self){
		if ($row['kind'] == 'watch'){
			return '<a href="'.htmlentities($self.'&results='.intval($row['id'])).'">View results</a>';
		}
		//the History page searches one day, or up to 14 days with a filter
		$from = date('Y-m-d', strtotime($row['starts']));
		$to = date('Y-m-d', min(strtotime($row['ends']), time()));
		if ($to < $from){$to = $from;}
		if ((strtotime($to) - strtotime($from)) / 86400 >= 14){$to = date('Y-m-d', strtotime($from.' +13 days'));}
		//its URL filter matches part of the address: a simple: site by its domain, a plain one
		//as it is; a regex: site cannot be passed, so the user alone is searched
		$site = $row['site'];
		if (substr($site, 0, 7) == 'simple:'){
			$site = substr($site, 7);
		} elseif (substr($site, 0, 6) == 'regex:'){
			$site = '';
		}
		//with neither, the History page will not search more than one day
		if ($row['username'] == '' && $site == ''){
			return '<span class="ended">search the History page by hand (a regex: site)</span>';
		}
		$fields = [
			'date' => $from,
			'enddate' => $to == $from ? '' : $to,
			'username' => $row['username'],
			'urlfilter' => $site,
			'showadvanced' => '1',
			'search' => 'Search',
		];
		$html = '<form method="post" action="/?route=Monitor\\Filterlog">';
		foreach($fields as $name => $value){
			$html .= '<input type="hidden" name="'.$name.'" value="'.htmlentities($value).'" />';
		}
		return $html.'<input type="submit" value="View results" /></form>';
	}

	//a watch investigation's entries: that student's hidden pages from its start to its end
	private function results($id, $self){
		$row = \OSM\Tools\DB::select('tbl_investigation', ['fields' => ['id' => $id]])[0] ?? null;
		echo '<p><a href="'.htmlentities($self).'">&larr; Investigations</a></p>';
		if ($row === null || $row['kind'] != 'watch'){
			echo '<p>No such watch investigation.</p>';
			return;
		}
		$limit = 500;
		$rows = \OSM\Tools\DB::selectRaw('SELECT timestamp, data FROM tbl_log'
			.' WHERE type = "screenscrape.watch" AND targetid = :username AND timestamp BETWEEN :starts AND :ends'
			.' ORDER BY id DESC LIMIT '.$limit,
			[':username' => $row['username'], ':starts' => $row['starts'], ':ends' => $row['ends']]);

		echo '<h2>Investigation #'.intval($row['id']).': hidden pages of '.htmlentities($row['username']).'</h2>';
		echo '<p>'.htmlentities($row['starts']).' to '.htmlentities($row['ends'])
			.($row['note'] != '' ? ' &middot; '.htmlentities($row['note']) : '').'</p>';
		if (empty($rows)){
			echo '<p>Nothing kept yet. Entries appear when the student has a page without a real address open '
				.'(<code>screenscrapeWatchURLs</code>) and page-text checks (screenscrape) are on for them.</p>';
			return;
		}
		echo '<p>'.count($rows).' entr'.(count($rows) == 1 ? 'y' : 'ies').', newest first'
			.(count($rows) == $limit ? ' (the newest '.$limit.'; see Admin &gt; View Log for the rest)' : '').'. '
			.'The same page is kept once an hour unless its words change.</p>';
		$devices = [];
		echo '<table class="results"><tr><th>Time</th><th>Address</th><th>Device</th><th>Words</th></tr>';
		foreach($rows as $r){
			$data = json_decode($r['data'], true);
			if (!is_array($data)){$data = [];}
			echo '<tr>';
			echo '<td>'.htmlentities($r['timestamp']).'</td>';
			echo '<td>'.htmlentities((string)($data['url'] ?? '')).'</td>';
			$device = (string)($data['deviceID'] ?? '');
			if (!isset($devices[$device])){$devices[$device] = $device == '' ? '' : ($this->niceName($device) ?: $device);}
			echo '<td>'.htmlentities($devices[$device]).'</td>';
			echo '<td class="words">'.htmlentities((string)($data['words'] ?? '')).'</td>';
			echo '</tr>';
		}
		echo '</table>';
	}

	//the end time for a duration choice, as a timestamp; 0 if it cannot be read
	private static function endsAt($duration, $until){
		switch($duration){
			case '1h': return time() + 3600;
			case 'today': return strtotime('today 23:59:59');
			case '1d': return time() + 86400;
			case '7d': return time() + 7 * 86400;
			case 'custom': return $until === '' ? 0 : (int)strtotime($until);
		}
		return 0;
	}

	//"3 h 20 min", "2 days"
	private static function left($seconds){
		if ($seconds >= 2 * 86400){return floor($seconds / 86400).' days';}
		if ($seconds >= 3600){return floor($seconds / 3600).' h '.floor(($seconds % 3600) / 60).' min';}
		return max(1, floor($seconds / 60)).' min';
	}
}
