<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class GHS_CRM_Tasks_Page {

	private static function guard( $action ) {
		if ( ! current_user_can( GHS_CRM_Admin::CAP ) ) {
			wp_die( 'Not allowed.', 403 );
		}
		check_admin_referer( $action, 'ghs_crm_nonce' );
	}

	private static function go( $args = array() ) {
		wp_safe_redirect( add_query_arg( array_merge( array( 'page' => 'ghs-crm-tasks' ), $args ), admin_url( 'admin.php' ) ) );
		exit;
	}

	public static function handle_save() {
		self::guard( 'ghs_crm_save_task' );
		$cust  = isset( $_POST['customer_id'] ) ? absint( $_POST['customer_id'] ) : 0;
		$title = isset( $_POST['title'] ) ? sanitize_text_field( wp_unslash( $_POST['title'] ) ) : '';
		$due   = isset( $_POST['due_date'] ) ? sanitize_text_field( wp_unslash( $_POST['due_date'] ) ) : '';
		if ( '' === $title || ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $due ) ) {
			self::go( array( 'msg' => 'need_data' ) );
		}
		if ( $cust && ! GHS_CRM_Customers::get( $cust ) ) {
			$cust = 0;
		}
		GHS_CRM_Tasks::add( $cust, $title, isset( $_POST['note'] ) ? wp_unslash( $_POST['note'] ) : '', $due, isset( $_POST['owner'] ) ? sanitize_text_field( wp_unslash( $_POST['owner'] ) ) : 'Shafay' );
		self::go( array( 'msg' => 'saved' ) );
	}

	public static function handle_action() {
		self::guard( 'ghs_crm_task_action' );
		global $wpdb;
		$id = isset( $_POST['task_id'] ) ? absint( $_POST['task_id'] ) : 0;
		$do = isset( $_POST['do'] ) ? sanitize_key( $_POST['do'] ) : '';
		$t  = GHS_CRM_DB::table_tasks();
		if ( 'done' === $do ) {
			$wpdb->update( $t, array( 'status' => 'done', 'done_at' => current_time( 'mysql' ) ), array( 'id' => $id ) );
		} elseif ( 'reopen' === $do ) {
			$wpdb->update( $t, array( 'status' => 'open', 'done_at' => null ), array( 'id' => $id ) );
		} elseif ( 'delete' === $do ) {
			$wpdb->delete( $t, array( 'id' => $id ) );
		}
		self::go();
	}

	public static function handle_settings() {
		self::guard( 'ghs_crm_task_settings' );
		update_option( 'ghs_crm_summary_email', isset( $_POST['summary_email'] ) ? sanitize_email( wp_unslash( $_POST['summary_email'] ) ) : '' );
		update_option( 'ghs_crm_summary_enabled', ! empty( $_POST['enabled'] ) ? 1 : 0 );
		if ( isset( $_POST['send_test'] ) ) {
			self::go( array( 'msg' => GHS_CRM_Tasks::send_summary() ? 'test_sent' : 'test_failed' ) );
		}
		if ( isset( $_POST['run_auto'] ) ) {
			GHS_CRM_Tasks::run_auto();
			self::go( array( 'msg' => 'auto_done' ) );
		}
		self::go( array( 'msg' => 'saved' ) );
	}

	public static function render() {
		if ( ! current_user_can( GHS_CRM_Admin::CAP ) ) {
			wp_die( 'Not allowed.', 403 );
		}
		GHS_CRM_DB::maybe_install();
		echo '<div class="wrap"><h1>CRM &rsaquo; Tasks</h1>';
		$msgs = array(
			'saved'       => array( 'success', 'Saved.' ),
			'need_data'   => array( 'error', 'Title aur due date zaroori hain.' ),
			'test_sent'   => array( 'success', 'Test summary email bhej di gayi.' ),
			'test_failed' => array( 'error', 'Email nahi gayi. Summary email sahi likhein aur WP Mail SMTP check karein.' ),
			'auto_done'   => array( 'success', 'Auto-tasks check ho gaye.' ),
		);
		$m = isset( $_GET['msg'] ) ? sanitize_key( $_GET['msg'] ) : ''; // phpcs:ignore
		if ( isset( $msgs[ $m ] ) ) {
			printf( '<div class="notice notice-%s is-dismissible"><p>%s</p></div>', esc_attr( $msgs[ $m ][0] ), esc_html( $msgs[ $m ][1] ) );
		}
		self::add_form();
		self::table( 'Today and overdue', GHS_CRM_Tasks::due_now() );
		self::table( 'Upcoming', GHS_CRM_Tasks::open_tasks( 'AND t.due_date > %s', array( GHS_CRM_Tasks::today() ) ) );
		self::settings();
		echo '</div>';
	}

	private static function add_form() {
		global $wpdb;
		$custs = $wpdb->get_results( 'SELECT id, company, email FROM ' . GHS_CRM_DB::table_customers() . ' ORDER BY company ASC LIMIT 1000' );
		$pre   = isset( $_GET['customer'] ) ? absint( $_GET['customer'] ) : 0; // phpcs:ignore
		?>
		<h2>Add task</h2>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="background:#fff;border:1px solid #dcdcde;padding:12px;max-width:900px">
			<input type="hidden" name="action" value="ghs_crm_save_task">
			<?php wp_nonce_field( 'ghs_crm_save_task', 'ghs_crm_nonce' ); ?>
			<p><select name="customer_id"><option value="">-- customer (optional) --</option>
			<?php foreach ( $custs as $c ) { printf( '<option value="%d"%s>%s</option>', (int) $c->id, selected( $pre, (int) $c->id, false ), esc_html( ( $c->company ?: '(no company)' ) . ' - ' . $c->email ) ); } ?></select>
			<input type="text" name="title" value="Follow up" placeholder="Task title">
			<input type="date" name="due_date" value="<?php echo esc_attr( GHS_CRM_Tasks::today() ); ?>">
			<select name="owner"><?php foreach ( GHS_CRM_Customers::OWNERS as $o ) { printf( '<option>%s</option>', esc_html( $o ) ); } ?></select></p>
			<p><input type="text" name="note" class="large-text" placeholder="Note"></p>
			<p class="description">Customer chunein, kaam likhein ("Follow up"), kab karna hai (due date), kaun karega (owner), aur zaroorat ho to note.</p>
			<button class="button button-primary">Add task</button>
		</form>
		<?php
	}

	private static function table( $title, $rows ) {
		echo '<h2>' . esc_html( $title ) . ' (' . count( $rows ) . ')</h2>';
		echo '<table class="widefat striped"><thead><tr><th>Due</th><th>Task</th><th>Customer</th><th>Owner</th><th></th></tr></thead><tbody>';
		if ( ! $rows ) {
			echo '<tr><td colspan="5">Kuch nahi.</td></tr>';
		}
		foreach ( $rows as $t ) {
			$late = $t->due_date < GHS_CRM_Tasks::today();
			echo '<tr><td' . ( $late ? ' style="color:#b32d2e;font-weight:600"' : '' ) . '>' . esc_html( $t->due_date ) . '</td>';
			echo '<td><strong>' . esc_html( $t->title ) . '</strong>' . ( $t->note ? '<br>' . esc_html( $t->note ) : '' ) . '</td>';
			echo '<td>' . ( $t->customer_id ? '<a href="' . esc_url( admin_url( 'admin.php?page=ghs-crm-customers&view=' . (int) $t->customer_id ) ) . '">' . esc_html( $t->company ?: $t->email ) . '</a>' : '' ) . '</td>';
			echo '<td>' . esc_html( $t->owner ) . '</td><td>';
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:inline"><input type="hidden" name="action" value="ghs_crm_task_action"><input type="hidden" name="task_id" value="' . (int) $t->id . '">';
			wp_nonce_field( 'ghs_crm_task_action', 'ghs_crm_nonce' );
			echo '<button class="button" name="do" value="done">Done</button> <button class="button" name="do" value="delete" onclick="return confirm(\'Delete this task?\')">Delete</button></form>';
			echo '</td></tr>';
		}
		echo '</tbody></table>';
	}

	private static function settings() {
		$next = new DateTime( '@' . GHS_CRM_Tasks::next_nine_am() );
		$next->setTimezone( new DateTimeZone( GHS_CRM_Tasks::TZ ) );
		?>
		<hr><h2>Daily summary (9 AM Pakistan time)</h2>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="ghs_crm_task_settings">
			<?php wp_nonce_field( 'ghs_crm_task_settings', 'ghs_crm_nonce' ); ?>
			<p><label>Shafay ki email: <input type="email" name="summary_email" class="regular-text" value="<?php echo esc_attr( get_option( 'ghs_crm_summary_email', '' ) ); ?>"></label></p>
			<p class="description">Roz subah 9 baje is email par aaj ke tasks aur naye replies ki list jayegi.</p>
			<p><label><input type="checkbox" name="enabled" value="1" <?php checked( get_option( 'ghs_crm_summary_enabled', 1 ) ); ?>> Daily summary on</label></p>
			<p class="description">Agli summary: <?php echo esc_html( $next->format( 'Y-m-d H:i' ) ); ?> (Pakistan time)</p>
			<button class="button button-primary" name="save" value="1">Save</button>
			<button class="button" name="send_test" value="1">Save and send test summary now</button>
			<button class="button" name="run_auto" value="1">Run auto-task check now</button>
		</form>
		<?php
	}
}
