<?php
/**
 * Chabad Line: the switches of the phone line, all in the app's Settings and the same on every device:
 * office hours, text back after a missed call, every call and text saved in CiviCRM, blocked numbers. Option cbm_line; blocked numbers: option cbm_line_blocked.
 * Shabbat and Yom Tov come first, whatever is chosen here: nothing rings and nothing is sent by itself.
 */
if ( ! defined( 'ABSPATH' ) ) exit;
require_once __DIR__ . '/line-more.php';

function cbm_line() {
	return array_merge( array( 'hours' => 0, 'from' => '09:00', 'to' => '21:00', 'days' => '0123456', 'urgent' => 1, 'back' => 0, 'who' => 'texted', 'text' => ( cbl( 'org' ) . ': Sorry we missed your call. How can we help?' ), 'civi' => 1, 'block' => 1, 'hidden' => 0,
		'pause' => 0, 'callstart' => 1, 'callend' => 1, 'livevm' => 1, 'brief' => 1, 'digest' => 1, 'week' => 1, 'today' => 1, 'todayat' => '10:00', 'notes' => 1, 'remind' => 1, 'later' => 1, 'otp' => 1, 'morning' => '10:00', 'evening' => '20:00', 'auto' => 0, 'rec' => 1, 'recall' => 0, 'rectell' => 0, 'ai' => 1, 'lists' => 1, 'givemonthly' => 0, 'team' => 1, 'class' => 1, 'classrec' => 1, 'classmute' => 1, 'classnext' => '', 'groups' => 1, 'report' => 1, 'reportto' => cbl( 'email' ),
		'answers' => array( array( 'candles, candle lighting, shabbat times, shabbos times', '{times}' ), array( 'address, where are you', cbl( 'where' ) ) ),
		'follow' => 1, 'goal' => 0, 'goalper' => 'day', 'address' => '', 'asks' => 0, 'tmenu' => 0, 'callme' => 0, 'webform' => 0, 'suggest' => 1, 'aipolish' => 1, 'aitr' => 1, 'aibrief' => 1, 'ainotes' => 0, 'aimodel' => 'best', 'subjects' => 'Happy Birthday, Check In, Thank You',
		'give' => 0, 'giveask' => 'Hi {first}, would you like to be a partner in our work with a donation?', 'giveto' => 'givewp', 'giveurl' => '', 'givephone' => 0, 'givecon' => '',
		'replies' => array( 'Thank you! I will get back to you soon.', 'I am in a meeting. May I call you later?', 'You are always welcome. Would you like to join us this Shabbat?' ),
		'minyan' => 0, 'mword' => 'minyan', 'mneed' => 1, 'mtext' => ( cbl( 'org' ) . ': We need a tenth for a minyan today. Can you come? Reply YES or NO.' ) ), (array) get_option( 'cbm_line', array() ) );
}
function cbm_line_now() { return $GLOBALS['cbm_menu_at'] ?? new DateTimeImmutable( 'now', new DateTimeZone( cbl( 'tz' ) ) ); }

/* ---------- office hours ---------- */
function cbm_line_shut( ?DateTimeImmutable $now = null ) {
	$o = cbm_line(); if ( ! $o['hours'] ) return false; $now = $now ?: cbm_line_now(); $t = $now->format( 'H:i' );
	if ( false === strpos( $o['days'], $now->format( 'w' ) ) ) return true;
	if ( $o['from'] === $o['to'] ) return false;
	return $o['from'] < $o['to'] ? ( $t < $o['from'] || $t >= $o['to'] ) : ( $t < $o['from'] && $t >= $o['to'] ); // the second: open past midnight
}
add_filter( 'cb_ivr_closed', function ( $x, $topic ) { try { return '9' === (string) $topic && cbm_line()['urgent'] ? false : ( cbm_line_shut() ? true : ( cbm_line_paused() ? 'paused' : false ) ); } catch ( Throwable $e ) { return $x; } }, 10, 2 );
add_filter( 'cb_ivr_urgent', function () { return (bool) cbm_line()['urgent']; } );

/* ---------- blocked numbers ---------- */
function cbm_line_list() { return (array) get_option( 'cbm_line_blocked', array() ); } // {number: time}
function cbm_line_blocked( $peer ) { $o = cbm_line(); return 'private' === $peer ? (bool) $o['hidden'] : $o['block'] && isset( cbm_line_list()[ $peer ] ); }
/** A blocked caller hears a busy signal. Before everything else in the phone menu. */
add_filter( 'cb_ivr_answer', function ( $x, $step, $q, $p ) {
	if ( null !== $x || 'start' !== $step ) return $x;
	try {
		$peer = cbm_ph_peer( $p['From'] ?? '' ); $sid = (string) ( $p['CallSid'] ?? '' );
		if ( ! cbm_line_blocked( $peer ) || cbm_call_tail( $peer ) === cbm_call_tail( cb_ivr_opt( 'ring' ) ) ) return $x;
		global $wpdb; if ( preg_match( '/^CA[0-9a-f]{32}$/', $sid ) ) $wpdb->query( $wpdb->prepare( 'INSERT IGNORE INTO ' . cbm_sms_table() . " (sid, dir, peer, body, media, status, is_read, crm, created_at) VALUES (%s, 'cin', %s, '', '[]', 'blocked', 1, -1, %s)", $sid, $peer, current_time( 'mysql', true ) ) );
		return '<Reject reason="busy"/>';
	} catch ( Throwable $e ) { return $x; }
}, 5, 4 );

/* ---------- text back after a missed call ----------
 * Only a caller who wanted a person (chose someone, or reached the voicemail) and left no message; once a day; 8 AM to 9 PM; never on Shabbat or Yom Tov
 * (it waits). Starts by itself once a text from our number has been delivered (A2P registration). The registration covers people who texted us first or
 * signed up, so who = texted is the default; who = all is the owner's own choice. */
function cbm_line_wants( $step, $q, $p ) {
	if ( cbm_menu_on() ) return cbm_menu_wants( $step, $q, $p );
	$k = (string) ( $p['Digits'] ?? '' ); $one = (string) ( $q['one'] ?? '' );
	if ( 'key' === $step ) return in_array( $k, array( '0', '2', '4', '5', '7', '9' ), true ) || '1' === $k;
	return 'message' === $step && ( ! empty( $q['why'] ) || ! in_array( (string) ( $q['t'] ?? '0' ), array( '3', '6', '8' ), true ) );
}
add_filter( 'cb_ivr_answer', function ( $x, $step, $q, $p ) {
	try {
		$sid = (string) ( $p['CallSid'] ?? '' ); $peer = cbm_sms_e164( $p['From'] ?? '' );
		if ( null === $x && cbm_line()['back'] && cbm_line_wants( $step, $q, $p ) && preg_match( '/^CA[0-9a-f]{32}$/', $sid ) && cbm_call_ok( $peer ) && cbm_sms_ready() ) {
			$l = (array) get_option( 'cbm_line_back', array() ); if ( ! isset( $l[ $sid ] ) ) { $l[ $sid ] = array( 'p' => $peer, 'at' => time() ); update_option( 'cbm_line_back', array_slice( $l, -200, null, true ), false ); }
		}
	} catch ( Throwable $e ) {}
	return $x;
}, 25, 4 );
/** What to do with one waiting text: send, wait or drop. */
function cbm_line_back_do( $sid, $b, DateTimeImmutable $now, $quiet ) {
	global $wpdb; $t = cbm_sms_table(); $o = cbm_line(); $p = $b['p']; $at = gmdate( 'Y-m-d H:i:s', $b['at'] );
	if ( ! $o['back'] || $now->getTimestamp() - $b['at'] > 4 * DAY_IN_SECONDS ) return 'drop';
	$s = $wpdb->get_var( $wpdb->prepare( "SELECT status FROM $t WHERE sid = %s", $sid ) );
	if ( 'calling' === $s ) return 'wait';
	if ( 'missed' !== $s || cbm_line_blocked( $p ) || cbm_call_tail( $p ) === cbm_call_tail( cb_ivr_opt( 'ring' ) ) ) return 'drop';
	if ( cbm_line_stopped( $p ) ) return 'drop';
	if ( 'all' !== $o['who'] && ! $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $t WHERE peer = %s AND dir = 'in' LIMIT 1", $p ) ) ) return 'drop';
	if ( $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $t WHERE peer = %s AND ( ( dir = 'out' AND created_at > %s ) OR ( created_at > %s AND ( dir IN ('in','cal') OR ( dir = 'cin' AND status IN ('answered','done','voicemail') ) ) ) ) LIMIT 1", $p, gmdate( 'Y-m-d H:i:s', $b['at'] - DAY_IN_SECONDS ), $at ) ) ) return 'drop'; // already in touch
	$h = (int) $now->format( 'G' ); return $quiet || $h < 8 || $h >= 21 ? 'wait' : 'send';
}
function cbm_line_text( $s ) { return preg_match( '/\bSTOP\b/', $s ) ? $s : rtrim( $s ) . ' Reply STOP to opt out.'; }
function cbm_line_back_run() {
	$l = (array) get_option( 'cbm_line_back', array() ); if ( ! $l ) return; global $wpdb; $quiet = cb_ivr_quiet();
	foreach ( $l as $sid => $b ) {
		$do = cbm_line_back_do( $sid, $b, cbm_line_now(), $quiet ); if ( 'wait' === $do ) continue;
		$l2 = (array) get_option( 'cbm_line_back', array() ); unset( $l2[ $sid ] ); update_option( 'cbm_line_back', $l2, false ); // first taken off the list, so it is never sent twice
		if ( 'send' !== $do ) continue;
		cbm_line_post( $b['p'], cbm_line_text( cbm_line()['text'] ), array(), 1 );
	}
}
add_action( 'cbm_sched_tick', 'cbm_line_back_run', 38 ); // after cbm_ph_sync (37), which finds out how calls ended

/* ---------- CiviCRM ----------
 * Column crm: 0 = not looked at, -1 = not to be saved, else the activity. A call or voicemail = one "Phone Call"; texts = one activity a day with each person,
 * completed as more come. Only when exactly one contact has the number; when the name is saved later, the last 7 days follow. */
add_action( 'init', function () {
	if ( '1' === get_option( 'cbm_line_db' ) || '1' !== get_option( 'cbm_sms_db' ) ) return;
	global $wpdb; $t = cbm_sms_table();
	if ( ! $wpdb->get_var( "SHOW COLUMNS FROM $t LIKE 'crm'" ) ) { $wpdb->query( "ALTER TABLE $t ADD crm bigint NOT NULL DEFAULT 0" ); $wpdb->query( "UPDATE $t SET crm = -1" ); }
	update_option( 'cbm_line_db', '1', true );
}, 6 );
function cbm_line_len( $s ) { return sprintf( '%d:%02d', intdiv( $s, 60 ), $s % 60 ); }
function cbm_line_act( $cid, $type, $v ) {
	$me = cbl_civi_me();
	return (int) \Civi\Api4\Activity::create( false )->setValues( $v + array( 'activity_type_id:name' => $type, 'status_id:name' => 'Completed', 'source_contact_id' => $me ?: $cid, 'target_contact_id' => array( $cid ) ) )->execute()->first()['id'];
}
function cbm_line_crm_run() {
	global $wpdb; $t = cbm_sms_table(); if ( '1' !== get_option( 'cbm_line_db' ) ) return 0;
	if ( ! cbm_line()['civi'] ) { $wpdb->query( "UPDATE $t SET crm = -1 WHERE crm = 0" ); return 0; }
	$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $t WHERE crm = 0 AND peer <> 'private' AND created_at > %s ORDER BY id LIMIT 200", gmdate( 'Y-m-d H:i:s', time() - 7 * DAY_IN_SECONDS ) ), ARRAY_A );
	if ( ! $rows || ! cbm_civi() ) return 0; $who = array(); $days = array(); $n = 0; $e = function ( $s ) { return nl2br( esc_html( $s ) ); };
	foreach ( $rows as $x ) try {
		if ( in_array( $x['dir'], array( 'rem', 'rmd', 'rmx', 'que', 'cmt', 'asg', 'cls', 'tin', 'tou', 'tgr', 'del' ), true ) ) continue; $p = $x['peer']; if ( cbm_line_blocked( $p ) || cbm_priv( $p ) ) { $wpdb->update( $t, array( 'crm' => -1 ), array( 'id' => $x['id'] ) ); continue; }
		if ( ! isset( $who[ $p ] ) ) $who[ $p ] = cbm_sms_holders( $p ); if ( 1 !== count( $who[ $p ] ) ) { if ( 'grp' === $x['dir'] ) $wpdb->update( $t, array( 'crm' => -1 ), array( 'id' => $x['id'] ) ); continue; } /* a text to a whole group would fill these 200 places */ $cid = (int) key( $who[ $p ] ); $s = (int) $x['error'];
		if ( 'nte' === $x['dir'] || 'ain' === $x['dir'] ) { $a = (int) \Civi\Api4\Note::create( false )->setValues( array( 'entity_table' => 'civicrm_contact', 'entity_id' => $cid, 'subject' => 'Chabad Line', 'note' => 'ain' === $x['dir'] ? cbm_an_text( $x['body'] ) : $x['body'] ) )->execute()->first()['id']; $wpdb->update( $t, array( 'crm' => $a ), array( 'id' => $x['id'] ) ); $n++; continue; }
		$age = time() - strtotime( $x['created_at'] . ' UTC' );
		if ( in_array( $x['dir'], array( 'in', 'out', 'grp' ), true ) ) { if ( 'in' === $x['dir'] || $age > 120 ) $days[ $p . '|' . get_date_from_gmt( $x['created_at'], 'Y-m-d' ) ] = $cid; continue; }
		if ( in_array( $x['status'], array( 'calling', 'answered' ), true ) ) continue;
		if ( 'voicemail' === $x['status'] && '' === $x['body'] && $age < 900 ) continue; // the words are still being written
		$say = array( 'voicemail' => 'Voicemail (' . cbm_line_len( $s ) . ')', 'missed' => 'Missed call', 'class' => 'Called the class line', 'busy' => 'Call: line was busy', 'noanswer' => 'Call: no answer', 'nogo' => 'Call: did not connect' );
		$v = array( 'subject' => cbm_subj_say( $x, $say[ $x['status'] ] ?? ( 'cin' === $x['dir'] ? 'Incoming' : 'Outgoing' ) . ' call (' . cbm_line_len( $s ) . ')' ), 'activity_date_time' => get_date_from_gmt( $x['created_at'] ), 'details' => ( 'cin' === $x['dir'] ? '<p>From ' : '<p>To ' ) . cbm_sms_pretty( $p ) . ( ', Chabad Line ' . cbl( 'pnum' ) . '.</p>' ) . ( '' !== $x['body'] ? '<p>' . $e( $x['body'] ) . '</p>' : '' ) );
		if ( 'done' === $x['status'] ) $v['duration'] = max( 1, (int) ceil( $s / 60 ) );
		$a = cbm_line_act( $cid, 'Phone Call', $v ); $wpdb->update( $t, array( 'crm' => $a ), array( 'id' => $x['id'] ) ); $n++;
	} catch ( Throwable $err ) { error_log( 'Chabad Line, CiviCRM: ' . $err->getMessage() ); return $n; }
	foreach ( $days as $k => $cid ) try {
		list( $p, $d ) = explode( '|', $k ); $all = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $t WHERE peer = %s AND dir IN ('in','out','grp') AND crm >= 0 AND created_at >= %s AND created_at < %s ORDER BY created_at, id", $p, get_gmt_from_date( "$d 00:00:00" ), get_gmt_from_date( gmdate( 'Y-m-d', strtotime( "$d UTC +1 day" ) ) . ' 00:00:00' ) ), ARRAY_A );
		if ( ! $all ) continue; $h = ''; $a = 0; $nm = reset( $who[ $p ] );
		foreach ( $all as $x ) { $a = max( $a, (int) $x['crm'] ); $m = count( (array) json_decode( $x['media'], true ) );
			$h .= '<p><b>' . get_date_from_gmt( $x['created_at'], 'g:i A' ) . ', ' . esc_html( 'in' === $x['dir'] ? $nm : 'Chabad' ) . '</b>' . ( in_array( $x['status'], array( 'failed', 'undelivered' ), true ) ? ' (not delivered)' : '' ) . '<br>' . $e( $x['body'] ) . ( $m ? ( '' !== $x['body'] ? '<br>' : '' ) . "[$m " . ( 1 === $m ? 'picture or file' : 'pictures or files' ) . ']' : '' ) . '</p>'; }
		$sub = 'Text messages (' . count( $all ) . ')';
		if ( $a && ! \Civi\Api4\Activity::update( false )->addWhere( 'id', '=', $a )->addWhere( 'is_deleted', '=', false )->addValue( 'subject', $sub )->addValue( 'details', $h )->execute()->count() ) $a = 0; // it was deleted there: a new one
		if ( ! $a ) $a = cbm_line_act( $cid, 'in' === $all[0]['dir'] ? 'Inbound SMS' : 'SMS', array( 'subject' => $sub, 'details' => $h, 'activity_date_time' => get_date_from_gmt( $all[0]['created_at'] ) ) );
		$wpdb->query( $wpdb->prepare( "UPDATE $t SET crm = %d WHERE id IN (" . implode( ',', array_map( 'intval', array_column( $all, 'id' ) ) ) . ')', $a ) ); $n++;
	} catch ( Throwable $err ) { error_log( 'Chabad Line, CiviCRM: ' . $err->getMessage() ); return $n; }
	return $n;
}
add_action( 'cbm_sched_tick', 'cbm_line_crm_run', 100 ); // after the voicemail texts (99)

/* ---------- Settings ---------- */
/** Which numbers of the menu are urgent: "9, Urgent rabbinical assistance". */
function cbm_line_urgent() { if ( ! cbm_menu_on() ) return array( '9' ); $o = array(); $d = cbm_line_now()->format( 'Y-m-d' ); foreach ( cbm_menu()['menus'] as $m ) foreach ( $m['items'] as $x ) if ( 'key' === $x['k'] && ! empty( $x['urgent'] ) && 'ring' === ( $x['do'] ?? '' ) && cbm_menu_live( $x, $d ) ) $o[] = $x['key'] . ', ' . $x['name']; return $o; }
function cbm_line_state() {
	$o = cbm_line(); $n = cbm_sms_names( array_keys( cbm_line_list() ) ); $l = array(); foreach ( cbm_line_list() as $p => $at ) $l[] = array( 'peer' => $p, 'name' => $n[ $p ] ?? '', 'num' => cbm_sms_pretty( $p ) );
	return array( 'pause' => cbm_pause_until(), 'pauses' => cbm_pause_list(), 'team' => cbs_team(), 'teamon' => (int) $o['team'] ) + $o + array( 'ckey' => cbm_menu_on() ? cbm_menu_class_key() : 'the pound key', 'urg' => cbm_line_urgent(), 'list' => $l, 'wait' => cbm_line_waiting(), 'logfrom' => (string) get_option( 'cbm_log_from', '' ), 'ready' => cbm_sms_ready(), 'livehas' => cbm_lvt_has() ? 1 : 0 ) + cbm_give_info() + cbm_asks_info() + cbm_ai_info() + array( 'now' => cb_ivr_quiet() ? 'quiet' : ( cbm_line_paused() ? 'paused' : ( cbm_line_shut() ? 'shut' : 'open' ) ) );
}
function cbm_line_r_save( WP_REST_Request $req ) {
	$k = (string) $req['k']; $v = trim( (string) $req['v'] ); $o = (array) get_option( 'cbm_line', array() ); $bad = new WP_Error( 'cbm', 'This could not be saved.', array( 'status' => 400 ) );
	if ( in_array( $k, array( 'hours', 'urgent', 'back', 'civi', 'block', 'hidden', 'callstart', 'callend', 'livevm', 'brief', 'digest', 'week', 'today', 'notes', 'remind', 'later', 'otp', 'auto', 'minyan', 'rec', 'recall', 'rectell', 'ai', 'lists', 'givemonthly', 'team', 'class', 'classrec', 'classmute', 'groups', 'report', 'give', 'givephone', 'suggest', 'follow', 'asks', 'tmenu', 'callme', 'webform', 'aipolish', 'aitr', 'aibrief', 'ainotes' ), true ) ) $v = '1' === $v ? 1 : 0;
	elseif ( in_array( $k, array( 'from', 'to', 'todayat', 'morning', 'evening' ), true ) ) { if ( ! preg_match( '/^([01]\d|2[0-3]):[0-5]\d$/', $v ) ) return $bad; }
	elseif ( 'days' === $k ) { if ( ! preg_match( '/^0?1?2?3?4?5?6?$/', $v ) ) return $bad; }
	elseif ( 'reportto' === $k ) { $v = sanitize_email( $v ); if ( ! is_email( $v ) ) return cbm_line_bad( 'Please check the email address.' ); }
	elseif ( 'subjects' === $k ) { $v = array(); foreach ( explode( ',', (string) $req['v'] ) as $a ) { $a = mb_substr( trim( sanitize_text_field( $a ) ), 0, 40 ); if ( '' !== $a ) $v[] = $a; } $v = implode( ', ', array_slice( array_unique( $v ), 0, 8 ) ); }
	elseif ( 'aimodel' === $k ) { if ( ! in_array( $v, array( 'best', 'fast' ), true ) ) return $bad; }
	elseif ( 'goal' === $k ) { $v = (int) $v; if ( $v < 0 || $v > 200 ) return $bad; } elseif ( 'goalper' === $k ) { if ( ! in_array( $v, array( 'day', 'week' ), true ) ) return $bad; } elseif ( 'address' === $k ) { $v = sanitize_text_field( $v ); if ( mb_strlen( $v ) > 160 ) return cbm_line_bad( 'That is too long (160 letters at most).' ); }
	elseif ( 'classnext' === $k ) { $v = sanitize_text_field( $v ); if ( mb_strlen( $v ) > 120 ) return cbm_line_bad( 'That is too long (120 letters at most).' ); }
	elseif ( 'giveto' === $k ) { if ( ! in_array( $v, array( 'givewp', 'civi', 'none' ), true ) ) return $bad; }
	elseif ( 'giveurl' === $k ) { $v = esc_url_raw( $v ); if ( '' !== $v && ! preg_match( '#^https://[^/\s]+#', $v ) ) return cbm_line_bad( 'Please check the address. It starts with https://' ); }
	elseif ( 'givecon' === $k ) { if ( ! preg_match( '/^[\w-]{0,64}$/', $v ) ) return cbm_line_bad( 'The name has only letters, numbers, - and _.' ); }
	elseif ( 'replies' === $k ) { $l = json_decode( $v, true ); if ( ! is_array( $l ) || count( $l ) > 20 ) return cbm_line_bad( 'At most 20 saved replies.' ); $v = array(); foreach ( $l as $a ) { $x = trim( sanitize_textarea_field( (string) $a ) ); if ( mb_strlen( $x ) > 600 ) return cbm_line_bad( 'That is too long (600 letters at most).' ); if ( '' !== $x ) $v[] = $x; } }
	elseif ( 'who' === $k ) { if ( ! in_array( $v, array( 'texted', 'all' ), true ) ) return $bad; }
	elseif ( 'mneed' === $k ) { $v = (int) $v; if ( $v < 1 || $v > 20 ) return $bad; }
	elseif ( 'mword' === $k ) { $v = cbm_line_norm( $v ); if ( ! preg_match( '/^[\p{L}\p{N}]{3,20}$/u', $v ) || in_array( $v, cbm_line_reserved(), true ) ) return cbm_line_bad( 'Please choose one other word, 3 to 20 letters.' ); if ( $b = cbm_words_bad( array( $v ), 'mword' ) ) return cbm_line_bad( $b ); }
	elseif ( 'answers' === $k ) {
		$l = json_decode( $v, true ); if ( ! is_array( $l ) || count( $l ) > 15 ) return cbm_line_bad( 'At most 15 answers.' ); $v = array();
		foreach ( $l as $a ) { $w = array_values( array_filter( array_map( 'cbm_line_norm', explode( ',', (string) ( $a[0] ?? '' ) ) ) ) ); $x = trim( sanitize_textarea_field( (string) ( $a[1] ?? '' ) ) ); if ( ! $w && '' === $x ) continue;
			if ( ! $w || '' === $x ) return cbm_line_bad( 'Every answer needs a word and a reply.' ); if ( array_intersect( $w, cbm_line_reserved() ) ) return cbm_line_bad( 'These words already do something else: ' . implode( ', ', array_intersect( $w, cbm_line_reserved() ) ) . '.' ); if ( $b = cbm_words_bad( $w, 'answers' ) ) return cbm_line_bad( $b ); if ( mb_strlen( $x ) > 300 || mb_strlen( implode( ', ', $w ) ) > 150 ) return cbm_line_bad( 'That is too long (300 letters at most).' ); $v[] = array( implode( ', ', $w ), $x ); }
	}
	elseif ( 'text' === $k || 'mtext' === $k || 'giveask' === $k ) { $v = sanitize_textarea_field( $v ); if ( '' === $v || mb_strlen( $v ) > 300 ) return new WP_Error( 'cbm', '' === $v ? 'Write a message first.' : 'That is too long (300 letters at most).', array( 'status' => 400 ) ); }
	else return $bad;
	if ( 'civi' === $k && $v && ! cbm_line()['civi'] ) { global $wpdb; $wpdb->query( 'UPDATE ' . cbm_sms_table() . ' SET crm = -1 WHERE crm = 0' ); } // what came while it was off stays out
	if ( 'back' === $k && ! $v ) delete_option( 'cbm_line_back' );
	if ( in_array( $k, array( 'give', 'givephone' ), true ) && $v && '' === cbm_give_key() ) return cbm_line_bad( 'Stripe is not connected yet.' ); if ( 'givephone' === $k && $v && empty( cbm_line()['givecon'] ) ) return cbm_line_bad( 'Save the name of the connector first.' );
	$o[ $k ] = $v; update_option( 'cbm_line', $o, true ); return cbm_line_state();
}
function cbm_line_r_block( WP_REST_Request $req ) {
	global $wpdb; $p = cbm_sms_e164( $req['peer'] ); $l = cbm_line_list(); $on = '1' === (string) $req['on'];
	if ( ! $p ) return new WP_Error( 'cbm', 'This number cannot be blocked.', array( 'status' => 400 ) );
	if ( $on && in_array( cbm_call_tail( $p ), array( cbm_call_tail( cb_ivr_opt( 'ring' ) ), cbm_call_tail( cbm_sms_cred()['TWILIO_PHONE_NUMBER'] ?? '' ) ), true ) ) return new WP_Error( 'cbm', 'This is our own number.', array( 'status' => 400 ) );
	if ( $on ) { $l[ $p ] = time(); $wpdb->update( cbm_sms_table(), array( 'is_read' => 1 ), array( 'peer' => $p ) ); if ( ! cbm_line()['block'] ) { $o = (array) get_option( 'cbm_line', array() ); $o['block'] = 1; update_option( 'cbm_line', $o, true ); } } else unset( $l[ $p ] );
	update_option( 'cbm_line_blocked', $l, true ); return cbm_line_state();
}
add_action( 'rest_api_init', function () {
	register_rest_route( 'cbmail/v1', '/sms/line', array( array( 'methods' => 'GET', 'callback' => 'cbm_line_state', 'permission_callback' => 'cbm_can' ), array( 'methods' => 'POST', 'callback' => 'cbm_line_r_save', 'permission_callback' => 'cbm_can' ) ) );
	register_rest_route( 'cbmail/v1', '/sms/block', array( 'methods' => 'POST', 'callback' => 'cbm_line_r_block', 'permission_callback' => 'cbm_can' ) );
} );
