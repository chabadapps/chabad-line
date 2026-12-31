<?php
/**
 * Chabad Line: donations by text and by phone. Everything is off until it is switched on in Settings (give, givephone).
 * Three ways: (1) GIVE or GIVE 36 by text: an answer with a private link. (2) "Ask for a donation": the text names the card on file, the person answers with an amount and that card is charged; without a card they get a link.
 * (3) By phone, menu action "give": a link by text, or the card on the keypad (Twilio Pay sends it straight to Stripe). Card numbers never come to this server; a saved card is only Stripe's own code for it.
 * A saved card is NEVER charged by a phone call (a caller's number can be faked), never twice for one answer (the row is claimed first, and Stripe gets the same key when it is tried again), and never on Shabbat or Yom Tov.
 * Table cbm_give: one row for an ask, a link or a gift. st: ask = waiting for an amount, sure = waiting for OK, link = a link was sent, going = being charged, paid, failed, void (closed), rest = answered on Shabbat, a question goes out afterward.
 * Paid gifts are saved in GiveWP or in CiviCRM (setting giveto), only in one of them.
 */
if ( ! defined( 'ABSPATH' ) ) exit;
const CBM_GIVE_MAX = 100000; // cents; more than this always needs an OK

function cbm_give_t() { global $wpdb; return $wpdb->prefix . 'cbm_give'; }
add_action( 'init', function () {
	if ( '1' === get_option( 'cbm_give_db' ) ) return; global $wpdb; 
	dbDelta( 'CREATE TABLE ' . cbm_give_t() . " (
  id bigint unsigned NOT NULL AUTO_INCREMENT,
  tok varchar(32) NOT NULL,
  peer varchar(20) NOT NULL,
  way varchar(8) NOT NULL,
  st varchar(8) NOT NULL,
  cents int unsigned NOT NULL DEFAULT 0,
  cus varchar(64) NOT NULL DEFAULT '',
  pm varchar(64) NOT NULL DEFAULT '',
  brand varchar(20) NOT NULL DEFAULT '',
  last4 varchar(4) NOT NULL DEFAULT '',
  keepit tinyint NOT NULL DEFAULT 0,
  ref varchar(80) NOT NULL DEFAULT '',
  email varchar(190) NOT NULL DEFAULT '',
  name varchar(190) NOT NULL DEFAULT '',
  saved varchar(40) NOT NULL DEFAULT '',
  why varchar(190) NOT NULL DEFAULT '',
  at datetime NOT NULL,
  done datetime NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY tok (tok),
  KEY peer (peer),
  KEY st (st)
) " . $wpdb->get_charset_collate() . ';' );
	if ( $wpdb->get_var( "SHOW TABLES LIKE '" . cbm_give_t() . "'" ) ) update_option( 'cbm_give_db', '1', true );
}, 7 );

/* ---------- small things ---------- */
function cbm_give_key() { return (string) apply_filters( 'cbm_give_key', function_exists( 'cbl_stripe' ) ? cbl_stripe() : ( function_exists( 'give_stripe_get_secret_key' ) ? give_stripe_get_secret_key( cbm_give_form() ) : '' ) ); }
function cbm_give_form() { return (int) apply_filters( 'cbm_give_form', 6627 ); } // the donation form in GiveWP that these gifts belong to
function cbm_give_on() { return cbm_line()['give'] && '' !== cbm_give_key(); }
function cbm_give_money( $c ) { return '$' . ( $c % 100 ? number_format( $c / 100, 2 ) : number_format( $c / 100 ) ); }
function cbm_give_card( $x ) { $b = array( 'visa' => 'Visa', 'mastercard' => 'Mastercard', 'amex' => 'American Express', 'discover' => 'Discover' ); return ( $b[ $x['brand'] ] ?? 'card' ) . ' ending ' . $x['last4']; }
function cbm_give_url( $tok, $q = '' ) { return cbs_url( 'give/' . $tok . $q ); }
/** Only an amount and nothing else: "36", "$36", "36.50", "36 dollars", "give 36". Cents, or 0. */
function cbm_give_amount( $s ) {
	return preg_match( '/^(?:i(?:\'|’)?ll give|give|donate|yes|ok)?[\s,:]*\$?\s*(\d{1,3}(?:,\d{3})+|\d{1,6})(?:\.(\d{1,2}))?\s*\$?\s*(?:dollars?|usd)?\s*[.!]*$/iu', trim( (string) $s ), $m ) ? 100 * (int) str_replace( ',', '', $m[1] ) + (int) str_pad( $m[2] ?? '', 2, '0' ) : 0;
}
/** One call to Stripe. [answer, error text, true when it is not known whether it worked]. */
function cbm_give_api( $method, $path, $body = array(), $idem = '' ) {
	$h = array( 'Authorization' => 'Bearer ' . cbm_give_key(), 'Stripe-Version' => '2024-06-20' ); if ( $idem ) $h['Idempotency-Key'] = $idem;
	$r = wp_remote_request( apply_filters( 'cbm_give_host', 'https://api.stripe.com' ) . '/v1/' . $path, array( 'method' => $method, 'timeout' => 25, 'headers' => $h, 'body' => $body ? http_build_query( $body ) : null ) );
	if ( is_wp_error( $r ) ) return array( null, 'Stripe did not answer.', true ); $c = (int) wp_remote_retrieve_response_code( $r ); $j = json_decode( wp_remote_retrieve_body( $r ), true );
	if ( $c >= 200 && $c < 300 && is_array( $j ) ) return array( $j, '', false );
	return array( is_array( $j ) ? $j : null, (string) ( $j['error']['message'] ?? 'Stripe did not answer.' ), $c >= 500 || 409 === $c || 429 === $c || 0 === $c );
}
function cbm_give_new( $peer, $way, $st, $v = array() ) {
	global $wpdb; $v += array( 'tok' => bin2hex( random_bytes( 12 ) ), 'peer' => $peer, 'way' => $way, 'st' => $st, 'at' => current_time( 'mysql', true ) ); return $wpdb->insert( cbm_give_t(), $v ) ? cbm_give_row( $wpdb->insert_id ) : null;
}
function cbm_give_row( $id ) { global $wpdb; return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . cbm_give_t() . ' WHERE id = %d', $id ), ARRAY_A ); }
function cbm_give_set( $id, $v ) { global $wpdb; $wpdb->update( cbm_give_t(), $v, array( 'id' => $id ) ); }
/** Takes a row from one state to the next; false when someone else already did. This is what keeps a card from being charged twice. */
function cbm_give_claim( $id, $from, $to, $v = array() ) { global $wpdb; return 1 === (int) $wpdb->update( cbm_give_t(), array( 'st' => $to ) + $v, array( 'id' => $id, 'st' => $from ) ); }
function cbm_give_open( $peer, $sts, $days ) { global $wpdb; return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . cbm_give_t() . " WHERE peer = %s AND st IN ('" . implode( "','", $sts ) . "') AND at > %s ORDER BY id DESC LIMIT 1", $peer, gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS ) ), ARRAY_A ); }
function cbm_give_close( $peer ) { global $wpdb; $wpdb->query( $wpdb->prepare( 'UPDATE ' . cbm_give_t() . " SET st = 'void' WHERE peer = %s AND st IN ('ask','sure','rest')", $peer ) ); }

/* ---------- the card on file ---------- */
/** Emails of the one person who has this number. Two people with the same number = nobody, so no one pays with someone else's card. */
function cbm_give_who( $peer ) {
	$h = cbm_sms_holders( $peer ); if ( 1 !== count( $h ) ) return array( 'cid' => 0, 'name' => '', 'emails' => array(), 'n' => count( $h ) ); $cid = (int) key( $h ); $e = array();
	foreach ( \Civi\Api4\Email::get( false )->addSelect( 'email' )->addWhere( 'contact_id', '=', $cid )->addOrderBy( 'is_primary', 'DESC' )->setLimit( 10 )->execute() as $x ) if ( is_email( $x['email'] ) ) {
		$o = array(); foreach ( \Civi\Api4\Email::get( false )->addSelect( 'contact_id' )->addWhere( 'email', '=', $x['email'] )->addWhere( 'contact_id.is_deleted', '=', false )->setLimit( 10 )->execute() as $y ) $o[ (int) $y['contact_id'] ] = 1; if ( 1 === count( $o ) ) $e[] = $x['email']; // an email two people share does not say whose card it is
	}
	return array( 'cid' => $cid, 'name' => (string) reset( $h ), 'emails' => array_values( array_unique( $e ) ), 'n' => 1 );
}
/** {cus, pm, brand, last4, email, name, from} or null. First a card they chose to save by text, then the one from their donations in GiveWP or CiviCRM. */
function cbm_give_find( $peer ) {
	global $wpdb; if ( ! cbm_give_key() || ! preg_match( '/^\+1\d{10}$/', $peer ) ) return null; $ok = function ( $m ) { return 'card' === ( $m['type'] ?? '' ) && $m['card']['exp_year'] * 100 + $m['card']['exp_month'] >= (int) cbm_line_now()->format( 'Ym' ); };
	$s = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . cbm_give_t() . " WHERE peer = %s AND st = 'paid' AND keepit = 1 AND pm <> '' ORDER BY id DESC LIMIT 1", $peer ), ARRAY_A );
	if ( $s ) { list( $m ) = cbm_give_api( 'GET', 'payment_methods/' . rawurlencode( $s['pm'] ) ); if ( $m && $ok( $m ) && ( $m['customer'] ?? '' ) === $s['cus'] ) return array_intersect_key( $s, array_flip( array( 'cus', 'pm', 'brand', 'last4', 'email', 'name' ) ) ) + array( 'from' => 'text' ); }
	try { $w = cbm_give_who( $peer ); } catch ( Throwable $e ) { return null; } if ( ! $w['cid'] ) return null; $cus = array();
	if ( ! function_exists( 'cbl_o' ) ) {
		if ( class_exists( '\CRM_Core_DAO' ) && \CRM_Core_DAO::checkTableExists( 'civicrm_stripe_customers' ) ) { $d = \CRM_Core_DAO::executeQuery( 'SELECT customer_id FROM civicrm_stripe_customers WHERE contact_id = %1 ORDER BY id DESC', array( 1 => array( $w['cid'], 'Integer' ) ) ); while ( $d->fetch() ) $cus[ $d->customer_id ] = $w['emails'][0] ?? ''; }
		foreach ( $w['emails'] as $e ) foreach ( $wpdb->get_col( $wpdb->prepare( "SELECT m.meta_value FROM {$wpdb->prefix}give_donors d JOIN {$wpdb->prefix}give_donormeta m ON m.donor_id = d.id WHERE d.email = %s AND m.meta_key = '_give_stripe_customer_id'", $e ) ) as $c ) $cus[ $c ] = $e;
	}
	foreach ( $w['emails'] as $e ) foreach ( array_unique( array( $e, strtolower( $e ) ) ) as $f ) { list( $l ) = cbm_give_api( 'GET', 'customers?limit=10&email=' . rawurlencode( $f ) ); foreach ( (array) ( $l['data'] ?? array() ) as $c ) $cus[ $c['id'] ] = $e; }
	$best = null; foreach ( array_slice( $cus, 0, 12, true ) as $c => $e ) if ( preg_match( '/^cus_\w+$/', (string) $c ) ) { list( $l ) = cbm_give_api( 'GET', "customers/$c/payment_methods?type=card&limit=10" ); foreach ( (array) ( $l['data'] ?? array() ) as $m ) if ( $ok( $m ) && ( ! $best || $m['created'] > $best['t'] ) ) $best = array( 't' => $m['created'], 'cus' => $c, 'pm' => $m['id'], 'brand' => $m['card']['brand'], 'last4' => $m['card']['last4'], 'email' => $e, 'name' => $w['name'], 'from' => 'file' ); }
	if ( $best ) unset( $best['t'] ); return $best;
}

/* ---------- asking ---------- */
/** The end of an ask, for one person: their card, or their own link. Makes the row that waits for the answer. */
function cbm_give_line( $peer ) {
	$c = cbm_give_find( $peer ); cbm_give_close( $peer );
	if ( $c ) { unset( $c['from'] ); cbm_give_new( $peer, 'ask', 'ask', $c ); return 'To give, reply with an amount, like 36, and we will charge your ' . cbm_give_card( $c ) . '.'; }
	return 'To give: ' . cbm_give_url( cbm_give_new( $peer, 'ask', 'link' )['tok'] );
}
function cbm_give_fill( $b, $peer ) { return false === strpos( $b, '{give}' ) ? $b : str_replace( '{give}', cbm_give_on() ? cbm_give_line( $peer ) : '', $b ); } // group texts
function cbm_give_r_ask( WP_REST_Request $q ) {
	$p = cbm_sms_e164( $q['peer'] ); if ( ! cbm_line()['give'] ) return cbm_line_bad( 'Donations are turned off in Settings.' ); if ( ! cbm_give_key() ) return cbm_line_bad( 'Stripe is not connected yet.' ); if ( ! cbm_call_ok( $p ) ) return cbm_line_bad( 'This number cannot get texts.' );
	if ( 'GET' === $q->get_method() ) {
		$c = cbm_give_find( $p ); $n = cbm_sms_names( array( $p ) )[ $p ] ?? ''; $no = ''; if ( ! $c ) try { $w = cbm_give_who( $p ); $no = $w['n'] > 1 ? 'More than one person has this number, so no saved card is used.' : ( $w['n'] ? 'No saved card that still works.' : 'This number is not in CiviCRM, so no saved card was found.' ); } catch ( Throwable $e ) { $no = 'No saved card was found.'; }
		return array( 'card' => $c ? cbm_give_card( $c ) : '', 'no' => $no, 'text' => trim( cbm_grp_fill( cbm_line()['giveask'], cbm_grp_first( $n ) ) ), 'ready' => cbm_sms_ready(), 'quiet' => (bool) cb_ivr_quiet() );
	}
	if ( cb_ivr_quiet() ) return cbm_line_bad( 'Texts are off on Shabbat and Yom Tov.' ); if ( cbm_line_stopped( $p ) ) return cbm_line_bad( 'This person asked for no texts.' ); if ( cbm_line_blocked( $p ) ) return cbm_line_bad( 'You blocked this number. Unblock it first.' );
	$b = cbm_grp_plain( trim( sanitize_textarea_field( (string) $q['body'] ) ) ); if ( '' === $b || mb_strlen( $b ) > 600 ) return cbm_line_bad( '' === $b ? 'Write a message first.' : 'That is too long (600 letters at most).' );
	if ( get_transient( $k = 'cbm_giveask_' . md5( $p ) ) ) return cbm_line_bad( 'It was just sent.' ); set_transient( $k, 1, 20 );
	$d = cbm_line_post( $p, cbm_line_text( rtrim( str_replace( '{give}', '', $b ) ) . ' ' . cbm_give_line( $p ) ) ); if ( is_wp_error( $d ) ) { cbm_give_close( $p ); delete_transient( $k ); return $d; } return array( 'ok' => true, 'peer' => $p );
}

/* ---------- charging ---------- */
function cbm_give_say( $peer, $t ) { if ( cbm_sms_ready() && ! cbm_line_stopped( $peer ) && ! cb_ivr_quiet() ) cbm_line_post( $peer, cbm_line_text( $t ) ); }
/** Charges the saved card of a row in state "going". */
function cbm_give_charge( $x ) {
	if ( cb_ivr_quiet() ) return; list( $j, $e, $maybe ) = cbm_give_api( 'POST', 'payment_intents', array( 'amount' => $x['cents'], 'currency' => 'usd', 'customer' => $x['cus'], 'payment_method' => $x['pm'], 'off_session' => 'true', 'confirm' => 'true', 'description' => 'Donation by text', 'metadata' => array( 'chabad_line' => $x['id'] ) ) + ( cbm_give_mails() ? array() : array_filter( array( 'receipt_email' => $x['email'] ) ) ), 'cbline-' . $x['tok'] );
	if ( $maybe ) return; // not known: tried again in a few minutes with the same key, so it is never charged twice
	if ( $j && 'succeeded' === ( $j['status'] ?? '' ) ) { cbm_give_paid( $x['id'], array( 'ref' => $j['id'] ) ); return; }
	if ( ! cbm_give_claim( $x['id'], 'going', 'failed', array( 'why' => mb_substr( $e ?: 'The bank asked for more.', 0, 190 ), 'done' => current_time( 'mysql', true ) ) ) ) return; $n = cbm_give_new( $x['peer'], 'text', 'link', array( 'cents' => $x['cents'] ) );
	cbm_give_say( $x['peer'], 'Your ' . cbm_give_card( $x ) . ' was not charged: the bank did not accept it. You can use another card here: ' . cbm_give_url( $n['tok'] ) ); cbm_push_notify( 'texts', 'A donation did not go through', cbm_ph_name( $x['peer'] ) . ', ' . cbm_give_money( $x['cents'] ) . '. They got a link to use another card.', '/#gifts', 'give' . $x['id'], true );
}
/** A gift is in: once, whoever says it first (the page, the call or the check every few minutes). */
function cbm_give_paid( $id, $v ) {
	$x = cbm_give_row( $id ); if ( ! $x || ! in_array( $x['st'], array( 'going', 'link' ), true ) || ! cbm_give_claim( $id, $x['st'], 'paid', $v + array( 'done' => current_time( 'mysql', true ) ) ) ) return; $x = cbm_give_row( $id );
	$n = $x['name'] ?: ( 'private' === $x['peer'] ? 'Someone' : cbm_ph_name( $x['peer'] ) ); if ( cbm_sms_e164( $x['peer'] ) ) cbm_give_say( $x['peer'], 'Thank you! We received your donation of ' . cbm_give_money( $x['cents'] ) . ( $x['last4'] ? ' from your ' . cbm_give_card( $x ) : '' ) . '.' );
	cbm_push_notify( 'texts', "$n gave " . cbm_give_money( $x['cents'] ), array( 'ask' => 'You asked by text.', 'text' => 'By text.', 'phone' => 'By phone.' )[ $x['way'] ] ?? '', '/#gifts', 'give' . $id, true ); cbm_give_save( $id );
}

/* ---------- GiveWP or CiviCRM ---------- */
function cbm_give_to() { $w = cbm_line()['giveto']; $g = class_exists( '\Give\Donations\Models\Donation' ); return 'none' === $w ? 'none' : ( 'givewp' === $w && $g ? 'givewp' : ( cbm_civi() ? 'civi' : 'none' ) ); }
function cbm_give_mails() { return 'givewp' === cbm_give_to(); } // GiveWP sends its own receipt; otherwise Stripe does
/** saved: '' = still to do, w12 = GiveWP donation 12, c34 = CiviCRM contribution 34, - = not possible (no email or not one person). */
function cbm_give_save( $id ) {
	$x = cbm_give_row( $id ); if ( ! $x || 'paid' !== $x['st'] || '' !== $x['saved'] ) return; $to = cbm_give_to(); if ( 'none' === $to ) { cbm_give_set( $id, array( 'saved' => '-' ) ); return; }
	global $wpdb; if ( 1 !== (int) $wpdb->query( $wpdb->prepare( 'UPDATE ' . cbm_give_t() . " SET saved = 'now' WHERE id = %d AND saved = ''", $id ) ) ) return; // only one at a time
	try {
		$w = array( 'cid' => 0, 'name' => '', 'emails' => array() ); try { if ( cbm_sms_e164( $x['peer'] ) ) $w = cbm_give_who( $x['peer'] ); } catch ( Throwable $e ) {} $email = $x['email'] ?: ( $w['emails'][0] ?? '' ); $name = trim( $x['name'] ?: $w['name'] );
		if ( 'givewp' === $to ) {
			if ( ! is_email( $email ) ) { cbm_give_set( $id, array( 'saved' => '-', 'why' => 'No email address, so it is not in GiveWP.' ) ); return; } $p = preg_split( '/\s+/u', $name ?: 'Friend', 2 );
			$donor = \Give\Donors\Models\Donor::whereEmail( $email ) ?: \Give\Donors\Models\Donor::create( array( 'name' => $name ?: 'Friend', 'firstName' => $p[0], 'lastName' => $p[1] ?? '', 'email' => $email ) );
			$d = \Give\Donations\Models\Donation::create( array( 'status' => \Give\Donations\ValueObjects\DonationStatus::PENDING(), 'mode' => new \Give\Donations\ValueObjects\DonationMode( 0 === strpos( cbm_give_key(), 'sk_test' ) || 0 === strpos( cbm_give_key(), 'rk_test' ) ? 'test' : 'live' ), 'type' => \Give\Donations\ValueObjects\DonationType::SINGLE(), 'amount' => new \Give\Framework\Support\ValueObjects\Money( (int) $x['cents'], 'USD' ), 'gatewayId' => 'stripe_payment_element', 'gatewayTransactionId' => $x['ref'], 'donorId' => $donor->id, 'firstName' => $p[0], 'lastName' => $p[1] ?? '', 'email' => $email, 'formId' => cbm_give_form(), 'comment' => '' ) );
			cbm_give_set( $id, array( 'saved' => 'w' . $d->id ) ); // before the receipt, so an error there never makes a second donation
			give_insert_payment_note( $d->id, 'Chabad Line: given by ' . ( 'phone' === $x['way'] ? 'phone' : 'text' ) . '.' ); give_update_payment_status( $d->id, 'publish' ); return;
		}
		$cid = $w['cid']; if ( ! $cid && is_email( $email ) ) { $o = array(); foreach ( \Civi\Api4\Email::get( false )->addSelect( 'contact_id' )->addWhere( 'email', '=', $email )->addWhere( 'contact_id.is_deleted', '=', false )->setLimit( 10 )->execute() as $y ) $o[ (int) $y['contact_id'] ] = 1; if ( 1 === count( $o ) ) $cid = (int) key( $o ); }
		if ( ! $cid ) { cbm_give_set( $id, array( 'saved' => '-', 'why' => 'Not one person in your contacts system, so it is not saved there.' ) ); return; }
		$c = \Civi\Api4\Contribution::create( false )->setValues( array( 'contact_id' => $cid, 'financial_type_id:name' => 'Donation', 'total_amount' => $x['cents'] / 100, 'currency' => 'USD', 'receive_date' => get_date_from_gmt( $x['done'] ), 'contribution_status_id:name' => 'Completed', 'payment_instrument_id:name' => 'Credit Card', 'trxn_id' => $x['ref'], 'source' => 'Chabad Line, by ' . ( 'phone' === $x['way'] ? 'phone' : 'text' ) ) )->execute()->first();
		cbm_give_set( $id, array( 'saved' => 'c' . (int) $c['id'] ) );
	} catch ( Throwable $e ) { error_log( 'Chabad Line, donation: ' . $e->getMessage() ); $x = cbm_give_row( $id ); if ( 'now' === $x['saved'] ) cbm_give_set( $id, array( 'saved' => '-', 'why' => 'It could not be saved. Please add it yourself.' ) ); cbm_push_notify( 'texts', 'A donation needs a look', cbm_give_money( $x['cents'] ) . ' was received, but not saved in ' . ( 'givewp' === $to ? 'GiveWP.' : 'CiviCRM.' ), '/#gifts', 'gives' . $id, true ); }
}

/* ---------- a text comes in ---------- */
/** True = it was about a donation and is answered. */
function cbm_give_in( $peer, $body ) {
	if ( ! cbm_give_on() || cbm_line_blocked( $peer ) || ! cbm_sms_ready() ) return false; global $wpdb; $n = cbm_line_norm( $body ); $c = cbm_give_amount( $body ); $word = preg_match( '/^(give|donate|donation|tzedakah|tzedaka)\b/u', $n ) && ( $c || preg_match( '/^\w+$/u', $n ) );
	$x = cbm_give_open( $peer, array( 'ask', 'sure', 'rest' ), 14 );
	if ( 'ok' === $n && $x && 'sure' === $x['st'] ) { if ( cb_ivr_quiet() ) { cbm_give_claim( $x['id'], 'sure', 'rest' ); return true; } if ( strtotime( $x['at'] . ' UTC' ) > time() - 2 * DAY_IN_SECONDS && cbm_give_claim( $x['id'], 'sure', 'going', array( 'at' => current_time( 'mysql', true ) ) ) ) cbm_give_charge( cbm_give_row( $x['id'] ) ); return true; }
	if ( $c && ! $word && false === strpos( $body, '$' ) && function_exists( 'cbm_grp_qof' ) && ( $q = cbm_grp_qof( $peer ) ) && ( ! $x || strtotime( $x['at'] . ' UTC' ) < $q[2] ) && cbm_grp_says( $q[1], $body ) ) return false; // "3" after a question to the group means three people, not three dollars
	if ( ! $c && ! $word ) return false; if ( $c && $c < 100 ) return false; if ( ! $word && ! $x ) return false; // a number alone means something only after we asked
	if ( $c > 99999900 ) return false; if ( cb_ivr_quiet() ) { if ( $c && $x ) cbm_give_claim( $x['id'], $x['st'], 'rest', array( 'cents' => $c ) ); return true; } // Shabbat: nothing is charged; a question goes out afterward
	$k = 'cbm_give_n_' . md5( $peer ); $m = (int) get_transient( $k ); if ( $m >= 8 ) return true; set_transient( $k, $m + 1, DAY_IN_SECONDS );
	if ( $c && $x ) {
		$since = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . cbm_sms_table() . " WHERE peer = %s AND dir IN ('out','grp','tou','tgr','del') AND created_at > %s", $peer, gmdate( 'Y-m-d H:i:s', strtotime( $x['at'] . ' UTC' ) + 20 ) ) ); // we wrote something else since: the number may be an answer to that
		if ( 'ask' === $x['st'] && $c <= CBM_GIVE_MAX && ! $since ) { if ( cbm_give_claim( $x['id'], 'ask', 'going', array( 'cents' => $c, 'at' => current_time( 'mysql', true ) ) ) ) cbm_give_charge( cbm_give_row( $x['id'] ) ); return true; }
		if ( cbm_give_claim( $x['id'], $x['st'], 'sure', array( 'cents' => $c, 'at' => current_time( 'mysql', true ) ) ) ) cbm_give_say( $peer, 'Reply OK to give ' . cbm_give_money( $c ) . ' with your ' . cbm_give_card( $x ) . '.' ); return true;
	}
	$f = $c ? cbm_give_find( $peer ) : null; cbm_give_close( $peer ); $l = cbm_give_new( $peer, 'text', 'link', array( 'cents' => $c ) ); $u = cbm_give_url( $l['tok'] );
	if ( $f ) { unset( $f['from'] ); cbm_give_new( $peer, 'text', 'sure', array( 'cents' => $c ) + $f ); cbm_give_say( $peer, 'Thank you! Reply OK to give ' . cbm_give_money( $c ) . ' with your ' . cbm_give_card( $f ) . ', or use another card: ' . $u ); return true; }
	cbm_give_say( $peer, 'Thank you for giving! ' . ( $c ? 'To give ' . cbm_give_money( $c ) . ', tap: ' : 'Tap to choose an amount: ' ) . $u ); return true;
}
/** Every few minutes: what was not clear, links that were paid while the page was closed, and answers from Shabbat. */
function cbm_give_tick() {
	if ( '1' !== get_option( 'cbm_give_db' ) || cb_ivr_quiet() ) return; global $wpdb; $t = cbm_give_t(); if ( ! $wpdb->get_var( "SELECT id FROM $t WHERE st IN ('going','rest') OR ( st = 'link' AND ref <> '' ) OR ( st = 'paid' AND saved = '' ) LIMIT 1" ) || ! cbm_give_key() ) return; $ago = function ( $s ) { return gmdate( 'Y-m-d H:i:s', time() - $s ); };
	foreach ( $wpdb->get_results( "SELECT * FROM $t WHERE st = 'going' ORDER BY id LIMIT 20", ARRAY_A ) as $x ) {
		if ( 'phone' === $x['way'] ) { if ( $x['at'] < $ago( HOUR_IN_SECONDS ) ) cbm_give_claim( $x['id'], 'going', 'void' ); continue; } // the call ended without a payment
		if ( $x['at'] < $ago( 20 * HOUR_IN_SECONDS ) ) { if ( cbm_give_claim( $x['id'], 'going', 'failed', array( 'why' => 'Stripe never said if this was charged. Please look in Stripe.', 'done' => current_time( 'mysql', true ) ) ) ) cbm_push_notify( 'texts', 'A donation needs a look', cbm_give_money( $x['cents'] ) . ' from ' . cbm_ph_name( $x['peer'] ) . ': please look in Stripe.', '/#gifts', 'give' . $x['id'], true ); continue; } // Stripe forgets the key after a day; trying again could then charge twice
		if ( ! empty( $x['pm'] ) ) cbm_give_charge( $x );
	}
	foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $t WHERE st = 'link' AND ref <> '' AND at > %s ORDER BY id DESC LIMIT 20", $ago( 3 * DAY_IN_SECONDS ) ), ARRAY_A ) as $x ) cbm_give_check( $x );
	foreach ( $wpdb->get_results( "SELECT * FROM $t WHERE st = 'rest' ORDER BY id LIMIT 20", ARRAY_A ) as $x ) { $h = (int) cbm_line_now()->format( 'G' ); if ( $h < 8 || $h >= 21 ) break; if ( cbm_give_on() && cbm_give_claim( $x['id'], 'rest', 'sure', array( 'at' => current_time( 'mysql', true ) ) ) ) cbm_give_say( $x['peer'], 'Thank you for your text. We did not charge anything on ' . ( '6' === cbm_line_now()->format( 'w' ) || '0' === cbm_line_now()->format( 'w' ) ? 'Shabbat' : 'the holiday' ) . '. Reply OK to give ' . cbm_give_money( $x['cents'] ) . ' with your ' . cbm_give_card( $x ) . '.' ); }
	foreach ( $wpdb->get_col( "SELECT id FROM $t WHERE st = 'paid' AND saved = '' LIMIT 10" ) as $id ) cbm_give_save( $id );
}
add_action( 'cbm_sched_tick', 'cbm_give_tick', 44 );

/* ---------- the small page of a link: line…/give/<code> ---------- */
/** Was this Checkout paid? Asks Stripe itself. */
function cbm_give_check( $x ) {
	list( $s ) = cbm_give_api( 'GET', 'checkout/sessions/' . rawurlencode( $x['ref'] ) . '?expand[]=payment_intent.payment_method' ); if ( ! $s || 'paid' !== ( $s['payment_status'] ?? '' ) || ( $s['client_reference_id'] ?? '' ) !== $x['tok'] ) return false; $i = $s['payment_intent'] ?? array(); $m = $i['payment_method'] ?? array();
	cbm_give_paid( $x['id'], array( 'cents' => (int) $s['amount_total'], 'ref' => (string) ( $i['id'] ?? $x['ref'] ), 'cus' => (string) ( $s['customer'] ?? '' ), 'pm' => (string) ( $m['id'] ?? '' ), 'brand' => (string) ( $m['card']['brand'] ?? '' ), 'last4' => (string) ( $m['card']['last4'] ?? '' ), 'email' => (string) ( $s['customer_details']['email'] ?? '' ), 'name' => mb_substr( (string) ( $s['customer_details']['name'] ?? '' ), 0, 190 ) ) ); return true;
}
function cbm_give_page( $p ) {
	if ( ! preg_match( '#^/give/([a-f0-9]{24})/?$#', $p, $m ) ) return; global $wpdb; $org = cbl( 'org' ); $x = '1' === get_option( 'cbm_give_db' ) ? $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . cbm_give_t() . ' WHERE tok = %s', $m[1] ), ARRAY_A ) : null;
	$k = 'cbm_give_ip_' . md5( cbm_ip() ); $n = (int) get_transient( $k ); set_transient( $k, $n + 1, HOUR_IN_SECONDS ); $err = ''; $say = '';
	if ( $n > 60 ) $say = array( 'Please try again later', 'This page was opened too many times.' );
	elseif ( $x && 'link' === $x['st'] && $x['ref'] && isset( $_GET['done'] ) && cbm_give_check( $x ) ) $x = cbm_give_row( $x['id'] ); // back from Stripe
	if ( ! $say ) {
		if ( $x && 'paid' === $x['st'] ) $say = array( 'Thank you!', 'We received your donation of ' . cbm_give_money( $x['cents'] ) . '.' );
		elseif ( cb_ivr_quiet() ) $say = array( 'We are closed for ' . ( '6' === cbm_line_now()->format( 'w' ) || '5' === cbm_line_now()->format( 'w' ) ? 'Shabbat' : 'the holiday' ), 'Please open this link again afterward. Thank you!' );
		elseif ( ! $x || ! cbm_give_on() || 'link' !== $x['st'] || strtotime( $x['at'] . ' UTC' ) < time() - 60 * DAY_IN_SECONDS ) $say = array( 'This link is no longer open', ( 'Text GIVE to ' . cbl( 'num' ) . ' for a new one.' ) );
	}
	if ( ! $say && 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
		$a = trim( (string) wp_unslash( $_POST['other'] ?? '' ) ); $c = cbm_give_amount( '' !== $a ? $a : (string) wp_unslash( $_POST['a'] ?? '' ) ); $keep = ! empty( $_POST['keep'] );
		if ( $c < 100 || $c > 2500000 ) $err = 'Please choose an amount from $1 to $25,000.';
		elseif ( $x['ref'] && cbm_give_check( $x ) ) { wp_redirect( cbm_give_url( $x['tok'] ), 303 ); exit; } // paid in another tab: not again
		else {
			if ( $x['ref'] ) cbm_give_api( 'POST', 'checkout/sessions/' . rawurlencode( $x['ref'] ) . '/expire' ); // an older page can no longer be paid
			list( $s, $e ) = cbm_give_api( 'POST', 'checkout/sessions', array( 'mode' => 'payment', 'submit_type' => 'donate', 'client_reference_id' => $x['tok'], 'payment_method_types' => array( 'card' ), 'customer_creation' => 'always', 'line_items' => array( array( 'quantity' => 1, 'price_data' => array( 'currency' => 'usd', 'unit_amount' => $c, 'product_data' => array( 'name' => "Donation to $org" ) ) ) ), 'payment_intent_data' => array( 'description' => 'Donation by text', 'metadata' => array( 'chabad_line' => $x['id'] ) ) + ( $keep ? array( 'setup_future_usage' => 'off_session' ) : array() ), 'expires_at' => time() + 3600, 'success_url' => cbm_give_url( $x['tok'], '?done=1' ), 'cancel_url' => cbm_give_url( $x['tok'] ) ) );
			if ( $s && ! empty( $s['url'] ) ) { cbm_give_set( $x['id'], array( 'cents' => $c, 'ref' => $s['id'], 'keepit' => $keep ? 1 : 0 ) ); wp_redirect( $s['url'], 303 ); exit; } error_log( 'Chabad Line, donation page: ' . $e ); $err = 'The payment page did not open. Please try again.';
		}
	}
	$st = array( 1800, 3600, 5400, 10000, 18000, 36000 ); $has = $x ? (int) $x['cents'] : 0; $u = trim( cbm_line()['giveurl'] ); header( 'Content-Type: text/html; charset=utf-8' );
	?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex, nofollow"><title>Donate</title><link rel="icon" href="<?php echo esc_url( cbs_icon( 192 ) ); ?>"><style>
*{box-sizing:border-box}body{margin:0;background:#f6f3ee;color:#33262b;font:17px/1.45 -apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Helvetica,Arial,sans-serif}main{max-width:440px;margin:0 auto;padding:36px 18px 48px}header{text-align:center;margin-bottom:22px}header img{width:60px;height:60px;border-radius:14px}h1{margin:14px 0 2px;font-size:26px;font-weight:600;line-height:1.25}header p{margin:0;color:#6d5f64}form,.c{background:#fff;border-radius:22px;padding:20px;box-shadow:0 1px 3px rgba(60,31,42,.1)}.g{display:grid;grid-template-columns:repeat(3,1fr);gap:10px;border:0;padding:0;margin:0 0 14px}.g label{position:relative}.g input{position:absolute;opacity:0;width:100%;height:100%;margin:0;cursor:pointer}.g span{display:block;padding:14px 4px;border:1.5px solid #ddd3d6;border-radius:14px;text-align:center;font-size:19px;font-weight:600}.g input:checked+span{border-color:#8a1538;background:#8a1538;color:#fff}.g input:focus-visible+span{outline:3px solid #e3a9ba;outline-offset:2px}.o{display:block;margin-bottom:14px;color:#6d5f64;font-size:15px}.o input{display:block;width:100%;margin-top:5px;padding:13px 14px;border:1.5px solid #ddd3d6;border-radius:14px;font:inherit;font-size:19px;color:#33262b}.k{display:flex;gap:12px;align-items:flex-start;margin:4px 0 18px;font-size:15px}.k input{width:22px;height:22px;margin:0;flex:0 0 auto;accent-color:#8a1538}.k small{display:block;color:#6d5f64;font-size:13.5px}button{width:100%;padding:16px;border:0;border-radius:28px;background:#8a1538;color:#fff;font:inherit;font-size:19px;font-weight:600;cursor:pointer}button:focus-visible{outline:3px solid #e3a9ba;outline-offset:2px}.e{margin:0 0 14px;color:#b3261e;font-weight:600}.n{margin:18px 0 0;text-align:center;font-size:14px;color:#6d5f64}.n a{color:#8a1538}.c{text-align:center;padding:30px 20px}
</style></head><body><main><header><img src="<?php echo esc_url( cbs_icon( 192 ) ); ?>" alt=""><h1><?php echo esc_html( $say ? $say[0] : 'Donate' ); ?></h1><p><?php echo esc_html( $org ); ?></p></header>
<?php if ( $say ) : ?><div class="c"><?php echo esc_html( $say[1] ); ?></div>
<?php else : ?><form method="post" action="<?php echo esc_url( cbm_give_url( $x['tok'] ) ); ?>"><?php if ( $err ) echo '<p class="e" role="alert">' . esc_html( $err ) . '</p>'; ?>
<fieldset class="g" aria-label="Amount"><?php foreach ( $st as $c ) echo '<label><input type="radio" name="a" value="' . ( $c / 100 ) . '"' . ( $c === $has || ( ! $has && 3600 === $c ) ? ' checked' : '' ) . '><span>' . esc_html( cbm_give_money( $c ) ) . '</span></label>'; ?></fieldset>
<label class="o">Another amount<input name="other" inputmode="decimal" maxlength="10" placeholder="$" value="<?php echo $has && ! in_array( $has, $st, true ) ? esc_attr( cbm_give_money( $has ) ) : ''; ?>"></label>
<label class="k"><input type="checkbox" name="keep" value="1"><span>Save my card for next time<small>Then you can give by answering a text. Stripe keeps the card. We never see its number.</small></span></label>
<button>Continue</button></form><p class="n">You pay on Stripe’s secure page.<?php if ( $u ) echo ' <a href="' . esc_url( $u ) . '">Give every month</a>'; ?></p>
<?php endif; ?></main></body></html><?php exit;
}

/* ---------- by phone ---------- */
function cbm_give_dig( $in, $step, $q, $n, $sec = 7 ) { return '<Gather input="dtmf" ' . ( $n > 1 ? 'finishOnKey="#" numDigits="' . $n . '"' : 'finishOnKey="" numDigits="1"' ) . ' timeout="' . $sec . '" action="' . cb_ivr_x( cb_ivr_url( $step, $q ) ) . '">' . $in . '</Gather>'; }
function cbm_give_links( $peer ) { return cbm_call_ok( $peer ) && cbm_sms_ready() && ! cbm_line_stopped( $peer ); }
function cbm_give_keys() { return cbm_line()['givephone'] && preg_match( '/^[\w-]{1,64}$/', (string) cbm_line()['givecon'] ); }
/** What a caller hears after choosing donations; '' = nothing can be done now, so the usual information plays. */
function cbm_give_ivr( $m, $p ) {
	if ( ! cbm_give_on() || apply_filters( 'cb_ivr_quiet_now', cb_ivr_quiet() ) ) return ''; $a = cbm_give_links( cbm_sms_e164( $p['From'] ?? '' ) ) || isset( $GLOBALS['cbm_menu_try'] ); $b = cbm_give_keys(); if ( ! $a && ! $b ) return '';
	$s = ( $a ? 'To get a text message with a link to give, press 1. ' : '' ) . ( $b ? 'To give now by credit card, press 2. ' : '' ) . 'To return to the menu, press star.'; return cbm_give_dig( cbm_menu_say( $s ), 'give', array( 'm' => $m ), 1, 8 ) . cbm_menu_goto( $m );
}
add_filter( 'cb_ivr_menu', function ( $x, $step, $q, $p ) {
	if ( null !== $x || ! in_array( $step, array( 'give', 'giveamt', 'giveok', 'givepaid' ), true ) ) return $x; $m = preg_match( '/^[a-z0-9]{1,12}$/', (string) ( $q['m'] ?? '' ) ) ? $q['m'] : 'main'; $back = cbm_menu_goto( $m );
	try {
		if ( 'givepaid' !== $step && ( ! cbm_give_on() || cb_ivr_quiet() ) ) return $back; global $wpdb; $d = (string) ( $p['Digits'] ?? '' ); $peer = cbm_ph_peer( $p['From'] ?? '' );
		if ( 'give' === $step && '1' === $d && cbm_give_links( $peer ) ) { $l = cbm_give_new( $peer, 'phone', 'link' ); $r = cbm_line_post( $peer, cbm_line_text( ( cbl( 'org' ) . ': Thank you for calling. Here is your link to give: ' ) . cbm_give_url( $l['tok'] ) ) ); return cbm_menu_say( is_wp_error( $r ) ? 'Sorry, the text message could not be sent.' : 'Thank you. The text message is on its way. Goodbye.' ) . ( is_wp_error( $r ) ? $back : '<Hangup/>' ); }
		if ( ! cbm_give_keys() && 'givepaid' !== $step ) return $back;
		if ( ( 'give' === $step && '2' === $d ) || ( 'giveok' === $step && '2' === $d ) ) return cbm_give_dig( cbm_menu_say( 'Please type the amount in dollars, and then press the pound key. For example, for thirty six dollars, press 3, 6, pound.' ), 'giveamt', array( 'm' => $m ), 6, 10 ) . $back;
		if ( 'giveamt' === $step ) { $c = 100 * (int) $d; if ( $c < 100 || $c > 1000000 ) return cbm_give_dig( cbm_menu_say( 'Sorry, please choose an amount from one dollar to ten thousand dollars. Type the amount in dollars, and then press the pound key.' ), 'giveamt', array( 'm' => $m ), 6, 10 ) . $back; return cbm_give_dig( cbm_menu_say( 'You are giving ' . (int) $d . ' ' . ( 100 === $c ? 'dollar' : 'dollars' ) . '. To continue, press 1. To change the amount, press 2.' ), 'giveok', array( 'm' => $m, 'c' => $c ), 1, 10 ) . $back; }
		if ( 'giveok' === $step && '1' === $d ) {
			$c = (int) ( $q['c'] ?? 0 ); if ( $c < 100 || $c > 1000000 ) return $back; $l = cbm_give_new( $peer, 'phone', 'going', array( 'cents' => $c ) ); if ( ! $l ) return $back; $pr = function ( $f, $t ) { return '<Prompt for="' . $f . '">' . cbm_menu_say( $t ) . '</Prompt>'; };
			return '<Pay paymentConnector="' . cb_ivr_x( cbm_line()['givecon'] ) . '" chargeAmount="' . number_format( $c / 100, 2, '.', '' ) . '" currency="usd" description="Donation by phone" postalCode="true" securityCode="true" maxAttempts="3" timeout="12" validCardTypes="visa mastercard amex discover" action="' . cb_ivr_x( cb_ivr_url( 'givepaid', array( 'm' => $m, 'g' => $l['tok'] ) ) ) . '">' . $pr( 'payment-card-number', 'Please type your card number, and then press the pound key.' ) . $pr( 'expiration-date', 'Please type the expiration date: two digits for the month, and two digits for the year.' ) . $pr( 'postal-code', 'Please type your 5 digit zip code.' ) . $pr( 'security-code', 'Please type the security code of the card.' ) . $pr( 'payment-processing', 'Thank you. One moment please.' ) . '</Pay>';
		}
		if ( 'givepaid' === $step ) {
			$l = preg_match( '/^[a-f0-9]{24}$/', (string) ( $q['g'] ?? '' ) ) ? $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . cbm_give_t() . ' WHERE tok = %s', $q['g'] ), ARRAY_A ) : null; $r = (string) ( $p['Result'] ?? '' ); if ( ! $l ) return $back;
			if ( 'success' === $r ) { cbm_give_paid( $l['id'], array( 'ref' => mb_substr( (string) ( $p['PaymentConfirmationCode'] ?? '' ), 0, 80 ), 'last4' => substr( preg_replace( '/\D/', '', (string) ( $p['PaymentCardNumber'] ?? '' ) ), -4 ), 'brand' => mb_substr( sanitize_key( $p['PaymentCardType'] ?? '' ), 0, 20 ) ) ); return cbm_menu_say( 'Thank you. We received your donation of ' . (int) ( $l['cents'] / 100 ) . ' dollars. Goodbye.' ) . '<Hangup/>'; }
			cbm_give_claim( $l['id'], 'going', 'failed', array( 'why' => mb_substr( sanitize_text_field( $r . ' ' . ( $p['PaymentError'] ?? '' ) ), 0, 190 ), 'done' => current_time( 'mysql', true ) ) ); return 'caller-hung-up' === $r ? '<Hangup/>' : cbm_menu_say( 'caller-interrupted-with-star' === $r ? 'Nothing was charged.' : 'Sorry, the payment did not go through, and nothing was charged.' ) . $back;
		}
		return $back;
	} catch ( Throwable $e ) { error_log( 'Chabad Line, donation by phone: ' . $e->getMessage() ); return $back; }
}, 9, 4 );

/* ---------- in the app ---------- */
function cbm_give_r( WP_REST_Request $q ) {
	global $wpdb; $t = cbm_give_t();
	if ( 'POST' === $q->get_method() ) {
		$x = cbm_give_row( (int) $q['id'] ); if ( ! $x ) return cbm_line_bad( 'This was not found.', 404 );
		if ( 'close' === $q['do'] && 'link' === $x['st'] && $x['ref'] ) cbm_give_api( 'POST', 'checkout/sessions/' . rawurlencode( $x['ref'] ) . '/expire' );
		if ( 'close' === $q['do'] ) $wpdb->query( $wpdb->prepare( "UPDATE $t SET st = 'void' WHERE id = %d AND st IN ('ask','sure','rest','link')", $x['id'] ) );
		elseif ( 'forget' === $q['do'] ) { if ( $x['pm'] ) { list( , $e, $bad ) = cbm_give_api( 'POST', 'payment_methods/' . rawurlencode( $x['pm'] ) . '/detach' ); if ( $bad ) return cbm_line_bad( $e, 502 ); } $wpdb->query( $wpdb->prepare( "UPDATE $t SET keepit = 0, pm = '' WHERE peer = %s AND keepit = 1", $x['peer'] ) ); $wpdb->query( $wpdb->prepare( "UPDATE $t SET st = 'void' WHERE pm = %s AND pm <> '' AND st IN ('ask','sure','rest')", $x['pm'] ) ); }
		else return cbm_line_bad( 'This could not be done.' );
	}
	$n = cbm_line_now(); $z = new DateTimeZone( 'UTC' ); $sum = function ( $f ) use ( $wpdb, $t, $z ) { $r = $wpdb->get_row( $wpdb->prepare( "SELECT COUNT(*) n, COALESCE( SUM(cents), 0 ) c FROM $t WHERE st = 'paid' AND done >= %s", $f->setTimezone( $z )->format( 'Y-m-d H:i:s' ) ), ARRAY_A ); return array( (int) $r['n'], cbm_give_money( (int) $r['c'] ) ); };
	$rows = $wpdb->get_results( "SELECT * FROM $t WHERE st IN ('paid','failed') ORDER BY done DESC, id DESC LIMIT 100", ARRAY_A ); $open = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $t WHERE st IN ('ask','sure','rest','link','going') AND at > %s ORDER BY id DESC LIMIT 100", gmdate( 'Y-m-d H:i:s', time() - 14 * DAY_IN_SECONDS ) ), ARRAY_A ); $cards = $wpdb->get_results( "SELECT * FROM $t WHERE id IN ( SELECT MAX(id) FROM $t WHERE keepit = 1 AND pm <> '' AND st = 'paid' GROUP BY peer ) ORDER BY id DESC LIMIT 100", ARRAY_A );
	$nm = cbm_sms_names( array_column( array_merge( $rows, $open, $cards ), 'peer' ) ); $o = function ( $x ) use ( $nm ) { return array( 'id' => (int) $x['id'], 'peer' => $x['peer'], 'name' => ( $nm[ $x['peer'] ] ?? '' ) ?: $x['name'], 'num' => 'private' === $x['peer'] ? 'Private number' : cbm_sms_pretty( $x['peer'] ), 'way' => $x['way'], 'st' => $x['st'], 'sum' => $x['cents'] ? cbm_give_money( (int) $x['cents'] ) : '', 'card' => $x['last4'] ? cbm_give_card( $x ) : '', 'why' => $x['why'], 'in' => 'w' === ( $x['saved'][0] ?? '' ) ? 'GiveWP' : ( 'c' === ( $x['saved'][0] ?? '' ) ? 'CiviCRM' : '' ), 'at' => str_replace( ' ', 'T', $x['done'] ?: $x['at'] ) . 'Z' ); };
	return array( 'on' => cbm_give_on(), 'ready' => cbm_sms_ready(), 'month' => $sum( $n->modify( 'first day of this month' )->setTime( 0, 0 ) ), 'year' => $sum( $n->setDate( (int) $n->format( 'Y' ), 1, 1 )->setTime( 0, 0 ) ), 'gifts' => array_map( $o, $rows ), 'open' => array_map( $o, $open ), 'cards' => array_map( $o, $cards ) );
}
function cbm_give_info() { return array( 'givekey' => '' !== cbm_give_key() ? 1 : 0, 'givewp' => class_exists( '\Give\Donations\Models\Donation' ) ? 1 : 0, 'givein' => cbm_give_to() ); } // for Settings
add_action( 'rest_api_init', function () {
	register_rest_route( 'cbmail/v1', '/sms/give', array( 'methods' => 'GET, POST', 'callback' => 'cbm_give_r', 'permission_callback' => 'cbm_can' ) );
	register_rest_route( 'cbmail/v1', '/sms/giveask', array( 'methods' => 'GET, POST', 'callback' => 'cbm_give_r_ask', 'permission_callback' => 'cbm_can' ) );
} );
