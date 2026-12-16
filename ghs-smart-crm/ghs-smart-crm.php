<?php
/**
 * Plugin Name: GHS Smart CRM
 * Description: Email inbox + AI draft replies (from your Knowledge Base) + simple CRM + follow-ups for GHS Custom Gear.
 * Version: 1.0.0
 * Author: GHS Custom Gear
 * Requires PHP: 7.4
 * Text Domain: ghs-smart-crm
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

define( 'GHS_CRM_VERSION', '1.0.0' );
define( 'GHS_CRM_FILE', __FILE__ );
define( 'GHS_CRM_DIR', plugin_dir_path( __FILE__ ) );

require_once GHS_CRM_DIR . 'includes/class-core.php';
require_once GHS_CRM_DIR . 'includes/class-mail.php';
require_once GHS_CRM_DIR . 'includes/class-ai.php';
require_once GHS_CRM_DIR . 'includes/class-forms.php';
require_once GHS_CRM_DIR . 'includes/class-admin.php';

register_activation_hook( __FILE__, array( 'GHS_CRM_Core', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'GHS_CRM_Core', 'deactivate' ) );

add_action( 'plugins_loaded', function () {
	GHS_CRM_Core::init();
	GHS_CRM_Forms::init();
	if ( is_admin() ) {
		GHS_CRM_Admin::init();
	}
} );
