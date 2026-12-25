<?php
/**
 * Menus and breadcrumbs.
 *
 * @package WPOpenBuilder
 */

namespace WPOpenBuilder\Site;

use WPOpenBuilder\Document\Store;
use WPOpenBuilder\Elements\Element;

/**
 * The menu opens on phones with the popover of the browser, without scripts.
 */
final class Navigation {

	/**
	 * Draws a menu.
	 *
	 * @param Element $el Element.
	 */
	public static function draw( Element $el ): string {
		$panels = array();
		foreach ( $el->attrs['mega'] ?? array() as $row ) {
			$component = Store::by_ref( 'wob_component', (string) ( $row['component'] ?? '' ) );
			if ( $component && ! empty( $row['item'] ) ) {
				$panels[ mb_strtolower( trim( $row['item'] ) ) ] = $component;
			}
		}
		$has   = static fn( \WP_Post $item, int $depth ): int => 0 === $depth ? ( $panels[ mb_strtolower( trim( $item->title ?? '' ) ) ] ?? 0 ) : 0;
		$class = static function ( array $classes, \WP_Post $item, mixed $args, int $depth = 0 ) use ( $has ): array {
			$kept = array_intersect( $classes, array( 'menu-item-has-children', 'current-menu-item', 'current-menu-ancestor' ) );
			return $has( $item, $depth ) ? array_merge( $kept, array( 'has-mega' ) ) : $kept;
		};
		$panel = static function ( string $html, \WP_Post $item, int $depth ) use ( $has ): string {
			$component = $has( $item, $depth );
			return $component ? $html . '<div class="wob-mega">' . Frontend::component( $component ) . '</div>' : $html;
		};
		add_filter( 'nav_menu_css_class', $class, 99, 4 );
		add_filter( 'walker_nav_menu_start_el', $panel, 10, 3 );
		add_filter( 'nav_menu_item_id', '__return_empty_string', 99 );

		$menu  = (int) $el->attrs['menu'];
		$menu  = $menu ? $menu : (int) ( wp_get_nav_menus()[0]->term_id ?? 0 );
		$items = $menu ? (string) wp_nav_menu(
			array(
				'menu'        => $menu,
				'container'   => false,
				'items_wrap'  => '%3$s',
				'echo'        => false,
				'fallback_cb' => false,
			)
		) : '';
		if ( '' === $items ) {
			$items = (string) wp_list_pages(
				array(
					'echo'     => false,
					'title_li' => '',
					'depth'    => 1,
					'number'   => 6,
				)
			);
		}
		remove_filter( 'nav_menu_css_class', $class, 99 );
		remove_filter( 'walker_nav_menu_start_el', $panel, 10 );
		remove_filter( 'nav_menu_item_id', '__return_empty_string', 99 );
		if ( '' === $items ) {
			return '';
		}

		$id   = 'wob-menu-' . $el->id;
		$open = 'never' === $el->attrs['collapse'] ? '' : '<button type="button" class="wob-menu-toggle" popovertarget="' . esc_attr( $id ) . '" aria-label="' . esc_attr__( 'Open the menu', 'wp-open-builder' ) . '">' . $el->icon( 'menu' ) . '</button>';
		$shut = '' === $open ? '' : '<li class="wob-menu-shut"><button type="button" class="wob-menu-close" popovertarget="' . esc_attr( $id ) . '" popovertargetaction="hide" aria-label="' . esc_attr__( 'Close the menu', 'wp-open-builder' ) . '">' . $el->icon( 'x' ) . '</button></li>';
		return '<nav' . $el->attrs(
			array(
				'class'      => 'is-' . $el->attrs['collapse'],
				'aria-label' => '' === $el->attrs['label'] ? __( 'Main', 'wp-open-builder' ) : $el->attrs['label'],
			)
		) . '>' . $open . '<ul id="' . esc_attr( $id ) . '" class="wob-menu-list"' . ( '' === $open ? '' : ' popover' ) . '>' . $shut . $items . '</ul></nav>';
	}

	/**
	 * From the home page to where the visitor is.
	 *
	 * @param string $home Text for the home page.
	 * @return array{string, string}[] Text and address.
	 */
	public static function trail( string $home ): array {
		$trail  = array( array( $home, home_url( '/' ) ) );
		$object = get_queried_object();
		$terms  = static function ( \WP_Term $term ) use ( &$trail ): void {
			foreach ( array_reverse( get_ancestors( $term->term_id, $term->taxonomy, 'taxonomy' ) ) as $id ) {
				$parent = get_term( $id );
				if ( $parent instanceof \WP_Term ) {
					$trail[] = array( $parent->name, self::term_link( $parent ) );
				}
			}
			$trail[] = array( $term->name, self::term_link( $term ) );
		};
		$archive = static function ( string $type ) use ( &$trail ): void {
			$page = 'post' === $type ? (int) get_option( 'page_for_posts' ) : ( 'product' === $type && function_exists( 'wc_get_page_id' ) ? (int) wc_get_page_id( 'shop' ) : 0 );
			$url  = $page > 0 ? get_permalink( $page ) : ( 'post' === $type ? '' : get_post_type_archive_link( $type ) );
			if ( $url ) {
				$trail[] = array( $page > 0 ? get_the_title( $page ) : (string) post_type_archive_title( '', false ), $url );
			}
		};
		if ( is_front_page() ) {
			return $trail;
		}
		$post = get_post();
		if ( is_search() ) {
			/* translators: %s: words that the visitor searched. */
			$trail[] = array( sprintf( __( 'Search: %s', 'wp-open-builder' ), get_search_query( false ) ), '' );
		} elseif ( is_404() ) {
			$trail[] = array( __( 'Not found', 'wp-open-builder' ), '' );
		} elseif ( $object instanceof \WP_Term ) {
			$archive( (string) ( get_taxonomy( $object->taxonomy )->object_type[0] ?? 'post' ) );
			$terms( $object );
		} elseif ( is_post_type_archive() ) {
			$trail[] = array( (string) post_type_archive_title( '', false ), '' );
		} elseif ( is_archive() ) {
			$trail[] = array( wp_strip_all_tags( get_the_archive_title() ), '' );
		} elseif ( $post ) {
			if ( ! is_post_type_hierarchical( $post->post_type ) ) {
				$archive( $post->post_type );
				$list = get_the_terms( $post, 'product' === $post->post_type ? 'product_cat' : 'category' );
				if ( is_array( $list ) && $list ) {
					$terms( $list[0] );
				}
			}
			foreach ( array_reverse( get_post_ancestors( $post ) ) as $id ) {
				$trail[] = array( get_the_title( $id ), (string) get_permalink( $id ) );
			}
			$trail[] = array( get_the_title( $post ), (string) get_permalink( $post ) );
		}
		return array_map( static fn( array $item ): array => array( html_entity_decode( wp_strip_all_tags( $item[0] ), ENT_QUOTES ), $item[1] ), $trail );
	}

	/**
	 * Address of a term.
	 *
	 * @param \WP_Term $term Term.
	 */
	private static function term_link( \WP_Term $term ): string {
		$link = get_term_link( $term );
		return is_string( $link ) ? $link : '';
	}
}
