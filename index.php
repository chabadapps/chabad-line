<?php
/** Chabad Line: every address on this site comes here. / = the app, /wp-json/… = its API and the calls from Twilio, /admin/… = setup. */
define( 'CBM_SA_DIR', __DIR__ );
require __DIR__ . '/sa/boot.php';

$cbl_path = '/' . ltrim( (string) parse_url( (string) wp_unslash( $_SERVER['REQUEST_URI'] ?? '/' ), PHP_URL_PATH ), '/' );
if ( preg_match( '#^/wp-json(/.*)?$#', $cbl_path, $m ) ) cbm_sa_rest_serve( $m[1] ?? '/' );
if ( preg_match( '#^/admin(?:/([a-z-]+\.php))?/?$#', $cbl_path, $m ) ) cbm_sa_admin( $m[1] ?? 'setup.php' );
if ( '/robots.txt' === $cbl_path ) { header( 'Content-Type: text/plain; charset=utf-8' ); echo "User-agent: *\nDisallow: /\n"; exit; }
if ( '/favicon.ico' === $cbl_path ) { wp_redirect( get_site_icon_url(), 301 ); exit; }
cbl_serve( $cbl_path );
status_header( 404 );
header( 'X-Robots-Tag: noindex' );
wp_die( 'There’s nothing at this address.', 'Not found', array( 'response' => 404 ) );
