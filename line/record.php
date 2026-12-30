<?php
/**
 * Chabad Line: recording calls. Works for every call through the Chabad number:
 * incoming, from the phone's own dialer, and over the internet. The app shows a Record button during the call; switches in Settings (option cbm_line):
 * rec = the button, recall = record every call, rectell = "This call may be recorded" before the two sides are connected.
 * The call's row keeps media = [{id, type: "call", sec, off, file, gone}]. sec is filled in after the call. Once a night the sound is copied to this server
 * (../cbm-recordings, outside the website), checked (file: 1), and only then deleted at Twilio (gone: 1). Voicemails too, once their text is written.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

/** States where everyone on the call has to agree: by area code. */
function cbm_rec_state( $peer ) {
	static $l = array( 'California' => '209 213 279 310 323 341 350 369 408 415 424 442 510 530 559 562 619 626 628 650 657 661 669 707 714 738 747 760 805 818 820 831 837 840 858 909 916 925 935 949 951', 'Connecticut' => '203 475 860 959', 'Delaware' => '302',
		'Florida' => '239 305 321 324 352 386 407 448 561 645 656 689 727 728 754 772 786 813 850 863 904 941 954', 'Illinois' => '217 224 309 312 331 447 464 618 630 708 730 773 779 815 847 861 872', 'Maryland' => '227 240 301 410 443 667', 'Massachusetts' => '339 351 413 508 617 774 781 857 978',
		'Montana' => '406', 'Nevada' => '702 725 775', 'New Hampshire' => '603', 'Pennsylvania' => '215 223 267 272 412 445 484 570 582 610 717 724 814 835 878', 'Washington' => '206 253 360 425 509 564' );
	if ( ! preg_match( '/^\+1(\d{3})\d{7}$/', (string) $peer, $m ) ) return ''; foreach ( $l as $s => $c ) if ( in_array( $m[1], explode( ' ', $c ), true ) ) return $s; return '';
}
function cbm_rec_media( $x ) { return array_values( array_filter( (array) json_decode( (string) $x['media'], true ), function ( $m ) { return is_array( $m ) && 'call' === ( $m['type'] ?? '' ); } ) ); }
function cbm_rec_save( $id, $m ) { global $wpdb; $wpdb->update( cbm_sms_table(), array( 'media' => wp_json_encode( array_values( $m ) ) ), array( 'id' => (int) $id ) ); }

/** The call going on right now, or null. Twilio is asked only when a call has no ending yet. */
function cbm_rec_live() {
	global $wpdb; $o = cbm_line(); if ( ! $o['rec'] && ! $o['recall'] ) return null;
	$x = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . cbm_sms_table() . " WHERE ((dir = 'cal' AND status = 'calling') OR (dir = 'cin' AND status = 'answered')) AND created_at > %s ORDER BY id DESC LIMIT 1", gmdate( 'Y-m-d H:i:s', time() - 7800 ) ), ARRAY_A ); if ( ! $x ) return null;
	$s = get_transient( 'cbm_rec_s' . $x['id'] );
	if ( ! $s ) { $d = cbm_sms_api( 'GET', '/Calls/' . $x['sid'] . '.json', null, 4 ); if ( is_wp_error( $d ) ) return null; $s = (string) ( $d['status'] ?? '' ); set_transient( 'cbm_rec_s' . $x['id'], $s ?: 'none', in_array( $s, array( 'completed', 'canceled', 'failed', 'busy', 'no-answer' ), true ) ? 300 : 3 ); }
	if ( 'in-progress' !== $s ) return null; $on = false; foreach ( cbm_rec_media( $x ) as $m ) if ( empty( $m['off'] ) ) $on = true;
	return array( 'id' => (int) $x['id'], 'sid' => $x['sid'], 'peer' => $x['peer'], 'name' => cbm_ph_name( $x['peer'] ), 'rec' => $on, 'state' => cbm_rec_state( $x['peer'] ) );
}
function cbm_rec_live_app() { $l = cbm_rec_live(); if ( $l ) unset( $l['sid'] ); return $l; }
function cbm_rec_start( $id, $sid, $timeout = 6 ) {
	global $wpdb; $d = cbm_sms_api( 'POST', "/Calls/$sid/Recordings.json", array( 'RecordingChannels' => 'dual' ), $timeout ); if ( is_wp_error( $d ) ) return $d;
	$m = cbm_rec_media( $wpdb->get_row( $wpdb->prepare( 'SELECT media FROM ' . cbm_sms_table() . ' WHERE id = %d', $id ), ARRAY_A ) ); $m[] = array( 'id' => (string) $d['sid'], 'type' => 'call' ); cbm_rec_save( $id, $m ); return true;
}
function cbm_rec_r( WP_REST_Request $req ) {
	global $wpdb; $bad = function ( $m ) { return new WP_Error( 'cbm', $m, array( 'status' => 400 ) ); }; $do = (string) $req['do'];
	if ( 'del' === $do ) {
		$x = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . cbm_sms_table() . " WHERE id = %d AND dir IN ('cal', 'cin')", (int) $req['id'] ), ARRAY_A ); $m = $x ? cbm_rec_media( $x ) : array(); $n = (int) $req['n'];
		if ( ! isset( $m[ $n ] ) || ! preg_match( '/^RE[0-9a-f]{32}$/', $m[ $n ]['id'] ) || ! isset( $m[ $n ]['sec'] ) ) return $bad( 'This recording was not found.' );
		if ( empty( $m[ $n ]['gone'] ) ) { $d = cbm_rec_twdel( $m[ $n ]['id'] ); if ( is_wp_error( $d ) ) return $d; } $f = cbm_rec_dir() . '/' . $m[ $n ]['id'] . '.mp3'; if ( is_file( $f ) && ! unlink( $f ) ) return $bad( 'The recording could not be deleted.' );
		unset( $m[ $n ] ); cbm_rec_save( $x['id'], $m ); return array( 'ok' => true );
	}
	$l = cbm_rec_live(); if ( ! $l ) return $bad( 'No call is connected right now.' );
	if ( 'start' === $do && ! $l['rec'] ) { if ( ! cbm_line()['rec'] ) return $bad( 'Recording is switched off in Settings.' ); $r = cbm_rec_start( $l['id'], $l['sid'] ); if ( is_wp_error( $r ) ) return $r; }
	if ( 'stop' === $do && $l['rec'] ) {
		$r = cbm_sms_api( 'POST', '/Calls/' . $l['sid'] . '/Recordings/Twilio.CURRENT.json', array( 'Status' => 'stopped' ) ); if ( is_wp_error( $r ) ) return $r;
		$m = cbm_rec_media( $wpdb->get_row( $wpdb->prepare( 'SELECT media FROM ' . cbm_sms_table() . ' WHERE id = %d', $l['id'] ), ARRAY_A ) ); foreach ( $m as &$k ) $k['off'] = 1; unset( $k ); cbm_rec_save( $l['id'], $m );
	}
	return array( 'live' => cbm_rec_live_app() );
}

/** After the call: which recordings there are and how long. Also finds the ones Twilio started by itself (recall). */
function cbm_rec_settle() {
	global $wpdb; $t = cbm_sms_table(); if ( get_transient( 'cbm_rec_look' ) ) return;
	$l = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $t WHERE dir IN ('cal', 'cin') AND status NOT IN ('calling', 'answered', 'voicemail') AND media LIKE %s AND created_at > %s ORDER BY id DESC LIMIT 20", '%"type":"call"%', gmdate( 'Y-m-d H:i:s', time() - 2 * DAY_IN_SECONDS ) ), ARRAY_A ); $n = 0;
	foreach ( $l as $x ) {
		$m = cbm_rec_media( $x ); if ( ! array_filter( $m, function ( $k ) { return ! isset( $k['sec'] ); } ) ) continue; if ( $n++ >= 3 ) break; set_transient( 'cbm_rec_look', 1, 10 );
		$d = cbm_sms_api( 'GET', '/Calls/' . $x['sid'] . '/Recordings.json', null, 5 ); if ( is_wp_error( $d ) ) return; $r = (array) ( $d['recordings'] ?? array() );
		if ( ! $r ) { $c = cbm_sms_api( 'GET', '/Calls.json?ParentCallSid=' . $x['sid'], null, 5 ); if ( is_wp_error( $c ) ) return; if ( ! empty( $c['calls'][0]['sid'] ) ) { $d = cbm_sms_api( 'GET', '/Calls/' . $c['calls'][0]['sid'] . '/Recordings.json', null, 5 ); if ( is_wp_error( $d ) ) return; $r = (array) ( $d['recordings'] ?? array() ); } }
		$o = array(); $wait = false; foreach ( array_reverse( $r ) as $k ) { if ( in_array( $k['status'], array( 'in-progress', 'paused', 'processing', 'stopped' ), true ) ) $wait = true; elseif ( 'completed' === $k['status'] && (int) $k['duration'] > 0 ) $o[] = array( 'id' => $k['sid'], 'type' => 'call', 'sec' => (int) $k['duration'], 'off' => 1 ); }
		if ( ( $wait || ! $r ) && time() - strtotime( $x['created_at'] . ' UTC' ) < 3 * HOUR_IN_SECONDS ) continue;
		cbm_rec_save( $x['id'], $o );
	}
}
add_action( 'cbm_sched_tick', function () { delete_transient( 'cbm_rec_look' ); cbm_rec_settle(); }, 38 );

/* ---------- our own copy ---------- */
function cbm_rec_dir() { return (string) apply_filters( 'cbm_rec_dir', CBL_DATA . '/cbm-recordings' ); }
function cbm_rec_twdel( $id ) { $d = cbm_sms_api( 'DELETE', "/Recordings/$id.json" ); return is_wp_error( $d ) && ! preg_match( '/not found/i', $d->get_error_message() ) ? $d : true; }
function cbm_rec_get( $id, $f ) { // download to a file; true when it is complete
	$c = cbm_sms_cred(); $r = wp_remote_get( 'https://api.twilio.com/2010-04-01/Accounts/' . $c['TWILIO_ACCOUNT_SID'] . '/Recordings/' . $id . '.mp3?RequestedChannels=1', array( 'timeout' => 'cli' === PHP_SAPI ? 300 : 60, 'stream' => true, 'filename' => $f, 'headers' => array( 'Authorization' => 'Basic ' . base64_encode( $c['TWILIO_API_KEY_SID'] . ':' . $c['TWILIO_API_KEY_SECRET'] ) ) ) );
	if ( is_wp_error( $r ) || 200 !== (int) wp_remote_retrieve_response_code( $r ) ) return false; clearstatcache( true, $f ); $n = (int) wp_remote_retrieve_header( $r, 'content-length' ); return ! $n || $n === (int) filesize( $f );
}
/** Does the file really hold the whole recording? Its length has to match what Twilio says. */
function cbm_rec_whole( $f, $sec ) {
	 $a = wp_read_audio_metadata( $f ); $l = (float) ( $a['length'] ?? 0 ); return 'mp3' === ( $a['fileformat'] ?? '' ) && $l > 0 && abs( $l - $sec ) <= max( 2, $sec * 0.02 );
}
/** Move one sound: copy, check, then delete at Twilio. 0 = done, 1 = not yet. */
function cbm_rec_one( $row, $k, $sec ) {
	global $wpdb; $t = cbm_sms_table(); $id = (string) ( $k['id'] ?? '' ); if ( ! empty( $k['gone'] ) || $sec < 1 || ! preg_match( '/^RE[0-9a-f]{32}$/', $id ) ) return 0; $f = cbm_rec_dir() . "/$id.mp3";
	$set = function ( $w ) use ( $wpdb, $t, $row, $id ) { // the row may have changed meanwhile
		$m = (array) json_decode( (string) $wpdb->get_var( $wpdb->prepare( "SELECT media FROM $t WHERE id = %d", $row ) ), true ); $y = false; foreach ( $m as &$i ) if ( is_array( $i ) && $id === ( $i['id'] ?? '' ) ) { $i[ $w ] = 1; $y = true; } unset( $i ); if ( $y ) cbm_rec_save( $row, $m ); return $y; };
	if ( empty( $k['file'] ) || ! is_file( $f ) ) {
		if ( ! cbm_rec_get( $id, "$f.part" ) || ! cbm_rec_whole( "$f.part", $sec ) ) { @unlink( "$f.part" ); return 1; }
		chmod( "$f.part", 0600 ); if ( ! rename( "$f.part", $f ) ) return 1; if ( ! $set( 'file' ) ) { unlink( $f ); return 0; } // deleted in the app while it was copied
	}
	if ( ! cbm_rec_whole( $f, $sec ) || true !== cbm_rec_twdel( $id ) ) return 1; $set( 'gone' ); return 0;
}
/** Copy finished recordings here, check them, then delete them at Twilio. Gives back how many still wait. */
function cbm_rec_move() {
	global $wpdb; if ( 'cli' !== PHP_SAPI ) return 0; $t = cbm_sms_table(); $d = cbm_rec_dir(); if ( ! is_dir( $d ) && ! mkdir( $d, 0700 ) ) return 0; $left = 0;
	foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $t WHERE dir IN ('cal', 'cin') AND media LIKE %s AND media LIKE %s ORDER BY id DESC LIMIT 200", '%"type":"call"%', '%"sec"%' ), ARRAY_A ) as $x ) foreach ( cbm_rec_media( $x ) as $k ) if ( ! empty( $k['sec'] ) && ! cbm_an_waits( $x, $k ) ) $left += cbm_rec_one( $x['id'], $k, (int) $k['sec'] );
	// voicemails: after the text was written from Twilio's sound (or given up) and the e-mail had its 10 minutes
	foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $t WHERE dir = 'cin' AND status = 'voicemail' AND media NOT LIKE %s AND created_at < %s ORDER BY id DESC LIMIT 200", '%"gone":1%', gmdate( 'Y-m-d H:i:s', time() - 600 ) ), ARRAY_A ) as $x ) {
		$k = json_decode( (string) $x['media'], true )[0] ?? null; if ( is_array( $k ) && ( '' !== $x['body'] || ! empty( $k['none'] ) || (int) ( $k['try'] ?? 0 ) >= 3 ) ) cbm_rec_one( $x['id'], $k, (int) $x['error'] );
	}
	return $left;
}
/** Once a night, at 3 AM or soon after. What could not be moved waits for the next night; until then it plays from Twilio. */
function cbm_rec_night( $n = null ) {
	if ( 'cli' !== PHP_SAPI ) return; $n = $n ?: cbm_line_now(); $day = $n->format( 'Y-m-d' ); if ( (int) $n->format( 'G' ) < 3 || $day === get_option( 'cbm_rec_night' ) ) return;
	update_option( 'cbm_rec_night', $day, false ); delete_transient( 'cbm_rec_look' ); cbm_rec_settle(); cbm_rec_move();
}
add_action( 'cbm_sched_tick', function () { cbm_rec_night(); }, 40 );

/** Send a sound to the app: our own copy, or Twilio's while it is still there. False when it could not be loaded. */
function cbm_rec_out( $id, $then = null ) {
	$f = cbm_rec_dir() . "/$id.mp3"; $own = is_file( $f );
	if ( ! $own ) { require_once ABSPATH . 'wp-admin/includes/file.php'; $f = wp_tempnam( 'cbm-rec' ); if ( ! cbm_rec_get( $id, $f ) ) { @unlink( $f ); return false; } }
	if ( $then ) $then(); while ( ob_get_level() ) ob_end_clean(); nocache_headers(); header( 'Content-Type: audio/mpeg' ); header( 'X-Content-Type-Options: nosniff' ); header( 'Content-Length: ' . filesize( $f ) ); readfile( $f ); if ( ! $own ) unlink( $f ); exit; // phpcs:ignore
}
/** The sound of a recorded call. */
function cbm_rec_r_sound( WP_REST_Request $req ) {
	global $wpdb; $x = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . cbm_sms_table() . " WHERE id = %d AND dir IN ('cal', 'cin')", (int) $req['id'] ), ARRAY_A ); $id = $x ? (string) ( cbm_rec_media( $x )[ (int) $req['n'] ]['id'] ?? '' ) : '';
	if ( ! preg_match( '/^RE[0-9a-f]{32}$/', $id ) ) return new WP_Error( 'cbm', 'Not found', array( 'status' => 404 ) );
	cbm_rec_out( $id ); return new WP_Error( 'cbm', 'The recording could not be loaded.', array( 'status' => 502 ) );
}

/* ---------- in the phone menu; a problem here never stops a call ---------- */
function cbm_rec_tell() { try { $o = cbm_line(); return $o['rectell'] && ( $o['rec'] || $o['recall'] ); } catch ( Throwable $e ) { return false; } }
add_filter( 'cb_ivr_ring_say', function ( $s ) { return cbm_rec_tell() ? $s . ' This call may be recorded.' : $s; } );
add_filter( 'cb_ivr_answer', function ( $x, $step, $q, $p ) {
	if ( null === $x && 'calltell' === $step ) return cb_ivr_say( 'Hello, this is Chabad. This call may be recorded.' );
	if ( 'accept' === $step && '1' === ( $p['Digits'] ?? '' ) ) try { // the owner took the call
		if ( cbm_line()['recall'] ) { global $wpdb; $sid = (string) ( $p['ParentCallSid'] ?? '' ); $id = preg_match( '/^CA[0-9a-f]{32}$/', $sid ) ? (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . cbm_sms_table() . " WHERE sid = %s AND dir = 'cin'", $sid ) ) : 0; if ( $id ) cbm_rec_start( $id, $sid, 3 ); }
	} catch ( Throwable $e ) {}
	return $x;
}, 25, 4 );
add_action( 'rest_api_init', function () {
	register_rest_route( 'cbmail/v1', '/sms/record', array( 'methods' => 'POST', 'callback' => 'cbm_rec_r', 'permission_callback' => 'cbm_can' ) );
	register_rest_route( 'cbmail/v1', '/sms/recording', array( 'methods' => 'GET', 'callback' => 'cbm_rec_r_sound', 'permission_callback' => 'cbm_can' ) );
} );
