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
		$sid = (string) ( $p['CallSid'] ?? '' ); if ( ! preg_match( '/^CA[0-9a-f]{32}$/', $sid ) || isset( $GLOBALS['cbm_menu_try'] ) ) return $x; $s = ''; $gone = cbm_hear_gone( $step, $q, $p ); $st = $gone || ( 'key' === $step && empty( $q['one'] ) ) ? cbm_hear_stop( $sid ) : null;
		if ( $gone ) $s = 'after' === $step ? 'Hung up while it was ringing' : 'Hung up' . ( $st ? ( '' !== $st[1] ? ' while hearing “' . $st[1] . '”' : ' after hearing all the choices' ) : '' ); else
		if ( 'start' === $step && empty( $q['again'] ) ) { $c = cbm_menu_now(); $s = cbm_line_blocked( cbm_sms_e164( $p['From'] ?? '' ) ) ? 'The number is blocked' : ( $c['quiet'] ? 'Called on ' . ( 'shabbat' === $c['quiet'] ? 'Shabbat' : 'Yom Tov' ) . ': nothing rings' : ( 'closed' === $c['shut'] ? 'Called outside phone hours' : ( 'paused' === $c['shut'] ? 'Called while calls were paused' : 'Called and heard the greeting' ) ) ); }
		elseif ( 'key' === $step ) { $k = substr( preg_replace( '/[^0-9*#]/', '', (string) ( $p['Digits'] ?? '' ) ), 0, 3 ); if ( ! empty( $q['one'] ) ) $s = 'Pressed ' . cbm_menu_keyname( $k ) . ' after ' . cbm_menu_name( $q['one'] ); else { $i = cbm_menu_key( cbm_menu(), (string) ( $q['m'] ?? 'main' ), $k, cbm_line_now()->format( 'Y-m-d' ) ); $s = 'Pressed ' . cbm_menu_keyname( $k ) . ': ' . ( $i ? $i['name'] : 'not in the menu' ) . ( $st && '' !== $st[1] && $st[1] !== ( $i['name'] ?? '' ) ? ', while hearing “' . $st[1] . '”' : '' ); } }
		elseif ( 'after' === $step ) $s = array( 'completed' => 'The call ended', 'no-answer' => 'Nobody picked up', 'busy' => 'The phone was busy', 'failed' => 'The phone could not be reached', 'canceled' => 'The caller hung up' )[ $p['DialCallStatus'] ?? '' ] ?? '';
		elseif ( 'message' === $step ) $s = ( array( 'quiet' => 'Shabbat or Yom Tov: ', 'closed' => 'Outside phone hours: ', 'paused' => 'Calls are paused: ', 'missed' => 'Nobody answered: ' )[ $q['why'] ?? '' ] ?? '' ) . 'the voicemail greeting played'; elseif ( 'bye' === $step ) $s = 'Left a message';
		if ( '' !== $s ) cbm_happen( 'call', $sid, ucfirst( $s ) );
	} catch ( Throwable $e ) {}
	return $x;
}, 24, 4 );
add_filter( 'cb_ivr_answer', function ( $x, $step, $q, $p ) { if ( 'accept' === $step && '1' === ( $p['Digits'] ?? '' ) && preg_match( '/^CA[0-9a-f]{32}$/', (string) ( $p['ParentCallSid'] ?? '' ) ) ) cbm_happen( 'call', $p['ParentCallSid'], 'Picked up' . ( ! empty( $p['To'] ) ? ' by ' . cbm_happen_phone( (string) $p['To'] ) : ( ! empty( $p['app'] ) ? ' in the app' : '' ) ) ); return $x; }, 24, 4 );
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
function cbm_happen_names() { return array( 'hours' => 'phone hours', 'from' => 'phone hours', 'to' => 'phone hours', 'days' => 'phone hours, the days', 'urgent' => 'urgent calls always ring', 'back' => 'text back after a missed call', 'text' => 'text back after a missed call', 'who' => 'text back after a missed call', 'civi' => 'save in contacts system', 'block' => 'block numbers', 'hidden' => 'block private numbers', 'callstart' => 'notification when a call begins', 'callend' => 'page after a call', 'livevm' => 'voicemails as they are left', 'brief' => 'more about who is calling', 'digest' => 'summary after Shabbat', 'week' => 'birthdays and yahrzeits', 'today' => 'morning reminder', 'notes' => 'notes', 'remind' => 'reminders', 'later' => 'texts for later', 'otp' => 'delete one-time codes', 'auto' => 'automatic answers', 'answers' => 'automatic answers', 'replies' => 'saved replies', 'minyan' => 'minyan request', 'rec' => 'call recording', 'recall' => 'record every call', 'rectell' => 'tell callers about recording', 'ai' => 'call notes', 'lists' => 'call lists', 'team' => 'team', 'class' => 'class line', 'groups' => 'group texts', 'report' => 'weekly email', 'reportto' => 'weekly email, the address', 'give' => 'donations', 'givephone' => 'credit card by phone', 'suggest' => 'suggested replies', 'aipolish' => 'improve my words', 'aitr' => 'translate', 'aibrief' => 'sum up a person', 'ainotes' => 'notes for Claude', 'aimodel' => 'which Claude', 'follow' => 'follow-ups', 'goal' => 'goal', 'address' => 'address', 'asks' => 'questions by text', 'tmenu' => 'the word MENU', 'callme' => 'the words CALL ME', 'webform' => 'form for your website' ); }
function cbm_happen_r( WP_REST_Request $q ) {
	global $wpdb; $t = cbm_happen_t(); $o = function ( $l ) { return array_map( function ( $x ) { return array( 'at' => cbm_fu_when( $x['at'] ), 'what' => $x['what'], 'who' => cbs_name( (string) $x['who'] ), 'peer' => 0 === strpos( $x['ref'], '+' ) ? $x['ref'] : '', 'name' => 0 === strpos( $x['ref'], '+' ) ? cbm_ph_name( $x['ref'] ) : '' ); }, $l ); };
	if ( $id = (int) $q['call'] ) { $s = $wpdb->get_row( $wpdb->prepare( 'SELECT sid, status, error FROM ' . cbm_sms_table() . " WHERE id = %d AND dir = 'cin'", $id ), ARRAY_A ); return $s ? $o( $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $t WHERE k = 'call' AND ref = %s ORDER BY id LIMIT 60", $s['sid'] ), ARRAY_A ) ) : cbm_line_bad( 'This call was not found.', 404 ); }
	return $o( $wpdb->get_results( "SELECT * FROM $t WHERE k = 'set' ORDER BY id DESC LIMIT 100", ARRAY_A ) );
}
add_action( 'cbm_sched_tick', function () { if ( '1' === get_option( 'cbm_fu_db' ) && ! get_transient( 'cbm_happen_old' ) ) { set_transient( 'cbm_happen_old', 1, DAY_IN_SECONDS ); global $wpdb; $wpdb->query( $wpdb->prepare( 'DELETE FROM ' . cbm_happen_t() . ' WHERE at < %s', gmdate( 'Y-m-d H:i:s', time() - 90 * DAY_IN_SECONDS ) ) ); } }, 46 );

/* ---------- a call as it happens ----------
 * The moment a caller hears the greeting, the owner gets a notification; it opens #call/<id>: the menu as a tree, with the place where the caller is now.
 * The places are kept a week (transient cbm_lv_<id>); the words come from cbm_happen. Only watches: the menu does not change, and a problem here never stops a call. */
add_filter( 'cb_ivr_answer', function ( $x, $step, $q, $p ) {
	if ( null !== $x || isset( $GLOBALS['cbm_menu_try'] ) ) return $x;
	try {
		$sid = (string) ( 'accept' === $step ? $p['ParentCallSid'] ?? '' : $p['CallSid'] ?? '' ); if ( ! preg_match( '/^CA[0-9a-f]{32}$/', $sid ) ) return $x;
		if ( ! in_array( $step, array( 'start', 'menu', 'key', 'accept', 'after', 'message', 'bye' ), true ) || ( 'accept' === $step && '1' !== ( $p['Digits'] ?? '' ) ) ) return $x;
		global $wpdb; $id = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . cbm_sms_table() . " WHERE sid = %s AND dir = 'cin'", $sid ) ); if ( ! $id ) return $x; $GLOBALS['cbm_live_id'] = $id;
		$e = array( 's' => $step, 'm' => (string) ( $q['m'] ?? 'main' ) );
		if ( 'key' === $step ) { $k = (string) ( $p['Digits'] ?? '' ); $i = empty( $q['one'] ) ? cbm_menu_key( cbm_menu(), $e['m'], $k, cbm_line_now()->format( 'Y-m-d' ) ) : null; $e['r'] = $i ? $i['m'] . '.' . $i['id'] : (string) ( $q['one'] ?? '' ); if ( ! empty( $q['one'] ) ) $e['o'] = $k; }
		if ( 'message' === $step && ! empty( $q['b'] ) ) $e['r'] = (string) $q['b'];
		if ( cbm_hear_gone( $step, $q, $p ) ) $e['x'] = 1; if ( ( 'start' !== $step || ! empty( $e['x'] ) ) && $st = cbm_hear_stop( $sid ) ) $e['h'] = array( $st[0], ! empty( $e['x'] ) ? 'x' : ( 'key' === $step ? 'k' . substr( (string) ( $p['Digits'] ?? '' ), 0, 1 ) : ( 'accept' === $step ? 'a' : 'v' ) ), $st[2] );
		$l = array_slice( (array) ( get_transient( "cbm_lv_$id" ) ?: array() ), -59 ); $l[] = $e; set_transient( "cbm_lv_$id", $l, WEEK_IN_SECONDS );
		if ( 'start' === $step && empty( $q['again'] ) && cbm_line()['callstart'] && ! cbm_menu_now()['quiet'] ) { // never on Shabbat and Yom Tov
			$peer = cbm_ph_peer( $p['From'] ?? '' );
			register_shutdown_function( function () use ( $peer, $id ) { if ( function_exists( 'fastcgi_finish_request' ) ) fastcgi_finish_request(); try { cbm_live_tell( $peer, $id ); } catch ( Throwable $e ) {} } ); // after the answer went out, so the caller does not wait
		}
	} catch ( Throwable $e ) {}
	return $x;
}, 30, 4 );
function cbm_live_tell( $p, $id ) { // the same tag as "Incoming call" (phone.php), which takes its place when a phone rings
	$n = cbm_ph_name( $p ); $num = 'private' === $p ? '' : cbm_sms_pretty( $p ); $may = $n === $num ? cbm_sms_maybe( $p ) : '';
	return cbm_push_notify( 'texts', $n === $num && $may ? "Possibly $may" : $n, 'Calling now, hears the greeting' . ( $num && ( $n !== $num || $may ) ? " · $num" : '' ) . ( ( $b = cbm_live_words( $p, $id ) ) ? "\n$b" : '' ), "/#call/$id", 'call' . $p, true );
}
/** The menu as a tree: every number that works today, with the submenus under it. */
function cbm_live_tree( $M, $m = 'main', $up = array() ) {
	$o = array(); $d = cbm_line_now()->format( 'Y-m-d' ); $w = array( 'say' => 'Plays information', 'give' => 'Takes a donation', 'vm' => 'Takes a message', 'text' => 'Sends a text', 'back' => 'Asks for a call back', 'class' => 'The class line', 'main' => 'Back to the main menu', 'again' => 'Plays it again' );
	foreach ( (array) ( $M['menus'][ $m ]['items'] ?? array() ) as $x ) {
		if ( 'key' !== $x['k'] || ! cbm_menu_live( $x, $d ) ) continue; $do = (string) ( $x['do'] ?? '' ); $s = (string) ( $x['menu'] ?? '' ); $sub = 'menu' === $do && isset( $M['menus'][ $s ] ) && 'main' !== $s && $s !== $m && ! in_array( $s, $up, true );
		$o[] = array( 'r' => $m . '.' . $x['id'], 'key' => (string) $x['key'], 'name' => $x['name'], 'does' => 'ring' === $do ? 'Rings ' . implode( ! empty( $x['seq'] ) ? ', then ' : ', ', array_map( function ( $i ) use ( $M ) { return cbm_happen_phone( cbm_menu_phone( $M, $i ) ); }, cbm_menu_tos( $x ) ) ) : ( 'menu' === $do ? 'Opens a submenu' : $w[ $do ] ?? '' ) ) + ( $sub ? array( 'm' => $s, 'sub' => cbm_live_tree( $M, $s, array_merge( $up, array( $m ) ) ) ) : array() );
	}
	return $o;
}
/** Where the caller is: [place in the tree, in words]. */
function cbm_live_at( $M, $l ) {
	$r = ''; $w = ''; $ok = false; foreach ( $l as $e ) { $it = ! empty( $e['r'] ) ? cbm_menu_item( $M, $e['r'] ) : null; $n = $it['name'] ?? ''; if ( ! empty( $e['x'] ) ) { $w = 'Hung up'; continue; }
		switch ( $e['s'] ) {
			case 'start': $r = 'main'; $w = 'Listening to the greeting'; break;
			case 'menu': $r = 'm:' . $e['m']; $w = 'Listening to “' . ( $M['menus'][ $e['m'] ]['name'] ?? 'a submenu' ) . '”'; break;
			case 'key': $d = (string) ( $it['do'] ?? '' ); if ( ! $it ) { $w = 'Pressed a number that is not in the menu'; break; } $r = $e['r']; $w = 'ring' === $d || '1' === ( $e['o'] ?? '' ) ? 'Ringing: ' . $n : ( 'say' === $d ? 'Listening to: ' . $n : ( 'class' === $d ? 'On the class line' : $n ) ); break;
			case 'accept': $w = 'Talking'; $ok = true; break;
			case 'after': $w = $ok ? 'The call ended' : 'Ringing the next phone'; break; // or the voicemail, which comes right after
			case 'message': if ( $it ) $r = $e['r']; $w = 'At the voicemail'; break;
			case 'bye': $w = 'Left a message'; break;
		} }
	return array( $r, $w );
}
/** "Before you answer": [[what, words]] about the caller. Kept 10 minutes with the call, because the page asks every second; made ready when the call begins. */
function cbm_live_facts( $p, $id ) {
	$o = get_transient( "cbm_lf_$id" ); if ( is_array( $o ) ) return $o; $o = array(); if ( ! cbm_line()['brief'] || 'private' === $p ) return $o; global $wpdb; $t = cbm_sms_table(); $try = function ( $f ) { try { return $f(); } catch ( Throwable $e ) { return null; } };
	$ago = function ( $ymd ) { $d = (int) round( ( strtotime( cbm_line_now()->format( 'Y-m-d' ) . ' UTC' ) - strtotime( "$ymd UTC" ) ) / DAY_IN_SECONDS ); return $d < 1 ? 'today' : ( 1 === $d ? 'yesterday' : ( $d < 60 ? "$d days ago" : ( $d < 360 ? round( $d / 30.4 ) . ' months ago' : 'in ' . gmdate( 'F Y', strtotime( "$ymd 12:00 UTC" ) ) ) ) ); };
	$at = function ( $w ) use ( $wpdb, $t, $p, $id ) { return $wpdb->get_var( $wpdb->prepare( "SELECT created_at FROM $t WHERE peer = %s AND id <> %d AND $w ORDER BY created_at DESC LIMIT 1", $p, $id ) ); };
	foreach ( array( 'Last spoke' => "dir IN ('cal','cin') AND status = 'done'", 'Last voicemail' => "dir = 'cin' AND status = 'voicemail'", 'Last message' => "dir IN ('in','out') AND status NOT IN ('failed','undelivered','canceled')" ) as $n => $w ) if ( $x = $at( $w ) ) $o[] = array( $n, ucfirst( $ago( get_date_from_gmt( $x, 'Y-m-d' ) ) ), 'c', strtotime( "$x UTC" ) ); // c: for the "Last connection" box
	$x = $wpdb->get_row( $wpdb->prepare( "SELECT dir, body, created_at FROM $t WHERE peer = %s AND dir IN ('nte','ain') ORDER BY created_at DESC, id DESC LIMIT 1", $p ), ARRAY_A ); // ain: notes of a call
	if ( $x ) { $b = trim( preg_replace( '/\s+/u', ' ', 'ain' === $x['dir'] ? (string) ( json_decode( $x['body'], true )['s'] ?? '' ) : $x['body'] ) ); if ( '' !== $b ) $o[] = array( 'Latest note', ( mb_strlen( $b ) > 180 ? mb_substr( $b, 0, 179 ) . '…' : $b ) . ' (' . $ago( get_date_from_gmt( $x['created_at'], 'Y-m-d' ) ) . ')' ); }
	$h = array_keys( (array) $try( function () use ( $p ) { return cbm_sms_holders( $p ); } ) );
	foreach ( (array) $try( 'cbm_line_week' ) as $w ) if ( $w['cid'] && in_array( $w['cid'], $h, true ) ) $o[] = array( 'yahrzeit' === $w['kind'] ? 'Yahrzeit of ' . $w['of'] : ( 'hbirthday' === $w['kind'] ? 'Hebrew birthday' : 'Birthday' ), ucfirst( cbm_line_day( $w['date'], 'birthday' !== $w['kind'] ) ) );
	$g = array( '', '' ); foreach ( (array) $try( 'cbm_cl_people' ) as $x ) if ( ! empty( $x['gifts'] ) && ( $h ? in_array( (int) $x['cid'], array_map( 'intval', $h ), true ) : $x['peer'] === $p ) && $x['gifts']['last'] > $g[0] ) $g = array( $x['gifts']['last'], cbm_cl_money( (float) $x['gifts']['amt'] ) );
	$x = $try( function () use ( $p ) { return cbm_home_given( '2000-01-01' )[ $p ] ?? null; } ); if ( $x && $x[0] > $g[0] ) $g = $x; if ( $g[0] ) $o[] = array( 'Last donation', $g[1] . ', ' . $ago( $g[0] ), 'g', $g[1], ucfirst( $ago( $g[0] ) ) );
	if ( '1' === get_option( 'cbm_fu_db' ) ) foreach ( array_slice( cbm_fu_list( $wpdb->prepare( "st = 'open' AND priv = 0 AND peer = %s", $p ) ), 0, 3 ) as $f ) $o[] = array( 'Follow-up', $f['title'] ?: $f['k'] );
	set_transient( "cbm_lf_$id", $o, 600 ); return $o;
}
/** The same in the notification, a line each. Ringing must not wait, so then only what is ready ($now). */
function cbm_live_words( $p, $id, $now = false ) { $o = $now ? ( $id ? get_transient( "cbm_lf_$id" ) : false ) : cbm_live_facts( $p, $id ); return is_array( $o ) && $o ? implode( "\n", array_map( function ( $x ) { return $x[0] . ': ' . $x[1]; }, $o ) ) : cbm_line_brief( $p ); }
/** "Don't ring me" (on = 1, or 0 to ring again): the caller goes on in the menu as usual; what would ring a phone goes to the voicemail instead (cbm_menu_ring in menu.php). While it rings already: the phones stop and the caller goes to the voicemail. Without "on" (an app that is still open from before): to the voicemail now. */
function cbm_hush( $sid, $on = null ) { $k = "cbm_hush_$sid"; if ( null === $on ) return cbm_ring_ok( $sid ) && get_transient( $k ); if ( $on ) set_transient( $k, 1, 3 * HOUR_IN_SECONDS ); else delete_transient( $k ); return (bool) $on; }
function cbm_decline_r( WP_REST_Request $q ) {
	global $wpdb; $id = (int) $q['call']; $x = $wpdb->get_row( $wpdb->prepare( 'SELECT sid, status FROM ' . cbm_sms_table() . " WHERE id = %d AND dir = 'cin'", $id ), ARRAY_A ); if ( ! $x || ! cbm_ring_ok( $x['sid'] ) ) return cbm_line_bad( 'This call was not found.', 404 ); if ( ! cbm_menu_on() ) return cbm_line_bad( 'To do this, turn on your Call Flow first.' );
	$c = $x['sid']; if ( 'calling' !== $x['status'] || ! empty( cbm_ring_all()[ $c ]['by'] ) ) return cbm_line_bad( 'This call was already picked up, or it is over.' );
	$d = cbm_sms_api( 'GET', "/Calls/$c.json", null, 5 ); if ( is_wp_error( $d ) ) return $d; if ( 'in-progress' !== ( $d['status'] ?? '' ) ) return cbm_line_bad( 'They already hung up.' );
	$at = cbm_live_at( cbm_menu(), (array) ( get_transient( "cbm_lv_$id" ) ?: array() ) );
	if ( null !== $q['on'] && 0 !== strpos( $at[1], 'Ringing' ) ) { $on = '1' === (string) $q['on']; if ( $on !== (bool) cbm_hush( $c ) ) { cbm_hush( $c, $on ); cbm_happen( 'call', $c, $on ? 'You chose: don’t ring me' : 'You chose: ring me' ); } return array( 'ok' => true, 'hush' => $on ? 1 : 0 ); }
	$at = $at[0]; $a = array( 'why' => 'missed' ) + ( cbm_menu_item( cbm_menu(), $at ) ? array( 'b' => $at ) : array() );
	$d = cbm_sms_api( 'POST', "/Calls/$c.json", array( 'Twiml' => '<Response>' . cb_ivr_go( 'message', $a ) . '</Response>' ), 6 ); if ( is_wp_error( $d ) ) return $d;
	cbm_ring_stop( $c ); cbm_happen( 'call', $c, 'You stopped the ringing' ); return array( 'ok' => true, 'sent' => 1 );
}
function cbm_live_r( WP_REST_Request $q ) {
	global $wpdb; $id = (int) $q['call']; $x = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . cbm_sms_table() . " WHERE id = %d AND dir = 'cin'", $id ), ARRAY_A ); if ( ! $x ) return cbm_line_bad( 'This call was not found.', 404 );
	$live = 0; if ( in_array( $x['status'], array( 'calling', 'answered', 'class' ), true ) && time() - strtotime( $x['created_at'] . ' UTC' ) < 3 * HOUR_IN_SECONDS ) { // only Twilio knows that somebody hung up
		$s = get_transient( "cbm_lvs_$id" ); if ( ! $s ) { $d = cbm_sms_api( 'GET', '/Calls/' . $x['sid'] . '.json', null, 4 ); $s = is_wp_error( $d ) ? 'unknown' : (string) ( $d['status'] ?? 'unknown' ); set_transient( "cbm_lvs_$id", $s, in_array( $s, array( 'completed', 'canceled', 'failed', 'busy', 'no-answer' ), true ) ? HOUR_IN_SECONDS : 3 ); }
		$live = in_array( $s, array( 'in-progress', 'ringing', 'queued' ), true ) ? 1 : ( 'unknown' === $s ? -1 : 0 ); }
	$h = 1 === $live && 'calling' === $x['status'] ? get_transient( "cbm_lh_$id" ) : null;
	$M = cbm_menu(); $l = (array) ( get_transient( "cbm_lv_$id" ) ?: array() ); $at = cbm_live_at( $M, $l ); $was = array(); foreach ( $l as $e ) { if ( ! empty( $e['r'] ) ) $was[ $e['r'] ] = 1; if ( 'menu' === $e['s'] ) $was[ 'm:' . $e['m'] ] = 1; }
	$gr = get_transient( "cbm_lg_$id" ) ?: null; $stop = null; foreach ( $l as $e ) if ( $gr && ! empty( $e['h'] ) && $e['h'][2] === $gr['t'] ) { $stop = array( $e['h'][0], $e['h'][1] ); break; } // how far the greeting went for them
	$p = $x['peer']; $n = cbm_ph_name( $p ); $num = 'private' === $p ? '' : cbm_sms_pretty( $p );
	return array( 'id' => $id, 'peer' => $p, 'name' => $n === $num ? '' : $n, 'maybe' => $n === $num ? cbm_sms_maybe( $p ) : '', 'num' => $num, 'at' => str_replace( ' ', 'T', $x['created_at'] ) . 'Z', 'live' => $live, 'clock' => microtime( true ), 'hear' => $h ?: null, 'gr' => $gr, 'stop' => $stop, 'pick' => 1 === $live && 'calling' === $x['status'] && cbm_menu_on() && ! cb_ivr_quiet() ? 1 : 0, 'status' => $x['status'], 'here' => $at[0], 'now' => $at[1], 'was' => array_keys( $was ), 'facts' => cbm_live_facts( $p, $id ), 'say' => cbm_lvt_say( $x ), 'hush' => cbm_hush( $x['sid'] ) ? 1 : 0, 'ring' => 0 === strpos( $at[1], 'Ringing' ) ? 1 : 0, 'dec' => $l && ! in_array( end( $l )['s'], array( 'message', 'bye' ), true ) ? 1 : 0, 'tree' => cbm_menu_on() ? cbm_live_tree( $M ) : array(),
		'log' => array_map( function ( $r ) { return array( 'at' => cbm_fu_when( $r['at'] ), 'what' => $r['what'] ); }, $wpdb->get_results( $wpdb->prepare( 'SELECT at, what FROM ' . cbm_happen_t() . " WHERE k = 'call' AND ref = %s ORDER BY id LIMIT 60", $x['sid'] ), ARRAY_A ) ) );
}

/* ---- what the caller hears: the sounds of the last answer to Twilio, in order, with their words and seconds (transient cbm_lh_<id>) ---- */
add_filter( 'cb_ivr_menu', function ( $x, $step, $q, $p ) {
	if ( ! is_string( $x ) || isset( $GLOBALS['cbm_menu_try'] ) ) return $x;
	try {
		$sid = (string) ( $p['CallSid'] ?? '' ); $h = cbm_hear_list( $x ); if ( ! $h['l'] && '' === $h['end'] || ! preg_match( '/^CA[0-9a-f]{32}$/', $sid ) ) return $x; global $wpdb;
		$id = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . cbm_sms_table() . " WHERE sid = %s AND dir = 'cin'", $sid ) ); if ( ! $id || cbm_hear_gone( $step, $q, $p ) ) return $x; $h = array( 't' => microtime( true ) ) + $h;
		if ( in_array( $step, array( 'start', 'menu' ), true ) && ! empty( $GLOBALS['cbm_parts'] ) ) { $h['p'] = cbm_hear_parts( $h['l'], $GLOBALS['cbm_parts'] ); if ( 'start' === $step && empty( $q['again'] ) ) set_transient( "cbm_lg_$id", array( 't' => $h['t'], 'p' => $h['p'] ), WEEK_IN_SECONDS ); } unset( $GLOBALS['cbm_parts'] );
		set_transient( "cbm_lh_$id", $h, HOUR_IN_SECONDS );
	} catch ( Throwable $e ) {}
	return $x;
}, 99, 4 );
/** The caller is gone: Twilio then still asks for the next step, with the call already completed. */
function cbm_hear_gone( $step, $q, $p ) { return 'completed' === ( $p['CallStatus'] ?? '' ) && ( in_array( $step, array( 'message', 'menu' ), true ) || ( 'start' === $step && ! empty( $q['again'] ) ) || ( 'after' === $step && in_array( $p['DialCallStatus'] ?? '', array( 'no-answer', 'canceled' ), true ) ) ); }
/** The greeting part by part: [name, number to press, first sound, how many sounds, words, second it begins]. Sounds outside the menu lines are announcements. */
function cbm_hear_parts( $l, $parts ) {
	$o = array(); $at = 0; $sec = 0; $add = function ( $n, $k, $c ) use ( &$o, &$at, &$sec, $l ) { $c = min( $c, count( $l ) - $at ); if ( $c < 1 ) return; $s = array_slice( $l, $at, $c ); $o[] = array( $n, $k, $at, $c, implode( ' ', array_column( $s, 0 ) ), round( $sec, 1 ) ); $at += $c; $sec += array_sum( array_column( $s, 1 ) ); };
	foreach ( $parts as $x ) { if ( $x[2] > $at ) $add( 'Announcement', '', $x[2] - $at ); $add( $x[0], $x[1], $x[3] ); } $add( 'Announcement', '', count( $l ) - $at ); return $o;
}
/** Which part they were hearing at this moment: [index, name ('' = all of it was over), which greeting]. Null when no greeting was playing. */
function cbm_hear_stop( $sid ) {
	global $wpdb; static $was = array(); if ( array_key_exists( $sid, $was ) ) return $was[ $sid ]; $id = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . cbm_sms_table() . " WHERE sid = %s AND dir = 'cin'", $sid ) ); $h = $id ? get_transient( "cbm_lh_$id" ) : null; if ( empty( $h['p'] ) ) return $was[ $sid ] = null;
	$s = microtime( true ) - $h['t'] - CBM_HEAR_LEAD; $i = 0; while ( $i < count( $h['l'] ) && $s >= $h['l'][ $i ][1] ) $s -= $h['l'][ $i++ ][1]; foreach ( $h['p'] as $k => $x ) if ( $i < $x[2] + $x[3] ) return $was[ $sid ] = array( $k, $x[0], $h['t'] ); return $was[ $sid ] = array( count( $h['p'] ), '', $h['t'] );
}
const CBM_HEAR_LEAD = 1.2; // seconds from our answer to the first word (measured on real calls with Twilio's list of played sounds); community.js, where
function cbm_hear_list( $x ) { // {l: [[words, seconds, address of the sound, when each word is said]], end: what comes after them}
	$l = array(); $s = cbm_menu_snds(); $wt = function_exists( 'cbm_wt' ) ? cbm_wt() : array(); $no = array(); preg_match_all( '#<Play>([^<]+)</Play>|<Say[^>]*>([^<]*)</Say>#', preg_split( '/<(Record|Dial|Enqueue|Redirect)\b/', $x )[0], $m, PREG_SET_ORDER );
	foreach ( $m as $a ) {
		if ( isset( $a[2] ) ) { $t = html_entity_decode( $a[2], ENT_QUOTES | ENT_XML1, 'UTF-8' ); $l[] = array( $t, round( 0.5 + mb_strlen( $t ) * 0.065, 2 ), '' ); continue; } // Twilio's own voice: about so long
		$u = html_entity_decode( $a[1], ENT_QUOTES | ENT_XML1, 'UTF-8' ); $k = basename( $u, '.wav' ); $f = WP_CONTENT_DIR . '/uploads/ivr/' . ( strpos( $u, '/ivr/v/' ) ? 'v' : 's' ) . "/$k.wav"; $n = 0;
		if ( is_file( $f ) && $b = (int) ( unpack( 'V', (string) file_get_contents( $f, false, null, 28, 4 ) )[1] ?? 0 ) ) $n = round( max( 0, filesize( $f ) - 44 ) / $b, 2 );
		$t = (string) ( $GLOBALS['cbm_said'][ $k ] ?? ( $s[ $k ]['t'] ?? '' ) ); if ( $n && '' !== $t && ! isset( $wt[ $k ] ) && $k !== cbm_ring_id() ) $no[ $k ] = $t;
		$l[] = array( $k === cbm_ring_id() ? 'Ringing' : ( '' !== $t ? $t : ( $s[ $k ]['n'] ?? 'A recording' ) ), $n, $u, $wt[ $k ] ?? array() ); // last: the second each word is said
	}
	if ( $no && function_exists( 'cbm_wt_want' ) ) cbm_wt_want( $no );
	return array( 'l' => $l, 'end' => strpos( $x, '<Record' ) ? 'rec' : ( preg_match( '/<(Dial|Enqueue)\b/', $x ) ? 'ring' : ( false !== strpos( $x, '<Gather' ) ? 'press' : '' ) ) );
}

/* ---- pick up in the app ----
 * The app calls Twilio over the internet with a pass (step "webcall", like every call in the app). Then the caller is taken out of the menu, the voicemail or the ringing and put in
 * the queue of menu.php (ring<call>), and the app takes them from there. When the app does not come, the queue lets them go to the voicemail. */
function cbm_take_r( WP_REST_Request $q ) {
	global $wpdb; $id = (int) $q['call']; if ( ! cbm_menu_on() ) return cbm_line_bad( 'To pick up here, turn on your Call Flow first.' ); if ( cb_ivr_quiet() ) return cbm_line_bad( 'Calls are off on Shabbat and Yom Tov.' );
	$x = $wpdb->get_row( $wpdb->prepare( 'SELECT sid, status FROM ' . cbm_sms_table() . " WHERE id = %d AND dir = 'cin'", $id ), ARRAY_A ); if ( ! $x || ! cbm_ring_ok( $x['sid'] ) ) return cbm_line_bad( 'This call was not found.', 404 ); if ( 'answered' === $x['status'] ) return cbm_line_bad( 'This call was already picked up.' );
	$d = cbm_sms_api( 'GET', '/Calls/' . $x['sid'] . '.json', null, 5 ); if ( is_wp_error( $d ) ) return $d; if ( 'in-progress' !== ( $d['status'] ?? '' ) ) return cbm_line_bad( 'They already hung up.' );
	$app = cbm_voice_app(); if ( is_wp_error( $app ) ) return $app; $pass = bin2hex( random_bytes( 16 ) ); set_transient( 'cbm_call_w' . $pass, "take:$id", 60 ); return array( 'ok' => true, 'pass' => $pass, 'token' => cbm_voice_token( $app ) );
}
function cbm_take_wait( $c ) { return cbm_lvt_stop( $c ) . '<Enqueue waitUrl="' . cb_ivr_x( cb_ivr_url( 'ringing', array( 's' => 20, 'c' => $c ) ) ) . '" action="' . cb_ivr_x( cb_ivr_url( 'left', array( 'b' => 'main.x', 'c' => $c ) ) ) . '">ring' . $c . '</Enqueue>'; }
add_filter( 'cb_ivr_answer', function ( $x, $step, $q, $p ) {
	if ( null !== $x ) return $x; $me = (string) ( $p['CallSid'] ?? '' ); $k = 'webcall' === $step ? (string) ( $p['pass'] ?? '' ) : '';
	if ( in_array( $step, array( 'menu', 'key', 'after', 'message', 'bye', 'start', 'recorded' ), true ) && cbm_ring_ok( $me ) && ( $at = (int) get_transient( 'cbm_take_' . $me ) ) && time() - $at < ( 'recorded' === $step ? 60 : 15 ) ) return 'recorded' === $step ? '' : cbm_take_wait( $me ); // pressed a number in the same second: still to the app. Only for a moment: when the app never came, the voicemail works as always
	if ( ! preg_match( '/^[a-f0-9]{32}$/', $k ) || ! preg_match( '/^take:(\d+)$/', (string) get_transient( 'cbm_call_w' . $k ), $m ) ) return $x; delete_transient( 'cbm_call_w' . $k ); if ( ! cbm_ring_ok( $me ) || cb_ivr_quiet() ) return '<Hangup/>';
	global $wpdb; $t = cbm_sms_table(); $c = (string) $wpdb->get_var( $wpdb->prepare( "SELECT sid FROM $t WHERE id = %d AND dir = 'cin'", $m[1] ) ); $no = cbm_menu_say( 'This call was already taken. Goodbye.' ) . '<Hangup/>'; if ( ! cbm_ring_ok( $c ) ) return '<Hangup/>';
	$won = false; $in = false; // in: the caller is already in the queue, because several phones ring
	cbm_ring_all( function ( $l ) use ( $c, $me, &$won, &$in ) { $in = ! empty( $l[ $c ]['legs'] ); if ( empty( $l[ $c ]['by'] ) ) { $l[ $c ] = array( 'at' => time(), 'legs' => $l[ $c ]['legs'] ?? array(), 'by' => $me ); $won = true; } return $l; } );
	if ( ! $won ) return $no; if ( ! $wpdb->query( $wpdb->prepare( "UPDATE $t SET status = 'answered' WHERE id = %d AND status = 'calling'", $m[1] ) ) ) return $no;
	set_transient( 'cbm_take_' . $c, time(), 120 ); set_transient( 'cb_ivr_ok_' . md5( $c ), 1, 3 * HOUR_IN_SECONDS );
	if ( $in ) cbm_ring_stop( $c ); $d = null; $q1 = $in && cbm_take_inq( $c );
	if ( ! $q1 ) cbm_sms_api( 'POST', '/Queues.json', array( 'FriendlyName' => "ring$c" ), 4 ); // it has to be there first: Dial waits at an empty queue, but gives up at once when there is none. Step "left" deletes it
	if ( ! $q1 ) $d = cbm_sms_api( 'POST', "/Calls/$c.json", array( 'Twiml' => '<Response>' . ( cbm_rec_tell() ? cbm_menu_say( 'This call may be recorded.' ) : '' ) . cbm_take_wait( $c ) . '</Response>' ), 6 );
	if ( is_wp_error( $d ) ) { // nothing changed for the caller
		delete_transient( 'cbm_take_' . $c ); delete_transient( 'cb_ivr_ok_' . md5( $c ) ); $wpdb->query( $wpdb->prepare( "UPDATE $t SET status = 'calling' WHERE id = %d AND status = 'answered'", $m[1] ) ); cbm_ring_all( function ( $l ) use ( $c ) { if ( isset( $l[ $c ] ) ) $l[ $c ]['by'] = ''; return $l; } );
		return cbm_menu_say( 'The caller hung up. Goodbye.' ) . '<Hangup/>';
	}
	try { apply_filters( 'cb_ivr_answer', null, 'accept', array(), array( 'Digits' => '1', 'ParentCallSid' => $c, 'CallSid' => $me, 'app' => 1 ) ); } catch ( Throwable $e ) {} // the same as when a phone took it: Recents, recording
	return '<Dial timeout="12" timeLimit="7200" action="' . cb_ivr_x( cb_ivr_url( 'picked', array( 'b' => 'main.x', 'c' => $c ) ) ) . '"><Queue>ring' . $c . '</Queue></Dial>';
}, 6, 4 );
/** Is the caller waiting in the queue right now? */
function cbm_take_inq( $c ) { $d = cbm_sms_api( 'GET', '/Queues.json?PageSize=200', null, 4 ); if ( is_wp_error( $d ) ) return false; foreach ( (array) ( $d['queues'] ?? array() ) as $k ) if ( "ring$c" === ( $k['friendly_name'] ?? '' ) ) return (int) $k['current_size'] > 0; return false; }

/* ---------- after a call ----------
 * A call on the phone itself: when it ends, a notification that opens #after/<id>: what it was about, a note, what is next. A call in the app opens that page by itself (messages.js).
 * Every part is saved where it always was: the subject on the call, the note with the person (and in the contacts system), the next step in Follow-ups. */
function cbm_after_tell( $sid, $sec = 0 ) {
	global $wpdb; if ( ! cbm_ring_ok( $sid ) || ! cbm_line()['callend'] || cb_ivr_quiet() || ( $sec > 0 && $sec < 5 ) ) return;
	$x = $wpdb->get_row( $wpdb->prepare( 'SELECT id, peer, status, who, created_at FROM ' . cbm_sms_table() . " WHERE sid = %s AND dir IN ('cal','cin')", $sid ), ARRAY_A ); if ( ! $x || ! cbm_sms_e164( $x['peer'] ) || '' !== (string) $x['who'] || in_array( $x['status'], array( 'class', 'blocked' ), true ) || time() - strtotime( $x['created_at'] . ' UTC' ) > 3 * HOUR_IN_SECONDS ) return;
	$new = false; cbm_class_do( 'cbm_aft', function ( $l ) use ( $sid, &$new ) { foreach ( $l as $k => $u ) if ( $u < time() - 4 * HOUR_IN_SECONDS ) unset( $l[ $k ] ); if ( ! isset( $l[ $sid ] ) ) { $l[ $sid ] = time(); $new = true; } return $l; } ); if ( ! $new || get_transient( "cbm_aft_app_$sid" ) ) return; // once for a call, and not when it was in the app
	register_shutdown_function( function () use ( $x, $sec ) { if ( function_exists( 'fastcgi_finish_request' ) ) fastcgi_finish_request(); try { cbm_push_notify( 'texts', cbm_ph_name( $x['peer'] ), 'Call ended' . ( $sec ? ', ' . sprintf( '%d:%02d', intdiv( $sec, 60 ), $sec % 60 ) : '' ) . "\nTouch to write down what it was about", '/#after/' . $x['id'], 'call' . $x['peer'] ); } catch ( Throwable $e ) {} } ); // the same tag as "Incoming call", so that one goes away
}
add_filter( 'cb_ivr_answer', function ( $x, $step, $q, $p ) { // only watches
	if ( isset( $GLOBALS['cbm_menu_try'] ) || ! in_array( $step, array( 'webcall', 'accept', 'after', 'picked', 'left' ), true ) ) return $x;
	try {
		$me = (string) ( $p['CallSid'] ?? '' ); $c = (string) ( $q['c'] ?? '' ); $sec = (int) ( $p['DialCallDuration'] ?? 0 );
		if ( 'webcall' === $step && cbm_ring_ok( $me ) ) set_transient( "cbm_aft_app_$me", 1, 3 * HOUR_IN_SECONDS );
		if ( 'accept' === $step && ! empty( $p['app'] ) && cbm_ring_ok( $p['ParentCallSid'] ?? '' ) ) set_transient( 'cbm_aft_app_' . $p['ParentCallSid'], 1, 3 * HOUR_IN_SECONDS );
		if ( 'after' === $step && cbm_ring_ok( $me ) && 'completed' === ( $p['DialCallStatus'] ?? '' ) && ( get_transient( 'cb_ivr_ok_' . md5( $me ) ) || ! empty( cbm_menu_item( cbm_menu(), (string) ( $q['b'] ?? '' ) )['direct'] ) ) ) { global $wpdb; $wpdb->update( cbm_sms_table(), array( 'status' => 'done', 'error' => $sec ), array( 'sid' => $me, 'dir' => 'cin', 'status' => 'answered' ) ); cbm_after_tell( $me, $sec ); }
		if ( 'picked' === $step && $sec > 0 ) cbm_after_tell( $c, $sec ); if ( 'left' === $step && 0 === strpos( (string) ( $p['QueueResult'] ?? '' ), 'bridg' ) ) cbm_after_tell( $c );
	} catch ( Throwable $e ) {} return $x;
}, 4, 4 );
/** What the page needs. call: the number of the call, or the phone number of somebody you just spoke with in the app. */
function cbm_after_r( WP_REST_Request $q ) {
	global $wpdb; $t = cbm_sms_table(); $c = (string) $q['call']; $x = '+' === substr( $c, 0, 1 ) ? $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $t WHERE peer = %s AND dir IN ('cal','cin') AND created_at > %s ORDER BY created_at DESC, id DESC LIMIT 1", $c, gmdate( 'Y-m-d H:i:s', time() - 4 * HOUR_IN_SECONDS ) ), ARRAY_A ) : $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $t WHERE id = %d AND dir IN ('cal','cin')", (int) $c ), ARRAY_A );
	if ( ! $x ) return cbm_line_bad( 'This call was not found.', 404 ); $p = $x['peer']; $n = cbm_ph_name( $p ); $num = cbm_sms_e164( $p ) ? cbm_sms_pretty( $p ) : ''; $ask = '';
	foreach ( (array) ( get_transient( 'cbm_lv_' . $x['id'] ) ?: array() ) as $e ) if ( ! empty( $e['r'] ) && $i = cbm_menu_item( cbm_menu(), $e['r'] ) ) $ask = $i['name'];
	$w = cbm_line_now(); $d = array(); foreach ( array( 1 => 'Tomorrow', 3 => 'In 3 days', 7 => 'In a week', 30 => 'In a month' ) as $k => $l ) { list( $h, $m ) = explode( ':', cbm_line()['morning'] ); $u = $w->modify( "+$k day" )->setTime( (int) $h, (int) $m )->getTimestamp(); $f = cbm_fu_free( $u ); $d[] = array( $f, $f === $u ? $l : $w->setTimestamp( $f )->format( 'l' ), $w->setTimestamp( $f )->format( 'D, M j' ) ); } // never on Shabbat or Yom Tov
	return array( 'id' => (int) $x['id'], 'peer' => $p, 'name' => $n === $num ? '' : $n, 'maybe' => $n === $num ? cbm_sms_maybe( $p ) : '', 'num' => $num, 'out' => 'cal' === $x['dir'] ? 1 : 0, 'at' => cbm_fu_when( $x['created_at'] ), 'sec' => 'done' === $x['status'] ? (int) $x['error'] : 0, 'subj' => (string) $x['subj'], 'ask' => $ask, 'days' => $d, 'open' => '' !== $num ? cbm_fu_list( $wpdb->prepare( "st = 'open' AND peer = %s", $p ), 'id DESC', 10 ) : array(), 'civi' => cbm_line()['civi'] && cbm_civi() && 1 === count( cbm_sms_holders( $p ) ) ? 1 : 0 );
}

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
	$r( 'follow', 'GET, POST', 'cbm_fu_r' ); $r( 'apart', 'GET, POST', 'cbm_rel_r_apart' ); $r( 'private', 'POST', 'cbm_priv_r' ); $r( 'log', 'GET', 'cbm_happen_r' ); $r( 'live', 'GET', 'cbm_live_r' ); $r( 'pickup', 'POST', 'cbm_take_r' ); $r( 'decline', 'POST', 'cbm_decline_r' ); $r( 'after', 'GET', 'cbm_after_r' ); $r( 'find', 'GET', 'cbm_find_r', 'cbs_can' );
	$r( 'fill', 'POST', function ( $q ) { $p = (string) $q['peer']; return cbs_sees( $p ) ? array( 'body' => cbm_live( mb_substr( (string) $q['body'], 0, 1000 ), cbm_sms_e164( $p ) ) ) : cbm_line_bad( 'This could not be done.', 403 ); }, 'cbs_can' );
} );
