<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Sends template-based emails and records each one in the email log.
 * While test mode is on (the default), every message goes to one test address
 * instead of the applicant, so fictional applicants never receive real email.
 */
class EnrollDesk_Notifications {

	public static function init() {
		add_action( 'enrolldesk_status_changed', array( __CLASS__, 'on_status_changed' ), 10, 5 );
	}

	public static function on_status_changed( $applicant_id, $new_status, $old_status, $ticket_id, $notify ) {
		if ( $notify ) {
			self::send( $new_status, $applicant_id, $ticket_id );
		}
	}

	public static function test_mode() {
		return '0' !== (string) get_option( 'enrolldesk_test_mode', '1' );
	}

	public static function test_address() {
		$a = get_option( 'enrolldesk_test_address', '' );
		return is_email( $a ) ? $a : get_option( 'admin_email' );
	}

	public static function contact_info() {
		$user  = wp_get_current_user();
		$email = ( $user && $user->exists() && $user->user_email ) ? $user->user_email : get_option( 'admin_email' );
		return get_bloginfo( 'name' ) . ' at ' . $email;
	}

	public static function send( $status_key, $applicant_id, $ticket_id = null, $extra = array() ) {
		global $wpdb;
		$tpl_table = EnrollDesk_Database::t( 'email_templates' );
		$tpl       = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `$tpl_table` WHERE status_key = %s", $status_key ) );
		$a         = EnrollDesk_Applicants::find( $applicant_id );
		if ( ! $tpl || ! $a ) {
			return false;
		}
		$map     = array(
			'{first_name}'   => $a->first_name,
			'{program}'      => $a->program,
			'{ticket_id}'    => $ticket_id ? (string) $ticket_id : 'n/a',
			'{contact_info}' => self::contact_info(),
			'{username}'     => isset( $extra['username'] ) ? $extra['username'] : '',
		);
		$subject = strtr( $tpl->subject, $map );
		$body    = strtr( $tpl->body, $map );
		$to      = $a->contact_email;
		if ( self::test_mode() ) {
			$subject = '[TEST - would go to ' . $to . '] ' . $subject;
			$to      = self::test_address();
		}
		$sent = wp_mail( $to, $subject, $body );
		$wpdb->insert(
			EnrollDesk_Database::t( 'email_log' ),
			array(
				'ticket_id'       => $ticket_id ? (int) $ticket_id : null,
				'template_id'     => (int) $tpl->template_id,
				'sent_at'         => current_time( 'mysql' ),
				'delivery_status' => $sent ? 'sent' : 'failed',
			)
		);
		return $sent;
	}
}
