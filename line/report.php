<?php
/**
 * Chabad Line: the week by email. Monday from 8 AM (after Yom Tov when Monday is one), last Monday to Sunday, looks like the Chabad Stats email.
 * Settings: report (on or off), reportto (the address). Option cbm_line_report = the Monday it was last sent for. "Send this week’s now" in Settings sends the last 7 days.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

/** Everything about the days $f to before $t (local midnights). */
function cbm_rp_data( DateTimeImmutable $f, DateTimeImmutable $t ) {
	global $wpdb; $z = new DateTimeZone( 'UTC' ); $c = array( 'days' => array(), 'talk' => 0, 'who' => array(), 'hour' => array() ); for ( $d = $f; $d < $t; $d = $d->modify( '+1 day' ) ) $c['days'][ $d->format( 'Y-m-d' ) ] = array_fill_keys( array( 'in', 'miss', 'vm', 'out', 'tin', 'tout' ), 0 );
	foreach ( $wpdb->get_results( $wpdb->prepare( 'SELECT dir, peer, status, error, created_at FROM ' . cbm_sms_table() . " WHERE dir IN ('in','out','grp','cin','cal') AND created_at >= %s AND created_at < %s", $f->setTimezone( $z )->format( 'Y-m-d H:i:s' ), $t->setTimezone( $z )->format( 'Y-m-d H:i:s' ) ), ARRAY_A ) as $x ) {
		$at = ( new DateTimeImmutable( $x['created_at'], $z ) )->setTimezone( $f->getTimezone() ); $d = &$c['days'][ $at->format( 'Y-m-d' ) ]; if ( 'blocked' === $x['status'] || cbm_line_blocked( $x['peer'] ) ) { unset( $d ); continue; }
		if ( 'in' === $x['dir'] ) $d['tin']++; elseif ( 'out' === $x['dir'] || 'grp' === $x['dir'] ) $d['tout']++; elseif ( 'cal' === $x['dir'] ) $d['out']++;
		else { $d['in']++; $h = (int) $at->format( 'G' ); $c['hour'][ $h ] = ( $c['hour'][ $h ] ?? 0 ) + 1; if ( 'missed' === $x['status'] ) $d['miss']++; if ( 'voicemail' === $x['status'] ) $d['vm']++; }
		if ( 'done' === $x['status'] ) $c['talk'] += (int) $x['error']; if ( 'grp' !== $x['dir'] && 'private' !== $x['peer'] ) $c['who'][ $x['peer'] ] = ( $c['who'][ $x['peer'] ] ?? 0 ) + 1; unset( $d );
	}
	arsort( $c['who'] ); return $c;
}
/** Who called or texted this week and heard nothing back since: [[name, what, when]]. */
function cbm_rp_wait( DateTimeImmutable $f, DateTimeImmutable $t ) {
	global $wpdb; $z = new DateTimeZone( 'UTC' ); $o = array(); $last = array(); $say = array( 'missed' => 'Missed call', 'voicemail' => 'Voicemail', 'received' => 'Text' );
	foreach ( $wpdb->get_results( $wpdb->prepare( 'SELECT dir, peer, status, body, created_at FROM ' . cbm_sms_table() . " WHERE dir IN ('in','out','cin','cal') AND peer <> 'private' AND created_at >= %s ORDER BY created_at, id", $f->setTimezone( $z )->format( 'Y-m-d H:i:s' ) ), ARRAY_A ) as $x ) {
		if ( in_array( $x['status'], array( 'blocked', 'calling' ), true ) ) continue; if ( 'in' === $x['dir'] && in_array( strtoupper( trim( $x['body'] ) ), array( 'STOP', 'START', 'YES', 'NO', 'HELP' ), true ) ) continue; $last[ $x['peer'] ] = $x; } $done = cbm_rp_done();
	foreach ( $last as $p => $x ) if ( isset( $say[ $x['status'] ] ) && in_array( $x['dir'], array( 'in', 'cin' ), true ) && ( $done[ $p ] ?? 0 ) < strtotime( $x['created_at'] . ' UTC' ) && ! cbm_line_blocked( $p ) && ( $at = new DateTimeImmutable( $x['created_at'], $z ) ) < $t ) $o[] = array( cbm_ph_name( (string) $p ), $say[ $x['status'] ], $at->setTimezone( $f->getTimezone() )->format( 'l, g:i A' ) );
	return $o;
}
/** Taken care of another way: {number: time}. Set with "Done" in Recents. */
function cbm_rp_done() { return (array) get_option( 'cbm_wait_done', array() ); }
/** Missed calls and voicemails nobody has answered since: {row: 1}, one for each person, the last 30 days. */
function cbm_rp_open() {
	global $wpdb; $o = array(); $last = array(); $done = cbm_rp_done();
	foreach ( $wpdb->get_results( $wpdb->prepare( 'SELECT id, dir, peer, status, created_at FROM ' . cbm_sms_table() . " WHERE dir IN ('out','cin','cal') AND peer <> 'private' AND created_at >= %s ORDER BY created_at, id", gmdate( 'Y-m-d H:i:s', time() - 30 * DAY_IN_SECONDS ) ), ARRAY_A ) as $x ) if ( ! in_array( $x['status'], array( 'blocked', 'class' ), true ) ) $last[ $x['peer'] ] = $x;
	foreach ( $last as $p => $x ) if ( 'cin' === $x['dir'] && in_array( $x['status'], array( 'missed', 'voicemail' ), true ) && ( $done[ $p ] ?? 0 ) < strtotime( $x['created_at'] . ' UTC' ) ) $o[ (int) $x['id'] ] = 1; return $o;
}
/** What was done in the last 7, 30 or 90 days, also by each helper. */
function cbm_rp_r_act( WP_REST_Request $q ) {
	$d = in_array( (int) $q['d'], array( 7, 30, 90 ), true ) ? (int) $q['d'] : 7; $t = cbm_line_now()->setTime( 0, 0 )->modify( '+1 day' ); $f = $t->modify( "-$d days" ); $c = cbm_rp_data( $f, $t ); $p = cbm_rp_data( $f->modify( "-$d days" ), $f ); $sum = function ( $r, $k ) { return array_sum( array_column( $r['days'], $k ) ); }; $tile = array(); global $wpdb; $z = new DateTimeZone( 'UTC' ); $a = $f->setTimezone( $z )->format( 'Y-m-d H:i:s' );
	foreach ( array( 'in' => 'Calls in', 'out' => 'Calls out', 'tin' => 'Texts in', 'tout' => 'Texts out', 'miss' => 'Missed', 'vm' => 'Voicemails' ) as $k => $l ) $tile[] = array( $l, $sum( $c, $k ), $sum( $p, $k ) );
	$who = array( '' => array( 0, 0, 0 ) ); foreach ( cbm_line()['team'] ? cbs_staff() : array() as $id => $x ) $who[ (string) $id ] = array( 0, 0, 0 );
	foreach ( $wpdb->get_results( $wpdb->prepare( 'SELECT who, dir, COUNT(*) n, SUM( IF( dir = %s, error, 0 ) ) s FROM ' . cbm_sms_table() . " WHERE dir IN ('out','cal') AND created_at >= %s GROUP BY who, dir", 'cal', $a ), ARRAY_A ) as $x ) { $w = (string) $x['who']; $who[ $w ] = $who[ $w ] ?? array( 0, 0, 0 ); $who[ $w ][ 'cal' === $x['dir'] ? 0 : 1 ] = (int) $x['n']; if ( 'cal' === $x['dir'] ) $who[ $w ][2] = (int) $x['s']; }
	$team = array(); foreach ( $who as $id => $x ) $team[] = array( 'name' => cbs_name( (string) $id ), 'calls' => $x[0], 'texts' => $x[1], 'min' => (int) round( $x[2] / 60 ) ); $top = array(); foreach ( array_slice( $c['who'], 0, 5, true ) as $k => $n ) if ( $n > 1 ) $top[] = array( 'peer' => (string) $k, 'name' => cbm_ph_name( (string) $k ), 'n' => $n );
	$day = array(); foreach ( $c['days'] as $k => $x ) $day[] = array( $k, $x['in'] + $x['out'], $x['tin'] + $x['tout'] ); $g = null; if ( cbm_line()['give'] ) $g = $wpdb->get_row( $wpdb->prepare( 'SELECT COUNT(*) n, COALESCE( SUM(cents), 0 ) c FROM ' . cbm_give_t() . " WHERE st = 'paid' AND done >= %s", $a ), ARRAY_A );
	return array( 'd' => $d, 'tiles' => $tile, 'talk' => (int) round( $c['talk'] / 60 ), 'people' => count( $c['who'] ), 'team' => $team, 'top' => $top, 'days' => $day, 'wait' => count( cbm_rp_open() ), 'gifts' => $g ? array( (int) $g['n'], cbm_give_money( (int) $g['c'] ) ) : null );
}
add_action( 'rest_api_init', function () {
	register_rest_route( 'cbmail/v1', '/sms/activity', array( 'methods' => 'GET', 'permission_callback' => 'cbm_can', 'callback' => 'cbm_rp_r_act' ) );
	register_rest_route( 'cbmail/v1', '/sms/done', array( 'methods' => 'POST', 'permission_callback' => 'cbs_can', 'callback' => function ( $q ) { $p = cbm_sms_e164( $q['peer'] ); if ( ! $p ) return cbm_line_bad( 'This number was not found.' ); $l = cbm_rp_done(); if ( '1' === (string) $q['on'] ) $l[ $p ] = time(); else unset( $l[ $p ] ); update_option( 'cbm_wait_done', array_filter( $l, function ( $t ) { return $t > time() - 60 * DAY_IN_SECONDS; } ), false ); return array( 'ok' => true ); } ) );
} );
function cbm_rp_cost( DateTimeImmutable $f, DateTimeImmutable $t ) { // what Twilio charged; null when it does not answer
	$d = cbm_sms_api( 'GET', '/Usage/Records.json?Category=totalprice&StartDate=' . $f->format( 'Y-m-d' ) . '&EndDate=' . $t->modify( '-1 day' )->format( 'Y-m-d' ), null, 10 ); return is_wp_error( $d ) || ! isset( $d['usage_records'][0]['price'] ) ? null : (float) $d['usage_records'][0]['price'];
}
function cbm_rp_extra( DateTimeImmutable $f, DateTimeImmutable $t ) { // classes and group texts
	$in = function ( $at ) use ( $f, $t ) { return $at >= $f->getTimestamp() && $at < min( $t->getTimestamp(), time() ); }; $k = array(); $g = array();
	foreach ( cbm_class_all() as $x ) if ( $in( $x['at'] ) && ! empty( $x['over'] ) ) { $n = count( (array) $x['came'] ); $k[] = array( $x['title'], $n . ( 1 === $n ? ' person' : ' people' ) ); }
	foreach ( cbm_grp_all() as $id => $y ) foreach ( cbm_grp_log( $id ) as $x ) if ( $in( $x['at'] ) ) $g[] = array( $y['name'], $x['n'] . ( 1 === (int) $x['n'] ? ' person' : ' people' ) ); return array( $k, $g );
}
function cbm_rp_html( $a ) { // $a: label, c, p (the week before), wait, cost, class, group, names
	$e = 'esc_html'; $sum = function ( $r, $k ) { return array_sum( array_column( $r['days'], $k ) ); }; $c = $a['c']; $p = $a['p']; $td = 'padding:5px 4px;border-bottom:1px solid #f0f0f0';
	$tile = function ( $t, $k ) use ( $sum, $c, $p ) { $n = $sum( $c, $k ); $b = $sum( $p, $k ); return '<td width="25%" style="padding:4px" valign="top"><div style="border:1px solid #e3e3e3;border-radius:10px;padding:10px 4px;text-align:center"><div style="font-size:12px;color:#666">' . $t . '</div><div style="font-size:24px;font-weight:600;color:#222">' . number_format( $n ) . '</div><div style="font-size:11px;color:#767676">Before: ' . number_format( $b ) . '</div></div></td>'; };
	$h3 = function ( $t ) { return '<h3 style="font-size:16px;color:#861f41;margin:22px 0 6px">' . $t . '</h3>'; }; $list = function ( $t, $l ) use ( $e, $h3 ) { if ( ! $l ) return ''; $h = $h3( $t ) . '<table width="100%" cellpadding="0" cellspacing="0" style="font-size:13px">'; foreach ( $l as $x ) $h .= '<tr><td style="padding:5px 0;border-bottom:1px solid #f0f0f0">' . $e( $x[0] ) . '</td><td align="right" style="padding:5px 0 5px 8px;border-bottom:1px solid #f0f0f0;color:#555">' . $e( $x[1] ) . '</td></tr>'; return $h . '</table>'; };
	$h = '<div style="background:#f6f8fc;padding:16px 8px"><table align="center" width="100%" cellpadding="0" cellspacing="0" style="max-width:640px;background:#fff;border-radius:14px;font:14px/1.45 -apple-system,Segoe UI,Roboto,Helvetica,Arial,sans-serif;color:#222"><tr><td style="padding:22px 20px"><div style="height:4px;background:linear-gradient(90deg,#861f41,#f26b21);border-radius:2px;margin:-8px 0 16px"></div><div style="font-size:13px;color:#666">Your week on the phone</div><h1 style="margin:2px 0 0;font-size:22px;color:#861f41">Chabad Line</h1><div style="color:#444">' . $e( $a['label'] ) . '</div>';
	$h .= '<table width="100%" cellpadding="0" cellspacing="0" style="margin:16px 0 0"><tr>' . $tile( 'Calls in', 'in' ) . $tile( 'Calls out', 'out' ) . $tile( 'Texts in', 'tin' ) . $tile( 'Texts out', 'tout' ) . '</tr></table>';
	if ( $a['wait'] ) $h .= $list( 'Still waiting for an answer (' . count( $a['wait'] ) . ')', array_merge( array_map( function ( $x ) { return array( $x[0], $x[1] . ', ' . $x[2] ); }, array_slice( $a['wait'], 0, 12 ) ), count( $a['wait'] ) > 12 ? array( array( 'and ' . ( count( $a['wait'] ) - 12 ) . ' more', '' ) ) : array() ) );
	$l = array(); $m = $sum( $c, 'miss' ); $v = $sum( $c, 'vm' ); $l[] = array( 'Missed calls', number_format( $m ) ); $l[] = array( 'Voicemails', number_format( $v ) ); if ( $c['talk'] ) { $q = max( 1, (int) round( $c['talk'] / 60 ) ); $l[] = array( 'Time on the phone', $q < 60 ? "$q min" : intdiv( $q, 60 ) . ' h ' . $q % 60 . ' min' ); } $l[] = array( 'People you were in touch with', number_format( count( $c['who'] ) ) );
	if ( array_sum( $c['hour'] ) >= 5 ) { arsort( $c['hour'] ); $x = (int) key( $c['hour'] ); $l[] = array( 'Busiest hour for calls', gmdate( 'g A', $x * 3600 ) . ' to ' . gmdate( 'g A', ( $x + 1 ) * 3600 ) ); } if ( null !== $a['cost'] ) $l[] = array( 'Charged by Twilio', '$' . number_format( $a['cost'], 2 ) ); $h .= $list( 'The week', $l );
	$h .= $h3( 'Day by day' ) . '<table width="100%" cellpadding="0" cellspacing="0" style="font-size:13px"><tr style="color:#666;font-size:12px" valign="bottom"><td style="padding:4px">Day</td>'; foreach ( array( 'Calls in', 'Missed', 'Voice mail', 'Calls out', 'Texts in', 'Texts out' ) as $x ) $h .= '<td align="right" style="padding:4px">' . str_replace( ' ', '<br>', $x ) . '</td>'; $h .= '</tr>';
	foreach ( $c['days'] as $d => $x ) { $h .= '<tr><td style="' . $td . '">' . ( new DateTime( $d ) )->format( 'D j' ) . '</td>'; foreach ( array( 'in', 'miss', 'vm', 'out', 'tin', 'tout' ) as $k ) $h .= '<td align="right" style="' . $td . ( $x[ $k ] ? '' : ';color:#767676' ) . '">' . $x[ $k ] . '</td>'; $h .= '</tr>'; } $h .= '</table>';
	$h .= $list( 'Most in touch', $a['names'] ) . $list( 'Classes by phone', $a['class'] ) . $list( 'Group texts', $a['group'] );
	return $h . ( '<p style="text-align:center;margin:26px 0 8px"><a href="' . cbl( 'url/' ) . '" style="display:inline-block;background:#861f41;color:#fff;text-decoration:none;padding:12px 22px;border-radius:24px;font-weight:600">Open Chabad Line</a></p><p style="color:#767676;font-size:11px;text-align:center">To change the address or stop this email, open Settings in Chabad Line.</p></td></tr></table></div>' );
}
function cbm_rp_send( DateTimeImmutable $f, DateTimeImmutable $t, $now = false ) { // true, false (did not go out) or null (nothing happened that week)
	cbm_ph_sync(); $c = cbm_rp_data( $f, $t ); list( $k, $g ) = cbm_rp_extra( $f, $t ); if ( ! $now && ! array_sum( array_map( 'array_sum', $c['days'] ) ) && ! $k && ! $g ) return null; $n = array(); foreach ( array_slice( $c['who'], 0, 5, true ) as $p => $x ) if ( $x > 1 ) $n[] = array( cbm_ph_name( (string) $p ), "$x calls and texts" );
	$l = $f->format( 'M j' ) . ' to ' . $t->modify( '-1 day' )->format( 'M j, Y' ); $h = cbm_rp_html( array( 'label' => $l, 'c' => $c, 'p' => cbm_rp_data( $f->modify( '-7 days' ), $f ), 'wait' => cbm_rp_wait( $f, $t ), 'cost' => cbm_rp_cost( $f, $t ), 'class' => $k, 'group' => $g, 'names' => $n ) );
	return (bool) wp_mail( cbm_line()['reportto'], "Chabad Line: your week, $l", $h, array( 'Content-Type: text/html; charset=UTF-8', ( 'From: ' . cbl( 'from' ) ) ) );
}
add_action( 'cbm_sched_tick', function () {
	try {
		if ( ! cbm_line()['report'] || cb_ivr_quiet() ) return; $n = cbm_line_now(); $m = $n->modify( 'monday this week' )->setTime( 0, 0 ); if ( $n < $m->setTime( 8, 0 ) || $n >= $m->modify( '+3 days' ) || get_option( 'cbm_line_report' ) === $m->format( 'Y-m-d' ) ) return;
		if ( ! update_option( 'cbm_line_report', $m->format( 'Y-m-d' ), false ) ) return; // marked first, so it never goes out twice
		if ( false === cbm_rp_send( $m->modify( '-7 days' ), $m ) ) error_log( 'Chabad Line: the weekly email did not go out' );
	} catch ( Throwable $e ) { error_log( 'Chabad Line, weekly email: ' . $e->getMessage() ); }
}, 98 );
add_action( 'rest_api_init', function () { register_rest_route( 'cbmail/v1', '/sms/report', array( 'methods' => 'POST', 'permission_callback' => 'cbm_can', 'callback' => function () {
	if ( get_transient( 'cbm_rp_now' ) ) return cbm_line_bad( 'It was just sent. Please wait a minute.' ); set_transient( 'cbm_rp_now', 1, 60 ); $t = cbm_line_now()->setTime( 0, 0 )->modify( '+1 day' ); return cbm_rp_send( $t->modify( '-7 days' ), $t, true ) ? array( 'to' => cbm_line()['reportto'] ) : cbm_line_bad( 'The email could not be sent. Please try again.', 502 );
} ) ); } );
