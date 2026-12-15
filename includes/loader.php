<?php
/**
 * "Load current HTML": shows what an email looks like today so it can be edited.
 *
 * @package wc-multimail
 */

defined( 'ABSPATH' ) || exit;

/**
 * Render a WooCommerce email with the latest order (or the current user for account emails).
 *
 * @return array|WP_Error subject, body, layout, note.
 */
function wc_multimail_load_woo_email( $id ) {
	if ( ! function_exists( 'WC' ) || ! WC() ) {
		return new WP_Error( 'wc_multimail_no_wc', __( 'WooCommerce is not available.', 'wc-multimail' ) );
	}

	$source = null;
	foreach ( WC()->mailer()->get_emails() as $candidate ) {
		if ( is_object( $candidate ) && (string) $candidate->id === (string) $id ) {
			$source = $candidate;
			break;
		}
	}

	if ( ! $source ) {
		return new WP_Error( 'wc_multimail_unknown', __( 'Unknown email.', 'wc-multimail' ) );
	}

	// Work on a copy so the real email object is left alone.
	$email = clone $source;
	$note  = '';

	try {
		if ( in_array( $id, array( 'customer_new_account', 'customer_reset_password' ), true ) ) {
			$user = wp_get_current_user();

			$email->object           = $user;
			$email->user_id          = $user->ID;
			$email->user_login       = $user->user_login;
			$email->user_email       = $user->user_email;
			$email->recipient        = $user->user_email;
			$email->reset_key        = 'sample-key';
			$email->user_pass        = '';
			$email->password_generated = false;
			$email->set_password_url   = home_url( '/my-account/lost-password/?key=sample-key&id=' . $user->ID );

			$note = __( 'Loaded with your own user as the example.', 'wc-multimail' );
		} else {
			$orders = wc_get_orders(
				array(
					'limit'   => 1,
					'orderby' => 'date',
					'order'   => 'DESC',
					'type'    => 'shop_order',
				)
			);

			if ( empty( $orders ) ) {
				return new WP_Error( 'wc_multimail_no_order', __( 'Create at least one order first: the email is rendered with the latest order.', 'wc-multimail' ) );
			}

			$order               = $orders[0];
			$email->object       = $order;
			$email->recipient    = $order->get_billing_email();
			$email->customer_note = __( 'Sample note.', 'wc-multimail' );

			if ( 'customer_tracking_code' === $id ) {
				$code = (string) $order->get_meta( '_tracking_code' );
				if ( '' === $code ) {
					$code = 'IME-1234567890123';
				}
				$email->tracking_code = $code;
				$email->tracking_url  = function_exists( 'order_rest_fields_tracking_url' ) ? order_rest_fields_tracking_url( $code ) : 'https://melhorrastreio.com.br/rastreio/' . rawurlencode( $code );
			}

			$email->placeholders = array_merge(
				is_array( $email->placeholders ) ? $email->placeholders : array(),
				array(
					'{order_date}'              => wc_format_datetime( $order->get_date_created() ),
					'{order_number}'            => $order->get_order_number(),
					'{order_billing_full_name}' => trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() ),
					'{order_billing_company}'   => $order->get_billing_company(),
				)
			);

			/* translators: %s: order number */
			$note = sprintf( __( 'Loaded with order #%s. Replace values that belong to this order with placeholders.', 'wc-multimail' ), $order->get_order_number() );
		}

		$html    = $email->get_content_html();
		$html    = method_exists( $email, 'style_inline' ) ? $email->style_inline( $html ) : $html;
		$subject = $email->get_subject();
	} catch ( Throwable $e ) {
		return new WP_Error( 'wc_multimail_load_failed', __( 'This email could not be rendered here.', 'wc-multimail' ) );
	}

	if ( '' === trim( (string) $html ) ) {
		return new WP_Error( 'wc_multimail_empty', __( 'This email produced no HTML.', 'wc-multimail' ) );
	}

	return array(
		'subject' => (string) $subject,
		'body'    => (string) $html,
		'layout'  => 'plain',
		'note'    => $note,
	);
}

function wc_multimail_load_current( $id ) {
	$definition = wc_multimail_get_definition( $id );

	if ( ! $definition || empty( $definition['can_load'] ) ) {
		return new WP_Error( 'wc_multimail_not_loadable', __( 'The current HTML of this email cannot be loaded. Use the starter template.', 'wc-multimail' ) );
	}

	if ( 'woocommerce' === $definition['group'] ) {
		return wc_multimail_load_woo_email( $id );
	}

	if ( 0 === strpos( $id, 'neat_2fa_' ) ) {
		$context = 'neat_2fa_checkout' === $id ? 'checkout' : 'registration';
		$options = get_option( 'asw_account_security_options', array() );
		$options = is_array( $options ) ? $options : array();

		$subject = isset( $options[ $context . '_email_subject' ] ) ? (string) $options[ $context . '_email_subject' ] : '';
		$body    = isset( $options[ $context . '_email_body' ] ) ? (string) $options[ $context . '_email_body' ] : '';

		if ( '' === trim( $body ) ) {
			return new WP_Error( 'wc_multimail_empty', __( 'Neat 2FA Handler has no saved template yet. Open its settings once, or use the starter template.', 'wc-multimail' ) );
		}

		return array(
			'subject' => $subject,
			'body'    => $body,
			'layout'  => 'plain',
			'note'    => __( 'Loaded from the Neat 2FA Handler settings. Its placeholders already match.', 'wc-multimail' ),
		);
	}

	if ( 'two_factor_token' === $id ) {
		$ttl = str_replace( '%d', '{ttl_minutes}', __( 'This code will expire in %d minutes.', 'two-factor' ) );
		$ip  = sprintf(
			/* translators: Two Factor plugin text, reused as is. */
			__( 'A user from IP address %1$s has successfully authenticated as %2$s. If this wasn\'t you, please change your password.', 'two-factor' ),
			'{ip_address}',
			'{user_login}'
		);

		return array(
			'subject' => sprintf( __( '[%s] Login confirmation code', 'two-factor' ), '{site_name}' ),
			'body'    => '<p>' . esc_html__( 'Please complete the login by entering the verification code below:', 'two-factor' ) . '</p>'
				. '<p style="font-size:28px;font-weight:700;letter-spacing:4px;">{code}</p>'
				. '<p>' . esc_html( $ttl ) . '</p><p>' . esc_html( $ip ) . '</p>',
			'layout'  => 'woo',
			'note'    => __( 'Rebuilt from the Two Factor texts, which are plain text originally.', 'wc-multimail' ),
		);
	}

	return new WP_Error( 'wc_multimail_not_loadable', __( 'The current HTML of this email cannot be loaded. Use the starter template.', 'wc-multimail' ) );
}

add_action( 'wp_ajax_wc_multimail_load_current', function () {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => __( 'You are not allowed to do this.', 'wc-multimail' ) ), 403 );
	}

	check_ajax_referer( 'wc_multimail_ajax', 'nonce' );

	$email_id = isset( $_POST['email_id'] ) ? sanitize_key( wp_unslash( $_POST['email_id'] ) ) : '';
	$result   = wc_multimail_load_current( $email_id );

	if ( is_wp_error( $result ) ) {
		wp_send_json_error( array( 'message' => $result->get_error_message() ) );
	}

	wp_send_json_success( $result );
} );
