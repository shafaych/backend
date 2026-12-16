<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Settings, encryption, database, customers, messages, cron runner.
 */
class GHS_CRM_Core {

	const OPT    = 'ghs_crm_settings';
	const KB_OPT = 'ghs_crm_kb';

	public static $stages = array( 'New Inquiry', 'Quote Sent', 'Sample Order', 'Bulk Order', 'Lost' );

	/* ---------- setup ---------- */

	public static function init() {
		add_filter( 'cron_schedules', array( __CLASS__, 'cron_schedules' ) );
		add_action( 'ghs_crm_poll', array( __CLASS__, 'run' ) );
		add_action( 'ghs_crm_run_once', array( __CLASS__, 'run' ) );
		add_action( 'init', array( __CLASS__, 'maybe_schedule' ) );
		add_action( 'init', array( __CLASS__, 'maybe_external_cron' ), 1 );
		if ( get_option( 'ghs_crm_db_version' ) !== GHS_CRM_VERSION ) {
			self::create_tables();
		}
		$s = get_option( self::OPT, array() );
		if ( empty( $s['cron_key'] ) ) {
			$s['cron_key'] = wp_generate_password( 32, false );
			if ( empty( $s['imap_since'] ) ) { $s['imap_since'] = gmdate( 'Y-m-d' ); }
			update_option( self::OPT, $s );
		}
	}

	public static function cron_schedules( $s ) {
		$s['ghs_five_min'] = array( 'interval' => 300, 'display' => 'Every 5 minutes (GHS Smart CRM)' );
		return $s;
	}

	public static function maybe_schedule() {
		if ( ! wp_next_scheduled( 'ghs_crm_poll' ) ) {
			wp_schedule_event( time() + 60, 'ghs_five_min', 'ghs_crm_poll' );
		}
	}

	public static function activate() {
		self::create_tables();
		add_filter( 'cron_schedules', array( __CLASS__, 'cron_schedules' ) );
		if ( ! wp_next_scheduled( 'ghs_crm_poll' ) ) {
			wp_schedule_event( time() + 60, 'ghs_five_min', 'ghs_crm_poll' );
		}
		$s = get_option( self::OPT, array() );
		if ( empty( $s['cron_key'] ) ) {
			$s['cron_key'] = wp_generate_password( 32, false );
		}
		if ( empty( $s['imap_since'] ) ) {
			$s['imap_since'] = gmdate( 'Y-m-d' );
		}
		update_option( self::OPT, $s );
	}

	public static function deactivate() {
		wp_clear_scheduled_hook( 'ghs_crm_poll' );
	}

	public static function t( $k ) {
		global $wpdb;
		return $wpdb->prefix . ( $k === 'c' ? 'ghs_customers' : 'ghs_messages' );
	}

	public static function create_tables() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$cs = $wpdb->get_charset_collate();
		$c  = self::t( 'c' );
		$m  = self::t( 'm' );
		dbDelta( "CREATE TABLE $c (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  name varchar(190) NOT NULL DEFAULT '',
  email varchar(190) NOT NULL DEFAULT '',
  company varchar(190) NOT NULL DEFAULT '',
  country varchar(100) NOT NULL DEFAULT '',
  phone varchar(60) NOT NULL DEFAULT '',
  source varchar(60) NOT NULL DEFAULT '',
  stage varchar(40) NOT NULL DEFAULT 'New Inquiry',
  notes longtext,
  followup_count tinyint(3) unsigned NOT NULL DEFAULT 0,
  last_inbound_at datetime DEFAULT NULL,
  last_outbound_at datetime DEFAULT NULL,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY email (email),
  KEY stage (stage)
) $cs;" );
		dbDelta( "CREATE TABLE $m (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  customer_id bigint(20) unsigned NOT NULL DEFAULT 0,
  direction varchar(3) NOT NULL DEFAULT 'in',
  kind varchar(10) NOT NULL DEFAULT 'normal',
  subject varchar(255) NOT NULL DEFAULT '',
  body longtext,
  message_id varchar(255) NOT NULL DEFAULT '',
  in_reply_to varchar(255) NOT NULL DEFAULT '',
  status varchar(20) NOT NULL DEFAULT 'received',
  topics varchar(255) NOT NULL DEFAULT '',
  ai_note text,
  parent_id bigint(20) unsigned NOT NULL DEFAULT 0,
  attempts tinyint(3) unsigned NOT NULL DEFAULT 0,
  created_at datetime NOT NULL,
  sent_at datetime DEFAULT NULL,
  PRIMARY KEY  (id),
  KEY customer_id (customer_id),
  KEY status (status),
  KEY message_id (message_id(100))
) $cs;" );
		update_option( 'ghs_crm_db_version', GHS_CRM_VERSION );
	}

	/* ---------- settings ---------- */

	public static function defaults() {
		return array(
			'openai_model'     => 'gpt-4o-mini',
			'imap_host'        => 'imap.hostinger.com',
			'imap_port'        => 993,
			'smtp_host'        => 'smtp.hostinger.com',
			'smtp_port'        => 465,
			'from_name'        => 'GHS Custom Gear',
			'signature'        => "Best regards,\nGHS Custom Gear\nSialkot, Pakistan\nwww.ghscustomgear.com",
			'approval_mode'    => 1,
			'auto_send_simple' => 0,
			'auto_topics'      => array( 'moq', 'sample_time', 'production_time' ),
			'followup_days'    => 4,
			'followup_max'     => 2,
			'bcc_self'         => 0,
		);
	}

	public static function get( $key ) {
		$s = get_option( self::OPT, array() );
		if ( isset( $s[ $key ] ) && $s[ $key ] !== '' ) { return $s[ $key ]; }
		$d = self::defaults();
		return isset( $d[ $key ] ) ? $d[ $key ] : '';
	}

	public static function secret( $key ) {
		$s = get_option( self::OPT, array() );
		return ! empty( $s[ $key ] ) ? self::decrypt( $s[ $key ] ) : '';
	}

	public static function has_secret( $key ) {
		$s = get_option( self::OPT, array() );
		return ! empty( $s[ $key ] );
	}

	public static function kb() {
		return (array) get_option( self::KB_OPT, array() );
	}

	public static function kb_fields() {
		return array(
			'company'         => 'Company overview',
			'products'        => 'Products we make',
			'moq'             => 'Minimum order quantity (MOQ)',
			'sample_fee'      => 'Sample fees',
			'sample_time'     => 'Sample time',
			'production_time' => 'Production time',
			'shipping'        => 'Shipping',
			'payment'         => 'Payment terms',
			'faqs'            => 'FAQs (question and answer pairs)',
			'other'           => 'Other info (customization, certifications, etc.)',
		);
	}

	public static function topic_labels() {
		return array(
			'moq'             => 'MOQ',
			'sample_time'     => 'Sample time',
			'production_time' => 'Production time',
			'sample_fee'      => 'Sample fees',
			'shipping'        => 'Shipping',
			'payment'         => 'Payment terms',
			'products'        => 'Products',
		);
	}

	/* ---------- encryption (AES-256-CBC + HMAC, key derived from WP salts) ---------- */

	private static function key() {
		return hash( 'sha256', wp_salt( 'auth' ) . 'ghs_crm', true );
	}

	public static function encrypt( $plain ) {
		if ( $plain === '' || ! function_exists( 'openssl_encrypt' ) ) { return ''; }
		$iv  = random_bytes( 16 );
		$c   = openssl_encrypt( $plain, 'aes-256-cbc', self::key(), OPENSSL_RAW_DATA, $iv );
		$mac = hash_hmac( 'sha256', $iv . $c, self::key(), true );
		return base64_encode( $iv . $mac . $c );
	}

	public static function decrypt( $enc ) {
		$raw = base64_decode( (string) $enc, true );
		if ( ! $raw || strlen( $raw ) < 64 ) { return ''; }
		$iv  = substr( $raw, 0, 16 );
		$mac = substr( $raw, 16, 32 );
		$c   = substr( $raw, 48 );
		if ( ! hash_equals( hash_hmac( 'sha256', $iv . $c, self::key(), true ), $mac ) ) { return ''; }
		$p = openssl_decrypt( $c, 'aes-256-cbc', self::key(), OPENSSL_RAW_DATA, $iv );
		return $p === false ? '' : $p;
	}

	/* ---------- customers ---------- */

	public static function now() { return gmdate( 'Y-m-d H:i:s' ); }

	public static function local( $utc ) {
		return $utc ? get_date_from_gmt( $utc, 'd M Y, H:i' ) : '—';
	}

	public static function get_customer( $id ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::t( 'c' ) . ' WHERE id=%d', $id ) );
	}

	/** Create or update a customer by email. Returns customer id (0 on failure). */
	public static function upsert_customer( $d ) {
		global $wpdb;
		$t     = self::t( 'c' );
		$email = strtolower( sanitize_email( isset( $d['email'] ) ? $d['email'] : '' ) );
		if ( ! is_email( $email ) ) { return 0; }
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $t WHERE email=%s", $email ) );
		$now = self::now();
		$clean = function ( $k ) use ( $d ) { return isset( $d[ $k ] ) ? sanitize_text_field( $d[ $k ] ) : ''; };
		if ( $row ) {
			$upd = array();
			foreach ( array( 'name', 'company', 'country', 'phone' ) as $f ) {
				if ( $row->$f === '' && $clean( $f ) !== '' ) { $upd[ $f ] = $clean( $f ); }
			}
			if ( ! empty( $d['notes'] ) ) {
				$upd['notes'] = trim( $row->notes . "\n" . sanitize_textarea_field( $d['notes'] ) );
			}
			if ( $upd ) {
				$upd['updated_at'] = $now;
				$wpdb->update( $t, $upd, array( 'id' => $row->id ) );
			}
			return (int) $row->id;
		}
		$stage = isset( $d['stage'] ) && in_array( $d['stage'], self::$stages, true ) ? $d['stage'] : 'New Inquiry';
		$wpdb->insert( $t, array(
			'name'       => $clean( 'name' ),
			'email'      => $email,
			'company'    => $clean( 'company' ),
			'country'    => $clean( 'country' ),
			'phone'      => $clean( 'phone' ),
			'source'     => $clean( 'source' ) ?: 'Manual',
			'stage'      => $stage,
			'notes'      => isset( $d['notes'] ) ? sanitize_textarea_field( $d['notes'] ) : '',
			'created_at' => $now,
			'updated_at' => $now,
		) );
		return (int) $wpdb->insert_id;
	}

	/* ---------- messages ---------- */

	public static function get_message( $id ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::t( 'm' ) . ' WHERE id=%d', $id ) );
	}

	public static function customer_messages( $cid, $limit = 200 ) {
		global $wpdb;
		return $wpdb->get_results( $wpdb->prepare(
			'SELECT * FROM ' . self::t( 'm' ) . " WHERE customer_id=%d AND status<>'discarded' ORDER BY id DESC LIMIT %d", $cid, $limit ) );
	}

	/** Store an incoming message. Returns message id, or 0 if it is a duplicate. */
	public static function add_inbound( $cid, $subject, $body, $message_id = '', $in_reply_to = '' ) {
		global $wpdb;
		$t = self::t( 'm' );
		if ( $message_id !== '' ) {
			$dup = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $t WHERE message_id=%s AND direction='in'", $message_id ) );
			if ( $dup ) { return 0; }
		}
		$now = self::now();
		$wpdb->insert( $t, array(
			'customer_id' => $cid,
			'direction'   => 'in',
			'subject'     => mb_substr( sanitize_text_field( $subject ), 0, 250 ),
			'body'        => sanitize_textarea_field( $body ),
			'message_id'  => substr( $message_id, 0, 250 ),
			'in_reply_to' => substr( $in_reply_to, 0, 250 ),
			'status'      => 'received',
			'created_at'  => $now,
		) );
		$id = (int) $wpdb->insert_id;
		// Customer wrote: reset follow-ups and cancel pending follow-up drafts.
		$wpdb->update( self::t( 'c' ), array( 'last_inbound_at' => $now, 'followup_count' => 0, 'updated_at' => $now ), array( 'id' => $cid ) );
		$wpdb->query( $wpdb->prepare( "UPDATE $t SET status='discarded' WHERE customer_id=%d AND kind='followup' AND status='draft'", $cid ) );
		return $id;
	}

	public static function add_draft( $cid, $subject, $body, $parent_id = 0, $kind = 'normal', $topics = '', $note = '' ) {
		global $wpdb;
		$wpdb->insert( self::t( 'm' ), array(
			'customer_id' => $cid,
			'direction'   => 'out',
			'kind'        => $kind,
			'subject'     => mb_substr( sanitize_text_field( $subject ), 0, 250 ),
			'body'        => sanitize_textarea_field( $body ),
			'status'      => 'draft',
			'topics'      => $topics,
			'ai_note'     => $note,
			'parent_id'   => $parent_id,
			'created_at'  => self::now(),
		) );
		return (int) $wpdb->insert_id;
	}

	public static function update_message( $id, $data ) {
		global $wpdb;
		return $wpdb->update( self::t( 'm' ), $data, array( 'id' => $id ) );
	}

	public static function last_message_id( $cid ) {
		global $wpdb;
		return (string) $wpdb->get_var( $wpdb->prepare(
			'SELECT message_id FROM ' . self::t( 'm' ) . " WHERE customer_id=%d AND message_id<>'' ORDER BY id DESC LIMIT 1", $cid ) );
	}

	/** Send a draft (optionally with edited subject/body). Returns true or WP_Error. */
	public static function send_draft( $id, $subject = null, $body = null ) {
		global $wpdb;
		$m = self::get_message( $id );
		if ( ! $m || $m->direction !== 'out' || ! in_array( $m->status, array( 'draft' ), true ) ) {
			return new WP_Error( 'ghs', 'This message cannot be sent (it may already be sent).' );
		}
		$c = self::get_customer( $m->customer_id );
		if ( ! $c ) { return new WP_Error( 'ghs', 'Customer not found.' ); }
		$subject = $subject !== null ? sanitize_text_field( $subject ) : $m->subject;
		$body    = $body !== null ? sanitize_textarea_field( $body ) : $m->body;
		if ( trim( $body ) === '' ) { return new WP_Error( 'ghs', 'The message is empty.' ); }

		$reply_to = '';
		if ( $m->parent_id ) {
			$p = self::get_message( $m->parent_id );
			if ( $p ) { $reply_to = $p->message_id; }
		}
		if ( $reply_to === '' ) { $reply_to = self::last_message_id( $c->id ); }

		$full = rtrim( $body ) . "\n\n" . trim( (string) self::get( 'signature' ) );
		$r    = GHS_CRM_Mail::send( $c->email, $c->name, $subject, $full, $reply_to );
		if ( is_wp_error( $r ) ) {
			self::update_message( $id, array( 'subject' => $subject, 'body' => $body, 'ai_note' => trim( $m->ai_note . ' | Send failed: ' . $r->get_error_message() ) ) );
			return $r;
		}
		$now = self::now();
		self::update_message( $id, array( 'subject' => $subject, 'body' => $body, 'status' => 'sent', 'sent_at' => $now, 'message_id' => $r ) );
		$upd = array( 'last_outbound_at' => $now, 'updated_at' => $now );
		if ( $m->kind === 'followup' ) { $upd['followup_count'] = (int) $c->followup_count + 1; }
		$wpdb->update( self::t( 'c' ), $upd, array( 'id' => $c->id ) );
		return true;
	}

	/* ---------- cron runner ---------- */

	public static function maybe_external_cron() {
		if ( empty( $_GET['ghs_crm_cron'] ) ) { return; }
		$key = (string) self::get( 'cron_key' );
		nocache_headers();
		if ( ! defined( 'DONOTCACHEPAGE' ) ) { define( 'DONOTCACHEPAGE', true ); }
		if ( $key === '' || ! hash_equals( $key, (string) wp_unslash( $_GET['ghs_crm_cron'] ) ) ) {
			status_header( 403 );
			exit( 'Forbidden' );
		}
		self::run();
		exit( 'OK ' . gmdate( 'c' ) );
	}

	public static function run() {
		if ( get_transient( 'ghs_crm_lock' ) ) { return; }
		set_transient( 'ghs_crm_lock', 1, 4 * MINUTE_IN_SECONDS );
		@set_time_limit( 150 );
		$status = array( 'time' => self::now(), 'imap' => '', 'new' => 0 );
		try {
			if ( self::get( 'imap_user' ) && self::has_secret( 'imap_pass' ) ) {
				$r = GHS_CRM_Mail::fetch_new( 20 );
				$status['imap'] = $r['ok'] ? 'OK' : $r['error'];
				$status['new']  = $r['count'];
			} else {
				$status['imap'] = 'Email login not set yet.';
			}
			GHS_CRM_AI::process_pending( 10 );
			GHS_CRM_AI::create_followups();
		} catch ( Throwable $e ) {
			$status['imap'] = 'Error: ' . $e->getMessage();
		}
		update_option( 'ghs_crm_last_run', $status, false );
		delete_transient( 'ghs_crm_lock' );
	}
}
