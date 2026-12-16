<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Customers + timeline ka data layer. */
class GHS_CRM_Customers {

	const OWNERS  = array( 'Shafay', 'Khalil' );
	const SOURCES = array( 'buyer_hunter' => 'Buyer Hunter', 'quote_form' => 'Quote form', 'manual' => 'Manual' );

	public static function clean( $d ) {
		$o = array();
		foreach ( array( 'company', 'contact_name', 'phone', 'country', 'city', 'tags' ) as $k ) {
			$o[ $k ] = isset( $d[ $k ] ) ? sanitize_text_field( $d[ $k ] ) : '';
		}
		$o['email']   = isset( $d['email'] ) ? strtolower( sanitize_email( $d['email'] ) ) : '';
		$o['website'] = isset( $d['website'] ) ? esc_url_raw( $d['website'] ) : '';
		$o['owner']   = ( isset( $d['owner'] ) && in_array( $d['owner'], self::OWNERS, true ) ) ? $d['owner'] : 'Shafay';
		$o['source']  = ( isset( $d['source'] ) && isset( self::SOURCES[ $d['source'] ] ) ) ? $d['source'] : 'manual';
		return $o;
	}

	public static function get( $id ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . GHS_CRM_DB::table_customers() . ' WHERE id = %d', $id ) );
	}

	/** Duplicate check: pehle email, phir company ka naam. */
	public static function find_existing( $email, $company ) {
		global $wpdb;
		$t = GHS_CRM_DB::table_customers();
		if ( '' !== $email ) {
			$id = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$t} WHERE email = %s LIMIT 1", $email ) );
			if ( $id ) {
				return (int) $id;
			}
		}
		if ( '' === $email && '' !== $company ) {
			$id = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$t} WHERE email = '' AND LOWER(company) = %s LIMIT 1", strtolower( $company ) ) );
			if ( $id ) {
				return (int) $id;
			}
		}
		return 0;
	}

	/** Naya banata hai ya purane mein khali fields bharta hai. Return array( id, created ). */
	public static function upsert( $data, $source_ref = '' ) {
		global $wpdb;
		$d  = self::clean( $data );
		$id = self::find_existing( $d['email'], $d['company'] );
		$t  = GHS_CRM_DB::table_customers();
		$now = current_time( 'mysql' );
		if ( $id ) {
			$old = self::get( $id );
			$upd = array();
			foreach ( array( 'company', 'contact_name', 'phone', 'website', 'country', 'city' ) as $k ) {
				if ( '' === $old->$k && '' !== $d[ $k ] ) {
					$upd[ $k ] = $d[ $k ];
				}
			}
			if ( $upd ) {
				$upd['updated_at'] = $now;
				$wpdb->update( $t, $upd, array( 'id' => $id ) );
			}
			return array( $id, false );
		}
		if ( '' === $d['email'] && '' === $d['company'] ) {
			return array( 0, false );
		}
		$d['source_ref'] = sanitize_text_field( $source_ref );
		$d['status']     = 'active';
		$d['created_at'] = $now;
		$d['updated_at'] = $now;
		$wpdb->insert( $t, $d );
		$id = (int) $wpdb->insert_id;
		self::add_event( $id, 'created', 'Customer added (' . self::SOURCES[ $d['source'] ] . ')', '' );
		return array( $id, true );
	}

	public static function update( $id, $data ) {
		global $wpdb;
		$d = self::clean( $data );
		unset( $d['source'] );
		$d['updated_at'] = current_time( 'mysql' );
		$wpdb->update( GHS_CRM_DB::table_customers(), $d, array( 'id' => (int) $id ) );
	}

	/** Timeline mein entry. type: note, call, email_sent, reply, stage, created */
	public static function add_event( $customer_id, $type, $title, $body = '' ) {
		global $wpdb;
		$wpdb->insert( GHS_CRM_DB::table_timeline(), array(
			'customer_id' => (int) $customer_id,
			'type'        => sanitize_key( $type ),
			'title'       => sanitize_text_field( $title ),
			'body'        => sanitize_textarea_field( $body ),
			'created_at'  => current_time( 'mysql' ),
			'created_by'  => get_current_user_id(),
		) );
	}

	public static function timeline( $customer_id ) {
		global $wpdb;
		return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . GHS_CRM_DB::table_timeline() . ' WHERE customer_id = %d ORDER BY created_at DESC, id DESC', $customer_id ) );
	}
}
