-- google-search-controls.sql: Google Search features a teacher can turn off for a class
--
-- Seven server filter rules, one per Google Search feature: AI Mode, Lens, Images, Videos,
-- Short Videos, Forums, Shopping. Each has an App Name, so it is listed in the monitor's
-- Web Filter under "Block for this class". Nothing changes until a teacher ticks one, and
-- then only for that class.
--
-- AI Mode is a REWRITE rule: the search is sent to the same search's plain Web results
-- (udm=14) and the student gets a notification. The others show the block page. Each
-- affects only that page of Google results (the AI Mode tab, the Images tab, ...);
-- ordinary searches are not affected. AI Overviews cannot be removed this way: they are
-- part of the ordinary results page.
--
-- Needs database schema 11 or later (the rewrite column): run `make schema` first.
--
-- Load (as root):  mysql osm < contrib/filter-rules/google-search-controls.sql
-- Then open any rule in Admin > Server Filter Lists and Save: the filter reloads its
-- rules only when they change there.
--
-- Safe to run again: a rule is only added when no rule with its App Name exists, so
-- rules already added (or edited since) are left as they are. A server that already
-- has a "Google AI Mode" rule keeps it as it is.
--
-- To apply a feature to everyone instead, empty its App Name in the rule editor.
-- Google changes these addresses from time to time; see contrib/README.md.

INSERT INTO tbl_filter_entry (enabled, priority, action, url, resourceType, username, initiator, appName, comment, rewrite)
SELECT 1, 60, 'REWRITE', 'regex:(?i)^(https://www\\.google\\.[a-z.]+/search\\?(?:[^#]*&)?)udm=50(&|#|$)', 'main_frame', '', '', 'Google AI Mode', 'Google AI Mode is not available in this class - showing Web results instead.', '${1}udm=14$2'
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM tbl_filter_entry WHERE appName = 'Google AI Mode');

INSERT INTO tbl_filter_entry (enabled, priority, action, url, resourceType, username, initiator, appName, comment)
SELECT 1, 60, 'BLOCKPAGE', 'regex:(?i)(^https://lens\\.google\\.com/|^https://www\\.google\\.[a-z.]+/search\\?([^#]*&)?udm=(44|48)(&|#|$))', 'main_frame', '', '', 'Google Lens', 'Google Lens is not available in this class'
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM tbl_filter_entry WHERE appName = 'Google Lens');

INSERT INTO tbl_filter_entry (enabled, priority, action, url, resourceType, username, initiator, appName, comment)
SELECT 1, 60, 'BLOCKPAGE', 'regex:(?i)^https://www\\.google\\.[a-z.]+/search\\?([^#]*&)?(udm=2|tbm=isch)(&|#|$)', 'main_frame', '', '', 'Google Images', 'Google Images is not available in this class'
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM tbl_filter_entry WHERE appName = 'Google Images');

INSERT INTO tbl_filter_entry (enabled, priority, action, url, resourceType, username, initiator, appName, comment)
SELECT 1, 60, 'BLOCKPAGE', 'regex:(?i)^https://www\\.google\\.[a-z.]+/search\\?([^#]*&)?(udm=(7|vids)|tbm=vid)(&|#|$)', 'main_frame', '', '', 'Google Videos', 'Google Videos is not available in this class'
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM tbl_filter_entry WHERE appName = 'Google Videos');

INSERT INTO tbl_filter_entry (enabled, priority, action, url, resourceType, username, initiator, appName, comment)
SELECT 1, 60, 'BLOCKPAGE', 'regex:(?i)^https://www\\.google\\.[a-z.]+/search\\?([^#]*&)?udm=(39|short_vids)(&|#|$)', 'main_frame', '', '', 'Google Short Videos', 'Google Short Videos is not available in this class'
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM tbl_filter_entry WHERE appName = 'Google Short Videos');

INSERT INTO tbl_filter_entry (enabled, priority, action, url, resourceType, username, initiator, appName, comment)
SELECT 1, 60, 'BLOCKPAGE', 'regex:(?i)^https://www\\.google\\.[a-z.]+/search\\?([^#]*&)?udm=(18|forums)(&|#|$)', 'main_frame', '', '', 'Google Forums', 'Google Forums is not available in this class'
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM tbl_filter_entry WHERE appName = 'Google Forums');

INSERT INTO tbl_filter_entry (enabled, priority, action, url, resourceType, username, initiator, appName, comment)
SELECT 1, 60, 'BLOCKPAGE', 'regex:(?i)^https://www\\.google\\.[a-z.]+/search\\?([^#]*&)?(udm=28|tbm=shop)(&|#|$)', 'main_frame', '', '', 'Google Shopping', 'Google Shopping is not available in this class'
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM tbl_filter_entry WHERE appName = 'Google Shopping');
