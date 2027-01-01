<?php
/**
 * Chabad Line: shared inbox. Helpers get their own sign-in, only for the app’s address: never Settings.
 * Option cbs_staff {id: name, user, hash, all, at, last}; option cbs_sessions {sha256(token): staff, exp, ps}; cookie cbs_s, only on the app's own address.
 * all = 0: a helper sees only conversations given to them; 1: every conversation. Notes, reminders, recordings and call notes stay with the owner.
 * EVERY route a helper may use is listed in cbs_can(); all others still ask cbm_can(), which a helper never passes.
 * Option cbs_assign {number: {to, at}}; to = helper id or "me" (the owner). Rows: dir "cmt" = a comment inside the team, "asg" = given to someone. Column who = the helper who did it ('' = the owner).
 */
if ( ! defined( 'ABSPATH' ) ) exit;
const CBS_S = 'cbs_s';

add_action( 'init', function () {
	if ( '1' === get_option( 'cbs_team_db' ) || '1' !== get_option( 'cbm_sms_db' ) ) return; global $wpdb; $t = cbm_sms_table();
	if ( ! $wpdb->get_var( "SHOW COLUMNS FROM $t LIKE 'who'" ) ) $wpdb->query( "ALTER TABLE $t ADD who varchar(8) NOT NULL DEFAULT ''" ); update_option( 'cbs_team_db', '1', true );
}, 6 );

function cbs_staff() { $s = get_option( 'cbs_staff', array() ); return is_array( $s ) ? $s : array(); }
function cbs_name( $id ) { return 'me' === $id || '' === $id ? cbl( 'owner' ) : ( cbs_staff()[ $id ]['name'] ?? 'Someone' ); }
function cbs_ps( $x ) { return substr( hash( 'sha256', $x['hash'] ), 0, 16 ); }
/** The helper of this request, or null. The owner's own sign-in always comes first. */
function cbs_me() {
	static $m = false; if ( false !== $m ) return $m; $m = null; $tok = (string) ( $_COOKIE[ CBS_S ] ?? '' );
	if ( ! cbs_on_host() || ! preg_match( '/^[A-Za-z0-9]{40}$/', $tok ) || cbm_session() || current_user_can( 'manage_options' ) || ! cbm_line()['team'] ) return $m;
	$h = hash( 'sha256', $tok ); $s = ( (array) get_option( 'cbs_sessions', array() ) )[ $h ] ?? null; $x = $s ? ( cbs_staff()[ $s['staff'] ] ?? null ) : null;
	if ( $x && $s['exp'] > time() && hash_equals( cbs_ps( $x ), (string) $s['ps'] ) ) $m = array( 'id' => (string) $s['staff'], 'name' => $x['name'], 'all' => ! empty( $x['all'] ), 'h' => $h, 'csrf' => hash_hmac( 'sha256', "staff|$tok", wp_salt( 'auth' ) ) );
	if ( $m ) do_action( 'cbs_helper_ok', $h, $m['csrf'] ); // devices.php
	return $m;
}
function cbs_helper() { $m = cbs_me(); return $m && hash_equals( $m['csrf'], (string) ( $_SERVER['HTTP_X_CBM_TOKEN'] ?? '' ) ) ? $m : null; }
function cbs_who() { $m = cbs_me(); return $m ? $m['id'] : ''; }

/* ---------- who sees what ---------- */
function cbs_assign() { $a = get_option( 'cbs_assign', array() ); return is_array( $a ) ? $a : array(); }
function cbs_to( $peer ) { return (string) ( cbs_assign()[ $peer ]['to'] ?? '' ); }
function cbs_sees( $peer ) { $m = cbs_me(); $peer = (string) $peer; if ( ! $m ) return true; if ( '' === $peer || cbm_line_blocked( $peer ) || cbm_priv( $peer ) ) return false; return $m['all'] || cbs_to( $peer ) === $m['id']; }
function cbs_row_peer( $id, $dirs ) { global $wpdb; return (string) $wpdb->get_var( $wpdb->prepare( 'SELECT peer FROM ' . cbm_sms_table() . " WHERE id = %d AND dir IN ($dirs)", (int) $id ) ); } // $dirs: fixed text from this file
/** Permission for the routes that helpers may use. Anything not listed here is refused. */
function cbs_can( WP_REST_Request $q ) {
	if ( cbm_can() ) return true; $m = cbs_helper(); if ( ! $m ) return false; return cbs_may( $q, $m ) ? true : new WP_Error( 'cbm', 'This conversation is not shared with you.', array( 'status' => 403 ) );
}
function cbs_may( $q, $m ) {
	$g = 'GET' === $q->get_method(); $r = substr( $q->get_route(), strlen( '/cbmail/v1/sms' ) );
	switch ( $r ) {
		case '': case '/calls': case '/contacts': return $g;
		case '/find': return $g; case '/fill': return ! $g && cbs_sees( $q['peer'] );
		case '/thread': return $g && cbs_sees( $q['peer'] );
		case '/people': return $g && $m['all'];
		case '/media': return $g && cbs_sees( cbs_row_peer( $q['id'], "'in','out','grp'" ) );
		case '/voicemail': return $g && cbs_sees( cbs_row_peer( $q['id'], "'cin'" ) );
		case '/send': return ! $g && cbs_sees( cbm_sms_e164( $q['to'] ) );
		case '/call': return ! $g && 'web' === $q['via'] && cbs_sees( cbm_sms_e164( $q['to'] ) );
		case '/mark': if ( $g || ! in_array( $q['do'], array( 'read', 'unread' ), true ) ) return false; $l = array_filter( explode( ',', (string) $q['peers'] ) ); foreach ( $l as $p ) if ( 'all' === $p || ! cbs_sees( $p ) ) return false; return (bool) $l;
		case '/done': return ! $g && cbs_sees( cbm_sms_e164( $q['peer'] ) );
		case '/comment': if ( $q['del'] ) { global $wpdb; return ! $g && $m['id'] === $wpdb->get_var( $wpdb->prepare( 'SELECT who FROM ' . cbm_sms_table() . " WHERE id = %d AND dir = 'cmt'", (int) $q['del'] ) ) && cbs_sees( cbs_row_peer( $q['del'], "'cmt'" ) ); } return ! $g && cbs_sees( $q['peer'] );
		case '/assign': return ! $g && cbs_sees( $q['peer'] ) && ( $m['all'] || in_array( (string) $q['to'], array( '', 'me' ), true ) );
	}
	return false;
}
function cbs_unread() {
	if ( ! cbs_me() ) return cbm_sms_unread(); global $wpdb; $n = 0;
	foreach ( $wpdb->get_col( 'SELECT DISTINCT peer FROM ' . cbm_sms_table() . " WHERE dir = 'in' AND is_read = 0" ) as $p ) if ( cbs_sees( $p ) ) $n++; return $n;
}
function cbs_vm() {
	if ( ! cbs_me() ) return cbm_ph_new(); global $wpdb; $n = 0;
	foreach ( $wpdb->get_col( 'SELECT peer FROM ' . cbm_sms_table() . " WHERE dir = 'cin' AND status = 'voicemail' AND is_read = 0" ) as $p ) if ( cbs_sees( $p ) ) $n++; return $n;
}
function cbs_clean( $x ) { $x['media'] = array_values( array_filter( $x['media'], function ( $m ) { return 'call' !== ( $m['type'] ?? '' ); } ) ); return $x; } // no recordings
/** A copy of the app from before December 31, 23:15, still open on a phone: it cannot renew itself (messages.js, renew), but it loads again when it is told once to sign in. The sign-in stays. Never during a call. */
function cbs_old_copy( $q ) {
	$k = (string) ( $_SERVER['HTTP_X_CBM_TOKEN'] ?? '' ); if ( '' === $k || $q['boot'] || $q['count'] || ! empty( $_SERVER['HTTP_X_CBS_ST'] ) || ! cbs_on_host() ) return false; $k = 'cbs_old_' . md5( $k ); if ( get_transient( $k ) ) return false;
	global $wpdb; if ( $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . cbm_sms_table() . " WHERE ((dir = 'cal' AND status = 'calling') OR (dir = 'cin' AND status = 'answered')) AND created_at > %s LIMIT 1", gmdate( 'Y-m-d H:i:s', time() - 7200 ) ) ) ) return false;
	set_transient( $k, 1, 120 ); return true;
}
function cbs_r_list( WP_REST_Request $q ) {
	if ( cbs_old_copy( $q ) ) return new WP_Error( 'cbm', 'The app is being updated.', array( 'status' => 401 ) );
	if ( $q['count'] ) return array( 'unread' => cbs_unread() ); $d = cbm_sms_r_list( $q ); $d['st'] = cbs_stamp(); $a = cbs_assign(); $me = cbs_me();
	if ( $me ) { $d['items'] = array_values( array_filter( $d['items'], function ( $x ) { return cbs_sees( $x['peer'] ); } ) ); $d['live'] = null; $d['pause'] = 0; $d['unread'] = cbs_unread(); $d['vm'] = cbs_vm(); }
	foreach ( $d['items'] as $i => $x ) { $d['items'][ $i ]['to'] = $a[ $x['peer'] ]['to'] ?? ''; if ( $me ) $d['items'][ $i ]['pin'] = $d['items'][ $i ]['arch'] = false; }
	return $d;
}
function cbs_r_thread( WP_REST_Request $q ) {
	$me = cbs_me(); $p = (string) $q['peer']; if ( $me && cbs_to( $p ) !== $me['id'] ) $q['seen'] = null; // reading along does not mark it read for the others
	if ( $me ) $q['brief'] = null; $d = cbm_sms_r_thread( $q ); $d['to'] = cbs_to( $p );
	if ( $me ) { $d['items'] = array_values( array_map( 'cbs_clean', array_filter( $d['items'], function ( $x ) { return in_array( $x['dir'], array( 'in', 'out', 'cin', 'cal', 'cmt', 'asg' ), true ); } ) ) ); $d['shared'] = array(); $d['unread'] = cbs_unread(); }
	return $d;
}
function cbs_r_calls() { $d = cbm_ph_r_calls(); if ( cbs_me() ) { $d['items'] = array_values( array_map( 'cbs_clean', array_filter( $d['items'], function ( $x ) { return cbs_sees( $x['peer'] ); } ) ) ); $d['vm'] = cbs_vm(); } return $d; }
function cbs_r_contacts() { $l = cbm_ph_r_contacts(); $m = cbs_me(); return $m && ! $m['all'] ? array_values( array_filter( $l, function ( $x ) { return cbs_sees( $x['peer'] ); } ) ) : $l; }

/* ---------- comments, giving a conversation to someone ---------- */
function cbs_row( $dir, $peer, $body ) { global $wpdb; $id = cbm_line_row( $dir, $peer, $body, $dir, time() ); if ( $id && cbs_who() ) $wpdb->update( cbm_sms_table(), array( 'who' => cbs_who() ), array( 'id' => $id ) ); return $id; }
/** A notification for one person of the team: a helper id, or "me" for the owner. Never to the one who did it. */
function cbs_tell( $to, $title, $body, $peer ) { if ( '' === $to || $to === ( cbs_who() ?: 'me' ) ) return; cbm_push_notify( 'texts', $title, wp_html_excerpt( $body, 300, '…' ), '/#c/' . rawurlencode( $peer ), 'tm' . $peer, false, 'me' === $to ? '' : $to ); }
function cbs_peer_ok( $p ) { global $wpdb; return $p && 'private' !== $p && ( cbm_sms_e164( $p ) === $p || $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . cbm_sms_table() . ' WHERE peer = %s LIMIT 1', $p ) ) ); }
function cbs_r_comment( WP_REST_Request $q ) {
	global $wpdb; if ( ! cbm_line()['team'] ) return cbm_line_bad( 'The shared inbox is turned off in Settings.' );
	if ( $id = (int) $q['del'] ) return $wpdb->delete( cbm_sms_table(), array( 'id' => $id, 'dir' => 'cmt' ) ) ? array( 'ok' => true ) : cbm_line_bad( 'It is already gone.', 404 );
	$p = (string) $q['peer']; $b = trim( sanitize_textarea_field( (string) $q['body'] ) ); if ( ! cbs_peer_ok( $p ) ) return cbm_line_bad( 'This conversation was not found.', 404 );
	if ( '' === $b || mb_strlen( $b ) > 2000 ) return cbm_line_bad( '' === $b ? 'Write a comment first.' : 'That comment is too long.' );
	$id = cbs_row( 'cmt', $p, $b ); $n = cbs_name( cbs_who() ) . ' about ' . cbm_ph_name( $p ); foreach ( array_unique( array( 'me', cbs_to( $p ) ) ) as $to ) cbs_tell( $to, $n, $b, $p );
	return array( 'id' => $id );
}
function cbs_r_assign( WP_REST_Request $q ) {
	global $wpdb; $p = (string) $q['peer']; $to = (string) $q['to']; if ( ! cbm_line()['team'] ) return cbm_line_bad( 'The shared inbox is turned off in Settings.' );
	if ( ! cbs_peer_ok( $p ) || ( '' !== $to && 'me' !== $to && ! isset( cbs_staff()[ $to ] ) ) ) return cbm_line_bad( 'This could not be done.' );
	$a = cbs_assign(); $was = (string) ( $a[ $p ]['to'] ?? '' ); if ( $was === $to ) return array( 'to' => $to ); $by = cbs_name( cbs_who() ); $n = cbm_ph_name( $p );
	cbs_row( 'asg', $p, '' === $to ? ( $q['done'] ? "$by marked it done" : "$by removed the assignment" ) : ( $to === ( cbs_who() ?: 'me' ) ? "$by took it" : "$by assigned it to " . cbs_name( $to ) ) );
	if ( '' === $to ) unset( $a[ $p ] ); else $a[ $p ] = array( 'to' => $to, 'at' => time() ); update_option( 'cbs_assign', $a, false );
	if ( '' === $to && $q['done'] ) { $l = cbm_rp_done(); $l[ $p ] = time(); update_option( 'cbm_wait_done', $l, false ); cbs_tell( 'me', "$by is done with $n", 'The conversation is marked done.', $p ); }
	elseif ( '' === $to ) cbs_tell( 'me', "$by gave back $n", 'It is no longer assigned to anyone.', $p );
	else cbs_tell( $to, "$by assigned you a conversation", $n . ( ( $l = (string) $wpdb->get_var( $wpdb->prepare( 'SELECT body FROM ' . cbm_sms_table() . " WHERE peer = %s AND dir = 'in' ORDER BY id DESC LIMIT 1", $p ) ) ) ? ": $l" : '' ), $p );
	return array( 'to' => $to );
}
/** May this device of a helper get this notification? Only new texts (s...) and voicemails (v...), of conversations they see and nobody else has. */
function cbs_push_for( $id, $tag ) {
	$x = cbs_staff()[ $id ] ?? null; if ( ! $x || ! cbm_line()['team'] || ! preg_match( '/^[sv](\+\d{8,15}|private)$/', (string) $tag, $m ) ) return false; $to = cbs_to( $m[1] ); return $to === $id || ( '' === $to && ! empty( $x['all'] ) );
}
/** Notifications: a helper only for this app and only for their own devices. */
function cbs_push_can( WP_REST_Request $q ) {
	if ( cbm_can() ) return true; $m = cbs_helper(); if ( ! $m ) return false; $r = $q->get_route();
	if ( '/cbmail/v1/push' === $r || '/cbmail/v1/push/refresh' === $r ) return true; if ( '/cbmail/v1/push/subscribe' === $r ) return 'messages' === $q['app'];
	return in_array( $r, array( '/cbmail/v1/push/unsubscribe', '/cbmail/v1/push/test' ), true ) && $m['id'] === ( cbm_push_subs()[ (string) $q['id'] ]['staff'] ?? '' );
}

/* ---------- helpers: add, remove, new password (owner only) ---------- */
function cbs_team() { $o = array(); foreach ( cbs_staff() as $id => $x ) $o[] = array( 'id' => (string) $id, 'name' => $x['name'], 'user' => $x['user'], 'all' => (int) ! empty( $x['all'] ), 'last' => (int) ( $x['last'] ?? 0 ) ); return $o; }
function cbs_pass() { $a = 'abcdefghjkmnpqrstuvwxyz23456789'; $p = ''; for ( $i = 0; $i < 12; $i++ ) $p .= ( $i && 0 === $i % 4 ? '-' : '' ) . $a[ random_int( 0, strlen( $a ) - 1 ) ]; return $p; }
function cbs_out( $id ) { // sign a helper out everywhere
	$s = (array) get_option( 'cbs_sessions', array() ); foreach ( $s as $h => $x ) if ( $x['staff'] === $id ) unset( $s[ $h ] ); update_option( 'cbs_sessions', $s, false );
	cbm_push_edit( function ( $d ) use ( $id ) { foreach ( $d as $k => $x ) if ( $id === ( $x['staff'] ?? '' ) ) unset( $d[ $k ] ); return $d; } );
}
function cbs_r_staff( WP_REST_Request $q ) {
	$s = cbs_staff(); $do = (string) $q['do']; $id = (string) $q['id']; $new = null; if ( 'add' !== $do && ! isset( $s[ $id ] ) ) return cbm_line_bad( 'This person was not found.', 404 );
	if ( 'add' === $do ) {
		$n = mb_substr( trim( sanitize_text_field( (string) $q['name'] ) ), 0, 40 ); if ( mb_strlen( $n ) < 2 ) return cbm_line_bad( 'Write a name first.' ); if ( count( $s ) >= 15 ) return cbm_line_bad( 'At most 15 people.' );
		$b = preg_replace( '/[^a-z0-9]/', '', strtolower( remove_accents( $n ) ) ) ?: 'helper'; $u = substr( $b, 0, 20 ); $all = array_map( 'strtolower', array_merge( array_column( $s, 'user' ), cbl_names() ) ); for ( $i = 2; in_array( $u, $all, true ); $i++ ) $u = substr( $b, 0, 18 ) . $i;
		do $id = bin2hex( random_bytes( 4 ) ); while ( isset( $s[ $id ] ) || ctype_digit( $id ) ); $p = cbs_pass(); $s[ $id ] = array( 'name' => $n, 'user' => $u, 'hash' => wp_hash_password( $p ), 'all' => '1' === (string) $q['all'] ? 1 : 0, 'at' => time() ); $new = array( 'name' => $n, 'user' => $u, 'pass' => $p );
	} elseif ( 'pw' === $do ) { $p = cbs_pass(); $s[ $id ]['hash'] = wp_hash_password( $p ); cbs_out( $id ); $new = array( 'name' => $s[ $id ]['name'], 'user' => $s[ $id ]['user'], 'pass' => $p ); }
	elseif ( 'all' === $do ) $s[ $id ]['all'] = '1' === (string) $q['v'] ? 1 : 0;
	elseif ( 'del' === $do ) { cbs_out( $id ); unset( $s[ $id ] ); $a = cbs_assign(); foreach ( $a as $p => $x ) if ( $x['to'] === $id ) unset( $a[ $p ] ); update_option( 'cbs_assign', $a, false ); }
	else return cbm_line_bad( 'This could not be done.' );
	update_option( 'cbs_staff', $s, false ); return cbm_line_state() + ( $new ? array( 'login' => $new ) : array() );
}

/* ---------- signing in ---------- */
function cbs_set( $tok, $exp ) { setcookie( CBS_S, $tok, array( 'expires' => $exp, 'path' => '/', 'secure' => true, 'httponly' => true, 'samesite' => 'Lax' ) ); }
/** null = not a helper's username (then it is the owner's sign-in); otherwise ok, bad, wait or locked. */
function cbs_login( $user, $pw ) {
	$id = ''; foreach ( cbs_staff() as $k => $x ) if ( 0 === strcasecmp( trim( $user ), $x['user'] ) ) $id = (string) $k; if ( '' === $id || ! cbm_line()['team'] ) return null;
	$ik = 'cbm_fail_' . md5( cbm_ip() ); $in = (int) get_transient( $ik ); if ( $in >= CBM_IP_TRIES ) return 'wait'; $dk = "cbs_fail_$id"; $dn = (int) get_transient( $dk ); if ( $dn >= 20 ) return 'locked';
	$s = cbs_staff(); if ( '' === $pw || ! wp_check_password( $pw, $s[ $id ]['hash'] ) ) { set_transient( $ik, $in + 1, 15 * MINUTE_IN_SECONDS ); set_transient( $dk, $dn + 1, DAY_IN_SECONDS ); return $in + 1 >= CBM_IP_TRIES ? 'wait' : 'bad'; }
	delete_transient( $ik ); $tok = wp_generate_password( 40, false, false ); $l = array_filter( (array) get_option( 'cbs_sessions', array() ), function ( $x ) { return $x['exp'] > time(); } ); $exp = time() + CBM_SESSION_DAYS * DAY_IN_SECONDS;
	$l[ hash( 'sha256', $tok ) ] = apply_filters( 'cbm_session_row', array( 'staff' => $id, 'exp' => $exp, 'ps' => cbs_ps( $s[ $id ] ) ) ); update_option( 'cbs_sessions', $l, false ); $s[ $id ]['last'] = time(); update_option( 'cbs_staff', $s, false ); cbs_set( $tok, $exp ); do_action( 'cbs_signed_in', $s[ $id ]['name'] . ' (helper)', 'Chabad Line' ); return 'ok';
}
function cbs_logout() { $m = cbs_me(); if ( ! $m ) return; $l = (array) get_option( 'cbs_sessions', array() ); unset( $l[ $m['h'] ] ); update_option( 'cbs_sessions', $l, false ); cbs_set( '', 1 ); }
/** What a helper's app gets to know: no settings, no blocked list, no reminders. */
function cbs_staff_state() { $m = cbs_me(); return array( 'now' => cb_ivr_quiet() ? 'quiet' : 'open', 'pause' => 0, 'replies' => cbm_line()['replies'], 'team' => $m['all'] ? array_map( function ( $x ) { return array( 'id' => $x['id'], 'name' => $x['name'] ); }, cbs_team() ) : array(), 'on' => 1 ); }

add_action( 'rest_api_init', function () {
	$r = function ( $p, $m, $cb, $can ) { register_rest_route( 'cbmail/v1', "/sms/$p", array( 'methods' => $m, 'callback' => $cb, 'permission_callback' => $can ) ); };
	$r( 'comment', 'POST', 'cbs_r_comment', 'cbs_can' ); $r( 'assign', 'POST', 'cbs_r_assign', 'cbs_can' ); $r( 'staff', 'POST', 'cbs_r_staff', 'cbm_can' );
} );
