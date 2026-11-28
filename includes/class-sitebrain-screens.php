<?php
/**
 * wp-admin screens Overview (questions today / this month, last questions) and Content (pages learned,
 * "Re-learn now", automatic re-learning). Every action checks a nonce and manage_options.
 *
 * @package SiteBrain_AI_Chatbot
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Overview and Content screens.
 */
class SiteBrain_Screens {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_post_sitebrain_recrawl', array( __CLASS__, 'handle_recrawl' ) );
		add_action( 'admin_post_sitebrain_save_learn', array( __CLASS__, 'handle_save_learn' ) );
	}

	// ------------------------------------------------------------------ helpers

	/**
	 * Date + time in the site's format and time zone.
	 *
	 * @param int $ms Milliseconds since 1970 (API dates) or 0.
	 * @return string
	 */
	public static function datetime( $ms ) {
		if ( ! $ms ) {
			return '';
		}
		return wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) floor( $ms / 1000 ) );
	}

	/**
	 * Page header + flash message; false (with a "connect first" card) when the site has no chatbot yet.
	 *
	 * @param string $title Page title.
	 * @return bool Whether the screen can be shown.
	 */
	private static function open( $title ) {
		$flash = SiteBrain_Admin::take_flash();
		echo '<div class="wrap sitebrain">';
		echo '<h1>' . esc_html( $title ) . '</h1>';
		if ( $flash ) {
			SiteBrain_Admin::notice( $flash['type'], $flash['message'] );
		}
		if ( ! SiteBrain_Options::bot() ) {
			self::connect_first();
			return false;
		}
		return true;
	}

	/**
	 * "Connect the site and pick its chatbot first" card (closes the wrap).
	 */
	public static function connect_first() {
		echo '<div class="sitebrain-card"><p>' . esc_html__( 'Connect the site and pick its chatbot first.', 'sitebrain-ai-chatbot' ) . '</p><p><a class="button button-primary" href="' . esc_url( SiteBrain_Admin::page_url() ) . '">' . esc_html__( 'Get started', 'sitebrain-ai-chatbot' ) . '</a></p></div></div>';
	}

	/**
	 * Refresh the account (plan, usage) from the API; the saved copy is used when the API cannot be reached.
	 *
	 * @return array Account.
	 */
	public static function refresh_account() {
		$me = SiteBrain_API::request( 'GET', '/me' );
		if ( ! is_wp_error( $me ) && isset( $me['account'] ) && is_array( $me['account'] ) ) {
			SiteBrain_Options::set_account( $me['account'] );
		}
		return SiteBrain_Options::account();
	}

	/**
	 * Upgrade reminder, shown only inside the plugin pages when the month's questions are almost used up.
	 *
	 * @param array $account Account.
	 */
	public static function render_upgrade_hint( $account ) {
		$limit = isset( $account['questions_limit'] ) ? (int) $account['questions_limit'] : 0;
		$used  = isset( $account['questions'] ) ? (int) $account['questions'] : 0;
		if ( $limit <= 0 || $used < 0.8 * $limit || ( isset( $account['plan'] ) && 'admin' === $account['plan'] ) ) {
			return;
		}
		$text = $used >= $limit
			/* translators: %d: questions per month of the plan */
			? sprintf( __( 'Your chatbot used all %d questions of this month and no longer answers until next month.', 'sitebrain-ai-chatbot' ), $limit )
			/* translators: 1: questions used, 2: questions per month of the plan */
			: sprintf( __( 'Your chatbot used %1$d of %2$d questions this month.', 'sitebrain-ai-chatbot' ), $used, $limit );
		printf(
			'<div class="sitebrain-card sitebrain-hint"><p>%1$s <a href="%2$s">%3$s</a></p></div>',
			esc_html( $text ),
			esc_url( SiteBrain_Admin::page_url( SiteBrain_Admin::BILLING_SLUG ) ),
			esc_html__( 'See the plans', 'sitebrain-ai-chatbot' )
		);
	}

	// ------------------------------------------------------------------ Overview

	/**
	 * Questions today / this month, the 10 last questions, link to the full dashboard.
	 */
	public static function render_overview() {
		if ( ! current_user_can( SiteBrain_Admin::CAP ) ) {
			return;
		}
		if ( ! self::open( __( 'Overview', 'sitebrain-ai-chatbot' ) ) ) {
			return;
		}
		$bot     = SiteBrain_Options::bot();
		$path    = '/bots/' . rawurlencode( $bot['id'] );
		$account = self::refresh_account();
		$stats   = SiteBrain_API::request( 'GET', $path . '/stats' );
		$logs    = SiteBrain_API::request( 'GET', $path . '/logs' );
		if ( ! SiteBrain_Options::connected() ) { // The token was revoked.
			SiteBrain_Admin::notice( 'error', SiteBrain_API::message( 'TOKEN_REVOKED' ) );
			self::connect_first();
			return;
		}
		// The service counts days in UTC.
		$today = 0;
		if ( ! is_wp_error( $stats ) && isset( $stats['days'] ) && is_array( $stats['days'] ) ) {
			foreach ( $stats['days'] as $day ) {
				if ( isset( $day['day'] ) && gmdate( 'Y-m-d' ) === $day['day'] ) {
					$today = isset( $day['questions'] ) ? absint( $day['questions'] ) : 0;
				}
			}
		}
		$items = ! is_wp_error( $logs ) && isset( $logs['logs'] ) && is_array( $logs['logs'] ) ? array_slice( $logs['logs'], 0, 10 ) : array();
		$limit = isset( $account['questions_limit'] ) ? (int) $account['questions_limit'] : 0;
		self::render_upgrade_hint( $account );
		?>
		<div class="sitebrain-card">
			<h2><?php echo esc_html( $bot['name'] ); ?></h2>
			<div class="sitebrain-stats">
				<div class="sitebrain-stat">
					<span class="sitebrain-stat-value"><?php echo esc_html( is_wp_error( $stats ) ? '–' : number_format_i18n( $today ) ); ?></span>
					<span class="sitebrain-stat-label"><?php esc_html_e( 'Questions today', 'sitebrain-ai-chatbot' ); ?></span>
				</div>
				<div class="sitebrain-stat">
					<span class="sitebrain-stat-value"><?php echo esc_html( number_format_i18n( isset( $account['questions'] ) ? $account['questions'] : 0 ) ); ?><?php echo $limit > 0 && $limit < 1000000000 ? ' <small>/ ' . esc_html( number_format_i18n( $limit ) ) . '</small>' : ''; ?></span>
					<span class="sitebrain-stat-label"><?php esc_html_e( 'Questions this month (whole account)', 'sitebrain-ai-chatbot' ); ?></span>
				</div>
				<div class="sitebrain-stat">
					<span class="sitebrain-stat-value"><?php echo esc_html( SiteBrain_Options::plan_label( isset( $account['plan'] ) ? $account['plan'] : '' ) ); ?></span>
					<span class="sitebrain-stat-label"><a href="<?php echo esc_url( SiteBrain_Admin::page_url( SiteBrain_Admin::BILLING_SLUG ) ); ?>"><?php esc_html_e( 'Plan & billing', 'sitebrain-ai-chatbot' ); ?></a></span>
				</div>
			</div>
			<?php if ( is_wp_error( $stats ) ) : ?>
				<p class="sitebrain-error"><?php echo esc_html( $stats->get_error_message() ); ?></p>
			<?php endif; ?>
		</div>
		<div class="sitebrain-card">
			<h2><?php esc_html_e( 'Last questions', 'sitebrain-ai-chatbot' ); ?></h2>
			<?php if ( is_wp_error( $logs ) ) : ?>
				<p class="sitebrain-error"><?php echo esc_html( $logs->get_error_message() ); ?></p>
			<?php elseif ( ! $items ) : ?>
				<p class="description"><?php esc_html_e( 'No questions yet. Open your website and ask the chatbot something.', 'sitebrain-ai-chatbot' ); ?></p>
			<?php else : ?>
				<ol class="sitebrain-logs">
					<?php foreach ( $items as $log ) : ?>
						<li>
							<strong class="sitebrain-q"><?php echo esc_html( isset( $log['question'] ) ? (string) $log['question'] : '' ); ?></strong>
							<span class="sitebrain-a"><?php echo esc_html( wp_trim_words( isset( $log['answer'] ) ? wp_strip_all_tags( (string) $log['answer'] ) : '', 40, '…' ) ); ?></span>
							<span class="description">
								<?php echo esc_html( self::datetime( isset( $log['created_at'] ) ? (int) $log['created_at'] : 0 ) ); ?>
								<?php if ( ! empty( $log['page_url'] ) ) : ?>
									· <a href="<?php echo esc_url( (string) $log['page_url'] ); ?>" target="_blank" rel="noopener"><?php echo esc_html( wp_parse_url( (string) $log['page_url'], PHP_URL_PATH ) ? wp_parse_url( (string) $log['page_url'], PHP_URL_PATH ) : '/' ); ?></a>
								<?php endif; ?>
							</span>
						</li>
					<?php endforeach; ?>
				</ol>
			<?php endif; ?>
			<p><a class="button" href="<?php echo esc_url( SiteBrain_API::base() . '/app/#/bots/' . rawurlencode( $bot['id'] ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Open the full dashboard on sitebrain.io.vn', 'sitebrain-ai-chatbot' ); ?></a></p>
			<p class="description"><?php esc_html_e( 'Conversation history, analytics, answer tuning and manual knowledge are on the full dashboard.', 'sitebrain-ai-chatbot' ); ?></p>
		</div>
		</div>
		<?php
	}

	// ------------------------------------------------------------------ Content

	/**
	 * Pages learned, "Re-learn now", automatic re-learning.
	 */
	public static function render_content() {
		if ( ! current_user_can( SiteBrain_Admin::CAP ) ) {
			return;
		}
		if ( ! self::open( __( 'Content', 'sitebrain-ai-chatbot' ) ) ) {
			return;
		}
		$bot = SiteBrain_Admin::fetch_bot();
		if ( ! SiteBrain_Options::connected() || '' === SiteBrain_Options::bot_id() ) {
			SiteBrain_Admin::notice( 'error', is_wp_error( $bot ) ? $bot->get_error_message() : SiteBrain_API::message( 'BOT_NOT_FOUND' ) );
			self::connect_first();
			return;
		}
		$local = SiteBrain_Options::bot();
		$state = SiteBrain_Content::state();
		$post  = admin_url( 'admin-post.php' );
		$next  = wp_next_scheduled( SiteBrain_Content::HOOK );
		?>
		<div class="sitebrain-card">
			<h2><?php esc_html_e( 'What the chatbot learned', 'sitebrain-ai-chatbot' ); ?></h2>
			<p class="description"><?php echo esc_html( $local['site_url'] ); ?></p>
			<?php if ( is_wp_error( $bot ) ) : ?>
				<p class="sitebrain-error"><?php echo esc_html( $bot->get_error_message() ); ?></p>
			<?php else : ?>
				<p class="sitebrain-big">
				<?php
				$pages = isset( $bot['page_count'] ) ? absint( $bot['page_count'] ) : 0;
				/* translators: %s: number of pages */
				echo esc_html( sprintf( _n( '%s page learned', '%s pages learned', $pages, 'sitebrain-ai-chatbot' ), number_format_i18n( $pages ) ) );
				?>
				</p>
				<?php if ( ! empty( $bot['last_crawl_at'] ) ) : ?>
					<p class="description">
					<?php
					/* translators: %s: date and time */
					echo esc_html( sprintf( __( 'Last learned: %s', 'sitebrain-ai-chatbot' ), self::datetime( (int) $bot['last_crawl_at'] ) ) );
					?>
					</p>
				<?php endif; ?>
				<?php SiteBrain_Admin::render_progress( $bot ); ?>
			<?php endif; ?>
			<form method="post" action="<?php echo esc_url( $post ); ?>">
				<?php SiteBrain_Admin::form_fields( 'sitebrain_recrawl' ); ?>
				<?php submit_button( __( 'Re-learn now', 'sitebrain-ai-chatbot' ), 'primary', 'submit', false ); ?>
			</form>
			<p class="description"><?php esc_html_e( 'SiteBrain reads the public pages of your website again (sitemap, links) and updates what the chatbot knows. How many pages and how often depends on your plan.', 'sitebrain-ai-chatbot' ); ?>
				<a href="<?php echo esc_url( SiteBrain_API::base() . '/app/#/bots/' . rawurlencode( $local['id'] ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'See or remove pages on sitebrain.io.vn', 'sitebrain-ai-chatbot' ); ?></a></p>
		</div>

		<form method="post" action="<?php echo esc_url( $post ); ?>" class="sitebrain-card">
			<h2><?php esc_html_e( 'Automatic re-learning', 'sitebrain-ai-chatbot' ); ?></h2>
			<?php SiteBrain_Admin::form_fields( 'sitebrain_save_learn' ); ?>
			<p><label><input type="checkbox" name="auto" value="1"<?php checked( $state['auto'] ); ?>> <?php esc_html_e( 'Re-learn the website when I publish, update or unpublish a post or a page', 'sitebrain-ai-chatbot' ); ?></label></p>
			<p class="description"><?php esc_html_e( 'Changes made close together are sent as one request, a few minutes after the last one, and not more often than your plan allows (the free plan re-learns once a day, paid plans once an hour).', 'sitebrain-ai-chatbot' ); ?></p>
			<p class="sitebrain-learn-state">
			<?php
			if ( $state['pending_since'] && $next ) {
				/* translators: %s: date and time */
				echo esc_html( sprintf( __( 'Changes are waiting: SiteBrain will be asked to re-learn at %s.', 'sitebrain-ai-chatbot' ), self::datetime( $next * 1000 ) ) );
			} elseif ( $state['last_sent'] ) {
				/* translators: %s: date and time */
				echo esc_html( sprintf( __( 'Last re-learn request sent: %s.', 'sitebrain-ai-chatbot' ), self::datetime( $state['last_sent'] * 1000 ) ) );
			}
			if ( 'error' === $state['last_result'] && '' !== $state['last_message'] ) {
				echo ' <span class="sitebrain-error">' . esc_html( $state['last_message'] ) . '</span>';
			}
			?>
			</p>
			<?php submit_button( __( 'Save', 'sitebrain-ai-chatbot' ), 'secondary', 'submit', false ); ?>
		</form>
		</div>
		<?php
	}

	/**
	 * "Re-learn now".
	 */
	public static function handle_recrawl() {
		SiteBrain_Admin::guard( 'sitebrain_recrawl' );
		$result = SiteBrain_Content::recrawl();
		if ( is_wp_error( $result ) ) {
			SiteBrain_Admin::flash( 'CRAWL_RUNNING' === $result->get_error_code() ? 'info' : 'error', $result->get_error_message() );
		} else {
			SiteBrain_Admin::flash( 'success', __( 'The chatbot is learning your website again. The new content is used as soon as each page is read.', 'sitebrain-ai-chatbot' ) );
		}
		SiteBrain_Admin::back( SiteBrain_Admin::CONTENT_SLUG );
	}

	/**
	 * Turn the automatic re-learning on / off.
	 */
	public static function handle_save_learn() {
		SiteBrain_Admin::guard( 'sitebrain_save_learn' );
		$auto = '' !== SiteBrain_Admin::post_text( 'auto' );
		SiteBrain_Content::save_state( $auto ? array( 'auto' => true ) : array( 'auto' => false, 'pending_since' => 0 ) );
		if ( ! $auto ) {
			wp_clear_scheduled_hook( SiteBrain_Content::HOOK );
		}
		SiteBrain_Admin::flash( 'success', __( 'Settings saved.', 'sitebrain-ai-chatbot' ) );
		SiteBrain_Admin::back( SiteBrain_Admin::CONTENT_SLUG );
	}
}
