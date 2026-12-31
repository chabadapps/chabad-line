<?php
/** Chabad Line: the settings of this Chabad House, the private folder, the timer and small helpers. */
if ( ! defined( 'ABSPATH' ) ) exit;
if ( ! defined( 'CBL_DATA' ) ) define( 'CBL_DATA', CBM_SA_DIR . '/data' );
define( 'CBM_FILES', CBL_DATA );
const CBM_SESSION_DAYS = 30;
const CBM_IP_TRIES     = 5;

/* ---------- settings: option cbl = {org, owner, where, site, zip, email, from, ...} ---------- */
function cbl_o( $k, $d = '' ) { $o = get_option( 'cbl', array() ); return is_array( $o ) && isset( $o[ $k ] ) && '' !== $o[ $k ] ? $o[ $k ] : $d; }
function cbl_set( $a ) { $o = get_option( 'cbl', array() ); update_option( 'cbl', $a + ( is_array( $o ) ? $o : array() ), true ); cbl_fill(); }
/** The words that the rest of the code uses: cbl( 'org' ) in PHP, $GLOBALS['cbl']['org'] inside a text. */
function cbl_fill() {
	$t = preg_replace( '/\D/', '', (string) ( cbl_twilio()['TWILIO_PHONE_NUMBER'] ?? '' ) ); $d = substr( $t, -10 ); $ten = 10 === strlen( $d ); $org = cbl_o( 'org', get_bloginfo( 'name' ) ); $url = cbm_sa_base(); $site = cbl_o( 'site', $url ); $addr = cbl_o( 'address' ); $mail = cbl_o( 'email', (string) get_option( 'admin_email' ) );
	$GLOBALS['cbl'] = array( 'org' => $org, 'owner' => cbl_o( 'owner', 'the rabbi' ), 'num' => $ten ? substr( $d, 0, 3 ) . '-' . substr( $d, 3, 3 ) . '-' . substr( $d, 6 ) : 'your number', 'pnum' => $ten ? '(' . substr( $d, 0, 3 ) . ') ' . substr( $d, 3, 3 ) . '-' . substr( $d, 6 ) : 'your number',
		'url' => $url, 'url/' => "$url/", 'host' => (string) parse_url( $url, PHP_URL_HOST ), 'api' => "$url/wp-json/", 'site' => $site, 'where' => $addr ? "$org is at $addr." : $org, 'email' => $mail, 'from' => str_replace( array( '<', '>', '"', ',' ), '', $org ) . ' <' . cbl_o( 'mailfrom', $mail ) . '>', 'tz' => wp_timezone_string() ?: 'America/New_York' );
}
function cbl( $k ) { if ( empty( $GLOBALS['cbl'] ) ) cbl_fill(); return $GLOBALS['cbl'][ $k ] ?? ''; }

/* ---------- keys, encrypted with the secret of config.php ---------- */
function cbl_enc( $s ) { $n = random_bytes( 12 ); $c = openssl_encrypt( (string) $s, 'aes-256-gcm', hash( 'sha256', 'cbl|' . CBM_SA_KEY, true ), OPENSSL_RAW_DATA, $n, $tag ); return base64_encode( $n . $tag . $c ); }
function cbl_dec( $s ) { $b = base64_decode( (string) $s ); if ( strlen( (string) $b ) < 28 ) return ''; return (string) openssl_decrypt( substr( $b, 28 ), 'aes-256-gcm', hash( 'sha256', 'cbl|' . CBM_SA_KEY, true ), OPENSSL_RAW_DATA, substr( $b, 0, 12 ), substr( $b, 12, 16 ) ); }
/** {TWILIO_ACCOUNT_SID, TWILIO_API_KEY_SID, TWILIO_API_KEY_SECRET, TWILIO_PHONE_NUMBER}, saved by Setup */
function cbl_twilio() { $o = json_decode( cbl_dec( get_option( 'cbl_twilio', '' ) ), true ); return is_array( $o ) ? $o : array(); }
/** The secret or restricted key of Stripe, saved by Setup */
function cbl_stripe() { return cbl_dec( get_option( 'cbl_stripe', '' ) ); }
function cbl_phone_opt( $a ) { $o = get_option( 'cb_ivr', array() ); $o = $a + ( is_array( $o ) ? $o : array() ); if ( empty( $o['key'] ) ) $o['key'] = bin2hex( random_bytes( 16 ) ); update_option( 'cb_ivr', $o, true ); }

/* ---------- the phone menu when nothing was changed in Setup ---------- */
function cbl_menu_default() {
	return array( '1' => array( 'l' => 'General assistance', 'do' => 'ring', 'say' => '' ), '2' => array( 'l' => ucfirst( cbl( 'owner' ) ), 'do' => 'ring', 'say' => '' ), '3' => array( 'l' => 'Shabbat and holiday times', 'do' => 'info', 'say' => '{times}' ), '4' => array( 'l' => 'Donations and sponsorships', 'do' => 'info', 'say' => 'Thank you for supporting Jewish life. You can give on our website.' ) );
}
/** The greeting in the computer’s voice, made from the menu. A recording of your own can be set in Setup. */
function cbl_greeting() {
	if ( $g = trim( (string) get_option( 'cbl_greeting', '' ) ) ) return $g; $s = 'Thank you for calling ' . cbl( 'org' ) . '.';
	foreach ( cb_ivr_menu() as $k => $x ) $s .= " For {$x['l']}, press $k."; if ( cbm_line()['urgent'] ) $s .= ' For urgent rabbinical assistance, press 9.'; return $s . ' To leave a message, press 0.';
}

/* ---------- the timer: every 5 minutes ---------- */
add_filter( 'cron_schedules', function ( $s ) { $s['cbl_5min'] = array( 'interval' => 300, 'display' => 'Every 5 minutes' ); return $s; } );
add_action( 'init', function () { if ( ! wp_next_scheduled( 'cbm_sched_tick' ) ) wp_schedule_event( time() + 60, 'cbl_5min', 'cbm_sched_tick' ); } );
/** PHP for the command line. */
function cbl_php() { static $p = null; if ( null !== $p ) return $p; foreach ( array( defined( 'CBL_PHP' ) ? CBL_PHP : '', 'cli' === PHP_SAPI ? PHP_BINARY : '', PHP_BINDIR . '/php', '/usr/bin/php', '/usr/local/bin/php' ) as $x ) if ( $x && @is_executable( $x ) ) return $p = escapeshellarg( $x ); return $p = 'php'; }
function cbl_can_run() { return function_exists( 'exec' ) && 'php' !== cbl_php(); }

/* ---------- mail server from Setup (sa/wp.php asks these) ---------- */
function cbm_send_mode() { return cbl_o( 'smtp_host' ) ? 'smtp' : 'wp'; }
function cbm_smtp_cfg() { return array( cbl_o( 'smtp_host' ), (int) cbl_o( 'smtp_port', 587 ), cbl_o( 'smtp_sec', 'tls' ), cbl_o( 'smtp_user' ), cbl_dec( cbl_o( 'smtp_pass' ) ) ); }

/* ---------- small helpers ---------- */
/** The visitor’s address. Behind Cloudflare it is trusted only when config.php says so. */
function cbm_ip() { $ip = defined( 'CBL_CLOUDFLARE' ) && CBL_CLOUDFLARE ? ( $_SERVER['HTTP_CF_CONNECTING_IP'] ?? '' ) : ''; return substr( preg_replace( '/[^0-9a-fA-F:.]/', '', (string) ( $ip ?: ( $_SERVER['REMOTE_ADDR'] ?? '' ) ) ), 0, 45 ); }
if ( ! function_exists( 'remove_accents' ) ) { function remove_accents( $s ) { $x = function_exists( 'iconv' ) ? @iconv( 'UTF-8', 'ASCII//TRANSLIT//IGNORE', (string) $s ) : false; return false === $x ? (string) $s : $x; } }
/** Length of an mp3 file, counted frame by frame. */
if ( ! function_exists( 'wp_read_audio_metadata' ) ) { function wp_read_audio_metadata( $f ) {
	$h = @fopen( $f, 'rb' ); if ( ! $h ) return false; $at = 0; $b = fread( $h, 10 ); if ( 'ID3' === substr( $b, 0, 3 ) ) { $z = array_values( unpack( 'C4', substr( $b, 6, 4 ) ) ); $at = 10 + ( $z[0] << 21 | $z[1] << 14 | $z[2] << 7 | $z[3] ); }
	$r1 = array( 0, 32, 40, 48, 56, 64, 80, 96, 112, 128, 160, 192, 224, 256, 320 ); $r2 = array( 0, 8, 16, 24, 32, 40, 48, 56, 64, 80, 96, 112, 128, 144, 160 ); $hz = array( 44100, 48000, 32000 ); $s = 0.0; $n = 0;
	while ( 0 === fseek( $h, $at ) && 4 === strlen( $b = (string) fread( $h, 4 ) ) ) {
		$c = array_values( unpack( 'C4', $b ) ); $v = $c[1] >> 3 & 3; $br = $c[2] >> 4; $fr = $c[2] >> 2 & 3; if ( 255 !== $c[0] || 224 !== ( $c[1] & 224 ) || 1 === $v || 1 !== ( $c[1] >> 1 & 3 ) || $br < 1 || $br > 14 || 3 === $fr ) break; // not a layer 3 frame: the end
		$rate = $hz[ $fr ] / ( 3 === $v ? 1 : ( 2 === $v ? 2 : 4 ) ); $k = ( 3 === $v ? $r1 : $r2 )[ $br ]; $len = 3 === $v ? 1152 : 576; $at += (int) floor( $len / 8 * $k * 1000 / $rate ) + ( $c[2] >> 1 & 1 ); $s += $len / $rate; $n++;
	}
	fclose( $h ); return $n > 1 ? array( 'fileformat' => 'mp3', 'length' => $s ) : array();
} }

/* ---------- which page ---------- */
function cbl_serve( $p ) {
	if ( 0 === strpos( $p, '/snd/' ) ) cbl_snd_send( $p );
	nocache_headers(); header( 'Cache-Control: no-store, no-cache, must-revalidate, max-age=0, private' ); header( 'X-Robots-Tag: noindex, nofollow' ); header( 'X-Frame-Options: DENY' ); header( 'Referrer-Policy: same-origin' );
	cbm_oa_serve( $p ); // an AI assistant (connect.php)
	if ( '/sw.js' === $p ) cbs_sw(); if ( '/manifest.webmanifest' === $p ) cbs_manifest(); if ( '/' === $p ) cbs_page();
	if ( '/ask' === rtrim( $p, '/' ) ) cbm_web_page(); // the short form for your website (asks.php)
	if ( 0 === strpos( $p, '/give/' ) ) cbm_give_page( $p ); // the small donation page, open to everyone who got its link
}
