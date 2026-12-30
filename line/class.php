<?php
/**
 * Chabad Line: the class line. People call the Chabad number and press # : a live class, or a recorded one.
 * The teacher starts it in the app (Class line) and is connected by the phone's dialer or over the internet. Listeners are muted (setting classmute) and press star to raise a hand.
 * Option cbm_class = the classes [{id, title, at, sec, file, on, came, re}], newest first; option cbm_class_live = the class going on {id, title, at, host, on, left, conf, p: {call: {n, in, m, h, q}}}.
 * Sound: ../cbm-classes/<id>.mp3 (outside the website; 16 kHz, 32 kbit/s, exactly 4,000 bytes a second, so a caller can go back and ahead). A recording at Twilio is deleted once our copy is checked.
 * Closed on Shabbat and Yom Tov. Steps of the phone menu (menu.php): class, classkey, classplay, classseek, classdone, classwait, classyou, classev, classrec.
 */
if ( ! defined( 'ABSPATH' ) ) exit;
const CBM_ROOM = 'chabad-class';

function cbm_class_dir() { $d = (string) apply_filters( 'cbm_class_dir', CBL_DATA . '/cbm-classes' ); if ( ! is_dir( $d ) ) mkdir( $d, 0700 ); return $d; }
/** Read, change and save one option while nobody else does (many callers can come at the same second). $f gets the value and gives back the new one. */
function cbm_class_do( $o, $f ) {
	global $wpdb; $wpdb->get_var( "SELECT GET_LOCK('$o', 8)" ); wp_cache_delete( $o, 'options' ); wp_cache_delete( 'notoptions', 'options' );
	try { $v = $f( (array) get_option( $o, array() ) ); update_option( $o, $v, false ); } finally { $wpdb->query( "SELECT RELEASE_LOCK('$o')" ); } return $v;
}
function cbm_class_live( $f = null ) { if ( $f ) return cbm_class_do( 'cbm_class_live', $f ); return (array) get_option( 'cbm_class_live', array() ); }
function cbm_class_all( $f = null ) { if ( $f ) return cbm_class_do( 'cbm_class', $f ); return (array) get_option( 'cbm_class', array() ); }
function cbm_class_set( $id, $v ) { return cbm_class_all( function ( $l ) use ( $id, $v ) { foreach ( $l as $i => $x ) if ( $x['id'] === $id ) $l[ $i ] = $v + $x; return $l; } ); }
function cbm_class_one( $id ) { foreach ( cbm_class_all() as $x ) if ( $x['id'] === $id ) return $x; return null; }
function cbm_class_id( $q ) { $c = (string) ( $q['c'] ?? '' ); return preg_match( '/^[a-f0-9]{40}$/', $c ) ? $c : ''; }
function cbm_class_url( $step, $q = array() ) { return cb_ivr_x( cb_ivr_url( $step, $q ) ); }
function cbm_class_shown() { return array_slice( array_values( array_filter( cbm_class_all(), function ( $x ) { return ! empty( $x['file'] ) && ! empty( $x['on'] ); } ) ), 0, 9 ); }

/** Seconds until Shabbat or Yom Tov begins (5 minutes early), $max at most. Every call of the class line ends by then. */
function cbm_class_left( $max ) { $n = cbm_line_now(); for ( $i = 0; $i <= $max; $i += 300 ) if ( cb_ivr_quiet( $n->modify( "+$i seconds" ) ) ) return max( 0, $i - 300 ); return $max; }
function cbm_class_bye() { return cb_ivr_say( 'The class line is closed on Shabbat and Jewish holidays.' ) . '<Hangup/>'; }

/* ---------- on the phone ---------- */
function cbm_class_room( $attr, $limit, $star ) {
	$a = ''; foreach ( $attr + array( 'beep' => 'false', 'statusCallback' => cb_ivr_url( 'classev' ), 'statusCallbackMethod' => 'POST', 'statusCallbackEvent' => 'start end join leave mute' ) as $k => $v ) $a .= " $k=\"" . cb_ivr_x( $v ) . '"';
	return '<Dial' . ( $star ? ' hangupOnStar="true"' : '' ) . ' timeLimit="' . max( 20, cbm_class_left( $limit ) ) . '" action="' . cbm_class_url( 'classdone' ) . '"><Conference' . $a . '>' . CBM_ROOM . '</Conference></Dial>';
}
function cbm_class_seat( $m ) { return cbm_class_room( array( 'muted' => $m ? 'true' : 'false', 'startConferenceOnEnter' => 'false', 'endConferenceOnExit' => 'false', 'waitUrl' => cb_ivr_url( 'classwait' ), 'waitMethod' => 'POST' ), 10800, true ); }
function cbm_class_host( $sid ) {
	global $wpdb; $id = ''; $l = cbm_class_live( function ( $s ) use ( $sid, &$id ) { if ( empty( $s['id'] ) ) return $s; $s['host'] = $sid; $s['on'] = 0; $id = $s['id']; return $s; } ); if ( ! $id ) return '<Hangup/>';
	$wpdb->query( $wpdb->prepare( 'INSERT IGNORE INTO ' . cbm_sms_table() . " (sid, dir, peer, body, media, status, is_read, crm, created_at) VALUES (%s, 'cls', 'class', '', '[]', 'host', 1, -1, %s)", $sid, current_time( 'mysql', true ) ) ); // so our own call is not shown as a missed one
	return cbm_class_room( array( 'startConferenceOnEnter' => 'true', 'endConferenceOnExit' => 'true', 'waitUrl' => '' ), 14400, false );
}
function cbm_class_on( $s ) { return ! empty( $s['id'] ) && empty( $s['end'] ) && ( ! empty( $s['on'] ) || ( ! empty( $s['left'] ) && time() - $s['left'] < 180 ) ); }
/** A caller sits down in the class, or waits for it. */
function cbm_class_join( $p, $say ) {
	global $wpdb; $sid = (string) ( $p['CallSid'] ?? '' ); $o = cbm_line(); $n = cbm_ph_peer( $p['From'] ?? '' ); $m = $o['classmute'] ? 1 : 0;
	$wpdb->update( cbm_sms_table(), array( 'status' => 'class', 'is_read' => 1 ), array( 'sid' => $sid, 'dir' => 'cin' ) );
	$s = cbm_class_live( function ( $s ) use ( $sid, $n, $m ) { $s['p'][ $sid ] = array( 'n' => $n, 'in' => 0, 'm' => $m, 'h' => 0, 'q' => 0, 'at' => time() ); return $s; } );
	$on = cbm_class_on( $s ); return cb_ivr_say( $say . ( $o['classrec'] ? ( $on ? ' It is being recorded.' : ' The class will be recorded.' ) : '' ) . ( $m ? ' You will be able to listen. To ask a question, press star.' : ' Everyone can hear you.' ) ) . cbm_class_seat( $m );
}
function cbm_class_menu( $p, $twice = true ) {
	$o = cbm_line(); $t = 'There is no live class right now.' . ( '' !== $o['classnext'] ? ' The next class: ' . rtrim( $o['classnext'], '. ' ) . '.' : '' ); $l = '';
	foreach ( cbm_class_shown() as $i => $x ) $l .= ' For ' . $x['title'] . ', ' . wp_date( 'F j', $x['at'] ) . ', press ' . ( $i + 1 ) . '.';
	$t .= ( $l ? ' To hear a recorded class:' . $l : '' ) . ' To wait for a live class to begin, press 0. To return to the main menu, press star.';
	$g = '<Gather input="dtmf" numDigits="1" finishOnKey="" timeout="7" action="' . cbm_class_url( 'classkey' ) . '">'; return $g . cb_ivr_say( "Welcome to the class line of Chabad. $t" ) . '</Gather>' . ( $twice ? $g . cb_ivr_say( $t ) . '</Gather>' : '' ) . cb_ivr_say( 'Goodbye.' ) . '<Hangup/>';
}
function cbm_class_play( $x, $f, $intro ) { // in pieces of 5 minutes; Twilio does not play one sound of more than 40
	$f = max( 0, min( (int) $f, $x['sec'] - 5 ) ); $h = $intro ? cb_ivr_say( 'Press 1 to go back half a minute, 3 to go ahead, or star for the other classes.' ) : '';
	$end = $f + cbm_class_left( $x['sec'] - $f + 300 ); for ( $i = $f; $i < min( $x['sec'], $end ); $i += 300 ) $h .= '<Play>' . cb_ivr_x( ( cbl( 'api' ) . 'cbmail/v1/sms/classaudio/' ) . $x['id'] . "?f=$i" ) . '</Play>';
	return '<Gather input="dtmf" numDigits="1" finishOnKey="" timeout="2" action="' . cbm_class_url( 'classseek', array( 'c' => $x['id'], 'f' => $f, 't' => time() + ( $intro ? 7 : 1 ) ) ) . '">' . $h . '</Gather>' . ( $end < $x['sec'] ? cbm_class_bye() : cb_ivr_say( 'That was the end of the class.' ) . cb_ivr_go( 'class' ) );
}
/** A call that the teacher makes to start the class: before the usual steps of calls.php. */
add_filter( 'cb_ivr_answer', function ( $x, $step, $q, $p ) {
	if ( null !== $x ) return $x; $sid = (string) ( $p['CallSid'] ?? '' ); if ( ! preg_match( '/^CA[0-9a-f]{32}$/', $sid ) ) return $x;
	if ( 'webcall' === $step ) { $k = (string) ( $p['pass'] ?? '' ); if ( ! preg_match( '/^[a-f0-9]{32}$/', $k ) || 'class' !== get_transient( 'cbm_call_w' . $k ) ) return $x; delete_transient( 'cbm_call_w' . $k ); return cb_ivr_quiet() ? '<Hangup/>' : cbm_class_host( $sid ); }
	if ( 'start' === $step && $at = (int) get_transient( 'cbm_class_next' ) ) { $r = cbm_call_tail( cb_ivr_opt( 'ring' ) ); if ( time() - $at > 120 || 10 !== strlen( $r ) || cbm_call_tail( $p['From'] ?? '' ) !== $r || cb_ivr_quiet() ) return $x; delete_transient( 'cbm_class_next' ); return cbm_class_host( $sid ); }
	return $x;
}, 8, 4 );
/** Callers. After all other steps, so the usual menu, blocking and the list of calls work as always. */
add_filter( 'cb_ivr_answer', function ( $x, $step, $q, $p ) {
	if ( null !== $x ) return $x; $k = (string) ( $p['Digits'] ?? '' );
	if ( 'start' !== $step && 0 !== strpos( $step, 'class' ) && ! ( 'key' === $step && '#' === $k && ! cbm_menu_on() ) ) return $x; // with the menu of menu.php, a number of the menu leads to step "class"
	try {
		$o = cbm_line(); $s = cbm_class_live(); $sid = (string) ( $p['CallSid'] ?? '' ); global $wpdb;
		if ( 'start' === $step ) return $o['class'] && cbm_class_on( $s ) && ! cb_ivr_quiet() && empty( $q['again'] ) && ( $ck = cbm_menu_on() ? cbm_menu_class_key() : 'the pound key' ) ? preg_replace( '/(<Gather[^>]*>)/', '$1' . cb_ivr_say( "A class is going on now. To join, press $ck." ), cb_ivr_step( 'start', $q, $p ), 1 ) : $x;
		if ( 'classev' === $step ) { cbm_class_ev( $p ); return ''; }
		if ( 'classrec' === $step ) { cbm_class_rec( cbm_class_id( $q ), $p ); return ''; }
		if ( 'classyou' === $step ) return cb_ivr_say( 'You can speak now.' );
		if ( in_array( $step, array( 'classwait', 'classdone' ), true ) && cbm_class_left( 300 ) < 300 ) return cbm_class_bye();
		if ( 'classwait' === $step ) return ( empty( $q['n'] ) ? '<Pause length="2"/>' : cb_ivr_say( 'Please stay on the line. The class will begin soon.' ) ) . '<Pause length="45"/>' . cb_ivr_go( 'classwait', array( 'n' => 1 ) );
		if ( 'classdone' === $step ) {
			if ( $sid === ( $s['host'] ?? '' ) || 'completed' === ( $p['CallStatus'] ?? '' ) ) return '<Hangup/>'; $me = $s['p'][ $sid ] ?? array( 'm' => 1, 'h' => 0 );
			if ( ! empty( $s['id'] ) && empty( $s['end'] ) ) {
				$c = ! empty( $s['on'] ) && ! empty( $s['conf'] ) ? cbm_sms_api( 'GET', '/Conferences/' . $s['conf'] . '.json', null, 4 ) : null;
				if ( ! is_array( $c ) || 'completed' === ( $c['status'] ?? '' ) ) return cb_ivr_say( 'The teacher has left the call. If the class was cut off, please stay on the line. Otherwise, you may hang up now.' ) . cbm_class_seat( $me['m'] );
				$say = ! $me['m'] ? 'You are muted again.' : ( $me['h'] ? 'Your hand is down.' : 'Your hand is raised. The teacher will call on you.' );
				cbm_class_live( function ( $s ) use ( $sid, $me ) { if ( isset( $s['p'][ $sid ] ) ) { $s['p'][ $sid ]['h'] = $me['m'] && ! $me['h'] ? 1 : 0; $s['p'][ $sid ]['m'] = 1; } return $s; } ); return cb_ivr_say( $say ) . cbm_class_seat( 1 );
			}
			return ! empty( $s['end'] ) && time() - $s['end'] < 300 ? cb_ivr_say( 'The class has ended. Thank you for joining.' ) . '<Hangup/>' : cbm_class_menu( $p, false ); // star while waiting
		}
		if ( ! $o['class'] ) return 'key' === $step ? null : '<Hangup/>';
		if ( cb_ivr_quiet() ) return cb_ivr_say( 'The class line is closed on Shabbat and Jewish holidays.' ) . '<Hangup/>';
		if ( 'key' === $step || 'class' === $step ) { if ( cbm_class_on( $s ) ) return cbm_class_join( $p, 'You are joining the class.' ); $wpdb->update( cbm_sms_table(), array( 'status' => 'class', 'is_read' => 1 ), array( 'sid' => $sid, 'dir' => 'cin' ) ); return cbm_class_menu( $p ); }
		if ( 'classkey' === $step ) {
			if ( '0' === $k ) return cbm_class_join( $p, cbm_class_on( $s ) ? 'You are joining the class.' : 'Please stay on the line. The class will begin soon.' ); if ( '*' === $k ) { $wpdb->update( cbm_sms_table(), array( 'status' => 'calling', 'crm' => 0 ), array( 'sid' => $sid, 'dir' => 'cin', 'status' => 'class' ) ); return cb_ivr_go( 'start' ); }
			$c = cbm_class_shown()[ (int) $k - 1 ] ?? null; return $c && ctype_digit( $k ) ? cbm_class_play( $c, 0, true ) : cb_ivr_say( 'Sorry, that is not one of the options.' ) . cbm_class_menu( $p, false );
		}
		if ( 'classseek' === $step ) {
			$c = cbm_class_one( cbm_class_id( $q ) ); $by = array( '1' => -30, '3' => 30, '7' => -300, '9' => 300 ); if ( ! $c || empty( $c['on'] ) || empty( $c['file'] ) || '*' === $k ) return cbm_class_menu( $p, false );
			return cbm_class_play( $c, (int) ( $q['f'] ?? 0 ) + max( 0, time() - (int) ( $q['t'] ?? time() ) ) + ( $by[ $k ] ?? 0 ), false );
		}
		return '<Hangup/>';
	} catch ( Throwable $e ) { error_log( 'Chabad Line, class: ' . $e->getMessage() ); return in_array( $step, array( 'start', 'key' ), true ) ? null : '<Hangup/>'; }
}, 40, 4 );

/** Twilio tells who came, left, was muted. The news can arrive out of order: SequenceNumber. */
function cbm_class_ev( $p ) {
	$e = (string) ( $p['StatusCallbackEvent'] ?? '' ); $sid = (string) ( $p['CallSid'] ?? '' ); $conf = (string) ( $p['ConferenceSid'] ?? '' ); $n = (int) ( $p['SequenceNumber'] ?? 0 ); if ( ! preg_match( '/^CF[0-9a-f]{32}$/', $conf ) ) return; $rec = '';
	cbm_class_live( function ( $s ) use ( $e, $sid, $conf, $n, &$rec ) {
		if ( '' !== $sid && $sid === ( $s['host'] ?? '' ) ) {
			if ( 'participant-join' === $e && empty( $s['on'] ) && ( $s['gone'] ?? '' ) !== $sid && ! empty( $s['id'] ) ) { $s['on'] = 1; $s['left'] = 0; $s['conf'] = $conf; $rec = $s['id']; }
			if ( 'participant-leave' === $e ) { $s['on'] = 0; $s['left'] = time(); $s['gone'] = $sid; }
			return $s;
		}
		if ( ! isset( $s['p'][ $sid ] ) ) return $s; $x = $s['p'][ $sid ]; $key = $conf . '|'; if ( ( $x['c'] ?? '' ) === $key && $n < $x['q'] ) return $s; $x['c'] = $key; $x['q'] = $n;
		if ( 'participant-join' === $e ) { $x['in'] = 1; $x['was'] = 1; } if ( 'participant-leave' === $e ) $x['in'] = 0; if ( 'participant-mute' === $e ) $x['m'] = 1; if ( 'participant-unmute' === $e ) { $x['m'] = 0; $x['h'] = 0; }
		$s['p'][ $sid ] = $x; return $s;
	} );
	if ( $rec && cbm_line()['classrec'] ) { $d = cbm_sms_api( 'POST', "/Calls/$sid/Recordings.json", array( 'RecordingChannels' => 'mono', 'RecordingStatusCallback' => cb_ivr_url( 'classrec', array( 'c' => $rec ) ), 'RecordingStatusCallbackEvent' => 'completed' ), 6 ); if ( is_wp_error( $d ) ) cbm_push_notify( 'texts', 'The class is not being recorded', $d->get_error_message(), '/#class', 'class', true ); else cbm_class_all( function ( $l ) use ( $rec, $d ) { foreach ( $l as $i => $x ) if ( $x['id'] === $rec ) $l[ $i ]['re'][ (string) $d['sid'] ] = 0; return $l; } ); }
}
function cbm_class_rec( $id, $p ) {
	$r = (string) ( $p['RecordingSid'] ?? '' ); $sec = (int) ( $p['RecordingDuration'] ?? 0 ); if ( ! $id || ! preg_match( '/^RE[0-9a-f]{32}$/', $r ) ) return;
	cbm_class_all( function ( $l ) use ( $id, $r, $sec ) { foreach ( $l as $i => $x ) if ( $x['id'] === $id && isset( $x['re'][ $r ] ) && ! $x['re'][ $r ] ) $l[ $i ]['re'][ $r ] = max( 1, $sec ); return $l; } ); cbm_class_bg( 'cbm_class_work();' );
}
function cbm_class_bg( $code ) { if ( ! defined( 'CBM_NO_BG' ) && function_exists( 'exec' ) ) try { @exec( 'cd ' . escapeshellarg( untrailingslashit( ABSPATH ) ) . ' && (sleep 2; ' . cbl_php() . ' cron.php run ' . escapeshellarg( $code ) . ') >/dev/null 2>&1 &' ); } catch ( Throwable $e ) {} }

/** The class is over: who listened is kept, whoever is still on the line is let go. */
function cbm_class_end() {
	$s = cbm_class_live(); if ( empty( $s['id'] ) ) return; $id = $s['id']; $came = array(); foreach ( (array) ( $s['p'] ?? array() ) as $x ) if ( ! empty( $x['was'] ) ) $came[ $x['n'] ] = 1;
	cbm_class_live( function ( $s ) { $s['end'] = time(); $s['on'] = 0; $s['was'] = $s['id'] ?? ''; unset( $s['id'] ); return $s; } );
	if ( ! empty( $s['conf'] ) ) cbm_sms_api( 'POST', '/Conferences/' . $s['conf'] . '.json', array( 'Status' => 'completed' ), 6 ); if ( ! empty( $s['left'] ) ) cbm_class_drop( $s );
	cbm_class_set( $id, array( 'came' => array_map( 'strval', array_keys( $came ) ), 'over' => 1, 'long' => time() - $s['at'] ) ); cbm_class_bg( 'cbm_class_work();' );
}
function cbm_class_drop( $s ) { foreach ( (array) ( $s['p'] ?? array() ) as $c => $x ) if ( ! empty( $x['in'] ) ) cbm_sms_api( 'POST', "/Calls/$c.json", array( 'Status' => 'completed' ), 5 ); }
/** What was left open: a teacher who did not come back, a class that never began, callers who waited half an hour. */
function cbm_class_settle() {
	$s = cbm_class_live(); if ( ! $s ) return;
	if ( cbm_class_left( 300 ) < 300 ) { if ( ! empty( $s['id'] ) ) cbm_class_end(); elseif ( ! empty( $s['p'] ) ) { cbm_class_drop( $s ); cbm_class_live( function ( $s ) { $s['p'] = array(); return $s; } ); } return; }
	if ( ! empty( $s['id'] ) ) { if ( ( empty( $s['on'] ) && ! empty( $s['left'] ) && time() - $s['left'] > 180 ) || time() - $s['at'] > 5 * HOUR_IN_SECONDS ) cbm_class_end(); elseif ( empty( $s['on'] ) && empty( $s['left'] ) && time() - $s['at'] > 300 ) { cbm_class_live( function ( $s ) { unset( $s['id'] ); return $s; } ); $id = $s['id']; cbm_class_all( function ( $l ) use ( $id ) { return array_values( array_filter( $l, function ( $x ) use ( $id ) { return $x['id'] !== $id || $x['re'] || $x['file']; } ) ); } ); } return; }
	$old = array_filter( (array) ( $s['p'] ?? array() ), function ( $x ) { return time() - $x['at'] > 1800; } ); if ( ! $old ) return; cbm_class_drop( array( 'p' => $old ) );
	cbm_class_live( function ( $s ) use ( $old ) { if ( empty( $s['id'] ) ) $s['p'] = array_diff_key( (array) ( $s['p'] ?? array() ), $old ); return $s; } );
}

/* ---------- recordings: fetched, checked, made ready; in the background ---------- */
function cbm_class_py( $out, $in ) { $o = array(); $c = 1; exec( 'nice -n 15 timeout 1500 ' . escapeshellarg( cbm_vt_dir() . '/venv/bin/python' ) . ' ' . escapeshellarg( cbm_vt_dir() . '/class-sound.py' ) . ' ' . escapeshellarg( $out ) . ' ' . implode( ' ', array_map( 'escapeshellarg', $in ) ) . ' 2>/dev/null', $o, $c ); return 0 === $c ? (int) end( $o ) : 0; }
function cbm_class_work() {
	if ( 'cli' !== PHP_SAPI ) return; $d = cbm_class_dir(); $lock = fopen( "$d/lock", 'c' ); if ( ! $lock || ! flock( $lock, LOCK_EX | LOCK_NB ) ) return; wp_cache_delete( 'cbm_class', 'options' );
	foreach ( cbm_class_all() as $x ) {
		if ( ! empty( $x['up'] ) && is_file( "$d/{$x['id']}.up" ) ) { $n = cbm_class_py( "$d/{$x['id']}.tmp", array( "$d/{$x['id']}.up" ) ); if ( $n > 0 ) { rename( "$d/{$x['id']}.tmp", "$d/{$x['id']}.mp3" ); cbm_class_set( $x['id'], array( 'sec' => $n, 'file' => 1, 'up' => 0 ) ); } else cbm_class_set( $x['id'], array( 'up' => 0, 'bad' => 1 ) ); @unlink( "$d/{$x['id']}.up" ); @unlink( "$d/{$x['id']}.tmp" ); continue; }
		if ( empty( $x['re'] ) || empty( $x['over'] ) || ! empty( $x['done'] ) || (int) ( $x['try'] ?? 0 ) >= 12 ) continue; $in = array(); $sum = 0;
		foreach ( $x['re'] as $r => $sec ) {
			if ( ! $sec ) { $a = cbm_sms_api( 'GET', "/Recordings/$r.json" ); if ( is_wp_error( $a ) || 'completed' !== ( $a['status'] ?? '' ) ) { if ( time() - $x['at'] < DAY_IN_SECONDS ) continue 2; continue; } $sec = max( 1, (int) $a['duration'] ); } // the news about it did not come
			$f = "$d/$r.part"; if ( ! is_file( $f ) && ( ! cbm_rec_get( $r, "$f.x" ) || ! cbm_rec_whole( "$f.x", $sec ) || ! rename( "$f.x", $f ) ) ) { @unlink( "$f.x" ); cbm_class_set( $x['id'], array( 'try' => (int) ( $x['try'] ?? 0 ) + 1 ) ); continue 2; } $in[ $r ] = $f; $sum += $sec;
		}
		if ( ! $in ) continue; $n = cbm_class_py( "$d/{$x['id']}.tmp", array_values( $in ) );
		if ( $n < 1 || abs( $n - $sum ) > max( 3, $sum * 0.02 ) ) { @unlink( "$d/{$x['id']}.tmp" ); cbm_class_set( $x['id'], array( 'try' => (int) ( $x['try'] ?? 0 ) + 1 ) ); continue; }
		wp_cache_delete( 'cbm_class', 'options' ); if ( ! cbm_class_one( $x['id'] ) ) { @unlink( "$d/{$x['id']}.tmp" ); } else { rename( "$d/{$x['id']}.tmp", "$d/{$x['id']}.mp3" ); chmod( "$d/{$x['id']}.mp3", 0600 ); cbm_class_set( $x['id'], array( 'sec' => $n, 'file' => 1, 'done' => 1 ) ); cbm_push_notify( 'texts', 'The class recording is ready', $x['title'] . ( $x['on'] ? ( '. People can hear it: ' . cbl( 'num' ) . ', then #.' ) : '' ), '/#class', 'class' ); }
		foreach ( $in as $r => $f ) { cbm_rec_twdel( $r ); @unlink( $f ); }
	}
	flock( $lock, LOCK_UN );
}
add_action( 'cbm_sched_tick', 'cbm_class_settle', 36 ); add_action( 'cbm_sched_tick', 'cbm_class_work', 97 );

/** The sound for the phone (Twilio collects it; only classes that are on the phone line) or for the app. $f = from which second, 5 minutes at most. */
function cbm_class_out( $id, $f = null ) {
	$p = cbm_class_dir() . "/$id.mp3"; $n = is_file( $p ) ? (int) filesize( $p ) : 0; $from = null === $f ? 0 : intdiv( max( 0, (int) $f ) * 4000, 144 ) * 144; if ( ! $n || $from >= $n ) return new WP_Error( 'cbm', 'Not found', array( 'status' => 404 ) );
	$len = null === $f ? $n : min( $n, intdiv( ( max( 0, (int) $f ) + 300 ) * 4000, 144 ) * 144 ) - $from; while ( ob_get_level() ) ob_end_clean(); nocache_headers(); header( 'Content-Type: audio/mpeg' ); header( 'Content-Length: ' . $len ); header( 'X-Content-Type-Options: nosniff' ); header( 'X-Robots-Tag: noindex' );
	$h = fopen( $p, 'rb' ); fseek( $h, $from ); while ( $len > 0 && ! feof( $h ) ) { $b = fread( $h, min( 65536, $len ) ); $len -= strlen( $b ); echo $b; flush(); } exit; // phpcs:ignore
}

/* ---------- in the app ---------- */
function cbm_class_state() {
	cbm_class_settle(); $s = cbm_class_live(); $o = cbm_line(); $p = array_filter( (array) ( $s['p'] ?? array() ), function ( $x ) { return ! empty( $x['in'] ); } ); $ap = array_column( cbm_class_all(), 'came' ); $n = cbm_sms_names( array_diff( array_unique( array_merge( array_column( $p, 'n' ), array_merge( array(), ...array_filter( $ap ) ) ) ), array( 'private' ) ) );
	$nm = function ( $x ) use ( $n ) { return 'private' === $x ? 'Private number' : ( ( $n[ $x ] ?? '' ) ?: cbm_sms_pretty( $x ) ); }; $l = array(); foreach ( $p as $c => $x ) $l[] = array( 'c' => $c, 'peer' => $x['n'], 'name' => $nm( $x['n'] ), 'm' => (int) $x['m'], 'h' => (int) $x['h'] );
	usort( $l, function ( $a, $b ) { return $b['h'] - $a['h'] ?: $a['m'] - $b['m'] ?: strcasecmp( $a['name'], $b['name'] ); } );
	return array( 'live' => ! empty( $s['id'] ) ? array( 'title' => $s['title'], 'at' => $s['at'], 'on' => (int) $s['on'], 'left' => (int) ( $s['left'] ?? 0 ), 'rec' => (int) $o['classrec'] ) : null, 'here' => $l, 'items' => array_map( function ( $x ) use ( $nm, $s ) { return array( 'id' => $x['id'], 'title' => $x['title'], 'at' => $x['at'], 'sec' => (int) $x['sec'], 'file' => (int) $x['file'], 'on' => (int) $x['on'], 'came' => array_map( $nm, (array) ( $x['came'] ?? array() ) ), 'wait' => ! empty( $x['up'] ) || ( $x['re'] && ! $x['file'] && (int) ( $x['try'] ?? 0 ) < 12 ), 'bad' => ! empty( $x['bad'] ) || (int) ( $x['try'] ?? 0 ) >= 12 ); }, array_values( array_filter( cbm_class_all(), function ( $x ) use ( $s ) { return $x['id'] !== ( $s['id'] ?? '' ); } ) ) ), 'next' => $o['classnext'], 'last' => cbm_class_all()[0]['title'] ?? '' );
}
function cbm_class_r( WP_REST_Request $q ) {
	if ( 'GET' === $q->get_method() ) { if ( '' !== (string) $q['sound'] ) return cbm_class_one( (string) $q['sound'] ) ? cbm_class_out( (string) $q['sound'] ) : cbm_line_bad( 'Not found', 404 ); return cbm_class_state(); }
	$do = (string) $q['do']; $s = cbm_class_live(); $title = mb_substr( trim( sanitize_text_field( (string) $q['title'] ) ), 0, 80 ); $id = (string) $q['id']; $c = (string) $q['c'];
	if ( ! cbm_line()['class'] && ! in_array( $do, array( 'end', 'del' ), true ) ) return cbm_line_bad( 'The class line is turned off in Settings.' );
	if ( 'go' === $do ) {
		$ring = cb_ivr_opt( 'ring' ); $our = cbm_sms_e164( cbm_sms_cred()['TWILIO_PHONE_NUMBER'] ?? '' ); if ( cb_ivr_quiet() ) return cbm_line_bad( 'Classes are off on Shabbat and Yom Tov.' ); if ( cbm_class_left( 600 ) < 600 ) return cbm_line_bad( 'Shabbat or Yom Tov begins in a few minutes, so a class can’t start now.' ); if ( ! $ring || ! $our ) return cbm_line_bad( 'Calling is not set up.', 500 );
		if ( ! empty( $s['id'] ) && ! empty( $s['on'] ) ) return cbm_line_bad( 'A class is already going on.' ); $app = 'web' === $q['via'] ? cbm_voice_app() : ''; if ( is_wp_error( $app ) ) return $app;
		if ( empty( $s['id'] ) ) {
			if ( '' === $title ) return cbm_line_bad( 'Give the class a name first.' ); $new = bin2hex( random_bytes( 20 ) );
			cbm_class_live( function ( $s ) use ( $new, $title ) { return array( 'id' => $new, 'title' => $title, 'at' => time(), 'on' => 0, 'left' => 0, 'p' => array_filter( (array) ( $s['p'] ?? array() ), function ( $x ) { return ! empty( $x['in'] ); } ) ); } ); // whoever waits comes along
			$old = array(); cbm_class_all( function ( $l ) use ( $new, $title, &$old ) { array_unshift( $l, array( 'id' => $new, 'title' => $title, 'at' => time(), 'sec' => 0, 'file' => 0, 'on' => 1, 'came' => array(), 're' => array() ) ); $old = array_slice( $l, 100 ); return array_slice( $l, 0, 100 ); } ); foreach ( $old as $x ) @unlink( cbm_class_dir() . "/{$x['id']}.mp3" );
		}
		if ( 'web' === $q['via'] ) { $pass = bin2hex( random_bytes( 16 ) ); set_transient( 'cbm_call_w' . $pass, 'class', 120 ); return array( 'ok' => true, 'pass' => $pass, 'token' => cbm_voice_token( $app ) ); }
		set_transient( 'cbm_class_next', time(), 120 ); return array( 'ok' => true, 'dial' => $our );
	}
	if ( 'end' === $do ) { cbm_class_end(); return cbm_class_state(); }
	if ( 'mute' === $do || 'muteall' === $do ) {
		if ( empty( $s['on'] ) || empty( $s['conf'] ) ) return cbm_line_bad( 'The class is not going on right now.' ); $m = '1' === (string) $q['on']; $l = 'mute' === $do ? array_intersect_key( (array) $s['p'], array( $c => 1 ) ) : array_filter( (array) $s['p'], function ( $x ) use ( $m ) { return ! empty( $x['in'] ) && (bool) $x['m'] !== $m; } ); $ok = array(); $e = null;
		foreach ( $l as $k => $x ) { $r = cbm_sms_api( 'POST', '/Conferences/' . $s['conf'] . "/Participants/$k.json", array( 'Muted' => $m ? 'true' : 'false' ) + ( $m || 'mute' !== $do ? array() : array( 'AnnounceUrl' => cb_ivr_url( 'classyou' ), 'AnnounceMethod' => 'POST' ) ), 6 ); if ( is_wp_error( $r ) ) $e = $r; else $ok[] = $k; }
		if ( $e && ! $ok ) return $e; cbm_class_live( function ( $s ) use ( $ok, $m ) { foreach ( $ok as $k ) if ( isset( $s['p'][ $k ] ) ) { $s['p'][ $k ]['m'] = $m ? 1 : 0; $s['p'][ $k ]['h'] = 0; } return $s; } ); return cbm_class_state();
	}
	if ( 'up' === $do ) {
		$f = $q->get_file_params()['sound'] ?? null; if ( '' === $title ) return cbm_line_bad( 'Give the class a name first.' ); if ( ! $f || UPLOAD_ERR_OK !== (int) $f['error'] || ! is_uploaded_file( $f['tmp_name'] ) ) return cbm_line_bad( 'The recording did not arrive. It can be 30 MB at most.' );
		$new = bin2hex( random_bytes( 20 ) ); if ( ! move_uploaded_file( $f['tmp_name'], cbm_class_dir() . "/$new.up" ) ) return cbm_line_bad( 'The recording could not be saved.' ); chmod( cbm_class_dir() . "/$new.up", 0600 );
		$old = array(); cbm_class_all( function ( $l ) use ( $new, $title, &$old ) { array_unshift( $l, array( 'id' => $new, 'title' => $title, 'at' => time(), 'sec' => 0, 'file' => 0, 'on' => 1, 'came' => array(), 're' => array(), 'up' => 1 ) ); $old = array_slice( $l, 100 ); return array_slice( $l, 0, 100 ); } ); foreach ( $old as $x ) @unlink( cbm_class_dir() . "/{$x['id']}.mp3" ); cbm_class_bg( 'cbm_class_work();' ); return cbm_class_state();
	}
	$x = cbm_class_one( $id ); if ( ! $x ) return cbm_line_bad( 'This class was not found.', 404 );
	if ( 'pub' === $do ) cbm_class_set( $id, array( 'on' => '1' === (string) $q['on'] ? 1 : 0 ) );
	elseif ( 'title' === $do ) { if ( '' === $title ) return cbm_line_bad( 'Give the class a name first.' ); cbm_class_set( $id, array( 'title' => $title ) ); }
	elseif ( 'del' === $do ) { if ( $id === ( $s['id'] ?? '' ) ) return cbm_line_bad( 'End the class first.' ); if ( empty( $x['done'] ) ) foreach ( array_keys( (array) $x['re'] ) as $r ) { $e = cbm_rec_twdel( $r ); if ( is_wp_error( $e ) ) return $e; } foreach ( array( 'mp3', 'up', 'tmp' ) as $k ) @unlink( cbm_class_dir() . "/$id.$k" ); cbm_class_all( function ( $l ) use ( $id ) { return array_values( array_filter( $l, function ( $y ) use ( $id ) { return $y['id'] !== $id; } ) ); } ); }
	else return cbm_line_bad( 'This could not be done.' ); return cbm_class_state();
}
add_action( 'rest_api_init', function () {
	register_rest_route( 'cbmail/v1', '/sms/class', array( 'methods' => 'GET, POST', 'callback' => 'cbm_class_r', 'permission_callback' => 'cbm_can' ) );
	register_rest_route( 'cbmail/v1', '/sms/classaudio/(?P<id>[a-f0-9]{40})', array( 'methods' => 'GET', 'permission_callback' => '__return_true', 'callback' => function ( $q ) { $x = cbm_class_one( (string) $q['id'] ); return $x && $x['on'] && $x['file'] && cbm_line()['class'] ? cbm_class_out( $x['id'], (int) $q['f'] ) : new WP_Error( 'cbm', 'Not found', array( 'status' => 404 ) ); } ) ); // for Twilio; the address is a secret of 40 letters
} );
