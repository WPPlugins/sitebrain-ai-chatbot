<?php
/**
 * Deleting the plugin (Plugins -> Delete, or wp plugin uninstall): remove everything it stored in WordPress.
 *
 * - options sitebrain_* (token, account, chatbot, widget settings, re-learning state, waiting order);
 * - transients sitebrain_* (messages after a redirect, state of the "Connect with sitebrain.io.vn" link);
 * - the planned re-learning (WP-Cron event sitebrain_recrawl).
 *
 * Nothing is sent to SiteBrain: the account, the chatbot and a paid plan stay on sitebrain.io.vn (the site token
 * can be revoked there, Account -> Connections / Tokens). On a multisite network every site is cleaned.
 *
 * @package SiteBrain_AI_Chatbot
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Remove the data of the plugin from the current site.
 */
function sitebrain_uninstall_site() {
	global $wpdb;

	foreach ( array( 'sitebrain_token', 'sitebrain_account', 'sitebrain_bot', 'sitebrain_widget', 'sitebrain_learn', 'sitebrain_order' ) as $option ) {
		delete_option( $option );
	}
	wp_clear_scheduled_hook( 'sitebrain_recrawl' );

	// Transients are named per user (sitebrain_flash_<user ID>, sitebrain_state_<user ID>), and any option a future
	// version may add: remove every row of the plugin by prefix.
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-time cleanup, no API deletes by prefix.
	$names = $wpdb->get_col(
		$wpdb->prepare(
			"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s",
			$wpdb->esc_like( 'sitebrain_' ) . '%',
			$wpdb->esc_like( '_transient_sitebrain_' ) . '%',
			$wpdb->esc_like( '_transient_timeout_sitebrain_' ) . '%'
		)
	);
	foreach ( (array) $names as $name ) {
		if ( 0 === strpos( $name, '_transient_timeout_' ) ) {
			continue; // Removed with its transient.
		}
		if ( 0 === strpos( $name, '_transient_' ) ) {
			delete_transient( substr( $name, strlen( '_transient_' ) ) );
		} else {
			delete_option( $name );
		}
	}
	// A timeout row left alone (its transient already gone).
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-time cleanup.
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( '_transient_timeout_sitebrain_' ) . '%' ) );
}

if ( is_multisite() ) {
	foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $sitebrain_site_id ) {
		switch_to_blog( $sitebrain_site_id );
		sitebrain_uninstall_site();
		restore_current_blog();
	}
} else {
	sitebrain_uninstall_site();
}
