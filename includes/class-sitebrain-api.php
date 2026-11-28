<?php
/**
 * Calls to the SiteBrain API from the WordPress server (wp_remote_request).
 * The site token is sent only from here, in the Authorization header; it never reaches the browser.
 *
 * @package SiteBrain_AI_Chatbot
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Minimal client for https://sitebrain.io.vn/api/*.
 */
class SiteBrain_API {

	/**
	 * Base URL of the service, without a trailing slash.
	 *
	 * @return string
	 */
	public static function base() {
		return untrailingslashit( (string) apply_filters( 'sitebrain_service_url', SITEBRAIN_SERVICE_URL ) );
	}

	/**
	 * The address of this WordPress site, sent as site_url (the widget is allowed on its domain).
	 *
	 * @return string
	 */
	public static function site_url() {
		return home_url( '/' );
	}

	/**
	 * Call the API.
	 *
	 * @param string     $method HTTP method.
	 * @param string     $path   Path after /api, e.g. "/plugin/login".
	 * @param array|null $body   JSON body.
	 * @param bool       $auth   Send the site token.
	 * @return array|WP_Error Decoded JSON, or WP_Error with code = API error code and data = ['status' => HTTP status].
	 */
	public static function request( $method, $path, $body = null, $auth = true ) {
		$headers = array(
			'Accept'       => 'application/json',
			'Content-Type' => 'application/json',
		);
		if ( $auth ) {
			$token = SiteBrain_Options::token();
			if ( '' === $token ) {
				return new WP_Error( 'NOT_CONNECTED', __( 'This site is not connected to SiteBrain.', 'sitebrain-ai-chatbot' ), array( 'status' => 401 ) );
			}
			$headers['Authorization'] = 'Bearer ' . $token;
		}
		$args = array(
			'method'      => $method,
			'timeout'     => 20,
			'redirection' => 0,
			'headers'     => $headers,
			'user-agent'  => 'SiteBrain-WordPress/' . SITEBRAIN_VERSION . '; ' . home_url( '/' ),
		);
		if ( null !== $body ) {
			$args['body'] = wp_json_encode( (object) $body );
		}
		$response = wp_remote_request( self::base() . '/api' . $path, $args );
		if ( is_wp_error( $response ) ) {
			return new WP_Error(
				'NETWORK',
				/* translators: %s: error from the HTTP library */
				sprintf( __( 'Could not reach SiteBrain: %s', 'sitebrain-ai-chatbot' ), $response->get_error_message() ),
				array( 'status' => 0 )
			);
		}
		$status = (int) wp_remote_retrieve_response_code( $response );
		$data   = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( $status >= 200 && $status < 300 && is_array( $data ) ) {
			return $data;
		}
		$code = is_array( $data ) && ! empty( $data['error'] ) ? (string) $data['error'] : 'HTTP_' . $status;
		if ( 401 === $status && $auth ) {
			// The token was revoked (dashboard -> Connections / Tokens) or the account is disabled.
			SiteBrain_Options::disconnect();
			$code = 'TOKEN_REVOKED';
		}
		return new WP_Error( $code, self::message( $code, is_array( $data ) && isset( $data['message'] ) ? (string) $data['message'] : '' ), array( 'status' => $status ) );
	}

	/**
	 * A readable message for an API error code.
	 *
	 * @param string $code     API error code.
	 * @param string $fallback Message from the API.
	 * @return string
	 */
	public static function message( $code, $fallback = '' ) {
		$messages = array(
			'INVALID_CREDENTIALS' => __( 'Wrong email or password.', 'sitebrain-ai-chatbot' ),
			'EMAIL_TAKEN'         => __( 'This email already has a SiteBrain account. Use the "I already have an account" tab.', 'sitebrain-ai-chatbot' ),
			'WEAK_PASSWORD'       => __( 'The password must be at least 8 characters.', 'sitebrain-ai-chatbot' ),
			'INVALID_EMAIL'       => __( 'Please enter a valid email address.', 'sitebrain-ai-chatbot' ),
			'TERMS_NOT_ACCEPTED'  => __( 'Please accept the Terms of Service and the Privacy Policy.', 'sitebrain-ai-chatbot' ),
			'TOO_MANY_REQUESTS'   => __( 'Too many attempts. Please try again later.', 'sitebrain-ai-chatbot' ),
			'INVALID_CODE'        => __( 'The code is wrong or has expired.', 'sitebrain-ai-chatbot' ),
			'CODE_EXPIRED'        => __( 'The code has expired. Send a new code.', 'sitebrain-ai-chatbot' ),
			'VERIFY_UNAVAILABLE'  => __( 'Verification emails are not available right now. Please contact SiteBrain support.', 'sitebrain-ai-chatbot' ),
			'SITE_UNREACHABLE'    => __( 'SiteBrain could not open this address. The website must be public on the Internet.', 'sitebrain-ai-chatbot' ),
			'INVALID_URL'         => __( 'Please enter a valid public website address.', 'sitebrain-ai-chatbot' ),
			'BOT_LIMIT'           => __( 'Your plan does not allow another chatbot. Pick an existing chatbot or upgrade your plan.', 'sitebrain-ai-chatbot' ),
			'BOT_NOT_FOUND'       => __( 'Chatbot not found.', 'sitebrain-ai-chatbot' ),
			'TOKEN_REVOKED'       => __( 'The connection to SiteBrain was revoked. Please connect again.', 'sitebrain-ai-chatbot' ),
			'CRAWL_RUNNING'       => __( 'The chatbot is already learning your website.', 'sitebrain-ai-chatbot' ),
			'CRAWL_TOO_SOON'      => __( 'The chatbot learned your website recently. Please try again later.', 'sitebrain-ai-chatbot' ),
			'EMAIL_NOT_VERIFIED'  => __( 'Please verify your email before buying a plan.', 'sitebrain-ai-chatbot' ),
			'INVALID_PLAN'        => __( 'Please choose a plan.', 'sitebrain-ai-chatbot' ),
			'INVALID_PERIOD'      => __( 'Please choose how many months to buy.', 'sitebrain-ai-chatbot' ),
			'METHOD_UNAVAILABLE'  => __( 'This payment method is not available right now.', 'sitebrain-ai-chatbot' ),
			'PAYPAL_ERROR'        => __( 'PayPal is not reachable right now. Please try again.', 'sitebrain-ai-chatbot' ),
			'INVALID_RETURN_URL'  => __( 'SiteBrain did not accept the address of this wp-admin page for PayPal. Reconnect the site and try again.', 'sitebrain-ai-chatbot' ),
			'ORDER_NOT_FOUND'     => __( 'Order not found.', 'sitebrain-ai-chatbot' ),
		);
		if ( isset( $messages[ $code ] ) ) {
			return $messages[ $code ];
		}
		if ( '' !== $fallback ) {
			return sanitize_text_field( $fallback );
		}
		/* translators: %s: error code */
		return sprintf( __( 'SiteBrain error (%s). Please try again.', 'sitebrain-ai-chatbot' ), $code );
	}
}
