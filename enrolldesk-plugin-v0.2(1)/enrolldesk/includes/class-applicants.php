<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Applicant records. Every status change goes through set_status(), so the
 * notification and account-creation triggers fire no matter how the change was made
 * (form, bulk import, or anything added later).
 */
class EnrollDesk_Applicants {

	public static function statuses() {
		return array(
			'submitted'         => 'Submitted',
			'documents_missing' => 'Documents missing',
			'under_review'      => 'Under review',
			'admitted'          => 'Admitted',
			'denied'            => 'Denied',
		);
	}

	public static function find( $applicant_id ) {
		global $wpdb;
		$t = EnrollDesk_Database::t( 'applicants' );
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `$t` WHERE applicant_id = %s", $applicant_id ) );
	}

	public static function request_type_for_status( $status ) {
		if ( 'admitted' === $status || 'denied' === $status ) {
			return 'Admission decision';
		}
		if ( 'documents_missing' === $status ) {
			return 'Missing documents';
		}
		return 'Status change';
	}

	/**
	 * Changes an applicant's status and fires the triggers.
	 * Returns false if the applicant or status is not valid.
	 */
	public static function set_status( $applicant_id, $new_status, $ticket_id = null, $notify = true ) {
		global $wpdb;
		$statuses = self::statuses();
		$a        = self::find( $applicant_id );
		if ( ! $a || ! isset( $statuses[ $new_status ] ) ) {
			return false;
		}
		$old = $a->application_status;
		if ( $old === $new_status ) {
			return true;
		}
		$wpdb->update(
			EnrollDesk_Database::t( 'applicants' ),
			array(
				'application_status' => $new_status,
				'status_updated_at'  => current_time( 'mysql' ),
			),
			array( 'applicant_id' => $applicant_id )
		);
		do_action( 'enrolldesk_status_changed', $applicant_id, $new_status, $old, $ticket_id, $notify );
		if ( 'admitted' === $new_status ) {
			// Account provisioning will attach to this hook in the next version.
			do_action( 'enrolldesk_applicant_admitted', $applicant_id, $ticket_id, $notify );
		}
		return true;
	}
}
