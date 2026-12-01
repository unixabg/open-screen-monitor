<?php
namespace OSM\Route\Admin;

//Which extension version each device in use is running, against the version built with
//Admin > Build Extension. Devices running an older one are told to update when they sync
//(see extensionUpdateCheckInterval); one still listed as older well after a rebuild is not
//updating. Reads only the live session data, so it adds nothing to the log or database.
class Extensionversions extends \OSM\Tools\Route {
	public function action(){
		$this->requireAdmin();

		$this->css = '
			.content {max-width:1000px;margin:auto;padding-top:20px;}
			table.versions {width:100%;border-collapse:collapse;margin-top:10px;}
			table.versions th, table.versions td {padding:4px 8px;border-bottom:1px solid #ddd;text-align:left;}
			tr.old td {background-color:#fdecea;}
			p.note {color:#555;}
		';

		echo '<h2>Extension Versions</h2>';

		$built = Buildextension::builtExtension();
		$builtVersion = $built['version'] ?? '';
		$source = json_decode(@file_get_contents(dirname(__DIR__, 2).'/ExtensionSource/manifest.json'), true);
		$sourceVersion = $source['version'] ?? '';

		if ($builtVersion == ''){
			echo '<p><b>No extension has been built yet.</b> <a href="/?route=Admin\\Buildextension">Build Extension</a></p>';
		} else {
			echo '<p>Built version (what Chromebooks update to): <b>'.htmlentities($builtVersion).'</b></p>';
		}
		if ($sourceVersion != '' && $builtVersion != '' && version_compare($sourceVersion, $builtVersion, '>')){
			echo '<p><b>The extension source is version '.htmlentities($sourceVersion).' but has not been built.</b> <a href="/?route=Admin\\Buildextension">Build Extension</a> to send it to Chromebooks.</p>';
		}

		//every session that synced in the last couple of minutes
		$devices = $this->deviceNames();
		$rows = [];
		foreach (\OSM\Tools\TempDB::scan('manifestVersion/*') as $key => $version){
			$sessionID = substr($key, strlen('manifestVersion/'));
			$deviceID = \OSM\Tools\TempDB::get('deviceID/'.$sessionID) ?? '';
			$rows[] = [
				'version' => (string)$version,
				'email' => \OSM\Tools\TempDB::get('email/'.$sessionID) ?? '',
				'device' => $devices[$deviceID] ?? $deviceID,
				'asked' => \OSM\Tools\TempDB::get('updatecheck/'.$sessionID) !== null,
			];
		}

		//oldest versions first, then by user
		usort($rows, function($a, $b){
			return version_compare($a['version'], $b['version']) ?: strcasecmp($a['email'], $b['email']);
		});

		$counts = [];
		foreach ($rows as $row){$counts[$row['version']] = ($counts[$row['version']] ?? 0) + 1;}
		$summary = [];
		foreach ($counts as $version => $count){
			$summary[] = htmlentities($version == '' ? 'unknown' : $version).': '.$count;
		}
		echo '<p>Devices in use: <b>'.count($rows).'</b>'.(count($summary) ? ' ('.implode(', ', $summary).')' : '').'</p>';
		echo '<p class="note">Only devices that synced in the last two minutes are listed. Devices on an older version (highlighted) are told to update when they sync; a device still listed here an hour after a rebuild is not updating.</p>';

		echo '<table class="versions">';
		echo '<tr><th>Version</th><th>User</th><th>Device</th><th>Told to update</th></tr>';
		foreach ($rows as $row){
			$old = $builtVersion != '' && $row['version'] != '' && version_compare($row['version'], $builtVersion, '<');
			echo '<tr'.($old ? ' class="old"' : '').'>';
			echo '<td>'.htmlentities($row['version']).'</td>';
			echo '<td>'.htmlentities($row['email']).'</td>';
			echo '<td>'.htmlentities($row['device']).'</td>';
			echo '<td>'.($old ? ($row['asked'] ? 'yes, within the last hour' : 'at its next sync') : '').'</td>';
			echo '</tr>';
		}
		echo '</table>';
	}
}
