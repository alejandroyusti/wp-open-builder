<?php
/**
 * Draws elements. The site, the editor and the fallback use this one path.
 *
 * @package WPOpenBuilder
 */

namespace WPOpenBuilder\Elements;

use WPOpenBuilder\Document\Tree;

/**
 * Runs the render.php of each element.
 */
final class Renderer {

	/** Whether the page is inside the editor. */
	public static bool $editing = false;

	/** Document that the frame of the editor shows. The rest of the page is drawn as always. */
	public static int $frame = 0;

	/** Whether this is a repeated copy in the editor, as the second entry of a listing. */
	public static bool $ghost = false;

	/** Whether it is drawn for an AI: nothing of other plugins runs, and there is no text of strangers. */
	public static bool $safe = false;

	/** What outer elements said about themselves. */
	public static array $context = array();

	/** Whether the plain fallback is being written. */
	public static bool $fallback = false;

	/** Ids that an interaction of the page needs to find. */
	public static array $targets = array();

	/** Components being drawn, to stop one that contains itself. */
	private static array $open = array();

	/**
	 * Draws a whole document.
	 *
	 * @param array  $nodes Nodes.
	 * @param string $tag   Tag of the wrapper.
	 * @param array  $attrs Attributes of the wrapper.
	 */
	public static function document( array $nodes, string $tag = 'div', array $attrs = array() ): string {
		foreach ( Tree::index( $nodes ) as $item ) {
			foreach ( $item['node']['attrs']['interactions'] ?? array() as $interaction ) {
				self::$targets[] = $interaction['target'] ?? '';
			}
		}
		if ( self::$editing ) {
			$attrs['data-wob-root'] = true;
		}
		$attrs['class'] = trim( 'wob ' . ( $attrs['class'] ?? '' ) );
		return "<$tag" . Element::write( $attrs ) . '>' . self::nodes( $nodes ) . "</$tag>";
	}

	/**
	 * Draws a list of nodes.
	 *
	 * @param array $nodes Nodes.
	 */
	public static function nodes( array $nodes ): string {
		return implode( '', array_map( array( self::class, 'node' ), $nodes ) );
	}

	/**
	 * Draws one node.
	 *
	 * @param array $node Node.
	 */
	public static function node( array $node ): string {
		if ( Tree::FOREIGN === $node['type'] ) {
			if ( self::$fallback ) {
				return (string) preg_replace( '/<!--.*?-->/s', '', $node['attrs']['raw'] );
			}
			$html = '' === $node['attrs']['name'] || self::$safe ? $node['attrs']['raw'] : do_blocks( $node['attrs']['raw'] );
			return self::$editing && ! self::$ghost ? '<div class="wob-foreign" data-wob-id="' . esc_attr( $node['id'] ) . '">' . $html . '</div>' : $html;
		}
		$definition = Registry::get( $node['type'] );
		if ( self::$fallback && self::varies( $definition, $node ) ) {
			return '';
		}
		if ( ! $definition || ! Registry::is_available( $definition ) ) {
			return self::$editing ? self::placeholder( $node, $definition['title'] ?? $node['type'] ) : '';
		}
		if ( ! self::$editing && ! Conditions::pass( $node['attrs']['conditions'] ?? array() ) ) {
			return '';
		}
		$html = self::template( $definition, $node, static fn( array $nodes ): string => self::nodes( $nodes ) );
		if ( self::$editing && ! self::$ghost && ! str_contains( $html, 'data-wob-id="' . $node['id'] . '"' ) ) {
			return self::placeholder( $node, $definition['title'] );
		}
		/**
		 * Changes the HTML of an element before it is shown.
		 *
		 * @param string $html HTML.
		 * @param array  $node Node.
		 */
		return (string) apply_filters( 'wob_render_element', $html, $node ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
	}

	/**
	 * Whether it depends on who looks at it, or on the moment. That must not be left written for everyone.
	 *
	 * @param array|null $definition Definition.
	 * @param array      $node       Node.
	 */
	private static function varies( ?array $definition, array $node ): bool {
		return ! empty( $definition['wob']['dynamic'] ) || ! empty( $node['attrs']['conditions'] );
	}

	/**
	 * Plain HTML of one element for the site without the plugin.
	 *
	 * @param array  $node Node.
	 * @param string $slot Text that marks where the children go.
	 */
	public static function fallback( array $node, string $slot ): string {
		$definition = Registry::get( $node['type'] );
		if ( ! $definition || self::varies( $definition, $node ) ) {
			return $slot;
		}
		$before         = array( self::$fallback, self::$editing );
		self::$fallback = true;
		self::$editing  = false;
		try {
			return self::template( $definition, $node, static fn(): string => $slot );
		} finally {
			[ self::$fallback, self::$editing ] = $before;
		}
	}

	/**
	 * Entry point for WordPress, when a block of ours is outside a document.
	 *
	 * @param \WP_Block $block Block.
	 */
	public static function block( \WP_Block $block ): string {
		return self::nodes( Tree::parse( serialize_block( $block->parsed_block ) ) );
	}

	/**
	 * Runs render.php.
	 *
	 * @param array    $definition Definition.
	 * @param array    $node       Node.
	 * @param \Closure $children   Draws the children.
	 */
	private static function template( array $definition, array $node, \Closure $children ): string {
		$attrs = $node['attrs'];
		foreach ( $definition['attributes'] as $name => $schema ) {
			if ( ! array_key_exists( $name, $attrs ) && array_key_exists( 'default', $schema ) ) {
				$attrs[ $name ] = $schema['default'];
			}
		}
		if ( ! self::$fallback ) {
			$attrs = Dynamic::apply( $attrs, Registry::controls( $node['type'] ) );
			if ( ! self::$editing && is_readable( $definition['dir'] . '/view.js' ) ) {
				self::use_script( $node['type'], plugins_url( 'view.js', $definition['dir'] . '/block.json' ) );
			}
		}
		$el   = new Element( $node['id'], $node['type'], $attrs, $children, $node['children'] );
		$file = $definition['dir'] . '/render.php';
		return trim(
			( static function () use ( $file, $el ): string {
				// Short name for the templates.
				$a = $el->attrs;
				ob_start();
				require $file;
				return (string) ob_get_clean();
			} )()
		);
	}

	/**
	 * Draws a component inside another document, unless it is already open.
	 *
	 * @param int      $id   Component id.
	 * @param \Closure $draw Function that draws it.
	 */
	public static function guarded( int $id, \Closure $draw ): string {
		if ( isset( self::$open[ $id ] ) ) {
			return '';
		}
		self::$open[ $id ] = true;
		try {
			return $draw();
		} finally {
			unset( self::$open[ $id ] );
		}
	}

	/**
	 * Loads a script only on the pages that need it.
	 *
	 * @param string $name Element name, or name of a shared script.
	 * @param string $url  Address. By default, the shared script with that name.
	 */
	public static function use_script( string $name, string $url = '' ): void {
		wp_enqueue_script_module(
			'wob-' . str_replace( '/', '-', $name ),
			'' === $url ? plugins_url( "assets/$name.js", \WPOpenBuilder\FILE ) : $url,
			array(),
			\WPOpenBuilder\Plugin::version()
		);
	}

	/**
	 * What the editor shows for an element that draws nothing yet.
	 *
	 * @param array  $node  Node.
	 * @param string $title Title.
	 */
	private static function placeholder( array $node, string $title ): string {
		return '<div class="wob-placeholder wob-' . esc_attr( $node['id'] ) . '" data-wob-id="' . esc_attr( $node['id'] ) . '">' . esc_html( translate( $title, 'wp-open-builder' ) ) . '</div>'; // phpcs:ignore WordPress.WP.I18n
	}
}
