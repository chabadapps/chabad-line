<?php
/**
 * Chabad Line: the people side. One list of follow-ups for everything that must not be forgotten, whom we have not spoken to, a goal, numbers about relationships,
 * words that fill themselves in, private conversations, who else is looking, search in everything, and what happened (calls and changes).
 * Table cbm_follow: kind = a key of cbm_fu_kinds(); st open | done; due (UTC) or null; every = days until the next one (0 = once); priv 1 = title and note never leave this page (no team, no AI, no notification text, no CRM).
 * Table cbm_happen: k 'call' (ref = the call) or 'set' (ref = the number or ''); kept 90 days. Options: cbm_priv {number: 1}.
 * Only the owner sees follow-ups. Nothing here sends a text.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

function cbm_fu_t() { global $wpdb; return $wpdb->prefix . 'cbm_follow'; }
function cbm_happen_t() { global $wpdb; return $wpdb->prefix . 'cbm_happen'; }
function cbm_fu_make() {
	global $wpdb; $c = method_exists( $wpdb, 'get_charset_collate' ) ? $wpdb->get_charset_collate() : 'DEFAULT CHARSET=utf8mb4';
	$wpdb->query( 'CREATE TABLE IF NOT EXISTS ' . cbm_fu_t() . " (id bigint unsigned NOT NULL AUTO_INCREMENT PRIMARY KEY, peer varchar(20) NOT NULL DEFAULT '', name varchar(190) NOT NULL DEFAULT '', kind varchar(12) NOT NULL DEFAULT 'other', title varchar(190) NOT NULL DEFAULT '', note text NOT NULL, st varchar(6) NOT NULL DEFAULT 'open', due datetime DEFAULT NULL, every smallint NOT NULL DEFAULT 0, priv tinyint NOT NULL DEFAULT 0, src varchar(8) NOT NULL DEFAULT '', told tinyint NOT NULL DEFAULT 0, at datetime NOT NULL, done datetime DEFAULT NULL, KEY st (st, due), KEY peer (peer)) $c" );
	$wpdb->query( 'CREATE TABLE IF NOT EXISTS ' . cbm_happen_t() . " (id bigint unsigned NOT NULL AUTO_INCREMENT PRIMARY KEY, at datetime NOT NULL, k varchar(6) NOT NULL, ref varchar(40) NOT NULL DEFAULT '', who varchar(40) NOT NULL DEFAULT '', what varchar(255) NOT NULL DEFAULT '', KEY ref (ref), KEY at (at)) $c" );
	return $wpdb->get_var( "SHOW TABLES LIKE '" . cbm_fu_t() . "'" ) && $wpdb->get_var( "SHOW TABLES LIKE '" . cbm_happen_t() . "'" );
}
add_action( 'init', function () { if ( '1' !== get_option( 'cbm_fu_db' ) && '1' === get_option( 'cbm_sms_db' ) && cbm_fu_make() ) { update_option( 'cbm_fu_db', '1', true ); add_option( 'cbm_log_from', gmdate( 'Y-m-d\TH:i:s\Z' ), '', true ); } }, 6 );

/* ---------- follow-ups ---------- */
function cbm_fu_kinds() { return array( 'call' => 'Call back', 'mezuzah' => 'Mezuzah', 'tefillin' => 'Tefillin', 'candles' => 'Shabbat candles', 'name' => 'Jewish name', 'study' => 'Torah study', 'kitchen' => 'Kosher kitchen', 'life' => 'Life cycle event', 'visit' => 'Visit', 'order' => 'Order or reservation', 'hello' => 'Welcome', 'touch' => 'Stay in touch', 'other' => 'Something else' ); }
function cbm_fu_when( $s ) { return $s ? str_replace( ' ', 'T', $s ) . 'Z' : null; }
/** $a: peer, name, kind, title, note, due (seconds), every, priv, src. The same open request of one person is not written twice: it gets the new words. Returns the id. */
function cbm_fu_add( $a ) {
	global $wpdb; $t = cbm_fu_t(); $a += array( 'peer' => '', 'name' => '', 'kind' => 'other', 'title' => '', 'note' => '', 'due' => 0, 'every' => 0, 'priv' => 0, 'src' => '' ); if ( ! isset( cbm_fu_kinds()[ $a['kind'] ] ) ) $a['kind'] = 'other';
	$v = array( 'peer' => (string) $a['peer'], 'name' => mb_substr( (string) $a['name'], 0, 190 ), 'kind' => $a['kind'], 'title' => mb_substr( (string) $a['title'], 0, 190 ), 'note' => mb_substr( (string) $a['note'], 0, 4000 ), 'due' => $a['due'] ? gmdate( 'Y-m-d H:i:s', $a['due'] ) : null, 'every' => (int) $a['every'], 'priv' => $a['priv'] ? 1 : 0, 'src' => $a['src'] );
	if ( '' !== $a['src'] && '' !== $v['peer'] ) { $x = $wpdb->get_row( $wpdb->prepare( "SELECT id, note, title FROM $t WHERE peer = %s AND kind = %s AND src = %s AND st = 'open' ORDER BY id DESC LIMIT 1", $v['peer'], $v['kind'], $v['src'] ), ARRAY_A );
		if ( $x ) { $wpdb->update( $t, array( 'title' => $v['title'] ?: $x['title'], 'note' => $v['note'] ?: $x['note'], 'at' => gmdate( 'Y-m-d H:i:s' ) ), array( 'id' => $x['id'] ) ); return (int) $x['id']; } }
	return $wpdb->insert( $t, $v + array( 'st' => 'open', 'at' => gmdate( 'Y-m-d H:i:s' ) ) ) ? (int) $wpdb->insert_id : 0;
}
/** Somebody asked for something, by phone, by text or on the website: on the list, and a notification. */
function cbm_fu_ask( $a ) { $id = cbm_fu_add( $a ); if ( $id ) cbm_push_notify( 'texts', ( $a['name'] ?? '' ) ?: ( ! empty( $a['peer'] ) ? cbm_ph_name( $a['peer'] ) : 'A new request' ), ( $a['title'] ?? '' ) ?: cbm_fu_kinds()[ $a['kind'] ], '/#follow', 'fu' . $id ); return $id; }
function cbm_fu_out( $l ) {
	$n = cbm_sms_names( array_values( array_filter( array_column( $l, 'peer' ) ) ) ); $k = cbm_fu_kinds();
	return array_map( function ( $x ) use ( $n, $k ) { return array( 'id' => (int) $x['id'], 'peer' => $x['peer'], 'name' => ( $n[ $x['peer'] ] ?? '' ) ?: $x['name'], 'num' => $x['peer'] ? cbm_sms_pretty( $x['peer'] ) : '', 'kind' => $x['kind'], 'k' => $k[ $x['kind'] ] ?? $k['other'], 'title' => $x['title'], 'note' => $x['note'], 'st' => $x['st'], 'due' => cbm_fu_when( $x['due'] ), 'now' => ! $x['due'] || strtotime( $x['due'] . ' UTC' ) <= time(), 'every' => (int) $x['every'], 'priv' => (int) $x['priv'], 'src' => $x['src'], 'at' => cbm_fu_when( $x['at'] ), 'done' => cbm_fu_when( $x['done'] ) ); }, $l );
}
function cbm_fu_list( $w = "st = 'open'", $order = 'due IS NOT NULL, due, id DESC', $lim = 300 ) { global $wpdb; return '1' === get_option( 'cbm_fu_db' ) ? cbm_fu_out( $wpdb->get_results( 'SELECT * FROM ' . cbm_fu_t() . " WHERE $w ORDER BY $order LIMIT " . (int) $lim, ARRAY_A ) ) : array(); }
/** Home: what is due or has no day, then how many are planned. */
function cbm_fu_home() { $a = cbm_fu_list(); $n = array_values( array_filter( $a, function ( $x ) { return $x['now']; } ) ); return array( 'now' => array_slice( $n, 0, 50 ), 'later' => count( $a ) - count( $n ) ); }
function cbm_fu_r( WP_REST_Request $q ) {
	global $wpdb; $t = cbm_fu_t(); $do = (string) $q['do']; $id = (int) $q['id'];
	if ( 'GET' === $q->get_method() ) { $p = (string) $q['peer']; return array( 'kinds' => cbm_fu_kinds(), 'open' => cbm_fu_list( "st = 'open'" . ( $p ? $wpdb->prepare( ' AND peer = %s', $p ) : '' ) ), 'done' => cbm_fu_list( "st = 'done'" . ( $p ? $wpdb->prepare( ' AND peer = %s', $p ) : '' ), 'done DESC', 40 ) ); }
	if ( in_array( $do, array( 'add', 'edit' ), true ) ) {
		$p = '' !== trim( (string) $q['peer'] ) ? cbm_sms_e164( $q['peer'] ) : ''; if ( '' !== trim( (string) $q['peer'] ) && ! $p ) return cbm_line_bad( 'That does not look like a phone number.' ); $kind = (string) $q['kind']; if ( ! isset( cbm_fu_kinds()[ $kind ] ) ) return cbm_line_bad( 'Please choose what it is about.' );
		$title = mb_substr( trim( sanitize_text_field( (string) $q['title'] ) ), 0, 190 ); $note = trim( sanitize_textarea_field( (string) $q['note'] ) ); if ( mb_strlen( $note ) > 4000 ) return cbm_line_bad( 'That note is too long.' ); $due = (int) $q['due']; $ev = (int) $q['every']; if ( $ev < 0 || $ev > 366 ) return cbm_line_bad( 'Please choose how often.' ); if ( $ev && ! $due ) $due = time() + $ev * DAY_IN_SECONDS;
		if ( $due && ( $due < time() - DAY_IN_SECONDS || $due > time() + 3 * YEAR_IN_SECONDS ) && ! $id ) return cbm_line_bad( 'Please choose a day that is still to come.' ); if ( $due && cb_ivr_quiet( ( new DateTimeImmutable( "@$due" ) )->setTimezone( cbm_line_now()->getTimezone() ) ) ) { if ( $ev && ! (int) $q['due'] ) $due = cbm_fu_free( $due ); else return cbm_line_bad( 'That is on Shabbat or Yom Tov. Please choose another time.' ); }
		$a = array( 'peer' => $p, 'name' => mb_substr( trim( sanitize_text_field( (string) $q['name'] ) ), 0, 190 ), 'kind' => $kind, 'title' => $title, 'note' => $note, 'due' => $due, 'every' => $ev, 'priv' => '1' === (string) $q['priv'] ); if ( '' === $p && '' === $a['name'] && '' === $title ) return cbm_line_bad( 'Say who or what it is about.' );
		if ( 'add' === $do ) { $id = cbm_fu_add( $a ); if ( ! $id ) return cbm_line_bad( 'This could not be saved.', 500 ); }
		else { $a['due'] = $due ? gmdate( 'Y-m-d H:i:s', $due ) : null; $a['priv'] = $a['priv'] ? 1 : 0; $a['told'] = 0; if ( false === $wpdb->update( $t, $a, array( 'id' => $id ) ) ) return cbm_line_bad( 'This could not be saved.', 500 ); }
		return array( 'id' => $id ) + cbm_fu_home();
	}
	$x = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $t WHERE id = %d", $id ), ARRAY_A ); if ( ! $x ) return cbm_line_bad( 'It is already gone.', 404 );
	if ( 'done' === $do ) { if ( 'done' !== $x['st'] ) { $wpdb->update( $t, array( 'st' => 'done', 'done' => gmdate( 'Y-m-d H:i:s' ) ), array( 'id' => $id ) ); if ( $x['every'] ) { $next = cbm_fu_add( array( 'src' => '', 'due' => cbm_fu_free( time() + $x['every'] * DAY_IN_SECONDS ) ) + $x ); return array( 'next' => $next ) + cbm_fu_home(); } } }
	elseif ( 'back' === $do ) { $wpdb->update( $t, array( 'st' => 'open', 'done' => null ), array( 'id' => $id ) ); if ( $n = (int) $q['next'] ) $wpdb->delete( $t, array( 'id' => $n, 'st' => 'open' ) ); }
	elseif ( 'later' === $do ) { $u = (int) $q['due']; if ( $u <= time() || $u > time() + 3 * YEAR_IN_SECONDS ) return cbm_line_bad( 'Please choose a day that is still to come.' ); $wpdb->update( $t, array( 'due' => gmdate( 'Y-m-d H:i:s', cbm_fu_free( $u ) ), 'told' => 0 ), array( 'id' => $id ) ); }
	elseif ( 'del' === $do ) $wpdb->delete( $t, array( 'id' => $id ) ); else return cbm_line_bad( 'This could not be done.' ); return array( 'ok' => 1 ) + cbm_fu_home();
}
/** The same hour on the first day that is not Shabbat or Yom Tov. */
function cbm_fu_free( $u ) { $z = cbm_line_now()->getTimezone(); for ( $i = 0; $i < 5; $i++ ) { $d = ( new DateTimeImmutable( "@$u" ) )->setTimezone( $z ); if ( ! cb_ivr_quiet( $d ) && ! cb_ivr_holy( $d ) ) break; $u += DAY_IN_SECONDS; } return $u; }
add_action( 'cbm_sched_tick', function () {
	if ( '1' !== get_option( 'cbm_fu_db' ) || cb_ivr_quiet() ) return; global $wpdb; $t = cbm_fu_t(); foreach ( cbm_fu_list( "st = 'open' AND told = 0 AND due IS NOT NULL AND due <= UTC_TIMESTAMP()", 'due', 10 ) as $x ) {
		if ( ! $wpdb->update( $t, array( 'told' => 1 ), array( 'id' => $x['id'], 'told' => 0 ) ) ) continue; $n = $x['name'] ?: ( $x['num'] ?: $x['title'] ); cbm_push_notify( 'texts', $x['priv'] ? 'A private follow-up' : "Follow up: $n", $x['priv'] ? 'Open the app to see it.' : ( $x['title'] ?: $x['k'] ), '/#follow', 'fu' . $x['id'] ); }
}, 45 );

/* ---------- personal contact: what counts ----------
 * A text a person wrote to them, or a call where somebody spoke. Not: texts to a group, automatic ones, calls without an answer. */
const CBM_REAL = "( ( dir = 'out' AND auto = 0 AND status NOT IN ('failed','undelivered','canceled') ) OR ( dir = 'cal' AND status = 'done' AND subj NOT IN ('Left voicemail','No answer') ) OR ( dir = 'cin' AND status = 'done' ) )";
function cbm_rel_last() { global $wpdb; $o = array(); foreach ( $wpdb->get_results( 'SELECT peer, MAX(created_at) at, SUBSTRING_INDEX( GROUP_CONCAT( dir ORDER BY created_at DESC ), \',\', 1 ) dir FROM ' . cbm_sms_table() . ' WHERE ' . CBM_REAL . " AND peer <> 'private' GROUP BY peer", ARRAY_A ) as $x ) $o[ $x['peer'] ] = array( strtotime( $x['at'] . ' UTC' ), 'out' === $x['dir'] ? 'You texted' : 'You spoke' ); return $o; }
function cbm_rel_people( $from, $to = '2999-01-01' ) { global $wpdb; return array_map( 'strval', $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT peer FROM ' . cbm_sms_table() . ' WHERE ' . CBM_REAL . " AND peer <> 'private' AND created_at >= %s AND created_at < %s", $from, $to ) ) ); }
/** People we have not been in touch with for so many days: [{peer, name, num, at, how}], those we never spoke to last. */
function cbm_rel_apart( $days, $src = 'all' ) {
	$last = cbm_rel_last(); $dnc = (array) get_option( 'cbm_cl_dnc', array() ); $cut = time() - $days * DAY_IN_SECONDS; $o = array(); $own = array( cbm_call_tail( cb_ivr_opt( 'ring' ) ), cbm_call_tail( cbm_sms_cred()['TWILIO_PHONE_NUMBER'] ?? '' ) ); $l = array();
	foreach ( cbm_cl_people() as $x ) if ( $x['peer'] && ! $x['no'] && cbm_cl_in( $x, $src ) ) $l[ $x['peer'] ] = isset( $l[ $x['peer'] ] ) && $l[ $x['peer'] ] !== $x['name'] && 2 > substr_count( $l[ $x['peer'] ], ' / ' ) ? $l[ $x['peer'] ] . ' / ' . $x['name'] : $x['name'];
	if ( 'book' === $src ) foreach ( cbm_sms_book() as $p => $x ) if ( cbm_call_ok( (string) $p ) ) $l[ $p ] = is_array( $x ) ? (string) reset( $x ) : (string) $x;
	if ( 'all' === $src ) foreach ( array_keys( $last ) as $p ) if ( ! isset( $l[ $p ] ) && $n = cbm_sms_names( array( (string) $p ) )[ $p ] ?? '' ) $l[ $p ] = $n;
	foreach ( $l as $p => $n ) { $p = (string) $p; if ( isset( $dnc[ $p ] ) || cbm_line_blocked( $p ) || in_array( cbm_call_tail( $p ), $own, true ) ) continue; $a = $last[ $p ] ?? null; if ( ! $a || $a[0] < $cut ) $o[] = array( 'peer' => $p, 'name' => $n, 'num' => cbm_sms_pretty( $p ), 'at' => $a ? $a[0] : 0, 'how' => $a ? $a[1] : '' ); }
	usort( $o, function ( $a, $b ) { return ( $a['at'] ? 0 : 1 ) - ( $b['at'] ? 0 : 1 ) ?: $a['at'] - $b['at'] ?: strcasecmp( $a['name'], $b['name'] ); } ); return $o;
}
function cbm_rel_r_apart( WP_REST_Request $q ) {
	if ( 'POST' === $q->get_method() ) { $l = array_values( array_filter( array_map( 'cbm_sms_e164', explode( ',', (string) $q['peers'] ) ), 'cbm_call_ok' ) ); if ( ! $l || count( $l ) > 100 ) return cbm_line_bad( 'Choose from 1 to 100 people.' ); cbm_class_do( 'cbm_home_mine', function ( $m ) use ( $l ) { foreach ( $l as $p ) $m[ $p ] = $m[ $p ] ?? time(); return $m; } ); return array( 'n' => count( $l ) ); }
	$d = in_array( (int) $q['days'], array( 30, 60, 90, 180, 365 ), true ) ? (int) $q['days'] : 60; $s = preg_match( '/^(all|book|gave|y1|lap|big|[gt]\d+)$/', (string) $q['src'] ) ? (string) $q['src'] : 'all'; $a = cbm_rel_apart( $d, $s ); global $wpdb; $f = $wpdb->get_var( 'SELECT MIN(created_at) FROM ' . cbm_sms_table() );
	$no = 0; if ( 'book' !== $s ) foreach ( cbm_cl_people() as $x ) if ( ! $x['peer'] && cbm_cl_in( $x, $s ) ) $no++; $src = cbm_cl_sources(); if ( $b = count( cbm_sms_book() ) ) $src[] = array( 'id' => 'book', 'l' => 'Names from my phone', 'n' => $b, 'of' => $b );
	return array( 'nop' => $no, 'days' => $d, 'src' => $s, 'n' => count( $a ), 'items' => array_slice( $a, 0, 300 ), 'srcs' => $src, 'mine' => array_map( 'strval', array_keys( cbm_home_mine() ) ), 'since' => $f ? strtotime( "$f UTC" ) : 0 );
}
/** The goal: so many different people a day or a week. [goal, reached, 'day' or 'week'] or null. */
function cbm_rel_goal() { $o = cbm_line(); $g = (int) $o['goal']; if ( ! $g ) return null; $n = cbm_line_now()->setTime( 0, 0 ); $f = 'week' === $o['goalper'] ? $n->modify( '-' . $n->format( 'w' ) . ' days' ) : $n; return array( $g, count( cbm_rel_people( $f->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' ) ) ), 'week' === $o['goalper'] ? 'week' : 'day' ); }
/** First text or voicemail or talk ever: {number: seconds}. Only once we have two weeks of history, or everybody would be new. */
function cbm_rel_new( $since ) {
	global $wpdb; $t = cbm_sms_table(); $f = $wpdb->get_var( "SELECT MIN(created_at) FROM $t" ); if ( ! $f || strtotime( "$f UTC" ) > time() - 14 * DAY_IN_SECONDS ) return array(); $o = array(); $max = strtotime( "$f UTC" ) + 14 * DAY_IN_SECONDS;
	foreach ( $wpdb->get_results( "SELECT peer, MIN(created_at) at FROM $t WHERE dir IN ('in','out','cin','cal') AND peer LIKE '+1__________' AND ( dir <> 'cin' OR status IN ('done','voicemail') ) GROUP BY peer", ARRAY_A ) as $x ) { $u = strtotime( $x['at'] . ' UTC' ); if ( $u >= max( $since, $max ) && ! cbm_line_blocked( $x['peer'] ) && ! preg_match( '/^\+1(8(00|33|44|55|66|77|88))/', $x['peer'] ) ) $o[ $x['peer'] ] = $u; } return $o;
}
/** For Activity: numbers about people, not about traffic. */
function cbm_rel_stats( $a, $since ) {
	global $wpdb; $t = cbm_sms_table(); $w = array(); $wait = array(); $p = cbm_rel_people( $a );
	foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT peer, dir, auto, status, created_at FROM $t WHERE dir IN ('in','out','cal','cin') AND peer <> 'private' AND created_at >= %s ORDER BY created_at, id", $a ), ARRAY_A ) as $x ) { $u = strtotime( $x['created_at'] . ' UTC' ); if ( 'in' === $x['dir'] ) { if ( ! isset( $wait[ $x['peer'] ] ) ) $wait[ $x['peer'] ] = $u; } elseif ( isset( $wait[ $x['peer'] ] ) && ! $x['auto'] && ( 'out' === $x['dir'] || 'done' === $x['status'] ) ) { $w[] = $u - $wait[ $x['peer'] ]; unset( $wait[ $x['peer'] ] ); } }
	sort( $w ); $gave = 0; $talk = 0; $new = 0; $nt = 0; $last = cbm_rel_last(); foreach ( cbm_cl_people() as $x ) if ( $x['gifts'] && $x['peer'] ) { $d = strtotime( ( $x['gifts']['tl'] ?: $x['gifts']['last'] ) . ' UTC' ); if ( $d < $since ) continue; $ok = ( $last[ $x['peer'] ][0] ?? 0 ) >= $d; $gave++; $talk += $ok ? 1 : 0; if ( 1 === $x['gifts']['n'] ) { $new++; $nt += $ok ? 1 : 0; } }
	$fu = '1' === get_option( 'cbm_fu_db' ) ? $wpdb->get_row( $wpdb->prepare( 'SELECT SUM( st = %s AND done >= %s ) d, SUM( st = %s ) o FROM ' . cbm_fu_t(), 'done', $a, 'open' ), ARRAY_A ) : null;
	return array( 'met' => count( $p ), 'new' => count( cbm_rel_new( $since ) ), 'reply' => $w ? (int) round( $w[ intdiv( count( $w ), 2 ) ] / 60 ) : null, 'gave' => $gave, 'thanked' => $talk, 'gnew' => $new, 'gnewt' => $nt, 'fdone' => (int) ( $fu['d'] ?? 0 ), 'fopen' => (int) ( $fu['o'] ?? 0 ), 'apart' => array( 30 => count( cbm_rel_apart( 30 ) ), 60 => count( cbm_rel_apart( 60 ) ), 90 => count( cbm_rel_apart( 90 ) ) ) );
}

/* ---------- words that fill themselves in: {first} {times} {address} {class} {parsha} {today} {give} ---------- */
function cbm_live( $s, $peer ) {
	if ( false === strpos( $s, '{' ) ) return $s; $a = trim( (string) cbm_line()['address'] );
	$s = str_replace( array( '{times}', '{address}' ), array( false !== strpos( $s, '{times}' ) ? cbm_line_candles() : '', $a ), $s ); foreach ( array( 'class', 'parsha', 'today' ) as $k ) if ( false !== strpos( $s, '{' . $k . '}' ) ) $s = str_replace( '{' . $k . '}', cbm_menu_words( '{' . $k . '}' ), $s );
	$s = cbm_grp_fill( $s, cbm_grp_first( $peer ? cbm_sms_names( array( $peer ) )[ $peer ] ?? '' : '' ) ); if ( false !== strpos( $s, '{give}' ) ) $s = cbm_give_on() && $peer ? cbm_give_fill( $s, $peer ) : str_replace( '{give}', cbm_line()['giveurl'], $s ); return trim( $s );
}

/* ---------- private conversations ---------- */
function cbm_priv( $peer ) { return isset( cbm_grp_opt( 'cbm_priv' )[ (string) $peer ] ); }
function cbm_priv_r( WP_REST_Request $q ) { $p = (string) $q['peer']; if ( ! cbm_sms_e164( $p ) ) return cbm_line_bad( 'This number was not found.' ); $on = '1' === (string) $q['on']; cbm_class_do( 'cbm_priv', function ( $l ) use ( $p, $on ) { if ( $on ) $l[ $p ] = 1; else unset( $l[ $p ] ); return $l; } ); if ( $on ) { global $wpdb; $wpdb->query( $wpdb->prepare( 'UPDATE ' . cbm_sms_table() . ' SET crm = -1 WHERE peer = %s AND crm = 0', $p ) ); } cbm_happen( 'set', $p, $on ? 'Made a conversation private' : 'Made a conversation not private' ); return array( 'priv' => $on ? 1 : 0 ); }

/** A notification about a private conversation: what it may say, or '' when it is not private. */
function cbm_priv_push( $url, $tag, $body, $live ) { if ( ! preg_match( '/\+\d{8,15}/', rawurldecode( "$tag $url" ), $m ) || ! cbm_priv( $m[0] ) ) return ''; return $live ? 'Incoming call' : ( 0 === strpos( $body, 'New voicemail' ) ? 'New voicemail' : 'Open the app to see it.' ); }

/* ---------- who else is looking at this conversation (only with a team) ---------- */
function cbm_near( $peer ) {
	if ( ! cbm_line()['team'] || ! cbs_staff() || ! $peer ) return array(); $me = cbs_who() ?: 'me'; $k = 'cbm_near_' . md5( $peer ); $l = array_filter( (array) get_transient( $k ), function ( $t ) { return is_int( $t ) && $t > time() - 75; } ); if ( ( $l[ $me ] ?? 0 ) < time() - 20 ) { $l[ $me ] = time(); set_transient( $k, $l, 120 ); }
	unset( $l[ $me ] ); return array_map( function ( $x ) { return cbs_name( (string) $x ); }, array_keys( $l ) );
}

/* ---------- what happened: every step of a call, every change ---------- */
function cbm_happen( $k, $ref, $what ) { if ( '1' !== get_option( 'cbm_fu_db' ) ) return; global $wpdb; $wpdb->insert( cbm_happen_t(), array( 'at' => gmdate( 'Y-m-d H:i:s' ), 'k' => $k, 'ref' => (string) $ref, 'who' => function_exists( 'cbs_who' ) ? cbs_who() : '', 'what' => mb_substr( (string) $what, 0, 250 ) ) ); }
add_filter( 'cb_ivr_answer', function ( $x, $step, $q, $p ) {
	try {
		$sid = (string) ( $p['CallSid'] ?? '' ); if ( ! preg_match( '/^CA[0-9a-f]{32}$/', $sid ) || isset( $GLOBALS['cbm_menu_try'] ) ) return $x; $s = '';
		if ( 'start' === $step && empty( $q['again'] ) ) { $c = cbm_menu_now(); $s = cbm_line_blocked( cbm_sms_e164( $p['From'] ?? '' ) ) ? 'The number is blocked' : ( $c['quiet'] ? 'Called on ' . ( 'shabbat' === $c['quiet'] ? 'Shabbat' : 'Yom Tov' ) . ': nothing rings' : ( 'closed' === $c['shut'] ? 'Called outside phone hours' : ( 'paused' === $c['shut'] ? 'Called while calls were paused' : 'Called and heard the greeting' ) ) ); }
		elseif ( 'key' === $step ) { $k = substr( preg_replace( '/[^0-9*#]/', '', (string) ( $p['Digits'] ?? '' ) ), 0, 3 ); if ( ! empty( $q['one'] ) ) $s = 'Pressed ' . cbm_menu_keyname( $k ) . ' after ' . cbm_menu_name( $q['one'] ); else { $i = cbm_menu_key( cbm_menu(), (string) ( $q['m'] ?? 'main' ), $k, cbm_line_now()->format( 'Y-m-d' ) ); $s = 'Pressed ' . cbm_menu_keyname( $k ) . ': ' . ( $i ? $i['name'] : 'not in the menu' ); } }
		elseif ( 'after' === $step ) $s = array( 'completed' => 'The call ended', 'no-answer' => 'Nobody picked up', 'busy' => 'The phone was busy', 'failed' => 'The phone could not be reached', 'canceled' => 'The caller hung up' )[ $p['DialCallStatus'] ?? '' ] ?? '';
		elseif ( 'message' === $step ) $s = ( array( 'quiet' => 'Shabbat or Yom Tov: ', 'closed' => 'Outside phone hours: ', 'paused' => 'Calls are paused: ', 'missed' => 'Nobody answered: ' )[ $q['why'] ?? '' ] ?? '' ) . 'the voicemail greeting played'; elseif ( 'bye' === $step ) $s = 'Left a message';
		if ( '' !== $s ) cbm_happen( 'call', $sid, ucfirst( $s ) );
	} catch ( Throwable $e ) {}
	return $x;
}, 24, 4 );
add_filter( 'cb_ivr_answer', function ( $x, $step, $q, $p ) { if ( 'accept' === $step && '1' === ( $p['Digits'] ?? '' ) && preg_match( '/^CA[0-9a-f]{32}$/', (string) ( $p['ParentCallSid'] ?? '' ) ) ) cbm_happen( 'call', $p['ParentCallSid'], 'Picked up' . ( ! empty( $p['To'] ) ? ' by ' . cbm_happen_phone( (string) $p['To'] ) : '' ) ); return $x; }, 24, 4 );
function cbm_happen_phone( $n ) { $M = cbm_menu(); foreach ( array_merge( array( 'me' ), array_keys( $M['phones'] ) ) as $id ) if ( cbm_call_tail( cbm_menu_phone( $M, (string) $id ) ) === cbm_call_tail( $n ) ) return 'me' === $id ? cbl( 'owner' ) : $M['phones'][ $id ]['name']; return cbm_sms_pretty( cbm_sms_e164( $n ) ); }
/** Every change to Settings and to the Call Flow, in words. */
add_filter( 'rest_request_after_callbacks', function ( $res, $h, $q ) {
	try {
		$r = $q->get_route(); if ( 0 !== strpos( $r, '/cbmail/v1/sms/' ) || 'POST' !== $q->get_method() || is_wp_error( $res ) || ( $res instanceof WP_REST_Response && $res->get_status() > 299 ) ) return $res;
		if ( '/cbmail/v1/sms/line' === $r ) { $k = (string) $q['k']; $n = cbm_happen_names()[ $k ] ?? ''; if ( ! $n ) return $res; $v = (string) $q['v']; cbm_happen( 'set', '', ( in_array( $v, array( '0', '1' ), true ) && 'goal' !== $k ? ( '1' === $v ? 'Turned on: ' : 'Turned off: ' ) : 'Changed: ' ) . $n ); }
		elseif ( '/cbmail/v1/sms/block' === $r ) cbm_happen( 'set', cbm_sms_e164( $q['peer'] ), '1' === (string) $q['on'] ? 'Blocked a number' : 'Unblocked a number' );
		elseif ( '/cbmail/v1/sms/menu' === $r ) { $d = (string) $q['do']; $n = array( 'item' => 'Call Flow: changed a menu option', 'set' => 'Call Flow: changed a menu option', 'add' => 'Call Flow: added a menu option', 'del' => 'Call Flow: removed a menu option', 'move' => 'Call Flow: changed the order', 'order' => 'Call Flow: changed the order', 'back' => 'Call Flow: went back to an earlier version', 'on' => 'Call Flow: turned on or off' )[ $d ] ?? ( in_array( $d, array( 'try', 'voice', 'hear', 'snd', 'cut' ), true ) ? '' : 'Call Flow: changed something' ); if ( $n ) cbm_happen( 'set', '', $n ); }
	} catch ( Throwable $e ) {} return $res;
}, 10, 3 );
function cbm_happen_names() { return array( 'hours' => 'phone hours', 'from' => 'phone hours', 'to' => 'phone hours', 'days' => 'phone hours, the days', 'urgent' => 'urgent calls always ring', 'back' => 'text back after a missed call', 'text' => 'text back after a missed call', 'who' => 'text back after a missed call', 'civi' => 'save in contacts system', 'block' => 'block numbers', 'hidden' => 'block private numbers', 'brief' => 'more about who is calling', 'digest' => 'summary after Shabbat', 'week' => 'birthdays and yahrzeits', 'today' => 'morning reminder', 'notes' => 'notes', 'remind' => 'reminders', 'later' => 'texts for later', 'otp' => 'delete one-time codes', 'auto' => 'automatic answers', 'answers' => 'automatic answers', 'replies' => 'saved replies', 'minyan' => 'minyan request', 'rec' => 'call recording', 'recall' => 'record every call', 'rectell' => 'tell callers about recording', 'ai' => 'call notes', 'lists' => 'call lists', 'team' => 'team', 'class' => 'class line', 'groups' => 'group texts', 'report' => 'weekly email', 'reportto' => 'weekly email, the address', 'give' => 'donations', 'givephone' => 'credit card by phone', 'suggest' => 'suggested replies', 'aipolish' => 'improve my words', 'aitr' => 'translate', 'aibrief' => 'sum up a person', 'ainotes' => 'notes for Claude', 'aimodel' => 'which Claude', 'follow' => 'follow-ups', 'goal' => 'goal', 'address' => 'address', 'asks' => 'questions by text', 'tmenu' => 'the word MENU', 'callme' => 'the words CALL ME', 'webform' => 'form for your website' ); }
function cbm_happen_r( WP_REST_Request $q ) {
	global $wpdb; $t = cbm_happen_t(); $o = function ( $l ) { return array_map( function ( $x ) { return array( 'at' => cbm_fu_when( $x['at'] ), 'what' => $x['what'], 'who' => cbs_name( (string) $x['who'] ), 'peer' => 0 === strpos( $x['ref'], '+' ) ? $x['ref'] : '', 'name' => 0 === strpos( $x['ref'], '+' ) ? cbm_ph_name( $x['ref'] ) : '' ); }, $l ); };
	if ( $id = (int) $q['call'] ) { $s = $wpdb->get_row( $wpdb->prepare( 'SELECT sid, status, error FROM ' . cbm_sms_table() . " WHERE id = %d AND dir = 'cin'", $id ), ARRAY_A ); return $s ? $o( $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $t WHERE k = 'call' AND ref = %s ORDER BY id LIMIT 60", $s['sid'] ), ARRAY_A ) ) : cbm_line_bad( 'This call was not found.', 404 ); }
	return $o( $wpdb->get_results( "SELECT * FROM $t WHERE k = 'set' ORDER BY id DESC LIMIT 100", ARRAY_A ) );
}
add_action( 'cbm_sched_tick', function () { if ( '1' === get_option( 'cbm_fu_db' ) && ! get_transient( 'cbm_happen_old' ) ) { set_transient( 'cbm_happen_old', 1, DAY_IN_SECONDS ); global $wpdb; $wpdb->query( $wpdb->prepare( 'DELETE FROM ' . cbm_happen_t() . ' WHERE at < %s', gmdate( 'Y-m-d H:i:s', time() - 90 * DAY_IN_SECONDS ) ) ); } }, 46 );

/* ---------- search in everything ---------- */
function cbm_find_r( WP_REST_Request $q ) {
	global $wpdb; $s = trim( sanitize_text_field( (string) $q['q'] ) ); if ( mb_strlen( $s ) < 2 || mb_strlen( $s ) > 80 ) return array( 'items' => array() ); $k = array( 'text' => "'in','out'", 'vm' => "'cin'", 'note' => "'nte','ain'", 'rem' => "'rem','rmd','que'" ); $own = ! cbs_me(); if ( ! $own ) unset( $k['note'], $k['rem'] );
	$d = isset( $k[ (string) $q['k'] ] ) ? $k[ (string) $q['k'] ] : implode( ',', $k ); $like = '%' . $wpdb->esc_like( $s ) . '%'; $l = $wpdb->get_results( $wpdb->prepare( 'SELECT id, dir, peer, body, created_at FROM ' . cbm_sms_table() . " WHERE dir IN ($d) AND body LIKE %s ORDER BY created_at DESC LIMIT 120", $like ), ARRAY_A ); $l = array_slice( array_values( array_filter( $l, function ( $x ) { return cbs_sees( $x['peer'] ) && ! ( cbs_me() && cbm_priv( $x['peer'] ) ); } ) ), 0, 50 ); $n = cbm_sms_names( array_column( $l, 'peer' ) );
	$o = array_map( function ( $x ) use ( $n, $s ) { $b = 'ain' === $x['dir'] ? (string) ( json_decode( $x['body'], true )['s'] ?? '' ) : $x['body']; $i = mb_stripos( $b, $s ); $b = $i > 50 ? '…' . mb_substr( $b, $i - 40 ) : $b; return array( 'peer' => $x['peer'], 'name' => $n[ $x['peer'] ] ?? '', 'num' => cbm_sms_pretty( $x['peer'] ), 'k' => array( 'in' => 'Text', 'out' => 'Text you sent', 'cin' => 'Voicemail', 'nte' => 'Note', 'ain' => 'Call notes', 'rem' => 'Reminder', 'rmd' => 'Reminder', 'que' => 'Text for later' )[ $x['dir'] ], 'body' => mb_substr( $b, 0, 200 ), 'at' => cbm_fu_when( $x['created_at'] ) ); }, $l );
	if ( $own && in_array( (string) $q['k'], array( '', 'note' ), true ) && '1' === get_option( 'cbm_fu_db' ) ) foreach ( cbm_fu_list( $wpdb->prepare( '( title LIKE %s OR note LIKE %s OR name LIKE %s )', $like, $like, $like ), 'id DESC', 15 ) as $x ) $o[] = array( 'peer' => $x['peer'], 'name' => $x['name'], 'num' => $x['num'], 'k' => 'Follow-up', 'body' => mb_substr( ( $x['title'] ?: $x['k'] ) . ( $x['note'] ? ': ' . $x['note'] : '' ), 0, 200 ), 'at' => $x['at'], 'fu' => 1 );
	return array( 'items' => $o );
}

add_action( 'rest_api_init', function () {
	$r = function ( $p, $m, $f, $can = 'cbm_can' ) { register_rest_route( 'cbmail/v1', "/sms/$p", array( 'methods' => $m, 'callback' => $f, 'permission_callback' => $can ) ); };
	$r( 'follow', 'GET, POST', 'cbm_fu_r' ); $r( 'apart', 'GET, POST', 'cbm_rel_r_apart' ); $r( 'private', 'POST', 'cbm_priv_r' ); $r( 'log', 'GET', 'cbm_happen_r' ); $r( 'find', 'GET', 'cbm_find_r', 'cbs_can' );
	$r( 'fill', 'POST', function ( $q ) { $p = (string) $q['peer']; return cbs_sees( $p ) ? array( 'body' => cbm_live( mb_substr( (string) $q['body'], 0, 1000 ), cbm_sms_e164( $p ) ) ) : cbm_line_bad( 'This could not be done.', 403 ); }, 'cbs_can' );
} );
