<?php
/**
 * Popups, side panels and bars.
 *
 * @package WPOpenBuilder
 */

namespace WPOpenBuilder\Site;

use WPOpenBuilder\Document\Store;
use WPOpenBuilder\Elements\Element;
use WPOpenBuilder\Elements\Icons;
use WPOpenBuilder\Elements\Renderer;

/**
 * Uses the dialog of the browser, which already handles focus, Escape and screen readers.
 */
final class Popups {

	/** Names of popups that a link or an action of this page opens. */
	private static array $wanted = array();

	/**
	 * Connects with WordPress.
	 */
	public static function boot(): void {
		add_action( 'wp', array( self::class, 'prepare' ), 20 );
		add_action( 'wp_footer', array( self::class, 'show' ), 5 );
	}

	/**
	 * Notes that this page opens a popup.
	 *
	 * @param string $name Name of the popup.
	 */
	public static function want( string $name ): void {
		self::$wanted[ $name ] = true;
	}

	/**
	 * Loads the styles of the popups of this page in the head.
	 */
	public static function prepare(): void {
		if ( is_admin() || is_feed() || Renderer::$editing ) {
			return;
		}
		add_action(
			'wp_enqueue_scripts',
			static function (): void {
				foreach ( self::here() as $popup ) {
					\WPOpenBuilder\Styles\Sheet::enqueue_design();
					\WPOpenBuilder\Styles\Sheet::enqueue( $popup );
				}
			}
		);
	}

	/**
	 * Popups that open alone on this page.
	 *
	 * @return int[]
	 */
	private static function here(): array {
		static $found = null;
		if ( null === $found ) {
			$found = array();
			$all   = get_posts(
				array(
					'post_type'      => 'wob_popup',
					'posts_per_page' => 100,
					'post_status'    => 'publish',
				)
			);
			foreach ( $all as $popup ) {
				$rules = Store::load( $popup->ID )['settings']['popup'] ?? array();
				if ( 'click' !== ( $rules['trigger'] ?? 'click' ) && Templates::fits( $rules ) ) {
					$found[] = $popup->ID;
				}
			}
		}
		return $found;
	}

	/**
	 * Prints the popups at the end of the page.
	 */
	public static function show(): void {
		if ( Renderer::$editing ) {
			return;
		}
		$ids = self::here();
		foreach ( array_keys( self::$wanted ) as $name ) {
			$ids[] = Store::by_ref( 'wob_popup', (string) $name );
		}
		$ids = array_filter( array_unique( $ids ), static fn( int $id ): bool => 'publish' === get_post_status( $id ) );
		foreach ( $ids as $id ) {
			$rules = Store::load( $id )['settings']['popup'] ?? array();
			$kind  = in_array( $rules['kind'] ?? '', array( 'modal', 'left', 'right', 'top', 'bottom' ), true ) ? $rules['kind'] : 'modal';
			$html  = Frontend::html( $id );
			// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- Element and Renderer escape it.
			echo '<dialog' . Element::write(
				array(
					'class'          => "wob-popup is-$kind",
					'id'             => 'popup-' . get_post_field( 'post_name', $id ),
					'aria-label'     => get_the_title( $id ),
					'data-trigger'   => in_array( $id, self::here(), true ) ? (string) ( $rules['trigger'] ?? 'click' ) : 'click',
					'data-value'     => (string) (int) ( $rules['value'] ?? 0 ),
					'data-frequency' => (string) ( $rules['frequency'] ?? 'session' ),
					'data-days'      => (string) (int) ( $rules['days'] ?? 7 ),
					'data-modal'     => empty( $rules['background'] ) ? '1' : '0',
				)
			) . '><form method="dialog" class="wob-popup-close"><button aria-label="' . esc_attr__( 'Close', 'wp-open-builder' ) . '">' . Icons::svg( 'x' ) . '</button></form>' . $html . '</dialog>';
			// phpcs:enable
			Renderer::use_script( 'popup' );
		}
	}
}
