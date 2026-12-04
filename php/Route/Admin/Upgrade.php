<?php
namespace OSM\Route\Admin;

class Upgrade extends \OSM\Tools\Route {

	// Schema version lives here as a class constant, NOT in Config::get(),
	// to prevent the admin UI from accidentally writing it to tbl_config.
	// When adding a schema change:
	// 1. Increment DB_SCHEMA_VERSION below
	// 2. Add a new entry to $migrations with the SQL to run
	// 3. Update setup.sql for fresh installs
	const DB_SCHEMA_VERSION = 14;

	private static $migrations = [
		1 => "INSERT INTO tbl_config (name, value) VALUES ('dbSchemaVersion', '1');",
		2 => "ALTER TABLE tbl_config MODIFY value TEXT NOT NULL DEFAULT '';",
		3 => "ALTER TABLE tbl_log MODIFY data TEXT NOT NULL DEFAULT '';",
		4 => "ALTER TABLE tbl_filter_log ADD INDEX idx_date_time_username (date, time, username);",
		5 => "ALTER TABLE tbl_filter_log ADD INDEX idx_date_deviceid (date, deviceid, username, time);",
		6 => "ALTER TABLE tbl_filter_log DROP INDEX idx_date_deviceid, ADD INDEX idx_deviceid_date (deviceid, date, username, time);",
		//browsing history by user: lets a day's rows be matched on username inside the index
		//instead of reading every row of that day; built online, the site keeps running
		7 => "ALTER TABLE tbl_filter_log ADD INDEX IF NOT EXISTS idx_date_username (date, username), ALGORITHM=INPLACE, LOCK=NONE;",
		//history ids: a signed INT stops at 2147483647 and ids are never reused, even after old
		//rows are archived. Online copy (the site keeps writing) needs MariaDB 11.2 or later; an
		//older MariaDB refuses this at once without changing anything: use
		//contrib/osm-history-rebuild.sh instead, which widens the column while it copies.
		8 => "ALTER TABLE tbl_filter_log MODIFY id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, ALGORITHM=COPY, LOCK=NONE;",
		//announcements shown on the home page (Admin > Announcements) and who dismissed which.
		//No backticks: this is shown as a shell command, where they would run as commands
		9 => "CREATE TABLE IF NOT EXISTS tbl_announcement ("
			."id int(11) NOT NULL AUTO_INCREMENT, enabled tinyint(1) NOT NULL DEFAULT 1, "
			."audience varchar(15) NOT NULL DEFAULT 'all', username varchar(255) NOT NULL DEFAULT '', "
			."message text NOT NULL DEFAULT '', startDate date DEFAULT NULL, endDate date DEFAULT NULL, "
			."createdBy varchar(63) NOT NULL DEFAULT '', created datetime NOT NULL DEFAULT current_timestamp(), "
			."PRIMARY KEY (id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci; "
			."CREATE TABLE IF NOT EXISTS tbl_announcement_dismissed ("
			."announcementid int(11) NOT NULL, username varchar(63) NOT NULL, "
			."dismissed datetime NOT NULL DEFAULT current_timestamp(), "
			."PRIMARY KEY (announcementid, username)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;",
		//the filter rule that decided each history row (see Tools\FilterLog). INSTANT only
		//changes the table definition, whatever the table's size (MariaDB 10.3 or later);
		//where it cannot, MariaDB refuses at once instead of copying the table
		10 => "ALTER TABLE tbl_filter_log ADD COLUMN IF NOT EXISTS ruleid int(11) DEFAULT NULL, ALGORITHM=INSTANT;",
		//REWRITE rules: the address a matching request is sent to ($1.. from the rule's regex)
		11 => "ALTER TABLE tbl_filter_entry ADD COLUMN IF NOT EXISTS rewrite varchar(2083) NOT NULL DEFAULT '';",
		//keys for the small tables (all quick: these tables hold settings, not history).
		//tbl_group_config is read on every filtered request. It is read ignoring case, so
		//its duplicates (also ignoring case) are removed first, keeping the newest row,
		//which is the one OSM has been using, and a unique key stops new ones.
		//Lab permissions and class apps get plain indexes: their names are compared
		//exactly in PHP, so a unique key, which ignores case, could merge two names
		//that OSM treats as different. Only exact duplicate permissions are removed.
		12 => "DELETE g1 FROM tbl_group_config g1 JOIN tbl_group_config g2 "
			."ON g1.groupid = g2.groupid AND g1.name = g2.name AND g1.id < g2.id; "
			."ALTER TABLE tbl_group_config ADD UNIQUE KEY IF NOT EXISTS uq_group_name (groupid, name); "
			."DELETE p1 FROM tbl_lab_permission p1 JOIN tbl_lab_permission p2 "
			."ON BINARY p1.username = BINARY p2.username AND BINARY p1.groupid = BINARY p2.groupid AND p1.id > p2.id; "
			."ALTER TABLE tbl_lab_permission ADD KEY IF NOT EXISTS idx_username (username); "
			."ALTER TABLE tbl_filter_entry_group ADD KEY IF NOT EXISTS idx_filterid (filterID); "
			."ALTER TABLE tbl_oneroster ADD KEY IF NOT EXISTS idx_class_role (class, role), ADD KEY IF NOT EXISTS idx_email_role (email, role); "
			."ALTER TABLE tbl_log ADD KEY IF NOT EXISTS idx_username (username), ADD KEY IF NOT EXISTS idx_type (type);",
		//screen-time reports: (date, type, username, time) holds everything the Usage Report
		//and User Usage Report read, so they no longer look up each row; it replaces
		//idx_date_time_username, which covered only the Usage Report. Also puts back
		//idx_deviceid_date where it was dropped. Built online, the site keeps running; on a
		//large table it takes a while, so make schema asks for ALLOW_SLOW=yes. Each part is
		//skipped where already done, so after building the indexes by hand this only records
		//the version
		13 => "ALTER TABLE tbl_filter_log DROP INDEX IF EXISTS idx_date_time_username, "
			."ADD INDEX IF NOT EXISTS idx_date_type_user_time (date, type, username, time), "
			."ADD INDEX IF NOT EXISTS idx_deviceid_date (deviceid, date, username, time), "
			."ALGORITHM=INPLACE, LOCK=NONE;",
		//investigations (Admin > Investigations, Tools\Investigation): for a time, every
		//background request of a user and/or site in the history, or the words of a student's
		//hidden pages in the activity log. The historyDebug and screenscrapeWatchUsers settings
		//move here; watched users, which had no end, get 7 days
		14 => "CREATE TABLE IF NOT EXISTS tbl_investigation ("
			."id int(11) NOT NULL AUTO_INCREMENT, kind varchar(15) NOT NULL DEFAULT '', "
			."username varchar(255) NOT NULL DEFAULT '', site varchar(2083) NOT NULL DEFAULT '', "
			."starts datetime NOT NULL DEFAULT current_timestamp(), ends datetime NOT NULL, "
			."note varchar(255) NOT NULL DEFAULT '', createdBy varchar(63) NOT NULL DEFAULT '', "
			."endedBy varchar(63) NOT NULL DEFAULT '', created datetime NOT NULL DEFAULT current_timestamp(), "
			."PRIMARY KEY (id), KEY idx_ends (ends)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci; "
			."INSERT INTO tbl_investigation (kind, username, starts, ends, note, createdBy) "
			."SELECT 'watch', TRIM(j.u), NOW(), NOW() + INTERVAL 7 DAY, 'moved from the screenscrapeWatchUsers setting', 'schema 14' "
			."FROM tbl_config c, JSON_TABLE(c.value, '\$[*]' COLUMNS (u varchar(255) PATH '\$')) j "
			."WHERE c.name = 'screenscrapeWatchUsers' AND TRIM(IFNULL(j.u, '')) <> ''; "
			."INSERT INTO tbl_investigation (kind, username, site, starts, ends, note, createdBy) "
			."SELECT 'history', TRIM(IFNULL(j.u, '')), TRIM(IFNULL(j.s, '')), NOW(), IFNULL(CAST(j.e AS DATETIME), NOW()), 'moved from the historyDebug setting', 'schema 14' "
			."FROM tbl_config c, JSON_TABLE(c.value, '\$[*]' COLUMNS (u varchar(255) PATH '\$.user', s varchar(2083) PATH '\$.site', e varchar(40) PATH '\$.until')) j "
			."WHERE c.name = 'historyDebug' AND (TRIM(IFNULL(j.u, '')) <> '' OR TRIM(IFNULL(j.s, '')) <> ''); "
			."DELETE FROM tbl_config WHERE name IN ('screenscrapeWatchUsers', 'historyDebug');",
	];

	public function action(){
		$this->requireAdmin();

		$required = self::DB_SCHEMA_VERSION;

		$row = \OSM\Tools\DB::select('tbl_config',['where'=>'name = :name','bindings'=>[':name'=>'dbSchemaVersion']]);
		$applied = isset($row[0]) ? intval($row[0]['value']) : 0;

		echo '<h1>OSM Database Schema</h1>';
		echo '<p><b>Applied schema version:</b> '.$applied.'</p>';
		echo '<p><b>Required schema version:</b> '.$required.'</p>';

		if ($applied >= $required){
			echo '<p style="color:green;font-weight:bold;">Database schema is up to date.</p>';
		} else {
			echo '<p style="color:red;font-weight:bold;">Database schema is out of date. Run the following on the server CLI:</p>';

			for ($v = $applied + 1; $v <= $required; $v++){
				$sql = static::$migrations[$v] ?? '-- No migration defined for version '.$v;
				$sqlEscaped = str_replace('"','\"',$sql);
				$updateSql = 'UPDATE tbl_config SET value = \''.$v.'\' WHERE name = \'dbSchemaVersion\';';
				$updateEscaped = str_replace('"','\"',$updateSql);
				echo '<h3>Migration to version '.$v.'</h3>';
				echo '<pre style="background:#111;color:#0f0;padding:1em;">'.htmlentities($sql).'</pre>';
				if (stripos($sql, 'BIGINT') !== false){
					echo '<p>This copies the whole of tbl_filter_log while the site keeps running (MariaDB 11.2 or later): '
						.'it needs free disk for a second copy of the table and can take hours. '
						.'Alternatively run contrib/osm-history-rebuild.sh, which makes this change while it copies '
						.'and records schema version 8 when it swaps.</p>';
				}
				if (stripos($sql, 'ALGORITHM=INSTANT') !== false){
					echo '<p>This is instant, however large tbl_filter_log is: it only changes the table definition '
						.'(MariaDB 10.3 or later). If MariaDB cannot do it instantly it refuses at once, changing nothing.</p>';
				} elseif (stripos($sql, 'tbl_filter_log') !== false && stripos($sql, 'BIGINT') === false){
					echo '<p>tbl_filter_log can be very large: this can take a long time and needs free disk space of about '
						.'a tenth of the table. Run it in screen or tmux so a dropped connection does not stop it.</p>';
				}
				echo '<p>Run from CLI (version is only stamped if migration succeeds):</p>';
				echo '<pre style="background:#111;color:#0f0;padding:1em;">';
				echo htmlentities('# As osm user:')."\n";
				echo htmlentities('mysql -u osm -p osm -e "'.$sqlEscaped.'" && \\')."\n";
				echo htmlentities('mysql -u osm -p osm -e "'.$updateEscaped.'"')."\n\n";
				echo htmlentities('# As root:')."\n";
				echo htmlentities('mysql -u root -p osm -e "'.$sqlEscaped.'" && \\')."\n";
				echo htmlentities('mysql -u root -p osm -e "'.$updateEscaped.'"');
				echo '</pre>';
			}
		}

		// Diagnostic table dump
		echo '<br /><details>';
		echo '<summary><b>Database Schema Diagnostics</b> (click to expand)</summary>';
		echo '<br />';

		$columns = \OSM\Tools\DB::selectRaw("
			SELECT TABLE_NAME, COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE, COLUMN_DEFAULT
			FROM INFORMATION_SCHEMA.COLUMNS
			WHERE TABLE_SCHEMA = DATABASE()
			AND TABLE_NAME LIKE 'tbl_%'
			ORDER BY TABLE_NAME, ORDINAL_POSITION
		");

		$currentTable = '';
		foreach ($columns as $col){
			if ($col['TABLE_NAME'] !== $currentTable){
				if ($currentTable !== ''){
					echo '</tbody></table><br />';
				}
				$currentTable = $col['TABLE_NAME'];
				echo '<b>'.$currentTable.'</b>';
				echo '<table class="w3-table-all" style="max-width:800px;">';
				echo '<thead><tr><th>Column</th><th>Type</th><th>Nullable</th><th>Default</th></tr></thead>';
				echo '<tbody>';
			}
			echo '<tr>';
			echo '<td>'.htmlentities($col['COLUMN_NAME']).'</td>';
			echo '<td>'.htmlentities($col['COLUMN_TYPE']).'</td>';
			echo '<td>'.htmlentities($col['IS_NULLABLE']).'</td>';
			echo '<td>'.htmlentities($col['COLUMN_DEFAULT'] ?? 'NULL').'</td>';
			echo '</tr>';
		}
		if ($currentTable !== ''){
			echo '</tbody></table>';
		}

		echo '</details>';
	}
}
