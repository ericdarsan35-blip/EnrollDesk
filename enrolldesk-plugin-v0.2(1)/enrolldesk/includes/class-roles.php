<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Adds the three EnrollDesk roles and their capabilities.
 * WordPress administrators receive every EnrollDesk capability.
 */
class EnrollDesk_Roles {

	public static function init() {
		add_action( 'user_register', array( __CLASS__, 'maybe_create_staff' ), 20, 1 );
		add_action( 'profile_update', array( __CLASS__, 'maybe_create_staff' ), 20, 1 );
		add_action( 'set_user_role', array( __CLASS__, 'maybe_create_staff' ), 20, 1 );
	}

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

	private static function role_and_department( $user ) {
		$roles = (array) $user->roles;
		if ( in_array( 'enrolldesk_it', $roles, true ) ) {
			return array( 'enrolldesk_it', 'IT' );
		}
		if ( in_array( 'enrolldesk_support', $roles, true ) ) {
			return array( 'enrolldesk_support', 'Admissions' );
		}
		if ( in_array( 'enrolldesk_admissions', $roles, true ) ) {
			return array( 'enrolldesk_admissions', 'Admissions' );
		}
		return array( 'administrator', 'Admissions' );
	}

	/** Creates or refreshes the staff row for any user who holds an EnrollDesk role. */
	public static function maybe_create_staff( $user_id ) {
		$user = get_userdata( $user_id );
		if ( ! $user ) {
			return;
		}
		foreach ( array_keys( self::role_definitions() ) as $slug ) {
			if ( in_array( $slug, (array) $user->roles, true ) ) {
				self::get_staff_id( $user_id, true );
				return;
			}
		}
	}

	/**
	 * Returns the staff_id for a WordPress user, creating the staff row the first time.
	 */
	public static function get_staff_id( $user_id, $refresh = false ) {
		global $wpdb;
		$table = EnrollDesk_Database::t( 'staff' );
		$user  = get_userdata( $user_id );
		if ( ! $user ) {
			return 0;
		}
		list( $role, $dept ) = self::role_and_department( $user );
		$id = $wpdb->get_var( $wpdb->prepare( "SELECT staff_id FROM `$table` WHERE wp_user_id = %d", $user_id ) );
		if ( $id ) {
			if ( $refresh ) {
				$wpdb->update(
					$table,
					array(
						'full_name'  => substr( $user->display_name, 0, 100 ),
						'department' => $dept,
						'email'      => substr( $user->user_email, 0, 100 ),
						'role'       => $role,
					),
					array( 'staff_id' => (int) $id )
				);
			}
			return (int) $id;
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
