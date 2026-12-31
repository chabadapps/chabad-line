<?php
/**
 * Chabad Line: Salesforce (ChabadOne is built on it). The rest of the code asks for people, phones, gifts and events the way CiviCRM does
 * (\Civi\Api4\Contact::get()...); civicrm.php sends that here when Salesforce is the chosen database, and this file turns it into Salesforce's REST API and SOQL.
 * People = Contacts, gifts = won Opportunities, events and groups = Campaigns, calls, texts and notes = completed Tasks, family = people with the same Account.
 * The app knows everyone by a number, so the table cbl_sf keeps a number for each Salesforce Id. The numbers begin at 1,000,000,000 and never mix with those of CiviCRM.
 * Setup: option cbl {crm: sf, sf_url, sf_id, sf_key (encrypted), sf_map: {dnt, hb, hbt, yz, yz_who, yz_name, yz_date, yz_heb}}. Sign-in: the client credentials flow of an app made in Salesforce.
 */
if ( ! defined( 'ABSPATH' ) ) exit;
const CBL_SF_API = '/services/data/v62.0';
const CBL_SF_CAP = 50000; // rows of one question, at most

class CBL_SF_Error extends RuntimeException { public $status = 0; public $sf = ''; }
function cbl_sf_fail( $m, $status = 0, $code = '' ) { $e = new CBL_SF_Error( $m ); $e->status = $status; $e->sf = $code; return $e; }

/* ---------- the connection ---------- */
/** The My Domain address from what was typed, or ''. The addresses of the app and of Setup are turned into it: only this one signs in. */
function cbl_sf_url( $u ) {
	$u = trim( (string) $u ); if ( '' === $u ) return ''; if ( ! preg_match( '#^[a-z]+://#i', $u ) ) $u = "https://$u";
	if ( 'https' !== strtolower( (string) parse_url( $u, PHP_URL_SCHEME ) ) ) return '';
	$h = strtolower( (string) parse_url( $u, PHP_URL_HOST ) ); $h = preg_replace( '/\.(lightning\.force|my\.salesforce-setup)\.com$/', '.my.salesforce.com', $h );
	return preg_match( '/^[a-z0-9][a-z0-9-]*(\.[a-z0-9-]+)?\.my\.salesforce\.com$/D', $h ) ? "https://$h" : '';
}
function cbl_sf_ready() { return cbl_o( 'sf_url' ) && cbl_o( 'sf_id' ) && cbl_o( 'sf_key' ); }
/** No answer: rest a little, so the app stays fast. */
function cbl_sf_down( $sec, $m, $status = 0 ) { set_transient( 'cbl_civi_down', 1, $sec ); return cbl_sf_fail( $m, $status ); }
/** {t: access token, u: address}, kept encrypted for an hour. */
function cbl_sf_token( $fresh = false ) {
	$base = cbl_sf_url( cbl_o( 'sf_url' ) ); $id = (string) cbl_o( 'sf_id' ); $key = (string) cbl_dec( cbl_o( 'sf_key' ) ); if ( ! $base || '' === $key ) throw cbl_sf_fail( 'Salesforce is not set up.' );
	$h = hash( 'sha256', "$base|$id|$key" );
	if ( ! $fresh ) { $c = json_decode( (string) cbl_dec( (string) get_transient( 'cbl_sf_tok' ) ), true ); if ( is_array( $c ) && hash_equals( $h, (string) ( $c['h'] ?? '' ) ) ) return $c; }
	$r = wp_remote_post( "$base/services/oauth2/token", array( 'timeout' => 20, 'redirection' => 0, 'user-agent' => 'ChabadLine', 'headers' => array( 'Accept' => 'application/json' ), 'body' => array( 'grant_type' => 'client_credentials', 'client_id' => $id, 'client_secret' => $key ) ) );
	$s = is_wp_error( $r ) ? 0 : (int) wp_remote_retrieve_response_code( $r ); if ( 0 === $s || $s >= 500 ) throw cbl_sf_down( 60, 'Salesforce did not answer.' );
	$j = json_decode( wp_remote_retrieve_body( $r ), true ); $u = rtrim( (string) ( $j['instance_url'] ?? $base ), '/' );
	if ( 200 !== $s || empty( $j['access_token'] ) ) throw cbl_sf_down( 60, 'Salesforce did not let us in: ' . cbl_sf_say( $j['error_description'] ?? ( $j['error'] ?? "answer $s" ) ), $s );
	if ( ! preg_match( '#^https://[a-z0-9.-]+\.(salesforce|force)\.com$#iD', $u ) ) throw cbl_sf_fail( 'Salesforce gave an address that is not its own.' );
	$c = array( 'h' => $h, 't' => (string) $j['access_token'], 'u' => $u ); set_transient( 'cbl_sf_tok', cbl_enc( wp_json_encode( $c ) ), HOUR_IN_SECONDS ); return $c;
}
function cbl_sf_say( $s ) { return mb_substr( trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( (string) $s ) ) ), 0, 250 ); }
/** One request: the answer, or null when it has none. An ended sign-in is renewed once. */
function cbl_sf_api( $method, $path, $body = null, $head = array(), $time = 25 ) {
	for ( $i = 0; $i < 2; $i++ ) {
		$k = cbl_sf_token( $i > 0 ); $h = $head + array( 'Authorization' => 'Bearer ' . $k['t'], 'Accept' => 'application/json' ); if ( null !== $body ) $h['Content-Type'] = 'application/json';
		$r = wp_remote_request( $k['u'] . $path, array( 'method' => $method, 'timeout' => $time, 'redirection' => 0, 'user-agent' => 'ChabadLine', 'headers' => $h, 'body' => null === $body ? null : wp_json_encode( $body ) ) );
		$s = is_wp_error( $r ) ? 0 : (int) wp_remote_retrieve_response_code( $r ); if ( in_array( $s, array( 0, 502, 503, 504 ), true ) ) throw cbl_sf_down( 60, 'Salesforce did not answer.' );
		if ( 401 !== $s ) break;
	}
	$j = json_decode( wp_remote_retrieve_body( $r ), true ); if ( $s >= 200 && $s < 300 ) return $j;
	$x = isset( $j[0] ) && is_array( $j[0] ) ? $j[0] : (array) $j; $c = (string) ( $x['errorCode'] ?? '' );
	if ( 'REQUEST_LIMIT_EXCEEDED' === $c ) throw cbl_sf_down( 600, 'Salesforce: today’s limit of requests is used up.', $s );
	throw cbl_sf_fail( 'Salesforce: ' . cbl_sf_say( $x['message'] ?? "answer $s" ), $s, $c );
}
/** All rows of a question, page after page. */
function cbl_sf_query( $q, $cap = CBL_SF_CAP ) {
	$j = cbl_sf_api( 'GET', CBL_SF_API . '/query?q=' . rawurlencode( $q ) ); $o = $j['records'] ?? array();
	while ( empty( $j['done'] ) && ! empty( $j['nextRecordsUrl'] ) && count( $o ) < $cap ) {
		$n = (string) $j['nextRecordsUrl']; if ( 0 !== strpos( $n, '/services/data/' ) ) break;
		$j = cbl_sf_api( 'GET', $n ); foreach ( $j['records'] ?? array() as $x ) $o[] = $x;
	}
	if ( count( $o ) > $cap ) $o = array_slice( $o, 0, $cap ); foreach ( $o as $i => $x ) unset( $o[ $i ]['attributes'] ); return $o;
}
function cbl_sf_count( $q ) { return (int) ( cbl_sf_api( 'GET', CBL_SF_API . '/query?q=' . rawurlencode( $q ) )['totalSize'] ?? 0 ); }
/** A text inside a SOQL question. */
function cbl_sf_q( $s ) { return "'" . strtr( (string) $s, array( '\\' => '\\\\', "'" => "\\'", '"' => '\\"', "\n" => '\\n', "\r" => '\\r', "\t" => '\\t', "\0" => '' ) ) . "'"; }
/** {field: {t: type, u: may be changed, c: may be made, l: label}} of an object, asked once a day; empty when the object is not there. */
function cbl_sf_fields( $obj, $fresh = false ) {
	static $m = array(); if ( isset( $m[ $obj ] ) && ! $fresh ) return $m[ $obj ]; if ( ! preg_match( '/^[A-Za-z]\w{0,79}$/D', (string) $obj ) ) return array();
	$t = 'cbl_sf_d_' . substr( md5( (string) cbl_o( 'sf_url' ) ), 0, 6 ) . "_$obj"; $c = $fresh ? false : get_transient( $t ); if ( is_array( $c ) ) return $m[ $obj ] = $c;
	try { $j = cbl_sf_api( 'GET', CBL_SF_API . "/sobjects/$obj/describe" ); } catch ( CBL_SF_Error $e ) { if ( 404 !== $e->status ) throw $e; $j = array(); }
	$o = array(); foreach ( $j['fields'] ?? array() as $f ) $o[ $f['name'] ] = array( 't' => $f['type'], 'u' => ! empty( $f['updateable'] ), 'c' => ! empty( $f['createable'] ), 'l' => (string) ( $f['label'] ?? $f['name'] ) );
	set_transient( $t, $o, DAY_IN_SECONDS ); return $m[ $obj ] = $o;
}
function cbl_sf_has( $obj, $f ) { return isset( cbl_sf_fields( $obj )[ $f ] ); }
/** A field that was chosen in Setup and is still there, or ''. */
function cbl_sf_map( $k, $obj = 'Contact' ) { $f = (string) ( ( (array) cbl_o( 'sf_map', array() ) )[ $k ] ?? '' ); return '' !== $f && cbl_sf_has( $obj, $f ) ? $f : ''; }

/* ---------- numbers for Salesforce Ids ---------- */
function cbl_sf_table() {
	global $wpdb; $t = $wpdb->prefix . 'cbl_sf';
	if ( '1' !== (string) get_option( 'cbl_sf_db' ) ) { $wpdb->query( "CREATE TABLE IF NOT EXISTS $t (n bigint unsigned NOT NULL AUTO_INCREMENT, sf varchar(18) CHARACTER SET ascii COLLATE ascii_bin NOT NULL, PRIMARY KEY (n), UNIQUE KEY sf (sf)) AUTO_INCREMENT=1000000000" ); update_option( 'cbl_sf_db', '1', true ); }
	return $t;
}
/** 15 letters become the 18 that tell big and small letters apart. */
function cbl_sf_18( $id ) {
	$id = (string) $id; if ( ! ctype_alnum( $id ) ) return ''; if ( 15 !== strlen( $id ) ) return 18 === strlen( $id ) ? $id : ''; $s = '';
	for ( $i = 0; $i < 3; $i++ ) { $b = 0; for ( $k = 0; $k < 5; $k++ ) if ( ctype_upper( $id[ $i * 5 + $k ] ) ) $b |= 1 << $k; $s .= 'ABCDEFGHIJKLMNOPQRSTUVWXYZ012345'[ $b ]; }
	return $id . $s;
}
/** {Salesforce Id: number}; new ones get a number. */
function cbl_sf_nums( $ids ) {
	global $wpdb; if ( ! isset( $GLOBALS['cbl_sf_n'] ) ) $GLOBALS['cbl_sf_n'] = array(); $m = &$GLOBALS['cbl_sf_n']; $t = cbl_sf_table(); $w = array();
	foreach ( $ids as $i ) if ( $i && ! isset( $m[ $i ] ) && preg_match( '/^[A-Za-z0-9]{18}$/D', $i ) ) $w[ $i ] = 1;
	$look = function ( $c ) use ( $wpdb, $t, &$m ) { foreach ( (array) $wpdb->get_results( "SELECT n, sf FROM $t WHERE sf IN ('" . implode( "','", $c ) . "')", ARRAY_A ) as $x ) $m[ $x['sf'] ] = (int) $x['n']; };
	foreach ( array_chunk( array_keys( $w ), 500 ) as $c ) {
		$look( $c ); $new = array_values( array_filter( $c, function ( $i ) use ( &$m ) { return ! isset( $m[ $i ] ); } ) );
		if ( $new ) { $wpdb->query( "INSERT IGNORE INTO $t (sf) VALUES ('" . implode( "'),('", $new ) . "')" ); $look( $new ); }
	}
	return $m;
}
function cbl_sf_n( $id ) { return $id ? (int) ( $GLOBALS['cbl_sf_n'][ $id ] ?? ( cbl_sf_nums( array( $id ) )[ $id ] ?? 0 ) ) : 0; }
/** {number: Salesforce Id} of the numbers that are known. */
function cbl_sf_ids( $ns ) {
	global $wpdb; $o = array(); $ns = array_values( array_unique( array_filter( array_map( 'intval', (array) $ns ) ) ) ); $t = cbl_sf_table();
	foreach ( array_chunk( $ns, 500 ) as $c ) foreach ( (array) $wpdb->get_results( "SELECT n, sf FROM $t WHERE n IN (" . implode( ',', $c ) . ')', ARRAY_A ) as $x ) $o[ (int) $x['n'] ] = $x['sf'];
	return $o;
}
/** The Salesforce Id of a number, only when it is of this kind (003 = Contact, 00T = Task, '' = any). */
function cbl_sf_id( $n, $kind = '003' ) { $i = cbl_sf_ids( array( $n ) )[ (int) $n ] ?? ''; return $i && ( '' === $kind || 0 === strpos( $i, $kind ) ) ? $i : ''; }

/* ---------- what each question means in Salesforce ----------
 * {key of CiviCRM: [field or fields in Salesforce, kind]}. Kinds: s text, d day, D day shown with a time, t time, b yes or no, n number, i Id, k always this value, p phone, m first that is filled,
 * f fund, g group, r contact role, x number of a phone, email or address, a day of a task, c kind of a task, h long text, M minutes. */
const CBL_SF_PHONES = array( 1 => 'MobilePhone', 2 => 'Phone', 3 => 'HomePhone', 4 => 'OtherPhone' ); // the last digit of a phone's number
const CBL_SF_ADDRESS = array( 'MailingStreet', 'MailingCity', 'MailingState', 'MailingPostalCode' );
function cbl_sf_contact_keys( $pre = '', $id = 'id' ) {
	$F = cbl_sf_fields( 'Contact' ); $dead = isset( $F['npsp__Deceased__c'] ) ? 'npsp__Deceased__c' : ( isset( $F['IsDeceased'] ) ? 'IsDeceased' : '' );
	$is = function ( $f, $k, $else = null ) use ( $F ) { return $f && isset( $F[ $f ] ) ? array( $f, $k ) : array( $else, 'k' ); };
	$a = array(
		'display_name' => array( 'Name', 's' ), 'sort_name' => array( 'Name', 's' ), 'first_name' => array( 'FirstName', 's' ), 'last_name' => array( 'LastName', 's' ), 'contact_type' => array( 'Individual', 'k' ),
		'is_deleted' => array( false, 'k' ), 'is_deceased' => $is( $dead, 'b', false ), 'birth_date' => $is( 'Birthdate', 'd' ), 'created_date' => array( 'CreatedDate', 't' ), 'modified_date' => array( 'LastModifiedDate', 't' ),
		'do_not_phone' => $is( 'DoNotCall', 'b', false ), 'do_not_email' => $is( 'HasOptedOutOfEmail', 'b', false ), 'do_not_sms' => $is( cbl_sf_map( 'dnt' ), 'b', false ), 'job_title' => $is( 'Title', 's' ), 'email_primary.email' => $is( 'Email', 's' ),
		'Hebrew_Birth_Dates.Next_Hebrew_Birthday' => $is( cbl_sf_map( 'hb' ), 'd' ), 'Hebrew_Birth_Dates.Hebrew_Date_of_Birth' => $is( cbl_sf_map( 'hbt' ), 's' ),
	);
	$o = array( $id => array( 'Id', 'i' ) ); foreach ( $a as $k => $x ) $o[ $pre . $k ] = $x; return $o;
}
function cbl_sf_phone_fields() { return array_filter( CBL_SF_PHONES, function ( $f ) { return cbl_sf_has( 'Contact', $f ); } ); }
function cbl_sf_state() { return cbl_sf_has( 'Contact', 'MailingStateCode' ) ? 'MailingStateCode' : 'MailingState'; }
/** How a gift knows its person: a field of the Opportunity, or '' = only the contact roles do. */
function cbl_sf_giver() { return cbl_sf_has( 'Opportunity', 'npsp__Primary_Contact__c' ) ? 'npsp__Primary_Contact__c' : ( cbl_sf_has( 'Opportunity', 'ContactId' ) ? 'ContactId' : '' ); }
/** {o: object, w: what is always asked there, x: several rows for one record, k: keys} or null. */
function cbl_sf_def( $e ) {
	$no = array( false, 'k' ); $yes = array( true, 'k' );
	switch ( $e ) {
		case 'Contact':
			return array( 'o' => 'Contact', 'w' => '', 'x' => '', 'k' => cbl_sf_contact_keys() + array( 'phone_primary.phone' => array( array_values( cbl_sf_phone_fields() ), 'm' ), 'groups' => array( '', 'g' ) ) );
		case 'Phone':
			$p = array( array_values( cbl_sf_phone_fields() ), 'p' );
			return array( 'o' => 'Contact', 'w' => '', 'x' => 'phone', 'k' => cbl_sf_contact_keys( 'contact_id.', 'contact_id' ) + array( 'id' => array( 'Id', 'x' ), 'phone' => $p, 'phone_numeric' => $p ) );
		case 'Email':
			return array( 'o' => 'Contact', 'w' => 'Email != null', 'x' => 'email', 'k' => cbl_sf_contact_keys( 'contact_id.', 'contact_id' ) + array( 'id' => array( 'Id', 'x' ), 'email' => array( 'Email', 's' ), 'on_hold' => array( 0, 'k' ), 'is_primary' => $yes, 'location_type_id:label' => array( 'Main', 'k' ), 'location_type_id:name' => array( 'Main', 'k' ) ) );
		case 'Address':
			$s = array( 'MailingState', 's' );
			return array( 'o' => 'Contact', 'w' => '', 'x' => 'address', 'k' => cbl_sf_contact_keys( 'contact_id.', 'contact_id' ) + array( 'id' => array( 'Id', 'x' ), 'street_address' => array( 'MailingStreet', 's' ), 'city' => array( 'MailingCity', 's' ), 'state_province_id:abbr' => array( cbl_sf_state(), 's' ), 'state_province_id:label' => $s, 'state_province_id:name' => $s, 'postal_code' => array( 'MailingPostalCode', 's' ), 'country_id:label' => array( 'MailingCountry', 's' ), 'is_primary' => $yes, 'location_type_id:label' => array( 'Home', 'k' ), 'location_type_id:name' => array( 'Home', 'k' ) ) );
		case 'Contribution':
			if ( ! cbl_sf_has( 'Opportunity', 'Amount' ) ) return null; $c = cbl_sf_giver(); $done = array( 'Completed', 'k' );
			$fund = array( cbl_sf_has( 'Opportunity', 'RecordTypeId' ) ? array( 'Type', 'RecordType.Name' ) : array( 'Type' ), 'f' );
			$k = array( 'id' => array( 'Id', 'i' ), 'contact_id' => $c ? array( $c, 'i' ) : array( '', 'r' ), 'total_amount' => array( 'Amount', 'n' ), 'receive_date' => array( 'CloseDate', 'D' ), 'source' => array( 'LeadSource', 's' ), 'contribution_recur_id' => cbl_sf_has( 'Opportunity', 'npe03__Recurring_Donation__c' ) ? array( 'npe03__Recurring_Donation__c', 's' ) : array( null, 'k' ), 'contribution_status_id:name' => $done, 'contribution_status_id:label' => $done, 'is_test' => $no, 'currency' => array( 'USD', 'k' ), 'financial_type_id:label' => $fund, 'financial_type_id:name' => $fund, 'contact_id.is_deleted' => $no );
			if ( $c ) $k['contact_id.display_name'] = array( ( 'ContactId' === $c ? 'Contact' : 'npsp__Primary_Contact__r' ) . '.Name', 's' );
			return array( 'o' => 'Opportunity', 'w' => 'IsWon = true AND Amount != null', 'x' => '', 'k' => $k );
		case 'Event':
			return cbl_sf_has( 'Campaign', 'Name' ) ? array( 'o' => 'Campaign', 'w' => 'StartDate != null', 'x' => '', 'k' => array( 'id' => array( 'Id', 'i' ), 'title' => array( 'Name', 's' ), 'start_date' => array( 'StartDate', 'D' ), 'end_date' => array( 'EndDate', 'D' ), 'is_active' => array( 'IsActive', 'b' ), 'is_template' => $no, 'event_type_id:label' => array( 'Type', 's' ) ) ) : null;
		case 'Group': // the campaigns without a date: the others are events
			return cbl_sf_has( 'Campaign', 'Name' ) ? array( 'o' => 'Campaign', 'w' => 'StartDate = null AND NumberOfContacts > 0', 'x' => '', 'k' => array( 'id' => array( 'Id', 'i' ), 'title' => array( 'Name', 's' ), 'name' => array( 'Name', 's' ), 'is_active' => array( 'IsActive', 'b' ), 'is_hidden' => $no ) ) : null;
		case 'Participant':
			return cbl_sf_has( 'CampaignMember', 'ContactId' ) ? array( 'o' => 'CampaignMember', 'w' => 'ContactId != null', 'x' => '', 'k' => array( 'id' => array( 'Id', 'i' ), 'contact_id' => array( 'ContactId', 'i' ), 'contact_id.display_name' => array( 'Contact.Name', 's' ), 'contact_id.first_name' => array( 'Contact.FirstName', 's' ), 'contact_id.is_deleted' => $no, 'event_id' => array( 'CampaignId', 'i' ), 'event_id.title' => array( 'Campaign.Name', 's' ), 'event_id.start_date' => array( 'Campaign.StartDate', 'D' ), 'event_id.is_active' => array( 'Campaign.IsActive', 'b' ), 'status_id:label' => array( 'Status', 's' ), 'status_id:name' => array( 'Status', 's' ), 'is_test' => $no, 'register_date' => array( 'CreatedDate', 't' ) ) ) : null;
		case 'Activity':
			return array( 'o' => 'Task', 'w' => 'IsClosed = true', 'x' => '', 'k' => array( 'id' => array( 'Id', 'i' ), 'target_contact_id' => array( 'WhoId', 'i' ), 'contact_id' => array( 'WhoId', 'i' ), 'subject' => array( 'Subject', 's' ), 'details' => array( 'Description', 'h' ), 'activity_date_time' => array( array( 'ActivityDate', 'CreatedDate' ), 'a' ), 'created_date' => array( 'CreatedDate', 't' ), 'activity_type_id:label' => array( 'TaskSubtype', 'c' ), 'activity_type_id:name' => array( 'TaskSubtype', 'c' ), 'status_id:label' => array( 'Status', 's' ), 'status_id:name' => array( 'Status', 's' ), 'is_deleted' => $no, 'is_test' => $no, 'duration' => array( 'CallDurationInSeconds', 'M' ) ) );
		case 'Note':
			return array( 'o' => 'Task', 'w' => "IsClosed = true AND Subject = 'Chabad Line'", 'x' => '', 'k' => array( 'id' => array( 'Id', 'i' ), 'entity_id' => array( 'WhoId', 'i' ), 'entity_table' => array( 'civicrm_contact', 'k' ), 'subject' => array( 'Subject', 's' ), 'note' => array( 'Description', 'h' ), 'modified_date' => array( 'LastModifiedDate', 't' ), 'created_date' => array( 'CreatedDate', 't' ), 'note_date' => array( 'CreatedDate', 't' ) ) );
	}
	return null;
}
function cbl_sf_dig( $x, $f ) { foreach ( explode( '.', $f ) as $p ) $x = is_array( $x ) ? ( $x[ $p ] ?? null ) : null; return $x; }
function cbl_sf_local( $s ) { return $s ? get_date_from_gmt( gmdate( 'Y-m-d H:i:s', strtotime( (string) $s ) ) ) : null; }
function cbl_sf_digits( $p ) { return preg_replace( '/\D/', '', preg_replace( '/(x|ext).*$/i', '', (string) $p ) ); }
/** The value of one key for one row. */
function cbl_sf_val( $def, $k, $x ) {
	$slot = $x['~'] ?? 0;
	if ( 'phone' === $def['x'] ) {
		$p = $slot ? (string) ( $x[ CBL_SF_PHONES[ $slot ] ] ?? '' ) : '';
		if ( 'phone' === $k ) return $p; if ( 'phone_numeric' === $k ) return cbl_sf_digits( $p ); if ( 'is_primary' === $k ) return ! empty( $x['~1'] );
		if ( 0 === strpos( $k, 'phone_type_id' ) ) return 1 === $slot ? 'Mobile' : 'Phone'; if ( 0 === strpos( $k, 'location_type_id' ) ) return array( 1 => 'Mobile', 2 => 'Main', 3 => 'Home', 4 => 'Other' )[ $slot ] ?? 'Main';
	}
	if ( ! isset( $def['k'][ $k ] ) ) return null; list( $f, $t ) = $def['k'][ $k ];
	switch ( $t ) {
		case 'k': return $f; case 'g': return null; case 'x': return cbl_sf_n( $x['Id'] ) * 10 + max( 1, $slot );
		case 'm': foreach ( $f as $y ) if ( ! empty( $x[ $y ] ) ) return $x[ $y ]; return null;
		case 'f': foreach ( $f as $y ) if ( $v = cbl_sf_dig( $x, $y ) ) return $v; return 'Donation';
		case 'r': return cbl_sf_n( $x['OpportunityContactRoles']['records'][0]['ContactId'] ?? '' ) ?: null;
		case 'a': $c = cbl_sf_local( $x['CreatedDate'] ?? '' ); $d = $x['ActivityDate'] ?? null; return ! $d || 0 === strpos( (string) $c, $d ) ? $c : "$d 12:00:00";
	}
	$v = cbl_sf_dig( $x, $f );
	switch ( $t ) {
		case 'i': return cbl_sf_n( $v ) ?: null; case 'b': return (bool) $v; case 'n': return (float) $v; case 'd': return $v ? substr( (string) $v, 0, 10 ) : null; case 'D': return $v ? substr( (string) $v, 0, 10 ) . ' 00:00:00' : null; case 't': return cbl_sf_local( $v );
		case 'c': return 'Call' === $v ? 'Phone Call' : ( $v ?: 'Task' ); case 'M': return $v ? (int) ceil( $v / 60 ) : null; case 'h': return nl2br( esc_html( (string) $v ) );
	}
	return $v;
}

/* ---------- conditions ---------- */
/** One condition in SOQL: the text, true (always), false (never) or null (cannot be asked: it is checked afterwards). */
function cbl_sf_cond( $def, $c ) {
	if ( in_array( $c[0], array( 'AND', 'OR' ), true ) ) {
		$and = 'AND' === $c[0]; $o = array(); $open = false;
		foreach ( $c[1] as $y ) { $r = cbl_sf_cond( $def, $y ); if ( is_bool( $r ) ) { if ( $r !== $and ) return $r; } elseif ( null === $r ) $open = true; else $o[] = $r; }
		if ( $open && ( ! $and || ! $o ) ) return null; return $o ? ( 1 === count( $o ) ? $o[0] : '(' . implode( " {$c[0]} ", $o ) . ')' ) : $and;
	}
	if ( 'NOT' === $c[0] ) return null; $k = (string) $c[0]; $op = strtoupper( (string) ( $c[1] ?? '=' ) ); $v = $c[2] ?? null; if ( '<>' === $op ) $op = '!=';
	if ( ! isset( $def['k'][ $k ] ) ) return 'phone' === $def['x'] && preg_match( '/^(is_primary|(phone|location)_type_id:\w+)$/', $k ) ? null : false; // what Salesforce does not have, nobody has
	list( $f, $t ) = $def['k'][ $k ]; $in = in_array( $op, array( '=', 'IN' ), true ); if ( 'k' === $t ) return cbl_sf_is( $f, $op, $v );
	if ( 'g' === $t ) { $i = preg_grep( '/^701/', cbl_sf_ids( $v ) ); return $i && $in ? "Id IN (SELECT ContactId FROM CampaignMember WHERE CampaignId IN ('" . implode( "','", $i ) . "'))" : false; }
	if ( 'x' === $t ) { if ( ! $in ) return null; $v = array_map( function ( $n ) { return intdiv( (int) $n, 10 ); }, (array) $v ); $t = 'i'; }
	if ( 'p' === $t ) { // finds the digits however the number is written
		$d = substr( preg_replace( '/\D/', '', is_scalar( $v ) ? (string) $v : '' ), -10 ); if ( '' === $d || ! $f || ! in_array( $op, array( 'LIKE', '=', 'CONTAINS' ), true ) ) return null; $l = '%' . implode( '%', str_split( $d ) ) . '%';
		return '(' . implode( ' OR ', array_map( function ( $y ) use ( $l ) { return "$y LIKE '$l'"; }, $f ) ) . ')';
	}
	if ( in_array( $t, array( 'm', 'f', 'c', 'h', 'M' ), true ) ) return null;
	if ( 'a' === $t ) { $f = 'ActivityDate'; $t = 'd'; if ( '>' === $op ) $op = '>='; if ( '<' === $op ) $op = '<='; }
	if ( in_array( $op, array( 'IS NULL', 'IS EMPTY' ), true ) || null === $v && '=' === $op ) return 'r' === $t ? null : "$f = null";
	if ( in_array( $op, array( 'IS NOT NULL', 'IS NOT EMPTY' ), true ) || null === $v && '!=' === $op ) return 'r' === $t ? null : "$f != null";
	if ( 'i' === $t || 'r' === $t ) {
		if ( ! $in && ! in_array( $op, array( '!=', 'NOT IN' ), true ) ) return null; $i = cbl_sf_ids( $v ); if ( ! $i ) return ! $in; $l = "('" . implode( "','", $i ) . "')";
		return 'r' === $t ? 'Id ' . ( $in ? '' : 'NOT ' ) . "IN (SELECT OpportunityId FROM OpportunityContactRole WHERE IsPrimary = true AND ContactId IN $l)" : "$f " . ( $in ? 'IN' : 'NOT IN' ) . " $l";
	}
	$say = function ( $v ) use ( $t ) {
		if ( 'b' === $t ) return $v && 'false' !== $v ? 'true' : 'false'; if ( 'n' === $t ) return rtrim( rtrim( number_format( (float) $v, 4, '.', '' ), '0' ), '.' ); if ( 's' === $t ) return cbl_sf_q( $v );
		if ( ! preg_match( '/^\d{4}-\d\d-\d\d/', (string) $v, $m ) ) return null; if ( 't' !== $t ) return $m[0];
		try { return ( new DateTimeImmutable( (string) $v, wp_timezone() ) )->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d\TH:i:s\Z' ); } catch ( Exception $e ) { return null; }
	};
	if ( 'IN' === $op || 'NOT IN' === $op ) { $l = array_map( $say, array_values( (array) $v ) ); if ( ! $l ) return 'NOT IN' === $op; return in_array( null, $l, true ) || 'b' === $t ? null : "$f $op (" . implode( ', ', $l ) . ')'; }
	if ( 's' === $t && 'CONTAINS' === $op ) return "$f LIKE " . cbl_sf_q( "%$v%" ); if ( 's' === $t && 'LIKE' === $op ) return "$f LIKE " . cbl_sf_q( $v ); if ( 's' === $t && 'NOT LIKE' === $op ) return "(NOT $f LIKE " . cbl_sf_q( $v ) . ')';
	if ( 'BETWEEN' === $op && is_array( $v ) ) { $a = $say( $v[0] ?? '' ); $b = $say( $v[1] ?? '' ); return null === $a || null === $b ? null : "($f >= $a AND $f <= $b)"; }
	if ( ! in_array( $op, array( '=', '!=', '>', '>=', '<', '<=' ), true ) ) return null; $x = $say( $v ); return null === $x ? false : "$f $op $x";
}
/** The same check in PHP, for rows that were made from one record. */
function cbl_sf_is( $a, $op, $v ) {
	$n = function ( $x ) { return is_bool( $x ) ? (int) $x : ( is_string( $x ) ? mb_strtolower( $x ) : $x ); }; $e = null === $a || '' === $a;
	switch ( $op ) {
		case 'IS NULL': return null === $a; case 'IS NOT NULL': return null !== $a; case 'IS EMPTY': return $e; case 'IS NOT EMPTY': return ! $e;
		case 'IN': case 'NOT IN': return in_array( $n( $a ), array_map( $n, (array) $v ) ) === ( 'IN' === $op ); // phpcs:ignore
		case 'BETWEEN': return ! $e && $a >= ( $v[0] ?? '' ) && $a <= ( $v[1] ?? '' );
		case 'CONTAINS': return ! $e && false !== mb_stripos( (string) $a, (string) $v );
		case 'LIKE': case 'NOT LIKE': $r = '/^' . strtr( preg_quote( (string) $v, '/' ), array( '%' => '.*', '_' => '.' ) ) . '$/isu'; return (bool) preg_match( $r, (string) $a ) === ( 'LIKE' === $op );
		case '=': return $n( $a ) == $n( $v ); case '!=': case '<>': return $n( $a ) != $n( $v ); // phpcs:ignore
		case '>': return ! $e && $n( $a ) > $n( $v ); case '>=': return ! $e && $n( $a ) >= $n( $v ); case '<': return ! $e && $n( $a ) < $n( $v ); case '<=': return ! $e && $n( $a ) <= $n( $v );
	}
	return false;
}
function cbl_sf_true( $def, $c, $x ) {
	if ( 'AND' === $c[0] ) { foreach ( $c[1] as $y ) if ( ! cbl_sf_true( $def, $y, $x ) ) return false; return true; }
	if ( 'OR' === $c[0] ) { foreach ( $c[1] as $y ) if ( cbl_sf_true( $def, $y, $x ) ) return true; return false; }
	if ( 'NOT' === $c[0] ) return ! cbl_sf_true( $def, array( 'AND', $c[1] ), $x );
	if ( 'g' === ( $def['k'][ $c[0] ][1] ?? '' ) ) return true; // was asked in SOQL
	return cbl_sf_is( cbl_sf_val( $def, $c[0], $x ), strtoupper( (string) ( $c[1] ?? '=' ) ), $c[2] ?? null );
}
/** Every key the conditions use, and whether SOQL can answer them alone. */
function cbl_sf_keys_of( $cs ) { $o = array(); foreach ( $cs as $c ) { if ( in_array( $c[0], array( 'AND', 'OR', 'NOT' ), true ) ) $o = array_merge( $o, cbl_sf_keys_of( $c[1] ) ); else $o[] = (string) $c[0]; } return $o; }
function cbl_sf_exact( $def, $cs ) {
	foreach ( $cs as $c ) { if ( in_array( $c[0], array( 'AND', 'OR' ), true ) ) { if ( ! cbl_sf_exact( $def, $c[1] ) ) return false; } elseif ( null === cbl_sf_cond( $def, $c ) || 'a' === ( $def['k'][ $c[0] ][1] ?? '' ) ) return false; }
	return true;
}

/* ---------- asking ---------- */
/** One record becomes its phones (cell first), its email or its address. */
function cbl_sf_rows( $def, $recs ) {
	if ( ! $def['x'] ) return $recs; $o = array();
	foreach ( $recs as $x ) {
		if ( 'phone' === $def['x'] ) { $first = 1; $seen = array(); foreach ( CBL_SF_PHONES as $s => $f ) { $d = cbl_sf_digits( $x[ $f ] ?? '' ); if ( '' === $d || isset( $seen[ $d ] ) ) continue; $seen[ $d ] = 1; $o[] = array( '~' => $s, '~1' => $first ) + $x; $first = 0; } }
		elseif ( 'email' === $def['x'] || array_filter( array_intersect_key( $x, array_flip( CBL_SF_ADDRESS ) ) ) ) $o[] = array( '~' => 1 ) + $x;
	}
	return $o;
}
/** Who has this phone number is asked all the time: each number is remembered for 10 minutes. Null when it is another question. */
function cbl_sf_by_number( $w, $keys ) {
	$n = array(); if ( array_diff( $keys, array( 'phone', 'phone_numeric', 'contact_id', 'id', 'is_primary', 'contact_id.display_name', 'contact_id.contact_type', 'contact_id.is_deleted' ) ) ) return null;
	foreach ( $w as $c ) { if ( 'contact_id.is_deleted' === $c[0] ) continue; foreach ( 'OR' === $c[0] ? $c[1] : array( $c ) as $y ) { if ( 'phone_numeric' !== $y[0] || 'LIKE' !== $y[1] || ! preg_match( '/^%(\d{10,15})$/D', (string) $y[2], $m ) ) return null; $n[ substr( $m[1], -10 ) ] = 1; } }
	if ( ! $n ) return null; $F = array_values( cbl_sf_phone_fields() ); if ( ! $F ) return array(); $now = time(); $ask = array(); $o = array();
	$h = substr( md5( (string) cbl_o( 'sf_url' ) ), 0, 8 ); $all = get_transient( 'cbl_sf_num' ); if ( ! is_array( $all ) || ( $all['h'] ?? '' ) !== $h ) $all = array( 'h' => $h, 'l' => array() );
	foreach ( array_keys( $n ) as $d ) if ( ( $all['l'][ $d ][0] ?? 0 ) < $now - 600 ) $ask[] = (string) $d;
	foreach ( array_chunk( $ask, 12 ) as $ds ) {
		$q = array(); foreach ( $ds as $d ) { $all['l'][ $d ] = array( $now, array() ); foreach ( $F as $f ) $q[] = "$f LIKE '%" . implode( '%', str_split( $d ) ) . "%'"; }
		foreach ( cbl_sf_query( 'SELECT Id, Name, ' . implode( ', ', $F ) . ' FROM Contact WHERE ' . implode( ' OR ', $q ), 2000 ) as $x ) {
			foreach ( $F as $f ) { $d = substr( cbl_sf_digits( $x[ $f ] ?? '' ), -10 ); if ( in_array( $d, $ds, true ) ) $all['l'][ $d ][1][ $x['Id'] ] = $x; }
		}
	}
	foreach ( array_keys( $n ) as $d ) $o += $all['l'][ $d ][1] ?? array();
	if ( $ask ) { uasort( $all['l'], function ( $a, $b ) { return $b[0] <=> $a[0]; } ); $all['l'] = array_slice( $all['l'], 0, 600, true ); set_transient( 'cbl_sf_num', $all, 700 ); }
	return array_values( $o );
}
function cbl_sf_fresh() { delete_transient( 'cbl_sf_num' ); } // after something was changed
function cbl_sf_get( $e, $p ) {
	$sel = $p['select'] ?? array( 'id' ); $count = array( 'row_count' ) === $sel; $w = $p['where'] ?? array(); $lim = (int) ( $p['limit'] ?? 0 ); $ord = $p['orderBy'] ?? array(); $none = array( 'values' => array(), 'countMatched' => 0 );
	if ( 'Relationship' === $e ) return cbl_sf_family( $p );
	if ( 'Contact' === $e && preg_grep( '/^Yahrzeit_Dates\./', array_merge( $sel, cbl_sf_keys_of( $w ) ) ) ) return cbl_sf_yahrzeits( $p );
	$def = cbl_sf_def( $e ); if ( ! $def ) return $none; $keys = array_values( array_unique( array_merge( $count ? array() : $sel, cbl_sf_keys_of( $w ), array_keys( $ord ) ) ) );
	$recs = 'Phone' === $e ? cbl_sf_by_number( $w, $keys ) : null; $exact = false;
	if ( null === $recs ) {
		// the people of one group: all groups are asked together once, because call lists go through every group
		if ( 'Contact' === $e && array( 'id' ) === $sel && 1 === count( $w ) && 'groups' === $w[0][0] && 1 === count( (array) $w[0][2] ) ) {
			$g = (int) ( (array) $w[0][2] )[0]; $m = cbl_sf_members(); if ( isset( $m[ $g ] ) ) return array( 'values' => array_map( function ( $n ) { return array( 'id' => $n ); }, $m[ $g ] ), 'countMatched' => count( $m[ $g ] ) );
		}
		// a long list of people is asked in parts: an address has a limit
		foreach ( $w as $i => $c ) if ( 'IN' === ( $c[1] ?? '' ) && is_array( $c[2] ?? null ) && count( $c[2] ) > 200 && in_array( $def['k'][ $c[0] ][1] ?? '', array( 'i', 'x', 's', 'r' ), true ) ) {
			$o = array(); foreach ( array_chunk( array_values( array_unique( $c[2] ) ), 200 ) as $l ) { $w[ $i ][2] = $l; foreach ( cbl_sf_get( $e, array( 'where' => $w, 'select' => $keys ) )['values'] as $x ) $o[] = $x; }
			return cbl_sf_end( $o, $sel, $ord, $lim, $count, function ( $x, $k ) { return $x[ $k ] ?? null; } );
		}
		$q = cbl_sf_cond( $def, array( 'AND', $w ) ); if ( false === $q ) return $none; $exact = '' === $def['x'] && cbl_sf_exact( $def, $w );
		$wh = implode( ' AND ', array_filter( array( $def['w'], is_string( $q ) ? $q : '' ) ) ); $wh = $wh ? " WHERE $wh" : '';
		if ( $count && $exact ) return array( 'values' => array(), 'countMatched' => cbl_sf_count( "SELECT COUNT() FROM {$def['o']}$wh" ) );
		$f = array( 'Id' => 1 ); $add = 'phone' === $def['x'] ? cbl_sf_phone_fields() : ( 'address' === $def['x'] ? CBL_SF_ADDRESS : array() );
		foreach ( $keys as $k ) { $x = $def['k'][ $k ] ?? null; if ( ! $x ) continue; if ( 'r' === $x[1] ) $add[] = '(SELECT ContactId FROM OpportunityContactRoles WHERE IsPrimary = true LIMIT 1)'; elseif ( ! in_array( $x[1], array( 'k', 'g', 'x' ), true ) ) $add = array_merge( $add, (array) $x[0] ); }
		foreach ( $add as $y ) $f[ $y ] = 1; $s = array(); $all = true;
		foreach ( $ord as $k => $dir ) {
			$x = $def['k'][ $k ] ?? array( '', '' ); if ( 'k' === $x[1] ) continue; if ( ! in_array( $x[1], array( 's', 'd', 'D', 't', 'b', 'n', 'a' ), true ) ) { $all = false; continue; }
			$d = 'DESC' === strtoupper( $dir ) ? ' DESC' : ' ASC'; $s[] = ( 'a' === $x[1] ? 'ActivityDate' : $x[0] ) . "$d NULLS LAST"; if ( 'a' === $x[1] ) $s[] = "CreatedDate$d";
		}
		if ( 'Group' === $e && ! $s ) $s[] = 'LastModifiedDate DESC'; $top = 'Group' === $e ? 60 : ( $lim && $all ? ( $exact ? $lim : max( 200, $lim * 4 ) ) : 0 );
		$recs = cbl_sf_query( 'SELECT ' . implode( ', ', array_keys( $f ) ) . " FROM {$def['o']}$wh" . ( $s ? ' ORDER BY ' . implode( ', ', $s ) : '' ) . ( $top ? " LIMIT $top" : '' ) );
	}
	$rows = cbl_sf_rows( $def, $recs ); unset( $recs ); $ids = array(); foreach ( $rows as $x ) foreach ( array( 'Id', 'ContactId', 'CampaignId', 'WhoId', 'npsp__Primary_Contact__c' ) as $f ) if ( ! empty( $x[ $f ] ) ) $ids[ $x[ $f ] ] = 1;
	cbl_sf_nums( array_keys( $ids ) );
	if ( ! $exact && $w ) $rows = array_values( array_filter( $rows, function ( $x ) use ( $def, $w ) { return cbl_sf_true( $def, array( 'AND', $w ), $x ); } ) );
	return cbl_sf_end( $rows, $sel, $ord, $lim, $count, function ( $x, $k ) use ( $def ) { return cbl_sf_val( $def, $k, $x ); } );
}
/** Order, limit and only the keys that were asked. */
function cbl_sf_end( $rows, $sel, $ord, $lim, $count, $val ) {
	$n = count( $rows ); if ( $count ) return array( 'values' => array(), 'countMatched' => $n ); $o = array();
	if ( $ord && $n > 1 ) {
		$s = array(); foreach ( $rows as $i => $x ) foreach ( $ord as $k => $d ) { $v = $val( $x, $k ); $s[ $i ][] = is_string( $v ) ? mb_strtolower( $v ) : $v; } $dir = array_values( $ord );
		uksort( $rows, function ( $a, $b ) use ( $s, $dir ) { foreach ( $dir as $i => $d ) if ( $c = $s[ $a ][ $i ] <=> $s[ $b ][ $i ] ) return 'DESC' === strtoupper( $d ) ? -$c : $c; return $a <=> $b; } );
	}
	if ( $lim ) $rows = array_slice( $rows, 0, $lim );
	foreach ( $rows as $x ) { $y = array(); foreach ( $sel as $k ) if ( '*' !== $k ) $y[ $k ] = $val( $x, $k ); if ( ! isset( $y['id'] ) && null !== ( $i = $val( $x, 'id' ) ) ) $y['id'] = $i; $o[] = $y; }
	return array( 'values' => $o, 'countMatched' => $n );
}
/** {group: people} of the active groups. */
function cbl_sf_members() {
	static $m = null; if ( null !== $m ) return $m; $m = array(); $g = array_column( cbl_sf_get( 'Group', array( 'select' => array( 'id' ), 'where' => array( array( 'is_active', '=', true ) ) ) )['values'], 'id' ); if ( ! $g ) return $m; foreach ( $g as $n ) $m[ $n ] = array();
	$r = cbl_sf_query( "SELECT ContactId, CampaignId FROM CampaignMember WHERE ContactId != null AND CampaignId IN ('" . implode( "','", cbl_sf_ids( $g ) ) . "')" ); cbl_sf_nums( array_column( $r, 'ContactId' ) );
	foreach ( $r as $x ) $m[ cbl_sf_n( $x['CampaignId'] ) ][] = cbl_sf_n( $x['ContactId'] ); return $m;
}

/* ---------- family: people of the same household ---------- */
function cbl_sf_family( $p ) {
	$sel = $p['select'] ?? array( 'id' ); $count = array( 'row_count' ) === $sel; $side = array( 'a' => array(), 'b' => array() ); $none = array( 'values' => array(), 'countMatched' => 0 ); $yz = false;
	$walk = function ( $cs ) use ( &$walk, &$side, &$yz ) { foreach ( $cs as $c ) {
		if ( in_array( $c[0], array( 'AND', 'OR' ), true ) ) $walk( $c[1] );
		elseif ( in_array( $c[0], array( 'contact_id_a', 'contact_id_b' ), true ) && in_array( strtoupper( $c[1] ), array( '=', 'IN' ), true ) ) $side[ substr( $c[0], -1 ) ] = array_map( 'intval', (array) $c[2] );
		elseif ( 0 === strpos( $c[0], 'relationship_type_id' ) && 'Yahrzeit_observed_by' === ( $c[2] ?? '' ) ) $yz = true;
	} };
	$walk( $p['where'] ?? array() ); if ( $yz ) return cbl_sf_yahrzeit_family( $sel, $side['a'] );
	$me = preg_grep( '/^003/', cbl_sf_ids( array_slice( array_merge( $side['a'], $side['b'] ), 0, 200 ) ) ); if ( ! $me ) return $none; $kind = cbl_sf_has( 'Account', 'npe01__SYSTEM_AccountType__c' ); $acc = array();
	foreach ( cbl_sf_query( 'SELECT Id, AccountId' . ( $kind ? ', Account.npe01__SYSTEM_AccountType__c' : '' ) . " FROM Contact WHERE AccountId != null AND Id IN ('" . implode( "','", $me ) . "')" ) as $x ) if ( ! $kind || false !== stripos( (string) cbl_sf_dig( $x, 'Account.npe01__SYSTEM_AccountType__c' ), 'household' ) ) $acc[ $x['AccountId'] ] = 1;
	if ( ! $acc ) return $none; $in = array(); $o = array(); foreach ( cbl_sf_query( "SELECT Id, Name, FirstName, AccountId FROM Contact WHERE AccountId IN ('" . implode( "','", array_keys( $acc ) ) . "') ORDER BY Name", 5000 ) as $x ) $in[ $x['AccountId'] ][] = $x;
	foreach ( $in as $l ) {
		if ( count( $l ) > 12 ) continue; cbl_sf_nums( array_column( $l, 'Id' ) ); usort( $l, function ( $a, $b ) { return cbl_sf_n( $a['Id'] ) <=> cbl_sf_n( $b['Id'] ); } ); // more than 12: an organization, not a family
		foreach ( $l as $i => $a ) foreach ( array_slice( $l, $i + 1 ) as $b ) { $na = cbl_sf_n( $a['Id'] ); $nb = cbl_sf_n( $b['Id'] ); if ( ! in_array( $na, $side['a'], true ) && ! in_array( $nb, $side['b'], true ) ) continue; // each pair once
			$o[] = array( 'contact_id_a' => $na, 'contact_id_a.display_name' => $a['Name'], 'contact_id_a.first_name' => $a['FirstName'], 'contact_id_b' => $nb, 'contact_id_b.display_name' => $b['Name'], 'contact_id_b.first_name' => $b['FirstName'], 'is_active' => true, 'contact_id_a.is_deleted' => false, 'contact_id_b.is_deleted' => false ); }
	}
	return cbl_sf_end( $o, $sel, $p['orderBy'] ?? array(), (int) ( $p['limit'] ?? 0 ), $count, function ( $x, $k ) { return $x[ $k ] ?? ( 0 === strpos( $k, 'relationship_type_id' ) ? 'Family' : null ); } );
}

/* ---------- yahrzeits: a list of their own in Salesforce, chosen in Setup ---------- */
/** {o: object, who: field that points to the person who observes, name, date, heb} or null */
function cbl_sf_yz() {
	$o = (string) ( ( (array) cbl_o( 'sf_map', array() ) )['yz'] ?? '' ); if ( ! preg_match( '/^\w+$/D', $o ) ) return null; $r = array( 'o' => $o ); foreach ( array( 'who', 'name', 'date', 'heb' ) as $k ) $r[ $k ] = cbl_sf_map( "yz_$k", $o );
	if ( ! $r['name'] ) $r['name'] = cbl_sf_has( $o, 'Name' ) ? 'Name' : 'Id'; return $r['date'] && $r['who'] ? $r : null;
}
function cbl_sf_yahrzeits( $p ) {
	$y = cbl_sf_yz(); $none = array( 'values' => array(), 'countMatched' => 0 ); if ( ! $y ) return $none; $sel = $p['select'] ?? array( 'id' );
	$def = array( 'o' => $y['o'], 'w' => "{$y['date']} != null AND {$y['who']} != null", 'x' => '', 'k' => array( 'id' => array( 'Id', 'i' ), 'display_name' => array( $y['name'], 's' ), 'Yahrzeit_Dates.Next_Hebrew_Yahrzeit' => array( $y['date'], 'd' ), 'Yahrzeit_Dates.Next_English_Yahrzeit' => array( null, 'k' ), 'Yahrzeit_Dates.Hebrew_Date_of_Death' => $y['heb'] ? array( $y['heb'], 's' ) : array( '', 'k' ), 'is_deleted' => array( false, 'k' ) ) );
	$q = cbl_sf_cond( $def, array( 'AND', $p['where'] ?? array() ) ); if ( false === $q ) return $none; $f = array( 'Id' ); foreach ( $def['k'] as $x ) if ( 'k' !== $x[1] ) $f[] = $x[0];
	$r = cbl_sf_query( 'SELECT ' . implode( ', ', array_unique( $f ) ) . " FROM {$y['o']} WHERE {$def['w']}" . ( is_string( $q ) ? " AND $q" : '' ) . ' LIMIT 2000' ); cbl_sf_nums( array_column( $r, 'Id' ) );
	return cbl_sf_end( $r, $sel, $p['orderBy'] ?? array(), (int) ( $p['limit'] ?? 0 ), array( 'row_count' ) === $sel, function ( $x, $k ) use ( $def ) { return cbl_sf_val( $def, $k, $x ); } );
}
function cbl_sf_yahrzeit_family( $sel, $a ) {
	$y = cbl_sf_yz(); $none = array( 'values' => array(), 'countMatched' => 0 ); if ( ! $y ) return $none; $count = array( 'row_count' ) === $sel; if ( ! $a && $count ) return array( 'values' => array(), 'countMatched' => cbl_sf_count( "SELECT COUNT() FROM {$y['o']} WHERE {$y['who']} != null" ) );
	$i = cbl_sf_ids( array_slice( $a, 0, 200 ) ); if ( ! $i ) return $none; $who = array(); $c = array(); $o = array();
	foreach ( cbl_sf_query( "SELECT Id, {$y['who']} FROM {$y['o']} WHERE Id IN ('" . implode( "','", $i ) . "')" ) as $x ) if ( 0 === strpos( (string) $x[ $y['who'] ], '003' ) ) $who[ $x['Id'] ] = $x[ $y['who'] ]; if ( ! $who ) return $none;
	foreach ( cbl_sf_query( 'SELECT Id, Name, FirstName' . ( cbl_sf_has( 'Contact', 'Title' ) ? ', Title' : '' ) . " FROM Contact WHERE Id IN ('" . implode( "','", array_unique( $who ) ) . "')" ) as $x ) $c[ $x['Id'] ] = $x;
	foreach ( $who as $k => $b ) if ( isset( $c[ $b ] ) ) $o[] = array( 'contact_id_a' => cbl_sf_n( $k ), 'contact_id_b' => cbl_sf_n( $b ), 'contact_id_b.display_name' => $c[ $b ]['Name'], 'contact_id_b.first_name' => $c[ $b ]['FirstName'], 'contact_id_b.job_title' => $c[ $b ]['Title'] ?? '' );
	return cbl_sf_end( $o, $sel, array(), 0, $count, function ( $x, $k ) { return $x[ $k ] ?? null; } );
}

/* ---------- saving ---------- */
/** HTML of the app as plain text with its lines. */
function cbl_sf_text( $h ) { $s = preg_replace( array( '~<br\s*/?>\s*~i', '~</(p|div|li|h\d)>\s*~i' ), array( "\n", "\n\n" ), (string) $h ); return mb_substr( trim( html_entity_decode( wp_strip_all_tags( $s ), ENT_QUOTES, 'UTF-8' ) ), 0, 31000 ); }
function cbl_sf_day( $s ) { return preg_match( '/^\d{4}-\d\d-\d\d/', (string) $s, $m ) ? $m[0] : wp_date( 'Y-m-d' ); }
const CBL_SF_DUP = array( 'Sforce-Duplicate-Rule-Header' => 'allowSave=true' ); // a rule against doubles may warn, not stop
function cbl_sf_patch( $obj, $id, $f ) { if ( $f ) cbl_sf_api( 'PATCH', CBL_SF_API . "/sobjects/$obj/$id", $f, CBL_SF_DUP ); cbl_sf_fresh(); }
function cbl_sf_make( $obj, $f ) { $j = cbl_sf_api( 'POST', CBL_SF_API . "/sobjects/$obj", $f, CBL_SF_DUP ); if ( empty( $j['id'] ) ) throw cbl_sf_fail( 'Salesforce did not say that it was saved.' ); cbl_sf_fresh(); return cbl_sf_18( $j['id'] ); }
/** A person with these fields. */
function cbl_sf_one( $n, $f ) { $i = cbl_sf_id( $n ); $r = $i ? cbl_sf_query( 'SELECT ' . implode( ', ', array_unique( array_merge( array( 'Id' ), $f ) ) ) . " FROM Contact WHERE Id = '$i'" ) : array(); if ( ! $r ) throw cbl_sf_fail( 'That person was not found in Salesforce.' ); return $r[0]; }
function cbl_sf_done( $ids ) { return array( 'values' => array_map( function ( $i ) { return array( 'id' => $i ); }, $ids ), 'countMatched' => count( $ids ) ); }
/** The numbers a change is for. */
function cbl_sf_which( $p ) { foreach ( $p['where'] ?? array() as $c ) if ( 'id' === $c[0] && in_array( strtoupper( $c[1] ), array( '=', 'IN' ), true ) ) return array_map( 'intval', (array) $c[2] ); throw cbl_sf_fail( 'Say which record to change in Salesforce.' ); }
function cbl_sf_contact_vals( $v ) {
	$F = cbl_sf_fields( 'Contact' ); $o = array(); $m = array( 'first_name' => 'FirstName', 'last_name' => 'LastName', 'job_title' => 'Title', 'birth_date' => 'Birthdate', 'do_not_phone' => 'DoNotCall', 'do_not_email' => 'HasOptedOutOfEmail', 'do_not_sms' => cbl_sf_map( 'dnt' ) );
	foreach ( $m as $k => $f ) if ( array_key_exists( $k, $v ) && $f && isset( $F[ $f ] ) ) { $x = trim( (string) $v[ $k ] ); $o[ $f ] = 0 === strpos( $k, 'do_not' ) ? (bool) $v[ $k ] : ( '' === $x ? null : ( 'birth_date' === $k ? substr( $x, 0, 10 ) : $x ) ); }
	return $o;
}
function cbl_sf_address_vals( $v, $cid ) {
	$st = cbl_sf_state(); $o = array(); foreach ( array( 'street_address' => 'MailingStreet', 'city' => 'MailingCity', 'state_province_id:abbr' => $st, 'postal_code' => 'MailingPostalCode' ) as $k => $f ) if ( array_key_exists( $k, $v ) ) $o[ $f ] = '' === trim( (string) $v[ $k ] ) ? null : trim( (string) $v[ $k ] );
	if ( 'MailingStateCode' === $st && ! empty( $o[ $st ] ) ) { $o[ $st ] = strtoupper( $o[ $st ] ); if ( empty( cbl_sf_one( $cid, array( 'MailingCountryCode' ) )['MailingCountryCode'] ) ) $o['MailingCountryCode'] = 'US'; } // a state needs its country there
	return $o;
}
function cbl_sf_save( $e, $a, $p ) {
	$v = $p['values'] ?? array(); $new = 'create' === $a; $cid = (int) ( $v['contact_id'] ?? 0 ); $o = array(); $nobody = 'That person was not found in Salesforce.';
	switch ( $e ) {
		case 'Contact':
			$f = cbl_sf_contact_vals( $v ); $last = 'Salesforce needs a last name.';
			if ( $new ) { if ( empty( $f['LastName'] ) ) { $f['LastName'] = $f['FirstName'] ?? ''; unset( $f['FirstName'] ); } if ( '' === (string) $f['LastName'] ) throw cbl_sf_fail( $last ); return cbl_sf_done( array( cbl_sf_n( cbl_sf_make( 'Contact', array_filter( $f, function ( $x ) { return null !== $x; } ) ) ) ) ); }
			if ( array_key_exists( 'LastName', $f ) && null === $f['LastName'] ) throw cbl_sf_fail( $last );
			foreach ( cbl_sf_which( $p ) as $n ) if ( $i = cbl_sf_id( $n ) ) { cbl_sf_patch( 'Contact', $i, $f ); $o[] = $n; }
			return cbl_sf_done( $o );
		case 'Phone':
			$F = cbl_sf_phone_fields(); $num = trim( (string) ( $v['phone'] ?? '' ) );
			if ( $new ) {
				if ( '' === $num ) throw cbl_sf_fail( 'The phone number is missing.' ); $x = cbl_sf_one( $cid, array_values( $F ) ); $t = ''; foreach ( $v as $k => $y ) if ( false !== strpos( $k, '_type_id' ) ) $t .= " $y";
				$first = false !== stripos( $t, 'mobile' ) ? 1 : ( false !== stripos( $t, 'home' ) ? 3 : 2 );
				foreach ( $F as $s => $f ) if ( cbl_sf_digits( $x[ $f ] ?? '' ) === cbl_sf_digits( $num ) ) return cbl_sf_done( array( $cid * 10 + $s ) ); // it is there already
				foreach ( array_unique( array( $first, 1, 2, 3, 4 ) ) as $s ) if ( isset( $F[ $s ] ) && empty( $x[ $F[ $s ] ] ) ) { cbl_sf_patch( 'Contact', $x['Id'], array( $F[ $s ] => $num ) ); return cbl_sf_done( array( $cid * 10 + $s ) ); }
				throw cbl_sf_fail( 'This person already has every phone number Salesforce has room for. Change one of them instead.' );
			}
			foreach ( cbl_sf_which( $p ) as $n ) { $s = $n % 10; $i = cbl_sf_id( intdiv( $n, 10 ) ); if ( ! $i || ! isset( $F[ $s ] ) ) continue; if ( array_key_exists( 'phone', $v ) ) cbl_sf_patch( 'Contact', $i, array( $F[ $s ] => '' === $num ? null : $num ) ); $o[] = $n; }
			return cbl_sf_done( $o );
		case 'Email': case 'Address':
			foreach ( $new ? array( $cid * 10 + 1 ) : cbl_sf_which( $p ) as $n ) {
				$c = intdiv( $n, 10 ); $i = cbl_sf_id( $c ); if ( ! $i ) { if ( $new ) throw cbl_sf_fail( $nobody ); continue; }
				if ( 'Address' === $e ) $f = cbl_sf_address_vals( $v, $c );
				else {
					$m = trim( (string) ( $v['email'] ?? '' ) ); $f = array_key_exists( 'email', $v ) ? array( 'Email' => '' === $m ? null : $m ) : array();
					if ( $new && ( $h = (string) ( cbl_sf_one( $c, array( 'Email' ) )['Email'] ?? '' ) ) && strcasecmp( $h, $m ) ) throw cbl_sf_fail( 'Salesforce has room for one email here. Change the one that is there instead.' );
				}
				cbl_sf_patch( 'Contact', $i, $f ); $o[] = $n;
			}
			return cbl_sf_done( $o );
		case 'Note': case 'Activity':
			if ( $new ) {
				$note = 'Note' === $e; $i = cbl_sf_id( (int) ( $note ? $v['entity_id'] ?? 0 : ( (array) ( $v['target_contact_id'] ?? 0 ) )[0] ?? 0 ) ); if ( ! $i ) throw cbl_sf_fail( $nobody ); $sub = (string) ( $v['subject'] ?? '' ); $typ = (string) ( $v['activity_type_id:name'] ?? '' );
				$f = array( 'WhoId' => $i, 'Status' => cbl_sf_closed(), 'Priority' => 'Normal', 'Subject' => mb_substr( $note ? 'Chabad Line' : ( '' !== $sub ? $sub : $typ ), 0, 250 ), 'ActivityDate' => cbl_sf_day( $v['activity_date_time'] ?? '' ), 'Description' => $note ? mb_substr( (string) ( $v['note'] ?? '' ), 0, 31000 ) : cbl_sf_text( $v['details'] ?? '' ) );
				if ( 'Phone Call' === $typ ) { $f += array( 'TaskSubtype' => 'Call', 'CallType' => cbl_sf_calltype( $sub, (string) ( $v['details'] ?? '' ) ) ); if ( ! empty( $v['duration'] ) ) $f['CallDurationInSeconds'] = 60 * (int) $v['duration']; }
				return cbl_sf_done( array( cbl_sf_n( cbl_sf_make( 'Task', $f ) ) ) );
			}
			$f = array(); if ( isset( $v['subject'] ) ) $f['Subject'] = mb_substr( (string) $v['subject'], 0, 250 ); if ( isset( $v['details'] ) ) $f['Description'] = cbl_sf_text( $v['details'] ); if ( isset( $v['note'] ) ) $f['Description'] = mb_substr( (string) $v['note'], 0, 31000 );
			foreach ( cbl_sf_which( $p ) as $n ) if ( $i = cbl_sf_id( $n, '00T' ) ) try { cbl_sf_patch( 'Task', $i, $f ); $o[] = $n; } catch ( CBL_SF_Error $x ) { if ( 404 !== $x->status ) throw $x; } // 404: it was deleted there
			return cbl_sf_done( $o );
		case 'Contribution': if ( $new ) return cbl_sf_gift( $v );
	}
	throw cbl_sf_fail( 'This cannot be saved in Salesforce.' );
}
/** Did we call, or did they? CiviCRM keeps that only in the words. */
function cbl_sf_calltype( $sub, $details ) { if ( preg_match( '/^\s*(<p>)?(To|From) /', $details, $m ) ) return 'To' === $m[2] ? 'Outbound' : 'Inbound'; return preg_match( '/^(outgoing|call:)/i', $sub ) ? 'Outbound' : 'Inbound'; }
/** The word this Salesforce uses for a task that is done. */
function cbl_sf_closed() {
	$c = get_transient( 'cbl_sf_closed' ); if ( $c ) return $c; $l = array_column( cbl_sf_query( 'SELECT ApiName FROM TaskStatus WHERE IsClosed = true ORDER BY SortOrder' ), 'ApiName' );
	$c = in_array( 'Completed', $l, true ) || ! $l ? 'Completed' : $l[0]; set_transient( 'cbl_sf_closed', $c, DAY_IN_SECONDS ); return $c;
}
/** A donation = a won Opportunity. */
function cbl_sf_gift( $v ) {
	$x = cbl_sf_one( (int) ( $v['contact_id'] ?? 0 ), array( 'Name', 'AccountId' ) ); $l = array_column( cbl_sf_query( 'SELECT ApiName FROM OpportunityStage WHERE IsWon = true AND IsActive = true ORDER BY SortOrder' ), 'ApiName' ); if ( ! $l ) throw cbl_sf_fail( 'Salesforce has no stage for a gift that was received.' );
	$st = in_array( 'Closed Won', $l, true ) ? 'Closed Won' : ( in_array( 'Posted', $l, true ) ? 'Posted' : $l[0] ); $c = cbl_sf_giver(); $day = cbl_sf_day( $v['receive_date'] ?? '' );
	$f = array( 'Name' => mb_substr( "{$x['Name']} donation $day", 0, 120 ), 'Amount' => round( (float) ( $v['total_amount'] ?? 0 ), 2 ), 'CloseDate' => $day, 'StageName' => $st, 'Description' => trim( ( $v['source'] ?? 'Chabad Line' ) . ( empty( $v['trxn_id'] ) ? '' : "\nPayment: {$v['trxn_id']}" ) ) );
	if ( ! empty( $x['AccountId'] ) ) $f['AccountId'] = $x['AccountId']; $set = $c && cbl_sf_fields( 'Opportunity' )[ $c ]['c']; if ( $set ) $f[ $c ] = $x['Id']; $i = cbl_sf_make( 'Opportunity', $f );
	if ( ! $set ) try { cbl_sf_make( 'OpportunityContactRole', array( 'OpportunityId' => $i, 'ContactId' => $x['Id'], 'IsPrimary' => true ) ); } catch ( Throwable $e ) { error_log( 'Chabad Line, Salesforce: the gift was saved without its person. ' . $e->getMessage() ); } // not again: the gift is there
	return cbl_sf_done( array( cbl_sf_n( $i ) ) );
}
function cbl_sf_delete( $e, $p ) {
	$o = array();
	foreach ( cbl_sf_which( $p ) as $n ) {
		if ( 'Note' === $e ) { $i = cbl_sf_id( $n, '00T' ); if ( $i && cbl_sf_query( "SELECT Id FROM Task WHERE Id = '$i' AND Subject = 'Chabad Line'" ) ) { cbl_sf_api( 'DELETE', CBL_SF_API . "/sobjects/Task/$i" ); $o[] = $n; } continue; } // only our own notes
		if ( ! in_array( $e, array( 'Phone', 'Email' ), true ) ) throw cbl_sf_fail( 'This cannot be deleted in Salesforce from here.' );
		$i = cbl_sf_id( intdiv( $n, 10 ) ); $f = 'Email' === $e ? 'Email' : ( cbl_sf_phone_fields()[ $n % 10 ] ?? '' ); if ( $i && $f ) { cbl_sf_patch( 'Contact', $i, array( $f => null ) ); $o[] = $n; }
	}
	return cbl_sf_done( $o );
}
/** The one door: what civicrm.php asks when Salesforce is chosen. */
function cbl_sf_call( $e, $a, $p ) {
	if ( in_array( $e, array( 'Tag', 'EntityTag' ), true ) ) return array( 'values' => array(), 'countMatched' => 0 ); // Salesforce has no tags like these
	if ( 'get' === $a ) return cbl_sf_get( $e, $p ); if ( 'delete' === $a ) return cbl_sf_delete( $e, $p ); if ( 'create' === $a || 'update' === $a ) return cbl_sf_save( $e, $a, $p );
	throw cbl_sf_fail( 'This cannot be done with Salesforce.' );
}

/* ---------- for Setup ---------- */
/** "Chabad of Springfield, 1,234 people." */
function cbl_sf_test() { $n = cbl_sf_query( 'SELECT Name FROM Organization LIMIT 1' )[0]['Name'] ?? 'Salesforce'; if ( ! cbl_sf_fields( 'Contact', true ) ) throw cbl_sf_fail( 'We are in, but this user may not see Contacts.' ); return "$n, " . number_format( cbl_sf_count( 'SELECT COUNT() FROM Contact' ) ) . ' people.'; }
/** {name: label} of the lists people made themselves in Salesforce. */
function cbl_sf_lists() {
	$c = get_transient( 'cbl_sf_lists' ); if ( is_array( $c ) ) return $c; $o = array();
	foreach ( cbl_sf_api( 'GET', CBL_SF_API . '/sobjects' )['sobjects'] ?? array() as $x ) if ( ! empty( $x['queryable'] ) && empty( $x['customSetting'] ) && preg_match( '/__c$/', $x['name'] ) ) $o[ $x['name'] ] = (string) $x['label'];
	asort( $o ); set_transient( 'cbl_sf_lists', $o, HOUR_IN_SECONDS ); return $o;
}
/** Fields for a dropdown: {name: label}. */
function cbl_sf_pick( $obj, $types, $own = true ) { $o = array(); foreach ( cbl_sf_fields( $obj ) as $k => $f ) if ( in_array( $f['t'], $types, true ) && ( ! $own || preg_match( '/__c$/', $k ) ) ) $o[ $k ] = $f['l']; asort( $o ); return $o; }
