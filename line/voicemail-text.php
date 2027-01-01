<?php
/**
 * Chabad Line: voicemails as text. Done on this server with an open speech-to-text program
 * (../voicemail-text, Whisper large-v3-turbo), so no sound goes to another company and it costs nothing. The text is kept in the voicemail's row (body).
 * Starts right after a voicemail comes in; the 5-minute job catches what was missed. One at a time, low priority, at most 3 tries.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

function cbm_vt_dir() { return CBL_DATA . '/voicemail-text'; }
function cbm_vt_run() {
	global $wpdb; $t = cbm_sms_table(); $d = cbm_vt_dir(); if ( 'cli' !== PHP_SAPI || ! is_file( "$d/text.py" ) ) return 0;
	$lock = fopen( "$d/lock", 'c' ); if ( ! $lock || ! flock( $lock, LOCK_EX | LOCK_NB ) ) return 0; $n = 0; $c = cbm_sms_cred();
	foreach ( $wpdb->get_results( "SELECT id, media FROM $t WHERE dir = 'cin' AND status = 'voicemail' AND body = '' ORDER BY id DESC LIMIT 20", ARRAY_A ) as $x ) {
		$m = (array) json_decode( $x['media'], true ); $id = (string) ( $m[0]['id'] ?? '' ); $try = (int) ( $m[0]['try'] ?? 0 );
		if ( $n >= 3 || $try >= 3 || ! empty( $m[0]['none'] ) || ! preg_match( '/^RE[0-9a-f]{32}$/', $id ) ) continue;
		$n++; $m[0]['try'] = $try + 1; $wpdb->update( $t, array( 'media' => wp_json_encode( $m ) ), array( 'id' => $x['id'] ) );
		$r = wp_remote_get( 'https://api.twilio.com/2010-04-01/Accounts/' . $c['TWILIO_ACCOUNT_SID'] . '/Recordings/' . $id . '.wav', array( 'timeout' => 30, 'headers' => array( 'Authorization' => 'Basic ' . base64_encode( $c['TWILIO_API_KEY_SID'] . ':' . $c['TWILIO_API_KEY_SECRET'] ) ) ) );
		if ( is_wp_error( $r ) || 200 !== (int) wp_remote_retrieve_response_code( $r ) ) continue;
		$f = "$d/now.wav"; file_put_contents( $f, wp_remote_retrieve_body( $r ) ); chmod( $f, 0600 );
		$o = array(); exec( 'nice -n 15 timeout 400 ' . escapeshellarg( "$d/venv/bin/python" ) . ' ' . escapeshellarg( "$d/text.py" ) . ' ' . escapeshellarg( $f ) . ' 2>/dev/null', $o ); unlink( $f );
		$j = json_decode( (string) end( $o ), true ); if ( ! is_array( $j ) ) continue;
		$s = mb_substr( trim( sanitize_text_field( (string) $j['text'] ) ), 0, 4000 ); if ( '' === $s ) $m[0]['none'] = 1; // nothing was said
		$wpdb->check_connection( false ); $wpdb->update( $t, array( 'body' => $s, 'media' => wp_json_encode( $m ) ), array( 'id' => $x['id'] ) );
	}
	flock( $lock, LOCK_UN ); return $n;
}
add_action( 'cbm_sched_tick', 'cbm_vt_run', 99 );
/** Right after a voicemail: do it in the background. */
add_filter( 'cb_ivr_answer', function ( $x, $step ) {
	if ( 'recorded' === $step && function_exists( 'exec' ) ) try { @exec( 'cd ' . escapeshellarg( untrailingslashit( ABSPATH ) ) . ' && (sleep 3; ' . cbl_php() . ' cron.php run ' . escapeshellarg( 'cbm_vt_run();' ) . ') >/dev/null 2>&1 &' ); } catch ( Throwable $e ) {}
	return $x;
}, 30, 2 );

/* ---------- when each word of a recording is said, for the words that move along on the live call page ----------
 * Option cbm_wt = {sound: [second each word begins]}, cbm_wt_q = sounds still to do {sound: words}. ../voicemail-text/words.py does it, on this server; without it the page estimates. */
function cbm_wt() { return (array) get_option( 'cbm_wt', array() ); }
function cbm_wt_want( $l ) { if ( ! is_file( cbm_vt_dir() . '/words.py' ) ) return; $q = (array) get_option( 'cbm_wt_q', array() ); if ( array_diff_key( $l, $q ) ) update_option( 'cbm_wt_q', array_slice( $l + $q, 0, 200, true ), false ); }
function cbm_wt_file( $k ) { foreach ( array( 's', 'v' ) as $d ) if ( preg_match( '/^([a-f0-9]{32}|[a-f0-9]{40})$/', (string) $k ) && is_file( $f = CBL_DATA . "/ivr/$d/$k.wav" ) ) return $f; return ''; }
function cbm_wt_run( $max = 6 ) {
	$d = cbm_vt_dir(); if ( 'cli' !== PHP_SAPI || ! is_file( "$d/words.py" ) || ! ( $q = (array) get_option( 'cbm_wt_q', array() ) ) ) return 0; $lock = fopen( "$d/lock", 'c' ); if ( ! $lock || ! flock( $lock, LOCK_EX | LOCK_NB ) ) return 0;
	$j = array(); foreach ( array_slice( $q, 0, $max, true ) as $k => $t ) if ( $f = cbm_wt_file( $k ) ) $j[] = array( 'k' => $k, 'f' => $f, 't' => $t ); $n = 0; $o = array();
	if ( $j ) { $in = tempnam( $d, 'w' ); file_put_contents( $in, wp_json_encode( $j ) ); exec( 'nice -n 15 timeout 280 ' . escapeshellarg( "$d/venv/bin/python" ) . ' ' . escapeshellarg( "$d/words.py" ) . ' < ' . escapeshellarg( $in ) . ' 2>/dev/null', $o ); unlink( $in ); }
	wp_cache_delete( 'cbm_wt_q', 'options' ); $q2 = (array) get_option( 'cbm_wt_q', array() ); $w = array_filter( cbm_wt(), 'cbm_wt_file', ARRAY_FILTER_USE_KEY );
	foreach ( $o as $x ) { $x = json_decode( $x, true ); if ( is_array( $x ) && isset( $q[ $x['k'] ?? '' ] ) ) { $w[ $x['k'] ] = array_map( 'floatval', (array) $x['s'] ); $n++; } }
	foreach ( array_slice( $q, 0, $max, true ) as $k => $t ) unset( $q2[ $k ] ); update_option( 'cbm_wt', $w, false ); update_option( 'cbm_wt_q', $q2, false ); flock( $lock, LOCK_UN ); return $n;
}
add_action( 'cbm_sched_tick', 'cbm_wt_run', 100, 0 );

/* ---------- the words while they are still speaking ----------
 * voicemail-text/live.py runs all the time on this server (systemd: chabad-line-live) and nginx passes /cb-live/ws/ on to it. Twilio sends it the sound of a voicemail while it is being left (Media Streams, the caller's side only);
 * it writes the words to live/<call>.json. The sound is not saved and goes to no other company. The voicemail itself is recorded as always, and its exact text still comes from text.py. When the program does not answer, the caller's menu is exactly what it was before. */
function cbm_lvt_dir() { return cbm_vt_dir() . '/live'; }
function cbm_lvt_has() { return is_file( cbm_vt_dir() . '/live.py' ) && is_file( cbm_lvt_dir() . '/secret' ); }
function cbm_lvt_up() { // does it answer? This also lets it get ready, while the greeting still plays
	$f = @fsockopen( '127.0.0.1', 18790, $n, $e, 0.2 ); if ( ! $f ) return false; stream_set_timeout( $f, 0, 300000 ); fwrite( $f, "GET /warm HTTP/1.1\r\nHost: 127.0.0.1\r\nConnection: close\r\n\r\n" ); $l = (string) fgets( $f, 64 ); fclose( $f ); return false !== strpos( $l, ' 200' );
}
function cbm_lvt_url( $sid ) { $t = time() + 600; $k = trim( (string) @file_get_contents( cbm_lvt_dir() . '/secret' ) ); return strlen( $k ) < 32 ? '' : 'wss://' . wp_parse_url( cb_ivr_url( 'x' ), PHP_URL_HOST ) . "/cb-live/ws/$sid/$t/" . hash_hmac( 'sha256', "$sid|$t", $k ); }
function cbm_lvt_start( $sid ) { // goes right before the recording
	try {
		if ( isset( $GLOBALS['cbm_menu_try'] ) || ! preg_match( '/^CA[0-9a-f]{32}$/', (string) $sid ) || empty( cbm_line()['livevm'] ) || cb_ivr_quiet() || ! cbm_lvt_has() || ! cbm_lvt_up() ) return '';
		$u = cbm_lvt_url( $sid ); if ( '' === $u ) return ''; set_transient( 'cbm_lvt_' . $sid, 1, 900 ); return '<Start><Stream name="vm" url="' . cb_ivr_x( $u ) . '" track="inbound_track"/></Start>';
	} catch ( Throwable $e ) { return ''; }
}
function cbm_lvt_stop( $sid ) { // picked up: from here it is a conversation, and nobody listens in
	if ( ! preg_match( '/^CA[0-9a-f]{32}$/', (string) $sid ) || ! get_transient( 'cbm_lvt_' . $sid ) ) return ''; @touch( cbm_lvt_dir() . "/$sid.end" ); return '<Stop><Stream name="vm"/></Stop>';
}
/** What they said: [ words, 1 = still speaking | 0 = they are done | 2 = the exact text ], or null. */
function cbm_lvt_say( $x ) {
	if ( 'voicemail' === $x['status'] && '' !== trim( (string) $x['body'] ) ) return array( $x['body'], 2 ); if ( ! in_array( $x['status'], array( 'calling', 'voicemail' ), true ) || ! preg_match( '/^CA[0-9a-f]{32}$/', $x['sid'] ) ) return null;
	$f = cbm_lvt_dir() . '/' . $x['sid'] . '.json'; $j = is_file( $f ) ? json_decode( (string) @file_get_contents( $f ), true ) : null; return is_array( $j ) ? array( (string) $j['t'], $j['on'] && time() - filemtime( $f ) < 90 ? 1 : 0 ) : null;
}
