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
		add_menu_page( 'EnrollDesk', 'EnrollDesk', 'enrolldesk_manage_settings', 'enrolldesk-status', array( __CLASS__, 'status_page' ), 'dashicons-groups', 30 );
	}

	public static function status_page() {
		if ( ! current_user_can( 'enrolldesk_manage_settings' ) ) {
			return;
		}
		global $wpdb;
		$notice = '';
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

			<form method="post">
				<?php wp_nonce_field( 'enrolldesk_rerun_nonce' ); ?>
				<?php submit_button( 'Run setup again', 'secondary', 'enrolldesk_rerun', false ); ?>
			</form>
		</div>
		<?php
	}
}
