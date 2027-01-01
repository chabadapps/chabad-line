<?php
/**
 * Chabad Line: the tab "Menu". What callers hear and what every number does.
 * Option cbm_menu = the menu. Until the first change it is made from the menu in Setup (cbm_menu_first()). Option cbm_menu_old = the last 30 versions, for Undo.
 * Option cbm_snd = recorded sounds {id: {n, sec, at, k, t}}, files <data>/ivr/s/<id>.wav. Twilio and the app get them at /snd/, under names nobody can guess.
 * Typed words are said by Twilio's voice, or by the voice program on this server when it is installed (programs/setup.sh voice): made once, <data>/ivr/v/<hash>.wav.
 * menu.php asks here first (filter cb_ivr_menu). Null = the simple menu from Setup, which also answers when anything here fails or when this menu is switched off.
 * Shabbat and Yom Tov come first, whatever is chosen: callers hear that it is Shabbat, the menu plays, nothing rings, every number takes a message.
 * A sound is a list of pieces: {s: id of a sound} or {t: words}. Words can hold {times} {ends} {after} {zmanim} {parsha} {class} {today}, and {from} {to} in an announcement.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

/* ---------- the menu ---------- */
function cbm_menu_first() {
	$t = function ( $x ) { return '' === $x ? array() : array( array( 't' => $x ) ); }; $own = trim( (string) get_option( 'cbl_greeting', '' ) ); // a greeting of one's own already says the numbers
	$key = function ( $id, $k, $name, $words, $x ) use ( $t, $own ) { return $x + array( 'id' => $id, 'k' => 'key', 'on' => 1, 'key' => (string) $k, 'name' => $name, 'snd' => $t( $own ? '' : $words ), 'num' => 1 ); }; $ring = array( 'do' => 'ring', 'to' => 'me' );
	$l = array( array( 'id' => 'hello', 'k' => 'say', 'on' => 1, 'name' => 'Welcome', 'snd' => $t( $own ?: 'Thank you for calling ' . cbl( 'org' ) . '.' ) ) );
	foreach ( cb_ivr_menu() as $k => $x ) $l[] = $key( "k$k", $k, $x['l'], 'For ' . ( preg_match( '/^(General|Donations|Questions|Events|Classes|Urgent|Visiting|Information)\b/', $x['l'] ) ? lcfirst( $x['l'] ) : $x['l'] ), 'info' === $x['do'] ? array( 'do' => 'say', 'to' => 'me', 'talk' => 1, 'msg' => $t( (string) $x['say'] ) ) : $ring );
	$l[] = $key( 'k9', 9, 'Urgent rabbinical assistance', cbm_line()['urgent'] ? 'For urgent rabbinical assistance' : '', $ring + array( 'urgent' => 1, 'any' => 1 ) );
	$l[] = $key( 'k0', 0, 'Leave a message', 'To leave a message', array( 'do' => 'vm' ) ); $l[] = $key( 'kstar', '*', 'Hear the options again', 'To hear the options again', array( 'do' => 'again' ) ); $l[] = $key( 'kclass', '#', 'Class line', '', array( 'do' => 'class' ) );
	return array( 'on' => get_option( 'cbl_greeting_url' ) ? 0 : 1, 'phones' => array(), 'ann' => array(), 'hello' => 0, 'press' => array(), 'sys' => array(), 'menus' => array( 'main' => array( 'name' => 'Main menu', 'end' => 'vm', 'items' => $l ) ) ); // a recorded greeting from Setup keeps playing until this menu is switched on
}
/** What is installed on this server: voice = says typed words, snd = cleans recordings, hear = writes down what a recording says. */
function cbl_prog( $k ) {
	static $o = null; if ( null === $o ) { $v = CBL_DATA . '/line-voice'; $t = CBL_DATA . '/voicemail-text/venv/bin/python'; $r = cbl_can_run(); $o = array( 'voice' => $r && is_file( "$v/venv/bin/python" ) && is_file( "$v/voice.py" ) && is_file( "$v/models/kokoro-v1.0.onnx" ) && is_file( "$v/models/voices-v1.0.bin" ), 'hear' => $r && is_file( $t ) && is_file( "$v/hear.py" ) ); $o['snd'] = $r && is_file( "$v/snd.py" ) && ( $o['voice'] || is_file( $t ) ); } return $o[ $k ];
}
function cbl_snd_url( $p ) { return home_url( "/snd/$p" ); }
/** Sends a sound: /snd/s/<id>.wav (recorded) or /snd/v/<hash>.wav (typed words). Phones ask for it in pieces. */
function cbl_snd_send( $p ) {
	if ( ! preg_match( '#^/snd/([sv]/[a-f0-9]{32,40}\.wav)$#', $p, $m ) || ! is_file( $f = CBL_DATA . "/ivr/$m[1]" ) ) return; $n = (int) filesize( $f ); $a = 0; $b = $n - 1; $e = '"' . $n . '-' . filemtime( $f ) . '"'; while ( ob_get_level() ) ob_end_clean();
	header_remove( 'Pragma' ); header_remove( 'Expires' ); header( 'Content-Type: audio/wav' ); header( 'Accept-Ranges: bytes' ); header( 'Cache-Control: public, max-age=86400' ); header( 'ETag: ' . $e ); header( 'X-Robots-Tag: noindex' ); header( 'X-Content-Type-Options: nosniff' );
	if ( trim( (string) wp_unslash( $_SERVER['HTTP_IF_NONE_MATCH'] ?? '' ) ) === $e ) { http_response_code( 304 ); exit; }
	if ( preg_match( '/^bytes=(\d*)-(\d*)$/', (string) ( $_SERVER['HTTP_RANGE'] ?? '' ), $r ) && '' !== $r[1] . $r[2] ) { if ( '' === $r[1] ) $a = max( 0, $n - (int) $r[2] ); else { $a = (int) $r[1]; if ( '' !== $r[2] ) $b = min( $b, (int) $r[2] ); } if ( $a > $b ) { http_response_code( 416 ); header( "Content-Range: bytes */$n" ); exit; } http_response_code( 206 ); header( "Content-Range: bytes $a-$b/$n" ); }
	else http_response_code( 200 ); header( 'Content-Length: ' . ( $b - $a + 1 ) ); if ( 'HEAD' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) echo file_get_contents( $f, false, null, $a, $b - $a + 1 ); exit;
}
/** Without the programs, the app itself turns a recording into the sound of a phone call (8 kHz, 16 bit, one channel). Here it is only checked and kept. Gives back the seconds, 0 = not right. */
function cbl_wav_in( $from, $to ) {
	$b = (string) file_get_contents( $from, false, null, 0, 15000000 ); if ( strlen( $b ) < 3000 || 'RIFF' !== substr( $b, 0, 4 ) || 'WAVEfmt ' !== substr( $b, 8, 8 ) || 'data' !== substr( $b, 36, 4 ) ) return 0; $h = unpack( 'vf/vc/Vr/Vb/va/vs', substr( $b, 20, 16 ) );
	if ( array( 1, 1, 8000, 16 ) !== array( $h['f'], $h['c'], $h['r'], $h['s'] ) ) return 0; $d = substr( $b, 44 ); $d = substr( $d, 0, strlen( $d ) & ~1 ); $n = strlen( $d ); $ok = file_put_contents( $to, 'RIFF' . pack( 'V', 36 + $n ) . 'WAVEfmt ' . pack( 'VvvVVvv', 16, 1, 1, 8000, 16000, 2, 16 ) . 'data' . pack( 'V', $n ) . $d ); return $ok ? round( $n / 16000, 2 ) : 0;
}
function cbm_menu_cutid( $k ) { return substr( hash( 'sha256', 'greeting|' . $k . '|' . cb_ivr_opt( 'key' ) ), 0, 32 ); }
/** The short sentences around the menu. [title, when it is heard, the words at first] */
function cbm_menu_sys() {
	return array(
		'shab'     => array( 'Welcome on Shabbat', 'Heard first, in place of the usual welcome', ( 'Good Shabbos, and thank you for calling ' . cbl( 'org' ) . '. We are closed for Shabbos, and the phone will not ring. You are welcome to choose from the menu and leave a message, and we will call you back after Shabbos. If anyone is in danger, please hang up and call 9 1 1.' ) ),
		'yt'       => array( 'Welcome on Yom Tov', 'Heard first, in place of the usual welcome', ( 'Good Yom Tov, and thank you for calling ' . cbl( 'org' ) . '. We are closed for the Jewish holiday, and the phone will not ring. You are welcome to choose from the menu and leave a message, and we will call you back after the holiday. If anyone is in danger, please hang up and call 9 1 1.' ) ),
		'vmshab'   => array( 'On Shabbat and Yom Tov', 'Before the tone', 'Please leave your name, your number and a message after the tone, and we will call you back {after}.' ),
		'vmmiss'   => array( 'When no one picks up', 'Before the tone', 'We are sorry we missed you. Please leave your name, your number and a message after the tone.' ),
		'vm'       => array( 'When they choose to leave a message', 'Before the tone', 'Please leave your name, your number and a message after the tone.' ),
		'vmclosed' => array( 'Outside phone hours', 'Before the tone', 'You have reached us outside our phone hours. Please leave your name, your number and a message after the tone, and we will call you back.' ),
		'vmpaused' => array( 'While calls are paused', 'Before the tone', 'We cannot come to the phone right now. Please leave your name, your number and a message after the tone, and we will call you back.' ),
		'closed'   => array( 'Welcome outside phone hours', 'Heard first, before the usual welcome', '' ),
		'hold'     => array( 'Before the phone rings', '', 'One moment please.' ),
		'wrong'    => array( 'A number that is not in the menu', '', 'Sorry, that is not one of the options.' ),
		'bye'      => array( 'After a message was left', '', 'Thank you. Your message was received. Goodbye.' ),
		'none'     => array( 'When no message was left', '', 'We did not hear a message. Goodbye.' ),
		'txtok'    => array( 'After a text was sent', '', 'Thank you. The text message is on its way.' ),
		'txtno'    => array( 'When no text can be sent', 'Then they can leave a message', 'Sorry, we cannot send you a text message right now.' ),
		'txtshab'  => array( 'A text on Shabbat and Yom Tov', 'Then they can leave a message', 'We do not send text messages on Shabbos and Jewish holidays.' ),
		'back'     => array( 'After they ask for a call back', 'Before the tone', 'Thank you. We will call you back. If you wish, say a few words after the tone.' ),
		'backshab' => array( 'After they ask for a call back, on Shabbat and Yom Tov', 'Before the tone', 'Thank you. We will call you back {after}. If you wish, say a few words after the tone.' ),
		'a1'       => array( 'After information: a person', '', 'To speak with someone, press 1.' ),
		'a0'       => array( 'After information: a message', '', 'To leave a message, press 0.' ),
		'a2'       => array( 'After information: a text', '', 'To get this by text message, press 2.' ),
		'aback'    => array( 'After information: back', '', 'To return to the menu, press star.' ),
	);
}
function cbm_menu() { static $first = null; $m = get_option( 'cbm_menu' ); if ( is_array( $m ) && ! empty( $m['menus']['main']['items'] ) && is_array( $m['menus']['main']['items'] ) ) return $m; return $first = $first ?? cbm_menu_first(); }
function cbm_menu_on() { try { return (bool) cbm_menu()['on']; } catch ( Throwable $e ) { return false; } }
function cbm_menu_slot( $M, $k ) { if ( isset( $M['sys'][ $k ] ) ) return (array) $M['sys'][ $k ]; $t = cbm_menu_sys()[ $k ][2] ?? ''; return '' === $t ? array() : array( array( 't' => $t ) ); }
function cbm_menu_item( $M, $ref ) { list( $m, $i ) = explode( '.', (string) $ref ) + array( 1 => '' ); foreach ( (array) ( $M['menus'][ $m ]['items'] ?? array() ) as $x ) if ( $x['id'] === $i ) return $x + array( 'm' => $m ); return null; }
function cbm_menu_live( $x, $ymd ) { return ! empty( $x['on'] ) && ( empty( $x['from'] ) || $x['from'] <= $ymd ) && ( empty( $x['to2'] ) || $x['to2'] >= $ymd ); }
function cbm_menu_key( $M, $m, $k, $ymd ) { foreach ( (array) ( $M['menus'][ $m ]['items'] ?? array() ) as $x ) if ( 'key' === $x['k'] && $k === (string) $x['key'] && cbm_menu_live( $x, $ymd ) ) return $x + array( 'm' => $m ); return null; }
/** Which key opens the class line from the main menu; '' = none. For class.php. */
function cbm_menu_class_key() { $M = cbm_menu(); foreach ( $M['menus']['main']['items'] as $x ) if ( 'class' === ( $x['do'] ?? '' ) && cbm_menu_live( $x, cbm_line_now()->format( 'Y-m-d' ) ) ) return cbm_menu_keyname( $x['key'] ); return ''; }
function cbm_menu_keyname( $k ) { return '*' === $k ? 'star' : ( '#' === $k ? 'the pound key' : $k ); }
function cbm_menu_name( $ref ) { $x = cbm_menu_item( cbm_menu(), $ref ); return $x ? $x['name'] : ''; }

/* ---------- how things are at this moment ---------- */
function cbm_menu_now() {
	$try = $GLOBALS['cbm_menu_try'] ?? null; $n = cbm_line_now();
	if ( $try && 'now' !== $try ) { $q = in_array( $try, array( 'shabbat', 'yomtov' ), true ) ? $try : ''; $s = 'closed' === $try ? 'closed' : ''; }
	else {
		$q = apply_filters( 'cb_ivr_quiet_now', cb_ivr_quiet() ) ? ( '6' === $n->format( 'w' ) || ( '5' === $n->format( 'w' ) && ! cb_ivr_holy( $n ) ) ? 'shabbat' : 'yomtov' ) : ''; // Friday that is itself Yom Tov: the holiday welcome
		$c = $q ? false : apply_filters( 'cb_ivr_closed', false, '' ); $s = $c ? ( 'paused' === $c ? 'paused' : 'closed' ) : '';
	}
	$a = array(); foreach ( cbm_menu()['ann'] as $x ) if ( cbm_menu_ann_on( $x, $n ) ) $a[] = $x;
	if ( ! $q && ( ! $s || 'paused' === $s ) && array_filter( $a, function ( $x ) { return 'add' !== $x['mode']; } ) ) $s = 'rest';
	return array( 'n' => $n, 'ymd' => $n->format( 'Y-m-d' ), 'quiet' => $q, 'shut' => $s, 'ann' => $a );
}
/** Jewish holidays for announcements that come back every year: [name, Hebrew month, day, how many days]. */
function cbm_menu_hols() { return array( 'rosh' => array( 'Rosh Hashanah', 1, 1, 2 ), 'kippur' => array( 'Yom Kippur', 1, 10, 1 ), 'sukkos' => array( 'Sukkos', 1, 15, 9 ), 'chanukah' => array( 'Chanukah', 3, 25, 8 ), 'shvat' => array( 'Tu B’Shvat', 5, 15, 1 ), 'purim' => array( 'Purim', 7, 14, 1 ), 'pesach' => array( 'Passover', 8, 15, 8 ), 'omer' => array( 'Lag B’Omer', 9, 18, 1 ), 'shavuos' => array( 'Shavuos', 10, 6, 2 ) ); }
/** From $hd days before the holiday until its last day. */
function cbm_menu_hol_at( $h, $n ) { // [first day, last day] as day numbers, this time or the next
	$x = cbm_menu_hols()[ $h ] ?? null; if ( ! $x || ! function_exists( 'jewishtojd' ) ) return null; $j = gregoriantojd( (int) $n->format( 'n' ), (int) $n->format( 'j' ), (int) $n->format( 'Y' ) ); $y = (int) explode( '/', jdtojewish( $j ) )[2];
	foreach ( array( $y, $y + 1 ) as $z ) { $a = jewishtojd( $x[1], $x[2], $z ); if ( $a + $x[3] - 1 >= $j ) return array( $a, $a + $x[3] - 1, $j ); } return null;
}
function cbm_menu_hol_on( $h, $hd, $n ) { $a = cbm_menu_hol_at( $h, $n ); return $a && $a[2] >= $a[0] - $hd; }
function cbm_menu_hol_list() { $o = array(); $n = cbm_line_now(); foreach ( cbm_menu_hols() as $k => $x ) if ( $a = cbm_menu_hol_at( $k, $n ) ) $o[] = array( 'k' => $k, 'n' => $x[0], 'd' => gmdate( 'Y-m-d', ( $a[0] - 2440588 ) * DAY_IN_SECONDS ) ); usort( $o, function ( $a, $b ) { return strcmp( $a['d'], $b['d'] ); } ); return $o; }
function cbm_menu_ann_on( $x, DateTimeImmutable $n ) {
	if ( ! empty( $x['hol'] ) ) return ! empty( $x['on'] ) && cbm_menu_hol_on( $x['hol'], (int) ( $x['hd'] ?? 7 ), $n ); $t = $n->format( 'Y-m-d\TH:i' ); return ! empty( $x['on'] ) && ( empty( $x['from'] ) || $x['from'] <= $t ) && ( empty( $x['to'] ) || $x['to'] > $t ) && ( '' === (string) ( $x['days'] ?? '' ) || false !== strpos( $x['days'], $n->format( 'w' ) ) );
}
/** Words that change by themselves, from the times on the website. */
function cbm_menu_words( $t, $x = null ) {
	if ( false === strpos( $t, '{' ) ) return $t;
	$now = cbm_line_now(); $days = cb_ivr_days(); $d = $days[ $now->format( 'Y-m-d' ) ] ?? array(); $z = $d['z'] ?? array(); $try = $GLOBALS['cbm_menu_try'] ?? ''; $tz = $now->getTimezone();
	$when = function ( $s ) use ( $tz, $now ) { $w = $s ? date_create_immutable( $s, $tz ) : null; if ( ! $w ) return ''; $h = $w->format( 'i' ) === '00' ? $w->format( 'g A' ) : $w->format( 'g:i A' ); return ( $w->format( 'Y-m-d' ) === $now->format( 'Y-m-d' ) ? 'today' : $w->format( 'l, F j' ) ) . ( '00:00' === $w->format( 'H:i' ) ? '' : ", at $h" ); };
	$f = array(
		'times'  => function () { return cb_ivr_times(); },
		'ends'   => function () use ( $days, $now, $tz ) { foreach ( $days as $ymd => $d ) { $day = new DateTimeImmutable( "$ymd 12:00", $tz ); if ( $ymd < $now->format( 'Y-m-d' ) || ! cb_ivr_holy( $day ) || cb_ivr_holy( $day->modify( '+1 day' ) ) ) continue; $e = $d['z']['ShabbatEndTime']['time'] ?? $d['z']['Tzeis']['time'] ?? ''; if ( $e ) return $day->format( 'l' ) . ' at ' . $e; } return 'nightfall'; },
		'after'  => function () use ( $now, $try ) { $s = in_array( $try, array( 'shabbat', 'yomtov' ), true ) ? 'shabbat' === $try : ( '6' === $now->format( 'w' ) || ( '5' === $now->format( 'w' ) && ! cb_ivr_holy( $now ) ) ); return $s ? 'after Shabbos' : 'after the holiday'; },
		'zmanim' => function () use ( $z ) { $o = array(); foreach ( array( 'LatestShema' => 'The latest time for the morning Shema is', 'Shkiah' => 'Sunset is at', 'Tzeis' => 'Nightfall is at' ) as $k => $l ) if ( ! empty( $z[ $k ]['time'] ) ) $o[] = "$l {$z[ $k ]['time']}."; return $o ? 'Today: ' . lcfirst( implode( ' ', $o ) ) : 'The daily times are at Chabad dot org.'; },
		'parsha' => function () use ( $d ) { $p = trim( (string) ( $d['week_parsha'] ?? '' ) ); return '' !== $p ? "Parshat $p" : ( trim( (string) ( $d['week_holiday'] ?? '' ) ) ?: 'the week' ); },
		'class'  => function () { $c = rtrim( trim( cbm_line()['classnext'] ), '. ' ); return '' === $c ? 'Please check our website for the next class.' : "The next class is $c."; },
		'today'  => function () use ( $now ) { return $now->format( 'l, F j' ); },
		'from'   => function () use ( $x, $when ) { return $when( $x['from'] ?? '' ); }, 'to' => function () use ( $x, $when ) { return $when( $x['to'] ?? '' ); },
	);
	$t = preg_replace_callback( '/\{(\w+)\}/', function ( $m ) use ( $f ) { return isset( $f[ $m[1] ] ) ? $f[ $m[1] ]() : ''; }, $t ); return trim( preg_replace( array( '/\s+/', '/\.\.+/' ), array( ' ', '.' ), $t ) );
}

/* ---------- sounds ---------- */
function cbm_menu_dir( $k ) { $d = CBL_DATA . "/ivr/$k"; if ( ! is_dir( $d ) ) { wp_mkdir_p( $d ); @file_put_contents( "$d/index.html", '' ); } return $d; }
function cbm_menu_vkey( $t ) { return hash_hmac( 'sha1', 'heart2|' . $t, cb_ivr_opt( 'key' ) ); }
function cbm_menu_voice( $t ) { $k = cbm_menu_vkey( $t ); return is_file( CBL_DATA . "/ivr/v/$k.wav" ) ? cbl_snd_url( "v/$k.wav" ) : ''; }
function cbm_menu_miss( $t ) { if ( ! cbl_prog( 'voice' ) ) return; // not made yet: Twilio's voice says it now, ours from the next time
	if ( isset( $GLOBALS['cbm_menu_try'] ) || mb_strlen( $t ) > 900 ) return; $q = (array) get_option( 'cbm_voice_q', array() ); if ( in_array( $t, $q, true ) ) return; $q[] = $t; update_option( 'cbm_voice_q', array_slice( $q, -40 ), false );
}
function cbm_menu_say( $t ) { $t = trim( $t ); if ( '' === $t ) return ''; $u = cbm_menu_voice( $t ); if ( $u ) $GLOBALS['cbm_said'][ basename( $u, '.wav' ) ] = $t; if ( $u ) return '<Play>' . cb_ivr_x( $u ) . '</Play>'; cbm_menu_miss( $t ); return '<Say voice="Polly.Joanna-Neural">' . cb_ivr_x( $t ) . '</Say>'; }
function cbm_menu_snd( $id ) { return preg_match( '/^[a-f0-9]{32}$/', (string) $id ) && is_file( CBL_DATA . "/ivr/s/$id.wav" ) ? '<Play>' . cb_ivr_x( cbl_snd_url( "s/$id.wav" ) ) . '</Play>' : ''; }
function cbm_menu_play( $l, $x = null ) { $h = ''; foreach ( (array) $l as $p ) $h .= isset( $p['s'] ) ? cbm_menu_snd( $p['s'] ) : cbm_menu_say( cbm_menu_words( (string) ( $p['t'] ?? '' ), $x ) ); return $h; }
/** The words that go with a number: "For general assistance, please press 1". */
function cbm_menu_press( $M, $x ) {
	$k = (string) $x['key']; $any = ! empty( $x['any'] );
	return $any ? array( '9' === $k ? array( 's' => cbm_menu_cutid( 'any9' ) ) : null, 'please press ' . cbm_menu_keyname( $k ) . ' at any time.' ) : array( '#' === $k ? null : array( 's' => cbm_menu_cutid( 'p' . ( '*' === $k ? 'star' : $k ) ) ), 'please press ' . cbm_menu_keyname( $k ) . '.' );
}
/** One line of the menu as a list of pieces. When the words are typed, the number is said in the same breath. */
function cbm_menu_line( $M, $x ) {
	$l = (array) ( $x['snd'] ?? array() ); if ( 'key' !== $x['k'] || ! $l ) return $l; // a number without a sound works, and is not announced
	if ( ! empty( $x['num'] ) ) { list( $c, $w ) = cbm_menu_press( $M, $x ); $e = count( $l ) - 1; if ( isset( $l[ $e ]['t'] ) ) $l[ $e ]['t'] = rtrim( trim( $l[ $e ]['t'] ), '.,;: ' ) . ', ' . $w; else $l[] = $c && '' !== cbm_menu_snd( $c['s'] ) ? $c : array( 't' => ucfirst( $w ) ); }
	return array_merge( $l, (array) ( $x['aft'] ?? array() ) );
}

/* ---------- the call ---------- */
add_filter( 'cb_ivr_menu', function ( $x, $step, $q, $p ) {
	if ( null !== $x ) return $x; try { return cbm_menu_step( $step, $q, $p ); } catch ( Throwable $e ) { error_log( 'Chabad Line, phone menu: ' . $e->getMessage() . ' ' . $e->getLine() ); return null; }
}, 10, 4 );
add_filter( 'cb_ivr_say', function ( $x, $t ) { try { return $x ?? ( cbm_menu_on() ? cbm_menu_say( $t ) : null ); } catch ( Throwable $e ) { return $x; } }, 10, 2 ); // the class line and every other sentence get the same voice
function cbm_menu_gather( $in, $m, $sec = 7, $one = '' ) { $q = array( 'm' => $m ); if ( $one ) $q['one'] = $one; return '<Gather input="dtmf" numDigits="1" finishOnKey="" timeout="' . (int) $sec . '" action="' . cb_ivr_x( cb_ivr_url( 'key', $q ) ) . '">' . $in . '</Gather>'; }
function cbm_menu_goto( $m, $again = 1 ) { return cb_ivr_go( 'main' === $m ? 'start' : 'menu', array( 'm' => $m ) + ( $again ? array( 'again' => 1 ) : array() ) ); }
function cbm_menu_step( $step, $q, $p ) {
	$M = cbm_menu(); if ( empty( $M['on'] ) || ! in_array( $step, array( 'start', 'menu', 'key', 'whisper', 'after', 'message', 'bye' ), true ) ) return in_array( $step, array( 'ringing', 'left', 'pick', 'take', 'picked' ), true ) ? cbm_ring_step( $step, $q, $p ) : null;
	$c = cbm_menu_now(); $m = (string) ( $q['m'] ?? 'main' ); if ( 'start' === $step || ! isset( $M['menus'][ $m ] ) ) $m = 'main'; $dry = isset( $GLOBALS['cbm_menu_try'] );
	$ref = preg_match( '/^[a-z0-9]{1,12}\.[a-z0-9]{1,12}$/', (string) ( $q['b'] ?? '' ) ) ? (string) $q['b'] : ''; $it = $ref ? cbm_menu_item( $M, $ref ) : null; $sys = function ( $k ) use ( $M ) { return cbm_menu_play( cbm_menu_slot( $M, $k ) ); };
	switch ( $step ) {
		case 'start': case 'menu':
			$again = ! empty( $q['again'] ); $a = array( 0 => '', 1 => '', 2 => '' ); $h = '';
			if ( 'main' === $m && ! $again ) foreach ( $c['ann'] as $x ) {
				$s = cbm_menu_play( $x['snd'], $x );
				if ( 'only' === $x['mode'] && ! $c['quiet'] ) return $s . cb_ivr_go( 'message', array( 'bare' => 1 ) );
				$a[ (int) $x['pos'] ] .= $s;
			}
			if ( 'main' === $m && ! $again ) $h .= $c['quiet'] ? $sys( 'shabbat' === $c['quiet'] ? 'shab' : 'yt' ) : ( 'closed' === $c['shut'] ? $sys( 'closed' ) : '' );
			$n = 0; $keys = false; $GLOBALS['cbm_parts'] = array(); $cnt = function ( $s ) { return substr_count( $s, '<Play>' ) + substr_count( $s, '<Say ' ); }; $h .= $a[0]; $skip = $again || ( 'main' === $m && $c['quiet'] && empty( $M['hello'] ) );
			foreach ( $M['menus'][ $m ]['items'] as $x ) {
				if ( 'key' === $x['k'] && ! $keys ) { $keys = true; if ( ! $n ) $h .= $a[1]; $h .= $a[2]; }
				if ( ! cbm_menu_live( $x, $c['ymd'] ) || ( 'say' === $x['k'] && ! $keys && $skip ) ) continue;
				$z = $cnt( $h ); $h .= cbm_menu_play( cbm_menu_line( $M, $x ) ); if ( $cnt( $h ) > $z ) $GLOBALS['cbm_parts'][] = array( $x['name'], 'key' === $x['k'] ? (string) $x['key'] : '', $z, $cnt( $h ) - $z ); // for the live call page (community.php)
				if ( 'say' === $x['k'] && ! $keys && 1 === ++$n ) $h .= $a[1];
			}
			if ( ! $keys ) $h .= ( $n ? '' : $a[1] ) . $a[2];
			$e = $M['menus'][ $m ]['end'] ?? 'vm'; $end = 'hang' === $e ? '<Hangup/>' : ( 'main' === $e && 'main' !== $m ? cbm_menu_goto( 'main' ) : cb_ivr_go( 'message' ) );
			return cbm_menu_gather( $h, $m ) . $end;
		case 'key':
			$k = (string) ( $p['Digits'] ?? '' ); $one = cbm_menu_item( $M, $q['one'] ?? '' );
			if ( $one && '1' === $k && ! empty( $one['talk'] ) && ! $c['quiet'] ) return cbm_menu_ring( $M, $one, $c, $p );
			if ( $one && '2' === $k && '' !== trim( (string) ( $one['txt'] ?? '' ) ) ) return cbm_menu_txt( $M, $one, $c, $p );
			if ( $one && '0' === $k ) return cb_ivr_go( 'message', array( 'b' => $one['m'] . '.' . $one['id'] ) );
			if ( $one && '*' === $k ) return cbm_menu_goto( $m );
			$x = cbm_menu_key( $M, $m, $k, $c['ymd'] ); if ( ! $x ) return $sys( 'wrong' ) . cbm_menu_goto( $m );
			$ref = "$m.{$x['id']}"; if ( ! $dry ) cbm_menu_hit( $ref ); $msg = cbm_menu_play( $x['msg'] ?? array() );
			switch ( $x['do'] ) {
				case 'ring': return $msg . cbm_menu_ring( $M, $x, $c, $p );
				case 'give': $g = cbm_give_ivr( $m, $p ); if ( '' !== $g ) return $msg . $g; // donations (give.php); when they are off or it is Shabbat, the information plays
				case 'say': return cbm_menu_gather( $msg . ( ! empty( $x['talk'] ) && ! $c['quiet'] ? $sys( 'a1' ) : '' ) . ( '' !== trim( (string) ( $x['txt'] ?? '' ) ) && '' === cbm_menu_txt_no( $c, $p ) ? $sys( 'a2' ) : '' ) . $sys( 'a0' ) . $sys( 'aback' ), $m, 8, $ref ) . cb_ivr_go( 'message', array( 'b' => $ref ) );
				case 'menu': return isset( $M['menus'][ $x['menu'] ?? '' ] ) ? $msg . cbm_menu_goto( $x['menu'], 0 ) : $sys( 'wrong' ) . cbm_menu_goto( $m );
				case 'text': return cbm_menu_txt( $M, $x, $c, $p );
				case 'back': return cb_ivr_go( 'message', array( 'b' => $ref ) + ( cbm_menu_askback( $x, $c, $p ) ? array( 'why' => 'back' ) : array() ) );
				case 'vm': return $msg . cb_ivr_go( 'message', array( 'b' => $ref ) );
				case 'class': return cbm_line()['class'] ? $msg . cb_ivr_go( 'class' ) : $sys( 'wrong' ) . cbm_menu_goto( $m );
				case 'main': return cbm_menu_goto( 'main' );
				default: return cbm_menu_goto( $m );
			}
		case 'whisper': // heard only by the person who picks up; keeps a cell phone's own voicemail from taking the call
			$s = 'Chabad phone line. ' . rtrim( $it['name'] ?? 'A call', '. ' ) . '. Press 1 to take the call.';
			return '<Gather input="dtmf" numDigits="1" timeout="8" action="' . cb_ivr_x( cb_ivr_url( 'accept' ) ) . '">' . cbm_menu_say( $s ) . cbm_menu_say( 'Press 1 to take the call.' ) . '</Gather><Hangup/>';
		case 'after':
			$sid = (string) ( $p['CallSid'] ?? '' ); if ( get_transient( 'cb_ivr_ok_' . md5( $sid ) ) ) return '<Hangup/>';
			if ( $it && ! empty( $it['direct'] ) && 'completed' === ( $p['DialCallStatus'] ?? '' ) ) { global $wpdb; $wpdb->update( cbm_sms_table(), array( 'status' => 'done', 'error' => (int) ( $p['DialCallDuration'] ?? 0 ) ), array( 'sid' => $sid, 'dir' => 'cin' ) ); return '<Hangup/>'; }
			if ( $it && ! empty( $it['seq'] ) && (int) ( $q['i'] ?? 0 ) > 0 ) return 'completed' === ( $p['CallStatus'] ?? '' ) ? '' : cbm_menu_ring( $M, $it, $c, $p, (int) $q['i'] ); // one after another: the next phone, unless the caller hung up
			return cb_ivr_go( 'message', array( 'b' => $ref, 'why' => 'missed' ) );
		case 'message':
			$why = (string) ( $q['why'] ?? '' ); if ( '' === $why && $c['quiet'] ) $why = 'quiet'; $g = 'back' === $why ? $sys( $c['quiet'] ? 'backshab' : 'back' ) : ( empty( $q['bare'] ) ? cbm_menu_play( $it['vm'] ?? array() ) : '' );
			if ( '' === $g ) $g = $sys( array( 'quiet' => 'vmshab', 'closed' => 'vmclosed', 'paused' => 'vmpaused', 'missed' => 'vmmiss' )[ $why ] ?? 'vm' );
			if ( in_array( $why, array( 'closed', 'paused', 'rest' ), true ) && apply_filters( 'cb_ivr_urgent', false ) ) foreach ( $M['menus']['main']['items'] as $x ) if ( 'key' === $x['k'] && ! empty( $x['urgent'] ) && 'ring' === $x['do'] && cbm_menu_live( $x, $c['ymd'] ) ) { $g .= cbm_menu_say( 'For ' . lcfirst( $x['name'] ) . ', press ' . cbm_menu_keyname( $x['key'] ) . '.' ); break; }
			if ( ! empty( $it['urgent'] ) ) $g .= cbm_menu_say( 'If anyone is in danger, please hang up and call 9 1 1.' );
			return cbm_menu_gather( $g, 'main', 1 ) . cbm_lvt_start( (string) ( $p['CallSid'] ?? '' ) ) . '<Record maxLength="240" timeout="6" finishOnKey="#" playBeep="true" action="' . cb_ivr_x( cb_ivr_url( 'bye' ) ) . '" recordingStatusCallback="' . cb_ivr_x( cb_ivr_url( 'recorded', array( 'b' => $ref ?: 'main.x', 'from' => preg_replace( '/\D/', '', (string) ( $p['From'] ?? '' ) ) ) ) ) . '"/>' . ( 'back' === $why ? cbm_menu_say( 'Thank you. Goodbye.' ) : $sys( 'none' ) ) . '<Hangup/>';
		case 'bye': return $sys( 'bye' ) . '<Hangup/>';
	}
	return null;
}
function cbm_menu_phone( $M, $id ) { $me = cbm_sms_e164( cb_ivr_opt( 'ring' ) ); return 'me' === $id || '' === (string) $id ? $me : ( $M['phones'][ $id ]['num'] ?? $me ); }
function cbm_menu_tos( $x ) { return array_values( array_unique( array_merge( array( (string) ( $x['to'] ?? 'me' ) ?: 'me' ), array_map( 'strval', (array) ( $x['also'] ?? array() ) ) ) ) ); } // every phone it rings
function cbm_menu_did( $sid, $what ) { if ( function_exists( 'cbm_happen' ) ) cbm_happen( 'call', $sid, $what ); } // what happened in this call (community.php)
/** Why this caller cannot get a text now: quiet | no; '' = it can be sent. */
function cbm_menu_txt_no( $c, $p ) {
	if ( $c['quiet'] ) return 'quiet'; if ( isset( $GLOBALS['cbm_menu_try'] ) ) return ''; if ( cb_ivr_quiet() ) return 'quiet'; $peer = cbm_sms_e164( $p['From'] ?? '' ); global $wpdb;
	if ( ! cbm_call_ok( $peer ) || ! cbm_sms_ready() || cbm_line_blocked( $peer ) || cbm_line_stopped( $peer ) || (int) get_transient( cbm_menu_txt_day( $peer ) ) >= 3 ) return 'no'; // hidden, not registered yet, blocked, STOP, 3 a day
	return $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . cbm_sms_table() . " WHERE peer = %s AND dir = 'out' AND error IN (30006, 21614, 21211) AND status IN ('failed','undelivered') LIMIT 1", $peer ) ) ? 'no' : ''; // a landline
}
function cbm_menu_txt_day( $peer ) { return 'cbm_txtd_' . md5( $peer . cbm_line_now()->format( 'Y-m-d' ) ); }
/** The caller asked for a text: it is sent once in a call, and they hear that; otherwise they can leave a message. */
function cbm_menu_txt( $M, $x, $c, $p ) {
	$ref = $x['m'] . '.' . $x['id']; $sys = function ( $k ) use ( $M ) { return cbm_menu_play( cbm_menu_slot( $M, $k ) ); }; $ok = $sys( 'txtok' ) . cbm_menu_goto( $x['m'] ); $sid = (string) ( $p['CallSid'] ?? '' ); $once = 'cbm_txt_' . md5( $sid . $ref );
	if ( '' !== $sid && ! $c['quiet'] && get_transient( $once ) ) return $ok; $no = cbm_menu_txt_no( $c, $p ); $w = trim( (string) ( $x['txt'] ?? '' ) );
	if ( '' === $no && '' !== $w ) {
		if ( isset( $GLOBALS['cbm_menu_try'] ) ) return $ok; $peer = cbm_sms_e164( $p['From'] ); $day = cbm_menu_txt_day( $peer ); set_transient( $once, 1, 3 * HOUR_IN_SECONDS ); set_transient( $day, (int) get_transient( $day ) + 1, DAY_IN_SECONDS );
		$r = cbm_line_post( $peer, cbm_line_text( cbm_live( $w, $peer ) ), array(), 1 ); if ( ! is_wp_error( $r ) ) { cbm_menu_did( $sid, 'Got a text: ' . $x['name'] ); return $ok; }
		delete_transient( $once ); cbm_menu_did( $sid, 'The text could not be sent' );
	}
	return $sys( 'quiet' === $no ? 'txtshab' : 'txtno' ) . cb_ivr_go( 'message', array( 'b' => $ref ) );
}
/** The caller asked for a call back: on the list of follow-ups, once while it is open. False = we do not know the number, so they leave it as a message. */
function cbm_menu_askback( $x, $c, $p ) {
	if ( isset( $GLOBALS['cbm_menu_try'] ) ) return true; $peer = cbm_sms_e164( $p['From'] ?? '' ); if ( ! cbm_call_ok( $peer ) || cbm_line_blocked( $peer ) || '1' !== get_option( 'cbm_fu_db' ) ) return false; global $wpdb;
	$a = array( 'peer' => $peer, 'name' => (string) ( cbm_sms_names( array( $peer ) )[ $peer ] ?? '' ), 'kind' => 'call', 'title' => 'Asked for a call back: ' . $x['name'], 'note' => 'By phone, ' . $c['n']->format( 'l, F j' ) . ' at ' . $c['n']->format( 'g:i A' ) . '.', 'src' => 'phone' );
	$old = $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . cbm_fu_t() . " WHERE peer = %s AND kind = 'call' AND src = 'phone' AND st = 'open' LIMIT 1", $peer ) ); if ( ! ( $old ? cbm_fu_add( $a ) : cbm_fu_ask( $a ) ) ) return false; // asked again: the new time, without another notification
	cbm_menu_did( (string) ( $p['CallSid'] ?? '' ), 'Asked for a call back' ); return true;
}
function cbm_menu_ring( $M, $x, $c, $p, $i = 0 ) { // $i = the place in the list, when phones ring one after another
	$ref = $x['m'] . '.' . $x['id']; $q = array( 'b' => $ref ); $go = function ( $why ) use ( $q ) { return cb_ivr_go( 'message', $q + array( 'why' => $why ) ); }; $try = $GLOBALS['cbm_menu_try'] ?? '';
	if ( $c['quiet'] ) return $go( 'quiet' ); // before everything else: nothing rings on Shabbat and Yom Tov
	if ( ! $try && function_exists( 'cbm_hush' ) && cbm_hush( (string) ( $p['CallSid'] ?? '' ) ) ) return $go( 'missed' ); // "Don't ring me" was touched for this call (community.php)
	$all = array_unique( array_filter( array_map( function ( $id ) use ( $M ) { return cbm_menu_phone( $M, $id ); }, cbm_menu_tos( $x ) ) ) );
	if ( ! empty( $p['ForwardedFrom'] ) ) $all = array_filter( $all, function ( $n ) use ( $p ) { return cbm_call_tail( $p['ForwardedFrom'] ) !== cbm_call_tail( $n ); } ); $to = array_values( $all );
	if ( ! empty( $x['seq'] ) && ( $i || count( $to ) > 1 ) ) { $l = array_filter( $all, function ( $k ) use ( $i ) { return $k >= $i; }, ARRAY_FILTER_USE_KEY ); if ( ! $l ) return $go( 'missed' ); $k = array_key_first( $l ); $to = array( $l[ $k ] ); if ( count( $l ) > 1 ) $q['i'] = $k + 1; } // only this phone now; the step after it goes on with the next
	if ( ! $to ) return cb_ivr_go( 'message', $q ); // forwarded from the phone we would ring: it would loop
	$u = ! empty( $x['urgent'] ) && apply_filters( 'cb_ivr_urgent', false ); if ( $c['shut'] && 'paused' !== $c['shut'] && ! $u ) return $go( $c['shut'] );
	$secs = min( 60, max( 10, (int) ( $x['secs'] ?? 25 ) ) ); $say = $i ? '' : cbm_menu_play( cbm_menu_slot( $M, 'hold' ) ) . ( cbm_rec_tell() ? cbm_menu_say( 'This call may be recorded.' ) : '' );
	if ( ( ! $try || 'now' === $try ) && ( cbm_pause_until( $ref ) || ( ! $u && cbm_pause_until() ) ) ) return $say . ( $i ? '' : cbm_ring_sound( $secs ) ) . $go( 'missed' ); // paused: the caller hears it ring, no phone does
	if ( ! $try && ! $i ) do_action( 'cb_ivr_ringing', (string) ( $p['From'] ?? '' ), $x['name'] );
	$line = cbm_sms_e164( cbm_sms_cred()['TWILIO_PHONE_NUMBER'] ?? '' ) ?: (string) ( $p['To'] ?? '' );
	if ( ! $try && count( $to ) > 1 && $h = cbm_ring_many( $to, (string) ( $p['CallSid'] ?? '' ), $ref, $secs, ! empty( $x['direct'] ), $line ) ) return $say . $h;
	return $say . '<Dial timeout="' . $secs . '" timeLimit="7200" callerId="' . cb_ivr_x( $line ) . '" action="' . cb_ivr_x( cb_ivr_url( 'after', $q ) ) . '">' . implode( '', array_map( function ( $n ) use ( $x, $q ) { return '<Number' . ( empty( $x['direct'] ) ? ' url="' . cb_ivr_x( cb_ivr_url( 'whisper', $q ) ) . '"' : '' ) . '>' . cb_ivr_x( $n ) . '</Number>'; }, $try ? $to : array( $to[0] ) ) ) . '</Dial>';
}

/* ---------- the sound of ringing, and several phones at once ----------
 * Twilio stops the other phones as soon as one is picked up, also when that is only its voicemail (measured 2026-12-30). So every phone gets a call of its own and
 * the caller waits in a queue that sounds like ringing; whoever presses 1 first gets the caller, and then the other phones stop. */
function cbm_ring_id() { return md5( 'chabad line ringing' ); }
function cbm_ring_file() { // one ring as in the United States and Canada: 440 and 480 Hz, 2 seconds on and 4 off
	$f = cbm_menu_dir( 's' ) . '/' . cbm_ring_id() . '.wav'; if ( is_file( $f ) ) return true; $d = '';
	for ( $i = 0; $i < 48000; $i++ ) { $e = $i < 16000 ? min( 1, $i / 80, ( 16000 - $i ) / 80 ) : 0; $d .= pack( 'v', ( (int) round( 3000 * $e * ( sin( 2 * M_PI * 440 * $i / 8000 ) + sin( 2 * M_PI * 480 * $i / 8000 ) ) ) ) & 0xffff ); }
	$t = $f . '.' . wp_rand(); return false !== file_put_contents( $t, 'RIFF' . pack( 'V', 36 + strlen( $d ) ) . 'WAVEfmt ' . pack( 'VvvVVvv', 16, 1, 1, 8000, 16000, 2, 16 ) . 'data' . pack( 'V', strlen( $d ) ) . $d ) && rename( $t, $f );
}
function cbm_ring_sound( $secs ) { return cbm_ring_file() ? str_repeat( cbm_menu_snd( cbm_ring_id() ), max( 1, (int) round( $secs / 6 ) ) ) : '<Pause length="' . (int) $secs . '"/>'; }
add_filter( 'cb_ivr_paused', function ( $x ) { try { return $x ?? cbm_ring_sound( 25 ); } catch ( Throwable $e ) { return $x; } } ); // the simple menu
function cbm_ring_all( $f = null ) { if ( $f ) return cbm_class_do( 'cbm_ring', $f ); wp_cache_delete( 'cbm_ring', 'options' ); return (array) get_option( 'cbm_ring', array() ); }
function cbm_ring_ok( $sid ) { return 1 === preg_match( '/^CA[0-9a-f]{32}$/', (string) $sid ); }
/** Rings every phone by itself. '' = it could not be done, and one phone rings the usual way. */
function cbm_ring_many( $to, $sid, $ref, $secs, $direct, $line ) {
	if ( ! cbm_ring_ok( $sid ) ) return ''; $legs = array(); cbm_ring_file();
	cbm_ring_all( function ( $l ) use ( $sid ) { foreach ( $l as $k => $x ) if ( time() - $x['at'] > 3 * HOUR_IN_SECONDS ) unset( $l[ $k ] ); $l[ $sid ] = array( 'at' => time(), 'legs' => array(), 'by' => '' ); return $l; } );
	foreach ( $to as $n ) { $d = cbm_sms_api( 'POST', '/Calls.json', array( 'To' => $n, 'From' => $line, 'Url' => cb_ivr_url( 'pick', array( 'b' => $ref, 'c' => $sid ) + ( $direct ? array( 'd' => 1 ) : array() ) ), 'Timeout' => $secs, 'TimeLimit' => 7260 ), 5 ); if ( ! is_wp_error( $d ) && cbm_ring_ok( $d['sid'] ?? '' ) ) $legs[] = $d['sid']; }
	if ( ! $legs ) return ''; cbm_ring_all( function ( $l ) use ( $sid, $legs ) { if ( isset( $l[ $sid ] ) ) $l[ $sid ]['legs'] = $legs; return $l; } );
	return '<Enqueue waitUrl="' . cb_ivr_x( cb_ivr_url( 'ringing', array( 's' => $secs, 'c' => $sid ) ) ) . '" action="' . cb_ivr_x( cb_ivr_url( 'left', array( 'b' => $ref, 'c' => $sid ) ) ) . '">ring' . $sid . '</Enqueue>';
}
function cbm_ring_stop( $sid, $but = '' ) { foreach ( (array) ( cbm_ring_all()[ $sid ]['legs'] ?? array() ) as $k ) if ( $k !== $but ) cbm_sms_api( 'POST', "/Calls/$k.json", array( 'Status' => 'completed' ), 4 ); }
function cbm_ring_step( $step, $q, $p ) {
	$c = (string) ( $q['c'] ?? '' ); $me = (string) ( $p['CallSid'] ?? '' ); $ref = preg_match( '/^[a-z0-9]{1,12}\.[a-z0-9]{1,12}$/', (string) ( $q['b'] ?? '' ) ) ? (string) $q['b'] : ''; if ( ! cbm_ring_ok( $c ) ) return '<Hangup/>'; $a = array( 'b' => $ref, 'c' => $c );
	if ( 'ringing' === $step ) { $x = cbm_ring_all()[ $c ] ?? null; $t = (int) ( $p['QueueTime'] ?? 0 ); return $t + 3 >= (int) ( $q['s'] ?? 25 ) && ( empty( $x['by'] ) || $t > 90 ) ? '<Leave/>' : cbm_ring_sound( 6 ); } // heard by the caller; someone who just pressed 1 is waited for
	if ( 'left' === $step ) { // the caller is out of the queue: talked, hung up, or no one took it
		if ( preg_match( '/^QU[0-9a-f]{32}$/', (string) ( $p['QueueSid'] ?? '' ) ) ) cbm_sms_api( 'DELETE', '/Queues/' . $p['QueueSid'] . '.json', null, 4 ); $r = (string) ( $p['QueueResult'] ?? '' );
		if ( 0 === strpos( $r, 'bridg' ) ) return '<Hangup/>'; cbm_ring_stop( $c ); return 'hangup' === $r ? '' : cb_ivr_go( 'message', array( 'b' => $ref, 'why' => 'missed' ) );
	}
	$bye = cbm_menu_say( 'This call was already taken. Goodbye.' ) . '<Hangup/>'; $x = cbm_ring_all()[ $c ] ?? null; if ( ! $x ) return '<Hangup/>';
	if ( 'pick' === $step && empty( $q['d'] ) ) { // heard only by the person who picks up; a voicemail does not press 1
		if ( $x['by'] ) return $bye; $it = cbm_menu_item( cbm_menu(), $ref ); $s = 'Chabad phone line. ' . rtrim( $it['name'] ?? 'A call', '. ' ) . '. Press 1 to take the call.';
		return '<Gather input="dtmf" numDigits="1" timeout="8" action="' . cb_ivr_x( cb_ivr_url( 'take', $a ) ) . '">' . cbm_menu_say( $s ) . cbm_menu_say( 'Press 1 to take the call.' ) . '</Gather><Hangup/>';
	}
	if ( 'pick' === $step || 'take' === $step ) {
		if ( 'take' === $step && '1' !== (string) ( $p['Digits'] ?? '' ) ) return '<Hangup/>'; $won = false;
		cbm_ring_all( function ( $l ) use ( $c, $me, &$won ) { if ( isset( $l[ $c ] ) && '' === $l[ $c ]['by'] ) { $l[ $c ]['by'] = $me; $won = true; } return $l; } ); if ( ! $won ) return $bye;
		set_transient( 'cb_ivr_ok_' . md5( $c ), 1, 3 * HOUR_IN_SECONDS ); cbm_ring_stop( $c, $me ); try { apply_filters( 'cb_ivr_answer', null, 'accept', array(), array( 'Digits' => '1', 'ParentCallSid' => $c, 'CallSid' => $me ) ); } catch ( Throwable $e ) {} // the same as when one phone took it: Recents, recording
		return '<Dial timeout="8" timeLimit="7200" action="' . cb_ivr_x( cb_ivr_url( 'picked', $a ) ) . '"><Queue>ring' . $c . '</Queue></Dial>';
	}
	if ( 'picked' === $step ) { $s = (int) ( $p['DialCallDuration'] ?? 0 ); if ( $s > 0 ) { global $wpdb; $wpdb->update( cbm_sms_table(), array( 'status' => 'done', 'error' => $s ), array( 'sid' => $c, 'dir' => 'cin' ) ); return '<Hangup/>'; } return cbm_menu_say( 'The caller hung up. Goodbye.' ) . '<Hangup/>'; }
	return '<Hangup/>';
}
/** Did the caller want a person? For the text back after a missed call (line.php). */
function cbm_menu_wants( $step, $q, $p ) {
	$M = cbm_menu(); if ( 'message' === $step ) { if ( 'back' === ( $q['why'] ?? '' ) ) return false; $x = cbm_menu_item( $M, $q['b'] ?? '' ); return ! empty( $q['why'] ) || ! $x || ! in_array( $x['do'], array( 'say', 'give', 'text' ), true ); } if ( 'key' !== $step ) return false; $k = (string) ( $p['Digits'] ?? '' );
	if ( ! empty( $q['one'] ) && in_array( $k, array( '0', '1' ), true ) ) return true; $x = cbm_menu_key( $M, (string) ( $q['m'] ?? 'main' ), $k, cbm_line_now()->format( 'Y-m-d' ) ); return $x && in_array( $x['do'], array( 'ring', 'vm' ), true );
}
function cbm_menu_hit( $ref ) {
	$d = cbm_line_now()->format( 'Y-m-d' ); $old = cbm_line_now()->modify( '-60 days' )->format( 'Y-m-d' );
	try { cbm_class_do( 'cbm_menu_hits', function ( $h ) use ( $ref, $d, $old ) { $h[ $ref ][ $d ] = (int) ( $h[ $ref ][ $d ] ?? 0 ) + 1; foreach ( $h as $r => $l ) { foreach ( $l as $k => $n ) if ( $k < $old ) unset( $h[ $r ][ $k ] ); if ( ! $h[ $r ] ) unset( $h[ $r ] ); } return $h; } ); } catch ( Throwable $e ) {}
}

/* ---------- making sounds, in the background ---------- */
function cbm_menu_vdir() { $d = CBL_DATA . '/line-voice'; if ( ! is_dir( $d ) ) wp_mkdir_p( $d ); return $d; }
function cbm_menu_py( $args, $sec = 60 ) { $o = array(); $c = 1; exec( 'nice -n 10 timeout ' . (int) $sec . ' ' . escapeshellarg( cbl_prog( 'voice' ) ? cbm_menu_vdir() . '/venv/bin/python' : cbm_vt_dir() . '/venv/bin/python' ) . ' ' . implode( ' ', array_map( 'escapeshellarg', $args ) ) . ' 2>/dev/null', $o, $c ); return $o; }
/** Makes the sounds of these texts. Gives back how many were made. */
function cbm_menu_make( $texts, $sec = 280 ) { if ( ! cbl_prog( 'voice' ) ) return 0;
	$d = cbm_menu_dir( 'v' ); $j = array(); foreach ( array_unique( $texts ) as $t ) { $t = trim( $t ); if ( '' !== $t && ! cbm_menu_voice( $t ) ) $j[] = array( 't' => $t, 'o' => "$d/" . cbm_menu_vkey( $t ) . '.wav' ); } if ( ! $j ) return 0;
	$f = tempnam( get_temp_dir(), 'cbv' ); file_put_contents( $f, wp_json_encode( $j ) ); $n = 0; foreach ( cbm_menu_py( array( cbm_menu_vdir() . '/voice.py', $f ), $sec ) as $l ) { $r = json_decode( $l, true ); if ( ! empty( $r['sec'] ) ) $n++; elseif ( ! empty( $r['e'] ) ) error_log( 'Chabad Line, voice: ' . $r['e'] ); } @unlink( $f ); return $n;
}
/** Every sentence that callers can hear today. */
function cbm_menu_texts() {
	$M = cbm_menu(); $o = array( 'If anyone is in danger, please hang up and call 9 1 1.', 'Press 1 to take the call.', 'Thank you. Goodbye.', 'This call was already taken. Goodbye.', 'The caller hung up. Goodbye.', 'A class is going on now. To join, press ' . ( cbm_menu_class_key() ?: 'the pound key' ) . '.' ); $add = function ( $l, $x = null ) use ( &$o ) { foreach ( (array) $l as $p ) if ( isset( $p['t'] ) ) $o[] = cbm_menu_words( $p['t'], $x ); };
	foreach ( array_keys( cbm_menu_sys() ) as $k ) { $add( cbm_menu_slot( $M, $k ) ); }
	foreach ( array( 'after Shabbos', 'after the holiday' ) as $w ) foreach ( array_merge( cbm_menu_slot( $M, 'vmshab' ), cbm_menu_slot( $M, 'backshab' ) ) as $p ) if ( isset( $p['t'] ) ) $o[] = cbm_menu_words( str_replace( '{after}', $w, $p['t'] ) );
	foreach ( $M['ann'] as $x ) $add( $x['snd'], $x );
	foreach ( $M['menus'] as $m ) foreach ( $m['items'] as $x ) { $add( cbm_menu_line( $M, $x ) ); $add( $x['msg'] ?? array() ); $add( $x['vm'] ?? array() ); if ( 'ring' === ( $x['do'] ?? '' ) || ! empty( $x['talk'] ) ) $o[] = 'Chabad phone line. ' . rtrim( $x['name'], '. ' ) . '. Press 1 to take the call.'; if ( ! empty( $x['urgent'] ) ) $o[] = 'For ' . lcfirst( $x['name'] ) . ', press ' . cbm_menu_keyname( $x['key'] ) . '.'; }
	return array_values( array_unique( array_filter( array_map( 'trim', $o ) ) ) );
}
function cbm_menu_work() { // one at a time; a change made meanwhile sends it around once more
	if ( 'cli' !== PHP_SAPI ) return; $d = cbm_menu_vdir(); touch( "$d/again" ); $lock = fopen( "$d/lock", 'c' ); if ( ! $lock || ! flock( $lock, LOCK_EX | LOCK_NB ) ) return;
	for ( $i = 0; $i < 6 && is_file( "$d/again" ); $i++ ) { unlink( "$d/again" ); cbm_menu_work1(); clearstatcache(); } flock( $lock, LOCK_UN );
}
function cbm_menu_work1() {
	foreach ( array( 'cbm_menu', 'cbm_snd', 'cbm_voice_q', 'cbm_menu_cut' ) as $o ) wp_cache_delete( $o, 'options' );
	$q = (array) get_option( 'cbm_voice_q', array() ); $l = array_values( array_filter( array_merge( cbm_menu_texts(), $q ), function ( $t ) { return ! cbm_menu_voice( $t ); } ) ); if ( $l ) cbm_menu_make( array_slice( $l, 0, 40 ) ); if ( $q ) update_option( 'cbm_voice_q', array(), false );
	cbm_menu_cutrun();
	$n = 0; foreach ( cbm_menu_snds() as $id => $s ) if ( null === ( $s['t'] ?? null ) && $n++ < 6 ) { $r = json_decode( (string) ( cbm_menu_hear( array( cbm_menu_dir( 's' ) . "/$id.wav" ) )[0] ?? '' ), true ); cbm_menu_snds( function ( $l ) use ( $id, $r ) { if ( isset( $l[ $id ] ) ) $l[ $id ]['t'] = sanitize_text_field( (string) ( $r['t'] ?? '' ) ); return $l; } ); if ( preg_match( '/\bpress\b/i', (string) ( $r['t'] ?? '' ) ) ) cbm_menu_said( $id ); }
	if ( ! $l ) { $use = array(); foreach ( cbm_menu_texts() as $t ) $use[ cbm_menu_vkey( $t ) ] = 1; foreach ( (array) glob( cbm_menu_dir( 'v' ) . '/*.wav' ) as $f ) if ( isset( $use[ basename( $f, '.wav' ) ] ) ) { if ( time() - filemtime( $f ) > DAY_IN_SECONDS ) touch( $f ); } elseif ( time() - filemtime( $f ) > 45 * DAY_IN_SECONDS ) unlink( $f ); }
}
/** A new recording that says "press 4" itself: the number is not said a second time. */
function cbm_menu_said( $id ) { cbm_class_do( 'cbm_menu', function ( $M ) use ( $id ) { foreach ( $M['menus'] ?? array() as $m => $y ) foreach ( $y['items'] as $i => $x ) if ( 'key' === $x['k'] && in_array( $id, array_column( (array) ( $x['snd'] ?? array() ), 's' ), true ) ) $M['menus'][ $m ]['items'][ $i ]['num'] = 0; return $M; } ); }
add_action( 'cbm_sched_tick', 'cbm_menu_work', 96 );
function cbm_menu_hear( $args ) { $o = array(); if ( ! cbl_prog( 'hear' ) ) return $o; exec( 'nice -n 15 timeout 600 ' . escapeshellarg( cbm_vt_dir() . '/venv/bin/python' ) . ' ' . escapeshellarg( cbm_menu_vdir() . '/hear.py' ) . ' ' . implode( ' ', array_map( 'escapeshellarg', $args ) ) . ' 2>/dev/null', $o ); return $o; }
function cbm_menu_snds( $f = null ) { if ( $f ) return cbm_class_do( 'cbm_snd', $f ); return (array) get_option( 'cbm_snd', array() ); }

/* ---------- a whole new greeting, cut into its parts ---------- */
function cbm_menu_cutrun() { // slow: runs in the background
	$c = (array) get_option( 'cbm_menu_cut', array() ); $f = cbm_menu_vdir() . '/long.up'; if ( 'work' !== ( $c['st'] ?? '' ) || ! is_file( $f ) ) return;
	$t = cbm_menu_vdir() . '/cut-' . wp_rand(); mkdir( $t, 0700 ); $l = cbm_menu_hear( array( '--cut', $f, $t ) ); $l = json_decode( (string) end( $l ), true ); $o = array();
	foreach ( is_array( $l ) ? $l : array() as $p ) { if ( empty( $p['sec'] ) ) continue; $id = bin2hex( random_bytes( 16 ) ); if ( ! rename( $p['f'], cbm_menu_dir( 's' ) . "/$id.wav" ) ) continue; $w = sanitize_text_field( $p['t'] ); $o[] = $id; cbm_menu_snds( function ( $a ) use ( $id, $p, $w ) { $a[ $id ] = array( 'n' => mb_substr( '' !== $w ? $w : 'Part of the new greeting', 0, 60 ), 'sec' => $p['sec'], 'at' => time(), 'k' => 'up', 't' => $w ); return $a; } ); }
	array_map( 'unlink', (array) glob( "$t/*" ) ); rmdir( $t ); unlink( $f ); update_option( 'cbm_menu_cut', $o ? array( 'st' => 'done', 'l' => $o, 'at' => time() ) : array( 'st' => 'bad' ), false );
	cbm_push_notify( 'texts', $o ? 'Your new greeting is ready' : 'The new greeting could not be read', $o ? count( $o ) . ' parts. Look them over and put them on the line.' : 'Please try another recording.', '/#menu/cut', 'menu' );
}

/* ---------- in the app ---------- */
/** When the phone closes by itself next (Shabbat, Yom Tov), when phone hours begin again, and the hours in words. */
function cbm_menu_when( $n ) {
	$o = cbm_line(); $r = array( 'next' => '', 'opens' => '', 'hours' => '' ); $say = function ( $t ) use ( $n ) { $d = (int) $n->setTime( 0, 0 )->diff( $t->setTime( 0, 0 ) )->days; return ( ! $d ? 'today' : ( 1 === $d ? 'tomorrow' : 'on ' . $t->format( 'l' ) ) ) . ' at ' . $t->format( 'g:i A' ); };
	if ( ! cb_ivr_quiet( $n ) ) for ( $i = 0; $i < 8 && '' === $r['next']; $i++ ) { $d = $n->modify( "+$i days" ); if ( ! cb_ivr_quiet( $d->setTime( 23, 0 ) ) || cb_ivr_quiet( $d->setTime( 12, 0 ) ) ) continue; for ( $m = 720; $m <= 1380; $m++ ) if ( cb_ivr_quiet( $t = $d->setTime( intdiv( $m, 60 ), $m % 60 ) ) ) { $r['next'] = $say( $t ); break; } }
	if ( $o['hours'] ) {
		list( $h, $m ) = array_map( 'intval', explode( ':', $o['from'] ) ); if ( cbm_line_shut( $n ) ) for ( $i = 0; $i < 9; $i++ ) { $t = $n->modify( "+$i days" )->setTime( $h, $m ); if ( $t > $n && ! cbm_line_shut( $t ) && ! cb_ivr_quiet( $t ) ) { $r['opens'] = $say( $t ); break; } }
		$w = array( 'Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat' ); $f = function ( $x ) { return ( new DateTimeImmutable( $x ) )->format( 'g:i A' ); }; $r['hours'] = $f( $o['from'] ) . ' to ' . $f( $o['to'] ) . ( 7 > strlen( $o['days'] ) ? ', ' . implode( ' ', array_map( function ( $d ) use ( $w ) { return $w[ (int) $d ]; }, str_split( $o['days'] ) ) ) : ', every day' );
	}
	return $r;
}
function cbm_menu_state() {
	$M = cbm_menu(); $c = cbm_menu_now(); $snd = array(); foreach ( cbm_menu_snds() as $id => $s ) $snd[ $id ] = $s + array( 't' => null );
	$sys = array(); foreach ( cbm_menu_sys() as $k => $x ) $sys[ $k ] = array( 'l' => $x[0], 'w' => $x[1], 'snd' => cbm_menu_slot( $M, $k ), 'own' => isset( $M['sys'][ $k ] ) );
	$hits = array(); $from = $c['n']->modify( '-30 days' )->format( 'Y-m-d' ); foreach ( (array) get_option( 'cbm_menu_hits', array() ) as $r => $l ) { $n = 0; foreach ( $l as $d => $v ) if ( $d > $from ) $n += $v; if ( $n ) $hits[ $r ] = $n; }
	$old = (array) get_option( 'cbm_menu_old', array() ); $h = array(); foreach ( array_reverse( $old, true ) as $x ) $h[] = array( 'id' => $x['id'], 'at' => $x['at'], 'w' => $x['w'] ); $o = cbm_line(); $w = array(); foreach ( array( 'times', 'ends', 'after', 'zmanim', 'parsha', 'class', 'today' ) as $k ) $w[ $k ] = cbm_menu_words( '{' . $k . '}' );
	return array( 'prog' => array( 'voice' => cbl_prog( 'voice' ), 'snd' => cbl_prog( 'snd' ), 'hear' => cbl_prog( 'hear' ) ), 'on' => (int) $M['on'], 'hols' => cbm_menu_hol_list(), 'menus' => (object) $M['menus'], 'ann' => array_map( function ( $x ) use ( $c ) { return $x + array( 'now' => cbm_menu_ann_on( $x, $c['n'] ) ); }, $M['ann'] ), 'phones' => (object) ( array( 'me' => array( 'name' => ucfirst( cbl( 'owner' ) ) . '’s phone', 'num' => cbm_menu_phone( $M, 'me' ) ) ) + $M['phones'] ), 'sys' => $sys, 'hello' => (int) $M['hello'],
		'snd' => (object) $snd, 'base' => cbl_snd_url( 's/' ), 'now' => array( 'quiet' => $c['quiet'], 'shut' => $c['shut'], 'ends' => $w['ends'] ) + cbm_menu_when( $c['n'] ), 'live' => $w, 'hits' => (object) $hits, 'old' => array_slice( $h, 0, 30 ), 'cut' => (object) (array) get_option( 'cbm_menu_cut', array() ), 'hours' => array( 'on' => (int) $o['hours'], 'from' => $o['from'], 'to' => $o['to'], 'days' => $o['days'] ), 'class' => (int) $o['class'], 'pauses' => cbm_pause_list(), 'urgent' => (int) $o['urgent'], 'check' => cbm_menu_check(), 'txtok' => cbm_sms_ready() );
}
/** "Check my Call Flow": what callers would run into, in plain words, with the page to fix it. Changes nothing. */
function cbm_menu_check() {
	$M = cbm_menu(); $o = cbm_line(); $n = cbm_line_now(); $d = $n->format( 'Y-m-d' ); $r = array(); $add = function ( $s, $go ) use ( &$r ) { $r[] = array( 's' => $s, 'go' => $go ); }; $snds = cbm_menu_snds(); $own = cbm_call_tail( cbm_sms_cred()['TWILIO_PHONE_NUMBER'] ?? '' ); $bad = array();
	$lost = function ( $l ) use ( $snds ) { foreach ( (array) $l as $p ) if ( isset( $p['s'] ) && '' === cbm_menu_snd( $p['s'] ) ) return true; return false; }; $over = function ( $x ) use ( $d ) { return ! empty( $x['to2'] ) && $x['to2'] < $d; };
	$seen = array( 'main' ); for ( $j = 0; $j < count( $seen ); $j++ ) foreach ( (array) ( $M['menus'][ $seen[ $j ] ]['items'] ?? array() ) as $x ) if ( 'key' === $x['k'] && 'menu' === ( $x['do'] ?? '' ) && ! empty( $x['on'] ) && ! $over( $x ) && isset( $M['menus'][ $x['menu'] ?? '' ] ) && ! in_array( (string) $x['menu'], $seen, true ) ) $seen[] = (string) $x['menu'];
	$msg = false; $word = array( 'ring', 'say', 'menu', 'vm', 'class', 'again', 'main', 'give', 'text', 'back' );
	foreach ( $M['menus'] as $m => $y ) {
		$m = (string) $m; $go = 'main' === $m ? '' : "m/$m"; $keys = array(); $hit = in_array( $m, $seen, true ); if ( ! $hit ) $add( "No number opens the submenu “{$y['name']}”, so callers cannot reach it.", $go ); if ( $hit && 'vm' === ( $y['end'] ?? 'vm' ) ) $msg = true;
		foreach ( $y['items'] as $x ) {
			if ( empty( $x['on'] ) ) continue; $at = "i/$m/{$x['id']}"; $key = 'key' === $x['k']; $w = '“' . $x['name'] . '”' . ( $key ? ' (' . cbm_menu_keyname( (string) $x['key'] ) . ')' : '' ); $a = $x['do'] ?? '';
			if ( $over( $x ) ) { $add( "$w ended on " . date_create( $x['to2'] )->format( 'F j' ) . '. Turn it off, or choose new days.', $at ); if ( $key ) $keys[] = $x; continue; }
			if ( $lost( $x['snd'] ?? array() ) || $lost( $x['aft'] ?? array() ) || $lost( $x['msg'] ?? array() ) || $lost( $x['vm'] ?? array() ) ) $add( "A recording of $w is missing, so callers do not hear it.", $at ); if ( ! $key ) { if ( empty( $x['snd'] ) ) $add( "$w has no words yet.", $at ); continue; }
			foreach ( $keys as $z ) if ( (string) $z['key'] === (string) $x['key'] && ! $over( $z ) && ( empty( $z['to2'] ) || empty( $x['from'] ) || $z['to2'] >= $x['from'] ) && ( empty( $x['to2'] ) || empty( $z['from'] ) || $x['to2'] >= $z['from'] ) ) { $add( 'Number ' . cbm_menu_keyname( (string) $x['key'] ) . " is used twice at the same time: “{$z['name']}” and “{$x['name']}”. Callers get only the first.", $at ); break; } $keys[] = $x;
			if ( ! in_array( $a, $word, true ) ) { $add( "$w does nothing yet. Choose what happens when they press it.", $at ); continue; } if ( empty( $x['snd'] ) && 'class' !== $a ) $add( "$w has no greeting, so callers do not know about it.", $at ); if ( $hit && in_array( $a, array( 'vm', 'back' ), true ) ) $msg = true;
			if ( 'menu' === $a && ! isset( $M['menus'][ $x['menu'] ?? '' ] ) ) $add( "$w opens a submenu that is not there any more.", $at );
			if ( 'say' === $a && empty( $x['msg'] ) ) $add( "$w plays information, but there is none yet.", $at );
			if ( 'class' === $a && ! $o['class'] && ! empty( $x['snd'] ) ) $add( "$w opens the class line, which is off in Settings.", '#settings/groups' );
			if ( 'give' === $a && ! cbm_give_on() ) $add( "$w takes donations, which are off in Settings. Callers hear only the information.", '#settings/give' );
			if ( 'text' === $a && '' === trim( (string) ( $x['txt'] ?? '' ) ) ) $add( "$w sends a text, but there are no words yet.", $at ); elseif ( ( 'text' === $a || ( 'say' === $a && '' !== trim( (string) ( $x['txt'] ?? '' ) ) ) ) && ! cbm_sms_ready() ) $add( "$w cannot send a text yet, because your number is not approved for texting.", $at );
			if ( ! empty( $x['urgent'] ) && 'ring' === $a && ! $o['urgent'] ) $add( "$w is marked Urgent, but urgent calls are off in Settings.", '#settings/hours' );
			if ( 'ring' === $a || ( 'say' === $a && ! empty( $x['talk'] ) ) ) foreach ( cbm_menu_tos( $x ) as $id ) { $t = cbm_call_tail( 'me' === $id ? cbm_menu_phone( $M, 'me' ) : ( $M['phones'][ $id ]['num'] ?? '' ) ); if ( ! isset( $bad[ $id ] ) && ( strlen( $t ) < 10 || $t === $own ) ) { $bad[ $id ] = 1; $nm = 'me' === $id ? 'The main phone' : '“' . ( $M['phones'][ $id ]['name'] ?? 'A phone' ) . '”'; $add( strlen( $t ) < 10 ? "$nm has no phone number, so it cannot ring." : "$nm is your Chabad number itself, so the call would go around in a circle.", 'phones' ); } }
		}
		if ( ! array_filter( $keys, function ( $x ) use ( $over ) { return ! $over( $x ); } ) ) $add( 'main' === $m ? 'The main menu has no numbers to press.' : "The submenu “{$y['name']}” has no numbers to press.", $go );
	}
	if ( ! $msg ) $add( 'Callers have no number for leaving a message. Add one, or let the menu take a message when they press nothing.', '' );
	foreach ( $M['ann'] as $x ) if ( ! empty( $x['on'] ) ) { if ( empty( $x['hol'] ) && ! empty( $x['to'] ) && $x['to'] < $n->format( 'Y-m-d\TH:i' ) ) $add( "The announcement “{$x['name']}” is over. Turn it off, or choose new days.", "a/{$x['id']}" ); if ( $lost( $x['snd'] ) ) $add( "The recording of the announcement “{$x['name']}” is missing.", "a/{$x['id']}" ); }
	foreach ( cbm_menu_sys() as $k => $x ) if ( $lost( cbm_menu_slot( $M, $k ) ) ) $add( "The recording for “{$x[0]}” is missing.", in_array( $k, array( 'shab', 'yt', 'vmshab' ), true ) ? 'shabbat' : ( 0 === strpos( $k, 'vm' ) ? 'vm' : 'say' ) );
	return $r;
}
function cbm_menu_pieces( $l ) {
	if ( ! is_array( $l ) || count( $l ) > 8 ) throw new Exception( 'At most 8 pieces.' ); $o = array(); $s = cbm_menu_snds();
	foreach ( $l as $p ) { if ( isset( $p['s'] ) ) { if ( ! isset( $s[ $p['s'] ] ) ) throw new Exception( 'This recording was not found.' ); $o[] = array( 's' => (string) $p['s'] ); continue; } $t = trim( preg_replace( '/\s+/u', ' ', sanitize_textarea_field( (string) ( $p['t'] ?? '' ) ) ) ); if ( '' === $t ) continue; if ( mb_strlen( $t ) > 700 ) throw new Exception( 'That is too long (700 letters at most).' ); if ( preg_match_all( '/\{(\w*)\}/', $t, $m ) && array_diff( $m[1], array( 'times', 'ends', 'after', 'zmanim', 'parsha', 'class', 'today', 'from', 'to' ) ) ) throw new Exception( 'One of the words in { } is not known.' ); $o[] = array( 't' => $t ); }
	return $o;
}
function cbm_menu_text( $v, $max, $what ) { $v = trim( sanitize_text_field( (string) $v ) ); if ( '' === $v ) throw new Exception( "Please give $what a name." ); if ( mb_strlen( $v ) > $max ) throw new Exception( "That name is too long ($max letters at most)." ); return $v; }
/** Change the menu; the version before it is kept for Undo. $f changes $M and may throw. */
function cbm_menu_set( $what, $f ) {
	$old = null; cbm_class_do( 'cbm_menu', function ( $M ) use ( $f, &$old ) { if ( empty( $M['menus']['main'] ) ) $M = cbm_menu_first(); $old = $M; $f( $M ); return $M; } );
	cbm_class_do( 'cbm_menu_old', function ( $l ) use ( $old, $what ) { $l = array_values( $l ); $l[] = array( 'id' => bin2hex( random_bytes( 4 ) ), 'at' => time(), 'w' => $what, 'm' => $old ); return array_slice( $l, -30 ); } ); cbm_class_bg( 'cbm_menu_work();' );
}
function &cbm_menu_find( &$M, $m, $id ) { if ( isset( $M['menus'][ $m ] ) ) foreach ( $M['menus'][ $m ]['items'] as $i => $x ) if ( $x['id'] === $id ) return $M['menus'][ $m ]['items'][ $i ]; throw new Exception( 'This was not found. It may have been changed on another device.' ); }
function cbm_menu_patch( &$x, $v, $M ) { // only known fields, each one checked
	$b = array( 'on', 'num', 'any', 'talk', 'direct', 'urgent', 'seq' );
	foreach ( (array) $v as $k => $a ) {
		if ( in_array( $k, $b, true ) ) $x[ $k ] = $a ? 1 : 0;
		elseif ( in_array( $k, array( 'snd', 'aft', 'msg', 'vm' ), true ) ) $x[ $k ] = cbm_menu_pieces( $a );
		elseif ( 'name' === $k ) $x['name'] = cbm_menu_text( $a, 60, 'it' );
		elseif ( 'do' === $k ) { if ( ! in_array( $a, array( 'ring', 'say', 'menu', 'vm', 'class', 'again', 'main', 'give', 'text', 'back' ), true ) ) throw new Exception( 'This is not possible.' ); $x['do'] = $a; }
		elseif ( 'to' === $k ) { if ( 'me' !== $a && ! isset( $M['phones'][ $a ] ) ) throw new Exception( 'This phone was not found.' ); $x['to'] = (string) $a; }
		elseif ( 'also' === $k ) { $a = array_values( array_unique( array_map( 'strval', (array) $a ) ) ); foreach ( $a as $z ) if ( 'me' !== $z && ! isset( $M['phones'][ $z ] ) ) throw new Exception( 'This phone was not found.' ); if ( count( $a ) > 5 ) throw new Exception( 'Choose at most 6 phones.' ); $x['also'] = $a; }
		elseif ( 'menu' === $k ) { if ( 'main' === $a || ! isset( $M['menus'][ $a ] ) ) throw new Exception( 'This menu was not found.' ); $x['menu'] = (string) $a; }
		elseif ( 'txt' === $k ) { $a = trim( sanitize_textarea_field( (string) $a ) ); if ( mb_strlen( $a ) > 600 ) throw new Exception( 'That text is too long (600 letters at most).' ); if ( preg_match_all( '/\{(\w*)\}/', $a, $w ) && array_diff( $w[1], array( 'first', 'times', 'address', 'class', 'parsha', 'today', 'give' ) ) ) throw new Exception( 'One of the words in { } is not known.' ); $x['txt'] = $a; }
		elseif ( 'secs' === $k ) $x['secs'] = min( 60, max( 10, (int) $a ) );
		elseif ( 'from' === $k || 'to2' === $k ) { if ( '' !== $a && ! preg_match( '/^\d{4}-\d\d-\d\d$/', (string) $a ) ) throw new Exception( 'Please check the date.' ); $x[ $k ] = (string) $a; }
		else throw new Exception( 'This is not possible.' );
	}
	if ( ! empty( $x['also'] ) ) $x['also'] = array_values( array_diff( $x['also'], array( (string) ( $x['to'] ?? 'me' ) ) ) );
	if ( ! empty( $x['from'] ) && ! empty( $x['to2'] ) && $x['from'] > $x['to2'] ) throw new Exception( 'The last day is before the first day.' );
	if ( 'menu' === ( $x['do'] ?? '' ) && empty( $x['menu'] ) ) throw new Exception( 'Choose a menu.' );
}
function cbm_menu_uses( $M, $id ) { // where a sound is used
	$o = array(); $in = function ( $l ) use ( $id ) { return in_array( $id, array_column( (array) $l, 's' ), true ); };
	foreach ( $M['menus'] as $m ) foreach ( $m['items'] as $x ) foreach ( array( 'snd', 'aft', 'msg', 'vm' ) as $k ) if ( $in( $x[ $k ] ?? array() ) ) $o[] = $x['name']; foreach ( $M['ann'] as $x ) if ( $in( $x['snd'] ) ) $o[] = $x['name']; foreach ( $M['sys'] as $k => $l ) if ( $in( $l ) ) $o[] = cbm_menu_sys()[ $k ][0]; return array_values( array_unique( $o ) );
}
function cbm_menu_ann( $a, $v ) {
	foreach ( (array) $v as $k => $x ) {
		if ( 'on' === $k ) $a['on'] = $x ? 1 : 0; elseif ( 'name' === $k ) $a['name'] = cbm_menu_text( $x, 60, 'the announcement' ); elseif ( 'snd' === $k ) $a['snd'] = cbm_menu_pieces( $x );
		elseif ( 'mode' === $k ) { if ( ! in_array( $x, array( 'add', 'rest', 'only' ), true ) ) throw new Exception( 'This is not possible.' ); $a['mode'] = $x; } elseif ( 'pos' === $k ) $a['pos'] = min( 2, max( 0, (int) $x ) );
		elseif ( 'hol' === $k ) { if ( '' !== $x && ! isset( cbm_menu_hols()[ $x ] ) ) throw new Exception( 'This is not possible.' ); $a['hol'] = (string) $x; } elseif ( 'hd' === $k ) $a['hd'] = min( 30, max( 0, (int) $x ) );
		elseif ( 'days' === $k ) { if ( ! preg_match( '/^0?1?2?3?4?5?6?$/', (string) $x ) ) throw new Exception( 'Please check the days.' ); $a['days'] = '0123456' === $x ? '' : (string) $x; }
		elseif ( 'from' === $k || 'to' === $k ) { if ( '' !== $x && ! preg_match( '/^\d{4}-\d\d-\d\dT\d\d:\d\d$/', (string) $x ) ) throw new Exception( 'Please check the date and time.' ); $a[ $k ] = (string) $x; } else throw new Exception( 'This is not possible.' );
	}
	$a += array( 'on' => 1, 'mode' => 'add', 'pos' => 1, 'days' => '', 'from' => '', 'to' => '', 'snd' => array() ); if ( empty( $a['name'] ) ) throw new Exception( 'Please give the announcement a name.' ); if ( ! $a['snd'] ) throw new Exception( 'Type or record what callers should hear.' );
	if ( ! empty( $a['hol'] ) ) { $a['from'] = $a['to'] = $a['days'] = ''; } $t = implode( ' ', array_column( $a['snd'], 't' ) ); if ( ( false !== strpos( $t, '{from}' ) && '' === $a['from'] ) || ( false !== strpos( $t, '{to}' ) && '' === $a['to'] ) ) throw new Exception( 'The words say when it begins or ends. Please choose those times.' );
	if ( $a['from'] && $a['to'] && $a['from'] >= $a['to'] ) throw new Exception( 'It ends before it begins. Please check the times.' ); return $a;
}
function cbm_menu_r( WP_REST_Request $q ) {
	if ( 'GET' === $q->get_method() ) return cbm_menu_state(); $do = (string) $q['do']; $v = json_decode( (string) $q['v'], true ); $m = (string) ( $q['m'] ?: 'main' ); $id = (string) $q['id']; $new = null; $rid = function () { return bin2hex( random_bytes( 4 ) ); };
	try {
		if ( 'try' === $do ) return cbm_menu_tryit( $q );
		if ( 'voice' === $do ) { $x = is_array( $v ) ? $v : array(); $t = cbm_menu_words( mb_substr( trim( preg_replace( '/\s+/u', ' ', sanitize_textarea_field( (string) ( $x['t'] ?? '' ) ) ) ), 0, 700 ), $x ); if ( '' === $t ) throw new Exception( 'Type some words first.' ); if ( ! cbm_menu_voice( $t ) ) cbm_menu_make( array( $t ), 80 ); $u = cbm_menu_voice( $t ); if ( ! $u && ! cbl_prog( 'voice' ) ) return array( 'say' => $t, 't' => $t ); if ( ! $u ) throw new Exception( 'The voice could not say this. Please try again, or write it another way.' ); return array( 'url' => $u, 't' => $t ); }
		if ( 'hear' === $do ) { // the sounds of a slot, in order; what is not made yet is made now
			$x = is_array( $v ) ? $v : array(); $a = null; $M = cbm_menu(); if ( isset( $x['id'] ) ) { $y = cbm_menu_item( $M, ( $x['m'] ?? '' ) . '.' . $x['id'] ); $l = $y ? cbm_menu_line( $M, $y ) : array(); } else { $l = cbm_menu_pieces( $x['p'] ?? array() ); $a = is_array( $x['a'] ?? null ) ? $x['a'] : null; }
			$t = array(); foreach ( $l as $i => $p ) if ( isset( $p['t'] ) ) $t[ $i ] = cbm_menu_words( $p['t'], $a ); if ( $t ) cbm_menu_make( $t, 80 ); $o = array();
			foreach ( $l as $i => $p ) { $u = isset( $p['s'] ) ? cbl_snd_url( "s/{$p['s']}.wav" ) : cbm_menu_voice( $t[ $i ] ); if ( ! $u && ! isset( $p['s'] ) && ! cbl_prog( 'voice' ) ) { $o[] = array( 'say' => $t[ $i ] ); continue; } if ( ! $u ) throw new Exception( 'The voice could not say this. Please try again.' ); $o[] = $u; } return array( 'l' => $o );
		}
		if ( 'snd' === $do || 'cut' === $do ) {
			$f = $q->get_file_params()['sound'] ?? null; if ( ! $f || UPLOAD_ERR_OK !== (int) $f['error'] || ! is_uploaded_file( $f['tmp_name'] ) ) throw new Exception( 'The recording did not arrive. It can be 30 MB at most.' );
			if ( 'cut' === $do ) { if ( ! cbl_prog( 'hear' ) ) throw new Exception( 'This needs “voicemail as text” on your server. See Setup.' ); if ( ! move_uploaded_file( $f['tmp_name'], cbm_menu_vdir() . '/long.up' ) ) throw new Exception( 'The recording could not be saved.' ); chmod( cbm_menu_vdir() . '/long.up', 0600 ); update_option( 'cbm_menu_cut', array( 'st' => 'work', 'at' => time() ), false ); cbm_class_bg( 'cbm_menu_work();' ); return cbm_menu_state(); }
			$new = bin2hex( random_bytes( 16 ) ); $o = ! cbl_prog( 'snd' ) ? array() : cbm_menu_py( array( cbm_menu_vdir() . '/snd.py', 'conv', $f['tmp_name'], cbm_menu_dir( 's' ) . "/$new.wav" ) ); $sec = cbl_prog( 'snd' ) ? (float) ( json_decode( (string) end( $o ), true )['sec'] ?? 0 ) : cbl_wav_in( $f['tmp_name'], cbm_menu_dir( 's' ) . "/$new.wav" );
			if ( $sec <= 0 ) throw new Exception( $o ? 'Nothing was heard in this recording. Please try again.' : 'This file could not be read. Please use a sound file, like mp3 or m4a.' );
			$name = trim( sanitize_text_field( (string) $q['name'] ) ); cbm_menu_snds( function ( $l ) use ( $new, $sec, $name, $q ) { $l[ $new ] = array( 'n' => mb_substr( $name ?: 'Recording', 0, 60 ), 'sec' => $sec, 'at' => time(), 'k' => 'rec' === $q['k'] ? 'rec' : 'up', 't' => cbl_prog( 'hear' ) ? null : '' ); return $l; } ); cbm_class_bg( 'cbm_menu_work();' );
			return array( 'id' => $new ) + cbm_menu_state();
		}
		if ( 'sname' === $do ) { $n = cbm_menu_text( $q['v'], 60, 'the recording' ); cbm_menu_snds( function ( $l ) use ( $id, $n ) { if ( isset( $l[ $id ] ) ) $l[ $id ]['n'] = $n; return $l; } ); return cbm_menu_state(); }
		if ( 'sdel' === $do ) {
			$s = cbm_menu_snds()[ $id ] ?? null; if ( ! $s ) throw new Exception( 'This recording was not found.' ); if ( 'cut' === $s['k'] ) throw new Exception( 'The parts of the first greeting are always kept.' ); $u = cbm_menu_uses( cbm_menu(), $id ); if ( $u ) throw new Exception( 'It is used in: ' . implode( ', ', $u ) . '. Change that first.' );
			cbm_menu_snds( function ( $l ) use ( $id ) { unset( $l[ $id ] ); return $l; } ); @unlink( cbm_menu_dir( 's' ) . "/$id.wav" ); return cbm_menu_state();
		}
		if ( 'cutno' === $do ) { delete_option( 'cbm_menu_cut' ); @unlink( cbm_menu_vdir() . '/long.up' ); return cbm_menu_state(); }
		if ( 'back' === $do ) { $x = null; foreach ( (array) get_option( 'cbm_menu_old', array() ) as $y ) if ( $y['id'] === $id ) $x = $y; if ( ! $x ) throw new Exception( 'This version was not found.' ); cbm_menu_set( 'Went back to an earlier version', function ( &$M ) use ( $x ) { $M = $x['m']; } ); return cbm_menu_state(); }
		$what = mb_substr( sanitize_text_field( (string) $q['w'] ), 0, 80 ) ?: 'Changed the menu';
		cbm_menu_set( $what, function ( &$M ) use ( $do, $v, $m, $id, $q, $rid, &$new ) {
			switch ( $do ) {
				case 'on': $M['on'] = '1' === (string) $q['v'] ? 1 : 0; break;
				case 'hello': $M['hello'] = '1' === (string) $q['v'] ? 1 : 0; break;
				case 'item': $x = &cbm_menu_find( $M, $m, $id ); cbm_menu_patch( $x, $v, $M ); break;
				case 'key': $k = (string) $q['v']; if ( ! preg_match( '/^[0-9*#]$/', $k ) ) throw new Exception( 'Choose a number from 0 to 9.' ); $x = &cbm_menu_find( $M, $m, $id ); if ( 'key' !== $x['k'] ) throw new Exception( 'This is not possible.' ); foreach ( $M['menus'][ $m ]['items'] as &$y ) if ( 'key' === $y['k'] && $k === (string) $y['key'] ) $y['key'] = $x['key']; unset( $y ); $x['key'] = $k; break; // two options change places
				case 'add':
					if ( ! isset( $M['menus'][ $m ] ) ) throw new Exception( 'This menu was not found.' ); $l = &$M['menus'][ $m ]['items']; if ( count( $l ) >= 24 ) throw new Exception( 'This menu is full.' ); $new = $rid();
					if ( 'say' === ( $v['k'] ?? '' ) ) { $x = array( 'id' => $new, 'k' => 'say', 'on' => 1 ); unset( $v['k'] ); $at = 0; foreach ( $l as $i => $y ) if ( 'say' === $y['k'] ) $at = $i + 1; else break; }
					else { $used = array_map( 'strval', array_column( $l, 'key' ) ); $free = array_values( array_diff( array( '1', '2', '3', '4', '5', '6', '7', '8', '9', '0', '*', '#' ), $used ) ); $k = (string) ( $v['key'] ?? '' ); if ( ! in_array( $k, $free, true ) ) $k = $free[0] ?? ''; if ( '' === $k ) throw new Exception( 'All the numbers are taken. Delete one first, or open a submenu from a number.' ); $x = array( 'id' => $new, 'k' => 'key', 'on' => 1, 'key' => $k, 'num' => 1, 'do' => 'ring', 'to' => 'me' ); unset( $v['key'], $v['k'] ); $at = count( $l ); foreach ( $l as $i => $y ) if ( 'key' === $y['k'] && ( ! ctype_digit( (string) $y['key'] ) || '0' === (string) $y['key'] || ( ctype_digit( $k ) && '0' !== $k && $y['key'] > $k ) ) ) { $at = $i; break; } }
					cbm_menu_patch( $x, $v, $M ); if ( empty( $x['name'] ) ) throw new Exception( 'Please give it a name.' ); array_splice( $l, $at, 0, array( $x ) ); break;
				case 'del': cbm_menu_find( $M, $m, $id ); $M['menus'][ $m ]['items'] = array_values( array_filter( $M['menus'][ $m ]['items'], function ( $x ) use ( $id ) { return $x['id'] !== $id; } ) ); break;
				case 'sort': $by = array(); foreach ( $M['menus'][ $m ]['items'] ?? array() as $x ) $by[ $x['id'] ] = $x; if ( ! $by || ! is_array( $v ) || count( $v ) !== count( $by ) || array_diff( array_keys( $by ), $v ) ) throw new Exception( 'The menu was changed on another device. Please try again.' ); $M['menus'][ $m ]['items'] = array_map( function ( $i ) use ( $by ) { return $by[ $i ]; }, array_values( $v ) ); break;
				case 'mnew': if ( count( $M['menus'] ) >= 12 ) throw new Exception( 'There are 12 menus, the limit.' ); $n = cbm_menu_text( $v['name'] ?? '', 40, 'the menu' ); $new = $rid(); $M['menus'][ $new ] = array( 'name' => $n, 'end' => 'vm', 'items' => array( array( 'id' => 'hello', 'k' => 'say', 'on' => 1, 'name' => 'Opening words', 'snd' => array( array( 't' => $n . '.' ) ) ), array( 'id' => 'kback', 'k' => 'key', 'on' => 1, 'key' => '*', 'name' => 'Back to the main menu', 'snd' => array( array( 't' => 'To return to the main menu' ) ), 'num' => 1, 'do' => 'main' ) ) ); if ( ! empty( $id ) ) { $x = &cbm_menu_find( $M, $m, $id ); $x['do'] = 'menu'; $x['menu'] = $new; } break;
				case 'mset': if ( ! isset( $M['menus'][ $m ] ) ) throw new Exception( 'This menu was not found.' ); if ( isset( $v['name'] ) ) $M['menus'][ $m ]['name'] = cbm_menu_text( $v['name'], 40, 'the menu' ); if ( isset( $v['end'] ) ) { if ( ! in_array( $v['end'], array( 'vm', 'hang', 'main' ), true ) ) throw new Exception( 'This is not possible.' ); $M['menus'][ $m ]['end'] = $v['end']; } break;
				case 'mdel': if ( 'main' === $m || ! isset( $M['menus'][ $m ] ) ) throw new Exception( 'The main menu stays.' ); foreach ( $M['menus'] as $mk => $y ) if ( $mk !== $m ) foreach ( $y['items'] as $x ) if ( 'menu' === ( $x['do'] ?? '' ) && $m === ( $x['menu'] ?? '' ) ) throw new Exception( '“' . $x['name'] . '” opens this menu. Change that first.' ); unset( $M['menus'][ $m ] ); break;
				case 'sys': if ( ! isset( cbm_menu_sys()[ $id ] ) ) throw new Exception( 'This is not possible.' ); if ( null === $v ) unset( $M['sys'][ $id ] ); else { $l = cbm_menu_pieces( $v ); if ( ! $l && 'closed' !== $id ) throw new Exception( 'Callers need to hear something here.' ); $M['sys'][ $id ] = $l; } break;
				case 'ann': if ( '' === $id ) { if ( count( $M['ann'] ) >= 20 ) throw new Exception( 'There are 20 announcements, the limit. Delete an old one first.' ); $new = $rid(); array_unshift( $M['ann'], cbm_menu_ann( array( 'id' => $new ), $v ) ); break; } foreach ( $M['ann'] as $i => $x ) if ( $x['id'] === $id ) { $M['ann'][ $i ] = cbm_menu_ann( $x, $v ); break 2; } throw new Exception( 'This announcement was not found.' );
				case 'annx': $M['ann'] = array_values( array_filter( $M['ann'], function ( $x ) use ( $id ) { return $x['id'] !== $id; } ) ); break;
				case 'phone':
					$n = cbm_menu_text( $v['name'] ?? '', 40, 'the phone' ); $p = cbm_sms_e164( $v['num'] ?? '' ); if ( ! cbm_call_ok( $p ) ) throw new Exception( 'Please check the number. It has to be in the United States or Canada.' ); if ( cbm_call_tail( $p ) === cbm_call_tail( cbm_sms_cred()['TWILIO_PHONE_NUMBER'] ?? '' ) ) throw new Exception( 'This is the Chabad number itself. Please use another phone.' );
					if ( '' === $id ) { if ( count( $M['phones'] ) >= 20 ) throw new Exception( 'There are 20 phones, the limit.' ); $id = $new = 'p' . $rid(); } elseif ( ! isset( $M['phones'][ $id ] ) ) throw new Exception( 'This phone was not found.' ); $M['phones'][ $id ] = array( 'name' => $n, 'num' => $p ); break;
				case 'phonex': foreach ( $M['menus'] as $y ) foreach ( $y['items'] as $x ) if ( 'key' === $x['k'] && in_array( $id, cbm_menu_tos( $x ), true ) ) throw new Exception( '“' . $x['name'] . '” rings this phone. Change that first.' ); unset( $M['phones'][ $id ] ); break;
				case 'cutuse': cbm_menu_cutuse( $M ); break;
				default: throw new Exception( 'This could not be done.' );
			}
		} );
		if ( 'cutuse' === $do ) delete_option( 'cbm_menu_cut' );
		return ( $new ? array( 'id' => $new ) : array() ) + cbm_menu_state();
	} catch ( Exception $e ) { return cbm_line_bad( $e->getMessage() ); }
}
/** The parts of a new greeting go to their places: "… press 3" to number 3; what comes before the first number becomes the welcome. */
function cbm_menu_cutuse( &$M ) {
	$c = (array) get_option( 'cbm_menu_cut', array() ); if ( empty( $c['l'] ) ) throw new Exception( 'There is no new greeting.' ); $s = cbm_menu_snds(); $wel = array(); $n = 0; $l = &$M['menus']['main']['items']; $num = array( 'zero' => '0', 'one' => '1', 'two' => '2', 'three' => '3', 'four' => '4', 'five' => '5', 'six' => '6', 'seven' => '7', 'eight' => '8', 'nine' => '9', 'star' => '*', 'pound' => '#' );
	foreach ( $c['l'] as $id ) {
		$t = strtolower( (string) ( $s[ $id ]['t'] ?? '' ) ); if ( ! preg_match( '/\bpress(?: the)?(?: number)? (\d|zero|one|two|three|four|five|six|seven|eight|nine|star|pound)\b/', $t, $m ) ) { if ( ! $n ) $wel[] = $id; continue; } $k = $num[ $m[1] ] ?? $m[1]; $n++; $hit = false;
		foreach ( $l as &$x ) if ( 'key' === $x['k'] && $k === (string) $x['key'] ) { $x['snd'] = array( array( 's' => $id ) ); $x['num'] = 0; $x['aft'] = array(); $x['on'] = 1; $hit = true; } unset( $x );
		if ( ! $hit ) $l[] = array( 'id' => bin2hex( random_bytes( 4 ) ), 'k' => 'key', 'on' => 1, 'key' => $k, 'name' => mb_substr( ucfirst( $s[ $id ]['t'] ), 0, 60 ), 'snd' => array( array( 's' => $id ) ), 'num' => 0, 'do' => 'vm' );
	}
	if ( ! $n && ! $wel ) throw new Exception( 'No words were heard in the new greeting.' );
	if ( $wel ) { $i = 0; $l = array_values( array_filter( $l, function ( $x ) use ( &$i ) { if ( 'key' === $x['k'] ) $i = 1; return $i || 'say' !== $x['k']; } ) ); $w = array(); foreach ( $wel as $j => $id ) $w[] = array( 'id' => $j ? bin2hex( random_bytes( 4 ) ) : 'hello', 'k' => 'say', 'on' => 1, 'name' => $j ? mb_substr( $s[ $id ]['t'] ?: 'Message', 0, 60 ) : 'Welcome', 'snd' => array( array( 's' => $id ) ) ); $l = array_merge( $w, $l ); }
}
/** "Try it": the same steps a real call takes, without a call. */
function cbm_menu_tryit( $q ) {
	$as = (string) $q['as']; $when = preg_match( '/^\d{4}-\d\d-\d\dT\d\d:\d\d$/', (string) $q['when'] ) ? date_create_immutable( (string) $q['when'], new DateTimeZone( cbl( 'tz' ) ) ) : null;
	if ( 'at' === $as ) { if ( ! $when || $when->getTimestamp() < time() - 60 ) throw new Exception( 'Choose a day and time that is still to come.' ); $GLOBALS['cbm_menu_at'] = $when; } // everything that asks cbm_line_now() gets this time, only in this one request
	add_filter( 'cb_ivr_quiet_now', function ( $x ) use ( $as, $when ) { return 'at' === $as ? cb_ivr_quiet( $when ) : ( in_array( $as, array( 'shabbat', 'yomtov' ), true ) ? true : ( 'now' === $as || '' === $as ? $x : false ) ); } );
	$GLOBALS['cbm_menu_try'] = in_array( $as, array( 'weekday', 'shabbat', 'yomtov', 'closed' ), true ) ? $as : 'now'; $step = (string) $q['step'] ?: 'start'; $a = json_decode( (string) $q['q'], true ); $a = is_array( $a ) ? array_map( 'strval', array_filter( $a, 'is_scalar' ) ) : array(); $o = array(); $tw = '';
	for ( $i = 0; $i < 4; $i++ ) {
		if ( ! in_array( $step, array( 'start', 'menu', 'key', 'message', 'after' ), true ) ) { if ( 0 === strpos( $step, 'give' ) ) $o[] = array( 'k' => 'say', 't' => 'On a real call, the donation continues here.' ); $o[] = array( 'k' => 'class' === $step ? 'class' : 'end' ); break; }
		$M = cbm_menu(); if ( empty( $M['on'] ) ) $M['on'] = 1; $x = cbm_menu_step( $step, $a, array( 'Digits' => (string) $q['d'], 'From' => '+17165550100', 'To' => '' ) ); if ( null === $x ) throw new Exception( 'Turn this menu on first.' );
		$s = simplexml_load_string( '<r>' . $x . '</r>' ); $next = null; $walk = function ( $n ) use ( &$walk, &$o, &$next ) {
			foreach ( $n->children() as $t => $c ) {
				if ( 'Play' === $t && basename( (string) $c, '.wav' ) === cbm_ring_id() ) { if ( 'tone' !== ( end( $o )['k'] ?? '' ) ) $o[] = array( 'k' => 'tone', 'u' => (string) $c ); } elseif ( 'Play' === $t ) $o[] = array( 'k' => 'play', 'u' => (string) $c ); elseif ( 'Say' === $t ) $o[] = array( 'k' => 'say', 't' => (string) $c ); elseif ( 'Record' === $t ) { $o[] = array( 'k' => 'rec' ); $next = false; return; } elseif ( 'Dial' === $t ) { $o[] = array( 'k' => 'ring', 'n' => implode( ', ', array_map( 'cbm_sms_pretty', array_map( 'strval', iterator_to_array( $c->Number, false ) ) ) ), 'q' => cbm_menu_arg( (string) $c['action'] ) ); $next = false; return; } elseif ( 'Hangup' === $t ) { $o[] = array( 'k' => 'end' ); $next = false; return; }
				elseif ( 'Gather' === $t ) { $walk( $c ); $o[] = array( 'k' => 'wait', 'sec' => (int) $c['timeout'], 'q' => cbm_menu_arg( (string) $c['action'] ) ); } elseif ( 'Redirect' === $t ) { $next = cbm_menu_arg( (string) $c ); return; }
				if ( false === $next ) return;
			} }; $before = count( $o ); $walk( $s );
		if ( ! $next ) break; $wait = false; foreach ( array_slice( $o, $before ) as $z ) if ( 'wait' === $z['k'] ) $wait = true; if ( $wait ) { $o[] = array( 'k' => 'go', 'q' => $next ); break; } $step = $next['step']; $a = $next['q'];
	}
	$snd = cbm_menu_snds(); $txt = array(); foreach ( cbm_menu_texts() as $t ) $txt[ cbm_menu_vkey( $t ) ] = $t; foreach ( $o as &$z ) if ( 'play' === $z['k'] ) { $b = basename( $z['u'], '.wav' ); $z['t'] = $snd[ $b ]['t'] ?? $txt[ $b ] ?? ''; } unset( $z ); return array( 'l' => $o );
}
function cbm_menu_arg( $u ) { parse_str( (string) wp_parse_url( $u, PHP_URL_QUERY ), $a ); return array( 'step' => basename( (string) wp_parse_url( $u, PHP_URL_PATH ) ), 'q' => $a ); }
add_action( 'rest_api_init', function () { register_rest_route( 'cbmail/v1', '/sms/menu', array( 'methods' => 'GET, POST', 'callback' => 'cbm_menu_r', 'permission_callback' => 'cbm_can' ) ); } );
