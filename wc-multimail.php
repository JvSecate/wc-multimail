<?php
/**
 * Plugin Name: MultiMail
 * Description: Lists every email the site can send (WooCommerce, WordPress, Two Factor and more) and lets you rewrite each one as HTML, with sender control and optional SMTP transport configured from the environment.
 * Version: 0.2.0
 * Author: Jv Secate
 * Requires at least: 6.0
 * Requires PHP: 8.0
 * License: GPL-2.0-or-later
 * Text Domain: wc-multimail
 * Domain Path: /languages
 */

defined( 'ABSPATH' ) || exit;

define( 'WCMULTIMAIL_OPTION', 'wc_multimail_settings' );
define( 'WCMULTIMAIL_VERSION', '0.2.0' );
define( 'WCMULTIMAIL_DIR', plugin_dir_path( __FILE__ ) );
define( 'WCMULTIMAIL_URL', plugin_dir_url( __FILE__ ) );

add_action( 'init', function () {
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

/**
 * Sanitize the global sender form. Per-email settings are saved by their own
 * form, so they are carried over untouched.
 */
function wc_multimail_sanitize_settings( $input ) {
	$sanitized = wc_multimail_default_settings();
	$previous  = wc_multimail_get_settings();

	$sanitized['emails'] = is_array( $previous['emails'] ) ? $previous['emails'] : array();

	if ( ! is_array( $input ) ) {
		return $sanitized;
	}

	// options.php already unslashes the submitted value.
	$sanitized['global_from_name']    = isset( $input['global_from_name'] ) ? sanitize_text_field( $input['global_from_name'] ) : '';
	$sanitized['global_from_address'] = isset( $input['global_from_address'] )
		? wc_multimail_sanitize_email_field( $input['global_from_address'], $previous['global_from_address'], __( 'Global sender defaults', 'wc-multimail' ) )
		: '';

	return $sanitized;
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
		$override = wc_multimail_get_override( $email->id );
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
		$override = wc_multimail_get_override( $email->id );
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

// wp_mail_from* run after the From header is parsed, so a per-email sender
// chosen in MultiMail has to win over the global one here.
add_filter( 'wp_mail_from', function ( $from ) {
	$current = wc_multimail_current_sender();
	if ( $current && '' !== $current['address'] ) {
		return $current['address'];
	}

	$global = wc_multimail_get_global_from_address();
	return '' !== $global ? $global : $from;
} );

add_filter( 'wp_mail_from_name', function ( $name ) {
	$current = wc_multimail_current_sender();
	if ( $current && '' !== $current['name'] ) {
		return $current['name'];
	}

	$global = wc_multimail_get_global_from_name();
	return '' !== $global ? $global : $name;
} );

add_filter( 'woocommerce_email_from_name', function ( $from_name, $email ) {
	return wc_multimail_get_sender_name_for_email( $email, $from_name );
}, 10, 2 );

add_filter( 'woocommerce_email_from_address', function ( $from_address, $email ) {
	return wc_multimail_get_sender_address_for_email( $email, $from_address );
}, 10, 2 );

require_once WCMULTIMAIL_DIR . 'includes/registry.php';
require_once WCMULTIMAIL_DIR . 'includes/render.php';
require_once WCMULTIMAIL_DIR . 'includes/mail.php';
require_once WCMULTIMAIL_DIR . 'includes/integrations.php';
require_once WCMULTIMAIL_DIR . 'includes/log.php';

if ( is_admin() ) {
	require_once WCMULTIMAIL_DIR . 'includes/admin.php';
	require_once WCMULTIMAIL_DIR . 'includes/log-admin.php';
	require_once WCMULTIMAIL_DIR . 'includes/loader.php';
}
