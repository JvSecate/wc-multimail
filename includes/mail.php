<?php
/**
 * wp_mail() integration: content type, sender, disabled emails and the log of unrecognised emails.
 *
 * @package wc-multimail
 */

defined( 'ABSPATH' ) || exit;

define( 'WCMULTIMAIL_SEEN_OPTION', 'wc_multimail_seen_emails' );

/**
 * Sender chosen for the mail being sent right now (null when none).
 */
function wc_multimail_current_sender( $set = false, $value = null ) {
	static $current = null;

	if ( $set ) {
		$current = $value;
	}

	return $current;
}

function wc_multimail_lookup_entry( $atts ) {
	$message = isset( $atts['message'] ) ? $atts['message'] : '';
	return wc_multimail_registry( wc_multimail_mail_key( $message ) );
}

function wc_multimail_note_unknown( $atts ) {
	$subject = isset( $atts['subject'] ) ? trim( wp_strip_all_tags( (string) $atts['subject'] ) ) : '';
	if ( '' === $subject ) {
		return;
	}

	$subject = function_exists( 'mb_substr' ) ? mb_substr( $subject, 0, 140 ) : substr( $subject, 0, 140 );
	$seen    = get_option( WCMULTIMAIL_SEEN_OPTION, array() );
	if ( ! is_array( $seen ) ) {
		$seen = array();
	}

	$key = md5( $subject );
	if ( isset( $seen[ $key ] ) ) {
		return;
	}

	$seen = array( $key => array( 'subject' => $subject, 'time' => time() ) ) + $seen;
	$seen = array_slice( $seen, 0, 40, true );

	update_option( WCMULTIMAIL_SEEN_OPTION, $seen, false );
}

add_filter(
	'wp_mail',
	function ( $atts ) {
		wc_multimail_current_sender( true, null );

		if ( ! is_array( $atts ) ) {
			return $atts;
		}

		$entry = wc_multimail_lookup_entry( $atts );

		// Emails without a hook are recognised by subject.
		if ( ! $entry ) {
			$match = wc_multimail_match_mail( $atts );

			if ( $match ) {
				$result = wc_multimail_process( $match['id'], $atts['subject'], $atts['message'], $match['vars'] );
				$atts['subject'] = $result['subject'];
				$atts['message'] = $result['message'];
				$entry           = wc_multimail_lookup_entry( $atts );
			}
		}

		if ( ! $entry ) {
			wc_multimail_note_unknown( $atts );
			return $atts;
		}

		$headers = wc_multimail_headers_to_array( isset( $atts['headers'] ) ? $atts['headers'] : array() );

		if ( ! empty( $entry['html'] ) ) {
			$headers[] = 'Content-Type: text/html; charset=UTF-8';
		}

		if ( '' !== $entry['from_address'] ) {
			wc_multimail_current_sender(
				true,
				array(
					'name'    => $entry['from_name'],
					'address' => $entry['from_address'],
				)
			);
		} elseif ( '' !== $entry['from_name'] ) {
			wc_multimail_current_sender( true, array( 'name' => $entry['from_name'], 'address' => '' ) );
		}

		$atts['headers'] = $headers;

		return $atts;
	},
	20
);

add_filter(
	'pre_wp_mail',
	function ( $return, $atts ) {
		if ( ! is_array( $atts ) ) {
			return $return;
		}

		$entry = wc_multimail_lookup_entry( $atts );

		if ( $entry && ! empty( $entry['disabled'] ) ) {
			return false;
		}

		return $return;
	},
	10,
	2
);
