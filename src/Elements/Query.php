<?php
/**
 * Which entries a listing shows.
 *
 * @package WPOpenBuilder
 */

namespace WPOpenBuilder\Elements;

/**
 * Turns the choices of the panel into a WordPress query, without letting anything private through.
 */
final class Query {

	/** Order options. */
	public const ORDER = array( 'date', 'modified', 'title', 'menu_order', 'comment_count', 'rand', 'price', 'popularity' );

	/**
	 * Cleans the choices.
	 *
	 * @param array $value Choices.
	 */
	public static function clean( array $value ): array {
		$terms = array();
		foreach ( is_array( $value['terms'] ?? null ) ? $value['terms'] : array() as $term ) {
			if ( is_string( $term ) && str_contains( $term, ':' ) ) {
				$terms[] = sanitize_text_field( $term );
			}
		}
		return array_filter(
			array(
				'source'   => 'current' === ( $value['source'] ?? '' ) ? 'current' : ( 'related' === ( $value['source'] ?? '' ) ? 'related' : '' ),
				'type'     => sanitize_key( (string) ( $value['type'] ?? '' ) ),
				'perPage'  => min( 100, absint( $value['perPage'] ?? 0 ) ),
				'offset'   => absint( $value['offset'] ?? 0 ),
				'orderBy'  => in_array( $value['orderBy'] ?? '', self::ORDER, true ) ? $value['orderBy'] : '',
				'order'    => 'asc' === strtolower( (string) ( $value['order'] ?? '' ) ) ? 'asc' : '',
				'terms'    => $terms,
				'include'  => wp_parse_id_list( $value['include'] ?? array() ),
				'exclude'  => wp_parse_id_list( $value['exclude'] ?? array() ),
				'author'   => absint( $value['author'] ?? 0 ),
				'search'   => sanitize_text_field( (string) ( $value['search'] ?? '' ) ),
				'onSale'   => ! empty( $value['onSale'] ),
				'featured' => ! empty( $value['featured'] ),
			)
		);
	}

	/**
	 * Runs the query.
	 *
	 * @param array  $choices Clean choices.
	 * @param string $id      Element id, so several listings can have their own page and filters.
	 */
	public static function run( array $choices, string $id ): \WP_Query {
		global $wp_query;
		if ( 'current' === ( $choices['source'] ?? '' ) && $wp_query instanceof \WP_Query && ! is_singular() && ! Renderer::$editing ) {
			return $wp_query;
		}
		$type = $choices['type'] ?? 'post';
		if ( ! is_post_type_viewable( $type ) ) {
			$type = 'post';
		}
		$args = array(
			'post_type'           => $type,
			'post_status'         => 'publish',
			'has_password'        => false,
			'ignore_sticky_posts' => true,
			'posts_per_page'      => $choices['perPage'] ?? 6,
			'paged'               => self::page( $id ),
			'orderby'             => $choices['orderBy'] ?? 'date',
			'order'               => strtoupper( $choices['order'] ?? 'desc' ),
		);
		if ( ! empty( $choices['offset'] ) ) {
			$args['offset'] = $choices['offset'] + ( $args['paged'] - 1 ) * $args['posts_per_page'];
		}
		if ( ! empty( $choices['include'] ) ) {
			$args['post__in'] = $choices['include'];
		}
		$exclude = $choices['exclude'] ?? array();
		if ( ! empty( $choices['author'] ) ) {
			$args['author'] = $choices['author'];
		}
		if ( ! empty( $choices['search'] ) ) {
			$args['s'] = $choices['search'];
		}
		$terms = $choices['terms'] ?? array();
		if ( 'related' === ( $choices['source'] ?? '' ) && get_the_ID() ) {
			$args['post_type'] = get_post_type();
			$exclude[]         = (int) get_the_ID();
			foreach ( get_object_taxonomies( (string) get_post_type(), 'names' ) as $taxonomy ) {
				foreach ( is_taxonomy_viewable( $taxonomy ) ? array_column( (array) ( get_the_terms( (int) get_the_ID(), $taxonomy ) ?: array() ), 'slug' ) : array() as $slug ) {
					$terms[] = $taxonomy . ':' . $slug;
				}
			}
			$args['tax_query'] = array( 'relation' => 'OR' ); // phpcs:ignore WordPress.DB.SlowDBQuery
		}
		$by_taxonomy = array();
		foreach ( array_merge( $terms, self::filters( $id ) ) as $term ) {
			[ $taxonomy, $slug ] = explode( ':', $term, 2 );
			if ( is_taxonomy_viewable( $taxonomy ) ) {
				$by_taxonomy[ $taxonomy ][] = $slug;
			}
		}
		foreach ( $by_taxonomy as $taxonomy => $slugs ) {
			$args['tax_query'][] = array( // phpcs:ignore WordPress.DB.SlowDBQuery
				'taxonomy' => $taxonomy,
				'field'    => 'slug',
				'terms'    => $slugs,
			);
		}
		if ( $exclude ) {
			$args['post__not_in'] = $exclude;
		}
		if ( 'product' === $args['post_type'] ) {
			$args = self::products( $args, $choices );
		}
		/**
		 * Changes the query of a listing.
		 *
		 * @param array  $args    WP_Query arguments.
		 * @param array  $choices Choices of the panel.
		 * @param string $id      Element id.
		 */
		$args = (array) apply_filters( 'wob_listing_query', $args, $choices, $id ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
		return new \WP_Query( $args );
	}

	/**
	 * What only applies to WooCommerce products.
	 *
	 * @param array $args    Query arguments.
	 * @param array $choices Choices of the panel.
	 */
	private static function products( array $args, array $choices ): array {
		if ( ! function_exists( 'wc_get_product_ids_on_sale' ) ) {
			return $args;
		}
		$args['tax_query'][] = array( // phpcs:ignore WordPress.DB.SlowDBQuery
			'taxonomy' => 'product_visibility',
			'field'    => 'name',
			'terms'    => 'exclude-from-catalog',
			'operator' => 'NOT IN',
		);
		if ( ! empty( $choices['featured'] ) ) {
			$args['tax_query'][] = array(
				'taxonomy' => 'product_visibility',
				'field'    => 'name',
				'terms'    => 'featured',
			);
		}
		if ( ! empty( $choices['onSale'] ) ) {
			$args['post__in'] = array_merge( array( 0 ), wc_get_product_ids_on_sale() );
		}
		$meta = array(
			'price'      => '_price',
			'popularity' => 'total_sales',
		);
		if ( isset( $meta[ $args['orderby'] ] ) ) {
			$args['meta_key'] = $meta[ $args['orderby'] ]; // phpcs:ignore WordPress.DB.SlowDBQuery
			$args['orderby']  = 'meta_value_num';
		}
		return $args;
	}

	/**
	 * Page of a listing, from the address.
	 *
	 * @param string $id Element id.
	 */
	public static function page( string $id ): int {
		// phpcs:ignore WordPress.Security.NonceVerification
		return max( 1, absint( $_GET[ 'page-' . $id ] ?? 1 ) );
	}

	/**
	 * Filters that the visitor chose, from the address.
	 *
	 * @param string $id Element id.
	 * @return string[] Each one as taxonomy:slug.
	 */
	public static function filters( string $id ): array {
		// phpcs:ignore WordPress.Security
		$raw = $_GET[ 'filter-' . $id ] ?? array();
		$out = array();
		foreach ( (array) $raw as $term ) {
			if ( is_string( $term ) && preg_match( '/^[a-z0-9_-]+:[\p{L}\p{N}%_-]+$/u', $term ) ) {
				$out[] = $term;
			}
		}
		return array_slice( $out, 0, 20 );
	}
}
