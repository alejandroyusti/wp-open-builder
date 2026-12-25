<?php
/**
 * Shows documents to visitors.
 *
 * @package WPOpenBuilder
 */

namespace WPOpenBuilder\Site;

use WPOpenBuilder\Document\Store;
use WPOpenBuilder\Document\Tree;
use WPOpenBuilder\Elements\Renderer;
use WPOpenBuilder\Styles\Sheet;

/**
 * Works inside any theme through the normal content of the entry.
 */
final class Frontend {

	/** Filters of WordPress that would break the HTML of a document. */
	private const TEXT_FILTERS = array(
		'wpautop'           => 10,
		'shortcode_unautop' => 10,
		'wptexturize'       => 10,
	);

	/**
	 * Connects with WordPress.
	 */
	public static function boot(): void {
		add_filter( 'the_content', array( self::class, 'content' ), 8 );
		add_filter( 'get_the_excerpt', array( self::class, 'excerpt' ), 5, 2 );
		add_action( 'wp_enqueue_scripts', array( self::class, 'styles' ) );
		add_filter( 'body_class', array( self::class, 'body_class' ) );
		add_filter( 'should_load_separate_core_block_assets', '__return_true' );
	}

	/**
	 * Draws a document in place of its stored blocks.
	 *
	 * @param string $content Content of an entry.
	 */
	public static function content( string $content ): string {
		$id = (int) get_the_ID();
		if ( ! str_contains( $content, '<!-- wp:wob/' ) && ( ! $id || Renderer::$frame !== $id ) ) {
			return $content;
		}
		// First, because a document can draw the content of others, which puts the filters back.
		$html = self::html( $id, $content );
		// Only for this entry: the next one in the loop may need them.
		foreach ( self::TEXT_FILTERS as $filter => $priority ) {
			if ( remove_filter( 'the_content', $filter, $priority ) ) {
				add_filter( 'the_content', array( self::class, 'restore_filters' ), 11 );
				self::$removed[ $filter ] = $priority;
			}
		}
		return $html;
	}

	/** Filters to put back. */
	private static array $removed = array();

	/**
	 * Puts back the filters of WordPress.
	 *
	 * @param string $content Content.
	 */
	public static function restore_filters( string $content ): string {
		foreach ( self::$removed as $filter => $priority ) {
			// @phpstan-ignore argument.type (Names of functions of WordPress.)
			add_filter( 'the_content', $filter, $priority );
		}
		self::$removed = array();
		remove_filter( 'the_content', array( self::class, 'restore_filters' ), 11 );
		return $content;
	}

	/**
	 * HTML of a document with its styles loaded.
	 *
	 * @param int         $id      Entry.
	 * @param string|null $content Content, if it is not the stored one, as in a preview.
	 * @param string      $tag     Tag of the wrapper.
	 * @param array       $attrs   Attributes of the wrapper.
	 */
	public static function html( int $id, ?string $content = null, string $tag = 'div', array $attrs = array() ): string {
		return Renderer::guarded(
			$id,
			static function () use ( $id, $content, $tag, $attrs ): string {
				$stored = (string) get_post_field( 'post_content', $id, 'raw' );
				$nodes  = null === $content || $content === $stored ? Store::load( $id )['nodes'] : Tree::parse( $content );
				Sheet::enqueue_design();
				Sheet::enqueue( $id, $nodes );
				$context           = Renderer::$context;
				$editing           = Renderer::$editing;
				Renderer::$context = array( 'document' => $id );
				Renderer::$editing = Renderer::$frame === $id;
				try {
					return Renderer::document( $nodes, $tag, $attrs );
				} finally {
					Renderer::$context = $context;
					Renderer::$editing = $editing;
				}
			}
		);
	}

	/**
	 * Draws a component inside another document.
	 *
	 * @param int   $id        Component.
	 * @param array $overrides Content that is different in this place, by element and attribute.
	 * @param bool  $plain     Whether it is the copy that stays for a site without the plugin.
	 */
	public static function component( int $id, array $overrides = array(), bool $plain = false ): string {
		$nodes = Tree::map(
			Store::load( $id )['nodes'],
			static function ( array $node ) use ( $overrides ): array {
				$content       = array_intersect_key( (array) ( $overrides[ $node['id'] ] ?? array() ), \WPOpenBuilder\Access::content_controls( $node['type'] ) );
				$node['attrs'] = array_merge( $node['attrs'], $content );
				return $node;
			}
		);
		if ( $plain ) {
			return Renderer::guarded( $id, static fn(): string => Renderer::nodes( $nodes ) );
		}
		$editing           = Renderer::$editing;
		$context           = Renderer::$context;
		Renderer::$editing = false;
		Renderer::$context = array( 'document' => $id );
		try {
			return Renderer::guarded(
				$id,
				static function () use ( $id, $nodes, $editing ): string {
					if ( ! $editing ) {
						Sheet::enqueue_design();
						Sheet::enqueue( $id );
					}
					// In the editor the element arrives alone, so its styles come with it.
					return ( $editing ? '<style>' . Sheet::compile( $id ) . '</style>' : '' ) . Renderer::document( $nodes );
				}
			);
		} finally {
			Renderer::$editing = $editing;
			Renderer::$context = $context;
		}
	}

	/**
	 * Summary of a document, from the text that is already stored.
	 *
	 * @param string        $excerpt Summary.
	 * @param \WP_Post|null $post    Entry.
	 */
	public static function excerpt( string $excerpt, ?\WP_Post $post = null ): string {
		if ( '' !== $excerpt || ! $post || ! ( Renderer::$safe || str_contains( $post->post_content, '<!-- wp:wob/' ) ) || post_password_required( $post ) ) {
			return $excerpt;
		}
		$text = str_replace( '>', '> ', strip_shortcodes( Tree::readable( $post->post_content ) ) );
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
		return wp_trim_words( $text, (int) apply_filters( 'excerpt_length', 55 ), (string) apply_filters( 'excerpt_more', ' […]' ) );
	}

	/**
	 * Loads the styles in the head, before the page is drawn.
	 */
	public static function styles(): void {
		if ( is_singular() && Store::is_document( get_queried_object_id() ) && ! post_password_required() ) {
			Sheet::enqueue_design();
			$post = get_queried_object();
			Sheet::enqueue( get_queried_object_id(), is_preview() && $post instanceof \WP_Post ? Tree::parse( $post->post_content ) : null );
		}
	}

	/**
	 * Marks the page for themes and for custom CSS.
	 *
	 * @param string[] $classes Classes.
	 */
	public static function body_class( array $classes ): array {
		if ( is_singular() && Store::is_document( get_queried_object_id() ) ) {
			$classes[] = 'wob-page';
			if ( ! empty( Store::load( get_queried_object_id() )['settings']['hideTitle'] ) ) {
				$classes[] = 'wob-hide-title';
			}
		}
		return $classes;
	}
}
