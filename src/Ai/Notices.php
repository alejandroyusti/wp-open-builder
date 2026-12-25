<?php
/**
 * Tells people what an AI connection needs.
 *
 * @package WPOpenBuilder
 */

namespace WPOpenBuilder\Ai;

/**
 * Notices in the dashboard and by email.
 */
final class Notices {

	/**
	 * Tells the administrator that a connection went too fast.
	 *
	 * @param Connection $connection Connection.
	 */
	public static function connection_paused( Connection $connection ): void {
		wp_mail(
			(string) get_option( 'admin_email' ),
			/* translators: %s: name of the site. */
			sprintf( __( '[%s] An AI connection was paused', 'wp-open-builder' ), wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) ),
			sprintf(
				/* translators: 1: name of the connection, 2: address of the screen. */
				__( "\"%1\$s\" made too many changes in one minute and was paused. Its changes can be undone.\n\nReview it here: %2\$s", 'wp-open-builder' ),
				$connection->name,
				admin_url( 'admin.php?page=wob-ai' )
			)
		);
	}

	/**
	 * Shows in every dashboard page that something waits for approval.
	 */
	public static function boot(): void {
		add_action(
			'admin_notices',
			static function (): void {
				$waiting = current_user_can( 'manage_options' ) ? Approvals::count_pending() : 0;
				if ( $waiting && 'wob-approvals' !== ( $_GET['page'] ?? '' ) ) { // phpcs:ignore WordPress.Security.NonceVerification
					printf(
						'<div class="notice notice-warning"><p>%s <a href="%s">%s</a></p></div>',
						/* translators: %d: number of actions. */
						esc_html( sprintf( _n( 'An AI is waiting for you to approve %d action.', 'An AI is waiting for you to approve %d actions.', $waiting, 'wp-open-builder' ), $waiting ) ),
						esc_url( admin_url( 'admin.php?page=wob-ai&tab=approvals' ) ),
						esc_html__( 'Review', 'wp-open-builder' )
					);
				}
			}
		);
	}
}
