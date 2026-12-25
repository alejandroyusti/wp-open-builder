<?php
/**
 * Headers, footers and designs for entries, archives, search and 404.
 *
 * @package WPOpenBuilder
 */

namespace WPOpenBuilder\Site;

use WPOpenBuilder\Document\Store;
use WPOpenBuilder\Document\Tree;
use WPOpenBuilder\Elements\Renderer;

/**
 * Works with classic themes and with block themes. The theme is never modified.
 */
final class Templates {

	/** Parts of a page that can have their own design. */
	public const KINDS = array( 'header', 'content', 'footer' );

	/** What our page file prints: header, content and footer, already drawn. */
	public static array $drawn = array();

	/** Entry whose content is being shown inside a template, to avoid a loop. */
	private static array $open = array();

	/**
	 * Connects with WordPress.
	 */
	public static function boot(): void {
		// After WooCommerce and the theme have chosen theirs.
		add_filter( 'template_include', array( self::class, 'choose' ), 99 );
		foreach ( array( 'header', 'footer' ) as $kind ) {
			add_action( 'get_' . $kind, static fn( $name = null ) => self::replace( $kind, $name ), 1 );
		}
		add_filter( 'pre_render_block', array( self::class, 'replace_block' ), 10, 2 );
	}

	/** Kinds of condition. Some take more after a colon: "singular:post", "taxonomy:category:news". */
	public const CONDITIONS = array( 'all', 'front_page', 'blog', 'singular', 'post', 'term', 'archive', 'taxonomy', 'author', 'date', 'search', '404' );

	/**
	 * How well a condition fits the current page. Zero if it does not.
	 *
	 * @param string $condition For example "singular:post" or "term:category:news".
	 */
	public static function score( string $condition ): int {
		[ $kind, $value, $extra ] = array_pad( explode( ':', $condition, 3 ), 3, '' );
		$object                   = get_queried_object();
		$fits                     = match ( $kind ) {
			'all'        => 1,
			'archive'    => '' === $value ? ( is_archive() || is_home() ? 10 : 0 ) : ( is_post_type_archive( $value ) || ( 'post' === $value && is_home() ) ? 20 : 0 ),
			'singular'   => '' === $value ? ( is_singular() ? 10 : 0 ) : ( is_singular( $value ) ? 20 : 0 ),
			'taxonomy'   => $object instanceof \WP_Term && $object->taxonomy === $value && is_archive() ? ( '' === $extra ? 20 : ( $object->slug === $extra ? 30 : 0 ) ) : 0,
			'author'     => is_author() ? 20 : 0,
			'date'       => is_date() ? 20 : 0,
			'blog'       => is_home() ? 25 : 0,
			'search'     => is_search() ? 30 : 0,
			'404'        => is_404() ? 30 : 0,
			'front_page' => is_front_page() ? 35 : 0,
			'term'       => is_singular() && taxonomy_exists( $value ) && has_term( $extra, $value, get_queried_object_id() ) ? 30 : 0,
			'post'       => is_singular() && get_queried_object_id() === (int) $value ? 40 : 0,
			default      => 0,
		};
		/**
		 * Lets other plugins add their own conditions.
		 *
		 * @param int    $fits      Zero, or how specific it is: 1 is the whole site and 40 is one entry.
		 * @param string $condition Condition.
		 */
		return (int) apply_filters( 'wob_template_condition', $fits, $condition ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
	}

	/**
	 * How well some rules fit the current page.
	 *
	 * @param array $rules Rules with include and exclude.
	 */
	public static function fits( array $rules ): int {
		$score = static fn( mixed $list ): int => max( array( 0, ...array_map( static fn( $condition ): int => self::score( (string) $condition ), array_filter( array_values( is_array( $list ) ? $list : array() ), 'is_scalar' ) ) ) );
		return $score( $rules['exclude'] ?? array() ) ? 0 : $score( $rules['include'] ?? array() );
	}

	/**
	 * Design for a part of the current page, or zero.
	 *
	 * @param string $kind header, content or footer.
	 */
	public static function match( string $kind ): int {
		static $found = array();
		if ( ! did_action( 'wp' ) ) {
			return 0;
		}
		if ( ! isset( $found[ $kind ] ) ) {
			$best = array( 0, 0, 0 );
			$all  = get_posts(
				array(
					'post_type'      => 'wob_template',
					'post_status'    => 'publish',
					'posts_per_page' => 500, // phpcs:ignore WordPress.WP.PostsPerPage
				)
			);
			foreach ( $all as $template ) {
				$rules = Store::load( $template->ID )['settings']['template'] ?? array();
				if ( ( $rules['kind'] ?? '' ) !== $kind ) {
					continue;
				}
				$score = self::fits( $rules );
				$rank  = array( $score, (int) ( $rules['priority'] ?? 0 ), $template->ID );
				// The most specific wins, then the priority, then the newest.
				if ( $score && $rank > $best ) {
					$best = $rank;
				}
			}
			$found[ $kind ] = $best[2];
		}
		/**
		 * Changes the design of a part of the page.
		 *
		 * @param int    $id   Template, or zero for that of the theme.
		 * @param string $kind header, content or footer.
		 */
		return (int) apply_filters( 'wob_template', $found[ $kind ], $kind ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
	}

	/**
	 * Uses our page file when the page has its own design.
	 *
	 * @param string $file File that WordPress was going to use.
	 */
	public static function choose( string $file ): string {
		if ( is_feed() || is_embed() ) {
			return $file;
		}
		if ( Renderer::$frame && in_array( get_post_type( Renderer::$frame ), Store::OWN_TYPES, true ) ) {
			// Our own parts are edited alone, with a real entry as an example.
			$post = get_post( self::sample( Renderer::$frame ) ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride
			if ( $post ) {
				$GLOBALS['post'] = $post; // phpcs:ignore WordPress.WP.GlobalVariablesOverride
				setup_postdata( $post );
			}
			self::draw( Frontend::html( Renderer::$frame ), false );
			return dirname( \WPOpenBuilder\FILE ) . '/templates/page.php';
		}
		$id      = is_singular() ? get_queried_object_id() : 0;
		$layout  = $id && Store::is_document( $id ) ? ( Store::load( $id )['settings']['layout'] ?? 'theme' ) : 'theme';
		$content = 'canvas' === $layout ? 0 : self::match( 'content' );
		if ( 'theme' === $layout && ! $content ) {
			return $file;
		}
		if ( $id ) {
			the_post();
		}
		// Drawn before the head, so its styles load there and not in the middle of the page.
		$inside = $content ? Frontend::html( $content ) : self::entry_content();
		self::draw( $inside, 'canvas' !== $layout );
		return dirname( \WPOpenBuilder\FILE ) . '/templates/page.php';
	}

	/**
	 * Prepares what our page file prints.
	 *
	 * @param string $content Content, drawn.
	 * @param bool   $around  Whether it has a header and a footer.
	 */
	public static function draw( string $content, bool $around ): void {
		self::$drawn = array( 'content' => $content );
		foreach ( $around ? array( 'header', 'footer' ) : array() as $kind ) {
			$own = self::match( $kind );
			if ( $own ) {
				self::$drawn[ $kind ] = Frontend::html( $own, null, $kind );
			} elseif ( wp_is_block_theme() ) {
				self::$drawn[ $kind ] = do_blocks( '<!-- wp:template-part {"slug":"' . $kind . '","tagName":"' . $kind . '"} /-->' );
			} else {
				self::$drawn[ $kind ] = null;
			}
		}
	}

	/**
	 * Puts our header or footer in a classic theme.
	 *
	 * @param string      $kind header or footer.
	 * @param string|null $name Variant that the theme asked for.
	 */
	private static function replace( string $kind, ?string $name ): void {
		if ( self::$drawn || wp_is_block_theme() || ! self::match( $kind ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Element and Renderer escape it.
		$print = static fn() => print( Frontend::html( self::match( $kind ), null, $kind ) );
		if ( 'header' === $kind ) {
			self::open_page( $print );
		} else {
			$print();
			wp_footer();
			echo '</body></html>';
		}
		// The theme loads its file only once. Loading it here, without showing it, stops that.
		remove_all_actions( 'header' === $kind ? 'wp_head' : 'wp_footer' );
		if ( 'header' === $kind ) {
			remove_all_actions( 'wp_body_open' );
		}
		ob_start();
		locate_template( array_filter( array( $name ? "$kind-$name.php" : '', "$kind.php" ) ), true, true );
		ob_end_clean();
	}

	/**
	 * Puts our header or footer in a block theme.
	 *
	 * @param string|null $html  HTML, if another plugin already drew the block.
	 * @param array       $block Block.
	 */
	public static function replace_block( ?string $html, array $block ): ?string {
		if ( null !== $html || 'core/template-part' !== $block['blockName'] || is_admin() || self::$drawn ) {
			return $html;
		}
		$slug = (string) ( $block['attrs']['slug'] ?? '' );
		$kind = (string) ( $block['attrs']['area'] ?? '' );
		if ( '' === $kind ) {
			$part = get_block_template( ( $block['attrs']['theme'] ?? get_stylesheet() ) . '//' . $slug, 'wp_template_part' );
			$kind = $part->area ?? '';
		}
		$own = in_array( $kind, array( 'header', 'footer' ), true ) ? self::match( $kind ) : 0;
		return $own ? Frontend::html( $own, null, $kind ) : $html;
	}

	/**
	 * Opens the page, up to where the content starts.
	 *
	 * @param callable $header Prints the header.
	 */
	public static function open_page( callable $header ): void {
		echo '<!DOCTYPE html><html ';
		language_attributes();
		echo '><head><meta charset="' . esc_attr( get_bloginfo( 'charset' ) ) . '"><meta name="viewport" content="width=device-width, initial-scale=1">';
		if ( ! current_theme_supports( 'title-tag' ) ) {
			echo '<title>' . esc_html( wp_get_document_title() ) . '</title>';
		}
		wp_head();
		echo '</head><body ';
		body_class();
		echo '>';
		wp_body_open();
		$header();
	}

	/**
	 * Content of the current entry, inside a template or alone.
	 *
	 * @param bool $editing Whether this is the editor.
	 */
	public static function entry_content( bool $editing = false ): string {
		$id = (int) get_the_ID();
		if ( ! $id || isset( self::$open[ $id ] ) || in_array( get_post_type( $id ), Store::OWN_TYPES, true ) ) {
			return $editing ? '<p>' . esc_html__( 'Here goes the content of each entry.', 'wp-open-builder' ) . '</p>' : '';
		}
		if ( post_password_required( $id ) ) {
			return get_the_password_form( $id );
		}
		if ( Renderer::$safe ) {
			// Other plugins, their blocks and the embedded pages would run. To read, the text is enough.
			return wp_kses_post( wpautop( Tree::readable( (string) get_post_field( 'post_content', $id, 'raw' ) ) ) );
		}
		self::$open[ $id ]  = true;
		$before             = Renderer::$editing;
		Renderer::$editing  = false;
		try {
			// The entry and not its id: in a preview it has the text of the draft.
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
			$html = (string) apply_filters( 'the_content', get_the_content( null, false, get_post() ) );
			return $html . ( $editing ? '' : wp_link_pages( array( 'echo' => false ) ) );
		} finally {
			Renderer::$editing = $before;
			unset( self::$open[ $id ] );
		}
	}

	/**
	 * Entry that serves as an example while a template is being edited.
	 *
	 * @param int $id Document.
	 */
	public static function sample( int $id ): int {
		if ( 'wob_template' !== get_post_type( $id ) && 'wob_component' !== get_post_type( $id ) ) {
			return $id;
		}
		$rules  = Store::load( $id )['settings']['template'] ?? array();
		$sample = (int) ( $rules['sample'] ?? 0 );
		if ( $sample && get_post( $sample ) && current_user_can( 'read_post', $sample ) ) {
			return $sample;
		}
		$type = 'post';
		foreach ( (array) ( $rules['include'] ?? array() ) as $condition ) {
			[ $kind, $value ] = array_pad( explode( ':', (string) $condition ), 2, '' );
			if ( 'post' === $kind ) {
				return (int) $value;
			}
			if ( in_array( $kind, array( 'singular', 'archive' ), true ) && post_type_exists( $value ) ) {
				$type = $value;
			}
		}
		$latest = get_posts(
			array(
				'post_type'      => $type,
				'posts_per_page' => 1,
				'fields'         => 'ids',
			)
		);
		return $latest[0] ?? $id;
	}
}
