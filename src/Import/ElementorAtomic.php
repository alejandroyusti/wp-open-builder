<?php
/**
 * Converts the elements of the new format of Elementor.
 *
 * @package WPOpenBuilder
 */

namespace WPOpenBuilder\Import;

/**
 * Every value says its type: {"$$type": "size", "value": {"size": 10, "unit": "px"}}. Styles are CSS properties already.
 */
final class ElementorAtomic {

	/** Sides of their logical properties. */
	private const SIDES = array(
		'block-start'  => 'top',
		'inline-end'   => 'right',
		'block-end'    => 'bottom',
		'inline-start' => 'left',
		'start-start'  => 'top-left',
		'start-end'    => 'top-right',
		'end-end'      => 'bottom-right',
		'end-start'    => 'bottom-left',
	);

	private const DEVICES = array(
		'desktop'      => 'base',
		'tablet'       => 'tablet',
		'mobile'       => 'mobile',
		'tablet_extra' => '',
		'mobile_extra' => '',
		'laptop'       => '',
		'widescreen'   => '',
	);

	/**
	 * Prepares it.
	 *
	 * @param Report    $report   Report.
	 * @param array     $globals  Global design.
	 * @param Elementor $elements Converts what is inside.
	 */
	public function __construct( private readonly Report $report, private readonly array $globals, private readonly Elementor $elements ) {}

	/**
	 * Converts one element.
	 *
	 * @param array  $element Element.
	 * @param string $name    Type.
	 */
	public function element( array $element, string $name ): ?array {
		$s        = array_map( array( $this, 'plain' ), (array) ( $element['settings'] ?? array() ) );
		$look     = new Look();
		$attrs    = array( 'label' => (string) ( $element['editor_settings']['title'] ?? '' ) );
		$children = array_values( array_filter( (array) ( $element['elements'] ?? array() ), 'is_array' ) );
		$css      = '';
		foreach ( (array) ( $element['styles'] ?? array() ) as $style ) {
			$css .= $this->style( is_array( $style ) ? $style : array(), $look );
		}
		foreach ( array_filter( (array) ( $s['classes'] ?? array() ), 'is_string' ) as $class ) {
			if ( isset( $this->globals['classes'][ $class ] ) ) {
				$attrs['classes'][] = $this->globals['classes'][ $class ];
			}
		}
		$attrs['css'] = $css;
		if ( ! empty( $s['_cssid'] ) && is_string( $s['_cssid'] ) ) {
			$attrs['attributes']['id'] = $s['_cssid'];
		}
		foreach ( (array) ( $s['attributes'] ?? array() ) as $pair ) {
			if ( is_array( $pair ) && is_string( $pair['key'] ?? null ) ) {
				$attrs['attributes'][ $pair['key'] ] = (string) ( $pair['value'] ?? '' );
			}
		}
		$link = $this->link( $s['link'] ?? null );
		$text = static fn( string $key ): string => is_scalar( $s[ $key ] ?? null ) ? (string) $s[ $key ] : '';
		$box  = fn( array $defaults ): array => Pieces::node( 'container', $attrs + array( 'tag' => $text( 'tag' ), 'link' => $link ), $this->elements->convert( $children, 'container' ), $look->under( new Look( $defaults ) ) );

		switch ( $name ) {
			case 'e-flexbox':
				return $box( array( 'flex-direction' => 'row', 'gap' => '10px', 'padding' => '10px' ) );
			case 'e-div-block':
				return $box( array( 'display' => 'block', 'padding' => '10px' ) );
			case 'e-grid':
				return $box( array( 'display' => 'grid', 'grid-template-columns' => 'repeat(3, minmax(0, 1fr))', 'gap' => '10px', 'padding' => '10px' ) );
			case 'e-list':
			case 'e-list-item':
			case 'e-list-item-content':
			case 'e-tab-content':
			case 'e-form':
			case 'e-collection-loop':
				if ( in_array( $name, array( 'e-form', 'e-collection-loop' ), true ) ) {
					$this->report->add( 'partial', $name );
				}
				return $box( array( 'gap' => '10px' ) );
			case 'e-list-item-marker':
				return null;
			case 'e-heading':
				return Pieces::heading( $text( 'title' ), $text( 'tag' ) ?: 'h2', $look, $attrs + array_filter( array( 'link' => $link ) ) );
			case 'e-paragraph':
				$tag = in_array( $text( 'tag' ), array( 'span', 'p' ), true ) ? $text( 'tag' ) : 'p';
				return Pieces::node( 'text', $attrs + array( 'text' => $link ? '<p><a href="' . esc_url( $link['url'] ) . '">' . $text( 'paragraph' ) . '</a></p>' : "<$tag>" . $text( 'paragraph' ) . "</$tag>" ), array(), $look );
			case 'e-button':
				return Pieces::node( 'button', $attrs + array( 'text' => $text( 'text' ), 'link' => $link ), array(), $look->under( new Look( array( 'background-color' => '#375EFB', 'color' => '#ffffff', 'padding' => '12px 24px', 'border-radius' => '2px' ) ) ) );
			case 'e-image':
				return Pieces::node( 'image', $attrs + array( 'image' => $this->image( $s['image'] ?? null ), 'link' => $link ), array(), null, array( 'image' => $look ) );
			case 'e-svg':
				return Pieces::node( 'image', $attrs + array( 'image' => $this->image( array( 'src' => $s['svg'] ?? null ) ), 'link' => $link ), array(), $look->under( new Look( array( 'width' => '65px' ) ) ) );
			case 'e-divider':
				return Pieces::node( 'divider', $attrs, array(), $look );
			case 'e-youtube':
			case 'e-self-hosted-video':
				$source = $s['source'] ?? '';
				$url    = is_array( $source ) ? (string) ( $source['url'] ?? wp_get_attachment_url( (int) ( $source['id'] ?? 0 ) ) ) : (string) $source;
				return Pieces::node( 'video', $attrs + array( 'url' => $url, 'poster' => $this->image( $s['poster'] ?? null ), 'autoplay' => ! empty( $s['autoplay'] ), 'loop' => ! empty( $s['loop'] ) ), array(), $look );
			case 'e-google-maps':
				return Pieces::node( 'map', $attrs + array( 'address' => $text( 'location' ), 'zoom' => (int) $text( 'zoom' ) ?: 10 ), array(), $look );
			case 'e-tabs':
				$titles = $this->find( $children, 'e-tab' );
				$tabs   = array();
				foreach ( $this->find( $children, 'e-tab-content' ) as $index => $content ) {
					$tabs[] = Pieces::node( 'tab', array( 'title' => $this->words( $titles[ $index ] ?? array() ) ), $this->elements->convert( (array) ( $content['elements'] ?? array() ), 'container' ) );
				}
				return Pieces::node( 'tabs', $attrs, $tabs, $look );
			case 'e-accordion':
				$items = array();
				foreach ( $this->find( $children, 'e-accordion-item' ) as $index => $item ) {
					$inside  = (array) ( $item['elements'] ?? array() );
					$content = $this->find( $inside, 'e-accordion-item-content' )[0] ?? array();
					$items[] = Pieces::node( 'accordion-item', array( 'title' => $this->words( $this->find( $inside, 'e-accordion-item-title' )[0] ?? array() ), 'open' => 0 === $index && 'expanded' === $text( 'default_state' ) ), $this->elements->convert( (array) ( $content['elements'] ?? array() ), 'container' ) );
				}
				return Pieces::node( 'accordion', $attrs + array( 'single' => 'multiple' !== $text( 'max_expanded' ), 'faq' => ! empty( $s['faq_schema'] ) ), $items, $look );
		}
		return Pieces::missing( $name, $this->report, $this->elements->convert( $children, 'container' ) );
	}

	/**
	 * Elements of a type, at any depth.
	 *
	 * @param array[] $elements Elements.
	 * @param string  $type     Type.
	 * @return array[]
	 */
	private function find( array $elements, string $type ): array {
		$out = array();
		foreach ( $elements as $element ) {
			if ( in_array( $type, array( $element['elType'] ?? '', $element['widgetType'] ?? '' ), true ) ) {
				$out[] = $element;
			} else {
				array_push( $out, ...$this->find( (array) ( $element['elements'] ?? array() ), $type ) );
			}
		}
		return $out;
	}

	/**
	 * The text inside an element.
	 *
	 * @param array $element Element.
	 */
	private function words( array $element ): string {
		$out = '';
		foreach ( array( 'title', 'paragraph', 'text' ) as $key ) {
			$value = $this->plain( $element['settings'][ $key ] ?? '' );
			$out  .= is_string( $value ) ? ' ' . wp_strip_all_tags( $value ) : '';
		}
		foreach ( (array) ( $element['elements'] ?? array() ) as $child ) {
			$out .= ' ' . $this->words( (array) $child );
		}
		return trim( $out );
	}

	/**
	 * A value without its types.
	 *
	 * @param mixed $value Value.
	 */
	public function plain( mixed $value ): mixed {
		if ( ! is_array( $value ) ) {
			return $value;
		}
		$type = $value['$$type'] ?? '';
		if ( '' === $type ) {
			return array_map( array( $this, 'plain' ), $value );
		}
		$inside = $value['value'] ?? '';
		if ( str_starts_with( (string) $type, 'global-' ) ) {
			return $this->globals['variables'][ (string) $inside ] ?? '';
		}
		if ( 'dynamic' === $type ) {
			$this->report->add( 'dynamic', (string) ( $inside['name'] ?? 'dynamic' ) );
			return '';
		}
		if ( 'size' === $type && is_array( $inside ) ) {
			$size = (string) $this->plain( $inside['size'] ?? '' );
			$unit = (string) $this->plain( $inside['unit'] ?? 'px' );
			return '' === $size && 'auto' !== $unit ? '' : ( 'auto' === $unit ? 'auto' : ( 'custom' === $unit ? $size : $size . $unit ) );
		}
		if ( str_starts_with( (string) $type, 'html-v' ) && is_array( $inside ) ) {
			return $this->plain( $inside['content'] ?? '' );
		}
		return $this->plain( $inside );
	}

	/**
	 * A link.
	 *
	 * @param mixed $link Value.
	 */
	private function link( mixed $link ): ?array {
		if ( ! is_array( $link ) ) {
			return null;
		}
		$to  = $link['destination'] ?? $link['href'] ?? '';
		$url = is_array( $to ) ? (string) get_permalink( (int) ( $to['id'] ?? 0 ) ) : ( is_numeric( $to ) ? (string) get_permalink( (int) $to ) : (string) $to );
		return Pieces::link( $url, ! empty( $link['isTargetBlank'] ) );
	}

	/**
	 * An image.
	 *
	 * @param mixed $image Value.
	 */
	private function image( mixed $image ): ?array {
		$src = is_array( $image ) ? $image['src'] ?? null : null;
		if ( ! is_array( $src ) ) {
			return null;
		}
		$id = (int) ( $src['id'] ?? 0 );
		return ElementorValues::picture(
			array(
				'id'  => $id,
				'url' => (string) ( ( $src['url'] ?? '' ) ?: ( $id ? wp_get_attachment_url( $id ) : '' ) ),
				'alt' => is_string( $src['alt'] ?? null ) ? $src['alt'] : '',
			)
		);
	}

	/**
	 * Adds one style with all its variants. Returns the CSS written by hand.
	 *
	 * @param array $style Style.
	 * @param Look  $look  Where to add it.
	 */
	public function style( array $style, Look $look ): string {
		$css = '';
		foreach ( (array) ( $style['variants'] ?? array() ) as $variant ) {
			$device = self::DEVICES[ (string) ( $variant['meta']['breakpoint'] ?? 'desktop' ) ] ?? '';
			$state  = (string) ( ( $variant['meta']['state'] ?? '' ) ?: 'default' );
			if ( '' === $device || ! in_array( $state, array( 'default', 'hover', 'focus', 'active' ), true ) ) {
				$this->report->add( 'style', trim( ( $variant['meta']['breakpoint'] ?? '' ) . ' ' . $state ) );
				continue;
			}
			foreach ( (array) ( $variant['props'] ?? array() ) as $property => $value ) {
				$this->property( (string) $property, $value, $look, $device, $state );
			}
			$raw = $variant['custom_css']['raw'] ?? '';
			if ( is_string( $raw ) && '' !== $raw && 'base' === $device && 'default' === $state ) {
				// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- It is how Elementor saves this text.
				$css .= "selector {\n" . base64_decode( $raw ) . "\n}\n";
			}
		}
		return $css;
	}

	/**
	 * Adds one property.
	 *
	 * @param string $property Property.
	 * @param mixed  $value    Value with types.
	 * @param Look   $look     Styles.
	 * @param string $device   Device.
	 * @param string $state    State.
	 */
	private function property( string $property, mixed $value, Look $look, string $device, string $state ): void {
		$plain    = $this->plain( $value );
		$physical = str_replace( array( 'inset-block-start', 'inset-inline-end', 'inset-block-end', 'inset-inline-start' ), array( 'top', 'right', 'bottom', 'left' ), $property );
		$set      = static fn( string $name, mixed $css ): Look => $look->set( $name, is_scalar( $css ) ? (string) $css : '', $device, $state );

		if ( ! is_array( $plain ) ) {
			if ( 'font-family' === $property && is_string( $plain ) && '' !== $plain ) {
				$this->report->font( $plain );
				$plain = '"' . str_replace( '"', '', $plain ) . '", sans-serif';
			}
			$set( $physical, $plain );
			return;
		}
		if ( 'background' === $property ) {
			$set( 'background-color', $plain['color'] ?? '' );
			$images = array();
			foreach ( (array) ( $value['value']['background-overlay']['value'] ?? array() ) as $layer ) {
				$inside = $this->plain( $layer );
				switch ( $layer['$$type'] ?? '' ) {
					case 'background-color-overlay':
						$images[] = 'linear-gradient(' . ( $inside['color'] ?? 'transparent' ) . ' 0 100%)';
						break;
					case 'background-gradient-overlay':
						$stops = array();
						foreach ( (array) ( $inside['stops'] ?? array() ) as $stop ) {
							$stops[] = ( $stop['color'] ?? 'transparent' ) . ' ' . (float) ( $stop['offset'] ?? 0 ) . '%';
						}
						$images[] = 'radial' === ( $inside['type'] ?? '' ) ? 'radial-gradient(circle at ' . ( $inside['positions'] ?? 'center center' ) . ', ' . implode( ', ', $stops ) . ')' : 'linear-gradient(' . (float) ( $inside['angle'] ?? 180 ) . 'deg, ' . implode( ', ', $stops ) . ')';
						break;
					case 'background-image-overlay':
						$image = $this->image( $inside['image'] ?? null );
						if ( $image ) {
							$images[] = 'url("' . esc_url_raw( $image['url'] ) . '")';
							foreach ( array( 'size', 'position', 'repeat', 'attachment' ) as $part ) {
								$given = $inside[ $part ] ?? '';
								$set( 'background-' . $part, is_array( $given ) ? implode( ' ', array_filter( $given, 'is_scalar' ) ) : $given );
							}
						}
				}
			}
			$set( 'background-image', implode( ', ', $images ) );
			return;
		}
		if ( 'box-shadow' === $property ) {
			$set(
				$property,
				implode( ', ', array_map( static fn( array $one ): string => trim( implode( ' ', array( $one['hOffset'] ?? '0', $one['vOffset'] ?? '0', $one['blur'] ?? '0', $one['spread'] ?? '0', $one['color'] ?? 'rgba(0,0,0,.5)', $one['position'] ?? '' ) ) ), array_filter( $plain, 'is_array' ) ) )
			);
			return;
		}
		if ( array_intersect_key( $plain, self::SIDES ) ) {
			foreach ( $plain as $side => $size ) {
				$side = self::SIDES[ $side ] ?? '';
				$set(
					match ( $property ) {
						'border-radius' => "border-$side-radius",
						'border-width'  => "border-$side-width",
						default         => "$property-$side",
					},
					$size
				);
			}
			return;
		}
		if ( 'gap' === $property ) {
			$set( 'row-gap', $plain['row'] ?? '' );
			$set( 'column-gap', $plain['column'] ?? '' );
			return;
		}
		if ( 'flex' === $property ) {
			$set( 'flex', trim( ( $plain['flexGrow'] ?? 0 ) . ' ' . ( $plain['flexShrink'] ?? 1 ) . ' ' . ( ( $plain['flexBasis'] ?? '' ) ?: 'auto' ) ) );
			return;
		}
		if ( 'object-position' === $property ) {
			$set( $property, implode( ' ', array_filter( $plain, 'is_scalar' ) ) );
			return;
		}
		$this->report->add( 'style', $property );
	}
}
