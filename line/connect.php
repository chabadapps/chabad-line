<?php
/**
 * Chabad Line: an AI assistant (Claude, ChatGPT) may look. It never gets a secret address: the owner signs in here, sees who is asking,
 * chooses what it may see, and can end it any time in Settings. Everything it opens is written down for 90 days.
 *  /mcp = where the assistant asks (MCP over HTTP). /oauth/… = signing in (OAuth 2.1: a code, PKCE, a token for one hour, and one to renew it that works once).
 *  Only the known return addresses of Claude and ChatGPT, or a program on the owner's own computer, are accepted.
 * Options: cbm_oa_on; cbm_oa_conns = {id: who, what it may see, until when, sha256 of its tokens}. Table cbm_ai_log. The tools themselves are in home.php: they only read.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

function cbm_oa_t() { global $wpdb; return $wpdb->prefix . 'cbm_ai_log'; }
function cbm_oa_db() {
	if ( '1' === (string) get_option( 'cbm_oa_db' ) ) return; global $wpdb;
	
	dbDelta( 'CREATE TABLE ' . cbm_oa_t() . " (
  id bigint unsigned NOT NULL AUTO_INCREMENT,
  at datetime NOT NULL,
  cid varchar(16) NOT NULL,
  who varchar(40) NOT NULL,
  tool varchar(30) NOT NULL,
  what varchar(120) NOT NULL DEFAULT '',
  PRIMARY KEY  (id),
  KEY cid (cid),
  KEY at (at)
) " . $wpdb->get_charset_collate() . ';' );
	update_option( 'cbm_oa_db', '1', true );
}
function cbm_oa_on() { return (bool) get_option( 'cbm_oa_on' ); }
function cbm_oa_iss() { return rtrim( cbs_url(), '/' ); }
function cbm_oa_mcp() { return cbs_url( 'mcp' ); }
function cbm_oa_conns() { $l = get_option( 'cbm_oa_conns', array() ); return array_filter( is_array( $l ) ? $l : array(), function ( $x ) { return ! $x['exp'] || $x['exp'] > time(); } ); }
/** Change the list while nobody else does. */
function cbm_oa_edit( $f ) {
	global $wpdb; $wpdb->get_var( "SELECT GET_LOCK('cbm_oa', 8)" ); wp_cache_delete( 'cbm_oa_conns', 'options' ); wp_cache_delete( 'notoptions', 'options' );
	try { $l = cbm_oa_conns(); $r = $f( $l ); update_option( 'cbm_oa_conns', $l, false ); } finally { $wpdb->get_var( "SELECT RELEASE_LOCK('cbm_oa')" ); } return $r;
}
function cbm_oa_log( $cid, $who, $tool, $what = '' ) {
	global $wpdb; cbm_oa_db(); $wpdb->insert( cbm_oa_t(), array( 'at' => gmdate( 'Y-m-d H:i:s' ), 'cid' => $cid, 'who' => $who, 'tool' => substr( $tool, 0, 30 ), 'what' => mb_substr( $what, 0, 120 ) ) );
	if ( 1 === wp_rand( 1, 50 ) ) $wpdb->query( $wpdb->prepare( 'DELETE FROM ' . cbm_oa_t() . ' WHERE at < %s', gmdate( 'Y-m-d H:i:s', time() - 90 * DAY_IN_SECONDS ) ) );
}

/* ---------- small things ---------- */
function cbm_oa_json( $x, $code = 200, $h = array() ) { status_header( $code ); header( 'Content-Type: application/json; charset=utf-8' ); header( 'Cache-Control: no-store' ); foreach ( $h as $k => $v ) header( "$k: $v" ); if ( null !== $x ) echo wp_json_encode( $x, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ); exit; }
function cbm_oa_bad( $e, $d, $code = 400 ) { cbm_oa_json( array( 'error' => $e, 'error_description' => $d ), $code ); }
function cbm_oa_b64( $s ) { return rtrim( strtr( base64_encode( $s ), '+/', '-_' ), '=' ); }
function cbm_oa_often( $k, $max, $sec ) { $k = 'cbm_oa_n_' . md5( $k . '|' . floor( time() / $sec ) ); $n = (int) get_transient( $k ) + 1; set_transient( $k, $n, $sec ); return $n > $max; }
/** Whose return address this is, or '' when it is nobody we know. The name an assistant gives itself is never believed. */
function cbm_oa_who( $u ) {
	if ( in_array( $u, array( 'https://claude.ai/api/mcp/auth_callback', 'https://claude.com/api/mcp/auth_callback' ), true ) ) return 'Claude';
	if ( 'https://chatgpt.com/connector_platform_oauth_redirect' === $u || preg_match( '#^https://chatgpt\.com/connector/oauth/[A-Za-z0-9_-]{1,100}$#D', $u ) ) return 'ChatGPT';
	return preg_match( '#^http://(localhost|127\.0\.0\.1)(:\d{1,5})?/[A-Za-z0-9/_-]{0,80}$#D', $u ) ? 'A program on your computer' : '';
}
function cbm_oa_same( $a, $b ) { $f = function ( $u ) { return preg_replace( '#^(http://(?:localhost|127\.0\.0\.1)):\d+#', '$1', $u ); }; return $f( $a ) === $f( $b ); } // on the own computer the port changes each time
/** The id of an assistant holds its return addresses and our signature, so nothing has to be kept for whoever asks. */
function cbm_oa_client( $id ) { $p = explode( '.', (string) $id ); if ( 2 !== count( $p ) || ! hash_equals( cbm_oa_b64( hash_hmac( 'sha256', 'oa|' . $p[0], wp_salt( 'auth' ), true ) ), $p[1] ) ) return null; $c = json_decode( (string) base64_decode( strtr( $p[0], '-_', '+/' ) ), true ); return is_array( $c ) ? $c : null; }
function cbm_oa_sees() { return array( 'people' => 'People’s details, family and giving', 'texts' => 'Conversations: texts, calls and voicemails', 'notes' => 'Your private notes and call summaries' ); }

/* ---------- every address of it ---------- */
function cbm_oa_serve( $p ) {
	if ( ! preg_match( '#^/(mcp|oauth/(register|authorize|token|revoke)|\.well-known/oauth-(protected-resource|authorization-server)(/mcp)?)/?$#D', $p, $m ) ) return;
	if ( ! cbm_oa_on() ) cbm_oa_json( array( 'error' => 'not_found' ), 404 );
	$post = 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' ); $iss = cbm_oa_iss();
	if ( 'mcp' === $m[1] ) cbm_oa_ask( $post );
	if ( 'protected-resource' === ( $m[3] ?? '' ) ) cbm_oa_json( array( 'resource' => cbm_oa_mcp(), 'authorization_servers' => array( $iss ), 'scopes_supported' => array( 'line.read' ), 'bearer_methods_supported' => array( 'header' ), 'resource_name' => 'Chabad Line' ) );
	if ( 'authorization-server' === ( $m[3] ?? '' ) ) cbm_oa_json( array( 'issuer' => $iss, 'authorization_endpoint' => "$iss/oauth/authorize", 'token_endpoint' => "$iss/oauth/token", 'registration_endpoint' => "$iss/oauth/register", 'revocation_endpoint' => "$iss/oauth/revoke",
		'response_types_supported' => array( 'code' ), 'response_modes_supported' => array( 'query' ), 'grant_types_supported' => array( 'authorization_code', 'refresh_token' ), 'code_challenge_methods_supported' => array( 'S256' ), 'token_endpoint_auth_methods_supported' => array( 'none' ), 'revocation_endpoint_auth_methods_supported' => array( 'none' ), 'scopes_supported' => array( 'line.read', 'offline_access' ), 'authorization_response_iss_parameter_supported' => true ) );
	if ( 'authorize' === $m[2] ) cbm_oa_page( $post );
	if ( ! $post ) cbm_oa_json( array( 'error' => 'invalid_request' ), 405, array( 'Allow' => 'POST' ) );
	if ( cbm_oa_often( $m[2] . cbm_ip(), 'register' === $m[2] ? 60 : 300, HOUR_IN_SECONDS ) ) cbm_oa_bad( 'temporarily_unavailable', 'Too many tries. Please wait an hour.', 429 );
	if ( 'register' === $m[2] ) {
		$j = json_decode( (string) file_get_contents( 'php://input', false, null, 0, 20000 ), true ); $u = array_values( array_filter( (array) ( $j['redirect_uris'] ?? array() ), 'is_string' ) );
		if ( ! $u || count( $u ) > 5 || count( array_filter( $u, 'cbm_oa_who' ) ) !== count( $u ) ) cbm_oa_bad( 'invalid_redirect_uri', 'Only Claude, ChatGPT or a program on your own computer can be connected.' );
		$b = cbm_oa_b64( wp_json_encode( array( 'u' => $u, 'n' => bin2hex( random_bytes( 4 ) ) ), JSON_UNESCAPED_SLASHES ) );
		cbm_oa_json( array( 'client_id' => $b . '.' . cbm_oa_b64( hash_hmac( 'sha256', 'oa|' . $b, wp_salt( 'auth' ), true ) ), 'client_id_issued_at' => time(), 'client_name' => mb_substr( sanitize_text_field( (string) ( is_string( $j['client_name'] ?? '' ) ? $j['client_name'] ?? '' : '' ) ), 0, 60 ) ?: 'Assistant', 'redirect_uris' => $u, 'token_endpoint_auth_method' => 'none', 'grant_types' => array( 'authorization_code', 'refresh_token' ), 'response_types' => array( 'code' ), 'scope' => 'line.read offline_access' ), 201 );
	}
	$q = array(); foreach ( array( 'grant_type', 'code', 'redirect_uri', 'client_id', 'code_verifier', 'refresh_token', 'token', 'resource' ) as $k ) $q[ $k ] = is_string( $_POST[ $k ] ?? '' ) ? (string) wp_unslash( $_POST[ $k ] ?? '' ) : '';
	if ( 'revoke' === $m[2] ) { $h = hash( 'sha256', $q['token'] ); cbm_oa_edit( function ( &$l ) use ( $h ) { foreach ( $l as $id => $x ) if ( hash_equals( $x['th'], $h ) || hash_equals( $x['rh'], $h ) ) { cbm_oa_log( $id, $x['who'], 'off' ); unset( $l[ $id ] ); } } ); cbm_oa_json( (object) array() ); }
	cbm_oa_token( $q );
}

/** A new pair of tokens for a connection. Only their sha256 is kept. */
function cbm_oa_pair( &$x, $id ) {
	$a = "cla_$id" . bin2hex( random_bytes( 32 ) ); $r = "clr_$id" . bin2hex( random_bytes( 32 ) ); $x['th'] = hash( 'sha256', $a ); $x['te'] = time() + HOUR_IN_SECONDS; $x['old'] = $x['rh'] ?? ''; $x['oldt'] = time(); $x['rh'] = hash( 'sha256', $r );
	return array( 'access_token' => $a, 'token_type' => 'Bearer', 'expires_in' => HOUR_IN_SECONDS, 'refresh_token' => $r, 'scope' => 'line.read offline_access' );
}
function cbm_oa_token( $q ) {
	$c = cbm_oa_client( $q['client_id'] ); if ( ! $c ) cbm_oa_bad( 'invalid_client', 'This assistant is not known here.', 401 );
	if ( '' !== $q['resource'] && rtrim( $q['resource'], '/' ) !== cbm_oa_mcp() ) cbm_oa_bad( 'invalid_target', 'That is another address.' );
	if ( 'authorization_code' === $q['grant_type'] ) {
		$k = 'cbm_oa_c_' . hash( 'sha256', $q['code'] );
		$r = cbm_oa_edit( function ( &$l ) use ( $k, $q ) {
			$t = get_transient( $k ); if ( ! is_array( $t ) ) return null;
			if ( isset( $t['used'] ) ) { if ( isset( $l[ $t['used'] ] ) ) { cbm_oa_log( $t['used'], $l[ $t['used'] ]['who'], 'stop' ); unset( $l[ $t['used'] ] ); } return null; } // a code works once: twice means somebody copied it
			delete_transient( $k ); if ( ! hash_equals( $t['client'], $q['client_id'] ) || $t['uri'] !== $q['redirect_uri'] || ! preg_match( '/^[A-Za-z0-9._~-]{43,128}$/D', $q['code_verifier'] ) || ! hash_equals( $t['ch'], cbm_oa_b64( hash( 'sha256', $q['code_verifier'], true ) ) ) ) return null;
			$id = bin2hex( random_bytes( 5 ) ); $x = array( 'who' => $t['who'], 'cl' => hash( 'sha256', $q['client_id'] ), 'see' => $t['see'], 'at' => time(), 'exp' => $t['days'] ? time() + $t['days'] * DAY_IN_SECONDS : 0 ); $o = cbm_oa_pair( $x, $id ); if ( count( $l ) >= 20 ) return null; $l[ $id ] = $x; set_transient( $k, array( 'used' => $id ), 10 * MINUTE_IN_SECONDS ); cbm_oa_log( $id, $x['who'], 'on' ); return $o;
		} );
		if ( ! $r ) cbm_oa_bad( 'invalid_grant', 'This sign-in is no longer good. Please connect again.' );
		try { cbm_push_notify( 'texts', 'An AI assistant was connected', 'If this wasn’t you, turn it off in Settings.', cbs_url( '#settings/ai' ), 'cbm-ai', false, '' ); } catch ( Throwable $e ) {} cbm_oa_json( $r );
	}
	if ( 'refresh_token' === $q['grant_type'] ) {
		$h = hash( 'sha256', $q['refresh_token'] ); $cl = hash( 'sha256', $q['client_id'] );
		$r = cbm_oa_edit( function ( &$l ) use ( $h, $cl ) {
			foreach ( $l as $id => $x ) { if ( ! hash_equals( $x['cl'], $cl ) ) continue; $was = '' !== $x['old'] && hash_equals( $x['old'], $h );
				if ( hash_equals( $x['rh'], $h ) || ( $was && time() - $x['oldt'] < 60 ) ) { $o = cbm_oa_pair( $l[ $id ], $id ); if ( $was ) $l[ $id ]['old'] = $h; return $o; } // the answer got lost on the way: once more, within a minute
				if ( $was ) { cbm_oa_log( $id, $x['who'], 'stop' ); unset( $l[ $id ] ); return null; } } // an old one again: somebody copied it, so nobody gets in
			return null;
		} );
		if ( ! $r ) cbm_oa_bad( 'invalid_grant', 'This connection has ended. Please connect again.' ); cbm_oa_json( $r );
	}
	cbm_oa_bad( 'unsupported_grant_type', 'This is not supported.' );
}

/* ---------- the page where the owner allows it ---------- */
function cbm_oa_html( $h ) {
	header( 'Content-Type: text/html; charset=utf-8' ); header( "Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; img-src 'self' https:; frame-ancestors 'none'; base-uri 'none'" );
	echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex, nofollow"><title>Connect an AI assistant · Chabad Line</title><style>*{box-sizing:border-box}body{margin:0;min-height:100vh;display:grid;place-items:center;padding:24px 16px;font:16px/1.5 -apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Arial,sans-serif;color:#242426;background:#efeff1}main{width:100%;max-width:440px;background:#fff;border-radius:26px;padding:30px 26px}.i{display:block;width:56px;height:56px;margin:0 auto 12px;border-radius:15px}h1{margin:0 0 6px;text-align:center;font-size:23px;line-height:1.25;font-weight:600}p{margin:0 0 16px;color:#4d4d4f;font-size:15px}.c{text-align:center}label,.f{display:flex;gap:12px;align-items:center;min-height:48px;padding:8px 14px;background:#f3f4f7;border-radius:14px;margin-bottom:8px;font-size:15.5px}input[type=checkbox]{flex:none;width:20px;height:20px;accent-color:#2f6fe4}select{margin-left:auto;padding:8px 10px;border:1px solid #c9cbd2;border-radius:10px;background:#fff;color:inherit;font:inherit;font-size:15px}.b{display:flex;gap:10px;margin-top:18px}button,.a{flex:1;min-height:50px;border:0;border-radius:25px;background:#e9edf8;color:#1f4fa3;font:inherit;font-size:16px;font-weight:600;cursor:pointer;display:grid;place-items:center;text-decoration:none}button.y{background:#2f6fe4;color:#fff}small{display:block;margin-top:14px;color:#5a5a5e;font-size:13.5px}@media(prefers-color-scheme:dark){body{background:#000;color:#e6e6e8}main{background:#1b1b1d}p,small{color:#b4b4b8}label,.f{background:#2a2a2d}select{background:#1b1b1d;border-color:#55565c}button,.a{background:#2b4576;color:#d5e3fe}}</style></head><body><main><img class="i" src="' . esc_url( cbs_icon( 192 ) ) . '" alt="">' . $h . '</main></body></html>'; exit; // phpcs:ignore
}
function cbm_oa_no( $t ) { status_header( 400 ); cbm_oa_html( '<h1>This could not be connected</h1><p class="c">' . esc_html( $t ) . '</p><a class="a" href="' . esc_url( cbs_url() ) . '">Open Chabad Line</a>' ); }
function cbm_oa_page( $post ) {
	$q = array(); $in = $post ? $_POST : $_GET; foreach ( array( 'client_id', 'redirect_uri', 'response_type', 'code_challenge', 'code_challenge_method', 'state', 'resource', 'scope' ) as $k ) $q[ $k ] = is_string( $in[ $k ] ?? '' ) ? (string) wp_unslash( $in[ $k ] ?? '' ) : '';
	$c = cbm_oa_client( $q['client_id'] ); $who = cbm_oa_who( $q['redirect_uri'] ); if ( ! $c || ! $who || ! array_filter( $c['u'], function ( $u ) use ( $q ) { return cbm_oa_same( $u, $q['redirect_uri'] ); } ) ) cbm_oa_no( 'The assistant did not ask in the right way. Remove the connector there and add it again.' );
	$go = function ( $a ) use ( $q ) { $a += array( 'iss' => cbm_oa_iss() ); if ( '' !== $q['state'] ) $a['state'] = $q['state']; header( 'Location: ' . $q['redirect_uri'] . '?' . http_build_query( $a, '', '&', PHP_QUERY_RFC3986 ), true, 303 ); exit; }; // one of the known return addresses, checked above
	if ( 'code' !== $q['response_type'] ) $go( array( 'error' => 'unsupported_response_type' ) );
	if ( 'S256' !== $q['code_challenge_method'] || ! preg_match( '/^[A-Za-z0-9_-]{43}$/D', $q['code_challenge'] ) ) $go( array( 'error' => 'invalid_request', 'error_description' => 'PKCE with S256 is needed' ) );
	if ( '' !== $q['resource'] && rtrim( $q['resource'], '/' ) !== cbm_oa_mcp() ) $go( array( 'error' => 'invalid_target' ) );
	$s = cbm_session();
	if ( ! $s ) {
		if ( cbs_me() ) cbm_oa_no( 'Only the owner of this line can connect an assistant.' ); // a helper
		$k = bin2hex( random_bytes( 16 ) ); set_transient( 'cbm_oa_w_' . $k, $q, 15 * MINUTE_IN_SECONDS ); setcookie( 'cbs_next', $k, array( 'expires' => time() + 900, 'path' => '/', 'secure' => true, 'httponly' => true, 'samesite' => 'Lax' ) ); wp_safe_redirect( cbs_url(), 303 ); exit;
	}
	$sig = hash_hmac( 'sha256', 'oa|' . $q['client_id'] . '|' . $q['code_challenge'] . '|' . $q['redirect_uri'], $s['csrf'] );
	if ( $post ) {
		if ( ! hash_equals( $sig, (string) wp_unslash( $_POST['sig'] ?? '' ) ) ) cbm_oa_no( 'This page was open too long. Please connect again.' );
		if ( 'yes' !== ( $_POST['ok'] ?? '' ) ) $go( array( 'error' => 'access_denied' ) );
		$see = array_values( array_intersect( array_keys( cbm_oa_sees() ), array_map( 'strval', (array) wp_unslash( $_POST['see'] ?? array() ) ) ) ); $days = (int) ( $_POST['days'] ?? 90 ); if ( ! in_array( $days, array( 0, 7, 30, 90 ), true ) ) $days = 90;
		$code = bin2hex( random_bytes( 32 ) ); set_transient( 'cbm_oa_c_' . hash( 'sha256', $code ), array( 'client' => $q['client_id'], 'uri' => $q['redirect_uri'], 'ch' => $q['code_challenge'], 'who' => $who, 'see' => $see, 'days' => $days ), 2 * MINUTE_IN_SECONDS ); $go( array( 'code' => $code ) );
	}
	$h = '<h1>' . ( 'A program on your computer' === $who ? 'Connect a program on this computer?' : 'Connect ' . $who . '?' ) . '</h1><p class="c">It can look, and never send, call or change anything.</p>' . ( 'A program on your computer' === $who ? '<p>Go on only if you just started this yourself, for example in Claude Code.</p>' : '' ) . '<form method="post" action="/oauth/authorize"><p>It will see who needs a response, the last calls and voicemails, and today’s outreach. It may also see:</p>';
	foreach ( cbm_oa_sees() as $k => $t ) $h .= '<label><input type="checkbox" name="see[]" value="' . $k . '"' . ( 'notes' === $k ? '' : ' checked' ) . '>' . esc_html( $t ) . '</label>';
	$h .= '<div class="f"><span id="d">Ends by itself</span><select name="days" aria-labelledby="d"><option value="7">After a week</option><option value="30">After a month</option><option value="90" selected>After 3 months</option><option value="0">When I turn it off</option></select></div>';
	foreach ( $q + array( 'sig' => $sig ) as $k => $v ) $h .= '<input type="hidden" name="' . $k . '" value="' . esc_attr( $v ) . '">';
	cbm_oa_html( $h . '<div class="b"><button name="ok" value="no">Cancel</button><button class="y" name="ok" value="yes">Connect</button></div><small>What it opens goes to the company that runs the assistant. In Settings you can see everything it opened, and disconnect it.</small></form>' );
}
/** After signing in: back to the page that asked, once. */
function cbm_oa_next() {
	$k = (string) ( $_COOKIE['cbs_next'] ?? '' ); if ( ! preg_match( '/^[a-f0-9]{32}$/D', $k ) || 'GET' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) return; $q = get_transient( 'cbm_oa_w_' . $k ); delete_transient( 'cbm_oa_w_' . $k ); setcookie( 'cbs_next', '', array( 'expires' => 1, 'path' => '/', 'secure' => true, 'httponly' => true, 'samesite' => 'Lax' ) );
	if ( is_array( $q ) ) { wp_safe_redirect( cbs_url( 'oauth/authorize?' . http_build_query( $q, '', '&', PHP_QUERY_RFC3986 ) ), 303 ); exit; }
}

/* ---------- the assistant asks ---------- */
function cbm_oa_ask( $post ) {
	$a = (string) ( $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '' ); if ( '' === $a && function_exists( 'getallheaders' ) ) foreach ( getallheaders() as $k => $v ) if ( 'authorization' === strtolower( $k ) ) $a = $v;
	$id = ''; $x = null; if ( preg_match( '/^Bearer (cla_([a-f0-9]{10})[a-f0-9]{64})$/Di', trim( $a ), $m ) ) { $x = cbm_oa_conns()[ $m[2] ] ?? null; if ( $x && hash_equals( $x['th'], hash( 'sha256', $m[1] ) ) && $x['te'] > time() ) $id = $m[2]; }
	if ( ! $id ) cbm_oa_json( array( 'error' => '' === $a ? 'unauthorized' : 'invalid_token' ), 401, array( 'WWW-Authenticate' => 'Bearer ' . ( '' === $a ? '' : 'error="invalid_token", ' ) . 'resource_metadata="' . cbm_oa_iss() . '/.well-known/oauth-protected-resource/mcp", scope="line.read"' ) );
	if ( ! $post ) cbm_oa_json( null, 405, array( 'Allow' => 'POST' ) );
	if ( cbm_oa_often( 'ask' . $id, 400, HOUR_IN_SECONDS ) ) cbm_oa_json( array( 'error' => 'slow_down' ), 429, array( 'Retry-After' => '600' ) );
	$m = json_decode( (string) file_get_contents( 'php://input', false, null, 0, 200000 ), true ); list( $o, $code ) = cbm_look_rpc( is_array( $m ) ? $m : array(), $x['see'], function ( $tool, $what ) use ( $id, $x ) { cbm_oa_log( $id, $x['who'], $tool, $what ); } ); cbm_oa_json( $o, $code );
}

/* ---------- Settings ---------- */
function cbm_oa_info() {
	if ( ! cbm_oa_on() ) return array( 'look' => 0, 'mcp' => '', 'conns' => array() ); global $wpdb; cbm_oa_db(); $o = array(); $l = cbm_oa_conns(); $s = cbm_oa_sees(); $t = array();
	if ( $l ) foreach ( $wpdb->get_results( 'SELECT cid, MAX(at) a FROM ' . cbm_oa_t() . " WHERE tool NOT IN ('on','off','stop') GROUP BY cid", ARRAY_A ) as $r ) $t[ $r['cid'] ] = strtotime( $r['a'] . ' UTC' );
	foreach ( $l as $id => $x ) $o[] = array( 'id' => (string) $id, 'who' => $x['who'], 'at' => $x['at'], 'exp' => $x['exp'], 'last' => $t[ $id ] ?? 0, 'see' => $x['see'] ); return array( 'look' => 1, 'mcp' => cbm_oa_mcp(), 'conns' => $o );
}
function cbm_oa_r_log() { // what the assistants opened, newest first
	global $wpdb; cbm_oa_db(); return array( 'items' => array_map( function ( $x ) { return array( 'at' => str_replace( ' ', 'T', $x['at'] ) . 'Z', 'who' => $x['who'], 'tool' => $x['tool'], 'what' => $x['what'] ); }, $wpdb->get_results( 'SELECT * FROM ' . cbm_oa_t() . ' ORDER BY id DESC LIMIT 200', ARRAY_A ) ) );
}
function cbm_oa_set( $do, $id ) {
	if ( 'look' === $do ) { delete_option( 'cbm_look_key' ); cbm_oa_db(); update_option( 'cbm_oa_on', 1, true ); }
	elseif ( 'nolook' === $do ) { cbm_oa_edit( function ( &$l ) { foreach ( $l as $i => $x ) cbm_oa_log( $i, $x['who'], 'off' ); $l = array(); } ); delete_option( 'cbm_oa_on' ); }
	elseif ( 'cut' === $do ) cbm_oa_edit( function ( &$l ) use ( $id ) { if ( isset( $l[ $id ] ) ) { cbm_oa_log( $id, $l[ $id ]['who'], 'off' ); unset( $l[ $id ] ); } } );
	else return false; return true;
}
add_action( 'rest_api_init', function () { register_rest_route( 'cbmail/v1', '/sms/ailog', array( 'methods' => 'GET', 'callback' => 'cbm_oa_r_log', 'permission_callback' => 'cbm_can' ) ); } );
