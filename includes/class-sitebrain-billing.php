<?php
/**
 * wp-admin screen "Plan & billing": current plan and usage, plans and prices from GET /api/billing/plans (the plugin
 * has no price of its own), bank transfer with the VietQR code shown in the page (admin.js asks for the order status
 * every 5 seconds through admin-ajax.php) and PayPal in a new tab that comes back to this page.
 *
 * The plugin never limits its own features by plan: the limits (questions, pages, chatbots) are applied by SiteBrain.
 *
 * @package SiteBrain_AI_Chatbot
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Plan & billing.
 */
class SiteBrain_Billing {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_post_sitebrain_order', array( __CLASS__, 'handle_order' ) );
		add_action( 'admin_post_sitebrain_cancel_order', array( __CLASS__, 'handle_cancel_order' ) );
		add_action( 'wp_ajax_sitebrain_order', array( __CLASS__, 'ajax_order' ) );
		add_action( 'wp_ajax_sitebrain_order_status', array( __CLASS__, 'ajax_order_status' ) );
	}

	// ------------------------------------------------------------------ formatting

	/**
	 * Amount in VND as on sitebrain.io.vn ("1.234.000đ").
	 *
	 * @param int|float $vnd Amount.
	 * @return string
	 */
	public static function vnd( $vnd ) {
		return number_format( (float) $vnd, 0, ',', '.' ) . 'đ';
	}

	/**
	 * Amount in USD as on sitebrain.io.vn ("$9", "$12.50").
	 *
	 * @param int|float $usd Amount.
	 * @return string
	 */
	public static function usd( $usd ) {
		$usd = (float) $usd;
		return '$' . ( floor( $usd ) === $usd ? number_format( $usd, 0, '.', ',' ) : number_format( $usd, 2, '.', ',' ) );
	}

	/**
	 * Date dd/mm/yyyy (site time zone).
	 *
	 * @param int $ms Milliseconds since 1970 (API dates).
	 * @return string
	 */
	public static function day( $ms ) {
		return $ms ? wp_date( 'd/m/Y', (int) floor( $ms / 1000 ) ) : '';
	}

	/**
	 * "N months" label of a period ("12 months (pay 10)").
	 *
	 * @param array $period {months, paid_months}.
	 * @return string
	 */
	public static function period_label( $period ) {
		$months = isset( $period['months'] ) ? absint( $period['months'] ) : 0;
		$paid   = isset( $period['paid_months'] ) ? absint( $period['paid_months'] ) : $months;
		/* translators: %d: number of months */
		$label = sprintf( _n( '%d month', '%d months', $months, 'sitebrain-ai-chatbot' ), $months );
		if ( $paid && $paid < $months ) {
			/* translators: %d: number of months paid */
			$label .= ' ' . sprintf( __( '(pay %d)', 'sitebrain-ai-chatbot' ), $paid );
		}
		return $label;
	}

	/**
	 * "used / limit" questions of the month.
	 *
	 * @param array $account Account.
	 * @return string
	 */
	public static function usage_text( $account ) {
		$used  = isset( $account['questions'] ) ? (int) $account['questions'] : 0;
		$limit = isset( $account['questions_limit'] ) ? (int) $account['questions_limit'] : 0;
		if ( $limit <= 0 || $limit >= 1000000000 ) {
			return number_format_i18n( $used );
		}
		return number_format_i18n( $used ) . ' / ' . number_format_i18n( $limit );
	}

	/**
	 * "Activated <plan> until dd/mm/yyyy" for the account.
	 *
	 * @param array $account Account.
	 * @return string
	 */
	public static function activated_text( $account ) {
		$plan  = SiteBrain_Options::plan_label( isset( $account['plan'] ) ? $account['plan'] : '' );
		$until = self::day( isset( $account['plan_expires_at'] ) ? (int) $account['plan_expires_at'] : 0 );
		if ( '' === $until ) {
			/* translators: %s: plan name */
			return sprintf( __( 'Activated %s.', 'sitebrain-ai-chatbot' ), $plan );
		}
		/* translators: 1: plan name, 2: date dd/mm/yyyy */
		return sprintf( __( 'Activated %1$s until %2$s.', 'sitebrain-ai-chatbot' ), $plan, $until );
	}

	// ------------------------------------------------------------------ API

	/**
	 * Plans, periods and payment methods from the service.
	 *
	 * @return array|WP_Error
	 */
	public static function plans() {
		$result = SiteBrain_API::request( 'GET', '/billing/plans' );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		if ( empty( $result['plans'] ) || ! is_array( $result['plans'] ) ) {
			return new WP_Error( 'UNEXPECTED', __( 'Unexpected answer from SiteBrain. Please try again.', 'sitebrain-ai-chatbot' ) );
		}
		return $result;
	}

	/**
	 * Create an order (bank transfer or PayPal). PayPal comes back to this wp-admin page.
	 *
	 * @param string $plan   Plan ID.
	 * @param int    $months Months.
	 * @param string $method sepay | paypal.
	 * @return array|WP_Error {order, paypal_approve_url?}
	 */
	public static function create_order( $plan, $months, $method ) {
		$body = array(
			'plan'         => sanitize_key( $plan ),
			'months'       => absint( $months ),
			'method'       => 'paypal' === $method ? 'paypal' : 'sepay',
			'accept_terms' => true,
		);
		if ( 'paypal' === $body['method'] ) {
			$body['return_url'] = SiteBrain_Admin::page_url( SiteBrain_Admin::BILLING_SLUG );
		}
		$result = SiteBrain_API::request( 'POST', '/billing/orders', $body );
		if ( is_wp_error( $result ) ) {
			if ( 'EMAIL_NOT_VERIFIED' === $result->get_error_code() ) {
				$account                   = SiteBrain_Options::account();
				$account['email_verified'] = false;
				$account['signup_source']  = 'wordpress';
				update_option( SiteBrain_Options::ACCOUNT, $account, false );
			}
			return $result;
		}
		if ( empty( $result['order']['id'] ) ) {
			return new WP_Error( 'UNEXPECTED', __( 'Unexpected answer from SiteBrain. Please try again.', 'sitebrain-ai-chatbot' ) );
		}
		if ( 'sepay' === $body['method'] ) {
			// Shown again on this page until it is paid (the transfer may take a while).
			update_option( SiteBrain_Options::ORDER, self::clean_id( $result['order']['id'] ), false );
		}
		return $result;
	}

	/**
	 * An order of the account.
	 *
	 * @param string $id Order ID.
	 * @return array|WP_Error
	 */
	public static function fetch_order( $id ) {
		$id = self::clean_id( $id );
		if ( '' === $id ) {
			return new WP_Error( 'ORDER_NOT_FOUND', SiteBrain_API::message( 'ORDER_NOT_FOUND' ) );
		}
		$result = SiteBrain_API::request( 'GET', '/billing/orders/' . rawurlencode( $id ) );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		if ( empty( $result['order']['id'] ) ) {
			return new WP_Error( 'UNEXPECTED', __( 'Unexpected answer from SiteBrain. Please try again.', 'sitebrain-ai-chatbot' ) );
		}
		return $result['order'];
	}

	/**
	 * Order IDs are letters and digits.
	 *
	 * @param mixed $id Raw ID.
	 * @return string
	 */
	public static function clean_id( $id ) {
		return substr( preg_replace( '/[^A-Za-z0-9]/', '', (string) $id ), 0, 64 );
	}

	/**
	 * Status of an order for admin.js: when it is paid, the account (plan, end date, limits) is read again.
	 *
	 * @param array $order Order from the API.
	 * @return array
	 */
	public static function status_payload( $order ) {
		$status = isset( $order['status'] ) ? sanitize_key( $order['status'] ) : '';
		if ( 'pending' !== $status && self::clean_id( $order['id'] ) === get_option( SiteBrain_Options::ORDER ) ) {
			delete_option( SiteBrain_Options::ORDER );
		}
		$data = array( 'status' => $status );
		if ( 'paid' === $status ) {
			$account         = SiteBrain_Screens::refresh_account();
			$data['planId']  = sanitize_key( $account['plan'] );
			$data['plan']    = SiteBrain_Options::plan_label( $account['plan'] );
			$data['until']   = self::day( $account['plan_expires_at'] );
			$data['usage']   = self::usage_text( $account );
			$data['message'] = self::activated_text( $account );
		}
		$data['html'] = self::order_html( $order );
		return $data;
	}

	// ------------------------------------------------------------------ actions

	/**
	 * Order form values of the current request.
	 *
	 * @return array|WP_Error
	 */
	private static function order_from_post() {
		if ( '' === SiteBrain_Admin::post_text( 'accept_terms' ) ) {
			return new WP_Error( 'TERMS_NOT_ACCEPTED', SiteBrain_API::message( 'TERMS_NOT_ACCEPTED' ) );
		}
		return self::create_order( SiteBrain_Admin::post_text( 'plan' ), (int) SiteBrain_Admin::post_text( 'months' ), SiteBrain_Admin::post_text( 'method' ) );
	}

	/**
	 * Buy form without JavaScript: bank transfer -> this page with the QR code; PayPal -> PayPal in the same tab.
	 */
	public static function handle_order() {
		SiteBrain_Admin::guard( 'sitebrain_order' );
		$result = self::order_from_post();
		if ( is_wp_error( $result ) ) {
			SiteBrain_Admin::flash( 'error', $result->get_error_message() );
			SiteBrain_Admin::back( SiteBrain_Admin::BILLING_SLUG );
		}
		$approve = isset( $result['paypal_approve_url'] ) ? esc_url_raw( (string) $result['paypal_approve_url'], array( 'https' ) ) : '';
		if ( '' !== $approve ) {
			// phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- PayPal checkout page returned by SiteBrain.
			wp_redirect( $approve );
			exit;
		}
		SiteBrain_Admin::back( SiteBrain_Admin::BILLING_SLUG, array( 'sitebrain_order' => self::clean_id( $result['order']['id'] ) ) );
	}

	/**
	 * Cancel the waiting bank-transfer order (to choose another plan).
	 */
	public static function handle_cancel_order() {
		SiteBrain_Admin::guard( 'sitebrain_cancel_order' );
		$id     = self::clean_id( SiteBrain_Admin::post_text( 'order' ) );
		$result = '' === $id ? new WP_Error( 'ORDER_NOT_FOUND', SiteBrain_API::message( 'ORDER_NOT_FOUND' ) ) : SiteBrain_API::request( 'POST', '/billing/orders/' . rawurlencode( $id ) . '/cancel', array() );
		if ( is_wp_error( $result ) && 'NOT_PENDING' !== $result->get_error_code() ) {
			SiteBrain_Admin::flash( 'error', $result->get_error_message() );
		} else {
			if ( get_option( SiteBrain_Options::ORDER ) === $id ) {
				delete_option( SiteBrain_Options::ORDER ); // Only the waiting order that was cancelled, not an other one.
			}
			SiteBrain_Admin::flash( 'info', __( 'The order was cancelled. Do not transfer money for it.', 'sitebrain-ai-chatbot' ) );
		}
		SiteBrain_Admin::back( SiteBrain_Admin::BILLING_SLUG );
	}

	/**
	 * Buy form with JavaScript: the QR code (or the PayPal link) is shown without leaving the page.
	 */
	public static function ajax_order() {
		check_ajax_referer( 'sitebrain_order' );
		if ( ! current_user_can( SiteBrain_Admin::CAP ) ) {
			wp_send_json_error( null, 403 );
		}
		$result = self::order_from_post();
		if ( is_wp_error( $result ) ) {
			wp_send_json_error(
				array(
					'code'    => $result->get_error_code(),
					'message' => $result->get_error_message(),
				)
			);
		}
		$approve = isset( $result['paypal_approve_url'] ) ? esc_url_raw( (string) $result['paypal_approve_url'], array( 'https' ) ) : '';
		wp_send_json_success(
			array(
				'order'      => self::clean_id( $result['order']['id'] ),
				'status'     => sanitize_key( $result['order']['status'] ),
				'approveUrl' => $approve,
				'html'       => self::order_html( $result['order'], $approve ),
			)
		);
	}

	/**
	 * Status of an order (polled by admin.js every 5 seconds while it waits for payment).
	 */
	public static function ajax_order_status() {
		check_ajax_referer( 'sitebrain_billing' );
		if ( ! current_user_can( SiteBrain_Admin::CAP ) ) {
			wp_send_json_error( null, 403 );
		}
		$order = self::fetch_order( isset( $_POST['order'] ) ? sanitize_text_field( wp_unslash( $_POST['order'] ) ) : '' );
		if ( is_wp_error( $order ) ) {
			wp_send_json_error( array( 'message' => $order->get_error_message() ) );
		}
		wp_send_json_success( self::status_payload( $order ) );
	}

	// ------------------------------------------------------------------ screen

	/**
	 * The order box: QR code + transfer details while waiting, then the result.
	 *
	 * @param array  $order   Order from the API.
	 * @param string $approve PayPal checkout URL (only right after creating a PayPal order).
	 * @return string HTML.
	 */
	public static function order_html( $order, $approve = '' ) {
		$id      = self::clean_id( isset( $order['id'] ) ? $order['id'] : '' );
		$status  = isset( $order['status'] ) ? sanitize_key( $order['status'] ) : '';
		$code    = isset( $order['code'] ) ? sanitize_text_field( (string) $order['code'] ) : '';
		$expires = isset( $order['expires_at'] ) ? (int) $order['expires_at'] : 0;
		$sepay   = isset( $order['sepay'] ) && is_array( $order['sepay'] ) ? $order['sepay'] : array();
		$plan    = SiteBrain_Options::plan_label( isset( $order['plan'] ) ? $order['plan'] : '' );
		$months  = isset( $order['months'] ) ? absint( $order['months'] ) : 0;
		if ( 'pending' === $status && $expires && $expires < time() * 1000 ) {
			$status = 'expired';
		}
		ob_start();
		?>
		<div class="sitebrain-card sitebrain-order" data-order="<?php echo esc_attr( $id ); ?>" data-status="<?php echo esc_attr( $status ); ?>">
			<h2>
			<?php
			/* translators: %d: number of months */
			$period = sprintf( _n( '%d month', '%d months', $months, 'sitebrain-ai-chatbot' ), $months );
			/* translators: 1: order code, 2: plan name, 3: "N months" */
			echo esc_html( sprintf( __( 'Order %1$s: %2$s, %3$s', 'sitebrain-ai-chatbot' ), $code, $plan, $period ) );
			?>
			</h2>
			<?php if ( 'paid' === $status ) : ?>
				<p class="sitebrain-paid"><span class="dashicons dashicons-yes-alt"></span> <?php echo esc_html( self::activated_text( SiteBrain_Options::account() ) ); ?></p>
			<?php elseif ( 'needs_review' === $status ) : ?>
				<p><?php esc_html_e( 'SiteBrain received your payment but could not activate the plan automatically (for example the amount differs). The team checks it and activates the plan by hand; you will get an email.', 'sitebrain-ai-chatbot' ); ?></p>
			<?php elseif ( 'cancelled' === $status ) : ?>
				<p><?php esc_html_e( 'This order was cancelled.', 'sitebrain-ai-chatbot' ); ?></p>
			<?php elseif ( 'expired' === $status ) : ?>
				<p><?php esc_html_e( 'This order expired. Choose a plan again to get a new payment code.', 'sitebrain-ai-chatbot' ); ?></p>
			<?php elseif ( 'pending' === $status && 'paypal' === ( isset( $order['method'] ) ? $order['method'] : '' ) ) : ?>
				<p class="sitebrain-wait"><span class="spinner is-active"></span> <?php esc_html_e( 'Waiting for the PayPal payment. Finish it in the PayPal tab; this page updates by itself.', 'sitebrain-ai-chatbot' ); ?></p>
				<?php if ( '' !== $approve ) : ?>
					<p><a class="button" href="<?php echo esc_url( $approve ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Open PayPal', 'sitebrain-ai-chatbot' ); ?></a></p>
				<?php endif; ?>
			<?php elseif ( 'pending' === $status && $sepay ) : ?>
				<?php $qr = esc_url( isset( $sepay['qr_url'] ) ? (string) $sepay['qr_url'] : '', array( 'https' ) ); ?>
				<div class="sitebrain-qr-wrap">
					<?php if ( '' !== $qr ) : ?>
						<img class="sitebrain-qr" src="<?php echo $qr; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by esc_url() above. ?>" width="240" height="240" alt="<?php esc_attr_e( 'VietQR code of the transfer', 'sitebrain-ai-chatbot' ); ?>">
					<?php endif; ?>
					<div>
						<p><?php esc_html_e( 'Scan the code with your banking app, or transfer with these details:', 'sitebrain-ai-chatbot' ); ?></p>
						<table class="sitebrain-transfer" role="presentation">
							<tr><th><?php esc_html_e( 'Amount', 'sitebrain-ai-chatbot' ); ?></th><td><strong><?php echo esc_html( self::vnd( isset( $sepay['amount_vnd'] ) ? $sepay['amount_vnd'] : 0 ) ); ?></strong></td></tr>
							<tr><th><?php esc_html_e( 'Transfer content', 'sitebrain-ai-chatbot' ); ?></th><td><code><?php echo esc_html( isset( $sepay['content'] ) ? (string) $sepay['content'] : $code ); ?></code></td></tr>
							<tr><th><?php esc_html_e( 'Bank', 'sitebrain-ai-chatbot' ); ?></th><td><?php echo esc_html( isset( $sepay['bank'] ) ? (string) $sepay['bank'] : '' ); ?></td></tr>
							<tr><th><?php esc_html_e( 'Account number', 'sitebrain-ai-chatbot' ); ?></th><td><?php echo esc_html( isset( $sepay['account_number'] ) ? (string) $sepay['account_number'] : '' ); ?></td></tr>
							<tr><th><?php esc_html_e( 'Account holder', 'sitebrain-ai-chatbot' ); ?></th><td><?php echo esc_html( isset( $sepay['account_holder'] ) ? (string) $sepay['account_holder'] : '' ); ?></td></tr>
							<tr><th><?php esc_html_e( 'Order valid until', 'sitebrain-ai-chatbot' ); ?></th><td><?php echo esc_html( SiteBrain_Screens::datetime( $expires ) ); ?></td></tr>
						</table>
						<p class="sitebrain-wait" aria-live="polite"><span class="spinner is-active"></span> <?php esc_html_e( 'Waiting for your transfer. The plan is activated automatically as soon as the money arrives; this page updates by itself.', 'sitebrain-ai-chatbot' ); ?></p>
					</div>
				</div>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-confirm="<?php esc_attr_e( 'Cancel this order? Do not transfer money for it after cancelling.', 'sitebrain-ai-chatbot' ); ?>">
					<?php SiteBrain_Admin::form_fields( 'sitebrain_cancel_order' ); ?>
					<input type="hidden" name="order" value="<?php echo esc_attr( $id ); ?>">
					<button type="submit" class="button-link"><?php esc_html_e( 'Cancel this order', 'sitebrain-ai-chatbot' ); ?></button>
				</form>
			<?php else : ?>
				<p><?php esc_html_e( 'Waiting for payment.', 'sitebrain-ai-chatbot' ); ?></p>
			<?php endif; ?>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Back from PayPal: ?sitebrain_payment=paid|cancelled|error (the order status itself is read from the API).
	 */
	private static function paypal_notice() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- only picks a message; the order is read from the API.
		$payment = isset( $_GET['sitebrain_payment'] ) ? sanitize_key( wp_unslash( $_GET['sitebrain_payment'] ) ) : '';
		$error   = isset( $_GET['sitebrain_error'] ) ? sanitize_key( wp_unslash( $_GET['sitebrain_error'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		if ( 'cancelled' === $payment ) {
			SiteBrain_Admin::notice( 'info', __( 'The PayPal payment was cancelled. Nothing was charged.', 'sitebrain-ai-chatbot' ) );
		} elseif ( 'error' === $payment ) {
			SiteBrain_Admin::notice(
				'error',
				'review' === $error
					? __( 'PayPal received a different amount. SiteBrain checks the payment and activates the plan by hand.', 'sitebrain-ai-chatbot' )
					: __( 'PayPal could not complete the payment. Please try again or pay by bank transfer.', 'sitebrain-ai-chatbot' )
			);
		}
	}

	/**
	 * Plan & billing screen.
	 */
	public static function render() {
		if ( ! current_user_can( SiteBrain_Admin::CAP ) ) {
			return;
		}
		$flash = SiteBrain_Admin::take_flash();
		echo '<div class="wrap sitebrain">';
		echo '<h1>' . esc_html__( 'Plan & billing', 'sitebrain-ai-chatbot' ) . '</h1>';
		if ( $flash ) {
			SiteBrain_Admin::notice( $flash['type'], $flash['message'] );
		}
		if ( ! SiteBrain_Options::connected() ) {
			SiteBrain_Screens::connect_first();
			return;
		}
		$account = SiteBrain_Screens::refresh_account();
		if ( ! SiteBrain_Options::connected() ) {
			SiteBrain_Admin::notice( 'error', SiteBrain_API::message( 'TOKEN_REVOKED' ) );
			SiteBrain_Screens::connect_first();
			return;
		}
		self::paypal_notice();

		// The order to show: back from PayPal / the no-JavaScript form (?sitebrain_order=), else the waiting transfer.
		// The URL has no nonce: ?sitebrain_order= only picks what is shown. The saved order is forgotten only for an
		// answer of the API about that same saved ID, never because of an other ID in the URL.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only, the order must belong to the account.
		$asked    = isset( $_GET['sitebrain_order'] ) ? self::clean_id( sanitize_text_field( wp_unslash( $_GET['sitebrain_order'] ) ) ) : '';
		$saved    = (string) get_option( SiteBrain_Options::ORDER, '' );
		$order_id = '' !== $asked ? $asked : $saved;
		$order    = '' !== $order_id ? self::fetch_order( $order_id ) : null;
		if ( is_wp_error( $order ) ) {
			if ( 'ORDER_NOT_FOUND' === $order->get_error_code() && '' !== $saved && $order_id === $saved ) {
				delete_option( SiteBrain_Options::ORDER );
			}
			if ( '' !== $asked ) {
				SiteBrain_Admin::notice( 'error', $order->get_error_message() );
			}
			$order = null;
		}
		if ( $order && 'paid' === $order['status'] ) {
			$account = SiteBrain_Screens::refresh_account(); // Paid while the page loaded: show the new plan.
		}
		if ( $order && 'pending' !== $order['status'] ) {
			if ( self::clean_id( $order['id'] ) === get_option( SiteBrain_Options::ORDER ) ) {
				delete_option( SiteBrain_Options::ORDER );
			}
			if ( '' === $asked ) {
				$order = null; // An old order: nothing to show.
			}
		}
		$expires = isset( $account['plan_expires_at'] ) ? (int) $account['plan_expires_at'] : 0;
		?>
		<div class="sitebrain-card sitebrain-plan-now">
			<h2><?php esc_html_e( 'Your plan', 'sitebrain-ai-chatbot' ); ?></h2>
			<p class="sitebrain-big"><strong data-sb="plan"><?php echo esc_html( SiteBrain_Options::plan_label( $account['plan'] ) ); ?></strong>
				<span class="sitebrain-until"<?php echo $expires ? '' : ' hidden'; ?>>
				<?php
				/* translators: %s: date dd/mm/yyyy */
				echo wp_kses( sprintf( __( 'until %s', 'sitebrain-ai-chatbot' ), '<span data-sb="until">' . esc_html( self::day( $expires ) ) . '</span>' ), array( 'span' => array( 'data-sb' => array() ) ) );
				?>
				</span>
			</p>
			<p>
			<?php
			/* translators: %s: "used / limit" */
			echo wp_kses( sprintf( __( 'Questions this month: %s', 'sitebrain-ai-chatbot' ), '<strong data-sb="usage">' . esc_html( self::usage_text( $account ) ) . '</strong>' ), array( 'strong' => array( 'data-sb' => array() ) ) );
			?>
			</p>
			<p class="description"><?php esc_html_e( 'Plans are prepaid and do not renew automatically. Buying again extends the end date.', 'sitebrain-ai-chatbot' ); ?></p>
		</div>
		<?php
		SiteBrain_Screens::render_upgrade_hint( $account );
		echo '<div id="sitebrain-order-slot">';
		if ( $order ) {
			echo self::order_html( $order ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in order_html().
		}
		echo '</div>';

		self::render_buy( $account );
		echo '</div>';
	}

	/**
	 * Plans table and buy form (the email code box instead of the form while the email is not verified).
	 *
	 * @param array $account Account.
	 */
	private static function render_buy( $account ) {
		$data = self::plans();
		if ( is_wp_error( $data ) ) {
			echo '<div class="sitebrain-card"><p class="sitebrain-error">' . esc_html( $data->get_error_message() ) . '</p></div>';
			return;
		}
		$plans   = array_values( array_filter( $data['plans'], 'is_array' ) );
		$periods = isset( $data['periods'] ) && is_array( $data['periods'] ) ? $data['periods'] : array();
		$methods = isset( $data['methods'] ) && is_array( $data['methods'] ) ? $data['methods'] : array();
		$paid    = array();
		$prices  = array(); // plan => months => {vnd, usd}, for the total shown by admin.js.
		foreach ( $plans as $plan ) {
			$id = isset( $plan['id'] ) ? sanitize_key( $plan['id'] ) : '';
			if ( '' === $id || empty( $plan['prices'] ) || ! is_array( $plan['prices'] ) ) {
				continue;
			}
			$paid[] = $plan;
			foreach ( $plan['prices'] as $p ) {
				$prices[ $id ][ absint( $p['months'] ) ] = array(
					'vnd' => self::vnd( $p['vnd'] ),
					'usd' => self::usd( $p['usd'] ),
				);
			}
		}
		$current = isset( $account['plan'] ) ? $account['plan'] : 'free';
		$yes     = '✓';
		$rows    = array(
			'questions'      => __( 'Questions / month', 'sitebrain-ai-chatbot' ),
			'bots'           => __( 'Chatbots', 'sitebrain-ai-chatbot' ),
			'pagesPerBot'    => __( 'Pages learned per chatbot', 'sitebrain-ai-chatbot' ),
			'autoRecrawl'    => __( 'Weekly automatic re-learning', 'sitebrain-ai-chatbot' ),
			'removeBranding' => __( 'No "SiteBrain" branding', 'sitebrain-ai-chatbot' ),
			'logDays'        => __( 'Conversation history (days)', 'sitebrain-ai-chatbot' ),
		);
		?>
		<div class="sitebrain-card sitebrain-plans-card">
			<h2><?php esc_html_e( 'Plans', 'sitebrain-ai-chatbot' ); ?></h2>
			<table class="widefat striped sitebrain-plans">
				<thead><tr><th></th>
				<?php foreach ( $plans as $plan ) : ?>
					<th scope="col" data-plan="<?php echo esc_attr( $plan['id'] ); ?>"><?php echo esc_html( SiteBrain_Options::plan_label( $plan['id'] ) ); ?> <span class="sitebrain-badge sitebrain-on"<?php echo $current === $plan['id'] ? '' : ' hidden'; ?>><?php esc_html_e( 'current', 'sitebrain-ai-chatbot' ); ?></span></th>
				<?php endforeach; ?>
				</tr></thead>
				<tbody>
					<tr><th scope="row"><?php esc_html_e( 'Price / month', 'sitebrain-ai-chatbot' ); ?></th>
					<?php foreach ( $plans as $plan ) : ?>
						<td><strong><?php echo esc_html( empty( $plan['vnd'] ) ? __( 'Free', 'sitebrain-ai-chatbot' ) : self::vnd( $plan['vnd'] ) ); ?></strong><?php echo empty( $plan['usd'] ) ? '' : '<br><span class="description">' . esc_html( sprintf( /* translators: %s: price in USD */ __( 'or %s with PayPal', 'sitebrain-ai-chatbot' ), self::usd( $plan['usd'] ) ) ) . '</span>'; ?></td>
					<?php endforeach; ?>
					</tr>
					<?php foreach ( $rows as $key => $label ) : ?>
						<tr><th scope="row"><?php echo esc_html( $label ); ?></th>
						<?php foreach ( $plans as $plan ) : ?>
							<?php $v = isset( $plan[ $key ] ) ? $plan[ $key ] : ''; ?>
							<td><?php echo esc_html( is_bool( $v ) ? ( $v ? $yes : '–' ) : number_format_i18n( (float) $v ) ); ?></td>
						<?php endforeach; ?>
						</tr>
					<?php endforeach; ?>
					<?php foreach ( $periods as $period ) : ?>
						<?php
						$m = absint( $period['months'] );
						if ( 1 === $m ) {
							continue;
						}
						?>
						<tr><th scope="row"><?php echo esc_html( self::period_label( $period ) ); ?></th>
						<?php foreach ( $plans as $plan ) : ?>
							<td><?php echo isset( $prices[ $plan['id'] ][ $m ] ) ? esc_html( $prices[ $plan['id'] ][ $m ]['vnd'] . ' · ' . $prices[ $plan['id'] ][ $m ]['usd'] ) : '–'; ?></td>
						<?php endforeach; ?>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
			<p class="description"><?php esc_html_e( 'The limits are applied by SiteBrain; every feature of this plugin works on every plan.', 'sitebrain-ai-chatbot' ); ?></p>
		</div>

		<?php if ( ! $paid || ( empty( $methods['sepay'] ) && empty( $methods['paypal'] ) ) ) : ?>
			<div class="sitebrain-card"><p><?php esc_html_e( 'Buying a plan is not available right now. Please try again later.', 'sitebrain-ai-chatbot' ); ?></p></div>
			<?php
			return;
		endif;
		if ( SiteBrain_Options::needs_verification() ) {
			SiteBrain_Admin::render_verify( SiteBrain_Admin::BILLING_SLUG );
			return;
		}
		$first = sanitize_key( isset( $paid[0]['id'] ) ? $paid[0]['id'] : '' );
		$pick  = 'free' !== $current && isset( $prices[ $current ] ) ? $current : $first;
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="sitebrain-card sitebrain-buy" data-prices="<?php echo esc_attr( wp_json_encode( $prices ) ); ?>">
			<h2><?php esc_html_e( 'Buy or extend a plan', 'sitebrain-ai-chatbot' ); ?></h2>
			<?php SiteBrain_Admin::form_fields( 'sitebrain_order' ); ?>
			<table class="form-table" role="presentation">
				<tr><th scope="row"><?php esc_html_e( 'Plan', 'sitebrain-ai-chatbot' ); ?></th>
					<td><fieldset>
					<?php foreach ( $paid as $plan ) : ?>
						<label class="sitebrain-choice"><input type="radio" name="plan" value="<?php echo esc_attr( $plan['id'] ); ?>"<?php checked( $pick, $plan['id'] ); ?>> <strong><?php echo esc_html( SiteBrain_Options::plan_label( $plan['id'] ) ); ?></strong>
							<span class="description">
							<?php
							/* translators: %s: number of questions */
							echo esc_html( sprintf( __( '%s questions / month', 'sitebrain-ai-chatbot' ), number_format_i18n( isset( $plan['questions'] ) ? (float) $plan['questions'] : 0 ) ) );
							?>
							</span></label>
					<?php endforeach; ?>
					</fieldset></td></tr>
				<tr><th scope="row"><label for="sitebrain-months"><?php esc_html_e( 'Months', 'sitebrain-ai-chatbot' ); ?></label></th>
					<td><select id="sitebrain-months" name="months">
					<?php foreach ( $periods as $period ) : ?>
						<option value="<?php echo esc_attr( absint( $period['months'] ) ); ?>"><?php echo esc_html( self::period_label( $period ) ); ?></option>
					<?php endforeach; ?>
					</select></td></tr>
				<tr><th scope="row"><?php esc_html_e( 'Payment', 'sitebrain-ai-chatbot' ); ?></th>
					<td><fieldset>
					<?php if ( ! empty( $methods['sepay'] ) ) : ?>
						<label class="sitebrain-choice"><input type="radio" name="method" value="sepay" checked> <?php esc_html_e( 'Bank transfer in VND (VietQR code shown here)', 'sitebrain-ai-chatbot' ); ?></label>
					<?php endif; ?>
					<?php if ( ! empty( $methods['paypal'] ) ) : ?>
						<label class="sitebrain-choice"><input type="radio" name="method" value="paypal"<?php checked( empty( $methods['sepay'] ) ); ?>> <?php esc_html_e( 'PayPal in USD (opens in a new tab)', 'sitebrain-ai-chatbot' ); ?></label>
					<?php endif; ?>
					</fieldset></td></tr>
				<tr><th scope="row"><?php esc_html_e( 'Total', 'sitebrain-ai-chatbot' ); ?></th>
					<td><strong class="sitebrain-total" aria-live="polite">–</strong></td></tr>
			</table>
			<?php SiteBrain_Admin::terms_checkbox( 'sitebrain-buy-terms' ); ?>
			<?php submit_button( __( 'Continue to payment', 'sitebrain-ai-chatbot' ), 'primary large', 'submit', false ); ?>
			<p class="sitebrain-buy-error sitebrain-error" hidden></p>
		</form>
		<?php
	}
}
