<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class GHS_CRM_Admin {

	const CAP = 'manage_options'; // Sirf admins.

	public static function register_menu() {
		add_menu_page( 'GHS CRM', 'CRM', self::CAP, 'ghs-crm', array( 'GHS_CRM_Dashboard', 'render' ), 'dashicons-groups', 58 );
		add_submenu_page( 'ghs-crm', 'Dashboard', 'Dashboard', self::CAP, 'ghs-crm', array( 'GHS_CRM_Dashboard', 'render' ) );
		add_submenu_page( 'ghs-crm', 'Company Info', 'Company Info', self::CAP, 'ghs-crm-company', array( __CLASS__, 'page_company_info' ) );
		add_submenu_page( 'ghs-crm', 'Customers', 'Customers', self::CAP, 'ghs-crm-customers', array( 'GHS_CRM_Customers_Page', 'render' ) );
		add_submenu_page( 'ghs-crm', 'Pipeline', 'Pipeline', self::CAP, 'ghs-crm-pipeline', array( 'GHS_CRM_Pipeline', 'render' ) );
		add_submenu_page( 'ghs-crm', 'Quotes', 'Quotes', self::CAP, 'ghs-crm-quotes', array( 'GHS_CRM_Quotes_Page', 'render_quotes' ) );
		add_submenu_page( 'ghs-crm', 'Orders', 'Orders', self::CAP, 'ghs-crm-orders', array( 'GHS_CRM_Quotes_Page', 'render_orders' ) );
		add_submenu_page( 'ghs-crm', 'Inbox', 'Inbox', self::CAP, 'ghs-crm-inbox', array( 'GHS_CRM_Inbox_Page', 'render' ) );
		add_submenu_page( 'ghs-crm', 'Tasks', 'Tasks', self::CAP, 'ghs-crm-tasks', array( 'GHS_CRM_Tasks_Page', 'render' ) );
	}

	public static function handle_save() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( 'Not allowed.', 403 );
		}
		check_admin_referer( 'ghs_crm_save_kb', 'ghs_crm_nonce' );
		GHS_CRM_Knowledge::save_from_post( $_POST ); // phpcs:ignore -- sanitized per field inside.
		wp_safe_redirect( add_query_arg( array( 'page' => 'ghs-crm-company', 'saved' => 1 ), admin_url( 'admin.php' ) ) );
		exit;
	}

	public static function page_company_info() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( 'Not allowed.', 403 );
		}
		GHS_CRM_DB::maybe_install();
		$faq = GHS_CRM_Knowledge::get_faq();
		if ( ! $faq ) {
			$faq = array( array( 'q' => '', 'a' => '' ) );
		}
		?>
		<div class="wrap">
			<h1>CRM &rsaquo; Company Info</h1>
			<?php if ( isset( $_GET['saved'] ) ) : // phpcs:ignore ?>
				<div class="notice notice-success is-dismissible"><p>Saved. Knowledge base update ho gaya.</p></div>
			<?php endif; ?>
			<p><button type="button" class="button" id="ghs-fill-starter">Fill empty boxes with starter text</button>
			<span class="description">Khali boxes mein website aur aap ki di hui maloomat se shuruati text bhar deta hai. Phir apni marzi se badlein aur Save dabayein.</span></p>
			<p>AI sirf yehi information istemal karega. <em>(AI sirf yehi maloomat use karega. Jo yahan nahi likha, wo AI nahi batayega.)</em></p>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="ghs_crm_save_kb">
				<?php wp_nonce_field( 'ghs_crm_save_kb', 'ghs_crm_nonce' ); ?>

				<table class="form-table" role="presentation">
				<?php foreach ( GHS_CRM_Knowledge::fields() as $key => $def ) : ?>
					<tr>
						<th scope="row"><label for="kb_<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $def[0] ); ?></label>
							<?php if ( $def[3] ) : ?><br><span style="color:#b32d2e;font-weight:600;">Internal &ndash; do not send unless I allow</span><?php endif; ?>
						</th>
						<td>
							<textarea id="kb_<?php echo esc_attr( $key ); ?>" name="kb_<?php echo esc_attr( $key ); ?>" rows="5" class="large-text"><?php echo esc_textarea( GHS_CRM_Knowledge::get( $key ) ); ?></textarea>
							<p class="description"><?php echo esc_html( $def[1] ); ?></p>
							<?php if ( 'prices' === $key ) : ?>
								<label><input type="checkbox" name="allow_prices" value="1" <?php checked( get_option( 'ghs_crm_allow_prices' ) ); ?>> Allow AI to share these prices with customers</label>
								<p class="description">Jab tak yeh tick nahi, AI price kabhi customer ko nahi likhega (default: band).</p>
							<?php endif; ?>
						</td>
					</tr>
				<?php endforeach; ?>
					<tr>
						<th scope="row">FAQ list</th>
						<td>
							<div id="ghs-faq-rows">
							<?php foreach ( $faq as $row ) : ?>
								<div class="ghs-faq-row" style="margin-bottom:12px;padding:10px;background:#fff;border:1px solid #dcdcde;">
									<input type="text" name="faq_q[]" value="<?php echo esc_attr( $row['q'] ); ?>" class="large-text" placeholder="Question">
									<textarea name="faq_a[]" rows="3" class="large-text" placeholder="Answer" style="margin-top:6px;"><?php echo esc_textarea( $row['a'] ); ?></textarea>
									<a href="#" class="ghs-faq-remove" style="color:#b32d2e;">Remove</a>
								</div>
							<?php endforeach; ?>
							</div>
							<button type="button" class="button" id="ghs-faq-add">+ Add FAQ row</button>
							<p class="description">Sawal aur jawab ki jodi. "+ Add" se nayi row, "Remove" se hatayein. Khali rows save nahi hoti.</p>
						</td>
					</tr>
				</table>
				<?php submit_button( 'Save Company Info' ); ?>
			</form>
		</div>
		<script>
		(function(){
			var starter=<?php echo wp_json_encode( GHS_CRM_Knowledge::defaults() ); ?>;
			document.getElementById('ghs-fill-starter').addEventListener('click',function(){
				Object.keys(starter).forEach(function(k){
					var el=document.getElementById('kb_'+k);
					if(el&&!el.value.trim()&&starter[k]){el.value=starter[k];}
				});
			});
		})();
		(function(){
			var wrap=document.getElementById('ghs-faq-rows');
			document.getElementById('ghs-faq-add').addEventListener('click',function(){
				var first=wrap.querySelector('.ghs-faq-row').cloneNode(true);
				first.querySelectorAll('input,textarea').forEach(function(e){e.value='';});
				wrap.appendChild(first);
			});
			wrap.addEventListener('click',function(e){
				if(!e.target.classList.contains('ghs-faq-remove'))return;
				e.preventDefault();
				var rows=wrap.querySelectorAll('.ghs-faq-row');
				if(rows.length>1){e.target.closest('.ghs-faq-row').remove();}
				else{rows[0].querySelectorAll('input,textarea').forEach(function(x){x.value='';});}
			});
		})();
		</script>
		<?php
	}
}
