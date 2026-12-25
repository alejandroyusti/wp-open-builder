<?php
/**
 * Reads one Divi module, of version 4 or 5.
 *
 * @package WPOpenBuilder
 */

namespace WPOpenBuilder\Import;

/**
 * Version 4 saves flat texts ("title_font_size_tablet") and version 5 a tree
 * (title > decoration > font > font > tablet > value > size). Each value is asked with both names.
 */
final class DiviValues {

	public const DEVICES = array(
		'base'   => array( '', 'desktop' ),
		'tablet' => array( '_tablet', 'tablet' ),
		'mobile' => array( '_phone', 'phone' ),
	);

	/** Short names of the parts of a path, so the map can be read. */
	private const SHORT = array(
		'M'   => 'module',
		'IC'  => 'innerContent',
		'ADV' => 'advanced',
		'DEC' => 'decoration',
	);

	/**
	 * Keeps a module.
	 *
	 * @param string $type    Name without prefix, with hyphens.
	 * @param array  $attrs   Attributes as they were saved.
	 * @param bool   $five    Whether it is of version 5.
	 * @param string $content Text inside, on version 4.
	 * @param self[] $children Modules inside.
	 * @param Report $report  Report.
	 * @param array  $globals Colors by id.
	 */
	public function __construct(
		public readonly string $type,
		public readonly array $attrs,
		public readonly bool $five,
		public readonly string $content,
		public readonly array $children,
		public readonly Report $report,
		private readonly array $globals
	) {}

	/**
	 * A value, without changing it.
	 *
	 * @param string $four   Name on version 4.
	 * @param string $path   Path on version 5. The star is the device and the state.
	 * @param string $device Device.
	 * @param string $state  default or hover.
	 */
	public function raw( string $four, string $path = '', string $device = 'base', string $state = 'default' ): mixed {
		[ $suffix, $name ] = self::DEVICES[ $device ];
		if ( ! $this->five ) {
			if ( 'content' === $four ) {
				return 'base' === $device && 'default' === $state ? $this->content : '';
			}
			if ( 'hover' === $state ) {
				$on = (string) ( $this->attrs[ $four . '__hover_enabled' ] ?? '' );
				return 'base' === $device && str_starts_with( $on, 'on' ) ? $this->attrs[ $four . '__hover' ] ?? '' : '';
			}
			return $this->attrs[ $four . $suffix ] ?? '';
		}
		if ( '' === $path ) {
			return '';
		}
		$value = $this->attrs;
		foreach ( explode( '.', $path ) as $step ) {
			foreach ( '*' === $step ? array( $name, 'hover' === $state ? 'hover' : 'value' ) : array( self::SHORT[ $step ] ?? $step ) as $key ) {
				if ( ! is_array( $value ) || ! array_key_exists( $key, $value ) ) {
					return '';
				}
				$value = $value[ $key ];
			}
		}
		return $value;
	}

	/**
	 * A value as text, with the colors of the site already found.
	 *
	 * @param string $four   Name on version 4.
	 * @param string $path   Path on version 5.
	 * @param string $device Device.
	 * @param string $state  State.
	 */
	public function get( string $four, string $path = '', string $device = 'base', string $state = 'default' ): string {
		$value = $this->raw( $four, $path, $device, $state );
		return is_scalar( $value ) ? $this->resolve( (string) $value ) : '';
	}

	/**
	 * Whether a switch is on.
	 *
	 * @param string $four     Name on version 4.
	 * @param string $path     Path on version 5.
	 * @param bool   $fallback If it is not saved.
	 */
	public function on( string $four, string $path = '', bool $fallback = false ): bool {
		$value = $this->raw( $four, $path );
		return '' === $value || ! is_scalar( $value ) ? $fallback : in_array( $value, array( 'on', 'yes', '1', true, 1 ), true );
	}

	/**
	 * Changes the references to global values.
	 *
	 * @param string $value Value.
	 */
	public function resolve( string $value ): string {
		if ( ! str_contains( $value, 'gcid-' ) && ! str_contains( $value, '$variable(' ) && ! str_contains( $value, 'gvid-' ) ) {
			return $value;
		}
		$find  = function ( string $id, string $kind = 'color' ): string {
			if ( isset( $this->globals[ $id ] ) ) {
				return $this->globals[ $id ];
			}
			/* translators: 1: kind of value. 2: its name. */
			$this->report->add( 'style', sprintf( __( 'Global value %1$s %2$s', 'wp-open-builder' ), $kind, $id ) );
			return '';
		};
		$value = (string) preg_replace_callback(
			'/\$variable\((\{.*?\})\)\$/s',
			function ( array $found ) use ( $find ): string {
				$data = json_decode( str_replace( '\u0022', '"', $found[1] ), true );
				$name = (string) ( $data['value']['name'] ?? '' );
				if ( 'content' === ( $data['type'] ?? '' ) && ! str_starts_with( $name, 'g' ) ) {
					$this->report->add( 'dynamic', $name );
					return '';
				}
				return $find( $name, (string) ( $data['type'] ?? '' ) );
			},
			$value
		);
		$value = (string) preg_replace_callback( '/var\(--(g[cv]id-[\w-]+)\)/', static fn( array $found ): string => $find( $found[1] ), $value );
		return (string) preg_replace_callback( '/^g[cv]id-[\w-]+$/', static fn( array $found ): string => $find( $found[0] ), $value );
	}

	/**
	 * Four sides: "10px|20px|10px|20px|true|true" or a list with their names.
	 *
	 * @param mixed $value Value.
	 * @return array{top?: string, right?: string, bottom?: string, left?: string}
	 */
	private static function sides( mixed $value ): array {
		$names = array( 'top', 'right', 'bottom', 'left' );
		if ( is_string( $value ) ) {
			$value = str_contains( $value, '|' ) ? array_combine( $names, array_slice( array_pad( explode( '|', $value ), 4, '' ), 0, 4 ) ) : array();
		}
		return is_array( $value ) ? array_filter( array_map( static fn( $size ): string => is_scalar( $size ) ? self::size( (string) $size ) : '', array_intersect_key( $value, array_flip( $names ) ) ), static fn( string $one ): bool => '' !== $one ) : array();
	}

	/**
	 * Numbers without a unit are pixels.
	 *
	 * @param string $size Size.
	 */
	public static function size( string $size ): string {
		return is_numeric( $size ) && 0.0 !== (float) $size ? $size . 'px' : $size;
	}

	/**
	 * Adds one property for every device and for the mouse.
	 *
	 * @param Look   $look     Styles.
	 * @param string $property Property.
	 * @param string $four     Name on version 4.
	 * @param string $path     Path on version 5.
	 * @param bool   $size     Whether it is a size.
	 */
	public function one( Look $look, string $property, string $four, string $path = '', bool $size = false ): Look {
		foreach ( array_keys( self::DEVICES ) as $device ) {
			$value = $this->get( $four, $path, $device );
			$look->set( $property, $size ? self::size( $value ) : $value, $device );
		}
		$value = $this->get( $four, $path, 'base', 'hover' );
		return $look->set( $property, $size ? self::size( $value ) : $value, 'base', 'hover' );
	}

	/**
	 * How a text looks.
	 *
	 * @param string    $four Prefix on version 4, like "header" in header_font_size.
	 * @param string    $path Path on version 5, like "title.DEC.font".
	 * @param Look|null $look To add to it.
	 */
	public function font( string $four, string $path = '', ?Look $look = null ): Look {
		$look  ??= new Look();
		$inside  = '' === $path ? '' : $path . '.font.*.';
		foreach ( array(
			'font-size'      => array( '_font_size', 'size', true ),
			'letter-spacing' => array( '_letter_spacing', 'letterSpacing', true ),
			'line-height'    => array( '_line_height', 'lineHeight', false ),
			'color'          => array( '_text_color', 'color', false ),
			'text-align'     => array( '_text_align', 'textAlign', false ),
		) as $property => [ $name, $key, $size ] ) {
			$this->one( $look, $property, $four . $name, '' === $inside ? '' : $inside . $key, $size );
		}
		foreach ( array_keys( self::DEVICES ) as $device ) {
			if ( $this->five ) {
				$family = '' === $inside ? '' : $this->get( '', $inside . 'family', $device );
				$weight = '' === $inside ? '' : $this->get( '', $inside . 'weight', $device );
				$style  = '' === $inside ? array() : (array) $this->raw( '', $inside . 'style', $device );
			} else {
				$parts  = array_pad( explode( '|', $this->get( $four . '_font', '', $device ) ), 6, '' );
				$family = $parts[0];
				$weight = 'on' === $parts[1] ? '700' : $parts[1];
				$style  = array_keys( array_filter( array( 'italic' => 'on' === $parts[2], 'uppercase' => 'on' === $parts[3], 'underline' => 'on' === $parts[4], 'capitalize' => 'on' === $parts[5] ) ) );
			}
			if ( '' !== $family && 'none' !== $family ) {
				$look->set( 'font-family', str_starts_with( $family, 'var(' ) ? $family : '"' . str_replace( '"', '', $family ) . '", sans-serif', $device );
				if ( ! str_starts_with( $family, 'var(' ) ) {
					$this->report->font( $family );
				}
			}
			$look->set( 'font-weight', $weight, $device );
			$look->set( 'font-style', in_array( 'italic', $style, true ) ? 'italic' : '', $device );
			$look->set( 'text-transform', in_array( 'uppercase', $style, true ) ? 'uppercase' : ( in_array( 'capitalize', $style, true ) ? 'capitalize' : '' ), $device );
			$look->set( 'text-decoration', in_array( 'underline', $style, true ) ? 'underline' : '', $device );
		}
		return $look;
	}

	/**
	 * Level of a title.
	 *
	 * @param string $four     Name on version 4.
	 * @param string $path     Path of the font on version 5.
	 * @param string $fallback If it is not saved.
	 */
	public function level( string $four, string $path, string $fallback ): string {
		return $this->get( $four, $path . '.font.*.headingLevel' ) ?: $fallback;
	}

	/**
	 * Color, gradient and image of a background.
	 *
	 * @param Look   $look   Styles.
	 * @param string $four   Prefix on version 4, usually empty.
	 * @param string $path   Path on version 5.
	 * @param string $color  Name of the color on version 4.
	 */
	public function background( Look $look, string $four = '', string $path = 'M.DEC.background', string $color = 'background_color' ): void {
		$at = '' === $path ? '' : $path . '.*.';
		$is = static fn( string $end ): string => '' === $at ? '' : $at . $end;
		$this->one( $look, 'background-color', $four . $color, $is( 'color' ) );
		foreach ( array_keys( self::DEVICES ) as $device ) {
			$layers = array();
			if ( 'on' === $this->get( $four . 'use_background_color_gradient', $is( 'gradient.enabled' ), $device ) ) {
				$stops = $this->raw( $four . 'background_color_gradient_stops', $is( 'gradient.stops' ), $device );
				if ( is_array( $stops ) ) {
					$stops = array_map( fn( $stop ): string => $this->resolve( (string) ( $stop['color'] ?? 'transparent' ) ) . ' ' . (float) ( $stop['position'] ?? 0 ) . '%', $stops );
				} elseif ( '' !== $stops ) {
					$stops = array_map( fn( string $stop ): string => (string) preg_replace_callback( '/^gcid-[\w-]+/', fn( array $id ): string => $this->resolve( $id[0] ), trim( $stop ) ), explode( '|', (string) $stops ) );
				} else {
					$stops = array( $this->get( $four . 'background_color_gradient_start' ) ?: '#2b87da', $this->get( $four . 'background_color_gradient_end' ) ?: '#29c4a9' );
				}
				$type     = $this->get( $four . 'background_color_gradient_type', $is( 'gradient.type' ), $device );
				$layers[] = in_array( $type, array( 'radial', 'circular', 'elliptical' ), true )
					? 'radial-gradient(' . ( 'elliptical' === $type ? 'ellipse' : 'circle' ) . ' at ' . ( $this->get( $four . 'background_color_gradient_direction_radial', $is( 'gradient.directionRadial' ), $device ) ?: 'center' ) . ', ' . implode( ', ', $stops ) . ')'
					: 'linear-gradient(' . ( $this->get( $four . 'background_color_gradient_direction', $is( 'gradient.direction' ), $device ) ?: '180deg' ) . ', ' . implode( ', ', $stops ) . ')';
			}
			$image = $this->get( $four . 'background_image', $is( 'image.url' ), $device );
			if ( '' !== $image ) {
				$layers[] = 'url("' . esc_url_raw( $image ) . '")';
				$size     = $this->get( $four . 'background_size', $is( 'image.size' ), $device );
				$look->set( 'background-size', 'initial' === $size ? 'auto' : ( in_array( $size, array( 'contain', 'cover', 'auto' ), true ) ? $size : 'cover' ), $device );
				$position = strtr( $this->get( $four . 'background_position', $is( 'image.position' ), $device ), '_', ' ' );
				$look->set( 'background-position', '' === $position ? 'center' : $position, $device );
				$look->set( 'background-repeat', $this->get( $four . 'background_repeat', $is( 'image.repeat' ), $device ) ?: 'no-repeat', $device );
				if ( 'on' === $this->get( $four . 'parallax', $is( 'image.parallax.enabled' ), $device ) ) {
					$look->set( 'background-attachment', 'fixed', $device );
				}
			}
			if ( $layers ) {
				// The image goes below, unless Divi was asked for the opposite.
				$look->set( 'background-image', implode( ', ', 'on' === $this->get( $four . 'background_color_gradient_overlays_image', $is( 'gradient.overlaysImage' ) ) ? $layers : array_reverse( $layers ) ), $device );
			}
		}
		if ( '' !== $this->get( $four . 'background_video_mp4', $is( 'video.mp4' ) ) ) {
			$this->report->add( 'style', __( 'Background video', 'wp-open-builder' ) );
		}
	}

	/**
	 * Borders and corners.
	 *
	 * @param Look   $look Styles.
	 * @param string $four Ending on version 4: "", "_image"…
	 * @param string $path Path on version 5.
	 */
	public function border( Look $look, string $four = '', string $path = 'M.DEC.border' ): void {
		foreach ( array_keys( self::DEVICES ) as $device ) {
			$radius = $this->raw( 'border_radii' . $four, $path . '.*.radius', $device );
			$radius = is_string( $radius ) ? array_slice( explode( '|', $radius ), 1, 4 ) : ( is_array( $radius ) ? array( $radius['topLeft'] ?? '', $radius['topRight'] ?? '', $radius['bottomRight'] ?? '', $radius['bottomLeft'] ?? '' ) : array() );
			$radius = array_map( static fn( $one ): string => self::size( (string) $one ), $radius );
			if ( array_filter( $radius, static fn( string $one ): bool => '' !== $one ) ) {
				$radius = array_map( static fn( string $one ): string => '' === $one ? '0' : $one, $radius );
				$look->set( 'border-radius', 1 === count( array_unique( $radius ) ) ? $radius[0] : implode( ' ', $radius ), $device );
			}
			foreach ( array( 'all', 'top', 'right', 'bottom', 'left' ) as $side ) {
				$width = self::size( $this->get( "border_width_{$side}{$four}", "$path.*.styles.$side.width", $device ) );
				$color = $this->get( "border_color_{$side}{$four}", "$path.*.styles.$side.color", $device );
				$style = $this->get( "border_style_{$side}{$four}", "$path.*.styles.$side.style", $device );
				if ( '' !== $width ) {
					$look->set( 'border' . ( 'all' === $side ? '' : '-' . $side ), $width . ' ' . ( $style ?: 'solid' ) . ' ' . ( $color ?: '#333' ), $device );
				}
			}
		}
		$look->set( 'border-color', $this->get( "border_color_all{$four}", "$path.*.styles.all.color", 'base', 'hover' ), 'base', 'hover' );
	}

	/**
	 * Shadow of a box.
	 *
	 * @param Look   $look Styles.
	 * @param string $four Ending on version 4.
	 * @param string $path Path on version 5.
	 */
	public function shadow( Look $look, string $four = '', string $path = 'M.DEC.boxShadow' ): void {
		$presets = array(
			'preset1' => array( '0px', '2px', '18px', '0px', '' ),
			'preset2' => array( '6px', '6px', '18px', '0px', '' ),
			'preset3' => array( '0px', '12px', '18px', '-6px', '' ),
			'preset4' => array( '10px', '10px', '0px', '0px', '' ),
			'preset5' => array( '0px', '6px', '0px', '10px', '' ),
			'preset6' => array( '0px', '0px', '18px', '0px', 'inset' ),
			'preset7' => array( '10px', '10px', '0px', '0px', 'inset' ),
		);
		$style   = $this->get( 'box_shadow_style' . $four, $path . '.*.style' );
		if ( ! isset( $presets[ $style ] ) ) {
			return;
		}
		$shadow = array();
		foreach ( array( array( 'horizontal', 'horizontal' ), array( 'vertical', 'vertical' ), array( 'blur', 'blur' ), array( 'spread', 'spread' ) ) as $i => [ $name, $key ] ) {
			$shadow[] = $this->get( "box_shadow_{$name}{$four}", "$path.*.$key" ) ?: $presets[ $style ][ $i ];
		}
		$shadow[] = $this->get( "box_shadow_color{$four}", "$path.*.color" ) ?: 'rgba(0,0,0,0.3)';
		$look->set( 'box-shadow', trim( implode( ' ', $shadow ) . ' ' . $presets[ $style ][4] ) );
	}

	/**
	 * Margin and padding.
	 *
	 * @param Look   $look Styles.
	 * @param string $four Prefix on version 4: "custom" or "button_custom".
	 * @param string $path Path on version 5.
	 */
	public function spacing( Look $look, string $four = 'custom', string $path = 'M.DEC.spacing' ): void {
		foreach ( array( 'margin', 'padding' ) as $property ) {
			foreach ( array_keys( self::DEVICES ) as $device ) {
				foreach ( self::sides( $this->raw( "{$four}_{$property}", "$path.*.$property", $device ) ) as $side => $size ) {
					$look->set( "{$property}-{$side}", $this->resolve( $size ), $device );
				}
			}
		}
	}

	/**
	 * What every module can have.
	 *
	 * @return array{0: Look, 1: array} Styles and attributes.
	 */
	public function common(): array {
		$look = new Look();
		$this->background( $look );
		$this->border( $look );
		$this->shadow( $look );
		$this->spacing( $look );
		$this->one( $look, 'width', 'width', 'M.DEC.sizing.*.width', true );
		$this->one( $look, 'max-width', 'max_width', 'M.DEC.sizing.*.maxWidth', true );
		$this->one( $look, 'min-height', 'min_height', 'M.DEC.sizing.*.minHeight', true );
		$this->one( $look, 'height', 'height', 'M.DEC.sizing.*.height', true );
		$this->one( $look, 'max-height', 'max_height', 'M.DEC.sizing.*.maxHeight', true );
		$this->one( $look, 'z-index', 'z_index', 'M.DEC.zIndex.*' );
		$this->one( $look, 'text-align', 'text_orientation', 'M.ADV.text.text.*.orientation' );
		foreach ( array_keys( self::DEVICES ) as $device ) {
			if ( 'justified' === $look->get( 'text-align', $device ) ) {
				$look->set( 'text-align', 'justify', $device );
			}
			$place = $this->get( 'module_alignment', 'M.DEC.sizing.*.alignment', $device );
			if ( 'center' === $place || 'right' === $place ) {
				$look->set( 'margin-left', 'auto', $device )->set( 'margin-right', 'center' === $place ? 'auto' : '', $device );
			}
		}
		$opacity = $this->get( 'filter_opacity', 'M.DEC.filters.*.opacity' );
		$look->set( 'opacity', '' === $opacity ? '' : (string) ( (float) $opacity / 100 ) );

		$hide = $this->raw( 'disabled_on', 'M.DEC.disabledOn' );
		if ( is_string( $hide ) ) {
			// Version 4 writes phone, tablet and computer, in that order.
			$hide = array_keys( array_filter( array_combine( array( 'mobile', 'tablet', 'base' ), array_slice( array_pad( explode( '|', $hide ), 3, '' ), 0, 3 ) ), static fn( string $one ): bool => 'on' === $one ) );
		} else {
			$hide = array_values( array_filter( array( 'on' === ( $hide['desktop']['value'] ?? '' ) ? 'base' : '', 'on' === ( $hide['tablet']['value'] ?? '' ) ? 'tablet' : '', 'on' === ( $hide['phone']['value'] ?? '' ) ? 'mobile' : '' ) ) );
		}
		$style     = $this->get( 'animation_style', 'M.DEC.animation.*.style' );
		$direction = $this->get( 'animation_direction', 'M.DEC.animation.*.direction' );
		$names     = array( 'top' => 'down', 'bottom' => 'up', 'left' => 'left', 'right' => 'right' );
		$attrs     = array(
			'label'     => $this->five ? (string) ( $this->attrs['module']['meta']['adminLabel']['desktop']['value'] ?? '' ) : $this->get( 'admin_label' ),
			'cssClass'  => $this->get( 'module_class', 'M.ADV.htmlAttributes.*.class' ),
			'hide'      => $hide,
			'animation' => Elementor::entrance( in_array( $style, array( 'fade', 'slide', 'bounce', 'fold', 'roll' ), true ) && isset( $names[ $direction ] ) ? 'fade-' . $names[ $direction ] : $style, (float) $this->get( 'animation_delay', 'M.DEC.animation.*.delay' ) ),
		);
		$id        = $this->get( 'module_id', 'M.ADV.htmlAttributes.*.id' );
		if ( '' !== $id ) {
			$attrs['attributes'] = array( 'id' => $id );
		}
		$css = $this->get( 'custom_css_main_element', 'css.*.mainElement' );
		if ( '' !== $css ) {
			$attrs['css'] = "selector {\n" . str_replace( '||', "\n", $css ) . "\n}";
		}
		$free = $this->get( 'custom_css_free_form', 'css.*.freeForm' );
		if ( '' !== $free ) {
			$attrs['css'] = ( $attrs['css'] ?? '' ) . "\n" . str_replace( '||', "\n", $free );
		}
		foreach ( $this->five ? array() : $this->attrs as $name => $value ) {
			if ( str_starts_with( (string) $name, 'custom_css_' ) && ! preg_match( '/(main_element|free_form|last_edited)/', (string) $name ) && '' !== trim( (string) $value ) ) {
				/* translators: %s: part of a module. */
				$this->report->add( 'style', sprintf( __( 'CSS written for a part: %s', 'wp-open-builder' ), substr( (string) $name, 11 ) ) );
			}
		}
		if ( ! empty( $this->attrs['display_conditions'] ) || ! empty( $this->attrs['module']['decoration']['conditions'] ) ) {
			$this->report->add( 'style', __( 'Display conditions', 'wp-open-builder' ) );
		}
		return array( $look, array_filter( $attrs ) );
	}
}
