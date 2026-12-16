<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class GHS_CRM_Customers_Page {

	private static function guard( $action ) {
		if ( ! current_user_can( GHS_CRM_Admin::CAP ) ) {
			wp_die( 'Not allowed.', 403 );
		}
		check_admin_referer( $action, 'ghs_crm_nonce' );
	}

	private static function back( $args = array() ) {
		wp_safe_redirect( add_query_arg( array_merge( array( 'page' => 'ghs-crm-customers' ), $args ), admin_url( 'admin.php' ) ) );
		exit;
	}

	public static function handle_save() {
		self::guard( 'ghs_crm_save_customer' );
		$id = isset( $_POST['customer_id'] ) ? absint( $_POST['customer_id'] ) : 0;
		$d  = wp_unslash( $_POST ); // phpcs:ignore -- clean() sanitizes each field.
		if ( $id && GHS_CRM_Customers::get( $id ) ) {
			GHS_CRM_Customers::update( $id, $d );
			self::back( array( 'view' => $id, 'msg' => 'saved' ) );
		}
		$d['source'] = 'manual';
		list( $new_id, $created ) = GHS_CRM_Customers::upsert( $d );
		if ( ! $new_id ) {
			self::back( array( 'msg' => 'need_data' ) );
		}
		self::back( array( 'view' => $new_id, 'msg' => $created ? 'added' : 'duplicate' ) );
	}

	public static function handle_note() {
		self::guard( 'ghs_crm_add_note' );
		$id   = isset( $_POST['customer_id'] ) ? absint( $_POST['customer_id'] ) : 0;
		$type = ( isset( $_POST['type'] ) && 'call' === $_POST['type'] ) ? 'call' : 'note';
		$text = isset( $_POST['body'] ) ? sanitize_textarea_field( wp_unslash( $_POST['body'] ) ) : '';
		if ( $id && GHS_CRM_Customers::get( $id ) && '' !== $text ) {
			GHS_CRM_Customers::add_event( $id, $type, 'call' === $type ? 'Call' : 'Note', $text );
		}
		self::back( array( 'view' => $id ) );
	}

	public static function handle_sources() {
		self::guard( 'ghs_crm_save_sources' );
		$ok = GHS_CRM_Sync::candidate_tables();
		foreach ( array( 'buyers', 'quotes' ) as $k ) {
			$v = isset( $_POST[ $k . '_table' ] ) ? sanitize_text_field( wp_unslash( $_POST[ $k . '_table' ] ) ) : '';
			update_option( 'ghs_crm_' . $k . '_table', in_array( $v, $ok, true ) ? $v : '' );
			if ( isset( $_POST['reset'] ) ) {
				delete_option( 'ghs_crm_last_' . ( 'buyers' === $k ? 'buyer_hunter' : 'quote_form' ) );
			}
		}
		self::back( array( 'msg' => 'sources_saved' ) );
	}

	public static function handle_sync() {
		self::guard( 'ghs_crm_sync_now' );
		$r = GHS_CRM_Sync::run();
		self::back( array( 'msg' => 'synced', 'nb' => $r['buyers'][0], 'nq' => $r['quotes'][0] ) );
	}

	public static function render() {
		if ( ! current_user_can( GHS_CRM_Admin::CAP ) ) {
			wp_die( 'Not allowed.', 403 );
		}
		GHS_CRM_DB::maybe_install();
		echo '<div class="wrap"><h1>CRM &rsaquo; Customers</h1>';
		self::notices();
		if ( isset( $_GET['view'] ) ) { // phpcs:ignore
			self::view( absint( $_GET['view'] ) );
		} elseif ( isset( $_GET['new'] ) ) { // phpcs:ignore
			self::form( null );
		} else {
			self::lister();
		}
		echo '</div>';
	}

	private static function notices() {
		$m = isset( $_GET['msg'] ) ? sanitize_key( $_GET['msg'] ) : ''; // phpcs:ignore
		$t = array(
			'saved'         => 'Saved.',
			'added'         => 'Customer add ho gaya.',
			'duplicate'     => 'Yeh customer pehle se maujood tha (same email/company), is liye naya nahi banaya.',
			'need_data'     => 'Kam az kam email ya company likhna zaroori hai.',
			'sources_saved' => 'Sync settings save ho gayi.',
		);
		if ( 'synced' === $m ) {
			printf( '<div class="notice notice-success"><p>Sync done. Naye buyers: %d, naye quote leads: %d.</p></div>', absint( $_GET['nb'] ?? 0 ), absint( $_GET['nq'] ?? 0 ) ); // phpcs:ignore
		} elseif ( isset( $t[ $m ] ) ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( $t[ $m ] ) . '</p></div>';
		}
	}

	private static function lister() {
		global $wpdb;
		$t = GHS_CRM_DB::table_customers();
		$s = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : ''; // phpcs:ignore
		$src = isset( $_GET['src'] ) ? sanitize_key( $_GET['src'] ) : ''; // phpcs:ignore
		$where = '1=1';
		$args  = array();
		if ( '' !== $s ) {
			$like  = '%' . $wpdb->esc_like( $s ) . '%';
			$where .= ' AND (company LIKE %s OR email LIKE %s OR contact_name LIKE %s OR tags LIKE %s)';
			array_push( $args, $like, $like, $like, $like );
		}
		if ( isset( GHS_CRM_Customers::SOURCES[ $src ] ) ) {
			$where .= ' AND source = %s';
			$args[] = $src;
		}
		$sql  = "SELECT * FROM {$t} WHERE {$where} ORDER BY updated_at DESC LIMIT 200";
		$rows = $wpdb->get_results( $args ? $wpdb->prepare( $sql, $args ) : $sql ); // phpcs:ignore
		?>
		<p><a class="button button-primary" href="<?php echo esc_url( admin_url( 'admin.php?page=ghs-crm-customers&new=1' ) ); ?>">+ Add customer</a></p>
		<form method="get" style="margin-bottom:10px">
			<input type="hidden" name="page" value="ghs-crm-customers">
			<input type="search" name="s" value="<?php echo esc_attr( $s ); ?>" placeholder="Search company / email / tag">
			<select name="src"><option value="">All sources</option>
			<?php foreach ( GHS_CRM_Customers::SOURCES as $k => $l ) { printf( '<option value="%s"%s>%s</option>', esc_attr( $k ), selected( $src, $k, false ), esc_html( $l ) ); } ?>
			</select>
			<button class="button">Filter</button>
		</form>
		<table class="widefat striped"><thead><tr><th>Company</th><th>Contact</th><th>Email</th><th>Country</th><th>Source</th><th>Owner</th><th>Status</th></tr></thead><tbody>
		<?php if ( ! $rows ) : ?><tr><td colspan="7">Abhi koi customer nahi. "+ Add customer" dabayein ya neeche Sync karein.</td></tr><?php endif; ?>
		<?php foreach ( $rows as $r ) : ?>
			<tr>
				<td><a href="<?php echo esc_url( admin_url( 'admin.php?page=ghs-crm-customers&view=' . (int) $r->id ) ); ?>"><strong><?php echo esc_html( $r->company ?: '(no company)' ); ?></strong></a></td>
				<td><?php echo esc_html( $r->contact_name ); ?></td><td><?php echo esc_html( $r->email ); ?></td>
				<td><?php echo esc_html( $r->country ); ?></td><td><?php echo esc_html( GHS_CRM_Customers::SOURCES[ $r->source ] ?? $r->source ); ?></td>
				<td><?php echo esc_html( $r->owner ); ?></td><td><?php echo esc_html( $r->status ); ?></td>
			</tr>
		<?php endforeach; ?>
		</tbody></table>
		<?php
		self::sources_box();
	}

	private static function sources_box() {
		$tables = GHS_CRM_Sync::candidate_tables();
		$b = get_option( 'ghs_crm_buyers_table', '' );
		$q = get_option( 'ghs_crm_quotes_table', '' );
		if ( '' === $b ) {
			$b = GHS_CRM_Sync::guess_table( 'buyer' );
		}
		if ( '' === $q ) {
			$q = GHS_CRM_Sync::guess_table( 'quote' );
		}
		?>
		<hr><h2>Auto-sync sources</h2>
		<p>Buyer Hunter ke buyers aur website Quote Leads yahan se apne aap customers mein aate hain (har ghante, ya neeche button se abhi). <em>Dropdown mein sahi table chunein. Agar yaqeen nahi to "Not set" rakhein aur mujhe list bhej dein.</em></p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="ghs_crm_save_sources">
			<?php wp_nonce_field( 'ghs_crm_save_sources', 'ghs_crm_nonce' ); ?>
			<table class="form-table"><tr><th>Buyer Hunter buyers table</th><td><?php self::select( 'buyers_table', $tables, $b ); ?></td></tr>
			<tr><th>Quote Leads table</th><td><?php self::select( 'quotes_table', $tables, $q ); ?>
			<p class="description">Agar Quote Leads kisi table mein nahi (jaise Flamingo/CF7), to yahan nazar nahi aayega, mujhe batayein.</p></td></tr></table>
			<label><input type="checkbox" name="reset" value="1"> Dobara shuru se import karein (duplicates phir bhi nahi bante)</label>
			<?php submit_button( 'Save sources', 'secondary' ); ?>
		</form>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="ghs_crm_sync_now">
			<?php wp_nonce_field( 'ghs_crm_sync_now', 'ghs_crm_nonce' ); ?>
			<?php submit_button( 'Sync now', 'primary', 'submit', false ); ?>
		</form>
		<?php
	}

	private static function select( $name, $tables, $cur ) {
		echo '<select name="' . esc_attr( $name ) . '"><option value="">Not set</option>';
		foreach ( $tables as $t ) {
			printf( '<option value="%s"%s>%s</option>', esc_attr( $t ), selected( $cur, $t, false ), esc_html( $t ) );
		}
		echo '</select>';
	}

	private static function form( $c ) {
		$v = function ( $k ) use ( $c ) { return $c ? $c->$k : ''; };
		$fields = array(
			'company'      => array( 'Company', 'Company ka naam.' ),
			'contact_name' => array( 'Contact name', 'Baat karne wale shakhs ka naam.' ),
			'email'        => array( 'Email', 'Email se duplicate pehchana jata hai.' ),
			'phone'        => array( 'Phone / WhatsApp', 'Country code ke saath, jaise +1...' ),
			'website'      => array( 'Website', 'https:// ke saath.' ),
			'country'      => array( 'Country', 'Mulk ka naam.' ),
			'city'         => array( 'City', 'Shehar ka naam.' ),
			'tags'         => array( 'Tags', 'Comma se alag karein, jaise "football, USA".' ),
		);
		?>
		<h2><?php echo $c ? 'Edit customer' : 'Add customer'; ?></h2>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="ghs_crm_save_customer">
			<input type="hidden" name="customer_id" value="<?php echo $c ? (int) $c->id : 0; ?>">
			<?php wp_nonce_field( 'ghs_crm_save_customer', 'ghs_crm_nonce' ); ?>
			<table class="form-table">
			<?php foreach ( $fields as $k => $f ) : ?>
				<tr><th><label><?php echo esc_html( $f[0] ); ?></label></th><td><input type="text" class="regular-text" name="<?php echo esc_attr( $k ); ?>" value="<?php echo esc_attr( $v( $k ) ); ?>"><p class="description"><?php echo esc_html( $f[1] ); ?></p></td></tr>
			<?php endforeach; ?>
				<tr><th><label>Owner</label></th><td><select name="owner"><?php foreach ( GHS_CRM_Customers::OWNERS as $o ) { printf( '<option%s>%s</option>', selected( $v( 'owner' ), $o, false ), esc_html( $o ) ); } ?></select>
				<p class="description">Is customer ko kaun sambhalega.</p></td></tr>
			</table>
			<?php submit_button( 'Save customer' ); ?>
		</form>
		<?php
	}

	private static function view( $id ) {
		$c = GHS_CRM_Customers::get( $id );
		if ( ! $c ) {
			echo '<p>Customer nahi mila.</p>';
			return;
		}
		echo '<p><a href="' . esc_url( admin_url( 'admin.php?page=ghs-crm-customers' ) ) . '">&larr; All customers</a></p>';
		echo '<h2>' . esc_html( $c->company ?: $c->email ) . '</h2>';
		echo '<p><strong>Source:</strong> ' . esc_html( GHS_CRM_Customers::SOURCES[ $c->source ] ?? $c->source ) . ' &nbsp; <strong>Owner:</strong> ' . esc_html( $c->owner ) . ' &nbsp; <strong>Status:</strong> ' . esc_html( $c->status ) . ' &nbsp; <strong>Tags:</strong> ' . esc_html( $c->tags ) . '</p>';
		echo '<p>' . esc_html( trim( $c->contact_name . ' | ' . $c->email . ' | ' . $c->phone . ' | ' . $c->city . ' ' . $c->country, ' |' ) ) . ' | ' . esc_html( $c->website ) . '</p>';
		echo '<p><a class="button" href="' . esc_url( admin_url( 'admin.php?page=ghs-crm-pipeline&new=1&customer=' . (int) $id ) ) . '">+ Add deal for this customer</a></p>';
		echo '<p><a class="button" href="' . esc_url( admin_url( 'admin.php?page=ghs-crm-quotes&new=1&customer=' . (int) $id ) ) . '">+ New quote for this customer</a></p>';
		echo '<p><a class="button" href="' . esc_url( admin_url( 'admin.php?page=ghs-crm-tasks&new=1&customer=' . (int) $id ) ) . '">+ Add follow-up task</a></p>';
		echo '<h3>Add note / call</h3>';
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="ghs_crm_add_note">
			<input type="hidden" name="customer_id" value="<?php echo (int) $id; ?>">
			<?php wp_nonce_field( 'ghs_crm_add_note', 'ghs_crm_nonce' ); ?>
			<select name="type"><option value="note">Note</option><option value="call">Call</option></select>
			<textarea name="body" rows="3" class="large-text" placeholder="Kya baat hui / kya yaad rakhna hai"></textarea>
			<?php submit_button( 'Add to timeline', 'secondary' ); ?>
		</form>
		<h3>Timeline</h3>
		<table class="widefat striped"><thead><tr><th style="width:150px">Date</th><th style="width:130px">Type</th><th>Details</th></tr></thead><tbody>
		<?php foreach ( GHS_CRM_Customers::timeline( $id ) as $e ) : ?>
			<tr><td><?php echo esc_html( $e->created_at ); ?></td><td><?php echo esc_html( $e->type ); ?></td><td><strong><?php echo esc_html( $e->title ); ?></strong><br><?php echo nl2br( esc_html( $e->body ) ); ?></td></tr>
		<?php endforeach; ?>
		</tbody></table>
		<hr>
		<?php
		self::form( $c );
	}
}
