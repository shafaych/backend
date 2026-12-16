<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

class GHS_CRM_Admin {

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_head', array( __CLASS__, 'css' ) );
		foreach ( array( 'save_settings', 'save_kb', 'check_now', 'msg_action', 'save_customer', 'add_customer', 'delete_customer', 'test' ) as $a ) {
			add_action( 'admin_post_ghs_crm_' . $a, array( __CLASS__, 'do_' . $a ) );
		}
	}

	public static function menu() {
		$cap = 'manage_options';
		add_menu_page( 'GHS Smart CRM', 'GHS Smart CRM', $cap, 'ghs-crm', array( __CLASS__, 'page_dashboard' ), 'dashicons-groups', 26 );
		add_submenu_page( 'ghs-crm', 'Dashboard', 'Dashboard', $cap, 'ghs-crm', array( __CLASS__, 'page_dashboard' ) );
		add_submenu_page( 'ghs-crm', 'Inbox', 'Inbox', $cap, 'ghs-crm-inbox', array( __CLASS__, 'page_inbox' ) );
		add_submenu_page( 'ghs-crm', 'Customers', 'Customers', $cap, 'ghs-crm-customers', array( __CLASS__, 'page_customers' ) );
		add_submenu_page( 'ghs-crm', 'Knowledge Base', 'Knowledge Base', $cap, 'ghs-crm-kb', array( __CLASS__, 'page_kb' ) );
		add_submenu_page( 'ghs-crm', 'Settings', 'Settings', $cap, 'ghs-crm-settings', array( __CLASS__, 'page_settings' ) );
	}

	public static function css() {
		$p = isset( $_GET['page'] ) ? sanitize_key( $_GET['page'] ) : '';
		if ( strpos( $p, 'ghs-crm' ) !== 0 ) { return; }
		echo '<style>
		.ghs-cards{display:flex;flex-wrap:wrap;gap:12px;margin:14px 0}
		.ghs-card{background:#fff;border:1px solid #dcdcde;border-radius:6px;padding:14px 18px;min-width:150px}
		.ghs-card b{display:block;font-size:28px;line-height:1.2}
		.ghs-card span{color:#50575e}
		.ghs-box{background:#fff;border:1px solid #dcdcde;border-radius:6px;padding:16px 20px;margin:14px 0;max-width:980px}
		.ghs-box h2{margin-top:0}
		.ghs-badge{display:inline-block;padding:2px 8px;border-radius:10px;font-size:12px;background:#e5e5e5}
		.ghs-draft{background:#fcf3cf}.ghs-needs_human{background:#fadbd8}.ghs-sent{background:#d5f5e3}.ghs-answered{background:#d6eaf8}
		.ghs-msg{border-left:4px solid #c3c4c7;padding:6px 12px;margin:8px 0;background:#fafafa;white-space:pre-wrap}
		.ghs-msg.out{border-color:#2271b1;background:#f0f6fc}
		.ghs-wide{width:100%;max-width:900px}
		.ghs-tabs a{margin-right:14px;text-decoration:none}
		.ghs-tabs a.cur{font-weight:700;border-bottom:2px solid #2271b1}
		.ghs-form td input[type=text],.ghs-form td input[type=password],.ghs-form td input[type=number],.ghs-form td input[type=email]{width:340px}
		.ghs-note{color:#50575e;font-size:12px}
		</style>';
	}

	/* ---------- helpers ---------- */

	private static function url( $page, $args = array() ) {
		return add_query_arg( $args, admin_url( 'admin.php?page=' . $page ) );
	}

	private static function guard() {
		if ( ! current_user_can( 'manage_options' ) ) { wp_die( 'Not allowed.' ); }
		check_admin_referer( 'ghs_crm', '_ghs' );
	}

	private static function go( $url, $msg = '', $type = 'success' ) {
		if ( $msg !== '' ) { $url = add_query_arg( array( 'ghs_notice' => rawurlencode( $msg ), 'ghs_type' => $type ), $url ); }
		wp_safe_redirect( $url );
		exit;
	}

	private static function form_open( $action, $extra = '' ) {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" ' . $extra . '>';
		echo '<input type="hidden" name="action" value="ghs_crm_' . esc_attr( $action ) . '">';
		wp_nonce_field( 'ghs_crm', '_ghs' );
	}

	private static function head( $title ) {
		echo '<div class="wrap"><h1>' . esc_html( $title ) . '</h1>';
		if ( ! empty( $_GET['ghs_notice'] ) ) {
			$t = isset( $_GET['ghs_type'] ) && $_GET['ghs_type'] === 'error' ? 'notice-error' : 'notice-success';
			echo '<div class="notice ' . esc_attr( $t ) . ' is-dismissible"><p>' . esc_html( rawurldecode( wp_unslash( $_GET['ghs_notice'] ) ) ) . '</p></div>';
		}
	}

	private static function badge( $s ) {
		$labels = array( 'needs_human' => 'Needs Human', 'draft' => 'Draft', 'sent' => 'Sent', 'answered' => 'AI drafted', 'received' => 'Waiting for AI', 'handled' => 'Handled', 'discarded' => 'Discarded' );
		return '<span class="ghs-badge ghs-' . esc_attr( $s ) . '">' . esc_html( isset( $labels[ $s ] ) ? $labels[ $s ] : $s ) . '</span>';
	}

	private static function count( $where ) {
		global $wpdb;
		return (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . GHS_CRM_Core::t( 'm' ) . ' WHERE ' . $where );
	}

	/* ---------- Dashboard ---------- */

	public static function page_dashboard() {
		global $wpdb;
		self::head( 'GHS Smart CRM – Dashboard' );
		$by = $wpdb->get_results( 'SELECT stage, COUNT(*) n FROM ' . GHS_CRM_Core::t( 'c' ) . ' GROUP BY stage', OBJECT_K );
		$total = 0;
		echo '<h2>Customers per stage</h2><div class="ghs-cards">';
		foreach ( GHS_CRM_Core::$stages as $s ) {
			$n = isset( $by[ $s ] ) ? (int) $by[ $s ]->n : 0;
			$total += $n;
			echo '<a class="ghs-card" style="text-decoration:none" href="' . esc_url( self::url( 'ghs-crm-customers', array( 'stage' => $s ) ) ) . '"><b>' . $n . '</b><span>' . esc_html( $s ) . '</span></a>';
		}
		echo '</div><h2>Work to do</h2><div class="ghs-cards">';
		$drafts = self::count( "direction='out' AND status='draft' AND kind='normal'" );
		$fu     = self::count( "direction='out' AND status='draft' AND kind='followup'" );
		$nh     = self::count( "direction='in' AND status='needs_human'" );
		$items  = array(
			array( $drafts, 'Pending drafts to review', array( 'tab' => 'drafts' ) ),
			array( $fu, 'Follow-ups due today', array( 'tab' => 'followups' ) ),
			array( $nh, 'Needs Human', array( 'tab' => 'needs_human' ) ),
		);
		foreach ( $items as $i ) {
			echo '<a class="ghs-card" style="text-decoration:none" href="' . esc_url( self::url( 'ghs-crm-inbox', $i[2] ) ) . '"><b>' . (int) $i[0] . '</b><span>' . esc_html( $i[1] ) . '</span></a>';
		}
		echo '<div class="ghs-card"><b>' . (int) $total . '</b><span>Total customers</span></div></div>';

		echo '<div class="ghs-box"><h2>Email checking</h2>';
		$lr = get_option( 'ghs_crm_last_run' );
		if ( $lr ) {
			echo '<p>Last check: <strong>' . esc_html( GHS_CRM_Core::local( $lr['time'] ) ) . '</strong> – ' . esc_html( $lr['imap'] ) . ' (' . (int) $lr['new'] . ' new emails)</p>';
		} else {
			echo '<p>No check has run yet.</p>';
		}
		self::form_open( 'check_now' );
		echo '<button class="button button-primary">Check email now</button></form>';
		echo '<h3>Status checks</h3><ul style="list-style:disc;margin-left:20px">';
		$chk = array(
			array( function_exists( 'imap_open' ), 'PHP IMAP extension is enabled', 'PHP IMAP extension is MISSING – enable "imap" in Hostinger hPanel > PHP Configuration > PHP Extensions.' ),
			array( GHS_CRM_Core::has_secret( 'imap_pass' ), 'Email login saved', 'Email login not saved – open Settings.' ),
			array( GHS_CRM_Core::has_secret( 'openai_key' ), 'OpenAI key saved', 'OpenAI key not saved – open Settings.' ),
			array( GHS_CRM_AI::kb_text() !== '', 'Knowledge Base filled in', 'Knowledge Base is empty – the AI cannot answer anything yet.' ),
		);
		foreach ( $chk as $c ) {
			echo '<li>' . ( $c[0] ? '✅ ' . esc_html( $c[1] ) : '❌ <strong>' . esc_html( $c[2] ) . '</strong>' ) . '</li>';
		}
		echo '</ul></div></div>';
	}

	public static function do_check_now() {
		self::guard();
		delete_transient( 'ghs_crm_lock' );
		GHS_CRM_Core::run();
		$lr = get_option( 'ghs_crm_last_run' );
		$ok = $lr && $lr['imap'] === 'OK';
		self::go( self::url( 'ghs-crm' ), $ok ? 'Check finished. New emails: ' . (int) $lr['new'] : 'Check finished with a problem: ' . ( $lr ? $lr['imap'] : '' ), $ok ? 'success' : 'error' );
	}

	/* ---------- Inbox ---------- */

	public static function page_inbox() {
		global $wpdb;
		if ( isset( $_GET['view'] ) && $_GET['view'] === 'msg' ) { return self::view_message( (int) $_GET['id'] ); }
		self::head( 'Inbox' );
		$tab  = isset( $_GET['tab'] ) ? sanitize_key( $_GET['tab'] ) : 'drafts';
		$tabs = array(
			'drafts'      => array( 'Drafts to review', "m.direction='out' AND m.status='draft' AND m.kind='normal'" ),
			'followups'   => array( 'Follow-up drafts', "m.direction='out' AND m.status='draft' AND m.kind='followup'" ),
			'needs_human' => array( 'Needs Human', "m.direction='in' AND m.status='needs_human'" ),
			'sent'        => array( 'Sent', "m.direction='out' AND m.status='sent'" ),
			'all'         => array( 'All messages', "m.status<>'discarded'" ),
		);
		if ( ! isset( $tabs[ $tab ] ) ) { $tab = 'drafts'; }
		echo '<p class="ghs-tabs">';
		foreach ( $tabs as $k => $t ) {
			echo '<a class="' . ( $k === $tab ? 'cur' : '' ) . '" href="' . esc_url( self::url( 'ghs-crm-inbox', array( 'tab' => $k ) ) ) . '">' . esc_html( $t[0] ) . '</a>';
		}
		echo '</p>';
		$rows = $wpdb->get_results( 'SELECT m.*, c.name cname, c.email cemail FROM ' . GHS_CRM_Core::t( 'm' ) . ' m LEFT JOIN ' . GHS_CRM_Core::t( 'c' ) . ' c ON c.id=m.customer_id WHERE ' . $tabs[ $tab ][1] . ' ORDER BY m.id DESC LIMIT 100' );
		echo '<table class="widefat striped" style="max-width:980px"><thead><tr><th>Date</th><th>Customer</th><th>Subject</th><th>Status</th><th></th></tr></thead><tbody>';
		if ( ! $rows ) { echo '<tr><td colspan="5">Nothing here.</td></tr>'; }
		foreach ( $rows as $r ) {
			echo '<tr><td>' . esc_html( GHS_CRM_Core::local( $r->created_at ) ) . '</td><td>' . esc_html( ( $r->cname ?: $r->cemail ) ) . '<br><span class="ghs-note">' . ( $r->direction === 'in' ? 'received' : ( $r->kind === 'followup' ? 'follow-up' : 'our reply' ) ) . '</span></td><td>'
				. esc_html( $r->subject ) . '</td><td>' . self::badge( $r->status ) . '</td><td><a class="button" href="' . esc_url( self::url( 'ghs-crm-inbox', array( 'view' => 'msg', 'id' => $r->id ) ) ) . '">Open</a></td></tr>';
		}
		echo '</tbody></table></div>';
	}

	private static function view_message( $id ) {
		global $wpdb;
		$m = GHS_CRM_Core::get_message( $id );
		if ( ! $m ) { self::head( 'Message' ); echo '<p>Not found.</p></div>'; return; }
		$c = GHS_CRM_Core::get_customer( $m->customer_id );
		$inbound = null; $draft = null;
		if ( $m->direction === 'in' ) {
			$inbound = $m;
			$draft   = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . GHS_CRM_Core::t( 'm' ) . " WHERE parent_id=%d AND direction='out' AND status='draft' ORDER BY id DESC LIMIT 1", $m->id ) );
		} else {
			$draft   = $m;
			$inbound = $m->parent_id ? GHS_CRM_Core::get_message( $m->parent_id ) : null;
		}
		self::head( 'Message from ' . ( $c ? ( $c->name ?: $c->email ) : '?' ) );
		echo '<p><a href="' . esc_url( self::url( 'ghs-crm-inbox' ) ) . '">&larr; Back to Inbox</a>';
		if ( $c ) { echo ' &nbsp;|&nbsp; <a href="' . esc_url( self::url( 'ghs-crm-customers', array( 'view' => 'edit', 'id' => $c->id ) ) ) . '">Open customer record</a>'; }
		echo '</p>';
		if ( $inbound ) {
			echo '<div class="ghs-box"><h2>Customer wrote ' . self::badge( $inbound->status ) . '</h2><p><strong>' . esc_html( $inbound->subject ) . '</strong> <span class="ghs-note">' . esc_html( GHS_CRM_Core::local( $inbound->created_at ) ) . '</span></p><div class="ghs-msg">' . esc_html( $inbound->body ) . '</div>';
			if ( $inbound->ai_note ) { echo '<p class="ghs-note">AI note: ' . esc_html( $inbound->ai_note ) . '</p>'; }
			echo '</div>';
		}
		$editable = $draft && $draft->status === 'draft';
		if ( ! $draft && $m->direction === 'out' ) {
			echo '<div class="ghs-box"><h2>Sent ' . self::badge( 'sent' ) . '</h2><p><strong>' . esc_html( $m->subject ) . '</strong></p><div class="ghs-msg out">' . esc_html( $m->body ) . '</div></div></div>';
			return;
		}
		if ( $m->direction === 'out' && $m->status !== 'draft' ) {
			echo '<div class="ghs-box"><h2>Our reply ' . self::badge( $m->status ) . '</h2><p><strong>' . esc_html( $m->subject ) . '</strong></p><div class="ghs-msg out">' . esc_html( $m->body ) . '</div></div></div>';
			return;
		}
		$subject = $draft ? $draft->subject : ( $inbound ? ( preg_match( '/^re:/i', $inbound->subject ) ? $inbound->subject : 'Re: ' . $inbound->subject ) : '' );
		echo '<div class="ghs-box"><h2>' . ( $draft ? ( $draft->kind === 'followup' ? 'Follow-up draft' : 'AI draft reply' ) : 'Write your reply' ) . '</h2>';
		if ( $draft && $draft->ai_note ) { echo '<p class="ghs-note">Note: ' . esc_html( $draft->ai_note ) . '</p>'; }
		self::form_open( 'msg_action' );
		echo '<input type="hidden" name="draft_id" value="' . (int) ( $draft ? $draft->id : 0 ) . '"><input type="hidden" name="inbound_id" value="' . (int) ( $inbound ? $inbound->id : 0 ) . '"><input type="hidden" name="customer_id" value="' . (int) $m->customer_id . '">';
		echo '<p><input type="text" class="ghs-wide" name="subject" value="' . esc_attr( $subject ) . '"></p>';
		echo '<p><textarea class="ghs-wide" name="body" rows="12">' . esc_textarea( $draft ? $draft->body : '' ) . '</textarea></p>';
		echo '<p class="ghs-note">Your email signature from Settings is added automatically when sending. To: ' . esc_html( $c ? $c->email : '' ) . '</p>';
		echo '<button class="button button-primary" name="op" value="send">Send now</button> ';
		echo '<button class="button" name="op" value="save">Save draft</button> ';
		if ( $draft ) { echo '<button class="button" name="op" value="discard" onclick="return confirm(\'Discard this draft?\')">Discard draft</button> '; }
		if ( $inbound ) {
			echo '<button class="button" name="op" value="regenerate">Ask AI to try again</button> ';
			echo '<button class="button" name="op" value="handled">Mark handled (no reply)</button>';
		}
		echo '</form></div>';
		self::thread( $m->customer_id );
		echo '</div>';
	}

	private static function thread( $cid ) {
		echo '<div class="ghs-box"><h2>Conversation history</h2>';
		$rows = GHS_CRM_Core::customer_messages( $cid, 30 );
		if ( ! $rows ) { echo '<p>No messages.</p>'; }
		foreach ( $rows as $r ) {
			echo '<details style="margin:6px 0"><summary>' . ( $r->direction === 'in' ? '⬅ Customer' : '➡ Us' ) . ' – ' . esc_html( $r->subject ) . ' <span class="ghs-note">' . esc_html( GHS_CRM_Core::local( $r->created_at ) ) . '</span> ' . self::badge( $r->status ) . '</summary><div class="ghs-msg ' . ( $r->direction === 'out' ? 'out' : '' ) . '">' . esc_html( $r->body ) . '</div></details>';
		}
		echo '</div>';
	}

	public static function do_msg_action() {
		self::guard();
		$op       = sanitize_key( $_POST['op'] ?? '' );
		$draft_id = (int) ( $_POST['draft_id'] ?? 0 );
		$in_id    = (int) ( $_POST['inbound_id'] ?? 0 );
		$cid      = (int) ( $_POST['customer_id'] ?? 0 );
		$subject  = sanitize_text_field( wp_unslash( $_POST['subject'] ?? '' ) );
		$body     = sanitize_textarea_field( wp_unslash( $_POST['body'] ?? '' ) );
		$back     = $in_id ? self::url( 'ghs-crm-inbox', array( 'view' => 'msg', 'id' => $in_id ) ) : self::url( 'ghs-crm-customers', array( 'view' => 'edit', 'id' => $cid ) );
		$list     = self::url( 'ghs-crm-inbox' );

		if ( $op === 'discard' && $draft_id ) {
			GHS_CRM_Core::update_message( $draft_id, array( 'status' => 'discarded' ) );
			self::go( $list, 'Draft discarded.' );
		}
		if ( $op === 'handled' && $in_id ) {
			GHS_CRM_Core::update_message( $in_id, array( 'status' => 'handled' ) );
			self::go( $list, 'Marked as handled.' );
		}
		if ( $op === 'regenerate' && $in_id ) {
			if ( $draft_id ) { GHS_CRM_Core::update_message( $draft_id, array( 'status' => 'discarded' ) ); }
			GHS_CRM_Core::update_message( $in_id, array( 'status' => 'received', 'attempts' => 0 ) );
			GHS_CRM_AI::handle_inbound( GHS_CRM_Core::get_message( $in_id ) );
			self::go( $back, 'AI tried again – see the result below.' );
		}
		if ( $op === 'save' || $op === 'send' ) {
			if ( ! $draft_id ) {
				if ( ! $cid || trim( $body ) === '' ) { self::go( $back, 'Please write a message first.', 'error' ); }
				$draft_id = GHS_CRM_Core::add_draft( $cid, $subject ?: '(no subject)', $body, $in_id, 'normal', '', 'Written by you' );
			} else {
				GHS_CRM_Core::update_message( $draft_id, array( 'subject' => $subject, 'body' => $body ) );
			}
			if ( $op === 'save' ) { self::go( $back, 'Draft saved.' ); }
			$r = GHS_CRM_Core::send_draft( $draft_id, $subject, $body );
			if ( is_wp_error( $r ) ) { self::go( $back, $r->get_error_message(), 'error' ); }
			if ( $in_id ) { GHS_CRM_Core::update_message( $in_id, array( 'status' => 'handled' ) ); }
			self::go( $list, 'Email sent.' );
		}
		self::go( $list );
	}

	/* ---------- Customers ---------- */

	public static function page_customers() {
		global $wpdb;
		$ct = GHS_CRM_Core::t( 'c' );
		if ( isset( $_GET['view'] ) && $_GET['view'] === 'edit' ) { return self::view_customer( (int) $_GET['id'] ); }
		self::head( 'Customers' );
		$stage = isset( $_GET['stage'] ) ? sanitize_text_field( wp_unslash( $_GET['stage'] ) ) : '';
		$q     = isset( $_GET['q'] ) ? sanitize_text_field( wp_unslash( $_GET['q'] ) ) : '';
		$where = '1=1';
		if ( in_array( $stage, GHS_CRM_Core::$stages, true ) ) { $where .= $wpdb->prepare( ' AND stage=%s', $stage ); }
		if ( $q !== '' ) { $like = '%' . $wpdb->esc_like( $q ) . '%'; $where .= $wpdb->prepare( ' AND (name LIKE %s OR email LIKE %s OR company LIKE %s)', $like, $like, $like ); }
		$rows = $wpdb->get_results( "SELECT * FROM $ct WHERE $where ORDER BY updated_at DESC LIMIT 200" );
		echo '<form method="get"><input type="hidden" name="page" value="ghs-crm-customers"><select name="stage"><option value="">All stages</option>';
		foreach ( GHS_CRM_Core::$stages as $s ) { echo '<option ' . selected( $stage, $s, false ) . '>' . esc_html( $s ) . '</option>'; }
		echo '</select> <input type="search" name="q" value="' . esc_attr( $q ) . '" placeholder="Search name, email, company"> <button class="button">Filter</button></form><br>';
		echo '<table class="widefat striped" style="max-width:1100px"><thead><tr><th>Name</th><th>Email</th><th>Company</th><th>Country</th><th>Source</th><th>Stage</th><th>Last contact</th><th></th></tr></thead><tbody>';
		if ( ! $rows ) { echo '<tr><td colspan="8">No customers yet.</td></tr>'; }
		foreach ( $rows as $r ) {
			echo '<tr><td>' . esc_html( $r->name ?: '—' ) . '</td><td>' . esc_html( $r->email ) . '</td><td>' . esc_html( $r->company ) . '</td><td>' . esc_html( $r->country ) . '</td><td>' . esc_html( $r->source ) . '</td><td>' . esc_html( $r->stage ) . '</td><td>' . esc_html( GHS_CRM_Core::local( $r->last_inbound_at ?: $r->last_outbound_at ) ) . '</td><td><a class="button" href="' . esc_url( self::url( 'ghs-crm-customers', array( 'view' => 'edit', 'id' => $r->id ) ) ) . '">Open</a></td></tr>';
		}
		echo '</tbody></table>';
		echo '<div class="ghs-box"><h2>Add a customer manually</h2>';
		self::form_open( 'add_customer' );
		echo '<table class="ghs-form"><tr><td>Name</td><td><input type="text" name="name"></td></tr><tr><td>Email *</td><td><input type="email" name="email" required></td></tr><tr><td>Company</td><td><input type="text" name="company"></td></tr><tr><td>Country</td><td><input type="text" name="country"></td></tr></table><p><button class="button button-primary">Add customer</button></p></form></div></div>';
	}

	private static function view_customer( $id ) {
		$c = GHS_CRM_Core::get_customer( $id );
		self::head( 'Customer' );
		if ( ! $c ) { echo '<p>Not found.</p></div>'; return; }
		echo '<p><a href="' . esc_url( self::url( 'ghs-crm-customers' ) ) . '">&larr; All customers</a></p><div class="ghs-box"><h2>' . esc_html( $c->name ?: $c->email ) . '</h2>';
		self::form_open( 'save_customer' );
		echo '<input type="hidden" name="id" value="' . (int) $c->id . '"><table class="ghs-form">';
		$f = array( 'name' => 'Name', 'company' => 'Company', 'country' => 'Country', 'phone' => 'Phone' );
		foreach ( $f as $k => $l ) { echo '<tr><td>' . esc_html( $l ) . '</td><td><input type="text" name="' . esc_attr( $k ) . '" value="' . esc_attr( $c->$k ) . '"></td></tr>'; }
		echo '<tr><td>Email</td><td><input type="email" name="email" value="' . esc_attr( $c->email ) . '"></td></tr>';
		echo '<tr><td>Source</td><td>' . esc_html( $c->source ) . '</td></tr><tr><td>Stage</td><td><select name="stage">';
		foreach ( GHS_CRM_Core::$stages as $s ) { echo '<option ' . selected( $c->stage, $s, false ) . '>' . esc_html( $s ) . '</option>'; }
		echo '</select></td></tr><tr><td>Follow-ups sent</td><td>' . (int) $c->followup_count . ' of ' . (int) GHS_CRM_Core::get( 'followup_max' ) . '</td></tr>';
		echo '<tr><td style="vertical-align:top">Notes</td><td><textarea name="notes" rows="6" class="ghs-wide">' . esc_textarea( $c->notes ) . '</textarea></td></tr></table>';
		echo '<p><button class="button button-primary">Save customer</button></p></form>';
		self::form_open( 'delete_customer', 'onsubmit="return confirm(\'Delete this customer and ALL their messages?\')"' );
		echo '<input type="hidden" name="id" value="' . (int) $c->id . '"><button class="button-link-delete">Delete customer</button></form></div>';

		echo '<div class="ghs-box"><h2>Send a new email to this customer</h2>';
		self::form_open( 'msg_action' );
		echo '<input type="hidden" name="customer_id" value="' . (int) $c->id . '"><input type="hidden" name="draft_id" value="0"><input type="hidden" name="inbound_id" value="0">';
		echo '<p><input type="text" class="ghs-wide" name="subject" placeholder="Subject"></p><p><textarea class="ghs-wide" name="body" rows="7" placeholder="Message"></textarea></p>';
		echo '<button class="button button-primary" name="op" value="send">Send now</button> <button class="button" name="op" value="save">Save as draft</button></form></div>';
		self::thread( $c->id );
		echo '</div>';
	}

	public static function do_save_customer() {
		self::guard();
		global $wpdb;
		$id    = (int) $_POST['id'];
		$stage = sanitize_text_field( wp_unslash( $_POST['stage'] ?? '' ) );
		$email = strtolower( sanitize_email( wp_unslash( $_POST['email'] ?? '' ) ) );
		$data  = array(
			'name'       => sanitize_text_field( wp_unslash( $_POST['name'] ?? '' ) ),
			'company'    => sanitize_text_field( wp_unslash( $_POST['company'] ?? '' ) ),
			'country'    => sanitize_text_field( wp_unslash( $_POST['country'] ?? '' ) ),
			'phone'      => sanitize_text_field( wp_unslash( $_POST['phone'] ?? '' ) ),
			'notes'      => sanitize_textarea_field( wp_unslash( $_POST['notes'] ?? '' ) ),
			'stage'      => in_array( $stage, GHS_CRM_Core::$stages, true ) ? $stage : 'New Inquiry',
			'updated_at' => GHS_CRM_Core::now(),
		);
		if ( is_email( $email ) ) { $data['email'] = $email; }
		$wpdb->suppress_errors( true );
		$ok = $wpdb->update( GHS_CRM_Core::t( 'c' ), $data, array( 'id' => $id ) );
		$wpdb->suppress_errors( false );
		self::go( self::url( 'ghs-crm-customers', array( 'view' => 'edit', 'id' => $id ) ), $ok === false ? 'Could not save (is that email used by another customer?).' : 'Customer saved.', $ok === false ? 'error' : 'success' );
	}

	public static function do_add_customer() {
		self::guard();
		$id = GHS_CRM_Core::upsert_customer( array(
			'name' => wp_unslash( $_POST['name'] ?? '' ), 'email' => wp_unslash( $_POST['email'] ?? '' ),
			'company' => wp_unslash( $_POST['company'] ?? '' ), 'country' => wp_unslash( $_POST['country'] ?? '' ), 'source' => 'Manual',
		) );
		self::go( $id ? self::url( 'ghs-crm-customers', array( 'view' => 'edit', 'id' => $id ) ) : self::url( 'ghs-crm-customers' ), $id ? 'Customer added.' : 'Please enter a valid email.', $id ? 'success' : 'error' );
	}

	public static function do_delete_customer() {
		self::guard();
		global $wpdb;
		$id = (int) $_POST['id'];
		$wpdb->delete( GHS_CRM_Core::t( 'm' ), array( 'customer_id' => $id ) );
		$wpdb->delete( GHS_CRM_Core::t( 'c' ), array( 'id' => $id ) );
		self::go( self::url( 'ghs-crm-customers' ), 'Customer deleted.' );
	}

	/* ---------- Knowledge Base ---------- */

	public static function page_kb() {
		self::head( 'Knowledge Base' );
		echo '<p style="max-width:800px">This is the <strong>only</strong> information the AI is allowed to use when writing replies. Write clearly and include numbers. Anything not written here (for example exact prices) will be marked <em>Needs Human</em>. You can edit this any time.</p>';
		$kb = GHS_CRM_Core::kb();
		self::form_open( 'save_kb' );
		foreach ( GHS_CRM_Core::kb_fields() as $k => $label ) {
			echo '<div class="ghs-box"><h2>' . esc_html( $label ) . '</h2><textarea class="ghs-wide" rows="' . ( $k === 'faqs' || $k === 'products' ? 10 : 5 ) . '" name="kb[' . esc_attr( $k ) . ']">' . esc_textarea( isset( $kb[ $k ] ) ? $kb[ $k ] : '' ) . '</textarea></div>';
		}
		echo '<p><button class="button button-primary button-hero">Save Knowledge Base</button></p></form></div>';
	}

	public static function do_save_kb() {
		self::guard();
		$in  = isset( $_POST['kb'] ) ? (array) wp_unslash( $_POST['kb'] ) : array();
		$out = array();
		foreach ( GHS_CRM_Core::kb_fields() as $k => $l ) { $out[ $k ] = isset( $in[ $k ] ) ? sanitize_textarea_field( $in[ $k ] ) : ''; }
		update_option( GHS_CRM_Core::KB_OPT, $out, false );
		self::go( self::url( 'ghs-crm-kb' ), 'Knowledge Base saved.' );
	}

	/* ---------- Settings ---------- */

	private static function row( $label, $name, $type = 'text', $help = '' ) {
		$val = $type === 'password' ? '' : GHS_CRM_Core::get( $name );
		$ph  = '';
		if ( $type === 'password' && GHS_CRM_Core::has_secret( $name ) ) { $ph = '•••••••• saved (leave blank to keep)'; }
		echo '<tr><th>' . esc_html( $label ) . '</th><td><input type="' . esc_attr( $type ) . '" name="s[' . esc_attr( $name ) . ']" value="' . esc_attr( $val ) . '" placeholder="' . esc_attr( $ph ) . '" autocomplete="off">';
		if ( $help ) { echo '<br><span class="ghs-note">' . wp_kses_post( $help ) . '</span>'; }
		echo '</td></tr>';
	}

	public static function page_settings() {
		self::head( 'Settings' );
		self::form_open( 'save_settings' );
		echo '<div class="ghs-box"><h2>1. OpenAI</h2><table class="form-table ghs-form">';
		self::row( 'OpenAI API key', 'openai_key', 'password', 'Starts with sk-… Get it at platform.openai.com/api-keys' );
		self::row( 'Model', 'openai_model', 'text', 'Default <code>gpt-4o-mini</code> (cheap and good). Leave as is unless you know otherwise.' );
		echo '</table></div>';

		echo '<div class="ghs-box"><h2>2. Email – receiving (IMAP)</h2><table class="form-table ghs-form">';
		self::row( 'IMAP server', 'imap_host' );
		self::row( 'IMAP port', 'imap_port', 'number' );
		self::row( 'Email address', 'imap_user', 'email', 'The full Hostinger mailbox, e.g. sales@ghscustomgear.com' );
		self::row( 'Email password', 'imap_pass', 'password', 'Stored encrypted. Never shown again.' );
		self::row( 'Only read emails from this date', 'imap_since', 'date', 'Older emails are ignored so the AI does not reply to your old mail. Default = the day you installed.' );
		echo '</table></div>';

		echo '<div class="ghs-box"><h2>3. Email – sending (SMTP)</h2><table class="form-table ghs-form">';
		self::row( 'SMTP server', 'smtp_host' );
		self::row( 'SMTP port', 'smtp_port', 'number' );
		self::row( 'SMTP username', 'smtp_user', 'email', 'Leave blank to use the same email address as above.' );
		self::row( 'SMTP password', 'smtp_pass', 'password', 'Leave blank to use the same password as above.' );
		self::row( '"From" name', 'from_name' );
		echo '<tr><th>Signature</th><td><textarea name="s[signature]" rows="5" style="width:340px">' . esc_textarea( GHS_CRM_Core::get( 'signature' ) ) . '</textarea></td></tr>';
		echo '<tr><th>Send me a copy</th><td><label><input type="checkbox" name="s[bcc_self]" value="1" ' . checked( (bool) GHS_CRM_Core::get( 'bcc_self' ), true, false ) . '> BCC every sent email to my mailbox (so it also appears in your webmail)</label></td></tr>';
		echo '</table></div>';

		echo '<div class="ghs-box"><h2>4. Approval and auto-send</h2><table class="form-table">';
		echo '<tr><th>Approval mode</th><td><label><input type="checkbox" name="s[approval_mode]" value="1" ' . checked( (bool) GHS_CRM_Core::get( 'approval_mode' ), true, false ) . '> ON – AI saves replies as drafts for me to review (recommended)</label><br><span class="ghs-note">If you turn this OFF, every AI answer is sent automatically. “Needs Human” emails are never sent automatically.</span></td></tr>';
		echo '<tr><th>Auto-send simple topics</th><td><label><input type="checkbox" name="s[auto_send_simple]" value="1" ' . checked( (bool) GHS_CRM_Core::get( 'auto_send_simple' ), true, false ) . '> Even with approval mode ON, send automatically when the customer ONLY asks about these topics:</label><br>';
		$sel = (array) GHS_CRM_Core::get( 'auto_topics' );
		foreach ( GHS_CRM_Core::topic_labels() as $k => $l ) {
			echo '<label style="margin-right:14px"><input type="checkbox" name="s[auto_topics][]" value="' . esc_attr( $k ) . '" ' . checked( in_array( $k, $sel, true ), true, false ) . '> ' . esc_html( $l ) . '</label>';
		}
		echo '</td></tr></table></div>';

		echo '<div class="ghs-box"><h2>5. Follow-ups</h2><table class="form-table ghs-form">';
		self::row( 'Follow up after (days)', 'followup_days', 'number', 'If the customer does not reply for this many days, a follow-up <strong>draft</strong> is created. Follow-ups are always drafts – never auto-sent.' );
		echo '<tr><th>Maximum follow-ups</th><td><select name="s[followup_max]">';
		foreach ( array( 0, 1, 2 ) as $n ) { echo '<option value="' . $n . '" ' . selected( (int) GHS_CRM_Core::get( 'followup_max' ), $n, false ) . '>' . $n . '</option>'; }
		echo '</select> <span class="ghs-note">(2 is the maximum)</span></td></tr></table></div>';

		echo '<p><button class="button button-primary button-hero">Save Settings</button></p></form>';

		echo '<div class="ghs-box"><h2>Test your connections</h2><p>Save settings first, then test:</p>';
		foreach ( array( 'imap' => 'Test email receiving (IMAP)', 'smtp' => 'Test email sending (SMTP)', 'ai' => 'Test OpenAI' ) as $k => $l ) {
			self::form_open( 'test', 'style="display:inline-block;margin-right:8px"' );
			echo '<input type="hidden" name="what" value="' . esc_attr( $k ) . '"><button class="button">' . esc_html( $l ) . '</button></form>';
		}
		echo '</div>';

		$key = (string) GHS_CRM_Core::get( 'cron_key' );
		$url = home_url( '/?ghs_crm_cron=' . $key );
		echo '<div class="ghs-box"><h2>Real cron job (check email every 5 minutes)</h2>';
		echo '<p>WP-Cron only runs when someone visits your site. To make it reliable, add this in Hostinger hPanel &rarr; Advanced &rarr; Cron Jobs (type: Custom), schedule <code>*/5 * * * *</code>, command:</p>';
		echo '<p><code style="user-select:all;display:block;padding:8px;background:#f6f7f7">curl -s "' . esc_html( $url ) . '" &gt; /dev/null 2&gt;&amp;1</code></p>';
		echo '<p class="ghs-note">Keep this URL secret – it is your private key. See SETUP-GUIDE.txt for full steps.</p></div></div>';
	}

	public static function do_save_settings() {
		self::guard();
		$in  = isset( $_POST['s'] ) ? (array) wp_unslash( $_POST['s'] ) : array();
		$old = get_option( GHS_CRM_Core::OPT, array() );
		$new = $old;
		foreach ( array( 'openai_model', 'imap_host', 'smtp_host', 'from_name', 'imap_user', 'smtp_user' ) as $k ) {
			$new[ $k ] = isset( $in[ $k ] ) ? sanitize_text_field( $in[ $k ] ) : '';
		}
		foreach ( array( 'imap_port', 'smtp_port', 'followup_days' ) as $k ) { $new[ $k ] = isset( $in[ $k ] ) ? absint( $in[ $k ] ) : 0; }
		$new['followup_max'] = min( 2, absint( isset( $in['followup_max'] ) ? $in['followup_max'] : 2 ) );
		$new['imap_since']   = isset( $in['imap_since'] ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $in['imap_since'] ) ? $in['imap_since'] : ( $old['imap_since'] ?? gmdate( 'Y-m-d' ) );
		$new['signature']    = isset( $in['signature'] ) ? sanitize_textarea_field( $in['signature'] ) : '';
		foreach ( array( 'approval_mode', 'auto_send_simple', 'bcc_self' ) as $k ) { $new[ $k ] = empty( $in[ $k ] ) ? 0 : 1; }
		$topics = isset( $in['auto_topics'] ) ? (array) $in['auto_topics'] : array();
		$new['auto_topics'] = array_values( array_intersect( array_map( 'sanitize_key', $topics ), array_keys( GHS_CRM_Core::topic_labels() ) ) );
		foreach ( array( 'openai_key', 'imap_pass', 'smtp_pass' ) as $k ) {
			if ( isset( $in[ $k ] ) && trim( $in[ $k ] ) !== '' ) { $new[ $k ] = GHS_CRM_Core::encrypt( trim( $in[ $k ] ) ); }
		}
		if ( ( $old['imap_user'] ?? '' ) !== $new['imap_user'] || ( $old['imap_since'] ?? '' ) !== $new['imap_since'] ) { delete_option( 'ghs_crm_imap_last_uid' ); }
		update_option( GHS_CRM_Core::OPT, $new );
		self::go( self::url( 'ghs-crm-settings' ), 'Settings saved.' );
	}

	public static function do_test() {
		self::guard();
		$w = sanitize_key( $_POST['what'] ?? '' );
		$r = $w === 'imap' ? GHS_CRM_Mail::test_imap() : ( $w === 'smtp' ? GHS_CRM_Mail::test_smtp() : GHS_CRM_AI::test() );
		self::go( self::url( 'ghs-crm-settings' ), is_wp_error( $r ) ? $r->get_error_message() : $r, is_wp_error( $r ) ? 'error' : 'success' );
	}
}
