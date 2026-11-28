<?php
/**
 * Re-learning the website when its content changes.
 *
 * Publishing / updating / unpublishing a public post or page does not call SiteBrain right away: it schedules one
 * WP-Cron event a few minutes later (more changes in between are grouped into that one request), and never earlier
 * than the plan allows (the service accepts one re-crawl a day on the free plan, one an hour on paid plans).
 * The limit itself is enforced by SiteBrain; when it answers "too soon" the request is moved to later.
 *
 * Loaded on every request: posts are also published from the block editor (REST API) and by WP-Cron.
 *
 * @package SiteBrain_AI_Chatbot
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Automatic and manual re-learning.
 */
class SiteBrain_Content {

	const HOOK = 'sitebrain_recrawl';

	/**
	 * Seconds between the last change and the request (changes in between are grouped).
	 */
	const GROUP_DELAY = 300;

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'transition_post_status', array( __CLASS__, 'on_post_status' ), 10, 3 );
		add_action( self::HOOK, array( __CLASS__, 'run' ) );
	}

	/**
	 * State of the automatic re-learning.
	 *
	 * @return array{auto: bool, pending_since: int, last_sent: int, last_result: string, last_message: string}
	 */
	public static function state() {
		$saved = get_option( SiteBrain_Options::LEARN, array() );
		return array_merge(
			array(
				'auto'          => true,
				'pending_since' => 0,  // first change not sent yet (Unix time), 0 = nothing waiting
				'last_sent'     => 0,  // last re-crawl started by the plugin (automatic or "Re-learn now")
				'last_result'   => '', // sent | waiting | error
				'last_message'  => '',
			),
			is_array( $saved ) ? $saved : array()
		);
	}

	/**
	 * Update the state.
	 *
	 * @param array $changes Fields to change.
	 */
	public static function save_state( $changes ) {
		update_option( SiteBrain_Options::LEARN, array_merge( self::state(), $changes ), false );
	}

	/**
	 * Minimum seconds between two re-crawls of the current plan (same rule as the service).
	 *
	 * @return int
	 */
	public static function min_gap() {
		$account = SiteBrain_Options::account();
		$plan    = isset( $account['plan'] ) ? $account['plan'] : 'free';
		if ( 'admin' === $plan ) {
			return 0;
		}
		return 'free' === $plan || '' === $plan ? DAY_IN_SECONDS : HOUR_IN_SECONDS;
	}

	/**
	 * A post changed status: published, updated while published, or unpublished.
	 *
	 * @param string  $new_status New status.
	 * @param string  $old_status Old status.
	 * @param WP_Post $post       Post.
	 */
	public static function on_post_status( $new_status, $old_status, $post ) {
		if ( 'publish' !== $new_status && 'publish' !== $old_status ) {
			return; // Drafts, scheduled, private...: not on the public website.
		}
		if ( ! $post instanceof WP_Post || wp_is_post_revision( $post ) || wp_is_post_autosave( $post ) ) {
			return;
		}
		if ( ! is_post_type_viewable( $post->post_type ) || 'attachment' === $post->post_type ) {
			return;
		}
		if ( ! SiteBrain_Options::connected() || '' === SiteBrain_Options::bot_id() || ! self::state()['auto'] ) {
			return;
		}
		self::schedule();
	}

	/**
	 * Ask for a re-crawl in a few minutes (one event for all the changes until then).
	 */
	public static function schedule() {
		$state = self::state();
		if ( ! $state['pending_since'] ) {
			self::save_state(
				array(
					'pending_since' => time(),
					'last_result'   => 'waiting',
					'last_message'  => '',
				)
			);
		}
		if ( wp_next_scheduled( self::HOOK ) ) {
			return; // Grouped with the request already planned.
		}
		$at = max( time() + self::GROUP_DELAY, (int) $state['last_sent'] + self::min_gap() );
		wp_schedule_single_event( $at, self::HOOK );
	}

	/**
	 * WP-Cron: send the planned re-crawl.
	 */
	public static function run() {
		$state = self::state();
		if ( ! $state['pending_since'] || ! $state['auto'] || '' === SiteBrain_Options::bot_id() ) {
			return;
		}
		$result = self::recrawl();
		if ( ! is_wp_error( $result ) ) {
			return;
		}
		$code = $result->get_error_code();
		if ( 'CRAWL_RUNNING' === $code || 'NETWORK' === $code || 0 === strpos( $code, 'HTTP_5' ) ) {
			// A crawl that started before the change may have missed it: try again after it.
			wp_schedule_single_event( time() + 30 * MINUTE_IN_SECONDS, self::HOOK );
		} elseif ( 'CRAWL_TOO_SOON' === $code ) {
			wp_schedule_single_event( time() + max( HOUR_IN_SECONDS, self::min_gap() ), self::HOOK );
		}
	}

	/**
	 * Ask SiteBrain to re-learn the website now ("Re-learn now" and WP-Cron) and remember the outcome.
	 *
	 * @return array|WP_Error The chatbot (with its new crawl), or the API error.
	 */
	public static function recrawl() {
		$id = SiteBrain_Options::bot_id();
		if ( '' === $id ) {
			return new WP_Error( 'BOT_NOT_FOUND', SiteBrain_API::message( 'BOT_NOT_FOUND' ) );
		}
		$result = SiteBrain_API::request( 'POST', '/bots/' . rawurlencode( $id ) . '/recrawl', array() );
		if ( is_wp_error( $result ) ) {
			$code = $result->get_error_code();
			$wait = in_array( $code, array( 'CRAWL_RUNNING', 'CRAWL_TOO_SOON', 'NETWORK' ), true ) || 0 === strpos( $code, 'HTTP_5' );
			self::save_state(
				array(
					'last_result'  => $wait && self::state()['pending_since'] ? 'waiting' : 'error',
					'last_message' => $result->get_error_message(),
				)
			);
			if ( ! $wait ) {
				self::save_state( array( 'pending_since' => 0 ) );
			}
			return $result;
		}
		// This crawl reads every change made until now: nothing is waiting any more.
		wp_clear_scheduled_hook( self::HOOK );
		self::save_state(
			array(
				'pending_since' => 0,
				'last_sent'     => time(),
				'last_result'   => 'sent',
				'last_message'  => '',
			)
		);
		return isset( $result['bot'] ) && is_array( $result['bot'] ) ? $result['bot'] : array();
	}
}
