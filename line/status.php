<?php
/**
 * Chabad Line: System status. Every line comes from a real check: ok = it was checked and works, warn = needs attention, off = not set up, err = does not work, new = nothing to check yet.
 * The 5-minute job checks the main ones once an hour and tells the owner once a day when something broke. That the job itself stopped is seen when the app is opened (cbm_st_sick).
 * Options: cbm_tick = when the job last finished; cbm_st = {check: {st, s, at, since, told}}.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

add_action( 'cbm_sched_tick', function () { update_option( 'cbm_tick', time(), false ); }, 999 );
function cbm_st_ago( $t ) { $s = time() - $t; return $s < 90 ? 'a moment ago' : ( $s < 5400 ? round( $s / 60 ) . ' minutes ago' : ( $s < 129600 ? round( $s / 3600 ) . ' hours ago' : round( $s / 86400 ) . ' days ago' ) ); }
function cbm_st_get( $url, $h ) { $r = wp_remote_get( $url, array( 'timeout' => 8, 'headers' => $h ) ); return is_wp_error( $r ) ? 0 : (int) wp_remote_retrieve_response_code( $r ); }
/** The checks: name, function. Each gives back [state, what to say, where to fix it]. */
function cbm_st_list() {
	global $wpdb; $t = cbm_sms_table(); $o = cbm_line();
	return array(
		'twilio' => array( 'Twilio connection', function () {
			$c = cbm_sms_cred(); if ( empty( $c['TWILIO_ACCOUNT_SID'] ) ) return array( 'off', 'Twilio is not connected yet.' ); $d = cbm_sms_api( 'GET', '.json', null, 8 ); if ( is_wp_error( $d ) ) return array( 'err', 'Twilio did not accept the connection: ' . $d->get_error_message() );
			if ( 'active' !== ( $d['status'] ?? '' ) ) return array( 'err', 'Your Twilio account is ' . sanitize_text_field( (string) ( $d['status'] ?? 'not active' ) ) . '. Calls and texts may not work.' );
			$b = cbm_sms_api( 'GET', '/Balance.json', null, 8 ); $m = is_wp_error( $b ) || ! isset( $b['balance'] ) ? null : (float) $b['balance']; return null !== $m && $m < 5 ? array( 'warn', 'Only $' . number_format( $m, 2 ) . ' is left. Add money in Twilio before it runs out.' ) : array( 'ok', 'Connected.' . ( null !== $m ? ' $' . number_format( $m, 2 ) . ' left.' : '' ) );
		} ),
		'number' => array( 'Phone number', function () {
			$n = cbm_sms_e164( cbm_sms_cred()['TWILIO_PHONE_NUMBER'] ?? '' ); if ( ! $n ) return array( 'off', 'No phone number yet.' ); $d = cbm_sms_api( 'GET', '/IncomingPhoneNumbers.json?PhoneNumber=' . rawurlencode( $n ), null, 8 ); if ( is_wp_error( $d ) ) return array( 'err', 'It could not be checked: ' . $d->get_error_message() );
			$x = $d['incoming_phone_numbers'][0] ?? null; if ( ! $x ) return array( 'err', cbm_sms_pretty( $n ) . ' is not in your Twilio account.' ); $h = wp_parse_url( cbm_sms_hook( 'in' ), PHP_URL_HOST ); $v = wp_parse_url( (string) $x['voice_url'], PHP_URL_HOST ) === $h || ! empty( $x['voice_application_sid'] ); $s = wp_parse_url( (string) $x['sms_url'], PHP_URL_HOST ) === $h || ! empty( $x['sms_application_sid'] );
			return $v && $s ? array( 'ok', cbm_sms_pretty( $n ) . ' sends its calls and texts here.' ) : array( $v ? 'warn' : 'err', cbm_sms_pretty( $n ) . ': ' . ( $v ? 'texts' : ( $s ? 'calls' : 'calls and texts' ) ) . ' do not come here. Check the number in Twilio.' );
		} ),
		'spare' => array( 'Spare greeting', function () { // TwiML Bin, see SETUP
			$what = 'It answers calls when your website does not.'; $n = cbm_sms_e164( cbm_sms_cred()['TWILIO_PHONE_NUMBER'] ?? '' ); if ( ! $n ) return array( 'off', $what ); $d = cbm_sms_api( 'GET', '/IncomingPhoneNumbers.json?PhoneNumber=' . rawurlencode( $n ), null, 8 ); if ( is_wp_error( $d ) ) return array( 'warn', 'It could not be checked just now.' );
			$x = $d['incoming_phone_numbers'][0] ?? array(); $h = strtolower( (string) wp_parse_url( (string) ( $x['voice_fallback_url'] ?? '' ), PHP_URL_HOST ) ); $us = false; foreach ( array( cbm_sms_hook( 'in' ), home_url() ) as $u ) { $w = preg_replace( '/^www\./', '', strtolower( (string) wp_parse_url( $u, PHP_URL_HOST ) ) ); if ( '' !== $w && ( $h === $w || '.' . $w === substr( $h, -strlen( $w ) - 1 ) ) ) $us = true; }
			return '' === $h || $us || ! empty( $x['voice_application_sid'] ) ? array( 'off', $what . ( $us ? ' The one in Twilio is on your own website, so it would be down too.' : ' Without it, callers then hear an error. SETUP says how to add it in Twilio.' ) ) : array( 'ok', 'When your website does not answer, callers hear the spare greeting in Twilio.' );
		} ),
		'flow' => array( 'Call Flow', function () { if ( ! cbm_menu_on() ) return array( 'off', 'Callers get the simple menu.', 'menu/check' ); $n = count( cbm_menu_check() ); return $n ? array( 'warn', $n . ( 1 === $n ? ' thing' : ' things' ) . ' to look at.', 'menu/check' ) : array( 'ok', 'Everything looks right.', 'menu/check' ); } ),
		'texts' => array( 'Texting', function () use ( $wpdb, $t ) {
			if ( ! cbm_sms_ready() ) return array( 'warn', 'No text was delivered yet. The phone companies may still be approving your number.' ); $l = $wpdb->get_col( "SELECT status FROM $t WHERE dir IN ('out','grp') AND status IN ('delivered','read','failed','undelivered') ORDER BY id DESC LIMIT 10" ); $bad = count( array_intersect( $l, array( 'failed', 'undelivered' ) ) );
			return $bad >= 5 && $bad * 2 > count( $l ) ? array( 'err', "$bad of the last " . count( $l ) . ' texts did not arrive.' ) : ( $l ? array( $bad ? 'warn' : 'ok', $bad ? "$bad of the last " . count( $l ) . ' texts did not arrive.' : 'The last texts were delivered.' ) : array( 'new', 'Texts go through. None were sent lately.' ) );
		} ),
		'jobs' => array( 'Background work', function () { $a = (int) get_option( 'cbm_tick' ); return ! $a ? array( 'new', 'It has not run yet since this page was added. It runs every 5 minutes.' ) : ( time() - $a < 900 ? array( 'ok', 'Last ran ' . cbm_st_ago( $a ) . '. It sends texts for later, reminders and summaries.' ) : array( 'err', 'It last ran ' . cbm_st_ago( $a ) . '. Texts for later and reminders are waiting. Check the scheduled task (cron) on your server.' ) ); } ),
		'crm' => array( cbm_crm_word(), function () {
			$want = ! function_exists( 'cbl_crm' ) || '' !== cbl_crm(); if ( ! $want ) return array( 'off', 'No contacts system is connected.' ); if ( ! cbm_civi() ) return function_exists( 'cbl_crm' ) ? array( 'err', 'It does not answer just now. Names and gifts may be missing.' ) : array( 'off', 'CiviCRM is not installed here.' );
			try { $n = count( \Civi\Api4\Contact::get( false )->addSelect( 'id' )->setLimit( 1 )->execute() ); return array( 'ok', $n ? 'It answers.' : 'It answers, and has no people yet.' ); } catch ( Throwable $e ) { return array( 'err', 'It could not be read. Names and gifts may be missing.' ); }
		} ),
		'cal' => array( 'Shabbat and Yom Tov calendar', function () { $l = array_keys( cb_ivr_days() ); $m = $l ? max( $l ) : ''; $d = $m ? (int) round( ( strtotime( $m ) - time() ) / DAY_IN_SECONDS ) : 0; return ! $l || $d < 1 ? array( 'err', 'The times could not be read. The phone still closes from Friday afternoon, but the exact times are missing.' ) : ( $d < 4 ? array( 'warn', 'The times are known only until ' . gmdate( 'F j', strtotime( $m ) ) . '.' ) : array( 'ok', 'The times are known until ' . gmdate( 'F j', strtotime( $m ) ) . '.' ) ); } ),
		'vt' => array( 'Voicemail as text', function () use ( $wpdb, $t ) {
			if ( ! is_file( cbm_vt_dir() . '/text.py' ) ) return array( 'off', 'Not installed. You can still listen to every voicemail.' ); $n = 0; foreach ( $wpdb->get_col( $wpdb->prepare( "SELECT media FROM $t WHERE dir = 'cin' AND status = 'voicemail' AND body = '' AND created_at > %s AND created_at < %s", gmdate( 'Y-m-d H:i:s', time() - 14 * DAY_IN_SECONDS ), gmdate( 'Y-m-d H:i:s', time() - HOUR_IN_SECONDS ) ) ) as $m ) if ( empty( json_decode( $m, true )[0]['none'] ) ) $n++;
			if ( $n ) return array( 'warn', $n . ( 1 === $n ? ' voicemail has' : ' voicemails have' ) . ' no text after an hour. You can still listen.' ); return $wpdb->get_var( "SELECT id FROM $t WHERE dir = 'cin' AND status = 'voicemail' AND body <> '' LIMIT 1" ) ? array( 'ok', 'Every voicemail has its text.' ) : array( 'new', 'Installed. No voicemail came in yet.' );
		} ),
		'lvt' => array( 'Voicemail while they speak', function () { return ! cbm_lvt_has() ? array( 'off', 'Not installed. The text comes after the voicemail.' ) : ( empty( cbm_line()['livevm'] ) ? array( 'off', 'Turned off in Settings.', 'settings/notif' ) : ( cbm_lvt_up() ? array( 'ok', 'The program on your server answers.' ) : array( 'warn', 'The program on your server does not answer. Voicemails still come in, and their text comes afterwards.' ) ) ); } ),
		'notes' => array( 'Call notes', function () use ( $wpdb, $t, $o ) {
			if ( ! $o['ai'] ) return array( 'off', 'Turned off in Settings.', 'settings/rec' ); if ( ! is_file( cbm_an_dir() . '/notes.py' ) ) return array( 'off', 'The program is not installed on this server.' ); $l = cbm_an_next(); $old = $l ? time() - strtotime( $l[0]['created_at'] . ' UTC' ) : 0;
			return $old > 6 * HOUR_IN_SECONDS ? array( 'warn', count( $l ) . ( 1 === count( $l ) ? ' call is' : ' calls are' ) . ' still waiting for notes, the first since ' . cbm_st_ago( time() - $old ) . '.' ) : ( $wpdb->get_var( "SELECT id FROM $t WHERE dir = 'ain' LIMIT 1" ) ? array( 'ok', $l ? 'Working on ' . count( $l ) . ' now.' : 'Nothing is waiting.' ) : array( 'new', 'Turned on. No recorded call has notes yet.' ) );
		} ),
		'stripe' => array( 'Stripe', function () { $k = cbm_give_key(); if ( '' === $k ) return array( 'off', 'Not connected. It is needed only for donations.', 'settings/give' ); $c = cbm_st_get( 'https://api.stripe.com/v1/balance', array( 'Authorization' => 'Bearer ' . $k ) ); return 200 === $c || 403 === $c ? array( 'ok', 'Connected' . ( false !== strpos( $k, '_test_' ) ? ' with a test key: no real card is charged.' : '.' ) ) : ( 401 === $c ? array( 'err', 'Stripe does not accept the key any more.' ) : array( 'warn', 'Stripe did not answer just now.' ) ); } ),
		'ai' => array( 'Claude', function () { $k = (string) get_option( 'cbm_ai_key' ); if ( '' === $k ) return array( 'off', 'No key. It is needed only for the AI features.', 'settings/ai' ); $k = cbm_ai_key(); $c = '' === $k ? 401 : cbm_st_get( 'https://api.anthropic.com/v1/models?limit=1', array( 'x-api-key' => $k, 'anthropic-version' => '2023-06-01' ) ); return 200 === $c ? array( 'ok', 'Your key works.' ) : ( in_array( $c, array( 401, 403 ), true ) ? array( 'err', 'Claude does not accept your key any more.', 'settings/ai' ) : array( 'warn', 'Claude did not answer just now.' ) ); } ),
		'mail' => array( 'Email', function () { $m = (array) get_option( 'cbm_st_mail', array() ); $s = (int) ( $m['ok'] ?? 0 ); $b = (int) ( $m['bad'] ?? 0 ); return $b > $s ? array( 'err', 'The last email could not be sent, ' . cbm_st_ago( $b ) . '.' ) : ( $s ? array( 'ok', 'The last email went out ' . cbm_st_ago( $s ) . '.' ) : array( 'new', 'No email was sent yet since this page was added.' ) ); } ),
		'push' => array( 'Notifications', function () { $l = array_filter( cbm_push_subs(), function ( $x ) { return 'messages' === ( $x['app'] ?? 'messages' ); } ); return $l ? array( 'ok', count( $l ) . ( 1 === count( $l ) ? ' phone or computer gets' : ' phones and computers get' ) . ' them.', 'settings/notif' ) : array( 'warn', 'No phone gets notifications yet.', 'settings/notif' ); } ),
	);
}
add_action( 'wp_mail_succeeded', function () { $m = (array) get_option( 'cbm_st_mail', array() ); if ( time() - (int) ( $m['ok'] ?? 0 ) > 600 || ( $m['bad'] ?? 0 ) > ( $m['ok'] ?? 0 ) ) update_option( 'cbm_st_mail', array( 'ok' => time() ) + $m, false ); } );
add_action( 'wp_mail_failed', function () { update_option( 'cbm_st_mail', array( 'bad' => time() ) + (array) get_option( 'cbm_st_mail', array() ), false ); } );
function cbm_st_run( $only = null ) {
	$was = (array) get_option( 'cbm_st', array() ); $o = array();
	foreach ( cbm_st_list() as $k => $x ) { if ( $only && ! in_array( $k, $only, true ) ) continue; try { $r = $x[1](); } catch ( Throwable $e ) { error_log( "Chabad Line, status $k: " . $e->getMessage() ); $r = array( 'warn', 'This could not be checked just now.' ); }
		$w = $was[ $k ] ?? array(); $was[ $k ] = array( 't' => $x[0], 'st' => $r[0], 's' => $r[1], 'at' => time(), 'n' => 'err' === $r[0] ? (int) ( $w['n'] ?? 0 ) + 1 : 0, 'told' => (int) ( $w['told'] ?? 0 ) ); $o[] = array( 'k' => $k, 't' => $x[0], 'st' => $r[0], 's' => $r[1], 'go' => $r[2] ?? '' ); }
	update_option( 'cbm_st', $was, false ); return $o;
}
/** What to show on top of Home: only what is broken now. */
function cbm_st_sick() {
	$o = array(); $a = (int) get_option( 'cbm_tick' ); if ( $a && time() - $a > 1200 ) $o[] = 'Background work stopped ' . cbm_st_ago( $a ) . '. Texts for later and reminders are waiting.';
	foreach ( (array) get_option( 'cbm_st', array() ) as $k => $x ) if ( 'jobs' !== $k && 'err' === $x['st'] && $x['n'] > 1 && $x['at'] > time() - 3 * HOUR_IN_SECONDS ) $o[] = $x['t'] . ': ' . $x['s']; return $o;
}
add_action( 'cbm_sched_tick', function () {
	if ( get_transient( 'cbm_st_hour' ) ) return; set_transient( 'cbm_st_hour', 1, HOUR_IN_SECONDS - 60 ); $s = (array) get_option( 'cbm_st', array() ); cbm_st_run( array( 'twilio', 'number', 'texts', 'crm', 'cal', 'stripe', 'ai', 'mail' ) ); if ( cb_ivr_quiet() ) return;
	$was = (array) get_option( 'cbm_st', array() ); foreach ( $was as $k => $x ) if ( 'err' === $x['st'] && $x['n'] > 1 && $x['told'] < time() - DAY_IN_SECONDS ) { $was[ $k ]['told'] = time(); update_option( 'cbm_st', $was, false ); cbm_push_notify( 'texts', $x['t'] . ' needs attention', $x['s'], cbs_url( '#status' ), 'cbm-st-' . $k ); } // twice in a row, once a day
}, 101 );
add_action( 'rest_api_init', function () { register_rest_route( 'cbmail/v1', '/sms/status', array( 'methods' => 'GET', 'permission_callback' => 'cbm_can', 'callback' => function () { return array( 'items' => cbm_st_run() ); } ) ); } );
