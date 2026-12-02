<?php
namespace OSM\Tools;

class TempDB {
	public static function sanitizeFileKey($key){
		$key = preg_replace('/[^0-9a-zA-Z\/\-\*]/','',$key);
		return $key;
	}

	public static function set($key,$data,$expires = 100){
		$key = static::sanitizeFileKey($key);

		$file = $GLOBALS['dataDir'].'/clients/'.$key;
		$dir = dirname($file);
		if (!file_exists($dir)){
			mkdir($dir,0777,true);
		}
		file_put_contents($file,$data);
		touch($file, time() + $expires);
	}

	public static function get($key){
		$key = static::sanitizeFileKey($key);

		$file = $GLOBALS['dataDir'].'/clients/'.$key;
		if (file_exists($file) && time() < filemtime($file)){
			return file_get_contents($file);
		}
	}

	//get() plus when the value was stored, for a value stored with set() and this $expires.
	//Returns [data, storedAt] or null. Clears the stat cache so a caller polling for a newer
	//value sees each new write. A value being written has not been touched to its expiry yet,
	//so it reads as expired (null) rather than as a half-written file.
	public static function getWithTime($key, $expires = 100){
		$key = static::sanitizeFileKey($key);

		$file = $GLOBALS['dataDir'].'/clients/'.$key;
		clearstatcache(true, $file);
		if (!file_exists($file)){return null;}
		$expiry = filemtime($file);
		if (time() >= $expiry){return null;}
		$data = file_get_contents($file);
		if ($data === false){return null;}
		return [$data, $expiry - $expires];
	}

	public static function del($key){
		$key = static::sanitizeFileKey($key);

		$file = $GLOBALS['dataDir'].'/clients/'.$key;
		if (file_exists($file)){
			unlink($file);
		}
	}

	public static function scan($query){
		$data = [];

		$query = static::sanitizeFileKey($query);

		$root = $GLOBALS['dataDir'].'/clients/';
		$files = glob($root.$query);
		foreach($files as $file){
			if (!is_file($file)){continue;}
			if (time() < filemtime($file)){
				$key = substr($file,strlen($root));
				$data[$key] = file_get_contents($file);
			}
		}
		return $data;
	}
}
