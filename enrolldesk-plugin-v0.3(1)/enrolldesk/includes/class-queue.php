<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Ticket queue and ticket detail screens. */
class EnrollDesk_Queue {

	public static function init() {
		add_action( 'admin_post_enrolldesk_ticket_update', array( __CLASS__, 'handle_update' ) );
	}

	public static function url( $args = array() ) {
		return add_query_arg( array_merge( array( 'page' => 'enrolldesk' ), $args ), admin_url( 'admin.php' ) );
	}

	public static function page() {
		if ( ! ( current_user_can( 'enrolldesk_view_tickets' ) || current_user_can( 'enrolldesk_work_tickets' ) || current_user_can( 'enrolldesk_work_own_tickets' ) ) ) {
			wp_die( 'You do not have permission to view this page.' );
		}
		if ( ! empty( $_GET['ticket'] ) ) {
			self::detail( (int) $_GET['ticket'] );
			return;
		}
		self::queue();
	}

	private static function queue() {
		$f = array(
			'status'   => isset( $_GET['status'] ) ? sanitize_text_field( wp_unslash( $_GET['status'] ) ) : '',
			'type'     => isset( $_GET['type'] ) ? sanitize_text_field( wp_unslash( $_GET['type'] ) ) : '',
			'priority' => isset( $_GET['priority'] ) ? sanitize_text_field( wp_unslash( $_GET['priority'] ) ) : '',
		);
		$tickets = EnrollDesk_Tickets::list_tickets( $f );
		$types   = EnrollDesk_Tickets::request_types();
		?>
		<div class="wrap">
			<h1>Ticket Queue</h1>
			<form method="get" style="margin:12px 0">
				<input type="hidden" name="page" value="enrolldesk">
				<select name="status">
					<option value="">Active (Open and In Progress)</option>
					<?php foreach ( array( 'Open', 'In Progress', 'Closed' ) as $s ) : ?>
						<option value="<?php echo esc_attr( $s ); ?>" <?php selected( $f['status'], $s ); ?>><?php echo esc_html( $s ); ?></option>
					<?php endforeach; ?>
					<option value="all" <?php selected( $f['status'], 'all' ); ?>>All</option>
				</select>
				<select name="type">
					<option value="">All request types</option>
					<?php foreach ( $types as $t ) : ?>
						<option value="<?php echo esc_attr( $t->request_type ); ?>" <?php selected( $f['type'], $t->request_type ); ?>><?php echo esc_html( $t->request_type ); ?></option>
					<?php endforeach; ?>
				</select>
				<select name="priority">
					<option value="">All priorities</option>
					<?php foreach ( EnrollDesk_Tickets::priorities() as $p ) : ?>
						<option value="<?php echo esc_attr( $p ); ?>" <?php selected( $f['priority'], $p ); ?>><?php echo esc_html( $p ); ?></option>
					<?php endforeach; ?>
				</select>
				<?php submit_button( 'Filter', 'secondary', '', false ); ?>
			</form>
			<?php if ( isset( $_GET['msg'] ) ) : ?>
				<div class="notice notice-success"><p><?php echo esc_html( sanitize_text_field( wp_unslash( $_GET['msg'] ) ) ); ?></p></div>
			<?php endif; ?>
			<table class="widefat striped">
				<thead><tr><th>#</th><th>Applicant</th><th>Request</th><th>Priority</th><th>Status</th><th>Assigned to</th><th>Created</th></tr></thead>
				<tbody>
				<?php if ( ! $tickets ) : ?>
					<tr><td colspan="7">No tickets match.</td></tr>
				<?php endif; ?>
				<?php foreach ( $tickets as $k ) : ?>
					<tr>
						<td><a href="<?php echo esc_url( self::url( array( 'ticket' => $k->ticket_id ) ) ); ?>"><?php echo (int) $k->ticket_id; ?></a></td>
						<td><?php echo esc_html( $k->first_name . ' ' . $k->last_name . ' (' . $k->applicant_id . ')' ); ?></td>
						<td><?php echo esc_html( $k->request_type ); ?></td>
						<td><?php echo esc_html( $k->priority ); ?></td>
						<td><?php echo esc_html( $k->status ); ?></td>
						<td><?php echo esc_html( $k->assignee ? $k->assignee : 'Unassigned' ); ?></td>
						<td><?php echo esc_html( $k->created_at ); ?></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
			<p class="description">Showing up to 200 tickets, highest priority first, then oldest first.</p>
		</div>
		<?php
	}

	private static function detail( $id ) {
		$k = EnrollDesk_Tickets::get( $id );
		if ( ! $k ) {
			echo '<div class="wrap"><h1>Ticket not found</h1><p>It does not exist, or you do not have access to it. <a href="' . esc_url( self::url() ) . '">Back to the queue</a></p></div>';
			return;
		}
		$can_work = EnrollDesk_Tickets::can_work( $k );
		$closed   = ( 'Closed' === $k->status );
		$kb_q     = isset( $_GET['kb'] ) ? sanitize_text_field( wp_unslash( $_GET['kb'] ) ) : '';
		$kb       = '' !== $kb_q && current_user_can( 'enrolldesk_search_kb' ) ? EnrollDesk_KB::search( $kb_q ) : array();
		?>
		<div class="wrap">
			<h1>Ticket #<?php echo (int) $k->ticket_id; ?></h1>
			<p><a href="<?php echo esc_url( self::url() ); ?>">&larr; Back to the queue</a></p>
			<?php if ( isset( $_GET['msg'] ) ) : ?>
				<div class="notice notice-success"><p><?php echo esc_html( sanitize_text_field( wp_unslash( $_GET['msg'] ) ) ); ?></p></div>
			<?php endif; ?>
			<table class="widefat striped" style="max-width:720px">
				<tbody>
				<tr><th style="width:170px">Applicant</th><td><?php echo esc_html( $k->first_name . ' ' . $k->last_name . ' (' . $k->applicant_id . ')' ); ?></td></tr>
				<tr><th>Program</th><td><?php echo esc_html( $k->program ); ?></td></tr>
				<tr><th>Application status</th><td><?php echo esc_html( $k->application_status ); ?></td></tr>
				<tr><th>Request type</th><td><?php echo esc_html( $k->request_type ); ?> (<?php echo esc_html( $k->department ? $k->department : 'no department' ); ?>)</td></tr>
				<tr><th>Priority</th><td><?php echo esc_html( $k->priority ); ?></td></tr>
				<tr><th>Status</th><td><?php echo esc_html( $k->status ); ?></td></tr>
				<tr><th>Assigned to</th><td><?php echo esc_html( $k->assignee ? $k->assignee : 'Unassigned' ); ?></td></tr>
				<tr><th>Created by</th><td><?php echo esc_html( EnrollDesk_Tickets::created_by_name( $k ) . ' on ' . $k->created_at ); ?></td></tr>
				<?php if ( $closed ) : ?>
					<tr><th>Closed by</th><td><?php echo esc_html( EnrollDesk_Tickets::closed_by_name( $k ) . ' on ' . $k->closed_at ); ?></td></tr>
				<?php endif; ?>
				<tr><th>Notes</th><td><?php echo $k->notes ? nl2br( esc_html( $k->notes ) ) : '<em>None</em>'; ?></td></tr>
				</tbody>
			</table>

			<?php if ( $can_work && ! $closed ) : ?>
				<h2>Work this ticket</h2>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="max-width:720px">
					<?php wp_nonce_field( 'enrolldesk_ticket_update_nonce' ); ?>
					<input type="hidden" name="action" value="enrolldesk_ticket_update">
					<input type="hidden" name="ticket" value="<?php echo (int) $k->ticket_id; ?>">
					<p><label>Status
						<select name="status">
							<?php foreach ( array( 'Open', 'In Progress' ) as $s ) : ?>
								<option value="<?php echo esc_attr( $s ); ?>" <?php selected( $k->status, $s ); ?>><?php echo esc_html( $s ); ?></option>
							<?php endforeach; ?>
						</select></label></p>
					<p><label>Add a note<br><textarea name="note" rows="3" class="large-text" maxlength="1000"></textarea></label></p>
					<p>
						<button type="submit" name="do" value="save" class="button button-primary">Save</button>
						<button type="submit" name="do" value="close" class="button" onclick="return confirm('Close this ticket and email the applicant?');">Close ticket and notify applicant</button>
					</p>
				</form>
			<?php elseif ( ! $can_work && ! $closed ) : ?>
				<p><em>You can view this ticket but not change it.</em></p>
			<?php endif; ?>

			<?php if ( current_user_can( 'enrolldesk_search_kb' ) ) : ?>
				<h2>Knowledge base</h2>
				<form method="get">
					<input type="hidden" name="page" value="enrolldesk">
					<input type="hidden" name="ticket" value="<?php echo (int) $k->ticket_id; ?>">
					<input type="search" name="kb" value="<?php echo esc_attr( $kb_q ); ?>" placeholder="Search solutions" class="regular-text">
					<?php submit_button( 'Search', 'secondary', '', false ); ?>
				</form>
				<?php if ( '' !== $kb_q && ! $kb ) : ?>
					<p>No articles matched.</p>
				<?php endif; ?>
				<?php foreach ( $kb as $a ) : ?>
					<div style="max-width:720px;margin:10px 0;padding:10px;background:#fff;border:1px solid #ccd0d4">
						<strong><?php echo esc_html( $a->title ); ?></strong> <span class="description">(<?php echo esc_html( $a->request_type ); ?>)</span>
						<p><?php echo esc_html( $a->solution_text ); ?></p>
					</div>
				<?php endforeach; ?>
			<?php endif; ?>
		</div>
		<?php
	}

	public static function handle_update() {
		check_admin_referer( 'enrolldesk_ticket_update_nonce' );
		$id = isset( $_POST['ticket'] ) ? (int) $_POST['ticket'] : 0;
		$k  = EnrollDesk_Tickets::get( $id );
		if ( ! $k || ! EnrollDesk_Tickets::can_work( $k ) || 'Closed' === $k->status ) {
			wp_die( 'You do not have permission to change that ticket.' );
		}
		$note   = isset( $_POST['note'] ) ? trim( sanitize_textarea_field( wp_unslash( $_POST['note'] ) ) ) : '';
		$status = isset( $_POST['status'] ) ? sanitize_text_field( wp_unslash( $_POST['status'] ) ) : '';
		$do     = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : 'save';
		if ( '' !== $note ) {
			EnrollDesk_Tickets::append_note( $id, substr( $note, 0, 1000 ) );
		}
		if ( 'close' === $do ) {
			EnrollDesk_Tickets::close( $k );
			$msg = 'Ticket closed and the applicant was notified.';
		} else {
			EnrollDesk_Tickets::set_ticket_status( $id, $status );
			$msg = 'Ticket saved.';
		}
		wp_safe_redirect( add_query_arg( 'msg', rawurlencode( $msg ), self::url( array( 'ticket' => $id ) ) ) );
		exit;
	}
}
