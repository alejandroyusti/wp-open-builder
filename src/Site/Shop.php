<?php
/**
 * Parts of WooCommerce inside our designs.
 *
 * @package WPOpenBuilder
 */

namespace WPOpenBuilder\Site;

use WPOpenBuilder\Document\Tree;
use WPOpenBuilder\Elements\Element;
use WPOpenBuilder\Elements\Renderer;

/**
 * WooCommerce draws its own parts, so its extensions and payment methods keep working.
 */
final class Shop {

	/**
	 * Connects with WooCommerce.
	 */
	public static function boot(): void {
		add_action(
			'after_setup_theme',
			static function (): void {
				if ( ! class_exists( 'WooCommerce' ) || current_theme_supports( 'woocommerce' ) ) {
					return;
				}
				foreach ( array( 'woocommerce', 'wc-product-gallery-zoom', 'wc-product-gallery-lightbox', 'wc-product-gallery-slider' ) as $feature ) {
					add_theme_support( $feature );
				}
			},
			99
		);
		add_filter(
			'woocommerce_add_to_cart_fragments',
			static function ( array $parts ): array {
				$parts['.wob-cart-count'] = self::count();
				return $parts;
			}
		);
	}

	/**
	 * Number of products in the cart.
	 */
	private static function count(): string {
		$cart = function_exists( 'WC' ) ? WC()->cart : null;
		return '<span class="wob-cart-count">' . ( $cart ? (int) $cart->get_cart_contents_count() : 0 ) . '</span>';
	}

	/**
	 * Keeps what a function of WooCommerce prints.
	 *
	 * @param callable $draw Function.
	 */
	private static function printed( callable $draw ): string {
		ob_start();
		$draw();
		return trim( (string) ob_get_clean() );
	}

	/**
	 * Draws a part of a product.
	 *
	 * @param Element $el Element.
	 */
	public static function draw_product( Element $el ): string {
		global $product;
		$found = wc_get_product( get_the_ID() );
		if ( ! $found && $el->editing() ) {
			$found = wc_get_products( array( 'limit' => 1 ) )[0] ?? null;
		}
		if ( ! $found instanceof \WC_Product ) {
			return '';
		}
		$before  = $product;
		$product = $found; // phpcs:ignore WordPress.WP.GlobalVariablesOverride, WordPress.NamingConventions.PrefixAllGlobals
		$part    = $el->attrs['part'];
		$text    = array(
			'excerpt' => $found->get_short_description( 'edit' ),
			'tabs'    => $found->get_description( 'edit' ),
		);
		// These two pass through the filters of other plugins.
		$html = Renderer::$safe && isset( $text[ $part ] ) ? wp_kses_post( wpautop( Tree::readable( $text[ $part ] ) ) ) : match ( $part ) {
			'title'   => '<h1 class="wob-heading">' . esc_html( $found->get_name() ) . '</h1>',
			'price'   => '<p class="price">' . $found->get_price_html() . '</p>',
			'add'     => is_singular( 'product' ) && get_queried_object_id() === $found->get_id() ? self::printed( 'woocommerce_template_single_add_to_cart' ) : self::printed( 'woocommerce_template_loop_add_to_cart' ),
			'gallery' => self::printed( 'woocommerce_show_product_images' ),
			'rating'  => wc_review_ratings_enabled() ? wc_get_rating_html( (float) $found->get_average_rating(), $found->get_rating_count() ) : '',
			'excerpt' => self::printed( 'woocommerce_template_single_excerpt' ),
			'meta'    => self::printed( 'woocommerce_template_single_meta' ),
			'stock'   => wc_get_stock_html( $found ),
			'tabs'    => self::printed( 'woocommerce_output_product_data_tabs' ),
			'related' => self::printed( 'woocommerce_output_related_products' ),
			default   => '',
		};
		$product = $before; // phpcs:ignore WordPress.WP.GlobalVariablesOverride, WordPress.NamingConventions.PrefixAllGlobals
		if ( in_array( $part, array( 'gallery', 'tabs' ), true ) ) {
			if ( $el->editing() ) {
				// WooCommerce hides the pictures until its script runs, and here it does not run.
				$html = str_replace( 'opacity: 0;', '', $html );
			} else {
				self::scripts();
			}
		}
		return '' === $html ? '' : '<div' . $el->attrs( array( 'class' => 'woocommerce product is-' . $part ) ) . '>' . $html . '</div>';
	}

	/**
	 * Loads what the pictures and the tabs need. WooCommerce takes it away in block themes, where the page is
	 * drawn before "wp_enqueue_scripts", so its own blocks also ask for it again after that.
	 */
	public static function scripts(): void {
		if ( ! did_action( 'wp_enqueue_scripts' ) ) {
			add_action( 'wp_enqueue_scripts', array( self::class, 'scripts' ), 20 );
			return;
		}
		foreach ( array(
			'zoom'     => 'wc-zoom',
			'slider'   => 'wc-flexslider',
			'lightbox' => 'wc-photoswipe-ui-default',
		) as $feature => $script ) {
			if ( current_theme_supports( "wc-product-gallery-$feature" ) ) {
				wp_enqueue_script( $script );
			}
		}
		if ( current_theme_supports( 'wc-product-gallery-lightbox' ) ) {
			wp_enqueue_style( 'photoswipe-default-skin' );
			add_action( 'wp_footer', 'woocommerce_photoswipe' );
		}
		wp_enqueue_script( 'wc-single-product' );
	}

	/**
	 * Draws one of the pages of the shop.
	 *
	 * @param Element $el Element.
	 */
	public static function draw_page( Element $el ): string {
		$part = $el->attrs['part'];
		if ( 'cart-link' === $part ) {
			if ( ! $el->editing() ) {
				// The number is right even if the page is stored in a cache.
				wp_enqueue_script( 'wc-cart-fragments' );
			}
			return '<div' . $el->attrs() . '><a class="wob-cart-link" href="' . esc_url( wc_get_cart_url() ) . '" aria-label="' . esc_attr__( 'Cart', 'wp-open-builder' ) . '">' . $el->icon( 'shopping-cart' ) . self::count() . '</a></div>';
		}
		if ( ( $el->editing() || Renderer::$safe ) && 'notices' !== $part ) {
			// These pages depend on the visitor. A sample is safer than the cart of who is editing.
			$names = array(
				'cart'     => __( 'Here goes the cart', 'wp-open-builder' ),
				'checkout' => __( 'Here goes the checkout', 'wp-open-builder' ),
				'account'  => __( 'Here goes the customer account', 'wp-open-builder' ),
			);
			return '<div' . $el->attrs( array( 'class' => 'wob-placeholder' ) ) . '>' . esc_html( $names[ $part ] ?? '' ) . '</div>';
		}
		$html = match ( $part ) {
			'cart'     => do_shortcode( '[woocommerce_cart]' ),
			'checkout' => do_shortcode( '[woocommerce_checkout]' ),
			'account'  => do_shortcode( '[woocommerce_my_account]' ),
			'notices'  => self::printed( 'woocommerce_output_all_notices' ),
			default    => '',
		};
		return '' === $html ? '' : '<div' . $el->attrs( array( 'class' => 'is-' . $part ) ) . '>' . $html . '</div>';
	}
}
