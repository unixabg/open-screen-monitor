<?php
namespace OSM\Route\Admin;

//Admin > Announcements: messages shown at the top of the home page to the users they are
//meant for, until each user dismisses them (see Tools\Announcements). Changes are logged as
//announcement.add, .edit, .delete, .enable and .disable.
class Announcements extends \OSM\Tools\Route {
	public function action(){
		$this->requireAdmin();

		$self = '/?route=Admin\\Announcements';

		//the tables come with schema 9
		try {
			\OSM\Tools\DB::selectRaw('SELECT 1 FROM tbl_announcement LIMIT 1');
			\OSM\Tools\DB::selectRaw('SELECT 1 FROM tbl_announcement_dismissed LIMIT 1');
		} catch (\Throwable $e){
			echo '<h2>Announcements</h2>';
			echo '<p>Announcements need database schema 9. <a href="/?route=Admin\\Upgrade">Update the database schema</a> first.</p>';
			return;
		}

		$errors = [];
		$form = null;
		$action = $_POST['action'] ?? '';

		if ($action == 'save'){
			$id = intval($_POST['id'] ?? 0);
			$fields = [
				'enabled' => isset($_POST['enabled']) ? 1 : 0,
				'audience' => ($_POST['audience'] ?? '') == 'admins' ? 'admins' : 'all',
				'username' => trim($_POST['username'] ?? ''),
				'message' => trim(str_replace("\r\n", "\n", $_POST['message'] ?? '')),
				'startDate' => trim($_POST['startDate'] ?? ''),
				'endDate' => trim($_POST['endDate'] ?? ''),
			];
			if ($fields['message'] == ''){$errors[] = 'Write a message.';}
			foreach (['startDate' => 'Start date', 'endDate' => 'End date'] as $name => $label){
				if ($fields[$name] == ''){$fields[$name] = null; continue;}
				$date = \DateTime::createFromFormat('!Y-m-d', $fields[$name]);
				if (!$date || $date->format('Y-m-d') != $fields[$name]){$errors[] = $label.' is not a date.';}
			}
			if ($fields['startDate'] !== null && $fields['endDate'] !== null && $fields['endDate'] < $fields['startDate']){
				$errors[] = 'The end date is before the start date.';
			}
			if (!\OSM\Tools\Announcements::validPattern($fields['username'])){
				$errors[] = 'The Usernames pattern is not a valid regular expression.';
			}

			if (empty($errors)){
				if ($id == 0){
					$fields['createdBy'] = $_SESSION['email'] ?? '';
					\OSM\Tools\DB::insert('tbl_announcement', $fields);
					\OSM\Tools\Log::add('announcement.add', \OSM\Tools\DB::lastInsertId(), $fields);
				} else {
					$before = \OSM\Tools\DB::select('tbl_announcement', ['fields' => ['id' => $id]])[0] ?? null;
					if ($before !== null){
						\OSM\Tools\DB::update('tbl_announcement', ['id' => $id], $fields);
						$changes = [];
						foreach ($fields as $name => $value){
							if ((string)($before[$name] ?? '') !== (string)$value){
								$changes[$name] = ['before' => $before[$name], 'after' => $value];
							}
						}
						$showAgain = isset($_POST['showAgain']);
						if ($showAgain){
							\OSM\Tools\DB::delete('tbl_announcement_dismissed', ['fields' => ['announcementid' => $id]]);
						}
						if (!empty($changes) || $showAgain){
							\OSM\Tools\Log::add('announcement.edit', $id, ['changes' => $changes, 'showAgain' => $showAgain]);
						}
					}
				}
				header('Location: '.$self);
				die();
			}
			//show the form again with what was entered
			$form = $fields + ['id' => $id];
		}

		if (in_array($action, ['delete','enable','disable'])){
			$id = intval($_POST['id'] ?? 0);
			$row = \OSM\Tools\DB::select('tbl_announcement', ['fields' => ['id' => $id]])[0] ?? null;
			if ($row !== null){
				if ($action == 'delete'){
					\OSM\Tools\DB::delete('tbl_announcement_dismissed', ['fields' => ['announcementid' => $id]]);
					\OSM\Tools\DB::delete('tbl_announcement', ['fields' => ['id' => $id]]);
					//all of it, so it can be put back from the log
					\OSM\Tools\Log::add('announcement.delete', $id, $row);
				} elseif (($action == 'enable') != ($row['enabled'] == 1)){
					\OSM\Tools\DB::update('tbl_announcement', ['id' => $id], ['enabled' => $action == 'enable' ? 1 : 0]);
					\OSM\Tools\Log::add('announcement.'.$action, $id, ['message' => self::shorten($row['message'], 200)]);
				}
			}
			header('Location: '.$self);
			die();
		}

		//editing: ?id=
		if ($form === null && isset($_GET['id'])){
			$form = \OSM\Tools\DB::select('tbl_announcement', ['fields' => ['id' => intval($_GET['id'])]])[0] ?? null;
		}
		if ($form === null){
			$form = ['id' => 0, 'enabled' => 1, 'audience' => 'all', 'username' => '', 'message' => '', 'startDate' => null, 'endDate' => null];
		}

		$this->css = '
			.content {max-width:1100px;margin:auto;padding-top:20px;}
			form.edit {background:#f7f7f7;border:1px solid #ddd;padding:16px;margin-bottom:24px;}
			form.edit label {display:block;margin-top:10px;font-weight:bold;}
			form.edit textarea {width:100%;height:110px;box-sizing:border-box;}
			form.edit input[type=text] {width:60%;}
			form.edit .help {color:#555;font-size:0.9em;font-weight:normal;}
			.errors {color:#b00;font-weight:bold;}
			table.list {width:100%;}
			table.list td {padding:8px;vertical-align:top;}
			table.list form {display:inline;margin:0;}
			.status-showing {color:#2e7d32;font-weight:bold;}
			.status-other {color:#777;}
		'.\OSM\Tools\Announcements::CSS;

		echo '<h2>Announcements</h2>';
		echo '<p>Shown at the top of the home page to the users they are meant for, until each user dismisses them.</p>';

		$editing = intval($form['id']) > 0;
		echo '<form class="edit" method="post" action="'.htmlentities($self).'">';
		echo '<h3 style="margin-top:0;">'.($editing ? 'Edit announcement '.intval($form['id']) : 'New announcement').'</h3>';
		if (!empty($errors)){
			echo '<p class="errors">'.implode('<br />', array_map('htmlentities', $errors)).'</p>';
		}
		echo '<input type="hidden" name="action" value="save" />';
		echo '<input type="hidden" name="id" value="'.intval($form['id']).'" />';
		echo '<label>Message <span class="help">plain text; web addresses become links</span></label>';
		echo '<textarea name="message" maxlength="5000" required>'.htmlentities($form['message'] ?? '').'</textarea>';
		echo '<label>Show to</label>';
		echo '<select name="audience">';
		echo '<option value="all"'.(($form['audience'] ?? '') != 'admins' ? ' selected' : '').'>Everyone who signs in to OSM</option>';
		echo '<option value="admins"'.(($form['audience'] ?? '') == 'admins' ? ' selected' : '').'>Admins only</option>';
		echo '</select>';
		echo '<label>Usernames <span class="help">optional; narrows who sees it, like a filter rule&#039;s Username: an exact email, or regex:pattern (e.g. <code>regex:^[a-z]</code> for usernames starting with a letter)</span></label>';
		echo '<input type="text" name="username" value="'.htmlentities($form['username'] ?? '').'" />';
		echo '<label>Dates <span class="help">optional; shown from the start date through the end date</span></label>';
		echo '<input type="date" name="startDate" value="'.htmlentities($form['startDate'] ?? '').'" /> to ';
		echo '<input type="date" name="endDate" value="'.htmlentities($form['endDate'] ?? '').'" />';
		echo '<label><input type="checkbox" name="enabled"'.(($form['enabled'] ?? 1) ? ' checked' : '').' /> Enabled</label>';
		if ($editing){
			echo '<label><input type="checkbox" name="showAgain" /> Show it again to users who dismissed it</label>';
		}
		echo '<p><input type="submit" value="'.($editing ? 'Save' : 'Add').'" />';
		if ($editing){echo ' <a href="'.htmlentities($self).'">Cancel</a>';}
		echo '</p>';
		echo '</form>';

		//the list
		$rows = \OSM\Tools\DB::selectRaw('SELECT * FROM tbl_announcement ORDER BY id DESC');
		$dismissed = [];
		foreach (\OSM\Tools\DB::selectRaw('SELECT announcementid, COUNT(*) AS c FROM tbl_announcement_dismissed GROUP BY announcementid') as $row){
			$dismissed[$row['announcementid']] = $row['c'];
		}
		if (empty($rows)){
			echo '<p>No announcements yet.</p>';
			return;
		}

		$today = date('Y-m-d');
		echo '<table class="list">';
		echo '<tr><th>ID</th><th>Status</th><th>Show to</th><th>Dates</th><th>Message</th><th>Dismissed by</th><th></th></tr>';
		foreach ($rows as $row){
			if ($row['enabled'] != 1){
				$status = 'Disabled';
			} elseif ($row['startDate'] !== null && $row['startDate'] > $today){
				$status = 'Scheduled';
			} elseif ($row['endDate'] !== null && $row['endDate'] < $today){
				$status = 'Ended';
			} else {
				$status = 'Showing';
			}
			$audience = $row['audience'] == 'admins' ? 'Admins only' : 'Everyone';
			if ($row['username'] != ''){$audience .= '<br /><code>'.htmlentities($row['username']).'</code>';}
			$dates = ($row['startDate'] ?? '…').' to '.($row['endDate'] ?? '…');
			if ($row['startDate'] === null && $row['endDate'] === null){$dates = 'always';}

			echo '<tr>';
			echo '<td>'.intval($row['id']).'</td>';
			echo '<td class="'.($status == 'Showing' ? 'status-showing' : 'status-other').'">'.$status.'</td>';
			echo '<td>'.$audience.'</td>';
			echo '<td>'.htmlentities($dates).'</td>';
			echo '<td>'.\OSM\Tools\Announcements::format($row['message'])
				.'<div class="meta" style="color:#777;font-size:0.85em;">by '.htmlentities($row['createdBy']).', '.htmlentities($row['created']).'</div></td>';
			echo '<td>'.intval($dismissed[$row['id']] ?? 0).' user(s)</td>';
			echo '<td style="white-space:nowrap;">';
			echo '<a href="'.htmlentities($self.'&id='.intval($row['id'])).'">Edit</a> ';
			foreach ([($row['enabled'] == 1 ? 'disable' : 'enable'), 'delete'] as $button){
				echo '<form method="post" action="'.htmlentities($self).'">'
					.'<input type="hidden" name="action" value="'.$button.'" />'
					.'<input type="hidden" name="id" value="'.intval($row['id']).'" />'
					.'<input type="submit" value="'.ucfirst($button).'"'
					.($button == 'delete' ? ' onclick="return confirm(&quot;Delete announcement '.intval($row['id']).'?&quot;);"' : '')
					.' /></form> ';
			}
			echo '</td>';
			echo '</tr>';
		}
		echo '</table>';
	}
}
