<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin menu. This first version only has a Setup Status page for administrators.
 */
class EnrollDesk_Admin {

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
	}

	public static function menu() {
		$cap = 'read';
		add_menu_page( 'EnrollDesk', 'EnrollDesk', $cap, 'enrolldesk', array( 'EnrollDesk_Queue', 'page' ), 'dashicons-groups', 30 );
		add_submenu_page( 'enrolldesk', 'Tickets', 'Tickets', self::ticket_cap(), 'enrolldesk', array( 'EnrollDesk_Queue', 'page' ) );
		add_submenu_page( 'enrolldesk', 'Log Action', 'Log Action', 'enrolldesk_log', 'enrolldesk-log', array( 'EnrollDesk_Intake', 'page' ) );
		add_submenu_page( 'enrolldesk', 'Bulk Import', 'Bulk Import', 'enrolldesk_log', 'enrolldesk-import', array( 'EnrollDesk_Import', 'page' ) );
		add_submenu_page( 'enrolldesk', 'Student Accounts', 'Student Accounts', 'enrolldesk_manage_exceptions', 'enrolldesk-accounts', array( 'EnrollDesk_Provisioning', 'page' ) );
		add_submenu_page( 'enrolldesk', 'Knowledge Base', 'Knowledge Base', 'enrolldesk_search_kb', 'enrolldesk-kb', array( 'EnrollDesk_KBAdmin', 'page' ) );
		add_submenu_page( 'enrolldesk', 'Dashboard', 'Dashboard', 'enrolldesk_view_dashboard', 'enrolldesk-dashboard', array( 'EnrollDesk_Dashboard', 'page' ) );
		add_submenu_page( 'enrolldesk', 'Setup Status', 'Setup Status', 'enrolldesk_manage_settings', 'enrolldesk-status', array( __CLASS__, 'status_page' ) );
	}

	private static function ticket_cap() {
		foreach ( array( 'enrolldesk_view_tickets', 'enrolldesk_work_tickets', 'enrolldesk_work_own_tickets' ) as $c ) {
			if ( current_user_can( $c ) ) {
				return $c;
			}
		}
		return 'enrolldesk_manage_settings';
	}

	public static function status_page() {
		if ( ! current_user_can( 'enrolldesk_manage_settings' ) ) {
			return;
		}
		global $wpdb;
		$notice = '';
		if ( isset( $_POST['enrolldesk_save_mail'] ) && check_admin_referer( 'enrolldesk_mail_nonce' ) ) {
			update_option( 'enrolldesk_test_mode', empty( $_POST['test_mode'] ) ? '0' : '1' );
			$addr = isset( $_POST['test_address'] ) ? sanitize_email( wp_unslash( $_POST['test_address'] ) ) : '';
			update_option( 'enrolldesk_test_address', is_email( $addr ) ? $addr : '' );
			update_option( 'enrolldesk_graph_mode', ( isset( $_POST['graph_mode'] ) && 'outage' === $_POST['graph_mode'] ) ? 'outage' : 'working' );
			$notice = 'Settings saved.';
		}
		if ( isset( $_POST['enrolldesk_rerun'] ) && check_admin_referer( 'enrolldesk_rerun_nonce' ) ) {
			enrolldesk_install();
			$notice = 'Setup was run again.';
		}

		$expected_fks = count( EnrollDesk_Database::foreign_keys() );
		$actual_fks   = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = %s AND CONSTRAINT_TYPE = 'FOREIGN KEY' AND CONSTRAINT_NAME LIKE %s",
				DB_NAME,
				'ed\_fk\_%'
			)
		);
		$fk_errors = (array) get_option( 'enrolldesk_fk_errors', array() );
		?>
		<div class="wrap">
			<h1>EnrollDesk Setup Status</h1>
			<p>Plugin version <?php echo esc_html( ENROLLDESK_VERSION ); ?></p>
			<?php if ( $notice ) : ?>
				<div class="notice notice-success"><p><?php echo esc_html( $notice ); ?></p></div>
			<?php endif; ?>

			<h2>Tables</h2>
			<table class="widefat striped" style="max-width:640px">
				<thead><tr><th>Table</th><th>Exists</th><th>Rows</th></tr></thead>
				<tbody>
				<?php
				foreach ( EnrollDesk_Database::table_names() as $short ) {
					$name   = EnrollDesk_Database::t( $short );
					$exists = ( $name === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $name ) ) );
					$rows   = $exists ? (int) $wpdb->get_var( "SELECT COUNT(*) FROM `$name`" ) : 0;
					echo '<tr><td>' . esc_html( $name ) . '</td><td>' . ( $exists ? 'Yes' : '<strong>No</strong>' ) . '</td><td>' . esc_html( (string) $rows ) . '</td></tr>';
				}
				?>
				</tbody>
			</table>

			<h2>Foreign keys</h2>
			<p><?php echo esc_html( $actual_fks . ' of ' . $expected_fks . ' created' ); ?></p>
			<?php if ( $fk_errors ) : ?>
				<div class="notice notice-warning inline"><p>Some foreign keys could not be created. Copy this text and send it to your developer:</p>
				<pre><?php echo esc_html( implode( "\n", $fk_errors ) ); ?></pre></div>
			<?php endif; ?>

			<h2>Roles</h2>
			<ul>
				<?php
				foreach ( EnrollDesk_Roles::role_definitions() as $slug => $def ) {
					echo '<li>' . esc_html( $def['label'] ) . ': ' . ( get_role( $slug ) ? 'installed' : '<strong>missing</strong>' ) . '</li>';
				}
				?>
			</ul>

			<h2>Email and account settings</h2>
			<form method="post" style="max-width:640px">
				<?php wp_nonce_field( 'enrolldesk_mail_nonce' ); ?>
				<p><label><input type="checkbox" name="test_mode" value="1" <?php checked( EnrollDesk_Notifications::test_mode() ); ?>> Test mode: send every applicant email to the test address below instead of the applicant</label></p>
				<p><label>Test address <input type="email" name="test_address" class="regular-text" value="<?php echo esc_attr( EnrollDesk_Notifications::test_address() ); ?>"></label></p>
				<p><label>Simulated Microsoft 365
					<select name="graph_mode">
						<option value="working" <?php selected( EnrollDesk_Provisioning::graph_mode(), 'working' ); ?>>Working</option>
						<option value="outage" <?php selected( EnrollDesk_Provisioning::graph_mode(), 'outage' ); ?>>Simulate an outage (account creation fails)</option>
					</select></label></p>
				<?php submit_button( 'Save settings', 'secondary', 'enrolldesk_save_mail', false ); ?>
			</form>

			<?php if ( isset( $_GET['demo'] ) ) : ?>
				<div class="notice notice-success"><p><?php echo esc_html( sanitize_text_field( wp_unslash( $_GET['demo'] ) ) ); ?></p></div>
			<?php endif; ?>
			<?php EnrollDesk_Demo::render_box(); ?>

			<h2>Maintenance</h2>
			<form method="post">
				<?php wp_nonce_field( 'enrolldesk_rerun_nonce' ); ?>
				<?php submit_button( 'Run setup again', 'secondary', 'enrolldesk_rerun', false ); ?>
			</form>
		</div>
		<?php
	}
}
