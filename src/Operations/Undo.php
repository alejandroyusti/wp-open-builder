<?php
/**
 * The way back of each kind of change.
 *
 * @package WPOpenBuilder
 */

namespace WPOpenBuilder\Operations;

use WPOpenBuilder\Ai\Destinations;
use WPOpenBuilder\Code\Files;
use WPOpenBuilder\Code\Snippets;
use WPOpenBuilder\Design\Classes;
use WPOpenBuilder\Document\Revision;
use WPOpenBuilder\Document\Store;
use WPOpenBuilder\Document\Tree;
use WPOpenBuilder\Document\Usage;
use WPOpenBuilder\Settings;
use WPOpenBuilder\Styles\Sheet;

/**
 * An operation keeps here how things were before it touched them.
 */
final class Undo {

	private const FIELDS = array( 'post_title', 'post_content', 'post_excerpt', 'post_status', 'post_name', 'post_parent', 'menu_order', 'post_date', 'post_date_gmt', 'comment_status' );

	/** Options that an operation can change and restore. */
	public const OPTIONS = array( 'blogname', 'blogdescription', 'show_on_front', 'page_on_front', 'page_for_posts', 'posts_per_page', 'timezone_string', 'date_format', 'time_format', 'start_of_week', 'default_comment_status', 'blog_public', 'site_icon' );

	/**
	 * Photo of an entry before changing it.
	 *
	 * @param int $id Entry.
	 */
	public static function post( int $id ): array {
		$post = get_post( $id, ARRAY_A );
		if ( ! $post ) {
			return array();
		}
		$terms = array();
		foreach ( get_object_taxonomies( $post['post_type'] ) as $taxonomy ) {
			$ids = wp_get_object_terms( $id, $taxonomy, array( 'fields' => 'ids' ) );
			if ( is_array( $ids ) && $ids ) {
				$terms[ $taxonomy ] = $ids;
			}
		}
		return array(
			'kind'   => 'post',
			'id'     => $id,
			'fields' => array_intersect_key( $post, array_flip( self::FIELDS ) ),
			'meta'   => array(
				'_wob_version'      => get_post_meta( $id, '_wob_version', true ),
				'_wob_settings'     => get_post_meta( $id, '_wob_settings', true ),
				'_thumbnail_id'     => get_post_meta( $id, '_thumbnail_id', true ),
				'_wp_page_template' => get_post_meta( $id, '_wp_page_template', true ),
			),
			'terms'  => $terms,
		);
	}

	/**
	 * Adds to the photo how the entry was left, to notice later changes.
	 *
	 * @param array $undo Photo.
	 */
	public static function sealed( array $undo ): array {
		return isset( $undo['id'] ) ? $undo + array( 'after' => Revision::token( (int) $undo['id'] ) ) : $undo;
	}

	/**
	 * Photo of an option.
	 *
	 * @param string $name  Option.
	 * @param mixed  $after Value that it is about to have.
	 */
	public static function option( string $name, mixed $after ): array {
		return array(
			'kind'   => 'option',
			'name'   => $name,
			'before' => get_option( $name, null ),
			// WordPress cleans the value when it saves it.
			'after'  => sanitize_option( $name, $after ),
		);
	}

	/**
	 * Photo of our settings, only of the ones that change. The others may be changed later by a person.
	 *
	 * @param array $after Values that they are about to have.
	 */
	public static function settings( array $after ): array {
		return array(
			'kind'   => 'settings',
			'before' => array_intersect_key( Settings::get(), $after ),
			'after'  => $after,
		);
	}

	/**
	 * Says what was changed later and would be lost, or an empty string.
	 *
	 * @param array $undo Photo.
	 */
	private static function changed_later( array $undo ): string {
		if ( ! isset( $undo['after'] ) ) {
			return '';
		}
		$id = (int) ( $undo['id'] ?? 0 );
		return match ( $undo['kind'] ) {
			'post', 'installed' => get_post( $id ) && Revision::token( $id ) !== $undo['after'] ? get_the_title( $id ) : '',
			// An option can come back from the database as text.
			'option'            => wp_json_encode( map_deep( get_option( $undo['name'], null ), 'strval' ) ) !== wp_json_encode( map_deep( $undo['after'], 'strval' ) ) ? $undo['name'] : '',
			// phpcs:ignore Universal.Operators.StrictComparisons -- The order of the keys does not matter.
			'settings'          => array_intersect_key( Settings::get(), $undo['after'] ) != $undo['after'] ? __( 'Settings', 'wp-open-builder' ) : '',
			default             => '',
		};
	}

	/**
	 * Addresses where the forms of what comes back would send data.
	 *
	 * @param array $undo Photo.
	 * @return string[]
	 */
	public static function destinations( array $undo ): array {
		$out = Destinations::in( Tree::parse( (string) ( $undo['fields']['post_content'] ?? '' ) ) );
		foreach ( $undo['items'] ?? array() as $item ) {
			$out = array_merge( $out, self::destinations( $item ) );
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * Goes back.
	 *
	 * @param array $undo  Photo.
	 * @param bool  $force Whether to ignore later changes.
	 * @return true|\WP_Error
	 */
	public static function apply( array $undo, bool $force = false ): true|\WP_Error {
		$id = (int) ( $undo['id'] ?? 0 );
		switch ( $undo['kind'] ?? '' ) {
			case 'many':
				// Finds the conflicts before touching anything, so it is never left half undone.
				foreach ( $force ? array() : $undo['items'] as $item ) {
					$changed = self::changed_later( $item );
					if ( '' !== $changed ) {
						/* translators: %s: title. */
						return new \WP_Error( 'conflict', sprintf( __( 'There were later changes on "%s". If you undo this, you will lose them too.', 'wp-open-builder' ), $changed ), array( 'status' => 409 ) );
					}
				}
				foreach ( array_reverse( $undo['items'] ) as $item ) {
					$done = self::apply( $item, $force );
					if ( is_wp_error( $done ) ) {
						return $done;
					}
				}
				return true;

			case 'post':
				if ( ! get_post( $id ) ) {
					return new \WP_Error( 'missing', __( 'The entry no longer exists.', 'wp-open-builder' ), array( 'status' => 404 ) );
				}
				if ( ! $force && isset( $undo['after'] ) && Revision::token( $id ) !== $undo['after'] ) {
					return new \WP_Error( 'conflict', __( 'There were later changes on this entry. If you undo this, you will lose them too.', 'wp-open-builder' ), array( 'status' => 409 ) );
				}
				foreach ( $undo['meta'] as $key => $value ) {
					if ( '' === $value ) {
						delete_post_meta( $id, $key );
					} else {
						update_post_meta( $id, $key, wp_slash( $value ) );
					}
				}
				Revision::claim( $id, null );
				$saved = Store::without_kses( static fn() => wp_update_post( wp_slash( array( 'ID' => $id ) + $undo['fields'] + array( 'edit_date' => true ) ), true ) );
				if ( is_wp_error( $saved ) ) {
					return $saved;
				}
				foreach ( $undo['terms'] as $taxonomy => $terms ) {
					wp_set_object_terms( $id, array_map( 'intval', $terms ), $taxonomy );
				}
				if ( 'wob_class' === get_post_type( $id ) ) {
					Classes::refresh( (string) get_post_field( 'post_name', $id ) );
				} elseif ( 'wob_variables' === get_post_type( $id ) ) {
					Sheet::reset_design();
				} elseif ( Store::is_document( $id ) ) {
					Usage::refresh( $id, Tree::parse( $undo['fields']['post_content'] ) );
				}
				Sheet::reset( $id );
				return true;

			case 'installed':
				// What a package brought leaves without a trace, trash included.
				if ( ! get_post( $id ) ) {
					return true;
				}
				if ( ! $force && isset( $undo['after'] ) && Revision::token( $id ) !== $undo['after'] ) {
					/* translators: %s: title. */
					return new \WP_Error( 'conflict', sprintf( __( '"%s" was changed after installing the package. If you undo it, you will lose those changes too.', 'wp-open-builder' ), get_the_title( $id ) ), array( 'status' => 409 ) );
				}
				if ( 'attachment' === get_post_type( $id ) ) {
					wp_delete_attachment( $id, true );
					return true;
				}
				Usage::forget( $id );
				Sheet::reset( $id );
				$class = 'wob_class' === get_post_type( $id ) ? (string) get_post_field( 'post_name', $id ) : '';
				wp_delete_post( $id, true );
				if ( '' !== $class ) {
					Classes::refresh( $class );
				}
				Sheet::reset_design();
				return true;

			case 'file':
				$folder = wp_get_font_dir();
				$path   = $folder['path'] . '/' . sanitize_file_name( $undo['name'] );
				if ( is_file( $path ) ) {
					wp_delete_file( $path );
				}
				return true;

			case 'created':
				wp_trash_post( $id );
				if ( 'wob_class' === get_post_type( $id ) ) {
					Classes::refresh( (string) get_post_meta( $id, '_wp_desired_post_slug', true ) );
				}
				Sheet::reset_design();
				return true;

			case 'trashed':
				wp_untrash_post( $id );
				wp_update_post(
					array(
						'ID'          => $id,
						'post_status' => $undo['status'] ?? 'draft',
					)
				);
				Classes::refresh( (string) get_post_field( 'post_name', $id ) );
				return true;

			case 'option':
				if ( ! in_array( $undo['name'], self::OPTIONS, true ) ) {
					break;
				}
				null === $undo['before'] ? delete_option( $undo['name'] ) : update_option( $undo['name'], $undo['before'] );
				return true;

			case 'settings':
				Settings::update( $undo['before'] );
				Sheet::reset_design();
				return true;

			case 'term':
				$done = wp_update_term( $id, $undo['taxonomy'], wp_slash( $undo['fields'] ) );
				return is_wp_error( $done ) ? $done : true;

			case 'term_created':
				wp_delete_term( $id, $undo['taxonomy'] );
				return true;

			case 'comment':
				wp_set_comment_status( $id, $undo['status'] );
				return true;

			case 'plugin':
				require_once ABSPATH . 'wp-admin/includes/plugin.php';
				if ( $undo['active'] ) {
					$done = activate_plugin( $undo['file'] );
					return is_wp_error( $done ) ? $done : true;
				}
				deactivate_plugins( $undo['file'] );
				return true;

			case 'theme':
				switch_theme( $undo['stylesheet'] );
				return true;

			case 'product':
				$product = function_exists( 'wc_get_product' ) ? wc_get_product( $id ) : false;
				if ( ! $product ) {
					break;
				}
				$problem = Products::apply( $product, $undo['props'] );
				if ( $problem ) {
					return $problem;
				}
				$product->save();
				return true;

			case 'menu':
				return Menus::restore( $undo );

			case 'snippet':
				if ( ! $undo['before'] ) {
					Snippets::trash( $id );
					return true;
				}
				wp_untrash_post( $id );
				$done = Snippets::save( $id, $undo['before'] );
				return is_wp_error( $done ) ? $done : true;

			case 'code_file':
				return Files::restore( $undo['file'], $undo['before'] );
		}
		return new \WP_Error( 'cannot_undo', __( 'This change has no way back.', 'wp-open-builder' ), array( 'status' => 400 ) );
	}
}
