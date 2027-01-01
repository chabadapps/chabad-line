<?php
/**
 * Chabad Line: calls that show the Chabad number, like Google Voice.
 * The app notes whom to call (POST /sms/call), then opens the phone's dialer on our own number. When that call comes in from the owner's
 * phone (option cb_ivr[ring]) within 2 minutes, it is connected to that person instead of hearing the phone menu (filter cb_ivr_answer in menu.php).
 * Or over the internet, inside the app (Twilio Voice SDK, twilio-voice-*.min.js; the owner picks at every call): via=web gives a 10-minute pass; Twilio
 * then asks step "webcall" (TwiML app, option cbm_voice_app) whom to call.
 * US and Canada only, at most 60 a day, 2 hours each, not on Shabbat or Yom Tov. Kept in the texts table as dir "cal": status = how it ended, error = seconds.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

function cbm_call_ok( $p ) { // US and Canada; not the Caribbean and other places with +1, not 900 numbers
	return preg_match( '/^\+1([2-9]\d\d)[2-9]\d{6}$/', $p, $m ) && ! in_array( $m[1], array( '242', '246', '264', '268', '284', '345', '441', '473', '649', '658', '664', '670', '671', '684', '721', '758', '767', '784', '809', '829', '849', '868', '869', '876', '900', '976' ), true );
}
function cbm_call_tail( $n ) { return substr( preg_replace( '/\D/', '', (string) $n ), -10 ); }
function cbm_call_r( WP_REST_Request $req ) {
	global $wpdb; $bad = function ( $m, $s = 400 ) { return new WP_Error( 'cbm', $m, array( 'status' => $s ) ); };
	$p = cbm_sms_e164( $req['to'] ); $ring = function_exists( 'cb_ivr_opt' ) ? cb_ivr_opt( 'ring' ) : ''; $our = cbm_sms_cred()['TWILIO_PHONE_NUMBER'] ?? '';
	if ( ! $ring || ! $our ) return $bad( 'Calling is not set up.', 500 );
	if ( ! cbm_call_ok( $p ) ) return $bad( 'Only numbers in the United States and Canada can be called this way.' );
	if ( in_array( cbm_call_tail( $p ), array( cbm_call_tail( $our ), cbm_call_tail( $ring ) ), true ) ) return $bad( 'This is our own number.' );
	if ( cb_ivr_quiet() ) return $bad( 'Calls are off on Shabbat and Yom Tov.' );
	if ( (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . cbm_sms_table() . " WHERE dir = 'cal' AND created_at > %s", gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS ) ) ) >= 60 ) return $bad( 'That is 60 calls in one day, the limit.' );
	if ( 'web' === $req['via'] ) {
		$app = cbm_voice_app(); if ( is_wp_error( $app ) ) return $app;
		$pass = bin2hex( random_bytes( 16 ) ); set_transient( 'cbm_call_w' . $pass, $p, 120 ); if ( cbs_who() ) set_transient( 'cbm_call_b' . $pass, cbs_who(), 120 );
		return array( 'ok' => true, 'pass' => $pass, 'token' => cbm_voice_token( $app ) );
	}
	set_transient( 'cbm_call_next', array( 'to' => $p, 'at' => time() ), 120 );
	return array( 'ok' => true, 'dial' => cbm_sms_e164( $our ) );
}

/** Twilio's setting for internet calls, made once. */
function cbm_voice_app() {
	$a = (string) get_option( 'cbm_voice_app' ); if ( $a ) return $a;
	$d = cbm_sms_api( 'POST', '/Applications.json', array( 'FriendlyName' => 'Chabad Line calls', 'VoiceUrl' => cb_ivr_url( 'webcall' ), 'VoiceMethod' => 'POST' ) );
	if ( is_wp_error( $d ) ) return $d; update_option( 'cbm_voice_app', $d['sid'], false ); return $d['sid'];
}
function cbm_voice_token( $app ) {
	$c = cbm_sms_cred(); $n = time(); $b = function ( $x ) { return rtrim( strtr( base64_encode( $x ), '+/', '-_' ), '=' ); };
	$t = $b( wp_json_encode( array( 'typ' => 'JWT', 'alg' => 'HS256', 'cty' => 'twilio-fpa;v=1' ) ) ) . '.' . $b( wp_json_encode( array( 'jti' => $c['TWILIO_API_KEY_SID'] . '-' . $n . '-' . wp_rand(), 'iss' => $c['TWILIO_API_KEY_SID'], 'sub' => $c['TWILIO_ACCOUNT_SID'], 'iat' => $n, 'exp' => $n + 600, 'grants' => array( 'identity' => 'messages', 'voice' => array( 'outgoing' => array( 'application_sid' => $app ) ) ) ) ) );
	return $t . '.' . $b( hash_hmac( 'sha256', $t, $c['TWILIO_API_KEY_SECRET'], true ) );
}
function cbm_call_go( $sid, $to, $by = '' ) { // note the call and connect it
	global $wpdb;
	$wpdb->query( $wpdb->prepare( 'INSERT IGNORE INTO ' . cbm_sms_table() . " (sid, dir, peer, body, media, status, is_read, created_at) VALUES (%s, 'cal', %s, '', %s, 'calling', 1, %s)", $sid, $to, ( $all = ! empty( cbm_line()['recall'] ) ) ? '[{"id":"","type":"call"}]' : '[]', current_time( 'mysql', true ) ) );
	if ( $by ) $wpdb->update( cbm_sms_table(), array( 'who' => $by ), array( 'sid' => $sid ) );
	return '<Dial answerOnBridge="true"' . ( $all ? ' record="record-from-answer-dual"' : '' ) . ' timeout="45" timeLimit="7200" callerId="' . cb_ivr_x( cbm_sms_e164( cbm_sms_cred()['TWILIO_PHONE_NUMBER'] ?? '' ) ) . '" action="' . cb_ivr_x( cb_ivr_url( 'appdone' ) ) . '"><Number' . ( cbm_rec_tell() ? ' url="' . cb_ivr_x( cb_ivr_url( 'calltell' ) ) . '"' : '' ) . '>' . cb_ivr_x( $to ) . '</Number></Dial>';
}

/** Our phone line was called. Null = the usual phone menu. */
add_filter( 'cb_ivr_answer', function ( $x, $step, $q, $p ) {
	$sid = (string) ( $p['CallSid'] ?? '' );
	if ( 'webcall' === $step && null !== $x ) return $x; // picked up in the app (community.php)
	if ( 'webcall' === $step ) {
		$k = (string) ( $p['pass'] ?? '' ); $to = preg_match( '/^[a-f0-9]{32}$/', $k ) ? (string) get_transient( 'cbm_call_w' . $k ) : ''; if ( $to ) delete_transient( 'cbm_call_w' . $k ); $by = $to ? (string) get_transient( 'cbm_call_b' . $k ) : '';
		return $to && cbm_call_ok( $to ) && ! cb_ivr_quiet() && preg_match( '/^CA[0-9a-f]{32}$/', $sid ) ? cbm_call_go( $sid, $to, $by ) : '<Hangup/>';
	}
	if ( 'start' === $step ) {
		$n = get_transient( 'cbm_call_next' ); $ring = cbm_call_tail( cb_ivr_opt( 'ring' ) );
		if ( ! is_array( $n ) || time() - $n['at'] > 120 || 10 !== strlen( $ring ) || cbm_call_tail( $p['From'] ?? '' ) !== $ring || ! preg_match( '/^CA[0-9a-f]{32}$/', $sid ) ) return $x;
		delete_transient( 'cbm_call_next' );
		if ( ! cbm_call_ok( $n['to'] ) || cb_ivr_quiet() ) return $x;
		return cbm_call_go( $sid, $n['to'] );
	}
	if ( 'appdone' === $step ) {
		$s = (string) ( $p['DialCallStatus'] ?? '' ); cbm_call_end( $sid, $s, (int) ( $p['DialCallDuration'] ?? 0 ) );
		return in_array( $s, array( 'completed', 'answered' ), true ) ? '<Hangup/>' : cb_ivr_say( 'busy' === $s ? 'The line is busy.' : ( 'no-answer' === $s ? 'There was no answer.' : 'The call could not be connected.' ) ) . '<Hangup/>';
	}
	return $x;
}, 10, 4 );
function cbm_call_end( $sid, $s, $sec ) {
	global $wpdb; $w = array( 'completed' => 'done', 'answered' => 'done', 'busy' => 'busy', 'no-answer' => 'noanswer', 'canceled' => 'noanswer', 'failed' => 'nogo' );
	if ( isset( $w[ $s ] ) ) $wpdb->update( cbm_sms_table(), array( 'status' => $w[ $s ], 'error' => $sec ), array( 'sid' => $sid, 'dir' => 'cal' ) );
	if ( 'done' === ( $w[ $s ] ?? '' ) && function_exists( 'cbm_after_tell' ) ) cbm_after_tell( $sid, $sec );
}
/** Calls that have no ending yet: ask Twilio (when the owner hangs up first, the ending may not be sent). */
function cbm_call_settle() {
	global $wpdb; $t = cbm_sms_table(); if ( get_transient( 'cbm_call_look' ) ) return;
	$l = $wpdb->get_results( $wpdb->prepare( "SELECT sid, created_at FROM $t WHERE dir = 'cal' AND status = 'calling' AND created_at < %s ORDER BY id DESC LIMIT 3", gmdate( 'Y-m-d H:i:s', time() - 15 ) ) ); if ( ! $l ) return;
	set_transient( 'cbm_call_look', 1, 15 );
	foreach ( $l as $r ) {
		$d = cbm_sms_api( 'GET', '/Calls.json?ParentCallSid=' . rawurlencode( $r->sid ), null, 5 ); if ( is_wp_error( $d ) ) return; $c = $d['calls'][0] ?? null;
		if ( $c ) cbm_call_end( $r->sid, (string) $c['status'], (int) $c['duration'] ); elseif ( time() - strtotime( $r->created_at . ' UTC' ) > 600 ) cbm_call_end( $r->sid, 'failed', 0 );
	}
}
add_action( 'cbm_sched_tick', 'cbm_call_settle', 36 );
add_action( 'rest_api_init', function () { register_rest_route( 'cbmail/v1', '/sms/call', array( 'methods' => 'POST', 'callback' => 'cbm_call_r', 'permission_callback' => 'cbs_can' ) ); } );
