<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Buyer Hunter aur Quote Leads se customers copy karta hai.
 * Purane tables sirf PADHE jate hain, kabhi badle nahi jate.
 */
class GHS_CRM_Sync {

	/** Column ke mumkin naam (pehla milne wala use hota hai). */
	const MAP = array(
		'email'        => array( 'email', 'buyer_email', 'contact_email', 'email_address', 'your_email' ),
		'company'      => array( 'company', 'company_name', 'business_name', 'organization', 'name_of_company' ),
		'contact_name' => array( 'contact_name', 'contact_person', 'full_name', 'person_name', 'name', 'your_name' ),
		'phone'        => array( 'phone', 'phone_number', 'whatsapp', 'mobile', 'tel' ),
		'website'      => array( 'website', 'url', 'site', 'domain' ),
		'country'      => array( 'country' ),
		'city'         => array( 'city', 'location' ),
	);

	/** Un tables ki list jin mein email jaisa column ho (dropdown ke liye). */
	public static function candidate_tables() {
		global $wpdb;
		$out = array();
		foreach ( (array) $wpdb->get_col( 'SHOW TABLES' ) as $table ) {
			if ( 0 !== strpos( $table, $wpdb->prefix ) || 0 === strpos( $table, $wpdb->prefix . 'ghs_crm_' ) ) {
				continue;
			}
			if ( self::detect_columns( $table )['email'] ) {
				$out[] = $table;
			}
		}
		return $out;
	}

	/** Pehle se guess: naam mein "buyer" ya "quote" ho to wo select. */
	public static function guess_table( $needle ) {
		foreach ( self::candidate_tables() as $t ) {
			if ( false !== stripos( $t, $needle ) && false === stripos( $t, 'email_log' ) && false === stripos( $t, 'repl' ) ) {
				return $t;
			}
		}
		return '';
	}

	public static function detect_columns( $table ) {
		global $wpdb;
		$cols = $wpdb->get_results( 'SHOW COLUMNS FROM `' . esc_sql( $table ) . '`', ARRAY_A );
		$names = array();
		$pk    = '';
		foreach ( (array) $cols as $c ) {
			$names[ strtolower( $c['Field'] ) ] = $c['Field'];
			if ( 'PRI' === $c['Key'] && '' === $pk ) {
				$pk = $c['Field'];
			}
		}
		$map = array( 'pk' => $pk );
		foreach ( self::MAP as $k => $cands ) {
			$map[ $k ] = '';
			foreach ( $cands as $cand ) {
				if ( isset( $names[ $cand ] ) ) {
					$map[ $k ] = $names[ $cand ];
					break;
				}
			}
		}
		return $map;
	}

	/** Ek source (buyers ya quotes) sync karo. Return array( new, existing ). */
	public static function sync_source( $option_key, $source ) {
		global $wpdb;
		$table = get_option( $option_key, '' );
		if ( '' === $table || ! in_array( $table, self::candidate_tables(), true ) ) {
			return array( 0, 0 );
		}
		$m = self::detect_columns( $table );
		if ( '' === $m['pk'] ) {
			return array( 0, 0 );
		}
		$last = (int) get_option( 'ghs_crm_last_' . $source, 0 );
		$new  = 0;
		$old  = 0;
		for ( $loop = 0; $loop < 20; $loop++ ) { // max 20 x 200 = 4000 rows ek baar mein.
			$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM `' . esc_sql( $table ) . '` WHERE `' . esc_sql( $m['pk'] ) . '` > %d ORDER BY `' . esc_sql( $m['pk'] ) . '` ASC LIMIT 200', $last ), ARRAY_A );
			if ( ! $rows ) {
				break;
			}
			foreach ( $rows as $r ) {
				$data = array( 'source' => $source );
				foreach ( self::MAP as $k => $unused ) {
					$data[ $k ] = ( $m[ $k ] && isset( $r[ $m[ $k ] ] ) ) ? (string) $r[ $m[ $k ] ] : '';
				}
				list( $id, $created ) = GHS_CRM_Customers::upsert( $data, $table . ':' . $r[ $m['pk'] ] );
				if ( $id && 'quote_form' === $source ) {
					GHS_CRM_Customers::add_event( $id, 'note', 'New quote request from website form', '' );
				}
				$created ? $new++ : $old++;
				$last = (int) $r[ $m['pk'] ];
			}
			update_option( 'ghs_crm_last_' . $source, $last, false );
		}
		return array( $new, $old );
	}

	public static function run() {
		$a = self::sync_source( 'ghs_crm_buyers_table', 'buyer_hunter' );
		$b = self::sync_source( 'ghs_crm_quotes_table', 'quote_form' );
		return array( 'buyers' => $a, 'quotes' => $b );
	}
}
