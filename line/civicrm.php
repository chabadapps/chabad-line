<?php
/**
 * Chabad Line: CiviCRM on any website, over its own API (APIv4). Setup asks for the address and an API key.
 * The rest of the code says \Civi\Api4\Phone::get()->addWhere()->execute(), the same as inside CiviCRM; these classes send it over https.
 */
namespace {
	if ( ! defined( 'ABSPATH' ) ) exit;
	function cbm_civi() { return cbl_o( 'civi_url' ) && cbl_o( 'civi_key' ) && ! get_transient( 'cbl_civi_down' ); }
	/** The contact of the API key, noted as the one who added a call. */
	function cbl_civi_me() { static $i = null; if ( null === $i ) { $x = \Civi\Api4\Contact::get( false )->addSelect( 'id' )->addWhere( 'id', '=', 'user_contact_id' )->execute()->first(); $i = (int) ( $x['id'] ?? 0 ); } return $i; }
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
		public function execute() { $j = cbl_civi_call( $this->e, $this->a, $this->p ); $r = new CBL_Civi_Result( array_values( (array) $j['values'] ) ); $r->n = array( 'row_count' ) === ( $this->p['select'] ?? null ) ? (int) ( $j['countMatched'] ?? $j['count'] ?? 0 ) : count( (array) $j['values'] ); return $r; }
	}
}
namespace Civi\Api4 {
	class Contact extends \CBL_Civi {} class Phone extends \CBL_Civi {} class Email extends \CBL_Civi {} class Contribution extends \CBL_Civi {} class Group extends \CBL_Civi {} class EntityTag extends \CBL_Civi {} class Tag extends \CBL_Civi {} class Note extends \CBL_Civi {} class Activity extends \CBL_Civi {} class Relationship extends \CBL_Civi {}
}
