<?php
/**
 * Chabad Line: Trash and one-time codes.
 * Deleted texts keep their row under another dir, so every list, count and report leaves them out by itself: in → tin, out → tou, grp → tgr; column gone = when.
 * After 30 days, or "Delete forever": dir "del", the words and pictures are gone. The empty row stays, because Twilio still has the text and the 5-minute check would bring it back as new.
 * STOP and START words count also from here: whoever wrote STOP stays off, also after the conversation is deleted.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

const CBM_TRASH_DAYS = 30;
const CBM_STOP_WORDS = "'STOP','STOPALL','UNSUBSCRIBE','CANCEL','END','QUIT','START','UNSTOP','YES'";

add_action( 'init', function () {
	if ( '1' === get_option( 'cbm_trash_db' ) || '1' !== get_option( 'cbm_sms_db' ) ) return; global $wpdb; $t = cbm_sms_table();
	if ( ! $wpdb->get_var( "SHOW COLUMNS FROM $t LIKE 'gone'" ) ) $wpdb->query( "ALTER TABLE $t ADD gone datetime NULL DEFAULT NULL" );
	if ( $wpdb->get_var( "SHOW COLUMNS FROM $t LIKE 'gone'" ) ) update_option( 'cbm_trash_db', '1', true );
}, 6 );

/** Puts texts in the trash: $w = the rest of the WHERE, already prepared. */
function cbm_trash_put( $w, $at = null ) {
	global $wpdb; $t = cbm_sms_table(); $at = $at ?: current_time( 'mysql', true );
	return (int) $wpdb->query( $wpdb->prepare( "UPDATE $t SET dir = CASE dir WHEN 'in' THEN 'tin' WHEN 'out' THEN 'tou' ELSE 'tgr' END, gone = %s, is_read = 1, crm = IF( crm = 0, -1, crm ) WHERE dir IN ('in','out','grp') AND ", $at ) . $w );
}
function cbm_trash_back( $w ) {
	global $wpdb; $t = cbm_sms_table();
	return (int) $wpdb->query( "UPDATE $t SET dir = CASE dir WHEN 'tin' THEN 'in' WHEN 'tou' THEN 'out' ELSE 'grp' END, gone = NULL WHERE dir IN ('tin','tou','tgr') AND $w" );
}
/** For good. Pictures kept here are removed too, unless another text (a group) still shows them. */
function cbm_trash_forget( $w ) {
	global $wpdb; $t = cbm_sms_table(); $n = 0;
	do {
		$l = $wpdb->get_results( "SELECT id, media FROM $t WHERE dir IN ('tin','tou','tgr') AND $w ORDER BY id LIMIT 500", ARRAY_A ); if ( ! $l ) break;
		$ids = implode( ',', array_map( 'intval', array_column( $l, 'id' ) ) );
		$k = (int) $wpdb->query( "UPDATE $t SET body = IF( dir = 'tin' AND UPPER(TRIM(body)) IN (" . CBM_STOP_WORDS . "), body, '' ), media = '[]', dir = 'del' WHERE id IN ($ids)" ); $n += $k;
		foreach ( $l as $x ) cbm_trash_pics( $x['media'] );
	} while ( $k && count( $l ) === 500 );
	return $n;
}
function cbm_trash_pics( $media ) {
	global $wpdb; foreach ( (array) json_decode( (string) $media, true ) as $m ) { $i = (string) ( $m['id'] ?? '' ); if ( 0 !== strpos( $i, 'local:' ) ) continue;
		if ( ! $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . cbm_sms_table() . ' WHERE media LIKE %s LIMIT 1', '%' . $wpdb->esc_like( $i ) . '%' ) ) && $f = cbm_sms_pic_file( substr( $i, 6 ) ) ) @unlink( $f ); }
}

/* ---------- one-time codes ---------- */
/** A code to sign in somewhere, as companies send it. A person who writes "the door code is 4821" is not meant, so both the words and the number have to fit. */
function cbm_otp_is( $b ) {
	$b = trim( (string) $b ); if ( '' === $b || mb_strlen( $b ) > 400 || ! preg_match( '/(?<![\d$.,-])(?:[A-Z]{1,3}-)?(?:\d{4,8}|\d{3}[ -]\d{3})(?![\d%]|[-.,]\d)/u', $b ) ) return false;
	return (bool) preg_match( '/\bOTP\b|\b(?:one[ -]?time|single[ -]use|temporary)\s+(?:pass ?code|password|pin|code)|\b(?:verification|authentication|security|sign[ -]?in|log[ -]?in|2fa|two[ -]factor|activation)\s+(?:pass)?(?:code|pin|number)\b|\bcode\b.{0,60}\b(?:to|for)\s+(?:verify|sign(?:ing)?[ -]?in|log(?:ging)?[ -]?in|authenticat)|\bverify\b.{0,60}\bcode\b|\b(?:do not|don[’\']?t|never)\s+share\b.{0,40}\bcode\b|\bcode\b.{0,120}\b(?:do not|don[’\']?t|never)\s+share\b|\bpasscode\b.{0,20}\d{4,8}/iu', $b );
}
/** Every 5 minutes: codes older than 24 hours go to the trash. Never from a saved contact. */
function cbm_otp_run() {
	if ( empty( cbm_line()['otp'] ) || '1' !== get_option( 'cbm_trash_db' ) ) return 0; global $wpdb; $t = cbm_sms_table(); $n = 0;
	$l = $wpdb->get_results( $wpdb->prepare( "SELECT id, peer, body FROM $t WHERE dir = 'in' AND created_at <= %s AND created_at > %s", gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS ), gmdate( 'Y-m-d H:i:s', time() - 8 * DAY_IN_SECONDS ) ), ARRAY_A );
	$l = array_filter( $l, function ( $x ) { return cbm_otp_is( $x['body'] ); } ); if ( ! $l ) return 0; $who = cbm_sms_names( array_values( array_unique( array_column( $l, 'peer' ) ) ) ); $kept = (array) get_option( 'cbm_otp_keep', array() );
	foreach ( $l as $x ) if ( empty( $who[ $x['peer'] ] ) && ! in_array( (int) $x['id'], $kept, true ) ) $n += cbm_trash_put( $wpdb->prepare( 'id = %d', $x['id'] ) );
	return $n;
}
add_action( 'cbm_sched_tick', function () {
	try { cbm_otp_run(); if ( '1' === get_option( 'cbm_trash_db' ) && ! get_transient( 'cbm_trash_look' ) ) { set_transient( 'cbm_trash_look', 1, 6 * HOUR_IN_SECONDS ); global $wpdb; cbm_trash_forget( $wpdb->prepare( 'gone < %s', gmdate( 'Y-m-d H:i:s', time() - CBM_TRASH_DAYS * DAY_IN_SECONDS ) ) ); } } catch ( Throwable $e ) { error_log( 'Chabad Line, trash: ' . $e->getMessage() ); }
}, 43 );

/* ---------- the app ---------- */
function cbm_trash_state() {
	global $wpdb; $t = cbm_sms_table(); $o = array();
	$l = $wpdb->get_results( "SELECT s.*, g.n FROM $t s JOIN (SELECT MAX(id) id, COUNT(*) n FROM $t WHERE dir IN ('tin','tou','tgr') GROUP BY peer, gone) g ON g.id = s.id ORDER BY s.gone DESC, s.id DESC LIMIT 200", ARRAY_A ); $n = cbm_sms_names( array_column( $l, 'peer' ) );
	foreach ( $l as $x ) { $g = strtotime( $x['gone'] . ' UTC' ); $o[] = array( 'peer' => $x['peer'], 'name' => $n[ $x['peer'] ] ?? '', 'num' => cbm_sms_pretty( $x['peer'] ), 'n' => (int) $x['n'], 'gone' => $x['gone'], 'left' => max( 1, (int) ceil( ( $g + CBM_TRASH_DAYS * DAY_IN_SECONDS - time() ) / DAY_IN_SECONDS ) ), 'body' => '' !== trim( $x['body'] ) ? $x['body'] : 'Picture or file', 'out' => 'tin' !== $x['dir'], 'at' => str_replace( ' ', 'T', $x['created_at'] ) . 'Z' ); }
	return array( 'items' => $o );
}
/** GET = the list; with peer and gone = its texts. POST do = put (peer, or id) | back | forget (peer and gone) | empty */
function cbm_trash_r( WP_REST_Request $q ) {
	global $wpdb; $t = cbm_sms_table(); if ( '1' !== get_option( 'cbm_trash_db' ) ) return cbm_line_bad( 'The trash is not ready yet. Please try again in a minute.' );
	$one = function () use ( $q, $wpdb ) { return preg_match( '/^\d{4}-\d\d-\d\d \d\d:\d\d:\d\d$/', (string) $q['gone'] ) && '' !== (string) $q['peer'] ? $wpdb->prepare( 'peer = %s AND gone = %s', (string) $q['peer'], (string) $q['gone'] ) : ''; };
	if ( 'GET' === $q->get_method() ) {
		if ( ! $w = $one() ) return cbm_trash_state();
		return array( 'items' => array_map( function ( $x ) { $x['dir'] = 'tin' === $x['dir'] ? 'in' : 'out'; return cbm_sms_row( $x ); }, array_reverse( $wpdb->get_results( "SELECT * FROM $t WHERE dir IN ('tin','tou','tgr') AND $w ORDER BY created_at DESC, id DESC LIMIT 200", ARRAY_A ) ) ) );
	}
	$do = (string) $q['do'];
	if ( 'put' === $do ) {
		$at = current_time( 'mysql', true ); if ( $id = (int) $q['id'] ) { $n = cbm_trash_put( $wpdb->prepare( 'id = %d', $id ), $at ); return $n ? array( 'n' => $n, 'gone' => $at, 'peer' => (string) $wpdb->get_var( $wpdb->prepare( "SELECT peer FROM $t WHERE id = %d", $id ) ), 'unread' => cbm_sms_unread() ) : cbm_line_bad( 'It is already gone.', 404 ); }
		$n = 0; $off = 0; foreach ( array_slice( array_filter( explode( ',', (string) $q['peer'] ) ), 0, 300 ) as $p ) {
			$n += cbm_trash_put( $wpdb->prepare( 'peer = %s', $p ), $at ); cbm_sms_mark( $p, 'pin', false ); cbm_sms_mark( $p, 'arch', false );
			foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT id, media FROM $t WHERE peer = %s AND dir = 'que'", $p ), ARRAY_A ) as $x ) if ( $wpdb->delete( $t, array( 'id' => $x['id'], 'dir' => 'que' ) ) ) { $off++; cbm_trash_pics( $x['media'] ); }
		}
		return array( 'n' => $n, 'off' => $off, 'gone' => $at, 'unread' => cbm_sms_unread() );
	}
	if ( 'back' === $do ) {
		$n = 0; $w = $one(); if ( ! $w ) return cbm_line_bad( 'This could not be done.' ); // several numbers with commas: Undo
		foreach ( explode( ',', (string) $q['peer'] ) as $p ) { $w = $wpdb->prepare( 'peer = %s AND gone = %s', $p, (string) $q['gone'] ); $ids = array_map( 'intval', $wpdb->get_col( "SELECT id FROM $t WHERE dir = 'tin' AND $w" ) ); $k = cbm_trash_back( $w ); $n += $k; if ( $k && $ids ) { $l = (array) get_option( 'cbm_otp_keep', array() ); update_option( 'cbm_otp_keep', array_slice( array_values( array_unique( array_merge( $l, $ids ) ) ), -300 ), false ); } } // a code brought back stays
		return array( 'n' => $n ) + cbm_trash_state();
	}
	if ( 'forget' === $do ) { $w = $one(); return $w ? array( 'n' => cbm_trash_forget( $w ) ) + cbm_trash_state() : cbm_line_bad( 'This could not be done.' ); }
	if ( 'empty' === $do ) return array( 'n' => cbm_trash_forget( '1 = 1' ) ) + cbm_trash_state();
	return cbm_line_bad( 'This could not be done.' );
}
add_action( 'rest_api_init', function () { register_rest_route( 'cbmail/v1', '/sms/trash', array( 'methods' => 'GET, POST', 'callback' => 'cbm_trash_r', 'permission_callback' => 'cbm_can' ) ); } );
