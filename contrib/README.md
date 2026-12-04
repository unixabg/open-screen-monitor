# contrib

Helper scripts for OSM administrators. These are **not part of the application** —
they are command-line conveniences for reporting and maintenance, contributed as-is.

Each script lists its tested status below. Read the header comments in any script
before running it, especially regarding what the data does and does not represent.

---

## Recommended: create a read-only reporting user

The reporting scripts only need `SELECT`. Running them as `root` gives an ad-hoc
script full control of the database — a typo while editing a query could damage
data. Create a dedicated read-only user instead:

```sql
CREATE USER 'osmreport'@'localhost' IDENTIFIED BY 'CHANGE-THIS-TO-A-STRONG-PASSWORD';
GRANT SELECT ON osm.* TO 'osmreport'@'localhost';
```

From the command line:

```bash
mysql -u root -p -e "
CREATE USER 'osmreport'@'localhost' IDENTIFIED BY 'CHANGE-THIS-TO-A-STRONG-PASSWORD';
GRANT SELECT ON osm.* TO 'osmreport'@'localhost';"
```

Verify it works and is genuinely read-only:

```bash
# should succeed
mysql -u osmreport -p osm -e "SELECT COUNT(*) FROM tbl_filter_log WHERE date = CURDATE();"

# should fail with a permissions error
mysql -u osmreport -p osm -e "DELETE FROM tbl_filter_log WHERE id = 0;"
```

Each script has a `DBUSER` variable near the top — set it to `osmreport`.

> **Note:** any script that writes cannot use the read-only user. Run those as
> `root` deliberately.

### Treat the reporting password as sensitive

Read-only limits what the account can *change*, not what it can *see*. Anyone with
a shell account on the server who knows the `osmreport` password can read the entire
filter log — every student's browsing history, every URL, every device association.
That is sensitive student data and likely subject to your district's records and
privacy policies.

Practical guidance:

- Use a strong, unique password — not one shared with other services
- Share it only with staff who are authorized to view student browsing records
- Enter the password at the `-p` prompt rather than storing it in a file or
  passing it on the command line, where it lands in shell history and is visible
  in `ps` output to every user on the box
- If a person with shell access leaves or changes roles, rotate the password:

```sql
ALTER USER 'osmreport'@'localhost' IDENTIFIED BY 'new-password-here';
```

---

## Scripts

### osm-domains.sh — domain summary report

Lists every domain visited on a given day with allowed/blocked counts and how many
distinct users hit it. Useful for answering "what are students actually browsing"
and for spotting unexpected destinations.

```bash
./osm-domains.sh                        # today, main_frame only
./osm-domains.sh 2026-09-16             # specific date
./osm-domains.sh 2026-09-16 27          # only usernames starting with 27
./osm-domains.sh 2026-09-16 "" all      # all users, all resource types
```

Read-only. Expect 10-60 seconds on a full school day depending on whether the
data is cached in the InnoDB buffer pool.

**Status:** _(update after testing)_

---

### osm-trackers.sh — third-party tracking summary

Identifies requests to known analytics, advertising and session-recording domains,
and shows which sites triggered them. Intended for student-privacy review of the
edtech stack.

```bash
./osm-trackers.sh                          # yesterday, all browsing
./osm-trackers.sh 2026-09-16               # specific date
./osm-trackers.sh 2026-09-16 vendor.com    # only while students were on vendor.com
```

Read-only. **Slow** — uses `REGEXP` against every row, which cannot use an index.
Measured at roughly 9-10 minutes for a full school day of ~4 million rows. Consider
running it unattended and redirecting output to a file:

```bash
./osm-trackers.sh 2026-09-16 > /tmp/trackers-2026-09-16.txt
```

**Important:** these numbers are a floor, not a complete picture. OSM only logs the
request types listed in `filterviaserverDefaultFilterTypes` — typically
`main_frame`, `sub_frame` and `xmlhttprequest`. Classic image tracking pixels are
invisible unless `image` is added to that list, which significantly increases log
volume. The script also shows only that a network contact occurred; it says nothing
about what data was transmitted. Server-side tracking is undetectable by this method.

**Status:** _(update after testing)_

---

### osm-backup.sh — configuration backup

Backs up everything an administrator sets up in OSM: filter entries and groups, group
settings, labs and lab permissions, devices, OneRoster data, announcements (and who has
dismissed them) and `tbl_config` (including `dbSchemaVersion`), together with
`client_secret.json`, `permissions.tsv` and the extension signing key
`extension/key.pem` from `osm-data`. Tables a server does not have yet (announcements
before schema 9) are skipped.

Left out on purpose:

| Left out | Why |
|---|---|
| `tbl_filter_log`, `tbl_log` (browsing history, activity log) | Their size; archive the history with `osm-archive.sh` |
| `tbl_investigation` | Temporary, about particular students, and not needed to rebuild a server |
| `db.json` | `make install` creates a new one, with a new password |

The signing key matters: Chrome derives the extension ID from it, and the ID is what the
Google Admin console force-installs. Without the old key a rebuilt server generates a new
one, so the extension gets a new ID and devices will not take it as an update. Each run
prints the ID the key gives, to compare with the ID in the Admin console. The built
`ext.crx`, `ext.zip` and `update.xml` are not backed up; they are rebuilt from the key.

```bash
./osm-backup.sh                          # /var/backups/osm/osm_backup_YYYYMMDD.tar.gz
BACKUP_DIR=/mnt/nas/osm ./osm-backup.sh  # another location, e.g. a mounted share
KEEP_DAYS=90 ./osm-backup.sh             # keep 90 days of backups (default 30)
```

Writes, so run it as `root`. It reads the database connection from `osm-data/db.json`,
and passes the password through the environment rather than the command line.

- **Safe to schedule:** the dump is written to a temporary file and replaces the day's
  backup only when everything succeeded. A failure (database down, wrong password, full
  disk) leaves earlier backups untouched and exits non-zero, so the scheduler reports it.
  Running it twice on the same day replaces that day's backup.
- **Consistent:** `--single-transaction` takes a snapshot without locking the running site.
- **Sensitive:** backups hold the Google client secret, the extension signing key and lab
  and roster data. Anyone with the signing key can sign an extension that Chrome accepts
  as OSM. The backup
  directory is created `700 root` and each backup `600`; keep any copies just as private.
- **Location:** the default `/var/backups/osm` is outside `osm-data`, so `make purge` does
  not delete it. It is still on the same server; copy backups elsewhere (`BACKUP_DIR` on
  a mounted share, or rsync) so they survive the loss of the server.
- Old backups are deleted after `KEEP_DAYS`; only `osm_backup_*.tar.gz` files are touched.

#### Scheduling with a systemd timer

A minimal Debian install has no cron, so use a systemd timer. Copy the script out of the
git checkout so a later `git pull` cannot change what runs as root unreviewed:

```bash
install -m 755 contrib/osm-backup.sh /usr/local/sbin/osm-backup

cat > /etc/systemd/system/osm-backup.service <<'EOF'
[Unit]
Description=Open Screen Monitor configuration backup
After=mariadb.service

[Service]
Type=oneshot
ExecStart=/usr/local/sbin/osm-backup
# Environment=BACKUP_DIR=/mnt/nas/osm KEEP_DAYS=30
EOF

cat > /etc/systemd/system/osm-backup.timer <<'EOF'
[Unit]
Description=Daily Open Screen Monitor configuration backup

[Timer]
OnCalendar=*-*-* 02:15
Persistent=true

[Install]
WantedBy=timers.target
EOF

systemctl daemon-reload
systemctl enable --now osm-backup.timer
systemctl start osm-backup.service      # run one now
systemctl status osm-backup.service --no-pager
```

`Persistent=true` runs a missed backup at the next boot. Check results with
`systemctl list-timers osm-backup.timer` and `journalctl -u osm-backup.service`.

#### Restoring

On the same server, or on a new one after `make install`:

```bash
mkdir -m 700 /root/osm-restore
tar -xzf /var/backups/osm/osm_backup_YYYYMMDD.tar.gz -C /root/osm-restore
mysql osm < /root/osm-restore/osm.sql
cp /root/osm-restore/client_secret.json /var/www/osm-data/
cp /root/osm-restore/permissions.tsv /var/www/osm-data/ 2>/dev/null || true
if [ -f /root/osm-restore/extension/key.pem ]; then
	install -d -o www-data -g www-data -m 750 /var/www/osm-data/extension
	install -o www-data -g www-data -m 640 /root/osm-restore/extension/key.pem /var/www/osm-data/extension/
fi
make data       # ownership and permissions of the copied files
make check
rm -rf /root/osm-restore
```

Restore the key **before** building the extension on a new server; a build without it
creates a new key and a new extension ID. Then sign in as an admin, open Build Extension
(`/?route=Admin\Buildextension`) and choose **(Re)Build CRX**. The `appid` in
`https://osm.example.com/?extfile=xml` should match the extension ID the backup printed
and the one in the Admin console.

The restore replaces those seven tables with the backup's contents; the log tables are
not touched. If the backup came from an older OSM version, `make check` reports a schema
version mismatch: sign in as an admin and open `/?route=Admin\Upgrade`.

**Status:** tested on a scratch install: backup, failure handling, retention and a
restore after `make purge` and reinstall, including the extension key keeping the same
extension ID.

---

### osm-archive.sh — move old browsing history out of the database

`tbl_filter_log` (the browsing history) gains a row for every filtered request and is
never trimmed by OSM itself, so on a busy server it grows by gigabytes a week. This script
moves the days older than `KEEP_DAYS` out of the database into compressed files, one per
day, and deletes them from the table. Admins see the size of the history and the day it
goes back to on the home page, with a reminder once that is more than `filterLogWarnDays`
days (default 90; `0` turns the reminder off).

```bash
./osm-archive.sh                              # report only: size and oldest day; changes nothing
KEEP_DAYS=60 DRY_RUN=1 ./osm-archive.sh       # list the days that would be archived
KEEP_DAYS=60 ./osm-archive.sh                 # archive every day older than 60 days
KEEP_DAYS=60 MAX_DAYS=10 ./osm-archive.sh     # stop after 10 days; run again to continue
ARCHIVE_DIR=/mnt/nas/osm-history KEEP_DAYS=60 ./osm-archive.sh
TABLE=tbl_filter_log_old BEFORE=2026-11-26 ./osm-archive.sh
                                              # after a fresh start (see osm-history-rebuild.sh):
                                              # every day before that date, from the old table
```

Writes, so run it as `root`. It reads the database connection from `osm-data/db.json`
and passes the password through the environment rather than the command line. Without
`KEEP_DAYS` it only reports.

- **Files:** `$ARCHIVE_DIR/YYYY/osm_history_YYYY-MM-DD.tsv.gz` (default
  `/var/backups/osm/history`), tab separated with a header line and one entry per line.
- **Nothing is deleted before it is safely in a file:** a day is exported to a temporary
  file, the gzip is tested, and the file is read back line by line: the first line must be
  the column names, every other line a complete row of that day, and the number of rows
  and the lowest and highest id the same as in the database. Only then is the file moved
  into place and that day's rows deleted. Any failure (database down,
  full disk) stops the run with a non-zero exit and that day's rows still in the database.
- **Safe to interrupt and to schedule:** a run that is stopped continues with the same
  day next time and does not export a day twice. Only one run at a time.
- **Gentle on the running site:** rows are deleted in batches (`BATCH`, default 50000)
  with a pause between them (`PAUSE`, default 0.2 seconds), each its own short
  transaction. Raise `PAUSE` or lower `BATCH` if the site slows down while it runs.
- **Archived days leave the web interface:** View Browsing History and the usage reports
  only see what is still in the database. Choose `KEEP_DAYS` to cover how far back staff
  normally look.
- **Sensitive:** the files are students' browsing history. The directory is created
  `700 root` and each file `600`. The script never deletes archive files; remove them
  yourself when your retention period for this data ends.
- Each run that archives something adds a `history.archive` entry to the admin log
  (View Log).

#### The first run

The first run on a server with months of history has a lot to move and can take hours.
Run it outside school hours, inside `screen` or `tmux`, and look at the size of the first
few files to see how much space the archive directory needs. `MAX_DAYS` spreads the work
over several nights; a scheduled run with `MAX_DAYS` set works through the backlog by
itself.

#### Disk space

Deleting rows does not make the table's file smaller. MariaDB keeps the freed space
inside the file and fills it with new rows, so the table stops growing until that space
is used up; the report and the admin home page show it as free for new history. With a
scheduled run the table settles at about the size of `KEEP_DAYS` days.

To give the freed space back to the disk, rebuild the table once after the first
archive: `OPTIMIZE TABLE tbl_filter_log;` (MariaDB answers "doing recreate + analyze
instead", which is the rebuild). This rewrites what is left, so it needs free disk of
about the size of the remaining history and takes a while on a large table; run it in
`screen` or `tmux`, outside school hours.

#### Scheduling with a systemd timer

```bash
install -m 755 contrib/osm-archive.sh /usr/local/sbin/osm-archive

cat > /etc/systemd/system/osm-archive.service <<'EOF'
[Unit]
Description=Open Screen Monitor browsing history archive
After=mariadb.service

[Service]
Type=oneshot
Environment=KEEP_DAYS=60
# Environment=ARCHIVE_DIR=/mnt/nas/osm-history MAX_DAYS=10
ExecStart=/usr/local/sbin/osm-archive
EOF

cat > /etc/systemd/system/osm-archive.timer <<'EOF'
[Unit]
Description=Nightly Open Screen Monitor browsing history archive

[Timer]
OnCalendar=*-*-* 01:30:00
Persistent=true

[Install]
WantedBy=timers.target
EOF

systemctl daemon-reload
systemctl enable --now osm-archive.timer
journalctl -u osm-archive.service      # what each run did
```

With cron instead: `30 1 * * * KEEP_DAYS=60 /usr/local/sbin/osm-archive`.

#### Searching and restoring archived history

Archive files keep the ten columns below; the rule that decided each row (`ruleid`, schema 10)
is not archived, so restored rows show no rule.

The files are plain text once unpacked, so they can be searched where they are:

```bash
cd /var/backups/osm/history/2026
zcat osm_history_2026-09-01.tsv.gz | head -1                       # the column names
zgrep -h 'student@example.com' osm_history_2026-09-*.tsv.gz        # one user, one month
zgrep -h 'student@example.com' osm_history_2026-09-*.tsv.gz | grep -i 'youtube'
```

To put a day back into the database, where it shows in View Browsing History again:

```bash
zcat osm_history_2026-09-01.tsv.gz | mysql --local-infile=1 --default-character-set=utf8mb4 osm -e \
  "LOAD DATA LOCAL INFILE '/dev/stdin' INTO TABLE tbl_filter_log CHARACTER SET utf8mb4 IGNORE 1 LINES
   (id,ip,username,deviceid,action,type,url,date,time,initiator)"
```

The next archive run removes a restored day from the database again (its file is
already there), so restore, look, and let the schedule tidy up.

**Status:** tested on a scratch MariaDB 10.11 with about 216,000 rows over 72 days,
including values with tabs, newlines, backslashes, quotes and non-ASCII text: report, dry
run, `MAX_DAYS`, a run killed while deleting and then continued, wrong password, a second
run at the same time, an export that writes the wrong content (refused, nothing deleted),
restoring every file and comparing each day with the original, and `OPTIMIZE TABLE`
afterwards; run both with and without a terminal attached. Not yet timed on a
production-size table.

---

### osm-history-rebuild.sh — rebuild the browsing history table

Copies the rows of `tbl_filter_log` into a fresh table and swaps the two. Use it when
MariaDB reports `Index for table 'tbl_filter_log' is corrupt`, when an index build on the
table keeps failing, or to hand the space of archived history back to the disk. The new
table has every index of the current schema and takes only the disk its rows need. It
copies the rule numbers too (`ruleid`, schema 10) when the table has them.

It is also the way to **widen the history ids** (schema 8) on any MariaDB version: the new
table's `id` is `BIGINT UNSIGNED`, and when the site is at schema 6 or 7, `swap` records
schema 8 (the rebuilt table also has the index that schema 7 adds).
Ids are never reused, even after `osm-archive.sh` removes old days, and a signed `INT` stops at
2,147,483,647; `make check` reports how much of the limit is used and warns from 75%.

```bash
./osm-history-rebuild.sh status     # where things stand; changes nothing
./osm-history-rebuild.sh copy       # 1. copy the rows into tbl_filter_log_new, build its indexes
./osm-history-rebuild.sh swap       # 2. copy the last rows, swap the tables, compare them
./osm-history-rebuild.sh abandon    # drop tbl_filter_log_new and start over
```

Run it as `root`, inside `screen` or `tmux`.

- **`copy` only reads the live table**, through its primary key, so damaged indexes are
  not used. It works in batches (`BATCH`, default 200000 ids; `PAUSE`, default 0.1
  seconds between them) while the site keeps running, and takes hours on a large table.
  It can be stopped and run again; it continues after the last row it copied. A row that
  a damaged table returns twice is kept once and reported.
- **Index build:** after the rows, all four indexes are built in one pass. If MariaDB's
  temporary directory is too small for the sort files, give another with
  `TMP_DIR=/var/lib/mysql-tmp` (owned by `mysql`, outside the data directory).
- **`swap` takes seconds**, plus a comparison that reads both tables. Rows the site
  writes during the swap are not lost: the two renames are one step, and the last rows of
  the old table are copied afterwards. Run it at a quiet moment.
- **The old table is kept** as `tbl_filter_log_old` until you drop it, which is what
  returns its disk space: `mysql osm -e "DROP TABLE tbl_filter_log_old"`.
- **Disk:** the new table sits next to the old one until then, so there must be room for
  both, plus the sort files during the index build.
- **If a batch cannot be read** the script stops and names the ids. Running it again
  retries; `SKIP_TO=<id>` steps over that range, and the comparison after the swap then
  shows that many rows fewer.
- Do not run `osm-archive.sh` while a rebuild is in progress.

#### Starting fresh with recent days

With `KEEP_DAYS=N`, `copy` builds a fresh table holding only today and the N days before
it. The rest of the history stays in the old table after the swap, to be archived from
there. Use it when the table is damaged and a full rebuild is more than is needed, or on a
machine where long index builds go wrong (unreliable memory): the new table gets its
indexes while it is still empty, and the copied rows fill them as they arrive, so there is
no big index build.

```bash
KEEP_DAYS=7 ./osm-history-rebuild.sh copy    # 1. a fresh table with the last 7 days
./osm-history-rebuild.sh swap                # 2. swap; compares the kept rows; prints step 3
TABLE=tbl_filter_log_old BEFORE=2026-11-26 ./osm-archive.sh   # 3. archive the older days
mysql osm -e "SELECT COUNT(*) FROM tbl_filter_log_old o LEFT JOIN tbl_filter_log l ON l.id = o.id WHERE l.id IS NULL"
mysql osm -e "DROP TABLE tbl_filter_log_old" # 4. once that count is 0
```

- **Staff see** the kept days plus everything new; older days are only in the archive
  files. The live table then grows as usual, and the nightly archive trims it to its own
  `KEEP_DAYS`.
- **`BEFORE`** is the first kept day, which `swap` prints. It is a fixed date, not a number
  of days, so the archive never reaches the kept days, which are in both tables until the
  old one is dropped. `TABLE` accepts only `tbl_filter_log` and `tbl_filter_log_old`.
- **The nightly archive** of the live table is unaffected. The two runs share a lock, so if
  they would overlap, the second stops and reports that one is already running.
- **Before dropping** the old table, the count above confirms every row left in it (the
  kept days) is also in the live table.

**Status:** tested on a scratch MariaDB 10.11 with about 370,000 rows while a second
process kept inserting rows as the site does: a copy killed and continued, the index
build with and without `TMP_DIR`, the swap, a batch that fails and is stepped over, and
the refusals. After the swap every original row was identical, and every row inserted
during the run was present exactly once. `KEEP_DAYS` and the old table's archive were
tested the same way with 14 days of rows: no insert was lost or failed during the copy and
the swap, the kept rows matched, every archived day matched its file, and every row left in
the old table was in the live one. On Dec 3, 2026, a `KEEP_DAYS=7` start was run on a
production table on MariaDB 11.8 (about 204 million rows, with damaged index builds): the
fresh table passed `CHECK TABLE`.

---

## Example filter rules (`filter-rules/`)

SQL files that add ready-made rules to Admin > Server Filter Lists. Load one as root,
then open any rule in Server Filter Lists and Save so the filter reloads its rules:

```
mysql osm < contrib/filter-rules/sample-rules.sql
mysql osm < contrib/filter-rules/google-search-controls.sql
```

Each file is safe to run again: a rule is only added when it is not already there, so
rules already added, or edited since, are left alone. Both need database schema 11 or
later (`make schema`).

### sample-rules.sql — one example of each kind of rule

Fourteen rules showing what a rule can do. They are added **disabled**, so loading the
file changes nothing: look them over in Server Filter Lists, then enable or copy the ones
you want and change the addresses to your own. Addresses use `example.com` for staff,
`students.example.com` for students, and `example.net` / `example.org` for other sites.

| # | Action | Shows |
|---|---|---|
| 1 | ALLOW | Always allow the school's own sites (`simple:` domain and subdomains), at priority 100 |
| 2 | ALLOW | Staff only (Username `regex:`), at a priority above the YouTube block rules |
| 3 | BLOCKPAGE | A staff-only site, blocked for student accounts |
| 4 | BLOCKPAGE | Several sites in one `regex:` rule |
| 5 | BLOCKNOTIFY | Part of a site, by the start of its address (YouTube Shorts) |
| 6 | BLOCK | Resource Type `sub_frame` and Initiator: YouTube embedded in one site's pages |
| 7 | REWRITE | An old address sent to its new home, keeping the path |
| 8 | ALLOW app | Two rules forming one app for "Allow only selected apps" classes |
| 9 | BLOCKPAGE app | An option under "Block for this class" |
| 10 | TRIGGER | Email the tech office when a web proxy site is opened |
| 11 | TRIGGER | Page text (SCREENSCRAPE): email the counselor about worrying words |
| 12 | TRIGGER_EXEMPT | No counselor alerts from the health class site |
| 13 | BLOCKPAGE | Page text: block pages showing gambling words three or more times |

The comments at the top of the file explain the URL, Username and Comment formats.

**Status:** loaded twice into a test database (fourteen rules, all disabled, nothing
blocked), then enabled and checked against the filter and the page text check: each
rule matched what it describes and nothing else, the alerts sent one email each, and
the exemption stopped the counselor alert on the health site.

### google-search-controls.sql — Google Search features per class

Seven rules a teacher can tick for a class under "Block for this class" in the monitor's
Web Filter. Nothing changes for a class until a teacher ticks one.

| App Name | What it does |
|---|---|
| Google AI Mode | REWRITE: sends the search to its plain Web results (`udm=14`) and notifies the student |
| Google Lens | Block page for `lens.google.com` and the Lens results (`udm=44`, `48`) |
| Google Images | Block page for the Images tab (`udm=2`, `tbm=isch`) |
| Google Videos | Block page for the Videos tab (`udm=7`, `vids`, `tbm=vid`) |
| Google Short Videos | Block page for the Short Videos tab (`udm=39`, `short_vids`) |
| Google Forums | Block page for the Forums tab (`udm=18`, `forums`) |
| Google Shopping | Block page for the Shopping tab (`udm=28`, `tbm=shop`) |

- Needs database schema 11 or later for the REWRITE rule: run `make schema` first.
- Ordinary searches and the plain Web results are not affected. AI Overviews cannot be
  removed this way: they are part of the ordinary results page.
- To apply a feature to every student instead, empty its App Name in the rule editor.
- Google changes these addresses from time to time. If a feature gets past its rule,
  open it, copy the address, and check its `udm=` or `tbm=` value against the rule.

**Status:** loaded twice into a test database (seven rules, no duplicates) and checked
against the filter: each feature's address is rewritten or blocked only for a class
that ticked it, and plain searches and `udm=14` are allowed.

---

## Adding your own

These scripts are deliberately simple — a few shell variables and a SQL query.
If you build something useful for your deployment, the same pattern applies:
parameterize the date and database connection at the top, document what the
output means, and note the limitations honestly.
