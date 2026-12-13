<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Tickets: creation, routing, assignment, who can see and work them, and closing.
 */
class EnrollDesk_Tickets {

	public static function priorities() {
		return array( 'Low', 'Normal', 'High' );
	}

	public static function request_types() {
		global $wpdb;
		$t = EnrollDesk_Database::t( 'routing_rules' );
		return $wpdb->get_results( "SELECT * FROM `$t` ORDER BY rule_id" );
	}

	public static function rule_for( $request_type ) {
		global $wpdb;
		$t = EnrollDesk_Database::t( 'routing_rules' );
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `$t` WHERE request_type = %s", $request_type ) );
	}

	public static function current_staff() {
		global $wpdb;
		$id = EnrollDesk_Roles::get_staff_id( get_current_user_id() );
		if ( ! $id ) {
			return null;
		}
		$t = EnrollDesk_Database::t( 'staff' );
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `$t` WHERE staff_id = %d", $id ) );
	}

	/** Picks the active support or IT person in the department with the fewest open tickets. */
	public static function pick_assignee( $department ) {
		global $wpdb;
		$staff = EnrollDesk_Database::t( 'staff' );
		$tk    = EnrollDesk_Database::t( 'tickets' );
		$sql   = "SELECT s.staff_id FROM `$staff` s
			LEFT JOIN `$tk` k ON k.assigned_to = s.staff_id AND k.status <> 'Closed'
			WHERE s.active = 1 AND s.department = %s AND s.role IN ('enrolldesk_support','enrolldesk_it')
			GROUP BY s.staff_id ORDER BY COUNT(k.ticket_id) ASC, s.staff_id ASC LIMIT 1";
		$id    = $wpdb->get_var( $wpdb->prepare( $sql, $department ) );
		return $id ? (int) $id : null;
	}

	/**
	 * Creates a ticket for an existing applicant. The routing rule sets the department
	 * and the default priority. Returns the new ticket id, or a WP_Error.
	 */
	public static function create( $applicant_id, $request_type, $priority, $notes, $user_id ) {
		global $wpdb;
		$rule = self::rule_for( $request_type );
		if ( ! $rule ) {
			return new WP_Error( 'no_rule', 'There is no routing rule for that request type.' );
		}
		if ( ! EnrollDesk_Applicants::find( $applicant_id ) ) {
			return new WP_Error( 'no_applicant', 'Applicant not found.' );
		}
		$creator = EnrollDesk_Roles::get_staff_id( $user_id );
		if ( ! $creator ) {
			return new WP_Error( 'no_staff', 'Your user account could not be matched to a staff record.' );
		}
		if ( ! in_array( $priority, self::priorities(), true ) ) {
			$priority = $rule->default_priority;
		}
		$ok = $wpdb->insert(
			EnrollDesk_Database::t( 'tickets' ),
			array(
				'applicant_id' => $applicant_id,
				'created_by'   => $creator,
				'assigned_to'  => self::pick_assignee( $rule->department ),
				'request_type' => $request_type,
				'priority'     => $priority,
				'status'       => 'Open',
				'notes'        => $notes,
				'created_at'   => current_time( 'mysql' ),
			)
		);
		if ( ! $ok ) {
			return new WP_Error( 'db', 'The ticket could not be saved.' );
		}
		return (int) $wpdb->insert_id;
	}

	/** SQL fragment limiting tickets to what the current user may see. */
	private static function visibility() {
		if ( current_user_can( 'enrolldesk_manage_settings' ) ) {
			return array( '1=1', array() );
		}
		$staff = self::current_staff();
		if ( ! $staff ) {
			return array( '1=0', array() );
		}
		if ( current_user_can( 'enrolldesk_work_tickets' ) || current_user_can( 'enrolldesk_view_tickets' ) ) {
			return array( 'r.department = %s', array( $staff->department ) );
		}
		if ( current_user_can( 'enrolldesk_work_own_tickets' ) ) {
			return array( 'k.created_by = %d', array( (int) $staff->staff_id ) );
		}
		return array( '1=0', array() );
	}

	private static function base_select() {
		$k = EnrollDesk_Database::t( 'tickets' );
		$r = EnrollDesk_Database::t( 'routing_rules' );
		$a = EnrollDesk_Database::t( 'applicants' );
		$s = EnrollDesk_Database::t( 'staff' );
		return "SELECT k.*, r.department, a.first_name, a.last_name, a.program, a.application_status, s.full_name AS assignee
			FROM `$k` k
			LEFT JOIN `$r` r ON r.request_type = k.request_type
			JOIN `$a` a ON a.applicant_id = k.applicant_id
			LEFT JOIN `$s` s ON s.staff_id = k.assigned_to";
	}

	public static function list_tickets( $filters ) {
		global $wpdb;
		list( $vis, $params ) = self::visibility();
		$where  = array( $vis );
		$status = isset( $filters['status'] ) ? $filters['status'] : '';
		if ( in_array( $status, array( 'Open', 'In Progress', 'Closed' ), true ) ) {
			$where[]  = 'k.status = %s';
			$params[] = $status;
		} elseif ( 'all' !== $status ) {
			$where[] = "k.status <> 'Closed'";
		}
		if ( ! empty( $filters['type'] ) ) {
			$where[]  = 'k.request_type = %s';
			$params[] = $filters['type'];
		}
		if ( ! empty( $filters['priority'] ) && in_array( $filters['priority'], self::priorities(), true ) ) {
			$where[]  = 'k.priority = %s';
			$params[] = $filters['priority'];
		}
		$sql = self::base_select() . ' WHERE ' . implode( ' AND ', $where ) . " ORDER BY FIELD(k.priority,'High','Normal','Low'), k.created_at ASC LIMIT 200";
		return $wpdb->get_results( $params ? $wpdb->prepare( $sql, $params ) : $sql );
	}

	/** Returns one ticket if the current user may see it, otherwise null. */
	public static function get( $ticket_id ) {
		global $wpdb;
		list( $vis, $params ) = self::visibility();
		array_unshift( $params, (int) $ticket_id );
		$sql = self::base_select() . ' WHERE k.ticket_id = %d AND ' . $vis;
		return $wpdb->get_row( $wpdb->prepare( $sql, $params ) );
	}

	public static function can_work( $ticket ) {
		if ( current_user_can( 'enrolldesk_manage_settings' ) || current_user_can( 'enrolldesk_work_tickets' ) ) {
			return true;
		}
		if ( current_user_can( 'enrolldesk_work_own_tickets' ) ) {
			$staff = self::current_staff();
			return $staff && (int) $ticket->created_by === (int) $staff->staff_id;
		}
		// IT staff can work tickets routed to IT (account exceptions); other tickets stay view-only.
		if ( current_user_can( 'enrolldesk_manage_exceptions' ) ) {
			$staff = self::current_staff();
			return $staff && 'IT' === $staff->department && isset( $ticket->department ) && 'IT' === $ticket->department;
		}
		return false;
	}

	public static function created_by_name( $ticket ) {
		global $wpdb;
		$t = EnrollDesk_Database::t( 'staff' );
		return (string) $wpdb->get_var( $wpdb->prepare( "SELECT full_name FROM `$t` WHERE staff_id = %d", $ticket->created_by ) );
	}

	public static function closed_by_name( $ticket ) {
		global $wpdb;
		if ( ! $ticket->closed_by ) {
			return '';
		}
		$t = EnrollDesk_Database::t( 'staff' );
		return (string) $wpdb->get_var( $wpdb->prepare( "SELECT full_name FROM `$t` WHERE staff_id = %d", $ticket->closed_by ) );
	}

	public static function append_note( $ticket_id, $text ) {
		global $wpdb;
		$t     = EnrollDesk_Database::t( 'tickets' );
		$staff = self::current_staff();
		$line  = '[' . current_time( 'Y-m-d H:i' ) . ' ' . ( $staff ? $staff->full_name : 'Staff' ) . '] ' . $text;
		$old   = (string) $wpdb->get_var( $wpdb->prepare( "SELECT notes FROM `$t` WHERE ticket_id = %d", $ticket_id ) );
		$wpdb->update( $t, array( 'notes' => ( '' === $old ? '' : $old . "\n" ) . $line ), array( 'ticket_id' => (int) $ticket_id ) );
	}

	public static function set_ticket_status( $ticket_id, $status ) {
		global $wpdb;
		if ( ! in_array( $status, array( 'Open', 'In Progress' ), true ) ) {
			return false;
		}
		return false !== $wpdb->update( EnrollDesk_Database::t( 'tickets' ), array( 'status' => $status ), array( 'ticket_id' => (int) $ticket_id ) );
	}

	/** Closes the ticket and emails the applicant using the ticket_closed template. */
	public static function close( $ticket ) {
		global $wpdb;
		$staff = self::current_staff();
		$wpdb->update(
			EnrollDesk_Database::t( 'tickets' ),
			array(
				'status'    => 'Closed',
				'closed_by' => $staff ? (int) $staff->staff_id : null,
				'closed_at' => current_time( 'mysql' ),
			),
			array( 'ticket_id' => (int) $ticket->ticket_id )
		);
		return EnrollDesk_Notifications::send( 'ticket_closed', $ticket->applicant_id, (int) $ticket->ticket_id );
	}
}
