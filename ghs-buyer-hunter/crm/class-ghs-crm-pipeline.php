<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class GHS_CRM_Pipeline {

	const STAGES = array(
		'new_inquiry'      => 'New inquiry',
		'talking'          => 'Talking',
		'sample_requested' => 'Sample requested',
		'sample_sent'      => 'Sample sent',
		'quote_sent'       => 'Quote sent',
		'order_confirmed'  => 'Order confirmed',
		'in_production'    => 'In production',
		'delivered'        => 'Delivered',
		'lost'             => 'Lost',
	);

	/** Stage badalna + customer timeline mein entry. Aage ke steps bhi yehi use karenge. */
	public static function move( $deal_id, $stage ) {
		global $wpdb;
		if ( ! isset( self::STAGES[ $stage ] ) ) {
			return false;
		}
		$t    = GHS_CRM_DB::table_deals();
		$deal = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE id = %d", $deal_id ) );
		if ( ! $deal || $deal->stage === $stage ) {
			return false;
		}
		$wpdb->update( $t, array( 'stage' => $stage, 'updated_at' => current_time( 'mysql' ) ), array( 'id' => (int) $deal_id ) );
		GHS_CRM_Customers::add_event(
			$deal->customer_id,
			'stage',
			'Stage changed: ' . self::STAGES[ $deal->stage ] . ' → ' . self::STAGES[ $stage ],
			'Deal: ' . $deal->products
		);
		return true;
	}

	public static function ajax_move() {
		if ( ! current_user_can( GHS_CRM_Admin::CAP ) ) {
			wp_send_json_error( 'Not allowed', 403 );
		}
		check_ajax_referer( 'ghs_crm_move_deal', 'nonce' );
		$id    = isset( $_POST['deal_id'] ) ? absint( $_POST['deal_id'] ) : 0;
		$stage = isset( $_POST['stage'] ) ? sanitize_key( $_POST['stage'] ) : '';
		self::move( $id, $stage ) ? wp_send_json_success() : wp_send_json_error( 'No change' );
	}

	public static function handle_save() {
		if ( ! current_user_can( GHS_CRM_Admin::CAP ) ) {
			wp_die( 'Not allowed.', 403 );
		}
		check_admin_referer( 'ghs_crm_save_deal', 'ghs_crm_nonce' );
		global $wpdb;
		$id    = isset( $_POST['deal_id'] ) ? absint( $_POST['deal_id'] ) : 0;
		$cust  = isset( $_POST['customer_id'] ) ? absint( $_POST['customer_id'] ) : 0;
		$close = isset( $_POST['expected_close'] ) ? sanitize_text_field( wp_unslash( $_POST['expected_close'] ) ) : '';
		$owner = isset( $_POST['owner'] ) && in_array( $_POST['owner'], GHS_CRM_Customers::OWNERS, true ) ? $_POST['owner'] : 'Shafay';
		$stage = isset( $_POST['stage'] ) ? sanitize_key( $_POST['stage'] ) : 'new_inquiry';
		$row   = array(
			'customer_id'    => $cust,
			'products'       => isset( $_POST['products'] ) ? sanitize_text_field( wp_unslash( $_POST['products'] ) ) : '',
			'quantity'       => isset( $_POST['quantity'] ) ? absint( $_POST['quantity'] ) : 0,
			'value_usd'      => isset( $_POST['value_usd'] ) ? max( 0, (float) $_POST['value_usd'] ) : 0,
			'expected_close' => preg_match( '/^\d{4}-\d{2}-\d{2}$/', $close ) ? $close : null,
			'owner'          => $owner,
			'updated_at'     => current_time( 'mysql' ),
		);
		if ( ! $cust || ! GHS_CRM_Customers::get( $cust ) ) {
			wp_safe_redirect( add_query_arg( array( 'page' => 'ghs-crm-pipeline', 'msg' => 'need_customer' ), admin_url( 'admin.php' ) ) );
			exit;
		}
		$t = GHS_CRM_DB::table_deals();
		if ( $id ) {
			$wpdb->update( $t, $row, array( 'id' => $id ) );
			if ( isset( self::STAGES[ $stage ] ) ) {
				self::move( $id, $stage );
			}
		} else {
			$row['stage']      = isset( self::STAGES[ $stage ] ) ? $stage : 'new_inquiry';
			$row['created_at'] = current_time( 'mysql' );
			$wpdb->insert( $t, $row );
			GHS_CRM_Customers::add_event( $cust, 'stage', 'Deal created: ' . self::STAGES[ $row['stage'] ], $row['products'] );
		}
		wp_safe_redirect( add_query_arg( array( 'page' => 'ghs-crm-pipeline', 'msg' => 'saved' ), admin_url( 'admin.php' ) ) );
		exit;
	}

	public static function render() {
		if ( ! current_user_can( GHS_CRM_Admin::CAP ) ) {
			wp_die( 'Not allowed.', 403 );
		}
		GHS_CRM_DB::maybe_install();
		echo '<div class="wrap"><h1>CRM &rsaquo; Pipeline</h1>';
		$m = isset( $_GET['msg'] ) ? sanitize_key( $_GET['msg'] ) : ''; // phpcs:ignore
		if ( 'saved' === $m ) {
			echo '<div class="notice notice-success is-dismissible"><p>Deal save ho gayi.</p></div>';
		} elseif ( 'need_customer' === $m ) {
			echo '<div class="notice notice-error"><p>Pehle customer chunna zaroori hai.</p></div>';
		}
		if ( isset( $_GET['new'] ) || isset( $_GET['edit'] ) ) { // phpcs:ignore
			self::form( isset( $_GET['edit'] ) ? absint( $_GET['edit'] ) : 0 ); // phpcs:ignore
		} else {
			self::board();
		}
		echo '</div>';
	}

	private static function board() {
		global $wpdb;
		$d    = GHS_CRM_DB::table_deals();
		$c    = GHS_CRM_DB::table_customers();
		$rows = $wpdb->get_results( "SELECT d.*, c.company, c.email FROM {$d} d LEFT JOIN {$c} c ON c.id = d.customer_id ORDER BY d.updated_at DESC" );
		$by   = array();
		foreach ( $rows as $r ) {
			$by[ $r->stage ][] = $r;
		}
		$open = 0;
		foreach ( $rows as $r ) {
			if ( ! in_array( $r->stage, array( 'delivered', 'lost' ), true ) ) {
				$open += (float) $r->value_usd;
			}
		}
		?>
		<p><a class="button button-primary" href="<?php echo esc_url( admin_url( 'admin.php?page=ghs-crm-pipeline&new=1' ) ); ?>">+ Add deal</a>
		&nbsp; Open deals total: <strong>$<?php echo esc_html( number_format( $open, 2 ) ); ?></strong></p>
		<p class="description">Card ko pakad kar dusre column mein chhodein, stage badal jayegi aur customer ki timeline mein likh jayegi. Edit ke liye card ke naam par click karein.</p>
		<style>
		.ghs-board{display:flex;gap:10px;overflow-x:auto;padding-bottom:12px;align-items:flex-start}
		.ghs-col{min-width:210px;width:210px;background:#f0f0f1;border-radius:6px;padding:8px;flex:0 0 auto}
		.ghs-col h3{margin:0 0 8px;font-size:13px;display:flex;justify-content:space-between}
		.ghs-drop{min-height:60px}
		.ghs-col.over{background:#dbeafe}
		.ghs-card{background:#fff;border:1px solid #dcdcde;border-radius:4px;padding:8px;margin-bottom:8px;cursor:grab;font-size:12px}
		.ghs-card strong a{text-decoration:none}
		</style>
		<div class="ghs-board">
		<?php foreach ( self::STAGES as $key => $label ) : $list = $by[ $key ] ?? array(); ?>
			<div class="ghs-col" data-stage="<?php echo esc_attr( $key ); ?>">
				<h3><span><?php echo esc_html( $label ); ?></span><span><?php echo count( $list ); ?></span></h3>
				<div class="ghs-drop">
				<?php foreach ( $list as $r ) : ?>
					<div class="ghs-card" draggable="true" data-id="<?php echo (int) $r->id; ?>">
						<strong><a href="<?php echo esc_url( admin_url( 'admin.php?page=ghs-crm-pipeline&edit=' . (int) $r->id ) ); ?>"><?php echo esc_html( $r->company ?: $r->email ); ?></a></strong><br>
						<?php echo esc_html( $r->products ); ?><br>
						Qty: <?php echo (int) $r->quantity; ?> &middot; $<?php echo esc_html( number_format( (float) $r->value_usd, 2 ) ); ?><br>
						<?php echo $r->expected_close ? 'Close: ' . esc_html( $r->expected_close ) . '<br>' : ''; ?>
						<em><?php echo esc_html( $r->owner ); ?></em>
					</div>
				<?php endforeach; ?>
				</div>
			</div>
		<?php endforeach; ?>
		</div>
		<script>
		(function(){
			var nonce=<?php echo wp_json_encode( wp_create_nonce( 'ghs_crm_move_deal' ) ); ?>,drag=null;
			document.querySelectorAll('.ghs-card').forEach(function(c){
				c.addEventListener('dragstart',function(){drag=c;});
			});
			document.querySelectorAll('.ghs-col').forEach(function(col){
				col.addEventListener('dragover',function(e){e.preventDefault();col.classList.add('over');});
				col.addEventListener('dragleave',function(){col.classList.remove('over');});
				col.addEventListener('drop',function(e){
					e.preventDefault();col.classList.remove('over');
					if(!drag)return;
					var from=drag.closest('.ghs-col');
					if(from===col)return;
					col.querySelector('.ghs-drop').appendChild(drag);
					var fd=new FormData();
					fd.append('action','ghs_crm_move_deal');fd.append('nonce',nonce);
					fd.append('deal_id',drag.dataset.id);fd.append('stage',col.dataset.stage);
					fetch(ajaxurl,{method:'POST',body:fd,credentials:'same-origin'}).then(function(r){return r.json();}).then(function(j){
						if(!j.success){alert('Move save nahi hua. Page refresh karein.');location.reload();}
						else{location.reload();}
					});
				});
			});
		})();
		</script>
		<?php
	}

	private static function form( $id ) {
		global $wpdb;
		$deal = $id ? $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . GHS_CRM_DB::table_deals() . ' WHERE id = %d', $id ) ) : null;
		$pre  = isset( $_GET['customer'] ) ? absint( $_GET['customer'] ) : 0; // phpcs:ignore
		$custs = $wpdb->get_results( 'SELECT id, company, email FROM ' . GHS_CRM_DB::table_customers() . ' ORDER BY company ASC LIMIT 1000' );
		$v = function ( $k, $d = '' ) use ( $deal ) { return $deal ? $deal->$k : $d; };
		?>
		<p><a href="<?php echo esc_url( admin_url( 'admin.php?page=ghs-crm-pipeline' ) ); ?>">&larr; Back to board</a></p>
		<h2><?php echo $deal ? 'Edit deal' : 'Add deal'; ?></h2>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="ghs_crm_save_deal">
			<input type="hidden" name="deal_id" value="<?php echo (int) $id; ?>">
			<?php wp_nonce_field( 'ghs_crm_save_deal', 'ghs_crm_nonce' ); ?>
			<table class="form-table">
				<tr><th>Customer</th><td><select name="customer_id"><option value="">-- choose --</option>
				<?php foreach ( $custs as $c ) { printf( '<option value="%d"%s>%s</option>', (int) $c->id, selected( (int) $v( 'customer_id', $pre ), (int) $c->id, false ), esc_html( ( $c->company ?: '(no company)' ) . ' - ' . $c->email ) ); } ?>
				</select><p class="description">Customer pehle CRM &gt; Customers mein hona chahiye.</p></td></tr>
				<tr><th>Products</th><td><input type="text" class="regular-text" name="products" value="<?php echo esc_attr( $v( 'products' ) ); ?>"><p class="description">Jaise "Football jerseys, tracksuits".</p></td></tr>
				<tr><th>Quantity</th><td><input type="number" min="0" name="quantity" value="<?php echo esc_attr( $v( 'quantity', 0 ) ); ?>"><p class="description">Kul pieces.</p></td></tr>
				<tr><th>Value (USD)</th><td><input type="number" min="0" step="0.01" name="value_usd" value="<?php echo esc_attr( $v( 'value_usd', 0 ) ); ?>"><p class="description">Andaza ya quote ki total value, dollars mein.</p></td></tr>
				<tr><th>Expected close date</th><td><input type="date" name="expected_close" value="<?php echo esc_attr( $v( 'expected_close' ) ); ?>"><p class="description">Order kab tak confirm hone ki ummeed hai.</p></td></tr>
				<tr><th>Owner</th><td><select name="owner"><?php foreach ( GHS_CRM_Customers::OWNERS as $o ) { printf( '<option%s>%s</option>', selected( $v( 'owner', 'Shafay' ), $o, false ), esc_html( $o ) ); } ?></select></td></tr>
				<tr><th>Stage</th><td><select name="stage"><?php foreach ( self::STAGES as $k => $l ) { printf( '<option value="%s"%s>%s</option>', esc_attr( $k ), selected( $v( 'stage', 'new_inquiry' ), $k, false ), esc_html( $l ) ); } ?></select></td></tr>
			</table>
			<?php submit_button( 'Save deal' ); ?>
		</form>
		<?php
	}
}
