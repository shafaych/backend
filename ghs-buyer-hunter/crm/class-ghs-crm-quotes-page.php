<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class GHS_CRM_Quotes_Page {

	private static function guard( $action ) {
		if ( ! current_user_can( GHS_CRM_Admin::CAP ) ) {
			wp_die( 'Not allowed.', 403 );
		}
		check_admin_referer( $action, 'ghs_crm_nonce' );
	}

	private static function go( $page, $args = array() ) {
		wp_safe_redirect( add_query_arg( array_merge( array( 'page' => $page ), $args ), admin_url( 'admin.php' ) ) );
		exit;
	}

	private static function date( $v ) {
		$v = sanitize_text_field( wp_unslash( $v ) );
		return preg_match( '/^\d{4}-\d{2}-\d{2}$/', $v ) ? $v : null;
	}

	public static function handle_save() {
		self::guard( 'ghs_crm_save_quote' );
		global $wpdb;
		$id   = isset( $_POST['quote_id'] ) ? absint( $_POST['quote_id'] ) : 0;
		$cust = isset( $_POST['customer_id'] ) ? absint( $_POST['customer_id'] ) : 0;
		if ( ! $cust || ! GHS_CRM_Customers::get( $cust ) ) {
			self::go( 'ghs-crm-quotes', array( 'msg' => 'need_customer' ) );
		}
		list( $items, $sum ) = GHS_CRM_Quotes::build_items( $_POST );
		$ship = isset( $_POST['shipping'] ) ? max( 0, round( (float) $_POST['shipping'], 2 ) ) : 0;
		$row  = array(
			'customer_id' => $cust,
			'items'       => wp_json_encode( $items ),
			'shipping'    => $ship,
			'total'       => round( $sum + $ship, 2 ),
			'valid_until' => isset( $_POST['valid_until'] ) ? self::date( $_POST['valid_until'] ) : null,
			'notes'       => isset( $_POST['notes'] ) ? sanitize_textarea_field( wp_unslash( $_POST['notes'] ) ) : '',
			'updated_at'  => current_time( 'mysql' ),
		);
		$t = GHS_CRM_DB::table_quotes();
		if ( $id && GHS_CRM_Quotes::get( $id ) ) {
			$wpdb->update( $t, $row, array( 'id' => $id ) );
		} else {
			$row['deal_id']    = GHS_CRM_Quotes::latest_open_deal( $cust );
			$row['status']     = 'draft';
			$row['created_at'] = current_time( 'mysql' );
			$wpdb->insert( $t, $row );
			$id = (int) $wpdb->insert_id;
			GHS_CRM_Customers::add_event( $cust, 'quote', 'Quote created: ' . GHS_CRM_Quotes::number( $id ), 'Total $' . number_format( $row['total'], 2 ) );
		}
		self::go( 'ghs-crm-quotes', array( 'edit' => $id, 'msg' => 'saved' ) );
	}

	public static function handle_action() {
		self::guard( 'ghs_crm_quote_action' );
		$id  = isset( $_POST['quote_id'] ) ? absint( $_POST['quote_id'] ) : 0;
		$act = isset( $_POST['do'] ) ? sanitize_key( $_POST['do'] ) : '';
		if ( 'sent' === $act ) {
			GHS_CRM_Quotes::mark_sent( $id );
		} elseif ( 'rejected' === $act ) {
			GHS_CRM_Quotes::mark_rejected( $id );
		} elseif ( 'accepted' === $act ) {
			$oid = GHS_CRM_Quotes::accept( $id );
			if ( $oid ) {
				self::go( 'ghs-crm-orders', array( 'edit' => $oid, 'msg' => 'order_created' ) );
			}
		}
		self::go( 'ghs-crm-quotes', array( 'edit' => $id, 'msg' => 'saved' ) );
	}

	public static function handle_pdf() {
		if ( ! current_user_can( GHS_CRM_Admin::CAP ) ) {
			wp_die( 'Not allowed.', 403 );
		}
		$id = isset( $_GET['quote_id'] ) ? absint( $_GET['quote_id'] ) : 0;
		check_admin_referer( 'ghs_crm_quote_pdf_' . $id );
		GHS_CRM_Quotes::output_pdf( $id );
	}

	public static function handle_logo() {
		self::guard( 'ghs_crm_save_logo' );
		update_option( 'ghs_crm_logo_url', isset( $_POST['logo_url'] ) ? esc_url_raw( wp_unslash( $_POST['logo_url'] ) ) : '' );
		self::go( 'ghs-crm-quotes', array( 'msg' => 'logo_saved' ) );
	}

	public static function handle_save_order() {
		self::guard( 'ghs_crm_save_order' );
		$id = isset( $_POST['order_id'] ) ? absint( $_POST['order_id'] ) : 0;
		$st = isset( $_POST['status'] ) && isset( GHS_CRM_Quotes::ORDER_STATUS[ $_POST['status'] ] ) ? $_POST['status'] : 'confirmed';
		$ps = isset( $_POST['payment_status'] ) && isset( GHS_CRM_Quotes::PAYMENT_STATUS[ $_POST['payment_status'] ] ) ? $_POST['payment_status'] : 'unpaid';
		GHS_CRM_Quotes::update_order( $id, array(
			'order_date'       => isset( $_POST['order_date'] ) ? self::date( $_POST['order_date'] ) : null,
			'production_start' => isset( $_POST['production_start'] ) ? self::date( $_POST['production_start'] ) : null,
			'delivery_date'    => isset( $_POST['delivery_date'] ) ? self::date( $_POST['delivery_date'] ) : null,
			'status'           => $st,
			'payment_status'   => $ps,
		) );
		self::go( 'ghs-crm-orders', array( 'edit' => $id, 'msg' => 'saved' ) );
	}

	private static function notice() {
		$m = isset( $_GET['msg'] ) ? sanitize_key( $_GET['msg'] ) : ''; // phpcs:ignore
		$t = array(
			'saved'         => 'Saved.',
			'need_customer' => 'Pehle customer chunna zaroori hai.',
			'logo_saved'    => 'Logo save ho gaya.',
			'order_created' => 'Quote Accepted ho gaya aur Order ban gaya. Neeche dates aur payment status bharein.',
		);
		if ( isset( $t[ $m ] ) ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( $t[ $m ] ) . '</p></div>';
		}
	}

	/* ---------- QUOTES ---------- */
	public static function render_quotes() {
		if ( ! current_user_can( GHS_CRM_Admin::CAP ) ) {
			wp_die( 'Not allowed.', 403 );
		}
		GHS_CRM_DB::maybe_install();
		echo '<div class="wrap"><h1>CRM &rsaquo; Quotes</h1>';
		self::notice();
		if ( isset( $_GET['new'] ) || isset( $_GET['edit'] ) ) { // phpcs:ignore
			self::quote_form( isset( $_GET['edit'] ) ? absint( $_GET['edit'] ) : 0 ); // phpcs:ignore
		} else {
			self::quote_list();
		}
		echo '</div>';
	}

	private static function quote_list() {
		global $wpdb;
		$rows = $wpdb->get_results( 'SELECT q.*, c.company, c.email FROM ' . GHS_CRM_DB::table_quotes() . ' q LEFT JOIN ' . GHS_CRM_DB::table_customers() . ' c ON c.id = q.customer_id ORDER BY q.id DESC LIMIT 200' );
		echo '<p><a class="button button-primary" href="' . esc_url( admin_url( 'admin.php?page=ghs-crm-quotes&new=1' ) ) . '">+ New quote</a></p>';
		echo '<table class="widefat striped"><thead><tr><th>Quote</th><th>Customer</th><th>Total (USD)</th><th>Valid until</th><th>Status</th></tr></thead><tbody>';
		if ( ! $rows ) {
			echo '<tr><td colspan="5">Abhi koi quote nahi.</td></tr>';
		}
		foreach ( $rows as $r ) {
			printf( '<tr><td><a href="%s"><strong>%s</strong></a></td><td>%s</td><td>$%s</td><td>%s</td><td>%s</td></tr>',
				esc_url( admin_url( 'admin.php?page=ghs-crm-quotes&edit=' . (int) $r->id ) ),
				esc_html( GHS_CRM_Quotes::number( $r->id ) ),
				esc_html( $r->company ?: $r->email ),
				esc_html( number_format( (float) $r->total, 2 ) ),
				esc_html( (string) $r->valid_until ),
				esc_html( GHS_CRM_Quotes::QUOTE_STATUS[ $r->status ] ?? $r->status )
			);
		}
		echo '</tbody></table>';
		?>
		<hr><h2>PDF logo</h2>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="ghs_crm_save_logo">
			<?php wp_nonce_field( 'ghs_crm_save_logo', 'ghs_crm_nonce' ); ?>
			<input type="url" class="large-text" name="logo_url" value="<?php echo esc_attr( get_option( 'ghs_crm_logo_url', '' ) ); ?>" placeholder="https://ghscustomgear.com/wp-content/uploads/.../logo.png">
			<p class="description">GHS logo pehle Media &gt; Add New se upload karein, phir uska "File URL" yahan paste karein. Khali ho to PDF par text "GHS Custom Gear" aayega.</p>
			<?php submit_button( 'Save logo', 'secondary' ); ?>
		</form>
		<?php
	}

	private static function quote_form( $id ) {
		global $wpdb;
		$qt = $id ? GHS_CRM_Quotes::get( $id ) : null;
		$custs = $wpdb->get_results( 'SELECT id, company, email FROM ' . GHS_CRM_DB::table_customers() . ' ORDER BY company ASC LIMIT 1000' );
		$pre   = isset( $_GET['customer'] ) ? absint( $_GET['customer'] ) : 0; // phpcs:ignore
		$items = $qt ? GHS_CRM_Quotes::items( $qt ) : array();
		if ( ! $items ) {
			$items = array( array( 'product' => '', 'desc' => '', 'qty' => '', 'price' => '' ) );
		}
		$locked = $qt && 'accepted' === $qt->status;
		echo '<p><a href="' . esc_url( admin_url( 'admin.php?page=ghs-crm-quotes' ) ) . '">&larr; All quotes</a></p>';
		echo '<h2>' . ( $qt ? esc_html( GHS_CRM_Quotes::number( $id ) . ' (' . ( GHS_CRM_Quotes::QUOTE_STATUS[ $qt->status ] ?? '' ) . ')' ) : 'New quote' ) . '</h2>';
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="ghs_crm_save_quote">
			<input type="hidden" name="quote_id" value="<?php echo (int) $id; ?>">
			<?php wp_nonce_field( 'ghs_crm_save_quote', 'ghs_crm_nonce' ); ?>
			<table class="form-table">
			<tr><th>Customer</th><td><select name="customer_id"><option value="">-- choose --</option>
			<?php foreach ( $custs as $c ) { printf( '<option value="%d"%s>%s</option>', (int) $c->id, selected( $qt ? (int) $qt->customer_id : $pre, (int) $c->id, false ), esc_html( ( $c->company ?: '(no company)' ) . ' - ' . $c->email ) ); } ?>
			</select><p class="description">Kis customer ko quote bhejna hai.</p></td></tr>
			<tr><th>Product rows</th><td>
				<table class="widefat" id="ghs-items"><thead><tr><th>Product</th><th>Description</th><th style="width:80px">Qty</th><th style="width:110px">Unit price USD</th><th></th></tr></thead><tbody>
				<?php foreach ( $items as $it ) : ?>
					<tr><td><input type="text" name="it_product[]" value="<?php echo esc_attr( $it['product'] ); ?>"></td>
					<td><input type="text" name="it_desc[]" class="large-text" value="<?php echo esc_attr( $it['desc'] ); ?>"></td>
					<td><input type="number" min="0" name="it_qty[]" value="<?php echo esc_attr( $it['qty'] ); ?>" style="width:75px"></td>
					<td><input type="number" min="0" step="0.01" name="it_price[]" value="<?php echo esc_attr( $it['price'] ); ?>" style="width:100px"></td>
					<td><a href="#" class="ghs-rm" style="color:#b32d2e">Remove</a></td></tr>
				<?php endforeach; ?>
				</tbody></table>
				<p><button type="button" class="button" id="ghs-add-row">+ Add row</button></p>
				<p class="description">Har product ki alag row. Total khud ban jata hai (qty x price + shipping).</p>
			</td></tr>
			<tr><th>Shipping (USD)</th><td><input type="number" min="0" step="0.01" name="shipping" value="<?php echo esc_attr( $qt ? $qt->shipping : 0 ); ?>"><p class="description">Shipping ka kharcha dollars mein. Nahi hai to 0.</p></td></tr>
			<tr><th>Valid until</th><td><input type="date" name="valid_until" value="<?php echo esc_attr( $qt ? (string) $qt->valid_until : '' ); ?>"><p class="description">Quote kis tareekh tak theek hai.</p></td></tr>
			<tr><th>Notes on PDF</th><td><textarea name="notes" rows="4" class="large-text"><?php echo esc_textarea( $qt ? $qt->notes : '' ); ?></textarea><p class="description">PDF ke neeche likhne wali baat (sample time, payment terms wagera). Sirf wohi likhein jo pakka ho.</p></td></tr>
			</table>
			<?php if ( $qt ) { printf( '<p><strong>Total: $%s</strong></p>', esc_html( number_format( (float) $qt->total, 2 ) ) ); } ?>
			<?php submit_button( 'Save quote' ); ?>
		</form>
		<script>
		(function(){
			var tb=document.querySelector('#ghs-items tbody');
			document.getElementById('ghs-add-row').addEventListener('click',function(){
				var r=tb.rows[0].cloneNode(true);r.querySelectorAll('input').forEach(function(i){i.value='';});tb.appendChild(r);
			});
			tb.addEventListener('click',function(e){
				if(!e.target.classList.contains('ghs-rm'))return;e.preventDefault();
				if(tb.rows.length>1){e.target.closest('tr').remove();}
				else{tb.rows[0].querySelectorAll('input').forEach(function(i){i.value='';});}
			});
		})();
		</script>
		<?php
		if ( $qt ) {
			$pdf = wp_nonce_url( admin_url( 'admin-post.php?action=ghs_crm_quote_pdf&quote_id=' . $id ), 'ghs_crm_quote_pdf_' . $id );
			echo '<p><a class="button" href="' . esc_url( $pdf ) . '">Download PDF</a></p>';
			if ( ! $locked && 'rejected' !== $qt->status ) {
				echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:inline">';
				echo '<input type="hidden" name="action" value="ghs_crm_quote_action"><input type="hidden" name="quote_id" value="' . (int) $id . '">';
				wp_nonce_field( 'ghs_crm_quote_action', 'ghs_crm_nonce' );
				if ( 'draft' === $qt->status ) {
					echo '<button class="button" name="do" value="sent">Mark as Sent</button> ';
				}
				echo '<button class="button button-primary" name="do" value="accepted" onclick="return confirm(\'Quote Accepted mark karke Order banayein?\')">Mark as Accepted (create Order)</button> ';
				echo '<button class="button" name="do" value="rejected">Mark as Rejected</button></form>';
				echo '<p class="description">Pehle PDF download karke customer ko email karein, phir "Mark as Sent" dabayein.</p>';
			}
		}
	}

	/* ---------- ORDERS ---------- */
	public static function render_orders() {
		if ( ! current_user_can( GHS_CRM_Admin::CAP ) ) {
			wp_die( 'Not allowed.', 403 );
		}
		GHS_CRM_DB::maybe_install();
		echo '<div class="wrap"><h1>CRM &rsaquo; Orders</h1>';
		self::notice();
		if ( isset( $_GET['edit'] ) ) { // phpcs:ignore
			self::order_form( absint( $_GET['edit'] ) ); // phpcs:ignore
		} else {
			global $wpdb;
			$rows = $wpdb->get_results( 'SELECT o.*, c.company, c.email FROM ' . GHS_CRM_DB::table_orders() . ' o LEFT JOIN ' . GHS_CRM_DB::table_customers() . ' c ON c.id = o.customer_id ORDER BY o.id DESC LIMIT 200' );
			echo '<table class="widefat striped"><thead><tr><th>Order</th><th>Customer</th><th>Total</th><th>Order date</th><th>Delivery</th><th>Status</th><th>Payment</th></tr></thead><tbody>';
			if ( ! $rows ) {
				echo '<tr><td colspan="7">Abhi koi order nahi. Quote ko Accepted mark karein to order ban jayega.</td></tr>';
			}
			foreach ( $rows as $r ) {
				printf( '<tr><td><a href="%s"><strong>#%d</strong></a></td><td>%s</td><td>$%s</td><td>%s</td><td>%s</td><td>%s</td><td>%s</td></tr>',
					esc_url( admin_url( 'admin.php?page=ghs-crm-orders&edit=' . (int) $r->id ) ), (int) $r->id,
					esc_html( $r->company ?: $r->email ), esc_html( number_format( (float) $r->total, 2 ) ),
					esc_html( (string) $r->order_date ), esc_html( (string) $r->delivery_date ),
					esc_html( GHS_CRM_Quotes::ORDER_STATUS[ $r->status ] ?? $r->status ), esc_html( GHS_CRM_Quotes::PAYMENT_STATUS[ $r->payment_status ] ?? $r->payment_status ) );
			}
			echo '</tbody></table>';
		}
		echo '</div>';
	}

	private static function order_form( $id ) {
		$o = GHS_CRM_Quotes::get_order( $id );
		if ( ! $o ) {
			echo '<p>Order nahi mila.</p>';
			return;
		}
		$c = GHS_CRM_Customers::get( $o->customer_id );
		echo '<p><a href="' . esc_url( admin_url( 'admin.php?page=ghs-crm-orders' ) ) . '">&larr; All orders</a></p>';
		echo '<h2>Order #' . (int) $id . ' &ndash; ' . esc_html( $c ? ( $c->company ?: $c->email ) : '' ) . ' &ndash; $' . esc_html( number_format( (float) $o->total, 2 ) ) . '</h2>';
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="ghs_crm_save_order">
			<input type="hidden" name="order_id" value="<?php echo (int) $id; ?>">
			<?php wp_nonce_field( 'ghs_crm_save_order', 'ghs_crm_nonce' ); ?>
			<table class="form-table">
			<tr><th>Order date</th><td><input type="date" name="order_date" value="<?php echo esc_attr( (string) $o->order_date ); ?>"><p class="description">Order kab confirm hua.</p></td></tr>
			<tr><th>Production start</th><td><input type="date" name="production_start" value="<?php echo esc_attr( (string) $o->production_start ); ?>"><p class="description">Production kab shuru hogi.</p></td></tr>
			<tr><th>Delivery date</th><td><input type="date" name="delivery_date" value="<?php echo esc_attr( (string) $o->delivery_date ); ?>"><p class="description">Customer ko kab pohnchna hai.</p></td></tr>
			<tr><th>Status</th><td><select name="status"><?php foreach ( GHS_CRM_Quotes::ORDER_STATUS as $k => $l ) { printf( '<option value="%s"%s>%s</option>', esc_attr( $k ), selected( $o->status, $k, false ), esc_html( $l ) ); } ?></select>
			<p class="description">"In production" ya "Delivered" chunne se Pipeline ka card bhi khud aage chala jata hai.</p></td></tr>
			<tr><th>Payment status</th><td><select name="payment_status"><?php foreach ( GHS_CRM_Quotes::PAYMENT_STATUS as $k => $l ) { printf( '<option value="%s"%s>%s</option>', esc_attr( $k ), selected( $o->payment_status, $k, false ), esc_html( $l ) ); } ?></select>
			<p class="description">Unpaid = paisa nahi aaya, Advance paid = advance aa gaya, Paid = poora.</p></td></tr>
			</table>
			<?php submit_button( 'Save order' ); ?>
		</form>
		<?php
	}
}
