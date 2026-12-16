<?php
/**
 * GHS CRM module (inside GHS Buyer Hunter).
 * Step 1: Company Knowledge Base.
 * Is file ko plugin ki main file se sirf ek line se load karein (README dekhein).
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( defined( 'GHS_CRM_LOADED' ) ) {
	return; // Double load se bachao.
}
define( 'GHS_CRM_LOADED', true );
define( 'GHS_CRM_DIR', __DIR__ . '/' );
define( 'GHS_CRM_DB_VERSION', '7' );

require_once GHS_CRM_DIR . 'class-ghs-crm-db.php';
require_once GHS_CRM_DIR . 'class-ghs-crm-knowledge.php';
require_once GHS_CRM_DIR . 'class-ghs-crm-customers.php';
require_once GHS_CRM_DIR . 'class-ghs-crm-sync.php';
require_once GHS_CRM_DIR . 'class-ghs-crm-pipeline.php';
require_once GHS_CRM_DIR . 'class-ghs-crm-quotes.php';
require_once GHS_CRM_DIR . 'class-ghs-crm-quotes-page.php';
require_once GHS_CRM_DIR . 'class-ghs-crm-inbox.php';
require_once GHS_CRM_DIR . 'class-ghs-crm-inbox-page.php';
require_once GHS_CRM_DIR . 'class-ghs-crm-tasks.php';
require_once GHS_CRM_DIR . 'class-ghs-crm-tasks-page.php';
require_once GHS_CRM_DIR . 'class-ghs-crm-dashboard.php';
require_once GHS_CRM_DIR . 'class-ghs-crm-admin.php';
require_once GHS_CRM_DIR . 'class-ghs-crm-customers-page.php';

// Naye tables sirf tab bante hain jab pehli baar ya version badle. Purane tables ko kabhi nahi chhua jata.
add_action( 'plugins_loaded', array( 'GHS_CRM_DB', 'maybe_install' ), 20 );
add_action( 'admin_menu', array( 'GHS_CRM_Admin', 'register_menu' ), 30 );
add_action( 'admin_post_ghs_crm_save_kb', array( 'GHS_CRM_Admin', 'handle_save' ) );

add_action( 'admin_post_ghs_crm_save_customer', array( 'GHS_CRM_Customers_Page', 'handle_save' ) );
add_action( 'admin_post_ghs_crm_add_note', array( 'GHS_CRM_Customers_Page', 'handle_note' ) );
add_action( 'admin_post_ghs_crm_save_sources', array( 'GHS_CRM_Customers_Page', 'handle_sources' ) );
add_action( 'admin_post_ghs_crm_sync_now', array( 'GHS_CRM_Customers_Page', 'handle_sync' ) );

// Har ghante naye buyers/leads apne aap CRM mein aa jayen (sirf CRM ka apna cron).
add_action( 'ghs_crm_hourly_sync', array( 'GHS_CRM_Sync', 'run' ) );
add_action( 'init', function () {
	if ( ! wp_next_scheduled( 'ghs_crm_hourly_sync' ) ) {
		wp_schedule_event( time() + 300, 'hourly', 'ghs_crm_hourly_sync' );
	}
} );

add_action( 'admin_post_ghs_crm_save_deal', array( 'GHS_CRM_Pipeline', 'handle_save' ) );
add_action( 'wp_ajax_ghs_crm_move_deal', array( 'GHS_CRM_Pipeline', 'ajax_move' ) );

add_action( 'admin_post_ghs_crm_save_quote', array( 'GHS_CRM_Quotes_Page', 'handle_save' ) );
add_action( 'admin_post_ghs_crm_quote_action', array( 'GHS_CRM_Quotes_Page', 'handle_action' ) );
add_action( 'admin_post_ghs_crm_quote_pdf', array( 'GHS_CRM_Quotes_Page', 'handle_pdf' ) );
add_action( 'admin_post_ghs_crm_save_order', array( 'GHS_CRM_Quotes_Page', 'handle_save_order' ) );
add_action( 'admin_post_ghs_crm_save_logo', array( 'GHS_CRM_Quotes_Page', 'handle_logo' ) );

add_action( 'admin_post_ghs_crm_inbox_action', array( 'GHS_CRM_Inbox_Page', 'handle_action' ) );
add_action( 'admin_post_ghs_crm_inbox_settings', array( 'GHS_CRM_Inbox_Page', 'handle_settings' ) );

// Har 15 minute mein naye replies check (sirf CRM ka apna cron; Buyer Hunter ka cron nahi chhua jata).
add_filter( 'cron_schedules', function ( $s ) {
	$s['ghs_crm_15min'] = array( 'interval' => 900, 'display' => 'Every 15 minutes (GHS CRM)' );
	return $s;
} );
add_action( 'ghs_crm_replies_sync', array( 'GHS_CRM_Inbox', 'run' ) );
add_action( 'init', function () {
	if ( ! wp_next_scheduled( 'ghs_crm_replies_sync' ) ) {
		wp_schedule_event( time() + 600, 'ghs_crm_15min', 'ghs_crm_replies_sync' );
	}
} );

/** Buyer Hunter ke follow-up/autopilot code se is function ko check kiya ja sakta hai. */
function ghs_crm_is_blocked( $email ) {
	global $wpdb;
	$s = $wpdb->get_var( $wpdb->prepare( 'SELECT status FROM ' . GHS_CRM_DB::table_customers() . ' WHERE email = %s LIMIT 1', strtolower( (string) $email ) ) );
	return in_array( $s, array( 'unsubscribed', 'lost' ), true );
}

add_action( 'admin_post_ghs_crm_save_task', array( 'GHS_CRM_Tasks_Page', 'handle_save' ) );
add_action( 'admin_post_ghs_crm_task_action', array( 'GHS_CRM_Tasks_Page', 'handle_action' ) );
add_action( 'admin_post_ghs_crm_task_settings', array( 'GHS_CRM_Tasks_Page', 'handle_settings' ) );

// Auto tasks (har ghante) aur roz subah 9 baje (Pakistan time) summary email.
add_action( 'ghs_crm_hourly_sync', array( 'GHS_CRM_Tasks', 'run_auto' ), 20 );
add_action( 'ghs_crm_daily_summary', array( 'GHS_CRM_Tasks', 'daily_summary' ) );
add_action( 'init', array( 'GHS_CRM_Tasks', 'ensure_daily_schedule' ) );
