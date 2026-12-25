<?php
/**
 * Content that comes from WordPress instead of being written in the element.
 *
 * @package WPOpenBuilder
 */

namespace WPOpenBuilder\Elements;

use WPOpenBuilder\Ai\Mask;

/**
 * Each source returns text, or an image as id and url. The element decides how to use it.
 */
final class Dynamic {

	/**
	 * The sources: label, group, type (text, image or url) and function.
	 *
	 * @return array<string, array>
	 */
	public static function sources(): array {
		$text    = static fn( string $label, string $group, callable $get, string $key = '' ): array => compact( 'label', 'group', 'get', 'key' ) + array( 'type' => 'text' );
		$url     = static fn( string $label, string $group, callable $get ): array => compact( 'label', 'group', 'get' ) + array( 'type' => 'url' );
		$image   = static fn( string $label, string $group, callable $get, string $key = '' ): array => compact( 'label', 'group', 'get', 'key' ) + array( 'type' => 'image' );
		$post    = __( 'This entry', 'wp-open-builder' );
		$author  = __( 'Author', 'wp-open-builder' );
		$site    = __( 'Site', 'wp-open-builder' );
		$archive = __( 'Archive and search', 'wp-open-builder' );
		$field   = __( 'Custom fields', 'wp-open-builder' );
		$name    = __( 'Field name', 'wp-open-builder' );

		$sources = array(
			'post.title'    => $text( __( 'Title', 'wp-open-builder' ), $post, static fn(): string => esc_html( wp_strip_all_tags( get_the_title() ) ) ),
			'post.excerpt'  => $text( __( 'Excerpt', 'wp-open-builder' ), $post, static fn(): string => wp_strip_all_tags( get_the_excerpt() ) ),
			'post.date'     => $text( __( 'Date', 'wp-open-builder' ), $post, static fn(): string => (string) get_the_date() ),
			'post.modified' => $text( __( 'Last change', 'wp-open-builder' ), $post, static fn(): string => (string) get_the_modified_date() ),
			'post.terms'    => $text( __( 'Categories or tags', 'wp-open-builder' ), $post, array( self::class, 'terms' ), __( 'Taxonomy, for example category', 'wp-open-builder' ) ),
			'post.comments' => $text( __( 'Number of comments', 'wp-open-builder' ), $post, static fn(): string => (string) get_comments_number() ),
			'post.url'      => $url( __( 'Link to the entry', 'wp-open-builder' ), $post, static fn(): string => (string) get_permalink() ),
			'post.image'    => $image( __( 'Featured image', 'wp-open-builder' ), $post, static fn(): array => self::attachment( (int) get_post_thumbnail_id() ) ),
			'author.name'   => $text( __( 'Name', 'wp-open-builder' ), $author, static fn(): string => esc_html( self::author( 'display_name' ) ) ),
			'author.bio'    => $text( __( 'Biography', 'wp-open-builder' ), $author, static fn(): string => wp_strip_all_tags( self::author( 'description' ) ) ),
			'author.url'    => $url( __( 'Entries of the author', 'wp-open-builder' ), $author, static fn(): string => get_author_posts_url( (int) get_post_field( 'post_author' ) ) ),
			'author.image'  => $image( __( 'Picture', 'wp-open-builder' ), $author, static fn(): array => array( 'url' => (string) get_avatar_url( (int) get_post_field( 'post_author' ), array( 'size' => 192 ) ) ) ),
			'site.name'     => $text( __( 'Site name', 'wp-open-builder' ), $site, static fn(): string => esc_html( get_bloginfo( 'name' ) ) ),
			'site.tagline'  => $text( __( 'Tagline', 'wp-open-builder' ), $site, static fn(): string => esc_html( get_bloginfo( 'description' ) ) ),
			'site.url'      => $url( __( 'Home page', 'wp-open-builder' ), $site, static fn(): string => home_url( '/' ) ),
			'site.logo'     => $image( __( 'Logo', 'wp-open-builder' ), $site, static fn(): array => self::attachment( (int) get_theme_mod( 'custom_logo' ) ) ),
			'site.year'     => $text( __( 'Current year', 'wp-open-builder' ), $site, static fn(): string => wp_date( 'Y' ) ?: '' ),
			'user.name'     => $text( __( 'Name of the visitor, if signed in', 'wp-open-builder' ), $site, static fn(): string => esc_html( wp_get_current_user()->display_name ) ),
			'archive.title' => $text( __( 'Title', 'wp-open-builder' ), $archive, static fn(): string => wp_strip_all_tags( is_search() ? get_search_query() : get_the_archive_title() ) ),
			'archive.text'  => $text( __( 'Description', 'wp-open-builder' ), $archive, static fn(): string => wp_strip_all_tags( get_the_archive_description() ) ),
			'field.text'    => $text( __( 'Custom field', 'wp-open-builder' ), $field, array( self::class, 'field' ), $name ),
			'field.image'   => $image( __( 'Custom field with an image', 'wp-open-builder' ), $field, array( self::class, 'field_image' ), $name ),
		);
		/**
		 * Adds sources of dynamic content.
		 *
		 * @param array $sources Each one has label, group, type (text, url or image) and get, a function that receives the key.
		 */
		return (array) apply_filters( 'wob_dynamic_sources', $sources ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
	}

	/**
	 * Replaces the attributes that have a source.
	 *
	 * @param array $attrs    Attributes.
	 * @param array $controls Controls of the element.
	 */
	public static function apply( array $attrs, array $controls ): array {
		foreach ( $attrs['dynamic'] ?? array() as $name => $binding ) {
			$source = self::sources()[ $binding['source'] ?? '' ] ?? null;
			$type   = $controls[ $name ]['type'] ?? '';
			// Where a form sends its data is chosen by a person, never by the data itself.
			if ( ! $source || '' === $type || ! empty( $controls[ $name ]['design'] ) ) {
				continue;
			}
			$value = $source['get']( (string) ( $binding['key'] ?? '' ) );
			if ( 'image' === $type ) {
				$value = 'image' === $source['type'] ? $value : array( 'url' => (string) $value );
				if ( ! empty( $value['url'] ) ) {
					$attrs[ $name ] = $value;
				}
				continue;
			}
			$value = is_array( $value ) ? (string) ( $value['url'] ?? '' ) : (string) $value;
			if ( 'link' === $type ) {
				$attrs[ $name ] = array( 'url' => $value ) + (array) ( $attrs[ $name ] ?? array() );
				continue;
			}
			// Text from fields can come from people without permission to write HTML.
			$value = wp_kses( $value, Sanitizer::INLINE );
			if ( '' === $value ) {
				$attrs[ $name ] = $binding['empty'] ?? '';
			} else {
				$attrs[ $name ] = ( $binding['before'] ?? '' ) . $value . ( $binding['after'] ?? '' );
			}
		}
		return $attrs;
	}

	/**
	 * Cleans the bindings.
	 *
	 * @param array $value Bindings by attribute.
	 */
	public static function clean( array $value ): array {
		$out = array();
		foreach ( $value as $name => $binding ) {
			if ( is_array( $binding ) && isset( self::sources()[ $binding['source'] ?? '' ] ) ) {
				$out[ (string) $name ] = array_filter(
					array(
						'source' => $binding['source'],
						'key'    => sanitize_text_field( (string) ( $binding['key'] ?? '' ) ),
						'before' => wp_kses( (string) ( $binding['before'] ?? '' ), Sanitizer::INLINE ),
						'after'  => wp_kses( (string) ( $binding['after'] ?? '' ), Sanitizer::INLINE ),
						'empty'  => wp_kses( (string) ( $binding['empty'] ?? '' ), Sanitizer::INLINE ),
					)
				);
			}
		}
		return $out;
	}

	/**
	 * Links to the terms of the entry.
	 *
	 * @param string $taxonomy Taxonomy.
	 */
	public static function terms( string $taxonomy ): string {
		$taxonomy = '' === $taxonomy ? 'category' : $taxonomy;
		if ( ! is_taxonomy_viewable( $taxonomy ) ) {
			return '';
		}
		$list = get_the_term_list( (int) get_the_ID(), $taxonomy, '', ', ' );
		return is_string( $list ) ? $list : '';
	}

	/**
	 * Text of a custom field, from ACF if it knows it.
	 *
	 * @param string $key Field name.
	 */
	public static function field( string $key ): string {
		$value = self::raw_field( $key );
		if ( is_array( $value ) ) {
			$value = implode( ', ', array_filter( $value, 'is_scalar' ) );
		}
		return is_scalar( $value ) ? (string) $value : '';
	}

	/**
	 * Image of a custom field: an attachment id, an address or an ACF image.
	 *
	 * @param string $key Field name.
	 */
	public static function field_image( string $key ): array {
		$value = self::raw_field( $key );
		if ( is_array( $value ) ) {
			$value = $value['ID'] ?? $value['id'] ?? $value['url'] ?? '';
		}
		return is_numeric( $value ) ? self::attachment( (int) $value ) : array( 'url' => is_string( $value ) ? $value : '' );
	}

	/**
	 * Value of a field, unless it is an internal one of WordPress or of a plugin.
	 *
	 * @param string $key Field name.
	 */
	private static function raw_field( string $key ): mixed {
		$post_id = (int) get_the_ID();
		if ( '' === $key || ! $post_id || is_protected_meta( $key, 'post' ) || ( Renderer::$safe && Mask::is_secret( $key ) ) ) {
			return '';
		}
		return function_exists( 'get_field' ) ? get_field( $key, $post_id, ! Renderer::$safe ) : get_post_meta( $post_id, $key, true );
	}

	/**
	 * Data of the author of the entry.
	 *
	 * @param string $key Field.
	 */
	private static function author( string $key ): string {
		return (string) get_the_author_meta( $key, (int) get_post_field( 'post_author' ) );
	}

	/**
	 * An attachment as an image value.
	 *
	 * @param int $id Attachment id.
	 */
	private static function attachment( int $id ): array {
		return $id ? array(
			'id'  => $id,
			'url' => (string) wp_get_attachment_image_url( $id, 'large' ),
		) : array();
	}
}
