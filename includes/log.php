<?php
/**
 * Log of email attempts: what wp_mail() was asked to send and what came of it.
 *
 * Only metadata is stored (time, recipient, subject, result). Email bodies are never saved,
 * and long digit runs in subjects are masked so verification codes cannot leak into the log.
 *
 * @package wc-multimail
 */

defined( 'ABSPATH' ) || exit;

define( 'WCMULTIMAIL_LOG_DB_VERSION', '1' );
define( 'WCMULTIMAIL_LOG_DB_OPTION', 'wc_multimail_log_db_version' );
define( 'WCMULTIMAIL_LOG_OPTION', 'wc_multimail_log_settings' );

function wc_multimail_log_table() {
	global $wpdb;

	return $wpdb->prefix . 'wc_multimail_log';
}

function wc_multimail_log_default_settings() {
	return array(
		'enabled'  => '1',
		'max_days' => 30,
		'max_rows' => 2000,
	);
}

function wc_multimail_log_get_settings() {
	$settings = get_option( WCMULTIMAIL_LOG_OPTION, array() );
	$settings = wp_parse_args( is_array( $settings ) ? $settings : array(), wc_multimail_log_default_settings() );

	$settings['max_days'] = max( 1, min( 365, (int) $settings['max_days'] ) );
	$settings['max_rows'] = max( 100, min( 50000, (int) $settings['max_rows'] ) );

	return $settings;
}

function wc_multimail_log_enabled() {
	$settings = wc_multimail_log_get_settings();

	return '1' === (string) $settings['enabled'];
}

function wc_multimail_log_install() {
	global $wpdb;

	if ( WCMULTIMAIL_LOG_DB_VERSION === get_option( WCMULTIMAIL_LOG_DB_OPTION ) ) {
		return;
	}

	require_once ABSPATH . 'wp-admin/includes/upgrade.php';

	$table   = wc_multimail_log_table();
	$charset = $wpdb->get_charset_collate();

	dbDelta(
		"CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			created_at datetime NOT NULL,
			recipient varchar(255) NOT NULL DEFAULT '',
			subject varchar(255) NOT NULL DEFAULT '',
			status varchar(20) NOT NULL DEFAULT 'attempted',
			email_id varchar(100) NOT NULL DEFAULT '',
			error text NULL,
			response varchar(255) NOT NULL DEFAULT '',
			message_id varchar(255) NOT NULL DEFAULT '',
			PRIMARY KEY  (id),
			KEY created_at (created_at),
			KEY status (status)
		) {$charset};"
	);

	update_option( WCMULTIMAIL_LOG_DB_OPTION, WCMULTIMAIL_LOG_DB_VERSION, false );
}

add_action( 'plugins_loaded', 'wc_multimail_log_install', 20 );

function wc_multimail_log_statuses() {
	return array(
		'attempted' => __( 'Attempted, no result', 'wc-multimail' ),
		'sent'      => __( 'Sent', 'wc-multimail' ),
		'failed'    => __( 'Failed', 'wc-multimail' ),
		'skipped'   => __( 'Not sent', 'wc-multimail' ),
	);
}

/**
 * Row id of the email being sent right now (0 when none).
 */
function wc_multimail_log_current( $set = false, $value = 0 ) {
	static $current = 0;

	if ( $set ) {
		$current = (int) $value;
	}

	return $current;
}

/**
 * PHPMailer instance used for the email being sent right now.
 */
function wc_multimail_log_mailer( $set = null ) {
	static $mailer = null;

	if ( null !== $set ) {
		$mailer = $set;
	}

	return $mailer;
}

function wc_multimail_log_clip( $text, $length = 255 ) {
	$text = trim( (string) $text );

	return function_exists( 'mb_substr' ) ? mb_substr( $text, 0, $length ) : substr( $text, 0, $length );
}

function wc_multimail_log_recipients( $to ) {
	$list = is_array( $to ) ? $to : explode( ',', (string) $to );
	$list = array_filter( array_map( 'trim', array_map( 'strval', $list ) ) );

	return wc_multimail_log_clip( implode( ', ', $list ) );
}

function wc_multimail_log_subject( $subject ) {
	$subject = wp_strip_all_tags( (string) $subject );

	// Mask anything that looks like a verification code.
	$subject = preg_replace( '/(?<!\d)\d{4,8}(?!\d)/', '••••', $subject );

	return wc_multimail_log_clip( $subject );
}

function wc_multimail_log_update( $id, array $fields ) {
	global $wpdb;

	if ( $id < 1 ) {
		return;
	}

	$wpdb->update( wc_multimail_log_table(), $fields, array( 'id' => (int) $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
}

function wc_multimail_log_prune() {
	global $wpdb;

	$settings = wc_multimail_log_get_settings();
	$table    = wc_multimail_log_table();
	$cutoff   = gmdate( 'Y-m-d H:i:s', time() - $settings['max_days'] * DAY_IN_SECONDS );

	$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE created_at < %s", $cutoff ) ); // phpcs:ignore WordPress.DB

	$keep_from = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} ORDER BY id DESC LIMIT 1 OFFSET %d", $settings['max_rows'] ) ); // phpcs:ignore WordPress.DB
	if ( $keep_from ) {
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE id <= %d", (int) $keep_from ) ); // phpcs:ignore WordPress.DB
	}
}

add_action( 'wc_multimail_log_prune', 'wc_multimail_log_prune' );

add_action( 'init', function () {
	if ( ! wp_next_scheduled( 'wc_multimail_log_prune' ) ) {
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'wc_multimail_log_prune' );
	}
} );

/**
 * Record the attempt as late as possible so it reflects the final recipient and subject.
 */
add_filter(
	'wp_mail',
	function ( $atts ) {
		wc_multimail_log_current( true, 0 );
		wc_multimail_log_mailer( false );

		if ( ! is_array( $atts ) || ! wc_multimail_log_enabled() ) {
			return $atts;
		}

		global $wpdb;

		$match    = function_exists( 'wc_multimail_lookup_entry' ) ? wc_multimail_lookup_entry( $atts ) : null;
		$email_id = is_array( $match ) && ! empty( $match['id'] ) ? $match['id'] : '';

		$inserted = $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			wc_multimail_log_table(),
			array(
				'created_at' => gmdate( 'Y-m-d H:i:s' ),
				'recipient'  => wc_multimail_log_recipients( isset( $atts['to'] ) ? $atts['to'] : '' ),
				'subject'    => wc_multimail_log_subject( isset( $atts['subject'] ) ? $atts['subject'] : '' ),
				'status'     => 'attempted',
				'email_id'   => wc_multimail_log_clip( $email_id, 100 ),
			)
		);

		if ( $inserted ) {
			wc_multimail_log_current( true, $wpdb->insert_id );
		}

		return $atts;
	},
	9999
);

// Another plugin (or MultiMail itself) answered before WordPress tried to send.
add_filter(
	'pre_wp_mail',
	function ( $return ) {
		if ( null !== $return && wc_multimail_log_current() ) {
			wc_multimail_log_update(
				wc_multimail_log_current(),
				array(
					'status' => 'skipped',
					'error'  => __( 'Not sent: an email filter handled this message before sending.', 'wc-multimail' ),
				)
			);
			wc_multimail_log_current( true, 0 );
		}

		return $return;
	},
	9999
);

add_action(
	'phpmailer_init',
	function ( $phpmailer ) {
		wc_multimail_log_mailer( $phpmailer );
	},
	9999
);

function wc_multimail_log_transport_details() {
	$mailer   = wc_multimail_log_mailer();
	$response = '';
	$id       = '';

	if ( is_object( $mailer ) ) {
		if ( method_exists( $mailer, 'getLastMessageID' ) ) {
			$id = (string) $mailer->getLastMessageID();
		}

		if ( method_exists( $mailer, 'getSMTPInstance' ) ) {
			$smtp = $mailer->getSMTPInstance();
			if ( is_object( $smtp ) && method_exists( $smtp, 'getLastReply' ) ) {
				$response = trim( (string) $smtp->getLastReply() );
			}
		}
	}

	return array(
		'response'   => wc_multimail_log_clip( $response ),
		'message_id' => wc_multimail_log_clip( $id ),
	);
}

add_action(
	'wp_mail_succeeded',
	function () {
		$id = wc_multimail_log_current();
		if ( ! $id ) {
			return;
		}

		wc_multimail_log_update( $id, array_merge( array( 'status' => 'sent' ), wc_multimail_log_transport_details() ) );
		wc_multimail_log_current( true, 0 );
	},
	9999
);

add_action(
	'wp_mail_failed',
	function ( $error ) {
		$id = wc_multimail_log_current();
		if ( ! $id ) {
			return;
		}

		$message = is_wp_error( $error ) ? $error->get_error_message() : '';

		wc_multimail_log_update(
			$id,
			array_merge(
				array(
					'status' => 'failed',
					'error'  => wc_multimail_log_clip( $message, 2000 ),
				),
				wc_multimail_log_transport_details()
			)
		);
		wc_multimail_log_current( true, 0 );
	},
	9999
);
