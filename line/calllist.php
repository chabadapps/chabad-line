<?php
/**
 * Chabad Line: call lists: donors, a CiviCRM group, a pasted list. One person after another with their last gift, Call, and how it went.
 * Gifts and most phone numbers come from the donation forms (GiveWP), which are complete; CiviCRM adds its own people, phones and other gifts. Nothing is written to either.
 * Options (not autoloaded): cbm_cl = {id: name, at}; cbm_cl_<id> = people [{k, cid, name, peer, gift, st, at, note}]; cbm_cl_dnc = {number: time} "do not call again".
 */
if ( ! defined( 'ABSPATH' ) ) exit;

function cbm_cl_all() { $l = get_option( 'cbm_cl', array() ); return is_array( $l ) ? $l : array(); }
function cbm_cl_money( $n ) { return '$' . number_format( $n, fmod( $n, 1 ) ? 2 : 0 ); }
/** Everyone who could be called: {key: cid, name, peer, no, gifts {n, sum, first, last, amt}, groups, tags} */
function cbm_cl_people() {
	global $wpdb; $c = get_transient( 'cbm_cl_people' ); if ( is_array( $c ) ) return $c; $px = $wpdb->prefix; $o = array(); $by = array(); $txt = function ( $s ) { return trim( html_entity_decode( (string) $s, ENT_QUOTES, 'UTF-8' ) ); };
	$add = function ( &$g, $amt, $day, $again = false ) { $g = $g ?: array( 'n' => 0, 'sum' => 0, 'first' => $day, 'last' => '', 'amt' => 0, 'tl' => '', 'ta' => 0 ); if ( ! $again && $day >= $g['tl'] ) { $g['tl'] = $day; $g['ta'] = $amt; } /* tl, ta: the last gift that is not the next payment of a monthly one */ $g['n']++; $g['sum'] += $amt; if ( $day < $g['first'] ) $g['first'] = $day; if ( $day >= $g['last'] ) { $g['last'] = $day; $g['amt'] = $amt; } };
	if ( cbm_civi() ) {
		foreach ( \Civi\Api4\Contact::get( false )->addSelect( 'id', 'display_name', 'do_not_phone', 'contact_type', 'created_date' )->addWhere( 'is_deleted', '=', false )->addWhere( 'is_deceased', '=', false )->setLimit( 0 )->execute() as $x ) $o[ 'c' . $x['id'] ] = array( 'cid' => (int) $x['id'], 'name' => $txt( $x['display_name'] ), 'peer' => '', 'new' => 'Individual' === ( $x['contact_type'] ?? '' ) ? substr( (string) ( $x['created_date'] ?? '' ), 0, 10 ) : '', 'no' => (bool) $x['do_not_phone'], 'gifts' => null, 'groups' => array(), 'tags' => array() );
		foreach ( \Civi\Api4\Phone::get( false )->addSelect( 'contact_id', 'phone' )->addOrderBy( 'is_primary', 'DESC' )->setLimit( 0 )->execute() as $x ) { $k = 'c' . $x['contact_id']; $p = cbm_sms_e164( $x['phone'] ); if ( isset( $o[ $k ] ) && ! $o[ $k ]['peer'] && cbm_call_ok( $p ) ) $o[ $k ]['peer'] = $p; }
		foreach ( \Civi\Api4\Email::get( false )->addSelect( 'contact_id', 'email' )->setLimit( 0 )->execute() as $x ) if ( isset( $o[ 'c' . $x['contact_id'] ] ) ) $by[ strtolower( trim( $x['email'] ) ) ] = $by[ strtolower( trim( $x['email'] ) ) ] ?? 'c' . $x['contact_id'];
		$rec = array(); foreach ( \Civi\Api4\Contribution::get( false )->addSelect( 'contact_id', 'total_amount', 'receive_date', 'source', 'contribution_recur_id' )->addWhere( 'contribution_status_id:name', '=', 'Completed' )->addWhere( 'is_test', '=', false )->addOrderBy( 'receive_date', 'ASC' )->setLimit( 0 )->execute() as $x ) if ( isset( $o[ 'c' . $x['contact_id'] ] ) && 0 !== stripos( (string) $x['source'], 'Give' ) ) $add( $o[ 'c' . $x['contact_id'] ]['gifts'], (float) $x['total_amount'], substr( (string) $x['receive_date'], 0, 10 ), ! empty( $x['contribution_recur_id'] ) && 1 < ( $rec[ $x['contribution_recur_id'] ] = ( $rec[ $x['contribution_recur_id'] ] ?? 0 ) + 1 ) ); // those from the forms are counted below
		foreach ( \Civi\Api4\Group::get( false )->addSelect( 'id' )->addWhere( 'is_active', '=', true )->execute() as $g ) foreach ( \Civi\Api4\Contact::get( false )->addSelect( 'id' )->addWhere( 'groups', 'IN', array( $g['id'] ) )->setLimit( 0 )->execute() as $x ) if ( isset( $o[ 'c' . $x['id'] ] ) ) $o[ 'c' . $x['id'] ]['groups'][] = (int) $g['id'];
		foreach ( \Civi\Api4\EntityTag::get( false )->addSelect( 'entity_id', 'tag_id' )->addWhere( 'entity_table', '=', 'civicrm_contact' )->setLimit( 0 )->execute() as $x ) if ( isset( $o[ 'c' . $x['entity_id'] ] ) ) $o[ 'c' . $x['entity_id'] ]['tags'][] = (int) $x['tag_id'];
	}
	if ( $wpdb->get_var( "SHOW TABLES LIKE '{$px}give_donors'" ) ) {
		$key = array(); foreach ( $wpdb->get_results( "SELECT id, email, name, phone FROM {$px}give_donors", ARRAY_A ) as $d ) {
			$k = $by[ strtolower( trim( $d['email'] ) ) ] ?? 'd' . $d['id']; $key[ $d['id'] ] = $k; if ( ! isset( $o[ $k ] ) ) $o[ $k ] = array( 'cid' => 0, 'name' => $txt( $d['name'] ), 'peer' => '', 'no' => false, 'gifts' => null, 'groups' => array(), 'tags' => array() );
			$p = cbm_sms_e164( $d['phone'] ); if ( ! $o[ $k ]['peer'] && cbm_call_ok( $p ) ) $o[ $k ]['peer'] = $p; }
		foreach ( $wpdb->get_results( "SELECT p.ID, p.post_status st, LEFT(p.post_date, 10) d, MAX(IF(m.meta_key = '_give_payment_donor_id', m.meta_value, NULL)) who, MAX(IF(m.meta_key = '_give_payment_total', m.meta_value, NULL)) amt, MAX(IF(m.meta_key = '_give_payment_mode', m.meta_value, NULL)) mode, MAX(IF(m.meta_key IN ('_give_payment_donor_phone', 'phone_1') AND m.meta_value <> '', m.meta_value, NULL)) ph
			FROM {$wpdb->posts} p JOIN {$px}give_donationmeta m ON m.donation_id = p.ID WHERE p.post_type = 'give_payment' AND p.post_status IN ('publish', 'give_subscription') GROUP BY p.ID ORDER BY p.post_date DESC", ARRAY_A ) as $x ) {
			$k = $key[ $x['who'] ] ?? ''; if ( ! $k || 'live' !== $x['mode'] ) continue; $add( $o[ $k ]['gifts'], (float) $x['amt'], $x['d'], 'give_subscription' === $x['st'] ); $p = cbm_sms_e164( $x['ph'] ); if ( ! $o[ $k ]['peer'] && cbm_call_ok( $p ) ) $o[ $k ]['peer'] = $p; }
	}
	set_transient( 'cbm_cl_people', $o, 600 ); return $o;
}
/** Who belongs to a choice: gave = all donors, y1 = in the last 12 months, lap = gave before, not in the last 12 months, big = $1,000 and more altogether, all, g<ID>, t<ID>. */
function cbm_cl_in( $x, $src ) {
	$y = gmdate( 'Y-m-d', strtotime( '-1 year' ) ); $g = $x['gifts']; $n = (int) substr( $src, 1 );
	if ( 'all' === $src ) return true; if ( 'gave' === $src ) return (bool) $g; if ( 'y1' === $src ) return $g && $g['last'] >= $y; if ( 'lap' === $src ) return $g && $g['last'] < $y; if ( 'big' === $src ) return $g && $g['sum'] >= 1000;
	return preg_match( '/^g\d+$/', $src ) ? in_array( $n, $x['groups'], true ) : ( preg_match( '/^t\d+$/', $src ) ? in_array( $n, $x['tags'], true ) : false );
}
function cbm_cl_sources() {
	$s = array( 'gave' => 'All donors', 'y1' => 'Gave in the last 12 months', 'lap' => 'Gave before, not in the last 12 months', 'big' => 'Gave $1,000 or more altogether', 'all' => 'Everyone' );
	if ( cbm_civi() ) { foreach ( \Civi\Api4\Group::get( false )->addSelect( 'id', 'title' )->addWhere( 'is_active', '=', true )->execute() as $g ) $s[ 'g' . $g['id'] ] = 'Group: ' . $g['title']; foreach ( \Civi\Api4\Tag::get( false )->addSelect( 'id', 'name', 'label' )->execute() as $g ) $s[ 't' . $g['id'] ] = 'Tag: ' . ( ( $g['label'] ?? '' ) ?: $g['name'] ); }
	$o = array(); foreach ( $s as $k => $l ) { $a = 0; $b = 0; foreach ( cbm_cl_people() as $x ) if ( cbm_cl_in( $x, $k ) ) { $b++; if ( $x['peer'] ) $a++; } if ( $b ) $o[] = array( 'id' => $k, 'l' => $l, 'n' => $a, 'of' => $b ); }
	return $o;
}
function cbm_cl_gift( $g ) { return $g ? 'Last gift ' . cbm_cl_money( $g['amt'] ) . ', ' . wp_date( 'F j, Y', strtotime( $g['last'] . ' 12:00 UTC' ), new DateTimeZone( 'UTC' ) ) . ( $g['n'] > 1 ? ' · ' . $g['n'] . ' gifts, ' . cbm_cl_money( $g['sum'] ) . ' altogether' : '' ) : ''; }
function cbm_cl_index() {
	$o = array(); foreach ( cbm_cl_all() as $id => $x ) { $l = (array) get_option( "cbm_cl_$id", array() ); $o[] = array( 'id' => (string) $id, 'name' => $x['name'], 'at' => $x['at'], 'n' => count( $l ), 'left' => count( array_filter( $l, function ( $y ) { return '' === $y['st']; } ) ) ); }
	return array_reverse( $o );
}
function cbm_cl_make( $name, $src, $typed ) {
	$l = array(); $seen = array(); $dnc = (array) get_option( 'cbm_cl_dnc', array() ); $own = array( cbm_call_tail( cb_ivr_opt( 'ring' ) ), cbm_call_tail( cbm_sms_cred()['TWILIO_PHONE_NUMBER'] ?? '' ) );
	$put = function ( $k, $cid, $n, $p, $gift ) use ( &$l, &$seen, $dnc, $own ) {
		if ( ! cbm_call_ok( $p ) || isset( $dnc[ $p ] ) || cbm_line_blocked( $p ) || in_array( cbm_call_tail( $p ), $own, true ) ) return;
		if ( isset( $seen[ $p ] ) ) { $i = $seen[ $p ]; if ( $n && false === mb_stripos( $l[ $i ]['name'], $n ) && 2 > substr_count( $l[ $i ]['name'], ' / ' ) ) $l[ $i ]['name'] .= " / $n"; if ( ! $l[ $i ]['gift'] ) $l[ $i ]['gift'] = $gift; return; } // one phone in the family: one call
		$seen[ $p ] = count( $l ); $l[] = array( 'k' => $k, 'cid' => $cid, 'name' => $n ?: cbm_sms_pretty( $p ), 'peer' => $p, 'gift' => $gift, 'st' => '', 'at' => 0, 'note' => '' ); };
	if ( $src ) { $all = array_filter( cbm_cl_people(), function ( $x ) use ( $src ) { if ( $x['no'] || ! $x['peer'] ) return false; foreach ( $src as $s ) if ( cbm_cl_in( $x, $s ) ) return true; return false; } ); uasort( $all, function ( $a, $b ) { return strcmp( $b['gifts']['last'] ?? '', $a['gifts']['last'] ?? '' ) ?: strcasecmp( $a['name'], $b['name'] ); } ); foreach ( $all as $k => $x ) $put( (string) $k, $x['cid'], $x['name'], $x['peer'], cbm_cl_gift( $x['gifts'] ) ); }
	foreach ( preg_split( '/\R/', $typed ) as $i => $r ) if ( preg_match( '/(\+?[\d(][\d\s().+-]{8,})/', $r, $m ) && $p = cbm_sms_e164( $m[1] ) ) $put( "x$i", 0, trim( sanitize_text_field( str_replace( $m[1], '', $r ) ), " \t,;:-" ) ?: ( cbm_sms_names( array( $p ) )[ $p ] ?? '' ), $p, '' );
	if ( ! $l ) return cbm_line_bad( 'No one with a phone number was found for this list.' ); if ( count( $l ) > 500 ) return cbm_line_bad( 'That is ' . count( $l ) . ' people. A list can have 500 at most.' );
	do $id = 'l' . bin2hex( random_bytes( 4 ) ); while ( isset( cbm_cl_all()[ $id ] ) ); $a = cbm_cl_all(); $a[ $id ] = array( 'name' => $name, 'at' => time() ); add_option( "cbm_cl_$id", $l, '', false ); update_option( 'cbm_cl', $a, false ); return $id;
}
function cbm_cl_get( $id ) { $a = cbm_cl_all(); return isset( $a[ $id ] ) ? array( 'id' => $id, 'name' => $a[ $id ]['name'], 'items' => array_map( function ( $x ) { return $x + array( 'num' => cbm_sms_pretty( $x['peer'] ) ); }, array_values( (array) get_option( "cbm_cl_$id", array() ) ) ) ) : cbm_line_bad( 'This list was not found.', 404 ); }
function cbm_cl_r( WP_REST_Request $q ) {
	global $wpdb; if ( ! cbm_line()['lists'] ) return cbm_line_bad( 'Call lists are turned off in Settings.' ); $id = (string) $q['id']; $all = cbm_cl_all();
	if ( 'GET' === $q->get_method() ) {
		if ( $q['src'] ) return cbm_cl_sources(); if ( '' === $id ) return cbm_cl_index(); if ( '' === (string) $q['peer'] ) return cbm_cl_get( $id );
		$p = (string) $q['peer']; $n = array(); foreach ( $wpdb->get_results( $wpdb->prepare( 'SELECT dir, body, created_at FROM ' . cbm_sms_table() . " WHERE peer = %s AND dir IN ('nte', 'ain') ORDER BY created_at DESC, id DESC LIMIT 3", $p ), ARRAY_A ) as $x ) $n[] = array( 'at' => str_replace( ' ', 'T', $x['created_at'] ) . 'Z', 'body' => 'ain' === $x['dir'] ? (string) ( json_decode( $x['body'], true )['s'] ?? '' ) : $x['body'] );
		return array( 'peer' => $p, 'brief' => cbm_line_brief( $p ), 'notes' => $n );
	}
	$do = (string) $q['do'];
	if ( 'make' === $do ) {
		$n = mb_substr( trim( sanitize_text_field( (string) $q['name'] ) ), 0, 60 ); if ( '' === $n ) return cbm_line_bad( 'Give the list a name first.' ); if ( count( $all ) >= 30 ) return cbm_line_bad( 'There are already 30 lists. Delete one first.' );
		$r = cbm_cl_make( $n, array_slice( array_filter( explode( ',', (string) $q['src'] ) ), 0, 20 ), mb_substr( (string) $q['typed'], 0, 40000 ) ); return is_wp_error( $r ) ? $r : cbm_cl_get( $r );
	}
	if ( ! isset( $all[ $id ] ) ) return cbm_line_bad( 'This list was not found.', 404 );
	if ( 'del' === $do ) { unset( $all[ $id ] ); update_option( 'cbm_cl', $all, false ); delete_option( "cbm_cl_$id" ); return cbm_cl_index(); }
	if ( 'mark' !== $do ) return cbm_line_bad( 'This could not be done.' ); $st = (string) $q['st']; if ( ! in_array( $st, array( '', 'ok', 'msg', 'na', 'skip', 'dnc' ), true ) ) return cbm_line_bad( 'This could not be saved.' );
	$l = array_values( (array) get_option( "cbm_cl_$id", array() ) ); $i = array_search( (string) $q['peer'], array_column( $l, 'peer' ), true ); if ( false === $i ) return cbm_line_bad( 'This person is not on the list.', 404 );
	$b = trim( sanitize_textarea_field( (string) $q['note'] ) ); if ( mb_strlen( $b ) > 1500 ) return cbm_line_bad( 'That note is too long.' );
	if ( '' !== $b ) { cbm_line_row( 'nte', $l[ $i ]['peer'], $all[ $id ]['name'] . ': ' . $b, 'note', time(), cbm_line()['civi'] ? 0 : -1 ); $l[ $i ]['note'] = $b; }
	$d = (array) get_option( 'cbm_cl_dnc', array() ); if ( 'dnc' === $st ) $d[ $l[ $i ]['peer'] ] = time(); elseif ( 'dnc' === $l[ $i ]['st'] ) unset( $d[ $l[ $i ]['peer'] ] ); update_option( 'cbm_cl_dnc', $d, false );
	$l[ $i ]['st'] = $st; $l[ $i ]['at'] = $st ? time() : 0; update_option( "cbm_cl_$id", $l, false ); return cbm_cl_get( $id );
}
add_action( 'rest_api_init', function () { register_rest_route( 'cbmail/v1', '/sms/lists', array( 'methods' => 'GET, POST', 'callback' => 'cbm_cl_r', 'permission_callback' => 'cbm_can' ) ); } );
