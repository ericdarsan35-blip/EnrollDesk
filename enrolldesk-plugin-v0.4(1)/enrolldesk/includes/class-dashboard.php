<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Results dashboard (SQL metrics) and CSV exports for Tableau. */
class EnrollDesk_Dashboard {

	public static function init() {
		add_action( 'admin_post_enrolldesk_export', array( __CLASS__, 'export' ) );
		add_action( 'admin_post_enrolldesk_baseline', array( __CLASS__, 'save_baseline' ) );
	}

	public static function baseline() {
		return array(
			'steps_before'   => max( 0, (float) get_option( 'enrolldesk_steps_before', 6 ) ),
			'minutes_before' => max( 0, (float) get_option( 'enrolldesk_minutes_before', 20 ) ),
			'steps_after'    => max( 0, (float) get_option( 'enrolldesk_steps_after', 1 ) ),
			'minutes_after'  => max( 0, (float) get_option( 'enrolldesk_minutes_after', 2 ) ),
		);
	}

	public static function metrics() {
		global $wpdb;
		$k = EnrollDesk_Database::t( 'tickets' );
		$s = EnrollDesk_Database::t( 'student_accounts' );
		$l = EnrollDesk_Database::t( 'email_log' );
		$a = EnrollDesk_Database::t( 'applicants' );
		$m = array();

		$m['by_status'] = $wpdb->get_results( "SELECT application_status AS label, COUNT(*) AS n FROM `$a` GROUP BY application_status ORDER BY n DESC" );
		$m['applicants'] = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `$a`" );

		$acc = $wpdb->get_row(
			"SELECT COUNT(*) AS total,
				SUM(status = 'created') AS created,
				SUM(status = 'failed') AS failed,
				SUM(status = 'pending') AS pending,
				SUM(status = 'created' AND DATE(provisioned_at) = DATE(requested_at)) AS same_day,
				AVG(CASE WHEN status = 'created' THEN TIMESTAMPDIFF(SECOND, requested_at, provisioned_at) END) AS avg_sec
			FROM `$s`"
		);
		$m['acc_total']   = (int) $acc->total;
		$m['acc_created'] = (int) $acc->created;
		$m['acc_failed']  = (int) $acc->failed;
		$m['acc_pending'] = (int) $acc->pending;
		$m['same_day']    = (int) $acc->same_day;
		$m['same_day_pct'] = $acc->total ? round( 100 * $acc->same_day / $acc->total, 1 ) : null;
		$m['avg_minutes'] = null === $acc->avg_sec ? null : round( $acc->avg_sec / 60, 1 );

		$tk = $wpdb->get_row(
			"SELECT COUNT(*) AS total,
				SUM(status <> 'Closed') AS open_n,
				SUM(status = 'Closed') AS closed_n,
				AVG(CASE WHEN status = 'Closed' THEN TIMESTAMPDIFF(MINUTE, created_at, closed_at) END) AS avg_min
			FROM `$k`"
		);
		$m['t_total']  = (int) $tk->total;
		$m['t_open']   = (int) $tk->open_n;
		$m['t_closed'] = (int) $tk->closed_n;
		$m['t_avg_hours'] = null === $tk->avg_min ? null : round( $tk->avg_min / 60, 1 );
		$m['t_by_type'] = $wpdb->get_results( "SELECT request_type AS label, COUNT(*) AS n FROM `$k` GROUP BY request_type ORDER BY n DESC" );

		$em = $wpdb->get_row( "SELECT SUM(delivery_status = 'sent') AS sent, SUM(delivery_status = 'failed') AS failed FROM `$l`" );
		$m['mail_sent']   = (int) $em->sent;
		$m['mail_failed'] = (int) $em->failed;
		$tot              = $m['mail_sent'] + $m['mail_failed'];
		$m['mail_pct']    = $tot ? round( 100 * $m['mail_sent'] / $tot, 1 ) : null;

		$m['demo'] = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `$a` WHERE applicant_id LIKE 'D-2%'" );
		return $m;
	}

	private static function bars( $rows ) {
		$max = 1;
		foreach ( $rows as $r ) {
			$max = max( $max, (int) $r->n );
		}
		foreach ( $rows as $r ) {
			echo '<div style="display:flex;align-items:center;gap:8px;margin:4px 0;max-width:520px"><div style="width:190px">' . esc_html( ucwords( str_replace( '_', ' ', $r->label ) ) ) . '</div><div style="background:#2271b1;height:16px;width:' . (int) round( 260 * $r->n / $max ) . 'px"></div><div>' . (int) $r->n . '</div></div>';
		}
	}

	private static function card( $label, $value, $note = '' ) {
		echo '<div style="background:#fff;border:1px solid #ccd0d4;padding:14px 18px;min-width:190px"><div style="font-size:12px;color:#50575e">' . esc_html( $label ) . '</div><div style="font-size:28px;font-weight:600">' . esc_html( (string) $value ) . '</div>';
		if ( $note ) {
			echo '<div style="font-size:12px;color:#50575e">' . esc_html( $note ) . '</div>';
		}
		echo '</div>';
	}

	public static function page() {
		if ( ! current_user_can( 'enrolldesk_view_dashboard' ) ) {
			wp_die( 'You do not have permission to view this page.' );
		}
		$m  = self::metrics();
		$b  = self::baseline();
		$pc = static function ( $v ) {
			return null === $v ? 'n/a' : $v . '%';
		};
		$steps_cut = $b['steps_before'] > 0 ? round( 100 * ( $b['steps_before'] - $b['steps_after'] ) / $b['steps_before'] ) : 0;
		$min_cut   = $b['minutes_before'] > 0 ? round( 100 * ( $b['minutes_before'] - $b['minutes_after'] ) / $b['minutes_before'] ) : 0;
		$saved_h   = round( $m['applicants'] * ( $b['minutes_before'] - $b['minutes_after'] ) / 60, 1 );
		?>
		<div class="wrap">
			<h1>Results Dashboard</h1>
			<?php if ( isset( $_GET['msg'] ) ) : ?>
				<div class="notice notice-success"><p><?php echo esc_html( sanitize_text_field( wp_unslash( $_GET['msg'] ) ) ); ?></p></div>
			<?php endif; ?>
			<?php if ( $m['demo'] ) : ?>
				<div class="notice notice-info inline"><p>These numbers include <?php echo (int) $m['demo']; ?> fictional demo applicants. Remove them under Setup Status before a real launch.</p></div>
			<?php endif; ?>

			<h2>Account creation</h2>
			<div style="display:flex;flex-wrap:wrap;gap:12px">
				<?php
				self::card( 'Same-day account rate', $pc( $m['same_day_pct'] ), $m['same_day'] . ' of ' . $m['acc_total'] . ' admitted students' );
				self::card( 'Average time to account', null === $m['avg_minutes'] ? 'n/a' : $m['avg_minutes'] . ' min', 'request to created' );
				self::card( 'Accounts created', $m['acc_created'] );
				self::card( 'Exceptions (failed or retrying)', $m['acc_failed'] + $m['acc_pending'], $m['acc_failed'] . ' failed, ' . $m['acc_pending'] . ' retrying' );
				?>
			</div>

			<h2>Help desk</h2>
			<div style="display:flex;flex-wrap:wrap;gap:12px">
				<?php
				self::card( 'Tickets', $m['t_total'], $m['t_open'] . ' open, ' . $m['t_closed'] . ' closed' );
				self::card( 'Average time to resolution', null === $m['t_avg_hours'] ? 'n/a' : $m['t_avg_hours'] . ' hours', 'closed tickets only' );
				self::card( 'Notification coverage', $pc( $m['mail_pct'] ), $m['mail_sent'] . ' sent, ' . $m['mail_failed'] . ' failed' );
				?>
			</div>

			<h2>Applicants by status</h2>
			<?php self::bars( $m['by_status'] ); ?>
			<h2>Tickets by request type</h2>
			<?php self::bars( $m['t_by_type'] ); ?>

			<h2>Manual work: before and after</h2>
			<p>The "before" figures are your measured baseline from the manual Banner process (steps and minutes per application). Enter your own numbers. "After" is the same process with EnrollDesk (enter or import once).</p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php wp_nonce_field( 'enrolldesk_baseline_nonce' ); ?>
				<input type="hidden" name="action" value="enrolldesk_baseline">
				<table class="widefat striped" style="max-width:560px">
					<thead><tr><th></th><th>Before (manual)</th><th>After (EnrollDesk)</th><th>Reduction</th></tr></thead>
					<tbody>
					<tr><td>Manual steps per application</td>
						<td><input type="number" step="0.5" min="0" name="steps_before" value="<?php echo esc_attr( $b['steps_before'] ); ?>" style="width:80px"></td>
						<td><input type="number" step="0.5" min="0" name="steps_after" value="<?php echo esc_attr( $b['steps_after'] ); ?>" style="width:80px"></td>
						<td><?php echo (int) $steps_cut; ?>%</td></tr>
					<tr><td>Staff minutes per application</td>
						<td><input type="number" step="0.5" min="0" name="minutes_before" value="<?php echo esc_attr( $b['minutes_before'] ); ?>" style="width:80px"></td>
						<td><input type="number" step="0.5" min="0" name="minutes_after" value="<?php echo esc_attr( $b['minutes_after'] ); ?>" style="width:80px"></td>
						<td><?php echo (int) $min_cut; ?>%</td></tr>
					</tbody>
				</table>
				<?php if ( current_user_can( 'enrolldesk_manage_settings' ) ) : ?>
					<p><?php submit_button( 'Save baseline', 'secondary', '', false ); ?></p>
				<?php endif; ?>
			</form>
			<p>Across <?php echo (int) $m['applicants']; ?> applicants this is about <strong><?php echo esc_html( $saved_h ); ?> staff hours saved</strong>.</p>

			<h2>Export for Tableau</h2>
			<p>
				<?php foreach ( array( 'tickets' => 'Tickets', 'accounts' => 'Accounts', 'applicants' => 'Applicants' ) as $key => $label ) : ?>
					<a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=enrolldesk_export&type=' . $key ), 'enrolldesk_export_' . $key ) ); ?>"><?php echo esc_html( $label ); ?> CSV</a>
				<?php endforeach; ?>
			</p>
			<p class="description">Exports contain no applicant names or email addresses.</p>
		</div>
		<?php
	}

	public static function save_baseline() {
		if ( ! current_user_can( 'enrolldesk_manage_settings' ) ) {
			wp_die( 'You do not have permission to do that.' );
		}
		check_admin_referer( 'enrolldesk_baseline_nonce' );
		foreach ( array( 'steps_before', 'minutes_before', 'steps_after', 'minutes_after' ) as $f ) {
			$v = isset( $_POST[ $f ] ) ? (float) $_POST[ $f ] : 0;
			update_option( 'enrolldesk_' . $f, max( 0, min( 100000, $v ) ) );
		}
		wp_safe_redirect( add_query_arg( 'msg', rawurlencode( 'Baseline saved.' ), admin_url( 'admin.php?page=enrolldesk-dashboard' ) ) );
		exit;
	}

	public static function export() {
		global $wpdb;
		if ( ! current_user_can( 'enrolldesk_view_dashboard' ) ) {
			wp_die( 'You do not have permission to do that.' );
		}
		$type = isset( $_GET['type'] ) ? sanitize_key( wp_unslash( $_GET['type'] ) ) : '';
		check_admin_referer( 'enrolldesk_export_' . $type );
		$k = EnrollDesk_Database::t( 'tickets' );
		$s = EnrollDesk_Database::t( 'student_accounts' );
		$a = EnrollDesk_Database::t( 'applicants' );
		$r = EnrollDesk_Database::t( 'routing_rules' );
		$f = EnrollDesk_Database::t( 'staff' );
		if ( 'tickets' === $type ) {
			$sql = "SELECT k.ticket_id, k.applicant_id, k.request_type, r.department, k.priority, k.status, st.full_name AS assignee, k.created_at, k.closed_at,
				TIMESTAMPDIFF(MINUTE, k.created_at, k.closed_at) AS minutes_to_resolve
				FROM `$k` k LEFT JOIN `$r` r ON r.request_type = k.request_type LEFT JOIN `$f` st ON st.staff_id = k.assigned_to ORDER BY k.ticket_id";
		} elseif ( 'accounts' === $type ) {
			$sql = "SELECT applicant_id, username, status, attempts, requested_at, provisioned_at,
				TIMESTAMPDIFF(MINUTE, requested_at, provisioned_at) AS minutes_to_create,
				CASE WHEN status = 'created' AND DATE(provisioned_at) = DATE(requested_at) THEN 1 ELSE 0 END AS same_day
				FROM `$s` ORDER BY account_id";
		} elseif ( 'applicants' === $type ) {
			$sql = "SELECT applicant_id, program, application_status, status_updated_at, created_at FROM `$a` ORDER BY created_at";
		} else {
			wp_die( 'Unknown export.' );
		}
		$rows = $wpdb->get_results( $sql, ARRAY_A );
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="enrolldesk-' . $type . '.csv"' );
		$out = fopen( 'php://output', 'w' );
		if ( $rows ) {
			fputcsv( $out, array_keys( $rows[0] ), ',', '"', '\\' );
			foreach ( $rows as $row ) {
				fputcsv( $out, $row, ',', '"', '\\' );
			}
		}
		fclose( $out );
		exit;
	}
}
