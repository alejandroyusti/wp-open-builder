<?php
/**
 * What each person can do with the builder.
 *
 * @package WPOpenBuilder
 */

namespace WPOpenBuilder;

use WPOpenBuilder\Document\Store;
use WPOpenBuilder\Document\Tree;
use WPOpenBuilder\Elements\Registry;

/**
 * Adds to the WordPress permissions, never replaces them.
 */
final class Access {

	/** Controls that hold content. The rest is design. */
	private const CONTENT = array( 'text', 'textarea', 'richtext', 'image', 'gallery', 'link', 'url', 'items' );

	/**
	 * Mode of the current user: full, content or none.
	 */
	public static function mode(): string {
		if ( current_user_can( 'manage_options' ) ) {
			return 'full';
		}
		$roles = (array) Settings::get( 'roles' );
		$modes = array_intersect_key( $roles, array_flip( wp_get_current_user()->roles ) );
		foreach ( array( 'full', 'content' ) as $mode ) {
			if ( in_array( $mode, $modes, true ) ) {
				return $mode;
			}
		}
		return 'none';
	}

	/**
	 * Whether the user can change the design of the whole site: templates, components, classes and variables.
	 */
	public static function can_design(): bool {
		return 'full' === self::mode() && current_user_can( 'edit_others_pages' ) && current_user_can( 'publish_pages' );
	}

	/**
	 * Whether the user can open a document in the builder.
	 *
	 * @param int $id Entry.
	 */
	public static function can_edit( int $id ): bool {
		$type = get_post_type( $id );
		if ( ! $type || ! in_array( $type, Store::types(), true ) || 'none' === self::mode() ) {
			return false;
		}
		return in_array( $type, Store::OWN_TYPES, true ) ? self::can_design() : current_user_can( 'edit_post', $id );
	}

	/**
	 * Checks that only content changed, for users who cannot touch the design.
	 *
	 * @param array $before Stored nodes.
	 * @param array $after  New nodes.
	 * @return true|\WP_Error
	 */
	public static function only_content( array $before, array $after ): true|\WP_Error {
		$old = Tree::index( $before );
		$new = Tree::index( $after );
		$ok  = array_keys( $old ) === array_keys( $new );
		foreach ( $ok ? $new : array() as $id => $item ) {
			$previous = $old[ $id ];
			if ( $item['parent'] !== $previous['parent'] || $item['node']['type'] !== $previous['node']['type'] ) {
				$ok = false;
				break;
			}
			$content = self::content_controls( $item['node']['type'] );
			$sorted = static function ( array $attrs ) use ( $content ): array {
				$attrs = Tree::without_empty( array_diff_key( $attrs, $content ) );
				ksort( $attrs );
				return $attrs;
			};
			// phpcs:ignore Universal.Operators.StrictComparisons
			if ( $sorted( $item['node']['attrs'] ) != $sorted( $previous['node']['attrs'] ) ) {
				$ok = false;
				break;
			}
		}
		return $ok ? true : new \WP_Error( 'content_only', __( 'Your role can change texts, images and links, but not the design.', 'wp-open-builder' ), array( 'status' => 403 ) );
	}

	/**
	 * Attributes of an element that hold content, as keys. Where a form sends its data is not content.
	 *
	 * @param string $type Block name.
	 */
	public static function content_controls( string $type ): array {
		return array_filter( Registry::controls( $type ), static fn( array $control ): bool => in_array( $control['type'], self::CONTENT, true ) && empty( $control['design'] ) );
	}

	/**
	 * Closes the other doors: the block editor, REST and XML-RPC also reach the content of an entry.
	 */
	public static function boot(): void {
		add_filter(
			'wp_insert_post_data',
			static function ( array $data, array $given ): array {
				$id = (int) ( $given['ID'] ?? 0 );
				if ( $id && ! Store::is_saving() && is_user_logged_in() && 'full' !== self::mode() && Store::is_document( $id ) ) {
					$data['post_content'] = wp_slash( (string) get_post_field( 'post_content', $id, 'raw' ) );
				}
				return $data;
			},
			99,
			2
		);
	}
}
