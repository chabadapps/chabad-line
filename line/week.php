<?php
/** Birthdays and yahrzeits of this week, from CiviCRM. */
if ( ! defined( 'ABSPATH' ) ) exit;

function cbm_r_thisweek() {
	if ( ! cbm_civi() ) return array( 'items' => array() );
	$tz = wp_timezone(); $today = new DateTime( 'today', $tz ); $end = ( clone $today )->modify( '+7 days' );
	$d  = function ( $v ) { return html_entity_decode( (string) $v, ENT_QUOTES, 'UTF-8' ); };
	$items = array();
	$email = function ( $cid ) {
		$e = \Civi\Api4\Email::get( false )->addSelect( 'email' )->addWhere( 'contact_id', '=', $cid )->addWhere( 'on_hold', '=', 0 )->addOrderBy( 'is_primary', 'DESC' )->setLimit( 1 )->execute()->first();
		return $e ? $e['email'] : '';
	};
	try {
		// English birthdays (month/day in the next 7 days)
		$all = \Civi\Api4\Contact::get( false )->addSelect( 'id', 'display_name', 'first_name', 'job_title', 'birth_date' )->addWhere( 'birth_date', 'IS NOT NULL' )->addWhere( 'is_deleted', '=', false )->addWhere( 'is_deceased', '=', false )->setLimit( 5000 )->execute();
		foreach ( $all as $c ) {
			$b = new DateTime( $c['birth_date'], $tz );
			$next = new DateTime( $today->format( 'Y' ) . '-' . $b->format( 'm-d' ), $tz );
			if ( $next < $today ) $next->modify( '+1 year' );
			if ( $next > $end ) continue;
			$age = (int) $next->format( 'Y' ) - (int) $b->format( 'Y' );
			$items[] = array( 'kind' => 'birthday', 'date' => $next->format( 'Y-m-d' ), 'cid' => (int) $c['id'], 'name' => $d( $c['display_name'] ), 'first' => $d( $c['first_name'] ), 'title' => $d( $c['job_title'] ),
				'email' => $email( (int) $c['id'] ), 'note' => $age > 0 && $age < 120 ? 'turns ' . $age : '' );
		}
		try { // Hebrew birthdays: only on CiviCRM sites with the Hebrew_Birth_Dates custom fields
		// Hebrew birthdays (CiviCRM's Hebrew calendar helper keeps "Next Hebrew Birthday")
		$hb = \Civi\Api4\Contact::get( false )->addSelect( 'id', 'display_name', 'first_name', 'job_title', 'Hebrew_Birth_Dates.Next_Hebrew_Birthday', 'Hebrew_Birth_Dates.Hebrew_Date_of_Birth' )
			->addWhere( 'Hebrew_Birth_Dates.Next_Hebrew_Birthday', '>=', $today->format( 'Y-m-d' ) )->addWhere( 'Hebrew_Birth_Dates.Next_Hebrew_Birthday', '<=', $end->format( 'Y-m-d' ) )
			->addWhere( 'is_deleted', '=', false )->addWhere( 'is_deceased', '=', false )->setLimit( 500 )->execute();
		foreach ( $hb as $c ) $items[] = array( 'kind' => 'hbirthday', 'date' => substr( $c['Hebrew_Birth_Dates.Next_Hebrew_Birthday'], 0, 10 ), 'cid' => (int) $c['id'], 'name' => $d( $c['display_name'] ), 'first' => $d( $c['first_name'] ),
			'title' => $d( $c['job_title'] ), 'email' => $email( (int) $c['id'] ), 'note' => $d( $c['Hebrew_Birth_Dates.Hebrew_Date_of_Birth'] ) );
		} catch ( Throwable $e ) {}
		try { // yahrzeits: only with the Yahrzeit_Dates fields and the Yahrzeit_observed_by relationship
		// yahrzeits: the person who passed away (contact A of "Yahrzeit observed by") and the family who observe it (contact B)
		$yz = \Civi\Api4\Contact::get( false )->addSelect( 'id', 'display_name', 'Yahrzeit_Dates.Next_Hebrew_Yahrzeit', 'Yahrzeit_Dates.Next_English_Yahrzeit', 'Yahrzeit_Dates.Hebrew_Date_of_Death' )
			->addClause( 'OR', array( 'AND', array( array( 'Yahrzeit_Dates.Next_Hebrew_Yahrzeit', '>=', $today->format( 'Y-m-d' ) ), array( 'Yahrzeit_Dates.Next_Hebrew_Yahrzeit', '<=', $end->format( 'Y-m-d' ) ) ) ),
				array( 'AND', array( array( 'Yahrzeit_Dates.Next_English_Yahrzeit', '>=', $today->format( 'Y-m-d' ) ), array( 'Yahrzeit_Dates.Next_English_Yahrzeit', '<=', $end->format( 'Y-m-d' ) ) ) ) )
			->addWhere( 'is_deleted', '=', false )->setLimit( 500 )->execute();
		foreach ( $yz as $c ) {
			$date = $c['Yahrzeit_Dates.Next_Hebrew_Yahrzeit'] ? $c['Yahrzeit_Dates.Next_Hebrew_Yahrzeit'] : $c['Yahrzeit_Dates.Next_English_Yahrzeit'];
			$rel = \Civi\Api4\Relationship::get( false )->addSelect( 'contact_id_b', 'contact_id_b.display_name', 'contact_id_b.first_name', 'contact_id_b.job_title' )
				->addWhere( 'contact_id_a', '=', (int) $c['id'] )->addWhere( 'relationship_type_id:name', '=', 'Yahrzeit_observed_by' )->addWhere( 'is_active', '=', true )->execute();
			$fam = array();
			foreach ( $rel as $r ) $fam[] = array( 'cid' => (int) $r['contact_id_b'], 'name' => $d( $r['contact_id_b.display_name'] ), 'first' => $d( $r['contact_id_b.first_name'] ), 'title' => $d( $r['contact_id_b.job_title'] ), 'email' => $email( (int) $r['contact_id_b'] ) );
			$items[] = array( 'kind' => 'yahrzeit', 'date' => substr( $date, 0, 10 ), 'cid' => (int) $c['id'], 'name' => $d( $c['display_name'] ), 'note' => $d( $c['Yahrzeit_Dates.Hebrew_Date_of_Death'] ), 'family' => $fam );
		}
		} catch ( Throwable $e ) {}
	} catch ( Throwable $e ) { return array( 'items' => $items, 'error' => $e->getMessage() ); }
	usort( $items, function ( $a, $b ) { return strcmp( $a['date'], $b['date'] ); } );
	$stats = get_transient( 'cbm_tw_stats' );
	if ( ! $stats ) {
		try {
			$stats = array( 'dob' => \Civi\Api4\Contact::get( false )->selectRowCount()->addWhere( 'birth_date', 'IS NOT NULL' )->addWhere( 'is_deleted', '=', false )->execute()->count(),
				'yz' => \Civi\Api4\Relationship::get( false )->selectRowCount()->addWhere( 'relationship_type_id:name', '=', 'Yahrzeit_observed_by' )->execute()->count() );
			set_transient( 'cbm_tw_stats', $stats, HOUR_IN_SECONDS );
		} catch ( Throwable $e ) { $stats = array(); }
	}
	return array( 'items' => $items, 'stats' => $stats, 'civi_new' => admin_url( 'admin.php?page=CiviCRM&q=civicrm/contact/search&reset=1' ) );
}
