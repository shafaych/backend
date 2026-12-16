<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Sirf NAYE tables banata hai. Kuch delete/rename nahi karta. */
class GHS_CRM_DB {

	public static function table_kb() {
		global $wpdb;
		return $wpdb->prefix . 'ghs_crm_kb';
	}

	public static function table_customers() {
		global $wpdb;
		return $wpdb->prefix . 'ghs_crm_customers';
	}

	public static function table_timeline() {
		global $wpdb;
		return $wpdb->prefix . 'ghs_crm_timeline';
	}

	public static function table_deals() {
		global $wpdb;
		return $wpdb->prefix . 'ghs_crm_deals';
	}

	public static function table_quotes() {
		global $wpdb;
		return $wpdb->prefix . 'ghs_crm_quotes';
	}

	public static function table_orders() {
		global $wpdb;
		return $wpdb->prefix . 'ghs_crm_orders';
	}

	public static function table_messages() {
		global $wpdb;
		return $wpdb->prefix . 'ghs_crm_messages';
	}

	public static function table_drafts() {
		global $wpdb;
		return $wpdb->prefix . 'ghs_crm_drafts';
	}

	public static function table_tasks() {
		global $wpdb;
		return $wpdb->prefix . 'ghs_crm_tasks';
	}

	public static function maybe_install() {
		if ( get_option( 'ghs_crm_db_version' ) === GHS_CRM_DB_VERSION ) {
			return;
		}
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$charset = $wpdb->get_charset_collate();
		$table   = self::table_kb();
		dbDelta( "CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			kb_key varchar(64) NOT NULL,
			kb_value longtext NOT NULL,
			updated_at datetime NOT NULL,
			updated_by bigint(20) unsigned NOT NULL DEFAULT 0,
			PRIMARY KEY  (id),
			UNIQUE KEY kb_key (kb_key)
		) {$charset};" );
		$c = self::table_customers();
		dbDelta( "CREATE TABLE {$c} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			company varchar(255) NOT NULL DEFAULT '',
			contact_name varchar(255) NOT NULL DEFAULT '',
			email varchar(190) NOT NULL DEFAULT '',
			phone varchar(64) NOT NULL DEFAULT '',
			website varchar(255) NOT NULL DEFAULT '',
			country varchar(100) NOT NULL DEFAULT '',
			city varchar(100) NOT NULL DEFAULT '',
			source varchar(32) NOT NULL DEFAULT 'manual',
			source_ref varchar(64) NOT NULL DEFAULT '',
			owner varchar(32) NOT NULL DEFAULT 'Shafay',
			tags varchar(255) NOT NULL DEFAULT '',
			status varchar(20) NOT NULL DEFAULT 'active',
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY email (email),
			KEY company (company(100))
		) {$charset};" );
		$t = self::table_timeline();
		dbDelta( "CREATE TABLE {$t} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			customer_id bigint(20) unsigned NOT NULL,
			type varchar(32) NOT NULL DEFAULT 'note',
			title varchar(255) NOT NULL DEFAULT '',
			body longtext NOT NULL,
			created_at datetime NOT NULL,
			created_by bigint(20) unsigned NOT NULL DEFAULT 0,
			PRIMARY KEY  (id),
			KEY customer_id (customer_id)
		) {$charset};" );
		$d = self::table_deals();
		dbDelta( "CREATE TABLE {$d} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			customer_id bigint(20) unsigned NOT NULL,
			products varchar(255) NOT NULL DEFAULT '',
			quantity int(11) NOT NULL DEFAULT 0,
			value_usd decimal(12,2) NOT NULL DEFAULT 0,
			expected_close date DEFAULT NULL,
			owner varchar(32) NOT NULL DEFAULT 'Shafay',
			stage varchar(32) NOT NULL DEFAULT 'new_inquiry',
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY customer_id (customer_id),
			KEY stage (stage)
		) {$charset};" );
		$q = self::table_quotes();
		dbDelta( "CREATE TABLE {$q} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			customer_id bigint(20) unsigned NOT NULL,
			deal_id bigint(20) unsigned NOT NULL DEFAULT 0,
			items longtext NOT NULL,
			shipping decimal(12,2) NOT NULL DEFAULT 0,
			total decimal(12,2) NOT NULL DEFAULT 0,
			valid_until date DEFAULT NULL,
			notes text NOT NULL,
			status varchar(20) NOT NULL DEFAULT 'draft',
			sent_at datetime DEFAULT NULL,
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY customer_id (customer_id),
			KEY status (status)
		) {$charset};" );
		$o = self::table_orders();
		dbDelta( "CREATE TABLE {$o} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			quote_id bigint(20) unsigned NOT NULL DEFAULT 0,
			customer_id bigint(20) unsigned NOT NULL,
			deal_id bigint(20) unsigned NOT NULL DEFAULT 0,
			total decimal(12,2) NOT NULL DEFAULT 0,
			order_date date DEFAULT NULL,
			production_start date DEFAULT NULL,
			delivery_date date DEFAULT NULL,
			status varchar(20) NOT NULL DEFAULT 'confirmed',
			payment_status varchar(20) NOT NULL DEFAULT 'unpaid',
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY customer_id (customer_id),
			KEY status (status)
		) {$charset};" );
		$m = self::table_messages();
		dbDelta( "CREATE TABLE {$m} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			customer_id bigint(20) unsigned NOT NULL,
			direction varchar(3) NOT NULL DEFAULT 'in',
			subject varchar(255) NOT NULL DEFAULT '',
			body longtext NOT NULL,
			message_id varchar(255) NOT NULL DEFAULT '',
			source_ref varchar(100) NOT NULL DEFAULT '',
			intent varchar(32) NOT NULL DEFAULT '',
			suggested_stage varchar(32) NOT NULL DEFAULT '',
			ai_state varchar(12) NOT NULL DEFAULT 'pending',
			ai_error varchar(255) NOT NULL DEFAULT '',
			status varchar(12) NOT NULL DEFAULT 'new',
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY customer_id (customer_id),
			KEY source_ref (source_ref),
			KEY status (status)
		) {$charset};" );
		$dr = self::table_drafts();
		dbDelta( "CREATE TABLE {$dr} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			message_id bigint(20) unsigned NOT NULL,
			customer_id bigint(20) unsigned NOT NULL,
			subject varchar(255) NOT NULL DEFAULT '',
			body longtext NOT NULL,
			internal_note text NOT NULL,
			status varchar(12) NOT NULL DEFAULT 'draft',
			created_at datetime NOT NULL,
			sent_at datetime DEFAULT NULL,
			PRIMARY KEY  (id),
			KEY message_id (message_id),
			KEY status (status)
		) {$charset};" );
		$tk = self::table_tasks();
		dbDelta( "CREATE TABLE {$tk} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			customer_id bigint(20) unsigned NOT NULL DEFAULT 0,
			title varchar(255) NOT NULL DEFAULT '',
			note text NOT NULL,
			due_date date NOT NULL,
			owner varchar(32) NOT NULL DEFAULT 'Shafay',
			status varchar(8) NOT NULL DEFAULT 'open',
			auto_key varchar(64) NOT NULL DEFAULT '',
			created_at datetime NOT NULL,
			done_at datetime DEFAULT NULL,
			PRIMARY KEY  (id),
			KEY status_due (status, due_date),
			KEY auto_key (auto_key)
		) {$charset};" );
		update_option( 'ghs_crm_db_version', GHS_CRM_DB_VERSION );
	}
}
