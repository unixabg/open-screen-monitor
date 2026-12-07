<?php
namespace OSM\Route\Admin;

class Serverfilter extends \OSM\Tools\Route {
	public function action(){
		global $dataDir;

		$this->requireAdmin();
		if (count($_POST) > 0){
			$action = $_POST['action'] ?? '';
			foreach(($_POST['rules']??[]) as $id){
				//the rule as it was, for the admin log: all of it for a delete, so a deleted
				//rule can be put back from the log entry
				$rows = \OSM\Tools\DB::select('tbl_filter_entry',['where'=>'id = :id','bindings'=>[':id'=>$id]]);
				$rule = $rows[0] ?? null;
				if ($rule === null){continue;}

				if ($action == 'Delete'){
					\OSM\Tools\Log::add('filter.rule.delete', $id, $rule);
					\OSM\Tools\DB::delete('tbl_filter_entry',['fields'=>['id'=>$id]]);
				}
				if ($action == 'Enable'){
					if ($rule['enabled'] != 1){
						\OSM\Tools\Log::add('filter.rule.enable', $id, ['url' => $rule['url'], 'action' => $rule['action'], 'comment' => $rule['comment']]);
					}
					\OSM\Tools\DB::update('tbl_filter_entry',['id'=>$id],['enabled'=>'1']);
				}
				if ($action == 'Disable'){
					if ($rule['enabled'] == 1){
						\OSM\Tools\Log::add('filter.rule.disable', $id, ['url' => $rule['url'], 'action' => $rule['action'], 'comment' => $rule['comment']]);
					}
					\OSM\Tools\DB::update('tbl_filter_entry',['id'=>$id],['enabled'=>'0']);
				}
			}

			\OSM\Tools\Config::refreshFilter();

			header('Location: /?route=Admin\\Serverfilter');
			die();
		}


		echo '<h2>Server Filter List</h2>';
		echo '<a href="/?route=Admin\\Serverfilteredit&id=">Add Rule</a>';
		echo '<hr />';

		$this->css = '
			.form {margin:auto;width:500px;}
			.form h1 {text-align:center;}
			.form table {width:100%;}
			table.info {margin:auto;}
			table.data {margin:auto;padding:10px;width:100%;font-size:12px;table-layout:fixed;}
			table.data th, table.data td {padding:4px 6px;}
			table.data td.truncate {overflow:hidden;text-overflow:ellipsis;white-space:nowrap;}
			tr.section td {padding:40px;text-align:center;font-weight:bold;}
			table.data td.scope-app {color:#1565c0;}
			table.data td.scope-off {color:#888;}
			.rulenote {max-width:1100px;margin:0 auto 10px auto;font-size:13px;}
		';

		echo '<h2 style="text-align:center;">Rules</h2>';
		echo '<div class="rulenote"><b>Who a rule applies to</b> is shown under <b>Applies to</b>. '
			.'A rule <b>without an App Name</b> applies to everyone (or the users its Username matches) while it is enabled. '
			.'A rule <b>with an App Name</b> is an app teachers can turn on for a class in the monitor&#039;s Web Filter: '
			.'ALLOW rules under <i>Apps</i> (only in &quot;Allow only selected apps&quot; mode), blocking rules under <i>Block for this class</i> (either mode). '
			.'It applies only to the classes that turned it on, so for these <b>Enabled</b> means <i>offered to teachers</i>: '
			.'disabling one withdraws it from every class until it is enabled again (the classes&#039; choices are kept). '
			.'TRIGGER rules use App Name for the alert email address instead.</div>';

		//how many classes have each app turned on
		$appClasses = [];
		foreach (\OSM\Tools\DB::selectRaw('SELECT appName, COUNT(DISTINCT filterID) AS c FROM tbl_filter_entry_group GROUP BY appName') as $app){
			$appClasses[$app['appName']] = intval($app['c']);
		}
		echo '<form method="post">';
		echo '<table class="data">';
		echo '<colgroup>';
		echo '<col style="width:2%;">';
		echo '<col style="width:3%;">';
		echo '<col style="width:4%;">';
		echo '<col style="width:4%;">';
		echo '<col style="width:6%;">';
		echo '<col style="width:10%;">';
		echo '<col style="width:10%;">';
		echo '<col style="width:15%;">';
		echo '<col style="width:6%;">';
		echo '<col style="width:10%;">';
		echo '<col style="width:6%;">';
		echo '<col style="width:11%;">';
		echo '<col style="width:9%;">';
		echo '<col style="width:4%;">';
		echo '</colgroup>';
		echo '<tr><th></th><th>ID</th><th>Priority</th><th>Enabled</th><th>Action</th><th>App Name</th><th>Applies to</th><th>URL</th><th>Resource Type</th><th>Username</th><th>Subnet</th><th>Initiator</th><th>Comment</th><th></th></tr>';
		$rows = \OSM\Tools\DB::select('tbl_filter_entry',['order'=>'priority desc, appName asc, id asc']);
		foreach($rows as $row){
			echo '<tr>';
			echo '<td><input type="checkbox" name="rules[]" value="'.$row['id'].'" /></td>';
			//the rule id, as used in the admin log (filter.rule.* entries target it)
			echo '<td>'.htmlentities($row['id']).'</td>';
			echo '<td>'.htmlentities($row['priority']).'</td>';
			echo '<td>'.htmlentities($row['enabled']).'</td>';
			echo '<td>'.htmlentities($row['action']).'</td>';
			echo '<td>'.htmlentities($row['appName']).'</td>';
			[$scope, $scopeClass] = self::appliesTo($row, $appClasses);
			echo '<td class="'.$scopeClass.'">'.htmlentities($scope).'</td>';
			//a REWRITE rule's URL cell also shows where it sends requests
			$urlText = $row['url'].(($row['action'] == 'REWRITE' && ($row['rewrite'] ?? '') != '') ? ' → '.$row['rewrite'] : '');
			echo '<td class="truncate" title="'.htmlentities($urlText).'">'.htmlentities($urlText).'</td>';
			echo '<td>'.htmlentities($row['resourceType']).'</td>';
			echo '<td>'.htmlentities($row['username']).'</td>';
			echo '<td>'.htmlentities($row['subnet']).'</td>';
			echo '<td class="truncate" title="'.htmlentities($row['initiator']).'">'.htmlentities($row['initiator']).'</td>';
			echo '<td class="truncate" title="'.htmlentities($row['comment']).'">'.htmlentities($row['comment']).'</td>';
			echo '<td><a href="/?route=Admin\\Serverfilteredit&id='.htmlentities($row['id']).'">Edit</a> | <a href="/?route=Admin\\Serverfilteredit&copy='.htmlentities($row['id']).'">Copy</a></td>';
			echo '</tr>';
		}
		echo '<tr><td colspan="15" style="text-align:center;"><input type="submit" name="action" value="Enable" /> <input type="submit" name="action" value="Disable" /> <input type="submit" name="action" value="Delete" /></td></tr>';
		echo '</table>';
		echo '</form>';
	}

	//who a rule applies to, in words, for the rule list: [text, css class]
	private static function appliesTo($row, $appClasses){
		$enabled = $row['enabled'] == 1;
		$users = $row['username'] != '' ? 'Users matching Username' : 'Everyone';
		if (in_array($row['action'], ['TRIGGER','TRIGGER_EXEMPT'])){
			if (!$enabled){return ['Off', 'scope-off'];}
			if ($row['action'] == 'TRIGGER'){
				return [$users.'; alert to '.($row['appName'] != '' ? $row['appName'] : '(no address)'), ''];
			}
			return [$users, ''];
		}
		if ($row['appName'] != ''){
			$using = $appClasses[$row['appName']] ?? 0;
			$classes = $using.' class'.($using == 1 ? '' : 'es');
			if (!$enabled){return ['Not offered to teachers ('.$classes.' had it on)', 'scope-off'];}
			$where = $row['action'] == 'ALLOW' ? 'App' : ($row['action'] == 'REWRITE' ? 'Rewrite option' : 'Block option');
			return [$where.' for classes: '.$classes.' using it', 'scope-app'];
		}
		if (!$enabled){return ['Off', 'scope-off'];}
		return [$users, ''];
	}
}
