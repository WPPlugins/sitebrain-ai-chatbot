<?php
/**
 * wp-admin screens: Get started (sign up / sign in / connect), Chatbot (create or pick, learning progress,
 * email verification) and Widget settings. Every action checks a nonce and manage_options.
 * Nothing is sent to SiteBrain before the owner clicks a sign-up / connect button with the terms accepted.
 *
 * @package SiteBrain_AI_Chatbot
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin pages and form handlers.
 */
class SiteBrain_Admin {

	const SLUG          = 'sitebrain';
	const WIDGET_SLUG   = 'sitebrain-widget';
	const OVERVIEW_SLUG = 'sitebrain-overview';
	const CONTENT_SLUG  = 'sitebrain-content';
	const BILLING_SLUG  = 'sitebrain-billing';
	const CAP           = 'manage_options';

	/**
	 * Hook suffixes of the plugin pages (for the assets).
	 *
	 * @var string[]
	 */
	private static $hooks = array();

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_init', array( __CLASS__, 'connect_return' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( SITEBRAIN_FILE ), array( __CLASS__, 'action_links' ) );
		foreach ( array( 'signup', 'login', 'connect', 'create_bot', 'attach_bot', 'verify_send', 'verify', 'disconnect', 'save_widget' ) as $action ) {
			add_action( 'admin_post_sitebrain_' . $action, array( __CLASS__, 'handle_' . $action ) );
		}
		add_action( 'wp_ajax_sitebrain_status', array( __CLASS__, 'ajax_status' ) );
		SiteBrain_Screens::init();
		SiteBrain_Billing::init();
	}

	// ------------------------------------------------------------------ menu, assets

	/**
	 * Menu "SiteBrain" with "Chatbot" and "Widget settings".
	 */
	public static function menu() {
		self::$hooks[] = add_menu_page(
			__( 'SiteBrain AI Chatbot', 'sitebrain-ai-chatbot' ),
			__( 'SiteBrain', 'sitebrain-ai-chatbot' ),
			self::CAP,
			self::SLUG,
			array( __CLASS__, 'render_main' ),
			'dashicons-format-chat',
			81
		);
		self::$hooks[] = add_submenu_page(
			self::SLUG,
			__( 'SiteBrain AI Chatbot', 'sitebrain-ai-chatbot' ),
			SiteBrain_Options::connected() ? __( 'Chatbot', 'sitebrain-ai-chatbot' ) : __( 'Get started', 'sitebrain-ai-chatbot' ),
			self::CAP,
			self::SLUG,
			array( __CLASS__, 'render_main' )
		);
		self::$hooks[] = add_submenu_page(
			self::SLUG,
			__( 'Overview', 'sitebrain-ai-chatbot' ),
			__( 'Overview', 'sitebrain-ai-chatbot' ),
			self::CAP,
			self::OVERVIEW_SLUG,
			array( 'SiteBrain_Screens', 'render_overview' )
		);
		self::$hooks[] = add_submenu_page(
			self::SLUG,
			__( 'Content', 'sitebrain-ai-chatbot' ),
			__( 'Content', 'sitebrain-ai-chatbot' ),
			self::CAP,
			self::CONTENT_SLUG,
			array( 'SiteBrain_Screens', 'render_content' )
		);
		self::$hooks[] = add_submenu_page(
			self::SLUG,
			__( 'Widget settings', 'sitebrain-ai-chatbot' ),
			__( 'Widget settings', 'sitebrain-ai-chatbot' ),
			self::CAP,
			self::WIDGET_SLUG,
			array( __CLASS__, 'render_widget' )
		);
		self::$hooks[] = add_submenu_page(
			self::SLUG,
			__( 'Plan & billing', 'sitebrain-ai-chatbot' ),
			__( 'Plan & billing', 'sitebrain-ai-chatbot' ),
			self::CAP,
			self::BILLING_SLUG,
			array( 'SiteBrain_Billing', 'render' )
		);
	}

	/**
	 * "Settings" link on the Plugins screen.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public static function action_links( $links ) {
		array_unshift( $links, sprintf( '<a href="%s">%s</a>', esc_url( self::page_url() ), esc_html__( 'Settings', 'sitebrain-ai-chatbot' ) ) );
		return $links;
	}

	/**
	 * CSS / JS bundled with the plugin, only on its own pages.
	 *
	 * @param string $hook Current admin page.
	 */
	public static function assets( $hook ) {
		if ( ! in_array( $hook, self::$hooks, true ) ) {
			return;
		}
		wp_enqueue_style( 'sitebrain-admin', SITEBRAIN_URL . 'assets/admin.css', array(), SITEBRAIN_VERSION );
		wp_enqueue_script( 'sitebrain-admin', SITEBRAIN_URL . 'assets/admin.js', array(), SITEBRAIN_VERSION, true );
		wp_localize_script(
			'sitebrain-admin',
			'sitebrainAdmin',
			array(
				'ajaxUrl'      => admin_url( 'admin-ajax.php' ),
				'nonce'        => wp_create_nonce( 'sitebrain_status' ),
				'billingNonce' => wp_create_nonce( 'sitebrain_billing' ),
				'i18n'         => array(
					/* translators: 1: pages read, 2: pages found, 3: pages learned */
					'learning' => __( 'Learning your website: %1$d of %2$d pages read, %3$d learned…', 'sitebrain-ai-chatbot' ),
					/* translators: %d: pages learned (1) */
					'ready1'   => _n( 'Ready: the chatbot learned %d page.', 'Ready: the chatbot learned %d pages.', 1, 'sitebrain-ai-chatbot' ),
					/* translators: %d: pages learned */
					'ready'    => __( 'Ready: the chatbot learned %d pages.', 'sitebrain-ai-chatbot' ),
					'failed'   => __( 'The chatbot could not read your website.', 'sitebrain-ai-chatbot' ),
					'orderErr' => __( 'Could not create the order. Please try again.', 'sitebrain-ai-chatbot' ),
				),
			)
		);
	}

	/**
	 * URL of a plugin page.
	 *
	 * @param string $slug Page slug.
	 * @param array  $args Query args.
	 * @return string
	 */
	public static function page_url( $slug = self::SLUG, $args = array() ) {
		return add_query_arg( array_merge( array( 'page' => $slug ), $args ), admin_url( 'admin.php' ) );
	}

	// ------------------------------------------------------------------ messages after a redirect

	/**
	 * Remember a message (and the non-secret form values) for the next page view of this user.
	 *
	 * @param string $type    error | success | info.
	 * @param string $message Text.
	 * @param array  $form    Values to fill the form again (never the password).
	 */
	public static function flash( $type, $message, $form = array() ) {
		set_transient(
			'sitebrain_flash_' . get_current_user_id(),
			array(
				'type'    => $type,
				'message' => $message,
				'form'    => $form,
			),
			120
		);
	}

	/**
	 * Take the message saved by flash().
	 *
	 * @return array
	 */
	public static function take_flash() {
		$key   = 'sitebrain_flash_' . get_current_user_id();
		$flash = get_transient( $key );
		if ( false === $flash ) {
			return array();
		}
		delete_transient( $key );
		return is_array( $flash ) ? $flash : array();
	}

	/**
	 * Print a notice.
	 *
	 * @param string $type    error | success | info | warning.
	 * @param string $message Text (escaped here).
	 */
	public static function notice( $type, $message ) {
		printf( '<div class="notice notice-%1$s sitebrain-notice"><p>%2$s</p></div>', esc_attr( $type ), esc_html( $message ) );
	}

	/**
	 * Redirect to a plugin page and stop.
	 *
	 * @param string $slug Page slug.
	 * @param array  $args Query args.
	 */
	public static function back( $slug = self::SLUG, $args = array() ) {
		wp_safe_redirect( self::page_url( $slug, $args ) );
		exit;
	}

	/**
	 * Capability + nonce of a form action.
	 *
	 * @param string $action Nonce action.
	 */
	public static function guard( $action ) {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'sitebrain-ai-chatbot' ), 403 );
		}
		check_admin_referer( $action );
	}

	/**
	 * A text field of the current POST request.
	 *
	 * @param string $name Field name.
	 * @return string
	 */
	public static function post_text( $name ) {
		// Nonce checked in guard() before every call.
		return isset( $_POST[ $name ] ) ? sanitize_text_field( wp_unslash( $_POST[ $name ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
	}

	/**
	 * A key of the current URL that only picks what is shown (never saved, so no nonce).
	 *
	 * @param string $name Query arg.
	 * @return string
	 */
	public static function get_key( $name ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only, only picks a message.
		return isset( $_GET[ $name ] ) ? sanitize_key( wp_unslash( $_GET[ $name ] ) ) : '';
	}

	/**
	 * The password field: sent as typed (sanitizing would change it), never stored or printed.
	 *
	 * @param string $name Field name.
	 * @return string
	 */
	private static function post_password( $name ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- password, checked by the service.
		return isset( $_POST[ $name ] ) && is_string( $_POST[ $name ] ) ? (string) wp_unslash( $_POST[ $name ] ) : '';
	}

	/**
	 * Language of the account / chatbot: Vietnamese when wp-admin is in Vietnamese.
	 *
	 * @return string vi | en
	 */
	public static function lang() {
		return 0 === strpos( get_user_locale(), 'vi' ) ? 'vi' : 'en';
	}

	/**
	 * Address of a page on sitebrain.io.vn.
	 *
	 * @param string $key terms | privacy | dashboard | allow.
	 * @return string
	 */
	public static function service_url( $key ) {
		$vi    = 'vi' === self::lang();
		$paths = array(
			'terms'     => $vi ? '/dieu-khoan/' : '/en/terms/',
			'privacy'   => $vi ? '/chinh-sach-bao-mat/' : '/en/privacy/',
			'dashboard' => '/app/#/bots',
			'allow'     => '/bot/#allow',
		);
		return SiteBrain_API::base() . ( isset( $paths[ $key ] ) ? $paths[ $key ] : '/' );
	}

	// ------------------------------------------------------------------ actions: account

	/**
	 * Create an account (from the WordPress server), then the chatbot of this site.
	 */
	public static function handle_signup() {
		self::guard( 'sitebrain_signup' );
		$email = sanitize_email( self::post_text( 'email' ) );
		$name  = self::post_text( 'name' );
		$form  = array(
			'tab'   => 'signup',
			'email' => $email,
			'name'  => $name,
		);
		if ( '' === self::post_text( 'accept_terms' ) ) {
			self::flash( 'error', SiteBrain_API::message( 'TERMS_NOT_ACCEPTED' ), $form );
			self::back();
		}
		if ( ! is_email( $email ) ) {
			self::flash( 'error', SiteBrain_API::message( 'INVALID_EMAIL' ), $form );
			self::back();
		}
		$result = SiteBrain_API::request(
			'POST',
			'/plugin/signup',
			array(
				'email'        => $email,
				'password'     => self::post_password( 'password' ),
				'name'         => $name,
				'site_url'     => SiteBrain_API::site_url(),
				'accept_terms' => true,
				'lang'         => self::lang(),
			),
			false
		);
		if ( is_wp_error( $result ) ) {
			self::flash( 'error', $result->get_error_message(), 'EMAIL_TAKEN' === $result->get_error_code() ? array_merge( $form, array( 'tab' => 'login' ) ) : $form );
			self::back();
		}
		if ( ! self::save_connection( $result ) ) {
			self::back();
		}
		// A new account has no chatbot: create it for this site right away (one less click).
		$bot = self::create_bot( SiteBrain_API::site_url() );
		if ( is_wp_error( $bot ) ) {
			self::flash( 'warning', __( 'Your account is ready, but the chatbot could not be created:', 'sitebrain-ai-chatbot' ) . ' ' . $bot->get_error_message() );
			self::back();
		}
		self::flash(
			'success',
			/* translators: %s: email address */
			sprintf( __( 'Account created. Your chatbot is learning your website and is already on your site. We sent a 6-digit code to %s to confirm your email.', 'sitebrain-ai-chatbot' ), $email )
		);
		self::back();
	}

	/**
	 * Sign in with email + password.
	 */
	public static function handle_login() {
		self::guard( 'sitebrain_login' );
		$email = sanitize_email( self::post_text( 'email' ) );
		$form  = array(
			'tab'   => 'login',
			'email' => $email,
		);
		if ( '' === self::post_text( 'accept_terms' ) ) {
			self::flash( 'error', SiteBrain_API::message( 'TERMS_NOT_ACCEPTED' ), $form );
			self::back();
		}
		$result = SiteBrain_API::request(
			'POST',
			'/plugin/login',
			array(
				'email'    => $email,
				'password' => self::post_password( 'password' ),
				'site_url' => SiteBrain_API::site_url(),
			),
			false
		);
		if ( is_wp_error( $result ) ) {
			self::flash( 'error', $result->get_error_message(), $form );
			self::back();
		}
		if ( self::save_connection( $result ) ) {
			self::flash( 'success', __( 'Connected. Now pick the chatbot of this site or create one.', 'sitebrain-ai-chatbot' ) );
		}
		self::back();
	}

	/**
	 * Accounts without a password (Google): go to sitebrain.io.vn/app/#/connect, which sends a one-time code back.
	 */
	public static function handle_connect() {
		self::guard( 'sitebrain_connect' );
		if ( '' === self::post_text( 'accept_terms' ) ) {
			self::flash( 'error', SiteBrain_API::message( 'TERMS_NOT_ACCEPTED' ), array( 'tab' => 'login' ) );
			self::back();
		}
		$state = wp_generate_password( 32, false, false );
		set_transient( 'sitebrain_state_' . get_current_user_id(), wp_hash( $state ), 30 * MINUTE_IN_SECONDS );
		$query = http_build_query(
			array(
				'site'   => SiteBrain_API::site_url(),
				'return' => self::page_url( self::SLUG, array( 'sitebrain_connect' => '1' ) ),
				'state'  => $state,
			),
			'',
			'&',
			PHP_QUERY_RFC3986
		);
		// phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- the SiteBrain service, chosen by the owner.
		wp_redirect( SiteBrain_API::base() . '/app/#/connect?' . $query );
		exit;
	}

	/**
	 * Back from the connect page: ?page=sitebrain&sitebrain_connect=1&code=...&state=... (or error=access_denied).
	 * The state (random, saved for this user) plays the role of the nonce.
	 */
	public static function connect_return() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- checked with the state below.
		if ( ! isset( $_GET['page'], $_GET['sitebrain_connect'] ) || self::SLUG !== $_GET['page'] ) {
			return;
		}
		if ( ! current_user_can( self::CAP ) ) {
			return;
		}
		$state = isset( $_GET['state'] ) ? sanitize_text_field( wp_unslash( $_GET['state'] ) ) : '';
		$code  = isset( $_GET['code'] ) ? sanitize_text_field( wp_unslash( $_GET['code'] ) ) : '';
		$error = isset( $_GET['error'] ) ? sanitize_key( wp_unslash( $_GET['error'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		$key   = 'sitebrain_state_' . get_current_user_id();
		$saved = get_transient( $key );
		if ( '' === $state || ! is_string( $saved ) || ! hash_equals( $saved, wp_hash( $state ) ) ) {
			// Not a request started by this user: nothing is saved (no flash message either), the page only shows a notice.
			self::back(
				self::SLUG,
				array(
					'tab'              => 'login',
					'sitebrain_notice' => 'link_expired',
				)
			);
		}
		delete_transient( $key );
		if ( '' !== $error || '' === $code ) {
			self::flash( 'info', __( 'The connection was cancelled.', 'sitebrain-ai-chatbot' ), array( 'tab' => 'login' ) );
			self::back();
		}
		$result = SiteBrain_API::request( 'POST', '/plugin/exchange', array( 'code' => $code ), false );
		if ( is_wp_error( $result ) ) {
			self::flash( 'error', $result->get_error_message(), array( 'tab' => 'login' ) );
			self::back();
		}
		if ( self::save_connection( $result ) ) {
			self::flash( 'success', __( 'Connected. Now pick the chatbot of this site or create one.', 'sitebrain-ai-chatbot' ) );
		}
		self::back();
	}

	/**
	 * Keep the token + account of a sign-up / sign-in / exchange response.
	 *
	 * @param array $result API response.
	 * @return bool
	 */
	private static function save_connection( $result ) {
		$token = isset( $result['token'] ) ? (string) $result['token'] : '';
		if ( ! preg_match( '/^sbk_[A-Za-z0-9_-]{20,}$/', $token ) ) {
			self::flash( 'error', __( 'Unexpected answer from SiteBrain. Please try again.', 'sitebrain-ai-chatbot' ) );
			return false;
		}
		SiteBrain_Options::connect( $token, isset( $result['account'] ) ? $result['account'] : array() );
		return true;
	}

	/**
	 * Forget the connection on this site.
	 */
	public static function handle_disconnect() {
		self::guard( 'sitebrain_disconnect' );
		SiteBrain_Options::disconnect();
		self::flash( 'info', __( 'This site is disconnected from SiteBrain and the widget is no longer shown.', 'sitebrain-ai-chatbot' ) );
		self::back();
	}

	// ------------------------------------------------------------------ actions: chatbot

	/**
	 * Create the chatbot of this site (the service starts learning the website).
	 *
	 * @param string $url Website address.
	 * @return array|WP_Error Chatbot.
	 */
	private static function create_bot( $url ) {
		$result = SiteBrain_API::request(
			'POST',
			'/bots',
			array(
				'url'  => $url,
				'lang' => self::lang(),
			)
		);
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		if ( empty( $result['bot']['id'] ) ) {
			return new WP_Error( 'UNEXPECTED', __( 'Unexpected answer from SiteBrain. Please try again.', 'sitebrain-ai-chatbot' ) );
		}
		SiteBrain_Options::set_bot( $result['bot'] );
		return $result['bot'];
	}

	/**
	 * "Create chatbot" form.
	 */
	public static function handle_create_bot() {
		self::guard( 'sitebrain_create_bot' );
		$url = esc_url_raw( self::post_text( 'url' ), array( 'http', 'https' ) );
		if ( '' === $url ) {
			$url = SiteBrain_API::site_url();
		}
		$bot = self::create_bot( $url );
		if ( is_wp_error( $bot ) ) {
			self::flash( 'error', $bot->get_error_message(), array( 'url' => $url ) );
		} else {
			self::flash( 'success', __( 'Chatbot created. It is learning your website and is already on your site.', 'sitebrain-ai-chatbot' ) );
		}
		self::back();
	}

	/**
	 * "Use this chatbot": an existing chatbot of the account (no duplicate); the service allows this site's domain.
	 */
	public static function handle_attach_bot() {
		self::guard( 'sitebrain_attach_bot' );
		$id     = preg_replace( '/[^A-Za-z0-9]/', '', self::post_text( 'bot_id' ) );
		$result = '' === $id
			? new WP_Error( 'BOT_NOT_FOUND', SiteBrain_API::message( 'BOT_NOT_FOUND' ) )
			: SiteBrain_API::request( 'POST', '/plugin/attach', array( 'bot_id' => $id ) );
		if ( is_wp_error( $result ) ) {
			self::flash( 'error', $result->get_error_message() );
		} elseif ( ! empty( $result['bot']['id'] ) ) {
			SiteBrain_Options::set_bot( $result['bot'] );
			self::flash( 'success', __( 'Done. The chatbot is now on your site.', 'sitebrain-ai-chatbot' ) );
		}
		self::back();
	}

	// ------------------------------------------------------------------ actions: email verification

	/**
	 * Send (again) the 6-digit code.
	 */
	public static function handle_verify_send() {
		self::guard( 'sitebrain_verify_send' );
		$result  = SiteBrain_API::request( 'POST', '/plugin/verify/send', array() );
		$account = SiteBrain_Options::account();
		if ( is_wp_error( $result ) ) {
			self::flash( 'error', $result->get_error_message() );
		} elseif ( ! empty( $result['verified'] ) ) {
			$account['email_verified'] = true;
			update_option( SiteBrain_Options::ACCOUNT, $account, false );
			self::flash( 'success', __( 'Your email is already verified.', 'sitebrain-ai-chatbot' ) );
		} else {
			/* translators: %s: email address */
			self::flash( 'success', sprintf( __( 'We sent a new 6-digit code to %s. It is valid for 15 minutes.', 'sitebrain-ai-chatbot' ), isset( $account['email'] ) ? $account['email'] : '' ) );
		}
		self::back( self::back_slug() );
	}

	/**
	 * Check the 6-digit code.
	 */
	public static function handle_verify() {
		self::guard( 'sitebrain_verify' );
		$code   = preg_replace( '/\D/', '', self::post_text( 'code' ) );
		$result = SiteBrain_API::request( 'POST', '/plugin/verify', array( 'code' => $code ) );
		if ( is_wp_error( $result ) ) {
			self::flash( 'error', $result->get_error_message() );
		} else {
			if ( isset( $result['account'] ) ) {
				SiteBrain_Options::set_account( $result['account'] );
			}
			self::flash( 'success', __( 'Your email is verified.', 'sitebrain-ai-chatbot' ) );
		}
		self::back( self::back_slug() );
	}

	// ------------------------------------------------------------------ actions: widget

	/**
	 * Save the widget settings.
	 */
	public static function handle_save_widget() {
		self::guard( 'sitebrain_save_widget' );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- checked in guard(), sanitized by sanitize_widget().
		$input = isset( $_POST['sitebrain_widget'] ) && is_array( $_POST['sitebrain_widget'] ) ? wp_unslash( $_POST['sitebrain_widget'] ) : array();
		update_option( SiteBrain_Options::WIDGET, SiteBrain_Options::sanitize_widget( $input ), true );
		self::flash( 'success', __( 'Settings saved.', 'sitebrain-ai-chatbot' ) );
		self::back( self::WIDGET_SLUG );
	}

	// ------------------------------------------------------------------ AJAX: learning progress

	/**
	 * Learning progress of the chatbot (polled by admin.js while the chatbot learns). No secret in the answer.
	 */
	public static function ajax_status() {
		check_ajax_referer( 'sitebrain_status' );
		if ( ! current_user_can( self::CAP ) ) {
			wp_send_json_error( null, 403 );
		}
		$bot = self::fetch_bot();
		if ( is_wp_error( $bot ) ) {
			wp_send_json_error( array( 'message' => $bot->get_error_message() ) );
		}
		wp_send_json_success( self::progress( $bot ) );
	}

	/**
	 * The chatbot of this site from the API (forgotten locally when it was deleted).
	 *
	 * @return array|WP_Error
	 */
	public static function fetch_bot() {
		$id = SiteBrain_Options::bot_id();
		if ( '' === $id ) {
			return new WP_Error( 'BOT_NOT_FOUND', SiteBrain_API::message( 'BOT_NOT_FOUND' ) );
		}
		$result = SiteBrain_API::request( 'GET', '/bots/' . rawurlencode( $id ) );
		if ( is_wp_error( $result ) ) {
			$data = $result->get_error_data();
			if ( is_array( $data ) && in_array( (int) $data['status'], array( 403, 404 ), true ) ) {
				delete_option( SiteBrain_Options::BOT );
			}
			return $result;
		}
		if ( empty( $result['bot']['id'] ) ) {
			return new WP_Error( 'UNEXPECTED', __( 'Unexpected answer from SiteBrain. Please try again.', 'sitebrain-ai-chatbot' ) );
		}
		SiteBrain_Options::set_bot( $result['bot'] );
		return $result['bot'];
	}

	/**
	 * Progress numbers of a chatbot.
	 *
	 * @param array $bot Chatbot from the API.
	 * @return array
	 */
	public static function progress( $bot ) {
		$job     = isset( $bot['job'] ) && is_array( $bot['job'] ) ? $bot['job'] : array();
		$running = ( isset( $job['status'] ) && 'running' === $job['status'] ) || ( isset( $bot['status'] ) && in_array( $bot['status'], array( 'new', 'crawling' ), true ) );
		return array(
			'running' => $running,
			'status'  => isset( $bot['status'] ) ? sanitize_key( $bot['status'] ) : '',
			'pages'   => isset( $bot['page_count'] ) ? absint( $bot['page_count'] ) : 0,
			'done'    => isset( $job['done'] ) ? absint( $job['done'] ) : 0,
			'queued'  => isset( $job['queued'] ) ? absint( $job['queued'] ) : 0,
			'error'   => ! empty( $job['error'] ) ? sanitize_text_field( (string) $job['error'] ) : '',
		);
	}

	// ------------------------------------------------------------------ screens

	/**
	 * Main page: Get started when not connected, else the chatbot of the site.
	 */
	public static function render_main() {
		if ( ! current_user_can( self::CAP ) ) {
			return;
		}
		$flash = self::take_flash();
		echo '<div class="wrap sitebrain">';
		echo '<h1>' . esc_html__( 'SiteBrain AI Chatbot', 'sitebrain-ai-chatbot' ) . '</h1>';
		if ( $flash ) {
			self::notice( $flash['type'], $flash['message'] );
		} elseif ( 'link_expired' === self::get_key( 'sitebrain_notice' ) ) {
			self::notice( 'error', __( 'The connection link has expired. Click "Connect with sitebrain.io.vn" again.', 'sitebrain-ai-chatbot' ) );
		}
		$form = isset( $flash['form'] ) && is_array( $flash['form'] ) ? $flash['form'] : array();
		if ( ! SiteBrain_Options::connected() ) {
			self::render_start( $form );
		} elseif ( '' === SiteBrain_Options::bot_id() ) {
			self::render_pick_bot( $form );
		} else {
			self::render_bot();
		}
		echo '</div>';
	}

	/**
	 * Hidden fields of a form posted to admin-post.php.
	 *
	 * @param string $action Action (also the nonce action).
	 */
	public static function form_fields( $action ) {
		printf( '<input type="hidden" name="action" value="%s">', esc_attr( $action ) );
		wp_nonce_field( $action );
	}

	/**
	 * "I accept the Terms of Service and the Privacy Policy" checkbox.
	 *
	 * @param string $id Element ID.
	 */
	public static function terms_checkbox( $id ) {
		printf(
			'<p class="sitebrain-terms"><label><input type="checkbox" name="accept_terms" value="1" id="%1$s" required> %2$s</label></p>',
			esc_attr( $id ),
			wp_kses(
				sprintf(
					/* translators: 1: Terms of Service URL, 2: Privacy Policy URL */
					__( 'I accept the <a href="%1$s" target="_blank" rel="noopener">Terms of Service</a> and the <a href="%2$s" target="_blank" rel="noopener">Privacy Policy</a> of SiteBrain.', 'sitebrain-ai-chatbot' ),
					esc_url( self::service_url( 'terms' ) ),
					esc_url( self::service_url( 'privacy' ) )
				),
				array(
					'a' => array(
						'href'   => array(),
						'target' => array(),
						'rel'    => array(),
					),
				)
			)
		);
	}

	/**
	 * Get started: "Create a new account" / "I already have an account".
	 *
	 * @param array $form Values to fill again after an error.
	 */
	private static function render_start( $form ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only picks the visible tab.
		$tab   = isset( $form['tab'] ) ? $form['tab'] : ( isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'signup' );
		$tab   = 'login' === $tab ? 'login' : 'signup';
		$email = isset( $form['email'] ) ? $form['email'] : get_option( 'admin_email' );
		$name  = isset( $form['name'] ) ? $form['name'] : get_bloginfo( 'name' );
		$post  = admin_url( 'admin-post.php' );
		?>
		<div class="sitebrain-card sitebrain-start">
			<p class="sitebrain-lead"><?php esc_html_e( 'An AI chatbot that learns the content of your website and answers your visitors 24/7. Free plan: 100 questions a month, no credit card.', 'sitebrain-ai-chatbot' ); ?></p>
			<nav class="nav-tab-wrapper sitebrain-tabs" role="tablist">
				<a href="<?php echo esc_url( self::page_url( self::SLUG, array( 'tab' => 'signup' ) ) ); ?>" class="nav-tab<?php echo 'signup' === $tab ? ' nav-tab-active' : ''; ?>" data-tab="signup" role="tab" aria-selected="<?php echo 'signup' === $tab ? 'true' : 'false'; ?>"><?php esc_html_e( 'Create a new account', 'sitebrain-ai-chatbot' ); ?></a>
				<a href="<?php echo esc_url( self::page_url( self::SLUG, array( 'tab' => 'login' ) ) ); ?>" class="nav-tab<?php echo 'login' === $tab ? ' nav-tab-active' : ''; ?>" data-tab="login" role="tab" aria-selected="<?php echo 'login' === $tab ? 'true' : 'false'; ?>"><?php esc_html_e( 'I already have an account', 'sitebrain-ai-chatbot' ); ?></a>
			</nav>

			<div class="sitebrain-panel" data-panel="signup" role="tabpanel"<?php echo 'signup' === $tab ? '' : ' hidden'; ?>>
				<form method="post" action="<?php echo esc_url( $post ); ?>" class="sitebrain-form">
					<?php self::form_fields( 'sitebrain_signup' ); ?>
					<p><label for="sitebrain-su-email"><?php esc_html_e( 'Email', 'sitebrain-ai-chatbot' ); ?></label>
						<input type="email" class="regular-text" id="sitebrain-su-email" name="email" value="<?php echo esc_attr( $email ); ?>" required autocomplete="email"></p>
					<p><label for="sitebrain-su-password"><?php esc_html_e( 'Password (at least 8 characters)', 'sitebrain-ai-chatbot' ); ?></label>
						<input type="password" class="regular-text" id="sitebrain-su-password" name="password" minlength="8" required autocomplete="new-password"></p>
					<p><label for="sitebrain-su-name"><?php esc_html_e( 'Name', 'sitebrain-ai-chatbot' ); ?></label>
						<input type="text" class="regular-text" id="sitebrain-su-name" name="name" value="<?php echo esc_attr( $name ); ?>" maxlength="100"></p>
					<?php self::terms_checkbox( 'sitebrain-su-terms' ); ?>
					<p class="description"><?php esc_html_e( 'The chatbot is created for this website and starts learning its public pages right away.', 'sitebrain-ai-chatbot' ); ?></p>
					<?php submit_button( __( 'Create account and chatbot', 'sitebrain-ai-chatbot' ), 'primary large', 'submit', false ); ?>
				</form>
			</div>

			<div class="sitebrain-panel" data-panel="login" role="tabpanel"<?php echo 'login' === $tab ? '' : ' hidden'; ?>>
				<form method="post" action="<?php echo esc_url( $post ); ?>" class="sitebrain-form">
					<?php self::form_fields( 'sitebrain_login' ); ?>
					<p><label for="sitebrain-li-email"><?php esc_html_e( 'Email', 'sitebrain-ai-chatbot' ); ?></label>
						<input type="email" class="regular-text" id="sitebrain-li-email" name="email" value="<?php echo esc_attr( $email ); ?>" required autocomplete="email"></p>
					<p><label for="sitebrain-li-password"><?php esc_html_e( 'Password', 'sitebrain-ai-chatbot' ); ?></label>
						<input type="password" class="regular-text" id="sitebrain-li-password" name="password" required autocomplete="current-password"></p>
					<?php self::terms_checkbox( 'sitebrain-li-terms' ); ?>
					<?php submit_button( __( 'Sign in and connect', 'sitebrain-ai-chatbot' ), 'primary large', 'submit', false ); ?>
				</form>
				<div class="sitebrain-or"><span><?php esc_html_e( 'Signed up with Google?', 'sitebrain-ai-chatbot' ); ?></span></div>
				<form method="post" action="<?php echo esc_url( $post ); ?>" class="sitebrain-form">
					<?php self::form_fields( 'sitebrain_connect' ); ?>
					<p class="description"><?php esc_html_e( 'You will sign in on sitebrain.io.vn, click "Allow", then come back here.', 'sitebrain-ai-chatbot' ); ?></p>
					<?php self::terms_checkbox( 'sitebrain-cn-terms' ); ?>
					<?php submit_button( __( 'Connect with sitebrain.io.vn', 'sitebrain-ai-chatbot' ), 'secondary large', 'submit', false ); ?>
				</form>
			</div>
			<p class="sitebrain-privacy description"><?php esc_html_e( 'Nothing is sent to SiteBrain until you click one of the buttons above. The plugin then sends your email, name and the address of this website to sitebrain.io.vn.', 'sitebrain-ai-chatbot' ); ?></p>
		</div>
		<?php
	}

	/**
	 * Connected, no chatbot yet: pick an existing chatbot of the account or create one.
	 *
	 * @param array $form Values to fill again after an error.
	 */
	private static function render_pick_bot( $form ) {
		$result = SiteBrain_API::request( 'GET', '/bots' );
		if ( ! SiteBrain_Options::connected() ) { // The token was revoked.
			self::notice( 'error', SiteBrain_API::message( 'TOKEN_REVOKED' ) );
			self::render_start( array() );
			return;
		}
		$bots = ! is_wp_error( $result ) && isset( $result['bots'] ) && is_array( $result['bots'] ) ? $result['bots'] : array();
		if ( is_wp_error( $result ) ) {
			self::notice( 'error', $result->get_error_message() );
		}
		$host = strtolower( preg_replace( '/^www\./i', '', (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) );
		$pick = '';
		foreach ( $bots as $bot ) {
			if ( isset( $bot['host'] ) && strtolower( preg_replace( '/^www\./i', '', (string) $bot['host'] ) ) === $host ) {
				$pick = (string) $bot['id'];
				break;
			}
		}
		if ( '' === $pick && $bots ) {
			$pick = (string) $bots[0]['id'];
		}
		$post = admin_url( 'admin-post.php' );
		self::render_account();
		?>
		<?php if ( $bots ) : ?>
			<div class="sitebrain-card">
				<h2><?php esc_html_e( 'Use an existing chatbot', 'sitebrain-ai-chatbot' ); ?></h2>
				<p class="description"><?php esc_html_e( 'Your account already has chatbots. Pick the one for this website (no new chatbot is created; this domain is allowed to use it).', 'sitebrain-ai-chatbot' ); ?></p>
				<form method="post" action="<?php echo esc_url( $post ); ?>">
					<?php self::form_fields( 'sitebrain_attach_bot' ); ?>
					<fieldset class="sitebrain-bots">
						<?php foreach ( $bots as $bot ) : ?>
							<?php
							$id    = isset( $bot['id'] ) ? (string) $bot['id'] : '';
							$count = isset( $bot['page_count'] ) ? (int) $bot['page_count'] : 0;
							if ( '' === $id ) {
								continue;
							}
							?>
							<label class="sitebrain-bot-option">
								<input type="radio" name="bot_id" value="<?php echo esc_attr( $id ); ?>"<?php checked( $pick, $id ); ?>>
								<strong><?php echo esc_html( isset( $bot['name'] ) ? $bot['name'] : $id ); ?></strong>
								<span class="description"><?php echo esc_html( isset( $bot['site_url'] ) ? $bot['site_url'] : '' ); ?> ·
								<?php
								/* translators: %s: number of pages */
								echo esc_html( sprintf( _n( '%s page learned', '%s pages learned', $count, 'sitebrain-ai-chatbot' ), number_format_i18n( $count ) ) );
								?>
								</span>
							</label>
						<?php endforeach; ?>
					</fieldset>
					<?php submit_button( __( 'Use this chatbot', 'sitebrain-ai-chatbot' ), 'primary', 'submit', false ); ?>
				</form>
			</div>
		<?php endif; ?>
		<div class="sitebrain-card">
			<h2><?php echo $bots ? esc_html__( 'Or create a new chatbot', 'sitebrain-ai-chatbot' ) : esc_html__( 'Create the chatbot of this website', 'sitebrain-ai-chatbot' ); ?></h2>
			<form method="post" action="<?php echo esc_url( $post ); ?>">
				<?php self::form_fields( 'sitebrain_create_bot' ); ?>
				<p><label for="sitebrain-url"><?php esc_html_e( 'Website address to learn', 'sitebrain-ai-chatbot' ); ?></label><br>
					<input type="url" class="regular-text code" id="sitebrain-url" name="url" value="<?php echo esc_attr( isset( $form['url'] ) ? $form['url'] : SiteBrain_API::site_url() ); ?>" required></p>
				<p class="description"><?php esc_html_e( 'SiteBrain reads the public pages of this address (sitemap, links) and the chatbot answers from them. The free plan learns up to 30 pages.', 'sitebrain-ai-chatbot' ); ?></p>
				<?php submit_button( __( 'Create chatbot', 'sitebrain-ai-chatbot' ), $bots ? 'secondary' : 'primary', 'submit', false ); ?>
			</form>
		</div>
		<?php
		self::render_verify();
	}

	/**
	 * Connected with a chatbot: learning progress, widget state, email verification.
	 */
	private static function render_bot() {
		$bot = self::fetch_bot();
		if ( ! SiteBrain_Options::connected() ) {
			self::notice( 'error', SiteBrain_API::message( 'TOKEN_REVOKED' ) );
			self::render_start( array() );
			return;
		}
		if ( '' === SiteBrain_Options::bot_id() ) { // Deleted on sitebrain.io.vn.
			self::notice( 'warning', __( 'The chatbot of this site no longer exists. Pick or create another one.', 'sitebrain-ai-chatbot' ) );
			self::render_pick_bot( array() );
			return;
		}
		$local  = SiteBrain_Options::bot();
		$widget = SiteBrain_Options::widget();
		self::render_account();
		?>
		<div class="sitebrain-card">
			<h2><?php echo esc_html( $local['name'] ); ?></h2>
			<?php if ( is_wp_error( $bot ) ) : ?>
				<p class="sitebrain-error"><?php echo esc_html( $bot->get_error_message() ); ?></p>
			<?php else : ?>
				<p class="description"><?php echo esc_html( $local['site_url'] ); ?></p>
				<?php self::render_progress( $bot ); ?>
			<?php endif; ?>
			<p>
				<?php if ( $widget['enabled'] ) : ?>
					<span class="sitebrain-badge sitebrain-on"><?php esc_html_e( 'Widget is on', 'sitebrain-ai-chatbot' ); ?></span>
					<a href="<?php echo esc_url( home_url( '/' ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Open your homepage', 'sitebrain-ai-chatbot' ); ?></a>
				<?php else : ?>
					<span class="sitebrain-badge sitebrain-off"><?php esc_html_e( 'Widget is off', 'sitebrain-ai-chatbot' ); ?></span>
				<?php endif; ?>
				· <a href="<?php echo esc_url( self::page_url( self::WIDGET_SLUG ) ); ?>"><?php esc_html_e( 'Widget settings', 'sitebrain-ai-chatbot' ); ?></a>
				· <a href="<?php echo esc_url( SiteBrain_API::base() . '/app/#/bots/' . rawurlencode( $local['id'] ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Full dashboard on sitebrain.io.vn', 'sitebrain-ai-chatbot' ); ?></a>
			</p>
		</div>
		<?php
		self::render_verify();
	}

	/**
	 * Learning progress of a chatbot (admin.js polls it while data-running="1").
	 *
	 * @param array $bot Chatbot from the API.
	 */
	public static function render_progress( $bot ) {
		$p = self::progress( $bot );
		?>
		<div class="sitebrain-progress" data-running="<?php echo $p['running'] ? '1' : '0'; ?>">
			<progress max="<?php echo esc_attr( max( 1, $p['queued'] ) ); ?>" value="<?php echo esc_attr( $p['running'] ? $p['done'] : max( 1, $p['queued'] ) ); ?>"></progress>
			<p class="sitebrain-progress-text">
				<?php
				if ( $p['running'] ) {
					/* translators: 1: pages read, 2: pages found, 3: pages learned */
					echo esc_html( sprintf( __( 'Learning your website: %1$d of %2$d pages read, %3$d learned…', 'sitebrain-ai-chatbot' ), $p['done'], $p['queued'], $p['pages'] ) );
				} elseif ( $p['pages'] > 0 ) {
					/* translators: %d: pages learned */
					echo esc_html( sprintf( _n( 'Ready: the chatbot learned %d page.', 'Ready: the chatbot learned %d pages.', $p['pages'], 'sitebrain-ai-chatbot' ), $p['pages'] ) );
				} else {
					esc_html_e( 'The chatbot could not read your website.', 'sitebrain-ai-chatbot' );
				}
				?>
			</p>
			<p class="sitebrain-progress-error"<?php echo ( ! $p['running'] && 0 === $p['pages'] ) ? '' : ' hidden'; ?>>
				<span class="sitebrain-error"><?php echo esc_html( $p['error'] ); ?></span>
				<a href="<?php echo esc_url( self::service_url( 'allow' ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'How to allow SiteBrainBot', 'sitebrain-ai-chatbot' ); ?></a>
			</p>
		</div>
		<?php
	}

	/**
	 * "Connected as ..." line with the Disconnect button.
	 */
	public static function render_account() {
		$account = SiteBrain_Options::account();
		?>
		<div class="sitebrain-account">
			<span>
			<?php
			/* translators: 1: email, 2: plan */
			echo esc_html( sprintf( __( 'Connected as %1$s · plan: %2$s', 'sitebrain-ai-chatbot' ), isset( $account['email'] ) ? $account['email'] : '', SiteBrain_Options::plan_label( isset( $account['plan'] ) ? $account['plan'] : '' ) ) );
			?>
			</span>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="sitebrain-inline" data-confirm="<?php esc_attr_e( 'Disconnect this site from SiteBrain? The widget will be removed from your site.', 'sitebrain-ai-chatbot' ); ?>">
				<?php self::form_fields( 'sitebrain_disconnect' ); ?>
				<button type="submit" class="button-link sitebrain-link-danger"><?php esc_html_e( 'Disconnect', 'sitebrain-ai-chatbot' ); ?></button>
			</form>
		</div>
		<?php
	}

	/**
	 * Plugin page to go back to after a form (hidden field "back"), limited to the plugin pages.
	 *
	 * @return string Page slug.
	 */
	private static function back_slug() {
		$slug = self::post_text( 'back' );
		return in_array( $slug, array( self::WIDGET_SLUG, self::OVERVIEW_SLUG, self::CONTENT_SLUG, self::BILLING_SLUG ), true ) ? $slug : self::SLUG;
	}

	/**
	 * Email verification box (only while the email is not verified).
	 *
	 * @param string $back Plugin page to show after verifying.
	 */
	public static function render_verify( $back = self::SLUG ) {
		$account = SiteBrain_Options::account();
		if ( ! empty( $account['email_verified'] ) ) {
			return;
		}
		$post = admin_url( 'admin-post.php' );
		?>
		<div class="sitebrain-card sitebrain-verify">
			<h2><?php esc_html_e( 'Verify your email', 'sitebrain-ai-chatbot' ); ?></h2>
			<p class="description">
			<?php
			/* translators: %s: email address */
			echo esc_html( sprintf( __( 'Enter the 6-digit code sent to %s. The free plan works without it; it is needed before buying a plan.', 'sitebrain-ai-chatbot' ), isset( $account['email'] ) ? $account['email'] : '' ) );
			?>
			</p>
			<form method="post" action="<?php echo esc_url( $post ); ?>" class="sitebrain-inline">
				<?php self::form_fields( 'sitebrain_verify' ); ?>
				<input type="hidden" name="back" value="<?php echo esc_attr( $back ); ?>">
				<label class="screen-reader-text" for="sitebrain-code"><?php esc_html_e( 'Verification code', 'sitebrain-ai-chatbot' ); ?></label>
				<input type="text" id="sitebrain-code" name="code" inputmode="numeric" pattern="[0-9 ]{6,7}" maxlength="7" placeholder="123456" autocomplete="one-time-code" required>
				<?php submit_button( __( 'Verify', 'sitebrain-ai-chatbot' ), 'primary', 'submit', false ); ?>
			</form>
			<form method="post" action="<?php echo esc_url( $post ); ?>" class="sitebrain-inline">
				<?php self::form_fields( 'sitebrain_verify_send' ); ?>
				<input type="hidden" name="back" value="<?php echo esc_attr( $back ); ?>">
				<button type="submit" class="button-link"><?php esc_html_e( 'Send a new code', 'sitebrain-ai-chatbot' ); ?></button>
			</form>
		</div>
		<?php
	}

	/**
	 * Widget settings.
	 */
	public static function render_widget() {
		if ( ! current_user_can( self::CAP ) ) {
			return;
		}
		$flash = self::take_flash();
		$s     = SiteBrain_Options::widget();
		$bot   = SiteBrain_Options::bot();
		?>
		<div class="wrap sitebrain">
			<h1><?php esc_html_e( 'Widget settings', 'sitebrain-ai-chatbot' ); ?></h1>
			<?php
			if ( $flash ) {
				self::notice( $flash['type'], $flash['message'] );
			}
			if ( ! $bot ) {
				echo '<div class="sitebrain-card"><p>' . esc_html__( 'Connect the site and pick its chatbot first.', 'sitebrain-ai-chatbot' ) . '</p><p><a class="button button-primary" href="' . esc_url( self::page_url() ) . '">' . esc_html__( 'Get started', 'sitebrain-ai-chatbot' ) . '</a></p></div></div>';
				return;
			}
			?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="sitebrain-card">
				<?php self::form_fields( 'sitebrain_save_widget' ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Chat widget', 'sitebrain-ai-chatbot' ); ?></th>
						<td><label><input type="checkbox" name="sitebrain_widget[enabled]" value="1"<?php checked( $s['enabled'] ); ?>> <?php esc_html_e( 'Show the chat button on the website', 'sitebrain-ai-chatbot' ); ?></label>
							<p class="description">
							<?php
							/* translators: %s: chatbot name */
							echo esc_html( sprintf( __( 'Chatbot: %s', 'sitebrain-ai-chatbot' ), $bot['name'] ) );
							?>
							</p></td>
					</tr>
					<tr>
						<th scope="row"><label for="sitebrain-color"><?php esc_html_e( 'Color', 'sitebrain-ai-chatbot' ); ?></label></th>
						<td>
							<input type="color" id="sitebrain-color" name="sitebrain_widget[color]" value="<?php echo esc_attr( $s['color'] ? $s['color'] : '#4f46e5' ); ?>"<?php disabled( '' === $s['color'] ); ?>>
							<label><input type="checkbox" id="sitebrain-color-default" data-toggle="#sitebrain-color"<?php checked( '' === $s['color'] ); ?>> <?php esc_html_e( 'Use the color set on sitebrain.io.vn', 'sitebrain-ai-chatbot' ); ?></label>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Position', 'sitebrain-ai-chatbot' ); ?></th>
						<td><fieldset>
							<label><input type="radio" name="sitebrain_widget[position]" value="right"<?php checked( 'left' !== $s['position'] ); ?>> <?php esc_html_e( 'Bottom right', 'sitebrain-ai-chatbot' ); ?></label><br>
							<label><input type="radio" name="sitebrain_widget[position]" value="left"<?php checked( 'left' === $s['position'] ); ?>> <?php esc_html_e( 'Bottom left', 'sitebrain-ai-chatbot' ); ?></label>
						</fieldset></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Open automatically', 'sitebrain-ai-chatbot' ); ?></th>
						<td><label><input type="checkbox" name="sitebrain_widget[open]" value="1"<?php checked( $s['open'] ); ?>> <?php esc_html_e( 'Open the chat window when the page loads (large screens)', 'sitebrain-ai-chatbot' ); ?></label></td>
					</tr>
					<tr>
						<th scope="row"><label for="sitebrain-exclude"><?php esc_html_e( 'Do not show on', 'sitebrain-ai-chatbot' ); ?></label></th>
						<td><textarea id="sitebrain-exclude" name="sitebrain_widget[exclude]" rows="5" class="large-text code" placeholder="/cart&#10;/checkout&#10;/my-account/*"><?php echo esc_textarea( implode( "\n", $s['exclude'] ) ); ?></textarea>
							<p class="description"><?php esc_html_e( 'One page per line: a path (/cart) or a full address of this site. End with * for every page under it (/shop/*).', 'sitebrain-ai-chatbot' ); ?></p></td>
					</tr>
				</table>
				<?php submit_button( __( 'Save settings', 'sitebrain-ai-chatbot' ) ); ?>
				<p class="description"><?php esc_html_e( 'Using a page cache (WP Rocket, LiteSpeed Cache, W3 Total Cache…)? Clear it after saving so that visitors get the new settings.', 'sitebrain-ai-chatbot' ); ?></p>
			</form>
		</div>
		<?php
	}
}
