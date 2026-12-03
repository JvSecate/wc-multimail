<?php
/**
 * Admin tab for the email attempt log.
 *
 * @package wc-multimail
 */

defined( 'ABSPATH' ) || exit;

const WCMULTIMAIL_LOG_PER_PAGE = 50;

function wc_multimail_render_log_tab() {
	global $wpdb;

	$table    = wc_multimail_log_table();
	$statuses = wc_multimail_log_statuses();
	$settings = wc_multimail_log_get_settings();

	// phpcs:disable WordPress.Security.NonceVerification.Recommended
	$status = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : '';
	$search = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
	$paged  = isset( $_GET['paged'] ) ? max( 1, (int) $_GET['paged'] ) : 1;
	// phpcs:enable

	if ( ! isset( $statuses[ $status ] ) ) {
		$status = '';
	}

	$where = array( '1=1' );
	$args  = array();

	if ( '' !== $status ) {
		$where[] = 'status = %s';
		$args[]  = $status;
	}

	if ( '' !== $search ) {
		$like    = '%' . $wpdb->esc_like( $search ) . '%';
		$where[] = '(recipient LIKE %s OR subject LIKE %s OR email_id LIKE %s)';
		$args[]  = $like;
		$args[]  = $like;
		$args[]  = $like;
	}

	$where_sql = implode( ' AND ', $where );
	$count_sql = "SELECT COUNT(*) FROM {$table} WHERE {$where_sql}";
	$total     = (int) ( $args ? $wpdb->get_var( $wpdb->prepare( $count_sql, $args ) ) : $wpdb->get_var( $count_sql ) ); // phpcs:ignore WordPress.DB

	$pages  = max( 1, (int) ceil( $total / WCMULTIMAIL_LOG_PER_PAGE ) );
	$paged  = min( $paged, $pages );
	$offset = ( $paged - 1 ) * WCMULTIMAIL_LOG_PER_PAGE;

	$rows_sql = "SELECT * FROM {$table} WHERE {$where_sql} ORDER BY id DESC LIMIT %d OFFSET %d";
	$rows     = $wpdb->get_results( $wpdb->prepare( $rows_sql, array_merge( $args, array( WCMULTIMAIL_LOG_PER_PAGE, $offset ) ) ) ); // phpcs:ignore WordPress.DB

	$base = array( 'tab' => 'log' );
	if ( '' !== $status ) {
		$base['status'] = $status;
	}
	if ( '' !== $search ) {
		$base['s'] = $search;
	}
	?>
	<p><?php esc_html_e( 'Every email the site asked WordPress to send, with the outcome. An entry stuck on "Attempted, no result" means sending never finished. No entry at all means the site never tried to send it. Email bodies are not stored.', 'wc-multimail' ); ?></p>

	<form method="get" class="wc-multimail-log-filters">
		<input type="hidden" name="page" value="wc-multimail" />
		<input type="hidden" name="tab" value="log" />
		<select name="status">
			<option value=""><?php esc_html_e( 'All statuses', 'wc-multimail' ); ?></option>
			<?php foreach ( $statuses as $key => $label ) : ?>
				<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $status, $key ); ?>><?php echo esc_html( $label ); ?></option>
			<?php endforeach; ?>
		</select>
		<input type="search" name="s" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php esc_attr_e( 'Recipient or subject', 'wc-multimail' ); ?>" />
		<?php submit_button( __( 'Filter', 'wc-multimail' ), 'secondary', '', false ); ?>
	</form>

	<?php if ( empty( $rows ) ) : ?>
		<p><?php esc_html_e( 'No entries.', 'wc-multimail' ); ?></p>
	<?php else : ?>
		<table class="widefat striped wc-multimail-log">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Time', 'wc-multimail' ); ?></th>
					<th><?php esc_html_e( 'Recipient', 'wc-multimail' ); ?></th>
					<th><?php esc_html_e( 'Subject', 'wc-multimail' ); ?></th>
					<th><?php esc_html_e( 'Status', 'wc-multimail' ); ?></th>
					<th><?php esc_html_e( 'Details', 'wc-multimail' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $rows as $row ) : ?>
					<?php
					$time    = strtotime( $row->created_at . ' UTC' );
					$details = array();
					if ( '' !== $row->error ) {
						$details[] = $row->error;
					}
					if ( '' !== $row->response ) {
						/* translators: %s: reply of the mail server */
						$details[] = sprintf( __( 'Server reply: %s', 'wc-multimail' ), $row->response );
					}
					if ( '' !== $row->message_id ) {
						/* translators: %s: message id */
						$details[] = sprintf( __( 'Message ID: %s', 'wc-multimail' ), $row->message_id );
					}
					if ( '' !== $row->email_id ) {
						/* translators: %s: MultiMail email id */
						$details[] = sprintf( __( 'Email: %s', 'wc-multimail' ), $row->email_id );
					}
					?>
					<tr>
						<td><?php echo esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $time ) ); ?></td>
						<td><?php echo esc_html( $row->recipient ); ?></td>
						<td><?php echo esc_html( $row->subject ); ?></td>
						<td><span class="wc-multimail-status wc-multimail-log-<?php echo esc_attr( $row->status ); ?>"><?php echo esc_html( isset( $statuses[ $row->status ] ) ? $statuses[ $row->status ] : $row->status ); ?></span></td>
						<td><?php echo wp_kses( implode( '<br />', array_map( 'esc_html', $details ) ), array( 'br' => array() ) ); ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>

		<?php if ( $pages > 1 ) : ?>
			<p class="wc-multimail-log-pager">
				<?php
				echo wp_kses_post(
					paginate_links(
						array(
							'base'      => add_query_arg( 'paged', '%#%', wc_multimail_admin_url( $base ) ),
							'format'    => '',
							'current'   => $paged,
							'total'     => $pages,
							'prev_text' => '&laquo;',
							'next_text' => '&raquo;',
						)
					)
				);
				?>
			</p>
		<?php endif; ?>
	<?php endif; ?>

	<hr />
	<h2><?php esc_html_e( 'Log settings', 'wc-multimail' ); ?></h2>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<?php wp_nonce_field( 'wc_multimail_log_settings' ); ?>
		<input type="hidden" name="action" value="wc_multimail_log_settings" />
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Record attempts', 'wc-multimail' ); ?></th>
				<td><label><input type="checkbox" name="enabled" value="1" <?php checked( '1', (string) $settings['enabled'] ); ?> /> <?php esc_html_e( 'Log every email the site tries to send', 'wc-multimail' ); ?></label></td>
			</tr>
			<tr>
				<th scope="row"><label for="wc-multimail-log-days"><?php esc_html_e( 'Keep entries for (days)', 'wc-multimail' ); ?></label></th>
				<td><input type="number" id="wc-multimail-log-days" name="max_days" min="1" max="365" value="<?php echo esc_attr( $settings['max_days'] ); ?>" /></td>
			</tr>
			<tr>
				<th scope="row"><label for="wc-multimail-log-rows"><?php esc_html_e( 'Keep at most (entries)', 'wc-multimail' ); ?></label></th>
				<td><input type="number" id="wc-multimail-log-rows" name="max_rows" min="100" max="50000" value="<?php echo esc_attr( $settings['max_rows'] ); ?>" /></td>
			</tr>
		</table>
		<?php submit_button( __( 'Save log settings', 'wc-multimail' ), 'primary', 'submit', false ); ?>
	</form>

	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin-top:12px;">
		<?php wp_nonce_field( 'wc_multimail_log_clear' ); ?>
		<input type="hidden" name="action" value="wc_multimail_log_clear" />
		<?php submit_button( __( 'Clear log', 'wc-multimail' ), 'secondary', 'submit', false ); ?>
	</form>
	<?php
}

add_action( 'admin_post_wc_multimail_log_settings', function () {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You are not allowed to do this.', 'wc-multimail' ) );
	}

	check_admin_referer( 'wc_multimail_log_settings' );

	update_option(
		WCMULTIMAIL_LOG_OPTION,
		array(
			'enabled'  => isset( $_POST['enabled'] ) ? '1' : '0',
			'max_days' => isset( $_POST['max_days'] ) ? (int) $_POST['max_days'] : 30,
			'max_rows' => isset( $_POST['max_rows'] ) ? (int) $_POST['max_rows'] : 2000,
		),
		false
	);

	wc_multimail_log_prune();

	wp_safe_redirect( wc_multimail_admin_url( array( 'tab' => 'log', 'notice' => 'log_saved' ) ) );
	exit;
} );

add_action( 'admin_post_wc_multimail_log_clear', function () {
	global $wpdb;

	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You are not allowed to do this.', 'wc-multimail' ) );
	}

	check_admin_referer( 'wc_multimail_log_clear' );

	$table = wc_multimail_log_table();
	$wpdb->query( "TRUNCATE TABLE {$table}" ); // phpcs:ignore WordPress.DB

	wp_safe_redirect( wc_multimail_admin_url( array( 'tab' => 'log', 'notice' => 'log_cleared' ) ) );
	exit;
} );
