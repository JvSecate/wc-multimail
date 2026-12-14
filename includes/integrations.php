<?php
/**
 * Hooks into WooCommerce, WordPress, Two Factor and Neat 2FA Handler emails.
 *
 * @package wc-multimail
 */

defined( 'ABSPATH' ) || exit;

/* ---------------------------------------------------------------------
 * WooCommerce
 * ------------------------------------------------------------------ */

function wc_multimail_capture_action( $hook, $args ) {
	ob_start();
	do_action_ref_array( $hook, $args );
	return ob_get_clean();
}

/**
 * Image for one order line: the variation's own image first, then the
 * attribute gallery of Advanced Variable Options when it is active, then
 * whatever WooCommerce picked (the parent product image).
 */
function wc_multimail_order_item_image( $image, $item, $size ) {
	if ( ! $item instanceof WC_Order_Item_Product ) {
		return $image;
	}

	$product = $item->get_product();
	if ( ! $product instanceof WC_Product ) {
		return $image;
	}

	$image_id = 0;

	if ( $product->is_type( 'variation' ) ) {
		$image_id = (int) $product->get_image_id( 'edit' );

		if ( ! $image_id && function_exists( 'avo_get_gallery_for_attribute_value' ) ) {
			foreach ( $product->get_attributes() as $attribute => $value ) {
				if ( '' === (string) $value ) {
					continue;
				}

				$gallery = avo_get_gallery_for_attribute_value( $product->get_parent_id(), $attribute, $value );
				if ( ! empty( $gallery[0] ) ) {
					$image_id = (int) $gallery[0];
					break;
				}
			}
		}
	}

	/**
	 * Filters the attachment used for an order line image.
	 *
	 * @param int                   $image_id Attachment id, or 0 to keep the WooCommerce image.
	 * @param WC_Order_Item_Product $item     Order line.
	 * @param WC_Product            $product  Product or variation of the line.
	 */
	$image_id = (int) apply_filters( 'wc_multimail_order_item_image_id', $image_id, $item, $product );

	if ( $image_id ) {
		$html = wp_get_attachment_image( $image_id, array( $size, $size ) );
		if ( $html ) {
			return $html;
		}
	}

	return $image;
}

function wc_multimail_woo_runtime_vars( $email ) {
	$vars   = wc_multimail_common_vars();
	$raw    = array();
	$object = isset( $email->object ) ? $email->object : null;
	$id     = (string) $email->id;

	if ( $object instanceof WC_Order ) {
		$order    = $object;
		$customer = method_exists( $email, 'is_customer_email' ) ? $email->is_customer_email() : 0 === strpos( $id, 'customer_' );
		$admin    = ! $customer;
		$date     = $order->get_date_created();

		$vars += array(
			'order_number'       => $order->get_order_number(),
			'order_date'         => $date ? wc_format_datetime( $date ) : '',
			'order_total'        => html_entity_decode( wp_strip_all_tags( $order->get_formatted_order_total() ), ENT_QUOTES ),
			'order_status'       => wc_get_order_status_name( $order->get_status() ),
			'order_url'          => $admin ? $order->get_edit_order_url() : $order->get_view_order_url(),
			'payment_method'     => $order->get_payment_method_title(),
			'shipping_method'    => $order->get_shipping_method(),
			'customer_name'      => trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() ),
			'billing_first_name' => $order->get_billing_first_name(),
			'billing_last_name'  => $order->get_billing_last_name(),
			'billing_email'      => $order->get_billing_email(),
			'billing_phone'      => $order->get_billing_phone(),
			'customer_note'      => $order->get_customer_note(),
		);

		// The same hooks the WooCommerce templates fire, so payment plugins
		// (PIX, boleto instructions and similar) keep adding their blocks.
		$args                = array( $order, $admin, false, $email );
		// Product images in the order table. Return false from wc_multimail_order_images to hide them.
		$images = apply_filters( 'wc_multimail_order_images', true );
		$size   = (int) apply_filters( 'wc_multimail_order_image_size', 64 );
		$force  = function ( $items_args ) use ( $size ) {
			$items_args['show_image'] = true;
			$items_args['image_size'] = array( $size, $size );
			return $items_args;
		};

		$thumb = function ( $image, $item ) use ( $size ) {
			return wc_multimail_order_item_image( $image, $item, $size );
		};

		if ( $images ) {
			add_filter( 'woocommerce_email_order_items_args', $force );
			add_filter( 'woocommerce_order_item_thumbnail', $thumb, 10, 2 );
		}

		$vars['order_details'] = wc_multimail_capture_action( 'woocommerce_email_order_details', $args );

		if ( $images ) {
			remove_filter( 'woocommerce_email_order_items_args', $force );
			remove_filter( 'woocommerce_order_item_thumbnail', $thumb, 10 );
		}

		$vars['order_meta']       = wc_multimail_capture_action( 'woocommerce_email_order_meta', $args );
		$vars['customer_details'] = wc_multimail_capture_action( 'woocommerce_email_customer_details', $args );

		$additional = method_exists( $email, 'get_additional_content' ) ? $email->get_additional_content() : '';
		$vars['additional_content'] = $additional ? wp_kses_post( wpautop( wptexturize( $additional ) ) ) : '';

		$raw = wc_multimail_woo_order_raw();

		if ( isset( $email->customer_note ) && is_string( $email->customer_note ) ) {
			$vars['note'] = $email->customer_note;
		}

		if ( isset( $email->tracking_code ) && is_string( $email->tracking_code ) ) {
			$vars['tracking_code'] = $email->tracking_code;
			$vars['tracking_url']  = isset( $email->tracking_url ) ? (string) $email->tracking_url : '';
		}
	} elseif ( $object instanceof WP_User ) {
		$vars += wc_multimail_user_vars( $object );
		$vars['my_account_url']   = function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'myaccount' ) : '';
		$vars['set_password_url'] = isset( $email->set_password_url ) ? (string) $email->set_password_url : '';
		$vars['user_pass']        = ! empty( $email->password_generated ) && isset( $email->user_pass ) ? (string) $email->user_pass : '';

		if ( ! empty( $email->reset_key ) ) {
			$vars['reset_url'] = add_query_arg(
				array(
					'key' => $email->reset_key,
					'id'  => $object->ID,
				),
				wc_get_endpoint_url( 'lost-password', '', wc_get_page_permalink( 'myaccount' ) )
			);
		} else {
			$vars['reset_url'] = '';
		}
	}

	return array( $vars, $raw );
}

add_filter(
	'woocommerce_mail_callback_params',
	function ( $params, $email ) {
		if ( ! is_object( $email ) || empty( $email->id ) || ! is_array( $params ) || count( $params ) < 3 ) {
			return $params;
		}

		$vars = array();
		$raw  = array();

		// Building the order blocks is only needed when a template will use them.
		if ( wc_multimail_override_is_active( wc_multimail_get_override( $email->id ) ) ) {
			list( $vars, $raw ) = wc_multimail_woo_runtime_vars( $email );
		}

		$result = wc_multimail_process( $email->id, $params[1], $params[2], $vars, $raw, $email );

		$params[1] = $result['subject'];
		$params[2] = $result['message'];

		return $params;
	},
	10,
	2
);

/**
 * Honour the "send this email" switch for WooCommerce emails.
 */
add_filter(
	'woocommerce_mail_callback',
	function ( $callback, $email ) {
		if ( is_object( $email ) && ! empty( $email->id ) && '1' === (string) wc_multimail_get_override( $email->id )['disabled'] ) {
			return '__return_false';
		}

		return $callback;
	},
	10,
	2
);

/* ---------------------------------------------------------------------
 * WordPress core
 * ------------------------------------------------------------------ */

function wc_multimail_filter_mail_array( $id, $mail, $vars, $raw = array() ) {
	if ( ! is_array( $mail ) || ! isset( $mail['subject'], $mail['message'] ) ) {
		return $mail;
	}

	$result          = wc_multimail_process( $id, $mail['subject'], $mail['message'], $vars, $raw );
	$mail['subject'] = $result['subject'];
	$mail['message'] = $result['message'];

	return $mail;
}

add_filter(
	'retrieve_password_notification_email',
	function ( $defaults, $key, $user_login, $user_data ) {
		$user = $user_data instanceof WP_User ? $user_data : get_user_by( 'login', $user_login );
		$vars = wc_multimail_common_vars() + wc_multimail_user_vars( $user ) + array(
			'reset_url'  => network_site_url( 'wp-login.php?login=' . rawurlencode( $user_login ) . '&key=' . $key . '&action=rp', 'login' ),
			'ip_address' => isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '', // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotValidated
		);

		return wc_multimail_filter_mail_array( 'core_password_reset', $defaults, $vars );
	},
	20,
	4
);

add_filter(
	'wp_new_user_notification_email',
	function ( $mail, $user ) {
		$url = '';
		if ( is_array( $mail ) && isset( $mail['message'] ) && preg_match( '~https?://[^\s<>"]*action=rp[^\s<>"]*~', $mail['message'], $m ) ) {
			$url = $m[0];
		}

		$vars = wc_multimail_common_vars() + wc_multimail_user_vars( $user ) + array(
			'set_password_url' => $url,
			'login_url'        => wp_login_url(),
		);

		return wc_multimail_filter_mail_array( 'core_new_user', $mail, $vars );
	},
	20,
	2
);

add_filter(
	'wp_new_user_notification_email_admin',
	function ( $mail, $user ) {
		return wc_multimail_filter_mail_array( 'core_new_user_admin', $mail, wc_multimail_common_vars() + wc_multimail_user_vars( $user ) );
	},
	20,
	2
);

add_filter(
	'password_change_email',
	function ( $mail, $user ) {
		$user_obj = isset( $user['ID'] ) ? get_userdata( (int) $user['ID'] ) : null;
		$vars     = wc_multimail_common_vars() + wc_multimail_user_vars( $user_obj ) + array( 'admin_email' => get_option( 'admin_email' ) );

		return wc_multimail_filter_mail_array( 'core_password_changed', $mail, $vars );
	},
	20,
	2
);

add_filter(
	'email_change_email',
	function ( $mail, $user, $userdata ) {
		$user_obj = isset( $user['ID'] ) ? get_userdata( (int) $user['ID'] ) : null;
		$vars     = wc_multimail_common_vars() + wc_multimail_user_vars( $user_obj ) + array(
			'new_email'   => isset( $userdata['user_email'] ) ? $userdata['user_email'] : '',
			'admin_email' => get_option( 'admin_email' ),
		);

		return wc_multimail_filter_mail_array( 'core_email_changed', $mail, $vars );
	},
	20,
	3
);

add_filter(
	'wp_password_change_notification_email',
	function ( $mail, $user ) {
		return wc_multimail_filter_mail_array( 'core_password_changed_admin', $mail, wc_multimail_common_vars() + wc_multimail_user_vars( $user ) );
	},
	20,
	2
);

function wc_multimail_comment_vars( $comment_id ) {
	$comment = get_comment( $comment_id );
	$post    = $comment ? get_post( $comment->comment_post_ID ) : null;

	return wc_multimail_common_vars() + array(
		'comment_author'       => $comment ? $comment->comment_author : '',
		'comment_author_email' => $comment ? $comment->comment_author_email : '',
		'comment_content'      => $comment ? $comment->comment_content : '',
		'comment_url'          => $comment ? get_comment_link( $comment ) : '',
		'post_title'           => $post ? get_the_title( $post ) : '',
		'post_url'             => $post ? get_permalink( $post ) : '',
		'moderate_url'         => admin_url( 'edit-comments.php?comment_status=moderated' ),
	);
}

/**
 * Comment emails filter subject and message separately, so each filter
 * applies its own half of the override.
 */
function wc_multimail_comment_filters( $id, $subject_filter, $message_filter ) {
	add_filter(
		$subject_filter,
		function ( $subject, $comment_id ) use ( $id ) {
			$override = wc_multimail_get_override( $id );

			if ( '' === trim( (string) $override['subject'] ) ) {
				return $subject;
			}

			return wc_multimail_replace( $override['subject'], wc_multimail_comment_vars( $comment_id ), array(), 'text' );
		},
		20,
		2
	);

	add_filter(
		$message_filter,
		function ( $message, $comment_id ) use ( $id ) {
			// Subject was already handled above, so only the body is rendered here.
			$override            = wc_multimail_get_override( $id );
			$override['subject'] = '';
			$vars                = wc_multimail_comment_vars( $comment_id );
			$result              = wc_multimail_render( $id, '', $message, $vars, array(), null, $override );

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

			return $result['message'];
		},
		20,
		2
	);
}

wc_multimail_comment_filters( 'core_comment_notify', 'comment_notification_subject', 'comment_notification_text' );
wc_multimail_comment_filters( 'core_comment_moderation', 'comment_moderation_subject', 'comment_moderation_text' );

/* ---------------------------------------------------------------------
 * Two Factor
 * ------------------------------------------------------------------ */

function wc_multimail_two_factor_vars( $user_id, $token ) {
	$user = get_userdata( (int) $user_id );
	$ttl  = '';

	if ( class_exists( 'Two_Factor_Email' ) && is_callable( array( 'Two_Factor_Email', 'get_instance' ) ) ) {
		$provider = Two_Factor_Email::get_instance();
		if ( is_callable( array( $provider, 'user_token_ttl' ) ) ) {
			$ttl = (string) (int) ceil( $provider->user_token_ttl( $user_id ) / MINUTE_IN_SECONDS );
		}
	}

	return wc_multimail_common_vars() + wc_multimail_user_vars( $user ) + array(
		'code'        => (string) $token,
		'ttl_minutes' => $ttl,
		'ip_address'  => isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '', // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotValidated
	);
}

add_filter(
	'two_factor_token_email_subject',
	function ( $subject, $user_id ) {
		$override = wc_multimail_get_override( 'two_factor_token' );

		if ( '' === trim( (string) $override['subject'] ) ) {
			return $subject;
		}

		// The token is not known yet; subject placeholders never need it.
		return wc_multimail_replace( $override['subject'], wc_multimail_two_factor_vars( $user_id, '' ), array(), 'text' );
	},
	20,
	2
);

add_filter(
	'two_factor_token_email_message',
	function ( $message, $token, $user_id ) {
		$result = wc_multimail_process( 'two_factor_token', '', $message, wc_multimail_two_factor_vars( $user_id, $token ) );
		return $result['message'];
	},
	20,
	3
);

/**
 * Two Factor "compromised password" emails have no filters, so they are
 * recognised by their translated subject when wp_mail() runs.
 */
function wc_multimail_match_mail( $atts ) {
	if ( ! class_exists( 'Two_Factor_Core' ) || empty( $atts['subject'] ) ) {
		return null;
	}

	$subject = (string) $atts['subject'];

	if ( __( 'Your password was compromised and has been reset', 'two-factor' ) === $subject ) {
		$to   = is_array( $atts['to'] ) ? reset( $atts['to'] ) : (string) $atts['to'];
		$user = get_user_by( 'email', $to );

		return array(
			'id'   => 'two_factor_compromised_user',
			'vars' => wc_multimail_common_vars() + wc_multimail_user_vars( $user ) + array( 'reset_url' => add_query_arg( 'action', 'lostpassword', wp_login_url() ) ),
		);
	}

	$format = __( 'Compromised password for %s has been reset', 'two-factor' );
	$regex  = '/^' . str_replace( preg_quote( '%s', '/' ), '(.+)', preg_quote( $format, '/' ) ) . '$/u';

	if ( preg_match( $regex, $subject, $m ) ) {
		return array(
			'id'   => 'two_factor_compromised_admin',
			'vars' => wc_multimail_common_vars() + array( 'user_login' => html_entity_decode( $m[1], ENT_QUOTES ) ),
		);
	}

	return null;
}

/* ---------------------------------------------------------------------
 * Neat 2FA Handler
 * ------------------------------------------------------------------ */

add_filter(
	'neat_2fa_handler_email',
	function ( $mail, $context, $email, $code, $values ) {
		$id = 'checkout' === $context ? 'neat_2fa_checkout' : 'neat_2fa_registration';

		if ( ! is_array( $mail ) || ! isset( $mail['subject'], $mail['body'] ) ) {
			return $mail;
		}

		$vars   = wc_multimail_common_vars() + array(
			'email'                => (string) $email,
			'user_login'           => isset( $values['user_login'] ) ? (string) $values['user_login'] : '',
			'code'                 => (string) $code,
			'ttl_minutes'          => isset( $values['ttl_minutes'] ) ? (string) $values['ttl_minutes'] : '',
			'checkout_valid_hours' => isset( $values['checkout_valid_hours'] ) ? (string) $values['checkout_valid_hours'] : '',
		);
		$result = wc_multimail_process( $id, $mail['subject'], $mail['body'], $vars );

		$mail['subject'] = $result['subject'];
		$mail['body']    = $result['message'];

		return $mail;
	},
	10,
	5
);
