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

	/** Starter text: sirf wohi jo aap ne bataya ya website par saaf likha hai. Check karke Save karein. */
	public static function defaults() {
		return array(
			'about'      => "GHS Custom Gear is a custom sportswear manufacturer based in Sialkot, Pakistan, with 26 years of manufacturing experience (G.H.S. Corporation, registered importer and exporter, member of Sialkot Chamber of Commerce & Industry). Cutting, stitching, printing and quality checks are done in-house. We have delivered over 10,000 orders to buyers in over 25 countries.",
			'products'   => "Custom team uniforms and jerseys: sublimated and cut-and-sew uniforms for clubs, schools, leagues and brands.
Custom tracksuits: team and brand tracksuits with your colours, logos and names.
Custom hoodies: print or embroidery, private label available.
Custom compression wear: compression shirts, shorts and leggings.
Custom T-shirts and polos: for teams, events and brands.
Training wear and warm-up jackets.
OEM and private-label manufacturing is available. Sports covered: soccer, basketball, American football, baseball, ice hockey, volleyball.",
			'moq'        => 'Minimum order quantity is 10 pieces per design.',
			'sample'     => "Samples are paid. A sample is ready in about 7 days. The customer approves a real sample before bulk production starts. Sample cost depends on the design, materials and customization, and is confirmed in the quote.",
			'bulk_time'  => 'Bulk orders are ready in 7 to 15 days, depending on quantity.',
			'prices'     => "Public 'from' prices shown on our website (final price depends on design, fabric and quantity):
Team uniforms and jerseys: from USD 12 per piece
Tracksuits: from USD 18 per piece
Hoodies: from USD 15 per piece
Compression wear: from USD 12 per piece
T-shirts and polos: from USD 10 per piece",
			'fabrics'    => 'Performance polyester and mesh constructions (for example breathable polyester for soccer, performance mesh for basketball). Exact fabric is discussed for each project.',
			'printing'   => 'Full-color sublimation printing, screen printing, embroidery and patches, cut-and-sew manufacturing.',
			'shipping'   => 'Worldwide door-to-door shipping by DHL or FedEx, with a tracking ID on dispatch. Shipping cost is shared in the quote. Import duties in the buyer's country are not included unless agreed in writing.',
			'payment'    => 'Bulk production: 30% advance to start, 70% when the order is ready to ship. Payment terms are confirmed in writing with the quote.',
			'sizes'      => '',
			'customize'  => 'Own designs, artwork or reference images; fabrics and colours; panel design; sublimation graphic placement; embroidery and patches; player names and numbers; team crests, sponsor artwork and private-label branding; woven labels, neck labels, hangtags and packaging; several products can be mixed in one order.',
			'do_not_say' => "Never promise a price, discount or free sample that is not in this knowledge base.
Never promise a delivery date that is not in this knowledge base.
Never promise guaranteed results or shipping duties.
Never share internal price ranges unless allowed.",
		);
	}

	public static function default_faq() {
		return array(
			array( 'q' => 'What information do you need for a quote?', 'a' => 'Product type, quantity, designs or reference images, fabric preferences, customization, size range and delivery destination. You can request a quote even without a final design.' ),
			array( 'q' => 'Can you make my own design?', 'a' => 'Yes. We manufacture custom sportswear from customer-provided designs, artwork and specifications.' ),
			array( 'q' => 'Can I get a sample before bulk?', 'a' => 'Yes. Samples are paid and ready in about 7 days. You approve a real sample before bulk production starts.' ),
			array( 'q' => 'How do you ship?', 'a' => 'Worldwide by DHL or FedEx, door to door, with a tracking ID on dispatch. Shipping cost is shared in the quote.' ),
		);
	}

	public static function get( $key, $default = '' ) {
		global $wpdb;
		$val = $wpdb->get_var( $wpdb->prepare( 'SELECT kb_value FROM ' . GHS_CRM_DB::table_kb() . ' WHERE kb_key = %s', $key ) );
		if ( null === $val ) {
			$defs = self::defaults();
			return '' !== $default ? $default : ( $defs[ $key ] ?? '' );
		}
		return $val;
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
		global $wpdb;
		$raw = $wpdb->get_var( $wpdb->prepare( 'SELECT kb_value FROM ' . GHS_CRM_DB::table_kb() . ' WHERE kb_key = %s', 'faq' ) );
		if ( null === $raw ) {
			return self::default_faq();
		}
		$list = json_decode( $raw, true );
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
