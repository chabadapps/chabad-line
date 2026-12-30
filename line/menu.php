<?php
/** Chabad Line: the phone menu. Twilio calls /wp-json/cb/v1/ivr/<key>/<step> and gets the answer (TwiML) back. The keys and the words come from Setup (option cbl_menu). Nothing rings on Shabbat or Yom Tov. */
if ( ! defined( 'ABSPATH' ) ) exit;

function cb_ivr_opt( $k ) { $o = (array) get_option( 'cb_ivr', array() ); return (string) ( $o[ $k ] ?? '' ); }
function cb_ivr_url( $step, $q = array() ) { return esc_url_raw( add_query_arg( $q, ( cbl( 'api' ) . 'cb/v1/ivr/' ) . cb_ivr_opt( 'key' ) . '/' . $step ) ); }
function cb_ivr_x( $s ) { return htmlspecialchars( (string) $s, ENT_XML1 | ENT_QUOTES, 'UTF-8' ); }
function cb_ivr_say( $t ) { $x = apply_filters( 'cb_ivr_say', null, (string) $t ); return null !== $x ? $x : '<Say voice="Polly.Joanna-Neural">' . cb_ivr_x( $t ) . '</Say>'; }
/** {key: l = title, do = ring | info, say = what callers hear}; 9 = urgent, 0 = a message, # = the class line. */
function cb_ivr_menu() { $m = get_option( 'cbl_menu' ); return is_array( $m ) ? $m : cbl_menu_default(); }
function cb_ivr_topics() { $o = array(); foreach ( cb_ivr_menu() as $k => $x ) $o[ (string) $k ] = $x['l']; return $o + array( '9' => 'Urgent', '0' => 'Message' ); }
function cb_ivr_cred() { return cbl_twilio(); }

/** What Twilio writes in X-Twilio-Signature: the whole address, then every field by name, signed with the Auth Token. */
function cb_ivr_sig( $url, $p, $token ) { ksort( $p, SORT_STRING ); foreach ( $p as $k => $v ) $url .= $k . ( is_array( $v ) ? implode( '', $v ) : $v ); return base64_encode( hash_hmac( 'sha1', $url, $token, true ) ); }
/**
 * Is this post really from Twilio? The Auth Token from Setup has to prove itself first: until one signature matched, a wrong one is only written in the log, so a wrong token can never silence the phone.
 * After that a wrong signature is refused, unless Twilio says that the token was changed there.
 */
function cb_ivr_signed( $r ) {
	$c = cb_ivr_cred(); $t = (string) ( $c['TWILIO_AUTH_TOKEN'] ?? '' ); if ( '' === $t ) return true;
	$u = ( 0 === strpos( home_url(), 'http://' ) ? 'http://' : 'https://' ) . (string) ( $_SERVER['HTTP_HOST'] ?? '' ) . wp_unslash( (string) ( $_SERVER['REQUEST_URI'] ?? '' ) ); $me = substr( hash( 'sha256', 'cb-ivr-sig|' . $t ), 0, 16 );
	if ( hash_equals( cb_ivr_sig( $u, (array) $r->get_body_params(), $t ), (string) $r->get_header( 'x_twilio_signature' ) ) ) { if ( get_option( 'cb_ivr_sig' ) !== $me ) update_option( 'cb_ivr_sig', $me, true ); return true; }
	$on = get_option( 'cb_ivr_sig' ) === $me; error_log( 'Phone line: a post without the right Twilio signature' . ( $on ? '' : ' (only watching)' ) ); if ( ! $on ) return true;
	$ok = get_transient( 'cb_ivr_tok' );
	if ( ! $ok ) { $x = wp_remote_get( 'https://api.twilio.com/2010-04-01/Accounts/' . $c['TWILIO_ACCOUNT_SID'] . '.json', array( 'timeout' => 5, 'headers' => array( 'Authorization' => 'Basic ' . base64_encode( $c['TWILIO_ACCOUNT_SID'] . ':' . $t ) ) ) ); $ok = 401 === (int) wp_remote_retrieve_response_code( $x ) ? 'old' : 'good'; set_transient( 'cb_ivr_tok', $ok, 60 ); if ( 'old' === $ok ) error_log( 'Phone line: the Twilio Auth Token was changed, please save the new one' ); }
	return 'old' === $ok;
}

/** Shabbat or a Yom Tov day on which work is forbidden (outside Israel; Chol Hamoed is not included). */
function cb_ivr_holy( DateTimeInterface $d ) {
	if ( '6' === $d->format( 'w' ) ) return true;
	if ( ! function_exists( 'jdtojewish' ) ) return false;
	list( $m, $dd ) = array_map( 'intval', explode( '/', jdtojewish( gregoriantojd( (int) $d->format( 'n' ), (int) $d->format( 'j' ), (int) $d->format( 'Y' ) ) ) ) ); // 1 Tishrei, 8 Nissan, 10 Sivan
	return ( 1 === $m && in_array( $dd, array( 1, 2, 10, 15, 16, 22, 23 ), true ) ) || ( 8 === $m && in_array( $dd, array( 15, 16, 21, 22 ), true ) ) || ( 10 === $m && in_array( $dd, array( 6, 7 ), true ) );
}
function cb_ivr_days() { $o = array(); if ( function_exists( 'cb_zman_fetch' ) ) foreach ( (array) ( cb_zman_fetch()['days'] ?? array() ) as $d ) $o[ $d['ymd'] ] = $d; return $o; }
/** True from candle lighting until the end of Shabbat / Yom Tov. */
function cb_ivr_quiet( ?DateTimeImmutable $now = null ) {
	$tz = new DateTimeZone( cbl( 'tz' ) ); $now = $now ?: new DateTimeImmutable( 'now', $tz );
	$days = cb_ivr_days(); $z = $days[ $now->format( 'Y-m-d' ) ]['z'] ?? array();
	$at = function ( $time, $fallback ) use ( $now, $tz ) { $t = $time ? DateTimeImmutable::createFromFormat( 'Y-m-d g:i A', $now->format( 'Y-m-d' ) . ' ' . $time, $tz ) : false; return $t ?: $now->modify( $fallback ); };
	$tom = cb_ivr_holy( $now->modify( '+1 day' ) );
	if ( cb_ivr_holy( $now ) ) return $tom || $now < $at( $z['ShabbatEndTime']['time'] ?? $z['Tzeis']['time'] ?? '', '23:59' );
	if ( ! $tom ) return false;
	$start = ! empty( $z['CandleLighting']['time'] ) ? $at( $z['CandleLighting']['time'], '14:00' ) : ( ! empty( $z['Shkiah']['time'] ) ? $at( $z['Shkiah']['time'], '14:00' )->modify( '-18 minutes' ) : $now->modify( '14:00' ) );
	return $now >= $start;
}

/** The coming candle lighting and end times, as spoken text. */
function cb_ivr_times() {
	$now = new DateTimeImmutable( 'now', new DateTimeZone( cbl( 'tz' ) ) ); $t = array(); $ended = false;
	foreach ( cb_ivr_days() as $ymd => $d ) {
		if ( $ymd < $now->format( 'Y-m-d' ) || $ended ) continue;
		$day = new DateTimeImmutable( $ymd . ' 12:00', new DateTimeZone( cbl( 'tz' ) ) ); $l = $day->format( 'l, F j' );
		$holy = cb_ivr_holy( $day ); $next = cb_ivr_holy( $day->modify( '+1 day' ) );
		if ( ! empty( $d['z']['CandleLighting']['time'] ) ) $t[] = "On $l, candle lighting is at " . $d['z']['CandleLighting']['time'] . '.';
		$e = $d['z']['ShabbatEndTime']['time'] ?? ( $holy ? ( $d['z']['Tzeis']['time'] ?? '' ) : '' );
		if ( $holy && ! $next && $e ) {
			if ( $ymd === $now->format( 'Y-m-d' ) && ! cb_ivr_quiet( $now ) ) { $t = array(); continue; } // it is already over: go on to the next one
			$t[] = ( '6' === $day->format( 'w' ) ? 'Shabbat' : 'The holiday' ) . " ends on $l, at $e."; $ended = true;
		}
	}
	return $t ? implode( ' ', $t ) : 'Candle lighting times are at Chabad dot org.';
}

/** A prompt during which any menu key works. $one = topic that 1 rings from here. */
function cb_ivr_gather( $inner, $one = '', $timeout = 6 ) {
	return '<Gather input="dtmf" numDigits="1" finishOnKey="" timeout="' . (int) $timeout . '" action="' . cb_ivr_x( cb_ivr_url( 'key', $one ? array( 'one' => $one ) : array() ) ) . '">' . $inner . '</Gather>';
}
function cb_ivr_go( $step, $q = array() ) { return '<Redirect>' . cb_ivr_x( cb_ivr_url( $step, $q ) ) . '</Redirect>'; }

function cb_ivr_ring( $topic, $p ) {
	$ring = cb_ivr_opt( 'ring' ); $from = (string) ( $p['From'] ?? '' ); $line = (string) ( $p['To'] ?? '' );
	$tail = function ( $n ) { return substr( preg_replace( '/\D/', '', (string) $n ), -10 ); };
	if ( ! $ring || ( ! empty( $p['ForwardedFrom'] ) && $tail( $p['ForwardedFrom'] ) === $tail( $ring ) ) ) return cb_ivr_go( 'message', array( 't' => $topic ) ); // forwarded from the phone we would ring: it would loop
	if ( apply_filters( 'cb_ivr_quiet_now', cb_ivr_quiet() ) ) return cb_ivr_go( 'message', array( 't' => $topic, 'why' => 'quiet' ) );
	if ( ( $c = apply_filters( 'cb_ivr_closed', false, $topic ) ) && 'paused' === $c && $r = apply_filters( 'cb_ivr_paused', null ) ) return cb_ivr_say( 'One moment please.' ) . $r . cb_ivr_go( 'message', array( 't' => $topic, 'why' => 'missed' ) ); // paused: it rings for the caller only
	if ( $c ) return cb_ivr_go( 'message', array( 't' => $topic, 'why' => 'paused' === $c ? 'paused' : 'closed' ) ); // office hours, set in Chabad Line (line/line.php)
	$id = $line; // the phone rings from the Chabad number; Chabad Line tells who is calling (before: the caller's own number)
	do_action( 'cb_ivr_ringing', $from, $topic );
	return cb_ivr_say( (string) apply_filters( 'cb_ivr_ring_say', 'One moment please.' ) ) . '<Dial timeout="25" timeLimit="7200" callerId="' . cb_ivr_x( $id ) . '" action="' . cb_ivr_x( cb_ivr_url( 'after', array( 't' => $topic ) ) ) . '"><Number url="' . cb_ivr_x( cb_ivr_url( 'whisper', array( 't' => $topic ) ) ) . '">' . cb_ivr_x( $ring ) . '</Number></Dial>';
}

function cb_ivr_step( $step, $q, $p ) {
	$x = apply_filters( 'cb_ivr_menu', null, $step, $q, $p ); if ( null !== $x ) return $x; // the menu made in Chabad Line (menu-tab.php); what follows is the simple menu from Setup: it answers when that one is off or fails
	$topics = cb_ivr_topics(); $t = isset( $topics[ $q['t'] ?? '' ] ) ? (string) $q['t'] : '0';
	switch ( $step ) {
		case 'start':
			$g = (string) get_option( 'cbl_greeting_url' ); return cb_ivr_gather( $g ? '<Play>' . cb_ivr_x( $g ) . '</Play>' : cb_ivr_say( cbl_greeting() ), '', 7 ) . cb_ivr_go( 'message' );
		case 'key':
			$k = (string) ( $p['Digits'] ?? '' ); $one = (string) ( $q['one'] ?? '' );
			$m = cb_ivr_menu(); if ( '1' === $k && isset( $m[ $one ] ) && 'info' === $m[ $one ]['do'] ) return cb_ivr_ring( $one, $p );
			if ( '9' === $k || ( isset( $m[ $k ] ) && 'ring' === $m[ $k ]['do'] ) ) return cb_ivr_ring( $k, $p );
			if ( '0' === $k ) return cb_ivr_go( 'message' );
			if ( isset( $m[ $k ] ) ) return cb_ivr_gather( cb_ivr_say( str_replace( '{times}', cb_ivr_times(), $m[ $k ]['say'] ) . ' To speak with someone, press 1. To leave a message, press 0. To return to the main menu, press star.' ), $k, 8 ) . cb_ivr_go( 'message', array( 't' => $k ) );
			return ( '*' === $k ? '' : cb_ivr_say( 'Sorry, that is not one of the options.' ) ) . cb_ivr_go( 'start' );
		case 'whisper': // heard only by the person who answers; keeps a cell phone's own voicemail from taking the call
			return '<Gather input="dtmf" numDigits="1" timeout="8" action="' . cb_ivr_x( cb_ivr_url( 'accept' ) ) . '">' . cb_ivr_say( 'Chabad phone line. Option ' . $t . ': ' . $topics[ $t ] . '. Press 1 to take the call.' ) . cb_ivr_say( 'Press 1 to take the call.' ) . '</Gather><Hangup/>';
		case 'accept':
			if ( '1' !== ( $p['Digits'] ?? '' ) ) return '<Hangup/>';
			set_transient( 'cb_ivr_ok_' . md5( (string) ( $p['ParentCallSid'] ?? '' ) ), 1, 3 * HOUR_IN_SECONDS );
			return ''; // an empty answer connects the two sides
		case 'after':
			if ( get_transient( 'cb_ivr_ok_' . md5( (string) ( $p['CallSid'] ?? '' ) ) ) ) return '<Hangup/>';
			return cb_ivr_go( 'message', array( 't' => $t, 'why' => 'missed' ) );
		case 'message':
			$why = (string) ( $q['why'] ?? '' );
			$say = 'quiet' === $why ? 'Our phones are not answered on Shabbat and Jewish holidays. Please leave a message after the tone, and we will return your call afterward.'
				: ( in_array( $why, array( 'closed', 'paused' ), true ) ? ( 'paused' === $why ? 'We cannot come to the phone right now.' : 'You have reached us outside our phone hours.' ) . ' Please leave your name, your number and a message after the tone, and we will call you back.' . ( apply_filters( 'cb_ivr_urgent', false ) ? ' For urgent rabbinical assistance, press 9.' : '' ) : ( 'missed' === $why ? 'We are sorry we missed you. Please leave your name, your number and a message after the tone.' : 'Please leave your name, your number and a message after the tone.' ) );
			if ( '9' === $t ) $say .= ' If anyone is in danger, please hang up and call 9 1 1.';
			return cb_ivr_gather( cb_ivr_say( $say ), '', 1 )
				. '<Record maxLength="240" timeout="6" finishOnKey="#" playBeep="true" action="' . cb_ivr_x( cb_ivr_url( 'bye' ) ) . '" recordingStatusCallback="' . cb_ivr_x( cb_ivr_url( 'recorded', array( 't' => $t, 'from' => preg_replace( '/[^\d]/', '', (string) ( $p['From'] ?? '' ) ) ) ) ) . '"/>'
				. cb_ivr_say( 'We did not hear a message. Goodbye.' ) . '<Hangup/>';
		case 'bye':
			return cb_ivr_say( 'Thank you. Your message was received. Goodbye.' ) . '<Hangup/>';
		case 'recorded':
			cb_ivr_mail( $t, $q, $p ); return '';
	}
	return '<Hangup/>';
}

/** E-mail a voicemail with the recording attached. */
function cb_ivr_mail( $t, $q, $p ) {
	if ( '' === cb_ivr_opt( 'email' ) ) return; // no copies by e-mail: voicemails are in Chabad Line
	$sid = (string) ( $p['RecordingSid'] ?? '' ); $sec = (int) ( $p['RecordingDuration'] ?? 0 );
	if ( ! preg_match( '/^RE[0-9a-f]{32}$/', $sid ) || $sec < 1 || get_transient( 'cb_ivr_m_' . $sid ) ) return;
	$c = cb_ivr_cred(); $file = '';
	$r = wp_remote_get( 'https://api.twilio.com/2010-04-01/Accounts/' . ( $c['TWILIO_ACCOUNT_SID'] ?? '' ) . '/Recordings/' . $sid . '.mp3', array( 'timeout' => 10, 'headers' => array( 'Authorization' => 'Basic ' . base64_encode( ( $c['TWILIO_API_KEY_SID'] ?? '' ) . ':' . ( $c['TWILIO_API_KEY_SECRET'] ?? '' ) ) ) ) );
	if ( ! is_wp_error( $r ) && 200 === wp_remote_retrieve_response_code( $r ) ) { $file = get_temp_dir() . 'voicemail-' . wp_date( 'Y-m-d-His' ) . '-' . substr( $sid, -6 ) . '.mp3'; if ( ! file_put_contents( $file, wp_remote_retrieve_body( $r ) ) ) $file = ''; }
	$d = substr( preg_replace( '/\D/', '', (string) ( $q['from'] ?? '' ) ), -10 ); $who = 10 === strlen( $d ) ? substr( $d, 0, 3 ) . '-' . substr( $d, 3, 3 ) . '-' . substr( $d, 6 ) : 'unknown number';
	$b = cbm_menu_item( cbm_menu(), $q['b'] ?? '' ); $topic = $b ? $b['name'] : cb_ivr_topics()[ $t ]; if ( ! empty( $b['urgent'] ) ) $t = '9';
	$ok = wp_mail( cb_ivr_opt( 'email' ), ( '9' === $t ? 'URGENT voicemail' : 'Voicemail' ) . " from $who: $topic",
		"New message on the Chabad phone line, {$GLOBALS['cbl']['pnum']}.\n\nFrom: $who\nMenu choice: $topic\nTime: " . wp_date( 'l, F j, g:i A', null, new DateTimeZone( cbl( 'tz' ) ) ) . "\nLength: $sec seconds\n\n" . ( $file ? 'The recording is attached.' : ( "The recording could not be attached. You can listen to it in Chabad Line: " . cbl( 'url/' ) . "#voicemail" ) ), '', $file ? array( $file ) : array() );
	if ( $ok ) set_transient( 'cb_ivr_m_' . $sid, 1, DAY_IN_SECONDS );
	if ( $file ) @unlink( $file );
}

add_action( 'rest_api_init', function () {
	register_rest_route( 'cb/v1', '/ivr/(?P<key>[a-f0-9]{32})/(?P<step>[a-z]+)', array(
		'methods'             => 'POST',
		'permission_callback' => function ( $r ) {
			$k = cb_ivr_opt( 'key' ); $p = $r->get_body_params(); $c = cb_ivr_cred();
			return $k && hash_equals( $k, (string) $r->get_url_params()['key'] ) && ! empty( $c['TWILIO_ACCOUNT_SID'] ) && hash_equals( $c['TWILIO_ACCOUNT_SID'], (string) ( $p['AccountSid'] ?? '' ) ) && cb_ivr_signed( $r );
		},
		'callback'            => function ( $r ) {
			$x = apply_filters( 'cb_ivr_answer', null, $r->get_url_params()['step'], $r->get_query_params(), $r->get_body_params() ); // a call started in Chabad Messages (line/calls.php)
			if ( null === $x ) $x = cb_ivr_step( $r->get_url_params()['step'], $r->get_query_params(), $r->get_body_params() );
			nocache_headers(); header( 'Content-Type: text/xml; charset=utf-8' );
			echo '<?xml version="1.0" encoding="UTF-8"?><Response>' . $x . '</Response>'; // phpcs:ignore
			exit;
		},
	) );
} );
