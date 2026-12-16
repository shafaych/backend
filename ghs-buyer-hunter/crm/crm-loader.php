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
define( 'GHS_CRM_DB_VERSION', '1' );

require_once GHS_CRM_DIR . 'class-ghs-crm-db.php';
require_once GHS_CRM_DIR . 'class-ghs-crm-knowledge.php';
require_once GHS_CRM_DIR . 'class-ghs-crm-admin.php';

// Naye tables sirf tab bante hain jab pehli baar ya version badle. Purane tables ko kabhi nahi chhua jata.
add_action( 'plugins_loaded', array( 'GHS_CRM_DB', 'maybe_install' ), 20 );
add_action( 'admin_menu', array( 'GHS_CRM_Admin', 'register_menu' ), 30 );
add_action( 'admin_post_ghs_crm_save_kb', array( 'GHS_CRM_Admin', 'handle_save' ) );
