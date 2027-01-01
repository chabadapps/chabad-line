<?php
/**
 * Chabad Line: Recents, Contacts and Voicemail tabs.
 * Incoming calls of the Chabad number are noted here while the phone menu (menu.php) works as always: rows dir "cin" in the texts table,
 * status calling, answered, done, missed or voicemail; error = seconds; media = the recording in Twilio. Never shown in the Messages list, only in the conversation.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

function cbm_ph_peer( $n ) { return cbm_sms_e164( $n ) ?: 'private'; }
function cbm_ph_vm( $id, $sec, $csid, $box = '', $at = 0 ) { // a voicemail was left
	global $wpdb; $t = cbm_sms_table(); $x = $wpdb->get_row( $wpdb->prepare( "SELECT id, peer, status FROM $t WHERE sid = %s AND dir = 'cin'", $csid ), ARRAY_A );
	if ( ! $x || 'voicemail' === $x['status'] || $sec < 1 || ! preg_match( '/^RE[0-9a-f]{32}$/', $id ) ) return false;
	$wpdb->update( $t, array( 'status' => 'voicemail', 'error' => $sec, 'is_read' => 0, 'media' => wp_json_encode( array( array( 'id' => $id, 'type' => 'voicemail' ) + ( '' !== $box ? array( 'box' => $box ) : array() ) + ( $at ? array( 'at' => $at ) : array() ) ) ) ), array( 'id' => $x['id'] ) ); // at: when it was left; the call began earlier
	return $x['peer'];
}
/** Only watches: always gives back what it got, so the menu does not change. */
add_filter( 'cb_ivr_answer', function ( $x, $step, $q, $p ) {
	if ( null !== $x ) return $x;
	try {
		global $wpdb; $t = cbm_sms_table(); $sid = (string) ( $p['CallSid'] ?? '' ); if ( ! preg_match( '/^CA[0-9a-f]{32}$/', $sid ) ) return $x;
		if ( 'start' === $step ) $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO $t (sid, dir, peer, body, media, status, is_read, created_at) VALUES (%s, 'cin', %s, '', '[]', 'calling', 1, %s)", $sid, cbm_ph_peer( $p['From'] ?? '' ), current_time( 'mysql', true ) ) );
		if ( 'accept' === $step && '1' === ( $p['Digits'] ?? '' ) ) $wpdb->update( $t, array( 'status' => 'answered' ), array( 'sid' => (string) ( $p['ParentCallSid'] ?? '' ), 'dir' => 'cin' ) );
		if ( 'recorded' === $step ) {
			$sec = (int) ( $p['RecordingDuration'] ?? 0 ); $peer = cbm_ph_vm( (string) ( $p['RecordingSid'] ?? '' ), $sec, $sid, $box = cbm_menu_name( $q['b'] ?? '' ), time() );
			if ( $peer ) cbm_push_notify( 'texts', cbm_ph_name( $peer ), 'New voicemail' . ( '' !== $box ? " for $box" : '' ) . ', ' . sprintf( '%d:%02d', intdiv( $sec, 60 ), $sec % 60 ), '/#voicemail', 'v' . $peer );
		}
	} catch ( Throwable $e ) {}
	return $x;
}, 20, 4 );
/** The user's phone is about to ring, and shows our own number: tell who is calling. */
add_action( 'cb_ivr_ringing', function ( $from, $topic = '' ) {
	try {
		$p = cbm_ph_peer( $from ); $n = cbm_ph_name( $p ); $num = 'private' === $p ? '' : cbm_sms_pretty( $p ); $may = $n === $num ? cbm_sms_maybe( $p ) : '';
		cbm_push_notify( 'texts', $n === $num && $may ? "Possibly $may" : $n, 'Incoming call' . ( $num && ( $n !== $num || $may ) ? " · $num" : '' ) . ( strlen( (string) $topic ) > 1 ? "\n$topic" : '' ) . ( ( $b = cbm_live_words( $p, (int) ( $GLOBALS['cbm_live_id'] ?? 0 ), true ) ) ? "\n$b" : '' ), ! empty( $GLOBALS['cbm_live_id'] ) ? '/#call/' . $GLOBALS['cbm_live_id'] : ( 'private' === $p ? '/#recents' : '/#i/' . rawurlencode( $p ) ), 'call' . $p, true );
	} catch ( Throwable $e ) {}
}, 10, 2 );
function cbm_ph_name( $peer ) { return 'private' === $peer ? 'Private number' : ( ( cbm_sms_names( array( $peer ) )[ $peer ] ?? '' ) ?: cbm_sms_pretty( $peer ) ); }

/** How incoming calls ended, and calls that were not noted (asked from Twilio, at most once a minute). */
function cbm_ph_sync() {
	global $wpdb; $t = cbm_sms_table(); if ( get_transient( 'cbm_ph_look' ) ) return; set_transient( 'cbm_ph_look', 1, 60 );
	$num = cbm_sms_e164( cbm_sms_cred()['TWILIO_PHONE_NUMBER'] ?? '' ); if ( ! $num ) return;
	$d = cbm_sms_api( 'GET', '/Calls.json?PageSize=50&To=' . rawurlencode( $num ), null, 6 ); if ( is_wp_error( $d ) ) return; $left = 8;
	foreach ( (array) ( $d['calls'] ?? array() ) as $c ) {
		if ( 'inbound' !== $c['direction'] || in_array( $c['status'], array( 'queued', 'ringing', 'in-progress' ), true ) ) continue;
		$x = $wpdb->get_row( $wpdb->prepare( "SELECT id, dir, status FROM $t WHERE sid = %s", $c['sid'] ), ARRAY_A );
		if ( $x && 'class' === $x['status'] ) { $wpdb->query( $wpdb->prepare( "UPDATE $t SET error = %d WHERE id = %d AND error = 0", (int) $c['duration'], $x['id'] ) ); continue; } // class line
		if ( $x && ( 'cin' !== $x['dir'] || ! in_array( $x['status'], array( 'calling', 'answered' ), true ) ) ) continue;
		if ( ! $x && cbm_line_blocked( cbm_ph_peer( $c['from'] ) ) ) continue;
		if ( $left-- < 1 ) break;
		if ( ! $x ) $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO $t (sid, dir, peer, body, media, status, is_read, created_at) VALUES (%s, 'cin', %s, '', '[]', 'calling', 1, %s)", $c['sid'], cbm_ph_peer( $c['from'] ), gmdate( 'Y-m-d H:i:s', strtotime( $c['start_time'] ?: $c['date_created'] ) ) ) );
		if ( $x && 'answered' === $x['status'] ) {
			$k = cbm_sms_api( 'GET', '/Calls.json?ParentCallSid=' . $c['sid'], null, 5 ); if ( is_wp_error( $k ) ) return;
			$wpdb->update( $t, array( 'status' => 'done', 'error' => (int) ( $k['calls'][0]['duration'] ?? $c['duration'] ) ), array( 'sid' => $c['sid'] ) ); if ( function_exists( 'cbm_after_tell' ) ) cbm_after_tell( $c['sid'], (int) ( $k['calls'][0]['duration'] ?? $c['duration'] ) ); continue;
		}
		$k = cbm_sms_api( 'GET', '/Calls/' . $c['sid'] . '/Recordings.json', null, 5 ); if ( is_wp_error( $k ) ) return; $r = $k['recordings'][0] ?? null;
		if ( ! $r || ! cbm_ph_vm( (string) $r['sid'], (int) $r['duration'], $c['sid'] ) ) $wpdb->query( $wpdb->prepare( "UPDATE $t SET status = 'missed' WHERE sid = %s AND status = 'calling'", $c['sid'] ) );
	}
}
add_action( 'cbm_sched_tick', function () { delete_transient( 'cbm_ph_look' ); cbm_ph_sync(); }, 37 );

function cbm_ph_new() { global $wpdb; return (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . cbm_sms_table() . " WHERE dir = 'cin' AND status = 'voicemail' AND is_read = 0" ); }
/** A caller who is at the voicemail is a missed call from that moment: 1 = is there now, 2 = hung up there; 0 = no. The row itself stays "calling" until the end, so the call can still be picked up. */
function cbm_ph_atvm( $x ) {
	if ( 'cin' !== $x['dir'] || 'calling' !== $x['status'] || time() - strtotime( $x['created_at'] . ' UTC' ) > 1200 ) return 0;
	$l = (array) ( get_transient( 'cbm_lv_' . (int) $x['id'] ) ?: array() ); $e = end( $l ); return $e && in_array( $e['s'], array( 'message', 'bye' ), true ) ? ( empty( $e['x'] ) ? 1 : 2 ) : 0;
}
function cbm_ph_r_calls() {
	global $wpdb; cbm_ph_sync(); cbm_call_settle();
	$rows = $wpdb->get_results( 'SELECT * FROM ' . cbm_sms_table() . " WHERE dir IN ('cal', 'cin') AND status <> 'blocked' ORDER BY created_at DESC, id DESC LIMIT 300", ARRAY_A );
	$n = cbm_sms_names( array_column( $rows, 'peer' ) ); $o = array(); $g = cbm_sms_guesses(); $w = cbm_rp_open();
	foreach ( $rows as $x ) $o[] = ( ( $v = cbm_ph_atvm( $x ) ) ? array( 'atvm' => $v ) : array() ) + array( 'wait' => isset( $w[ (int) $x['id'] ] ), 'peer' => $x['peer'], 'name' => $n[ $x['peer'] ] ?? '', 'maybe' => cbm_sms_maybe( $x['peer'] ), 'asked' => ! empty( $g[ $x['peer'] ]['ok'] ), 'num' => 'private' === $x['peer'] ? 'Private number' : cbm_sms_pretty( $x['peer'] ), 'new' => 'voicemail' === $x['status'] && ! $x['is_read'] ) + cbm_sms_row( $x );
	$see = false; foreach ( $rows as $x ) if ( 'cin' === $x['dir'] && in_array( $x['status'], array( 'missed', 'voicemail' ), true ) ) { $see = strtotime( $x['created_at'] . ' UTC' ) > cbm_calls_seen(); break; }
	return array( 'items' => $o, 'vm' => cbm_ph_new(), 'vmn' => cbm_ph_fresh(), 'see' => $see );
}
/** Everyone with a phone number: CiviCRM and the phone's contacts. */
function cbm_ph_r_contacts() {
	$o = array();
	if ( cbm_civi() ) try {
		foreach ( \Civi\Api4\Phone::get( false )->addSelect( 'phone', 'contact_id.display_name' )->addWhere( 'contact_id.is_deleted', '=', false )->addWhere( 'contact_id.is_deceased', '=', false )->setLimit( 10000 )->execute() as $x ) if ( $p = cbm_sms_e164( $x['phone'] ) ) $o[ $p ][] = html_entity_decode( (string) $x['contact_id.display_name'], ENT_QUOTES, 'UTF-8' );
	} catch ( Throwable $e ) {}
	foreach ( cbm_sms_book() as $p => $n ) if ( ! isset( $o[ $p ] ) ) $o[ $p ] = array( $n );
	$l = array(); foreach ( $o as $p => $a ) foreach ( array_unique( $a ) as $n ) if ( '' !== trim( $n ) ) $l[] = array( 'peer' => (string) $p, 'name' => $n, 'num' => cbm_sms_pretty( (string) $p ) );
	return $l;
}
/** The sound of a voicemail (kept on this server, see record.php). Playing it marks it heard. */
function cbm_ph_r_voicemail( WP_REST_Request $req ) {
	global $wpdb; $t = cbm_sms_table(); $id = (int) $req['id']; $m = json_decode( (string) $wpdb->get_var( $wpdb->prepare( "SELECT media FROM $t WHERE id = %d AND dir = 'cin' AND status = 'voicemail'", $id ) ), true )[0]['id'] ?? '';
	if ( ! preg_match( '/^RE[0-9a-f]{32}$/', $m ) ) return new WP_Error( 'cbm', 'Not found', array( 'status' => 404 ) );
	cbm_rec_out( $m, function () use ( $wpdb, $t, $id ) { $wpdb->update( $t, array( 'is_read' => 1 ), array( 'id' => $id ) ); } ); // our own copy (record.php), or Twilio's
	return new WP_Error( 'cbm', 'The voicemail could not be loaded.', array( 'status' => 502 ) );
}
add_action( 'rest_api_init', function () {
	foreach ( array( 'calls' => 'cbs_r_calls', 'contacts' => 'cbs_r_contacts', 'voicemail' => 'cbm_ph_r_voicemail' ) as $k => $f ) register_rest_route( 'cbmail/v1', "/sms/$k", array( 'methods' => 'GET', 'callback' => $f, 'permission_callback' => 'cbs_can' ) ); // team.php
} );
