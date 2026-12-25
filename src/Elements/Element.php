<?php
/**
 * What a render.php receives as $el.
 *
 * @package WPOpenBuilder
 */

namespace WPOpenBuilder\Elements;

/**
 * Every method returns HTML that is already escaped.
 */
final class Element {

	/**
	 * Creates the view of a node.
	 *
	 * @param string   $id       Element id.
	 * @param string   $type     Block name.
	 * @param array    $attrs    Attributes with defaults and dynamic data applied.
	 * @param \Closure $children Draws the children.
	 * @param array    $nodes    The children as data, for elements that treat them one by one.
	 */
	public function __construct(
		public readonly string $id,
		public readonly string $type,
		public readonly array $attrs,
		private readonly \Closure $children,
		public readonly array $nodes = array(),
	) {}

	/**
	 * Attributes of the main tag: identity, classes, those of the user and the extra ones.
	 *
	 * @param array $extra Attribute name and value. False or null leaves it out, true writes it without value.
	 */
	public function attrs( array $extra = array() ): string {
		return self::write( $this->attr_list( $extra ) );
	}

	/**
	 * The same attributes as a list, for functions of WordPress that write the tag themselves.
	 *
	 * @param array $extra Attribute name and value.
	 */
	public function attr_list( array $extra = array() ): array {
		// Those of other plugins carry their name, so that two buttons are not confused.
		$classes = array( 'wob-' . str_replace( array( 'wob/', '/' ), array( '', '-' ), $this->type ) );
		foreach ( $this->attrs['classes'] ?? array() as $class ) {
			$classes[] = 'wob-c-' . $class;
		}
		if ( Renderer::$editing || array_intersect_key( $this->attrs, array_flip( array( 'styles', 'parts', 'css', 'hide', 'animation', 'effects' ) ) ) ) {
			$classes[] = 'wob-' . $this->id;
		}
		$classes[] = $this->attrs['cssClass'] ?? '';
		$classes[] = $extra['class'] ?? '';

		$all = array( 'class' => trim( implode( ' ', array_filter( $classes ) ) ) );
		foreach ( $this->attrs['attributes'] ?? array() as $name => $value ) {
			if ( Sanitizer::is_attribute( (string) $name ) ) {
				$all[ $name ] = $value;
			}
		}
		if ( ! empty( $this->attrs['interactions'] ) && ! Renderer::$editing && ! Renderer::$fallback ) {
			$all['data-wob-on'] = (string) wp_json_encode( $this->attrs['interactions'] );
			foreach ( $this->attrs['interactions'] as $interaction ) {
				if ( 'open-popup' === ( $interaction['do'] ?? '' ) ) {
					\WPOpenBuilder\Site\Popups::want( (string) ( $interaction['target'] ?? '' ) );
				}
			}
			Renderer::use_script( 'interactions' );
		}
		if ( Renderer::$ghost ) {
			// A repeated copy in the editor: it follows the styles of the first one, but cannot be chosen.
			$all['data-wob-ghost'] = true;
		} elseif ( Renderer::$editing ) {
			$all['data-wob-id'] = $this->id;
		} elseif ( ! empty( $this->attrs['interactions'] ) || in_array( $this->id, Renderer::$targets, true ) ) {
			$all['data-wob-ref'] = $this->id;
		}
		unset( $extra['class'] );
		return array_merge( $all, $extra );
	}

	/**
	 * Writes attributes for any tag.
	 *
	 * @param array $attrs Name and value.
	 */
	public static function write( array $attrs ): string {
		$out = '';
		foreach ( $attrs as $name => $value ) {
			if ( null === $value || false === $value ) {
				continue;
			}
			$out .= ' ' . $name;
			if ( true !== $value ) {
				$value = (string) $value;
				$out  .= '="' . ( in_array( $name, array( 'href', 'src', 'action', 'poster', 'data-full', 'data-wob-embed', 'data-url', 'data-page' ), true ) ? esc_url( $value ) : esc_attr( $value ) ) . '"';
			}
		}
		return $out;
	}

	/**
	 * The children, drawn.
	 *
	 * @param array $context What they need to know about this element. They read it with context().
	 */
	public function children( array $context = array() ): string {
		return $this->draw( $this->nodes, $context );
	}

	/**
	 * Draws only some children.
	 *
	 * @param array $nodes   Nodes.
	 * @param array $context What they need to know.
	 */
	public function draw( array $nodes, array $context = array() ): string {
		$before            = Renderer::$context;
		Renderer::$context = array_merge( $before, $context );
		try {
			return ( $this->children )( $nodes );
		} finally {
			Renderer::$context = $before;
		}
	}

	/**
	 * What an outer element said about itself.
	 *
	 * @param string $name Name.
	 */
	public function context( string $name ): mixed {
		return Renderer::$context[ $name ] ?? '';
	}

	/**
	 * Whether this is the editor and not the site.
	 */
	public function editing(): bool {
		return Renderer::$editing;
	}

	/**
	 * Whether this is the copy that stays in the content for a site without the plugin.
	 */
	public function fallback(): bool {
		return Renderer::$fallback;
	}

	/**
	 * Loads one of the scripts of the "assets" folder. Not in the editor.
	 *
	 * @param string $name Name.
	 */
	public function script( string $name ): void {
		if ( ! Renderer::$editing && ! Renderer::$fallback ) {
			Renderer::use_script( $name );
		}
	}

	/**
	 * An attribute as text with simple formatting.
	 *
	 * @param string $name Attribute.
	 */
	public function rich( string $name ): string {
		return $this->rich_text( (string) ( $this->attrs[ $name ] ?? '' ) );
	}

	/**
	 * Any text with simple formatting.
	 *
	 * @param string $text Text.
	 */
	public function rich_text( string $text ): string {
		return wp_kses( $text, Sanitizer::INLINE );
	}

	/**
	 * HTML that was cleaned when it was saved, according to who wrote it.
	 *
	 * @param string $name Attribute.
	 */
	public function html( string $name ): string {
		return (string) ( $this->attrs[ $name ] ?? '' );
	}

	/**
	 * Data for search engines.
	 *
	 * @param array $data Data of schema.org.
	 */
	public function json_ld( array $data ): string {
		return Renderer::$editing || Renderer::$fallback ? '' : '<script type="application/ld+json">' . wp_json_encode( array( '@context' => 'https://schema.org' ) + $data, JSON_HEX_TAG | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) . '</script>';
	}

	/**
	 * An attribute as plain text.
	 *
	 * @param string $name Attribute.
	 */
	public function text( string $name ): string {
		return esc_html( (string) ( $this->attrs[ $name ] ?? '' ) );
	}

	/**
	 * Marks the tag whose text can be edited in place. Empty outside the editor.
	 *
	 * @param string $name Attribute with the text, or path to it, as in "items.0.text".
	 */
	public function editable( string $name ): string {
		return Renderer::$editing && ! Renderer::$ghost && empty( $this->attrs['dynamic'][ $name ] ) ? ' data-wob-edit="' . esc_attr( $name ) . '"' : '';
	}

	/**
	 * Attributes of a link: address, new window and relation.
	 *
	 * @param mixed $link  Link with url, newTab and nofollow.
	 * @param array $extra More attributes.
	 */
	public function link( mixed $link, array $extra = array() ): array {
		$link = is_array( $link ) ? $link : array( 'url' => (string) $link );
		$rel  = array();
		if ( str_starts_with( (string) ( $link['url'] ?? '' ), '#popup-' ) && ! Renderer::$fallback ) {
			\WPOpenBuilder\Site\Popups::want( substr( (string) $link['url'], 7 ) );
		}
		if ( ! empty( $link['newTab'] ) ) {
			$rel[] = 'noopener';
		}
		if ( ! empty( $link['nofollow'] ) ) {
			$rel[] = 'nofollow';
		}
		return array(
			'href'   => $link['url'] ?? '',
			'target' => empty( $link['newTab'] ) ? null : '_blank',
			'rel'    => $rel ? implode( ' ', $rel ) : null,
		) + $extra;
	}

	/**
	 * An icon as inline SVG.
	 *
	 * @param string $name  Icon name.
	 * @param string $label Text for screen readers. Empty if it is decoration.
	 */
	public function icon( string $name, string $label = '' ): string {
		return Icons::svg( $name, $label );
	}

	/**
	 * Makes an image open large.
	 *
	 * @param string $html  The image, drawn.
	 * @param mixed  $image Its data.
	 */
	public function zoom( string $html, mixed $image ): string {
		$url = empty( $image['id'] ) ? (string) ( $image['url'] ?? '' ) : (string) wp_get_attachment_image_url( (int) $image['id'], 'full' );
		$this->script( 'lightbox' );
		return '<button' . self::write(
			array(
				'type'       => 'button',
				'class'      => 'wob-zoom',
				'data-full'  => $url,
				'aria-label' => __( 'Open large', 'wp-open-builder' ),
			)
		) . '>' . $html . '</button>';
	}

	/**
	 * An image. Uses the sizes of the media library when it comes from there.
	 *
	 * @param mixed $image Image with id, url and alt.
	 * @param array $attrs More attributes.
	 * @param string $size WordPress image size.
	 */
	public function image( mixed $image, array $attrs = array(), string $size = 'large' ): string {
		$image = is_array( $image ) ? $image : array( 'url' => (string) $image );
		$alt   = $image['alt'] ?? null;
		if ( ! empty( $image['id'] ) ) {
			if ( null !== $alt ) {
				$attrs['alt'] = $alt;
			}
			$html = wp_get_attachment_image( (int) $image['id'], $size, false, array_filter( $attrs, static fn( $value ): bool => null !== $value && false !== $value ) );
			if ( $html ) {
				return $html;
			}
		}
		if ( empty( $image['url'] ) ) {
			return '';
		}
		return '<img' . self::write(
			array(
				'src'      => $image['url'],
				'alt'      => (string) $alt,
				'width'    => $image['width'] ?? null,
				'height'   => $image['height'] ?? null,
				'loading'  => 'lazy',
				'decoding' => 'async',
			) + $attrs
		) . '>';
	}
}
