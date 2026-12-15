<?php
/**
 * Email registry: every email MultiMail knows how to manage.
 *
 * @package wc-multimail
 */

defined( 'ABSPATH' ) || exit;

function wc_multimail_get_groups() {
	return apply_filters(
		'wc_multimail_email_groups',
		array(
			'woocommerce' => __( 'WooCommerce', 'wc-multimail' ),
			'wordpress'   => __( 'WordPress', 'wc-multimail' ),
			'two_factor'  => __( 'Two Factor', 'wc-multimail' ),
			'neat_2fa'    => __( 'Neat 2FA Handler', 'wc-multimail' ),
		)
	);
}

function wc_multimail_common_placeholders() {
	return array(
		'site_name'     => __( 'Site name', 'wc-multimail' ),
		'site_url'      => __( 'Site address', 'wc-multimail' ),
		'store_address' => __( 'Store address (from the WooCommerce settings)', 'wc-multimail' ),
	);
}

/**
 * Store address from the WooCommerce settings, on one line.
 */
function wc_multimail_store_address() {
	$street = array_filter(
		array(
			trim( (string) get_option( 'woocommerce_store_address', '' ) ),
			trim( (string) get_option( 'woocommerce_store_address_2', '' ) ),
		)
	);

	$country = (string) get_option( 'woocommerce_default_country', '' );
	$state   = false !== strpos( $country, ':' ) ? substr( $country, strpos( $country, ':' ) + 1 ) : '';
	$city    = trim( (string) get_option( 'woocommerce_store_city', '' ) );
	$place   = '' !== $city && '' !== $state ? $city . '/' . $state : $city . $state;

	$parts = array_filter(
		array(
			implode( ', ', $street ),
			$place,
			trim( (string) get_option( 'woocommerce_store_postcode', '' ) ),
		)
	);

	return implode( ' - ', $parts );
}

function wc_multimail_common_vars() {
	return array(
		'site_name'     => wp_specialchars_decode( get_option( 'blogname' ), ENT_QUOTES ),
		'site_url'      => home_url( '/' ),
		'store_address' => wc_multimail_store_address(),
	);
}

function wc_multimail_common_sample() {
	$address = wc_multimail_store_address();

	return array(
		'site_name'     => wp_specialchars_decode( get_option( 'blogname' ), ENT_QUOTES ),
		'site_url'      => home_url( '/' ),
		'store_address' => '' !== $address ? $address : 'Rua Exemplo, 100 - São Paulo/SP - 01000-000',
	);
}

function wc_multimail_user_placeholders() {
	return array(
		'user_login'   => __( 'Username', 'wc-multimail' ),
		'user_email'   => __( 'User email', 'wc-multimail' ),
		'display_name' => __( 'User display name', 'wc-multimail' ),
	);
}

function wc_multimail_user_sample() {
	return array(
		'user_login'   => 'maria',
		'user_email'   => 'maria@example.com',
		'display_name' => 'Maria Silva',
	);
}

function wc_multimail_user_vars( $user ) {
	if ( ! $user instanceof WP_User ) {
		return array(
			'user_login'   => '',
			'user_email'   => '',
			'display_name' => '',
		);
	}

	return array(
		'user_login'   => $user->user_login,
		'user_email'   => $user->user_email,
		'display_name' => $user->display_name,
	);
}

/**
 * Normalise one definition.
 */
function wc_multimail_define( $args ) {
	return wp_parse_args(
		$args,
		array(
			'id'              => '',
			'group'           => 'wordpress',
			'label'           => '',
			'description'     => '',
			'audience'        => '',
			'placeholders'    => array(),
			'raw'             => array(),
			'sample'          => array(),
			'critical'        => false,
			'available'       => true,
			'starter_subject' => '',
			'starter_body'    => '',
			'starter_layout'  => '',
			'heading'         => '',
			'can_load'        => false,
		)
	);
}

function wc_multimail_sample_order_details() {
	return '<table cellspacing="0" cellpadding="6" style="width:100%;border:1px solid #e5e5e5;border-collapse:collapse;">'
		. '<tr><th align="left" style="border:1px solid #e5e5e5;">' . esc_html__( 'Product', 'wc-multimail' ) . '</th><th align="left" style="border:1px solid #e5e5e5;">' . esc_html__( 'Quantity', 'wc-multimail' ) . '</th><th align="left" style="border:1px solid #e5e5e5;">' . esc_html__( 'Price', 'wc-multimail' ) . '</th></tr>'
		. '<tr><td style="border:1px solid #e5e5e5;"><span style="display:inline-block;width:48px;height:48px;margin-right:10px;background:#eceae7;vertical-align:middle;"></span>' . esc_html__( 'Sample product', 'wc-multimail' ) . '</td><td style="border:1px solid #e5e5e5;">1</td><td style="border:1px solid #e5e5e5;">R$ 199,90</td></tr>'
		. '</table>';
}

function wc_multimail_woo_order_placeholders() {
	return wc_multimail_common_placeholders() + array(
		'order_number'       => __( 'Order number', 'wc-multimail' ),
		'order_date'         => __( 'Order date', 'wc-multimail' ),
		'order_total'        => __( 'Order total', 'wc-multimail' ),
		'order_status'       => __( 'Order status', 'wc-multimail' ),
		'order_url'          => __( 'Order page address', 'wc-multimail' ),
		'payment_method'     => __( 'Payment method', 'wc-multimail' ),
		'shipping_method'    => __( 'Shipping method', 'wc-multimail' ),
		'customer_name'      => __( 'Customer full name', 'wc-multimail' ),
		'billing_first_name' => __( 'Billing first name', 'wc-multimail' ),
		'billing_last_name'  => __( 'Billing last name', 'wc-multimail' ),
		'billing_email'      => __( 'Billing email', 'wc-multimail' ),
		'billing_phone'      => __( 'Billing phone', 'wc-multimail' ),
		'customer_note'      => __( 'Note left by the customer', 'wc-multimail' ),
		'order_details'      => __( 'Order table (includes payment instructions added by payment plugins)', 'wc-multimail' ),
		'order_meta'         => __( 'Extra order information added by plugins', 'wc-multimail' ),
		'customer_details'   => __( 'Customer and address block', 'wc-multimail' ),
		'additional_content' => __( 'Additional content set in the WooCommerce email settings', 'wc-multimail' ),
	);
}

function wc_multimail_woo_order_sample() {
	return wc_multimail_common_sample() + array(
		'order_number'       => '1234',
		'order_date'         => wp_date( get_option( 'date_format' ) ),
		'order_total'        => 'R$ 199,90',
		'order_status'       => __( 'Processing', 'wc-multimail' ),
		'order_url'          => home_url( '/my-account/orders/' ),
		'payment_method'     => 'Pix',
		'shipping_method'    => 'PAC',
		'customer_name'      => 'Maria Silva',
		'billing_first_name' => 'Maria',
		'billing_last_name'  => 'Silva',
		'billing_email'      => 'maria@example.com',
		'billing_phone'      => '(11) 91234-5678',
		'customer_note'      => '',
		'order_details'      => wc_multimail_sample_order_details(),
		'order_meta'         => '',
		'customer_details'   => '<p>Maria Silva<br>Rua Exemplo, 100<br>01000-000 São Paulo</p>',
		'additional_content' => '',
	);
}

function wc_multimail_woo_order_raw() {
	return array( 'order_details', 'order_meta', 'customer_details', 'additional_content' );
}

function wc_multimail_tracking_starter_body() {
	$font  = 'Montserrat,Arial,Helvetica,sans-serif';
	$muted = '#847666';

	return '<div style="margin:0;padding:0;background:#f6f5f3;font-family:' . $font . ';color:#201d19;">'
		. '<div style="max-width:600px;margin:0 auto;padding:32px 16px;">'
		. '<div style="background:#ffffff;border:1px solid #d9d4ce;border-top:4px solid #5a524c;">'
		. '<div style="padding:28px 28px 20px;border-bottom:1px solid #eceae7;">'
		. '<p style="margin:0 0 8px;font-size:12px;line-height:1.5;color:' . $muted . ';letter-spacing:2px;text-transform:uppercase;">{site_name}</p>'
		. '<h1 style="margin:0;font-size:24px;line-height:1.25;font-weight:600;color:#201d19;">' . __( 'Track your order', 'wc-multimail' ) . '</h1>'
		. '</div>'
		. '<div style="padding:28px;">'
		. '<p style="margin:0 0 16px;font-size:15px;line-height:1.6;color:#3b3631;">' . __( 'Hi {billing_first_name},', 'wc-multimail' ) . ' ' . __( 'Your order #{order_number} has been shipped. Use the code below to follow the delivery.', 'wc-multimail' ) . '</p>'
		. '<div style="margin:0 0 20px;padding:16px;background:#f6f5f3;border:1px solid #d9d4ce;text-align:center;">'
		. '<p style="margin:0 0 6px;font-size:12px;line-height:1.5;color:' . $muted . ';letter-spacing:2px;text-transform:uppercase;">' . __( 'Tracking code', 'wc-multimail' ) . '</p>'
		. '<p style="margin:0;font-size:20px;line-height:1.4;font-weight:600;letter-spacing:1px;color:#201d19;">{tracking_code}</p>'
		. '</div>'
		. '<p style="margin:0 0 24px;text-align:center;"><a href="{tracking_url}" style="display:inline-block;padding:14px 28px;background:#5a524c;color:#ffffff;text-decoration:none;font-size:14px;font-weight:600;letter-spacing:1px;">' . __( 'Track my order', 'wc-multimail' ) . '</a></p>'
		. '<div style="margin:0 0 20px;">{order_details}</div>{additional_content}'
		. '</div>'
		. '</div>'
		. '<p style="margin:16px 0 0;text-align:center;font-size:12px;line-height:1.5;color:' . $muted . ';">'
		. '<strong style="color:#201d19;">{site_name}</strong><br>{store_address}<br><br>'
		. __( 'Email sent automatically to {billing_email}.', 'wc-multimail' ) . '<br>' . __( 'Please do not reply to this message.', 'wc-multimail' ) . '</p>'
		. '</div>'
		. '</div>';
}

function wc_multimail_woo_definitions() {
	if ( ! function_exists( 'WC' ) || ! WC() || ! method_exists( WC(), 'mailer' ) ) {
		return array();
	}

	$emails = WC()->mailer()->get_emails();
	if ( ! is_array( $emails ) ) {
		return array();
	}

	$definitions = array();

	foreach ( $emails as $email ) {
		if ( ! is_object( $email ) || empty( $email->id ) ) {
			continue;
		}

		$id    = (string) $email->id;
		$title = method_exists( $email, 'get_title' ) ? $email->get_title() : ( isset( $email->title ) ? $email->title : $id );
		$desc  = method_exists( $email, 'get_description' ) ? $email->get_description() : ( isset( $email->description ) ? $email->description : '' );

		$customer = method_exists( $email, 'is_customer_email' ) ? $email->is_customer_email() : 0 === strpos( $id, 'customer_' );

		$def = array(
			'id'          => $id,
			'group'       => 'woocommerce',
			'label'       => $title ? $title : $id,
			'description' => wp_strip_all_tags( (string) $desc ),
			'audience'    => $customer ? 'customer' : 'admin',
			'heading'     => method_exists( $email, 'get_default_heading' ) ? (string) $email->get_default_heading() : '',
			'can_load'    => true,
		);

		if ( 'customer_new_account' === $id ) {
			$def['placeholders']    = wc_multimail_common_placeholders() + wc_multimail_user_placeholders() + array(
				'set_password_url' => __( 'Address to set the password', 'wc-multimail' ),
				'user_pass'        => __( 'Generated password (only when WooCommerce generates one)', 'wc-multimail' ),
				'my_account_url'   => __( 'My account page address', 'wc-multimail' ),
			);
			$def['sample']          = wc_multimail_common_sample() + wc_multimail_user_sample() + array(
				'set_password_url' => home_url( '/my-account/lost-password/?key=abc&id=1' ),
				'user_pass'        => '',
				'my_account_url'   => home_url( '/my-account/' ),
			);
			$def['starter_subject'] = __( 'Your account on {site_name}', 'wc-multimail' );
			$def['starter_body']    = '<p>' . __( 'Hi {user_login},', 'wc-multimail' ) . '</p>'
				. '<p>' . __( 'Thanks for creating an account on {site_name}.', 'wc-multimail' ) . '</p>'
				. '<p><a href="{set_password_url}">' . __( 'Set your new password', 'wc-multimail' ) . '</a></p>'
				. '<p><a href="{my_account_url}">' . __( 'Go to my account', 'wc-multimail' ) . '</a></p>';
		} elseif ( 'customer_reset_password' === $id ) {
			$def['placeholders']    = wc_multimail_common_placeholders() + wc_multimail_user_placeholders() + array(
				'reset_url' => __( 'Password reset address', 'wc-multimail' ),
			);
			$def['sample']          = wc_multimail_common_sample() + wc_multimail_user_sample() + array(
				'reset_url' => home_url( '/my-account/lost-password/?key=abc&id=1' ),
			);
			$def['starter_subject'] = __( 'Password reset for {site_name}', 'wc-multimail' );
			$def['starter_body']    = '<p>' . __( 'Hi {user_login},', 'wc-multimail' ) . '</p>'
				. '<p>' . __( 'Someone asked to reset the password for your account. If this was not you, ignore this email.', 'wc-multimail' ) . '</p>'
				. '<p><a href="{reset_url}">' . __( 'Choose a new password', 'wc-multimail' ) . '</a></p>';
		} else {
			$def['placeholders'] = wc_multimail_woo_order_placeholders();
			$def['sample']       = wc_multimail_woo_order_sample();
			$def['raw']          = wc_multimail_woo_order_raw();

			if ( 'customer_note' === $id ) {
				$def['placeholders']['note'] = __( 'Note added to the order', 'wc-multimail' );
				$def['sample']['note']       = __( 'Your order left our warehouse.', 'wc-multimail' );
			}

			if ( 'customer_tracking_code' === $id ) {
				$def['placeholders']['tracking_code'] = __( 'Tracking code', 'wc-multimail' );
				$def['placeholders']['tracking_url']  = __( 'Tracking page address', 'wc-multimail' );
				$def['sample']['tracking_code']       = 'IME-1234567890123';
				$def['sample']['tracking_url']        = 'https://melhorrastreio.com.br/rastreio/IME-1234567890123';
			}

			if ( 'customer_tracking_code' === $id ) {
				$def['starter_subject'] = __( 'Your order #{order_number} is on its way', 'wc-multimail' );
				$def['starter_layout'] = 'plain';
				$def['starter_body']   = wc_multimail_tracking_starter_body();
			} elseif ( $customer ) {
				$def['starter_subject'] = __( 'Update on your order #{order_number}', 'wc-multimail' );
				$def['starter_body']    = '<p>' . __( 'Hi {billing_first_name},', 'wc-multimail' ) . '</p>'
					. '<p>' . __( 'Here are the details of your order #{order_number}.', 'wc-multimail' ) . '</p>'
					. '{order_details}{order_meta}{customer_details}{additional_content}';
			} else {
				$def['starter_subject'] = __( '[{site_name}] Order #{order_number}', 'wc-multimail' );
				$def['starter_body']    = '<p>' . __( 'Order #{order_number} from {customer_name}.', 'wc-multimail' ) . '</p>'
					. '{order_details}{order_meta}{customer_details}{additional_content}';
			}
		}

		$def['enabled_in_woocommerce'] = isset( $email->enabled ) ? 'yes' === $email->enabled : true;

		$definitions[ $id ] = wc_multimail_define( $def );
	}

	return $definitions;
}

function wc_multimail_core_definitions() {
	$common = wc_multimail_common_placeholders();
	$user   = wc_multimail_user_placeholders();
	$csamp  = wc_multimail_common_sample();
	$usamp  = wc_multimail_user_sample();

	$defs   = array();

	$defs[] = array(
		'id'              => 'core_password_reset',
		'label'           => __( 'Password reset (WordPress login screen)', 'wc-multimail' ),
		'description'     => __( 'Sent when someone asks for a password reset on the WordPress login screen.', 'wc-multimail' ),
		'audience'        => 'customer',
		'critical'        => true,
		'placeholders'    => $common + $user + array(
			'reset_url'  => __( 'Password reset address', 'wc-multimail' ),
			'ip_address' => __( 'IP address that asked for the reset', 'wc-multimail' ),
		),
		'sample'          => $csamp + $usamp + array(
			'reset_url'  => home_url( '/wp-login.php?action=rp&key=abc&login=maria' ),
			'ip_address' => '203.0.113.10',
		),
		'starter_subject' => __( '[{site_name}] Password reset', 'wc-multimail' ),
		'starter_body'    => '<p>' . __( 'Hi {display_name},', 'wc-multimail' ) . '</p>'
			. '<p>' . __( 'Someone asked to reset the password for {user_login}. If this was not you, ignore this email.', 'wc-multimail' ) . '</p>'
			. '<p><a href="{reset_url}">' . __( 'Choose a new password', 'wc-multimail' ) . '</a></p>',
	);

	$defs[] = array(
		'id'              => 'core_new_user',
		'label'           => __( 'New user welcome', 'wc-multimail' ),
		'description'     => __( 'Sent to a user created from the dashboard or by a plugin that uses the WordPress notification.', 'wc-multimail' ),
		'audience'        => 'customer',
		'critical'        => true,
		'placeholders'    => $common + $user + array(
			'set_password_url' => __( 'Address to set the password', 'wc-multimail' ),
			'login_url'        => __( 'Login address', 'wc-multimail' ),
		),
		'sample'          => $csamp + $usamp + array(
			'set_password_url' => home_url( '/wp-login.php?action=rp&key=abc&login=maria' ),
			'login_url'        => home_url( '/wp-login.php' ),
		),
		'starter_subject' => __( '[{site_name}] Your account', 'wc-multimail' ),
		'starter_body'    => '<p>' . __( 'Welcome to {site_name}, {user_login}.', 'wc-multimail' ) . '</p>'
			. '<p><a href="{set_password_url}">' . __( 'Set your password', 'wc-multimail' ) . '</a></p>',
	);

	$defs[] = array(
		'id'              => 'core_new_user_admin',
		'label'           => __( 'New user notice to administrator', 'wc-multimail' ),
		'description'     => __( 'Sent to the site administrator when a new user registers.', 'wc-multimail' ),
		'audience'        => 'admin',
		'placeholders'    => $common + $user,
		'sample'          => $csamp + $usamp,
		'starter_subject' => __( '[{site_name}] New user registration', 'wc-multimail' ),
		'starter_body'    => '<p>' . __( 'New user on {site_name}: {user_login} ({user_email}).', 'wc-multimail' ) . '</p>',
	);

	$defs[] = array(
		'id'              => 'core_password_changed',
		'label'           => __( 'Password changed notice', 'wc-multimail' ),
		'description'     => __( 'Sent to a user after their password changes.', 'wc-multimail' ),
		'audience'        => 'customer',
		'placeholders'    => $common + $user + array(
			'admin_email' => __( 'Site administrator email', 'wc-multimail' ),
		),
		'sample'          => $csamp + $usamp + array( 'admin_email' => 'admin@example.com' ),
		'starter_subject' => __( '[{site_name}] Your password was changed', 'wc-multimail' ),
		'starter_body'    => '<p>' . __( 'Hi {display_name},', 'wc-multimail' ) . '</p>'
			. '<p>' . __( 'The password for {user_login} was changed. If you did not do this, contact {admin_email}.', 'wc-multimail' ) . '</p>',
	);

	$defs[] = array(
		'id'              => 'core_email_changed',
		'label'           => __( 'Email address changed notice', 'wc-multimail' ),
		'description'     => __( 'Sent to a user after their email address changes.', 'wc-multimail' ),
		'audience'        => 'customer',
		'placeholders'    => $common + $user + array(
			'new_email'   => __( 'New email address', 'wc-multimail' ),
			'admin_email' => __( 'Site administrator email', 'wc-multimail' ),
		),
		'sample'          => $csamp + $usamp + array(
			'new_email'   => 'maria.nova@example.com',
			'admin_email' => 'admin@example.com',
		),
		'starter_subject' => __( '[{site_name}] Your email address was changed', 'wc-multimail' ),
		'starter_body'    => '<p>' . __( 'Hi {display_name},', 'wc-multimail' ) . '</p>'
			. '<p>' . __( 'The email address for your account is now {new_email}. If you did not do this, contact {admin_email}.', 'wc-multimail' ) . '</p>',
	);

	$defs[] = array(
		'id'              => 'core_password_changed_admin',
		'label'           => __( 'Password changed notice to administrator', 'wc-multimail' ),
		'description'     => __( 'Sent to the site administrator when a user resets their password.', 'wc-multimail' ),
		'audience'        => 'admin',
		'placeholders'    => $common + $user,
		'sample'          => $csamp + $usamp,
		'starter_subject' => __( '[{site_name}] Password changed', 'wc-multimail' ),
		'starter_body'    => '<p>' . __( 'The password for {user_login} was changed.', 'wc-multimail' ) . '</p>',
	);

	$comment_placeholders = $common + array(
		'comment_author'       => __( 'Comment author name', 'wc-multimail' ),
		'comment_author_email' => __( 'Comment author email', 'wc-multimail' ),
		'comment_content'      => __( 'Comment text', 'wc-multimail' ),
		'comment_url'          => __( 'Comment address', 'wc-multimail' ),
		'post_title'           => __( 'Title of the commented page or product', 'wc-multimail' ),
		'post_url'             => __( 'Address of the commented page or product', 'wc-multimail' ),
		'moderate_url'         => __( 'Comment moderation screen address', 'wc-multimail' ),
	);
	$comment_sample       = $csamp + array(
		'comment_author'       => 'Maria Silva',
		'comment_author_email' => 'maria@example.com',
		'comment_content'      => __( 'Great product, fits perfectly.', 'wc-multimail' ),
		'comment_url'          => home_url( '/?p=1#comment-1' ),
		'post_title'           => __( 'Sample product', 'wc-multimail' ),
		'post_url'             => home_url( '/?p=1' ),
		'moderate_url'         => admin_url( 'edit-comments.php?comment_status=moderated' ),
	);

	$defs[] = array(
		'id'              => 'core_comment_notify',
		'label'           => __( 'New comment or review notice', 'wc-multimail' ),
		'description'     => __( 'Sent to the author of a page or product when a comment or review is published.', 'wc-multimail' ),
		'audience'        => 'admin',
		'placeholders'    => $comment_placeholders,
		'sample'          => $comment_sample,
		'starter_subject' => __( '[{site_name}] New comment on "{post_title}"', 'wc-multimail' ),
		'starter_body'    => '<p>' . __( '{comment_author} commented on "{post_title}":', 'wc-multimail' ) . '</p><blockquote>{comment_content}</blockquote><p><a href="{comment_url}">' . __( 'View the comment', 'wc-multimail' ) . '</a></p>',
	);

	$defs[] = array(
		'id'              => 'core_comment_moderation',
		'label'           => __( 'Comment or review waiting for approval', 'wc-multimail' ),
		'description'     => __( 'Sent to the administrator when a comment or review needs moderation.', 'wc-multimail' ),
		'audience'        => 'admin',
		'placeholders'    => $comment_placeholders,
		'sample'          => $comment_sample,
		'starter_subject' => __( '[{site_name}] Please moderate: "{post_title}"', 'wc-multimail' ),
		'starter_body'    => '<p>' . __( '{comment_author} left a comment on "{post_title}" that waits for approval:', 'wc-multimail' ) . '</p><blockquote>{comment_content}</blockquote><p><a href="{moderate_url}">' . __( 'Moderate comments', 'wc-multimail' ) . '</a></p>',
	);

	$out = array();
	foreach ( $defs as $def ) {
		$def['group']        = 'wordpress';
		$out[ $def['id'] ]   = wc_multimail_define( $def );
	}

	return $out;
}

function wc_multimail_two_factor_definitions() {
	$active = class_exists( 'Two_Factor_Core' );
	$common = wc_multimail_common_placeholders();
	$user   = wc_multimail_user_placeholders();
	$csamp  = wc_multimail_common_sample();
	$usamp  = wc_multimail_user_sample();

	$defs   = array();

	$defs[] = array(
		'id'              => 'two_factor_token',
		'can_load'        => true,
		'label'           => __( 'Login confirmation code', 'wc-multimail' ),
		'description'     => __( 'Code sent when a user signs in with the email provider of the Two Factor plugin.', 'wc-multimail' ),
		'audience'        => 'customer',
		'critical'        => true,
		'placeholders'    => $common + $user + array(
			'code'        => __( 'Verification code', 'wc-multimail' ),
			'ttl_minutes' => __( 'Minutes until the code expires', 'wc-multimail' ),
			'ip_address'  => __( 'IP address of the sign in', 'wc-multimail' ),
		),
		'sample'          => $csamp + $usamp + array(
			'code'        => '12345678',
			'ttl_minutes' => '15',
			'ip_address'  => '203.0.113.10',
		),
		'starter_subject' => __( '[{site_name}] Login confirmation code', 'wc-multimail' ),
		'starter_body'    => '<p>' . __( 'Enter this code to finish signing in:', 'wc-multimail' ) . '</p>'
			. '<p style="font-size:28px;font-weight:700;letter-spacing:4px;">{code}</p>'
			. '<p>' . __( 'This code expires in {ttl_minutes} minutes.', 'wc-multimail' ) . '</p>'
			. '<p>' . __( 'Sign in from IP {ip_address}. If this was not you, change your password.', 'wc-multimail' ) . '</p>',
	);

	$defs[] = array(
		'id'              => 'two_factor_compromised_user',
		'label'           => __( 'Compromised password notice to user', 'wc-multimail' ),
		'description'     => __( 'Sent to a user whose password was reset after repeated failed second factor attempts.', 'wc-multimail' ),
		'audience'        => 'customer',
		'critical'        => true,
		'placeholders'    => $common + $user + array(
			'reset_url' => __( 'Password reset page address', 'wc-multimail' ),
		),
		'sample'          => $csamp + $usamp + array( 'reset_url' => home_url( '/wp-login.php?action=lostpassword' ) ),
		'starter_subject' => __( 'Your password was compromised and has been reset', 'wc-multimail' ),
		'starter_body'    => '<p>' . __( 'Hi {display_name}, we detected many failed sign in attempts on your account.', 'wc-multimail' ) . '</p>'
			. '<p>' . __( 'Your password was reset to protect the account.', 'wc-multimail' ) . '</p>'
			. '<p><a href="{reset_url}">' . __( 'Choose a new password', 'wc-multimail' ) . '</a></p>',
	);

	$defs[] = array(
		'id'              => 'two_factor_compromised_admin',
		'label'           => __( 'Compromised password notice to administrator', 'wc-multimail' ),
		'description'     => __( 'Sent to the site administrator when a user password is reset for being compromised.', 'wc-multimail' ),
		'audience'        => 'admin',
		'placeholders'    => $common + array( 'user_login' => __( 'Username', 'wc-multimail' ) ),
		'sample'          => $csamp + array( 'user_login' => 'maria' ),
		'starter_subject' => __( 'Compromised password for {user_login} has been reset', 'wc-multimail' ),
		'starter_body'    => '<p>' . __( 'Many failed second factor attempts were detected for {user_login}. The password was reset.', 'wc-multimail' ) . '</p>',
	);

	$out = array();
	foreach ( $defs as $def ) {
		$def['group']      = 'two_factor';
		$def['available']  = $active;
		$out[ $def['id'] ] = wc_multimail_define( $def );
	}

	return $out;
}

function wc_multimail_neat_2fa_definitions() {
	$active = class_exists( 'ASW_Account_Security' );
	$ph     = wc_multimail_common_placeholders() + array(
		'email'                => __( 'Email address receiving the code', 'wc-multimail' ),
		'user_login'           => __( 'Username (empty before the account exists)', 'wc-multimail' ),
		'code'                 => __( 'Verification code', 'wc-multimail' ),
		'ttl_minutes'          => __( 'Minutes until the code expires', 'wc-multimail' ),
		'checkout_valid_hours' => __( 'Hours a checkout confirmation stays valid', 'wc-multimail' ),
	);
	$sample = wc_multimail_common_sample() + array(
		'email'                => 'maria@example.com',
		'user_login'           => 'maria',
		'code'                 => '123456',
		'ttl_minutes'          => '10',
		'checkout_valid_hours' => '24',
	);

	$out = array();

	$items = array(
		'neat_2fa_registration' => array( __( 'Registration verification code', 'wc-multimail' ), __( 'Code sent to confirm an email address when someone creates an account.', 'wc-multimail' ) ),
		'neat_2fa_checkout'     => array( __( 'Checkout verification code', 'wc-multimail' ), __( 'Code sent to confirm an email address before a checkout is placed.', 'wc-multimail' ) ),
	);

	foreach ( $items as $id => $item ) {
		$out[ $id ] = wc_multimail_define(
			array(
				'id'              => $id,
				'group'           => 'neat_2fa',
				'label'           => $item[0],
				'description'     => $item[1],
				'audience'        => 'customer',
				'critical'        => true,
				'available'       => $active,
				'can_load'        => true,
				'placeholders'    => $ph,
				'sample'          => $sample,
				'starter_subject' => __( '[{site_name}] Your verification code', 'wc-multimail' ),
				'starter_body'    => '<p>' . __( 'Your verification code is:', 'wc-multimail' ) . '</p>'
					. '<p style="font-size:28px;font-weight:700;letter-spacing:4px;">{code}</p>'
					. '<p>' . __( 'This code expires in {ttl_minutes} minutes.', 'wc-multimail' ) . '</p>'
					. '<p>' . __( 'Sent to {email}', 'wc-multimail' ) . '</p>',
			)
		);
	}

	return $out;
}

/**
 * Definitions that do not depend on WooCommerce being loaded.
 */
function wc_multimail_get_static_definitions() {
	static $cache = null;

	if ( null === $cache ) {
		$cache = wc_multimail_core_definitions() + wc_multimail_two_factor_definitions() + wc_multimail_neat_2fa_definitions();

		$extra = apply_filters( 'wc_multimail_email_definitions', array() );
		if ( is_array( $extra ) ) {
			foreach ( $extra as $id => $def ) {
				if ( is_array( $def ) ) {
					$def['id']    = isset( $def['id'] ) ? $def['id'] : $id;
					$cache[ $id ] = wc_multimail_define( $def );
				}
			}
		}
	}

	return $cache;
}

/**
 * All known email definitions, keyed by id.
 */
function wc_multimail_get_definitions() {
	static $cache = null;

	if ( null === $cache ) {
		$cache = wc_multimail_woo_definitions() + wc_multimail_get_static_definitions();
	}

	return $cache;
}

/**
 * Emails users need to sign in or recover access cannot be turned off.
 */
function wc_multimail_is_critical( $id ) {
	$definitions = wc_multimail_get_static_definitions();
	return isset( $definitions[ $id ] ) && $definitions[ $id ]['critical'];
}

function wc_multimail_get_definition( $id ) {
	$definitions = wc_multimail_get_definitions();
	return isset( $definitions[ $id ] ) ? $definitions[ $id ] : null;
}

function wc_multimail_override_defaults() {
	return array(
		'from_name'    => '',
		'from_address' => '',
		'disabled'     => '',
		'subject'      => '',
		'heading'      => '',
		'body'         => '',
		'layout'       => 'woo',
	);
}

function wc_multimail_get_override( $id ) {
	$settings = wc_multimail_get_settings();
	$has_row  = isset( $settings['emails'][ $id ] ) && is_array( $settings['emails'][ $id ] );
	$row      = $has_row ? $settings['emails'][ $id ] : array();
	$defaults = wc_multimail_override_defaults();

	// Emails listed here start switched off until their settings are saved.
	if ( ! $has_row && in_array( $id, (array) apply_filters( 'wc_multimail_default_disabled_emails', array() ), true ) ) {
		$defaults['disabled'] = '1';
	}

	return wp_parse_args( $row, $defaults );
}

function wc_multimail_override_is_active( $override ) {
	return '' !== trim( (string) $override['body'] ) || '' !== trim( (string) $override['subject'] );
}
