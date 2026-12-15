<?php
/**
 * Admin screens: email list, editor, preview, test send.
 *
 * @package wc-multimail
 */

defined( 'ABSPATH' ) || exit;

function wc_multimail_admin_url( $args = array() ) {
	return add_query_arg( array_merge( array( 'page' => 'wc-multimail' ), $args ), admin_url( 'options-general.php' ) );
}

add_action( 'admin_init', function () {
	register_setting(
		'wc_multimail_settings_group',
		WCMULTIMAIL_OPTION,
		array(
			'type'              => 'array',
			'sanitize_callback' => 'wc_multimail_sanitize_settings',
			'default'           => wc_multimail_default_settings(),
		)
	);
} );

add_action( 'admin_menu', function () {
	add_options_page(
		__( 'MultiMail', 'wc-multimail' ),
		__( 'MultiMail', 'wc-multimail' ),
		'manage_options',
		'wc-multimail',
		'wc_multimail_render_settings_page'
	);
} );

add_action( 'admin_enqueue_scripts', function ( $hook ) {
	if ( 'settings_page_wc-multimail' !== $hook ) {
		return;
	}

	$editing = isset( $_GET['email'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$tab     = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'emails'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

	if ( $editing || 'emails' === $tab ) {
		$editor = $editing ? wp_enqueue_code_editor( array( 'type' => 'text/html' ) ) : false;
		wp_enqueue_script( 'wc-multimail-admin', WCMULTIMAIL_URL . 'assets/multimail-admin.js', array( 'jquery' ), WCMULTIMAIL_VERSION, true );
		wp_localize_script(
			'wc-multimail-admin',
			'wcMultimail',
			array(
				'ajaxUrl'       => admin_url( 'admin-ajax.php' ),
				'nonce'         => wp_create_nonce( 'wc_multimail_ajax' ),
				'editorSettings' => $editor ? $editor : false,
				'i18n'          => array(
					'working'     => __( 'Working…', 'wc-multimail' ),
					'sendTest'    => __( 'Send test', 'wc-multimail' ),
					'error'       => __( 'Request failed. Try again.', 'wc-multimail' ),
					'confirmReset' => __( 'Remove the custom subject, body and sender for this email and go back to the original?', 'wc-multimail' ),
					'confirmLoad'    => __( 'Replace the current subject and body with the current email HTML?', 'wc-multimail' ),
					'confirmStarter' => __( 'Replace the current subject and body with the starter template?', 'wc-multimail' ),
				),
			)
		);
	}

	wp_enqueue_style( 'wc-multimail-admin', WCMULTIMAIL_URL . 'assets/multimail-admin.css', array(), WCMULTIMAIL_VERSION );
} );

/**
 * Allowed HTML for users without unfiltered_html.
 */
function wc_multimail_allowed_html() {
	$allowed = wp_kses_allowed_html( 'post' );

	foreach ( array( 'table', 'tr', 'td', 'th', 'tbody', 'thead', 'tfoot' ) as $tag ) {
		$allowed[ $tag ] = isset( $allowed[ $tag ] ) ? $allowed[ $tag ] : array();
		$allowed[ $tag ] = array_merge(
			$allowed[ $tag ],
			array(
				'style'       => true,
				'class'       => true,
				'width'       => true,
				'height'      => true,
				'align'       => true,
				'valign'      => true,
				'bgcolor'     => true,
				'border'      => true,
				'cellpadding' => true,
				'cellspacing' => true,
				'colspan'     => true,
				'rowspan'     => true,
				'role'        => true,
			)
		);
	}

	$allowed['style']  = array( 'type' => true );
	$allowed['center'] = array( 'style' => true, 'class' => true );

	return $allowed;
}

function wc_multimail_sanitize_body( $body ) {
	$body = (string) $body;

	return current_user_can( 'unfiltered_html' ) ? $body : wp_kses( $body, wc_multimail_allowed_html() );
}

function wc_multimail_status_label( $definition ) {
	$override = wc_multimail_get_override( $definition['id'] );

	if ( ! $definition['available'] ) {
		return array( 'inactive', __( 'Plugin not active', 'wc-multimail' ) );
	}

	if ( '1' === (string) $override['disabled'] && ! $definition['critical'] ) {
		return array( 'off', __( 'Not sent', 'wc-multimail' ) );
	}

	if ( 'woocommerce' === $definition['group'] && isset( $definition['enabled_in_woocommerce'] ) && ! $definition['enabled_in_woocommerce'] ) {
		return array( 'off', __( 'Turned off in WooCommerce', 'wc-multimail' ) );
	}

	if ( wc_multimail_override_is_active( $override ) ) {
		return array( 'custom', __( 'Custom HTML', 'wc-multimail' ) );
	}

	return array( 'original', __( 'Original', 'wc-multimail' ) );
}

function wc_multimail_audience_label( $audience ) {
	if ( 'customer' === $audience ) {
		return __( 'Customer', 'wc-multimail' );
	}

	if ( 'admin' === $audience ) {
		return __( 'Admin', 'wc-multimail' );
	}

	return __( 'Other', 'wc-multimail' );
}

function wc_multimail_render_settings_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'emails'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	if ( ! in_array( $tab, array( 'emails', 'sender', 'detected', 'log' ), true ) ) {
		$tab = 'emails';
	}

	$email_id = isset( $_GET['email'] ) ? sanitize_key( wp_unslash( $_GET['email'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	?>
	<div class="wrap wc-multimail">
		<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>

		<?php if ( '' === $email_id ) : ?>
			<nav class="nav-tab-wrapper">
				<a class="nav-tab <?php echo 'emails' === $tab ? 'nav-tab-active' : ''; ?>" href="<?php echo esc_url( wc_multimail_admin_url() ); ?>"><?php esc_html_e( 'Emails', 'wc-multimail' ); ?></a>
				<a class="nav-tab <?php echo 'sender' === $tab ? 'nav-tab-active' : ''; ?>" href="<?php echo esc_url( wc_multimail_admin_url( array( 'tab' => 'sender' ) ) ); ?>"><?php esc_html_e( 'Sender', 'wc-multimail' ); ?></a>
				<a class="nav-tab <?php echo 'detected' === $tab ? 'nav-tab-active' : ''; ?>" href="<?php echo esc_url( wc_multimail_admin_url( array( 'tab' => 'detected' ) ) ); ?>"><?php esc_html_e( 'Other emails detected', 'wc-multimail' ); ?></a>
				<a class="nav-tab <?php echo 'log' === $tab ? 'nav-tab-active' : ''; ?>" href="<?php echo esc_url( wc_multimail_admin_url( array( 'tab' => 'log' ) ) ); ?>"><?php esc_html_e( 'Send log', 'wc-multimail' ); ?></a>
			</nav>
		<?php endif; ?>

		<?php
		wc_multimail_render_notices();

		if ( '' !== $email_id ) {
			wc_multimail_render_edit_page( $email_id );
		} elseif ( 'sender' === $tab ) {
			wc_multimail_render_sender_tab();
		} elseif ( 'log' === $tab ) {
			wc_multimail_render_log_tab();
		} elseif ( 'detected' === $tab ) {
			wc_multimail_render_detected_tab();
		} else {
			wc_multimail_render_list_tab();
		}
		?>
	</div>
	<?php
}

function wc_multimail_render_notices() {
	$notice = isset( $_GET['notice'] ) ? sanitize_key( wp_unslash( $_GET['notice'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

	$messages = array(
		'saved'         => array( 'success', __( 'Email saved.', 'wc-multimail' ) ),
		'reset'         => array( 'success', __( 'The original email will be used again.', 'wc-multimail' ) ),
		'log_saved'     => array( 'success', __( 'Log settings saved.', 'wc-multimail' ) ),
		'log_cleared'   => array( 'success', __( 'Log cleared.', 'wc-multimail' ) ),
		'invalid_email' => array( 'warning', __( 'The sender address was not valid and was not changed. The rest was saved.', 'wc-multimail' ) ),
	);

	if ( isset( $messages[ $notice ] ) ) {
		printf( '<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>', esc_attr( $messages[ $notice ][0] ), esc_html( $messages[ $notice ][1] ) );
	}

	settings_errors( WCMULTIMAIL_OPTION );
}

function wc_multimail_render_list_tab() {
	$definitions = wc_multimail_get_definitions();
	$groups      = wc_multimail_get_groups();
	?>
	<p><?php esc_html_e( 'Every email the site can send. Emails marked Original are sent exactly as the plugin that owns them builds them. Open one to write your own HTML, change its subject or sender, or stop sending it.', 'wc-multimail' ); ?></p>
	<p class="description"><?php esc_html_e( 'Payment plugins that add instructions to WooCommerce emails (PIX, boleto and similar) keep working: put the {order_details} placeholder in your HTML where the order table should appear.', 'wc-multimail' ); ?></p>

	<?php foreach ( $groups as $group_key => $group_label ) : ?>
		<?php
		$rows = array_filter(
			$definitions,
			function ( $definition ) use ( $group_key ) {
				return $definition['group'] === $group_key;
			}
		);

		if ( empty( $rows ) ) {
			if ( 'woocommerce' === $group_key ) {
				echo '<h2>' . esc_html( $group_label ) . '</h2><p>' . esc_html__( 'WooCommerce is not available, so its emails cannot be listed.', 'wc-multimail' ) . '</p>';
			}
			continue;
		}
		?>
		<h2><?php echo esc_html( $group_label ); ?></h2>
		<table class="widefat striped wc-multimail-list">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Email', 'wc-multimail' ); ?></th>
					<th><?php esc_html_e( 'Sent to', 'wc-multimail' ); ?></th>
					<th><?php esc_html_e( 'Status', 'wc-multimail' ); ?></th>
					<th><?php esc_html_e( 'Sender', 'wc-multimail' ); ?></th>
					<th></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $rows as $definition ) : ?>
					<?php
					$override         = wc_multimail_get_override( $definition['id'] );
					list( $state, $status ) = wc_multimail_status_label( $definition );
					$edit_url         = wc_multimail_admin_url( array( 'email' => $definition['id'] ) );
					?>
					<tr>
						<td>
							<strong><a href="<?php echo esc_url( $edit_url ); ?>"><?php echo esc_html( $definition['label'] ); ?></a></strong><br />
							<code><?php echo esc_html( $definition['id'] ); ?></code>
							<?php if ( $definition['description'] ) : ?>
								<br /><span class="description"><?php echo esc_html( $definition['description'] ); ?></span>
							<?php endif; ?>
						</td>
						<td><?php echo esc_html( wc_multimail_audience_label( $definition['audience'] ) ); ?></td>
						<td><span class="wc-multimail-status wc-multimail-status-<?php echo esc_attr( $state ); ?>"><?php echo esc_html( $status ); ?></span></td>
						<td>
							<?php
							if ( '' !== $override['from_name'] || '' !== $override['from_address'] ) {
								echo esc_html( trim( $override['from_name'] . ' ' . ( '' !== $override['from_address'] ? '<' . $override['from_address'] . '>' : '' ) ) );
							} else {
								echo '<span class="description">' . esc_html__( 'Default', 'wc-multimail' ) . '</span>';
							}
							?>
						</td>
						<td>
							<a class="button button-small" href="<?php echo esc_url( $edit_url ); ?>"><?php esc_html_e( 'Edit', 'wc-multimail' ); ?></a>
							<button type="button" class="button button-small wc-multimail-row-test" data-email="<?php echo esc_attr( $definition['id'] ); ?>"><?php esc_html_e( 'Send test', 'wc-multimail' ); ?></button>
							<span class="wc-multimail-row-feedback description" role="status"></span>
						</td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	<?php endforeach; ?>
	<?php
}

function wc_multimail_render_sender_tab() {
	$settings        = wc_multimail_get_settings();
	$default_name    = wc_multimail_env( 'MAIL_FROM_NAME', get_bloginfo( 'name', 'display' ) );
	$default_address = wc_multimail_env( 'MAIL_FROM_ADDRESS', '' );
	?>
	<p><?php esc_html_e( 'Sender used by every email. Each email can override it on its own screen.', 'wc-multimail' ); ?></p>
	<form method="post" action="options.php">
		<?php settings_fields( 'wc_multimail_settings_group' ); ?>
		<h2><?php esc_html_e( 'Global sender defaults', 'wc-multimail' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="wc_multimail_global_from_name"><?php esc_html_e( 'From name', 'wc-multimail' ); ?></label></th>
				<td><input name="<?php echo esc_attr( WCMULTIMAIL_OPTION ); ?>[global_from_name]" id="wc_multimail_global_from_name" type="text" class="regular-text" value="<?php echo esc_attr( $settings['global_from_name'] ); ?>" placeholder="<?php echo esc_attr( $default_name ); ?>" /></td>
			</tr>
			<tr>
				<th scope="row"><label for="wc_multimail_global_from_address"><?php esc_html_e( 'From email', 'wc-multimail' ); ?></label></th>
				<td><input name="<?php echo esc_attr( WCMULTIMAIL_OPTION ); ?>[global_from_address]" id="wc_multimail_global_from_address" type="email" class="regular-text" value="<?php echo esc_attr( $settings['global_from_address'] ); ?>" placeholder="<?php echo esc_attr( $default_address ); ?>" /></td>
			</tr>
		</table>
		<?php submit_button( __( 'Save settings', 'wc-multimail' ) ); ?>
	</form>
	<?php
}

function wc_multimail_render_detected_tab() {
	$seen = get_option( WCMULTIMAIL_SEEN_OPTION, array() );
	$seen = is_array( $seen ) ? $seen : array();
	?>
	<p><?php esc_html_e( 'Emails sent by the site that MultiMail does not manage yet, recorded by subject only. Use this list to find what else the site sends.', 'wc-multimail' ); ?></p>
	<?php if ( empty( $seen ) ) : ?>
		<p><?php esc_html_e( 'Nothing detected yet.', 'wc-multimail' ); ?></p>
	<?php else : ?>
		<table class="widefat striped">
			<thead><tr><th><?php esc_html_e( 'Subject', 'wc-multimail' ); ?></th><th><?php esc_html_e( 'First seen', 'wc-multimail' ); ?></th></tr></thead>
			<tbody>
				<?php foreach ( $seen as $row ) : ?>
					<tr>
						<td><?php echo esc_html( $row['subject'] ); ?></td>
						<td><?php echo esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $row['time'] ) ); ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin-top:12px;">
			<?php wp_nonce_field( 'wc_multimail_clear_seen' ); ?>
			<input type="hidden" name="action" value="wc_multimail_clear_seen" />
			<?php submit_button( __( 'Clear list', 'wc-multimail' ), 'secondary', 'submit', false ); ?>
		</form>
	<?php endif; ?>
	<?php
}

add_action( 'admin_post_wc_multimail_clear_seen', function () {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You are not allowed to do this.', 'wc-multimail' ) );
	}

	check_admin_referer( 'wc_multimail_clear_seen' );
	delete_option( WCMULTIMAIL_SEEN_OPTION );

	wp_safe_redirect( wc_multimail_admin_url( array( 'tab' => 'detected' ) ) );
	exit;
} );

function wc_multimail_render_edit_page( $email_id ) {
	$definition = wc_multimail_get_definition( $email_id );

	if ( ! $definition ) {
		echo '<p>' . esc_html__( 'Unknown email.', 'wc-multimail' ) . '</p>';
		echo '<p><a href="' . esc_url( wc_multimail_admin_url() ) . '">' . esc_html__( 'Back to the list', 'wc-multimail' ) . '</a></p>';
		return;
	}

	$override        = wc_multimail_get_override( $email_id );
	$default_name    = wc_multimail_get_global_from_name();
	$default_address = wc_multimail_get_global_from_address();
	$woo_available   = class_exists( 'WC_Email' );
	list( , $status ) = wc_multimail_status_label( $definition );
	?>
	<p><a href="<?php echo esc_url( wc_multimail_admin_url() ); ?>">&larr; <?php esc_html_e( 'Back to the list', 'wc-multimail' ); ?></a></p>
	<h2><?php echo esc_html( $definition['label'] ); ?> <code><?php echo esc_html( $email_id ); ?></code></h2>
	<?php if ( $definition['description'] ) : ?>
		<p><?php echo esc_html( $definition['description'] ); ?></p>
	<?php endif; ?>
	<p>
		<strong><?php esc_html_e( 'Status:', 'wc-multimail' ); ?></strong> <?php echo esc_html( $status ); ?>
		&middot; <strong><?php esc_html_e( 'Sent to:', 'wc-multimail' ); ?></strong> <?php echo esc_html( wc_multimail_audience_label( $definition['audience'] ) ); ?>
	</p>
	<p class="description"><?php esc_html_e( 'Leave subject and body empty to send the original email.', 'wc-multimail' ); ?></p>

	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="wc-multimail-edit" data-email="<?php echo esc_attr( $email_id ); ?>">
		<?php wp_nonce_field( 'wc_multimail_save_email_' . $email_id ); ?>
		<input type="hidden" name="action" value="wc_multimail_save_email" />
		<input type="hidden" name="email_id" value="<?php echo esc_attr( $email_id ); ?>" />

		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Sending', 'wc-multimail' ); ?></th>
				<td>
					<?php if ( $definition['critical'] ) : ?>
						<p class="description"><?php esc_html_e( 'This email cannot be turned off because users need it to sign in or recover access.', 'wc-multimail' ); ?></p>
					<?php else : ?>
						<label><input type="checkbox" name="send" value="1" <?php checked( '1' !== (string) $override['disabled'] ); ?> /> <?php esc_html_e( 'Send this email', 'wc-multimail' ); ?></label>
					<?php endif; ?>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="wc-multimail-from-name"><?php esc_html_e( 'From name', 'wc-multimail' ); ?></label></th>
				<td><input type="text" id="wc-multimail-from-name" class="regular-text" name="from_name" value="<?php echo esc_attr( $override['from_name'] ); ?>" placeholder="<?php echo esc_attr( $default_name ); ?>" /></td>
			</tr>
			<tr>
				<th scope="row"><label for="wc-multimail-from-address"><?php esc_html_e( 'From email', 'wc-multimail' ); ?></label></th>
				<td><input type="email" id="wc-multimail-from-address" class="regular-text" name="from_address" value="<?php echo esc_attr( $override['from_address'] ); ?>" placeholder="<?php echo esc_attr( $default_address ); ?>" /></td>
			</tr>
			<tr>
				<th scope="row"><label for="wc-multimail-subject"><?php esc_html_e( 'Subject', 'wc-multimail' ); ?></label></th>
				<td>
					<input type="text" id="wc-multimail-subject" class="large-text" name="subject" value="<?php echo esc_attr( $override['subject'] ); ?>" />
					<p class="description"><?php esc_html_e( 'Placeholders work here too. HTML is not used in subjects.', 'wc-multimail' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="wc-multimail-layout"><?php esc_html_e( 'Layout', 'wc-multimail' ); ?></label></th>
				<td>
					<select id="wc-multimail-layout" name="layout">
						<option value="woo" <?php selected( 'plain' !== $override['layout'] ); ?> <?php disabled( ! $woo_available ); ?>><?php esc_html_e( 'Inside the WooCommerce email header and footer', 'wc-multimail' ); ?></option>
						<option value="plain" <?php selected( 'plain' === $override['layout'] || ! $woo_available ); ?>><?php esc_html_e( 'My HTML only (full control)', 'wc-multimail' ); ?></option>
					</select>
				</td>
			</tr>
			<tr class="wc-multimail-heading-row">
				<th scope="row"><label for="wc-multimail-heading"><?php esc_html_e( 'Heading', 'wc-multimail' ); ?></label></th>
				<td>
					<input type="text" id="wc-multimail-heading" class="large-text" name="heading" value="<?php echo esc_attr( $override['heading'] ); ?>" placeholder="<?php echo esc_attr( $definition['heading'] ); ?>" />
					<p class="description"><?php esc_html_e( 'Big title in the WooCommerce header. Only used with the WooCommerce layout.', 'wc-multimail' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="wc-multimail-body"><?php esc_html_e( 'Body (HTML)', 'wc-multimail' ); ?></label></th>
				<td>
					<textarea id="wc-multimail-body" name="body" rows="18" class="large-text code"><?php echo esc_textarea( $override['body'] ); ?></textarea>
					<p>
						<?php if ( ! empty( $definition['can_load'] ) ) : ?>
							<button type="button" class="button" id="wc-multimail-load-current"><?php esc_html_e( 'Load current HTML', 'wc-multimail' ); ?></button>
						<?php endif; ?>
						<button type="button" class="button" id="wc-multimail-starter"
							data-subject="<?php echo esc_attr( $definition['starter_subject'] ); ?>"
							data-layout="<?php echo esc_attr( $definition['starter_layout'] ); ?>"
							data-body="<?php echo esc_attr( $definition['starter_body'] ); ?>"><?php esc_html_e( 'Insert starter template', 'wc-multimail' ); ?></button>
					</p>
					<?php if ( ! current_user_can( 'unfiltered_html' ) ) : ?>
						<p class="description"><?php esc_html_e( 'Your account cannot save unfiltered HTML, so scripts and unsafe tags are removed when saving.', 'wc-multimail' ); ?></p>
					<?php endif; ?>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Placeholders', 'wc-multimail' ); ?></th>
				<td>
					<p class="description"><?php esc_html_e( 'Click one to insert it at the cursor.', 'wc-multimail' ); ?></p>
					<ul class="wc-multimail-placeholders">
						<?php foreach ( $definition['placeholders'] as $name => $description ) : ?>
							<li>
								<button type="button" class="button button-small wc-multimail-ph" data-ph="{<?php echo esc_attr( $name ); ?>}"><code>{<?php echo esc_html( $name ); ?>}</code></button>
								<span class="description"><?php echo esc_html( $description ); ?></span>
							</li>
						<?php endforeach; ?>
					</ul>
				</td>
			</tr>
		</table>

		<p class="submit">
			<button type="submit" name="save" value="1" class="button button-primary"><?php esc_html_e( 'Save email', 'wc-multimail' ); ?></button>
			<button type="button" class="button" id="wc-multimail-preview-btn"><?php esc_html_e( 'Preview', 'wc-multimail' ); ?></button>
			<button type="button" class="button" id="wc-multimail-test-btn"><?php esc_html_e( 'Send test to me', 'wc-multimail' ); ?></button>
			<button type="submit" name="reset" value="1" class="button button-link-delete" id="wc-multimail-reset"><?php esc_html_e( 'Restore original', 'wc-multimail' ); ?></button>
			<span id="wc-multimail-feedback" class="description" role="status"></span>
		</p>
	</form>

	<h3><?php esc_html_e( 'Preview', 'wc-multimail' ); ?></h3>
	<p><strong><?php esc_html_e( 'Subject:', 'wc-multimail' ); ?></strong> <span id="wc-multimail-preview-subject">&mdash;</span></p>
	<p class="description"><?php esc_html_e( 'Uses sample data. The real email also carries real orders, links and codes.', 'wc-multimail' ); ?></p>
	<iframe id="wc-multimail-preview" class="wc-multimail-preview" sandbox="" title="<?php esc_attr_e( 'Email preview', 'wc-multimail' ); ?>"></iframe>
	<?php
}

add_action( 'admin_post_wc_multimail_save_email', function () {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You are not allowed to do this.', 'wc-multimail' ) );
	}

	$email_id = isset( $_POST['email_id'] ) ? sanitize_key( wp_unslash( $_POST['email_id'] ) ) : '';
	check_admin_referer( 'wc_multimail_save_email_' . $email_id );

	$definition = wc_multimail_get_definition( $email_id );
	if ( ! $definition ) {
		wp_safe_redirect( wc_multimail_admin_url() );
		exit;
	}

	$settings = wc_multimail_get_settings();
	$notice   = 'saved';

	if ( ! empty( $_POST['reset'] ) ) {
		unset( $settings['emails'][ $email_id ] );
		$notice = 'reset';
	} else {
		$previous = wc_multimail_get_override( $email_id );

		$from_address = isset( $_POST['from_address'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['from_address'] ) ) ) : '';
		if ( '' !== $from_address ) {
			$clean = sanitize_email( $from_address );
			if ( '' !== $clean && is_email( $clean ) ) {
				$from_address = $clean;
			} else {
				$from_address = $previous['from_address'];
				$notice       = 'invalid_email';
			}
		}

		$row = array(
			'from_name'    => isset( $_POST['from_name'] ) ? sanitize_text_field( wp_unslash( $_POST['from_name'] ) ) : '',
			'from_address' => $from_address,
			'disabled'     => ! $definition['critical'] && empty( $_POST['send'] ) ? '1' : '',
			'subject'      => isset( $_POST['subject'] ) ? sanitize_text_field( wp_unslash( $_POST['subject'] ) ) : '',
			'heading'      => isset( $_POST['heading'] ) ? sanitize_text_field( wp_unslash( $_POST['heading'] ) ) : '',
			'body'         => isset( $_POST['body'] ) ? wc_multimail_sanitize_body( wp_unslash( $_POST['body'] ) ) : '', // phpcs:ignore WordPress.Security.ValidatedInputSanitizedInput.InputNotSanitized -- Sanitized by wc_multimail_sanitize_body().
			'layout'       => isset( $_POST['layout'] ) && 'plain' === $_POST['layout'] ? 'plain' : 'woo',
		);

		$has_content = false;
		foreach ( array( 'from_name', 'from_address', 'disabled', 'subject', 'heading', 'body' ) as $key ) {
			if ( '' !== trim( (string) $row[ $key ] ) ) {
				$has_content = true;
				break;
			}
		}

		if ( $has_content ) {
			$settings['emails'][ $email_id ] = $row;
		} else {
			unset( $settings['emails'][ $email_id ] );
		}
	}

	// The registered sanitizer is for the sender form and would drop this change.
	remove_all_filters( 'sanitize_option_' . WCMULTIMAIL_OPTION );
	update_option( WCMULTIMAIL_OPTION, $settings );

	wp_safe_redirect( wc_multimail_admin_url( array( 'email' => $email_id, 'notice' => $notice ) ) );
	exit;
} );

/**
 * Render an email with sample data from submitted (possibly unsaved) fields.
 */
function wc_multimail_ajax_render() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => __( 'You are not allowed to do this.', 'wc-multimail' ) ), 403 );
	}

	check_ajax_referer( 'wc_multimail_ajax', 'nonce' );

	$email_id   = isset( $_POST['email_id'] ) ? sanitize_key( wp_unslash( $_POST['email_id'] ) ) : '';
	$definition = wc_multimail_get_definition( $email_id );

	if ( ! $definition ) {
		wp_send_json_error( array( 'message' => __( 'Unknown email.', 'wc-multimail' ) ), 404 );
	}

	$override = wc_multimail_get_override( $email_id );

	if ( empty( $_POST['saved'] ) ) {
		$override['subject'] = isset( $_POST['subject'] ) ? sanitize_text_field( wp_unslash( $_POST['subject'] ) ) : '';
		$override['heading'] = isset( $_POST['heading'] ) ? sanitize_text_field( wp_unslash( $_POST['heading'] ) ) : '';
		$override['body']    = isset( $_POST['body'] ) ? wc_multimail_sanitize_body( wp_unslash( $_POST['body'] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedInputSanitizedInput.InputNotSanitized -- Sanitized by wc_multimail_sanitize_body().
		$override['layout']  = isset( $_POST['layout'] ) && 'plain' === $_POST['layout'] ? 'plain' : 'woo';
	}

	$result = wc_multimail_render( $email_id, '', '', $definition['sample'], $definition['raw'], null, $override );

	return array( $definition, $override, $result );
}

add_action( 'wp_ajax_wc_multimail_preview', function () {
	list( , , $result ) = wc_multimail_ajax_render();

	if ( ! $result['html'] ) {
		$result['message'] = '<p style="font-family:sans-serif;color:#50575e;">' . esc_html__( 'No custom body: the original email is sent unchanged.', 'wc-multimail' ) . '</p>';
	}

	wp_send_json_success(
		array(
			'subject' => $result['subject'],
			'html'    => $result['message'],
		)
	);
} );

add_action( 'wp_ajax_wc_multimail_test', function () {
	list( $definition, $override, $result ) = wc_multimail_ajax_render();

	$sample_of_original = false;

	if ( ! $result['html'] ) {
		// The original is built by its own plugin from real data, so send the starter template with sample data instead.
		$sample_of_original = true;
		$override['body']   = $definition['starter_body'];
		if ( '' === trim( (string) $override['subject'] ) ) {
			$override['subject'] = $definition['starter_subject'];
		}
		$result = wc_multimail_render( $definition['id'], '', '', $definition['sample'], $definition['raw'], null, $override );
	}

	$user = wp_get_current_user();
	$to   = $user->user_email;

	if ( ! is_email( $to ) ) {
		wp_send_json_error( array( 'message' => __( 'Your user has no valid email address.', 'wc-multimail' ) ) );
	}

	$subject = '[' . __( 'Test', 'wc-multimail' ) . '] ' . ( '' !== $result['subject'] ? $result['subject'] : $definition['label'] );

	// Registered so the sender and content type rules apply like the real email.
	wc_multimail_registry(
		wc_multimail_mail_key( $result['message'] ),
		array(
			'id'           => $definition['id'],
			'html'         => true,
			'disabled'     => false,
			'from_name'    => $override['from_name'],
			'from_address' => $override['from_address'],
		)
	);

	$sent = wp_mail( $to, $subject, $result['message'] );

	if ( ! $sent ) {
		wp_send_json_error( array( 'message' => __( 'The test email could not be sent.', 'wc-multimail' ) ) );
	}

	if ( $sample_of_original ) {
		/* translators: %s: email address */
		wp_send_json_success( array( 'message' => sprintf( __( 'Test sent to %s using the starter template, because no custom body is saved.', 'wc-multimail' ), $to ) ) );
	}

	/* translators: %s: email address */
	wp_send_json_success( array( 'message' => sprintf( __( 'Test sent to %s.', 'wc-multimail' ), $to ) ) );
} );
