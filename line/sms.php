<?php
/**
 * Chabad Line, server part: text messages of the Chabad phone number. The app itself: messages.php, messages.js, messages.css.
 * Incoming: Twilio posts to /wp-json/cbmail/v1/sms/in/<option cbm_sms_key>; the text itself is then read from Twilio with our login, so a made-up post does nothing. Each text is saved, e-mailed to
 * the voicemail address (option cb_ivr[email]) and shown as a phone notification. Every 5 minutes the list is compared with
 * Twilio, so a text whose delivery to us failed is still picked up.
 * Outgoing: POST /sms/send. US carriers refuse texts from a number that is not registered (A2P 10DLC); the reason is shown under the message.
 * Twilio login: cb_ivr_cred() in mu-plugin menu.php (file outside the web root). Table {prefix}cbm_sms.
 */
if ( ! defined( 'ABSPATH' ) ) exit;
require_once __DIR__ . '/trash.php'; require_once __DIR__ . '/calls.php'; require_once __DIR__ . '/phone.php'; require_once __DIR__ . '/voicemail-text.php'; require_once __DIR__ . '/book.php'; require_once __DIR__ . '/line.php'; require_once __DIR__ . '/record.php'; require_once __DIR__ . '/team.php'; require_once __DIR__ . '/notes.php'; require_once __DIR__ . '/calllist.php'; require_once __DIR__ . '/class.php'; require_once __DIR__ . '/report.php'; require_once __DIR__ . '/groups.php'; require_once __DIR__ . '/give.php'; require_once __DIR__ . '/home.php'; require_once __DIR__ . '/connect.php'; require_once __DIR__ . '/status.php'; require_once __DIR__ . '/community.php'; require_once __DIR__ . '/asks.php'; require_once __DIR__ . '/aitools.php'; require_once __DIR__ . '/signin.php'; require_once __DIR__ . '/menu-tab.php'; // names from the phone's contacts

function cbm_sms_table() { global $wpdb; return $wpdb->prefix . 'cbm_sms'; }
function cbm_sms_cred() { return function_exists( 'cbl_twilio' ) ? cbl_twilio() : array(); }
function cbm_sms_key() { $k = (string) get_option( 'cbm_sms_key' ); if ( ! $k ) { $k = bin2hex( random_bytes( 16 ) ); update_option( 'cbm_sms_key', $k, false ); } return $k; }
function cbm_sms_hook( $s ) { return ( cbl( 'api' ) . 'cbmail/v1/sms/' ) . $s . '/' . cbm_sms_key(); }
add_action( 'init', function () {
	if ( '1' === get_option( 'cbm_sms_db' ) ) return;
	global $wpdb;
	
	dbDelta( 'CREATE TABLE ' . cbm_sms_table() . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  sid varchar(40) NOT NULL,
  dir varchar(3) NOT NULL,
  peer varchar(20) NOT NULL,
  body text NOT NULL,
  media text NOT NULL,
  status varchar(20) NOT NULL DEFAULT '',
  error int(11) NOT NULL DEFAULT 0,
  is_read tinyint(1) NOT NULL DEFAULT 0,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY sid (sid),
  KEY peer (peer,id)
) " . $wpdb->get_charset_collate() . ';' );
	update_option( 'cbm_sms_db', '1', false );
}, 5 );

/** +17165551234 from anything a person types; '' when it is not a phone number. */
function cbm_sms_e164( $n ) {
	$n = trim( (string) $n ); $d = preg_replace( '/\D/', '', $n );
	if ( 10 === strlen( $d ) && '+' !== substr( $n, 0, 1 ) ) return '+1' . $d;
	if ( 11 === strlen( $d ) && '1' === $d[0] ) return '+' . $d;
	return '+' === substr( $n, 0, 1 ) && strlen( $d ) >= 8 && strlen( $d ) <= 15 ? '+' . $d : '';
}
function cbm_sms_pretty( $e ) { return preg_match( '/^\+1(\d{3})(\d{3})(\d{4})$/', $e, $m ) ? "($m[1]) $m[2]-$m[3]" : $e; }

/** Names from CiviCRM for a list of numbers: {number: name}. A number shared by several people shows no name; a person comes before an organization. */
function cbm_sms_names( $peers ) {
	$out = array(); $want = array();
	foreach ( array_unique( $peers ) as $p ) { $c = wp_cache_get( $p, 'cbm_smsn' ); if ( false !== $c ) $out[ $p ] = $c; elseif ( strlen( $p ) >= 11 ) $want[ substr( $p, -10 ) ] = $p; }
	if ( $want && cbm_civi() ) {
		try {
			$cl = array( 'OR' ); foreach ( array_keys( $want ) as $d ) $cl[] = array( 'phone_numeric', 'LIKE', '%' . $d );
			$got = array();
			foreach ( \Civi\Api4\Phone::get( false )->addSelect( 'phone_numeric', 'contact_id', 'contact_id.display_name', 'contact_id.contact_type' )->addWhere( 'contact_id.is_deleted', '=', false )->addClause( ...$cl )->setLimit( 500 )->execute() as $x )
				if ( $x['contact_id'] && '' !== (string) $x['contact_id.display_name'] ) $got[ substr( $x['phone_numeric'], -10 ) ][ 'Individual' === $x['contact_id.contact_type'] ? 1 : 0 ][ $x['contact_id'] ] = html_entity_decode( (string) $x['contact_id.display_name'], ENT_QUOTES, 'UTF-8' ); // phones of events have no contact
			foreach ( $want as $d => $p ) { $n = array_unique( $got[ $d ][1] ?? $got[ $d ][0] ?? array() ); /* a person comes before an organization with the same number */ $out[ $p ] = 1 === count( $n ) ? reset( $n ) : ''; wp_cache_set( $p, $out[ $p ], 'cbm_smsn', 600 ); }
		} catch ( Throwable $e ) {}
	}
	return cbm_sms_book_fill( $out, $peers );
}

/** Contacts that have this number: {contact id: name}. */
function cbm_sms_holders( $peer ) {
	$o = array(); if ( ! cbm_civi() || strlen( $peer ) < 11 ) return $o;
	foreach ( \Civi\Api4\Phone::get( false )->addSelect( 'contact_id', 'contact_id.display_name' )->addWhere( 'contact_id.is_deleted', '=', false )->addWhere( 'phone_numeric', 'LIKE', '%' . substr( $peer, -10 ) )->setLimit( 20 )->execute() as $x ) if ( $x['contact_id'] ) $o[ (int) $x['contact_id'] ] = html_entity_decode( (string) $x['contact_id.display_name'], ENT_QUOTES, 'UTF-8' );
	return $o;
}

/* ---------- caller ID name of a number that is not in the contacts ----------
 * Twilio Lookup "Caller Name": 1 cent for every request, also when no name comes back. US numbers only. Asked when the owner taps
 * "Caller ID 1¢" in a conversation. By itself for every new number only if option cbm_sms_lookup is 1 (off). Every number once, at most 40 a day. Shown as "Possibly ...". */
function cbm_sms_guesses() { return (array) get_option( 'cbm_sms_guess', array() ); }
function cbm_sms_maybe( $peer ) { return (string) ( cbm_sms_guesses()[ $peer ]['n'] ?? '' ); }
function cbm_sms_guess_clean( $n ) {
	$n = trim( preg_replace( '/\s+/', ' ', sanitize_text_field( (string) $n ) ) );
	if ( strlen( preg_replace( '/[^a-z]/i', '', $n ) ) < 3 || preg_match( '/\b(wireless|cell(ular)? phone|mobile|unknown|unavailable|anonymous|private|restricted|toll ?free|spam|scam|not available|no name)\b/i', $n ) || preg_match( '/^[A-Z .]+,? [A-Z]{2}$/', $n ) && preg_match( '/ (AL|AK|AZ|AR|CA|CO|CT|DE|FL|GA|HI|ID|IL|IN|IA|KS|KY|LA|ME|MD|MA|MI|MN|MS|MO|MT|NE|NV|NH|NJ|NM|NY|NC|ND|OH|OK|OR|PA|RI|SC|SD|TN|TX|UT|VT|VA|WA|WV|WI|WY|DC)$/', $n ) ) return ''; // "WIRELESS CALLER", "BUFFALO NY"
	return $n === strtoupper( $n ) ? ucwords( strtolower( $n ), " -'." ) : $n;
}
function cbm_sms_guess( $peer, $tap = false ) {
	if ( ( ! $tap && ! get_option( 'cbm_sms_lookup' ) ) || ! preg_match( '/^\+1[2-9]\d{9}$/', $peer ) ) return '';
	$all = cbm_sms_guesses(); if ( isset( $all[ $peer ] ) && ( $all[ $peer ]['ok'] || ! $tap ) ) return (string) $all[ $peer ]['n'];
	$today = 0; foreach ( $all as $g ) if ( $g['at'] > time() - DAY_IN_SECONDS ) $today++;
	if ( $today >= 40 ) return '';
	$c = cbm_sms_cred(); if ( empty( $c['TWILIO_API_KEY_SID'] ) ) return '';
	$r = wp_remote_get( 'https://lookups.twilio.com/v2/PhoneNumbers/' . rawurlencode( $peer ) . '?Fields=caller_name', array( 'timeout' => $tap ? 12 : 4, 'headers' => array( 'Authorization' => 'Basic ' . base64_encode( $c['TWILIO_API_KEY_SID'] . ':' . $c['TWILIO_API_KEY_SECRET'] ) ) ) );
	$ok = ! is_wp_error( $r ) && 200 === (int) wp_remote_retrieve_response_code( $r );
	$d = $ok ? (array) json_decode( wp_remote_retrieve_body( $r ), true ) : array();
	$n = cbm_sms_guess_clean( $d['caller_name']['caller_name'] ?? '' );
	$all = cbm_sms_guesses(); $all[ $peer ] = array( 'n' => $n, 'at' => time(), 'ok' => $ok ? 1 : 0 ); update_option( 'cbm_sms_guess', $all, false ); // failed ones too: never ask (and pay) in a loop
	return $n;
}

function cbm_sms_api( $method, $path, $body = null, $timeout = 15 ) {
	$c = cbm_sms_cred();
	if ( empty( $c['TWILIO_ACCOUNT_SID'] ) ) return new WP_Error( 'cbm', 'The Twilio login is missing.', array( 'status' => 500 ) );
	$r = wp_remote_request( 'https://api.twilio.com/2010-04-01/Accounts/' . $c['TWILIO_ACCOUNT_SID'] . $path, array( 'method' => $method, 'timeout' => $timeout, 'body' => $body, 'headers' => array( 'Authorization' => 'Basic ' . base64_encode( $c['TWILIO_API_KEY_SID'] . ':' . $c['TWILIO_API_KEY_SECRET'] ) ) ) );
	if ( is_wp_error( $r ) ) return new WP_Error( 'cbm', 'Twilio could not be reached. Please try again.', array( 'status' => 502 ) );
	$d = (array) json_decode( wp_remote_retrieve_body( $r ), true ); $code = (int) wp_remote_retrieve_response_code( $r );
	return $code >= 200 && $code < 300 ? $d : new WP_Error( 'cbm', cbm_sms_why( (int) ( $d['code'] ?? 0 ) ) ?: (string) ( $d['message'] ?? "Twilio answered $code." ), array( 'status' => 502, 'code' => (int) ( $d['code'] ?? 0 ) ) );
}
function cbm_sms_why( $code ) {
	$w = array( 30019 => 'Not delivered: the picture is too big for this phone.', 11200 => 'Not sent: Twilio could not collect the picture.', 11751 => 'Not sent: the picture is too big.', 12300 => 'Not sent: this kind of picture is not supported.', 30034 => 'Not delivered: this number is not registered with the phone companies yet.', 21610 => 'This person replied STOP, so texts to them are blocked.', 21614 => 'This is not a cell phone number.', 21211 => 'This is not a valid phone number.', 30003 => 'Not delivered: the phone is off or out of reach.', 30005 => 'Not delivered: this number does not exist.', 30006 => 'Not delivered: this is a landline.', 30007 => 'Not delivered: the phone company blocked it as spam.' );
	return $w[ $code ] ?? ( $code ? "Not delivered (Twilio code $code)." : '' );
}

/** Save one incoming text. True only the first time it is seen. */
function cbm_sms_take( $sid, $from, $body, $media, $at, $tell = true ) {
	global $wpdb;
	$peer = cbm_sms_e164( $from ); if ( ! $peer ) $peer = substr( preg_replace( '/[^\w+]/', '', $from ), 0, 20 );
	$new = $wpdb->query( $wpdb->prepare( 'INSERT IGNORE INTO ' . cbm_sms_table() . " (sid, dir, peer, body, media, status, is_read, created_at) VALUES (%s, 'in', %s, %s, %s, 'received', 0, %s)", $sid, $peer, $body, wp_json_encode( $media ), $at ) );
	if ( $new && cbm_line_blocked( $peer ) ) { $wpdb->update( cbm_sms_table(), array( 'is_read' => 1, 'crm' => -1 ), array( 'sid' => $sid ) ); return true; } // kept, but no notification and no e-mail
	if ( $new ) cbm_sms_mark( $peer, 'arch', false );
	if ( ! $new || ! $tell ) return (bool) $new;
	$n = cbm_sms_names( array( $peer ) )[ $peer ] ?? ''; $num = cbm_sms_pretty( $peer ); $may = ''; if ( ! $n ) try { if ( ! cbm_sms_holders( $peer ) ) $may = cbm_sms_guess( $peer ); } catch ( Throwable $e ) {}
	$who = $n ? $n : ( $may ? "Possibly $may, $num" : $num );
	$txt = '' !== trim( $body ) ? $body : ( $media ? 'Sent a picture or file' : '(empty message)' );
	$to  = function_exists( 'cb_ivr_opt' ) ? cb_ivr_opt( 'email' ) : '';
	$url = cbs_url( '#c/' . rawurlencode( $peer ) );
	cbm_push_notify( 'texts', $who, wp_html_excerpt( $txt, 300, '…' ), '/#c/' . rawurlencode( $peer ), 's' . $peer );
	if ( cbm_priv( $peer ) ) $txt = '(A private conversation: open the app to read it.)';
	if ( $to ) wp_mail( $to, sanitize_text_field( "Text message from $who" ), ( "New text message to the Chabad number, " . cbl( 'pnum' ) . ".\n\nFrom: " ) . ( $n ? "$n, " : ( $may ? "Possibly $may, " : '' ) ) . "$num\nTime: " . get_date_from_gmt( $at, 'l, F j, g:i A' ) . "\n\n$txt\n" . ( $media ? "\nPictures or files: " . count( $media ) . " (open the conversation to see them)\n" : '' ) . "\nOpen the conversation in Chabad Line:\n$url\n\nReplying to this email does not reach the person who texted." );
	do_action( 'cbm_sms_in', $peer, $body, $at ); // automatic answers, minyan (line-more.php)
	return true;
}

/** A post from Twilio: the right key in the address and the right account number. */
function cbm_sms_signed( $req ) {
	$sid = (string) ( cbm_sms_cred()['TWILIO_ACCOUNT_SID'] ?? '' );
	return $sid && hash_equals( cbm_sms_key(), (string) $req['key'] ) && hash_equals( $sid, (string) ( $req->get_body_params()['AccountSid'] ?? '' ) ) && ( ! function_exists( 'cb_ivr_signed' ) || cb_ivr_signed( $req ) );
}

add_action( 'rest_api_init', function () {
	$r = function ( $path, $m, $cb, $perm = 'cbm_can' ) { register_rest_route( 'cbmail/v1', '/sms' . $path, array( 'methods' => $m, 'callback' => $cb, 'permission_callback' => $perm ) ); };
	$r( '/in/(?P<key>[a-f0-9]{32})', 'POST', 'cbm_sms_r_in', 'cbm_sms_signed' );
	$r( '/status/(?P<key>[a-f0-9]{32})', 'POST', 'cbm_sms_r_status', 'cbm_sms_signed' );
	$r( '', 'GET', 'cbs_r_list', 'cbs_can' ); // cbs_...: team.php, also for helpers
	$r( '/thread', 'GET', 'cbs_r_thread', 'cbs_can' );
	$r( '/send', 'POST', 'cbm_sms_r_send', 'cbs_can' );
	$r( '/mark', 'POST', 'cbm_sms_r_mark', 'cbs_can' );
	$r( '/pic/(?P<tok>[a-f0-9]{40})', 'GET', 'cbm_sms_r_pic', '__return_true' ); // Twilio collects an outgoing picture here
	$r( '/people', 'GET', 'cbm_sms_r_people', 'cbs_can' );
	$r( '/name', 'POST', 'cbm_sms_r_name' );
	$r( '/callerid', 'POST', 'cbm_sms_r_callerid' );
	$r( '/media', 'GET', 'cbm_sms_r_media', 'cbs_can' );
} );

/** Read one text from Twilio's own record and save it. */
function cbm_sms_fetch( $m, $tell = true ) {
	$media = array();
	if ( (int) ( $m['num_media'] ?? 0 ) ) { $l = cbm_sms_api( 'GET', '/Messages/' . $m['sid'] . '/Media.json' ); if ( ! is_wp_error( $l ) ) foreach ( (array) ( $l['media_list'] ?? array() ) as $x ) $media[] = array( 'id' => $x['sid'], 'type' => $x['content_type'] ); }
	return cbm_sms_take( $m['sid'], (string) $m['from'], (string) $m['body'], $media, gmdate( 'Y-m-d H:i:s', strtotime( $m['date_created'] ) ), $tell );
}
function cbm_sms_r_in( WP_REST_Request $req ) {
	$sid = (string) ( $req->get_body_params()['MessageSid'] ?? '' );
	if ( preg_match( '/^(SM|MM)[0-9a-f]{32}$/', $sid ) ) { $m = cbm_sms_api( 'GET', "/Messages/$sid.json", null, 8 ); if ( ! is_wp_error( $m ) && 'inbound' === ( $m['direction'] ?? '' ) ) cbm_sms_fetch( $m ); } // when Twilio cannot be read now, the 5-minute check picks it up
	header( 'Content-Type: text/xml; charset=utf-8' ); echo '<?xml version="1.0" encoding="UTF-8"?><Response/>'; exit;
}
function cbm_sms_r_status( WP_REST_Request $req ) {
	global $wpdb; $p = $req->get_body_params(); $rank = array( 'queued' => 1, 'accepted' => 1, 'sending' => 2, 'sent' => 3, 'delivered' => 4, 'undelivered' => 4, 'failed' => 4, 'read' => 5 );
	$s = (string) ( $p['MessageStatus'] ?? '' ); $sid = (string) ( $p['MessageSid'] ?? '' ); $now = $wpdb->get_var( $wpdb->prepare( 'SELECT status FROM ' . cbm_sms_table() . ' WHERE sid = %s', $sid ) );
	if ( null !== $now && isset( $rank[ $s ] ) && $rank[ $s ] >= ( $rank[ $now ] ?? 0 ) ) $wpdb->update( cbm_sms_table(), array( 'status' => $s, 'error' => (int) ( $p['ErrorCode'] ?? 0 ) ), array( 'sid' => $sid ) ); // they can arrive out of order
	return array( 'ok' => true );
}

function cbm_sms_unread() { global $wpdb; return '1' === get_option( 'cbm_sms_db' ) ? (int) $wpdb->get_var( 'SELECT COUNT(DISTINCT peer) FROM ' . cbm_sms_table() . " WHERE dir = 'in' AND is_read = 0" ) : 0; }
function cbm_sms_row( $x ) {
	return ( 'in' === $x['dir'] && isset( $x['is_read'] ) && ! $x['is_read'] ? array( 'nw' => 1 ) : array() ) + ( ! empty( $x['auto'] ) ? array( 'auto' => 1 ) : array() ) + array( 'id' => (int) $x['id'], 'dir' => 'grp' === $x['dir'] ? 'out' : $x['dir'], 'body' => $x['body'], 'media' => (array) json_decode( $x['media'], true ), 'status' => $x['status'], 'sec' => in_array( $x['dir'], array( 'cal', 'cin' ), true ) ? (int) $x['error'] : 0, 'why' => in_array( $x['status'], array( 'failed', 'undelivered' ), true ) ? ( cbm_sms_why( (int) $x['error'] ) ?: 'Not delivered.' ) : '', 'at' => str_replace( ' ', 'T', $x['created_at'] ) . 'Z' ) + ( '' !== ( $x['subj'] ?? '' ) ? array( 'subj' => $x['subj'] ) : array() ) + ( 'grp' === $x['dir'] ? array( 'grp' => cbm_grp_all()[ $x['who'] ]['name'] ?? 'a group' ) : array() ) + ( 'grp' !== $x['dir'] && ! empty( $x['who'] ) || in_array( $x['dir'], array( 'cmt', 'asg' ), true ) ? array( 'by' => cbs_name( (string) $x['who'] ), 'mine' => (string) $x['who'] === cbs_who() ) : array() );
}
function cbm_sms_ready() { global $wpdb; return (bool) $wpdb->get_var( 'SELECT id FROM ' . cbm_sms_table() . " WHERE dir IN ('out','tou','del') AND status IN ('delivered', 'read') LIMIT 1" ); } // replies reach people (the number is registered)
function cbm_sms_r_list( WP_REST_Request $req ) {
	if ( $req['count'] ) return array( 'unread' => cbm_sms_unread() );
	global $wpdb; $t = cbm_sms_table(); if ( ! $req['boot'] ) { cbm_call_settle(); cbm_rec_settle(); } // boot: with the page itself, never waits for Twilio
	$rows = $wpdb->get_results( "SELECT s.*, x.un FROM $t s JOIN (SELECT MAX(id) id, SUM(dir = 'in' AND is_read = 0) un FROM $t WHERE dir IN ('in', 'out') GROUP BY peer) x ON x.id = s.id ORDER BY s.created_at DESC, s.id DESC LIMIT 300", ARRAY_A );
	$n = cbm_sms_names( array_column( $rows, 'peer' ) ); $g = cbm_sms_guesses(); $k = cbm_sms_marks(); $o = array(); $z = cbs_me() ? array() : cbm_home_snz();
	foreach ( $rows as $x ) if ( ! cbm_line_blocked( $x['peer'] ) ) $o[] = array( 'peer' => $x['peer'], 'name' => $n[ $x['peer'] ] ?? '', 'maybe' => $g[ $x['peer'] ]['n'] ?? '', 'num' => cbm_sms_pretty( $x['peer'] ), 'unread' => (int) $x['un'], 'pin' => ! empty( $k[ $x['peer'] ]['pin'] ), 'arch' => ! empty( $k[ $x['peer'] ]['arch'] ), 'last' => cbm_sms_row( $x ) ) + ( isset( $z[ $x['peer'] ] ) && strtotime( $x['created_at'] . ' UTC' ) <= $z[ $x['peer'] ][1] ? array( 'snz' => gmdate( 'Y-m-d\TH:i:s\Z', $z[ $x['peer'] ][0] ) ) : array() );
	return array( 'items' => $o, 'unread' => cbm_sms_unread(), 'vm' => cbm_ph_new(), 'vmn' => cbm_ph_fresh(), 'ready' => cbm_sms_ready(), 'pause' => cbm_pause_until(), 'pauses' => cbm_pauses() ? cbm_pause_list() : array(), 'live' => cbm_rec_live_app() );
}
function cbm_sms_r_thread( WP_REST_Request $req ) {
	global $wpdb; $p = (string) $req['peer']; $t = cbm_sms_table();
	$rows = array_reverse( $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $t WHERE peer = %s AND dir NOT IN ('tin','tou','tgr','del','rmd','rmx') ORDER BY created_at DESC, id DESC LIMIT 300", $p ), ARRAY_A ) );
	if ( $req['seen'] && $rows ) $wpdb->query( $wpdb->prepare( "UPDATE $t SET is_read = 1 WHERE dir = 'in' AND peer = %s AND is_read = 0 AND id <= %d", $p, max( array_column( $rows, 'id' ) ) ) );
	return array( 'peer' => $p, 'priv' => cbm_priv( $p ) ? 1 : 0, 'near' => cbm_near( $p ), 'brief' => $req['brief'] ? cbm_line_brief( $p ) : '', 'blocked' => 'private' !== $p && cbm_line_blocked( $p ), 'name' => $n = cbm_sms_names( array( $p ) )[ $p ] ?? '', 'maybe' => cbm_sms_maybe( $p ), 'asked' => ! empty( cbm_sms_guesses()[ $p ]['ok'] ), 'shared' => $n ? array() : array_values( cbm_sms_holders( $p ) ), 'num' => cbm_sms_pretty( $p ), 'items' => array_map( 'cbm_sms_row', $rows ), 'unread' => cbm_sms_unread() );
}
/** Pinned and archived conversations: {number: {pin, arch}}. A new text brings an archived conversation back to the list. */
function cbm_sms_marks() { return (array) get_option( 'cbm_sms_marks', array() ); }
function cbm_sms_mark( $peer, $k, $on ) {
	$m = cbm_sms_marks(); if ( (bool) ( $m[ $peer ][ $k ] ?? 0 ) === (bool) $on ) return;
	if ( $on ) $m[ $peer ][ $k ] = 1; else unset( $m[ $peer ][ $k ] );
	if ( empty( $m[ $peer ] ) ) unset( $m[ $peer ] );
	update_option( 'cbm_sms_marks', $m, false );
}
/** peers = numbers with commas, or "all" (only for read); do = pin, unpin, archive, unarchive, read, unread */
function cbm_sms_r_mark( WP_REST_Request $req ) {
	global $wpdb; $t = cbm_sms_table(); $do = (string) $req['do'];
	if ( 'all' === $req['peers'] && 'read' === $do ) { $wpdb->query( "UPDATE $t SET is_read = 1 WHERE dir = 'in' AND is_read = 0" ); return array( 'unread' => cbm_sms_unread() ); }
	foreach ( array_slice( array_filter( explode( ',', (string) $req['peers'] ) ), 0, 300 ) as $p ) {
		if ( ! $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $t WHERE peer = %s LIMIT 1", $p ) ) ) continue;
		if ( 'pin' === $do || 'unpin' === $do ) cbm_sms_mark( $p, 'pin', 'pin' === $do );
		if ( 'archive' === $do || 'unarchive' === $do ) cbm_sms_mark( $p, 'arch', 'archive' === $do );
		if ( 'read' === $do ) $wpdb->update( $t, array( 'is_read' => 1 ), array( 'peer' => $p, 'dir' => 'in' ) );
		if ( 'unread' === $do && $id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT MAX(id) FROM $t WHERE peer = %s AND dir = 'in'", $p ) ) ) $wpdb->update( $t, array( 'is_read' => 0 ), array( 'id' => $id ) );
	}
	return array( 'unread' => cbs_unread() );
}
/* ---------- pictures we send ----------
 * Kept outside the web root (cbm-sms-media/<40 random letters>). Twilio collects one through /sms/pic/<name>, which answers only in
 * the first 30 minutes; afterwards the picture is seen only inside the app, signed in (/sms/media). */
function cbm_sms_pic_dir() { return CBL_DATA . '/cbm-sms-media'; }
/** Check and keep the uploaded pictures: [{id: "local:...", type}] */
function cbm_sms_pics_in( $files ) {
	$bad = function ( $m ) { return new WP_Error( 'cbm', $m, array( 'status' => 400 ) ); };
	$p = $files['pic'] ?? null; $o = array(); $sum = 0; if ( ! $p || ! is_array( $p['tmp_name'] ?? null ) ) return $o;
	if ( count( $p['tmp_name'] ) > 5 ) return $bad( 'At most 5 pictures in one text.' );
	foreach ( $p['tmp_name'] as $i => $tmp ) if ( UPLOAD_ERR_OK === (int) $p['error'][ $i ] && preg_match( '#^(audio|video)/#', (string) ( $p['type'][ $i ] ?? '' ) ) ) { // a sound or a video goes alone (home.php)
		if ( count( $p['tmp_name'] ) > 1 ) return $bad( 'Send a video or a voice message by itself, without pictures.' ); if ( ! is_uploaded_file( $tmp ) ) return $bad( 'This file could not be used.' );
		$x = cbm_av_in( $tmp, (string) $p['type'][ $i ] ); if ( is_wp_error( $x ) ) return $x; set_transient( 'cbm_av_' . basename( $x[0] ), $x[1], 2 * HOUR_IN_SECONDS ); return array( array( 'id' => 'local:' . basename( $x[0] ), 'type' => $x[1] ) );
	}
	foreach ( $p['tmp_name'] as $i => $tmp ) {
		$i2 = UPLOAD_ERR_OK === (int) $p['error'][ $i ] && is_uploaded_file( $tmp ) ? @getimagesize( $tmp ) : false;
		if ( ! $i2 || ! in_array( $i2['mime'], array( 'image/jpeg', 'image/png', 'image/gif' ), true ) ) return $bad( in_array( (int) $p['error'][ $i ], array( UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE ), true ) ? 'This file is too big for the server.' : 'This picture could not be used. Please choose another.' );
		$sum += filesize( $tmp ); if ( $sum > 4500000 ) return $bad( 'The pictures are too big for a text.' );
		$o[] = array( 'tmp' => $tmp, 'type' => $i2['mime'] );
	}
	$d = cbm_sms_pic_dir(); if ( ! is_dir( $d ) && ! mkdir( $d, 0700 ) ) return $bad( 'The picture could not be saved.' );
	foreach ( $o as $i => $x ) {
		$n = bin2hex( random_bytes( 20 ) ); if ( ! move_uploaded_file( $x['tmp'], "$d/$n" ) ) return $bad( 'The picture could not be saved.' );
		chmod( "$d/$n", 0600 ); $o[ $i ] = array( 'id' => "local:$n", 'type' => $x['type'] );
	}
	return $o;
}
function cbm_sms_pic_file( $tok ) { $f = cbm_sms_pic_dir() . '/' . $tok; return preg_match( '/^[a-f0-9]{40}$/', $tok ) && is_file( $f ) ? $f : ''; }
function cbm_sms_r_pic( WP_REST_Request $req ) {
	$f = cbm_sms_pic_file( (string) $req['tok'] ); $i = $f && time() - filemtime( $f ) < 1800 ? cbm_av_type( $f ) : '';
	if ( ! $i ) return new WP_Error( 'cbm', 'Not found', array( 'status' => 404 ) );
	nocache_headers(); header( 'Content-Type: ' . $i ); header( 'Content-Length: ' . filesize( $f ) ); header( 'X-Content-Type-Options: nosniff' ); header( 'X-Robots-Tag: noindex' ); readfile( $f ); exit;
}
function cbm_sms_r_send( WP_REST_Request $req ) {
	global $wpdb;
	$to = cbm_sms_e164( $req['to'] ); $body = trim( (string) $req['body'] );
	if ( ! $to ) return new WP_Error( 'cbm', 'That does not look like a phone number.', array( 'status' => 400 ) );
	$has = ! empty( $req->get_file_params()['pic'] );
	if ( ( '' === $body && ! $has ) || mb_strlen( $body ) > 1500 ) return new WP_Error( 'cbm', '' === $body ? 'Write a message first.' : 'That is too long for one text (1,500 letters at most).', array( 'status' => 400 ) );
	$from = cbm_sms_e164( cbm_sms_cred()['TWILIO_PHONE_NUMBER'] ?? '' );
	if ( $to === $from ) return new WP_Error( 'cbm', 'This is our own number.', array( 'status' => 400 ) );
	if ( cbm_line_blocked( $to ) ) return new WP_Error( 'cbm', 'You blocked this number. Unblock it first.', array( 'status' => 400 ) );
	$pics = cbm_sms_pics_in( $req->get_file_params() ); if ( is_wp_error( $pics ) ) return $pics;
	$post = http_build_query( array_filter( array( 'To' => $to, 'From' => $from, 'Body' => $body, 'StatusCallback' => cbm_sms_hook( 'status' ) ), 'strlen' ) );
	foreach ( $pics as $x ) $post .= '&MediaUrl=' . rawurlencode( ( cbl( 'api' ) . 'cbmail/v1/sms/pic/' ) . substr( $x['id'], 6 ) ); // the name repeats, once for every picture
	$d = cbm_sms_api( 'POST', '/Messages.json', $post );
	if ( is_wp_error( $d ) ) { foreach ( $pics as $x ) @unlink( cbm_sms_pic_file( substr( $x['id'], 6 ) ) ); return $d; }
	$wpdb->query( $wpdb->prepare( 'INSERT IGNORE INTO ' . cbm_sms_table() . " (sid, dir, peer, body, media, status, error, is_read, created_at) VALUES (%s, 'out', %s, %s, %s, %s, %d, 1, %s)", $d['sid'], $to, $body, wp_json_encode( $pics ), $d['status'], (int) ( $d['error_code'] ?? 0 ), current_time( 'mysql', true ) ) );
	if ( cbs_who() ) { $wpdb->update( cbm_sms_table(), array( 'who' => cbs_who() ), array( 'sid' => $d['sid'] ) ); $wpdb->update( cbm_sms_table(), array( 'is_read' => 1 ), array( 'peer' => $to, 'dir' => 'in' ) ); } // a helper answered
	return array( 'ok' => true, 'peer' => $to );
}
/** "Caller ID 1¢": one paid lookup, only for a number that has texted us and is not in the contacts. */
function cbm_sms_r_callerid( WP_REST_Request $req ) {
	global $wpdb; $p = cbm_sms_e164( $req['peer'] );
	if ( ! preg_match( '/^\+1[2-9]\d{9}$/', $p ) || ! $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . cbm_sms_table() . ' WHERE peer = %s LIMIT 1', $p ) ) ) return new WP_Error( 'cbm', 'This number cannot be looked up.', array( 'status' => 400 ) );
	$n = cbm_sms_guess( $p, true );
	if ( empty( cbm_sms_guesses()[ $p ]['ok'] ) ) return new WP_Error( 'cbm', 'Twilio could not look this number up now. Please try again later.', array( 'status' => 502 ) );
	return array( 'maybe' => $n );
}
/** "Save name": put a number in the contacts (CiviCRM). The same name already there: ask first (cid = that contact, new = 1 for another person). */
function cbm_sms_r_name( WP_REST_Request $req ) {
	$bad = function ( $m, $s = 400 ) { return new WP_Error( 'cbm', $m, array( 'status' => $s ) ); };
	$p = cbm_sms_e164( $req['peer'] ); $f = mb_substr( sanitize_text_field( (string) $req['first'] ), 0, 64 ); $l = mb_substr( sanitize_text_field( (string) $req['last'] ), 0, 64 ); $cid = (int) $req['cid'];
	if ( ! $p ) return $bad( 'That does not look like a phone number.' );
	if ( '' === $f . $l ) return $bad( 'Write a name first.' );
	if ( ! cbm_civi() ) return $bad( 'The contacts could not be opened. Please try again.', 502 );
	try {
		if ( $h = cbm_sms_holders( $p ) ) return $bad( 'This number is already in your contacts: ' . implode( ', ', $h ) . '.', 409 );
		if ( ! $cid && ! $req['new'] ) {
			$q = \Civi\Api4\Contact::get( false )->addSelect( 'display_name', 'email_primary.email', 'phone_primary.phone' )->addWhere( 'is_deleted', '=', false )->addWhere( 'contact_type', '=', 'Individual' )->addWhere( 'first_name', '=', $f )->addWhere( 'last_name', '=', $l )->setLimit( 5 )->execute();
			$m = array(); foreach ( $q as $x ) $m[] = array( 'id' => (int) $x['id'], 'name' => html_entity_decode( (string) $x['display_name'], ENT_QUOTES, 'UTF-8' ), 'more' => (string) ( ( $x['email_primary.email'] ?? '' ) ?: ( $x['phone_primary.phone'] ?? '' ) ) );
			if ( $m ) return array( 'match' => $m );
		}
		if ( $cid ) { if ( ! \Civi\Api4\Contact::get( false )->addWhere( 'id', '=', $cid )->addWhere( 'is_deleted', '=', false )->selectRowCount()->execute()->count() ) return $bad( 'That contact was not found.', 404 ); }
		else $cid = (int) \Civi\Api4\Contact::create( false )->addValue( 'contact_type', 'Individual' )->addValue( 'first_name', $f )->addValue( 'last_name', $l )->addValue( 'source', 'Chabad Line' )->execute()->first()['id'];
		$first = ! \Civi\Api4\Phone::get( false )->addWhere( 'contact_id', '=', $cid )->selectRowCount()->execute()->count();
		\Civi\Api4\Phone::create( false )->addValue( 'contact_id', $cid )->addValue( 'phone', preg_match( '/^\+1(\d{3})(\d{3})(\d{4})$/', $p, $x ) ? "$x[1]-$x[2]-$x[3]" : $p )->addValue( 'phone_type_id:name', 'Mobile' )->addValue( 'is_primary', $first )->execute();
	} catch ( Throwable $e ) { return $bad( 'The name could not be saved: ' . $e->getMessage(), 502 ); }
	wp_cache_delete( $p, 'cbm_smsn' );
	return array( 'ok' => true, 'name' => cbm_sms_names( array( $p ) )[ $p ] ?? '' );
}
/** People with a phone number, for "Start chat". */
function cbm_sms_r_people( WP_REST_Request $req ) {
	$q = trim( (string) $req['q'] ); $o = array(); if ( mb_strlen( $q ) < 2 ) return $o;
	$bk = cbm_sms_book_find( $q ); if ( ! cbm_civi() ) return $bk;
	$d = preg_replace( '/\D/', '', $q ); $cl = array( 'OR', array( 'contact_id.display_name', 'LIKE', "%$q%" ) ); if ( strlen( $d ) > 2 ) $cl[] = array( 'phone_numeric', 'LIKE', "%$d%" );
	try { $rows = \Civi\Api4\Phone::get( false )->addSelect( 'phone', 'contact_id.display_name' )->addWhere( 'contact_id.is_deleted', '=', false )->addWhere( 'contact_id.is_deceased', '=', false )->addClause( ...$cl )->addOrderBy( 'contact_id.display_name' )->setLimit( 30 )->execute(); } catch ( Throwable $e ) { return $bk; }
	foreach ( $rows as $x ) if ( $p = cbm_sms_e164( $x['phone'] ) ) $o[ $p . $x['contact_id.display_name'] ] = array( 'peer' => $p, 'num' => cbm_sms_pretty( $p ), 'name' => html_entity_decode( (string) $x['contact_id.display_name'], ENT_QUOTES, 'UTF-8' ) );
	$have = array_column( $o, 'peer' ); foreach ( $bk as $x ) if ( ! in_array( $x['peer'], $have, true ) ) $o[] = $x;
	usort( $o, function ( $a, $b ) { return strcasecmp( $a['name'], $b['name'] ); } );
	return array_slice( $o, 0, 12 );
}
/** A picture from an incoming text (Twilio keeps it behind our login). */
function cbm_sms_r_media( WP_REST_Request $req ) {
	global $wpdb; $x = $wpdb->get_row( $wpdb->prepare( 'SELECT sid, media FROM ' . cbm_sms_table() . ' WHERE id = %d', (int) $req['id'] ), ARRAY_A );
	$m = $x ? ( json_decode( $x['media'], true )[ (int) $req['n'] ] ?? null ) : null; if ( ! $m ) return new WP_Error( 'cbm', 'Not found', array( 'status' => 404 ) );
	if ( 0 === strpos( $m['id'], 'local:' ) ) {
		$f = cbm_sms_pic_file( substr( $m['id'], 6 ) ); if ( ! $f ) return new WP_Error( 'cbm', 'Not found', array( 'status' => 404 ) );
		nocache_headers(); header( 'Content-Type: ' . $m['type'] ); header( 'X-Content-Type-Options: nosniff' ); readfile( $f ); exit;
	}
	$c = cbm_sms_cred();
	$r = wp_remote_get( 'https://api.twilio.com/2010-04-01/Accounts/' . $c['TWILIO_ACCOUNT_SID'] . '/Messages/' . $x['sid'] . '/Media/' . $m['id'], array( 'timeout' => 20, 'headers' => array( 'Authorization' => 'Basic ' . base64_encode( $c['TWILIO_API_KEY_SID'] . ':' . $c['TWILIO_API_KEY_SECRET'] ) ) ) );
	if ( is_wp_error( $r ) || 200 !== (int) wp_remote_retrieve_response_code( $r ) ) return new WP_Error( 'cbm', 'The picture could not be loaded.', array( 'status' => 502 ) );
	$ok = preg_match( '#^(image/(jpeg|png|gif|webp)|video/(mp4|3gpp)|audio/[\w.+-]+)$#', $m['type'] );
	nocache_headers(); header( 'Content-Type: ' . ( $ok ? $m['type'] : 'application/octet-stream' ) ); header( 'X-Content-Type-Options: nosniff' ); if ( ! $ok ) header( 'Content-Disposition: attachment' );
	echo wp_remote_retrieve_body( $r ); exit; // phpcs:ignore
}

/** Every 5 minutes: anything Twilio has that we do not. The first run only fills the list. */
add_action( 'cbm_sched_tick', 'cbm_sms_sync', 35 );
function cbm_sms_sync() {
	$num = cbm_sms_e164( cbm_sms_cred()['TWILIO_PHONE_NUMBER'] ?? '' ); if ( ! $num ) return 0;
	$d = cbm_sms_api( 'GET', '/Messages.json?PageSize=50&To=' . rawurlencode( $num ) ); if ( is_wp_error( $d ) ) return 0;
	$tell = (bool) get_option( 'cbm_sms_init' ); $n = 0; global $wpdb;
	foreach ( array_reverse( (array) ( $d['messages'] ?? array() ) ) as $m ) {
		if ( 'inbound' !== $m['direction'] || $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . cbm_sms_table() . ' WHERE sid = %s', $m['sid'] ) ) ) continue;
		$at = strtotime( $m['date_created'] ); if ( $tell && time() - $at < 60 ) continue; // it is on its way to us
		if ( cbm_sms_fetch( $m, $tell ) ) $n++;
	}
	update_option( 'cbm_sms_init', 1, false );
	return $n;
}
