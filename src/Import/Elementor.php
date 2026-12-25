<?php
/**
 * Converts pages made with Elementor, in its classic format.
 *
 * @package WPOpenBuilder
 */

namespace WPOpenBuilder\Import;

use WPOpenBuilder\Import\ElementorValues as Values;

/**
 * Elements of the new format are sent to ElementorAtomic. One page can have both.
 */
final class Elementor {

	/** Elements of Elementor for texts and data of the entry: ours, and where the content comes from. */
	private const ENTRY = array(
		'theme-post-title'                          => array( 'heading', 'post.title', 1 ),
		'theme-page-title'                          => array( 'heading', 'post.title', 1 ),
		'theme-archive-title'                       => array( 'heading', 'archive.title', 1 ),
		'theme-site-title'                          => array( 'heading', 'site.name', 7 ),
		'theme-post-excerpt'                        => array( 'text', 'post.excerpt', 0 ),
		'woocommerce-archive-description'           => array( 'text', 'archive.text', 0 ),
		'theme-post-featured-image'                 => array( 'image', 'post.image', 0 ),
		'theme-site-logo'                           => array( 'image', 'site.logo', 0 ),
		'woocommerce-category-image'                => array( 'image', 'post.image', 0 ),
	);

	/** Elements of a shop. */
	private const SHOP = array(
		'woocommerce-product-title'                  => array( 'product', 'title' ),
		'woocommerce-product-price'                  => array( 'product', 'price' ),
		'woocommerce-product-add-to-cart'            => array( 'product', 'add' ),
		'wc-add-to-cart'                             => array( 'product', 'add' ),
		'woocommerce-product-images'                 => array( 'product', 'gallery' ),
		'woocommerce-product-rating'                 => array( 'product', 'rating' ),
		'woocommerce-product-short-description'      => array( 'product', 'excerpt' ),
		'woocommerce-product-meta'                   => array( 'product', 'meta' ),
		'woocommerce-product-stock'                  => array( 'product', 'stock' ),
		'woocommerce-product-data-tabs'              => array( 'product', 'tabs' ),
		'woocommerce-product-additional-information' => array( 'product', 'tabs' ),
		'woocommerce-product-content'                => array( 'product', 'tabs' ),
		'woocommerce-product-related'                => array( 'product', 'related' ),
		'woocommerce-product-upsell'                 => array( 'product', 'related' ),
		'woocommerce-cart'                           => array( 'shop', 'cart' ),
		'woocommerce-checkout-page'                  => array( 'shop', 'checkout' ),
		'woocommerce-my-account'                     => array( 'shop', 'account' ),
		'woocommerce-notices'                        => array( 'shop', 'notices' ),
		'woocommerce-menu-cart'                      => array( 'shop', 'cart-link' ),
	);

	/**
	 * Prepares an import.
	 *
	 * @param Report $report  Report.
	 * @param array  $globals Global design: colors, typography, width, classes and variables.
	 */
	public function __construct( private readonly Report $report, private readonly array $globals = array() ) {}

	/**
	 * Converts elements.
	 *
	 * @param array  $elements Elements.
	 * @param string $parent   Kind of the parent: "", container, section or column.
	 * @return array[] Nodes.
	 */
	public function convert( array $elements, string $parent = '' ): array {
		$out = array();
		foreach ( $elements as $element ) {
			if ( ! is_array( $element ) ) {
				continue;
			}
			$type = (string) ( $element['elType'] ?? '' );
			$name = 'widget' === $type ? (string) ( $element['widgetType'] ?? '' ) : $type;
			if ( str_starts_with( $name, 'e-' ) ) {
				$node = ( new ElementorAtomic( $this->report, $this->globals, $this ) )->element( $element, $name );
			} else {
				$values = new Values( Values::with_defaults( $name, is_array( $element['settings'] ?? null ) ? $element['settings'] : array(), $this->globals ), $this->report, $this->globals );
				$inside = is_array( $element['elements'] ?? null ) ? $element['elements'] : array();
				$node   = match ( $type ) {
					'container' => $this->container( $values, $inside, $parent ),
					'section'   => $this->section( $values, $inside, '' !== $parent ),
					'column'    => $this->column( $values, $inside ),
					default     => $this->widget( $name, $values, $inside ),
				};
			}
			if ( $node ) {
				++$this->report->converted;
				$out[] = $node;
			}
		}
		return $out;
	}

	/**
	 * What every element can have: spacing, background, size, animation and visibility.
	 *
	 * @param Values $v      Settings.
	 * @param string $prefix "_" on widgets.
	 * @return array{0: Look, 1: array} Styles and attributes.
	 */
	private function common( Values $v, string $prefix ): array {
		$look = $v->look(
			array(
				'margin'            => $prefix . 'margin',
				'padding'           => $prefix . 'padding',
				'@background'       => $prefix . 'background',
				'@background:hover' => $prefix . 'background_hover',
				'@border'           => $prefix . 'border',
				'@border:hover'     => $prefix . 'border_hover',
				'border-radius'     => $prefix . 'border_radius',
				'@shadow'           => $prefix . 'box_shadow',
				'@shadow:hover'     => $prefix . 'box_shadow_hover',
				'z-index'           => $prefix . 'z_index',
				'align-self'        => '_flex_align_self',
				'order'             => '_flex_order_custom',
			)
		);
		if ( '_' === $prefix || $v->text( '_element_width' ) ) {
			$width = $v->text( '_element_width' );
			if ( 'initial' === $width ) {
				$v->look( array( 'width' => '_element_custom_width' ), $look );
			} elseif ( 'auto' === $width ) {
				$look->set( 'width', 'fit-content' );
			}
		}
		$position = $v->text( $prefix . 'position' );
		if ( in_array( $position, array( 'absolute', 'fixed' ), true ) ) {
			$look->set( 'position', $position );
			$v->look(
				array(
					'end' === $v->text( '_offset_orientation_h' ) ? 'right' : 'left' => 'end' === $v->text( '_offset_orientation_h' ) ? '_offset_x_end' : '_offset_x',
					'end' === $v->text( '_offset_orientation_v' ) ? 'bottom' : 'top' => 'end' === $v->text( '_offset_orientation_v' ) ? '_offset_y_end' : '_offset_y',
				),
				$look
			);
		}
		if ( in_array( $v->text( 'sticky' ), array( 'top', 'bottom' ), true ) ) {
			$offset = Values::css( $v->settings['sticky_offset'] ?? '' );
			$look->set( 'position', 'sticky' )->set( $v->text( 'sticky' ), is_numeric( $offset ) ? $offset . 'px' : ( $offset ?: '0' ) )->set( 'z-index', $look->get( 'z-index' ) ?: '20' );
		}

		$animation = $v->text( $prefix . 'animation' );
		$delay     = (float) $v->text( $prefix . 'animation_delay' );
		$attrs     = array(
			'label'     => $v->text( '_title' ),
			'cssClass'  => $v->text( '_' === $prefix ? '_css_classes' : 'css_classes' ),
			'hide'      => array_keys( array_filter( array( 'base' => $v->text( 'hide_desktop' ), 'tablet' => $v->text( 'hide_tablet' ), 'mobile' => $v->text( 'hide_mobile' ) ) ) ),
			'css'       => $v->text( 'custom_css' ),
			'animation' => self::entrance( $animation, $delay ),
		);
		$id        = $v->text( '_element_id' );
		if ( '' !== $id ) {
			$attrs['attributes'] = array( 'id' => $id );
		}
		if ( $v->on( 'motion_fx_motion_fx_scrolling' ) ) {
			$speed = static fn( string $effect ): int => $v->on( 'motion_fx_' . $effect ) ? (int) ( 10 * (float) ( $v->settings[ 'motion_fx_' . $effect . '_speed' ]['size'] ?? 4 ) ) : 0;

			$attrs['effects'] = array_filter( array( 'parallax' => $speed( 'translateY_effect' ), 'rotate' => $speed( 'rotateZ_effect' ), 'fade' => (bool) $speed( 'opacity_effect' ), 'scale' => (bool) $speed( 'scale_effect' ) ) );
		}
		foreach ( array( 'e_display_conditions' => __( 'Display conditions', 'wp-open-builder' ), 'motion_fx_motion_fx_mouse' => __( 'Mouse effects', 'wp-open-builder' ) ) as $key => $name ) {
			if ( ! empty( $v->settings[ $key ] ) && 'W10=' !== $v->settings[ $key ] ) {
				$this->report->add( 'style', $name );
			}
		}
		return array( $look, array_filter( $attrs ) );
	}

	/**
	 * Our entrance closest to one of another builder.
	 *
	 * @param string $name  Its name.
	 * @param float  $delay Milliseconds.
	 */
	public static function entrance( string $name, float $delay = 0 ): array {
		if ( '' === $name || 'none' === $name ) {
			return array();
		}
		$low = strtolower( $name );
		$own = match ( true ) {
			str_contains( $low, 'zoom' ) || ( str_contains( $low, 'bounce' ) && ! preg_match( '/up|down|left|right/', $low ) ) => 'zoom-in',
			str_contains( $low, 'flip' )  => 'flip',
			str_contains( $low, 'up' ) || str_contains( $low, 'bottom' ) => 'fade-up',
			str_contains( $low, 'down' ) || str_contains( $low, 'top' ) => 'fade-down',
			str_contains( $low, 'left' )  => 'fade-left',
			str_contains( $low, 'right' ) => 'fade-right',
			default                       => 'fade',
		};
		// Here the entrance follows the scroll, so the delay is a part of the way and not a time.
		return array_filter( array( 'name' => $own, 'delay' => (int) min( 40, $delay / 40 ) ) );
	}

	/**
	 * A flexible container or a grid.
	 *
	 * @param Values  $v        Settings.
	 * @param array[] $elements Elements inside.
	 * @param string  $parent   Kind of the parent.
	 */
	private function container( Values $v, array $elements, string $parent ): array {
		[ $look, $attrs ] = $this->common( $v, '' );
		$look->under( new Look( array( 'padding' => $this->globals['container_padding'] ?? '10px' ) ) );
		$v->look( array( 'min-height' => 'min_height', 'overflow' => 'overflow' ), $look );

		$inner = new Look();
		if ( 'grid' === $v->text( 'container_type' ) ) {
			$inner->set( 'display', 'grid' );
			foreach ( array( 'base' => '', 'tablet' => '_tablet', 'mobile' => '_mobile' ) as $device => $suffix ) {
				$columns = $v->settings[ 'grid_columns_grid' . $suffix ] ?? array( 'unit' => 'fr', 'size' => 'mobile' === $device ? 1 : ( 'base' === $device ? 3 : '' ) );
				$size    = (string) ( $columns['size'] ?? '' );
				if ( '' !== $size ) {
					$inner->set( 'grid-template-columns', 'fr' === ( $columns['unit'] ?? 'fr' ) ? 'repeat(' . max( 1, (int) $size ) . ', minmax(0, 1fr))' : $size, $device );
				}
			}
			$v->look( array( 'justify-items' => 'grid_justify_items', 'align-items' => 'grid_align_items', 'justify-content' => 'grid_justify_content', 'align-content' => 'grid_align_content' ), $inner );
			$this->gap( $v, 'grid_gaps', $inner );
		} else {
			$v->look( array( 'flex-direction' => 'flex_direction', 'justify-content' => 'flex_justify_content', 'align-items' => 'flex_align_items', 'flex-wrap' => 'flex_wrap', 'align-content' => 'flex_align_content' ), $inner );
			$this->gap( $v, 'flex_gap', $inner );
			if ( str_starts_with( $inner->get( 'flex-direction' ), 'row' ) && '' === $inner->get( 'flex-direction', 'mobile' ) && '' === $inner->get( 'flex-wrap', 'mobile' ) ) {
				$inner->set( 'flex-wrap', 'wrap', 'mobile' );
			}
		}
		$inner->under( new Look( array( 'gap' => $this->globals['gap'] ?? '20px' ) ) );

		$attrs += array(
			'tag'  => $v->text( 'html_tag' ),
			'link' => 'a' === $v->text( 'html_tag' ) ? $v->link( 'link' ) : null,
		);
		$boxed    = 'full' !== $v->text( 'content_width', 'boxed' );
		$children = $this->convert( $elements, 'container' );
		if ( ! $boxed ) {
			$v->look( array( 'width' => 'width' ), $look );
			$this->grows( $v, $look );
		} elseif ( '' === $parent ) {
			$inner->set( 'max-width', Values::css( $v->settings['boxed_width'] ?? '' ) ?: ( $this->globals['width'] ?? '1140px' ) )->set( 'width', '100%' )->set( 'margin', '0 auto' );
			if ( '' !== $look->get( 'min-height' ) ) {
				$inner->set( 'flex', '1' );
			}
			$box = Pieces::node( 'container', array(), $children, $inner );
			return Pieces::node( 'container', $attrs, array( $box ), $look->under( new Look( array( 'gap' => '0' ) ) ) );
		} else {
			$v->look( array( 'max-width' => 'boxed_width' ), $look );
			$this->grows( $v, $look );
		}
		return Pieces::node( 'container', $attrs, $children, $look->under( $inner ) );
	}

	/**
	 * Containers with a width of their own fill the row on phones, as Elementor does.
	 *
	 * @param Values $v    Settings.
	 * @param Look   $look Styles.
	 */
	private function grows( Values $v, Look $look ): void {
		if ( '' !== $look->get( 'width' ) && '' === $look->get( 'width', 'mobile' ) && ! str_ends_with( $look->get( 'width' ), 'px' ) ) {
			$look->set( 'width', '100%', 'mobile' );
		}
		if ( 'grow' === $v->text( '_flex_size' ) ) {
			$look->set( 'flex-grow', '1' );
		}
	}

	/**
	 * Space between the elements of a container.
	 *
	 * @param Values $v    Settings.
	 * @param string $key  Setting.
	 * @param Look   $look Styles.
	 */
	private function gap( Values $v, string $key, Look $look ): void {
		foreach ( array( 'base' => '', 'tablet' => '_tablet', 'mobile' => '_mobile' ) as $device => $suffix ) {
			$gap = $v->settings[ $key . $suffix ] ?? null;
			if ( ! is_array( $gap ) ) {
				continue;
			}
			$unit   = (string) ( $gap['unit'] ?? 'px' );
			$row    = (string) ( $gap['row'] ?? $gap['size'] ?? '' );
			$column = (string) ( $gap['column'] ?? $gap['size'] ?? '' );
			$write  = static fn( string $size ): string => '' === $size ? '0' : ( 'custom' === $unit ? $size : $size . $unit );
			if ( '' !== $row . $column ) {
				$look->set( 'gap', $row === $column ? $write( $row ) : $write( $row ) . ' ' . $write( $column ), $device );
			}
		}
	}

	/**
	 * A classic section, with its columns.
	 *
	 * @param Values  $v        Settings.
	 * @param array[] $elements Columns.
	 * @param bool    $nested   Whether it is inside a column.
	 */
	private function section( Values $v, array $elements, bool $nested ): array {
		[ $look, $attrs ] = $this->common( $v, '' );
		$look->under( new Look( array( 'gap' => '0' ) ) );
		$height = $v->text( 'height' );
		if ( 'full' === $height ) {
			$look->set( 'min-height', '100vh' );
		} elseif ( 'min-height' === $height ) {
			$v->look( array( 'min-height' => 'custom_height' ), $look );
		}
		$row = new Look( array( 'flex-direction' => 'row', 'flex-wrap' => 'wrap', 'gap' => '0', 'width' => '100%' ) );
		if ( 'full_width' !== $v->text( 'layout', 'boxed' ) && ! $nested ) {
			$row->set( 'max-width', Values::css( $v->settings['content_width'] ?? '' ) ?: ( $this->globals['width'] ?? '1140px' ) )->set( 'margin', '0 auto' );
		}
		if ( '' !== $look->get( 'min-height' ) ) {
			$look->set( 'justify-content', array( 'top' => 'flex-start', 'bottom' => 'flex-end' )[ $v->text( 'column_position' ) ] ?? 'center' );
		}
		$align = array( 'top' => 'flex-start', 'middle' => 'center', 'bottom' => 'flex-end' )[ $v->text( 'content_position' ) ] ?? '';
		$row->set( 'align-items', $align );
		if ( $v->on( 'reverse_order_mobile' ) ) {
			$row->set( 'flex-direction', 'row-reverse', 'mobile' )->set( 'flex-wrap', 'wrap-reverse', 'mobile' );
		}

		$space   = array( 'no' => '0', 'narrow' => '5px', 'extended' => '15px', 'wide' => '20px', 'wider' => '30px' )[ $v->text( 'gap' ) ] ?? '10px';
		$columns = $this->convert( $elements, 'section' );
		foreach ( $columns as &$column ) {
			$column['attrs']['styles']['base']['default'] = ( $column['attrs']['styles']['base']['default'] ?? array() ) + array( 'padding' => $space );
		}
		unset( $column );
		$tag = $v->text( 'html_tag' );
		return Pieces::node( 'container', $attrs + array( 'tag' => '' === $tag ? 'section' : $tag ), array( Pieces::node( 'container', array(), $columns, $row ) ), $look );
	}

	/**
	 * A classic column.
	 *
	 * @param Values  $v        Settings.
	 * @param array[] $elements Elements inside.
	 */
	private function column( Values $v, array $elements ): array {
		[ $look, $attrs ] = $this->common( $v, '' );
		$width            = (string) ( $v->settings['_inline_size'] ?? '' );
		$width            = '' === $width || ! is_numeric( $width ) ? (string) ( $v->settings['_column_size'] ?? 100 ) : $width;
		$look->set( 'width', $width . '%' )->set( 'width', '100%', 'mobile' );
		foreach ( array( 'tablet', 'mobile' ) as $device ) {
			if ( is_numeric( $v->settings[ '_inline_size_' . $device ] ?? '' ) ) {
				$look->set( 'width', $v->settings[ '_inline_size_' . $device ] . '%', $device );
			}
		}
		$between = $v->text( 'space_between_widgets' );
		$look->under( new Look( array( 'gap' => is_numeric( $between ) ? $between . 'px' : ( $this->globals['gap'] ?? '20px' ) ) ) );
		$look->set( 'justify-content', array( 'center' => 'center', 'bottom' => 'flex-end', 'space-between' => 'space-between', 'space-around' => 'space-around', 'space-evenly' => 'space-evenly' )[ $v->text( 'content_position' ) ] ?? '' );
		return Pieces::node( 'container', $attrs + array( 'tag' => $v->text( 'html_tag' ) ), $this->convert( $elements, 'column' ), $look );
	}

	/**
	 * A widget, with its box.
	 *
	 * @param string  $name     Name.
	 * @param Values  $v        Settings.
	 * @param array[] $elements Elements inside, on those that allow them.
	 */
	private function widget( string $name, Values $v, array $elements ): ?array {
		$node = $this->content( $name, $v, $elements );
		if ( ! $node ) {
			return null;
		}
		if ( $v->dynamic ) {
			$node['attrs']['dynamic'] = ( $node['attrs']['dynamic'] ?? array() ) + $v->dynamic;
		}
		[ $outer, $attrs ] = $this->common( $v, '_' );
		$own               = new Look();
		$own->styles       = $node['attrs']['styles'] ?? array();
		$simple            = in_array( $node['type'], array( 'wob/container', 'wob/heading', 'wob/text', 'wob/list', 'wob/divider' ), true );
		$box               = $simple ? new Look() : $outer->take( Look::BOX );
		if ( ! $box->all() ) {
			$node['attrs'] = $attrs + array( 'styles' => $own->under( $outer )->all() ) + $node['attrs'];
			return $node;
		}
		return Pieces::node( 'container', $attrs, array( $node ), $box->under( $outer ) );
	}

	/**
	 * The content of a widget.
	 *
	 * @param string  $name     Name.
	 * @param Values  $v        Settings.
	 * @param array[] $elements Elements inside.
	 */
	private function content( string $name, Values $v, array $elements ): ?array {
		if ( isset( self::ENTRY[ $name ] ) ) {
			return $this->entry( $name, $v );
		}
		if ( isset( self::SHOP[ $name ] ) ) {
			[ $type, $part ] = self::SHOP[ $name ];
			return Pieces::node( $type, array( 'part' => $part ), array(), $v->look( array( 'color' => 'title_color', 'text-align' => 'align', '@type' => 'typography' ) ) );
		}
		$title = array( '@type' => 'title_typography', 'color' => 'title_color', 'color:hover' => 'hover_title_color', 'margin-bottom' => 'title_bottom_space', '@text-shadow' => 'title_shadow' );
		$copy  = array( '@type' => 'description_typography', 'color' => 'description_color' );

		switch ( $name ) {
			case 'heading':
				$v->dynamic( 'title', 'text' );
				$look = $v->look( array( 'text-align' => 'align', 'color' => 'title_color', 'color:hover' => 'title_hover_color', '@type' => 'typography', '@text-shadow' => 'text_shadow', 'mix-blend-mode' => 'blend_mode' ) );
				return Pieces::heading( $v->text( 'title' ), $v->text( 'header_size', 'h2' ), $look, array_filter( array( 'link' => $v->link( 'link' ), 'dynamic' => $v->dynamic ) ) );

			case 'text-editor':
				$v->dynamic( 'editor', 'text' );
				$look = $v->look( array( 'text-align' => 'align', 'color' => 'text_color', '@type' => 'typography', 'columns' => 'text_columns', 'column-gap' => 'column_gap' ) );
				if ( $v->dynamic ) {
					return Pieces::node( 'text', array(), array(), $look );
				}
				$nodes = Pieces::html( $v->text( 'editor' ), $look );
				return 1 === count( $nodes ) ? $nodes[0] : ( $nodes ? Pieces::node( 'container', array(), $nodes, new Look( array( 'gap' => 'var(--wob-space-s)' ) ) ) : null );

			case 'image':
				$image = $v->image( 'image' );
				$link  = 'custom' === $v->text( 'link_to' ) ? $v->link( 'link' ) : null;
				$style = $v->look( array( 'width' => 'width', 'max-width' => 'space', 'height' => 'height', 'object-fit' => 'object-fit', 'object-position' => 'object-position', 'opacity' => 'opacity', '@border' => 'image_border', 'border-radius' => 'image_border_radius', '@shadow' => 'image_box_shadow', '@filter' => 'css_filters', 'opacity:hover' => 'opacity_hover' ) );
				$look  = $v->look( array( 'text-align' => 'align' ) );
				$place = array( 'center' => 'center', 'right' => 'flex-end', 'end' => 'flex-end' )[ $look->get( 'text-align' ) ] ?? '';
				$look->set( 'align-self', $place );
				return Pieces::node(
					'image',
					array(
						'image'    => $image,
						'caption'  => 'custom' === $v->text( 'caption_source' ) ? $v->text( 'caption' ) : ( 'attachment' === $v->text( 'caption_source' ) && $image ? wp_get_attachment_caption( $image['id'] ?? 0 ) ?: '' : '' ),
						'link'     => $link,
						'lightbox' => 'file' === $v->text( 'link_to' ) ?: null,
					),
					array(),
					$look,
					array( 'image' => $style, 'caption' => $v->look( array( 'color' => 'text_color', 'text-align' => 'caption_align', '@type' => 'caption_typography' ) ) )
				);

			case 'button':
				$v->dynamic( 'text', 'text' );
				return $this->button( $v );

			case 'icon':
				return $this->icon( $v, 'size' );

			case 'icon-box':
			case 'image-box':
				$place  = $v->text( 'position' );
				$beside = in_array( $place, array( 'left', 'inline-start' ), true ) ? 'left' : ( in_array( $place, array( 'right', 'inline-end' ), true ) ? 'right' : '' );
				$link   = $v->link( 'link' );
				$media  = 'icon-box' === $name ? $this->icon( $v, 'icon_size' ) : Pieces::node( 'image', array( 'image' => $v->image( 'image' ), 'link' => $link ), array(), $v->look( array( 'width' => 'image_size' ) ), array( 'image' => $v->look( array( 'height' => 'image_height', 'object-fit' => 'image_object_fit', '@border' => 'image_border', 'border-radius' => 'image_border_radius' ) ) ) );
				$box    = $v->look( array( 'text-align' => 'text_align', 'gap' => 'icon_space' ) );
				return Pieces::card( array( 'media' => $media, 'title' => $v->text( 'title_text' ), 'level' => $v->text( 'title_size', 'h3' ), 'text' => $v->text( 'description_text' ), 'link' => $link, 'box' => $box->under( new Look( $beside ? array() : array( 'text-align' => 'center' ) ) ), 'title_look' => $v->look( $title ), 'text_look' => $v->look( $copy ), 'beside' => $beside ) );

			case 'icon-list':
				$items = array_map( fn( Values $row ): array => array_filter( array( 'text' => $row->text( 'text' ), 'icon' => $this->icon_name( $row->icon( 'selected_icon' ) ?: $row->icon( 'icon' ) ), 'link' => $row->link( 'link' ) ) ), $v->rows( 'icon_list' ) );
				$look  = $v->look( array( 'color' => 'text_color', '@type' => 'icon_typography', 'gap' => 'space_between' ) );
				if ( 'inline' === $v->text( 'view' ) ) {
					$look->set( 'flex-direction', 'row' )->set( 'flex-wrap', 'wrap' );
				}
				return Pieces::node( 'list', array( 'items' => $items ), array(), $look, array( 'icon' => $v->look( array( 'color' => 'icon_color', 'font-size' => 'icon_size' ) ) ) );

			case 'divider':
				$weight = Values::css( $v->settings['weight'] ?? '' ) ?: '1px';
				$look   = new Look( array( 'border-top' => $weight . ' ' . $v->text( 'style', 'solid' ) . ' ' . ( $v->color( 'color' ) ?: '#000' ) ) );
				$v->look( array( 'width' => 'width', 'margin-block' => 'gap' ), $look );
				$look->under( new Look( array( 'margin-block' => '15px' ) ) );
				$line = Pieces::node( 'divider', array(), array(), $look );
				return 'line_text' === $v->text( 'look' ) && $v->text( 'text' )
					? Pieces::node( 'container', array(), array( Pieces::heading( $v->text( 'text' ), $v->text( 'html_tag', 'span' ), $v->look( array( 'color' => 'text_color', '@type' => 'typography' ) ) ), $line ), new Look( array( 'gap' => '0' ) ) )
					: $line;

			case 'spacer':
				return Pieces::node( 'container', array( 'label' => __( 'Space', 'wp-open-builder' ), 'attributes' => array( 'aria-hidden' => 'true' ) ), array(), $v->look( array( 'height' => 'space' ) )->under( new Look( array( 'height' => '50px' ) ) ) );

			case 'video':
				$type = $v->text( 'video_type', 'youtube' );
				$url  = 'hosted' === $type ? ( $v->on( 'insert_url' ) ? (string) ( $v->link( 'external_url' )['url'] ?? '' ) : (string) ( $v->settings['hosted_url']['url'] ?? '' ) ) : $v->text( $type . '_url' );
				return Pieces::node( 'video', array( 'url' => $url, 'poster' => $v->on( 'show_image_overlay' ) ? $v->image( 'image_overlay' ) : $v->image( 'poster' ), 'controls' => $v->on( 'controls', true ), 'autoplay' => $v->on( 'autoplay' ), 'loop' => $v->on( 'loop' ) ), array(), $v->look( array( 'aspect-ratio' => 'aspect_ratio_css' ) ) );

			case 'image-gallery':
			case 'gallery':
				$images = array();
				foreach ( $v->rows( 'image-gallery' === $name ? 'wp_gallery' : 'gallery' ) as $row ) {
					$images[] = Values::picture( $row->settings );
				}
				foreach ( 'image-gallery' === $name ? array() : $v->rows( 'galleries' ) as $group ) {
					foreach ( $group->rows( 'multiple_gallery' ) as $row ) {
						$images[] = Values::picture( $row->settings );
					}
				}
				$look = new Look();
				$look->set( 'grid-template-columns', 'repeat(' . max( 1, (int) ( $v->text( 'gallery_columns' ) ?: $v->text( 'columns', '4' ) ) ) . ', minmax(0, 1fr))' )->set( 'grid-template-columns', 'repeat(2, minmax(0, 1fr))', 'mobile' );
				return Pieces::node( 'gallery', array( 'images' => array_values( array_filter( $images ) ), 'lightbox' => 'file' === $v->text( 'gallery_link', $v->text( 'link_to', 'file' ) ) ), array(), $v->look( array( 'gap' => 'gap' ), $look ) );

			case 'image-carousel':
			case 'media-carousel':
				$slides = array();
				foreach ( $v->rows( 'image-carousel' === $name ? 'carousel' : 'slides' ) as $row ) {
					$picture = 'image-carousel' === $name ? Values::picture( $row->settings ) : $row->image( 'image' );
					$slides[] = $picture ? Pieces::node( 'image', array( 'image' => $picture ) ) : null;
				}
				return $this->carousel( $v, $slides, (int) $v->text( 'slides_to_show', $v->text( 'slides_per_view', '3' ) ) );

			case 'nested-carousel':
				return $this->carousel( $v, $this->convert( $elements, 'container' ), (int) $v->text( 'slides_to_show', '3' ) );

			case 'slides':
				$slides = array();
				foreach ( $v->rows( 'slides' ) as $row ) {
					$box = $row->look( array( '@background' => 'background' ) );
					// Slides save their background without choosing its kind.
					$image = $row->image( 'background_image' );
					$box->set( 'background-color', $row->color( 'background_color' ) )->set( 'background-image', $image ? 'url("' . esc_url_raw( $image['url'] ) . '")' : '' );
					$box->under( new Look( array( 'background-size' => 'cover', 'background-position' => 'center', 'min-height' => Values::css( $v->settings['slides_height'] ?? '' ) ?: '400px', 'justify-content' => 'center', 'align-items' => 'center', 'text-align' => 'center', 'padding' => '50px', 'color' => $row->color( 'content_color' ) ?: '#ffffff' ) ) );
					$slides[] = Pieces::node(
						'container',
						array(),
						array(
							Pieces::heading( $row->text( 'heading' ), $v->text( 'slides_title_tag', 'div' ), $v->look( array( 'color' => 'heading_color', '@type' => 'heading_typography' ) ) ),
							...Pieces::html( $row->text( 'description' ), $v->look( array( 'color' => 'description_color', '@type' => 'description_typography' ) ) ),
							'' === $row->text( 'button_text' ) ? null : Pieces::node( 'button', array( 'text' => $row->text( 'button_text' ), 'link' => $row->link( 'link' ) ), array(), $v->look( array( 'color' => 'button_text_color', '@background' => 'button_background', 'border-radius' => 'button_border_radius', '@type' => 'button_typography' ) ) ),
						),
						$box
					);
				}
				return $this->carousel( $v, $slides, 1 );

			case 'counter':
				$node = Pieces::node( 'counter', array( 'number' => (float) $v->text( 'ending_number', '100' ), 'before' => $v->text( 'prefix' ), 'after' => $v->text( 'suffix' ) ), array(), $v->look( array( 'color' => 'number_color', '@type' => 'typography_number' ) )->under( new Look( array( 'font-size' => '69px', 'line-height' => '1' ) ) ) );
				return Pieces::node( 'container', array(), array( $node, Pieces::heading( $v->text( 'title' ), $v->text( 'title_tag', 'div' ), $v->look( array( 'color' => 'title_color', '@type' => 'typography_title' ) ) ) ), $v->look( array( 'gap' => 'title_gap' ) )->under( new Look( array( 'gap' => '8px', 'text-align' => 'center', 'align-items' => 'center' ) ) ) );

			case 'progress':
				return Pieces::node( 'progress', array( 'label' => $v->text( 'title' ), 'value' => (float) ( $v->settings['percent']['size'] ?? 50 ) ), array(), $v->look( array( 'color' => 'title_color', '@type' => 'typography' ) ), array( 'bar' => $v->look( array( 'background-color' => 'bar_color' ) ), 'track' => $v->look( array( 'background-color' => 'bar_bg_color', 'height' => 'bar_height', 'border-radius' => 'bar_border_radius' ) ) ) );

			case 'testimonial':
				return $this->testimonial( $v, $v, array( 'testimonial_content', 'testimonial_name', 'testimonial_job', 'testimonial_image' ) );

			case 'testimonial-carousel':
			case 'reviews':
				return $this->carousel( $v, array_map( fn( Values $row ): array => $this->testimonial( $row, $v, array( 'content', 'name', 'title', 'image' ), (int) $row->text( 'rating' ) ), $v->rows( 'slides' ) ), (int) $v->text( 'slides_per_view', '1' ) );

			case 'accordion':
			case 'toggle':
			case 'nested-accordion':
				$nested = 'nested-accordion' === $name;
				$inside = $nested ? array_map( fn( array $element ): array => $this->convert( array( $element ), 'container' ), $elements ) : array();
				$items  = array();
				foreach ( $v->rows( $nested ? 'items' : 'tabs' ) as $index => $row ) {
					$items[] = Pieces::node( 'accordion-item', array( 'title' => $row->text( $nested ? 'item_title' : 'tab_title' ), 'open' => 0 === $index && ( 'accordion' === $name || 'expanded' === $v->text( 'default_state', $nested ? 'expanded' : '' ) ) ), $nested ? $inside[ $index ] ?? array() : Pieces::html( $row->text( 'tab_content' ), $v->look( array( 'color' => 'content_color', '@type' => 'content_typography' ) ) ) );
				}
				$parts = $nested
					? array( 'title' => $v->look( array( 'background-color' => 'accordion_background_normal_color', 'color' => 'normal_title_color', '@type' => 'title_typography' ) ) )
					: array( 'title' => $v->look( array( 'background-color' => 'title_background', 'color' => 'title_color', '@type' => 'title_typography', 'padding' => 'title_padding' ) ) );
				return Pieces::node( 'accordion', array( 'single' => 'toggle' !== $name && 'multiple' !== $v->text( 'max_items_expended' ), 'faq' => $v->on( 'faq_schema' ) ), $items, null, $parts );

			case 'tabs':
			case 'nested-tabs':
				$nested = 'nested-tabs' === $name;
				$inside = $nested ? array_map( fn( array $element ): array => $this->convert( array( $element ), 'container' ), $elements ) : array();
				$tabs   = array();
				foreach ( $v->rows( 'tabs' ) as $index => $row ) {
					$tabs[] = Pieces::node( 'tab', array( 'title' => $row->text( 'tab_title' ), 'icon' => $nested ? $this->icon_name( $row->icon( 'tab_icon' ) ) : '' ), $nested ? $inside[ $index ] ?? array() : Pieces::html( $row->text( 'tab_content' ), $v->look( array( 'color' => 'content_color', '@type' => 'content_typography' ) ) ) );
				}
				return Pieces::node(
					'tabs',
					array( 'vertical' => 'vertical' === $v->text( 'type' ) || str_contains( $v->text( 'tabs_direction' ), 'inline' ) ),
					$tabs,
					null,
					array(
						'tab'     => $v->look( $nested ? array( 'background-color' => 'tabs_title_background_color_color', 'color' => 'title_text_color', '@type' => 'title_typography' ) : array( 'color' => 'tab_color', '@type' => 'tab_typography' ) ),
						'current' => $v->look( $nested ? array( 'background-color' => 'tabs_title_background_color_active_color', 'color' => 'title_text_color_active' ) : array( 'color' => 'tab_active_color' ) ),
					)
				);

			case 'social-icons':
				$links = array_map( static fn( Values $row ): array => array( 'icon' => $row->icon( 'social_icon' ), 'url' => (string) ( $row->link( 'link' )['url'] ?? '' ), 'new_tab' => true, 'label' => ucfirst( trim( (string) preg_replace( '/^fa\w? fa-/', '', $row->icon( 'social_icon' ) ) ) ) ), $v->rows( 'social_icon_list' ) );
				$each  = $v->look( array( 'font-size' => 'icon_size' ) );
				if ( 'custom' === $v->text( 'icon_color' ) ) {
					$v->look( array( 'background-color' => 'icon_primary_color', 'color' => 'icon_secondary_color' ), $each );
				}
				$each->under( new Look( array( 'color' => '#ffffff' ) ) );
				$each->under( new Look( array( 'font-size' => '25px', 'padding' => '.5em', 'border-radius' => array( 'circle' => '50%', 'square' => '0' )[ $v->text( 'shape' ) ] ?? '10%' ) ) );
				$align = $v->text( 'align', 'center' );
				return Pieces::social( $links, $this->report, $v->look( array( 'gap' => 'icon_spacing' ) )->under( new Look( array( 'justify-content' => array( 'left' => 'flex-start', 'start' => 'flex-start', 'right' => 'flex-end', 'end' => 'flex-end' )[ $align ] ?? 'center' ) ) ), $each );

			case 'share-buttons':
				$share = array( 'facebook' => 'https://www.facebook.com/sharer/sharer.php?u=', 'twitter' => 'https://x.com/intent/post?url=', 'x-twitter' => 'https://x.com/intent/post?url=', 'linkedin' => 'https://www.linkedin.com/sharing/share-offsite/?url=', 'pinterest' => 'https://pinterest.com/pin/create/button/?url=', 'whatsapp' => 'https://wa.me/?text=', 'telegram' => 'https://t.me/share/url?url=', 'reddit' => 'https://reddit.com/submit?url=', 'email' => 'mailto:?body=' );
				$links = array();
				foreach ( $v->rows( 'share_buttons' ) as $row ) {
					$to = $row->text( 'button', 'facebook' );
					if ( isset( $share[ $to ] ) ) {
						$links[] = array( 'icon' => 'email' === $to ? 'mail' : $to, 'url' => $share[ $to ], 'new_tab' => true, 'label' => ucfirst( $to ) );
					}
				}
				$this->report->add( 'setup', __( 'Buttons to share: add the address of the page to each link', 'wp-open-builder' ) );
				return Pieces::social( $links, $this->report );

			case 'alert':
				$colors = array( 'success' => '#f0f9eb', 'warning' => '#fdf6e8', 'danger' => '#fdecea' );
				return Pieces::card( array( 'title' => $v->text( 'alert_title' ), 'level' => 'div', 'text' => $v->text( 'alert_description' ), 'title_look' => $v->look( array( 'color' => 'title_color', '@type' => 'alert_title' ) ), 'text_look' => $v->look( array( 'color' => 'description_color', '@type' => 'alert_description' ) ), 'box' => $v->look( array( 'background-color' => 'background' ) )->under( new Look( array( 'background-color' => $colors[ $v->text( 'alert_type' ) ] ?? '#eaf4fb', 'padding' => '15px' ) ) ) ) );

			case 'star-rating':
			case 'rating':
				$score = (float) ( 'rating' === $name ? ( $v->settings['rating_value']['size'] ?? $v->text( 'rating_value', '5' ) ) : $v->text( 'rating', '5' ) );
				return $this->stars( $score, $v->look( array( 'color' => 'rating' === $name ? 'icon_color' : 'stars_color', 'font-size' => 'icon_size' ) ) );

			case 'google_maps':
				return Pieces::node( 'map', array( 'address' => $v->text( 'address' ), 'zoom' => (int) ( $v->settings['zoom']['size'] ?? 10 ) ), array(), $v->look( array( 'height' => 'height' ) ) );

			case 'html':
				return Pieces::node( 'html', array( 'html' => $v->text( 'html' ) ) );

			case 'shortcode':
				return Pieces::node( 'shortcode', array( 'code' => $v->text( 'shortcode' ) ) );

			case 'code-highlight':
				return Pieces::node( 'html', array( 'html' => '<pre><code>' . esc_html( $v->text( 'code' ) ) . '</code></pre>' ) );

			case 'menu-anchor':
				return Pieces::node( 'container', array( 'label' => '#' . $v->text( 'anchor' ), 'attributes' => array( 'id' => $v->text( 'anchor' ) ) ) );

			case 'inner-section':
				return $this->section( $v, $elements, true );

			case 'audio':
				$this->report->add( 'partial', __( 'Audio of another site', 'wp-open-builder' ) );
				return Pieces::node( 'button', array( 'text' => __( 'Listen', 'wp-open-builder' ), 'link' => $v->link( 'link' ) ) );

			case 'nav-menu':
			case 'mega-menu':
				return $this->menu( $v );

			case 'search':
			case 'search-form':
				return Pieces::node( 'search', array( 'placeholder' => $v->text( 'placeholder' ) ?: $v->text( 'search_input_placeholder_text' ), 'button' => $v->text( 'button_text' ) ?: $v->text( 'submit_button_text' ) ) );

			case 'posts':
			case 'portfolio':
			case 'archive-posts':
			case 'loop-grid':
			case 'loop-carousel':
			case 'wc-archive-products':
			case 'woocommerce-products':
				return $this->entries( $name, $v );

			case 'post-comments':
				return Pieces::node( 'comments' );

			case 'theme-post-content':
				return Pieces::node( 'post-content' );

			case 'breadcrumbs':
			case 'woocommerce-breadcrumb':
				return Pieces::node( 'breadcrumbs', array(), array(), $v->look( array( 'color' => 'text_color', '@type' => 'typography' ) ) );

			case 'author-box':
				return Pieces::card( array( 'media' => $v->on( 'show_avatar', true ) ? Pieces::node( 'image', array( 'dynamic' => array( 'image' => array( 'source' => 'author.image' ) ) ), array(), null, array( 'image' => new Look( array( 'width' => '96px', 'border-radius' => '50%' ) ) ) ) : null, 'extra' => array( Pieces::heading( '', $v->text( 'author_name_tag', 'h4' ), $v->look( array( 'color' => 'name_color', '@type' => 'name_typography' ) ), array( 'dynamic' => array( 'text' => array( 'source' => 'author.name' ) ) ) ), Pieces::node( 'text', array( 'dynamic' => array( 'text' => array( 'source' => 'author.bio' ) ) ) ) ), 'beside' => 'left' ) );

			case 'post-info':
				$sources = array( 'author' => 'author.name', 'date' => 'post.date', 'comments' => 'post.comments', 'terms' => 'post.terms' );
				$items   = array();
				foreach ( $v->rows( 'icon_list' ) as $row ) {
					$type = $row->text( 'type', 'date' );
					$look = $v->look( array( 'color' => 'text_color', '@type' => 'icon_typography' ) );
					$items[] = isset( $sources[ $type ] ) ? Pieces::node( 'text', array( 'dynamic' => array( 'text' => array_filter( array( 'source' => $sources[ $type ], 'key' => 'terms' === $type ? $row->text( 'taxonomy', 'category' ) : '', 'before' => $row->text( 'text_prefix' ) ) ) ) ), array(), $look ) : ( $row->text( 'custom_text' ) ? Pieces::node( 'text', array( 'text' => '<p>' . $row->text( 'custom_text' ) . '</p>' ), array(), $look ) : null );
				}
				return Pieces::node( 'container', array(), $items, new Look( array( 'flex-direction' => 'row', 'flex-wrap' => 'wrap', 'gap' => '6px 16px' ) ) );

			case 'countdown':
				return Pieces::node( 'countdown', array( 'date' => str_replace( ' ', 'T', $v->text( 'due_date' ) ), 'done' => $v->text( 'message_after_expire' ) ), array(), null, array( 'unit' => $v->look( array( 'background-color' => 'box_background_color', 'border-radius' => 'box_border_radius', 'padding' => 'box_padding', 'color' => 'label_color' ) ), 'number' => $v->look( array( 'color' => 'digits_color', '@type' => 'digits_typography' ) ) ) );

			case 'animated-headline':
				$words = 'rotate' === $v->text( 'headline_style' ) ? strtok( $v->text( 'rotating_text' ), "\n" ) : $v->text( 'highlighted_text' );
				if ( 'rotate' === $v->text( 'headline_style' ) ) {
					$this->report->add( 'style', __( 'Words that change in a title', 'wp-open-builder' ) );
				}
				$text = trim( $v->text( 'before_text' ) . ' <mark>' . esc_html( (string) $words ) . '</mark> ' . $v->text( 'after_text' ) );
				return Pieces::heading( $text, $v->text( 'tag', 'h3' ), $v->look( array( 'text-align' => 'alignment', 'color' => 'title_color', '@type' => 'title_typography' ) ), array_filter( array( 'link' => $v->link( 'link' ) ) ) );

			case 'price-list':
				$rows = array_map(
					static fn( Values $row ): array => Pieces::node(
						'container',
						array(),
						array(
							$row->image( 'image' ) ? Pieces::node( 'image', array( 'image' => $row->image( 'image' ) ), array(), new Look( array( 'width' => '72px' ) ) ) : null,
							Pieces::node( 'container', array(), array( Pieces::heading( $row->text( 'title' ), $v->text( 'title_tag', 'h4' ), $v->look( array( 'color' => 'price_title_color', '@type' => 'heading_typography' ) ), array_filter( array( 'link' => $row->link( 'link' ) ) ) ), ...Pieces::html( $row->text( 'item_description' ), $v->look( array( 'color' => 'description_color', '@type' => 'description_typography' ) ) ) ), new Look( array( 'flex' => '1', 'gap' => '4px' ) ) ),
							Pieces::node( 'text', array( 'text' => '<p><strong>' . $row->text( 'price' ) . '</strong></p>' ), array(), $v->look( array( 'color' => 'price_color', '@type' => 'price_typography' ) ) ),
						),
						new Look( array( 'flex-direction' => 'row', 'gap' => '16px', 'align-items' => 'flex-start' ) )
					),
					$v->rows( 'price_list' )
				);
				return Pieces::node( 'container', array( 'label' => __( 'Price list', 'wp-open-builder' ) ), $rows, $v->look( array( 'gap' => 'row_gap' ) ) );

			case 'price-table':
				$symbols = array( 'dollar' => '$', 'euro' => '€', 'pound' => '£', 'yen' => '¥', 'real' => 'R$', 'rupee' => '₹', 'custom' => $v->text( 'currency_symbol_custom' ) );
				return Pieces::plan( array( 'title' => $v->text( 'heading' ), 'subtitle' => $v->text( 'sub_heading' ), 'level' => $v->text( 'heading_tag', 'h3' ), 'currency' => $symbols[ $v->text( 'currency_symbol', 'dollar' ) ] ?? '$', 'price' => $v->text( 'price' ), 'period' => $v->text( 'period' ), 'items' => array_map( static fn( Values $row ): string => $row->text( 'item_text' ), $v->rows( 'features_list' ) ), 'button' => '' === $v->text( 'button_text' ) ? null : $this->button( $v, 'button_text' ), 'note' => $v->text( 'footer_additional_info' ), 'title_look' => $v->look( array( 'color' => 'heading_color', '@type' => 'heading_typography' ) ), 'price_look' => $v->look( array( 'color' => 'price_color', '@type' => 'price_typography' ) ), 'list_look' => $v->look( array( 'color' => 'features_list_color', '@type' => 'features_list_typography' ) ), 'box' => new Look( array( 'text-align' => 'center', 'align-items' => 'center' ) ) ) );

			case 'call-to-action':
				$picture = $v->image( 'bg_image' );
				$media   = 'icon' === $v->text( 'graphic_element' ) ? $this->icon( $v, 'icon_size' ) : ( 'image' === $v->text( 'graphic_element' ) ? Pieces::node( 'image', array( 'image' => $v->image( 'graphic_image' ) ) ) : null );
				$body    = Pieces::card( array( 'media' => $media, 'title' => $v->text( 'title' ), 'level' => $v->text( 'title_tag', 'h2' ), 'text' => $v->text( 'description' ), 'button' => '' === $v->text( 'button' ) ? null : $this->button( $v, 'button' ), 'title_look' => $v->look( $title ), 'text_look' => $v->look( $copy ), 'box' => $v->look( array( 'background-color' => 'content_bg_color', 'text-align' => 'alignment', 'padding' => 'padding' ) )->under( new Look( array( 'padding' => '35px', 'text-align' => 'center' ) ) ) ) );
				if ( 'cover' === $v->text( 'skin' ) && $picture ) {
					$body['attrs']['styles']['base']['default'] += array( 'background-image' => 'linear-gradient(' . ( $v->color( 'overlay_color' ) ?: 'rgba(0,0,0,.4)' ) . ' 0 100%), url("' . esc_url_raw( $picture['url'] ) . '")', 'background-size' => 'cover', 'background-position' => 'center', 'min-height' => Values::css( $v->settings['min-height'] ?? '' ) ?: '280px', 'justify-content' => 'center', 'color' => '#ffffff' );
					return $body;
				}
				return $picture ? Pieces::node( 'container', array(), array( Pieces::node( 'image', array( 'image' => $picture ) ), $body ), new Look( array( 'gap' => '0' ) ) ) : $body;

			case 'flip-box':
				$this->report->add( 'style', __( 'Box that turns around: both sides are one below the other', 'wp-open-builder' ) );
				$media = 'icon' === $v->text( 'graphic_element' ) ? $this->icon( $v, 'icon_size' ) : ( 'image' === $v->text( 'graphic_element' ) ? Pieces::node( 'image', array( 'image' => $v->image( 'image' ) ) ) : null );
				$side  = static fn( string $letter ): Look => $v->look( array( '@background' => 'background_' . $letter, 'text-align' => 'alignment_' . $letter, 'padding' => 'padding_' . $letter ) )->under( new Look( array( 'padding' => '35px', 'text-align' => 'center' ) ) );
				return Pieces::node(
					'container',
					array(),
					array(
						Pieces::card( array( 'media' => $media, 'title' => $v->text( 'title_text_a' ), 'level' => $v->text( 'title_tag', 'h3' ), 'text' => $v->text( 'description_text_a' ), 'box' => $side( 'a' ), 'title_look' => $v->look( array( 'color' => 'title_color_a', '@type' => 'title_typography_a' ) ), 'text_look' => $v->look( array( 'color' => 'description_color_a' ) ) ) ),
						Pieces::card( array( 'title' => $v->text( 'title_text_b' ), 'level' => $v->text( 'title_tag', 'h3' ), 'text' => $v->text( 'description_text_b' ), 'box' => $side( 'b' ), 'title_look' => $v->look( array( 'color' => 'title_color_b', '@type' => 'title_typography_b' ) ), 'text_look' => $v->look( array( 'color' => 'description_color_b' ) ), 'button' => '' === $v->text( 'button_text' ) ? null : $this->button( $v, 'button_text' ) ) ),
					),
					new Look( array( 'gap' => '0' ) )
				);

			case 'blockquote':
				$text = $v->look( array( 'color' => 'content_text_color', '@type' => 'content_typography' ) );
				return Pieces::node( 'container', array( 'tag' => 'blockquote' ), array( ...Pieces::html( $v->text( 'blockquote_content' ), $text ), '' === $v->text( 'author_name' ) ? null : Pieces::node( 'text', array( 'text' => '<p>' . $v->text( 'author_name' ) . '</p>' ), array(), $v->look( array( 'color' => 'author_text_color', '@type' => 'author_typography' ) ) ) ), $v->look( array( 'text-align' => 'alignment' ) )->under( new Look( array( 'border-left' => '4px solid ' . ( $v->color( 'border_color' ) ?: 'currentColor' ), 'padding-left' => '20px', 'gap' => '10px' ) ) ) );

			case 'template':
				$id = (int) $v->text( 'template_id' );
				$data = json_decode( (string) get_post_meta( $id, '_elementor_data', true ), true );
				if ( is_array( $data ) && $data ) {
					return Pieces::node( 'container', array( 'label' => get_the_title( $id ) ), $this->convert( $data, 'container' ), new Look( array( 'gap' => '0' ) ) );
				}
				return Pieces::missing( $name, $this->report );

			case 'form':
				return $this->form( $v );
		}
		return Pieces::missing( $name, $this->report, array_merge( $this->salvage( $v ), $this->convert( $elements, 'container' ) ) );
	}

	/**
	 * Our name for an icon, or an empty string.
	 *
	 * @param string $name Icon of Elementor.
	 */
	private function icon_name( string $name ): string {
		return Pieces::icon( $name, $this->report )['attrs']['icon'] ?? '';
	}

	/**
	 * An icon with its shape.
	 *
	 * @param Values $v    Settings.
	 * @param string $size Setting with its size.
	 */
	private function icon( Values $v, string $size ): ?array {
		$name = $v->icon( 'selected_icon' ) ?: $v->icon( 'icon' );
		if ( 'svg' === $name ) {
			$picture = Values::picture( (array) ( $v->settings['selected_icon']['value'] ?? array() ) );
			return $picture ? Pieces::node( 'image', array( 'image' => $picture ), array(), $v->look( array( 'width' => $size ) )->under( new Look( array( 'width' => '50px' ) ) ) ) : null;
		}
		$view = $v->text( 'view', 'default' );
		$look = $v->look( array( 'font-size' => $size ) )->under( new Look( array( 'font-size' => '50px' ) ) );
		if ( 'stacked' === $view ) {
			$v->look( array( 'background-color' => 'primary_color', 'color' => 'secondary_color', 'background-color:hover' => 'hover_primary_color' ), $look )->under( new Look( array( 'color' => '#ffffff', 'background-color' => 'var(--wob-color-primary)' ) ) );
		} else {
			$v->look( array( 'color' => 'primary_color', 'color:hover' => 'hover_primary_color' ), $look )->under( new Look( array( 'color' => 'var(--wob-color-primary)' ) ) );
		}
		if ( 'default' !== $view ) {
			$v->look( array( 'padding' => 'icon_padding', 'border-radius' => 'border_radius' ), $look )->under( new Look( array( 'padding' => '.5em', 'border-radius' => 'square' === $v->text( 'shape' ) ? '0' : '50%' ) ) );
			$look->set( 'border', 'framed' === $view ? '3px solid currentColor' : '' );
		}
		$align = $v->text( 'align', 'icon-box' === $size ? '' : 'center' );
		$look->set( 'align-self', 'size' === $size ? ( array( 'left' => 'flex-start', 'start' => 'flex-start', 'right' => 'flex-end', 'end' => 'flex-end' )[ $align ] ?? 'center' ) : '' );
		return Pieces::icon( $name, $this->report, $look, array( 'link' => $v->link( 'link' ) ) );
	}

	/**
	 * A button.
	 *
	 * @param Values $v    Settings.
	 * @param string $text Setting with its text.
	 */
	private function button( Values $v, string $text = 'text' ): array {
		$look = $v->look(
			array(
				'@background'        => 'text' === $text ? 'background' : 'button_background',
				'@background:hover'  => 'button_background_hover',
				'color'              => 'button_text_color',
				'color:hover'        => 'text' === $text ? 'hover_color' : 'button_hover_color',
				'border-color:hover' => 'button_hover_border_color',
				'@type'              => 'text' === $text ? 'typography' : 'button_typography',
				'@border'            => 'text' === $text ? 'border' : 'button_border',
				'border-radius'      => 'text' === $text ? 'border_radius' : 'button_border_radius',
				'@shadow'            => 'button_box_shadow',
				'padding'            => 'text' === $text ? 'text_padding' : 'button_text_padding',
			)
		);
		$place = array( 'center' => 'center', 'right' => 'flex-end', 'end' => 'flex-end', 'justify' => 'stretch', 'stretch' => 'stretch' );
		foreach ( array( 'base' => '', 'tablet' => '_tablet', 'mobile' => '_mobile' ) as $device => $suffix ) {
			$align = $v->text( 'align' . $suffix );
			$look->set( 'align-self', '' === $align ? '' : $place[ $align ] ?? 'flex-start', $device )->set( 'width', in_array( $align, array( 'justify', 'stretch' ), true ) ? '100%' : '', $device );
		}
		$icon = 'text' === $text ? $v->icon( 'selected_icon' ) : '';
		return Pieces::node(
			'button',
			array(
				'text'       => $v->text( $text ),
				'link'       => $v->link( 'link' ),
				'icon'       => '' === $icon || 'svg' === $icon ? '' : $this->icon_name( $icon ),
				'iconAfter'  => in_array( $v->text( 'icon_align' ), array( 'right', 'row-reverse' ), true ) ?: null,
				'attributes' => array_filter( array( 'id' => $v->text( 'button_css_id' ) ) ),
			),
			array(),
			$look->under( new Look( array( 'border-radius' => '3px', 'padding' => '12px 24px', 'font-size' => '15px', 'color' => '#ffffff' ) ) )
		);
	}

	/**
	 * Elements in a row that slides.
	 *
	 * @param Values $v      Settings.
	 * @param array  $slides Slides.
	 * @param int    $across How many are seen at the same time.
	 */
	private function carousel( Values $v, array $slides, int $across ): array {
		$arrows = $v->text( 'navigation', 'both' );
		$speed  = (float) $v->text( 'autoplay_speed', '5000' );
		return Pieces::node(
			'carousel',
			array(
				'arrows'   => isset( $v->settings['show_arrows'] ) ? $v->on( 'show_arrows' ) : in_array( $arrows, array( 'both', 'arrows' ), true ),
				'dots'     => in_array( $arrows, array( 'both', 'dots' ), true ),
				'autoplay' => $v->on( 'autoplay' ) ? max( 2, (int) round( $speed / 1000 ) ) : null,
				'label'    => $v->text( 'carousel_name', $v->text( 'slides_name' ) ),
			),
			$slides,
			new Look( array( '--wob-show' => (string) max( 1, $across ) ) )
		);
	}

	/**
	 * What a customer says.
	 *
	 * @param Values   $row   Settings of the text.
	 * @param Values   $v     Settings of the design.
	 * @param string[] $keys  Settings with the text, the name, the job and the image.
	 * @param int      $score Stars.
	 */
	private function testimonial( Values $row, Values $v, array $keys, int $score = 0 ): array {
		$image = $row->image( $keys[3] );
		$one   = 'testimonial_content' === $keys[0];
		return Pieces::quote(
			array(
				'text'      => $row->text( $keys[0] ),
				'name'      => $row->text( $keys[1] ),
				'job'       => $row->text( $keys[2] ),
				'image'     => $image ? Pieces::node( 'image', array( 'image' => $image ), array(), null, array( 'image' => $v->look( array( 'width' => 'image_size', 'height' => 'image_size', 'border-radius' => 'image_border_radius' ) )->under( new Look( array( 'width' => '60px', 'height' => '60px', 'border-radius' => '50%', 'object-fit' => 'cover' ) ) ) ) ) : null,
				'extra'     => $score ? array( $this->stars( $score, $v->look( array( 'color' => 'stars_color', 'font-size' => 'star_size' ) ) ) ) : array(),
				'box'       => $v->look( array( 'text-align' => $one ? 'testimonial_alignment' : 'alignment', 'background-color' => $one ? '' : 'slide_background_color', 'padding' => $one ? '' : 'slide_padding' ) )->under( new Look( array( 'text-align' => 'center', 'gap' => '20px' ) ) ),
				'text_look' => $v->look( array( 'color' => $one ? 'content_content_color' : 'content_color', '@type' => 'content_typography' ) ),
				'name_look' => $v->look( array( 'color' => $one ? 'name_text_color' : 'name_color', '@type' => 'name_typography' ) ),
				'job_look'  => $v->look( array( 'color' => $one ? 'job_text_color' : 'title_color', '@type' => $one ? 'job_typography' : 'title_typography' ) ),
			)
		);
	}

	/**
	 * Stars of a score.
	 *
	 * @param float $score From 0 to 5.
	 * @param Look  $look  Styles.
	 */
	private function stars( float $score, Look $look ): array {
		$full = (int) round( min( 5, max( 0, $score ) ) );
		/* translators: %s: score, for example 4.5. */
		$label = sprintf( __( '%s out of 5 stars', 'wp-open-builder' ), $score );
		return Pieces::node( 'text', array( 'text' => '<p>' . str_repeat( '★', $full ) . str_repeat( '☆', 5 - $full ) . '</p>', 'attributes' => array( 'role' => 'img', 'aria-label' => $label ) ), array(), $look->under( new Look( array( 'color' => '#f0ad4e' ) ) ) );
	}

	/**
	 * Texts and images of the current entry.
	 *
	 * @param string $name Name.
	 * @param Values $v    Settings.
	 */
	private function entry( string $name, Values $v ): ?array {
		[ $type, $source, $level ] = self::ENTRY[ $name ];
		$from = array( 'dynamic' => array( 'image' === $type ? 'image' : 'text' => array( 'source' => $source ) ) );
		$look = $v->look( array( 'text-align' => 'align', 'color' => 'heading' === $type ? 'title_color' : 'text_color', '@type' => 'typography' ) );
		if ( 'image' === $type ) {
			$link = 'theme-site-logo' === $name ? array( 'link' => array( 'url' => home_url( '/' ) ) ) : array();
			return Pieces::node( 'image', $from + $link, array(), $look, array( 'image' => $v->look( array( 'width' => 'width', 'max-width' => 'space', 'height' => 'height', 'object-fit' => 'object-fit', 'border-radius' => 'image_border_radius' ) ) ) );
		}
		return 'heading' === $type ? Pieces::heading( '', $v->text( 'header_size', (string) $level ), $look, $from ) : Pieces::node( 'text', $from, array(), $look );
	}

	/**
	 * A menu of WordPress.
	 *
	 * @param Values $v Settings.
	 */
	private function menu( Values $v ): array {
		$menu = wp_get_nav_menu_object( $v->text( 'menu' ) );
		if ( ! $menu ) {
			$this->report->add( 'setup', __( 'Menu: choose which one to show', 'wp-open-builder' ) );
		}
		$place = array( 'center' => 'center', 'right' => 'flex-end', 'end' => 'flex-end', 'justify' => 'space-between' )[ $v->text( 'align_items' ) ] ?? '';
		return Pieces::node(
			'menu',
			array(
				'menu'     => $menu ? $menu->term_id : null,
				'collapse' => 'dropdown' === $v->text( 'layout' ) ? 'always' : ( array( 'none' => 'never', 'mobile' => 'mobile' )[ $v->text( 'dropdown' ) ] ?? 'tablet' ),
			),
			array(),
			new Look( array( 'justify-content' => $place ) ),
			array(
				'link'  => $v->look( array( 'color' => 'color_menu_item', 'color:hover' => 'color_menu_item_hover', 'color:current' => 'color_menu_item_active', '@type' => 'menu_typography' ) ),
				'panel' => $v->look( array( 'color' => 'color_dropdown_item', 'background-color' => 'background_color_dropdown_item' ) ),
			)
		);
	}

	/**
	 * A list of entries.
	 *
	 * @param string $name Name.
	 * @param Values $v    Settings.
	 */
	private function entries( string $name, Values $v ): array {
		$prefix = 'loop' === substr( $name, 0, 4 ) ? 'post_query' : ( 'woocommerce-products' === $name ? 'query' : 'posts' );
		$type   = $v->text( $prefix . '_post_type', 'woocommerce-products' === $name ? 'product' : 'post' );
		$query  = array( 'perPage' => (int) $v->text( 'posts_per_page', $v->text( 'classic_posts_per_page', '6' ) ) ?: 6 );
		if ( 'current_query' === $type || in_array( $name, array( 'archive-posts', 'wc-archive-products' ), true ) ) {
			$query['source'] = 'current';
		} elseif ( 'by_id' === $type ) {
			$query['include'] = array_map( 'intval', (array) ( $v->settings[ $prefix . '_posts_ids' ] ?? array() ) );
			$query['type']    = 'any';
		} else {
			$query['type'] = 'product' === $type || 'sale' === $type ? 'product' : $type;
		}
		$order            = $v->text( $prefix . '_orderby', 'post_date' );
		$query['orderBy'] = array( 'post_date' => 'date', 'post_title' => 'title', 'menu_order' => 'menu_order', 'rand' => 'rand' )[ $order ] ?? 'date';
		$query['order']   = strtoupper( $v->text( $prefix . '_order', 'desc' ) );
		foreach ( (array) ( $v->settings[ $prefix . '_include_term_ids' ] ?? array() ) as $id ) {
			$term = get_term( (int) $id );
			if ( $term instanceof \WP_Term ) {
				$query['terms'][] = $term->taxonomy . ':' . $term->slug;
			}
		}
		$across = (int) $v->text( 'columns', $v->text( 'classic_columns', $v->text( 'cards_columns', '3' ) ) );
		$pages  = array( 'numbers' => 'numbers', 'prev_next' => 'numbers', 'numbers_and_prev_next' => 'numbers', 'load_more_on_click' => 'more', 'load_more_infinite_scroll' => 'more' )[ $v->text( 'pagination_type' ) ] ?? ( $v->on( 'paginate' ) ? 'numbers' : 'none' );

		// A loop has its own design in another entry.
		$design = json_decode( (string) get_post_meta( (int) $v->text( 'template_id' ), '_elementor_data', true ), true );
		$list   = Pieces::entries( $query, $across, array( 'image' => true, 'title' => $v->on( 'classic_show_title', true ), 'date' => 'post' === ( $query['type'] ?? 'post' ), 'text' => $v->on( 'classic_show_excerpt', true ), 'button' => $v->on( 'classic_show_read_more', true ) ? $v->text( 'classic_read_more_text', __( 'Read more', 'wp-open-builder' ) ) : '' ), null, $pages );
		if ( is_array( $design ) && $design ) {
			$list['children'] = $this->convert( $design, 'container' );
		} elseif ( 'loop' === substr( $name, 0, 4 ) ) {
			$this->report->add( 'partial', __( 'List with its own design', 'wp-open-builder' ) );
		}
		if ( 'loop-carousel' === $name ) {
			$this->report->add( 'style', __( 'List of entries as a carousel', 'wp-open-builder' ) );
		}
		return $list;
	}

	/**
	 * A form. Its messages go to the administrator until someone confirms where to send them.
	 *
	 * @param Values $v Settings.
	 */
	private function form( Values $v ): array {
		$types  = array( 'text' => 'text', 'email' => 'email', 'textarea' => 'textarea', 'url' => 'url', 'tel' => 'tel', 'number' => 'number', 'date' => 'date', 'time' => 'time', 'select' => 'select', 'radio' => 'radio', 'checkbox' => 'checkboxes', 'acceptance' => 'consent', 'upload' => 'file', 'hidden' => 'hidden', 'step' => 'step' );
		$fields = array();
		foreach ( $v->rows( 'form_fields' ) as $row ) {
			$type = $row->text( 'field_type', 'text' );
			if ( in_array( $type, array( 'recaptcha', 'recaptcha_v3', 'honeypot', 'cloudflare_turnstile' ), true ) ) {
				continue; // Our forms have their own protection.
			}
			if ( ! isset( $types[ $type ] ) ) {
				/* translators: %s: type of field. */
				$this->report->add( 'lost', sprintf( __( 'Form field: %s', 'wp-open-builder' ), $type ) );
				continue;
			}
			$fields[] = array_filter(
				array(
					'type'        => $types[ $type ],
					'label'       => $row->text( 'field_label' ) ?: ( $row->text( 'acceptance_text' ) ?: $row->text( 'placeholder' ) ),
					'id'          => sanitize_key( $row->text( 'custom_id' ) ),
					'placeholder' => $row->text( 'placeholder' ),
					'options'     => implode( "\n", array_map( static fn( string $option ): string => trim( explode( '|', $option )[0] ), explode( "\n", $row->text( 'field_options' ) ) ) ),
					'required'    => $row->on( 'required' ),
					'width'       => $row->text( 'width' ),
					'value'       => $row->text( 'field_value' ),
				)
			);
		}
		$actions = (array) ( $v->settings['submit_actions'] ?? array( 'email' ) );
		if ( array_diff( $actions, array( 'email', 'redirect', 'save-to-database' ) ) || in_array( 'email', $actions, true ) ) {
			$this->report->add( 'setup', __( 'Form: check where its messages are sent', 'wp-open-builder' ) );
		}
		return Pieces::node(
			'form',
			array(
				'name'     => $v->text( 'form_name', __( 'Contact', 'wp-open-builder' ) ),
				'fields'   => $fields,
				'button'   => $v->text( 'button_text', __( 'Send', 'wp-open-builder' ) ),
				'success'  => $v->on( 'custom_messages' ) ? $v->text( 'success_message' ) : '',
				'redirect' => in_array( 'redirect', $actions, true ) ? (string) ( $v->link( 'redirect_to' )['url'] ?? '' ) : '',
				'subject'  => $v->text( 'email_subject' ),
				'save'     => true,
			),
			array(),
			null,
			array(
				'label'  => $v->look( array( 'color' => 'label_color', '@type' => 'label_typography' ) ),
				'input'  => $v->look( array( 'color' => 'field_text_color', 'background-color' => 'field_background_color', 'border-color' => 'field_border_color', 'border-radius' => 'field_border_radius' ) ),
				'button' => $v->look( array( 'color' => 'button_text_color', 'background-color' => 'button_background_color', 'color:hover' => 'button_hover_color', 'background-color:hover' => 'button_background_hover_color', 'border-radius' => 'button_border_radius', '@type' => 'button_typography' ) ),
			)
		);
	}

	/**
	 * Texts, images and links of a widget that is not known, usually from another plugin.
	 *
	 * @param Values $v     Settings.
	 * @param int    $depth How deep.
	 * @return array[] Nodes.
	 */
	private function salvage( Values $v, int $depth = 0 ): array {
		$out = array();
		foreach ( $v->settings as $key => $value ) {
			$key = (string) $key;
			if ( '' === $key || '_' === $key[0] || preg_match( '/typography|color|css|_tag$|_id$|position|align|animation|size|icon|style|type|class/', $key ) ) {
				continue;
			}
			if ( is_string( $value ) && preg_match( '/title|heading|name/', $key ) && strlen( $value ) > 2 ) {
				$out[] = Pieces::heading( $value, 3 );
			} elseif ( is_string( $value ) && preg_match( '/text|content|description|editor|caption|message/', $key ) && strlen( $value ) > 2 && ! in_array( $value, array( 'yes', 'no', 'none' ), true ) ) {
				array_push( $out, ...Pieces::html( $value ) );
			} elseif ( is_array( $value ) && isset( $value['url'] ) && preg_match( '/image|photo|picture|logo/', $key ) ) {
				$picture = Values::picture( $value );
				$out[]   = $picture ? Pieces::node( 'image', array( 'image' => $picture ) ) : null;
			} elseif ( is_array( $value ) && $depth < 2 && array_is_list( $value ) ) {
				foreach ( $v->rows( $key ) as $row ) {
					array_push( $out, ...$this->salvage( $row, $depth + 1 ) );
				}
			}
		}
		return array_values( array_filter( $out ) );
	}
}
