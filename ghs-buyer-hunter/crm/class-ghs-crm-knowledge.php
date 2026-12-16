<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Knowledge Base: save/load + AI ke liye text banana. */
class GHS_CRM_Knowledge {

	/** key => array( label, help (Roman Urdu), type, internal ) */
	public static function fields() {
		return array(
			'about'       => array( 'About the company, factory and experience', 'Company, factory aur tajurba (26 saal) ke baare mein likhein.', 'textarea', false ),
			'products'    => array( 'Products we make (with a short description of each)', 'Har product ka naam aur 1-2 line ki detail, har product nayi line mein.', 'textarea', false ),
			'moq'         => array( 'MOQ (minimum order)', 'Minimum order kitna hai, jaise "10 pieces per design".', 'textarea', false ),
			'sample'      => array( 'Sample policy and sample time', 'Sample paid hai ya free, kitne din mein tayar hota hai.', 'textarea', false ),
			'bulk_time'   => array( 'Bulk production time', 'Bulk order kitne din mein tayar hota hai.', 'textarea', false ),
			'prices'      => array( 'Price ranges per product', 'Optional. AI ko sirf andar ki rehnumai ke liye hai, customer ko tab tak nahi bhejna jab tak aap ijazat na dein.', 'textarea', true ),
			'fabrics'     => array( 'Fabrics', 'Kaun sa kapra aap istemal karte hain.', 'textarea', false ),
			'printing'    => array( 'Printing methods', 'Sublimation, screen print, embroidery wagera.', 'textarea', false ),
			'shipping'    => array( 'Shipping methods', 'DHL, FedEx, sea freight wagera aur kitne din.', 'textarea', false ),
			'payment'     => array( 'Payment terms', 'Advance kitna, baqi kab, kaun se tareeqe (bank transfer wagera).', 'textarea', false ),
			'sizes'       => array( 'Sizes', 'Kaun si sizes milti hain (kids, adults, size chart).', 'textarea', false ),
			'customize'   => array( 'Customization options', 'Logo, naam, number, colour, label, packaging wagera.', 'textarea', false ),
			'do_not_say'  => array( 'Do-not-say list', 'Wo baatein jo AI ko kabhi promise nahi karni. Har baat nayi line mein.', 'textarea', false ),
		);
	}

	public static function get( $key, $default = '' ) {
		global $wpdb;
		$val = $wpdb->get_var( $wpdb->prepare( 'SELECT kb_value FROM ' . GHS_CRM_DB::table_kb() . ' WHERE kb_key = %s', $key ) );
		return null === $val ? $default : $val;
	}

	public static function set( $key, $value ) {
		global $wpdb;
		$wpdb->replace(
			GHS_CRM_DB::table_kb(),
			array(
				'kb_key'     => $key,
				'kb_value'   => $value,
				'updated_at' => current_time( 'mysql' ),
				'updated_by' => get_current_user_id(),
			),
			array( '%s', '%s', '%s', '%d' )
		);
	}

	/** @return array of array( 'q' => , 'a' => ) */
	public static function get_faq() {
		$list = json_decode( self::get( 'faq', '[]' ), true );
		return is_array( $list ) ? $list : array();
	}

	public static function save_from_post( $post ) {
		foreach ( self::fields() as $key => $def ) {
			$val = isset( $post[ 'kb_' . $key ] ) ? sanitize_textarea_field( wp_unslash( $post[ 'kb_' . $key ] ) ) : '';
			self::set( $key, $val );
		}
		$faq = array();
		$qs  = isset( $post['faq_q'] ) && is_array( $post['faq_q'] ) ? wp_unslash( $post['faq_q'] ) : array();
		$as  = isset( $post['faq_a'] ) && is_array( $post['faq_a'] ) ? wp_unslash( $post['faq_a'] ) : array();
		foreach ( $qs as $i => $q ) {
			$q = sanitize_text_field( $q );
			$a = isset( $as[ $i ] ) ? sanitize_textarea_field( $as[ $i ] ) : '';
			if ( '' !== $q && '' !== $a ) {
				$faq[] = array( 'q' => $q, 'a' => $a );
			}
		}
		self::set( 'faq', wp_json_encode( $faq ) );
		update_option( 'ghs_crm_allow_prices', ! empty( $post['allow_prices'] ) ? 1 : 0 );
	}

	/**
	 * Aage ke steps mein AI prompt mein yehi text jayega.
	 * Prices tab tak shamil nahi jab tak "allow prices" tick na ho.
	 */
	public static function build_ai_context() {
		$out = "COMPANY KNOWLEDGE BASE (use ONLY this information; never invent facts)\n";
		foreach ( self::fields() as $key => $def ) {
			$val = trim( self::get( $key ) );
			if ( '' === $val ) {
				continue;
			}
			if ( 'prices' === $key && ! get_option( 'ghs_crm_allow_prices' ) ) {
				continue;
			}
			$out .= "\n## " . $def[0] . "\n" . $val . "\n";
		}
		$faq = self::get_faq();
		if ( $faq ) {
			$out .= "\n## FAQ\n";
			foreach ( $faq as $row ) {
				$out .= 'Q: ' . $row['q'] . "\nA: " . $row['a'] . "\n";
			}
		}
		$out .= "\nRULES: If the answer is not in the knowledge base above, say the team will confirm and add the internal note \"Needs answer from team\". Never promise anything in the do-not-say list. Never share prices or discounts unless listed as allowed.\n";
		return $out;
	}
}
