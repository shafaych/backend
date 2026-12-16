<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class GHS_CRM_Inbox_Page {

	private static function guard( $action ) {
		if ( ! current_user_can( GHS_CRM_Admin::CAP ) ) {
			wp_die( 'Not allowed.', 403 );
		}
		check_admin_referer( $action, 'ghs_crm_nonce' );
	}

	private static function go( $args = array() ) {
		wp_safe_redirect( add_query_arg( array_merge( array( 'page' => 'ghs-crm-inbox' ), $args ), admin_url( 'admin.php' ) ) );
		exit;
	}

	public static function handle_settings() {
		self::guard( 'ghs_crm_inbox_settings' );
		$t = isset( $_POST['replies_table'] ) ? sanitize_text_field( wp_unslash( $_POST['replies_table'] ) ) : '';
		update_option( 'ghs_crm_replies_table', in_array( $t, GHS_CRM_Inbox::candidate_tables(), true ) ? $t : '' );
		$k = isset( $_POST['openai_option'] ) ? sanitize_text_field( wp_unslash( $_POST['openai_option'] ) ) : '';
		update_option( 'ghs_crm_openai_option', in_array( $k, GHS_CRM_Inbox::key_candidates(), true ) ? $k : '' );
		$mdl = isset( $_POST['model'] ) ? preg_replace( '/[^a-zA-Z0-9._\-]/', '', wp_unslash( $_POST['model'] ) ) : '';
		update_option( 'ghs_crm_openai_model', $mdl ?: 'gpt-4o-mini' );
		if ( isset( $_POST['reset'] ) ) {
			delete_option( 'ghs_crm_last_reply' );
		}
		self::go( array( 'msg' => 'settings_saved' ) );
	}

	public static function handle_action() {
		self::guard( 'ghs_crm_inbox_action' );
		global $wpdb;
		$do  = isset( $_POST['do'] ) ? sanitize_key( $_POST['do'] ) : '';
		$mid = isset( $_POST['message_id'] ) ? absint( $_POST['message_id'] ) : 0;
		$did = isset( $_POST['draft_id'] ) ? absint( $_POST['draft_id'] ) : 0;
		$mt  = GHS_CRM_DB::table_messages();
		if ( 'check' === $do ) {
			$n = GHS_CRM_Inbox::run();
			self::go( array( 'msg' => 'checked', 'n' => $n ) );
		}
		if ( 'send' === $do ) {
			$err = GHS_CRM_Inbox::send( $did, isset( $_POST['subject'] ) ? wp_unslash( $_POST['subject'] ) : '', isset( $_POST['body'] ) ? wp_unslash( $_POST['body'] ) : '' );
			self::go( $err ? array( 'view' => $mid, 'msg' => 'send_failed', 'e' => rawurlencode( $err ) ) : array( 'msg' => 'sent' ) );
		}
		if ( 'save' === $do && $did ) {
			$wpdb->update( GHS_CRM_DB::table_drafts(), array(
				'subject' => sanitize_text_field( wp_unslash( $_POST['subject'] ?? '' ) ),
				'body'    => sanitize_textarea_field( wp_unslash( $_POST['body'] ?? '' ) ),
			), array( 'id' => $did, 'status' => 'draft' ) );
			self::go( array( 'view' => $mid, 'msg' => 'saved' ) );
		}
		if ( 'discard' === $do && $did ) {
			$wpdb->update( GHS_CRM_DB::table_drafts(), array( 'status' => 'discarded' ), array( 'id' => $did ) );
			$wpdb->update( $mt, array( 'ai_state' => 'skipped' ), array( 'id' => $mid ) );
			self::go( array( 'view' => $mid, 'msg' => 'saved' ) );
		}
		if ( 'regen' === $do && $mid ) {
			$wpdb->update( GHS_CRM_DB::table_drafts(), array( 'status' => 'discarded' ), array( 'message_id' => $mid, 'status' => 'draft' ) );
			$wpdb->update( $mt, array( 'ai_state' => 'pending', 'ai_error' => '' ), array( 'id' => $mid ) );
			GHS_CRM_Inbox::generate( $mid );
			self::go( array( 'view' => $mid, 'msg' => 'saved' ) );
		}
		if ( 'handled' === $do && $mid ) {
			$wpdb->update( $mt, array( 'status' => 'handled' ), array( 'id' => $mid ) );
			self::go( array( 'msg' => 'saved' ) );
		}
		if ( 'stage' === $do && $mid ) {
			$m = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$mt} WHERE id = %d", $mid ) );
			if ( $m && $m->suggested_stage ) {
				$deal = GHS_CRM_Quotes::latest_open_deal( $m->customer_id );
				if ( $deal ) {
					GHS_CRM_Pipeline::move( $deal, $m->suggested_stage );
				}
			}
			self::go( array( 'view' => $mid, 'msg' => 'saved' ) );
		}
		self::go();
	}

	public static function render() {
		if ( ! current_user_can( GHS_CRM_Admin::CAP ) ) {
			wp_die( 'Not allowed.', 403 );
		}
		GHS_CRM_DB::maybe_install();
		echo '<div class="wrap"><h1>CRM &rsaquo; Inbox</h1>';
		$m = isset( $_GET['msg'] ) ? sanitize_key( $_GET['msg'] ) : ''; // phpcs:ignore
		if ( 'sent' === $m ) {
			echo '<div class="notice notice-success is-dismissible"><p>Email send ho gayi aur timeline mein likh di gayi.</p></div>';
		} elseif ( 'checked' === $m ) {
			printf( '<div class="notice notice-success is-dismissible"><p>Check mukammal. Naye replies: %d.</p></div>', absint( $_GET['n'] ?? 0 ) ); // phpcs:ignore
		} elseif ( 'send_failed' === $m ) {
			echo '<div class="notice notice-error"><p>' . esc_html( rawurldecode( sanitize_text_field( wp_unslash( $_GET['e'] ?? '' ) ) ) ) . '</p></div>'; // phpcs:ignore
		} elseif ( in_array( $m, array( 'saved', 'settings_saved' ), true ) ) {
			echo '<div class="notice notice-success is-dismissible"><p>Saved.</p></div>';
		}
		if ( isset( $_GET['view'] ) ) { // phpcs:ignore
			self::view( absint( $_GET['view'] ) ); // phpcs:ignore
		} else {
			self::lister();
			self::settings();
		}
		echo '</div>';
	}

	private static function badge( $intent ) {
		return $intent ? '<span style="background:#e0e7ff;padding:2px 8px;border-radius:10px;font-size:11px">' . esc_html( str_replace( '_', ' ', $intent ) ) . '</span>' : '';
	}

	private static function lister() {
		global $wpdb;
		$rows = $wpdb->get_results( 'SELECT m.*, c.company, c.email FROM ' . GHS_CRM_DB::table_messages() . ' m LEFT JOIN ' . GHS_CRM_DB::table_customers() . " c ON c.id = m.customer_id WHERE m.direction = 'in' ORDER BY (m.status = 'new') DESC, m.created_at DESC LIMIT 100" );
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin:10px 0">
			<input type="hidden" name="action" value="ghs_crm_inbox_action"><input type="hidden" name="do" value="check">
			<?php wp_nonce_field( 'ghs_crm_inbox_action', 'ghs_crm_nonce' ); ?>
			<button class="button button-primary">Check replies now</button>
			<span class="description">Har 15 minute mein bhi khud check hota hai. AI draft sirf tayar hota hai, kabhi khud send nahi hota.</span>
		</form>
		<table class="widefat striped"><thead><tr><th>Received</th><th>From</th><th>Subject</th><th>Intent</th><th>Draft</th><th>Status</th></tr></thead><tbody>
		<?php if ( ! $rows ) : ?><tr><td colspan="6">Abhi koi reply nahi. Neeche Settings mein replies table chunein.</td></tr><?php endif; ?>
		<?php foreach ( $rows as $r ) :
			$draft = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . GHS_CRM_DB::table_drafts() . " WHERE message_id = %d AND status = 'draft'", $r->id ) ); ?>
			<tr<?php echo 'new' === $r->status ? ' style="font-weight:600"' : ''; ?>>
				<td><?php echo esc_html( $r->created_at ); ?></td>
				<td><?php echo esc_html( $r->company ?: $r->email ); ?></td>
				<td><a href="<?php echo esc_url( admin_url( 'admin.php?page=ghs-crm-inbox&view=' . (int) $r->id ) ); ?>"><?php echo esc_html( $r->subject ?: '(no subject)' ); ?></a></td>
				<td><?php echo wp_kses_post( self::badge( $r->intent ) ); ?></td>
				<td><?php echo $draft ? 'Waiting for approval' : ( 'error' === $r->ai_state ? '<span style="color:#b32d2e">AI error</span>' : esc_html( $r->ai_state ) ); ?></td>
				<td><?php echo esc_html( $r->status ); ?></td>
			</tr>
		<?php endforeach; ?>
		</tbody></table>
		<?php
	}

	private static function view( $mid ) {
		global $wpdb;
		$m = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . GHS_CRM_DB::table_messages() . ' WHERE id = %d', $mid ) );
		if ( ! $m ) {
			echo '<p>Message nahi mila.</p>';
			return;
		}
		$c = GHS_CRM_Customers::get( $m->customer_id );
		$d = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . GHS_CRM_DB::table_drafts() . " WHERE message_id = %d AND status = 'draft' ORDER BY id DESC LIMIT 1", $mid ) );
		echo '<p><a href="' . esc_url( admin_url( 'admin.php?page=ghs-crm-inbox' ) ) . '">&larr; Inbox</a> &nbsp; <a href="' . esc_url( admin_url( 'admin.php?page=ghs-crm-customers&view=' . (int) $m->customer_id ) ) . '">Open customer timeline</a></p>';
		echo '<h2>' . esc_html( $m->subject ?: '(no subject)' ) . ' ' . wp_kses_post( self::badge( $m->intent ) ) . '</h2>';
		echo '<p><strong>From:</strong> ' . esc_html( $c ? ( $c->company . ' <' . $c->email . '>' ) : '' ) . ' &nbsp; <strong>Status:</strong> ' . esc_html( $c ? $c->status : '' ) . '</p>';
		echo '<div style="background:#fff;border:1px solid #dcdcde;padding:12px;white-space:pre-wrap;max-width:800px">' . esc_html( $m->body ) . '</div>';
		if ( $m->suggested_stage ) {
			echo '<p>Suggested next stage: <strong>' . esc_html( GHS_CRM_Pipeline::STAGES[ $m->suggested_stage ] ) . '</strong> ';
			self::mini_form( $mid, 0, 'stage', 'Apply to latest open deal' );
			echo '</p>';
		}
		if ( 'error' === $m->ai_state ) {
			echo '<div class="notice notice-error inline"><p>AI draft nahi bana: ' . esc_html( $m->ai_error ) . '</p></div>';
		}
		if ( in_array( $m->intent, array( 'unsubscribe', 'not_interested' ), true ) ) {
			echo '<div class="notice notice-warning inline"><p>Customer ne mana kiya hai. Koi draft nahi bana, customer band (Unsubscribed/Lost) mark ho gaya.</p></div>';
		}
		if ( $d ) {
			if ( '' !== $d->internal_note ) {
				echo '<div class="notice notice-warning inline"><p><strong>Internal note:</strong> ' . esc_html( $d->internal_note ) . '</p></div>';
			}
			$warn = GHS_CRM_Inbox::price_warning( $d->body );
			if ( $warn ) {
				echo '<div class="notice notice-error inline"><p><strong>Khabardar:</strong> draft mein price/discount ka zikr lagta hai. Knowledge base mein prices allowed nahi hain. Bhejne se pehle check karein.</p></div>';
			}
			?>
			<h3>AI draft (edit karein, phir Send)</h3>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="max-width:800px">
				<input type="hidden" name="action" value="ghs_crm_inbox_action">
				<input type="hidden" name="message_id" value="<?php echo (int) $mid; ?>">
				<input type="hidden" name="draft_id" value="<?php echo (int) $d->id; ?>">
				<?php wp_nonce_field( 'ghs_crm_inbox_action', 'ghs_crm_nonce' ); ?>
				<input type="text" name="subject" class="large-text" value="<?php echo esc_attr( $d->subject ); ?>">
				<textarea name="body" rows="14" class="large-text" style="margin-top:6px"><?php echo esc_textarea( $d->body ); ?></textarea>
				<p>
					<button class="button button-primary" name="do" value="send" onclick="return confirm('Yeh email abhi <?php echo esc_js( $c ? $c->email : '' ); ?> ko send hogi. Theek hai?<?php echo $warn ? ' (Price/discount ka warning hai!)' : ''; ?>')">Send</button>
					<button class="button" name="do" value="save">Save edits</button>
					<button class="button" name="do" value="regen">Regenerate</button>
					<button class="button" name="do" value="discard">Discard</button>
				</p>
				<p class="description">From: info@ghscustomgear.com (WP Mail SMTP se). Subject mein "Re:" khud rehta hai.</p>
			</form>
			<?php
		} elseif ( ! in_array( $m->intent, array( 'unsubscribe', 'not_interested' ), true ) ) {
			self::mini_form( $mid, 0, 'regen', 'Create AI draft' );
		}
		echo '<p>';
		self::mini_form( $mid, 0, 'handled', 'Mark as handled (no reply)' );
		echo '</p>';
	}

	private static function mini_form( $mid, $did, $do, $label ) {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:inline">';
		echo '<input type="hidden" name="action" value="ghs_crm_inbox_action"><input type="hidden" name="message_id" value="' . (int) $mid . '"><input type="hidden" name="draft_id" value="' . (int) $did . '"><input type="hidden" name="do" value="' . esc_attr( $do ) . '">';
		wp_nonce_field( 'ghs_crm_inbox_action', 'ghs_crm_nonce' );
		echo '<button class="button">' . esc_html( $label ) . '</button></form>';
	}

	private static function settings() {
		$tables = GHS_CRM_Inbox::candidate_tables();
		$cur    = get_option( 'ghs_crm_replies_table', '' ) ?: GHS_CRM_Inbox::guess_table();
		$keys   = GHS_CRM_Inbox::key_candidates();
		$kcur   = get_option( 'ghs_crm_openai_option', '' ) ?: ( $keys ? $keys[0] : '' );
		?>
		<hr><h2>Settings</h2>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="ghs_crm_inbox_settings">
			<?php wp_nonce_field( 'ghs_crm_inbox_settings', 'ghs_crm_nonce' ); ?>
			<table class="form-table">
			<tr><th>Buyer Hunter replies table</th><td><select name="replies_table"><option value="">Not set</option>
			<?php foreach ( $tables as $t ) { printf( '<option value="%s"%s>%s</option>', esc_attr( $t ), selected( $cur, $t, false ), esc_html( $t ) ); } ?></select>
			<p class="description">Wo table jahan Buyer Hunter ke "Replies" save hote hain. Sirf padha jata hai.</p></td></tr>
			<tr><th>OpenAI key location</th><td><select name="openai_option"><option value="">Not found</option>
			<?php foreach ( $keys as $k ) { printf( '<option value="%s"%s>%s</option>', esc_attr( $k ), selected( $kcur, $k, false ), esc_html( $k ) ); } ?></select>
			<p class="description">Buyer Hunter Settings wali OpenAI key ki jagah. Key screen par kabhi nahi dikhai jati.</p></td></tr>
			<tr><th>AI model</th><td><input type="text" name="model" value="<?php echo esc_attr( get_option( 'ghs_crm_openai_model', 'gpt-4o-mini' ) ); ?>"><p class="description">Default gpt-4o-mini. Bina zaroorat na badlein.</p></td></tr>
			</table>
			<label><input type="checkbox" name="reset" value="1"> Purane replies dobara shuru se import karein (duplicates nahi bante)</label>
			<?php submit_button( 'Save settings', 'secondary' ); ?>
		</form>
		<?php
	}
}
