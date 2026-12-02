<?php
namespace OSM\Tools;

//Announcements admins write at Admin > Announcements, shown at the top of the home page to
//the users they are meant for until each user dismisses them. Tables tbl_announcement and
//tbl_announcement_dismissed (schema 9).
class Announcements {
	const CSS = '
		.announcements {max-width:900px;margin:0 auto 20px auto;}
		.announcement {display:flex;justify-content:space-between;align-items:flex-start;gap:16px;
			background:#e3f2fd;border-left:5px solid #1976d2;padding:12px 16px;margin-bottom:10px;text-align:left;}
		.announcement .message {white-space:normal;overflow-wrap:anywhere;}
		.announcement .meta {color:#555;font-size:0.85em;margin-top:6px;}
		.announcement form {margin:0;flex-shrink:0;}
	';

	//announcements this user should see now: enabled, within their dates, meant for them and
	//not dismissed by them; newest first. Empty (never an error) before schema 9 is applied.
	public static function forUser($email, $isAdmin){
		try {
			$rows = DB::selectRaw('SELECT a.* FROM tbl_announcement a
				LEFT JOIN tbl_announcement_dismissed d ON d.announcementid = a.id AND d.username = :email
				WHERE a.enabled = 1 AND d.announcementid IS NULL
				AND (a.startDate IS NULL OR a.startDate <= CURDATE())
				AND (a.endDate IS NULL OR a.endDate >= CURDATE())
				ORDER BY a.id DESC', [':email' => $email]);
		} catch (\Throwable $e){
			return [];
		}
		return array_values(array_filter($rows, function($row) use ($email, $isAdmin){
			return static::isFor($row, $email, $isAdmin);
		}));
	}

	//audience: 'all' (everyone signed in to OSM) or 'admins'; username, when set, narrows
	//it further with the same syntax as filter rules (an exact email or regex:pattern)
	public static function isFor($row, $email, $isAdmin){
		if (($row['audience'] ?? 'all') == 'admins' && !$isAdmin){return false;}
		$username = trim($row['username'] ?? '');
		if ($username != '' && !static::matchUser($email, $username)){return false;}
		return true;
	}

	//same matching as Route::testString, which filter rules use
	public static function matchUser($email, $pattern){
		if (substr($pattern,0,6) == 'regex:'){
			$regex = '/'.str_replace('/','\/',substr($pattern,6)).'/';
			//OSM's error handler turns the warning of a pattern that does not compile into an
			//exception, even with @
			try {
				return preg_match($regex, $email) === 1;
			} catch (\Throwable $e){
				return false;
			}
		}
		return $email == $pattern;
	}

	//whether a username pattern can be used (a regex: that does not compile cannot)
	public static function validPattern($pattern){
		if (substr($pattern,0,6) != 'regex:'){return true;}
		try {
			return preg_match('/'.str_replace('/','\/',substr($pattern,6)).'/', '') !== false;
		} catch (\Throwable $e){
			return false;
		}
	}

	public static function dismiss($id, $email){
		try {
			DB::insert('tbl_announcement_dismissed', ['announcementid' => intval($id), 'username' => $email], true);
		} catch (\Throwable $e){}
	}

	//message as HTML: escaped, line breaks kept, web addresses made into links
	public static function format($message){
		$html = htmlentities($message, ENT_QUOTES);
		$html = preg_replace_callback('#https?://[^\s<]+#i', function($m){
			$url = $m[0];
			//leave sentence punctuation after an address out of the link
			$trail = '';
			while ($url != '' && strpos('.,;:!?)', substr($url,-1)) !== false){
				$trail = substr($url,-1).$trail;
				$url = substr($url,0,-1);
			}
			return '<a href="'.$url.'" target="_blank" rel="noopener noreferrer">'.$url.'</a>'.$trail;
		}, $html);
		return nl2br($html);
	}

	//the home page's banner, with a Dismiss button on each
	public static function html($email, $isAdmin){
		$rows = static::forUser($email, $isAdmin);
		if (empty($rows)){return '';}
		$html = '<div class="announcements">';
		foreach ($rows as $row){
			$html .= '<div class="announcement">';
			$html .= '<div><div class="message">'.static::format($row['message']).'</div>';
			$html .= '<div class="meta">'.htmlentities(date('M j, Y', strtotime($row['created']))).'</div></div>';
			$html .= '<form method="post" action="/"><input type="hidden" name="dismissAnnouncement" value="'.intval($row['id']).'" />'
				.'<input type="submit" value="Dismiss" /></form>';
			$html .= '</div>';
		}
		$html .= '</div>';
		return $html;
	}
}
