<?php
/**
 * Chabad Line: group texts. A group = people who agreed to get texts: they texted the group's word, or were added after saying yes (the texting registration covers only them).
 * Everyone gets a text of their own, with {first} as their first name, and answers only to us. Rows dir "grp" (who = the group): in the person's conversation, not in the list of Messages until they answer.
 * Options: cbm_grp {id: {name, word, at}}; cbm_grp_<id> {number: {n, at}}; cbm_grp_log_<id> [{b, at, body, n, pic}] newest first; waiting: cbm_grp_q {b: {g, at}} and cbm_grp_q_<b> {g, body, pic, to: [[number, first name]], late}.
 * Sent in the background one after another, 8 AM to 9 PM, never on Shabbat or Yom Tov. STOP, blocked numbers and "no texts" in CiviCRM are respected.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

function cbm_grp_opt( $o ) { wp_cache_delete( $o, 'options' ); return (array) get_option( $o, array() ); }
function cbm_grp_all() { return (array) get_option( 'cbm_grp', array() ); }
function cbm_grp_people( $id ) { return (array) get_option( "cbm_grp_$id", array() ); }
/** Last word was STOP, or "no SMS" is checked in CiviCRM: {number: true}. */
function cbm_grp_stops() {
	global $wpdb; $o = array(); foreach ( $wpdb->get_results( 'SELECT peer, UPPER(TRIM(body)) w FROM ' . cbm_sms_table() . " WHERE dir IN ('in','tin','del') AND UPPER(TRIM(body)) IN ('STOP','STOPALL','UNSUBSCRIBE','CANCEL','END','QUIT','START','UNSTOP','YES') ORDER BY created_at, id", ARRAY_A ) as $x ) if ( in_array( $x['w'], array( 'START', 'UNSTOP', 'YES' ), true ) ) unset( $o[ $x['peer'] ] ); else $o[ $x['peer'] ] = true;
	if ( cbm_civi() ) foreach ( \Civi\Api4\Phone::get( false )->addSelect( 'phone' )->addWhere( 'contact_id.do_not_sms', '=', true )->addWhere( 'contact_id.is_deleted', '=', false )->setLimit( 0 )->execute() as $x ) if ( $p = cbm_sms_e164( (string) $x['phone'] ) ) $o[ $p ] = true; return $o;
}
/** "Rabbi Levi Cohen" = Rabbi Levi, "Mrs. Chana Cohen" = Chana, "Avi Test / Chana Test" = Avi. */
function cbm_grp_first( $n ) {
	$w = preg_split( '/\s+/u', trim( explode( ' / ', (string) $n )[0] ), -1, PREG_SPLIT_NO_EMPTY ); if ( ! $w || preg_match( '/\d/', $w[0] ) ) return '';
	if ( preg_match( '/^(rabbi|rebbetzin|cantor)\.?$/iu', $w[0] ) ) return isset( $w[1] ) ? $w[0] . ' ' . $w[1] : ''; while ( $w && preg_match( '/^(mr|mrs|ms|miss|dr|prof)\.?$/iu', $w[0] ) ) array_shift( $w ); return isset( $w[0] ) && mb_strlen( $w[0] ) > 1 ? rtrim( $w[0], ',' ) : '';
}
function cbm_grp_fill( $b, $f ) { return trim( '' !== $f ? str_replace( '{first}', $f, $b ) : preg_replace( '/[ \t]*\{first\}/', '', $b ) ); }
/** Curly quotes and long dashes would make every text cost double or more. */
function cbm_grp_plain( $s ) { return strtr( $s, array( '’' => "'", '‘' => "'", '“' => '"', '”' => '"', '–' => '-', '—' => '-', '…' => '...', "\u{00A0}" => ' ', "\u{2011}" => '-', "\u{202F}" => ' ' ) ); }
function cbm_grp_ok( DateTimeImmutable $n ) { $h = (int) $n->format( 'G' ); return $h >= 8 && $h < 21 && ! cb_ivr_quiet( $n ); }

/** Someone texts the word of a group: on the list; the word and OFF: off it. */
function cbm_grp_word( $peer, $n ) {
	if ( ! cbm_line()['groups'] ) return ''; foreach ( cbm_grp_all() as $id => $g ) { $w = $g['word']; if ( '' === $w || ( $n !== $w && $n !== "$w off" ) ) continue; $on = $n === $w;
		cbm_class_do( "cbm_grp_$id", function ( $l ) use ( $peer, $on ) { if ( $on && ( isset( $l[ $peer ] ) || count( $l ) < 500 ) ) $l[ $peer ] = ( $l[ $peer ] ?? array() ) + array( 'n' => '', 'at' => time(), 'how' => 'word' ); if ( ! $on ) unset( $l[ $peer ] ); return $l; } );
		return $on ? "{$GLOBALS['cbl']['org']}: You will get our texts for {$g['name']}. Message frequency varies. Msg & data rates may apply. Reply HELP for help or STOP to opt out." : "{$GLOBALS['cbl']['org']}: You will not get our texts for {$g['name']} anymore."; }
	return '';
}

/* ---------- sending ---------- */
function cbm_grp_run() {
	if ( 'cli' !== PHP_SAPI ) return 0; global $wpdb; $t = cbm_sms_table(); if ( ! is_dir( cbm_sms_pic_dir() ) ) mkdir( cbm_sms_pic_dir(), 0700 ); $lock = fopen( cbm_sms_pic_dir() . '/groups.lock', 'c' ); if ( ! $lock || ! flock( $lock, LOCK_EX | LOCK_NB ) ) return 0; $sent = 0; $from = cbm_sms_e164( cbm_sms_cred()['TWILIO_PHONE_NUMBER'] ?? '' );
	foreach ( cbm_grp_opt( 'cbm_grp_q' ) as $b => $m ) {
		if ( $m['at'] > time() + 30 ) continue;
		if ( time() - $m['at'] > 3 * HOUR_IN_SECONDS ) { $q = cbm_grp_opt( "cbm_grp_q_$b" ); $c = count( $q['to'] ?? array() ); cbm_grp_done( $b, array() ); if ( $c ) { $n = $q['n'] - $c; cbm_class_do( "cbm_grp_log_{$m['g']}", function ( $l ) use ( $b, $n ) { foreach ( $l as $i => $y ) if ( $y['b'] === $b ) $l[ $i ]['n'] = $n; return $l; } ); cbm_push_notify( 'texts', 'A group text was not sent to everyone', 1 === $c ? 'One person did not get it, and it is too late to send it now.' : "$c people did not get it, and it is too late to send it now.", '/#groups/' . $m['g'], 'grp' . $b ); } continue; } // "tonight at 8" does not go out tomorrow
		try { $stops = cbm_grp_stops(); } catch ( Throwable $e ) { error_log( 'Chabad Line, group text: ' . $e->getMessage() ); break; } $row = 0; $i = 0;
		$q = cbm_grp_opt( "cbm_grp_q_$b" ); if ( ! empty( $q['only'] ) ) { // to a part of the group: who that is now, not when it was written. Looked up once, before the first text
			$w = cbm_grp_part( $q['g'], $q['ref'], $q['only'] ); unset( $q['only'] ); if ( null !== $w ) { $q['to'] = array(); foreach ( cbm_grp_get( $q['g'] )['people'] as $x ) if ( isset( $w[ $x['peer'] ] ) && ! $x['stop'] && ! $x['block'] ) $q['to'][] = array( $x['peer'], $x['first'] ); $q['n'] = $n = count( $q['to'] ); cbm_class_do( "cbm_grp_log_{$m['g']}", function ( $l ) use ( $b, $n ) { foreach ( $l as $i => $y ) if ( $y['b'] === $b ) $l[ $i ]['n'] = $n; return $l; } ); }
			if ( ! update_option( "cbm_grp_q_$b", $q, false ) ) continue; if ( ! $q['to'] ) { cbm_grp_done( $b, array() ); cbm_push_notify( 'texts', 'A group text had no one to go to', 'Nobody is on that part of the list now, so nothing was sent.', '/#groups/' . $m['g'], 'grp' . $b ); continue; }
		}
		while ( true ) {
			if ( 0 === $i++ % 10 ) wp_cache_delete( 'alloptions', 'options' ); // turned off in the middle?
			if ( ! cbm_line()['groups'] || ! cbm_grp_ok( cbm_line_now() ) ) break; $q = cbm_grp_opt( "cbm_grp_q_$b" ); if ( empty( $q['to'] ) ) { cbm_grp_done( $b, $q ); break; }
			list( $p, $f ) = array_shift( $q['to'] ); if ( ! update_option( "cbm_grp_q_$b", $q, false ) ) break; // taken off first, so nobody gets it twice
			if ( isset( $stops[ $p ] ) || cbm_line_blocked( $p ) ) continue; $body = cbm_line_text( cbm_give_fill( cbm_grp_fill( $q['body'], $f ), $p ) ); $a = array( 'To' => $p, 'From' => $from, 'Body' => $body, 'StatusCallback' => cbm_sms_hook( 'status' ) );
			if ( $q['pic'] ) { $pf = cbm_sms_pic_file( substr( $q['pic']['id'], 6 ) ); if ( $pf ) touch( $pf ); $a['MediaUrl'] = ( cbl( 'api' ) . 'cbmail/v1/sms/pic/' ) . substr( $q['pic']['id'], 6 ); }
			$d = cbm_sms_api( 'POST', '/Messages.json', $a ); $bad = is_wp_error( $d ); $code = $bad ? (int) ( $d->get_error_data()['code'] ?? 0 ) : 0;
			$wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO $t (sid, dir, peer, body, media, status, error, is_read, who, created_at) VALUES (%s, 'grp', %s, %s, %s, %s, %d, 1, %s, %s)", $bad ? 'L' . bin2hex( random_bytes( 16 ) ) : $d['sid'], $p, $body, wp_json_encode( $q['pic'] ? array( $q['pic'] ) : array() ), $bad ? 'failed' : $d['status'], $code, $q['g'], current_time( 'mysql', true ) ) );
			if ( ! $bad ) { $sent++; $row = 0; } elseif ( ! in_array( $code, array( 21610, 21614, 21211, 21612, 21408 ), true ) && ++$row >= 3 ) { cbm_grp_done( $b, array( 'late' => 0 ) + $q ); cbm_push_notify( 'texts', 'A group text stopped', count( $q['to'] ) . ' people did not get it. ' . $d->get_error_message(), '/#groups/' . $q['g'], 'grp' . $b ); break; } // not one person's number: something is wrong
			usleep( (int) apply_filters( 'cbm_grp_wait', 200000 ) );
		}
	}
	flock( $lock, LOCK_UN ); return $sent;
}
function cbm_grp_done( $b, $q ) {
	delete_option( "cbm_grp_q_$b" ); cbm_class_do( 'cbm_grp_q', function ( $l ) use ( $b ) { unset( $l[ $b ] ); return $l; } );
	if ( ! empty( $q['late'] ) && $g = cbm_grp_all()[ $q['g'] ?? '' ] ?? null ) cbm_push_notify( 'texts', 'Your text to ' . $g['name'] . ' was sent', wp_html_excerpt( $q['body'], 120, '…' ), '/#groups/' . $q['g'], 'grp' . $b );
}
add_action( 'cbm_sched_tick', 'cbm_grp_run', 43 );

/* ---------- questions: how many are coming, helpers, a poll ----------
 * In the log: k rsvp | help | poll, ppl (adults and children apart), need, opts, hand [{p, at, v}] written down by us, told. A text to a part of the people: ref (the question) and only (yes, none, said, c0 to c4).
 * An answer: a = yes, no, c0 to c4 (the choice), '' (taken back); n, ad, ch people; x = a number was said. The last answer counts, for 30 days. */
const CBM_GRP_Q = 30 * DAY_IN_SECONDS;
/** The line that is added by itself. The app shows the same words (messages.js, grLine). */
function cbm_grp_line( $e ) {
	$k = $e['k'] ?? ''; if ( 'rsvp' === $k ) return 'Reply with how many are coming, like ' . ( empty( $e['ppl'] ) ? '3' : '2 adults 1 child' ) . '. If you cannot come, reply NO.'; if ( 'help' === $k ) return 'Can you help? Reply YES or NO.'; if ( 'poll' !== $k ) return '';
	$l = 'Reply with the number:'; foreach ( $e['opts'] as $i => $o ) $l .= "\n" . ( $i + 1 ) . ' ' . $o; return $l . "\nReply STOP to opt out.";
}
/** What a text says to this question; null = not clear, so a person has to read it. */
function cbm_grp_says( $e, $body ) {
	$s = trim( cbm_grp_plain( mb_substr( (string) $body, 0, 600 ) ) ); $k = $e['k']; $yes = array( 'a' => 'yes', 'n' => 1, 'ad' => 0, 'ch' => 0, 'x' => 0 ); $no = array( 'a' => 'no', 'n' => 0, 'ad' => 0, 'ch' => 0, 'x' => 0 );
	if ( cbm_react_is( $s ) ) return 'poll' !== $k && preg_match( '/^[\x{200A}-\x{200D}\s]*(Liked|\x{1F44D})/u', $s ) ? array( 'soft' => 1 ) + $yes : null;
	$s = trim( preg_replace( '/[^.!?\n]*\?+/u', ' ', $s ) ); $n = preg_replace( '/^(?:(?:actually|hi|hello|hey|shalom|oh|so|well|rabbi|thanks|thank you|good (?:morning|afternoon|evening))\s+)+/u', '', cbm_line_norm( $s ) ); $num = array( 'one' => 1, 'two' => 2, 'three' => 3, 'four' => 4, 'five' => 5, 'six' => 6, 'seven' => 7, 'eight' => 8, 'nine' => 9, 'ten' => 10, 'eleven' => 11, 'twelve' => 12 ); if ( '' === $s ) return null;
	$neg = preg_match( '/^(no|nope|nah|n|sorry|cant|can t|cannot|not|unfortunately|unable|wont|won t|cancel|לא)\b|\b(can ?t|cannot|won ?t|will not|not (coming|able|attending|going|available|this time|in town)|unable|out of town|(have|need|got) to cancel)\b/u', $n ) && ! preg_match( '/^(no (problem|worries|need|questions?|doubt|one)|not (yet|a problem|at all))\b|\bcan ?t wait\b/u', $n );
	if ( 'poll' === $k ) {
		$o = array_map( 'cbm_line_norm', $e['opts'] ); $i = array_search( $n, $o, true ); if ( false !== $i && '' !== $n ) return array( 'a' => "c$i" ) + $yes;
		if ( preg_match( '/^(?:(?:number|option|choice|answer|i|my|vote|is|say|pick|choose|for)\s+)*(\d{1,2}|' . implode( '|', array_keys( $num ) ) . ')(?:\s+(?:please|thanks|thank|you|for|me|works|is|good|best|better))*$/u', $n, $m ) ) { $i = $num[ $m[1] ] ?? (int) $m[1]; if ( $i >= 1 && $i <= count( $o ) ) return array( 'a' => 'c' . ( $i - 1 ) ) + $yes; }
		if ( $neg || '' === $n ) return null; $in = array_filter( $o, function ( $w ) use ( $n ) { return '' !== $w && ! ctype_digit( $w ) && false !== mb_strpos( " $n ", " $w " ); } ); $in = array_filter( $in, function ( $w ) use ( $in ) { foreach ( $in as $z ) if ( $z !== $w && false !== mb_strpos( " $z ", " $w " ) ) return false; return true; } ); // "Sunday night" is not also "Sunday"
		if ( ! $in && ( mb_strlen( $n ) >= 3 || ctype_digit( $n ) ) ) $in = array_filter( $o, function ( $w ) use ( $n ) { return false !== mb_strpos( " $w ", " $n " ); } ); return 1 === count( $in ) ? array( 'a' => 'c' . key( $in ) ) + $yes : null;
	}
	if ( preg_match( '/\b(maybe|might|perhaps|not sure|don ?t know|unsure|(let|text|tell) you (know|later)|get back|(ll|will|to|must) (check|see)|if (i|we|it|my|he|she|they)|depends|hopefully|try to|probably|possibly|or)\b|אולי/u', $n ) ) return null;
	$z = mb_strtolower( $s ); foreach ( array( '/\$\s*\d[\d,.]*|\b\d+\s*(?:dollars|bucks)\b/u', '/\b\d{1,2}:\d{2}\s*(?:[ap]\.?m\b\.?)?/u', '/\b\d{1,2}\s*(?:[ap]\.?m\b\.?|o\'?clock)/u', '/(?:\b(?:at|by|around|until|till|before|after|from|ages?|aged)|@)\s*\d{1,2}\b(?!\s*(?:adult|kid|child))/u', '/\b\d+\s*(?:min|minutes?|mins|hours?|hrs?|days?|weeks?|months?|years?|yrs?|yo)\b/u', '/\b\d+(?:st|nd|rd|th)\b/u', '/\d{3,}[\d\s-]*/u' ) as $r ) $z = preg_replace( $r, ' ', $z );
	$z = preg_replace( '/\bno one\b|\bone of\b/u', ' ', $z ); $z = preg_replace_callback( '/\b(' . implode( '|', array_keys( $num ) ) . ')\b/u', function ( $m ) use ( $num ) { return $num[ $m[1] ]; }, $z ); $z = preg_replace( '/\ban? (?=(?:baby|child|kid|toddler)\b)/u', '1 ', $z ); $two = '/\b(both of us|my (wife|husband))\b/u'; $me = '/\b(me|myself|i|i m)\b/u';
	$sum = function ( $r ) use ( &$z ) { $c = null; $z = preg_replace_callback( $r, function ( $m ) use ( &$c ) { $c += (int) $m[1]; return ' '; }, $z ); return $c; }; $raw = trim( $z ); $ad = $sum( '/\b(\d{1,2})\s*(?:adults?|grown\W?ups?|parents?|מבוגרים|מבוגר)/u' ); $ch = $sum( '/\b(\d{1,2})\s*(?:of (?:them|us|which|whom)\s+(?:are\s+)?)?(?:(?:small|little|young)\s+)?(?:child\w*|kids?|kiddos?|babies|baby|toddlers?|infants?|ילדים|ילד)/u' ) ?? $sum( '/\b(\d{1,2})\s*(?:(?:small|little|young)\s+)?(?:boys?|girls?|teens?|sons?|daughters?)\b/u' );
	preg_match_all( '/\b\d{1,2}\b/', $z, $m ); $r = array_map( 'intval', $m[0] ); $t = null;
	if ( null !== $ad || null !== $ch ) {
		if ( count( $r ) > 1 ) return null; $x = $r[0] ?? null;
		if ( null === $ad ) { if ( null === $x ) $ad = preg_match( $two, $n ) ? 2 : ( preg_match( '/^(yes )?(just )?(me|myself|i)\b/u', $n ) ? 1 : 0 ); else $ad = preg_match( '/\bof (them|which|whom|us|those)\b|\bincl/u', $n ) ? $x - $ch : $x; }
		elseif ( null !== $x && $x !== $ad + (int) $ch ) { if ( null === $ch && $x > $ad ) $ch = $x - $ad; else return null; }
		$t = $ad + (int) $ch; if ( $ad < 0 ) return null;
	} elseif ( ! empty( $e['ppl'] ) && preg_match( '/^(?:yes\W+)?(\d{1,2})\s*(?:\+|and|,|&|\s|\/|-)\s*(\d{1,2})\W*$/u', $raw, $m ) ) { $ad = (int) $m[1]; $ch = (int) $m[2]; $t = $ad + $ch; }
	elseif ( preg_match( '/^(?:yes\W+)?(\d{1,2})\s*(?:\+|plus)\s*(\d{1,2})\W*$/u', $raw, $m ) ) $t = $m[1] + $m[2];
	elseif ( count( $r ) > 1 ) return null;
	elseif ( $r ) { $t = $r[0]; if ( preg_match( '/^(.*?)(\+|\bplus\b|\band\b|\bwith\b)\s*\d/u', $raw, $m ) && ! preg_match( '/\bof us\b/u', $n ) ) { $p = cbm_line_norm( $m[1] ); if ( preg_match( $two, $p ) ) $t += 2; elseif ( preg_match( $me, $p ) || ( in_array( $m[2], array( '+', 'plus' ), true ) && ( '' === $p || 'yes' === cbm_line_yes( $p ) ) ) ) $t++; elseif ( preg_match( '/\bwe\b/u', $p ) ) return null; } }
	elseif ( preg_match( $two, $n ) && ! $neg && ! preg_match( '/\bbut\b/u', $n ) ) $t = 2; elseif ( preg_match( '/\b(just|only) (me|myself)\b/u', $n ) ) $t = 1;
	if ( null !== $t ) return 0 === $t ? $no : ( $t > 60 || ( $neg && ! preg_match( '/^(sorry|no \d)/u', $n ) ) ? null : array( 'n' => $t, 'ad' => (int) $ad, 'ch' => (int) $ch, 'x' => 1 ) + $yes );
	$lead = cbm_line_yes( $s ) ?: cbm_line_yes( $n ); $ok = 'yes' === $lead || preg_match( '/\b(count (me|us) in|coming|be there|see you (there|then)|with pleasure|gladly|happy to|(love|glad) to|can ?t wait|(i|we) (can|will|ll) (come|help|join|attend))\b|(כן|אשמח|מגיעים|מגיע|מגיעה)/u', $n );
	if ( $neg && ( preg_match( '/\bbut\b/u', $n ) || 'yes' === $lead ) ) return null; if ( $neg ) return $no; return $ok ? $yes : null;
}
/** Only an answer, nothing to read: it is not listed as needing a response. */
function cbm_grp_only_answer( $e, $body ) {
	if ( false !== strpos( (string) $body, '?' ) || ! cbm_grp_says( $e, $body ) ) return false; $n = cbm_line_norm( $body ); if ( 'poll' === $e['k'] && in_array( $n, array_map( 'cbm_line_norm', $e['opts'] ), true ) ) return true;
	foreach ( explode( ' ', $n ) as $w ) if ( '' !== $w && ! preg_match( '/^(\d{1,2}|one|two|three|four|five|six|seven|eight|nine|ten|eleven|twelve|yes|yeah|yep|yea|y|no|nope|n|sorry|sure|ok|okay|cancel|can|cannot|cant|t|not|a|adults?|child|children|kids?|baby|people|persons?|of|us|and|plus|me|i|m|we|re|are|ll|will|be|there|coming|come|make|help|it|my|wife|husband|both|just|only|with|in|count|for|the|number|option|please|thanks|thank|you|hi|hello|rabbi|actually|כן|לא|תודה|מבוגרים?|ילדים?|ו)$/u', $w ) ) return false; return true;
}
/** The question a text to a group belongs to: the row was written at $at (seconds). */
function cbm_grp_qat( $id, $at ) { static $c = array(); if ( ! isset( $c[ $id ] ) || defined( 'CBM_NO_BG' ) ) $c[ $id ] = cbm_grp_log( $id ); foreach ( $c[ $id ] as $e ) if ( $e['at'] - 5 <= $at ) return isset( $e['k'] ) ? $e : null; return null; }
/** The last question this person got in 30 days: [group, question, when it was sent], or null. */
function cbm_grp_qof( $peer ) { global $wpdb; foreach ( $wpdb->get_results( $wpdb->prepare( 'SELECT who, created_at FROM ' . cbm_sms_table() . " WHERE dir = 'grp' AND peer = %s AND created_at > %s ORDER BY created_at DESC, id DESC LIMIT 20", $peer, gmdate( 'Y-m-d H:i:s', time() - CBM_GRP_Q ) ), ARRAY_A ) as $x ) { $at = strtotime( $x['created_at'] . ' UTC' ); if ( $e = cbm_grp_qat( $x['who'], $at ) ) return array( $x['who'], $e, $at ); } return null; }
/** Everyone who was asked and what each one said, with the totals. Null when it is not a question. */
function cbm_grp_count( $id, $b ) {
	global $wpdb; $t = cbm_sms_table(); $e = null; $next = 0; $end = 0; $plain = 0; foreach ( cbm_grp_log( $id ) as $x ) { if ( $x['b'] === $b ) { $e = $x; break; } if ( $x['at'] > time() ) continue; $next = $x['at']; if ( isset( $x['k'] ) ) $end = $x['at']; elseif ( ! isset( $x['ref'] ) ) $plain = $x['at']; } if ( ! $e || ! isset( $e['k'] ) ) return null;
	$day = function ( $s ) { return gmdate( 'Y-m-d H:i:s', $s ); }; $g = cbm_grp_people( $id ); $a = $day( $e['at'] - 5 ); $w = array(); // a new question to everyone ends the one before it
	foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT peer, status FROM $t WHERE dir IN ('grp','tgr') AND who = %s AND created_at >= %s AND created_at < %s", $id, $a, $next ? $day( $next - 5 ) : '2999-01-01' ), ARRAY_A ) as $x ) $w[ $x['peer'] ] = array( 'a' => '', 'n' => 0, 'ad' => 0, 'ch' => 0, 'x' => 0, 'at' => 0, 't' => '', 'odd' => 0, 'hand' => 0, 'bad' => in_array( $x['status'], array( 'failed', 'undelivered' ), true ) ? 1 : 0 );
	$ev = array(); $z = min( $e['at'] + CBM_GRP_Q, $end ? $end - 5 : PHP_INT_MAX ); $give = array(); if ( '1' === get_option( 'cbm_give_db' ) ) foreach ( $wpdb->get_results( $wpdb->prepare( 'SELECT peer, at FROM ' . cbm_give_t() . ' WHERE at > %s ORDER BY id', $a ), ARRAY_A ) as $x ) $give[ $x['peer'] ] = $give[ $x['peer'] ] ?? $x['at'];
	if ( $w ) foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT dir, peer, body, media, created_at FROM $t WHERE dir IN ('in','tin') AND created_at >= %s AND created_at < %s ORDER BY created_at, id LIMIT 5000", $a, $day( $z ) ), ARRAY_A ) as $x ) if ( isset( $w[ $x['peer'] ] ) && ! ( isset( $give[ $x['peer'] ] ) && $give[ $x['peer'] ] < $x['created_at'] && cbm_give_amount( $x['body'] ) ) ) $ev[] = array( strtotime( $x['created_at'] . ' UTC' ), $x['peer'], cbm_grp_says( $e, $x['body'] ), 'tin' === $x['dir'] ? '' : ( '' !== trim( $x['body'] ) ? $x['body'] : 'Sent a picture or file' ), 0 ); // after we asked for a donation, 18 is not 18 people
	foreach ( $e['hand'] ?? array() as $x ) $ev[] = array( $x['at'], (string) $x['p'], $x['v'], '', 1 ); usort( $ev, function ( $p, $q ) { return $p[0] - $q[0]; } );
	foreach ( $ev as list( $at, $p, $v, $txt, $hand ) ) {
		$c = $w[ $p ] ?? array( 'a' => '', 'n' => 0, 'ad' => 0, 'ch' => 0, 'x' => 0, 'at' => 0, 't' => '', 'odd' => 0, 'hand' => 0, 'bad' => 0 );
		if ( ! $hand ) { if ( cbm_react_is( $txt ) && ( ! $v || $c['a'] ) ) continue; $c['t'] = $txt; $c['at'] = $at; if ( ! $v ) { if ( ! $c['a'] && '' !== $txt ) $c['odd'] = 1; $w[ $p ] = $c; continue; } // words that are not an answer do not change the answer
			if ( $c['a'] && empty( $v['x'] ) && ( 'yes' === $v['a'] && 'yes' === $c['a'] || ( $plain && $at >= $plain && in_array( $v['a'], array( 'yes', 'no' ), true ) ) ) ) { $w[ $p ] = $c; continue; } } // "yes" after "4" is still 4; a bare yes or no after another text to everyone may be about that text
		$w[ $p ] = array( 'a' => $v['a'], 'n' => $v['n'], 'ad' => $v['ad'], 'ch' => $v['ch'], 'x' => $v['x'], 'at' => $at, 't' => $hand ? '' : $txt, 'odd' => 0, 'hand' => $hand ) + $c;
	}
	$o = array( 'k' => $e['k'], 'ppl' => empty( $e['ppl'] ) ? 0 : 1, 'need' => (int) ( $e['need'] ?? 0 ), 'opts' => $e['opts'] ?? array(), 'yes' => 0, 'n' => 0, 'ad' => 0, 'ch' => 0, 'bare' => 0, 'no' => 0, 'none' => 0, 'odd' => 0, 'cnt' => array_fill( 0, count( $e['opts'] ?? array() ), 0 ), 'open' => $z > time() ? 1 : 0, 'who' => array() ); $nm = cbm_sms_names( array_map( 'strval', array_keys( $w ) ) );
	foreach ( $w as $p => $x ) { $p = (string) $p; if ( 'yes' === $x['a'] ) { $o['yes']++; foreach ( array( 'n', 'ad', 'ch' ) as $f ) $o[ $f ] += $x[ $f ]; if ( ! $x['x'] ) $o['bare']++; } elseif ( 'no' === $x['a'] ) $o['no']++; elseif ( '' !== $x['a'] ) $o['cnt'][ (int) substr( $x['a'], 1 ) ]++; elseif ( $x['odd'] ) $o['odd']++; else $o['none']++;
		$o['who'][] = array( 'peer' => $p, 'name' => ( $nm[ $p ] ?? '' ) ?: ( ( $g[ $p ]['n'] ?? '' ) ?: cbm_sms_pretty( $p ) ) ) + $x; }
	usort( $o['who'], function ( $p, $q ) { return $q['at'] - $p['at'] ?: strcasecmp( $p['name'], $q['name'] ); } ); return $o;
}
/** Numbers of those a text to a part of the group goes to: {number: 1}, or null. */
function cbm_grp_part( $id, $ref, $only ) { $c = cbm_grp_count( $id, $ref ); if ( ! $c ) return null; $o = array(); foreach ( $c['who'] as $x ) if ( 'said' === $only ? '' !== $x['a'] : ( 'none' === $only ? '' === $x['a'] && ! $x['odd'] : $x['a'] === $only ) ) $o[ $x['peer'] ] = 1; return $o; }
/** Enough helpers: one notification, once. */
function cbm_grp_enough( $id, $b, $tell = true ) {
	$c = cbm_grp_count( $id, $b ); if ( ! $c || ! $c['need'] || $c['n'] < $c['need'] ) return false; $new = false; cbm_class_do( "cbm_grp_log_$id", function ( $l ) use ( $b, &$new ) { foreach ( $l as $i => $y ) if ( $y['b'] === $b && empty( $y['told'] ) ) { $l[ $i ]['told'] = 1; $new = true; } return $l; } );
	if ( $new && $tell ) cbm_push_notify( 'texts', 'You have enough helpers', $c['n'] . ' of ' . $c['need'] . ' for ' . ( cbm_grp_all()[ $id ]['name'] ?? 'the group' ) . '.', "/#groups/$id", 'grq' . $b, true ); return $new;
}
add_action( 'cbm_sms_in', function ( $peer ) { try { if ( ! cbm_line()['groups'] || ! cbm_grp_all() ) return; $q = cbm_grp_qof( $peer ); if ( $q && 'help' === $q[1]['k'] && empty( $q[1]['told'] ) ) cbm_grp_enough( $q[0], $q[1]['b'] ); } catch ( Throwable $e ) { error_log( 'Chabad Line, helpers: ' . $e->getMessage() ); } }, 11 );
/** Kind, number and choices from the app, checked: array or WP_Error. */
function cbm_grp_kind( $q ) {
	$k = (string) $q['kind']; if ( '' === $k || 'message' === $k ) return array(); if ( ! in_array( $k, array( 'rsvp', 'help', 'poll' ), true ) ) return cbm_line_bad( 'This could not be done.' ); if ( false !== strpos( (string) $q['body'], '{give}' ) ) return cbm_line_bad( 'Please ask for a donation in a text of its own. A number can only answer one question.' );
	if ( 'rsvp' === $k ) return array( 'k' => $k, 'ppl' => '1' === (string) $q['ppl'] ? 1 : 0 ); if ( 'help' === $k ) { $n = (int) $q['need']; return $n < 1 || $n > 500 ? cbm_line_bad( 'How many helpers do you need?' ) : array( 'k' => $k, 'need' => $n ); }
	$o = array(); foreach ( preg_split( '/\R/', (string) $q['opts'] ) as $x ) { $x = mb_substr( trim( cbm_grp_plain( sanitize_text_field( $x ) ) ), 0, 40 ); if ( '' === $x ) continue; if ( in_array( cbm_line_norm( $x ), array_map( 'cbm_line_norm', $o ), true ) ) return cbm_line_bad( 'Two choices are the same.' ); $o[] = $x; } return count( $o ) < 2 || count( $o ) > 5 ? cbm_line_bad( 'A poll needs 2 to 5 choices.' ) : array( 'k' => $k, 'opts' => $o );
}

/* ---------- in the app ---------- */
function cbm_grp_index() { $o = array(); foreach ( cbm_grp_all() as $id => $g ) $o[] = array( 'id' => (string) $id, 'name' => $g['name'], 'word' => strtoupper( $g['word'] ), 'n' => count( cbm_grp_people( $id ) ), 'last' => cbm_grp_log( $id )[0]['at'] ?? 0 ); usort( $o, function ( $a, $b ) { return $b['last'] - $a['last'] ?: strcasecmp( $a['name'], $b['name'] ); } ); return $o; }
function cbm_grp_log( $id ) { return (array) get_option( "cbm_grp_log_$id", array() ); }
function cbm_grp_get( $id ) {
	global $wpdb; $t = cbm_sms_table(); $g = cbm_grp_all()[ $id ] ?? null; if ( ! $g ) return cbm_line_bad( 'This group was not found.', 404 ); $l = cbm_grp_people( $id ); $peers = array_map( 'strval', array_keys( $l ) ); $n = cbm_sms_names( $peers ); $stops = cbm_grp_stops(); $o = array(); $queue = cbm_grp_opt( 'cbm_grp_q' );
	foreach ( $l as $p => $x ) { $p = (string) $p; $nm = ( $n[ $p ] ?? '' ) ?: $x['n']; $o[] = array( 'peer' => $p, 'name' => $nm, 'num' => cbm_sms_pretty( $p ), 'first' => cbm_grp_first( $nm ), 'stop' => isset( $stops[ $p ] ), 'block' => cbm_line_blocked( $p ) ); }
	usort( $o, function ( $a, $b ) { return strcasecmp( $a['name'] ?: 'zz' . $a['num'], $b['name'] ?: 'zz' . $b['num'] ); } ); $log = array(); $until = null; $full = null; // until: the next text; full: the next one to everyone
	foreach ( cbm_grp_log( $id ) as $j => $s ) {
		if ( $j >= 12 && ( ! isset( $s['k'] ) || $s['at'] < time() - CBM_GRP_Q ) ) { if ( $s['at'] <= time() ) { $until = gmdate( 'Y-m-d H:i:s', $s['at'] - 5 ); if ( ! isset( $s['ref'] ) ) $full = $until; } continue; }
		$e = array( 'b' => $s['b'], 'at' => $s['at'], 'body' => $s['body'], 'pic' => ! empty( $s['pic'] ), 'n' => $s['n'], 'left' => isset( $queue[ $s['b'] ] ) ? count( cbm_grp_opt( "cbm_grp_q_{$s['b']}" )['to'] ?? array() ) : 0, 'ok' => 0, 'go' => 0, 'no' => 0, 're' => array() );
		if ( $s['at'] <= time() ) {
			$a = gmdate( 'Y-m-d H:i:s', $s['at'] - 5 ); $z = $until ?: '2999-01-01'; $y = $full ?: '2999-01-01'; $until = $a; if ( ! isset( $s['ref'] ) ) $full = $a; else $y = $z; $to = array();
			foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT peer, status FROM $t WHERE dir = 'grp' AND who = %s AND created_at >= %s AND created_at < %s", $id, $a, $z ), ARRAY_A ) as $x ) { $to[ $x['peer'] ] = 1; $e[ in_array( $x['status'], array( 'delivered', 'read' ), true ) ? 'ok' : ( in_array( $x['status'], array( 'failed', 'undelivered' ), true ) ? 'no' : 'go' ) ]++; }
			if ( isset( $s['k'] ) ) $e['q'] = cbm_grp_count( $id, $s['b'] ); elseif ( $to ) { $w = min( $y, gmdate( 'Y-m-d H:i:s', $s['at'] + 7 * DAY_IN_SECONDS ) ); foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT peer, body, media, created_at FROM $t WHERE dir = 'in' AND created_at >= %s AND created_at < %s ORDER BY created_at, id LIMIT 1000", $a, $w ), ARRAY_A ) as $x ) if ( isset( $to[ $x['peer'] ] ) ) $e['re'][ $x['peer'] ] = array( 'peer' => $x['peer'], 'name' => ( $n[ $x['peer'] ] ?? '' ) ?: ( $l[ $x['peer'] ]['n'] ?? '' ) ?: cbm_sms_pretty( $x['peer'] ), 'body' => '' !== trim( $x['body'] ) ? $x['body'] : 'Sent a picture or file', 'at' => str_replace( ' ', 'T', $x['created_at'] ) . 'Z' ); $e['re'] = array_values( array_reverse( $e['re'] ) ); }
		}
		if ( isset( $s['k'] ) && ! isset( $e['q'] ) ) $e['k'] = $s['k']; if ( isset( $s['ref'] ) ) $e += array( 'ref' => $s['ref'], 'only' => $s['only'], 'lab' => $s['lab'] ?? '' ); $log[] = $e;
	}
	return array( 'id' => (string) $id, 'name' => $g['name'], 'word' => strtoupper( $g['word'] ), 'people' => $o, 'log' => $log, 'ready' => cbm_sms_ready(), 'now' => cbm_grp_ok( cbm_line_now() ), 'times' => array_values( array_filter( cbm_line_times(), function ( $x ) { return cbm_grp_ok( ( new DateTimeImmutable( "@{$x['t']}" ) )->setTimezone( new DateTimeZone( cbl( 'tz' ) ) ) ); } ) ) );
}
function cbm_grp_name( $q, $id = '' ) { // name and word, checked: array or WP_Error
	$n = mb_substr( trim( sanitize_text_field( (string) $q['name'] ) ), 0, 40 ); $w = cbm_line_norm( $q['word'] ); if ( '' === $n ) return cbm_line_bad( 'Give the group a name first.' ); if ( '' === $w ) return array( $n, '' );
	if ( ! preg_match( '/^[\p{L}\p{N}]{3,20}$/u', $w ) || in_array( $w, cbm_line_reserved(), true ) ) return cbm_line_bad( 'Please choose one other word to join, 3 to 20 letters.' ); 
	return isset( cbm_words_used( "grp:$id" )[ $w ] ) ? cbm_line_bad( 'This word is already used. Please choose another.' ) : array( $n, $w );
}
function cbm_grp_add( $id, $src, $typed ) {
	$new = array(); $own = array( cbm_call_tail( cbm_sms_cred()['TWILIO_PHONE_NUMBER'] ?? '' ) ); $put = function ( $p, $n ) use ( &$new, $own ) { if ( cbm_call_ok( $p ) && ! in_array( cbm_call_tail( $p ), $own, true ) && empty( $new[ $p ] ) ) $new[ $p ] = $n; };
	if ( $src ) { $no = array(); if ( cbm_civi() ) foreach ( \Civi\Api4\Contact::get( false )->addSelect( 'id' )->addWhere( 'do_not_sms', '=', true )->setLimit( 0 )->execute() as $x ) $no[ (int) $x['id'] ] = 1; foreach ( cbm_cl_people() as $x ) if ( $x['peer'] && ! isset( $no[ $x['cid'] ] ) ) foreach ( $src as $s ) if ( cbm_cl_in( $x, $s ) ) { $put( $x['peer'], $x['name'] ); break; } }
	foreach ( preg_split( '/\R/', $typed ) as $r ) if ( preg_match( '/(\+?[\d(][\d\s().+-]{8,})/', $r, $m ) && $p = cbm_sms_e164( $m[1] ) ) $put( $p, trim( sanitize_text_field( str_replace( $m[1], '', $r ) ), " \t,;:-" ) );
	if ( ! $new ) return cbm_line_bad( 'No one with a phone number was found.' ); $l = cbm_grp_people( $id ); if ( count( $l + $new ) > 500 ) return cbm_line_bad( 'A group can have 500 people at most. This would make ' . count( $l + $new ) . '.' ); $c = count( array_diff_key( $new, $l ) );
	cbm_class_do( "cbm_grp_$id", function ( $l ) use ( $new ) { foreach ( $new as $p => $n ) { $l[ $p ] = $l[ $p ] ?? array( 'n' => '', 'at' => time(), 'how' => 'added' ); if ( '' !== $n ) $l[ $p ]['n'] = $n; } return $l; } ); return $c;
}
function cbm_grp_r( WP_REST_Request $q ) {
	if ( ! cbm_line()['groups'] && 'cancel' !== $q['do'] ) return cbm_line_bad( 'Group texts are turned off in Settings.' ); $id = (string) $q['id']; $all = cbm_grp_all(); if ( 'GET' === $q->get_method() ) return $q['src'] ? cbm_cl_sources() : ( '' === $id ? cbm_grp_index() : cbm_grp_get( $id ) );
	$do = (string) $q['do'];
	if ( 'make' === $do ) { if ( count( $all ) >= 30 ) return cbm_line_bad( 'There are already 30 groups. Delete one first.' ); $n = cbm_grp_name( $q ); if ( is_wp_error( $n ) ) return $n; do $id = 'g' . bin2hex( random_bytes( 3 ) ); while ( isset( $all[ $id ] ) ); cbm_class_do( 'cbm_grp', function ( $l ) use ( $id, $n ) { $l[ $id ] = array( 'name' => $n[0], 'word' => $n[1], 'at' => time() ); return $l; } ); return cbm_grp_get( $id ); }
	if ( ! isset( $all[ $id ] ) ) return cbm_line_bad( 'This group was not found.', 404 );
	if ( 'edit' === $do ) { $n = cbm_grp_name( $q, $id ); if ( is_wp_error( $n ) ) return $n; cbm_class_do( 'cbm_grp', function ( $l ) use ( $id, $n ) { $l[ $id ] = array( 'name' => $n[0], 'word' => $n[1] ) + $l[ $id ]; return $l; } ); return cbm_grp_get( $id ); }
	if ( 'add' === $do ) { if ( '1' !== (string) $q['ok'] ) return cbm_line_bad( 'Only add people who agreed to get texts from Chabad. Please check the box.' ); $c = cbm_grp_add( $id, array_slice( array_filter( explode( ',', (string) $q['src'] ) ), 0, 20 ), mb_substr( (string) $q['typed'], 0, 40000 ) ); return is_wp_error( $c ) ? $c : array( 'added' => $c ) + cbm_grp_get( $id ); }
	if ( 'remove' === $do ) { $p = (string) $q['peer']; cbm_class_do( "cbm_grp_$id", function ( $l ) use ( $p ) { unset( $l[ $p ] ); return $l; } ); return cbm_grp_get( $id ); }
	if ( 'cancel' === $do ) { $b = (string) $q['b']; $x = cbm_grp_opt( "cbm_grp_q_$b" ); if ( ( $x['g'] ?? '' ) !== $id ) return cbm_line_bad( 'It was already sent.' ); cbm_grp_done( $b, array() ); $any = count( $x['to'] ) < $x['n']; cbm_class_do( "cbm_grp_log_$id", function ( $l ) use ( $b, $any, $x ) { foreach ( $l as $i => $y ) if ( $y['b'] === $b ) { if ( $any ) $l[ $i ]['n'] = $x['n'] - count( $x['to'] ); else unset( $l[ $i ] ); } return array_values( $l ); } ); return cbm_grp_get( $id ); }
	if ( 'del' === $do ) { foreach ( cbm_grp_opt( 'cbm_grp_q' ) as $b => $m ) if ( $m['g'] === $id ) cbm_grp_done( $b, array() ); cbm_class_do( 'cbm_grp', function ( $l ) use ( $id ) { unset( $l[ $id ] ); return $l; } ); delete_option( "cbm_grp_$id" ); delete_option( "cbm_grp_log_$id" ); return cbm_grp_index(); }
	if ( 'hand' === $do ) { // an answer somebody gave by phone
		$b = (string) $q['b']; $p = (string) $q['peer']; $c = cbm_grp_count( $id, $b ); if ( ! $c ) return cbm_line_bad( 'This text was not found.', 404 ); if ( ! isset( cbm_grp_people( $id )[ $p ] ) && ! in_array( $p, array_column( $c['who'], 'peer' ), true ) ) return cbm_line_bad( 'This person is not in the group.' ); $a = (string) $q['a']; $ad = (int) $q['ad']; $ch = (int) $q['ch']; $n = $c['ppl'] ? $ad + $ch : (int) $q['n'];
		if ( ! in_array( $a, array_merge( array( '' ), 'poll' === $c['k'] ? array_map( function ( $i ) { return "c$i"; }, array_keys( $c['opts'] ) ) : array( 'yes', 'no' ) ), true ) || $ad < 0 || $ch < 0 || ( 'yes' === $a && 'rsvp' === $c['k'] && ( $n < 1 || $n > 60 ) ) ) return cbm_line_bad( 'yes' === $a ? 'How many are coming?' : 'This could not be saved.' );
		$v = array( 'a' => $a, 'n' => 'yes' === $a ? ( 'help' === $c['k'] ? 1 : $n ) : 0, 'ad' => 'yes' === $a ? $ad : 0, 'ch' => 'yes' === $a ? $ch : 0, 'x' => 'yes' === $a && 'rsvp' === $c['k'] ? 1 : 0 ); cbm_class_do( "cbm_grp_log_$id", function ( $l ) use ( $b, $p, $v ) { foreach ( $l as $i => $y ) if ( $y['b'] === $b ) $l[ $i ]['hand'] = array_slice( array_merge( array_values( array_filter( $y['hand'] ?? array(), function ( $h ) use ( $p ) { return (string) $h['p'] !== $p; } ) ), array( array( 'p' => $p, 'at' => time(), 'v' => $v ) ) ), -500 ); return $l; } );
		cbm_grp_enough( $id, $b, false ); return cbm_grp_get( $id );
	}
	if ( 'send' !== $do ) return cbm_line_bad( 'This could not be done.' );
	if ( ! cbm_sms_ready() ) return cbm_line_bad( 'The phone companies have not approved texting from this number yet.' ); $b = cbm_grp_plain( trim( sanitize_textarea_field( (string) $q['body'] ) ) ); if ( '' === $b || mb_strlen( $b ) > 900 ) return cbm_line_bad( '' === $b ? 'Write a message first.' : 'That is too long (900 letters at most).' );
	if ( false !== strpos( $b, '{give}' ) && ! cbm_give_on() ) return cbm_line_bad( 'Donations are turned off in Settings.' );
	$kind = cbm_grp_kind( $q ); if ( is_wp_error( $kind ) ) return $kind; if ( $kind ) $b .= "\n" . cbm_grp_line( $kind ); $ref = (string) $q['ref']; $only = (string) $q['only']; $part = null;
	if ( '' !== $ref ) { $part = preg_match( '/^(yes|none|said|c[0-4])$/', $only ) && ! $kind ? cbm_grp_part( $id, $ref, $only ) : null; if ( null === $part ) return cbm_line_bad( 'This text was not found.', 404 ); $c = cbm_grp_count( $id, $ref ); $kind = array( 'ref' => $ref, 'only' => $only, 'lab' => 'c' === $only[0] ? ( $c['opts'][ (int) $only[1] ] ?? '' ) : '' ); }
	$k = preg_match( '/^[a-f0-9]{12}$/', (string) $q['key'] ) ? (string) $q['key'] : bin2hex( random_bytes( 6 ) ); wp_cache_delete( "cbm_grp_log_$id", 'options' ); foreach ( cbm_grp_log( $id ) as $y ) if ( $y['b'] === $k ) return array( 'to' => $y['n'] ) + cbm_grp_get( $id ); // the same tap, sent again on a weak connection
	$at = (int) $q['at'] ?: time(); $late = $at > time() + 60; if ( $at > time() + YEAR_IN_SECONDS || $at < time() - 60 || ! cbm_grp_ok( ( new DateTimeImmutable( "@$at" ) )->setTimezone( new DateTimeZone( cbl( 'tz' ) ) ) ) ) return cbm_line_bad( 'Group texts go out from 8 AM to 9 PM, not on Shabbat or Yom Tov. Please choose another time.' );
	$hit = function ( $l ) use ( $id, $late, $at ) { foreach ( $l as $m ) if ( $m['g'] === $id && ( ! $late || abs( $m['at'] - $at ) < 1800 ) && $m['at'] <= $at + 1800 ) return true; return false; }; $wait = 0; $queue = cbm_grp_opt( 'cbm_grp_q' ); if ( $hit( $queue ) ) return cbm_line_bad( 'Another text to this group is waiting or being sent now.' ); foreach ( $queue as $z => $m ) if ( abs( $m['at'] - $at ) < DAY_IN_SECONDS ) $wait += count( cbm_grp_opt( "cbm_grp_q_$z" )['to'] ?? array() );
	$to = array(); foreach ( cbm_grp_get( $id )['people'] as $x ) if ( ! $x['stop'] && ! $x['block'] && ( null === $part || isset( $part[ $x['peer'] ] ) ) ) $to[] = array( $x['peer'], $x['first'] ); if ( ! $to ) return cbm_line_bad( 'There is no one to text.' );
	global $wpdb; if ( count( $to ) + $wait + (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . cbm_sms_table() . " WHERE dir = 'grp' AND created_at > %s", gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS ) ) ) > 1000 ) return cbm_line_bad( 'That would be more than 1,000 group texts in one day, the limit.' );
	$pics = cbm_sms_pics_in( $q->get_file_params() ); if ( is_wp_error( $pics ) ) return $pics; if ( count( $pics ) > 1 ) return cbm_line_bad( 'One picture at most.' );
	if ( ! add_option( "cbm_grp_q_$k", array( 'g' => $id, 'body' => $b, 'pic' => $pics[0] ?? null, 'to' => $to, 'n' => count( $to ), 'late' => $late ? 1 : 0 ) + ( null !== $part && $late ? array( 'ref' => $ref, 'only' => $only ) : array() ), '', false ) ) return array( 'to' => count( $to ) ) + cbm_grp_get( $id );
	$no = false; cbm_class_do( "cbm_grp_log_$id", function ( $l ) use ( $k, $at, $b, $to, $pics, $kind ) { array_unshift( $l, array( 'b' => $k, 'at' => $at, 'body' => $b, 'n' => count( $to ), 'pic' => $pics ? 1 : 0 ) + $kind ); usort( $l, function ( $a, $c ) { return $c['at'] - $a['at']; } ); return array_slice( $l, 0, 50 ); } );
	cbm_class_do( 'cbm_grp_q', function ( $l ) use ( $k, $id, $at, $hit, &$no ) { if ( $hit( $l ) ) $no = true; else $l[ $k ] = array( 'g' => $id, 'at' => $at ); return $l; } ); // two devices at once: only one goes
	if ( $no ) { delete_option( "cbm_grp_q_$k" ); cbm_class_do( "cbm_grp_log_$id", function ( $l ) use ( $k ) { return array_values( array_filter( $l, function ( $y ) use ( $k ) { return $y['b'] !== $k; } ) ); } ); return cbm_line_bad( 'Another text to this group is waiting or being sent now.' ); }
	if ( ! $late ) cbm_class_bg( 'cbm_grp_run();' ); return array( 'to' => count( $to ) ) + cbm_grp_get( $id );
}
add_action( 'rest_api_init', function () { register_rest_route( 'cbmail/v1', '/sms/groups', array( 'methods' => 'GET, POST', 'callback' => 'cbm_grp_r', 'permission_callback' => 'cbm_can' ) ); } );
