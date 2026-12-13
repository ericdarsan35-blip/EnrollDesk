<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Fictional demo data (applicant IDs start with D-2) so the dashboard has
 * realistic history. No emails are sent while loading it.
 */
class EnrollDesk_Demo {

	const PREFIX = 'D-2';

	public static function init() {
		add_action( 'admin_post_enrolldesk_demo_load', array( __CLASS__, 'load' ) );
		add_action( 'admin_post_enrolldesk_demo_remove', array( __CLASS__, 'remove' ) );
	}

	public static function count() {
		global $wpdb;
		$a = EnrollDesk_Database::t( 'applicants' );
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `$a` WHERE applicant_id LIKE %s", self::PREFIX . '%' ) );
	}

	public static function render_box() {
		$n = self::count();
		?>
		<h2>Demo data</h2>
		<p>Loads 30 fictional applicants with tickets, accounts, and history spread over the last two weeks, so the dashboard has numbers to show. No emails are sent. Demo applicant IDs start with <code><?php echo esc_html( self::PREFIX ); ?></code>.</p>
		<p>Currently loaded: <?php echo (int) $n; ?> demo applicants.</p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline">
			<?php wp_nonce_field( 'enrolldesk_demo_nonce' ); ?>
			<input type="hidden" name="action" value="enrolldesk_demo_load">
			<?php submit_button( 'Load demo data', 'secondary', 'submit', false, $n ? array( 'disabled' => 'disabled' ) : array() ); ?>
		</form>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline">
			<?php wp_nonce_field( 'enrolldesk_demo_nonce' ); ?>
			<input type="hidden" name="action" value="enrolldesk_demo_remove">
			<?php submit_button( 'Remove demo data', 'delete', 'submit', false, $n ? array() : array( 'disabled' => 'disabled' ) ); ?>
		</form>
		<?php
	}

	private static function guard() {
		if ( ! current_user_can( 'enrolldesk_manage_settings' ) ) {
			wp_die( 'You do not have permission to do that.' );
		}
		check_admin_referer( 'enrolldesk_demo_nonce' );
	}

	public static function load() {
		global $wpdb;
		self::guard();
		if ( self::count() ) {
			self::back( 'Demo data is already loaded.' );
		}
		$a  = EnrollDesk_Database::t( 'applicants' );
		$k  = EnrollDesk_Database::t( 'tickets' );
		$s  = EnrollDesk_Database::t( 'student_accounts' );
		$l  = EnrollDesk_Database::t( 'email_log' );
		$et = EnrollDesk_Database::t( 'email_templates' );
		$tpl = array();
		foreach ( $wpdb->get_results( "SELECT template_id, status_key FROM `$et`" ) as $row ) {
			$tpl[ $row->status_key ] = (int) $row->template_id;
		}
		$me    = get_current_user_id();
		$staff = EnrollDesk_Roles::get_staff_id( $me );

		$first    = array( 'Avery', 'Blake', 'Casey', 'Dana', 'Elliot', 'Frankie', 'Gray', 'Harper', 'Indy', 'Jules', 'Kendall', 'Logan', 'Marley', 'Noel', 'Oakley' );
		$last     = array( 'Alvarez', 'Brooks', 'Chen', 'Dawson', 'Ellis', 'Foster', 'Garcia', 'Hughes', 'Iverson', 'Jensen', 'Kim', 'Lopez', 'Moreno', 'Nash', 'Ortiz' );
		$programs = array( 'Business Administration', 'Information Technology', 'Nursing', 'Criminal Justice', 'Education' );
		$cycle    = array( 'admitted', 'under_review', 'admitted', 'documents_missing', 'admitted', 'denied', 'submitted', 'admitted', 'under_review', 'admitted' );

		mt_srand( 2026 );
		$now = strtotime( current_time( 'mysql' ) );
		for ( $i = 1; $i <= 30; $i++ ) {
			$id     = self::PREFIX . sprintf( '%05d', $i );
			$fn     = $first[ ( $i * 7 ) % count( $first ) ];
			$ln     = $last[ ( $i * 4 ) % count( $last ) ];
			$status = $cycle[ $i % count( $cycle ) ];
			$t0     = $now - ( ( $i % 14 ) * DAY_IN_SECONDS ) - mt_rand( 1, 8 ) * HOUR_IN_SECONDS;
			$d      = static function ( $ts ) {
				return gmdate( 'Y-m-d H:i:s', $ts );
			};
			$wpdb->insert( $a, array(
				'applicant_id'       => $id,
				'first_name'         => $fn,
				'last_name'          => $ln,
				'program'            => $programs[ $i % count( $programs ) ],
				'contact_email'      => strtolower( $fn . '.' . $ln ) . $i . '@example.com',
				'application_status' => $status,
				'status_updated_at'  => $d( $t0 ),
				'created_at'         => $d( $t0 - DAY_IN_SECONDS ),
			) );
			if ( 'submitted' === $status ) {
				continue;
			}
			$tid = EnrollDesk_Tickets::create( $id, EnrollDesk_Applicants::request_type_for_status( $status ), '', 'Demo data', $me );
			if ( is_wp_error( $tid ) ) {
				continue;
			}
			$upd = array( 'created_at' => $d( $t0 ) );
			if ( $i % 3 !== 0 ) { // about two thirds closed
				$upd['status']    = 'Closed';
				$upd['closed_by'] = $staff;
				$upd['closed_at'] = $d( $t0 + mt_rand( 20, 26 * 60 ) * 60 );
			} elseif ( $i % 2 === 0 ) {
				$upd['status'] = 'In Progress';
			}
			$wpdb->update( $k, $upd, array( 'ticket_id' => $tid ) );
			if ( isset( $tpl[ $status ] ) ) {
				$wpdb->insert( $l, array( 'ticket_id' => $tid, 'template_id' => $tpl[ $status ], 'sent_at' => $d( $t0 + 5 ), 'delivery_status' => 'sent' ) );
			}
			if ( 'admitted' === $status ) {
				$fail = ( 0 === $i % 9 );
				$wpdb->insert( $s, array(
					'applicant_id'    => $id,
					'ticket_id'       => $tid,
					'username'        => EnrollDesk_Provisioning::make_username( $fn, $ln ),
					'status'          => $fail ? 'failed' : 'created',
					'attempts'        => $fail ? EnrollDesk_Provisioning::MAX_ATTEMPTS : 1,
					'requested_at'    => $d( $t0 ),
					'last_attempt_at' => $d( $fail ? $t0 + 3 * HOUR_IN_SECONDS : $t0 + mt_rand( 5, 90 ) ),
					'provisioned_at'  => $fail ? null : $d( $t0 + mt_rand( 5, 90 ) ),
					'error_message'   => $fail ? 'Simulated outage: create user request timed out (HTTP 503)' : null,
				) );
				if ( isset( $tpl['account_created'] ) && ! $fail ) {
					$wpdb->insert( $l, array( 'ticket_id' => $tid, 'template_id' => $tpl['account_created'], 'sent_at' => $d( $t0 + 95 ), 'delivery_status' => 'sent' ) );
				}
			}
		}
		self::back( 'Demo data loaded: 30 fictional applicants.' );
	}

	public static function remove() {
		global $wpdb;
		self::guard();
		$like = self::PREFIX . '%';
		$k    = EnrollDesk_Database::t( 'tickets' );
		$wpdb->query( $wpdb->prepare( 'DELETE FROM `' . EnrollDesk_Database::t( 'email_log' ) . "` WHERE ticket_id IN (SELECT ticket_id FROM `$k` WHERE applicant_id LIKE %s)", $like ) );
		$wpdb->query( $wpdb->prepare( 'DELETE FROM `' . EnrollDesk_Database::t( 'student_accounts' ) . '` WHERE applicant_id LIKE %s', $like ) );
		$wpdb->query( $wpdb->prepare( "DELETE FROM `$k` WHERE applicant_id LIKE %s", $like ) );
		$wpdb->query( $wpdb->prepare( 'DELETE FROM `' . EnrollDesk_Database::t( 'applicants' ) . '` WHERE applicant_id LIKE %s', $like ) );
		self::back( 'Demo data removed.' );
	}

	private static function back( $msg ) {
		wp_safe_redirect( add_query_arg( 'demo', rawurlencode( $msg ), admin_url( 'admin.php?page=enrolldesk-status' ) ) );
		exit;
	}
}
