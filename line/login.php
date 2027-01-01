<?php
/**
 * Chabad Line: signing in. Three ways, all with the same form:
 *  1. its own people (Setup → Who can sign in), 2. the same username and password as WordPress or Chabad Mail on this server, 3. a helper (team.php).
 * Someone already signed in to Chabad Mail on the same domain comes right in.
 * For 2, Setup saves the folder of that WordPress or Chabad Mail (option cbl_same = [{dir, kind}]). Its settings file is only read, never run, and nothing is written there.
 *  Who comes in that way gets a person here too (user meta cbl_same = {dir, id}). Option cbl_ses = {sha256(token of the sign-in): how they came in, and a mark of the password}; every 5 minutes
 * we look if that password is still the same there and if they may still sign in. Removed people are kept out by option cbl_out.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

/* ---------- the other app ---------- */
/** {kind: wordpress | mail, db...} from its settings file, or null. */
function cbl_same_cfg( $dir ) {
	$dir = rtrim( (string) $dir, '/' ); if ( '' === $dir || false !== strpos( $dir, "\0" ) ) return null; $c = array(); $f = '';
	foreach ( array( "$dir/config.php" => 'mail', "$dir/wp-config.php" => 'wordpress', dirname( $dir ) . '/wp-config.php' => 'wordpress' ) as $x => $k ) if ( @is_readable( $x ) && ( 'mail' !== $k || false !== strpos( (string) file_get_contents( $x ), 'CBM_SA_KEY' ) ) ) { $f = $x; $c['kind'] = $k; break; }
	if ( ! $f ) return null; $t = array_values( array_filter( token_get_all( (string) file_get_contents( $f ) ), function ( $x ) { return ! is_array( $x ) || ! in_array( $x[0], array( T_WHITESPACE, T_COMMENT, T_DOC_COMMENT ), true ); } ) );
	$str = function ( $x ) { return is_array( $x ) && T_CONSTANT_ENCAPSED_STRING === $x[0] ? ( "'" === $x[1][0] ? strtr( substr( $x[1], 1, -1 ), array( "\\'" => "'", '\\\\' => '\\' ) ) : stripcslashes( substr( $x[1], 1, -1 ) ) ) : null; };
	foreach ( $t as $i => $x ) if ( is_array( $x ) ) {
		if ( T_STRING === $x[0] && 'define' === strtolower( $x[1] ) && in_array( $k = $str( $t[ $i + 2 ] ?? null ), array( 'DB_NAME', 'DB_USER', 'DB_PASSWORD', 'DB_HOST' ), true ) && null !== ( $v = $str( $t[ $i + 4 ] ?? null ) ) ) $c[ $k ] = $v;
		if ( T_VARIABLE === $x[0] && '$table_prefix' === $x[1] && null !== ( $v = $str( $t[ $i + 2 ] ?? null ) ) && preg_match( '/^\w+$/', $v ) ) $c['px'] = $v;
	}
	return isset( $c['DB_NAME'], $c['DB_USER'], $c['DB_PASSWORD'], $c['px'] ) ? $c + array( 'DB_HOST' => 'localhost' ) : null;
}
function cbl_same_db( $dir ) {
	static $o = array(); if ( array_key_exists( $dir, $o ) ) return $o[ $dir ]; $c = cbl_same_cfg( $dir ); if ( ! $c ) return $o[ $dir ] = null;
	$db = new wpdb( $c['DB_USER'], $c['DB_PASSWORD'], $c['DB_NAME'], $c['DB_HOST'], $c['px'] ); return $o[ $dir ] = $db->ready ? array( $db, $c['px'], $c['kind'] ) : null;
}
function cbl_same_all() { $l = get_option( 'cbl_same', array() ); return is_array( $l ) ? $l : array(); }
function cbl_same_opt( $s, $k ) { list( $db, $px ) = $s; return maybe_unserialize( (string) $db->get_var( $db->prepare( "SELECT option_value FROM {$px}options WHERE option_name = %s", $k ) ) ); }
/** A person there who may run it: in WordPress an administrator, in Chabad Mail everyone. */
function cbl_same_user( $s, $by, $v ) {
	list( $db, $px, $kind ) = $s; $u = $db->get_row( $db->prepare( "SELECT ID, user_login, user_email, user_pass, display_name FROM {$px}users WHERE " . ( 'id' === $by ? 'ID = %d' : 'user_login = %s OR user_email = %s ORDER BY user_login = %s DESC' ) . ' LIMIT 1', ...( 'id' === $by ? array( (int) $v ) : array( $v, $v, $v ) ) ), ARRAY_A ); if ( ! $u ) return null;
	if ( 'wordpress' === $kind ) { $c = maybe_unserialize( (string) $db->get_var( $db->prepare( "SELECT meta_value FROM {$px}usermeta WHERE user_id = %d AND meta_key = %s", $u['ID'], $px . 'capabilities' ) ) ); if ( ! is_array( $c ) || empty( $c['administrator'] ) ) return null; }
	return $u;
}
/** All the ways WordPress has kept a password. */
function cbl_same_pass( $pw, $h ) {
	$pw = (string) $pw; $h = (string) $h; if ( '' === $h || strlen( $pw ) > 4096 ) return false;
	if ( 0 === strpos( $h, '$wp' ) ) return password_verify( base64_encode( hash_hmac( 'sha384', trim( $pw ), 'wp-sha384', true ) ), substr( $h, 3 ) );
	if ( 0 !== strpos( $h, '$P$' ) || 34 !== strlen( $h ) ) return '$' === $h[0] && password_verify( $pw, $h );
	$a = './0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz'; $n = strpos( $a, $h[3] ); if ( $n < 7 || $n > 30 ) return false; $x = md5( substr( $h, 4, 8 ) . $pw, true ); for ( $i = 1 << $n; $i; $i-- ) $x = md5( $x . $pw, true );
	$o = ''; $i = 0; do { $v = ord( $x[ $i++ ] ); $o .= $a[ $v & 63 ]; if ( $i < 16 ) $v |= ord( $x[ $i ] ) << 8; $o .= $a[ $v >> 6 & 63 ]; if ( $i++ >= 16 ) break; if ( $i < 16 ) $v |= ord( $x[ $i ] ) << 16; $o .= $a[ $v >> 12 & 63 ]; if ( $i++ >= 16 ) break; $o .= $a[ $v >> 18 & 63 ]; } while ( $i < 16 );
	return hash_equals( substr( $h, 12 ), $o );
}
function cbl_mark( $h ) { return substr( hash_hmac( 'sha256', (string) $h, wp_salt( 'same' ) ), 0, 24 ); }
/* people who were removed here stay out, also when they can still sign in there */
function cbl_out_all() { $l = get_option( 'cbl_out', array() ); return is_array( $l ) ? $l : array(); }
function cbl_out_keys( $id ) { $u = get_userdata( $id ); $m = get_user_meta( $id, 'cbl_same', true ); return array_filter( array( $u ? strtolower( $u->user_email ) : '', is_array( $m ) ? $m['dir'] . '#' . $m['id'] : '' ) ); }
function cbl_out_add( $id ) { update_option( 'cbl_out', array_values( array_unique( array_merge( cbl_out_all(), cbl_out_keys( $id ) ) ) ), false ); }
function cbl_out_back( $id ) { update_option( 'cbl_out', array_values( array_diff( cbl_out_all(), cbl_out_keys( $id ) ) ), false ); }
/** The person here for someone from there: {id, how}, or null. */
function cbl_same_in( $dir, $u ) {
	$k = array( 'dir' => $dir, 'id' => (int) $u['ID'] ); $how = $k + array( 'sig' => cbl_mark( $u['user_pass'] ) ); if ( array_intersect( array( strtolower( (string) $u['user_email'] ), "$dir#{$u['ID']}" ), cbl_out_all() ) ) return null;
	foreach ( get_users() as $x ) if ( get_user_meta( $x->ID, 'cbl_same', true ) === $k ) return array( (int) $x->ID, $how );
	$has = is_email( $u['user_email'] ) ? get_user_by( 'email', $u['user_email'] ) : null; if ( $has ) return get_user_meta( $has->ID, 'cbl_same', true ) ? null : array( (int) $has->ID, $how ); // the same person also has a sign-in of their own here
	$id = cbm_sa_add_user( $u['display_name'], is_email( $u['user_email'] ) ? $u['user_email'] : "user{$u['ID']}@" . cbl( 'host' ), wp_generate_password( 40 ) ); if ( is_wp_error( $id ) ) return null;
	update_user_meta( $id, 'cbl_same', $k ); return array( (int) $id, $how );
}
function cbl_same_owner( $dir, $h ) { global $wpdb; $id = (int) $wpdb->get_var( "SELECT MIN(ID) FROM {$wpdb->users}" ); return $id ? array( $id, array( 'dir' => $dir, 'id' => 0, 'sig' => cbl_mark( $h ) ) ) : null; } // the shared sign-in works as the first person
function cbl_same_login( $user, $pw ) {
	foreach ( cbl_same_all() as $x ) { $s = cbl_same_db( $x['dir'] ); if ( ! $s ) continue; $u = cbl_same_user( $s, 'name', trim( $user ) ); if ( $u && cbl_same_pass( $pw, $u['user_pass'] ) ) return cbl_same_in( $x['dir'], $u );
		if ( ( $h = (string) cbl_same_opt( $s, 'cbm_pass_hash' ) ) && '' !== trim( $user ) && 0 === strcasecmp( trim( $user ), (string) cbl_same_opt( $s, 'cbm_user' ) ) && cbl_same_pass( $pw, $h ) ) return cbl_same_owner( $x['dir'], $h ); }
	return null;
}
/** Already signed in to Chabad Mail on this domain: its cookie is checked against its own list. */
function cbl_same_cookie() {
	$t = (string) ( $_COOKIE['cbm_s'] ?? '' ); if ( ! preg_match( '/^[A-Za-z0-9]{40}$/', $t ) ) return null; $h = hash( 'sha256', $t );
	foreach ( cbl_same_all() as $x ) { $s = cbl_same_db( $x['dir'] ); $a = $s ? cbl_same_opt( $s, 'cbm_sessions' ) : null; $y = is_array( $a ) ? ( $a[ $h ] ?? null ) : null; if ( ! is_array( $y ) || (int) $y['exp'] <= time() ) continue;
		if ( ! empty( $y['uid'] ) ) { if ( $u = cbl_same_user( $s, 'id', $y['uid'] ) ) return cbl_same_in( $x['dir'], $u ); }
		elseif ( ( $p = (string) cbl_same_opt( $s, 'cbm_pass_hash' ) ) && hash_equals( substr( hash( 'sha256', $p ), 0, 16 ), (string) $y['ps'] ) ) return cbl_same_owner( $x['dir'], $p ); }
	return null;
}
/** Usernames that are taken, so a helper never gets the one of an owner. */
function cbl_names() {
	$o = array(); foreach ( get_users() as $u ) $o[] = $u->user_login;
	foreach ( cbl_same_all() as $x ) if ( $s = cbl_same_db( $x['dir'] ) ) { list( $db, $px, $kind ) = $s; $o[] = (string) cbl_same_opt( $s, 'cbm_user' ); foreach ( (array) $db->get_col( 'wordpress' === $kind ? $db->prepare( "SELECT u.user_login FROM {$px}users u JOIN {$px}usermeta m ON m.user_id = u.ID WHERE m.meta_key = %s AND m.meta_value LIKE %s", $px . 'capabilities', '%"administrator"%' ) : "SELECT user_login FROM {$px}users" ) as $n ) $o[] = $n; }
	return $o;
}

/* ---------- sessions that came from the other app ---------- */
function cbl_ses_all() { $l = get_option( 'cbl_ses', array() ); return is_array( $l ) ? $l : array(); }
function cbl_ses_new( $in ) { // $in = {id, how}
	wp_set_auth_cookie( $in[0], true ); $u = get_userdata( $in[0] ); do_action( 'cbs_signed_in', $u ? $u->user_login : 'The owner', 'Chabad Line' ); if ( ! $in[1] ) return; $l = array_filter( cbl_ses_all(), function ( $x ) { return $x['exp'] > time(); } );
	$l[ hash( 'sha256', cbm_sa_cookie_token() ) ] = $in[1] + array( 'exp' => time() + CBM_SESSION_DAYS * DAY_IN_SECONDS, 'ok' => time() ); update_option( 'cbl_ses', $l, false );
}
/** May this person still be signed in? */
function cbl_ses_ok( $id ) {
	static $o = array(); $h = hash( 'sha256', cbm_sa_cookie_token() ); $k = "$id|$h"; if ( isset( $o[ $k ] ) ) return $o[ $k ]; $l = cbl_ses_all(); $x = $l[ $h ] ?? null;
	if ( ! $x ) return $o[ $k ] = ! is_array( get_user_meta( $id, 'cbl_same', true ) ); // their own sign-in here
	if ( ! in_array( $x['dir'], array_column( cbl_same_all(), 'dir' ), true ) ) return $o[ $k ] = false; if ( $x['ok'] > time() - 300 ) return $o[ $k ] = true;
	$s = cbl_same_db( $x['dir'] ); if ( ! $s ) return $o[ $k ] = $x['ok'] > time() - DAY_IN_SECONDS; // that database is down: at most a day
	if ( $x['id'] ) { $u = cbl_same_user( $s, 'id', $x['id'] ); $p = $u ? $u['user_pass'] : ''; } else $p = (string) cbl_same_opt( $s, 'cbm_pass_hash' );
	$y = $p && hash_equals( $x['sig'], cbl_mark( $p ) ); if ( $y ) $l[ $h ]['ok'] = time(); else unset( $l[ $h ] ); update_option( 'cbl_ses', $l, false ); return $o[ $k ] = (bool) $y;
}

/* ---------- who is signed in ---------- */
/** {hash, csrf, uid} or false */
function cbm_session() {
	static $s = null; if ( null !== $s ) return $s; $id = (int) wp_validate_auth_cookie(); if ( ! $id || ! cbl_ses_ok( $id ) ) return $s = false;
	return $s = array( 'hash' => '', 'uid' => $id, 'csrf' => hash_hmac( 'sha256', cbm_sa_cookie_token(), wp_salt( 'auth' ) ) );
}
/** The owner, with the token of the open page: another website cannot use the cookie. */
function cbm_can() { $s = cbm_session(); if ( ! $s || ! hash_equals( $s['csrf'], (string) ( $_SERVER['HTTP_X_CBM_TOKEN'] ?? '' ) ) ) return false; cbm_dev_touch(); return true; }
add_filter( 'determine_current_user', function ( $id ) { return $id && cbl_ses_ok( (int) $id ) ? $id : 0; } );

function cbl_try( $user, $pw, $count = true ) { // ok, bad, wait
	$k = 'cbm_fail_' . md5( cbm_ip() ); $n = (int) get_transient( $k ); if ( $n >= CBM_IP_TRIES + ( $count ? 0 : 1 ) ) return 'wait'; $in = null;
	if ( '' !== trim( $user ) && '' !== $pw ) { $u = wp_authenticate( trim( $user ), $pw ); $in = is_wp_error( $u ) || is_array( get_user_meta( $u->ID, 'cbl_same', true ) ) ? cbl_same_login( $user, $pw ) : array( $u->ID, null ); }
	if ( ! $in ) { if ( $count ) set_transient( $k, ++$n, 15 * MINUTE_IN_SECONDS ); return $n >= CBM_IP_TRIES ? 'wait' : 'bad'; }
	delete_transient( $k ); cbl_ses_new( $in ); return 'ok';
}
/** config.php was made by hand, so nobody can sign in yet: the first person, for whoever has the secret key of config.php. */
function cbl_first_person() {
	$err = ''; $in = wp_unslash( $_POST ); if ( isset( $in['first'] ) ) {
		$k = 'cbm_fail_' . md5( cbm_ip() ); $n = (int) get_transient( $k ); if ( $n >= CBM_IP_TRIES ) $err = 'Too many wrong tries. Please wait 15 minutes and try again.'; elseif ( ! hash_equals( (string) CBM_SA_KEY, trim( (string) ( $in['key'] ?? '' ) ) ) ) { set_transient( $k, $n + 1, 15 * MINUTE_IN_SECONDS ); $err = 'That is not the key (CBM_SA_KEY) in config.php.'; }
		else { $id = cbm_sa_add_user( (string) ( $in['name'] ?? '' ), (string) ( $in['email'] ?? '' ), (string) ( $in['pw'] ?? '' ) ); if ( is_wp_error( $id ) ) $err = $id->get_error_message(); else { update_option( 'admin_email', sanitize_email( $in['email'] ), true ); if ( ! get_option( 'timezone_string' ) ) update_option( 'timezone_string', 'America/New_York', true ); wp_set_auth_cookie( $id, true ); wp_safe_redirect( admin_url( 'setup.php' ), 303 ); exit; } }
	}
	cbm_sa_admin_head( 'The first person' ); $f = function ( $k, $l, $x ) use ( $in ) { echo "<p><label>$l<br><input class=\"regular-text\" name=\"$k\" $x value=\"" . ( in_array( $k, array( 'name', 'email' ), true ) ? esc_attr( (string) ( $in[ $k ] ?? '' ) ) : '' ) . '" required></label></p>'; };
	echo '<div class="wrap cbm-sa-narrow"><h1>Who signs in first?</h1><p>Chabad Line is connected to its database. To show that it is yours, copy the long key (CBM_SA_KEY) from config.php.</p>' . ( $err ? '<div class="notice notice-error" role="alert"><p>' . esc_html( $err ) . '</p></div>' : '' ) . '<form method="post" action="/"><input type="hidden" name="first" value="1">'; $f( 'key', 'Key from config.php', 'type="password" autocomplete="off"' ); $f( 'name', 'Your name', '' ); $f( 'email', 'Email', 'type="email"' ); $f( 'pw', 'Password, at least 10 characters', 'type="password" minlength="10" autocomplete="new-password"' ); echo '<p class="submit"><button class="button button-primary">Continue</button></p></form></div>'; cbm_sa_admin_foot(); exit;
}
function cbs_page() {
	$to = function ( $q = '' ) { $n = (string) wp_unslash( $_REQUEST['next'] ?? '' ); wp_safe_redirect( ! $q && preg_match( '#^/admin/[a-z.-]*$#', $n ) ? home_url( $n ) : cbs_url( $q ), 303 ); exit; };
	if ( ! get_users() ) cbl_first_person();
	if ( isset( $_GET['signout'] ) ) { do_action( 'cbs_signing_out' ); if ( cbs_me() ) cbs_logout(); else wp_clear_auth_cookie(); $to( '?out=1' ); }
	$err = ''; $user = sanitize_text_field( wp_unslash( $_POST['cbm_user'] ?? '' ) );
	if ( 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
		$u = (string) wp_unslash( $_POST['cbm_user'] ?? '' ); $p = (string) wp_unslash( $_POST['cbm_pw'] ?? '' ); $r = cbs_login( $u, $p ); if ( 'ok' === $r ) { wp_clear_auth_cookie(); $to(); }
		if ( null === $r || in_array( $r, array( 'bad', 'locked' ), true ) ) $r = cbl_try( $u, $p, 'bad' !== $r ); /* an owner can have the same username as a helper */ if ( 'ok' === $r ) { cbs_set( '', 1 ); $to(); }
		$err = 'bad' === $r ? 'That username or password isn’t right. Please try again.' : 'Too many wrong tries. Please wait 15 minutes and try again.';
	}
	if ( $s = cbm_session() ) { cbm_oa_next(); if ( isset( $_GET['next'] ) ) $to(); cbs_app( array( 'token' => $s['csrf'], 'signout' => cbs_url( '?signout=1' ) ) ); exit; }
	if ( $m = cbs_me() ) { cbs_app( array( 'token' => $m['csrf'], 'signout' => cbs_url( '?signout=1' ), 'staff' => array( 'id' => $m['id'], 'name' => $m['name'], 'all' => $m['all'] ), 'line' => cbs_staff_state(), 'book' => 1 ) ); exit; }
	if ( ! $err && ! isset( $_GET['out'] ) && ( $in = cbl_same_cookie() ) ) { cbl_ses_new( $in ); $to(); }
	cbl_login_page( $err, $user, isset( $_GET['out'] ) && ! $err ); exit;
}
function cbl_login_page( $err, $user, $out ) {
	$kinds = array_unique( array_column( cbl_same_all(), 'kind' ) ); $w = in_array( 'wordpress', $kinds, true ) ? 'WordPress' : ( $kinds ? 'Chabad Mail' : '' ); $n = (string) wp_unslash( $_REQUEST['next'] ?? '' );
	?><!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex, nofollow"><title>Sign in · Chabad Line</title>
<link rel="icon" href="<?php echo esc_url( cbs_icon( 192 ) ); ?>"><link rel="apple-touch-icon" href="<?php echo esc_url( cbs_icon( 180 ) ); ?>"><link rel="manifest" href="/manifest.webmanifest">
<style>*{box-sizing:border-box}body{margin:0;min-height:100vh;min-height:100dvh;display:grid;place-items:center;padding:24px 16px;font:16px/1.5 -apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Arial,sans-serif;color:#241a1e;background:#f7f2ef}main{width:100%;max-width:400px;background:#fff;border-radius:22px;padding:34px 30px;box-shadow:0 12px 40px -8px rgba(60,20,35,.18);border-top:5px solid #861f41}.i{display:block;width:64px;height:64px;margin:0 auto 12px;border-radius:16px}h1{margin:0;text-align:center;font-size:26px;color:#861f41}p{margin:6px 0 22px;text-align:center;color:#6f6468;font-size:15px}label{display:block;font-size:14px;font-weight:600;margin-bottom:14px}input{display:block;width:100%;height:50px;margin-top:6px;padding:0 14px;font:inherit;font-size:17px;border:1.5px solid #ddd3d6;border-radius:12px;background:#fbf9f8}input:focus{outline:0;border-color:#861f41;box-shadow:0 0 0 4px rgba(134,31,65,.12)}button{width:100%;height:50px;margin-top:6px;border:0;border-radius:12px;background:#861f41;color:#fff;font:inherit;font-weight:600;cursor:pointer}button:focus-visible{outline:3px solid #f26b21;outline-offset:2px}.m{margin:0 0 18px;padding:11px 14px;border-radius:10px;font-size:14px;text-align:left;background:#fdecee;color:#8c1d2b}.m.o{background:#eef6ef;color:#1d5e2c}small{display:block;margin-top:18px;text-align:center;font-size:14px}a{color:#861f41}</style></head>
<body><main><img class="i" src="<?php echo esc_url( cbs_icon( 192 ) ); ?>" alt=""><h1>Chabad Line</h1><p><?php echo $w ? 'Sign in with your ' . esc_html( $w ) . ' username and password.' : 'Sign in with your email or username.'; ?></p>
<?php if ( $err ) echo '<p class="m" role="alert">' . esc_html( $err ) . '</p>'; elseif ( $out ) echo '<p class="m o" role="status">You’re signed out.</p>'; ?>
<form method="post" action="/"><?php if ( $n ) echo '<input type="hidden" name="next" value="' . esc_attr( $n ) . '">'; ?>
<label>Username or email<input name="cbm_user" autocomplete="username" autocapitalize="off" required value="<?php echo esc_attr( $user ); ?>"></label><label>Password<input name="cbm_pw" type="password" autocomplete="current-password" required></label><?php cbs_in_form(); // signin.php: exact phone and browser, for the notice ?><button type="submit">Sign in</button></form>
<small><a href="/admin/reset.php">Forgot your password?</a></small></main></body></html>
<?php
}
