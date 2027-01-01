<?php
/**
 * Chabad Line: "Signed-in devices" in Settings: every phone and computer that opened the app, with a way to sign one out.
 * Option cbm_seen = {sha256(token of the sign-in): { k: how it is signed in, uid, ua, ip, at, last, m: mark of its notifications, ps: mark of the password }}, written at most every 10 minutes.
 * k: app = a sign-in of this app on its own address, wp = a WordPress sign-in, sa = a sign-in without WordPress (cbm_out = the ones closed from here), staff = a helper. Nothing leaves this server. Screen: devices.js.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

function cbm_dev_opt( $k ) { $o = get_option( $k, array() ); return is_array( $o ) ? $o : array(); }
function cbm_dev_ps( $uid ) { $u = $uid ? get_userdata( $uid ) : null; return $u ? substr( hash_hmac( 'sha256', (string) $u->user_pass, wp_salt( 'auth' ) ), 0, 16 ) : ''; }
/** The sign-in this request comes with: { h, k, uid, m }, or null. */
function cbm_dev_now() {
	$uid = get_current_user_id(); $x = null;
	if ( $s = cbm_session() ) $x = array( 'h' => hash( 'sha256', cbm_sa_cookie_token() ), 'k' => 'sa', 'uid' => (int) $s['uid'], 'm' => cbs_in_mark() );
	elseif ( $s = cbs_me() ) $x = array( 'h' => $s['h'], 'k' => 'staff', 'uid' => 0, 'm' => cbs_in_mark() );
	if ( $x && ! isset( $x['m'] ) ) $x['m'] = substr( hash( 'sha256', 'push|' . $x['h'] ), 0, 16 );
	return $x;
}
/** The mark of this sign-in, kept with the notifications of the device. */
function cbm_dev_mark() { $x = cbm_dev_now(); return $x ? $x['m'] : ''; }
/** Is this sign-in still good? */
function cbm_dev_ok( $h, $r ) {
	$uid = (int) $r['uid'];
	if ( 'staff' === $r['k'] ) { $s = cbm_dev_opt( 'cbs_sessions' )[ $h ] ?? null; $x = $s ? ( cbs_staff()[ $s['staff'] ] ?? null ) : null; return $x && $s['exp'] > time() && $s['ps'] === cbs_ps( $x ); }
	if ( $uid && is_array( get_user_meta( $uid, 'cbl_same', true ) ) && ! isset( cbl_ses_all()[ $h ] ) ) return false; // came in with the sign-in of another app, and that ended
	if ( 'wp' === $r['k'] ) { $t = $uid ? get_user_meta( $uid, 'session_tokens', true ) : null; return is_array( $t ) && isset( $t[ $h ] ) && (int) ( is_array( $t[ $h ] ) ? $t[ $h ]['expiration'] : $t[ $h ] ) > time(); }
	return 'sa' === $r['k'] && $uid && $r['ps'] === cbm_dev_ps( $uid ) && ! isset( cbm_dev_opt( 'cbm_out' )[ $h ] );
}
/** Note that this device uses the app. */
function cbm_dev_touch() {
	static $done = false; if ( $done ) return; $x = cbm_dev_now(); if ( ! $x ) return; $done = true; $o = cbm_dev_opt( 'cbm_seen' ); $r = $o[ $x['h'] ] ?? null; if ( $r && time() - (int) $r['last'] < 600 ) return;
	$o[ $x['h'] ] = array( 'k' => $x['k'], 'uid' => $x['uid'], 'm' => $x['m'], 'ps' => cbm_dev_ps( $x['uid'] ), 'ua' => substr( (string) ( $_SERVER['HTTP_USER_AGENT'] ?? '' ), 0, 250 ), 'ip' => cbm_ip(), 'at' => (int) ( $r['at'] ?? time() ), 'last' => time() );
	$o = array_filter( $o, function ( $y ) { return $y['last'] > time() - 31 * DAY_IN_SECONDS; } ); uasort( $o, function ( $a, $b ) { return $b['last'] <=> $a['last']; } ); update_option( 'cbm_seen', array_slice( $o, 0, 60, true ), false );
}
/** No more notifications on that device. */
function cbm_dev_quiet( $m ) { if ( '' === (string) $m ) return; cbm_push_edit( function ( $s ) use ( $m ) { $n = count( $s ); foreach ( $s as $i => $x ) if ( $m === ( $x['ses'] ?? '' ) ) unset( $s[ $i ] ); return count( $s ) < $n ? $s : null; } ); }
function cbm_dev_close_wp( $uid, $h ) { $t = $uid ? get_user_meta( $uid, 'session_tokens', true ) : null; if ( is_array( $t ) && isset( $t[ $h ] ) ) { unset( $t[ $h ] ); update_user_meta( $uid, 'session_tokens', $t ); } }
function cbm_dev_close( $h, $r ) {
	if ( 'staff' === $r['k'] ) { $s = cbm_dev_opt( 'cbs_sessions' ); unset( $s[ $h ] ); update_option( 'cbs_sessions', $s, false ); }
	if ( 'wp' === $r['k'] ) cbm_dev_close_wp( (int) $r['uid'], $h );
	if ( 'sa' === $r['k'] ) { $o = array_filter( cbm_dev_opt( 'cbm_out' ), function ( $t ) { return $t > time() - 31 * DAY_IN_SECONDS; } ); $o[ $h ] = time(); update_option( 'cbm_out', $o, true ); } // a sign-in lasts 30 days at most
	cbm_dev_quiet( $r['m'] ); $o = cbm_dev_opt( 'cbm_seen' ); unset( $o[ $h ] ); update_option( 'cbm_seen', $o, false );
}
/** This device signs itself out (called just before its cookie goes). */
function cbm_dev_bye() { $x = cbm_dev_now(); if ( $x ) cbm_dev_close( $x['h'], $x ); }
add_action( 'clear_auth_cookie', function () { cbm_dev_quiet( cbm_dev_mark() ); } ); // signing out of WordPress

function cbm_dev_list() {
	$me = cbm_dev_now(); $all = true; $o = array();
	foreach ( cbm_dev_opt( 'cbm_seen' ) as $h => $r ) {
		if ( ! cbm_dev_ok( $h, $r ) || ( ! $all && (int) $r['uid'] !== get_current_user_id() ) ) continue; $u = $r['uid'] ? get_userdata( $r['uid'] ) : null; $d = array( '', '' ); $w = array( '', '' );
		try { $d = array( cbs_in_device( $r['ua'] ), '' ); } catch ( Throwable $e ) {} try { $w = $w; } catch ( Throwable $e ) {}
		$o[] = array( 'id' => substr( $h, 0, 20 ), 'me' => $me && $me['h'] === $h, 'who' => 'staff' === $r['k'] ? ( cbs_staff()[ cbm_dev_opt( 'cbs_sessions' )[ $h ]['staff'] ]['name'] ?? '' ) . ' (helper)' : ( $u ? ( $u->display_name ?: $u->user_login ) : '' ), 'dev' => $d[0] ?: 'Unknown device', 'sys' => $d[1], 'place' => $w[0], 'isp' => $w[1], 'ip' => $r['ip'], 'at' => (int) $r['at'], 'last' => (int) $r['last'], 'wp' => 'wp' === $r['k'] ? 1 : 0 );
	}
	usort( $o, function ( $a, $b ) { return array( $b['me'], $b['last'] ) <=> array( $a['me'], $a['last'] ); } ); return array( 'name' => 'Chabad Line', 'items' => $o, 'all' => $all );
}
function cbm_dev_r( WP_REST_Request $q ) {
	cbm_dev_touch(); if ( 'GET' === $q->get_method() ) return cbm_dev_list(); $id = (string) $q['id']; $l = cbm_dev_list(); $me = cbm_dev_now();
	if ( preg_match( '/^[0-9a-f]{20}$/D', $id ) && in_array( $id, array_column( $l['items'], 'id' ), true ) ) foreach ( cbm_dev_opt( 'cbm_seen' ) as $h => $r ) if ( 0 === strpos( (string) $h, $id ) ) {
		if ( $me && $me['h'] === (string) $h ) return new WP_Error( 'cbm', 'This is the device you are using. Use Sign out instead.', array( 'status' => 400 ) );
		cbm_dev_close( (string) $h, $r ); return cbm_dev_list();
	}
	return new WP_Error( 'cbm', 'This device is already signed out.', array( 'status' => 404 ) );
}
add_action( 'rest_api_init', function () { register_rest_route( 'cbmail/v1', '/devices', array( 'methods' => 'GET, POST', 'callback' => 'cbm_dev_r', 'permission_callback' => 'cbm_can' ) ); } );
add_action( 'cbs_helper_ok', 'cbm_dev_touch', 10, 0 ); // team.php
