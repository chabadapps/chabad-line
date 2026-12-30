<?php
/**
 * Chabad Line: call notes. After a recorded call this server writes down what was said and makes a short summary with a to-do list.
 * Everything runs here (../call-notes: hear.py = speech to text, notes.py = the summary), so nothing goes to another company and it costs nothing.
 * Row dir "ain" (sid AI<call id>): body = JSON {s: summary, todo: [[text, done], ...], call}. The full text: ../cbm-recordings/call-<call id>.json.
 * In the call's row every recording gets ai: 1 when done (or given up after 2 tries, "aitry"). record.php moves a recording off Twilio only after that.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

function cbm_an_dir() { return (string) apply_filters( 'cbm_an_dir', CBL_DATA . '/call-notes' ); }
function cbm_an_file( $id ) { return cbm_rec_dir() . '/call-' . (int) $id . '.json'; }
function cbm_an_flag( $id, $w, $v ) { global $wpdb; $m = (array) json_decode( (string) $wpdb->get_var( $wpdb->prepare( 'SELECT media FROM ' . cbm_sms_table() . ' WHERE id = %d', $id ) ), true ); foreach ( $m as &$i ) if ( is_array( $i ) && 'call' === ( $i['type'] ?? '' ) ) $i[ $w ] = $v; unset( $i ); cbm_rec_save( $id, $m ); }
/** Still waiting for its notes? Then the sound with both sides has to stay at Twilio, at most 2 days. */
function cbm_an_waits( $x, $k ) { return cbm_line()['ai'] && empty( $k['ai'] ) && empty( $k['gone'] ) && strtotime( $x['created_at'] . ' UTC' ) > time() - 2 * DAY_IN_SECONDS; }
function cbm_an_next() {
	global $wpdb; $o = array(); if ( ! cbm_line()['ai'] ) return $o;
	foreach ( $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . cbm_sms_table() . " WHERE dir IN ('cal', 'cin') AND status = 'done' AND media LIKE %s AND media LIKE %s AND created_at > %s ORDER BY id LIMIT 50", '%"type":"call"%', '%"sec"%', gmdate( 'Y-m-d H:i:s', time() - 2 * DAY_IN_SECONDS ) ), ARRAY_A ) as $x ) { $m = cbm_rec_media( $x ); if ( $m && cbm_an_waits( $x, $m[0] ) ) $o[] = $x; }
	return $o;
}
function cbm_an_json( $cmd, $in = '' ) { // runs one program; null when it failed
	$f = ''; if ( '' !== $in ) { $f = cbm_rec_dir() . '/.in'; file_put_contents( $f, $in ); chmod( $f, 0600 ); $cmd .= ' < ' . escapeshellarg( $f ); } $o = array(); exec( "nice -n 19 $cmd 2>/dev/null", $o ); if ( $f ) @unlink( $f ); return json_decode( (string) end( $o ), true );
}
function cbm_an_hear( $id ) { // [[side 0|1, second, text], ...] of one recording
	$c = cbm_sms_cred(); $f = cbm_rec_dir() . '/.now.wav'; $d = cbm_an_dir();
	$r = wp_remote_get( 'https://api.twilio.com/2010-04-01/Accounts/' . $c['TWILIO_ACCOUNT_SID'] . '/Recordings/' . $id . '.wav?RequestedChannels=2', array( 'timeout' => 300, 'stream' => true, 'filename' => $f, 'headers' => array( 'Authorization' => 'Basic ' . base64_encode( $c['TWILIO_API_KEY_SID'] . ':' . $c['TWILIO_API_KEY_SECRET'] ) ) ) );
	if ( is_wp_error( $r ) || 200 !== (int) wp_remote_retrieve_response_code( $r ) ) { @unlink( $f ); return null; } chmod( $f, 0600 );
	$j = cbm_an_json( 'timeout 14400 ' . escapeshellarg( dirname( $d ) . '/voicemail-text/venv/bin/python' ) . ' ' . escapeshellarg( "$d/hear.py" ) . ' ' . escapeshellarg( $f ) ); @unlink( $f ); return is_array( $j ) ? $j : null;
}
function cbm_an_write( $d ) { $p = cbm_an_dir(); return cbm_an_json( 'timeout 5400 ' . escapeshellarg( "$p/venv/bin/python" ) . ' ' . escapeshellarg( "$p/notes.py" ) . ' write', wp_json_encode( $d ) ); }
function cbm_an_run( $hear = 'cbm_an_hear', $write = 'cbm_an_write' ) {
	global $wpdb; if ( 'cli' !== PHP_SAPI ) return 0; $dir = cbm_rec_dir(); if ( ! is_dir( $dir ) && ! mkdir( $dir, 0700 ) ) return 0;
	$lock = fopen( "$dir/.notes", 'c' ); if ( ! $lock || ! flock( $lock, LOCK_EX | LOCK_NB ) ) return 0; $n = 0; $t = cbm_sms_table();
	while ( $l = cbm_an_next() ) {
		$x = $l[0]; $id = (int) $x['id']; $m = cbm_rec_media( $x ); $try = (int) ( $m[0]['aitry'] ?? 0 ) + 1; cbm_an_flag( $id, 'aitry', $try ); if ( $try >= 2 ) cbm_an_flag( $id, 'ai', 1 ); // counted before it starts, so a crash never repeats for ever
		$mine = 'cal' === $x['dir'] ? 0 : 1; $all = array(); $at = 0; $bad = false; // side 0 = who called us or our own phone (the first leg)
		foreach ( $m as $k ) { $h = $hear( $k['id'] ); if ( ! is_array( $h ) ) { $bad = true; break; } $two = count( array_unique( array_column( $h, 0 ) ) ) > 1; foreach ( $h as $y ) $all[] = array( (int) $y[0] === $mine ? 'me' : 'them', $at + (float) $y[1], sanitize_text_field( (string) $y[2] ) ); $at += (int) $k['sec']; }
		$wpdb->check_connection( false ); if ( $bad ) { if ( $try < 2 ) break; continue; }
		$words = str_word_count( implode( ' ', array_column( $all, 2 ) ), 0, '0..9' ); if ( $words < 15 ) { cbm_an_flag( $id, 'ai', 1 ); continue; } // nothing to write about
		$who = cbm_ph_name( $x['peer'] ); $w = $write( array( 'me' => cbs_name( (string) ( $x['who'] ?? '' ) ), 'them' => $who, 'date' => get_date_from_gmt( $x['created_at'], 'l, F j, Y' ), 'lines' => array_map( function ( $y ) { return array( $y[0], $y[2] ); }, $all ) ) );
		$wpdb->check_connection( false ); $s = is_array( $w ) ? mb_substr( trim( sanitize_textarea_field( (string) ( $w['summary'] ?? '' ) ) ), 0, 1500 ) : ''; if ( '' === $s ) { if ( $try < 2 ) break; continue; }
		$todo = array(); foreach ( array_slice( (array) ( $w['todo'] ?? array() ), 0, 12 ) as $y ) if ( is_string( $y ) && '' !== trim( $y ) ) $todo[] = array( mb_substr( sanitize_text_field( $y ), 0, 250 ), 0 );
		if ( ! $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $t WHERE id = %d", $id ) ) ) continue;
		$f = cbm_an_file( $id ); file_put_contents( $f, wp_json_encode( array( 'who' => $who, 'me' => cbs_name( (string) ( $x['who'] ?? '' ) ), 'lines' => $all ) ) ); chmod( $f, 0600 );
		$wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO $t (sid, dir, peer, body, media, status, error, is_read, crm, created_at) VALUES (%s, 'ain', %s, %s, '[]', 'note', 0, 1, %d, %s)", "AI$id", $x['peer'], wp_json_encode( array( 's' => $s, 'todo' => $todo, 'call' => $id ), JSON_UNESCAPED_UNICODE ), cbm_line()['civi'] ? 0 : -1, gmdate( 'Y-m-d H:i:s', strtotime( $x['created_at'] . ' UTC' ) + 1 ) ) );
		cbm_an_flag( $id, 'ai', 1 ); $n++;
	}
	flock( $lock, LOCK_UN ); return $n;
}
/** In its own process: a long call takes a while and must not hold up the 5-minute job. */
add_action( 'cbm_sched_tick', function () {
	try { if ( 'cli' === PHP_SAPI && function_exists( 'exec' ) && cbm_an_next() ) exec( 'cd ' . escapeshellarg( untrailingslashit( ABSPATH ) ) . ' && nohup ' . cbl_php() . ' cron.php run ' . escapeshellarg( 'cbm_an_run();' ) . ' >/dev/null 2>&1 &' ); } catch ( Throwable $e ) {}
}, 98 );
/** The note as plain text, for CiviCRM. */
function cbm_an_text( $body ) { $j = json_decode( (string) $body, true ); $o = (string) ( $j['s'] ?? '' ); $l = array_column( (array) ( $j['todo'] ?? array() ), 0 ); return $o . ( $l ? "\n\nTo do:\n- " . implode( "\n- ", $l ) : '' ) . "\n\n(Written by the computer from the recorded call.)"; }
/** GET id = the whole conversation as text; POST id, i, done = tick a to-do. */
function cbm_an_r( WP_REST_Request $q ) {
	global $wpdb; $t = cbm_sms_table(); $x = $wpdb->get_row( $wpdb->prepare( "SELECT id, body FROM $t WHERE id = %d AND dir = 'ain'", (int) $q['id'] ), ARRAY_A ); $j = $x ? json_decode( $x['body'], true ) : null; if ( ! $j ) return cbm_line_bad( 'These notes were not found.', 404 );
	if ( 'GET' === $q->get_method() ) { $f = cbm_an_file( $j['call'] ); return is_file( $f ) ? json_decode( (string) file_get_contents( $f ), true ) : cbm_line_bad( 'The text of this call was deleted.', 404 ); }
	$i = (int) $q['i']; if ( ! isset( $j['todo'][ $i ] ) ) return cbm_line_bad( 'This could not be saved.' ); $j['todo'][ $i ][1] = '1' === (string) $q['done'] ? 1 : 0;
	$wpdb->update( $t, array( 'body' => wp_json_encode( $j, JSON_UNESCAPED_UNICODE ) ), array( 'id' => $x['id'] ) ); return array( 'ok' => true );
}
add_action( 'rest_api_init', function () { register_rest_route( 'cbmail/v1', '/sms/ainote', array( 'methods' => 'GET, POST', 'callback' => 'cbm_an_r', 'permission_callback' => 'cbm_can' ) ); } );
