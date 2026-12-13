<?php
/**
 * Plugin Name: EnrollDesk
 * Description: Application processing and help desk system with automated account provisioning (capstone project).
 * Version: 0.1.0
 * Requires PHP: 7.4
 * Author: Eric Khemraj Darsan
 * Text Domain: enrolldesk
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'ENROLLDESK_VERSION', '0.1.0' );
define( 'ENROLLDESK_DIR', plugin_dir_path( __FILE__ ) );

require_once ENROLLDESK_DIR . 'includes/class-roles.php';
require_once ENROLLDESK_DIR . 'includes/class-database.php';
require_once ENROLLDESK_DIR . 'includes/class-admin.php';

function enrolldesk_install() {
	EnrollDesk_Roles::install();
	EnrollDesk_Database::install();
	update_option( 'enrolldesk_version', ENROLLDESK_VERSION );
}
register_activation_hook( __FILE__, 'enrolldesk_install' );

// Re-run setup automatically after the plugin files are updated.
add_action( 'plugins_loaded', function () {
	if ( get_option( 'enrolldesk_version' ) !== ENROLLDESK_VERSION ) {
		enrolldesk_install();
	}
} );

EnrollDesk_Admin::init();
