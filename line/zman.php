<?php
/** Chabad Line: candle lighting and the end of Shabbat for this ZIP code, from Chabad.org. The last good answer is kept. Without it, menu.php still knows which days are Shabbat and Yom Tov, and keeps quiet from 2 PM the day before until midnight. */
if ( ! defined( 'ABSPATH' ) ) exit;
function cb_zman_fetch() {
	$zip = preg_replace( '/\D/', '', (string) cbl_o( 'zip' ) ); if ( 5 !== strlen( $zip ) ) return array(); $d = get_transient( "cbl_zman_$zip" ); if ( is_array( $d ) ) return $d;
	$old = get_option( 'cbl_zman_last' ); $old = is_array( $old ) && ( $old['zip'] ?? '' ) === $zip ? $old : array(); if ( get_transient( 'cbl_zman_wait' ) ) return $old;
	$tz = new DateTimeZone( cbl( 'tz' ) ); $a = new DateTime( 'today', $tz ); $b = ( clone $a )->modify( '+14 days' );
	$r = wp_remote_get( "https://www.chabad.org/webservices/zmanim/zmanim/Get_Zmanim?locationid=$zip&locationtype=2&tdate=" . $a->format( 'm/d/Y' ) . '&startdate=' . $a->format( 'm/d/Y' ) . '&enddate=' . $b->format( 'm/d/Y' ), array( 'timeout' => 12, 'headers' => array( 'Accept' => 'application/json' ) ) );
	$j = is_wp_error( $r ) ? null : json_decode( wp_remote_retrieve_body( $r ), true ); $days = array();
	foreach ( (array) ( $j['Days'] ?? array() ) as $x ) {
		$t = DateTime::createFromFormat( 'n/j/Y', (string) $x['DisplayDate'], $tz ); if ( ! $t ) continue; $z = array();
		foreach ( (array) $x['TimeGroups'] as $g ) { $i = $g['Items'][0] ?? null; foreach ( (array) $g['Items'] as $y ) if ( ! empty( $y['Default'] ) ) { $i = $y; break; } if ( $i ) $z[ ! empty( $g['EssentialZmanType'] ) ? $g['EssentialZmanType'] : $g['ZmanType'] ] = array( 'time' => (string) $i['Zman'] ); }
		$days[] = array( 'ymd' => $t->format( 'Y-m-d' ), 'dow' => $t->format( 'w' ), 'p' => trim( (string) ( $x['Parsha'] ?? '' ) ), 'h' => trim( (string) ( $x['HolidayName'] ?? '' ) ), 'z' => $z );
	}
	$w = array( '', '' ); for ( $i = count( $days ) - 1; $i >= 0; $i-- ) { if ( '6' === $days[ $i ]['dow'] ) $w = array( $days[ $i ]['p'], $days[ $i ]['h'] ); list( $days[ $i ]['week_parsha'], $days[ $i ]['week_holiday'] ) = $w; } // the reading of the coming Shabbat
	if ( ! $days ) { set_transient( 'cbl_zman_wait', 1, 600 ); return $old; }
	$d = array( 'zip' => $zip, 'days' => $days ); set_transient( "cbl_zman_$zip", $d, 6 * HOUR_IN_SECONDS ); update_option( 'cbl_zman_last', $d, false ); return $d;
}
add_action( 'cbm_sched_tick', 'cb_zman_fetch', 1 );
