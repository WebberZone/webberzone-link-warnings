<?php
/**
 * Deactivator class.
 *
 * Handles deactivation tasks for the WebberZone Link Warnings plugin.
 *
 * @since 1.0.0
 *
 * @package WebberZone\Link_Warnings\Admin
 */

namespace WebberZone\Link_Warnings\Admin;

/**
 * Class Deactivator
 *
 * Handles deactivation tasks for the WebberZone Link Warnings plugin.
 */
class Deactivator {

	/**
	 * Deactivation method.
	 *
	 * @since 1.0.0
	 *
	 * @param boolean $network_wide True if WPMU superadmin uses
	 *                              "Network Deactivate" action, false if
	 *                              WPMU is disabled or plugin is
	 *                              deactivated on an individual blog.
	 */
	public static function deactivate( $network_wide ) {
		if ( is_multisite() && $network_wide ) {
			$sites = get_sites(
				array(
					'archived' => 0,
					'spam'     => 0,
					'deleted'  => 0,
				)
			);

			foreach ( $sites as $site ) {
				switch_to_blog( (int) $site->blog_id );
				try {
					self::single_deactivate();
				} finally {
					restore_current_blog();
				}
			}
		} else {
			self::single_deactivate();
		}

		/**
		 * Fires after plugin deactivation.
		 *
		 * @since 1.0.0
		 */
		do_action( 'wzlw_deactivate' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
	}

	/**
	 * Single site deactivation method.
	 *
	 * @since 1.0.0
	 */
	public static function single_deactivate() {
		// Clean up transients.
		delete_transient( 'wzlw_activation_redirect' );

		// Clear any cached data.
		wp_cache_flush();

		// Rules rebuild on the next request, without the redirect endpoint.
		delete_option( 'rewrite_rules' );
	}
}
