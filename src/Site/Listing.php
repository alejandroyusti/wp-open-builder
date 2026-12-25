<?php
/**
 * Listings of entries, products or results, with pages and filters.
 *
 * @package WPOpenBuilder
 */

namespace WPOpenBuilder\Site;

use WPOpenBuilder\Elements\Element;
use WPOpenBuilder\Elements\Query;
use WPOpenBuilder\Elements\Renderer;

/**
 * Everything works with normal links and forms. The script only avoids loading the whole page.
 */
final class Listing {

	/**
	 * Draws a listing.
	 *
	 * @param Element $el Element.
	 */
	public static function draw( Element $el ): string {
		global $post;
		$choices = (array) ( $el->attrs['query'] ?? array() );
		$query   = Query::run( $choices, $el->id );
		$main    = ( $GLOBALS['wp_query'] ?? null ) === $query;
		$before  = $post;
		$ghost   = Renderer::$ghost;
		$items   = '';
		$count   = 0;
		foreach ( $query->posts ?? array() as $entry ) {
			$entry = get_post( $entry );
			if ( ! $entry ) {
				continue;
			}
			$post = $entry; // phpcs:ignore WordPress.WP.GlobalVariablesOverride
			setup_postdata( $entry );
			// Only the first one can be edited: the others are the same elements.
			Renderer::$ghost = $ghost || ( Renderer::$editing && $count > 0 );
			$items          .= '<div class="wob-item">' . $el->children() . '</div>';
			++$count;
		}
		if ( 0 === $count && Renderer::$editing ) {
			$items = '<div class="wob-item">' . $el->children() . '</div>';
		}
		Renderer::$ghost = $ghost;
		$post            = $before; // phpcs:ignore WordPress.WP.GlobalVariablesOverride
		if ( $before instanceof \WP_Post ) {
			setup_postdata( $before );
		}
		if ( '' === $items ) {
			$html = '<p class="wob-empty" role="status">' . $el->text( 'empty' ) . '</p>';
		} else {
			$html = '<div class="wob-items">' . $items . '</div>' . self::pages( $el, $query, $main );
		}
		if ( 'none' !== $el->attrs['pages'] || self::has_filters() ) {
			$el->script( 'listing' );
		}
		return '<div' . $el->attrs( array( 'data-wob-listing' => $el->id ) ) . '>' . $html . '</div>';
	}

	/** Whether a filter was drawn on this page. */
	private static bool $filters = false;

	/**
	 * Whether a filter was drawn on this page.
	 */
	private static function has_filters(): bool {
		return self::$filters;
	}

	/**
	 * Links to the other pages.
	 *
	 * @param Element   $el    Element.
	 * @param \WP_Query $query Results.
	 * @param bool      $main  Whether it is the query of the archive itself.
	 */
	private static function pages( Element $el, \WP_Query $query, bool $main ): string {
		$total = (int) $query->max_num_pages;
		if ( 'none' === $el->attrs['pages'] || $total < 2 ) {
			return '';
		}
		$now  = $main ? max( 1, (int) get_query_var( 'paged' ) ) : Query::page( $el->id );
		$link = static fn( int $page ): string => $main ? get_pagenum_link( $page, false ) : add_query_arg( 'page-' . $el->id, $page > 1 ? $page : false );
		if ( 'more' === $el->attrs['pages'] ) {
			return $now >= $total ? '' : '<nav class="wob-pages"><a data-wob-more href="' . esc_url( $link( $now + 1 ) ) . '">' . esc_html__( 'Load more', 'wp-open-builder' ) . '</a></nav>';
		}
		$html = '';
		foreach ( range( 1, $total ) as $page ) {
			if ( $page > 1 && $page < $total && abs( $page - $now ) > 2 ) {
				$html .= abs( $page - $now ) === 3 ? '<span aria-hidden="true">…</span>' : '';
				continue;
			}
			$html .= $page === $now ? '<span aria-current="page">' . (int) $page . '</span>' : '<a href="' . esc_url( $link( $page ) ) . '">' . (int) $page . '</a>';
		}
		return '<nav class="wob-pages" aria-label="' . esc_attr__( 'Pages', 'wp-open-builder' ) . '">' . $html . '</nav>';
	}

	/**
	 * Draws a filter for a listing.
	 *
	 * @param Element $el Element.
	 */
	public static function draw_filter( Element $el ): string {
		$taxonomy = $el->attrs['taxonomy'];
		$target   = $el->attrs['listing'];
		$terms    = '' !== $target && is_taxonomy_viewable( $taxonomy ) ? get_terms(
			array(
				'taxonomy' => $taxonomy,
				'number'   => 100,
			)
		) : array();
		if ( ! is_array( $terms ) || ! $terms ) {
			return '';
		}
		self::$filters = true;
		$el->script( 'listing' );
		$name   = 'filter-' . $target;
		$chosen = Query::filters( $target );
		$others = array_values( array_filter( $chosen, static fn( string $term ): bool => ! str_starts_with( $term, $taxonomy . ':' ) ) );
		$clean  = remove_query_arg( array( $name, 'page-' . $target ) );
		$shared = array(
			'class'          => 'is-' . $el->attrs['as'],
			'data-wob-query' => $target,
			'aria-label'     => '' === $el->attrs['label'] ? __( 'Filter', 'wp-open-builder' ) : $el->attrs['label'],
		);
		if ( 'links' === $el->attrs['as'] ) {
			$link = static fn( array $values, string $text, bool $active ): string => '<a href="' . esc_url( $values ? add_query_arg( $name, array_map( 'rawurlencode', $values ), $clean ) : $clean ) . '"' . ( $active ? ' aria-current="true"' : '' ) . '>' . esc_html( $text ) . '</a>';
			$html = '' === $el->attrs['all'] ? '' : $link( $others, $el->attrs['all'], count( $others ) === count( $chosen ) );
			foreach ( $terms as $term ) {
				$value = $taxonomy . ':' . $term->slug;
				$html .= $link( array_merge( $others, array( $value ) ), $term->name, in_array( $value, $chosen, true ) );
			}
			return '<nav' . $el->attrs( $shared ) . '>' . $html . '</nav>';
		}
		$html = '';
		foreach ( $others as $value ) {
			$html .= '<input type="hidden" name="' . esc_attr( $name ) . '[]" value="' . esc_attr( $value ) . '">';
		}
		$options = '';
		foreach ( $terms as $term ) {
			$value    = $taxonomy . ':' . $term->slug;
			$options .= 'select' === $el->attrs['as']
				? '<option value="' . esc_attr( $value ) . '"' . selected( in_array( $value, $chosen, true ), true, false ) . '>' . esc_html( $term->name ) . '</option>'
				: '<label><input type="checkbox" name="' . esc_attr( $name ) . '[]" value="' . esc_attr( $value ) . '"' . checked( in_array( $value, $chosen, true ), true, false ) . '> ' . esc_html( $term->name ) . '</label>';
		}
		$html .= 'select' === $el->attrs['as']
			? '<select name="' . esc_attr( $name ) . '[]" aria-label="' . esc_attr( $shared['aria-label'] ) . '"><option value="">' . $el->text( 'all' ) . '</option>' . $options . '</select>'
			: $options;
		return '<form' . $el->attrs(
			$shared + array(
				'method' => 'get',
				'action' => $clean,
			)
		) . '>' . $html . '<noscript><button>' . esc_html__( 'Filter', 'wp-open-builder' ) . '</button></noscript></form>';
	}
}
