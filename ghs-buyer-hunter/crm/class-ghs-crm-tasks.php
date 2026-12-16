<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class GHS_CRM_Tasks {

	const TZ = 'Asia/Karachi'; // Pakistan time (UTC+5, DST nahi).

	public static function add( $customer_id, $title, $note, $due, $owner, $auto_key = '' ) {
		global $wpdb;
		$t = GHS_CRM_DB::table_tasks();
		if ( '' !== $auto_key && $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$t} WHERE auto_key = %s LIMIT 1", $auto_key ) ) ) {
			return 0; // Same auto task dobara nahi banta.
		}
		$wpdb->insert( $t, array(
			'customer_id' => (int) $customer_id,
			'title'       => sanitize_text_field( $title ),
			'note'        => sanitize_textarea_field( $note ),
			'due_date'    => $due,
			'owner'       => in_array( $owner, GHS_CRM_Customers::OWNERS, true ) ? $owner : 'Shafay',
			'auto_key'    => $auto_key,
			'created_at'  => current_time( 'mysql' ),
		) );
		$id = (int) $wpdb->insert_id;
		if ( $id && $customer_id ) {
			GHS_CRM_Customers::add_event( $customer_id, 'task', 'Task: ' . $title, 'Due ' . $due );
		}
		return $id;
	}

	public static function today() {
		return current_time( 'Y-m-d' );
	}

	public static function open_tasks( $where = '', $args = array() ) {
		global $wpdb;
		$sql = 'SELECT t.*, c.company, c.email FROM ' . GHS_CRM_DB::table_tasks() . ' t LEFT JOIN ' . GHS_CRM_DB::table_customers() . " c ON c.id = t.customer_id WHERE t.status = 'open' {$where} ORDER BY t.due_date ASC, t.id ASC LIMIT 300";
		return $wpdb->get_results( $args ? $wpdb->prepare( $sql, $args ) : $sql ); // phpcs:ignore
	}

	/** Aaj + guzre hue tasks (dashboard bhi yehi use karega). */
	public static function due_now() {
		return self::open_tasks( 'AND t.due_date <= %s', array( self::today() ) );
	}

	private static function blocked( $customer_id ) {
		$c = GHS_CRM_Customers::get( $customer_id );
		return ! $c || in_array( $c->status, array( 'unsubscribed', 'lost' ), true );
	}

	/** Teen auto rules. Unsubscribed/Lost customers ke liye kuch nahi banta. */
	public static function run_auto() {
		global $wpdb;
		$now   = current_time( 'timestamp' );
		$today = self::today();
		$mt    = GHS_CRM_DB::table_messages();

		// 1) Quote 3 din pehle bheja, us ke baad customer ka reply nahi.
		$cut = gmdate( 'Y-m-d H:i:s', $now - 3 * DAY_IN_SECONDS );
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . GHS_CRM_DB::table_quotes() . " WHERE status = 'sent' AND sent_at IS NOT NULL AND sent_at <= %s", $cut ) ) as $q ) {
			if ( self::blocked( $q->customer_id ) ) {
				continue;
			}
			$replied = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$mt} WHERE customer_id = %d AND direction = 'in' AND created_at > %s LIMIT 1", $q->customer_id, $q->sent_at ) );
			if ( ! $replied ) {
				$c = GHS_CRM_Customers::get( $q->customer_id );
				self::add( $q->customer_id, 'Follow up: quote ' . GHS_CRM_Quotes::number( $q->id ) . ' (no reply in 3 days)', 'Quote sent ' . $q->sent_at, $today, $c->owner, 'quote3:' . $q->id );
			}
		}

		// 2) Sample 7 din pehle bheja (deal "Sample sent" mein 7+ din se).
		$cut = gmdate( 'Y-m-d H:i:s', $now - 7 * DAY_IN_SECONDS );
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . GHS_CRM_DB::table_deals() . " WHERE stage = 'sample_sent' AND updated_at <= %s", $cut ) ) as $d ) {
			if ( self::blocked( $d->customer_id ) ) {
				continue;
			}
			self::add( $d->customer_id, 'Follow up: sample sent 7 days ago', 'Deal: ' . $d->products . '. Poochhein sample kaisa laga.', $today, $d->owner, 'sample7:' . $d->id );
		}

		// 3) Customer ne reply kiya, 24 ghante mein kisi ne jawab nahi diya.
		$cut = gmdate( 'Y-m-d H:i:s', $now - DAY_IN_SECONDS );
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$mt} WHERE direction = 'in' AND status = 'new' AND created_at <= %s", $cut ) ) as $m ) {
			if ( self::blocked( $m->customer_id ) || in_array( $m->intent, array( 'unsubscribe', 'not_interested' ), true ) ) {
				continue;
			}
			$c = GHS_CRM_Customers::get( $m->customer_id );
			self::add( $m->customer_id, 'Reply waiting 24h: ' . ( $m->subject ?: '(no subject)' ), 'Customer ke reply ka jawab abhi tak nahi gaya. CRM > Inbox dekhein.', $today, $c->owner, 'reply24:' . $m->id );
		}
	}

	/* ---------- Daily summary ---------- */
	public static function next_nine_am() {
		$tz  = new DateTimeZone( self::TZ );
		$run = new DateTime( 'today 09:00', $tz );
		if ( $run->getTimestamp() <= time() ) {
			$run->modify( '+1 day' );
		}
		return $run->getTimestamp();
	}

	public static function ensure_daily_schedule() {
		if ( ! wp_next_scheduled( 'ghs_crm_daily_summary' ) ) {
			wp_schedule_single_event( self::next_nine_am(), 'ghs_crm_daily_summary' );
		}
	}

	public static function summary_body() {
		global $wpdb;
		$lines = array( 'GHS CRM - Daily summary (' . current_time( 'Y-m-d' ) . ')', '' );
		$tasks = self::due_now();
		$lines[] = 'TASKS DUE TODAY / OVERDUE (' . count( $tasks ) . ')';
		foreach ( $tasks as $t ) {
			$lines[] = '- [' . $t->owner . '] ' . $t->title . ' | ' . ( $t->company ?: $t->email ) . ' | due ' . $t->due_date;
		}
		if ( ! $tasks ) {
			$lines[] = '- Kuch nahi.';
		}
		$mt   = GHS_CRM_DB::table_messages();
		$news = $wpdb->get_results( "SELECT m.*, c.company, c.email FROM {$mt} m LEFT JOIN " . GHS_CRM_DB::table_customers() . " c ON c.id = m.customer_id WHERE m.direction = 'in' AND m.status = 'new' ORDER BY m.created_at DESC LIMIT 50" );
		$lines[] = '';
		$lines[] = 'NEW REPLIES WAITING (' . count( $news ) . ')';
		foreach ( $news as $m ) {
			$lines[] = '- ' . ( $m->company ?: $m->email ) . ': ' . ( $m->subject ?: '(no subject)' ) . ( $m->intent ? ' [' . $m->intent . ']' : '' );
		}
		if ( ! $news ) {
			$lines[] = '- Kuch nahi.';
		}
		$dr = (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . GHS_CRM_DB::table_drafts() . " WHERE status = 'draft'" );
		$lines[] = '';
		$lines[] = 'AI DRAFTS WAITING FOR APPROVAL: ' . $dr;
		$lines[] = '';
		$lines[] = 'Open CRM: ' . admin_url( 'admin.php?page=ghs-crm-tasks' );
		return implode( "\n", $lines );
	}

	public static function send_summary() {
		$to = sanitize_email( get_option( 'ghs_crm_summary_email', '' ) );
		if ( ! is_email( $to ) ) {
			return false;
		}
		return wp_mail( $to, 'GHS CRM - Today (' . current_time( 'Y-m-d' ) . ')', self::summary_body(), array( 'From: GHS Custom Gear <info@ghscustomgear.com>', 'Content-Type: text/plain; charset=UTF-8' ) );
	}

	public static function daily_summary() {
		if ( get_option( 'ghs_crm_summary_enabled', 1 ) ) {
			self::run_auto();
			self::send_summary();
		}
		wp_schedule_single_event( self::next_nine_am(), 'ghs_crm_daily_summary' ); // Agle din ke liye.
	}
}
