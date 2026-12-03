<?php
namespace OSM\Route\Admin;

class Syncdevices extends \OSM\Tools\Route {
	public function action(){
		global $dataDir;

		$this->requireAdmin();
		$this->requireCurrentGoogle();

		//sync devices
		$context = stream_context_create(['http'=>[
			'method'=>'GET',
			'header'=>'Authorization: Bearer '.$_SESSION['token']->access_token,
		]]);

		//links below are a reference for request and response, which is used to populate the devices.tsv
		//https://developers.google.com/admin-sdk/directory/v1/reference/chromeosdevices/get
		//https://developers.google.com/admin-sdk/directory/v1/reference/chromeosdevices#resource
		$url = 'https://www.googleapis.com/admin/directory/v1/customer/my_customer/devices/chromeos?projection=full&maxResults=100';
		$data = file_get_contents($url, false, $context);
		$devices = [];
		if ($data !== false) {
			$syncedTimestamp = date('Y-m-d H:i:s');
			while($data !== false){
				$data = json_decode($data,true);
				foreach($data['chromeosdevices'] as $device){
					if ($device['status'] != 'ACTIVE') {continue;}

					$devices[] = [
						'deviceid' => $device['deviceId'],
						'path' => $device['orgUnitPath'],
						'annotateduser' => trim($device['annotatedUser'] ?? ''),
						'annotatedlocation' => trim($device['annotatedLocation'] ?? ''),
						'annotatedassetid' => trim($device['annotatedAssetId'] ?? ''),
						'lastSynced'=>$syncedTimestamp,
						'serialnumber' => trim($device['serialNumber'] ?? ''),
					];
				}

				if (!isset($data['nextPageToken']) || $data['nextPageToken'] == '') {break;}

				//get the next page
				$data = file_get_contents($url.'&pageToken='.urlencode($data['nextPageToken']), false, $context);
			}
			//one transaction for the whole fleet: one commit, not one per device, and no
			//moment where some devices are updated and the old ones not yet removed
			\OSM\Tools\DB::beginTransaction();
			try {
				foreach ($devices as $device) {
					\OSM\Tools\DB::upsert('tbl_lab_device',$device);
				}
				\OSM\Tools\DB::delete('tbl_lab_device',[
					'where'=>'lastSynced <> :lastSynced',
					'bindings'=>[':lastSynced'=>$syncedTimestamp],
				]);
				\OSM\Tools\DB::commit();
			} catch (\Throwable $e) {
				\OSM\Tools\DB::rollBack();
				throw $e;
			}
			echo '<h1>Successfully synced devices</h1>';

			//allow custom hooking here
			//make sure to set restrictive permissions on this file
			if (file_exists($dataDir.'/custom/sync-append.php')){
				require_once($dataDir.'/custom/sync-append.php');
			}

			//clear any cached labs
			$labs = \OSM\Tools\TempDB::scan('lab/*');
			foreach($labs as $key => $value){
				\OSM\Tools\TempDB::del($key);
			}
		} else {
			echo "<h1>No access to chrome devices</h1>";
		}
	}
}
