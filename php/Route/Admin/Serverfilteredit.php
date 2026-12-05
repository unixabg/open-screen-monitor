<?php
namespace OSM\Route\Admin;

class Serverfilteredit extends \OSM\Tools\Route {
	public function action(){
		global $dataDir;

		$this->requireAdmin();

		$id = $_GET['id'] ?? '';
		$copyFrom = $_GET['copy'] ?? '';

		$data = [];
		if ($id != ''){
			$rows = \OSM\Tools\DB::select('tbl_filter_entry',['where'=>'id = :id','bindings'=>[':id'=>$id]]);
			if (isset($rows[0])){
				$data = $rows[0];
			}
		} elseif ($copyFrom != ''){
			$rows = \OSM\Tools\DB::select('tbl_filter_entry',['where'=>'id = :id','bindings'=>[':id'=>$copyFrom]]);
			if (isset($rows[0])){
				$data = $rows[0];
				unset($data['id']);
			}
		}

		if (isset($_POST['rule'])){
			$fields = [
				'enabled' => isset($_POST['rule']['enabled']) ? 1 : 0,
				'priority' => $_POST['rule']['priority'] ?? '',
				'url' => $_POST['rule']['url'] ?? '',
				'action' => $_POST['rule']['action'] ?? '',
				'resourceType' => $_POST['rule']['resourceType'] ?? '',
				'username' => $_POST['rule']['username'] ?? '',
				'subnet' => $_POST['rule']['subnet'] ?? '',
				'initiator' => $_POST['rule']['initiator'] ?? '',
				'appName' => $_POST['rule']['appName'] ?? '',
				'comment' => $_POST['rule']['comment'] ?? '',
			];
			//Rewrite to (REWRITE rules) comes with schema 11
			$hasRewrite = \OSM\Tools\DB::hasColumn('tbl_filter_entry', 'rewrite');
			if ($hasRewrite){
				$fields['rewrite'] = $_POST['rule']['rewrite'] ?? '';
			}
			//a space or tab left in a field (easy to type with Tab, or paste from a spreadsheet)
			//is invisible in the form but makes the rule never match: a Username of a lone tab
			//is not empty, so it is compared to every user's email and the rule is skipped
			foreach ($fields as $name => $value){
				if (is_string($value)){$fields[$name] = trim($value);}
			}

			//a REWRITE rule that cannot work is not saved: the form is shown again with why
			$errors = [];
			if ($fields['action'] == 'REWRITE'){
				if (!$hasRewrite){
					$errors[] = 'REWRITE rules need database schema 11 (Admin &gt; Upgrade).';
				} else {
					if (substr($fields['url'],0,6) != 'regex:'){
						$errors[] = 'A REWRITE rule&#039;s URL must be a regex: pattern; its groups ( ) are $1, $2.. in Rewrite to.';
					} else {
						try {
							$compiles = preg_match('/'.str_replace('/','\/',substr($fields['url'],6)).'/', '') !== false;
						} catch (\Throwable $e){
							$compiles = false;
						}
						if (!$compiles){$errors[] = 'The URL is not a valid regular expression.';}
					}
					//an address, or one starting with a group of the URL pattern (e.g. ${1}udm=14$2,
					//where group 1 is the start of the address); either way a result that is not
					//an http(s) address is ignored when the rule runs
					if (!preg_match('#^(https?://|\$[0-9]|\$\{[0-9]+\})#i', $fields['rewrite'] ?? '')){
						$errors[] = 'Rewrite to must start with https:// or http://, or with a group of the URL pattern such as ${1}.';
					}
				}
			}

			//every rule change goes to the admin log (with who made it, from the session) so a
			//rule that stops or starts blocking can be traced to the change and the admin
			if (!empty($errors)){
				//show the form again with what was entered
				$data = $fields + $data;
			} elseif ($id == ''){
				\OSM\Tools\DB::insert('tbl_filter_entry',$fields);
				$logData = $fields;
				if ($copyFrom != ''){$logData['copiedFrom'] = $copyFrom;}
				\OSM\Tools\Log::add('filter.rule.add', \OSM\Tools\DB::lastInsertId(), $logData);
			} else {
				\OSM\Tools\DB::update('tbl_filter_entry',['id'=>$id],$fields);
				//only the fields that changed, before and after; a save with no change (done
				//to rebuild the filter cache) is not logged
				$changes = [];
				foreach ($fields as $name => $value){
					$before = $data[$name] ?? null;
					if ((string)$before !== (string)$value){
						$changes[$name] = ['before' => $before, 'after' => $value];
					}
				}
				if (!empty($changes)){
					\OSM\Tools\Log::add('filter.rule.edit', $id, ['url' => $fields['url'], 'changes' => $changes]);
				}
			}

			if (empty($errors)){
				\OSM\Tools\Config::refreshFilter();

				header('Location: /?route=Admin\\Serverfilter');
				die();
			}
		}


		echo "<h2>Server Filter Rule Edit</h2>";
		echo "<hr />";

		$this->css = '
			.form {margin:auto;width:500px;}
			.form h1 {text-align:center;}
			.form table {width:100%;}
			table.info {margin:auto;}
			table.data {margin:auto;padding:10px;width:100%;}
			tr.section td {padding:40px;text-align:center;font-weight:bold;}
		';

		echo '<div class="form">';
		echo '<form method="post">';
		if ($id != ''){
			echo '<h1>Edit Rule '.htmlentities($id).'</h1>';
		} elseif ($copyFrom != ''){
			echo '<h1>Add Rule (copy of rule '.htmlentities($copyFrom).')</h1>';
		} else {
			echo '<h1>Add Rule</h1>';
		}
		if (!empty($errors ?? [])){
			echo '<p style="color:#b00;font-weight:bold;">Not saved: '.implode('<br />', $errors).'</p>';
		}
		echo '<table>';
		echo '<tr><td>Enabled</td><td><input name="rule[enabled]" type="checkbox" '.(($data['enabled'] ?? '') == 1 ? 'checked="checked"' : '').' /></td></tr>';
		echo '<tr><td>Priority</td><td><input name="rule[priority]" type="number" value="'.htmlentities($data['priority'] ?? '').'" /></td></tr>';
		echo '<tr><td>URL</td><td><input name="rule[url]" value="'.htmlentities($data['url'] ?? '').'" /></td></tr>';
		echo '<tr><td>Resource Type</td><td><select name="rule[resourceType]"><option></option>';
			foreach( [...\OSM\Tools\Config::get('filterResourceTypes'), 'SCREENSCRAPE'] as $value){
				echo '<option value="'.$value.'" '.($value == ($data['resourceType'] ?? '') ? 'selected':'').' >'.$value.'</option>';
			}
			echo '</select></td></tr>';
		echo '<tr><td>Action</td><td><select name="rule[action]"><option></option>';
			foreach(['ALLOW','BLOCK','BLOCKPAGE','BLOCKNOTIFY','REWRITE','TRIGGER','TRIGGER_EXEMPT'] as $value){
				echo '<option value="'.$value.'" '.($value == ($data['action'] ?? '') ? 'selected':'').' >'.$value.'</option>';
			}
			echo '</select></td></tr>';
		if (\OSM\Tools\DB::hasColumn('tbl_filter_entry', 'rewrite')){
			echo '<tr><td>Rewrite to</td><td><input name="rule[rewrite]" style="width:100%;" placeholder="REWRITE only, e.g. https://new.example.com/$1" value="'.htmlentities($data['rewrite'] ?? '').'" /></td></tr>';
		}
		echo '<tr><td>Username</td><td><input name="rule[username]" value="'.htmlentities($data['username'] ?? '').'" /></td></tr>';
		echo '<tr><td>Subnet</td><td><input name="rule[subnet]" maxlength="18" value="'.htmlentities($data['subnet'] ?? '').'" /></td></tr>';
		echo '<tr><td>Initiator</td><td><input name="rule[initiator]" value="'.htmlentities($data['initiator'] ?? '').'" /></td></tr>';
		echo '<tr><td>App Name</td><td><input name="rule[appName]" value="'.htmlentities($data['appName'] ?? '').'" /></td></tr>';
		echo '<tr><td>Comment</td><td><textarea name="rule[comment]">'.htmlentities($data['comment'] ?? '').'</textarea></td></tr>';
		echo '<tr><td></td><td><input type="submit" /></td>';
		echo '</table>';
		echo '</form>';
		echo '</div>';


		echo '<hr />';
		echo '<h2>Field Reference</h2>';
		echo '<table class="info">';

		// ENABLED
		echo '<tr class="section"><td colspan="2">Enabled</td></tr>';
		echo '<tr><th>Purpose</th><td>Toggle rule on or off without deleting it.</td></tr>';
		echo '<tr><th>With an App Name</th><td>Enabled means <i>offered to teachers</i>: the app is listed in the monitor&#039;s Web Filter and applies to the classes that turned it on. Disabled withdraws it from every class; the classes&#039; choices are kept, so enabling it again restores it for them.</td></tr>';

		// PRIORITY
		echo '<tr class="section"><td colspan="2">Priority</td></tr>';
		echo '<tr><th>Purpose</th><td>Rules are evaluated in descending priority order. Higher number = evaluated first. First matching rule wins for ALLOW/BLOCK actions. All matching TRIGGER rules fire.</td></tr>';
		echo '<tr><th>Examples</th><td><ul><li><code>20</code> — evaluated before priority 10</li><li>Leave blank to use the default priority</li></ul></td></tr>';

		// URL
		echo '<tr class="section"><td colspan="2">URL</td></tr>';
		echo '<tr><th>Purpose</th><td>The URL pattern to match against the request. Three matching modes are supported.</td></tr>';
		echo '<tr><th>Modes</th><td><ul>';
		echo '<li><b>Substring (default)</b> — matches if the URL starts with the value.<br /><code>https://example.com</code> matches <code>https://example.com/any/path</code></li>';
		echo '<li><b>simple:</b> — matches the domain and any subdomain, ignoring path.<br /><code>simple:example.com</code> matches <code>https://www.example.com/page</code></li>';
		echo '<li><b>regex:</b> — full regular expression match against the URL.<br /><code>regex:.*\.example\.com.*</code> matches any URL containing <code>.example.com</code></li>';
		echo '<li>Leave blank to match all URLs (use with Username or Resource Type to scope).</li>';
		echo '</ul></td></tr>';
		echo '<tr><th>Examples</th><td><ul>';
		echo '<li><code>https://youtube.com</code> — block all YouTube</li>';
		echo '<li><code>simple:google.com</code> — allow Google and all subdomains</li>';
		echo '<li><code>regex:.*\.googleapis\.com.*</code> — match any googleapis subdomain</li>';
		echo '</ul></td></tr>';

		// RESOURCE TYPE
		echo '<tr class="section"><td colspan="2">Resource Type</td></tr>';
		echo '<tr><th>Purpose</th><td>Limits the rule to a specific type of browser request. Leave blank to use the default filter types from config.</td></tr>';
		echo '<tr><th>Values</th><td><ul>';
		echo '<li><b>(blank)</b> — uses <code>filterviaserverDefaultFilterTypes</code> from config (typically main_frame, sub_frame, xmlhttprequest)</li>';
		echo '<li><b>main_frame</b> — top-level page navigations only</li>';
		echo '<li><b>sub_frame</b> — iframes and embedded frames</li>';
		echo '<li><b>xmlhttprequest</b> — AJAX/API requests</li>';
		echo '<li><b>websocket</b> — WebSocket connections (<code>ws://</code>, <code>wss://</code>), which browser-based Linux, VMs and web proxies use to reach the internet. Only checked when <code>filterResourceTypes</code> includes <code>websocket</code>. Use a <code>regex:</code> URL: <code>simple:</code> matches only http(s) addresses. A blank Resource Type never covers websocket.</li>';
		echo '<li><b>image, media, script, stylesheet</b> — specific asset types</li>';
		echo '<li><b>SCREENSCRAPE</b> — page text content scan instead of URL match. Used with BLOCKPAGE or TRIGGER actions.</li>';
		echo '</ul></td></tr>';

		// ACTION
		echo '<tr class="section"><td colspan="2">Action</td></tr>';
		echo '<tr><th>ALLOW</th><td>Explicitly allow the URL. Stops further rule evaluation. Use to whitelist within a defaultdeny group.</td></tr>';
		echo '<tr><th>BLOCK</th><td>Silently cancel the request. No redirect, no notification.</td></tr>';
		echo '<tr><th>BLOCKPAGE</th><td>Redirect the tab to the OSM block page showing the blocked URL and the rule&#039;s Comment as the reason. Also used with SCREENSCRAPE to block and redirect when a keyword is found on a page.</td></tr>';
		echo '<tr><th>BLOCKNOTIFY</th><td>Cancel the request and show a Chrome notification. No redirect.</td></tr>';
		echo '<tr><th>REWRITE</th><td>Send a matching request to another address, made from the request&#039;s address: the URL (a <code>regex:</code> pattern) is applied to it with <b>Rewrite to</b> as the replacement, so <code>$1</code>, <code>$2</code>.. are the pattern&#039;s groups <code>( )</code>. <b>Examples:</b> URL <code>regex:^https://old\.example\.com/(.*)</code>, Rewrite to <code>https://new.example.com/$1</code>; Google AI Mode to the plain Web results: URL <code>regex:(?i)^(https://www\.google\.[a-z.]+/search\?(?:[^#]*&amp;)?)udm=50(&amp;|#|$)</code>, Rewrite to <code>${1}udm=14$2</code>. The request is allowed unchanged instead when the result is not an http(s) address, is the same address, or would match the rule again (which would loop). With an App Name it is a <b>Block for this class</b> option. Needs schema 11.</td></tr>';
		echo '<tr><th>TRIGGER</th><td>Send an alert email when the URL is visited or a screenscrape keyword is found. Does not block. Set App Name to the destination email address.</td></tr>';
		echo '<tr><th>TRIGGER_EXEMPT</th><td>Stop TRIGGER processing for this URL. Useful to suppress alerts for specific URLs that would otherwise match a broader TRIGGER rule.</td></tr>';

		// USERNAME
		echo '<tr class="section"><td colspan="2">Username</td></tr>';
		echo '<tr><th>Purpose</th><td>Limit the rule to a specific user or pattern of users. Leave blank to apply to all users.</td></tr>';
		echo '<tr><th>Modes</th><td><ul>';
		echo '<li><b>Exact match</b> — <code>student@example.com</code></li>';
		echo '<li><b>regex:</b> — <code>regex:.*@example\.com$</code> matches all users in the domain</li>';
		echo '</ul></td></tr>';

		// SUBNET
		echo '<tr class="section"><td colspan="2">Subnet</td></tr>';
		echo '<tr><th>Purpose</th><td>Limit the rule to devices on a specific network. Leave blank to apply to all networks.</td></tr>';
		echo '<tr><th>Examples</th><td><ul><li><code>192.168.1.0/24</code> — match a /24 subnet</li><li><code>10.0.0.0/8</code> — match a /8 subnet</li></ul></td></tr>';

		// INITIATOR
		echo '<tr class="section"><td colspan="2">Initiator</td></tr>';
		echo '<tr><th>Purpose</th><td>Meaning depends on the Action selected.</td></tr>';
		echo '<tr><th>For ALLOW / BLOCK / BLOCKPAGE / BLOCKNOTIFY</th><td>The URL of the page that initiated the request. Use to scope a rule to requests made by a specific page.<br />';
		echo 'Supports <code>regex:</code> prefix. Leave blank to match any initiator.<br />';
		echo '<b>Example:</b> <code>regex:.*youtube\.com.*</code> — only apply rule when request comes from a YouTube page.</td></tr>';
		echo '<tr><th>For TRIGGER / TRIGGER_EXEMPT with SCREENSCRAPE</th><td>Defines the keyword(s) and count threshold for page text scanning.<br />';
		echo 'Format: <code>count,word1|word2|wordN</code><br />';
		echo '<ul>';
		echo '<li><code>2,the</code> — trigger if "the" appears 2 or more times</li>';
		echo '<li><code>1,tiger|lion|cougar</code> — trigger if any single word appears 1 or more times</li>';
		echo '<li><code>7,tiger|lion|cougar</code> — trigger if any single word appears 7 or more times</li>';
		echo '</ul></td></tr>';

		// APP NAME
		echo '<tr class="section"><td colspan="2">App Name</td></tr>';
		echo '<tr><th>For TRIGGER</th><td>The email address to send the alert to when the rule fires.<br /><b>Example:</b> <code>support@example.com</code></td></tr>';
		echo '<tr><th>For ALLOW (apps a class can allow)</th><td>Makes the rule part of an app teachers can tick under <b>Apps</b> in the monitor&#039;s Web Filter. It applies only to classes that ticked the app, and only in &quot;Allow only selected apps&quot; mode. Rules with the same App Name form one app.</td></tr>';
		echo '<tr><th>For BLOCK / BLOCKPAGE / BLOCKNOTIFY (things a class can block)</th><td>Makes the rule part of an option teachers can tick under <b>Block for this class</b> in the monitor&#039;s Web Filter, in either mode. It applies only to classes that ticked it. Leave App Name empty to block for everyone. <b>Example:</b> <code>Google AI Mode</code></td></tr>';

		// COMMENT
		echo '<tr class="section"><td colspan="2">Comment</td></tr>';
		echo '<tr><th>Purpose</th><td>Note for admin reference. Not used in rule evaluation. For BLOCKPAGE rules it is shown to the user on the block page as the reason (the URL pattern is not shown), so write it for students, e.g. <code>Adult content</code>.</td></tr>';

		// EXAMPLES
		echo '<tr class="section"><td colspan="2">Common Rule Examples</td></tr>';
		echo '<tr><th>Block YouTube for all users</th><td>URL: <code>https://youtube.com</code> | Action: <code>BLOCKPAGE</code></td></tr>';
		echo '<tr><th>Allow Google for all users</th><td>URL: <code>simple:google.com</code> | Action: <code>ALLOW</code></td></tr>';
		echo '<tr><th>Block a site for one user</th><td>URL: <code>https://reddit.com</code> | Action: <code>BLOCKPAGE</code> | Username: <code>student@example.com</code></td></tr>';
		echo '<tr><th>Alert on keyword in page text</th><td>Resource Type: <code>SCREENSCRAPE</code> | Action: <code>TRIGGER</code> | Username: <code>regex:.*@example\.com$</code> | Initiator: <code>1,badword|otherword</code> | App Name: <code>admin@example.com</code></td></tr>';
		echo '<tr><th>Block page containing keyword</th><td>Resource Type: <code>SCREENSCRAPE</code> | Action: <code>BLOCKPAGE</code> | Initiator: <code>3,badword</code></td></tr>';
		echo '<tr><th>Suppress trigger for specific URL</th><td>URL: <code>https://safepage.com</code> | Action: <code>TRIGGER_EXEMPT</code> | Priority: higher number than the TRIGGER rule</td></tr>';

		echo '</table>';

	}
}
