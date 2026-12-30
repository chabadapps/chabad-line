<?php
/**
 * Chabad Line: names from the owner's phone contacts. Option cbm_sms_book = {number: name}, not autoloaded.
 * Only names and numbers, only for this app: never copied into CiviCRM. A name in CiviCRM comes first.
 * Android gives a web app only the contacts the person picks (no "allow all"), so a whole list comes from an exported .vcf file, read on the phone.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

function cbm_sms_book() { return (array) get_option( 'cbm_sms_book', array() ); }
/** list = [[name, number], ...] adds; do=clear removes all. */
function cbm_sms_r_book( WP_REST_Request $req ) {
	if ( 'clear' === $req['do'] ) { delete_option( 'cbm_sms_book' ); return array( 'count' => 0 ); }
	$l = json_decode( (string) $req['list'], true ); if ( ! is_array( $l ) ) return new WP_Error( 'cbm', 'The contacts could not be read.', array( 'status' => 400 ) );
	$b = cbm_sms_book(); $new = array();
	foreach ( array_slice( $l, 0, 20000 ) as $x ) {
		if ( ! is_array( $x ) || ! is_string( $x[0] ?? null ) || ! is_string( $x[1] ?? null ) ) continue;
		$n = mb_substr( trim( sanitize_text_field( $x[0] ) ), 0, 80 ); $p = cbm_sms_e164( $x[1] );
		if ( '' === $n || ! $p || preg_match( '/^\+1[01]/', $p ) || isset( $new[ $p ] ) || cbm_sms_e164( $n ) === $p ) continue;
		$new[ $p ] = $n;
	}
	if ( ! $new ) return new WP_Error( 'cbm', 'No names with a phone number were found.', array( 'status' => 400 ) );
	$b = array_slice( $new + $b, 0, 20000, true ); update_option( 'cbm_sms_book', $b, false );
	return array( 'added' => count( $new ), 'count' => count( $b ) );
}
/** Fill in the numbers that have no name. */
function cbm_sms_book_fill( $names, $peers ) {
	$b = null; foreach ( $peers as $p ) if ( empty( $names[ $p ] ) ) { $b = $b ?? cbm_sms_book(); if ( isset( $b[ $p ] ) ) $names[ $p ] = $b[ $p ]; }
	return $names;
}
function cbm_sms_book_find( $q ) {
	$o = array(); $d = preg_replace( '/\D/', '', $q );
	foreach ( cbm_sms_book() as $p => $n ) if ( false !== mb_stripos( $n, $q ) || ( strlen( $d ) > 2 && false !== strpos( $p, $d ) ) ) { $o[] = array( 'peer' => (string) $p, 'num' => cbm_sms_pretty( $p ), 'name' => $n ); if ( count( $o ) > 11 ) break; }
	return $o;
}
add_action( 'rest_api_init', function () { register_rest_route( 'cbmail/v1', '/sms/book', array( 'methods' => 'POST', 'callback' => 'cbm_sms_r_book', 'permission_callback' => 'cbm_can' ) ); } );
