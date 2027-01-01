<?php
/** Chabad Line: a notice when someone signs in on a phone or computer, and no more notifications on one that signed out. */
if ( ! defined( 'ABSPATH' ) ) exit;

/** Where the notice goes: the main email address of this app. */
function cbs_in_to() { $to = function_exists( 'cbl' ) ? (string) cbl( 'email' ) : ''; return is_email( $to ) ? $to : (string) get_option( 'admin_email' ); }
/** "Android phone, Chrome", as far as the browser tells. */
function cbs_in_device( $ua ) {
	$ua = (string) $ua; $d = ''; foreach ( array( 'iPhone' => 'iPhone', 'iPad' => 'iPad', 'Android' => 'Android phone', 'Windows' => 'Windows computer', 'Macintosh' => 'Mac', 'CrOS' => 'Chromebook', 'Linux' => 'Linux computer' ) as $k => $n ) if ( false !== strpos( $ua, $k ) ) { $d = 'Android' === $k && false === strpos( $ua, 'Mobile' ) ? 'Android tablet' : $n; break; }
	$b = ''; foreach ( array( 'SamsungBrowser' => 'Samsung Internet', 'Edg' => 'Edge', 'OPR/' => 'Opera', 'CriOS' => 'Chrome', 'FxiOS' => 'Firefox', 'Firefox' => 'Firefox', 'Chrome' => 'Chrome', 'Safari' => 'Safari' ) as $k => $n ) if ( false !== strpos( $ua, $k ) ) { $b = $n; break; }
	return implode( ', ', array_filter( array( $d ?: 'Unknown device', $b ) ) );
}
/** Roughly where, when this server can tell. */
function cbs_in_place( $ip ) {
	if ( ! function_exists( 'cbm_where_now' ) || ! function_exists( 'cbm_place_short' ) ) return ''; $w = cbm_where_now( $ip, (string) ( $_SERVER['HTTP_CF_IPCOUNTRY'] ?? '' ) ); return (string) cbm_place_short( $w + array( 'ip' => $ip, 'ua' => (string) ( $_SERVER['HTTP_USER_AGENT'] ?? '' ) ) );
}

/* ---------- somebody signed in: $who = whose sign-in it was, $app = which app ---------- */
add_action( 'cbs_signed_in', function ( $who, $app = 'Chabad Line' ) {
	static $done = false; if ( $done || 'cli' === PHP_SAPI && ! defined( 'CBS_IN_TEST' ) ) return; $done = true;
	$x = array( 'who' => (string) $who, 'app' => (string) $app, 'ip' => cbm_ip(), 'ua' => (string) ( $_SERVER['HTTP_USER_AGENT'] ?? '' ), 'at' => time() );
	register_shutdown_function( function () use ( $x ) { if ( function_exists( 'fastcgi_finish_request' ) ) fastcgi_finish_request(); try { cbs_in_tell( $x ); } catch ( Throwable $e ) { error_log( 'Chabad Line, sign-in notice: ' . $e->getMessage() ); } } ); // afterwards, so signing in does not wait for the email
}, 10, 2 );
function cbs_in_tell( $x ) {
	$dev = cbs_in_device( $x['ua'] ); $pl = ''; try { $pl = cbs_in_place( $x['ip'] ); } catch ( Throwable $e ) {} $when = wp_date( 'l, F j, g:i A', $x['at'] );
	try { cbm_push_notify( 'texts', "New sign-in to {$x['app']}", "{$x['who']} · $dev" . ( $pl ? " · $pl" : '' ) . "\nNot you? Change the password.", '/#settings', 'signin' ); } catch ( Throwable $e ) {}
	return wp_mail( cbs_in_to(), "New sign-in to {$x['app']}: $dev", "Someone just signed in to {$x['app']}.\n\nSigned in as: {$x['who']}\nDevice: $dev\n" . ( $pl ? "Where: $pl (a guess from the internet address, it can be wrong)\n" : '' ) . "Internet address: {$x['ip']}\nTime: $when\n\nIf this was you or someone you gave the password to, there is nothing to do.\n\nIf it was not, change that password now." );
}

/* ---------- a device that signs out gets no more notifications ---------- */
/** A mark of the sign-in this request comes with; it is kept with the device's notifications. */
function cbs_in_mark() { $s = cbm_session(); $c = $s ? (string) $s['csrf'] : (string) ( cbs_me()['csrf'] ?? '' ); return '' === $c ? '' : substr( hash( 'sha256', "push|$c" ), 0, 16 ); }
/** Just before the sign-in is removed. */
add_action( 'cbs_signing_out', function () {
	$k = cbs_in_mark(); if ( '' === $k ) return; $s = cbm_push_subs(); $n = count( $s ); foreach ( $s as $i => $x ) if ( $k === ( $x['ses'] ?? '' ) ) unset( $s[ $i ] ); if ( count( $s ) < $n ) cbm_push_save( $s );
} );
