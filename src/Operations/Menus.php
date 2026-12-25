<?php
/**
 * Navigation menus of WordPress.
 *
 * @package WPOpenBuilder
 */

namespace WPOpenBuilder\Operations;

/**
 * Reads and writes a menu as a tree, which is how people think of it.
 */
final class Menus {

	/**
	 * Every menu, with the places where the theme shows it.
	 */
	public static function all(): array {
		$places = array();
		foreach ( get_nav_menu_locations() as $location => $menu_id ) {
			$places[ $menu_id ][] = $location;
		}
		return array_map(
			static fn( \WP_Term $menu ): array => array(
				'id'        => $menu->term_id,
				'name'      => $menu->name,
				'locations' => $places[ $menu->term_id ] ?? array(),
				'items'     => self::tree( $menu->term_id ),
			),
			array_values( wp_get_nav_menus() )
		);
	}

	/**
	 * Items of a menu.
	 *
	 * @param int $menu_id Menu.
	 */
	public static function tree( int $menu_id ): array {
		$children = array();
		foreach ( wp_get_nav_menu_items( $menu_id ) ?: array() as $item ) {
			$children[ (int) $item->menu_item_parent ][] = $item;
		}
		$branch = static function ( int $menu_parent ) use ( &$branch, $children ): array {
			$out = array();
			foreach ( $children[ $menu_parent ] ?? array() as $item ) {
				$out[] = array_filter(
					array(
						'label'    => $item->title,
						'type'     => $item->type,
						'object'   => 'custom' === $item->type ? '' : $item->object,
						'objectId' => 'custom' === $item->type ? 0 : (int) $item->object_id,
						'url'      => 'custom' === $item->type ? $item->url : '',
						'newTab'   => '_blank' === $item->target,
						'items'    => $branch( $item->ID ),
					)
				);
			}
			return $out;
		};
		return $branch( 0 );
	}

	/**
	 * Replaces the items of a menu.
	 *
	 * @param int   $menu_id Menu.
	 * @param array $items   Tree.
	 */
	public static function write( int $menu_id, array $items ): void {
		foreach ( wp_get_nav_menu_items( $menu_id, array( 'post_status' => 'any' ) ) ?: array() as $old ) {
			wp_delete_post( $old->ID, true );
		}
		$position = 0;
		$add      = static function ( array $list, int $menu_parent, int $depth ) use ( &$add, &$position, $menu_id ): void {
			foreach ( $list as $item ) {
				if ( ! is_array( $item ) || $depth > 5 || ++$position > 500 ) {
					continue;
				}
				$object = (int) ( $item['objectId'] ?? 0 );
				$type   = $object ? ( taxonomy_exists( (string) ( $item['object'] ?? '' ) ) ? 'taxonomy' : 'post_type' ) : 'custom';
				$id     = wp_update_nav_menu_item(
					$menu_id,
					0,
					wp_slash(
						array(
							'menu-item-title'     => sanitize_text_field( (string) ( $item['label'] ?? '' ) ),
							'menu-item-type'      => $type,
							'menu-item-object'    => 'custom' === $type ? 'custom' : ( 'post_type' === $type ? (string) get_post_type( $object ) : sanitize_key( $item['object'] ) ),
							'menu-item-object-id' => $object,
							'menu-item-url'       => 'custom' === $type ? esc_url_raw( (string) ( $item['url'] ?? '' ) ) : '',
							'menu-item-target'    => empty( $item['newTab'] ) ? '' : '_blank',
							'menu-item-parent-id' => $menu_parent,
							'menu-item-position'  => $position,
							'menu-item-status'    => 'publish',
						)
					)
				);
				if ( ! is_wp_error( $id ) ) {
					$add( is_array( $item['items'] ?? null ) ? $item['items'] : array(), $id, $depth + 1 );
				}
			}
		};
		$add( $items, 0, 0 );
	}

	/**
	 * Puts a menu back as it was.
	 *
	 * @param array $undo What was stored before the change.
	 */
	public static function restore( array $undo ): true {
		if ( ! empty( $undo['created'] ) ) {
			wp_delete_nav_menu( (int) $undo['id'] );
			return true;
		}
		wp_update_nav_menu_object( (int) $undo['id'], array( 'menu-name' => wp_slash( $undo['name'] ) ) );
		self::write( (int) $undo['id'], $undo['items'] );
		set_theme_mod( 'nav_menu_locations', $undo['locations'] );
		return true;
	}
}
