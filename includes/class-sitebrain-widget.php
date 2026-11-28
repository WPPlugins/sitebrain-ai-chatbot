<?php
/**
 * Adds the SiteBrain chat widget (widget.js from the service) to the public pages.
 *
 * @package SiteBrain_AI_Chatbot
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Front-end widget.
 */
class SiteBrain_Widget {

	const HANDLE = 'sitebrain-widget';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_filter( 'script_loader_tag', array( __CLASS__, 'script_tag' ), 10, 2 );
	}

	/**
	 * Whether the widget goes on the current page.
	 *
	 * @return bool
	 */
	public static function should_show() {
		$settings = SiteBrain_Options::widget();
		if ( empty( $settings['enabled'] ) || '' === SiteBrain_Options::bot_id() ) {
			return false;
		}
		if ( is_admin() || is_feed() || is_embed() || ( function_exists( 'is_customize_preview' ) && is_customize_preview() ) ) {
			return false;
		}
		// esc_url_raw() keeps %XX octets (sanitize_text_field() would drop them); the path is only compared, never printed.
		$uri  = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '/';
		$path = wp_parse_url( $uri, PHP_URL_PATH );
		return ! self::excluded( is_string( $path ) ? $path : '/', $settings['exclude'] );
	}

	/**
	 * Whether a request path matches one of the "do not show on" paths.
	 * "/cart" matches /cart and /cart/; "/shop/*" matches every page under /shop/.
	 *
	 * @param string $path     Request path.
	 * @param array  $patterns Saved paths.
	 * @return bool
	 */
	public static function excluded( $path, $patterns ) {
		$path = strtolower( rawurldecode( $path ) );
		$bare = '/' === $path ? '/' : untrailingslashit( $path );
		foreach ( (array) $patterns as $pattern ) {
			$pattern = (string) $pattern;
			if ( '' === $pattern ) {
				continue;
			}
			if ( '*' === substr( $pattern, -1 ) ) {
				if ( 0 === strpos( $path, substr( $pattern, 0, -1 ) ) ) {
					return true;
				}
				continue;
			}
			$want = '/' === $pattern ? '/' : untrailingslashit( $pattern );
			if ( $bare === $want ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Enqueue widget.js (async, in the footer).
	 */
	public static function enqueue() {
		if ( ! self::should_show() ) {
			return;
		}
		// The widget is the SiteBrain service itself, so it is loaded from sitebrain.io.vn (always the latest version).
		wp_enqueue_script(
			self::HANDLE,
			SiteBrain_API::base() . '/widget.js',
			array(),
			null, // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- the service serves the current widget.
			array(
				'in_footer' => true,
				'strategy'  => 'async',
			)
		);
	}

	/**
	 * Attributes of the widget script: data-bot and the settings, plus the attributes that ask
	 * WP Rocket, LiteSpeed Cache, Autoptimize and Cloudflare Rocket Loader to leave the script alone
	 * (combined or delayed, widget.js cannot find its own <script> tag).
	 *
	 * @return array name => value ('' for a bare attribute)
	 */
	public static function attributes() {
		$settings = SiteBrain_Options::widget();
		$attrs    = array( 'data-bot' => SiteBrain_Options::bot_id() );
		if ( ! empty( $settings['color'] ) ) {
			$attrs['data-color'] = $settings['color'];
		}
		$attrs['data-position'] = 'left' === $settings['position'] ? 'left' : 'right';
		if ( ! empty( $settings['open'] ) ) {
			$attrs['data-open'] = '1';
		}
		$attrs['data-no-optimize'] = '1';     // LiteSpeed Cache.
		$attrs['data-no-defer']    = '1';     // LiteSpeed Cache.
		$attrs['data-no-minify']   = '1';     // LiteSpeed Cache / WP Rocket.
		$attrs['data-cfasync']     = 'false'; // Cloudflare Rocket Loader.
		$attrs['nowprocket']       = '';      // WP Rocket (delay JavaScript execution).
		$attrs['data-noptimize']   = '1';     // Autoptimize.
		return $attrs;
	}

	/**
	 * Add the attributes to the <script> tag WordPress prints for the widget.
	 *
	 * @param string $tag    HTML of the tag.
	 * @param string $handle Script handle.
	 * @return string
	 */
	public static function script_tag( $tag, $handle ) {
		if ( self::HANDLE !== $handle ) {
			return $tag;
		}
		$html = '';
		foreach ( self::attributes() as $name => $value ) {
			$html .= '' === $value ? ' ' . $name : sprintf( ' %s="%s"', $name, esc_attr( $value ) );
		}
		return preg_replace( '/<script\b/', '<script' . $html, $tag, 1 );
	}
}
