<?php
/**
 * Plugin Name: EnrollDesk
 * Description: Application processing and help desk system with automated account provisioning (capstone project).
 * Version: 0.4.0
 * Requires PHP: 7.4
 * Author: Eric Khemraj Darsan
 * Text Domain: enrolldesk
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'ENROLLDESK_VERSION', '0.4.0' );
define( 'ENROLLDESK_DIR', plugin_dir_path( __FILE__ ) );

require_once ENROLLDESK_DIR . 'includes/class-roles.php';
require_once ENROLLDESK_DIR . 'includes/class-database.php';
require_once ENROLLDESK_DIR . 'includes/class-applicants.php';
require_once ENROLLDESK_DIR . 'includes/class-tickets.php';
require_once ENROLLDESK_DIR . 'includes/class-kb.php';
require_once ENROLLDESK_DIR . 'includes/class-notifications.php';
require_once ENROLLDESK_DIR . 'includes/class-provisioning.php';
require_once ENROLLDESK_DIR . 'includes/class-intake.php';
require_once ENROLLDESK_DIR . 'includes/class-import.php';
require_once ENROLLDESK_DIR . 'includes/class-queue.php';
require_once ENROLLDESK_DIR . 'includes/class-dashboard.php';
require_once ENROLLDESK_DIR . 'includes/class-kbadmin.php';
require_once ENROLLDESK_DIR . 'includes/class-demo.php';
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

EnrollDesk_Roles::init();
EnrollDesk_Notifications::init();
EnrollDesk_Provisioning::init();
EnrollDesk_Intake::init();
EnrollDesk_Import::init();
EnrollDesk_Queue::init();
EnrollDesk_Dashboard::init();
EnrollDesk_KBAdmin::init();
EnrollDesk_Demo::init();
EnrollDesk_Admin::init();
