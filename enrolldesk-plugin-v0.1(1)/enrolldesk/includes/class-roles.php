<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Adds the three EnrollDesk roles and their capabilities.
 * WordPress administrators receive every EnrollDesk capability.
 */
class EnrollDesk_Roles {

	public static function role_definitions() {
		return array(
			'enrolldesk_admissions' => array(
				'label' => 'EnrollDesk Admissions',
				'caps'  => array( 'enrolldesk_log', 'enrolldesk_work_own_tickets', 'enrolldesk_search_kb' ),
			),
			'enrolldesk_support'    => array(
				'label' => 'EnrollDesk Support',
				'caps'  => array( 'enrolldesk_work_tickets', 'enrolldesk_search_kb', 'enrolldesk_edit_kb' ),
			),
			'enrolldesk_it'         => array(
				'label' => 'EnrollDesk IT',
				'caps'  => array( 'enrolldesk_view_tickets', 'enrolldesk_search_kb', 'enrolldesk_manage_exceptions', 'enrolldesk_view_dashboard' ),
			),
		);
	}

	public static function all_caps() {
		$caps = array( 'enrolldesk_manage_settings', 'enrolldesk_work_tickets', 'enrolldesk_view_tickets' );
		foreach ( self::role_definitions() as $def ) {
			$caps = array_merge( $caps, $def['caps'] );
		}
		return array_values( array_unique( $caps ) );
	}

	public static function install() {
		foreach ( self::role_definitions() as $slug => $def ) {
			$role = get_role( $slug );
			if ( ! $role ) {
				$role = add_role( $slug, $def['label'], array( 'read' => true ) );
			}
			if ( $role ) {
				foreach ( $def['caps'] as $cap ) {
					$role->add_cap( $cap );
				}
			}
		}
		$admin = get_role( 'administrator' );
		if ( $admin ) {
			foreach ( self::all_caps() as $cap ) {
				$admin->add_cap( $cap );
			}
		}
	}

	/**
	 * Returns the staff_id for a WordPress user, creating the staff row the first time.
	 */
	public static function get_staff_id( $user_id ) {
		global $wpdb;
		$table = EnrollDesk_Database::t( 'staff' );
		$id    = $wpdb->get_var( $wpdb->prepare( "SELECT staff_id FROM `$table` WHERE wp_user_id = %d", $user_id ) );
		if ( $id ) {
			return (int) $id;
		}
		$user = get_userdata( $user_id );
		if ( ! $user ) {
			return 0;
		}
		$role = 'administrator';
		$dept = 'Admissions';
		if ( in_array( 'enrolldesk_it', (array) $user->roles, true ) ) {
			$role = 'enrolldesk_it';
			$dept = 'IT';
		} elseif ( in_array( 'enrolldesk_support', (array) $user->roles, true ) ) {
			$role = 'enrolldesk_support';
		} elseif ( in_array( 'enrolldesk_admissions', (array) $user->roles, true ) ) {
			$role = 'enrolldesk_admissions';
		}
		$wpdb->insert(
			$table,
			array(
				'wp_user_id' => $user_id,
				'full_name'  => substr( $user->display_name, 0, 100 ),
				'department' => $dept,
				'email'      => substr( $user->user_email, 0, 100 ),
				'role'       => $role,
				'active'     => 1,
			)
		);
		return (int) $wpdb->insert_id;
	}
}
