<?php
/**
 * Chabad Line: group texts. A group = people who agreed to get texts: they texted the group's word, or were added after saying yes (the texting registration covers only them).
 * Everyone gets a text of their own, with {first} as their first name, and answers only to us. Rows dir "grp" (who = the group): in the person's conversation, not in the list of Messages until they answer.
 * Options: cbm_grp {id: {name, word, at}}; cbm_grp_<id> {number: {n, at}}; cbm_grp_log_<id> [{b, at, body, n, pic}] newest first; waiting: cbm_grp_q {b: {g, at}} and cbm_grp_q_<b> {g, body, pic, to: [[number, first name]], late}.
 * Sent in the background one after another, 8 AM to 9 PM, never on Shabbat or Yom Tov. STOP, blocked numbers and "no texts" in CiviCRM are respected.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

function cbm_grp_opt( $o ) { wp_cache_delete( $o, 'options' ); return (array) get_option( $o, array() ); }
function cbm_grp_all() { return (array) get_option( 'cbm_grp', array() ); }
function cbm_grp_people( $id ) { return (array) get_option( "cbm_grp_$id", array() ); }
/** Last word was STOP, or "no SMS" is checked in CiviCRM: {number: true}. */
function cbm_grp_stops() {
	global $wpdb; $o = array(); foreach ( $wpdb->get_results( 'SELECT peer, UPPER(TRIM(body)) w FROM ' . cbm_sms_table() . " WHERE dir IN ('in','tin','del') AND UPPER(TRIM(body)) IN ('STOP','STOPALL','UNSUBSCRIBE','CANCEL','END','QUIT','START','UNSTOP','YES') ORDER BY created_at, id", ARRAY_A ) as $x ) if ( in_array( $x['w'], array( 'START', 'UNSTOP', 'YES' ), true ) ) unset( $o[ $x['peer'] ] ); else $o[ $x['peer'] ] = true;
	if ( cbm_civi() ) foreach ( \Civi\Api4\Phone::get( false )->addSelect( 'phone' )->addWhere( 'contact_id.do_not_sms', '=', true )->addWhere( 'contact_id.is_deleted', '=', false )->setLimit( 0 )->execute() as $x ) if ( $p = cbm_sms_e164( (string) $x['phone'] ) ) $o[ $p ] = true; return $o;
}
/** "Rabbi Levi Cohen" = Rabbi Levi, "Mrs. Chana Cohen" = Chana, "Avi Test / Chana Test" = Avi. */
function cbm_grp_first( $n ) {
	$w = preg_split( '/\s+/u', trim( explode( ' / ', (string) $n )[0] ), -1, PREG_SPLIT_NO_EMPTY ); if ( ! $w || preg_match( '/\d/', $w[0] ) ) return '';
	if ( preg_match( '/^(rabbi|rebbetzin|cantor)\.?$/iu', $w[0] ) ) return isset( $w[1] ) ? $w[0] . ' ' . $w[1] : ''; while ( $w && preg_match( '/^(mr|mrs|ms|miss|dr|prof)\.?$/iu', $w[0] ) ) array_shift( $w ); return isset( $w[0] ) && mb_strlen( $w[0] ) > 1 ? rtrim( $w[0], ',' ) : '';
}
function cbm_grp_fill( $b, $f ) { return trim( '' !== $f ? str_replace( '{first}', $f, $b ) : preg_replace( '/[ \t]*\{first\}/', '', $b ) ); }
/** Curly quotes and long dashes would make every text cost double or more. */
function cbm_grp_plain( $s ) { return strtr( $s, array( '’' => "'", '‘' => "'", '“' => '"', '”' => '"', '–' => '-', '—' => '-', '…' => '...', "\u{00A0}" => ' ', "\u{2011}" => '-', "\u{202F}" => ' ' ) ); }
function cbm_grp_ok( DateTimeImmutable $n ) { $h = (int) $n->format( 'G' ); return $h >= 8 && $h < 21 && ! cb_ivr_quiet( $n ); }

/** Someone texts the word of a group: on the list; the word and OFF: off it. */
function cbm_grp_word( $peer, $n ) {
	if ( ! cbm_line()['groups'] ) return ''; foreach ( cbm_grp_all() as $id => $g ) { $w = $g['word']; if ( '' === $w || ( $n !== $w && $n !== "$w off" ) ) continue; $on = $n === $w;
		cbm_class_do( "cbm_grp_$id", function ( $l ) use ( $peer, $on ) { if ( $on && ( isset( $l[ $peer ] ) || count( $l ) < 500 ) ) $l[ $peer ] = ( $l[ $peer ] ?? array() ) + array( 'n' => '', 'at' => time(), 'how' => 'word' ); if ( ! $on ) unset( $l[ $peer ] ); return $l; } );
		return $on ? "{$GLOBALS['cbl']['org']}: You will get our texts for {$g['name']}. Message frequency varies. Msg & data rates may apply. Reply HELP for help or STOP to opt out." : "{$GLOBALS['cbl']['org']}: You will not get our texts for {$g['name']} anymore."; }
	return '';
}

/* ---------- sending ---------- */
function cbm_grp_run() {
	if ( 'cli' !== PHP_SAPI ) return 0; global $wpdb; $t = cbm_sms_table(); if ( ! is_dir( cbm_sms_pic_dir() ) ) mkdir( cbm_sms_pic_dir(), 0700 ); $lock = fopen( cbm_sms_pic_dir() . '/groups.lock', 'c' ); if ( ! $lock || ! flock( $lock, LOCK_EX | LOCK_NB ) ) return 0; $sent = 0; $from = cbm_sms_e164( cbm_sms_cred()['TWILIO_PHONE_NUMBER'] ?? '' );
	foreach ( cbm_grp_opt( 'cbm_grp_q' ) as $b => $m ) {
		if ( $m['at'] > time() + 30 ) continue;
		if ( time() - $m['at'] > 3 * HOUR_IN_SECONDS ) { $q = cbm_grp_opt( "cbm_grp_q_$b" ); $c = count( $q['to'] ?? array() ); cbm_grp_done( $b, array() ); if ( $c ) { $n = $q['n'] - $c; cbm_class_do( "cbm_grp_log_{$m['g']}", function ( $l ) use ( $b, $n ) { foreach ( $l as $i => $y ) if ( $y['b'] === $b ) $l[ $i ]['n'] = $n; return $l; } ); cbm_push_notify( 'texts', 'A group text was not sent to everyone', 1 === $c ? 'One person did not get it, and it is too late to send it now.' : "$c people did not get it, and it is too late to send it now.", '/#groups/' . $m['g'], 'grp' . $b ); } continue; } // "tonight at 8" does not go out tomorrow
		try { $stops = cbm_grp_stops(); } catch ( Throwable $e ) { error_log( 'Chabad Line, group text: ' . $e->getMessage() ); break; } $row = 0; $i = 0;
		while ( true ) {
			if ( 0 === $i++ % 10 ) wp_cache_delete( 'alloptions', 'options' ); // turned off in the middle?
			if ( ! cbm_line()['groups'] || ! cbm_grp_ok( cbm_line_now() ) ) break; $q = cbm_grp_opt( "cbm_grp_q_$b" ); if ( empty( $q['to'] ) ) { cbm_grp_done( $b, $q ); break; }
			list( $p, $f ) = array_shift( $q['to'] ); if ( ! update_option( "cbm_grp_q_$b", $q, false ) ) break; // taken off first, so nobody gets it twice
			if ( isset( $stops[ $p ] ) || cbm_line_blocked( $p ) ) continue; $body = cbm_line_text( cbm_give_fill( cbm_grp_fill( $q['body'], $f ), $p ) ); $a = array( 'To' => $p, 'From' => $from, 'Body' => $body, 'StatusCallback' => cbm_sms_hook( 'status' ) );
			if ( $q['pic'] ) { $pf = cbm_sms_pic_file( substr( $q['pic']['id'], 6 ) ); if ( $pf ) touch( $pf ); $a['MediaUrl'] = ( cbl( 'api' ) . 'cbmail/v1/sms/pic/' ) . substr( $q['pic']['id'], 6 ); }
			$d = cbm_sms_api( 'POST', '/Messages.json', $a ); $bad = is_wp_error( $d ); $code = $bad ? (int) ( $d->get_error_data()['code'] ?? 0 ) : 0;
			$wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO $t (sid, dir, peer, body, media, status, error, is_read, who, created_at) VALUES (%s, 'grp', %s, %s, %s, %s, %d, 1, %s, %s)", $bad ? 'L' . bin2hex( random_bytes( 16 ) ) : $d['sid'], $p, $body, wp_json_encode( $q['pic'] ? array( $q['pic'] ) : array() ), $bad ? 'failed' : $d['status'], $code, $q['g'], current_time( 'mysql', true ) ) );
			if ( ! $bad ) { $sent++; $row = 0; } elseif ( ! in_array( $code, array( 21610, 21614, 21211, 21612, 21408 ), true ) && ++$row >= 3 ) { cbm_grp_done( $b, array( 'late' => 0 ) + $q ); cbm_push_notify( 'texts', 'A group text stopped', count( $q['to'] ) . ' people did not get it. ' . $d->get_error_message(), '/#groups/' . $q['g'], 'grp' . $b ); break; } // not one person's number: something is wrong
			usleep( (int) apply_filters( 'cbm_grp_wait', 200000 ) );
		}
	}
	flock( $lock, LOCK_UN ); return $sent;
}
function cbm_grp_done( $b, $q ) {
	delete_option( "cbm_grp_q_$b" ); cbm_class_do( 'cbm_grp_q', function ( $l ) use ( $b ) { unset( $l[ $b ] ); return $l; } );
	if ( ! empty( $q['late'] ) && $g = cbm_grp_all()[ $q['g'] ?? '' ] ?? null ) cbm_push_notify( 'texts', 'Your text to ' . $g['name'] . ' was sent', wp_html_excerpt( $q['body'], 120, '…' ), '/#groups/' . $q['g'], 'grp' . $b );
}
add_action( 'cbm_sched_tick', 'cbm_grp_run', 43 );

/* ---------- in the app ---------- */
function cbm_grp_index() { $o = array(); foreach ( cbm_grp_all() as $id => $g ) $o[] = array( 'id' => (string) $id, 'name' => $g['name'], 'word' => strtoupper( $g['word'] ), 'n' => count( cbm_grp_people( $id ) ), 'last' => cbm_grp_log( $id )[0]['at'] ?? 0 ); usort( $o, function ( $a, $b ) { return $b['last'] - $a['last'] ?: strcasecmp( $a['name'], $b['name'] ); } ); return $o; }
function cbm_grp_log( $id ) { return (array) get_option( "cbm_grp_log_$id", array() ); }
function cbm_grp_get( $id ) {
	global $wpdb; $t = cbm_sms_table(); $g = cbm_grp_all()[ $id ] ?? null; if ( ! $g ) return cbm_line_bad( 'This group was not found.', 404 ); $l = cbm_grp_people( $id ); $peers = array_map( 'strval', array_keys( $l ) ); $n = cbm_sms_names( $peers ); $stops = cbm_grp_stops(); $o = array(); $queue = cbm_grp_opt( 'cbm_grp_q' );
	foreach ( $l as $p => $x ) { $p = (string) $p; $nm = ( $n[ $p ] ?? '' ) ?: $x['n']; $o[] = array( 'peer' => $p, 'name' => $nm, 'num' => cbm_sms_pretty( $p ), 'first' => cbm_grp_first( $nm ), 'stop' => isset( $stops[ $p ] ), 'block' => cbm_line_blocked( $p ) ); }
	usort( $o, function ( $a, $b ) { return strcasecmp( $a['name'] ?: 'zz' . $a['num'], $b['name'] ?: 'zz' . $b['num'] ); } ); $log = array(); $until = null;
	foreach ( array_slice( cbm_grp_log( $id ), 0, 12 ) as $s ) {
		$e = array( 'b' => $s['b'], 'at' => $s['at'], 'body' => $s['body'], 'pic' => ! empty( $s['pic'] ), 'n' => $s['n'], 'left' => isset( $queue[ $s['b'] ] ) ? count( cbm_grp_opt( "cbm_grp_q_{$s['b']}" )['to'] ?? array() ) : 0, 'ok' => 0, 'go' => 0, 'no' => 0, 're' => array() );
		if ( $s['at'] <= time() ) {
			$a = gmdate( 'Y-m-d H:i:s', $s['at'] - 5 ); $z = $until ?: '2999-01-01'; $until = $a; $to = array();
			foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT peer, status FROM $t WHERE dir = 'grp' AND who = %s AND created_at >= %s AND created_at < %s", $id, $a, $z ), ARRAY_A ) as $x ) { $to[ $x['peer'] ] = 1; $e[ in_array( $x['status'], array( 'delivered', 'read' ), true ) ? 'ok' : ( in_array( $x['status'], array( 'failed', 'undelivered' ), true ) ? 'no' : 'go' ) ]++; }
			if ( $to ) { $w = min( $z, gmdate( 'Y-m-d H:i:s', $s['at'] + 7 * DAY_IN_SECONDS ) ); foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT peer, body, media, created_at FROM $t WHERE dir = 'in' AND created_at >= %s AND created_at < %s ORDER BY created_at, id LIMIT 1000", $a, $w ), ARRAY_A ) as $x ) if ( isset( $to[ $x['peer'] ] ) ) $e['re'][ $x['peer'] ] = array( 'peer' => $x['peer'], 'name' => ( $n[ $x['peer'] ] ?? '' ) ?: ( $l[ $x['peer'] ]['n'] ?? '' ) ?: cbm_sms_pretty( $x['peer'] ), 'body' => '' !== trim( $x['body'] ) ? $x['body'] : 'Sent a picture or file', 'at' => str_replace( ' ', 'T', $x['created_at'] ) . 'Z' ); $e['re'] = array_values( array_reverse( $e['re'] ) ); }
		}
		$log[] = $e;
	}
	return array( 'id' => (string) $id, 'name' => $g['name'], 'word' => strtoupper( $g['word'] ), 'people' => $o, 'log' => $log, 'ready' => cbm_sms_ready(), 'now' => cbm_grp_ok( cbm_line_now() ), 'times' => array_values( array_filter( cbm_line_times(), function ( $x ) { return cbm_grp_ok( ( new DateTimeImmutable( "@{$x['t']}" ) )->setTimezone( new DateTimeZone( cbl( 'tz' ) ) ) ); } ) ) );
}
function cbm_grp_name( $q, $id = '' ) { // name and word, checked: array or WP_Error
	$n = mb_substr( trim( sanitize_text_field( (string) $q['name'] ) ), 0, 40 ); $w = cbm_line_norm( $q['word'] ); if ( '' === $n ) return cbm_line_bad( 'Give the group a name first.' ); if ( '' === $w ) return array( $n, '' );
	if ( ! preg_match( '/^[\p{L}\p{N}]{3,20}$/u', $w ) || in_array( $w, cbm_line_reserved(), true ) ) return cbm_line_bad( 'Please choose one other word to join, 3 to 20 letters.' ); $used = array( cbm_line_norm( cbm_line()['mword'] ) ); foreach ( cbm_line()['answers'] as $a ) foreach ( explode( ',', $a[0] ) as $z ) $used[] = cbm_line_norm( $z ); foreach ( cbm_grp_all() as $k => $g ) if ( (string) $k !== $id ) $used[] = $g['word'];
	return in_array( $w, $used, true ) ? cbm_line_bad( 'This word is already used. Please choose another.' ) : array( $n, $w );
}
function cbm_grp_add( $id, $src, $typed ) {
	$new = array(); $own = array( cbm_call_tail( cbm_sms_cred()['TWILIO_PHONE_NUMBER'] ?? '' ) ); $put = function ( $p, $n ) use ( &$new, $own ) { if ( cbm_call_ok( $p ) && ! in_array( cbm_call_tail( $p ), $own, true ) && empty( $new[ $p ] ) ) $new[ $p ] = $n; };
	if ( $src ) { $no = array(); if ( cbm_civi() ) foreach ( \Civi\Api4\Contact::get( false )->addSelect( 'id' )->addWhere( 'do_not_sms', '=', true )->setLimit( 0 )->execute() as $x ) $no[ (int) $x['id'] ] = 1; foreach ( cbm_cl_people() as $x ) if ( $x['peer'] && ! isset( $no[ $x['cid'] ] ) ) foreach ( $src as $s ) if ( cbm_cl_in( $x, $s ) ) { $put( $x['peer'], $x['name'] ); break; } }
	foreach ( preg_split( '/\R/', $typed ) as $r ) if ( preg_match( '/(\+?[\d(][\d\s().+-]{8,})/', $r, $m ) && $p = cbm_sms_e164( $m[1] ) ) $put( $p, trim( sanitize_text_field( str_replace( $m[1], '', $r ) ), " \t,;:-" ) );
	if ( ! $new ) return cbm_line_bad( 'No one with a phone number was found.' ); $l = cbm_grp_people( $id ); if ( count( $l + $new ) > 500 ) return cbm_line_bad( 'A group can have 500 people at most. This would make ' . count( $l + $new ) . '.' ); $c = count( array_diff_key( $new, $l ) );
	cbm_class_do( "cbm_grp_$id", function ( $l ) use ( $new ) { foreach ( $new as $p => $n ) { $l[ $p ] = $l[ $p ] ?? array( 'n' => '', 'at' => time(), 'how' => 'added' ); if ( '' !== $n ) $l[ $p ]['n'] = $n; } return $l; } ); return $c;
}
function cbm_grp_r( WP_REST_Request $q ) {
	if ( ! cbm_line()['groups'] && 'cancel' !== $q['do'] ) return cbm_line_bad( 'Group texts are turned off in Settings.' ); $id = (string) $q['id']; $all = cbm_grp_all(); if ( 'GET' === $q->get_method() ) return $q['src'] ? cbm_cl_sources() : ( '' === $id ? cbm_grp_index() : cbm_grp_get( $id ) );
	$do = (string) $q['do'];
	if ( 'make' === $do ) { if ( count( $all ) >= 30 ) return cbm_line_bad( 'There are already 30 groups. Delete one first.' ); $n = cbm_grp_name( $q ); if ( is_wp_error( $n ) ) return $n; do $id = 'g' . bin2hex( random_bytes( 3 ) ); while ( isset( $all[ $id ] ) ); cbm_class_do( 'cbm_grp', function ( $l ) use ( $id, $n ) { $l[ $id ] = array( 'name' => $n[0], 'word' => $n[1], 'at' => time() ); return $l; } ); return cbm_grp_get( $id ); }
	if ( ! isset( $all[ $id ] ) ) return cbm_line_bad( 'This group was not found.', 404 );
	if ( 'edit' === $do ) { $n = cbm_grp_name( $q, $id ); if ( is_wp_error( $n ) ) return $n; cbm_class_do( 'cbm_grp', function ( $l ) use ( $id, $n ) { $l[ $id ] = array( 'name' => $n[0], 'word' => $n[1] ) + $l[ $id ]; return $l; } ); return cbm_grp_get( $id ); }
	if ( 'add' === $do ) { if ( '1' !== (string) $q['ok'] ) return cbm_line_bad( 'Only add people who agreed to get texts from Chabad. Please check the box.' ); $c = cbm_grp_add( $id, array_slice( array_filter( explode( ',', (string) $q['src'] ) ), 0, 20 ), mb_substr( (string) $q['typed'], 0, 40000 ) ); return is_wp_error( $c ) ? $c : array( 'added' => $c ) + cbm_grp_get( $id ); }
	if ( 'remove' === $do ) { $p = (string) $q['peer']; cbm_class_do( "cbm_grp_$id", function ( $l ) use ( $p ) { unset( $l[ $p ] ); return $l; } ); return cbm_grp_get( $id ); }
	if ( 'cancel' === $do ) { $b = (string) $q['b']; $x = cbm_grp_opt( "cbm_grp_q_$b" ); if ( ( $x['g'] ?? '' ) !== $id ) return cbm_line_bad( 'It was already sent.' ); cbm_grp_done( $b, array() ); $any = count( $x['to'] ) < $x['n']; cbm_class_do( "cbm_grp_log_$id", function ( $l ) use ( $b, $any, $x ) { foreach ( $l as $i => $y ) if ( $y['b'] === $b ) { if ( $any ) $l[ $i ]['n'] = $x['n'] - count( $x['to'] ); else unset( $l[ $i ] ); } return array_values( $l ); } ); return cbm_grp_get( $id ); }
	if ( 'del' === $do ) { foreach ( cbm_grp_opt( 'cbm_grp_q' ) as $b => $m ) if ( $m['g'] === $id ) cbm_grp_done( $b, array() ); cbm_class_do( 'cbm_grp', function ( $l ) use ( $id ) { unset( $l[ $id ] ); return $l; } ); delete_option( "cbm_grp_$id" ); delete_option( "cbm_grp_log_$id" ); return cbm_grp_index(); }
	if ( 'send' !== $do ) return cbm_line_bad( 'This could not be done.' );
	if ( ! cbm_sms_ready() ) return cbm_line_bad( 'The phone companies have not approved texting from this number yet.' ); $b = cbm_grp_plain( trim( sanitize_textarea_field( (string) $q['body'] ) ) ); if ( '' === $b || mb_strlen( $b ) > 900 ) return cbm_line_bad( '' === $b ? 'Write a message first.' : 'That is too long (900 letters at most).' );
	if ( false !== strpos( $b, '{give}' ) && ! cbm_give_on() ) return cbm_line_bad( 'Donations are turned off in Settings.' );
	$k = preg_match( '/^[a-f0-9]{12}$/', (string) $q['key'] ) ? (string) $q['key'] : bin2hex( random_bytes( 6 ) ); wp_cache_delete( "cbm_grp_log_$id", 'options' ); foreach ( cbm_grp_log( $id ) as $y ) if ( $y['b'] === $k ) return array( 'to' => $y['n'] ) + cbm_grp_get( $id ); // the same tap, sent again on a weak connection
	$at = (int) $q['at'] ?: time(); $late = $at > time() + 60; if ( $at > time() + YEAR_IN_SECONDS || $at < time() - 60 || ! cbm_grp_ok( ( new DateTimeImmutable( "@$at" ) )->setTimezone( new DateTimeZone( cbl( 'tz' ) ) ) ) ) return cbm_line_bad( 'Group texts go out from 8 AM to 9 PM, not on Shabbat or Yom Tov. Please choose another time.' );
	$hit = function ( $l ) use ( $id, $late, $at ) { foreach ( $l as $m ) if ( $m['g'] === $id && ( ! $late || abs( $m['at'] - $at ) < 1800 ) && $m['at'] <= $at + 1800 ) return true; return false; }; $wait = 0; $queue = cbm_grp_opt( 'cbm_grp_q' ); if ( $hit( $queue ) ) return cbm_line_bad( 'Another text to this group is waiting or being sent now.' ); foreach ( $queue as $z => $m ) if ( abs( $m['at'] - $at ) < DAY_IN_SECONDS ) $wait += count( cbm_grp_opt( "cbm_grp_q_$z" )['to'] ?? array() );
	$to = array(); foreach ( cbm_grp_get( $id )['people'] as $x ) if ( ! $x['stop'] && ! $x['block'] ) $to[] = array( $x['peer'], $x['first'] ); if ( ! $to ) return cbm_line_bad( 'There is no one to text.' );
	global $wpdb; if ( count( $to ) + $wait + (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . cbm_sms_table() . " WHERE dir = 'grp' AND created_at > %s", gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS ) ) ) > 1000 ) return cbm_line_bad( 'That would be more than 1,000 group texts in one day, the limit.' );
	$pics = cbm_sms_pics_in( $q->get_file_params() ); if ( is_wp_error( $pics ) ) return $pics; if ( count( $pics ) > 1 ) return cbm_line_bad( 'One picture at most.' );
	if ( ! add_option( "cbm_grp_q_$k", array( 'g' => $id, 'body' => $b, 'pic' => $pics[0] ?? null, 'to' => $to, 'n' => count( $to ), 'late' => $late ? 1 : 0 ), '', false ) ) return array( 'to' => count( $to ) ) + cbm_grp_get( $id );
	$no = false; cbm_class_do( "cbm_grp_log_$id", function ( $l ) use ( $k, $at, $b, $to, $pics ) { array_unshift( $l, array( 'b' => $k, 'at' => $at, 'body' => $b, 'n' => count( $to ), 'pic' => $pics ? 1 : 0 ) ); usort( $l, function ( $a, $c ) { return $c['at'] - $a['at']; } ); return array_slice( $l, 0, 50 ); } );
	cbm_class_do( 'cbm_grp_q', function ( $l ) use ( $k, $id, $at, $hit, &$no ) { if ( $hit( $l ) ) $no = true; else $l[ $k ] = array( 'g' => $id, 'at' => $at ); return $l; } ); // two devices at once: only one goes
	if ( $no ) { delete_option( "cbm_grp_q_$k" ); cbm_class_do( "cbm_grp_log_$id", function ( $l ) use ( $k ) { return array_values( array_filter( $l, function ( $y ) use ( $k ) { return $y['b'] !== $k; } ) ); } ); return cbm_line_bad( 'Another text to this group is waiting or being sent now.' ); }
	if ( ! $late ) cbm_class_bg( 'cbm_grp_run();' ); return array( 'to' => count( $to ) ) + cbm_grp_get( $id );
}
add_action( 'rest_api_init', function () { register_rest_route( 'cbmail/v1', '/sms/groups', array( 'methods' => 'GET, POST', 'callback' => 'cbm_grp_r', 'permission_callback' => 'cbm_can' ) ); } );
