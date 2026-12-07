-- sample-rules.sql: one example of each kind of server filter rule
--
-- Every rule here is added DISABLED, so loading this file changes nothing. Look the rules
-- over in Admin > Server Filter Lists, then copy or enable the ones you want and change
-- the addresses to your own. Email addresses and sites use example.com (staff),
-- students.example.com (students), example.net and example.org.
--
-- Load (as root):  mysql osm < contrib/filter-rules/sample-rules.sql
-- Needs database schema 11 or later (the rewrite column): run `make schema` first.
-- Safe to run again: a rule is only added when the same rule is not already there.
--
-- How rules are read
--   - Highest Priority first; the first rule that matches decides. Requests no rule
--     matches follow the class's filter mode (allow by default on a new install).
--   - URL:       https://site/path    the address starts with this
--                simple:example.com   the domain and all its subdomains
--                regex:...            a regular expression; (?i) ignores case
--   - Username:  blank for everyone, an exact address, or regex:...
--   - Comment:   for BLOCKPAGE, BLOCKNOTIFY and REWRITE the student sees it, so write it
--                for them. For the others it is a note for staff.
--   - App Name:  a rule with one is only used by classes whose teacher ticked it in the
--                monitor's Web Filter. For TRIGGER it is the address the alert goes to.

-- 1. ALLOW: always allow the school's own sites, before any block rule below
INSERT INTO tbl_filter_entry (enabled, priority, action, url, resourceType, username, initiator, appName, comment, rewrite)
SELECT 0, 100, 'ALLOW', 'simple:example.com', '', '', '', '', 'Sample: always allow the school''s own sites (example.com and every subdomain)', ''
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM tbl_filter_entry WHERE action = 'ALLOW' AND url = 'simple:example.com' AND appName = '');

-- 2. ALLOW for some users: staff may use YouTube. Its priority (90) is above the YouTube
--    rules below, so for staff it wins; students go on to the rules below.
INSERT INTO tbl_filter_entry (enabled, priority, action, url, resourceType, username, initiator, appName, comment, rewrite)
SELECT 0, 90, 'ALLOW', 'simple:youtube.com', '', 'regex:@example\\.com$', '', '', 'Sample: staff (@example.com) may always use YouTube', ''
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM tbl_filter_entry WHERE action = 'ALLOW' AND url = 'simple:youtube.com' AND username = 'regex:@example\\.com$');

-- 3. BLOCKPAGE for students only: a staff-only site
INSERT INTO tbl_filter_entry (enabled, priority, action, url, resourceType, username, initiator, appName, comment, rewrite)
SELECT 0, 60, 'BLOCKPAGE', 'simple:example.net', '', 'regex:@students\\.example\\.com$', '', '', 'This site is for staff only.', ''
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM tbl_filter_entry WHERE action = 'BLOCKPAGE' AND url = 'simple:example.net');

-- 4. BLOCKPAGE for everyone, several sites in one regex rule
INSERT INTO tbl_filter_entry (enabled, priority, action, url, resourceType, username, initiator, appName, comment, rewrite)
SELECT 0, 50, 'BLOCKPAGE', 'regex:(?i)^https?://([a-z0-9-]+\\.)*(coolmathgames|poki|crazygames)\\.com/', '', '', '', '', 'Game sites are not allowed at school.', ''
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM tbl_filter_entry WHERE action = 'BLOCKPAGE' AND url = 'regex:(?i)^https?://([a-z0-9-]+\\.)*(coolmathgames|poki|crazygames)\\.com/');

-- 5. BLOCKNOTIFY: part of a site, matched by the start of its address. The tab stays
--    where it was and the student gets a notification instead of the block page.
INSERT INTO tbl_filter_entry (enabled, priority, action, url, resourceType, username, initiator, appName, comment, rewrite)
SELECT 0, 50, 'BLOCKNOTIFY', 'https://www.youtube.com/shorts/', '', '', '', '', 'YouTube Shorts are not available at school.', ''
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM tbl_filter_entry WHERE action = 'BLOCKNOTIFY' AND url = 'https://www.youtube.com/shorts/');

-- 6. BLOCK with Resource Type and Initiator: silently stop YouTube videos embedded in
--    example.org pages (sub_frame = an embedded frame). YouTube itself still opens.
INSERT INTO tbl_filter_entry (enabled, priority, action, url, resourceType, username, initiator, appName, comment, rewrite)
SELECT 0, 50, 'BLOCK', 'simple:youtube.com', 'sub_frame', '', 'regex:^https?://([a-z0-9-]+\\.)*example\\.org/', '', 'Sample: no YouTube videos embedded in example.org pages', ''
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM tbl_filter_entry WHERE action = 'BLOCK' AND url = 'simple:youtube.com' AND resourceType = 'sub_frame');

-- 7. REWRITE: send an old address to its new home, keeping the rest of the path.
--    (On example.org: on example.com, rule 1's higher priority would allow it first.)
INSERT INTO tbl_filter_entry (enabled, priority, action, url, resourceType, username, initiator, appName, comment, rewrite)
SELECT 0, 70, 'REWRITE', 'regex:^https://old\\.example\\.org/(.*)$', 'main_frame', '', '', '', 'The old site has moved to www.example.org.', 'https://www.example.org/$1'
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM tbl_filter_entry WHERE action = 'REWRITE' AND url = 'regex:^https://old\\.example\\.org/(.*)$');

-- 8. App a class can allow: for classes in "Allow only selected apps" mode, a teacher
--    ticks "Sample Google Classroom" under Apps. Rules with the same App Name form one app.
INSERT INTO tbl_filter_entry (enabled, priority, action, url, resourceType, username, initiator, appName, comment, rewrite)
SELECT 0, 50, 'ALLOW', 'https://classroom.google.com/', '', '', '', 'Sample Google Classroom', 'Sample app: Google Classroom', ''
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM tbl_filter_entry WHERE appName = 'Sample Google Classroom' AND url = 'https://classroom.google.com/');
INSERT INTO tbl_filter_entry (enabled, priority, action, url, resourceType, username, initiator, appName, comment, rewrite)
SELECT 0, 50, 'ALLOW', 'https://drive.google.com/', '', '', '', 'Sample Google Classroom', 'Sample app: files attached to Classroom posts', ''
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM tbl_filter_entry WHERE appName = 'Sample Google Classroom' AND url = 'https://drive.google.com/');

-- 9. Option a class can block: a teacher ticks "Sample YouTube" under Block for this class
INSERT INTO tbl_filter_entry (enabled, priority, action, url, resourceType, username, initiator, appName, comment, rewrite)
SELECT 0, 60, 'BLOCKPAGE', 'simple:youtube.com', '', '', '', 'Sample YouTube', 'YouTube is blocked for this class.', ''
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM tbl_filter_entry WHERE appName = 'Sample YouTube');

-- 10. TRIGGER on an address: email the tech office when anyone opens a web proxy site.
--     Does not block. App Name is where the alert goes.
INSERT INTO tbl_filter_entry (enabled, priority, action, url, resourceType, username, initiator, appName, comment, rewrite)
SELECT 0, 50, 'TRIGGER', 'regex:(?i)^https?://([a-z0-9-]+\\.)*(proxysite|croxyproxy|hidester)\\.com/', '', '', '', 'techoffice@example.com', 'Sample: alert the tech office about web proxy sites', ''
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM tbl_filter_entry WHERE action = 'TRIGGER' AND appName = 'techoffice@example.com');

-- 11. TRIGGER on page text (SCREENSCRAPE): email the counselor when a student's page shows
--     any of these words. Initiator is count,word|word: here any word seen once.
INSERT INTO tbl_filter_entry (enabled, priority, action, url, resourceType, username, initiator, appName, comment, rewrite)
SELECT 0, 50, 'TRIGGER', '', 'SCREENSCRAPE', 'regex:@students\\.example\\.com$', '1,kill myself|want to die|suicide', 'counselor@example.com', 'Sample: alert the counselor about worrying page text', ''
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM tbl_filter_entry WHERE action = 'TRIGGER' AND appName = 'counselor@example.com');

-- 12. TRIGGER_EXEMPT: no counselor alerts from the health class site. Same words as rule
--     11, and a higher priority so it is checked first.
INSERT INTO tbl_filter_entry (enabled, priority, action, url, resourceType, username, initiator, appName, comment, rewrite)
SELECT 0, 60, 'TRIGGER_EXEMPT', 'https://health.example.com/', 'SCREENSCRAPE', '', '1,kill myself|want to die|suicide', '', 'Sample: the health class site may show these words', ''
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM tbl_filter_entry WHERE action = 'TRIGGER_EXEMPT' AND url = 'https://health.example.com/');

-- 13. BLOCKPAGE on page text (SCREENSCRAPE): block a page that shows any of these words
--     three or more times
INSERT INTO tbl_filter_entry (enabled, priority, action, url, resourceType, username, initiator, appName, comment, rewrite)
SELECT 0, 50, 'BLOCKPAGE', '', 'SCREENSCRAPE', '', '3,casino|poker|blackjack|sportsbook', '', 'Gambling content is not allowed at school.', ''
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM tbl_filter_entry WHERE action = 'BLOCKPAGE' AND resourceType = 'SCREENSCRAPE' AND initiator = '3,casino|poker|blackjack|sportsbook');
