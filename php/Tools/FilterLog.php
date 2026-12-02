<?php
namespace OSM\Tools;

//Writes browsing history rows (tbl_filter_log).
//
//ruleid records what decided the row's action:
//  > 0   the id of the server filter rule (tbl_filter_entry) that matched
//  -1    a group's own allow/block list (filterlist-defaultallow / -defaultdeny)
//   0    no rule: the default action
//  NULL  rows written before schema 10, when this was not recorded
class FilterLog {
	const GROUP_LIST = -1;

	//whether tbl_filter_log has ruleid yet; null until an insert finds out
	private static $hasRuleID = null;

	//Insert a history row. Until schema 10 is applied (code deployed, Admin > Upgrade not
	//yet run) the column does not exist: the row is then written without it, so history
	//keeps being logged in between.
	public static function insert($fields){
		if (self::$hasRuleID === false){unset($fields['ruleid']);}
		try {
			DB::insert('tbl_filter_log', $fields);
			if (array_key_exists('ruleid', $fields)){self::$hasRuleID = true;}
		} catch (\PDOException $e){
			//1054: unknown column
			if (($e->errorInfo[1] ?? 0) != 1054 || !array_key_exists('ruleid', $fields)){throw $e;}
			self::$hasRuleID = false;
			unset($fields['ruleid']);
			DB::insert('tbl_filter_log', $fields);
		}
	}

	//whether ruleid can be searched (schema 10 applied)
	public static function hasRuleID(){
		if (self::$hasRuleID === null){
			self::$hasRuleID = count(DB::selectRaw("SHOW COLUMNS FROM tbl_filter_log LIKE 'ruleid'")) > 0;
		}
		return self::$hasRuleID;
	}
}
