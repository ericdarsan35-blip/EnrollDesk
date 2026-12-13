<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Log Action page: form, review step, then confirmation. */
class EnrollDesk_Intake {

	public static function init() {
		add_action( 'admin_post_enrolldesk_confirm_action', array( __CLASS__, 'handle_confirm' ) );
	}

	private static function clean( $src ) {
		$get = function ( $key ) use ( $src ) {
			return isset( $src[ $key ] ) ? wp_unslash( $src[ $key ] ) : '';
		};
		return array(
			'applicant_id' => trim( sanitize_text_field( $get( 'applicant_id' ) ) ),
			'request_type' => sanitize_text_field( $get( 'request_type' ) ),
			'new_status'   => sanitize_key( $get( 'new_status' ) ),
			'priority'     => sanitize_text_field( $get( 'priority' ) ),
			'notes'        => sanitize_textarea_field( $get( 'notes' ) ),
		);
	}

	private static function validate( $v ) {
		$errors = array();
		if ( '' === $v['applicant_id'] ) {
			$errors[] = 'Enter an applicant ID.';
		} elseif ( ! EnrollDesk_Applicants::find( $v['applicant_id'] ) ) {
			$errors[] = 'No applicant has that ID. Add the applicant with Bulk Import first.';
		}
		if ( ! EnrollDesk_Tickets::rule_for( $v['request_type'] ) ) {
			$errors[] = 'Choose a request type.';
		}
		$statuses = EnrollDesk_Applicants::statuses();
		if ( '' !== $v['new_status'] && ! isset( $statuses[ $v['new_status'] ] ) ) {
			$errors[] = 'Choose a valid status.';
		}
		if ( '' !== $v['priority'] && ! in_array( $v['priority'], EnrollDesk_Tickets::priorities(), true ) ) {
			$errors[] = 'Choose a valid priority.';
		}
		if ( strlen( $v['notes'] ) > 2000 ) {
			$errors[] = 'Notes are limited to 2000 characters.';
		}
		return $errors;
	}

	public static function page() {
		if ( ! current_user_can( 'enrolldesk_log' ) ) {
			return;
		}
		$values = array( 'applicant_id' => '', 'request_type' => '', 'new_status' => '', 'priority' => '', 'notes' => '' );
		$errors = array();
		if ( isset( $_POST['ed_step'] ) && check_admin_referer( 'enrolldesk_log_nonce' ) ) {
			$values = self::clean( $_POST );
			if ( 'review' === $_POST['ed_step'] ) {
				$errors = self::validate( $values );
				if ( ! $errors ) {
					self::render_review( $values );
					return;
				}
			}
		}
		self::render_form( $values, $errors );
	}

	private static function hidden( $v ) {
		foreach ( $v as $k => $val ) {
			echo '<input type="hidden" name="' . esc_attr( $k ) . '" value="' . esc_attr( $val ) . '">';
		}
	}

	private static function render_form( $v, $errors ) {
		$statuses = EnrollDesk_Applicants::statuses();
		?>
		<div class="wrap">
			<h1>Log an Application Action</h1>
			<?php if ( isset( $_GET['done'] ) ) : ?>
				<div class="notice notice-success"><p>Ticket #<?php echo (int) $_GET['done']; ?> was created and the applicant's record was updated.</p></div>
			<?php endif; ?>
			<?php if ( isset( $_GET['err'] ) ) : ?>
				<div class="notice notice-error"><p><?php echo esc_html( sanitize_text_field( wp_unslash( $_GET['err'] ) ) ); ?></p></div>
			<?php endif; ?>
			<?php foreach ( $errors as $e ) : ?>
				<div class="notice notice-error"><p><?php echo esc_html( $e ); ?></p></div>
			<?php endforeach; ?>
			<p>Use this form for a single application. For many at once, use <a href="<?php echo esc_url( admin_url( 'admin.php?page=enrolldesk-import' ) ); ?>">Bulk Import</a>.</p>
			<form method="post" style="max-width:560px">
				<?php wp_nonce_field( 'enrolldesk_log_nonce' ); ?>
				<input type="hidden" name="ed_step" value="review">
				<table class="form-table" role="presentation">
					<tr><th><label for="applicant_id">Applicant ID</label></th>
						<td><input type="text" id="applicant_id" name="applicant_id" class="regular-text" maxlength="12" value="<?php echo esc_attr( $v['applicant_id'] ); ?>" required></td></tr>
					<tr><th><label for="request_type">Request type</label></th>
						<td><select id="request_type" name="request_type">
							<option value="">Choose...</option>
							<?php foreach ( EnrollDesk_Tickets::request_types() as $r ) : ?>
								<option value="<?php echo esc_attr( $r->request_type ); ?>" <?php selected( $v['request_type'], $r->request_type ); ?>><?php echo esc_html( $r->request_type ); ?></option>
							<?php endforeach; ?>
						</select></td></tr>
					<tr><th><label for="new_status">New status</label></th>
						<td><select id="new_status" name="new_status">
							<option value="">No change</option>
							<?php foreach ( $statuses as $key => $label ) : ?>
								<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $v['new_status'], $key ); ?>><?php echo esc_html( $label ); ?></option>
							<?php endforeach; ?>
						</select>
						<p class="description">Choosing Admitted will start creation of the student's institutional email account once that feature is added.</p></td></tr>
					<tr><th><label for="priority">Priority</label></th>
						<td><select id="priority" name="priority">
							<option value="">Use the default for this request type</option>
							<?php foreach ( EnrollDesk_Tickets::priorities() as $p ) : ?>
								<option value="<?php echo esc_attr( $p ); ?>" <?php selected( $v['priority'], $p ); ?>><?php echo esc_html( $p ); ?></option>
							<?php endforeach; ?>
						</select></td></tr>
					<tr><th><label for="notes">Notes</label></th>
						<td><textarea id="notes" name="notes" rows="4" class="large-text" maxlength="2000"><?php echo esc_textarea( $v['notes'] ); ?></textarea></td></tr>
				</table>
				<?php submit_button( 'Review', 'primary', 'submit', false ); ?>
			</form>
		</div>
		<?php
	}

	private static function render_review( $v ) {
		$a        = EnrollDesk_Applicants::find( $v['applicant_id'] );
		$rule     = EnrollDesk_Tickets::rule_for( $v['request_type'] );
		$statuses = EnrollDesk_Applicants::statuses();
		$new      = '' === $v['new_status'] ? 'No change' : $statuses[ $v['new_status'] ];
		$cur      = isset( $statuses[ $a->application_status ] ) ? $statuses[ $a->application_status ] : $a->application_status;
		$prio     = '' === $v['priority'] ? $rule->default_priority . ' (default for this type)' : $v['priority'];
		?>
		<div class="wrap">
			<h1>Review and Confirm</h1>
			<p>Nothing has been saved yet. Check the details, then confirm.</p>
			<table class="widefat striped" style="max-width:560px">
				<tr><td>Applicant</td><td><?php echo esc_html( $a->applicant_id . ' - ' . $a->first_name . ' ' . $a->last_name ); ?></td></tr>
				<tr><td>Request type</td><td><?php echo esc_html( $v['request_type'] ); ?></td></tr>
				<tr><td>Routed to</td><td><?php echo esc_html( $rule->department ); ?></td></tr>
				<tr><td>Status</td><td><?php echo esc_html( $cur . ' to ' . $new ); ?></td></tr>
				<tr><td>Priority</td><td><?php echo esc_html( $prio ); ?></td></tr>
				<tr><td>Notes</td><td><?php echo nl2br( esc_html( $v['notes'] ) ); ?></td></tr>
			</table>
			<div style="margin-top:16px">
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline">
					<?php wp_nonce_field( 'enrolldesk_confirm_nonce' ); ?>
					<input type="hidden" name="action" value="enrolldesk_confirm_action">
					<?php self::hidden( $v ); ?>
					<?php submit_button( 'Confirm and create ticket', 'primary', 'submit', false ); ?>
				</form>
				<form method="post" style="display:inline">
					<?php wp_nonce_field( 'enrolldesk_log_nonce' ); ?>
					<input type="hidden" name="ed_step" value="edit">
					<?php self::hidden( $v ); ?>
					<?php submit_button( 'Go back and edit', 'secondary', 'submit', false ); ?>
				</form>
			</div>
		</div>
		<?php
	}

	public static function handle_confirm() {
		if ( ! current_user_can( 'enrolldesk_log' ) ) {
			wp_die( 'You do not have permission to do that.' );
		}
		check_admin_referer( 'enrolldesk_confirm_nonce' );
		$v      = self::clean( $_POST );
		$errors = self::validate( $v );
		$base   = admin_url( 'admin.php?page=enrolldesk-log' );
		if ( $errors ) {
			wp_safe_redirect( add_query_arg( 'err', rawurlencode( $errors[0] ), $base ) );
			exit;
		}
		$ticket_id = EnrollDesk_Tickets::create( $v['applicant_id'], $v['request_type'], $v['priority'], $v['notes'], get_current_user_id() );
		if ( is_wp_error( $ticket_id ) ) {
			wp_safe_redirect( add_query_arg( 'err', rawurlencode( $ticket_id->get_error_message() ), $base ) );
			exit;
		}
		if ( '' !== $v['new_status'] ) {
			EnrollDesk_Applicants::set_status( $v['applicant_id'], $v['new_status'], $ticket_id, true );
		}
		wp_safe_redirect( add_query_arg( 'done', $ticket_id, $base ) );
		exit;
	}
}
