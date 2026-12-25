<?php
/**
 * Turns HTML and CSS into elements that people can edit.
 *
 * @package WPOpenBuilder
 */

namespace WPOpenBuilder\Ai;

use WPOpenBuilder\Design\Classes;
use WPOpenBuilder\Elements\Icons;
use WPOpenBuilder\Elements\Registry;
use WPOpenBuilder\Elements\Sanitizer;
use WPOpenBuilder\Styles\Compiler;
use WPOpenBuilder\Styles\Parser;

/**
 * What has no equivalent becomes a clean HTML element, or is dropped with a warning. The Sanitizer checks the result.
 */
final class Translator {

	private const INLINE  = array( 'a', 'abbr', 'b', 'br', 'cite', 'code', 'em', 'i', 'kbd', 'mark', 'q', 's', 'small', 'span', 'strong', 'sub', 'sup', 'time', 'u', 'label' );
	private const DROPPED = array( 'script', 'noscript', 'template', 'object', 'embed', 'applet', 'link', 'meta', 'base', 'title', 'canvas' );
	private const FIELDS  = array( 'input', 'textarea', 'select' );

	/** Problems found. */
	private array $issues = array();

	/** Identifiers of the shared classes of the site. */
	private array $shared;

	/**
	 * Prepares the translation of one document.
	 *
	 * @param Parser $css Style sheet.
	 */
	private function __construct( private readonly Parser $css ) {
		$this->shared = array_column( Classes::all(), 'id' );
	}

	/**
	 * Translates.
	 *
	 * @param string $html   HTML.
	 * @param string $css    CSS.
	 * @param array  $issues Receives what was not understood.
	 * @return array Nodes, not clean yet.
	 */
	public static function translate( string $html, string $css = '', array &$issues = array() ): array {
		$reader = new Html();
		$tags   = $reader->read( $html );
		$sheet  = new Parser( $reader->css . "\n" . $css );
		$self   = new self( $sheet );
		if ( $reader->incomplete ) {
			$self->issue( 'html_not_supported', 'The HTML could not be read to the end. Close every tag and avoid nesting that browsers correct.' );
		}
		$nodes  = $self->children( $tags );
		$issues = array_merge( $issues, $sheet->issues, $self->issues );
		return $nodes;
	}

	/**
	 * Notes a problem.
	 *
	 * @param string $code   Code.
	 * @param string $detail Detail.
	 */
	private function issue( string $code, string $detail ): void {
		$this->issues[] = Sanitizer::issue( $code, '', $detail );
	}

	/**
	 * Translates a list of tags, joining what belongs together.
	 *
	 * @param array $tags Tags and texts.
	 */
	private function children( array $tags ): array {
		$out  = array();
		$text = '';
		$flush = static function () use ( &$out, &$text ): void {
			if ( '' !== trim( wp_strip_all_tags( $text ) ) ) {
				$out[] = self::node( 'wob/text', array( 'text' => trim( $text ) ) );
			}
			$text = '';
		};
		foreach ( $tags as $tag ) {
			$loose = '#text' === $tag['tag'] || ( in_array( $tag['tag'], self::INLINE, true ) && $this->is_inline( $tag ) && '' !== trim( $text ) );
			if ( $loose ) {
				$text .= $this->inline( array( $tag ) );
				continue;
			}
			$flush();
			$node = $this->tag( $tag );
			if ( null === $node ) {
				continue;
			}
			$last = array_key_last( $out );
			// Paragraphs that look the same are one text, as a person would write it.
			if ( null !== $last && 'p' === $tag['tag'] && 'wob/text' === $out[ $last ]['type'] && ! empty( $out[ $last ]['p'] ) && self::look( $out[ $last ] ) === self::look( $node ) ) {
				$out[ $last ]['attrs']['text'] .= $node['attrs']['text'];
				continue;
			}
			// So are questions that follow one another.
			if ( null !== $last && 'details' === $tag['tag'] && 'wob/accordion' === $out[ $last ]['type'] ) {
				$out[ $last ]['children'] = array_merge( $out[ $last ]['children'], $node['children'] );
				continue;
			}
			$out[] = $node;
		}
		$flush();
		return $out;
	}

	/**
	 * What makes two texts look the same.
	 *
	 * @param array $node Node.
	 */
	private static function look( array $node ): array {
		return array_diff_key( $node['attrs'], array( 'text' => 1 ) );
	}

	/**
	 * Creates a node.
	 *
	 * @param string $type     Element.
	 * @param array  $attrs    Attributes.
	 * @param array  $children Children.
	 */
	private static function node( string $type, array $attrs = array(), array $children = array() ): array {
		return compact( 'type', 'attrs', 'children' ) + array( 'id' => '' );
	}

	/**
	 * Whether a tag and everything inside is text with format.
	 *
	 * @param array $tag Tag.
	 */
	private function is_inline( array $tag ): bool {
		if ( '#text' === $tag['tag'] ) {
			return true;
		}
		// A styled link is a button, not part of a sentence.
		if ( ! in_array( $tag['tag'], self::INLINE, true ) || ( 'a' === $tag['tag'] && $this->is_button( $tag ) ) || ( 'i' === $tag['tag'] && $this->icon_name( $tag ) ) ) {
			return false;
		}
		foreach ( $tag['children'] as $child ) {
			if ( ! $this->is_inline( $child ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Whether everything inside is text with format.
	 *
	 * @param array $tag Tag.
	 */
	private function only_text( array $tag ): bool {
		foreach ( $tag['children'] as $child ) {
			if ( ! $this->is_inline( $child ) ) {
				return false;
			}
		}
		return '' !== trim( $this->plain( $tag ) );
	}

	/**
	 * Text of a tag, without format.
	 *
	 * @param array $tag Tag.
	 */
	private function plain( array $tag ): string {
		return '#text' === $tag['tag'] ? $tag['text'] : implode( '', array_map( array( $this, 'plain' ), $tag['children'] ) );
	}

	/**
	 * Writes tags as formatted text. The styles of each piece go with it.
	 *
	 * @param array $tags Tags.
	 */
	private function inline( array $tags ): string {
		$out = '';
		foreach ( $tags as $tag ) {
			if ( '#text' === $tag['tag'] ) {
				$out .= esc_html( (string) preg_replace( '/\s+/', ' ', $tag['text'] ) );
				continue;
			}
			$name = $tag['tag'];
			if ( 'br' === $name ) {
				$out .= '<br>';
				continue;
			}
			$inside = $this->inline( $tag['children'] );
			$style  = '';
			foreach ( $this->css->styles_of( $tag )['base']['default'] ?? array() as $property => $value ) {
				$style .= "$property:$value;";
			}
			$attrs = '' === $style ? '' : ' style="' . esc_attr( $style ) . '"';
			if ( 'a' === $name ) {
				$attrs = ' href="' . esc_url( $tag['attrs']['href'] ?? '' ) . '"' . ( '_blank' === ( $tag['attrs']['target'] ?? '' ) ? ' target="_blank" rel="noopener"' : '' );
			} elseif ( ! isset( Sanitizer::INLINE[ $name ] ) ) {
				$name = 'span';
			}
			if ( 'span' === $name && '' === $attrs ) {
				$out .= $inside;
				continue;
			}
			// Only links and spans can carry attributes.
			if ( '' !== $attrs && 'a' !== $name && 'span' !== $name ) {
				$inside = "<span$attrs>$inside</span>";
				$attrs  = '';
			}
			$out .= "<$name$attrs>$inside</$name>";
		}
		return $out;
	}

	/**
	 * Attributes that every element can have: styles, shared classes, id and accessibility.
	 *
	 * @param array $tag Tag.
	 */
	private function common( array $tag ): array {
		$attrs   = array();
		$styles  = $this->css->styles_of( $tag );
		$classes = array_values( array_intersect( $tag['classes'], $this->shared ) );
		if ( $styles ) {
			$attrs['styles'] = $styles;
		}
		if ( $classes ) {
			$attrs['classes'] = $classes;
		}
		// The name that the AI gave helps people to find the element in the layers.
		$first = array_values( array_diff( $tag['classes'], $this->shared ) )[0] ?? '';
		if ( '' !== $first && ! preg_match( '/^(is|has|js)-|\d{3,}/', $first ) ) {
			$attrs['label'] = ucfirst( trim( str_replace( array( '-', '_' ), ' ', $first ) ) );
		}
		// What HTML has no words for: dynamic data, conditions, interactions, effects.
		if ( isset( $tag['attrs']['data-wob'] ) ) {
			$more = json_decode( $tag['attrs']['data-wob'], true );
			if ( ! is_array( $more ) ) {
				$this->issue( 'invalid_json', 'data-wob' );
			}
			$attrs = array_merge( $attrs, (array) $more );
		}
		foreach ( $tag['attrs'] as $name => $value ) {
			if ( Sanitizer::is_attribute( $name ) && 'data-lucide' !== $name ) {
				$attrs['attributes'][ $name ] = $value;
			} elseif ( str_starts_with( $name, 'on' ) ) {
				$this->issue( 'script_removed', $name );
			}
		}
		return $attrs;
	}

	/**
	 * Translates one tag.
	 *
	 * @param array $tag Tag.
	 */
	private function tag( array $tag ): ?array {
		$name = $tag['tag'];
		if ( in_array( $name, self::DROPPED, true ) ) {
			$this->issue( 'script' === $name ? 'script_removed' : 'tag_removed', $name );
			return null;
		}
		if ( str_starts_with( $name, 'wob-' ) ) {
			return $this->own( $tag );
		}
		if ( preg_match( '/^h[1-6]$/', $name ) ) {
			return self::node( 'wob/heading', $this->common( $tag ) + $this->heading_text( $tag ) + array( 'level' => (int) $name[1] ) );
		}
		$icon = in_array( $name, array( 'i', 'svg', 'span' ), true ) ? $this->icon_name( $tag ) : '';
		if ( '' !== $icon ) {
			return self::node( 'wob/icon', $this->common( $tag ) + array( 'icon' => $icon ) );
		}
		switch ( $name ) {
			case 'p':
				if ( ! $this->only_text( $tag ) ) {
					return '' === trim( $this->plain( $tag ) ) && ! $tag['children'] ? null : $this->box( $tag );
				}
				return self::node( 'wob/text', $this->common( $tag ) + array( 'text' => '<p>' . trim( $this->inline( $tag['children'] ) ) . '</p>' ) ) + array( 'p' => true );
			case 'a':
			case 'button':
				return $this->link( $tag );
			case 'img':
				return self::node( 'wob/image', $this->common( $tag ) + array( 'image' => self::image( $tag ) ) );
			case 'picture':
				$image = $this->first( $tag, 'img' );
				return $image ? $this->tag( $image ) : null;
			case 'figure':
				return $this->figure( $tag );
			case 'svg':
				$this->issue( 'svg_not_supported', 'Use <wob-icon icon="NAME">, with a name from lucide.dev, or upload the drawing as an image.' );
				return null;
			case 'ul':
			case 'ol':
				return $this->list( $tag );
			case 'hr':
				return self::node( 'wob/divider', $this->common( $tag ) );
			case 'video':
				$source = $this->first( $tag, 'source' );
				return self::node(
					'wob/video',
					$this->common( $tag ) + array(
						'url'      => $tag['attrs']['src'] ?? $source['attrs']['src'] ?? '',
						'poster'   => array( 'url' => $tag['attrs']['poster'] ?? '' ),
						'autoplay' => isset( $tag['attrs']['autoplay'] ),
						'loop'     => isset( $tag['attrs']['loop'] ),
						'controls' => isset( $tag['attrs']['controls'] ),
					)
				);
			case 'iframe':
				return $this->frame( $tag );
			case 'details':
				$summary = $this->first( $tag, 'summary' );
				$inside  = array_filter( $tag['children'], static fn( array $child ): bool => 'summary' !== $child['tag'] );
				return self::node(
					'wob/accordion',
					array(),
					array(
						self::node(
							'wob/accordion-item',
							$this->common( $tag ) + array(
								'title' => $summary ? trim( $this->inline( $summary['children'] ) ) : '',
								'open'  => isset( $tag['attrs']['open'] ),
							),
							$this->children( $inside )
						),
					)
				);
			case 'form':
				return $this->form( $tag );
			case 'table':
			case 'pre':
			case 'dl':
				return self::node( 'wob/html', $this->common( $tag ) + array( 'html' => $this->raw( $tag ) ) );
			case 'input':
			case 'textarea':
			case 'select':
				$this->issue( 'field_outside_form', $name );
				return null;
		}
		return $this->only_text( $tag )
			? self::node( 'wob/text', $this->common( $tag ) + array( 'text' => trim( $this->inline( $tag['children'] ) ) ) )
			: $this->box( $tag );
	}

	/**
	 * Text of a heading, and its link if everything is inside one.
	 *
	 * @param array $tag Tag.
	 */
	private function heading_text( array $tag ): array {
		$inside = array_values( array_filter( $tag['children'], static fn( array $child ): bool => '#text' !== $child['tag'] || '' !== trim( $child['text'] ) ) );
		if ( 1 === count( $inside ) && 'a' === $inside[0]['tag'] ) {
			return array(
				'text' => trim( $this->inline( $inside[0]['children'] ) ),
				'link' => self::target( $inside[0] ),
			);
		}
		return array( 'text' => trim( $this->inline( $tag['children'] ) ) );
	}

	/**
	 * A box with elements inside.
	 *
	 * @param array $tag Tag.
	 */
	private function box( array $tag ): array {
		$known = array( 'section', 'article', 'header', 'footer', 'main', 'aside', 'nav', 'ul', 'ol', 'li', 'figure', 'blockquote' );
		$attrs = $this->common( $tag );
		// Our boxes stack their content by default. A normal box without a layout does not leave a gap.
		$base = $attrs['styles']['base']['default'] ?? array();
		if ( ! isset( $base['display'] ) ) {
			$attrs['styles']['base']['default'] = array( 'display' => 'block' ) + $base;
		} elseif ( str_contains( $base['display'], 'flex' ) || str_contains( $base['display'], 'grid' ) ) {
			$missing = array();
			if ( ! isset( $base['gap'] ) && ! isset( $base['row-gap'] ) && ! isset( $base['column-gap'] ) ) {
				$missing['gap'] = '0';
			}
			if ( str_contains( $base['display'], 'flex' ) && ! isset( $base['flex-direction'] ) && ! isset( $base['flex-flow'] ) ) {
				$missing['flex-direction'] = 'row';
			}
			$attrs['styles']['base']['default'] += $missing;
		}
		return self::node( 'wob/container', $attrs + array( 'tag' => in_array( $tag['tag'], $known, true ) ? $tag['tag'] : 'div' ), $this->children( $tag['children'] ) );
	}

	/**
	 * Whether a link looks like a button.
	 *
	 * @param array $tag Tag.
	 */
	private function is_button( array $tag ): bool {
		if ( preg_grep( '/btn|button|cta/i', $tag['classes'] ) || 'button' === ( $tag['attrs']['role'] ?? '' ) ) {
			return true;
		}
		$rules = $this->css->styles_of( $tag )['base']['default'] ?? array();
		return (bool) array_intersect_key( $rules, array_flip( array( 'background', 'background-color', 'padding', 'border', 'padding-block', 'padding-inline' ) ) );
	}

	/**
	 * A link or a button.
	 *
	 * @param array $tag Tag.
	 */
	private function link( array $tag ): array {
		$inside = array_values( array_filter( $tag['children'], static fn( array $child ): bool => '#text' !== $child['tag'] || '' !== trim( $child['text'] ) ) );
		$link   = self::target( $tag );
		if ( 1 === count( $inside ) && 'img' === $inside[0]['tag'] ) {
			$node                  = $this->tag( $inside[0] );
			$node['attrs']['link'] = $link;
			return $node;
		}
		$icon  = '';
		$after = false;
		$text  = array();
		foreach ( $inside as $child ) {
			$found = '#text' === $child['tag'] ? '' : $this->icon_name( $child );
			if ( '' !== $found && '' === $icon ) {
				$icon  = $found;
				$after = array() !== $text;
			} elseif ( $this->is_inline( $child ) ) {
				$text[] = $child;
			} else {
				// A card that is a link.
				$box                  = $this->box( $tag );
				$box['attrs']['link'] = $link;
				return $box;
			}
		}
		return self::node(
			'wob/button',
			$this->common( $tag ) + array_filter(
				array(
					'text'      => trim( $this->inline( $text ) ),
					'link'      => $link,
					'icon'      => $icon,
					'iconAfter' => $after,
					'plain'     => 'a' === $tag['tag'] && ! $this->is_button( $tag ),
				)
			)
		);
	}

	/**
	 * Target of a link.
	 *
	 * @param array $tag Tag.
	 */
	private static function target( array $tag ): array {
		return array_filter(
			array(
				'url'      => $tag['attrs']['href'] ?? '',
				'newTab'   => '_blank' === ( $tag['attrs']['target'] ?? '' ),
				'nofollow' => str_contains( $tag['attrs']['rel'] ?? '', 'nofollow' ),
			)
		);
	}

	/**
	 * Data of an image.
	 *
	 * @param array $tag Tag.
	 */
	private static function image( array $tag ): array {
		$url = $tag['attrs']['src'] ?? '';
		$id  = '' === $url ? 0 : attachment_url_to_postid( $url );
		return array_filter(
			array(
				'id'     => $id,
				'url'    => $url,
				'width'  => (int) ( $tag['attrs']['width'] ?? 0 ),
				'height' => (int) ( $tag['attrs']['height'] ?? 0 ),
			)
		) + array( 'alt' => $tag['attrs']['alt'] ?? '' );
	}

	/**
	 * A figure: an image with its caption, or a box.
	 *
	 * @param array $tag Tag.
	 */
	private function figure( array $tag ): array {
		$image   = $this->first( $tag, 'img' );
		$caption = $this->first( $tag, 'figcaption' );
		$others  = array_filter( $tag['children'], static fn( array $child ): bool => ! in_array( $child['tag'], array( 'img', 'picture', 'figcaption' ), true ) && ( '#text' !== $child['tag'] || '' !== trim( $child['text'] ) ) );
		if ( ! $image || $others ) {
			return $this->box( $tag );
		}
		return self::node(
			'wob/image',
			$this->common( $tag ) + array(
				'image'   => self::image( $image ),
				'caption' => $caption ? trim( $this->inline( $caption['children'] ) ) : '',
			)
		);
	}

	/**
	 * A list of texts, or a list of boxes.
	 *
	 * @param array $tag Tag.
	 */
	private function list( array $tag ): array {
		$items = array();
		foreach ( $tag['children'] as $item ) {
			if ( 'li' !== $item['tag'] ) {
				continue;
			}
			$icon = '';
			$rest = array();
			foreach ( $item['children'] as $child ) {
				$found = '#text' === $child['tag'] ? '' : $this->icon_name( $child );
				if ( '' !== $found ) {
					$icon = $found;
				} else {
					$rest[] = $child;
				}
			}
			if ( ! $this->only_text( array( 'children' => $rest ) + $item ) ) {
				return $this->box( $tag );
			}
			$items[] = array_filter(
				array(
					'text' => trim( $this->inline( $rest ) ),
					'icon' => $icon,
				)
			);
		}
		return self::node(
			'wob/list',
			$this->common( $tag ) + array(
				'items'   => $items,
				'ordered' => 'ol' === $tag['tag'],
			)
		);
	}

	/**
	 * Name of the icon that a tag asks for, or an empty string.
	 *
	 * @param array $tag Tag.
	 */
	private function icon_name( array $tag ): string {
		$names = array( $tag['attrs']['data-lucide'] ?? '' );
		if ( 'wob-icon' === $tag['tag'] ) {
			$names[] = $tag['attrs']['icon'] ?? $tag['attrs']['name'] ?? '';
		}
		foreach ( $tag['classes'] as $class ) {
			$names[] = preg_match( '/^(lucide|fa)-/', $class ) ? $class : '';
		}
		foreach ( array_filter( $names ) as $name ) {
			$own = Icons::closest( $name );
			if ( '' !== $own ) {
				return $own;
			}
		}
		return '';
	}

	/**
	 * Something embedded from another site.
	 *
	 * @param array $tag Tag.
	 */
	private function frame( array $tag ): ?array {
		$url = $tag['attrs']['src'] ?? '';
		if ( preg_match( '#(youtube(-nocookie)?\.com|youtu\.be|vimeo\.com)/#', $url ) ) {
			return self::node( 'wob/video', $this->common( $tag ) + array( 'url' => $url ) );
		}
		if ( preg_match( '#google\.[a-z.]+/maps|openstreetmap\.org#', $url ) ) {
			$query = array();
			wp_parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $query );
			return self::node( 'wob/map', $this->common( $tag ) + array( 'address' => $query['q'] ?? '' ) );
		}
		$this->issue( 'embed_not_allowed', $url );
		return null;
	}

	/**
	 * A form.
	 *
	 * @param array $tag Tag.
	 */
	private function form( array $tag ): array {
		$labels = array();
		$fields = array();
		$button = '';
		$walk   = function ( array $tags, string $label ) use ( &$walk, &$labels, &$fields, &$button ): void {
			foreach ( $tags as $child ) {
				if ( '#text' === $child['tag'] ) {
					continue;
				}
				$type = $child['attrs']['type'] ?? 'text';
				if ( 'label' === $child['tag'] ) {
					$text = trim( $this->plain( $child ) );
					$labels[ $child['attrs']['for'] ?? '' ] = $text;
					$walk( $child['children'], $text );
				} elseif ( 'button' === $child['tag'] || ( 'input' === $child['tag'] && in_array( $type, array( 'submit', 'button' ), true ) ) ) {
					$button = 'button' === $child['tag'] ? trim( $this->plain( $child ) ) : ( $child['attrs']['value'] ?? '' );
				} elseif ( in_array( $child['tag'], self::FIELDS, true ) ) {
					if ( 'hidden' === $type || 'password' === $type ) {
						$this->issue( 'field_not_supported', $type );
						continue;
					}
					$options = array();
					foreach ( 'select' === $child['tag'] ? $child['children'] : array() as $option ) {
						if ( 'option' === $option['tag'] && '' !== trim( $this->plain( $option ) ) && '' !== ( $option['attrs']['value'] ?? 'x' ) ) {
							$options[] = trim( $this->plain( $option ) );
						}
					}
					$known    = array( 'email', 'tel', 'url', 'number', 'date', 'time', 'file', 'checkbox', 'radio' );
					$fields[] = array(
						'type'        => 'input' === $child['tag'] ? ( in_array( $type, $known, true ) ? $type : 'text' ) : $child['tag'],
						'label'       => $labels[ $child['attrs']['id'] ?? '-' ] ?? ( '' !== $label ? $label : ( $child['attrs']['placeholder'] ?? $child['attrs']['name'] ?? '' ) ),
						'placeholder' => $child['attrs']['placeholder'] ?? '',
						'required'    => isset( $child['attrs']['required'] ),
						'options'     => implode( "\n", $options ),
					);
				} else {
					$walk( $child['children'], '' );
				}
			}
		};
		$walk( $tag['children'], '' );
		return self::node(
			'wob/form',
			$this->common( $tag ) + array_filter(
				array(
					'fields' => $fields,
					'button' => $button,
				)
			)
		);
	}

	/**
	 * One of our elements, written as <wob-name>.
	 *
	 * @param array $tag Tag.
	 */
	private function own( array $tag ): ?array {
		$type = 'wob/' . substr( $tag['tag'], 4 );
		if ( ! Registry::has( $type ) ) {
			$this->issue( 'unknown_element', $tag['tag'] );
			return null;
		}
		$attrs    = $this->common( $tag );
		$controls = array();
		// HTML writes every name in lowercase.
		foreach ( Registry::controls( $type ) as $name => $control ) {
			$controls[ strtolower( str_replace( '-', '', $name ) ) ] = array( $name, $control );
		}
		foreach ( $tag['attrs'] as $given => $value ) {
			[ $name, $control ] = $controls[ str_replace( '-', '', $given ) ] ?? array( '', null );
			if ( $control ) {
				$decoded        = preg_match( '/^\s*[\[{]/', $value ) ? json_decode( $value, true ) : null;
				$attrs[ $name ] = $decoded ?? ( 'toggle' === $control['type'] && '' === $value ? true : $value );
			} elseif ( ! in_array( $given, array( 'class', 'style', 'data-wob' ), true ) && ! Sanitizer::is_attribute( $given ) ) {
				$this->issue( 'unknown_attribute', $tag['tag'] . ' ' . $given );
			}
		}
		$inside = Registry::get( $type )['wob']['container'] ?? false ? $this->children( $tag['children'] ) : array();
		if ( ! $inside && $tag['children'] && isset( $controls['text'] ) && ! isset( $attrs['text'] ) ) {
			$attrs['text'] = trim( $this->inline( $tag['children'] ) );
		}
		return self::node( $type, $attrs, $inside );
	}

	/**
	 * First tag with a name, at any depth.
	 *
	 * @param array  $tag  Tag.
	 * @param string $name Name.
	 */
	private function first( array $tag, string $name ): ?array {
		foreach ( $tag['children'] as $child ) {
			if ( $child['tag'] === $name ) {
				return $child;
			}
			$found = '#text' === $child['tag'] ? null : $this->first( $child, $name );
			if ( $found ) {
				return $found;
			}
		}
		return null;
	}

	/**
	 * Writes a tag again as HTML, without its classes and with its styles.
	 *
	 * @param array $tag Tag.
	 */
	private function raw( array $tag ): string {
		if ( '#text' === $tag['tag'] ) {
			return esc_html( $tag['text'] );
		}
		$style = '';
		foreach ( $this->css->styles_of( $tag )['base']['default'] ?? array() as $property => $value ) {
			$style .= "$property:$value;";
		}
		$attrs = '';
		foreach ( array_diff_key( $tag['attrs'], array( 'class' => 1, 'style' => 1 ) ) + array_filter( array( 'style' => $style ) ) as $name => $value ) {
			$attrs .= ' ' . $name . '="' . esc_attr( $value ) . '"';
		}
		$void = in_array( $tag['tag'], array( 'br', 'hr', 'img', 'col', 'wbr' ), true );
		return "<{$tag['tag']}$attrs>" . ( $void ? '' : implode( '', array_map( array( $this, 'raw' ), $tag['children'] ) ) . "</{$tag['tag']}>" );
	}
}
