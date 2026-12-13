<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Knowledge base screens: browse/search for all staff, add/edit for Support and administrators. */
class EnrollDesk_KBAdmin {

	public static function init() {
		add_action( 'admin_post_enrolldesk_kb_save', array( __CLASS__, 'save' ) );
	}

	private static function can_edit() {
		return current_user_can( 'enrolldesk_edit_kb' ) || current_user_can( 'enrolldesk_manage_settings' );
	}

	public static function page() {
		global $wpdb;
		if ( ! current_user_can( 'enrolldesk_search_kb' ) ) {
			wp_die( 'You do not have permission to view this page.' );
		}
		$t     = EnrollDesk_Database::t( 'knowledge_base' );
		$q     = isset( $_GET['q'] ) ? sanitize_text_field( wp_unslash( $_GET['q'] ) ) : '';
		$edit  = ( self::can_edit() && ! empty( $_GET['edit'] ) ) ? $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `$t` WHERE article_id = %d", (int) $_GET['edit'] ) ) : null;
		$rows  = '' !== $q ? EnrollDesk_KB::search( $q, 50 ) : $wpdb->get_results( "SELECT * FROM `$t` ORDER BY request_type, title" );
		$types = EnrollDesk_Tickets::request_types();
		?>
		<div class="wrap">
			<h1>Knowledge Base</h1>
			<?php if ( isset( $_GET['msg'] ) ) : ?>
				<div class="notice notice-success"><p><?php echo esc_html( sanitize_text_field( wp_unslash( $_GET['msg'] ) ) ); ?></p></div>
			<?php endif; ?>
			<?php if ( isset( $_GET['err'] ) ) : ?>
				<div class="notice notice-error"><p><?php echo esc_html( sanitize_text_field( wp_unslash( $_GET['err'] ) ) ); ?></p></div>
			<?php endif; ?>
			<form method="get" style="margin:12px 0">
				<input type="hidden" name="page" value="enrolldesk-kb">
				<input type="search" name="q" value="<?php echo esc_attr( $q ); ?>" placeholder="Search solutions" class="regular-text">
				<?php submit_button( 'Search', 'secondary', '', false ); ?>
			</form>
			<?php if ( ! $rows ) : ?><p>No articles found.</p><?php endif; ?>
			<?php foreach ( $rows as $r ) : ?>
				<div style="max-width:760px;margin:10px 0;padding:10px 14px;background:#fff;border:1px solid #ccd0d4">
					<strong><?php echo esc_html( $r->title ); ?></strong> <span class="description">(<?php echo esc_html( $r->request_type ); ?>)</span>
					<p><?php echo esc_html( $r->solution_text ); ?></p>
					<?php if ( self::can_edit() ) : ?>
						<a href="<?php echo esc_url( admin_url( 'admin.php?page=enrolldesk-kb&edit=' . (int) $r->article_id ) ); ?>">Edit</a>
					<?php endif; ?>
				</div>
			<?php endforeach; ?>

			<?php if ( self::can_edit() ) : ?>
				<h2><?php echo $edit ? 'Edit article' : 'Add an article'; ?></h2>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="max-width:760px">
					<?php wp_nonce_field( 'enrolldesk_kb_save_nonce' ); ?>
					<input type="hidden" name="action" value="enrolldesk_kb_save">
					<input type="hidden" name="article_id" value="<?php echo $edit ? (int) $edit->article_id : 0; ?>">
					<p><label>Request type<br><select name="request_type">
						<?php foreach ( $types as $ty ) : ?>
							<option value="<?php echo esc_attr( $ty->request_type ); ?>" <?php selected( $edit ? $edit->request_type : '', $ty->request_type ); ?>><?php echo esc_html( $ty->request_type ); ?></option>
						<?php endforeach; ?>
					</select></label></p>
					<p><label>Title<br><input type="text" name="title" class="large-text" maxlength="150" required value="<?php echo esc_attr( $edit ? $edit->title : '' ); ?>"></label></p>
					<p><label>Keywords (words staff might search for)<br><input type="text" name="keywords" class="large-text" maxlength="255" required value="<?php echo esc_attr( $edit ? $edit->keywords : '' ); ?>"></label></p>
					<p><label>Solution<br><textarea name="solution_text" rows="5" class="large-text" maxlength="3000" required><?php echo esc_textarea( $edit ? $edit->solution_text : '' ); ?></textarea></label></p>
					<?php submit_button( $edit ? 'Save changes' : 'Add article', 'primary', 'submit', false ); ?>
					<?php if ( $edit ) : ?><a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=enrolldesk-kb' ) ); ?>">Cancel</a><?php endif; ?>
				</form>
			<?php endif; ?>
		</div>
		<?php
	}

	public static function save() {
		global $wpdb;
		if ( ! self::can_edit() ) {
			wp_die( 'You do not have permission to do that.' );
		}
		check_admin_referer( 'enrolldesk_kb_save_nonce' );
		$base = admin_url( 'admin.php?page=enrolldesk-kb' );
		$id   = isset( $_POST['article_id'] ) ? (int) $_POST['article_id'] : 0;
		$type = isset( $_POST['request_type'] ) ? sanitize_text_field( wp_unslash( $_POST['request_type'] ) ) : '';
		$data = array(
			'request_type'  => $type,
			'title'         => isset( $_POST['title'] ) ? sanitize_text_field( wp_unslash( $_POST['title'] ) ) : '',
			'keywords'      => isset( $_POST['keywords'] ) ? sanitize_text_field( wp_unslash( $_POST['keywords'] ) ) : '',
			'solution_text' => isset( $_POST['solution_text'] ) ? sanitize_textarea_field( wp_unslash( $_POST['solution_text'] ) ) : '',
			'updated_at'    => current_time( 'mysql' ),
		);
		if ( ! EnrollDesk_Tickets::rule_for( $type ) || '' === $data['title'] || '' === $data['keywords'] || '' === $data['solution_text'] ) {
			wp_safe_redirect( add_query_arg( 'err', rawurlencode( 'Fill in every field and choose a valid request type.' ), $base ) );
			exit;
		}
		$data['title']         = substr( $data['title'], 0, 150 );
		$data['keywords']      = substr( $data['keywords'], 0, 255 );
		$data['solution_text'] = substr( $data['solution_text'], 0, 3000 );
		$t = EnrollDesk_Database::t( 'knowledge_base' );
		if ( $id ) {
			$wpdb->update( $t, $data, array( 'article_id' => $id ) );
			$msg = 'Article saved.';
		} else {
			$data['created_by'] = EnrollDesk_Roles::get_staff_id( get_current_user_id() );
			$wpdb->insert( $t, $data );
			$msg = 'Article added.';
		}
		wp_safe_redirect( add_query_arg( 'msg', rawurlencode( $msg ), $base ) );
		exit;
	}
}
