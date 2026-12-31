<?php
/**
 * Chabad Line: questions by text, the word MENU, CALL ME, and a form for a website. All off until turned on in Settings.
 * Option cbm_asks: [{id, on, words, name, kind (a key of cbm_fu_kinds), qs[], end}]. Option cbm_ask_st: who is in the middle, {number: {s = the set as it was when they began, a[] = answers, at, sid = our last text,
 * had = something from before still waits, hold = what came on Shabbat, go = not begun yet (Shabbat)}}. Transient cbm_tmenu_<md5>: the numbered list somebody got, for one hour.
 * Nothing is sent on Shabbat or Yom Tov: an answer is held and the questions go on afterward (5-minute job).
 */
if ( ! defined( 'ABSPATH' ) ) exit;
const CBM_ASK_DAY = 40; // texts a day to one number, from everything on this page

function cbm_asks() { return array_values( (array) get_option( 'cbm_asks', array() ) ); }
function cbm_asks_on() { return cbm_line()['asks'] ? array_values( array_filter( cbm_asks(), function ( $s ) { return ! empty( $s['on'] ); } ) ) : array(); }
/** Ready-made ones to begin from. They promise nothing and name no dates. */
function cbm_asks_ready() {
	$n = 'What is your name?'; $w = 'Which days and times are good for you?'; $e = 'Thank you! We have your answers and will contact you.';
	return array(
		array( 'name' => 'Mezuzah', 'kind' => 'mezuzah', 'words' => 'mezuzah, mezuza, mezuzos, mezuzot', 'qs' => array( $n, 'What do you need: a new mezuzah, checking one you have, or help putting it up?', 'How many doorways is it for?', 'What is the address?', $w ), 'end' => $e ),
		array( 'name' => 'Shofar', 'kind' => 'visit', 'words' => 'shofar', 'qs' => array( $n, 'Who would like to hear the shofar, and where? Please write the address.', 'About how many people will be there?', 'Is there anything we should know, like how to get in?' ), 'end' => $e ),
		array( 'name' => 'Megillah', 'kind' => 'visit', 'words' => 'megillah, megilla', 'qs' => array( $n, 'Who would like to hear the Megillah, and where? Please write the address.', 'About how many people will be there?', 'Is there anything we should know, like how to get in?' ), 'end' => $e ),
		array( 'name' => 'Menorah', 'kind' => 'order', 'words' => 'menorah, chanukah candles', 'qs' => array( $n, 'What do you need: a menorah, candles, or both?', 'How many?', 'Can you pick it up? If not, please write your address.' ), 'end' => $e ),
		array( 'name' => 'Matzah', 'kind' => 'order', 'words' => 'matzah, matza, matzo', 'qs' => array( $n, 'How much matzah would you like?', 'Do you need a special kind, like whole wheat or spelt?', 'Can you pick it up? If not, please write your address.' ), 'end' => $e ),
		array( 'name' => 'Shabbat meal', 'kind' => 'order', 'words' => 'shabbat meal, shabbos meal, shabbat dinner, shabbos dinner', 'qs' => array( $n, 'Which Shabbat, and which meal?', 'How many adults and how many children?', 'Is there a food allergy we should know about?' ), 'end' => 'Thank you! We have your answers and will contact you to confirm.' ),
		array( 'name' => 'Visit', 'kind' => 'visit', 'words' => 'visit', 'qs' => array( $n, 'Who would like a visit, and where?', 'Is there something you would like us to bring or help with?', $w ), 'end' => $e ) );
}

/* ---------- a word can do only one thing ---------- */
/** Every word in use: {word: what it does}. $skip = 'asks:<id>', 'answers', 'mword' or 'grp:<id>', what is being saved now. */
function cbm_words_used( $skip = '' ) {
	$o = array(); $l = cbm_line(); $put = function ( $s, $w ) use ( &$o ) { foreach ( explode( ',', (string) $s ) as $x ) if ( '' !== $x = cbm_line_norm( $x ) ) $o[ $x ] = $w; };
	foreach ( cbm_asks() as $s ) if ( $s['on'] && 'asks:' . $s['id'] !== $skip ) $put( $s['words'], 'your questions “' . $s['name'] . '”' );
	if ( 'answers' !== $skip ) foreach ( $l['answers'] as $a ) $put( $a[0], 'an automatic answer' );
	if ( 'mword' !== $skip ) $put( $l['mword'], 'the minyan request' );
	foreach ( cbm_grp_all() as $id => $g ) if ( "grp:$id" !== $skip ) $put( $g['word'] ?? '', 'the group “' . $g['name'] . '”' );
	return $o;
}
/** '' = these words are free, or what is wrong. */
function cbm_words_bad( $words, $skip ) {
	$u = cbm_words_used( $skip ); $r = cbm_line_reserved(); foreach ( $words as $w ) { if ( in_array( $w, $r, true ) ) return "The word “{$w}” already does something else."; if ( isset( $u[ $w ] ) ) return "The word “{$w}” is already used by {$u[ $w ]}."; } return '';
}

/* ---------- small helpers ---------- */
function cbm_ask_st( $f = null ) { return $f ? cbm_class_do( 'cbm_ask_st', $f ) : cbm_grp_opt( 'cbm_ask_st' ); }
function cbm_ask_put( $peer, $x ) { cbm_ask_st( function ( $l ) use ( $peer, $x ) { if ( $x ) $l[ $peer ] = $x; else unset( $l[ $peer ] ); return $l; } ); }
/** One automatic text; gives its id, or '' when it could not or may not go. */
function cbm_ask_say( $peer, $s ) {
	if ( '' === trim( $s ) || cb_ivr_quiet() || ! cbm_sms_ready() || cbm_line_blocked( $peer ) || cbm_line_stopped( $peer ) ) return ''; $k = 'cbm_ask_' . md5( $peer ); $c = (int) get_transient( $k ); if ( $c >= CBM_ASK_DAY ) return ''; set_transient( $k, $c + 1, DAY_IN_SECONDS );
	$d = cbm_line_post( $peer, cbm_line_text( cbm_grp_plain( cbm_live( $s, $peer ) ) ), array(), 1 ); return is_wp_error( $d ) ? '' : (string) $d['sid'];
}
/** What we sent this person since then, other than that text: 'man' = somebody wrote it, 'auto' = automatic or to a list, '' = nothing. */
function cbm_ask_wrote( $peer, $at, $sid ) {
	global $wpdb; $a = $wpdb->get_var( $wpdb->prepare( 'SELECT MIN( IF( dir = \'out\', auto, 1 ) ) FROM ' . cbm_sms_table() . " WHERE peer = %s AND dir IN ('out','grp') AND sid <> %s AND ( created_at > %s OR id > %d )", $peer, $sid, gmdate( 'Y-m-d H:i:s', $at ), '' === $sid ? PHP_INT_MAX : (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . cbm_sms_table() . ' WHERE sid = %s', $sid ) ) ) );
	return null === $a ? '' : ( (int) $a ? 'auto' : 'man' );
}
/** Was something else waiting for an answer before the text that just came? Then this conversation stays on the list. */
function cbm_ask_had( $peer ) {
	global $wpdb; $done = (int) ( cbm_grp_opt( 'cbm_wait_done' )[ $peer ] ?? 0 ); $first = true;
	foreach ( $wpdb->get_results( $wpdb->prepare( 'SELECT dir, status, subj, auto, body, created_at FROM ' . cbm_sms_table() . " WHERE peer = %s AND dir IN ('in','out','cin','cal') ORDER BY created_at DESC, id DESC LIMIT 25", $peer ), ARRAY_A ) as $x ) {
		if ( $first && 'in' === $x['dir'] ) { $first = false; continue; } $new = strtotime( $x['created_at'] . ' UTC' ) > $done;
		if ( 'out' === $x['dir'] ) { if ( $x['auto'] ) continue; return $new && in_array( $x['status'], array( 'failed', 'undelivered', 'canceled' ), true ); }
		if ( 'cal' === $x['dir'] ) { if ( 'done' === $x['status'] && ! in_array( $x['subj'], array( 'Left voicemail', 'No answer' ), true ) ) return false; continue; }
		if ( 'cin' === $x['dir'] ) { if ( 'done' === $x['status'] ) return false; if ( in_array( $x['status'], array( 'missed', 'voicemail' ), true ) ) return $new; continue; }
		if ( cbm_react_is( $x['body'] ) || preg_match( '/^\s*(stop|stopall|unsubscribe|cancel|end|quit|start|unstop)\s*$/i', $x['body'] ) ) continue; return $new;
	}
	return false;
}
/** Taken care of: the follow-up is on the list, so the conversation is not listed again. */
function cbm_ask_done( $peer ) { cbm_class_do( 'cbm_wait_done', function ( $l ) use ( $peer ) { $l[ $peer ] = time(); return $l; } ); }
/** A follow-up. A second request of the same kind goes under the first one instead of taking its place. */
function cbm_ask_fu( $a ) {
	if ( '1' !== get_option( 'cbm_fu_db' ) ) return 0; global $wpdb; $old = (string) $wpdb->get_var( $wpdb->prepare( 'SELECT note FROM ' . cbm_fu_t() . " WHERE peer = %s AND kind = %s AND src = %s AND st = 'open' ORDER BY id DESC LIMIT 1", $a['peer'], $a['kind'], $a['src'] ) );
	if ( '' !== $old && '' !== $a['note'] && false === mb_strpos( $old, $a['note'] ) ) $a['note'] = mb_substr( $a['note'] . "\n\nBefore that:\n" . $old, 0, 4000 ); elseif ( '' !== $old ) $a['note'] = $old; return cbm_fu_ask( $a );
}

/* ---------- questions by text ---------- */
function cbm_ask_q( $x ) { $n = count( $x['s']['qs'] ); $i = count( $x['a'] ); return ( $n > 1 ? ( $i + 1 ) . " of $n: " : '' ) . $x['s']['qs'][ $i ]; }
/** Sends the next question, or finishes. */
function cbm_ask_next( $peer, $x, $before = '' ) {
	unset( $x['hold'], $x['go'] ); if ( count( $x['a'] ) >= count( $x['s']['qs'] ) ) { cbm_ask_put( $peer, null ); cbm_ask_end( $peer, $x, '' ); cbm_ask_say( $peer, $x['s']['end'] ); return; }
	$x['at'] = time(); $x['sid'] = ''; cbm_ask_put( $peer, $x ); $sid = cbm_ask_say( $peer, $before . cbm_ask_q( $x ) );
	if ( '' === $sid ) { cbm_ask_put( $peer, null ); cbm_ask_end( $peer, $x, 'The next question could not be sent.' ); return; }
	cbm_ask_st( function ( $l ) use ( $peer, $sid ) { if ( isset( $l[ $peer ] ) ) $l[ $peer ]['sid'] = $sid; return $l; } );
}
/** The answers, on the list of follow-ups. $why = why it stopped before the end. */
function cbm_ask_end( $peer, $x, $why ) {
	if ( ! $x['a'] ) return; $n = array( $x['s']['name'] ); foreach ( $x['a'] as $i => $a ) $n[] = $x['s']['qs'][ $i ] . "\n" . $a; if ( $why ) $n[] = "Not finished. $why";
	if ( cbm_ask_fu( array( 'peer' => $peer, 'name' => '', 'kind' => $x['s']['kind'], 'title' => $x['s']['name'] . ( $why ? ' (not finished)' : '' ), 'note' => implode( "\n\n", $n ), 'src' => 'text' ) ) && empty( $x['had'] ) ) cbm_ask_done( $peer );
}
function cbm_ask_begin( $peer, $s, $had ) {
	$x = array( 's' => array( 'name' => $s['name'], 'kind' => $s['kind'], 'qs' => $s['qs'], 'end' => $s['end'] ), 'a' => array(), 'at' => time(), 'sid' => '', 'had' => $had ? 1 : 0 );
	if ( cb_ivr_quiet() ) { cbm_ask_put( $peer, $x + array( 'go' => 1 ) ); return; }
	cbm_ask_next( $peer, $x, ( cbl( 'org' ) . ': ' ) . ( count( $s['qs'] ) > 1 ? 'A few short questions. Text BACK to change your last answer or EXIT to leave. ' : '' ) );
}
function cbm_ask_step( $peer, $x, $body ) {
	$n = cbm_line_norm( $body ); if ( 'exit' === $n ) { cbm_ask_put( $peer, null ); cbm_ask_say( $peer, 'OK, we stopped the questions. You can text us any time.' ); return; }
	if ( 'back' === $n ) array_pop( $x['a'] ); else $x['a'][] = mb_substr( '' !== trim( $body ) ? trim( $body ) : '(sent a picture or file)', 0, 500 ); cbm_ask_next( $peer, $x );
}
/** A text of somebody in the middle of questions. True = it was an answer, and nothing else looks at it. */
function cbm_ask_in( $peer, $body ) {
	if ( ! cbm_line()['asks'] ) return false; $x = cbm_ask_st()[ $peer ] ?? null; if ( ! $x ) return false; $n = cbm_line_norm( $body );
	if ( cbm_line_blocked( $peer ) || in_array( $n, array( 'stop', 'stopall', 'unsubscribe', 'cancel', 'end', 'quit' ), true ) ) { cbm_ask_put( $peer, null ); return false; } if ( in_array( $n, array( 'start', 'unstop', 'help', 'info' ), true ) || cbm_react_is( $body ) ) return false;
	if ( ! isset( $x['hold'] ) && empty( $x['go'] ) ) {
		if ( $x['at'] < time() - DAY_IN_SECONDS ) return false; // the 5-minute job puts away what was answered
		$w = cbm_ask_wrote( $peer, $x['at'], $x['sid'] ); if ( 'man' === $w ) { cbm_ask_put( $peer, null ); cbm_ask_end( $peer, $x, 'You wrote to them yourself.' ); return false; }
		if ( 'auto' === $w && ( in_array( $n, array( 'yes', 'no', 'ok' ), true ) || cbm_give_amount( $body ) ) ) return false; // more likely an answer to the donation or the minyan request
	}
	if ( cb_ivr_quiet() || isset( $x['hold'] ) || ! empty( $x['go'] ) ) { // held until after Shabbat
		cbm_ask_st( function ( $l ) use ( $peer, $body, $n ) { if ( ! isset( $l[ $peer ] ) ) return $l; $y = &$l[ $peer ]; if ( ! empty( $y['go'] ) ) { if ( 'exit' === $n ) unset( $l[ $peer ] ); else $y['had'] = 1; return $l; } $y['hold'] = isset( $y['hold'] ) && ! in_array( $n, array( 'back', 'exit' ), true ) ? mb_substr( $y['hold'] . "\n" . $body, 0, 500 ) : $body; return $l; } ); return true;
	}
	cbm_ask_step( $peer, $x, $body ); return true;
}
function cbm_ask_word( $peer, $n ) { foreach ( cbm_asks_on() as $s ) if ( in_array( $n, array_map( 'cbm_line_norm', explode( ',', $s['words'] ) ), true ) ) { if ( ! cbm_line_blocked( $peer ) && cbm_sms_ready() ) cbm_ask_begin( $peer, $s, cbm_ask_had( $peer ) ); return true; } return false; }
/** After Shabbat: go on. After 24 hours without an answer: keep what was answered. */
function cbm_ask_tick() {
	$l = cbm_ask_st(); if ( ! $l || cb_ivr_quiet() ) return; $off = ! cbm_line()['asks']; $day = cbm_grp_ok( cbm_line_now() );
	foreach ( $l as $peer => $x ) {
		$peer = (string) $peer; $held = isset( $x['hold'] ) || ! empty( $x['go'] );
		if ( $off || ( ! $held && $x['at'] < time() - DAY_IN_SECONDS ) ) { cbm_ask_put( $peer, null ); if ( isset( $x['hold'] ) && ! in_array( cbm_line_norm( $x['hold'] ), array( 'back', 'exit' ), true ) ) $x['a'][] = $x['hold']; cbm_ask_end( $peer, $x, $off ? 'Questions by text were turned off.' : 'No answer for 24 hours.' ); continue; }
		if ( ! $held || ! $day ) continue; if ( 'man' === cbm_ask_wrote( $peer, $x['at'], $x['sid'] ) ) { cbm_ask_put( $peer, null ); if ( isset( $x['hold'] ) && ! in_array( cbm_line_norm( $x['hold'] ), array( 'back', 'exit' ), true ) ) $x['a'][] = $x['hold']; cbm_ask_end( $peer, $x, 'You wrote to them yourself.' ); continue; }
		if ( ! empty( $x['go'] ) ) cbm_ask_begin( $peer, $x['s'], $x['had'] ); else cbm_ask_step( $peer, $x, (string) $x['hold'] );
	}
}
add_action( 'cbm_sched_tick', function () { try { cbm_ask_tick(); } catch ( Throwable $e ) { error_log( 'Chabad Line, questions: ' . $e->getMessage() ); } }, 46 );

/* ---------- MENU and CALL ME ---------- */
function cbm_tmenu_items() {
	$o = array(); foreach ( cbm_asks_on() as $s ) $o[] = array( 'ask', $s['id'], $s['name'] );
	if ( cbm_line()['auto'] ) foreach ( cbm_line()['answers'] as $a ) { $w = trim( explode( ',', $a[0] )[0] ); $o[] = array( 'ans', cbm_line_norm( $w ), mb_strtoupper( mb_substr( $w, 0, 1 ) ) . mb_substr( $w, 1 ) ); }
	$o = array_slice( $o, 0, 15 ); $o[] = array( 'talk', '', 'Speak with someone' ); return $o;
}
function cbm_tmenu_send( $peer ) {
	$l = cbm_tmenu_items(); $s = ( cbl( 'org' ) . ': How can we help? Reply with a number.' ); foreach ( $l as $i => $x ) $s .= "\n" . ( $i + 1 ) . ' ' . $x[2]; $had = cbm_ask_had( $peer );
	$at = time(); $sid = cbm_ask_say( $peer, $s . "\nReply STOP to opt out." ); if ( '' === $sid ) return; set_transient( 'cbm_tmenu_' . md5( $peer ), array( 'l' => $l, 'at' => $at, 'sid' => $sid, 'had' => $had ? 1 : 0 ), HOUR_IN_SECONDS ); if ( ! $had ) cbm_ask_done( $peer );
}
/** A number after MENU, if the list is the last thing we sent. */
function cbm_tmenu_in( $peer, $body ) {
	if ( ! cbm_line()['tmenu'] || ! preg_match( '/^\s*#?(\d{1,2})[.)]?\s*$/', $body, $m ) || cb_ivr_quiet() ) return false; $k = 'cbm_tmenu_' . md5( $peer ); $x = get_transient( $k ); if ( ! $x || $x['at'] < time() - HOUR_IN_SECONDS || '' !== cbm_ask_wrote( $peer, $x['at'], $x['sid'] ) ) return false;
	$i = $x['l'][ (int) $m[1] - 1 ] ?? null; $at = time(); $sid = '';
	if ( ! $i ) $sid = cbm_ask_say( $peer, 'Please reply with a number from 1 to ' . count( $x['l'] ) . '.' );
	elseif ( 'ask' === $i[0] ) { delete_transient( $k ); foreach ( cbm_asks_on() as $s ) if ( $s['id'] === $i[1] ) { cbm_ask_begin( $peer, $s, $x['had'] ); return true; } return false; }
	elseif ( 'talk' === $i[0] ) { cbm_ask_call( $peer, 'Would like to speak with someone', $x['had'] ); delete_transient( $k ); return true; }
	else { foreach ( cbm_line()['answers'] as $a ) if ( in_array( $i[1], array_map( 'cbm_line_norm', explode( ',', $a[0] ) ), true ) ) { $sid = cbm_ask_say( $peer, $a[1] ); break; } if ( ! $x['had'] && '' !== $sid ) cbm_ask_done( $peer ); }
	if ( '' === $sid ) return false; set_transient( $k, array( 'at' => $at, 'sid' => $sid ) + $x, HOUR_IN_SECONDS ); return true; // they can choose another one
}
/** Wants a call: on the list, and an answer. On Shabbat only on the list. */
function cbm_ask_call( $peer, $title, $had ) { if ( ! cbm_ask_fu( array( 'peer' => $peer, 'name' => '', 'kind' => 'call', 'title' => $title, 'note' => '', 'src' => 'text' ) ) ) return; if ( ! $had ) cbm_ask_done( $peer ); cbm_ask_say( $peer, ( cbl( 'org' ) . ': Thank you. We have your request and will call you at this number.' ) ); }
/** The words of this page. True = done. */
function cbm_ask_words( $peer, $body ) {
	$n = cbm_line_norm( $body ); if ( '' === $n || cbm_line_stopped( $peer ) ) return false; if ( cbm_ask_word( $peer, $n ) ) return true; $o = cbm_line(); if ( cbm_line_blocked( $peer ) ) return false;
	if ( $o['tmenu'] && 'menu' === $n ) { if ( ! cb_ivr_quiet() ) cbm_tmenu_send( $peer ); return true; }
	if ( $o['callme'] && in_array( $n, array( 'call me', 'callme', 'please call me', 'call me please' ), true ) ) { cbm_ask_call( $peer, 'Asked for a call by text', cbm_ask_had( $peer ) ); return true; }
	return false;
}

/* ---------- Settings ---------- */
function cbm_asks_info() { return array( 'askl' => cbm_asks(), 'askready' => cbm_asks_ready(), 'askkinds' => cbm_fu_kinds(), 'webu' => cbs_url( 'ask' ), 'webc' => '<iframe src="' . cbs_url( 'ask' ) . '" title="Contact Chabad" loading="lazy" style="width:100%;height:830px;border:0"></iframe>' ); }
function cbm_asks_r( WP_REST_Request $q ) {
	$do = (string) $q['do']; $id = preg_replace( '/[^a-f0-9]/', '', (string) $q['id'] ); $l = cbm_asks(); $at = array_search( $id, array_column( $l, 'id' ), true );
	if ( 'del' === $do ) { if ( false === $at ) return cbm_line_bad( 'It is already gone.', 404 ); array_splice( $l, $at, 1 ); update_option( 'cbm_asks', $l, true ); return cbm_line_state(); }
	if ( 'save' !== $do ) return cbm_line_bad( 'This could not be done.' ); if ( '' !== $id && false === $at ) return cbm_line_bad( 'These questions were not found.', 404 ); if ( '' === $id && count( $l ) >= 12 ) return cbm_line_bad( 'At most 12 sets of questions.' );
	$name = mb_substr( trim( sanitize_text_field( (string) $q['name'] ) ), 0, 40 ); if ( '' === $name ) return cbm_line_bad( 'Please give it a name.' ); $kind = (string) $q['kind']; if ( ! isset( cbm_fu_kinds()[ $kind ] ) ) return cbm_line_bad( 'Please choose what it is about.' );
	$w = array_values( array_unique( array_filter( array_map( 'cbm_line_norm', explode( ',', (string) $q['words'] ) ), 'strlen' ) ) ); if ( ! $w ) return cbm_line_bad( 'Write the word people text.' ); if ( mb_strlen( implode( ', ', $w ) ) > 150 ) return cbm_line_bad( 'Those are too many words (150 letters at most).' ); foreach ( $w as $x ) if ( preg_match( '/^\d+$/', $x ) || mb_strlen( $x ) < 2 ) return cbm_line_bad( 'A word needs two letters or more.' );
	$on = '1' === (string) $q['on'] ? 1 : 0; if ( $on && $b = cbm_words_bad( $w, 'asks:' . $id ) ) return cbm_line_bad( $b );
	$qs = array(); foreach ( preg_split( '/\R/u', (string) $q['qs'] ) as $x ) { $x = trim( sanitize_text_field( $x ) ); if ( '' === $x ) continue; if ( mb_strlen( $x ) > 200 ) return cbm_line_bad( 'A question can have 200 letters at most.' ); $qs[] = $x; } if ( ! $qs ) return cbm_line_bad( 'Write at least one question.' ); if ( count( $qs ) > 8 ) return cbm_line_bad( 'At most 8 questions. People stop answering when there are too many.' );
	$end = trim( sanitize_textarea_field( (string) $q['end'] ) ); if ( '' === $end || mb_strlen( $end ) > 300 ) return cbm_line_bad( '' === $end ? 'Write what they get at the end.' : 'The last text is too long (300 letters at most).' );
	$v = array( 'id' => $id ?: bin2hex( random_bytes( 4 ) ), 'on' => $on, 'words' => implode( ', ', $w ), 'name' => $name, 'kind' => $kind, 'qs' => $qs, 'end' => $end ); if ( false === $at ) $l[] = $v; else $l[ $at ] = $v; update_option( 'cbm_asks', $l, true ); return cbm_line_state();
}
add_action( 'rest_api_init', function () { register_rest_route( 'cbmail/v1', '/sms/asks', array( 'methods' => 'POST', 'callback' => 'cbm_asks_r', 'permission_callback' => 'cbm_can' ) ); } );

/* ---------- the form for a website: line…/ask, alone or in a frame. Sends no text, saves no contact. ---------- */
function cbm_web_kinds() { return array( 'call' => 'Please call me', 'mezuzah' => 'Mezuzah', 'tefillin' => 'Tefillin', 'candles' => 'Shabbat candles', 'name' => 'Jewish name', 'study' => 'Torah study', 'kitchen' => 'Kosher kitchen', 'life' => 'Bris, wedding or other life event', 'visit' => 'A visit', 'order' => 'Order or reservation', 'other' => 'Something else' ); }
function cbm_web_tok( $t ) { return $t . '.' . substr( hash_hmac( 'sha256', "cbm-web|$t", wp_salt( 'nonce' ) ), 0, 32 ); }
/** Seconds since the form was opened, -1 = not ours. */
function cbm_web_age( $s ) { $t = (int) explode( '.', (string) $s )[0]; return $t > 0 && hash_equals( cbm_web_tok( $t ), (string) $s ) ? time() - $t : -1; }
/** Checks and saves one form. '' = saved (or quietly dropped), or what to say. */
function cbm_web_take( $p ) {
	$g = function ( $k, $n, $area = false ) use ( $p ) { $v = is_string( $p[ $k ] ?? null ) ? $p[ $k ] : ''; return mb_substr( trim( $area ? sanitize_textarea_field( $v ) : sanitize_text_field( $v ) ), 0, $n ); };
	if ( '' !== $g( 'website', 50 ) ) return ''; $a = cbm_web_age( $g( 't', 80 ) ); if ( $a < 0 || $a > DAY_IN_SECONDS ) return 'This page was open for too long. Please send it again.'; if ( $a < 2 ) return 'That was very fast. Please send it again.';
	$name = $g( 'name', 100 ); $ph = cbm_sms_e164( $g( 'phone', 30 ) ); $k = $g( 'about', 12 ); $m = $g( 'message', 1500, true ); $kinds = cbm_web_kinds();
	if ( '' === $name ) return 'Please write your name.'; if ( ! cbm_call_ok( $ph ) ) return 'Please check the phone number.'; if ( ! isset( $kinds[ $k ] ) ) return 'Please choose what it is about.'; if ( 'other' === $k && '' === $m ) return 'Please write a message.';
	$i = 'cbm_web_ip_' . md5( cbm_ip() ); $n = (int) get_transient( $i ); $d = 'cbm_web_day_' . cbm_line_now()->format( 'Ymd' ); $all = (int) get_transient( $d ); if ( $n >= 6 || $all >= 150 ) return ( 'Too many forms were sent. Please try again later, or call ' . cbl( 'num' ) . '.' );
	set_transient( $i, $n + 1, HOUR_IN_SECONDS ); set_transient( $d, $all + 1, DAY_IN_SECONDS ); if ( cbm_line_blocked( $ph ) ) return '';
	return cbm_ask_fu( array( 'peer' => $ph, 'name' => $name, 'kind' => $k, 'title' => $kinds[ $k ] . ' (website)', 'note' => "Name on the form: $name" . ( '' !== $m ? "\n$m" : '' ), 'src' => 'web' ) ) ? '' : ( 'This could not be sent. Please call ' . cbl( 'num' ) . '.' );
}
function cbm_web_page() {
	if ( ! cbm_line()['webform'] ) return; header_remove( 'X-Frame-Options' ); header( 'Content-Type: text/html; charset=utf-8' ); $org = cbl( 'org' ); $err = ''; $ok = isset( $_GET['ok'] ); $v = array( 'name' => '', 'phone' => '', 'about' => (string) ( is_string( $_GET['about'] ?? null ) ? $_GET['about'] : '' ), 'message' => '' );
	if ( 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) { $p = wp_unslash( $_POST ); $err = cbm_web_take( $p ); if ( '' === $err ) { wp_redirect( cbs_url( 'ask?ok=1' ), 303 ); exit; } foreach ( $v as $k => $x ) $v[ $k ] = is_string( $p[ $k ] ?? null ) ? mb_substr( $p[ $k ], 0, 1500 ) : ''; }
	?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex, nofollow"><title>Contact us</title><link rel="icon" href="<?php echo esc_url( cbs_icon( 192 ) ); ?>"><style>
*{box-sizing:border-box}body{margin:0;background:#f6f3ee;color:#33262b;font:17px/1.45 -apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Helvetica,Arial,sans-serif}main{max-width:480px;margin:0 auto;padding:28px 16px 40px}header{text-align:center;margin-bottom:20px}header img{width:56px;height:56px;border-radius:14px}h1{margin:12px 0 2px;font-size:26px;font-weight:600;line-height:1.25}header p{margin:0;color:#6d5f64}form,.c{background:#fff;border-radius:22px;padding:20px;box-shadow:0 1px 3px rgba(60,31,42,.1)}.o{display:block;margin-bottom:14px;color:#6d5f64;font-size:15px}.o input,.o select,.o textarea{display:block;width:100%;margin-top:5px;padding:12px 14px;border:1.5px solid #ddd3d6;border-radius:14px;background:#fff;font:inherit;font-size:17px;color:#33262b}.o select{-webkit-appearance:none;appearance:none;min-height:50px;padding-right:40px;background:#fff url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='%236d5f64'%3E%3Cpath d='M7 10l5 5 5-5z'/%3E%3C/svg%3E") right 10px center/24px no-repeat}.o textarea{resize:vertical}.o :focus{outline:3px solid #e3a9ba;outline-offset:1px;border-color:#8a1538}.h{position:absolute;left:-9999px;width:1px;height:1px;overflow:hidden}button{width:100%;margin-top:4px;padding:15px;border:0;border-radius:28px;background:#8a1538;color:#fff;font:inherit;font-size:18px;font-weight:600;cursor:pointer}button:focus-visible{outline:3px solid #e3a9ba;outline-offset:2px}.e{margin:0 0 14px;color:#b3261e;font-weight:600}.c{text-align:center;padding:30px 20px}
</style></head><body><main><header><img src="<?php echo esc_url( cbs_icon( 192 ) ); ?>" alt=""><h1><?php echo $ok ? 'Thank you!' : 'Contact us'; ?></h1><p><?php echo esc_html( $org ); ?></p></header>
<?php if ( $ok ) : ?><div class="c">We have your request and will contact you.</div>
<?php else : ?><form method="post" action="<?php echo esc_url( cbs_url( 'ask' ) ); ?>"><?php if ( $err ) echo '<p class="e" role="alert">' . esc_html( $err ) . '</p>'; ?><input type="hidden" name="t" value="<?php echo esc_attr( cbm_web_tok( time() ) ); ?>">
<label class="o">Your name<input name="name" maxlength="100" autocomplete="name" required value="<?php echo esc_attr( $v['name'] ); ?>"></label>
<label class="o">Phone number<input name="phone" type="tel" maxlength="30" autocomplete="tel" required value="<?php echo esc_attr( $v['phone'] ); ?>"></label>
<label class="o">What is it about?<select name="about" required><option value="">Choose</option><?php foreach ( cbm_web_kinds() as $k => $t ) echo '<option value="' . esc_attr( $k ) . '"' . ( $k === $v['about'] ? ' selected' : '' ) . '>' . esc_html( $t ) . '</option>'; ?></select></label>
<label class="o">Message<textarea name="message" rows="4" maxlength="1500"><?php echo esc_textarea( $v['message'] ); ?></textarea></label>
<div class="h" aria-hidden="true"><label>Website<input name="website" tabindex="-1" autocomplete="off"></label></div><button>Send</button></form>
<?php endif; ?></main></body></html><?php exit;
}
