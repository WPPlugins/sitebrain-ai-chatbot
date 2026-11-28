<?php
/**
 * Stored settings (wp_options, all named sitebrain_*).
 *
 * - sitebrain_token   the site token (sbk_...), never printed in HTML / JS, not autoloaded
 * - sitebrain_account public account data from the service (email, plan, verified...)
 * - sitebrain_bot     the chatbot of this site (id, name, site_url)
 * - sitebrain_widget  widget settings (enabled, color, position, open, exclude)
 * - sitebrain_learn   automatic re-learning (on/off, last request, result)
 * - sitebrain_order   ID of the last order made in wp-admin (shown again while it waits for payment)
 *
 * @package SiteBrain_AI_Chatbot
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Read / write the plugin options.
 */
class SiteBrain_Options {

	const TOKEN   = 'sitebrain_token';
	const ACCOUNT = 'sitebrain_account';
	const BOT     = 'sitebrain_bot';
	const WIDGET  = 'sitebrain_widget';
	const LEARN   = 'sitebrain_learn';
	const ORDER   = 'sitebrain_order';

	/**
	 * The site token, or '' when the site is not connected.
	 *
	 * @return string
	 */
	public static function token() {
		$token = get_option( self::TOKEN, '' );
		return is_string( $token ) ? $token : '';
	}

	/**
	 * Whether the site is connected to a SiteBrain account.
	 *
	 * @return bool
	 */
	public static function connected() {
		return '' !== self::token();
	}

	/**
	 * Save the token and account returned by sign-up / sign-in / exchange.
	 *
	 * @param string $token   Site token.
	 * @param array  $account Public account data.
	 */
	public static function connect( $token, $account ) {
		update_option( self::TOKEN, $token, false );
		self::set_account( $account );
		// A new connection (maybe another account): forget the chatbot of the previous one.
		delete_option( self::BOT );
		delete_option( self::ORDER );
	}

	/**
	 * Forget the connection (the widget settings stay so that reconnecting keeps them).
	 */
	public static function disconnect() {
		delete_option( self::TOKEN );
		delete_option( self::ACCOUNT );
		delete_option( self::BOT );
		delete_option( self::ORDER );
		wp_clear_scheduled_hook( 'sitebrain_recrawl' );
	}

	/**
	 * Public account data (no secrets).
	 *
	 * @return array
	 */
	public static function account() {
		$account = get_option( self::ACCOUNT, array() );
		return is_array( $account ) ? $account : array();
	}

	/**
	 * Keep the fields of the account the plugin shows.
	 *
	 * @param mixed $account Account from the API.
	 */
	public static function set_account( $account ) {
		if ( ! is_array( $account ) ) {
			return;
		}
		$usage  = isset( $account['usage'] ) && is_array( $account['usage'] ) ? $account['usage'] : array();
		$limits = isset( $account['limits'] ) && is_array( $account['limits'] ) ? $account['limits'] : array();
		$keep   = array(
			'email'           => isset( $account['email'] ) ? sanitize_email( $account['email'] ) : '',
			'name'            => isset( $account['name'] ) ? sanitize_text_field( (string) $account['name'] ) : '',
			'plan'            => isset( $account['plan'] ) ? sanitize_key( $account['plan'] ) : 'free',
			// Milliseconds (JavaScript time) like every date of the API; 0 = no end (free / admin).
			'plan_expires_at' => isset( $account['plan_expires_at'] ) ? (int) $account['plan_expires_at'] : 0,
			'email_verified'  => ! empty( $account['email_verified'] ),
			'signup_source'   => isset( $account['signup_source'] ) ? sanitize_key( (string) $account['signup_source'] ) : '',
			'questions'       => isset( $usage['questions'] ) ? absint( $usage['questions'] ) : 0,
			'questions_limit' => isset( $limits['questions'] ) ? absint( $limits['questions'] ) : 0,
		);
		update_option( self::ACCOUNT, $keep, false );
	}

	/**
	 * The account must confirm its email before buying (accounts created by the plugin, spec #161 G1).
	 *
	 * @return bool
	 */
	public static function needs_verification() {
		$account = self::account();
		return empty( $account['email_verified'] ) && 'wordpress' === ( isset( $account['signup_source'] ) ? $account['signup_source'] : '' );
	}

	/**
	 * Display name of a plan ID ("Starter", "Pro" are product names, not translated; the free plan is).
	 *
	 * @param string $plan Plan ID from the API.
	 * @return string
	 */
	public static function plan_label( $plan ) {
		$plan = sanitize_key( (string) $plan );
		return '' === $plan || 'free' === $plan ? __( 'Free', 'sitebrain-ai-chatbot' ) : ucfirst( $plan );
	}

	/**
	 * The chatbot of this site, or an empty array.
	 *
	 * @return array
	 */
	public static function bot() {
		$bot = get_option( self::BOT, array() );
		return is_array( $bot ) && ! empty( $bot['id'] ) ? $bot : array();
	}

	/**
	 * The public chatbot ID ('' when none).
	 *
	 * @return string
	 */
	public static function bot_id() {
		$bot = self::bot();
		return $bot ? $bot['id'] : '';
	}

	/**
	 * Remember the chatbot of this site.
	 *
	 * @param array $bot Chatbot from the API.
	 */
	public static function set_bot( $bot ) {
		if ( ! is_array( $bot ) || empty( $bot['id'] ) ) {
			return;
		}
		$id = preg_replace( '/[^A-Za-z0-9]/', '', (string) $bot['id'] );
		if ( '' === $id ) {
			return;
		}
		update_option(
			self::BOT,
			array(
				'id'       => $id,
				'name'     => isset( $bot['name'] ) ? sanitize_text_field( (string) $bot['name'] ) : '',
				'site_url' => isset( $bot['site_url'] ) ? esc_url_raw( (string) $bot['site_url'] ) : '',
			),
			true
		);
	}

	/**
	 * Default widget settings.
	 *
	 * @return array
	 */
	public static function widget_defaults() {
		return array(
			'enabled'  => true,
			'color'    => '',
			'position' => 'right',
			'open'     => false,
			'exclude'  => array(), // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- widget setting (paths), not a query.
		);
	}

	/**
	 * Widget settings merged with the defaults.
	 *
	 * @return array
	 */
	public static function widget() {
		$saved = get_option( self::WIDGET, array() );
		return array_merge( self::widget_defaults(), is_array( $saved ) ? $saved : array() );
	}

	/**
	 * Clean widget settings from the settings form.
	 *
	 * @param array $input Raw (unslashed) form values.
	 * @return array
	 */
	public static function sanitize_widget( $input ) {
		$color = isset( $input['color'] ) ? sanitize_hex_color( trim( (string) $input['color'] ) ) : '';
		$lines = isset( $input['exclude'] ) ? preg_split( '/[\r\n]+/', (string) $input['exclude'] ) : array();
		$paths = array();
		foreach ( $lines as $line ) {
			$path = self::exclude_path( $line );
			if ( '' !== $path && ! in_array( $path, $paths, true ) ) {
				$paths[] = $path;
			}
			if ( count( $paths ) >= 100 ) {
				break;
			}
		}
		return array(
			'enabled'  => ! empty( $input['enabled'] ),
			'color'    => $color ? $color : '',
			'position' => isset( $input['position'] ) && 'left' === $input['position'] ? 'left' : 'right',
			'open'     => ! empty( $input['open'] ),
			'exclude'  => $paths, // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- widget setting (paths), not a query.
		);
	}

	/**
	 * One "do not show on" line: a full URL of the site or a path; "*" at the end matches the prefix.
	 *
	 * @param string $line Line typed by the owner.
	 * @return string Path starting with "/" or ''.
	 */
	public static function exclude_path( $line ) {
		// Decoded first: sanitize_text_field() drops %XX octets.
		// Compared with the decoded request path, so "/giỏ-hàng" and "/gi%E1%BB%8F-h%C3%A0ng" are the same page.
		$line = trim( sanitize_text_field( rawurldecode( (string) $line ) ) );
		if ( '' === $line ) {
			return '';
		}
		if ( preg_match( '#^https?://#i', $line ) ) {
			$path = wp_parse_url( $line, PHP_URL_PATH );
			$line = is_string( $path ) && '' !== $path ? $path : '/';
		}
		if ( '/' !== substr( $line, 0, 1 ) ) {
			$line = '/' . $line;
		}
		$line = preg_replace( '/[?#].*$/', '', $line );
		$line = preg_replace( '#[\s"\'<>\\\\]#u', '', (string) $line );
		return strtolower( (string) $line );
	}
}
