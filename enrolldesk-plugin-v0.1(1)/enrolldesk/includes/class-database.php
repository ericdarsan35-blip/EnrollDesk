<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Creates the nine EnrollDesk tables, their foreign keys, and starter data.
 */
class EnrollDesk_Database {

	public static function t( $name ) {
		global $wpdb;
		return $wpdb->prefix . 'ed_' . $name;
	}

	public static function table_names() {
		return array( 'staff', 'applicants', 'tickets', 'student_accounts', 'knowledge_base', 'email_templates', 'email_log', 'routing_rules', 'import_batches' );
	}

	public static function schema( $c ) {
		$s = array();

		$s[] = 'CREATE TABLE ' . self::t( 'staff' ) . " (
  staff_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  wp_user_id BIGINT UNSIGNED NOT NULL,
  full_name VARCHAR(100) NOT NULL,
  department VARCHAR(50) NOT NULL,
  email VARCHAR(100) NOT NULL,
  role VARCHAR(30) NOT NULL,
  active TINYINT(1) NOT NULL DEFAULT 1,
  PRIMARY KEY  (staff_id),
  UNIQUE KEY wp_user_id (wp_user_id)
) $c;";

		$s[] = 'CREATE TABLE ' . self::t( 'applicants' ) . " (
  applicant_id VARCHAR(12) NOT NULL,
  first_name VARCHAR(50) NOT NULL,
  last_name VARCHAR(50) NOT NULL,
  program VARCHAR(100) NOT NULL,
  contact_email VARCHAR(100) NOT NULL,
  application_status VARCHAR(30) NOT NULL DEFAULT 'submitted',
  status_updated_at DATETIME NOT NULL,
  created_at DATETIME NOT NULL,
  PRIMARY KEY  (applicant_id)
) $c;";

		$s[] = 'CREATE TABLE ' . self::t( 'tickets' ) . " (
  ticket_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  applicant_id VARCHAR(12) NOT NULL,
  created_by INT UNSIGNED NOT NULL,
  assigned_to INT UNSIGNED NULL DEFAULT NULL,
  closed_by INT UNSIGNED NULL DEFAULT NULL,
  request_type VARCHAR(40) NOT NULL,
  priority ENUM('Low','Normal','High') NOT NULL DEFAULT 'Normal',
  status ENUM('Open','In Progress','Closed') NOT NULL DEFAULT 'Open',
  notes TEXT NULL,
  created_at DATETIME NOT NULL,
  closed_at DATETIME NULL DEFAULT NULL,
  PRIMARY KEY  (ticket_id),
  KEY idx_status_assigned (status, assigned_to),
  KEY idx_created_at (created_at),
  KEY idx_applicant (applicant_id)
) $c;";

		$s[] = 'CREATE TABLE ' . self::t( 'student_accounts' ) . " (
  account_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  applicant_id VARCHAR(12) NOT NULL,
  ticket_id INT UNSIGNED NULL DEFAULT NULL,
  username VARCHAR(40) NOT NULL,
  status ENUM('pending','created','failed') NOT NULL DEFAULT 'pending',
  attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
  requested_at DATETIME NOT NULL,
  provisioned_at DATETIME NULL DEFAULT NULL,
  last_attempt_at DATETIME NULL DEFAULT NULL,
  error_message VARCHAR(255) NULL DEFAULT NULL,
  PRIMARY KEY  (account_id),
  UNIQUE KEY uq_applicant (applicant_id),
  UNIQUE KEY uq_username (username),
  KEY idx_status (status)
) $c;";

		$s[] = 'CREATE TABLE ' . self::t( 'knowledge_base' ) . " (
  article_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  created_by INT UNSIGNED NULL DEFAULT NULL,
  request_type VARCHAR(40) NOT NULL,
  title VARCHAR(150) NOT NULL,
  keywords VARCHAR(255) NOT NULL,
  solution_text TEXT NOT NULL,
  updated_at DATETIME NOT NULL,
  PRIMARY KEY  (article_id),
  FULLTEXT KEY ft_search (title, keywords)
) $c;";

		$s[] = 'CREATE TABLE ' . self::t( 'email_templates' ) . " (
  template_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  status_key VARCHAR(40) NOT NULL,
  subject VARCHAR(150) NOT NULL,
  body TEXT NOT NULL,
  PRIMARY KEY  (template_id),
  UNIQUE KEY uq_status_key (status_key)
) $c;";

		$s[] = 'CREATE TABLE ' . self::t( 'email_log' ) . " (
  log_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  ticket_id INT UNSIGNED NULL DEFAULT NULL,
  template_id INT UNSIGNED NOT NULL,
  sent_at DATETIME NOT NULL,
  delivery_status ENUM('sent','failed') NOT NULL,
  PRIMARY KEY  (log_id)
) $c;";

		$s[] = 'CREATE TABLE ' . self::t( 'routing_rules' ) . " (
  rule_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  request_type VARCHAR(40) NOT NULL,
  department VARCHAR(50) NOT NULL,
  default_priority ENUM('Low','Normal','High') NOT NULL DEFAULT 'Normal',
  PRIMARY KEY  (rule_id),
  UNIQUE KEY uq_request_type (request_type)
) $c;";

		$s[] = 'CREATE TABLE ' . self::t( 'import_batches' ) . " (
  batch_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  uploaded_by INT UNSIGNED NOT NULL,
  file_name VARCHAR(150) NOT NULL,
  rows_read INT UNSIGNED NOT NULL DEFAULT 0,
  rows_valid INT UNSIGNED NOT NULL DEFAULT 0,
  rows_rejected INT UNSIGNED NOT NULL DEFAULT 0,
  uploaded_at DATETIME NOT NULL,
  PRIMARY KEY  (batch_id)
) $c;";

		return $s;
	}

	/** table, constraint name, column, referenced table, referenced column */
	public static function foreign_keys() {
		global $wpdb;
		return array(
			array( 'staff', 'ed_fk_staff_wpuser', 'wp_user_id', $wpdb->users, 'ID' ),
			array( 'tickets', 'ed_fk_tickets_applicant', 'applicant_id', self::t( 'applicants' ), 'applicant_id' ),
			array( 'tickets', 'ed_fk_tickets_created', 'created_by', self::t( 'staff' ), 'staff_id' ),
			array( 'tickets', 'ed_fk_tickets_assigned', 'assigned_to', self::t( 'staff' ), 'staff_id' ),
			array( 'tickets', 'ed_fk_tickets_closed', 'closed_by', self::t( 'staff' ), 'staff_id' ),
			array( 'student_accounts', 'ed_fk_accounts_applicant', 'applicant_id', self::t( 'applicants' ), 'applicant_id' ),
			array( 'student_accounts', 'ed_fk_accounts_ticket', 'ticket_id', self::t( 'tickets' ), 'ticket_id' ),
			array( 'knowledge_base', 'ed_fk_kb_created', 'created_by', self::t( 'staff' ), 'staff_id' ),
			array( 'email_log', 'ed_fk_log_ticket', 'ticket_id', self::t( 'tickets' ), 'ticket_id' ),
			array( 'email_log', 'ed_fk_log_template', 'template_id', self::t( 'email_templates' ), 'template_id' ),
			array( 'import_batches', 'ed_fk_batches_user', 'uploaded_by', self::t( 'staff' ), 'staff_id' ),
		);
	}

	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$charset = $wpdb->get_charset_collate();
		foreach ( self::schema( $charset ) as $sql ) {
			dbDelta( $sql );
		}
		self::add_foreign_keys();
		self::seed();
	}

	private static function add_foreign_keys() {
		global $wpdb;
		$errors = array();
		$wpdb->suppress_errors( true );
		foreach ( self::foreign_keys() as $fk ) {
			list( $short, $name, $col, $ref_table, $ref_col ) = $fk;
			$table  = self::t( $short );
			$exists = $wpdb->get_var(
				$wpdb->prepare(
					"SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = %s AND TABLE_NAME = %s AND CONSTRAINT_NAME = %s AND CONSTRAINT_TYPE = 'FOREIGN KEY'",
					DB_NAME,
					$table,
					$name
				)
			);
			if ( $exists ) {
				continue;
			}
			$result = $wpdb->query( "ALTER TABLE `$table` ADD CONSTRAINT `$name` FOREIGN KEY (`$col`) REFERENCES `$ref_table` (`$ref_col`) ON DELETE RESTRICT" );
			if ( false === $result ) {
				$errors[] = $name . ': ' . $wpdb->last_error;
			}
		}
		$wpdb->suppress_errors( false );
		update_option( 'enrolldesk_fk_errors', $errors );
	}

	private static function seed() {
		global $wpdb;
		$now = current_time( 'mysql' );

		$rules = self::t( 'routing_rules' );
		if ( 0 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM `$rules`" ) ) {
			$data = array(
				array( 'Missing documents', 'Admissions', 'High' ),
				array( 'Admission decision', 'Admissions', 'Normal' ),
				array( 'Status change', 'Admissions', 'Normal' ),
				array( 'Account access', 'IT', 'Normal' ),
			);
			foreach ( $data as $r ) {
				$wpdb->insert( $rules, array( 'request_type' => $r[0], 'department' => $r[1], 'default_priority' => $r[2] ) );
			}
		}

		$tpl = self::t( 'email_templates' );
		if ( 0 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM `$tpl`" ) ) {
			$footer = "\n\nIf you have questions, reply to this message or contact {contact_info}.\nTicket number: {ticket_id}";
			$data   = array(
				array( 'documents_missing', 'Action needed: documents missing from your application', "Hello {first_name},\n\nWe are still missing documents needed to review your application. Please send the items listed in your application checklist as soon as you can." . $footer ),
				array( 'under_review', 'Your application is under review', "Hello {first_name},\n\nWe have received your application and it is now under review. We will contact you when there is a decision." . $footer ),
				array( 'admitted', 'Your admission decision', "Hello {first_name},\n\nCongratulations. You have been admitted to {program}. Your institutional email account is being set up, and you will receive a separate message when it is ready." . $footer ),
				array( 'denied', 'Your admission decision', "Hello {first_name},\n\nThank you for applying. We were unable to offer you admission at this time. Please contact us to talk about other options." . $footer ),
				array( 'ticket_closed', 'Your request has been resolved', "Hello {first_name},\n\nYour request has been resolved and the ticket is now closed. If the problem continues, contact us using the information below." . $footer ),
				array( 'account_created', 'Your institutional email account is ready', "Hello {first_name},\n\nYour institutional email account has been created.\nUsername: {username}\n\nTo activate it, follow the activation instructions provided by the college. For your security, we never send passwords by email." . $footer ),
			);
			foreach ( $data as $t ) {
				$wpdb->insert( $tpl, array( 'status_key' => $t[0], 'subject' => $t[1], 'body' => $t[2] ) );
			}
		}

		$kb = self::t( 'knowledge_base' );
		if ( 0 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM `$kb`" ) ) {
			$data = array(
				array( 'Missing documents', 'Applicant says documents were already sent', 'documents missing sent transcript checklist', 'Check the document log first. If the item was not received, send the missing-documents message with the corrected checklist.' ),
				array( 'Missing documents', 'How to extend a document deadline', 'extension deadline documents extend', 'Approve a short extension only when the applicant has a documented reason, and record the new date in the ticket notes.' ),
				array( 'Account access', 'Student cannot sign in to the new email account', 'login sign in email account password activation', 'Confirm the account shows as created. Resend the activation instructions. If the account shows failed, send the ticket to IT.' ),
			);
			foreach ( $data as $a ) {
				$wpdb->insert( $kb, array( 'request_type' => $a[0], 'title' => $a[1], 'keywords' => $a[2], 'solution_text' => $a[3], 'updated_at' => $now ) );
			}
		}
	}
}
