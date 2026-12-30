<?php
/**
 * Chabad Line without WordPress: start-up. Loads config.php (or the installer when there is none),
 * the WordPress-compatible layer, then the Chabad Line plugin folder (line) exactly as WordPress would.
 */
defined( 'CBM_SA_DIR' ) || exit;
define( 'CBM_SA_VER', '1.4.0' );
define( 'CBM_SA_DB', '1' );

if ( PHP_VERSION_ID < 80000 ) { http_response_code( 500 ); exit( 'Chabad Line needs PHP 8.0 or newer. This server has PHP ' . PHP_VERSION . '. Ask your host to switch this site to PHP 8.1 or newer.' ); }
if ( ! extension_loaded( 'mysqli' ) ) { http_response_code( 500 ); exit( 'Chabad Line needs the PHP mysqli extension. Ask your host to turn it on.' ); }

if ( ! function_exists( 'jdtojewish' ) ) { http_response_code( 500 ); exit( 'Chabad Line needs the PHP calendar extension: without it, it would not know when it is Yom Tov. Ask your host to turn it on.' ); }

if ( ! defined( 'CBM_SA_PLUGIN' ) ) define( 'CBM_SA_PLUGIN', is_dir( CBM_SA_DIR . '/line' ) ? CBM_SA_DIR . '/line' : dirname( CBM_SA_DIR ) . '/line' );
define( 'ABSPATH', CBM_SA_DIR . '/' );
define( 'WP_CONTENT_DIR', CBM_SA_DIR . '/data' );
define( 'WP_CONTENT_URL', '' );
define( 'CBM_APP_HOST', '' ); // the whole install is Chabad Line's own address already

require CBM_SA_DIR . '/sa/wp.php';
require CBM_SA_DIR . '/sa/db.php';
require CBM_SA_DIR . '/sa/rest.php';
require CBM_SA_DIR . '/sa/admin.php';

if ( ! is_file( CBM_SA_DIR . '/config.php' ) ) {
	if ( defined( 'CBM_SA_CRON' ) ) exit( "Chabad Line is not installed yet: open its address in a browser first.\n" );
	require CBM_SA_DIR . '/sa/install.php';
	cbm_sa_installer();
	exit;
}
require CBM_SA_DIR . '/config.php';
if ( ! defined( 'CBM_SA_URL' ) || ! defined( 'CBM_SA_KEY' ) || strlen( (string) CBM_SA_KEY ) < 32 ) { http_response_code( 500 ); exit( 'config.php is missing CBM_SA_URL or CBM_SA_KEY.' ); }
if ( ! defined( 'CBM_SA_HTTP_CRON' ) ) define( 'CBM_SA_HTTP_CRON', true ); // false when a server cron job runs cron.php

$GLOBALS['wpdb'] = new wpdb( DB_USER, DB_PASSWORD, DB_NAME, DB_HOST, $table_prefix ?? 'cbl_' );
if ( ! $GLOBALS['wpdb']->ready ) {
	http_response_code( 503 );
	header( 'Retry-After: 60' );
	exit( 'Chabad Line can’t reach its database right now (' . htmlspecialchars( $GLOBALS['wpdb']->last_error ) . '). Try again in a minute; if it keeps happening, check the database details in config.php.' );
}

// like WordPress: request data arrives with slashes added; the code takes them off with wp_unslash()
$_GET = wp_slash( $_GET ); $_POST = wp_slash( $_POST ); $_COOKIE = wp_slash( $_COOKIE ); $_SERVER = wp_slash( $_SERVER );
$_REQUEST = array_merge( $_GET, $_POST );

$GLOBALS['wpdb']->suppress_errors( true );
cbm_sa_load_options();
$GLOBALS['wpdb']->suppress_errors( false );
if ( CBM_SA_DB !== get_option( 'cbm_sa_db' ) ) cbm_sa_core_tables();

// the plugin, as WordPress loads it
require CBM_SA_PLUGIN . '/chabad-line.php';
if ( get_option( 'cbm_sa_ver' ) !== CBM_SA_VER . '/' . CBL_VER ) { // a new version: make or update the tables (WordPress: activation + admin_init)
	foreach ( $GLOBALS['cbm_sa_activation'] as $cb ) call_user_func( $cb );
	update_option( 'cbm_sa_ver', CBM_SA_VER . '/' . CBL_VER, true );
}

/* Background jobs. Without a server cron job, they run right after a page or app request has been answered. */
register_shutdown_function( function () {
	do_action( 'shutdown' );
	if ( defined( 'DOING_CRON' ) || defined( 'CBM_SA_CRON' ) || ! CBM_SA_HTTP_CRON || ! cbm_sa_cron_due() ) return;
	if ( get_transient( 'cbm_sa_spawn' ) ) return;
	set_transient( 'cbm_sa_spawn', 1, 50 );
	if ( cbl_can_run() ) { @exec( 'cd ' . escapeshellarg( CBM_SA_DIR ) . ' && nohup ' . cbl_php() . ' cron.php >/dev/null 2>&1 &' ); return; } // the jobs that take long only run this way
	if ( function_exists( 'fastcgi_finish_request' ) ) {
		@fastcgi_finish_request();
		ignore_user_abort( true );
		@set_time_limit( 120 );
		cbm_sa_cron_run( 55 );
	} else {
		wp_remote_post( home_url( '/cron.php?key=' . cbm_sa_cron_key() ), array( 'blocking' => false, 'timeout' => 0.5, 'sslverify' => false ) );
	}
} );
function cbm_sa_cron_key() { return substr( hash_hmac( 'sha256', 'cron', CBM_SA_KEY ), 0, 24 ); }

do_action( 'plugins_loaded' );
do_action( 'setup_theme' );
do_action( 'after_setup_theme' );
do_action( 'init' );
do_action( 'wp_loaded' );
