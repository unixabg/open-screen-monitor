<?php
namespace OSM\Route\Extension;

class Block extends \OSM\Tools\Route {
	public function action(){
		$dataDir = $GLOBALS['dataDir'];

		//details of the blocked request, packed by Filter/Screenscrape into ?block&data=
		//a damaged or truncated link still shows the block page, just without details
		$data = [];
		$raw = base64_decode($_GET['data'] ?? '', true);
		if ($raw !== false && $raw !== ''){
			try {
				$json = gzuncompress($raw);
			} catch (\ErrorException $e) {
				$json = false;
			}
			if ($json !== false){
				$decoded = json_decode($json,true);
				if (is_array($decoded)){$data = $decoded;}
			}
		}

		//allow custom hooking here
		//make sure to set restrictive permissions on this file
		if (file_exists($dataDir.'/custom/block-prepend.php')){
			$returnAfterInclude = false;
			include($dataDir.'/custom/block-prepend.php');
			if ($returnAfterInclude) {return;}
		}

		//students see this page: no OSM Home/Logout links or version in the header
		$this->showHeaderLinks = false;

		$this->css = '
			#content {max-width:800px;text-align:center;margin:1.5em auto;border:3px solid #a0a0a0;background-color:#f0f0f0;padding:1.5em;}
			#content p.blocklink {margin-top:1.5em;font-size:1.1em;}
			#content table {width:100%;}
			#content h1 {padding-bottom:1.5em;}
		';

		echo '<div id="content">';
		echo '<h1>Page Blocked</h1>';
		echo '<table>';
		echo '<tr><th>URL</th><td>'.htmlentities($data['url'] ?? '').'</td></tr>';
		//the rule's comment, never its pattern; group allow/block lists have no comment
		$reason = trim($data['comment'] ?? '');
		echo '<tr><th>Reason</th><td>'.htmlentities($reason != '' ? $reason : 'Blocked by filter').'</td></tr>';
		//which rule blocked it, so staff can find it: a server filter rule's number, or the
		//class's own lists (-1 on the class block list, 0 not on its allow list); block
		//links made before the rule was included have none, and show no row
		if (isset($data['rule']) && is_numeric($data['rule'])){
			$rule = intval($data['rule']);
			if ($rule > 0){
				$ruleText = '#'.$rule;
			} elseif ($rule == \OSM\Tools\FilterLog::GROUP_LIST){
				$ruleText = 'Class block list';
			} else {
				$ruleText = 'Not on the class allowed list';
			}
			echo '<tr><th>Rule</th><td>'.htmlentities($ruleText).'</td></tr>';
		}
		echo '<tr><th>Username</th><td>'.htmlentities($data['username'] ?? '').'</td></tr>';
		echo '<tr><th>Device ID</th><td>'.htmlentities($data['deviceID'] ?? '').'</td></tr>';
		echo '<tr><th>Resource Type</th><td>'.htmlentities($data['type'] ?? '').'</td></tr>';
		echo '<tr><th>IP</th><td>'.$_SERVER['REMOTE_ADDR'].'</td></tr>';
		echo '</table>';

		//the configured link (blockPageLink), with the blocked page's details filled in;
		//with no link, blockPageLinkText alone is shown as a plain message
		$link = trim((string)\OSM\Tools\Config::get('blockPageLink'));
		$text = trim((string)\OSM\Tools\Config::get('blockPageLinkText'));
		if (!preg_match('#^https?://#i', $link)){
			if ($text != ''){echo '<p class="blocklink">'.htmlentities($text).'</p>';}
		} else {
			$link = strtr($link, [
				'{url}' => rawurlencode($data['url'] ?? ''),
				'{username}' => rawurlencode($data['username'] ?? ''),
				'{reason}' => rawurlencode($reason != '' ? $reason : 'Blocked by filter'),
			]);
			if ($text == ''){$text = $link;}
			echo '<p class="blocklink"><a href="'.htmlentities($link).'" target="_blank" rel="noopener noreferrer">'.htmlentities($text).'</a></p>';
		}
		echo '</div>';
	}
}

