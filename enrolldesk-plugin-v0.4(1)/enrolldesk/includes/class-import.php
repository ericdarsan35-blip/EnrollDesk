<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Bulk Import: upload a CSV, review valid and rejected rows, then confirm. */
class EnrollDesk_Import {

	const ROW_LIMIT = 50;
	const MAX_BYTES = 1048576;

	public static function init() {
		add_action( 'admin_post_enrolldesk_import_confirm', array( __CLASS__, 'handle_confirm' ) );
		add_action( 'admin_post_enrolldesk_import_rejected', array( __CLASS__, 'download_rejected' ) );
		add_action( 'admin_post_enrolldesk_csv_template', array( __CLASS__, 'download_template' ) );
	}

	public static function columns() {
		return array( 'applicant_id', 'first_name', 'last_name', 'program', 'contact_email', 'application_status' );
	}

	/** Returns one error message for a row, or an empty string if the row is valid. Normalizes status in place. */
	public static function validate_row( &$r, &$seen ) {
		$id = $r['applicant_id'];
		if ( ! preg_match( '/^[A-Za-z0-9-]{1,12}$/', $id ) ) {
			return 'Applicant ID must be 1 to 12 letters, numbers, or dashes';
		}
		if ( isset( $seen[ strtolower( $id ) ] ) ) {
			return 'Duplicate applicant ID in this file';
		}
		if ( '' === $r['first_name'] || strlen( $r['first_name'] ) > 50 ) {
			return 'First name is missing or longer than 50 characters';
		}
		if ( '' === $r['last_name'] || strlen( $r['last_name'] ) > 50 ) {
			return 'Last name is missing or longer than 50 characters';
		}
		if ( '' === $r['program'] || strlen( $r['program'] ) > 100 ) {
			return 'Program is missing or longer than 100 characters';
		}
		if ( '' === $r['contact_email'] ) {
			return 'Missing contact email';
		}
		if ( strlen( $r['contact_email'] ) > 100 || ! is_email( $r['contact_email'] ) ) {
			return 'Contact email is not valid';
		}
		$status = strtolower( str_replace( ' ', '_', $r['application_status'] ) );
		$valid  = EnrollDesk_Applicants::statuses();
		if ( ! isset( $valid[ $status ] ) ) {
			return 'Status value not recognized';
		}
		$r['application_status'] = $status;
		$seen[ strtolower( $id ) ] = true;
		return '';
	}

	/** Reads and validates a CSV file. Returns array(read, valid, rejected) or a WP_Error. */
	public static function parse_csv( $path ) {
		$h = fopen( $path, 'r' );
		if ( ! $h ) {
			return new WP_Error( 'open', 'The file could not be read.' );
		}
		$header = fgetcsv( $h, 0, ',', '"', '\\' );
		if ( ! $header ) {
			fclose( $h );
			return new WP_Error( 'empty', 'The file is empty.' );
		}
		$header[0] = preg_replace( '/^\xEF\xBB\xBF/', '', (string) $header[0] );
		$index     = array();
		foreach ( $header as $i => $name ) {
			$index[ strtolower( trim( (string) $name ) ) ] = $i;
		}
		$missing = array_diff( self::columns(), array_keys( $index ) );
		if ( $missing ) {
			fclose( $h );
			return new WP_Error( 'columns', 'The file is missing these columns: ' . implode( ', ', $missing ) . '. Download the template to see the expected columns.' );
		}
		$read     = 0;
		$valid    = array();
		$rejected = array();
		$seen     = array();
		$line     = 1;
		while ( false !== ( $row = fgetcsv( $h, 0, ',', '"', '\\' ) ) ) {
			$line++;
			if ( 1 === count( $row ) && ( null === $row[0] || '' === trim( $row[0] ) ) ) {
				continue;
			}
			$read++;
			if ( $read > self::ROW_LIMIT ) {
				fclose( $h );
				return new WP_Error( 'limit', 'The file has more than ' . self::ROW_LIMIT . ' rows. Split it into smaller files.' );
			}
			$r = array();
			foreach ( self::columns() as $c ) {
				$r[ $c ] = isset( $row[ $index[ $c ] ] ) ? trim( (string) $row[ $index[ $c ] ] ) : '';
			}
			$err = self::validate_row( $r, $seen );
			if ( '' === $err ) {
				$valid[] = $r;
			} else {
				$rejected[] = array( 'row' => $line, 'applicant_id' => $r['applicant_id'], 'reason' => $err );
			}
		}
		fclose( $h );
		if ( 0 === $read ) {
			return new WP_Error( 'norows', 'The file has a header but no data rows.' );
		}
		return array( 'read' => $read, 'valid' => $valid, 'rejected' => $rejected );
	}

	public static function page() {
		if ( ! current_user_can( 'enrolldesk_log' ) ) {
			return;
		}
		$error = '';
		if ( isset( $_POST['ed_upload'] ) && check_admin_referer( 'enrolldesk_upload_nonce' ) ) {
			$f = isset( $_FILES['csv'] ) ? $_FILES['csv'] : null;
			if ( ! $f || UPLOAD_ERR_OK !== $f['error'] || ! is_uploaded_file( $f['tmp_name'] ) ) {
				$error = 'Choose a CSV file to upload.';
			} elseif ( $f['size'] > self::MAX_BYTES ) {
				$error = 'The file is larger than 1 MB.';
			} elseif ( 'csv' !== strtolower( pathinfo( $f['name'], PATHINFO_EXTENSION ) ) ) {
				$error = 'The file must be a .csv file.';
			} else {
				$result = self::parse_csv( $f['tmp_name'] );
				if ( is_wp_error( $result ) ) {
					$error = $result->get_error_message();
				} else {
					$token = bin2hex( random_bytes( 16 ) );
					$result['file'] = sanitize_file_name( $f['name'] );
					$result['user'] = get_current_user_id();
					set_transient( 'enrolldesk_import_' . $token, $result, HOUR_IN_SECONDS );
					self::render_review( $token, $result );
					return;
				}
			}
		}
		self::render_upload( $error );
	}

	private static function render_upload( $error ) {
		?>
		<div class="wrap">
			<h1>Bulk Import</h1>
			<?php if ( $error ) : ?>
				<div class="notice notice-error"><p><?php echo esc_html( $error ); ?></p></div>
			<?php endif; ?>
			<?php if ( isset( $_GET['imported'] ) ) : ?>
				<div class="notice notice-success"><p>
					Import finished: <?php echo (int) $_GET['imported']; ?> rows saved
					(<?php echo (int) $_GET['added']; ?> new applicants, <?php echo (int) $_GET['updated']; ?> updated),
					<?php echo (int) $_GET['tickets']; ?> tickets created.
				</p></div>
			<?php endif; ?>
			<?php if ( isset( $_GET['err'] ) ) : ?>
				<div class="notice notice-error"><p><?php echo esc_html( sanitize_text_field( wp_unslash( $_GET['err'] ) ) ); ?></p></div>
			<?php endif; ?>
			<p>Upload a spreadsheet saved as CSV instead of entering each application by hand. Up to <?php echo (int) self::ROW_LIMIT; ?> rows per file.
				<a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=enrolldesk_csv_template' ), 'enrolldesk_template' ) ); ?>">Download the CSV template</a>.</p>
			<p>Use fictional applicants only while testing.</p>
			<form method="post" enctype="multipart/form-data">
				<?php wp_nonce_field( 'enrolldesk_upload_nonce' ); ?>
				<input type="hidden" name="ed_upload" value="1">
				<p><input type="file" name="csv" accept=".csv" required></p>
				<?php submit_button( 'Upload and check', 'primary', 'submit', false ); ?>
			</form>
		</div>
		<?php
	}

	private static function render_review( $token, $res ) {
		$nv       = count( $res['valid'] );
		$nr       = count( $res['rejected'] );
		$statuses = EnrollDesk_Applicants::statuses();
		?>
		<div class="wrap">
			<h1>Bulk Import: Review</h1>
			<p>File: <strong><?php echo esc_html( $res['file'] ); ?></strong> &nbsp;
				<?php echo (int) $res['read']; ?> rows read, <strong><?php echo (int) $nv; ?> valid</strong>, <strong><?php echo (int) $nr; ?> rejected</strong>.
				Nothing is saved until you confirm.</p>

			<?php if ( $nr ) : ?>
				<h2>Rejected rows</h2>
				<table class="widefat striped" style="max-width:720px">
					<thead><tr><th>Row</th><th>Applicant ID</th><th>Reason</th></tr></thead>
					<tbody>
					<?php foreach ( $res['rejected'] as $r ) : ?>
						<tr><td><?php echo (int) $r['row']; ?></td><td><?php echo esc_html( $r['applicant_id'] ); ?></td><td><?php echo esc_html( $r['reason'] ); ?></td></tr>
					<?php endforeach; ?>
					</tbody>
				</table>
				<p><a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=enrolldesk_import_rejected&token=' . $token ), 'enrolldesk_rejected_' . $token ) ); ?>">Download the rejected rows</a>, fix them, and upload them again.</p>
			<?php endif; ?>

			<?php if ( $nv ) : ?>
				<h2>Valid rows<?php echo $nv > 10 ? ' (first 10 shown)' : ''; ?></h2>
				<table class="widefat striped" style="max-width:720px">
					<thead><tr><th>Applicant ID</th><th>Name</th><th>Status</th><th>Record</th></tr></thead>
					<tbody>
					<?php foreach ( array_slice( $res['valid'], 0, 10 ) as $r ) : ?>
						<tr>
							<td><?php echo esc_html( $r['applicant_id'] ); ?></td>
							<td><?php echo esc_html( $r['first_name'] . ' ' . $r['last_name'] ); ?></td>
							<td><?php echo esc_html( $statuses[ $r['application_status'] ] ); ?></td>
							<td><?php echo EnrollDesk_Applicants::find( $r['applicant_id'] ) ? 'Update existing' : 'New'; ?></td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin-top:16px">
					<?php wp_nonce_field( 'enrolldesk_import_confirm_nonce' ); ?>
					<input type="hidden" name="action" value="enrolldesk_import_confirm">
					<input type="hidden" name="token" value="<?php echo esc_attr( $token ); ?>">
					<p><label><input type="checkbox" name="notify" value="1" checked> Send notification emails for rows whose status changes</label></p>
					<?php submit_button( 'Import ' . $nv . ' valid rows', 'primary', 'submit', false ); ?>
					<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=enrolldesk-import' ) ); ?>">Cancel</a>
				</form>
			<?php else : ?>
				<p>There are no valid rows to import. <a href="<?php echo esc_url( admin_url( 'admin.php?page=enrolldesk-import' ) ); ?>">Start over</a>.</p>
			<?php endif; ?>
		</div>
		<?php
	}

	private static function load( $token ) {
		if ( ! preg_match( '/^[a-f0-9]{32}$/', $token ) ) {
			return null;
		}
		$res = get_transient( 'enrolldesk_import_' . $token );
		if ( ! $res || (int) $res['user'] !== get_current_user_id() ) {
			return null;
		}
		return $res;
	}

	public static function handle_confirm() {
		global $wpdb;
		if ( ! current_user_can( 'enrolldesk_log' ) ) {
			wp_die( 'You do not have permission to do that.' );
		}
		check_admin_referer( 'enrolldesk_import_confirm_nonce' );
		$base  = admin_url( 'admin.php?page=enrolldesk-import' );
		$token = isset( $_POST['token'] ) ? sanitize_text_field( wp_unslash( $_POST['token'] ) ) : '';
		$res   = self::load( $token );
		if ( ! $res ) {
			wp_safe_redirect( add_query_arg( 'err', rawurlencode( 'That import has expired. Upload the file again.' ), $base ) );
			exit;
		}
		$notify  = ! empty( $_POST['notify'] );
		$apps    = EnrollDesk_Database::t( 'applicants' );
		$now     = current_time( 'mysql' );
		$added   = 0;
		$updated = 0;
		$tickets = 0;
		foreach ( $res['valid'] as $r ) {
			$existing = EnrollDesk_Applicants::find( $r['applicant_id'] );
			if ( $existing ) {
				$wpdb->update(
					$apps,
					array( 'first_name' => $r['first_name'], 'last_name' => $r['last_name'], 'program' => $r['program'], 'contact_email' => $r['contact_email'] ),
					array( 'applicant_id' => $r['applicant_id'] )
				);
				$updated++;
			} else {
				$wpdb->insert(
					$apps,
					array(
						'applicant_id'       => $r['applicant_id'],
						'first_name'         => $r['first_name'],
						'last_name'          => $r['last_name'],
						'program'            => $r['program'],
						'contact_email'      => $r['contact_email'],
						'application_status' => 'submitted',
						'status_updated_at'  => $now,
						'created_at'         => $now,
					)
				);
				$added++;
			}
			$current = $existing ? $existing->application_status : 'submitted';
			if ( $r['application_status'] !== $current ) {
				$type = EnrollDesk_Applicants::request_type_for_status( $r['application_status'] );
				$tid  = EnrollDesk_Tickets::create( $r['applicant_id'], $type, '', 'Imported from ' . $res['file'], get_current_user_id() );
				if ( ! is_wp_error( $tid ) ) {
					$tickets++;
				} else {
					$tid = null;
				}
				EnrollDesk_Applicants::set_status( $r['applicant_id'], $r['application_status'], $tid, $notify );
			}
		}
		$wpdb->insert(
			EnrollDesk_Database::t( 'import_batches' ),
			array(
				'uploaded_by'   => EnrollDesk_Roles::get_staff_id( get_current_user_id() ),
				'file_name'     => substr( $res['file'], 0, 150 ),
				'rows_read'     => (int) $res['read'],
				'rows_valid'    => count( $res['valid'] ),
				'rows_rejected' => count( $res['rejected'] ),
				'uploaded_at'   => $now,
			)
		);
		delete_transient( 'enrolldesk_import_' . $token );
		wp_safe_redirect( add_query_arg( array( 'imported' => count( $res['valid'] ), 'added' => $added, 'updated' => $updated, 'tickets' => $tickets ), $base ) );
		exit;
	}

	public static function download_rejected() {
		if ( ! current_user_can( 'enrolldesk_log' ) ) {
			wp_die( 'You do not have permission to do that.' );
		}
		$token = isset( $_GET['token'] ) ? sanitize_text_field( wp_unslash( $_GET['token'] ) ) : '';
		check_admin_referer( 'enrolldesk_rejected_' . $token );
		$res = self::load( $token );
		if ( ! $res ) {
			wp_die( 'That import has expired. Upload the file again.' );
		}
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="rejected-rows.csv"' );
		$out = fopen( 'php://output', 'w' );
		fputcsv( $out, array( 'row', 'applicant_id', 'reason' ), ',', '"', '\\' );
		foreach ( $res['rejected'] as $r ) {
			fputcsv( $out, array( $r['row'], $r['applicant_id'], $r['reason'] ), ',', '"', '\\' );
		}
		fclose( $out );
		exit;
	}

	public static function download_template() {
		if ( ! current_user_can( 'enrolldesk_log' ) ) {
			wp_die( 'You do not have permission to do that.' );
		}
		check_admin_referer( 'enrolldesk_template' );
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="enrolldesk-import-template.csv"' );
		$out = fopen( 'php://output', 'w' );
		fputcsv( $out, self::columns(), ',', '"', '\\' );
		fputcsv( $out, array( 'A-100301', 'Jordan', 'Reyes', 'Business Administration', 'jordan.reyes@example.com', 'under_review' ), ',', '"', '\\' );
		fputcsv( $out, array( 'A-100302', 'Morgan', 'Lee', 'Information Technology', 'morgan.lee@example.com', 'documents_missing' ), ',', '"', '\\' );
		fputcsv( $out, array( 'A-100303', 'Taylor', 'Khan', 'Nursing', 'taylor.khan@example.com', 'admitted' ), ',', '"', '\\' );
		fclose( $out );
		exit;
	}
}
