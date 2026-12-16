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
		update_option( 'ghs_crm_db_version', GHS_CRM_DB_VERSION );
	}
}
