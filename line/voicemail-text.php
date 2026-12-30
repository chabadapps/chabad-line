<?php
/**
 * Chabad Line: voicemails as text. Done on this server with an open speech-to-text program
 * (../voicemail-text, Whisper large-v3-turbo), so no sound goes to another company and it costs nothing. The text is kept in the voicemail's row (body).
 * Starts right after a voicemail comes in; the 5-minute job catches what was missed. One at a time, low priority, at most 3 tries.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

function cbm_vt_dir() { return CBL_DATA . '/voicemail-text'; }
function cbm_vt_run() {
	global $wpdb; $t = cbm_sms_table(); $d = cbm_vt_dir(); if ( 'cli' !== PHP_SAPI || ! is_file( "$d/text.py" ) ) return 0;
	$lock = fopen( "$d/lock", 'c' ); if ( ! $lock || ! flock( $lock, LOCK_EX | LOCK_NB ) ) return 0; $n = 0; $c = cbm_sms_cred();
	foreach ( $wpdb->get_results( "SELECT id, media FROM $t WHERE dir = 'cin' AND status = 'voicemail' AND body = '' ORDER BY id DESC LIMIT 20", ARRAY_A ) as $x ) {
		$m = (array) json_decode( $x['media'], true ); $id = (string) ( $m[0]['id'] ?? '' ); $try = (int) ( $m[0]['try'] ?? 0 );
		if ( $n >= 3 || $try >= 3 || ! empty( $m[0]['none'] ) || ! preg_match( '/^RE[0-9a-f]{32}$/', $id ) ) continue;
		$n++; $m[0]['try'] = $try + 1; $wpdb->update( $t, array( 'media' => wp_json_encode( $m ) ), array( 'id' => $x['id'] ) );
		$r = wp_remote_get( 'https://api.twilio.com/2010-04-01/Accounts/' . $c['TWILIO_ACCOUNT_SID'] . '/Recordings/' . $id . '.wav', array( 'timeout' => 30, 'headers' => array( 'Authorization' => 'Basic ' . base64_encode( $c['TWILIO_API_KEY_SID'] . ':' . $c['TWILIO_API_KEY_SECRET'] ) ) ) );
		if ( is_wp_error( $r ) || 200 !== (int) wp_remote_retrieve_response_code( $r ) ) continue;
		$f = "$d/now.wav"; file_put_contents( $f, wp_remote_retrieve_body( $r ) ); chmod( $f, 0600 );
		$o = array(); exec( 'nice -n 15 timeout 400 ' . escapeshellarg( "$d/venv/bin/python" ) . ' ' . escapeshellarg( "$d/text.py" ) . ' ' . escapeshellarg( $f ) . ' 2>/dev/null', $o ); unlink( $f );
		$j = json_decode( (string) end( $o ), true ); if ( ! is_array( $j ) ) continue;
		$s = mb_substr( trim( sanitize_text_field( (string) $j['text'] ) ), 0, 4000 ); if ( '' === $s ) $m[0]['none'] = 1; // nothing was said
		$wpdb->check_connection( false ); $wpdb->update( $t, array( 'body' => $s, 'media' => wp_json_encode( $m ) ), array( 'id' => $x['id'] ) );
	}
	flock( $lock, LOCK_UN ); return $n;
}
add_action( 'cbm_sched_tick', 'cbm_vt_run', 99 );
/** Right after a voicemail: do it in the background. */
add_filter( 'cb_ivr_answer', function ( $x, $step ) {
	if ( 'recorded' === $step && function_exists( 'exec' ) ) try { @exec( 'cd ' . escapeshellarg( untrailingslashit( ABSPATH ) ) . ' && (sleep 3; ' . cbl_php() . ' cron.php run ' . escapeshellarg( 'cbm_vt_run();' ) . ') >/dev/null 2>&1 &' ); } catch ( Throwable $e ) {}
	return $x;
}, 30, 2 );
