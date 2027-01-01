<?php
/** Chabad Line: a notice when someone signs in on a phone or computer, and no more notifications on one that signed out. */
if ( ! defined( 'ABSPATH' ) ) exit;

/** Where the notice goes: the main email address of this app. */
function cbs_in_to() { $to = function_exists( 'cbl' ) ? (string) cbl( 'email' ) : ''; return (string) apply_filters( 'cbs_in_to', is_email( $to ) ? $to : (string) get_option( 'admin_email' ) ); }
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
	$x = array( 'who' => (string) $who, 'app' => (string) $app, 'ip' => cbm_ip(), 'ua' => (string) ( $_SERVER['HTTP_USER_AGENT'] ?? '' ), 'at' => time(), 'cc' => (string) ( $_SERVER['HTTP_CF_IPCOUNTRY'] ?? '' ), 'h' => cbs_in_hints() );
	register_shutdown_function( function () use ( $x ) { if ( function_exists( 'fastcgi_finish_request' ) ) fastcgi_finish_request(); try { cbs_in_tell( $x ); } catch ( Throwable $e ) { error_log( 'Chabad Line, sign-in notice: ' . $e->getMessage() ); } } ); // afterwards, so signing in does not wait for the email
}, 10, 2 );
/** What the sign-in page noted about the device (cbs_in_form): exact browser version, phone model, screen, time zone. All of it is only what the browser says. */
function cbs_in_hints() {
	$j = json_decode( substr( (string) wp_unslash( $_POST['cbm_hints'] ?? '' ), 0, 3000 ), true ); if ( ! is_array( $j ) ) return array(); $o = array();
	foreach ( array( 'pv', 'md', 'scr', 'tz', 'app' ) as $k ) if ( isset( $j[ $k ] ) && is_scalar( $j[ $k ] ) ) $o[ $k ] = trim( substr( preg_replace( '/[^A-Za-z0-9 ._+()\/×:-]/u', '', (string) $j[ $k ] ), 0, 60 ) );
	$o['fv'] = array(); foreach ( array_slice( (array) ( $j['fv'] ?? array() ), 0, 6 ) as $x ) if ( is_array( $x ) && is_string( $x['brand'] ?? null ) && is_string( $x['version'] ?? null ) ) $o['fv'][] = array( 'brand' => substr( $x['brand'], 0, 40 ), 'version' => preg_replace( '/[^\d.]/', '', substr( $x['version'], 0, 30 ) ) );
	return $o;
}
/** Goes inside the sign-in form: a hidden field that the browser fills in. */
function cbs_in_form() { ?>
<input type="hidden" name="cbm_hints" id="cbm-hints" value="">
<script>
(function () {
	var f = document.getElementById('cbm-hints'), o = {}, u = navigator.userAgentData, put = function () { f.value = JSON.stringify(o); };
	try { o.scr = screen.width + '×' + screen.height; o.tz = Intl.DateTimeFormat().resolvedOptions().timeZone || ''; o.app = matchMedia('(display-mode: standalone)').matches || navigator.standalone ? '1' : ''; } catch (e) {}
	put();
	if (u && u.getHighEntropyValues) u.getHighEntropyValues(['platformVersion', 'model', 'fullVersionList']).then(function (h) { o.pv = h.platformVersion || ''; o.md = h.model || ''; o.fv = h.fullVersionList || []; put(); }).catch(function () {});
})();
</script>
<?php }
/** Device, system and browser, as far as the browser tells. */
function cbs_in_ua( $x ) {
	$d = function_exists( 'cbm_device' ) ? cbm_device( $x['ua'] ) : array( 'dev' => cbs_in_device( $x['ua'] ), 'os' => '', 'app' => '' ); if ( ! function_exists( 'cbv_ua' ) ) return $d;
	$v = cbv_ua( $x['ua'], (array) $x['h'] ); return array( 'dev' => $v['md'] ?: $d['dev'], 'os' => 'OS X' === $v['os'] ? 'macOS' : ( $v['os'] ?: $d['os'] ), 'app' => $v['br'] ?: $d['app'] );
}
function cbs_in_tell( $x ) {
	$x += array( 'cc' => '', 'h' => array() ); $h = $x['h']; $d = array( 'dev' => cbs_in_device( $x['ua'] ), 'os' => '', 'app' => '' ); $w = array();
	try { $d = cbs_in_ua( $x ); } catch ( Throwable $e ) {}
	$host = ''; if ( filter_var( $x['ip'], FILTER_VALIDATE_IP ) ) { $host = (string) @gethostbyaddr( $x['ip'] ); if ( $host === $x['ip'] ) $host = ''; }
	try { if ( function_exists( 'cbm_where_now' ) ) $w = cbm_where( cbm_where_now( $x['ip'], $x['cc'] ) + array( 'ip' => $x['ip'], 'ua' => $x['ua'], 'host' => $host ) ); } catch ( Throwable $e ) {}
	$dev = $d['dev'] ?: 'Unknown device'; $place = (string) ( $w['place'] ?? '' ); $sure = in_array( $w['kind'] ?? '', array( 'real', 'mobile' ), true ); $pl = $sure && $place ? "near $place" : '';
	$l = array( 'App' => $x['app'], 'Signed in as' => $x['who'], 'Time' => wp_date( 'l, F j, Y, g:i:s A', $x['at'] ), '-1' => '',
		'Device' => $dev, 'System' => $d['os'], 'Browser' => $d['app'], 'Installed app' => '1' === ( $h['app'] ?? '' ) ? 'Yes' : '', 'Screen' => $h['scr'] ?? '', '-2' => '',
		'Location' => $place, 'IP address' => $x['ip'], 'Hostname' => $host, 'Internet provider' => $w['isp'] ?? '', 'Connection' => array( 'mobile' => 'Phone network', 'cloud' => 'Data center, VPN or company network', 'apple' => 'Apple Private Relay (hides the real address)' )[ $w['kind'] ?? '' ] ?? '',
		'Time zone' => ( $h['tz'] ?? '' ) ?: ( $w['tz'] ?? '' ), 'Language' => preg_replace( '/[;,].*$/', '', (string) ( $w['lang'] ?? '' ) ), 'Map' => $sure && $place && isset( $w['lat'], $w['lon'] ) ? "https://www.google.com/maps?q={$w['lat']},{$w['lon']}&z=11" : '' );
	$t = ''; foreach ( $l as $k => $v ) if ( (int) $k < 0 ) $t .= "\n"; elseif ( '' !== (string) $v ) $t .= "$k: $v\n";
	try { cbm_push_notify( 'texts', "New sign-in to {$x['app']}", "{$x['who']} · $dev" . ( $pl ? " · $pl" : '' ) . "\nNot you? Change the password.", '/#settings', 'signin' ); } catch ( Throwable $e ) {}
	return wp_mail( cbs_in_to(), "New sign-in to {$x['app']}: $dev" . ( $pl ? ", $pl" : '' ), "Someone just signed in to {$x['app']}.\n\n$t\nThe location is worked out from the internet address. It is approximate and can be wrong.\n\nIf this was you or someone you gave the password to, there is nothing to do.\n\nIf it was not, change that password now." );
}

/* ---------- a device that signs out gets no more notifications ---------- */
/** A mark of the sign-in this request comes with; it is kept with the device's notifications. */
function cbs_in_mark() { $s = cbm_session(); $c = $s ? (string) $s['csrf'] : (string) ( cbs_me()['csrf'] ?? '' ); return '' === $c ? '' : substr( hash( 'sha256', "push|$c" ), 0, 16 ); }
/** Just before the sign-in is removed. */
add_action( 'cbs_signing_out', function () {
	$k = cbs_in_mark(); if ( '' === $k ) return; cbm_push_edit( function ( $s ) use ( $k ) { foreach ( $s as $i => $x ) if ( $k === ( $x['ses'] ?? '' ) ) unset( $s[ $i ] ); return $s; } );
} );
