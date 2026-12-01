<?php
/**
 * Template rendering and the per-mail registry.
 *
 * @package wc-multimail
 */

defined( 'ABSPATH' ) || exit;

/**
 * Replace {placeholders} in a template.
 *
 * @param string $text Template.
 * @param array  $vars Name => value.
 * @param array  $raw  Names whose value is trusted HTML or must not be escaped.
 * @param string $mode "html" or "text".
 */
function wc_multimail_replace( $text, $vars, $raw, $mode ) {
	$map = array();

	foreach ( $vars as $name => $value ) {
		$value = is_scalar( $value ) ? (string) $value : '';

		if ( 'text' === $mode ) {
			$value = trim( wp_specialchars_decode( wp_strip_all_tags( $value ), ENT_QUOTES ) );
		} elseif ( ! in_array( $name, $raw, true ) ) {
			$value = '_url' === substr( $name, -4 ) ? esc_url( $value ) : esc_html( $value );
		}

		$map[ '{' . $name . '}' ] = $value;
	}

	return strtr( (string) $text, $map );
}

/**
 * Wrap HTML in the WooCommerce email header and footer, with inline CSS.
 */
function wc_multimail_wrap_layout( $html, $heading, $email = null ) {
	if ( ! function_exists( 'WC' ) || ! class_exists( 'WC_Email' ) || ! WC() || ! method_exists( WC(), 'mailer' ) ) {
		return $html;
	}

	$email_obj = $email instanceof WC_Email ? $email : null;

	ob_start();
	wc_get_template(
		'emails/email-header.php',
		array(
			'email_heading' => $heading,
			'email'         => $email_obj,
		)
	);
	echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Admin-authored template.
	wc_get_template( 'emails/email-footer.php', array( 'email' => $email_obj ) );
	$out = ob_get_clean();

	$styler = $email_obj;
	if ( ! $styler ) {
		$all    = WC()->mailer()->get_emails();
		$styler = is_array( $all ) && $all ? reset( $all ) : null;
	}

	if ( $styler && method_exists( $styler, 'style_inline' ) ) {
		$out = $styler->style_inline( $out );
	}

	return $out;
}

/**
 * Render an email override.
 *
 * @return array subject, message, html (bool).
 */
function wc_multimail_render( $id, $subject, $message, $vars, $raw = array(), $email = null, $override = null ) {
	$override = null === $override ? wc_multimail_get_override( $id ) : $override;
	$html     = false;

	if ( '' !== trim( (string) $override['subject'] ) ) {
		$subject = wc_multimail_replace( $override['subject'], $vars, $raw, 'text' );
	}

	if ( '' !== trim( (string) $override['body'] ) ) {
		$body = wc_multimail_replace( $override['body'], $vars, $raw, 'html' );

		if ( 'plain' !== $override['layout'] ) {
			$heading = '' !== trim( (string) $override['heading'] ) ? $override['heading'] : '';
			if ( '' === $heading && $email instanceof WC_Email && method_exists( $email, 'get_heading' ) ) {
				$heading = $email->get_heading();
			}
			if ( '' === $heading ) {
				$heading = isset( $vars['site_name'] ) ? $vars['site_name'] : get_bloginfo( 'name' );
			}
			$heading = wc_multimail_replace( $heading, $vars, $raw, 'text' );
			$body    = wc_multimail_wrap_layout( $body, $heading, $email );
		}

		$message = $body;
		$html    = true;
	}

	return array(
		'subject' => $subject,
		'message' => $message,
		'html'    => $html,
	);
}

/**
 * Registry of the messages seen in this request, keyed by the hash of the final body.
 */
function wc_multimail_registry( $key = null, $entry = null ) {
	static $registry = array();

	if ( null === $key ) {
		return $registry;
	}

	if ( null !== $entry ) {
		$registry[ $key ] = $entry;
	}

	return isset( $registry[ $key ] ) ? $registry[ $key ] : null;
}

function wc_multimail_mail_key( $message ) {
	return md5( is_array( $message ) ? wp_json_encode( $message ) : (string) $message );
}

/**
 * Apply the stored override for an email and remember the outcome for wp_mail().
 *
 * @return array subject, message, html.
 */
function wc_multimail_process( $id, $subject, $message, $vars, $raw = array(), $email = null ) {
	$override = wc_multimail_get_override( $id );
	$result   = wc_multimail_render( $id, $subject, $message, $vars, $raw, $email, $override );

	$disabled = '1' === (string) $override['disabled'] && ! wc_multimail_is_critical( $id );

	wc_multimail_registry(
		wc_multimail_mail_key( $result['message'] ),
		array(
			'id'           => $id,
			'html'         => $result['html'],
			'disabled'     => $disabled,
			'from_name'    => $override['from_name'],
			'from_address' => $override['from_address'],
		)
	);

	return $result;
}

function wc_multimail_headers_to_array( $headers ) {
	if ( empty( $headers ) ) {
		return array();
	}

	if ( is_array( $headers ) ) {
		return $headers;
	}

	return preg_split( '/\r\n|\r|\n/', (string) $headers, -1, PREG_SPLIT_NO_EMPTY );
}

/**
 * Normalised sender header value.
 */
function wc_multimail_from_header( $name, $address ) {
	$name = trim( preg_replace( '/[\r\n"<>]+/', '', (string) $name ) );

	if ( '' === $name ) {
		return 'From: ' . $address;
	}

	return 'From: "' . $name . '" <' . $address . '>';
}
