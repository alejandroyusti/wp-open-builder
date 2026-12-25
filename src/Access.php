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
		// With a repeated id, one of the two would stay out of the comparison.
		$ok = array_keys( $old ) === array_keys( $new ) && count( $new ) === self::count( $after );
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
	 * How many elements there are.
	 *
	 * @param array $nodes Nodes.
	 */
	private static function count( array $nodes ): int {
		return array_sum( array_map( static fn( array $node ): int => 1 + self::count( $node['children'] ?? array() ), $nodes ) );
	}

	/**
	 * Takes away the elements of the builder that were not there, leaving their text.
	 *
	 * @param string $content New content.
	 * @param string $stored  Content that the entry had.
	 */
	private static function without_new_elements( string $content, string $stored ): string {
		$pattern = '#<!--\s*' . str_replace( 'wp:', '/?wp:', Registry::pattern() ) . '.*?-->#s';
		do {
			$before  = $content;
			$content = preg_replace_callback( $pattern, static fn( array $found ): string => str_contains( $stored, $found[0] ) ? $found[0] : '', $content );
			if ( null === $content ) {
				// Too long to look at. Nothing changes.
				return $stored;
			}
			// What is left of one piece could make another one.
		} while ( $before !== $content );
		return $content;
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
		$limited = static fn(): bool => ! Store::is_saving() && is_user_logged_in() && 'full' !== self::mode();
		$content = static function ( array $data, array $given ) use ( $limited ): array {
			if ( ! $limited() ) {
				return $data;
			}
			// A copy of the history follows the rules of its entry.
			$id     = (int) ( 'revision' === $data['post_type'] ? $data['post_parent'] : $given['ID'] ?? 0 );
			$stored = $id ? wp_slash( (string) get_post_field( 'post_content', $id, 'raw' ) ) : '';

			$data['post_content'] = $id && Store::is_document( $id ) ? $stored : self::without_new_elements( $data['post_content'], $stored );
			return $data;
		};
		add_filter( 'wp_insert_post_data', $content, 99, 2 );
		// The description of a file is content too, and WordPress has another name for it.
		add_filter( 'wp_insert_attachment_data', $content, 99, 2 );
		// The settings of a page have their own operation. Here they can only be copied to its history.
		$settings = static function ( mixed $check, int $id, string $key, mixed $value ) use ( $limited ): mixed {
			if ( '_wob_settings' !== $key || ! $limited() ) {
				return $check;
			}
			$parent = wp_is_post_revision( $id );
			$stored = get_post_meta( $parent ? $parent : $id, $key, true );
			return ( $stored ? $stored : array() ) === $value ? $check : false;
		};
		add_filter( 'add_post_metadata', $settings, 99, 4 );
		add_filter( 'update_post_metadata', $settings, 99, 4 );
		// WordPress also takes the settings of the page from the browser when it keeps a draft, and from there to the page.
		add_action(
			'wp_creating_autosave',
			static function ( array $copy ) use ( $limited ): void {
				if ( $limited() ) {
					$settings = get_post_meta( (int) $copy['post_parent'], '_wob_settings', true );
					update_metadata( 'post', (int) $copy['ID'], '_wob_settings', wp_slash( $settings ? $settings : array() ) );
				}
			},
			99
		);
		$skip = static fn( array $keys ): array => array_diff( $keys, array( '_wob_settings' ) );
		add_action(
			'wp_restore_post_revision',
			static function () use ( $skip ): void {
				if ( 'full' !== self::mode() ) {
					add_filter( 'wp_post_revision_meta_keys', $skip );
				}
			},
			1
		);
		add_action(
			'wp_restore_post_revision',
			static function () use ( $skip ): void {
				remove_filter( 'wp_post_revision_meta_keys', $skip );
			},
			99
		);
	}
}
