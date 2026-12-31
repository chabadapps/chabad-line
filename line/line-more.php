<?php
/**
 * Chabad Line, second part of the phone line's switches:
 * pause calls, who is calling (last contact, birthday, yahrzeit), one summary after Shabbat, people to call this week, notes, reminders to call,
 * texts sent later, automatic answers, minyan call. Settings live in option cbm_line (line.php).
 * Rows in the texts table: dir "nte" = a note, "rem" = a reminder, "que" = a text for later (created_at = when it is due). Nothing is sent by itself on Shabbat or Yom Tov.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

function cbm_line_bad( $m, $s = 400 ) { return new WP_Error( 'cbm', $m, array( 'status' => $s ) ); }
function cbm_line_paused() { return cbm_pause_until() > time(); }
function cbm_line_hm( $ts ) { return wp_date( 'g:i A', $ts, new DateTimeZone( cbl( 'tz' ) ) ); }
/** Sends one text from our number and keeps it in the conversation. */
function cbm_line_post( $to, $body, $pics = array(), $auto = 0 ) { // $auto = by itself or to a list: does not count as an answer
	global $wpdb; $post = http_build_query( array_filter( array( 'To' => $to, 'From' => cbm_sms_e164( cbm_sms_cred()['TWILIO_PHONE_NUMBER'] ), 'Body' => $body, 'StatusCallback' => cbm_sms_hook( 'status' ) ), 'strlen' ) );
	foreach ( $pics as $x ) { $f = cbm_sms_pic_file( substr( $x['id'], 6 ) ); if ( ! $f ) return cbm_line_bad( 'The picture was not found.' ); touch( $f ); set_transient( 'cbm_av_' . basename( $f ), $x['type'], 2 * HOUR_IN_SECONDS ); $post .= '&MediaUrl=' . rawurlencode( ( cbl( 'api' ) . 'cbmail/v1/sms/pic/' ) . basename( $f ) ); } // Twilio may collect it for the next 30 minutes
	$d = cbm_sms_api( 'POST', '/Messages.json', $post );
	if ( ! is_wp_error( $d ) ) $wpdb->query( $wpdb->prepare( 'INSERT IGNORE INTO ' . cbm_sms_table() . " (sid, dir, peer, body, media, status, error, is_read, created_at) VALUES (%s, 'out', %s, %s, %s, %s, 0, 1, %s)", $d['sid'], $to, $body, wp_json_encode( $pics ), $d['status'], current_time( 'mysql', true ) ) );
	if ( $auto && ! is_wp_error( $d ) ) $wpdb->update( cbm_sms_table(), array( 'auto' => 1 ), array( 'sid' => $d['sid'] ) );
	return $d;
}
/** The last word was STOP (or the like). */
function cbm_line_stopped( $p ) {
	global $wpdb; $last = strtoupper( trim( (string) $wpdb->get_var( $wpdb->prepare( 'SELECT body FROM ' . cbm_sms_table() . " WHERE peer = %s AND dir IN ('in','tin','del') AND UPPER(TRIM(body)) IN ('STOP','STOPALL','UNSUBSCRIBE','CANCEL','END','QUIT','START','UNSTOP','YES') ORDER BY created_at DESC, id DESC LIMIT 1", $p ) ) ) );
	return $last && ! in_array( $last, array( 'START', 'UNSTOP', 'YES' ), true );
}

/* ---------- this week: birthdays and yahrzeits (from CiviCRM, extras.php) ---------- */
function cbm_line_day( $ymd, $eve ) { // Hebrew dates begin in the evening of $ymd
	$n = cbm_line_now(); $t = $n->format( 'Y-m-d' ); $m = $n->modify( '+1 day' )->format( 'Y-m-d' ); $l = wp_date( 'l', strtotime( "$ymd 12:00 UTC" ), new DateTimeZone( 'UTC' ) );
	return $eve ? ( $ymd === $t ? 'begins tonight' : ( $ymd === $m ? 'begins tomorrow evening' : "begins $l evening" ) ) : ( $ymd === $t ? 'today' : ( $ymd === $m ? 'tomorrow' : $l ) );
}
function cbm_line_week( $fresh = false ) {
	$o = $fresh ? false : get_transient( 'cbm_line_week' ); $today = cbm_line_now()->format( 'Y-m-d' );
	if ( ! is_array( $o ) || ( $o['d'] ?? '' ) !== $today ) {
		$l = array(); foreach ( (array) ( function_exists( 'cbm_r_thisweek' ) ? cbm_r_thisweek()['items'] ?? array() : array() ) as $x ) {
			if ( 'yahrzeit' !== $x['kind'] ) { $l[] = array( 'kind' => $x['kind'], 'date' => $x['date'], 'cid' => $x['cid'], 'name' => $x['name'], 'of' => '', 'note' => $x['note'] ); continue; }
			if ( ! $x['family'] ) $l[] = array( 'kind' => 'yahrzeit', 'date' => $x['date'], 'cid' => 0, 'name' => $x['name'], 'of' => $x['name'], 'note' => $x['note'] );
			foreach ( $x['family'] as $f ) $l[] = array( 'kind' => 'yahrzeit', 'date' => $x['date'], 'cid' => $f['cid'], 'name' => $f['name'], 'of' => $x['name'], 'note' => $x['note'] );
		}
		$ph = array(); $ids = array_values( array_unique( array_filter( array_column( $l, 'cid' ) ) ) );
		if ( $ids && cbm_civi() ) try { foreach ( \Civi\Api4\Phone::get( false )->addSelect( 'contact_id', 'phone' )->addWhere( 'contact_id', 'IN', $ids )->addOrderBy( 'is_primary', 'DESC' )->execute() as $x ) if ( $p = cbm_sms_e164( $x['phone'] ) ) $ph[ $x['contact_id'] ] = $ph[ $x['contact_id'] ] ?? $p; } catch ( Throwable $e ) {}
		foreach ( $l as $i => $x ) $l[ $i ]['peer'] = $ph[ $x['cid'] ] ?? '';
		$o = array( 'd' => $today, 'l' => $l ); set_transient( 'cbm_line_week', $o, 1800 );
	}
	foreach ( $o['l'] as $i => $x ) {
		$w = cbm_line_day( $x['date'], 'birthday' !== $x['kind'] );
		$o['l'][ $i ]['text'] = ( 'yahrzeit' === $x['kind'] ? 'Yahrzeit' . ( $x['cid'] ? ' of ' . $x['of'] : '' ) : ( 'hbirthday' === $x['kind'] ? 'Hebrew birthday' : 'Birthday' ) ) . " $w"; $o['l'][ $i ]['num'] = $x['peer'] ? cbm_sms_pretty( $x['peer'] ) : '';
	}
	return $o['l'];
}

/* ---------- who is calling: a line for the notification and for Details ---------- */
function cbm_line_brief( $peer ) {
	if ( ! cbm_line()['brief'] || 'private' === $peer ) return ''; global $wpdb; $o = array();
	$x = $wpdb->get_row( $wpdb->prepare( 'SELECT dir, created_at FROM ' . cbm_sms_table() . " WHERE peer = %s AND ( dir IN ('in','out') OR ( dir IN ('cal','cin') AND status IN ('done','voicemail') ) ) ORDER BY created_at DESC, id DESC LIMIT 1", $peer ), ARRAY_A );
	if ( $x ) { $d = get_date_from_gmt( $x['created_at'], 'Y-m-d' ); $o[] = ( in_array( $x['dir'], array( 'in', 'out' ), true ) ? 'Last text ' : 'Last call ' ) . ( $d === wp_date( 'Y-m-d' ) ? 'today' : ( $d === wp_date( 'Y-m-d', time() - DAY_IN_SECONDS ) ? 'yesterday' : get_date_from_gmt( $x['created_at'], 'F j' ) ) ); }
	$h = array_keys( cbm_sms_holders( $peer ) ); if ( $h ) foreach ( cbm_line_week() as $w ) if ( $w['cid'] && in_array( $w['cid'], $h, true ) ) $o[] = $w['text'];
	if ( '1' === get_option( 'cbm_fu_db' ) ) foreach ( array_slice( cbm_fu_list( $wpdb->prepare( "st = 'open' AND priv = 0 AND peer = %s", $peer ) ), 0, 2 ) as $f ) $o[] = 'Follow up: ' . ( $f['title'] ?: $f['k'] );
	return implode( ' · ', $o );
}

/* ---------- after Shabbat / Yom Tov: one notification instead of many ---------- */
function cbm_line_hold() { try { return cbm_line()['digest'] && cb_ivr_quiet(); } catch ( Throwable $e ) { return false; } }
function cbm_line_sum( $since ) { // [title, text] or null
	global $wpdb; $t = cbm_sms_table(); $c = 0; $v = 0; $m = 0; $who = array();
	foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT dir, peer, status FROM $t WHERE created_at >= %s AND ( dir = 'in' OR ( dir = 'cin' AND status NOT IN ('blocked', 'class') ) ) ORDER BY id DESC", $since ), ARRAY_A ) as $x ) {
		if ( cbm_line_blocked( $x['peer'] ) ) continue; if ( 'in' === $x['dir'] ) $m++; elseif ( 'voicemail' === $x['status'] ) $v++; else $c++; $who[ $x['peer'] ] = 1; }
	if ( ! $who ) return null; $p = array(); $f = function ( $n, $a, $b ) use ( &$p ) { if ( $n ) $p[] = "$n " . ( 1 === $n ? $a : $b ); }; $f( $v, 'voicemail', 'voicemails' ); $f( $c, 'missed call', 'missed calls' ); $f( $m, 'text', 'texts' );
	$n = array_map( 'cbm_ph_name', array_slice( array_keys( $who ), 0, 4 ) ); $more = count( $who ) - count( $n );
	return array( implode( ', ', $p ), 'From ' . implode( ', ', $n ) . ( $more > 0 ? " and $more more" : '' ) );
}
add_action( 'cbm_sched_tick', function () {
	$q = cb_ivr_quiet(); $from = (int) get_option( 'cbm_line_quiet_from' );
	if ( $q ) { if ( ! $from ) update_option( 'cbm_line_quiet_from', time() - 360, false ); return; }
	if ( ! $from ) return; cbm_ph_sync(); delete_option( 'cbm_line_quiet_from' );
	if ( cbm_line()['digest'] && $s = cbm_line_sum( gmdate( 'Y-m-d H:i:s', $from ) ) ) cbm_push_notify( 'texts', ( '6' === cbm_line_now()->format( 'w' ) ? 'Shavua tov: ' : 'After Yom Tov: ' ) . $s[0], $s[1], '/#recents', 'digest' );
}, 39 );

/* ---------- each morning: whom to call ---------- */
function cbm_line_today( DateTimeImmutable $now ) { // what is today, and also what falls on Shabbat or Yom Tov right after it
	$d = array( $now->format( 'Y-m-d' ) ); for ( $i = 1; $i < 5 && cb_ivr_holy( $now->modify( "+$i day" ) ); $i++ ) $d[] = $now->modify( "+$i day" )->format( 'Y-m-d' );
	return array_values( array_filter( cbm_line_week( true ), function ( $x ) use ( $d ) { return in_array( $x['date'], $d, true ); } ) );
}
add_action( 'cbm_sched_tick', function () {
	$o = cbm_line(); $n = cbm_line_now(); if ( ! $o['today'] || $n->format( 'H:i' ) < $o['todayat'] || get_option( 'cbm_line_today' ) === $n->format( 'Y-m-d' ) || cb_ivr_quiet() ) return;
	update_option( 'cbm_line_today', $n->format( 'Y-m-d' ), false ); $l = cbm_line_today( $n ); if ( ! $l ) return;
	cbm_push_notify( 'texts', 1 === count( $l ) ? 'Someone to call today' : count( $l ) . ' people to call today', implode( "\n", array_map( function ( $x ) { return $x['name'] . ': ' . $x['text']; }, array_slice( $l, 0, 6 ) ) ), '/#week', 'today' );
}, 41 );

/* ---------- notes, reminders, texts for later ---------- */
function cbm_line_row( $dir, $peer, $body, $status, $ts, $crm = -1 ) {
	global $wpdb; $ok = $wpdb->query( $wpdb->prepare( 'INSERT INTO ' . cbm_sms_table() . " (sid, dir, peer, body, media, status, error, is_read, crm, created_at) VALUES (%s, %s, %s, %s, '[]', %s, 0, 1, %d, %s)", 'L' . bin2hex( random_bytes( 16 ) ), $dir, $peer, $body, $status, $crm, gmdate( 'Y-m-d H:i:s', $ts ) ) );
	return $ok ? (int) $wpdb->insert_id : 0;
}
/** When Shabbat or Yom Tov (now or the next one) is over, plus 15 minutes. */
function cbm_line_after( DateTimeImmutable $now ) {
	$days = cb_ivr_days(); $tz = $now->getTimezone();
	for ( $i = 0; $i < 9; $i++ ) { $d = $now->modify( "+$i day" ); if ( ! cb_ivr_holy( $d ) || cb_ivr_holy( $d->modify( '+1 day' ) ) ) continue;
		$z = $days[ $d->format( 'Y-m-d' ) ]['z'] ?? array(); $t = $z['ShabbatEndTime']['time'] ?? $z['Tzeis']['time'] ?? ''; $e = $t ? DateTimeImmutable::createFromFormat( 'Y-m-d g:i A', $d->format( 'Y-m-d' ) . ' ' . $t, $tz ) : false; $e = ( $e ?: $d->setTime( 22, 0 ) )->modify( '+15 minutes' );
		if ( $e > $now ) return array( $e, '6' === $d->format( 'w' ) ? 'After Shabbat' : 'After Yom Tov' ); }
	return null;
}
/** Times to choose from: never on Shabbat or Yom Tov. */
function cbm_line_times( ?DateTimeImmutable $now = null ) {
	$now = $now ?: cbm_line_now(); $o = cbm_line(); $at = function ( $d, $hm ) { list( $h, $m ) = explode( ':', $hm ); return $d->setTime( (int) $h, (int) $m ); }; $tom = $now->modify( '+1 day' );
	$l = array( array( $now->modify( '+1 hour' )->setTime( (int) $now->modify( '+1 hour' )->format( 'G' ), (int) $now->format( 'i' ) ), 'In 1 hour' ), array( $at( $now, $o['evening'] ), 'Tonight' ), array( $at( $tom, $o['morning'] ), 'Tomorrow morning' ), array( $at( $tom, $o['evening'] ), 'Tomorrow evening' ) ); if ( $a = cbm_line_after( $now ) ) $l[] = $a; usort( $l, function ( $x, $y ) { return $x[0] <=> $y[0]; } ); $r = array();
	foreach ( $l as $x ) if ( $x[0]->getTimestamp() > $now->getTimestamp() + 600 && ! cb_ivr_quiet( $x[0] ) ) $r[] = array( 't' => $x[0]->getTimestamp(), 'l' => $x[1], 's' => $x[0]->format( $x[0]->format( 'Y-m-d' ) === $now->format( 'Y-m-d' ) ? 'g:i A' : 'D, g:i A' ) );
	return $r;
}
function cbm_line_r_todo( WP_REST_Request $req ) {
	global $wpdb; $t = cbm_sms_table(); $o = cbm_line();
	if ( $id = (int) $req['now'] ) { // send a waiting text right away
		$x = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $t WHERE id = %d AND dir = 'que'", $id ), ARRAY_A ); if ( ! $x ) return cbm_line_bad( 'It was already sent.', 404 );
		$d = cbm_line_que( $x, false ); return is_wp_error( $d ) ? $d : array( 'ok' => true );
	}
	if ( $id = (int) $req['del'] ) {
		$x = $wpdb->get_row( $wpdb->prepare( "SELECT id, dir, crm, body, media FROM $t WHERE id = %d AND dir IN ('nte','ain','rem','rmd','que')", $id ), ARRAY_A ); if ( ! $x || ! $wpdb->delete( $t, array( 'id' => $id ) ) ) return cbm_line_bad( 'It is already gone.', 404 );
		if ( 'que' === $x['dir'] ) cbm_trash_pics( $x['media'] );
		if ( 'ain' === $x['dir'] ) @unlink( cbm_an_file( json_decode( $x['body'], true )['call'] ?? 0 ) ); // with the text of the call
		if ( in_array( $x['dir'], array( 'nte', 'ain' ), true ) && $x['crm'] > 0 && cbm_civi() ) try { \Civi\Api4\Note::delete( false )->addWhere( 'id', '=', (int) $x['crm'] )->addWhere( 'subject', '=', 'Chabad Line' )->execute(); } catch ( Throwable $e ) {}
		return array( 'ok' => true );
	}
	$k = (string) $req['kind']; $p = cbm_sms_e164( $req['peer'] ); $b = trim( sanitize_textarea_field( (string) $req['body'] ) ); if ( ! $p ) return cbm_line_bad( 'That does not look like a phone number.' );
	if ( 'note' === $k ) { if ( ! $o['notes'] ) return cbm_line_bad( 'Notes are turned off in Settings.' ); if ( '' === $b || mb_strlen( $b ) > 2000 ) return cbm_line_bad( '' === $b ? 'Write a note first.' : 'That note is too long.' ); $n = cbm_sms_holders( $p ); return array( 'id' => cbm_line_row( 'nte', $p, $b, 'note', time(), $o['civi'] ? 0 : -1 ), 'civi' => $o['civi'] && 1 === count( $n ) ); }
	$at = (int) $req['at']; if ( $at < time() + 30 ) return cbm_line_bad( 'Please choose a time that is still to come.' ); if ( $at > time() + YEAR_IN_SECONDS ) return cbm_line_bad( 'Please choose a time within a year.' );
	if ( cb_ivr_quiet( ( new DateTimeImmutable( "@$at" ) )->setTimezone( new DateTimeZone( cbl( 'tz' ) ) ) ) ) return cbm_line_bad( 'That is on Shabbat or Yom Tov. Please choose another time.' );
	if ( (int) $wpdb->get_var( "SELECT COUNT(*) FROM $t WHERE dir IN ('rem','que')" ) >= 200 ) return cbm_line_bad( 'There are already 200 waiting.' );
	if ( $req['check'] ) return $o['later'] ? array( 'ok' => true ) : cbm_line_bad( 'Sending later is turned off in Settings.' );
	$b = str_replace( "\r\n", "\n", $b ); if ( 'call' === $k ) { if ( ! $o['remind'] ) return cbm_line_bad( 'Reminders are turned off in Settings.' ); $wpdb->delete( $t, array( 'peer' => $p, 'dir' => 'rem' ) ); $wpdb->delete( $t, array( 'peer' => $p, 'dir' => 'rmd' ) ); return array( 'id' => cbm_line_row( 'rem', $p, mb_substr( $b, 0, 300 ), 'wait', $at ) ); }
	if ( 'text' === $k ) { if ( ! $o['later'] ) return cbm_line_bad( 'Sending later is turned off in Settings.' ); $has = ! empty( $req->get_file_params()['pic'] ); if ( ( '' === $b && ! $has ) || mb_strlen( $b ) > 1500 ) return cbm_line_bad( '' === $b ? 'Write a message first.' : 'That is too long for one text.' ); if ( cbm_line_blocked( $p ) ) return cbm_line_bad( 'You blocked this number. Unblock it first.' ); $pics = cbm_sms_pics_in( $req->get_file_params() ); if ( is_wp_error( $pics ) ) return $pics; if ( ( $old = (int) $req['old'] ) && ! $wpdb->delete( $t, array( 'id' => $old, 'dir' => 'que', 'peer' => $p ) ) ) return cbm_line_bad( 'The first one was already sent, so it could not be changed.', 404 );
		$id = cbm_line_row( 'que', $p, $b, 'wait', $at ); if ( ! $id ) return cbm_line_bad( 'This could not be saved.', 500 ); if ( $pics ) $wpdb->update( $t, array( 'media' => wp_json_encode( $pics ) ), array( 'id' => $id ) );
		if ( $at < time() + 130 ) cbm_class_bg( 'cbm_line_watch(130);' ); return array( 'id' => $id, 'at' => $at ); }
	return cbm_line_bad( 'This could not be saved.' );
}
/** One text whose time has come. It is taken off the list first, so nothing goes out twice. $tell = nobody is looking: say so when it was not sent. */
function cbm_line_que( $x, $tell = true ) {
	global $wpdb; $t = cbm_sms_table(); if ( cb_ivr_quiet() ) return cbm_line_bad( 'Nothing is sent on Shabbat or Yom Tov.' ); if ( ! $wpdb->delete( $t, array( 'id' => $x['id'], 'dir' => 'que' ) ) ) return cbm_line_bad( 'It was already sent.', 404 );
	$pics = array_values( array_filter( (array) json_decode( (string) $x['media'], true ), 'is_array' ) ); $d = cbm_line_blocked( $x['peer'] ) ? cbm_line_bad( 'The number is blocked.' ) : cbm_line_post( $x['peer'], $x['body'], $pics );
	if ( is_wp_error( $d ) ) { // it stays in the conversation, marked as not delivered
		if ( $id = cbm_line_row( 'out', $x['peer'], $x['body'], 'failed', time() ) ) $wpdb->update( $t, array( 'media' => (string) $x['media'] ), array( 'id' => $id ) );
		if ( $tell ) cbm_push_notify( 'texts', 'Your text to ' . cbm_ph_name( $x['peer'] ) . ' was not sent', $d->get_error_message() . "\n" . $x['body'], '/#c/' . rawurlencode( $x['peer'] ), 'que' . $x['id'] );
	}
	return $d;
}
/** Waits for the exact second. Started once a minute (later.php) shortly before something is due, and right away for a time less than 2 minutes off. */
function cbm_line_watch( $sec = 65 ) {
	global $wpdb; $t = cbm_sms_table(); $end = time() + $sec;
	for ( $i = 0; $i < 60; $i++ ) {
		$next = $wpdb->get_var( $wpdb->prepare( "SELECT MIN(created_at) FROM $t WHERE dir IN ('rem','que') AND created_at > %s AND created_at <= %s", gmdate( 'Y-m-d H:i:s', $i ? $last : time() - 120 ), gmdate( 'Y-m-d H:i:s', $end ) ) ); if ( ! $next ) return;
		$last = strtotime( "$next UTC" ); $w = $last - microtime( true ); if ( $w > 0 ) usleep( (int) ( $w * 1e6 ) + 20000 ); wp_cache_delete( 'cbm_line', 'options' ); wp_cache_delete( 'alloptions', 'options' ); cbm_line_due();
	}
}
/** What is due. Every 5 minutes, and at the exact time (cbm_line_watch). Switched off = it waits. */
function cbm_line_due() {
	global $wpdb; $t = cbm_sms_table(); $o = cbm_line(); if ( cb_ivr_quiet() ) return;
	foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT id, dir, peer, body, media FROM $t WHERE dir IN ('rem','que') AND created_at <= %s ORDER BY created_at LIMIT 50", gmdate( 'Y-m-d H:i:s' ) ), ARRAY_A ) as $x ) {
		if ( ! $o[ 'rem' === $x['dir'] ? 'remind' : 'later' ] ) continue; if ( 'que' === $x['dir'] ) { cbm_line_que( $x ); continue; } if ( ! $wpdb->update( $t, array( 'dir' => 'rmd' ), array( 'id' => $x['id'], 'dir' => 'rem' ) ) ) continue; // it stays on Home until Done
		$n = cbm_ph_name( $x['peer'] ); $u = rawurlencode( $x['peer'] );
		cbm_push_notify( 'texts', "Call $n", $x['body'] ?: 'You asked to be reminded. ' . cbm_sms_pretty( $x['peer'] ), "/#i/$u", 'rem' . $x['peer'] );
	}
}
add_action( 'cbm_sched_tick', 'cbm_line_due', 42 );

/* ---------- a text comes in: automatic answers, minyan list ---------- */
function cbm_line_norm( $s ) { return trim( preg_replace( '/\s+/u', ' ', preg_replace( '/[^\p{L}\p{N}\s]+/u', ' ', mb_strtolower( (string) $s ) ) ) ); }
function cbm_line_reserved() { return array( 'stop', 'stopall', 'unsubscribe', 'cancel', 'end', 'quit', 'start', 'unstop', 'yes', 'no', 'help', 'info', 'give', 'donate', 'donation', 'ok', 'menu', 'back', 'exit', 'call me', 'callme', 'please call me', 'call me please' ); }
function cbm_line_candles() { $t = cb_ivr_times(); return false !== strpos( $t, 'Chabad dot org' ) ? ( 'Candle lighting times: ' . cbl( 'site' ) ) : $t; }
/** What to answer by itself: '' = nothing. */
function cbm_line_reply( $peer, $body ) {
	$o = cbm_line(); $n = cbm_line_norm( $body ); if ( '' === $n ) return ''; if ( '' !== $g = cbm_grp_word( $peer, $n ) ) return $g;
	if ( $o['minyan'] ) { $w = cbm_line_norm( $o['mword'] ); if ( $n === $w || $n === "$w off" ) { $on = $n === $w; cbm_line_member( $peer, $on ); return $on ? "You are on our minyan list. We will text you when we need you. To leave the list, text " . strtoupper( $w ) . ' OFF.' : 'You are off our minyan list.'; } }
	if ( $o['auto'] ) foreach ( $o['answers'] as $a ) if ( in_array( $n, array_map( 'cbm_line_norm', explode( ',', $a[0] ) ), true ) ) return cbm_live( $a[1], $peer );
	return '';
}
add_action( 'cbm_sms_in', function ( $peer, $body, $at ) {
	try {
		if ( time() - strtotime( "$at UTC" ) > HOUR_IN_SECONDS || ! preg_match( '/^\+1\d{10}$/', $peer ) ) return;
		if ( cbm_ask_in( $peer, $body ) || cbm_tmenu_in( $peer, $body ) ) return; // the answer to a question, a number after MENU (asks.php)
		if ( cbm_give_in( $peer, $body ) ) return; // a donation (give.php)
		if ( cbm_ask_words( $peer, $body ) ) return; // questions, MENU, CALL ME (asks.php)
		$r = cbm_line_reply( $peer, $body ); $k = 'cbm_auto_' . md5( $peer ); $c = (int) get_transient( $k );
		if ( '' !== $r && $c < 5 && ! cb_ivr_quiet() && cbm_sms_ready() ) { set_transient( $k, $c + 1, DAY_IN_SECONDS ); cbm_line_post( $peer, cbm_line_text( $r ), array(), 1 ); }
		$m = cbm_line_minyan(); if ( $m['call'] && isset( $m['call']['asked'][ $peer ] ) && empty( $m['call']['told'] ) && $m['yes'] >= $m['call']['need'] ) { $x = get_option( 'cbm_line_minyan' ); $x['call']['told'] = 1; update_option( 'cbm_line_minyan', $x, false ); cbm_push_notify( 'texts', 'You have your minyan', $m['yes'] . ' said yes.', '/#minyan', 'minyan', true ); }
	} catch ( Throwable $e ) { error_log( 'Chabad Line, answer: ' . $e->getMessage() ); }
}, 10, 3 );

/* ---------- minyan call: only people who signed up (texted the word, or were added after saying yes) ----------
 * Option cbm_line_minyan: members {number: time}, call {at, body, need, asked {number: 1}}. Who answered is read from their texts. */
function cbm_line_member( $p, $on ) { $m = (array) get_option( 'cbm_line_minyan', array() ); $m['members'] = $m['members'] ?? array(); if ( $on ) $m['members'][ $p ] = time(); else unset( $m['members'][ $p ] ); update_option( 'cbm_line_minyan', $m, false ); }
function cbm_line_yes( $s ) { if ( preg_match( '/^\s*(\x{1F44D}|\x{2705})/u', $s ) ) return 'yes'; $n = cbm_line_norm( $s ); return preg_match( '/^(yes|yeah|yep|yea|y|sure|coming|ok|okay|i can|i m coming|im coming|i ll be there|on my way|כן)\b/u', $n ) ? 'yes' : ( preg_match( '/^(no|nope|n|sorry|can t|cant|cannot|i can t|i cant|not|לא)\b/u', $n ) ? 'no' : '' ); }
function cbm_line_minyan() {
	global $wpdb; $m = (array) get_option( 'cbm_line_minyan', array() ) + array( 'members' => array(), 'call' => null ); $c = $m['call']; if ( $c && time() - $c['at'] > 12 * HOUR_IN_SECONDS ) $c = null; $o = array(); $yes = 0; $said = array();
	if ( $c ) foreach ( $wpdb->get_results( $wpdb->prepare( 'SELECT peer, body FROM ' . cbm_sms_table() . " WHERE dir = 'in' AND created_at >= %s ORDER BY created_at, id", gmdate( 'Y-m-d H:i:s', $c['at'] ) ), ARRAY_A ) as $x ) if ( isset( $c['asked'][ $x['peer'] ] ) && $a = cbm_line_yes( $x['body'] ) ) $said[ $x['peer'] ] = $a;
	$all = array_map( 'strval', array_keys( $m['members'] + ( $c ? $c['asked'] : array() ) ) ); $n = cbm_sms_names( $all );
	foreach ( $all as $p ) { $a = $c && isset( $c['asked'][ $p ] ) ? ( $said[ $p ] ?? 'wait' ) : ''; if ( 'yes' === $a ) $yes++; $o[] = array( 'peer' => $p, 'name' => $n[ $p ] ?? '', 'num' => cbm_sms_pretty( $p ), 'said' => $a, 'on' => isset( $m['members'][ $p ] ), 'stop' => cbm_line_stopped( $p ) ); }
	usort( $o, function ( $a, $b ) { $r = array( 'yes' => 0, 'wait' => 1, '' => 2, 'no' => 3 ); return $r[ $a['said'] ] - $r[ $b['said'] ] ?: strcasecmp( $a['name'] ?: 'zz' . $a['num'], $b['name'] ?: 'zz' . $b['num'] ); } );
	return array( 'list' => $o, 'call' => $c, 'yes' => $yes, 'ready' => cbm_sms_ready(), 'text' => cbm_line()['mtext'], 'word' => strtoupper( cbm_line()['mword'] ), 'need' => (int) cbm_line()['mneed'] );
}
function cbm_line_r_minyan( WP_REST_Request $req ) {
	if ( 'GET' === $req->get_method() ) return cbm_line_minyan(); $do = (string) $req['do']; $p = cbm_sms_e164( $req['peer'] );
	if ( ! cbm_line()['minyan'] ) return cbm_line_bad( 'Minyan request is turned off in Settings.' );
	if ( 'add' === $do || 'remove' === $do ) { if ( ! cbm_call_ok( $p ) ) return cbm_line_bad( 'That does not look like a phone number.' ); if ( 'add' === $do && count( (array) ( get_option( 'cbm_line_minyan', array() )['members'] ?? array() ) ) >= 60 ) return cbm_line_bad( 'The list is full (60 people).' ); cbm_line_member( $p, 'add' === $do ); return cbm_line_minyan(); }
	if ( 'close' === $do ) { $m = (array) get_option( 'cbm_line_minyan', array() ); unset( $m['call'] ); update_option( 'cbm_line_minyan', $m, false ); return cbm_line_minyan(); }
	if ( 'ask' !== $do && 'tell' !== $do ) return cbm_line_bad( 'This could not be done.' );
	if ( cb_ivr_quiet() ) return cbm_line_bad( 'Texts are off on Shabbat and Yom Tov.' ); if ( ! cbm_sms_ready() ) return cbm_line_bad( 'The phone companies have not approved texting from this number yet.' );
	$b = trim( sanitize_textarea_field( (string) $req['body'] ) ); if ( '' === $b || mb_strlen( $b ) > 400 ) return cbm_line_bad( '' === $b ? 'Write a message first.' : 'That is too long (400 letters at most).' );
	$s = cbm_line_minyan(); if ( get_transient( 'cbm_minyan_go' ) ) return cbm_line_bad( 'It is being sent now.' ); set_transient( 'cbm_minyan_go', 1, 60 );
	$to = array(); foreach ( $s['list'] as $x ) if ( ! $x['stop'] && ! cbm_line_blocked( $x['peer'] ) && ( 'ask' === $do ? $x['on'] : in_array( $x['said'], array( 'yes', 'wait' ), true ) ) ) $to[] = $x['peer'];
	if ( ! $to ) { delete_transient( 'cbm_minyan_go' ); return cbm_line_bad( 'There is no one to text.' ); } @set_time_limit( 150 ); $m = (array) get_option( 'cbm_line_minyan', array() );
	if ( 'ask' === $do ) { $m['call'] = array( 'at' => time(), 'body' => $b, 'need' => max( 1, min( 20, (int) $req['need'] ?: $s['need'] ) ), 'asked' => array_fill_keys( $to, 1 ) ); update_option( 'cbm_line_minyan', $m, false ); }
	$ok = 0; foreach ( $to as $p ) if ( ! is_wp_error( cbm_line_post( $p, cbm_line_text( $b ), array(), 1 ) ) ) $ok++; delete_transient( 'cbm_minyan_go' ); return array( 'sent' => $ok, 'of' => count( $to ) ) + cbm_line_minyan();
}

/* ---------- pause ----------
 * Option cbm_pauses: {id, ref, from, to} once (seconds) or {id, ref, days, f, t, skip} every week. ref = '' for every call, or one number of the phone menu ("main.k4").
 * While paused the caller hears it ring as always and then the answering machine; no phone rings (menu.php, cbm_menu_ring). */
function cbm_pauses() { return array_values( array_filter( (array) get_option( 'cbm_pauses', array() ), 'is_array' ) ); }
/** The time around $n: when it began and when it ends (or the next one, if none is going on); null = over. */
function cbm_pause_span( $x, DateTimeImmutable $n ) {
	$ts = $n->getTimestamp(); if ( '' === (string) ( $x['days'] ?? '' ) ) return $x['to'] > $ts ? array( (int) $x['from'], (int) $x['to'] ) : null;
	for ( $k = -1; $k < 9; $k++ ) {
		$d = $n->setTime( 12, 0 )->modify( "$k day" ); if ( false === strpos( $x['days'], $d->format( 'w' ) ) ) continue; list( $h, $m ) = explode( ':', $x['f'] ); list( $h2, $m2 ) = explode( ':', $x['t'] );
		$a = $d->setTime( (int) $h, (int) $m )->getTimestamp(); $b = ( $x['t'] > $x['f'] ? $d : $d->modify( '+1 day' ) )->setTime( (int) $h2, (int) $m2 )->getTimestamp();
		if ( $b > $ts && $b > (int) ( $x['skip'] ?? 0 ) ) return array( $a, $b );
	}
	return null;
}
/** Until when these calls are paused now; 0 = not paused. */
function cbm_pause_until( $ref = '', ?DateTimeImmutable $n = null ) {
	$n = $n ?: cbm_line_now(); $ts = $n->getTimestamp(); $e = '' === $ref && (int) cbm_line()['pause'] > $ts ? (int) cbm_line()['pause'] : 0;
	foreach ( cbm_pauses() as $x ) if ( $ref === (string) ( $x['ref'] ?? '' ) && ( $s = cbm_pause_span( $x, $n ) ) && $s[0] <= $ts ) $e = max( $e, $s[1] ); return $e;
}
function cbm_pause_list() { // for the app: what is paused now, then what comes
	$n = cbm_line_now(); $M = cbm_menu(); $o = array(); $l = cbm_pauses(); if ( (int) cbm_line()['pause'] > $n->getTimestamp() ) $l[] = array( 'id' => 'now', 'ref' => '', 'from' => 0, 'to' => (int) cbm_line()['pause'] );
	foreach ( $l as $x ) { $s = cbm_pause_span( $x, $n ); $i = '' === $x['ref'] ? null : cbm_menu_item( $M, $x['ref'] ); if ( ! $s || ( '' !== $x['ref'] && ! $i ) ) continue; $o[] = array( 'id' => $x['id'], 'ref' => $x['ref'], 'name' => $i ? $i['name'] : '', 'on' => $s[0] <= $n->getTimestamp(), 'from' => $s[0], 'to' => $s[1], 'days' => (string) ( $x['days'] ?? '' ), 'f' => (string) ( $x['f'] ?? '' ), 't' => (string) ( $x['t'] ?? '' ) ); }
	usort( $o, function ( $a, $b ) { return $a['from'] <=> $b['from']; } ); return $o;
}
function cbm_pause_new( $v ) { // checked; gives back the entry or throws
	$n = cbm_line_now(); $ref = (string) ( $v['ref'] ?? '' ); if ( '' !== $ref && ! cbm_menu_item( cbm_menu(), $ref ) ) throw new Exception( 'This number is no longer in the menu.' ); $x = array( 'id' => bin2hex( random_bytes( 4 ) ), 'ref' => $ref ); $for = (string) ( $v['for'] ?? '' );
	if ( '' !== $for ) { $x['from'] = $n->getTimestamp(); if ( 'morning' === $for ) $x['to'] = $n->modify( (int) $n->format( 'G' ) < 5 ? 'today' : 'tomorrow' )->setTime( 8, 0 )->getTimestamp(); elseif ( in_array( (int) $for, array( 30, 60, 120, 240 ), true ) ) $x['to'] = $x['from'] + 60 * (int) $for; else throw new Exception( 'Choose how long.' ); return $x; }
	if ( isset( $v['days'] ) ) { if ( ! preg_match( '/^0?1?2?3?4?5?6?$/', (string) $v['days'] ) || '' === (string) $v['days'] ) throw new Exception( 'Choose at least one day.' ); foreach ( array( 'f', 't' ) as $k ) if ( ! preg_match( '/^([01]\d|2[0-3]):[0-5]\d$/', (string) ( $v[ $k ] ?? '' ) ) ) throw new Exception( 'Please choose both times.' ); if ( $v['f'] === $v['t'] ) throw new Exception( 'It begins and ends at the same time.' ); return $x + array( 'days' => (string) $v['days'], 'f' => $v['f'], 't' => $v['t'] ); }
	foreach ( array( 'from', 'to' ) as $k ) { $s = (string) ( $v[ $k ] ?? '' ); if ( 'from' === $k && '' === $s ) { $x['from'] = $n->getTimestamp(); continue; } $d = preg_match( '/^\d{4}-\d\d-\d\dT\d\d:\d\d$/', $s ) ? date_create_immutable( $s, $n->getTimezone() ) : null; if ( ! $d ) throw new Exception( 'Please choose when it ends.' ); $x[ $k ] = $d->getTimestamp(); }
	if ( $x['to'] <= $x['from'] ) throw new Exception( 'It ends before it begins. Please check the times.' ); if ( $x['to'] <= $n->getTimestamp() ) throw new Exception( 'This time is already over.' ); if ( $x['to'] > $n->getTimestamp() + 366 * DAY_IN_SECONDS ) throw new Exception( 'At most a year ahead.' ); return $x;
}
function cbm_line_r_pause( WP_REST_Request $req ) {
	$do = (string) $req['do']; $id = (string) $req['id']; $n = cbm_line_now(); $zero = function () { $o = (array) get_option( 'cbm_line', array() ); if ( ! empty( $o['pause'] ) ) { $o['pause'] = 0; update_option( 'cbm_line', $o, true ); } };
	try {
		$new = null; if ( 'add' === $do ) $new = cbm_pause_new( (array) json_decode( (string) $req['v'], true ) ); elseif ( '' === $do && ! in_array( (string) $req['for'], array( '', '0' ), true ) ) $new = cbm_pause_new( array( 'for' => (string) $req['for'] ) );
		$stop = function ( $x ) use ( $n ) { $s = cbm_pause_span( $x, $n ); if ( ! $s || $s[0] > $n->getTimestamp() ) return $x; if ( '' === (string) ( $x['days'] ?? '' ) ) return null; $x['skip'] = $s[1]; return $x; }; // calls ring again; a weekly pause comes back the next time
		cbm_class_do( 'cbm_pauses', function ( $l ) use ( $do, $id, $new, $n, $stop ) {
			$l = array_values( array_filter( $l, function ( $x ) use ( $n ) { return is_array( $x ) && cbm_pause_span( $x, $n ); } ) );
			if ( $new ) { // a pause that starts now takes the place of the one going on for the same calls
				if ( ! isset( $new['days'] ) && $new['from'] <= $n->getTimestamp() ) $l = array_values( array_filter( $l, function ( $x ) use ( $new, $n ) { return $x['ref'] !== $new['ref'] || isset( $x['days'] ) || $x['from'] > $n->getTimestamp(); } ) );
				if ( count( $l ) >= 30 ) throw new Exception( 'There are 30 pauses, the limit. Delete one first.' ); $l[] = $new; return $l;
			}
			if ( 'del' === $do ) return array_values( array_filter( $l, function ( $x ) use ( $id ) { return $x['id'] !== $id; } ) );
			return array_values( array_filter( array_map( function ( $x ) use ( $do, $id, $stop ) { return ( 'resume' === $do ? $x['id'] === $id : '' === $x['ref'] ) ? $stop( $x ) : $x; }, $l ) ) );
		} );
		if ( $new ? '' === $new['ref'] && ! isset( $new['days'] ) && $new['from'] <= $n->getTimestamp() : ( '' === $do || 'now' === $id ) ) $zero();
	} catch ( Exception $e ) { return cbm_line_bad( $e->getMessage() ); }
	return cbm_line_state();
}
/** Waiting reminders and texts, for Settings. */
function cbm_line_waiting() {
	global $wpdb; $l = $wpdb->get_results( 'SELECT * FROM ' . cbm_sms_table() . " WHERE dir IN ('rem','que') ORDER BY created_at LIMIT 200", ARRAY_A ); $n = cbm_sms_names( array_column( $l, 'peer' ) ); $o = array();
	foreach ( $l as $x ) $o[] = array( 'peer' => $x['peer'], 'name' => ( $n[ $x['peer'] ] ?? '' ) ?: cbm_sms_pretty( $x['peer'] ) ) + cbm_sms_row( $x ); return $o;
}
add_action( 'rest_api_init', function () {
	foreach ( array( 'todo' => array( 'POST', 'cbm_line_r_todo' ), 'pause' => array( 'POST', 'cbm_line_r_pause' ), 'minyan' => array( 'GET, POST', 'cbm_line_r_minyan' ), 'times' => array( 'GET', function () { return cbm_line_times(); } ), 'week' => array( 'GET', function () { return cbm_line()['week'] ? cbm_line_week() : array(); } ) ) as $k => $r )
		register_rest_route( 'cbmail/v1', "/sms/$k", array( 'methods' => $r[0], 'callback' => $r[1], 'permission_callback' => 'cbm_can' ) );
} );
