<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Website form capture + public API for other plugins (GHS Buyer Hunter).
 */
class GHS_CRM_Forms {

	public static function init() {
		// Contact Form 7
		add_action( 'wpcf7_mail_sent', array( __CLASS__, 'cf7' ) );
		// WPForms
		add_action( 'wpforms_process_complete', array( __CLASS__, 'wpforms' ), 10, 4 );
		// Elementor Pro forms
		add_action( 'elementor_pro/forms/new_record', array( __CLASS__, 'elementor' ), 10, 2 );
		// Fluent Forms (new and old hook names)
		add_action( 'fluentform/submission_inserted', array( __CLASS__, 'fluent' ), 10, 3 );
		add_action( 'fluentform_submission_inserted', array( __CLASS__, 'fluent' ), 10, 3 );
		// Built-in simple form: [ghs_contact_form]
		add_shortcode( 'ghs_contact_form', array( __CLASS__, 'shortcode' ) );
		add_action( 'admin_post_nopriv_ghs_crm_form', array( __CLASS__, 'handle_builtin' ) );
		add_action( 'admin_post_ghs_crm_form', array( __CLASS__, 'handle_builtin' ) );
		// For other plugins:  do_action( 'ghs_crm_add_lead', array( 'name'=>..., 'email'=>... ) );
		add_action( 'ghs_crm_add_lead', array( __CLASS__, 'add_lead' ) );
		add_filter( 'ghs_crm_add_lead', array( __CLASS__, 'add_lead' ) );
	}

	/** Public API. Returns the customer id. Also usable as: $id = apply_filters( 'ghs_crm_add_lead', $array ); */
	public static function add_lead( $a ) {
		$a = (array) $a;
		if ( empty( $a['source'] ) ) { $a['source'] = 'Buyer Hunter'; }
		$cid = GHS_CRM_Core::upsert_customer( $a );
		if ( $cid && ! empty( $a['message'] ) ) {
			// An actual message from the buyer: store it and let the AI handle it.
			GHS_CRM_Core::add_inbound( $cid, ! empty( $a['subject'] ) ? $a['subject'] : 'Website inquiry', $a['message'] );
			wp_schedule_single_event( time() + 5, 'ghs_crm_run_once' );
		}
		return $cid;
	}

	/** Turn any form's field list into a customer + message. */
	public static function ingest( $fields, $source ) {
		$f = array( 'name' => '', 'email' => '', 'company' => '', 'country' => '', 'phone' => '', 'message' => '', 'subject' => '' );
		$longest = '';
		foreach ( $fields as $label => $val ) {
			if ( is_array( $val ) ) { $val = implode( ', ', array_filter( array_map( 'strval', $val ) ) ); }
			$val = trim( (string) $val );
			$k   = strtolower( (string) $label );
			if ( $val === '' ) { continue; }
			if ( ! $f['email'] && ( strpos( $k, 'mail' ) !== false || is_email( $val ) ) ) { $f['email'] = $val; }
			elseif ( preg_match( '/company|organi|business|brand|club/', $k ) ) { $f['company'] = $val; }
			elseif ( strpos( $k, 'country' ) !== false ) { $f['country'] = $val; }
			elseif ( preg_match( '/phone|tel|whatsapp|mobile/', $k ) ) { $f['phone'] = $val; }
			elseif ( strpos( $k, 'subject' ) !== false ) { $f['subject'] = $val; }
			elseif ( ! $f['name'] && strpos( $k, 'name' ) !== false ) { $f['name'] = $val; }
			elseif ( preg_match( '/message|comment|inquiry|enquiry|detail|requirement|question/', $k ) ) { $f['message'] = $val; }
			if ( strlen( $val ) > strlen( $longest ) ) { $longest = $val; }
		}
		if ( ! $f['message'] ) { $f['message'] = $longest; }
		if ( ! is_email( $f['email'] ) ) { return 0; }
		$f['source']  = $source;
		$f['subject'] = $f['subject'] ?: 'Website inquiry';
		return self::add_lead( $f );
	}

	public static function cf7( $form ) {
		if ( ! class_exists( 'WPCF7_Submission' ) ) { return; }
		$s = WPCF7_Submission::get_instance();
		if ( $s ) { self::ingest( (array) $s->get_posted_data(), 'Website Form' ); }
	}

	public static function wpforms( $fields, $entry, $form_data, $entry_id ) {
		$out = array();
		foreach ( (array) $fields as $fl ) { $out[ isset( $fl['name'] ) ? $fl['name'] : 'field' ] = isset( $fl['value'] ) ? $fl['value'] : ''; }
		self::ingest( $out, 'Website Form' );
	}

	public static function elementor( $record, $handler ) {
		$out = array();
		foreach ( (array) $record->get( 'fields' ) as $id => $fl ) { $out[ ( $fl['title'] ?: $id ) . ' ' . $id ] = $fl['value']; }
		self::ingest( $out, 'Website Form' );
	}

	public static function fluent( $insert_id, $data = array(), $form = null ) {
		self::ingest( (array) $data, 'Website Form' );
	}

	/* ---------- built-in form ---------- */

	public static function shortcode() {
		$done = ! empty( $_GET['ghs_sent'] );
		ob_start();
		if ( $done ) { echo '<p><strong>Thank you! We received your message and will reply by email soon.</strong></p>'; }
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="ghs-crm-form">
			<input type="hidden" name="action" value="ghs_crm_form">
			<input type="hidden" name="ghs_t" value="<?php echo esc_attr( time() ); ?>">
			<p><label>Your name<br><input type="text" name="name" required></label></p>
			<p><label>Email<br><input type="email" name="email" required></label></p>
			<p><label>Company<br><input type="text" name="company"></label></p>
			<p><label>Country<br><input type="text" name="country"></label></p>
			<p><label>Your message (product, quantity, etc.)<br><textarea name="message" rows="5" required></textarea></label></p>
			<p style="position:absolute;left:-9999px" aria-hidden="true"><label>Leave empty<input type="text" name="website_url" tabindex="-1" autocomplete="off"></label></p>
			<p><button type="submit">Send inquiry</button></p>
		</form>
		<?php
		return ob_get_clean();
	}

	public static function handle_builtin() {
		$back = wp_get_referer() ?: home_url( '/' );
		$ip   = 'ghs_f_' . md5( isset( $_SERVER['REMOTE_ADDR'] ) ? $_SERVER['REMOTE_ADDR'] : '' );
		$hits = (int) get_transient( $ip );
		$fast = isset( $_POST['ghs_t'] ) && ( time() - (int) $_POST['ghs_t'] ) < 3;
		if ( empty( $_POST['website_url'] ) && ! $fast && $hits < 5 ) {
			set_transient( $ip, $hits + 1, HOUR_IN_SECONDS );
			self::ingest( array(
				'name'    => wp_unslash( $_POST['name'] ?? '' ),
				'email'   => wp_unslash( $_POST['email'] ?? '' ),
				'company' => wp_unslash( $_POST['company'] ?? '' ),
				'country' => wp_unslash( $_POST['country'] ?? '' ),
				'message' => wp_unslash( $_POST['message'] ?? '' ),
			), 'Website Form' );
		}
		wp_safe_redirect( add_query_arg( 'ghs_sent', '1', $back ) );
		exit;
	}
}
