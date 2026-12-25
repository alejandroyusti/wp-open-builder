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
		$classes = array( 'wob-' . substr( (string) strrchr( $this->type, '/' ), 1 ) );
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
		if ( ! empty( $this->attrs['interactions'] ) && ! Renderer::$editing ) {
			$all['data-wob-on'] = (string) wp_json_encode( $this->attrs['interactions'] );
			Renderer::use_script( 'interactions' );
		}
		if ( Renderer::$editing ) {
			$all['data-wob-id'] = $this->id;
		} elseif ( ! empty( $this->attrs['interactions'] ) || in_array( $this->id, Renderer::$targets, true ) ) {
			$all['data-wob-ref'] = $this->id;
		}
		unset( $extra['class'] );
		return self::write( array_merge( $all, $extra ) );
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
				$out  .= '="' . ( in_array( $name, array( 'href', 'src', 'action', 'poster' ), true ) ? esc_url( $value ) : esc_attr( $value ) ) . '"';
			}
		}
		return $out;
	}

	/**
	 * The children, drawn.
	 */
	public function children(): string {
		return ( $this->children )( $this->nodes );
	}

	/**
	 * Draws only some children.
	 *
	 * @param array $nodes Nodes.
	 */
	public function draw( array $nodes ): string {
		return ( $this->children )( $nodes );
	}

	/**
	 * An attribute as text with simple formatting.
	 *
	 * @param string $name Attribute.
	 */
	public function rich( string $name ): string {
		return wp_kses( (string) ( $this->attrs[ $name ] ?? '' ), Sanitizer::INLINE );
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
	 * @param string $name Attribute with the text.
	 */
	public function editable( string $name ): string {
		return Renderer::$editing && empty( $this->attrs['dynamic'][ $name ] ) ? ' data-wob-edit="' . esc_attr( $name ) . '"' : '';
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
