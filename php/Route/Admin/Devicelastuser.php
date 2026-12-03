<?php
namespace OSM\Route\Admin;

class Devicelastuser extends \OSM\Tools\Route {
	public function action(){
		$this->requireLogin();

		//admin
		$valid = $_SESSION['admin'];

		//lab permission
		if (!$valid){
			$valid = count($this->myLabs()) > 0;
		}

		//oneroster permission
		if (!$valid){
			$rows = \OSM\Tools\DB::select('tbl_oneroster',[
				'fields' => [
					'role' => 'teacher',
					'email' => $_SESSION['email'],
				],
			]);
			$valid = count($rows) > 0;
		}

		//google classroom permission
		if (!$valid){
			$valid = count($_SESSION['userLabNames'] ?? []) > 0;
		}

		if (!$valid){
			$this->denyAccess();
		}

		$this->css = '
			.content {max-width:800px;margin:auto;padding-top:40px;}
		';

		$dayLookBack = intval(\OSM\Tools\Config::get('deviceLastUserLookback'));

		echo '<h2>Find Users for Device</h2>';
		echo '<p>Showing all users active on device within the last '.$dayLookBack.' days.</p>';

		$devices = $this->deviceNames();
		asort($devices);

		echo '<form method="post">';
		echo 'Device Search:<br /><input type="text" name="devicesearch" value="'.htmlentities($_POST['devicesearch'] ?? '').'" placeholder="serial, asset, annotated user, location, device id" />';
		echo ' <input type="submit" value="Search" />';
		echo '</form>';

		if (isset($_POST['devicesearch']) && $_POST['devicesearch'] != ''){
			$search = $_POST['devicesearch'];
			$matchingDevices = \OSM\Tools\DB::select('tbl_lab_device',[
				'where' => 'annotateduser LIKE :ds1 OR annotatedlocation LIKE :ds2 OR annotatedassetid LIKE :ds3 OR serialnumber LIKE :ds4 OR deviceid LIKE :ds5',
				'bindings' => [
					':ds1' => '%'.$search.'%',
					':ds2' => '%'.$search.'%',
					':ds3' => '%'.$search.'%',
					':ds4' => '%'.$search.'%',
					':ds5' => '%'.$search.'%',
				],
			]);

			if (empty($matchingDevices)){
				echo '<p>No devices found matching: '.htmlentities($search).'</p>';
			}

			//each user's most recent row on each matching device, for all the devices in one
			//query. Rows are added in time order, so a user's highest id on a device is their
			//latest visit, and its date, time and ip all come from that one row. (Taking
			//MAX(date) and MAX(time) separately could pair a date with a time from another day,
			//and give the ip of some other row.)
			$lastSeen = [];
			$deviceIDs = array_column($matchingDevices, 'deviceid');
			if (!empty($deviceIDs)){
				$bindings = [':days' => $dayLookBack];
				$placeholders = [];
				foreach(array_values($deviceIDs) as $i => $id){
					$placeholders[] = ':dev'.$i;
					$bindings[':dev'.$i] = $id;
				}
				$latestIDs = array_column(\OSM\Tools\DB::selectRaw('
					SELECT MAX(id) AS id
					FROM tbl_filter_log
					WHERE deviceid IN ('.implode(',', $placeholders).')
					AND date >= DATE_SUB(CURDATE(), INTERVAL :days DAY)
					GROUP BY deviceid, username
				', $bindings), 'id');

				if (!empty($latestIDs)){
					$idBindings = [];
					foreach(array_values($latestIDs) as $i => $id){
						$idBindings[':id'.$i] = $id;
					}
					$rows = \OSM\Tools\DB::selectRaw('
						SELECT deviceid, username, date, time, ip
						FROM tbl_filter_log
						WHERE id IN ('.implode(',', array_keys($idBindings)).')
						ORDER BY date DESC, time DESC, id DESC
					', $idBindings);
					foreach($rows as $row){
						$lastSeen[ $row['deviceid'] ][] = $row;
					}
				}
			}

			foreach($matchingDevices as $device){
				$deviceid = $device['deviceid'];
				$nicename = $devices[$deviceid] ?? $deviceid;
				echo '<hr />';
				echo '<b>Annotated Info:</b> '.htmlentities($nicename);
				echo '<br /><b>Device ID:</b> '.htmlentities($deviceid);

				$users = $lastSeen[$deviceid] ?? [];

				if (!empty($users)){
					echo '<br />';
					echo '<table>';
					echo '<tr><th>Username</th><th>Last Seen Date</th><th>Last Seen Time</th><th>IP</th></tr>';
					foreach($users as $row){
						echo '<tr>';
						echo '<td>'.htmlentities($row['username']).'</td>';
						echo '<td>'.htmlentities($row['date']).'</td>';
						echo '<td>'.htmlentities($row['time']).'</td>';
						echo '<td>'.htmlentities($row['ip']).'</td>';
						echo '</tr>';
					}
					echo '</table>';
				} else {
					echo '<br /><b>No activity found in the last '.$dayLookBack.' days</b>';
				}
			}

			\OSM\Tools\Log::add('admin.devicelastuser');
		}
	}
}
