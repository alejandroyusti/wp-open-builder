<?php
/**
 * Reads the settings of one Elementor element.
 *
 * @package WPOpenBuilder
 */

namespace WPOpenBuilder\Import;

/**
 * Each kind of value has its own shape, and most of them can change on tablets and phones.
 */
final class ElementorValues {

	private const DEVICES = array(
		'base'   => '',
		'tablet' => '_tablet',
		'mobile' => '_mobile',
	);

	/** Sources of dynamic content that have an equivalent. */
	private const DYNAMIC = array(
		'post-title'                => array( 'post.title', 'text' ),
		'page-title'                => array( 'post.title', 'text' ),
		'post-excerpt'              => array( 'post.excerpt', 'text' ),
		'post-date'                 => array( 'post.date', 'text' ),
		'post-terms'                => array( 'post.terms', 'text' ),
		'comments-number'           => array( 'post.comments', 'text' ),
		'post-url'                  => array( 'post.url', 'url' ),
		'post-featured-image'       => array( 'post.image', 'image' ),
		'author-name'               => array( 'author.name', 'text' ),
		'author-info'               => array( 'author.bio', 'text' ),
		'author-url'                => array( 'author.url', 'url' ),
		'author-profile-picture'    => array( 'author.image', 'image' ),
		'site-title'                => array( 'site.name', 'text' ),
		'site-tagline'              => array( 'site.tagline', 'text' ),
		'site-url'                  => array( 'site.url', 'url' ),
		'site-logo'                 => array( 'site.logo', 'image' ),
		'user-info'                 => array( 'user.name', 'text' ),
		'archive-title'             => array( 'archive.title', 'text' ),
		'archive-description'       => array( 'archive.text', 'text' ),
		'post-custom-field'         => array( 'field.text', 'text' ),
		'acf-text'                  => array( 'field.text', 'text' ),
		'acf-image'                 => array( 'field.image', 'image' ),
		'woocommerce-product-title-tag' => array( 'post.title', 'text' ),
	);

	/** Global design that each element uses until someone changes it: setting and id. */
	private const DEFAULTS = array(
		'heading'              => 'title_color=primary typography=primary',
		'text-editor'          => 'text_color=text typography=text',
		'image'                => 'text_color=text caption_typography=text',
		'button'               => 'background_color=accent typography=accent',
		'divider'              => 'color=secondary text_color=secondary typography=secondary',
		'icon'                 => 'primary_color=primary',
		'icon-box'             => 'primary_color=primary title_color=primary title_typography=primary description_color=text description_typography=text',
		'image-box'            => 'title_color=primary title_typography=primary description_color=text description_typography=text',
		'icon-list'            => 'icon_color=primary text_color=secondary icon_typography=text',
		'counter'              => 'number_color=primary typography_number=primary title_color=secondary typography_title=secondary',
		'progress'             => 'title_color=primary typography=text bar_color=primary',
		'testimonial'          => 'content_content_color=text content_typography=text name_text_color=primary name_typography=primary job_text_color=secondary job_typography=secondary',
		'testimonial-carousel' => 'content_color=text content_typography=text name_color=text name_typography=primary title_color=primary title_typography=secondary',
		'reviews'              => 'name_typography=primary content_typography=text',
		'tabs'                 => 'tab_color=primary tab_active_color=accent tab_typography=primary content_color=text content_typography=text',
		'accordion'            => 'title_color=primary title_typography=primary content_color=text content_typography=text',
		'toggle'               => 'title_color=primary title_typography=primary content_color=text content_typography=text',
		'nested-tabs'          => 'title_typography=accent tabs_title_background_color_active_color=accent',
		'form'                 => 'label_color=text label_typography=text field_text_color=text button_background_color=accent button_typography=accent',
		'nav-menu'             => 'menu_typography=primary color_menu_item=text color_menu_item_hover=accent dropdown_typography=accent',
		'slides'               => 'heading_typography=primary description_typography=secondary button_typography=accent',
		'animated-headline'    => 'title_color=secondary title_typography=primary',
		'blockquote'           => 'content_text_color=text author_text_color=secondary',
		'call-to-action'       => 'title_typography=primary description_typography=text button_typography=accent',
		'price-list'           => 'heading_color=primary heading_typography=primary price_color=primary price_typography=primary description_color=text description_typography=text',
		'price-table'          => 'heading_typography=primary price_typography=primary features_list_color=text features_list_typography=text button_typography=accent',
		'post-info'            => 'text_color=secondary icon_typography=text',
		'countdown'            => 'box_background_color=primary digits_typography=text label_typography=secondary',
		'theme-post-title'     => 'title_color=primary typography=primary',
		'theme-page-title'     => 'title_color=primary typography=primary',
		'theme-site-title'     => 'title_color=primary typography=primary',
		'theme-archive-title'  => 'title_color=primary typography=primary',
		'theme-post-excerpt'   => 'text_color=text typography=text',
	);

	/** Dynamic content found, by our attribute. */
	public array $dynamic = array();

	/**
	 * Keeps the settings.
	 *
	 * @param array  $settings Settings of the element.
	 * @param Report $report   Report.
	 * @param array  $globals  Global design: colors and typography by id.
	 */
	public function __construct( public readonly array $settings, private readonly Report $report, private readonly array $globals ) {}

	/**
	 * Adds the global design that an element uses without saying it.
	 *
	 * @param string $name     Element.
	 * @param array  $settings Settings.
	 * @param array  $globals  Global design.
	 */
	public static function with_defaults( string $name, array $settings, array $globals ): array {
		foreach ( array_filter( explode( ' ', self::DEFAULTS[ $name ] ?? '' ) ) as $pair ) {
			[ $key, $id ] = explode( '=', $pair );
			$text         = str_contains( $key, 'typography' );
			$setting      = $text ? $key . '_typography' : $key;
			if ( empty( $settings[ $setting ] ) && ! isset( $settings['__globals__'][ $setting ] ) && isset( $globals[ $text ? 'typography' : 'colors' ][ $id ] ) ) {
				$settings['__globals__'][ $setting ] = 'globals/' . ( $text ? 'typography' : 'colors' ) . '?id=' . $id;
			}
		}
		// Buttons have a background of one color until someone chooses another kind.
		if ( 'button' === $name ) {
			$settings['background_background']              ??= 'classic';
			$settings['button_background_hover_background'] ??= 'classic';
		}
		return $settings;
	}

	/**
	 * The value as text.
	 *
	 * @param string $key      Setting.
	 * @param string $fallback If it is not saved.
	 */
	public function text( string $key, string $fallback = '' ): string {
		$value = $this->settings[ $key ] ?? $fallback;
		return is_scalar( $value ) ? (string) $value : $fallback;
	}

	/**
	 * Whether a switch is on.
	 *
	 * @param string $key      Setting.
	 * @param bool   $fallback If it is not saved.
	 */
	public function on( string $key, bool $fallback = false ): bool {
		return isset( $this->settings[ $key ] ) ? in_array( $this->settings[ $key ], array( 'yes', 'true', 'on', '1', 1, true ), true ) : $fallback;
	}

	/**
	 * Rows of a repeated setting, each one with this same class.
	 *
	 * @param string $key Setting.
	 * @return self[]
	 */
	public function rows( string $key ): array {
		$rows = is_array( $this->settings[ $key ] ?? null ) ? $this->settings[ $key ] : array();
		return array_map( fn( array $row ): self => new self( $row, $this->report, $this->globals ), array_values( array_filter( $rows, 'is_array' ) ) );
	}

	/**
	 * A link.
	 *
	 * @param string $key Setting.
	 */
	public function link( string $key ): ?array {
		$link = $this->settings[ $key ] ?? array();
		$tag  = $this->tag( $key );
		if ( $tag ) {
			if ( 'popup' === $tag['name'] && 'close' !== ( $tag['settings']['action'] ?? '' ) && ! empty( $tag['settings']['popup'] ) ) {
				return array( 'url' => '#popup-' . sanitize_title( get_the_title( (int) $tag['settings']['popup'] ) ?: 'popup-' . (int) $tag['settings']['popup'] ) );
			}
			if ( 'internal-url' === $tag['name'] && ! empty( $tag['settings']['post_id'] ) ) {
				return Pieces::link( (string) get_permalink( (int) $tag['settings']['post_id'] ) );
			}
			if ( 'contact-url' === $tag['name'] ) {
				$settings = $tag['settings'];
				$type     = (string) ( $settings['link_type'] ?? '' );
				$number   = preg_replace( '/[^\d+]/', '', (string) ( $settings['tel_number'] ?? $settings['whatsapp_number'] ?? '' ) );
				$url      = match ( $type ) {
					'email'    => 'mailto:' . ( $settings['mail_to'] ?? '' ),
					'tel'      => 'tel:' . $number,
					'whatsapp' => 'https://wa.me/' . ltrim( (string) $number, '+' ),
					default    => '',
				};
				return Pieces::link( $url );
			}
			$this->dynamic( $key, 'link' );
			return null;
		}
		return is_array( $link ) ? Pieces::link( (string) ( $link['url'] ?? '' ), ! empty( $link['is_external'] ), ! empty( $link['nofollow'] ) ) : Pieces::link( (string) $link );
	}

	/**
	 * An image.
	 *
	 * @param string $key Setting.
	 */
	public function image( string $key ): ?array {
		$this->dynamic( $key, 'image' );
		$image = $this->settings[ $key ] ?? null;
		return is_array( $image ) ? self::picture( $image ) : null;
	}

	/**
	 * An image with our shape. The gray sample of Elementor is not an image.
	 *
	 * @param array $image With id and url.
	 */
	public static function picture( array $image ): ?array {
		$url = (string) ( $image['url'] ?? '' );
		return '' === $url || str_contains( $url, 'elementor/assets/images/placeholder' ) ? null : array_filter(
			array(
				'id'  => (int) ( $image['id'] ?? 0 ),
				'url' => $url,
				'alt' => (string) ( $image['alt'] ?? '' ),
			)
		);
	}

	/**
	 * Name of an icon, or an empty string.
	 *
	 * @param string $key Setting.
	 */
	public function icon( string $key ): string {
		$icon  = $this->settings[ $key ] ?? '';
		$value = is_array( $icon ) ? ( $icon['value'] ?? '' ) : $icon;
		return is_string( $value ) ? $value : ( is_array( $value ) ? 'svg' : '' );
	}

	/**
	 * The dynamic tag of a setting: name and settings.
	 *
	 * @param string $key Setting.
	 */
	private function tag( string $key ): ?array {
		$saved = $this->settings['__dynamic__'][ $key ] ?? null;
		if ( ! is_string( $saved ) || ! preg_match( '/name="([^"]*)"/', $saved, $name ) ) {
			return null;
		}
		preg_match( '/settings="([^"]*)"/', $saved, $settings );
		$settings = json_decode( rawurldecode( $settings[1] ?? '' ), true );
		return array(
			'name'     => $name[1],
			'settings' => is_array( $settings ) ? $settings : array(),
		);
	}

	/**
	 * Notes the dynamic content of a setting for one of our attributes.
	 *
	 * @param string $key  Setting.
	 * @param string $attr Attribute of ours.
	 */
	public function dynamic( string $key, string $attr ): void {
		$tag = $this->tag( $key );
		if ( ! $tag ) {
			return;
		}
		$own = self::DYNAMIC[ $tag['name'] ] ?? null;
		if ( ! $own ) {
			$this->report->add( 'dynamic', $tag['name'] );
			return;
		}
		$settings = $tag['settings'];
		// Fields of ACF are saved as "field_id:name".
		$field = (string) ( $settings['custom_key'] ?? $settings['key'] ?? $settings['taxonomy'] ?? '' );
		$field = str_contains( $field, ':' ) ? substr( $field, strpos( $field, ':' ) + 1 ) : $field;

		$this->dynamic[ $attr ] = array_filter(
			array(
				'source' => $own[0],
				'key'    => $field,
				'before' => (string) ( $settings['before'] ?? '' ),
				'after'  => (string) ( $settings['after'] ?? '' ),
				'empty'  => (string) ( $settings['fallback'] ?? '' ),
			)
		);
	}

	/**
	 * One value written as CSS.
	 *
	 * @param mixed $value Value.
	 */
	public static function css( mixed $value ): string {
		if ( is_array( $value ) ) {
			$size = $value['size'] ?? '';
			$unit = (string) ( $value['unit'] ?? 'px' );
			return ! is_scalar( $size ) || '' === (string) $size ? '' : ( 'custom' === $unit ? (string) $size : $size . $unit );
		}
		return is_scalar( $value ) ? (string) $value : '';
	}

	/**
	 * Reads styles. The keys say where each setting goes: "color", "color:hover", or a group that starts with @.
	 *
	 * @param array     $map  From property or group to setting.
	 * @param Look|null $look To add to it.
	 */
	public function look( array $map, ?Look $look = null ): Look {
		$look ??= new Look();
		foreach ( $map as $to => $key ) {
			[ $property, $state ] = explode( ':', $to . ':default' );
			foreach ( self::DEVICES as $device => $suffix ) {
				if ( '@' === $to[0] ) {
					$this->group( $look, $property, $key, $device, $suffix, $state );
				} elseif ( 'base' === $device && isset( $this->settings['__globals__'][ $key ] ) && '' !== $this->settings['__globals__'][ $key ] ) {
					$look->set( $property, $this->color( $key ), $device, $state );
				} else {
					$this->one( $look, $property, $this->settings[ $key . $suffix ] ?? '', $device, $state );
				}
			}
		}
		return $look;
	}

	/**
	 * Adds one property. Four sides are saved together.
	 *
	 * @param Look   $look     Styles.
	 * @param string $property Property.
	 * @param mixed  $value    Value.
	 * @param string $device   Device.
	 * @param string $state    State.
	 */
	private function one( Look $look, string $property, mixed $value, string $device, string $state ): void {
		if ( ! is_array( $value ) || ! array_key_exists( 'top', $value ) ) {
			$look->set( $property, self::css( $value ), $device, $state );
			return;
		}
		$unit  = (string) ( $value['unit'] ?? 'px' );
		$sides = array();
		foreach ( array( 'top', 'right', 'bottom', 'left' ) as $side ) {
			$size           = (string) ( is_scalar( $value[ $side ] ?? '' ) ? $value[ $side ] ?? '' : '' );
			$sides[ $side ] = '' === $size ? '' : ( 'custom' === $unit || 'auto' === $size ? $size : $size . $unit );
		}
		if ( ! in_array( '', $sides, true ) ) {
			$look->set( $property, count( array_unique( $sides ) ) > 1 ? implode( ' ', $sides ) : $sides['top'], $device, $state );
			return;
		}
		$corners = array( 'top' => 'top-left', 'right' => 'top-right', 'bottom' => 'bottom-right', 'left' => 'bottom-left' );
		foreach ( array_filter( $sides, static fn( string $one ): bool => '' !== $one ) as $side => $size ) {
			$name = match ( $property ) {
				'border-radius' => 'border-' . $corners[ $side ] . '-radius',
				'border-width'  => "border-{$side}-width",
				default         => "{$property}-{$side}",
			};
			$look->set( $name, $size, $device, $state );
		}
	}

	/**
	 * A color, which can be one of the site.
	 *
	 * @param string $key Setting.
	 */
	public function color( string $key ): string {
		$global = (string) ( $this->settings['__globals__'][ $key ] ?? '' );
		if ( preg_match( '/colors\?id=([\w-]+)/', $global, $id ) ) {
			if ( isset( $this->globals['colors'][ $id[1] ] ) ) {
				return $this->globals['colors'][ $id[1] ];
			}
			/* translators: %s: name of a color. */
			$this->report->add( 'style', sprintf( __( 'Global color %s', 'wp-open-builder' ), $id[1] ) );
		}
		return $this->text( $key );
	}

	/**
	 * Reads a group of settings that Elementor saves together.
	 *
	 * @param Look   $look   Styles.
	 * @param string $kind   Group.
	 * @param string $key    Name of the group.
	 * @param string $device Device.
	 * @param string $suffix Ending of the settings of the device.
	 * @param string $state  State.
	 */
	private function group( Look $look, string $kind, string $key, string $device, string $suffix, string $state ): void {
		$s   = $this->settings;
		$get = static fn( string $name ): string => self::css( $s[ $key . $name . $suffix ] ?? '' );
		switch ( $kind ) {
			case '@type':
				$global = (string) ( $s['__globals__'][ $key . '_typography' ] ?? '' );
				if ( '' === $suffix && preg_match( '/typography\?id=([\w-]+)/', $global, $id ) ) {
					// ponytail: the values are copied. A shared class for each global text would keep them linked.
					$own = new self( $this->globals['typography'][ $id[1] ] ?? array(), $this->report, $this->globals );
					if ( ! $own->settings ) {
						/* translators: %s: name of a text style. */
						$this->report->add( 'style', sprintf( __( 'Global text %s', 'wp-open-builder' ), $id[1] ) );
					}
					$look->under( $own->look( array( '@type' => 'typography' ) ) );
					return;
				}
				if ( '' === (string) ( $s[ $key . '_typography' ] ?? '' ) ) {
					return;
				}
				$family = $get( '_font_family' );
				if ( '' !== $family ) {
					$this->report->font( $family );
					$look->set( 'font-family', '"' . str_replace( '"', '', $family ) . '", sans-serif', $device, $state );
				}
				foreach ( array( 'font-size', 'font-weight', 'text-transform', 'font-style', 'text-decoration', 'line-height', 'letter-spacing', 'word-spacing' ) as $property ) {
					$look->set( $property, $get( '_' . str_replace( '-', '_', $property ) ), $device, $state );
				}
				return;

			case '@background':
				$type = (string) ( $s[ $key . '_background' ] ?? '' );
				if ( 'gradient' === $type ) {
					$from = $this->color( $key . '_color' ) . ' ' . ( self::css( $s[ $key . '_color_stop' ] ?? '' ) ?: '0%' );
					$to   = $this->color( $key . '_color_b' ) . ' ' . ( self::css( $s[ $key . '_color_b_stop' ] ?? '' ) ?: '100%' );
					$how  = 'radial' === ( $s[ $key . '_gradient_type' ] ?? '' )
						? 'radial-gradient(at ' . ( $s[ $key . '_gradient_position' ] ?? 'center center' )
						: 'linear-gradient(' . ( self::css( $s[ $key . '_gradient_angle' ] ?? '' ) ?: '180deg' );
					if ( 'base' === $device ) {
						$look->set( 'background-image', "$how, $from, $to)", $device, $state );
					}
					return;
				}
				if ( in_array( $type, array( 'video', 'slideshow' ), true ) && 'base' === $device ) {
					$this->report->add( 'style', 'video' === $type ? __( 'Background video', 'wp-open-builder' ) : __( 'Background with several images', 'wp-open-builder' ) );
				}
				if ( '' === $type ) {
					return;
				}
				$look->set( 'background-color', 'base' === $device ? $this->color( $key . '_color' ) : $get( '_color' ), $device, $state );
				$image = $s[ $key . '_image' . $suffix ] ?? array();
				$image = is_array( $image ) ? self::picture( $image ) : null;
				if ( $image ) {
					$look->set( 'background-image', 'url("' . esc_url_raw( $image['url'] ) . '")', $device, $state );
				}
				$position = $get( '_position' );
				$size     = $get( '_size' );
				$look->set( 'background-position', 'initial' === $position ? $get( '_xpos' ) . ' ' . $get( '_ypos' ) : $position, $device, $state );
				$look->set( 'background-size', 'initial' === $size ? $get( '_bg_width' ) : $size, $device, $state );
				$look->set( 'background-repeat', $get( '_repeat' ), $device, $state );
				$look->set( 'background-attachment', $get( '_attachment' ), $device, $state );
				return;

			case '@border':
				$style = $get( '_border' );
				$look->set( 'border-style', $style, $device, $state );
				if ( ! in_array( (string) ( $s[ $key . '_border' ] ?? '' ), array( '', 'none' ), true ) ) {
					$this->one( $look, 'border-width', $s[ $key . '_width' . $suffix ] ?? '', $device, $state );
					$look->set( 'border-color', 'base' === $device ? $this->color( $key . '_color' ) : $get( '_color' ), $device, $state );
				}
				return;

			case '@shadow':
			case '@text-shadow':
				$name   = '@shadow' === $kind ? '_box_shadow' : '_text_shadow';
				$shadow = $s[ $key . $name ] ?? null;
				if ( 'base' === $device && is_array( $shadow ) && 'yes' === ( $s[ $key . $name . '_type' ] ?? '' ) ) {
					$value = array( (float) ( $shadow['horizontal'] ?? 0 ) . 'px', (float) ( $shadow['vertical'] ?? 0 ) . 'px', (float) ( $shadow['blur'] ?? 0 ) . 'px' );
					if ( '@shadow' === $kind ) {
						$value[] = (float) ( $shadow['spread'] ?? 0 ) . 'px';
					}
					$value[] = (string) ( $shadow['color'] ?? 'rgba(0,0,0,0.5)' );
					$value[] = '@shadow' === $kind ? trim( (string) ( $s[ $key . '_box_shadow_position' ] ?? '' ) ) : '';
					$look->set( '@shadow' === $kind ? 'box-shadow' : 'text-shadow', implode( ' ', $value ), $device, $state );
				}
				return;

			case '@filter':
				if ( 'base' === $device && 'custom' === ( $s[ $key . '_css_filter' ] ?? '' ) ) {
					$filters = array();
					foreach ( array( 'brightness' => '%', 'contrast' => '%', 'saturate' => '%', 'blur' => 'px', 'hue' => 'deg' ) as $filter => $unit ) {
						$size = $s[ $key . '_' . $filter ]['size'] ?? '';
						if ( is_numeric( $size ) ) {
							$filters[] = ( 'hue' === $filter ? 'hue-rotate' : $filter ) . "({$size}{$unit})";
						}
					}
					$look->set( 'filter', implode( ' ', $filters ), $device, $state );
				}
		}
	}
}
