<?php
/**
 * Chabad Line: the donor database: CiviCRM on any website, over its own API (APIv4), or Salesforce (salesforce.php). Setup asks which one.
 * The rest of the code says \Civi\Api4\Phone::get()->addWhere()->execute(), the same as inside CiviCRM; these classes send it over https, or have it turned into what Salesforce understands.
 */
namespace {
	if ( ! defined( 'ABSPATH' ) ) exit;
	/** 'civi', 'sf' or '' = none. Before there was a choice it was CiviCRM, when that was set up. */
	function cbl_crm() { $c = cbl_o( 'crm' ); if ( 'sf' === $c ) return cbl_sf_ready() ? 'sf' : ''; return 'none' !== $c && cbl_o( 'civi_url' ) && cbl_o( 'civi_key' ) ? 'civi' : ''; }
	function cbl_crm_name() { return array( 'sf' => 'Salesforce', 'civi' => 'CiviCRM' )[ cbl_crm() ] ?? ''; }
	/** The page of a person in the donor database, or ''. */
	function cbl_crm_link( $cid ) {
		if ( 'sf' === cbl_crm() ) { $i = cbl_sf_id( $cid ); return $i ? cbl_sf_url( cbl_o( 'sf_url' ) ) . "/$i" : ''; }
		return 'civi' === cbl_crm() && $cid ? untrailingslashit( cbl_o( 'civi_url' ) ) . '/civicrm/contact/view?reset=1&cid=' . (int) $cid : '';
	}
	/** Is there a donor database, and did it answer lately? */
	function cbm_civi() { return '' !== cbl_crm() && ! get_transient( 'cbl_civi_down' ); }
	/** The contact of the API key, noted as the one who added a call. */
	function cbl_civi_me() { static $i = null; if ( 'sf' === cbl_crm() ) return 0; /* there it is the user the app runs as */ if ( null === $i ) { $x = \Civi\Api4\Contact::get( false )->addSelect( 'id' )->addWhere( 'id', '=', 'user_contact_id' )->execute()->first(); $i = (int) ( $x['id'] ?? 0 ); } return $i; }
	/** One request; throws when it did not work. After a failed connection it waits a minute, so the app stays fast. */
	function cbl_civi_call( $entity, $action, $params, $time = 25 ) {
		$r = wp_remote_post( untrailingslashit( cbl_o( 'civi_url' ) ) . "/civicrm/ajax/api4/$entity/$action", array( 'timeout' => $time, 'redirection' => 0, 'headers' => array( 'X-Civi-Auth' => 'Bearer ' . cbl_dec( cbl_o( 'civi_key' ) ), 'X-Requested-With' => 'XMLHttpRequest', 'Content-Type' => 'application/x-www-form-urlencoded' ), 'body' => http_build_query( array( 'params' => wp_json_encode( $params ) ) ) ) );
		if ( is_wp_error( $r ) || (int) wp_remote_retrieve_response_code( $r ) >= 502 ) { set_transient( 'cbl_civi_down', 1, 60 ); throw new \RuntimeException( 'CiviCRM did not answer.' ); }
		$j = json_decode( wp_remote_retrieve_body( $r ), true ); if ( ! is_array( $j ) || 200 !== (int) wp_remote_retrieve_response_code( $r ) || ! isset( $j['values'] ) ) throw new \RuntimeException( 'CiviCRM: ' . mb_substr( wp_strip_all_tags( (string) ( $j['error_message'] ?? 'the address or the key is not right (answer ' . wp_remote_retrieve_response_code( $r ) . ')' ) ), 0, 200 ) );
		return $j;
	}
	class CBL_Civi_Result extends \ArrayObject { public $n = 0; public function first() { foreach ( $this as $x ) return $x; return null; } public function count(): int { return $this->n; } }
	class CBL_Civi {
		private $e, $a, $p = array( 'checkPermissions' => true );
		public static function __callStatic( $action, $x ) { $o = new self(); $c = explode( '\\', static::class ); $o->e = end( $c ); $o->a = $action; return $o; }
		public function __call( $f, $x ) {
			switch ( $f ) {
				case 'addSelect': $this->p['select'] = array_merge( $this->p['select'] ?? array(), $x ); break;
				case 'selectRowCount': $this->p['select'] = array( 'row_count' ); break;
				case 'addWhere': $this->p['where'][] = $x; break;
				case 'addClause': $this->p['where'][] = array( $x[0], isset( $x[1][0] ) && is_array( $x[1][0] ) && 2 === count( $x ) ? $x[1] : array_slice( $x, 1 ) ); break;
				case 'addOrderBy': $this->p['orderBy'][ $x[0] ] = $x[1] ?? 'ASC'; break;
				case 'setLimit': $this->p['limit'] = (int) $x[0]; break;
				case 'addValue': $this->p['values'][ $x[0] ] = $x[1]; break;
				case 'setValues': $this->p['values'] = $x[0]; break;
				default: throw new \BadMethodCallException( $f );
			}
			return $this;
		}
		public function execute() { $j = 'sf' === cbl_crm() ? cbl_sf_call( $this->e, $this->a, $this->p ) : cbl_civi_call( $this->e, $this->a, $this->p ); $r = new CBL_Civi_Result( array_values( (array) $j['values'] ) ); $r->n = array( 'row_count' ) === ( $this->p['select'] ?? null ) ? (int) ( $j['countMatched'] ?? $j['count'] ?? 0 ) : count( (array) $j['values'] ); return $r; }
	}
}
namespace Civi\Api4 {
	class Contact extends \CBL_Civi {} class Phone extends \CBL_Civi {} class Email extends \CBL_Civi {} class Contribution extends \CBL_Civi {} class Group extends \CBL_Civi {} class EntityTag extends \CBL_Civi {} class Tag extends \CBL_Civi {} class Note extends \CBL_Civi {} class Activity extends \CBL_Civi {} class Relationship extends \CBL_Civi {} class Address extends \CBL_Civi {} class Event extends \CBL_Civi {} class Participant extends \CBL_Civi {}
}
