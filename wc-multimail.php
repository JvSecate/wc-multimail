<?php
/**
 * Plugin Name: MultiMail
 * Description: Email plugin
 * Version: 0.1.0b2
 * Author: Jv Secate
 * Text Domain: wc-multimail
 * Domain Path: /languages
 */

defined( 'ABSPATH' ) || exit;

define( 'WCMULTIMAIL_OPTION', 'wc_multimail_settings' );

add_action( 'plugins_loaded', function () {
	load_plugin_textdomain( 'wc-multimail', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );
}, 0 );

function wc_multimail_env( $key, $default = '' ) {
	$secret_file = getenv( $key . '_FILE' );
	if ( $secret_file && is_readable( $secret_file ) ) {
		return trim( (string) file_get_contents( $secret_file ) );
	}

	$docker_secret_file = '/run/secrets/' . strtolower( $key );
	if ( is_readable( $docker_secret_file ) ) {
		return trim( (string) file_get_contents( $docker_secret_file ) );
	}

	$value = getenv( $key );
	return false !== $value && '' !== $value ? $value : $default;
}

function wc_multimail_default_settings() {
	// Empty values inherit MAIL_FROM_* or the site defaults at send time, so saving
	// the form never freezes environment values into the database.
	return array(
		'global_from_name'    => '',
		'global_from_address' => '',
		'emails'              => array(),
	);
}

function wc_multimail_get_settings() {
	$settings = get_option( WCMULTIMAIL_OPTION, array() );
	if ( ! is_array( $settings ) ) {
		$settings = array();
	}

	return wp_parse_args( $settings, wc_multimail_default_settings() );
}

function wc_multimail_sanitize_email_field( $value, $previous, $label ) {
	$value = trim( (string) $value );
	if ( '' === $value ) {
		return '';
	}

	$email = sanitize_email( $value );
	if ( '' !== $email && is_email( $email ) ) {
		return $email;
	}

	add_settings_error(
		WCMULTIMAIL_OPTION,
		'invalid_email_' . md5( $label ),
		/* translators: 1: submitted value, 2: field label */
		sprintf( __( '"%1$s" is not a valid email address for %2$s. The previous value was kept.', 'wc-multimail' ), $value, $label )
	);

	return (string) $previous;
}

function wc_multimail_sanitize_settings( $input ) {
	$sanitized = wc_multimail_default_settings();

	if ( ! is_array( $input ) ) {
		return $sanitized;
	}

	// options.php already unslashes the submitted value.
	$previous = wc_multimail_get_settings();

	$sanitized['global_from_name']    = isset( $input['global_from_name'] ) ? sanitize_text_field( $input['global_from_name'] ) : '';
	$sanitized['global_from_address'] = isset( $input['global_from_address'] )
		? wc_multimail_sanitize_email_field( $input['global_from_address'], $previous['global_from_address'], __( 'Global sender defaults', 'wc-multimail' ) )
		: '';

	if ( ! empty( $input['emails'] ) && is_array( $input['emails'] ) ) {
		foreach ( $input['emails'] as $email_id => $email_settings ) {
			$email_id = sanitize_key( $email_id );

			if ( '' === $email_id || ! is_array( $email_settings ) ) {
				continue;
			}

			$from_name    = isset( $email_settings['from_name'] ) ? sanitize_text_field( $email_settings['from_name'] ) : '';
			$from_address = isset( $email_settings['from_address'] )
				? wc_multimail_sanitize_email_field( $email_settings['from_address'], $previous['emails'][ $email_id ]['from_address'] ?? '', $email_id )
				: '';

			// Only store rows that actually override something.
			if ( '' !== $from_name || '' !== $from_address ) {
				$sanitized['emails'][ $email_id ] = array(
					'from_name'    => $from_name,
					'from_address' => $from_address,
				);
			}
		}
	}

	return $sanitized;
}

function wc_multimail_get_registered_emails() {
	if ( ! function_exists( 'WC' ) || ! WC() || ! WC()->mailer() ) {
		return array();
	}

	$emails = WC()->mailer()->get_emails();
	if ( ! is_array( $emails ) ) {
		return array();
	}

	$registered = array();

	foreach ( $emails as $email ) {
		if ( ! is_object( $email ) || empty( $email->id ) ) {
			continue;
		}

		$title = '';
		if ( method_exists( $email, 'get_title' ) ) {
			$title = $email->get_title();
		} elseif ( isset( $email->title ) ) {
			$title = $email->title;
		}

		$registered[ $email->id ] = array(
			'id'    => $email->id,
			'class' => get_class( $email ),
			'title' => $title,
		);
	}

	return $registered;
}

function wc_multimail_get_email_override( $email_id ) {
	$settings = wc_multimail_get_settings();

	if ( empty( $settings['emails'][ $email_id ] ) || ! is_array( $settings['emails'][ $email_id ] ) ) {
		return array(
			'from_name'    => '',
			'from_address' => '',
		);
	}

	return wp_parse_args(
		$settings['emails'][ $email_id ],
		array(
			'from_name'    => '',
			'from_address' => '',
		)
	);
}

function wc_multimail_get_email_audience_label( $email_id ) {
	$email_id = sanitize_key( $email_id );

	if ( 0 === strpos( $email_id, 'customer_' ) || in_array( $email_id, array( 'customer_new_account', 'customer_note', 'customer_invoice', 'customer_reset_password', 'customer_abandoned_cart_recovery', 'customer_review_request', 'customer_verify_email', 'customer_fulfillment_deleted', 'customer_pos_completed_order', 'customer_pos_refunded_order' ), true ) ) {
		return __( 'Customer', 'wc-multimail' );
	}

	if ( in_array( $email_id, array( 'new_order', 'cancelled_order', 'failed_order', 'admin_payment_gateway_enabled', 'low_stock', 'no_stock' ), true ) ) {
		return __( 'Admin', 'wc-multimail' );
	}

	return __( 'Other', 'wc-multimail' );
}

function wc_multimail_get_global_from_name() {
	$settings = wc_multimail_get_settings();
	if ( '' !== $settings['global_from_name'] ) {
		return $settings['global_from_name'];
	}

	return wc_multimail_env( 'MAIL_FROM_NAME', '' );
}

function wc_multimail_get_global_from_address() {
	$settings = wc_multimail_get_settings();
	if ( '' !== $settings['global_from_address'] ) {
		return $settings['global_from_address'];
	}

	return wc_multimail_env( 'MAIL_FROM_ADDRESS', '' );
}

function wc_multimail_get_sender_name_for_email( $email, $fallback_name ) {
	if ( is_object( $email ) && ! empty( $email->id ) ) {
		$override = wc_multimail_get_email_override( $email->id );
		if ( '' !== $override['from_name'] ) {
			return $override['from_name'];
		}
	}

	$global_from_name = wc_multimail_get_global_from_name();
	if ( '' !== $global_from_name ) {
		return $global_from_name;
	}

	return $fallback_name;
}

function wc_multimail_get_sender_address_for_email( $email, $fallback_address ) {
	if ( is_object( $email ) && ! empty( $email->id ) ) {
		$override = wc_multimail_get_email_override( $email->id );
		if ( '' !== $override['from_address'] ) {
			return $override['from_address'];
		}
	}

	$global_from_address = wc_multimail_get_global_from_address();
	if ( '' !== $global_from_address ) {
		return $global_from_address;
	}

	return $fallback_address;
}

add_action( 'phpmailer_init', function ( $phpmailer ) {
	$transport = strtolower( trim( wc_multimail_env( 'MAIL_TRANSPORT', '' ) ) );

	if ( 'resend' === $transport || 'smtp' === $transport ) {
		$secure = strtolower( trim( wc_multimail_env( 'SMTP_SECURE', 'tls' ) ) );
		$pass   = wc_multimail_env( 'SMTP_PASSWORD', '' );

		$phpmailer->isSMTP();
		$phpmailer->Host        = wc_multimail_env( 'SMTP_HOST', 'smtp.resend.com' );
		$phpmailer->Port        = (int) wc_multimail_env( 'SMTP_PORT', '587' );
		$phpmailer->SMTPAuth    = '' !== $pass;
		$phpmailer->Username    = wc_multimail_env( 'SMTP_USERNAME', 'resend' );
		$phpmailer->Password    = $pass;
		$phpmailer->SMTPSecure  = in_array( $secure, array( 'tls', 'ssl' ), true ) ? $secure : '';
		$phpmailer->SMTPAutoTLS = '' !== $phpmailer->SMTPSecure;

		return;
	}

	if ( 'mailpit' === $transport || 'mailcatcher' === $transport ) {
		$phpmailer->isSMTP();
		$phpmailer->Host        = wc_multimail_env( 'MAILCATCHER_HOST', wc_multimail_env( 'MAILPIT_HOST', 'mailpit' ) );
		$phpmailer->Port        = (int) wc_multimail_env( 'MAILCATCHER_PORT', wc_multimail_env( 'MAILPIT_PORT', '1025' ) );
		$phpmailer->SMTPAuth    = false;
		$phpmailer->SMTPSecure  = '';
		$phpmailer->SMTPAutoTLS = false;
	}

	// Any other value (or none): leave PHPMailer on the WordPress default transport.
} );

add_filter( 'wp_mail_from', function ( $from ) {
	$global = wc_multimail_get_global_from_address();
	return '' !== $global ? $global : $from;
} );

add_filter( 'wp_mail_from_name', function ( $name ) {
	$global = wc_multimail_get_global_from_name();
	return '' !== $global ? $global : $name;
} );

add_filter( 'woocommerce_email_from_name', function ( $from_name, $email ) {
	return wc_multimail_get_sender_name_for_email( $email, $from_name );
}, 10, 2 );

add_filter( 'woocommerce_email_from_address', function ( $from_address, $email ) {
	return wc_multimail_get_sender_address_for_email( $email, $from_address );
}, 10, 2 );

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
		'WC MultiMail',
		'WC MultiMail',
		'manage_options',
		'wc-multimail',
		'wc_multimail_render_settings_page'
	);
} );

function wc_multimail_render_settings_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	$settings          = wc_multimail_get_settings();
	$emails            = wc_multimail_get_registered_emails();
	$default_name      = wc_multimail_env( 'MAIL_FROM_NAME', get_bloginfo( 'name', 'display' ) );
	$default_address   = wc_multimail_env( 'MAIL_FROM_ADDRESS', '' );
	$inherited_name    = '' !== $settings['global_from_name'] ? $settings['global_from_name'] : $default_name;
	$inherited_address = '' !== $settings['global_from_address'] ? $settings['global_from_address'] : $default_address;
	?>
	<div class="wrap">
		<h1>WC MultiMail</h1>
		<p><?php esc_html_e( 'Set the sender name and sender email globally, or override them per WooCommerce transactional email.', 'wc-multimail' ); ?></p>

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

			<h2><?php esc_html_e( 'WooCommerce transactional email overrides', 'wc-multimail' ); ?></h2>
			<p><?php esc_html_e( 'Leave a field empty to inherit the global sender defaults.', 'wc-multimail' ); ?></p>

			<?php if ( empty( $emails ) ) : ?>
				<p><?php esc_html_e( 'WooCommerce is not available yet, so no transactional email list can be shown.', 'wc-multimail' ); ?></p>
			<?php else : ?>
				<table class="widefat striped">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Email', 'wc-multimail' ); ?></th>
							<th><?php esc_html_e( 'Sent to', 'wc-multimail' ); ?></th>
							<th><?php esc_html_e( 'Class', 'wc-multimail' ); ?></th>
							<th><?php esc_html_e( 'From name', 'wc-multimail' ); ?></th>
							<th><?php esc_html_e( 'From email', 'wc-multimail' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $emails as $email_id => $email ) :
							$override = wc_multimail_get_email_override( $email_id );
							$audience = wc_multimail_get_email_audience_label( $email_id );
							?>
							<tr>
								<td>
									<strong><?php echo esc_html( $email_id ); ?></strong><br />
									<?php echo esc_html( $email['title'] ? $email['title'] : $email_id ); ?>
								</td>
								<td><?php echo esc_html( $audience ); ?></td>
								<td><?php echo esc_html( $email['class'] ); ?></td>
								<td>
									<input type="text" class="regular-text" name="<?php echo esc_attr( WCMULTIMAIL_OPTION . '[emails][' . $email_id . '][from_name]' ); ?>" value="<?php echo esc_attr( $override['from_name'] ); ?>" placeholder="<?php echo esc_attr( $inherited_name ); ?>" />
								</td>
								<td>
									<input type="email" class="regular-text" name="<?php echo esc_attr( WCMULTIMAIL_OPTION . '[emails][' . $email_id . '][from_address]' ); ?>" value="<?php echo esc_attr( $override['from_address'] ); ?>" placeholder="<?php echo esc_attr( $inherited_address ); ?>" />
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>

			<?php submit_button( __( 'Save settings', 'wc-multimail' ) ); ?>
		</form>
	</div>
	<?php
}
