#!/bin/bash
# osm-history-rebuild.sh — rebuild the browsing history table (tbl_filter_log) by copying
# its rows into a fresh table and swapping the two.
#
# For a table whose indexes are damaged ("Index for table 'tbl_filter_log' is corrupt"),
# whose index builds fail, or that should give deleted space back to the disk. The new
# table gets every index of the current schema and only as much disk as its rows need.
# Its id column is BIGINT UNSIGNED (schema 8): history ids are never reused, so a signed INT
# would eventually run out. When the site is at schema 6 or 7, swap records schema 8: the
# rebuilt table has what steps 7 (idx_date_username) and 8 (the wide id) add, and they
# only touch this table.
#
# Usage (as root):
#   ./osm-history-rebuild.sh status     # where things stand; changes nothing
#   ./osm-history-rebuild.sh copy       # 1. copy rows into tbl_filter_log_new, build its indexes
#   ./osm-history-rebuild.sh swap       # 2. copy the last rows, swap the tables, compare them
#   ./osm-history-rebuild.sh abandon    # drop tbl_filter_log_new and start over
#   KEEP_DAYS=7 ./osm-history-rebuild.sh copy   # a fresh table holding only the last 7 days
#
# copy  only reads the live table. It runs for hours on a large table, in small batches,
#       and can be stopped and run again: it continues after the last row it copied.
#       Options: BATCH=200000 ids per batch, PAUSE=0.1 seconds between batches,
#       TMP_DIR=/path for the index build's sort files when MariaDB's own temporary
#       directory is too small (owned by mysql, outside the MariaDB data directory, with
#       room for the indexes; needs MariaDB's root to be reachable with plain "mysql"),
#       SKIP_TO=id to step over an id range that cannot be read.
#       KEEP_DAYS=N starts a fresh table with only today and the N days before it, its
#       indexes created first and filled as the rows are copied, with no big index build
#       (the job most likely to go wrong on a machine with unreliable memory). After the
#       swap, the older days stay only in tbl_filter_log_old: archive them from there with
#         TABLE=tbl_filter_log_old BEFORE=<first kept day> ./osm-archive.sh
#       then drop it. New history keeps growing in the live table as usual.
# swap  takes seconds plus the comparison. The live table becomes tbl_filter_log_old and
#       is kept; drop it yourself once you are satisfied (that returns its disk space):
#         mysql osm -e "DROP TABLE tbl_filter_log_old"
#
# Needs free disk for the new table next to the old one until the old one is dropped.
# Do not run osm-archive.sh while a rebuild is in progress.
# See contrib/README.md.

set -euo pipefail

DATA_DIR="${DATA_DIR:-/var/www/osm-data}"
BATCH="${BATCH:-200000}"
PAUSE="${PAUSE:-0.1}"
TMP_DIR="${TMP_DIR:-}"
SKIP_TO="${SKIP_TO:-}"
KEEP_DAYS="${KEEP_DAYS:-}"
# ids the swapped-in table skips, so rows written to the old table in the moment of the
# swap can never get the same id as rows written to the new one
ID_GAP=1000000

readonly LIVE="tbl_filter_log"
readonly NEW="tbl_filter_log_new"
readonly OLD="tbl_filter_log_old"
# (not named COLUMNS: bash keeps the terminal width in that variable)
# ruleid (schema 10) is added below when the tables have it
FIELDS="id,ip,username,deviceid,action,type,url,date,time,initiator"
# the secondary indexes of the current schema (sample_config/setup.sql)
readonly INDEXES="ADD INDEX filterlogdate (date), ADD INDEX idx_date_type_user_time (date, type, username, time), ADD INDEX idx_deviceid_date (deviceid, date, username, time), ADD INDEX idx_date_username (date, username)"
readonly INDEX_COUNT=4

fail(){ echo "osm-history-rebuild: ERROR: $*" >&2; exit 1; }
isnum(){ case "$1" in ''|*[!0-9]*) return 1;; esac; }

[ "$(id -u)" = 0 ] || fail "run as root (db.json is readable only by www-data and root)"
[ -r "$DATA_DIR/db.json" ] || fail "cannot read $DATA_DIR/db.json"
isnum "$BATCH" && [ "$BATCH" -ge 1 ] || fail "BATCH must be a number of ids"
case "$PAUSE" in ''|*[!0-9.]*) fail "PAUSE must be a number of seconds";; esac
[ -z "$SKIP_TO" ] || isnum "$SKIP_TO" || fail "SKIP_TO must be an id"
[ -z "$KEEP_DAYS" ] || { isnum "$KEEP_DAYS" && [ "$KEEP_DAYS" -ge 1 ]; } || fail "KEEP_DAYS must be a number of days, 1 or more"

dbval(){ php -r '$c=json_decode(file_get_contents($argv[1]),true); echo $c[$argv[2]] ?? "";' "$DATA_DIR/db.json" "$1"; }
DB_HOST=$(dbval hostname)
DB_USER=$(dbval user)
DB_NAME=$(dbval dbname)
DB_PASS=$(dbval password)
[ -n "$DB_USER" ] && [ -n "$DB_NAME" ] || fail "could not read user/dbname from $DATA_DIR/db.json"

# MYSQL_PWD keeps the password off the command line (ps)
sql(){ MYSQL_PWD="$DB_PASS" mysql -h "${DB_HOST:-localhost}" -u "$DB_USER" --batch --skip-column-names \
	--default-character-set=utf8mb4 "$DB_NAME" -e "$1"; }
[ "$(sql "SELECT 1")" = 1 ] || fail "cannot connect to database $DB_NAME as $DB_USER"

exists(){ [ "$(sql "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '$1'")" = 1 ]; }
has_column(){ [ "$(sql "SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '$1' AND COLUMN_NAME = '$2'")" = 1 ]; }

# copy ruleid, the rule that decided each row (schema 10), when the live table has it and a
# copy already started has it too (a copy started before schema 10 was applied does not:
# 'abandon' and start again to keep it)
if has_column "$LIVE" ruleid && { ! exists "$NEW" || has_column "$NEW" ruleid; }; then
	FIELDS="$FIELDS,ruleid"
elif has_column "$LIVE" ruleid; then
	echo "osm-history-rebuild: $NEW was started before ruleid existed; its rows will have no rule numbers ('abandon' and copy again to keep them)" >&2
fi
readonly FIELDS
# highest id of a table, 0 when empty; read from the end of the primary key, so instant
max_id(){ sql "SELECT IFNULL(MAX(id),0) FROM $1"; }
secondary_indexes(){ sql "SELECT COUNT(DISTINCT INDEX_NAME) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '$1' AND INDEX_NAME <> 'PRIMARY'"; }
human(){ numfmt --to=iec-i --suffix=B "$1" 2>/dev/null || echo "$1 bytes"; }
size_of(){ human "$(sql "SELECT IFNULL(SUM(DATA_LENGTH+INDEX_LENGTH+DATA_FREE),0) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '$1'")"; }

# a copy started with KEEP_DAYS notes its first kept day and the id it started after in the
# new table's comment, so swap and status know it was a partial copy: "keep YYYY-MM-DD after ID"
keep_note(){ sql "SELECT TABLE_COMMENT FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '$1'" | sed -n 's/^keep \([0-9-]*\) after \([0-9]*\)$/\1 \2/p'; }

id_type(){ sql "SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '$1' AND COLUMN_NAME = 'id'"; }
status(){
	echo "$LIVE (live): highest id $(max_id "$LIVE") (id is $(id_type "$LIVE")), $(secondary_indexes "$LIVE") of $INDEX_COUNT indexes, $(size_of "$LIVE") on disk"
	if exists "$NEW"; then
		echo "$NEW (copy in progress): copied up to id $(max_id "$NEW"), $(secondary_indexes "$NEW") of $INDEX_COUNT indexes, $(size_of "$NEW") on disk"
		read -r KEEP_FROM _ <<< "$(keep_note "$NEW")" || true
		[ -z "${KEEP_FROM:-}" ] || echo "  a fresh table: history from $KEEP_FROM on"
	else
		echo "$NEW: not started"
	fi
	if exists "$OLD"; then
		echo "$OLD (the table before the last swap): $(size_of "$OLD") on disk; drop it to free that space"
	fi
}

# one run at a time, and not together with the archive
exec 9>"/run/osm-history-rebuild.lock"
flock -n 9 || fail "another osm-history-rebuild is already running"

# Copy the live rows with from < id <= upto into the new table, a batch of ids at a time.
# Reads through the primary key only, so damaged secondary indexes are never used.
# READ COMMITTED: the copy must not hold locks that make the site's inserts wait.
# INSERT IGNORE: a row that turns up twice in a damaged table is kept once and counted.
# Sets COPIED (rows written) and DUPLICATES.
COPIED=0
DUPLICATES=0
copy_range(){
	local from="$1" upto="$2" to out rows warn
	while [ "$from" -lt "$upto" ]; do
		to=$(( from + BATCH ))
		[ "$to" -le "$upto" ] || to="$upto"
		out=$(sql "SET SESSION TRANSACTION ISOLATION LEVEL READ COMMITTED;
			INSERT IGNORE INTO $3 ($FIELDS) SELECT $FIELDS FROM $4 FORCE INDEX (PRIMARY) WHERE id > $from AND id <= $to;
			SELECT ROW_COUNT(), @@warning_count;") \
			|| fail "could not copy ids $from to $to. Nothing is lost: run the same command again to retry. If these ids cannot be read at all, step over them with SKIP_TO=$to"
		read -r rows warn <<< "$out"
		COPIED=$(( COPIED + rows ))
		if [ "$warn" -gt 0 ]; then
			DUPLICATES=$(( DUPLICATES + warn ))
			echo "  ids $from-$to: $warn rows were already there (read twice from the damaged table); each kept once"
		fi
		from="$to"
		# progress, about every 50 batches
		if [ $(( (from / BATCH) % 50 )) -eq 0 ]; then echo "  copied up to id $from of $upto"; fi
		sleep "$PAUSE"
	done
}

case "${1:-}" in
status)
	status
	;;

abandon)
	exists "$NEW" || fail "there is no $NEW to drop"
	sql "DROP TABLE $NEW"
	echo "Dropped $NEW. The live table was not touched."
	;;

copy)
	exists "$OLD" && fail "$OLD exists from an earlier swap. Drop it first (mysql $DB_NAME -e \"DROP TABLE $OLD\") so the disk has room"
	if exists "$NEW" && [ -n "$KEEP_DAYS" ] && [ -z "$(keep_note "$NEW")" ]; then
		fail "$NEW is a full copy already in progress; finish it, or '$0 abandon' it before starting a KEEP_DAYS copy"
	fi
	if ! exists "$NEW"; then
		# same columns as the live table
		sql "CREATE TABLE $NEW LIKE $LIVE"
		# history ids are never reused, so make sure they cannot run out: a signed INT stops at
		# 2147483647 (schema 8). Instant while the table is empty.
		sql "ALTER TABLE $NEW MODIFY id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT"
		for INDEX_NAME in $(sql "SELECT DISTINCT INDEX_NAME FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '$NEW' AND INDEX_NAME <> 'PRIMARY'"); do
			sql "ALTER TABLE $NEW DROP INDEX \`$INDEX_NAME\`"
		done
		if [ -n "$KEEP_DAYS" ]; then
			# a fresh table: start at the first row of the first kept day, and create every
			# index now, while the table is empty (instant), so the rows fill them as they
			# are copied and no big index build is needed
			KEEP_FROM=$(date -d "-$KEEP_DAYS days" +%F)
			FROM=$(sql "SELECT IFNULL(MIN(id),0) - 1 FROM $LIVE WHERE date >= '$KEEP_FROM'")
			[ "$FROM" -ge 0 ] || fail "$LIVE has no history from $KEEP_FROM on"
			sql "ALTER TABLE $NEW $INDEXES, COMMENT = 'keep $KEEP_FROM after $FROM'"
			echo "Created $NEW with its indexes, for the history from $KEEP_FROM on (ids after $FROM)"
		else
			# no secondary indexes yet, so the copy only appends and the indexes are built in
			# one sorted pass afterwards
			echo "Created $NEW"
		fi
	fi

	FROM=$(max_id "$NEW")
	if [ "$FROM" = 0 ]; then
		read -r KEEP_FROM KEEP_AFTER <<< "$(keep_note "$NEW")" || true
		if [ -n "${KEEP_AFTER:-}" ]; then
			# a fresh table: start after the id noted when it was created
			FROM="$KEEP_AFTER"
		else
			# nothing copied yet: start just below the lowest id still in the live table
			FROM=$(sql "SELECT IFNULL(MIN(id),1) - 1 FROM $LIVE")
		fi
	fi
	if [ -n "$SKIP_TO" ] && [ "$SKIP_TO" -gt "$FROM" ]; then
		echo "Stepping over ids $FROM to $SKIP_TO as asked (SKIP_TO); those rows are not copied"
		FROM="$SKIP_TO"
	fi
	UPTO=$(max_id "$LIVE")
	echo "Copying ids $FROM to $UPTO from $LIVE into $NEW"
	copy_range "$FROM" "$UPTO" "$NEW" "$LIVE"
	echo "Copied $COPIED rows"

	if [ "$(secondary_indexes "$NEW")" -lt "$INDEX_COUNT" ]; then
		echo "Building the indexes on $NEW (one pass over the copied rows; no progress is shown)"
		# a partly indexed copy (an earlier build stopped) starts its indexes again
		for INDEX_NAME in $(sql "SELECT DISTINCT INDEX_NAME FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '$NEW' AND INDEX_NAME <> 'PRIMARY'"); do
			sql "ALTER TABLE $NEW DROP INDEX \`$INDEX_NAME\`"
		done
		if [ -n "$TMP_DIR" ]; then
			# choosing the sort directory needs the FILE privilege, which the OSM database
			# user does not have: this one statement runs as MariaDB's root over the local
			# socket (how "mysql" connects for the system's root user on Debian)
			[ -d "$TMP_DIR" ] || fail "TMP_DIR $TMP_DIR does not exist"
			build(){ mysql --batch "$DB_NAME" -e "SET SESSION innodb_tmpdir = '$TMP_DIR'; ALTER TABLE $NEW $INDEXES"; }
		else
			build(){ sql "ALTER TABLE $NEW $INDEXES"; }
		fi
		build \
			|| fail "the index build on $NEW failed (see above). The live table was not touched and the copied rows are kept; run 'copy' again to retry the build. If it was out of temporary space, set TMP_DIR"
		echo "Indexes built"
	fi

	# rows the site added while the copy and the index build ran
	FROM=$(max_id "$NEW")
	UPTO=$(max_id "$LIVE")
	COPIED=0
	copy_range "$FROM" "$UPTO" "$NEW" "$LIVE"
	echo "Copied $COPIED rows added meanwhile"
	echo
	status
	echo
	echo "The copy is ready. At a quiet moment run:  $0 swap"
	;;

swap)
	exists "$NEW" || fail "there is no $NEW; run '$0 copy' first"
	exists "$OLD" && fail "$OLD already exists; drop it or rename it first"
	[ "$(secondary_indexes "$NEW")" -eq "$INDEX_COUNT" ] || fail "$NEW does not have its indexes yet; run '$0 copy' to finish it"

	read -r KEEP_FROM KEEP_AFTER <<< "$(keep_note "$NEW")" || true
	KEEP_AFTER="${KEEP_AFTER:-0}"

	# bring the copy up to date, so only a moment's rows are left for after the swap
	copy_range "$(max_id "$NEW")" "$(max_id "$LIVE")" "$NEW" "$LIVE"
	LAST=$(max_id "$NEW")

	# new rows in the swapped-in table start well above anything the old one can still
	# receive before the rename takes effect
	sql "ALTER TABLE $NEW AUTO_INCREMENT = $(( $(max_id "$LIVE") + ID_GAP ))"
	FIRST_NEW_ID=$(( $(max_id "$LIVE") + 1 ))
	# both renames happen as one step: there is no moment without a $LIVE table
	sql "SET SESSION lock_wait_timeout = 30; RENAME TABLE $LIVE TO $OLD, $NEW TO $LIVE" || fail "the swap did not happen; both tables are as they were"
	echo "Swapped: the rebuilt table is now $LIVE, the previous one is $OLD"

	# rows that reached the old table between the last copy and the rename. From here
	# nothing writes to it, so its highest id is final
	OLD_MAX=$(max_id "$OLD")
	COPIED=0
	copy_range "$LAST" "$OLD_MAX" "$LIVE" "$OLD"
	echo "Copied the last $COPIED rows"

	echo "Comparing the two tables (reads both in full; this can take a while)"
	# a fresh table holds only the rows after KEEP_AFTER: compare those
	IN_OLD=$(sql "SELECT COUNT(*) FROM $OLD FORCE INDEX (PRIMARY) WHERE id > $KEEP_AFTER")
	IN_NEW=$(sql "SELECT COUNT(*) FROM $LIVE FORCE INDEX (PRIMARY) WHERE id > $KEEP_AFTER AND id <= $OLD_MAX")
	echo "  rows in $OLD: $IN_OLD"
	echo "  the same rows in $LIVE: $IN_NEW"
	if [ "$IN_OLD" = "$IN_NEW" ]; then
		echo "  the counts match"
	else
		echo "  THE COUNTS DIFFER by $(( IN_OLD - IN_NEW )). $OLD still holds everything; do not drop it until this is understood."
		echo "  (a row the damaged table returned twice is counted twice there and kept once here)"
	fi
	# the swapped-in table has the index of schema 7 and the wide id of schema 8, and those two
	# steps only change this table: from schema 6 or 7, record 8 once the table shows both
	SCHEMA=$(sql "SELECT value FROM tbl_config WHERE name = 'dbSchemaVersion'")
	if [ "$SCHEMA" = 6 ] || [ "$SCHEMA" = 7 ]; then
		if id_type "$LIVE" | grep -qi '^bigint.*unsigned' \
			&& [ "$(sql "SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '$LIVE' AND INDEX_NAME = 'idx_date_username'")" -gt 0 ]; then
			sql "UPDATE tbl_config SET value = '8' WHERE name = 'dbSchemaVersion'" \
				&& echo "Recorded schema version 8, up from $SCHEMA (idx_date_username is there; history ids are BIGINT UNSIGNED)"
		else
			echo "Schema version left at $SCHEMA: $LIVE does not show idx_date_username and a BIGINT UNSIGNED id (see /?route=Admin\\Upgrade)"
		fi
	fi
	sql "INSERT INTO tbl_log SET timestamp = NOW(), ip = '', username = 'osm-history-rebuild', type = 'history.rebuild', targetid = 'swap', data = '{\"old\":$IN_OLD,\"new\":$IN_NEW}'" \
		|| echo "osm-history-rebuild: warning: could not write the history.rebuild entry to tbl_log" >&2
	echo
	status
	echo
	echo "New history rows start at id $(( FIRST_NEW_ID + ID_GAP - 1 )) or above."
	if [ -n "${KEEP_FROM:-}" ]; then
		# the note has done its job; the live table carries no comment
		sql "SET SESSION lock_wait_timeout = 10; ALTER TABLE $LIVE COMMENT = ''" \
			|| echo "osm-history-rebuild: warning: could not clear the note in $LIVE's comment (harmless)" >&2
		echo "$LIVE holds the history from $KEEP_FROM on. The older days are only in $OLD:"
		echo "archive them from there, then drop it:"
		echo "  TABLE=$OLD BEFORE=$KEEP_FROM ./osm-archive.sh"
		echo "  mysql $DB_NAME -e \"DROP TABLE $OLD\""
	else
		echo "When you are satisfied, free the old table's disk space with:"
		echo "  mysql $DB_NAME -e \"DROP TABLE $OLD\""
	fi
	;;

*)
	echo "Usage: $0 status | copy | swap | abandon   (see the top of this file)"
	exit 1
	;;
esac
