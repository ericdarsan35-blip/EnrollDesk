<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Automatic institutional account creation.
 * Runs when an applicant becomes Admitted. The Microsoft 365 calls (create user,
 * assign license) are SIMULATED so the project works without a real tenant.
 * No password is ever stored or emailed.
 */
class EnrollDesk_Provisioning {

	const MAX_ATTEMPTS  = 6;
	const RETRY_MINUTES = 30;
	const CRON_HOOK     = 'enrolldesk_retry_accounts';

	public static function init() {
		add_action( 'enrolldesk_applicant_admitted', array( __CLASS__, 'request' ), 10, 3 );
		add_filter( 'cron_schedules', array( __CLASS__, 'schedules' ) );
		add_action( self::CRON_HOOK, array( __CLASS__, 'retry_pending' ) );
		add_action( 'init', array( __CLASS__, 'schedule' ) );
		add_action( 'admin_post_enrolldesk_account_retry', array( __CLASS__, 'handle_retry' ) );
	}

	public static function schedules( $s ) {
		$s['enrolldesk_30min'] = array( 'interval' => self::RETRY_MINUTES * 60, 'display' => 'Every 30 minutes (EnrollDesk)' );
		return $s;
	}

	public static function schedule() {
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + 300, 'enrolldesk_30min', self::CRON_HOOK );
		}
	}

	public static function domain() {
		$d = get_option( 'enrolldesk_account_domain', '' );
		return $d ? $d : 'students.enrolldesk.test';
	}

	/** 'working' or 'outage' (simulates Microsoft 365 being unavailable). */
	public static function graph_mode() {
		return 'outage' === get_option( 'enrolldesk_graph_mode', 'working' ) ? 'outage' : 'working';
	}

	/** Username rule: first initial + last name, lowercase letters/numbers, number added if taken. */
	public static function make_username( $first, $last ) {
		global $wpdb;
		$t    = EnrollDesk_Database::t( 'student_accounts' );
		$base = strtolower( preg_replace( '/[^a-z0-9]/i', '', substr( remove_accents( $first ), 0, 1 ) . remove_accents( $last ) ) );
		$base = substr( '' === $base ? 'student' : $base, 0, 30 );
		$name = $base;
		$n    = 1;
		while ( $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `$t` WHERE username = %s", $name ) ) ) {
			$n++;
			$name = $base . $n;
		}
		return $name;
	}

	/** Simulated Microsoft Graph: step 1 create user, step 2 assign license. Returns array(ok, error). */
	public static function graph_create( $username ) {
		if ( 'outage' === self::graph_mode() ) {
			return array( false, 'Simulated outage: create user request timed out (HTTP 503)' );
		}
		return array( true, '' );
	}

	public static function request( $applicant_id, $ticket_id = null, $notify = true ) {
		global $wpdb;
		$t = EnrollDesk_Database::t( 'student_accounts' );
		if ( $wpdb->get_var( $wpdb->prepare( "SELECT account_id FROM `$t` WHERE applicant_id = %s", $applicant_id ) ) ) {
			return; // one account per applicant
		}
		$a = EnrollDesk_Applicants::find( $applicant_id );
		if ( ! $a ) {
			return;
		}
		$wpdb->insert(
			$t,
			array(
				'applicant_id' => $applicant_id,
				'ticket_id'    => $ticket_id ? (int) $ticket_id : null,
				'username'     => self::make_username( $a->first_name, $a->last_name ),
				'status'       => 'pending',
				'attempts'     => 0,
				'requested_at' => current_time( 'mysql' ),
			)
		);
		$id = (int) $wpdb->insert_id;
		if ( $id ) {
			self::attempt( $id, (bool) $notify );
		}
	}

	/** One provisioning attempt. */
	public static function attempt( $account_id, $notify = true ) {
		global $wpdb;
		$t   = EnrollDesk_Database::t( 'student_accounts' );
		$acc = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `$t` WHERE account_id = %d", $account_id ) );
		if ( ! $acc || 'created' === $acc->status ) {
			return;
		}
		$attempts = (int) $acc->attempts + 1;
		list( $ok, $err ) = self::graph_create( $acc->username );
		$now = current_time( 'mysql' );
		if ( $ok ) {
			$wpdb->update( $t, array( 'status' => 'created', 'attempts' => $attempts, 'last_attempt_at' => $now, 'provisioned_at' => $now, 'error_message' => null ), array( 'account_id' => $account_id ) );
			if ( $notify ) {
				EnrollDesk_Notifications::send( 'account_created', $acc->applicant_id, $acc->ticket_id ? (int) $acc->ticket_id : null, array( 'username' => $acc->username . '@' . self::domain() ) );
			}
			return;
		}
		$final = $attempts >= self::MAX_ATTEMPTS;
		$wpdb->update( $t, array( 'status' => $final ? 'failed' : 'pending', 'attempts' => $attempts, 'last_attempt_at' => $now, 'error_message' => substr( $err, 0, 255 ) ), array( 'account_id' => $account_id ) );
		if ( $final ) {
			self::open_exception_ticket( $acc );
		}
	}

	/** After the last failed retry, open a High-priority ticket for IT. Never emails the applicant. */
	private static function open_exception_ticket( $acc ) {
		$admins = get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) );
		if ( ! $admins ) {
			return;
		}
		EnrollDesk_Tickets::create( $acc->applicant_id, 'Account access', 'High', 'Automatic account creation failed after ' . self::MAX_ATTEMPTS . ' attempts. See Student Accounts.', (int) $admins[0] );
	}

	public static function retry_pending() {
		global $wpdb;
		$t      = EnrollDesk_Database::t( 'student_accounts' );
		$cutoff = gmdate( 'Y-m-d H:i:s', strtotime( current_time( 'mysql' ) ) - self::RETRY_MINUTES * 60 );
		$ids    = $wpdb->get_col( $wpdb->prepare( "SELECT account_id FROM `$t` WHERE status = 'pending' AND attempts > 0 AND attempts < %d AND last_attempt_at <= %s", self::MAX_ATTEMPTS, $cutoff ) );
		foreach ( $ids as $id ) {
			self::attempt( (int) $id, true );
		}
	}

	public static function handle_retry() {
		global $wpdb;
		if ( ! current_user_can( 'enrolldesk_manage_exceptions' ) ) {
			wp_die( 'You do not have permission to do that.' );
		}
		check_admin_referer( 'enrolldesk_account_retry_nonce' );
		$id = isset( $_POST['account_id'] ) ? (int) $_POST['account_id'] : 0;
		$t  = EnrollDesk_Database::t( 'student_accounts' );
		$wpdb->update( $t, array( 'status' => 'pending', 'attempts' => 0 ), array( 'account_id' => $id ) );
		self::attempt( $id, true );
		wp_safe_redirect( add_query_arg( 'msg', rawurlencode( 'Retry finished.' ), admin_url( 'admin.php?page=enrolldesk-accounts' ) ) );
		exit;
	}

	public static function page() {
		global $wpdb;
		if ( ! current_user_can( 'enrolldesk_manage_exceptions' ) ) {
			wp_die( 'You do not have permission to view this page.' );
		}
		$show = isset( $_GET['show'] ) && 'all' === $_GET['show'] ? 'all' : 'exceptions';
		$t    = EnrollDesk_Database::t( 'student_accounts' );
		$a    = EnrollDesk_Database::t( 'applicants' );
		$where = 'all' === $show ? '1=1' : "(s.status = 'failed' OR (s.status = 'pending' AND s.attempts > 0))";
		$rows  = $wpdb->get_results( "SELECT s.*, a.first_name, a.last_name FROM `$t` s JOIN `$a` a ON a.applicant_id = s.applicant_id WHERE $where ORDER BY s.requested_at DESC LIMIT 200" );
		?>
		<div class="wrap">
			<h1>Student Accounts</h1>
			<?php if ( isset( $_GET['msg'] ) ) : ?>
				<div class="notice notice-success"><p><?php echo esc_html( sanitize_text_field( wp_unslash( $_GET['msg'] ) ) ); ?></p></div>
			<?php endif; ?>
			<p>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=enrolldesk-accounts' ) ); ?>" class="button <?php echo 'exceptions' === $show ? 'button-primary' : ''; ?>">Exceptions only</a>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=enrolldesk-accounts&show=all' ) ); ?>" class="button <?php echo 'all' === $show ? 'button-primary' : ''; ?>">All accounts</a>
			</p>
			<table class="widefat striped">
				<thead><tr><th>Applicant</th><th>Account</th><th>Status</th><th>Attempts</th><th>Requested</th><th>Created</th><th>Last error</th><th></th></tr></thead>
				<tbody>
				<?php if ( ! $rows ) : ?>
					<tr><td colspan="8"><?php echo 'all' === $show ? 'No accounts yet.' : 'No exceptions. Every account was created.'; ?></td></tr>
				<?php endif; ?>
				<?php foreach ( $rows as $r ) : ?>
					<tr>
						<td><?php echo esc_html( $r->first_name . ' ' . $r->last_name . ' (' . $r->applicant_id . ')' ); ?></td>
						<td><?php echo esc_html( $r->username . '@' . self::domain() ); ?></td>
						<td><strong><?php echo esc_html( ucfirst( $r->status ) ); ?></strong></td>
						<td><?php echo (int) $r->attempts; ?> of <?php echo (int) self::MAX_ATTEMPTS; ?></td>
						<td><?php echo esc_html( $r->requested_at ); ?></td>
						<td><?php echo esc_html( $r->provisioned_at ? $r->provisioned_at : '' ); ?></td>
						<td><?php echo esc_html( (string) $r->error_message ); ?></td>
						<td>
							<?php if ( 'created' !== $r->status ) : ?>
								<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
									<?php wp_nonce_field( 'enrolldesk_account_retry_nonce' ); ?>
									<input type="hidden" name="action" value="enrolldesk_account_retry">
									<input type="hidden" name="account_id" value="<?php echo (int) $r->account_id; ?>">
									<button class="button" type="submit">Retry now</button>
								</form>
							<?php endif; ?>
						</td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
			<p class="description">Failed accounts are retried automatically every <?php echo (int) self::RETRY_MINUTES; ?> minutes, up to <?php echo (int) self::MAX_ATTEMPTS; ?> attempts. After that an IT ticket is opened. Applicants are never emailed about failures.</p>
		</div>
		<?php
	}
}
