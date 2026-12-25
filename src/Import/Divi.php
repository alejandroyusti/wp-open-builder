<?php
/**
 * Converts pages made with Divi, version 4 (shortcodes) or 5 (blocks).
 *
 * @package WPOpenBuilder
 */

namespace WPOpenBuilder\Import;

use WPOpenBuilder\Import\DiviValues as Module;

/**
 * Both versions are read into the same tree first, so there is only one map of modules.
 */
final class Divi {

	/** Modules of a shop. */
	private const SHOP = array(
		'wc-title'                          => array( 'product', 'title' ),
		'wc-price'                          => array( 'product', 'price' ),
		'wc-add-to-cart'                    => array( 'product', 'add' ),
		'wc-images'                         => array( 'product', 'gallery' ),
		'wc-gallery'                        => array( 'product', 'gallery' ),
		'wc-rating'                         => array( 'product', 'rating' ),
		'wc-description'                    => array( 'product', 'excerpt' ),
		'wc-meta'                           => array( 'product', 'meta' ),
		'wc-stock'                          => array( 'product', 'stock' ),
		'wc-tabs'                           => array( 'product', 'tabs' ),
		'wc-additional-info'                => array( 'product', 'tabs' ),
		'wc-reviews'                        => array( 'product', 'tabs' ),
		'wc-related-products'               => array( 'product', 'related' ),
		'wc-upsells'                        => array( 'product', 'related' ),
		'wc-cart-notice'                    => array( 'shop', 'notices' ),
		'wc-cart-products'                  => array( 'shop', 'cart' ),
		'wc-checkout-billing'               => array( 'shop', 'checkout' ),
		'woocommerce-product-title'         => array( 'product', 'title' ),
		'woocommerce-product-price'         => array( 'product', 'price' ),
		'woocommerce-product-add-to-cart'   => array( 'product', 'add' ),
		'woocommerce-product-images'        => array( 'product', 'gallery' ),
		'woocommerce-product-gallery'       => array( 'product', 'gallery' ),
		'woocommerce-product-rating'        => array( 'product', 'rating' ),
		'woocommerce-product-description'   => array( 'product', 'excerpt' ),
		'woocommerce-product-meta'          => array( 'product', 'meta' ),
		'woocommerce-product-stock'         => array( 'product', 'stock' ),
		'woocommerce-product-tabs'          => array( 'product', 'tabs' ),
		'woocommerce-related-products'      => array( 'product', 'related' ),
		'woocommerce-product-upsell'        => array( 'product', 'related' ),
		'woocommerce-cart-notice'           => array( 'shop', 'notices' ),
		'woocommerce-cart-products'         => array( 'shop', 'cart' ),
		'woocommerce-checkout-billing'      => array( 'shop', 'checkout' ),
	);

	/** Modules that another one already draws, so they are not a loss. */
	private const PART_OF_SHOP = array( 'wc-cart-totals', 'wc-cross-sells', 'wc-checkout-additional-info', 'wc-checkout-order-details', 'wc-checkout-payment-info', 'wc-checkout-shipping', 'woocommerce-cart-totals', 'woocommerce-cross-sells', 'woocommerce-checkout-information', 'woocommerce-checkout-order-details', 'woocommerce-checkout-payment-info', 'woocommerce-checkout-shipping' );

	/**
	 * Prepares an import.
	 *
	 * @param Report $report  Report.
	 * @param array  $globals Global design: colors by id, width and presets.
	 */
	public function __construct( private readonly Report $report, private readonly array $globals = array() ) {}

	/**
	 * Converts the content of an entry.
	 *
	 * @param string $content Content.
	 * @return array[] Nodes.
	 */
	public function convert( string $content ): array {
		$modules = str_contains( $content, '<!-- wp:divi/' ) ? $this->from_blocks( parse_blocks( $content ) ) : $this->from_shortcodes( $content );
		return $this->all( $modules );
	}

	/**
	 * Reads version 5.
	 *
	 * @param array[] $blocks Blocks.
	 * @return Module[]
	 */
	private function from_blocks( array $blocks ): array {
		$out = array();
		foreach ( $blocks as $block ) {
			$name = (string) ( $block['blockName'] ?? '' );
			if ( 'divi/placeholder' === $name ) {
				array_push( $out, ...$this->from_blocks( $block['innerBlocks'] ) );
			} elseif ( 'divi/shortcode-module' === $name ) {
				array_push( $out, ...$this->from_shortcodes( (string) $block['innerHTML'] ) );
			} elseif ( str_starts_with( $name, 'divi/' ) ) {
				$type  = substr( $name, 5 );
				$out[] = new Module( $type, $this->with_presets( $name, $block['attrs'], true ), true, '', $this->from_blocks( $block['innerBlocks'] ), $this->report, $this->globals['colors'] ?? array() );
			} elseif ( '' !== $name || '' !== trim( (string) $block['innerHTML'] ) ) {
				$out[] = $this->loose( serialize_block( $block ) );
			}
		}
		return $out;
	}

	/**
	 * Reads version 4. The shortcodes do not need to be registered: Divi can be off.
	 *
	 * @param string $content Content.
	 * @return Module[]
	 */
	private function from_shortcodes( string $content ): array {
		// Divi writes its line breaks as something that looks like a module.
		$content = (string) preg_replace( '/<(?:!--|!–|&#8211;) ?\[et_pb_(?:line_break_holder|br_holder)\] ?(?:--|–|&#8211;)>|\[et_pb_(?:line_break_holder|br_holder)\]/u', "\n", $content );
		if ( ! preg_match_all( '/\[((?:et_pb|dsm|dipi|dp)_[a-z0-9_]+)/', $content, $tags ) ) {
			return '' === trim( $content ) ? array() : array( $this->loose( $content ) );
		}
		$out  = array();
		$from = 0;
		preg_match_all( '/' . get_shortcode_regex( array_unique( $tags[1] ) ) . '/s', $content, $found, PREG_SET_ORDER | PREG_OFFSET_CAPTURE );
		foreach ( $found as $one ) {
			$before = trim( wp_strip_all_tags( substr( $content, $from, $one[0][1] - $from ) ) );
			if ( '' !== $before ) {
				$out[] = $this->loose( $before );
			}
			$from  = $one[0][1] + strlen( $one[0][0] );
			$attrs = array();
			foreach ( (array) shortcode_parse_atts( $one[3][0] ) as $name => $value ) {
				if ( is_string( $name ) ) {
					$attrs[ $name ] = str_replace( array( '%22', '%91', '%93', '%92', '&quot;' ), array( '"', '[', ']', '\\', '"' ), (string) $value );
				}
			}
			$name     = $one[2][0];
			$inside   = (string) ( $one[5][0] ?? '' );
			$children = preg_match( '/\[(et_pb|dsm|dipi|dp)_[a-z]/', $inside ) ? $this->from_shortcodes( $inside ) : array();
			$text     = $children ? '' : trim( $inside );
			$out[]    = new Module( str_replace( '_', '-', (string) preg_replace( '/^et_pb_/', '', $name ) ), $this->with_presets( $name, $attrs, false ), false, $text, $children, $this->report, $this->globals['colors'] ?? array() );
		}
		$rest = trim( substr( $content, $from ) );
		if ( $out && '' !== trim( wp_strip_all_tags( $rest ) ) ) {
			$out[] = $this->loose( $rest );
		}
		return $out;
	}

	/**
	 * Content that is not of Divi.
	 *
	 * @param string $html Content.
	 */
	private function loose( string $html ): Module {
		return new Module( 'loose', array(), false, $html, array(), $this->report, array() );
	}

	/**
	 * Adds the values of its preset below the ones of the module.
	 *
	 * @param string $name  Module.
	 * @param array  $attrs Attributes.
	 * @param bool   $five  Version.
	 */
	private function with_presets( string $name, array $attrs, bool $five ): array {
		$set   = $this->globals['presets'][ $name ] ?? array();
		$given = $attrs[ $five ? 'modulePreset' : '_module_preset' ] ?? '';
		$ids   = array_merge( array( (string) ( $set['default'] ?? '' ) ), array_map( 'strval', (array) $given ) );
		$under = array();
		foreach ( array_unique( $ids ) as $id ) {
			$under = array_replace_recursive( $under, (array) ( $set['items'][ $id ] ?? array() ) );
		}
		foreach ( $five ? (array) ( $attrs['groupPreset'] ?? array() ) : array() as $group ) {
			foreach ( (array) ( $group['presetId'] ?? array() ) as $id ) {
				$under = array_replace_recursive( $under, (array) ( $this->globals['groups'][ (string) $id ] ?? array() ) );
			}
		}
		return $under ? array_replace_recursive( $under, $five ? $attrs : array_filter( $attrs, static fn( $value ): bool => '' !== $value ) ) : $attrs;
	}

	/**
	 * Converts several modules.
	 *
	 * @param Module[] $modules Modules.
	 * @return array[] Nodes.
	 */
	private function all( array $modules ): array {
		$out = array();
		foreach ( $modules as $module ) {
			if ( 'loose' === $module->type ) {
				array_push( $out, ...Pieces::html( $module->content ) );
				continue;
			}
			$node = $this->boxed( $module );
			if ( $node ) {
				++$this->report->converted;
				$out[] = $node;
			}
		}
		return $out;
	}

	/**
	 * A module with its box.
	 *
	 * @param Module $m Module.
	 */
	private function boxed( Module $m ): ?array {
		if ( in_array( $m->type, array( 'global-layout', 'canvas-portal' ), true ) ) {
			$id = (int) ( $m->attrs['globalModule'] ?? $m->raw( 'canvas_id', 'M.ADV.canvasId.*' ) );
			return $id && get_post( $id ) ? Pieces::node( 'container', array( 'label' => get_the_title( $id ) ), $this->convert( (string) get_post_field( 'post_content', $id ) ), new Look( array( 'gap' => '0' ) ) ) : Pieces::missing( $m->type, $this->report );
		}
		if ( in_array( $m->type, self::PART_OF_SHOP, true ) ) {
			return null;
		}
		[ $outer, $attrs ] = $m->common();
		$light             = $m->five ? 'light' === $m->get( '', 'M.ADV.text.text.*.color' ) : 'dark' === $m->get( 'background_layout' );
		if ( $light ) {
			$outer->under( new Look( array( 'color' => '#ffffff' ) ) );
		}
		$node = $this->module( $m, $outer );
		if ( ! $node ) {
			return null;
		}
		$url = $m->get( 'link_option_url', 'M.ADV.link.*.url' );
		if ( '' !== $url && 'wob/container' === $node['type'] ) {
			$attrs['link'] = Pieces::link( $url, $m->on( 'link_option_url_new_window', 'M.ADV.link.*.target' ) );
			$attrs['tag']  = 'a';
		}
		$own         = new Look();
		$own->styles = $node['attrs']['styles'] ?? array();
		$simple      = in_array( $node['type'], array( 'wob/container', 'wob/heading', 'wob/text', 'wob/list', 'wob/divider' ), true );
		$box         = $simple ? new Look() : $outer->take( Look::BOX );
		if ( ! $box->all() ) {
			$node['attrs'] = $attrs + array( 'styles' => $own->under( $outer )->all() ) + $node['attrs'];
			return $node;
		}
		return Pieces::node( 'container', $attrs, array( $node ), $box->under( $outer ) );
	}

	/**
	 * The columns of a row as a grid.
	 *
	 * @param Module $m    Row.
	 * @param Look   $look Styles.
	 */
	private function columns( Module $m, Look $look ): void {
		$widths = array();
		foreach ( $m->children as $column ) {
			$size     = $column->get( 'type', 'M.ADV.type.*' ) ?: $column->get( '', 'M.DEC.sizing.*.flexType' );
			$size     = '4_4' === $size || '' === $size ? '1_1' : $size;
			$parts    = array_map( 'floatval', explode( '_', $size ) );
			$widths[] = count( $parts ) === 2 && $parts[1] > 0 ? round( 12 * $parts[0] / $parts[1], 2 ) : 12;
		}
		if ( 'grid' === $m->get( '', 'M.DEC.layout.*.display' ) && $m->get( '', 'M.DEC.layout.*.gridColumnCount' ) ) {
			$widths = array_fill( 0, max( 1, min( 12, (int) $m->get( '', 'M.DEC.layout.*.gridColumnCount' ) ) ), 1 );
		}
		$gutter = array( '1' => '0', '2' => '3%', '4' => '8%' )[ $m->get( 'gutter_width', 'M.ADV.gutter.*.width' ) ] ?? '5.5%';
		$m->one( $look, 'column-gap', '', 'M.DEC.layout.*.columnGap' );
		$m->one( $look, 'row-gap', '', 'M.DEC.layout.*.rowGap' );
		$look->under( new Look( array( 'row-gap' => '30px' ) ) );
		if ( count( $widths ) < 2 ) {
			return;
		}
		$least = min( $widths );
		$look->under(
			( new Look(
				array(
					'display'               => 'grid',
					'grid-template-columns' => 1 === count( array_unique( $widths ) ) ? 'repeat(' . count( $widths ) . ', minmax(0, 1fr))' : implode( ' ', array_map( static fn( float $width ): string => 'minmax(0, ' . round( $width / $least, 3 ) . 'fr)', $widths ) ),
					'column-gap'            => $gutter,
				)
			) )->set( 'grid-template-columns', count( $widths ) > 3 ? 'repeat(2, minmax(0, 1fr))' : 'minmax(0, 1fr)', 'tablet' )->set( 'grid-template-columns', 'minmax(0, 1fr)', 'mobile' )
		);
	}

	/**
	 * The content of a module.
	 *
	 * @param Module $m   Module.
	 * @param Look   $box Styles of its box, that some modules complete.
	 */
	private function module( Module $m, Look $box ): ?array {
		if ( isset( self::SHOP[ $m->type ] ) ) {
			[ $type, $part ] = self::SHOP[ $m->type ];
			return Pieces::node( $type, array( 'part' => $part ), array(), $m->font( 'header', 'title.DEC.font' ) );
		}
		$new   = $m->on( 'url_new_window', 'button.IC.*.linkTarget' );
		$title = $m->get( 'title', 'title.IC.*' ) ?: $m->get( '', 'title.IC.*.text' );
		$body  = $m->font( 'body', 'content.DEC.bodyFont.body' );
		$head  = $m->font( 'header', 'title.DEC.font' );
		$level = $m->level( 'header_level', 'title.DEC.font', $m->get( 'title_level' ) );
		$copy  = $m->get( 'content', 'content.IC.*' );

		switch ( $m->type ) {
			case 'section':
				$box->under( new Look( array( 'padding-top' => '54px', 'padding-bottom' => '54px', 'gap' => '0' ) ) );
				if ( $m->on( 'fullwidth', '' ) || 'fullwidth' === $m->get( '', 'M.ADV.type.*' ) ) {
					$box->set( 'padding-top', '0' )->set( 'padding-bottom', '0' );
				}
				$special = $m->on( 'specialty', '' ) || 'specialty' === $m->get( '', 'M.ADV.type.*' );
				if ( ! $special ) {
					foreach ( array( 'top_divider_style', 'bottom_divider_style' ) as $divider ) {
						if ( ! in_array( $m->get( $divider ), array( '', 'none' ), true ) ) {
							$this->report->add( 'style', __( 'Shape between sections', 'wp-open-builder' ) );
						}
					}
					return Pieces::node( 'container', array( 'tag' => 'section' ), $this->all( $m->children ) );
				}
				$row = new Look( array( 'width' => '80%', 'max-width' => $this->globals['width'] ?? '1080px', 'margin-left' => 'auto', 'margin-right' => 'auto' ) );
				$this->columns( $m, $row );
				return Pieces::node( 'container', array( 'tag' => 'section' ), array( Pieces::node( 'container', array(), $this->all( $m->children ), $row ) ) );

			case 'row':
			case 'row-inner':
				$this->columns( $m, $box );
				$box->under( new Look( 'row' === $m->type ? array( 'width' => '80%', 'max-width' => $this->globals['width'] ?? '1080px', 'margin-left' => 'auto', 'margin-right' => 'auto', 'padding-top' => '27px', 'padding-bottom' => '27px' ) : array( 'width' => '100%' ) ) );
				return Pieces::node( 'container', array(), $this->all( $m->children ), new Look( $m->on( 'make_equal', 'M.ADV.gutter.*.makeEqual' ) ? array( 'align-items' => 'stretch' ) : array( 'align-items' => 1 === count( $m->children ) ? '' : 'start' ) ) );

			case 'column':
			case 'column-inner':
			case 'group':
				$look = new Look();
				foreach ( array( 'flex-direction' => 'flexDirection', 'justify-content' => 'justifyContent', 'align-items' => 'alignItems', 'flex-wrap' => 'flexWrap', 'column-gap' => 'columnGap', 'row-gap' => 'rowGap' ) as $property => $key ) {
					$m->one( $look, $property, '', 'M.DEC.layout.*.' . $key );
				}
				return Pieces::node( 'container', array(), $this->all( $m->children ), $look->under( new Look( '' === $look->get( 'row-gap' ) ? array( 'gap' => '30px' ) : array() ) ) );

			case 'text':
				$nodes = $this->rich( $m, $copy, 'text' );
				return 1 === count( $nodes ) ? $nodes[0] : ( $nodes ? Pieces::node( 'container', array(), $nodes, new Look( array( 'gap' => '1em' ) ) ) : null );

			case 'heading':
				return Pieces::heading( $title, $m->level( 'title_level', 'title.DEC.font', 'h1' ), $m->font( 'title', 'title.DEC.font' ) );

			case 'button':
				$node = $this->button( $m );
				$place = array( 'center' => 'center', 'right' => 'flex-end' )[ $m->get( 'button_alignment', 'M.ADV.alignment.*' ) ] ?? 'flex-start';
				$box->under( new Look( array( 'align-self' => $place ) ) );
				$padding = $box->take( array( 'padding-top', 'padding-right', 'padding-bottom', 'padding-left', 'border-radius', 'box-shadow' ) );
				if ( $node ) {
					$node['attrs']['styles']['base']['default'] = ( $padding->all()['base']['default'] ?? array() ) + ( $node['attrs']['styles']['base']['default'] ?? array() );
				}
				return $node;

			case 'image':
			case 'fullwidth-image':
				$look  = $box->take( array( 'border-radius', 'border', 'box-shadow', 'height', 'max-height' ) );
				$place = array( 'center' => 'center', 'right' => 'flex-end' )[ $m->get( 'align', 'M.ADV.align.*' ) ] ?? '';
				$box->set( 'align-self', $place );
				if ( $m->on( 'force_fullwidth', 'M.ADV.sizing.*.forceFullwidth', 'fullwidth-image' === $m->type ) ) {
					$look->set( 'width', '100%' );
				}
				$m->border( $look, '', 'image.DEC.border' );
				return Pieces::node(
					'image',
					array(
						'image'    => $this->image( $m->get( 'src', 'image.IC.*.src' ), $m->get( 'alt', 'image.IC.*.alt' ) ),
						'link'     => Pieces::link( $m->get( 'url', 'image.IC.*.linkUrl' ), $m->on( 'url_new_window', 'image.IC.*.linkTarget' ) ),
						'lightbox' => $m->on( 'show_in_lightbox', 'image.ADV.lightbox.*' ) ?: null,
					),
					array(),
					null,
					array( 'image' => $look )
				);

			case 'blurb':
				$link  = Pieces::link( $m->get( 'url', 'title.IC.*.url' ), $m->on( 'url_new_window', 'title.IC.*.target' ) );
				$place = $m->get( 'icon_placement', 'imageIcon.ADV.placement.*' ) ?: 'top';
				if ( $m->on( 'use_icon', 'imageIcon.IC.*.useIcon' ) ) {
					$look = $m->one( new Look(), 'font-size', 'icon_font_size', 'imageIcon.ADV.width.*.icon', true );
					$m->one( $look, 'color', 'icon_color', 'imageIcon.ADV.color.*' );
					$media = $this->icon( $m->raw( 'font_icon', 'imageIcon.IC.*.icon' ), $look->under( new Look( array( 'font-size' => 'left' === $place ? '32px' : '96px', 'color' => 'var(--wob-color-primary)' ) ) ) );
				} else {
					$look  = $m->one( new Look(), 'width', 'image_max_width', 'imageIcon.ADV.width.*.image', true );
					$image = $this->image( $m->get( 'image', 'imageIcon.IC.*.src' ), $m->get( 'alt', 'imageIcon.IC.*.alt' ) );
					$media = $image ? Pieces::node( 'image', array( 'image' => $image, 'link' => $link ), array(), $look->under( new Look( 'left' === $place ? array( 'width' => '32px' ) : array() ) ) ) : null;
				}
				if ( $media && 'left' !== $place && in_array( $m->get( 'icon_alignment', 'imageIcon.ADV.alignment.*' ) ?: 'center', array( 'center', '' ), true ) ) {
					$media['attrs']['styles']['base']['default']['align-self'] = 'center';
				}
				$card = Pieces::card( array( 'media' => $media, 'title' => $title, 'level' => $level ?: 'h4', 'text' => $copy, 'link' => $link, 'title_look' => $head, 'text_look' => $body, 'beside' => 'left' === $place ? 'left' : '' ) );
				return $card;

			case 'cta':
				$box->under( new Look( array( 'background-color' => $m->on( 'use_background_color', '', true ) ? 'var(--wob-color-primary)' : '', 'color' => 'light' === $m->get( 'background_layout' ) ? '' : '#ffffff', 'padding' => '40px 60px', 'text-align' => 'center' ) ) );
				return Pieces::card( array( 'title' => $title, 'level' => $level ?: 'h2', 'text' => $copy, 'title_look' => $head, 'text_look' => $body, 'button' => $this->button( $m ), 'box' => new Look( array( 'align-items' => 'center' ) ) ) );

			case 'divider':
				if ( ! $m->on( 'show_divider', 'divider.ADV.line.*.show', true ) ) {
					return Pieces::node( 'container', array( 'attributes' => array( 'aria-hidden' => 'true' ) ), array(), new Look( array( 'min-height' => '23px' ) ) );
				}
				return Pieces::node( 'divider', array(), array(), new Look( array( 'border-top' => Module::size( $m->get( 'divider_weight', 'divider.ADV.line.*.weight' ) ?: '1px' ) . ' ' . ( $m->get( 'divider_style', 'divider.ADV.line.*.style' ) ?: 'solid' ) . ' ' . ( $m->get( 'color', 'divider.ADV.line.*.color' ) ?: 'var(--wob-color-primary)' ) ) ) );

			case 'code':
			case 'fullwidth-code':
				return Pieces::node( 'html', array( 'html' => $m->five ? $copy : (string) preg_replace( '/<\/?p>/', '', html_entity_decode( $copy ) ) ) );

			case 'accordion':
			case 'toggle':
				$items = array();
				foreach ( 'toggle' === $m->type ? array( $m ) : $m->children as $item ) {
					$items[] = Pieces::node( 'accordion-item', array( 'title' => wp_strip_all_tags( $item->get( 'title', 'title.IC.*' ) ), 'open' => $item->on( 'open', 'M.ADV.open.*' ) ), Pieces::html( $item->get( 'content', 'content.IC.*' ), $item->font( 'body', 'content.DEC.bodyFont.body' )->under( $body ) ) );
				}
				$look = $m->font( 'toggle' === $m->type ? 'title' : 'toggle', 'title.DEC.font' );
				$m->one( $look, 'color', 'open_toggle_text_color' );
				$m->one( $look, 'background-color', 'open_toggle_background_color' );
				return Pieces::node( 'accordion', array( 'single' => 'accordion' === $m->type ), $items, null, array( 'title' => $look ) );

			case 'tabs':
				$tabs = array();
				foreach ( $m->children as $tab ) {
					$tabs[] = Pieces::node( 'tab', array( 'title' => wp_strip_all_tags( $tab->get( 'title', 'title.IC.*' ) ) ), Pieces::html( $tab->get( 'content', 'content.IC.*' ), $body ) );
				}
				$current = $m->one( new Look(), 'background-color', 'active_tab_background_color' );
				return Pieces::node( 'tabs', array(), $tabs, null, array( 'tab' => $m->font( 'tab', 'tab.DEC.font' ), 'current' => $m->one( $current, 'color', 'active_tab_text_color' ) ) );

			case 'testimonial':
				$photo = $this->image( $m->get( 'portrait_url', 'portrait.IC.*.url' ) );
				$job   = $m->get( 'job_title', 'jobTitle.IC.*' );
				$firm  = $m->get( 'company_name', 'company.IC.*.text' );
				$url   = $m->get( 'url', 'company.IC.*.linkUrl' );
				$firm  = '' !== $firm && '' !== $url ? '<a href="' . esc_url( $url ) . '">' . $firm . '</a>' : $firm;
				$look  = $m->one( new Look(), 'width', 'portrait_width', 'portrait.DEC.sizing.*.width', true );
				$box->under( new Look( array( 'background-color' => $m->on( 'use_background_color', '', true ) ? '#f5f5f5' : '', 'padding' => '30px' ) ) );
				return Pieces::quote( array( 'text' => $copy, 'name' => $m->get( 'author', 'author.IC.*' ), 'job' => implode( ', ', array_filter( array( $job, $firm ) ) ), 'image' => $photo ? Pieces::node( 'image', array( 'image' => $photo ), array(), null, array( 'image' => $m->one( $look, 'height', 'portrait_height', 'portrait.DEC.sizing.*.height', true )->under( new Look( array( 'width' => '90px', 'height' => '90px', 'border-radius' => '50%', 'object-fit' => 'cover' ) ) ) ) ) : null, 'text_look' => $body, 'name_look' => $m->font( 'author', 'author.DEC.font' ), 'job_look' => $m->font( 'position', 'jobTitle.DEC.font' ), 'box' => new Look( array( 'gap' => '20px', 'text-align' => $box->get( 'text-align' ) ?: 'left' ) ) ) );

			case 'team-member':
				$links = array();
				foreach ( array( 'facebook', 'twitter', 'linkedin' ) as $network ) {
					$url = $m->get( $network . '_url', 'social.IC.*.' . $network . 'Url' );
					if ( '' !== $url ) {
						$links[] = array( 'icon' => $network, 'url' => $url, 'label' => ucfirst( $network ), 'new_tab' => true );
					}
				}
				$job   = $m->get( 'position', 'position.IC.*' );
				$photo = $this->image( $m->get( 'image_url', 'image.IC.*.url' ), $m->get( 'name', 'name.IC.*' ) );
				return Pieces::card( array( 'media' => $photo ? Pieces::node( 'image', array( 'image' => $photo ), array(), new Look( array( 'width' => '320px', 'max-width' => '100%' ) ) ) : null, 'beside' => 'left', 'extra' => array_merge( array( Pieces::heading( $m->get( 'name', 'name.IC.*' ), $m->level( 'header_level', 'name.DEC.font', 'h4' ), $m->font( 'header', 'name.DEC.font' ) ), '' === $job ? null : Pieces::node( 'text', array( 'text' => '<p>' . $job . '</p>' ), array(), $m->font( 'position', 'position.DEC.font' ) ) ), Pieces::html( $copy, $body ), array( $links ? Pieces::social( $links, $this->report ) : null ) ) ) );

			case 'pricing-tables':
				$plans = array();
				foreach ( $m->children as $plan ) {
					$plans[] = $this->plan( $plan, $m );
				}
				$look = new Look( array( 'display' => 'grid', 'grid-template-columns' => 'repeat(' . max( 1, min( 4, count( $plans ) ) ) . ', minmax(0, 1fr))', 'gap' => '30px' ) );
				return Pieces::node( 'container', array(), $plans, $look->set( 'grid-template-columns', 'minmax(0, 1fr)', 'tablet' ) );

			case 'counters':
				$bars = array();
				foreach ( $m->children as $bar ) {
					$look = $bar->one( new Look(), 'background-color', 'bar_background_color', 'barProgress.DEC.background.*.color' );
					$m->one( $look, 'background-color', 'bar_bg_color', 'children.barProgress.DEC.background.*.color' );
					$bars[] = Pieces::node( 'progress', array( 'label' => wp_strip_all_tags( $bar->get( 'content', 'title.IC.*' ) ), 'value' => (float) $bar->get( 'percent', 'barProgress.IC.*' ) ), array(), $m->font( 'title', 'title.DEC.font' ), array( 'bar' => $look ) );
				}
				return Pieces::node( 'container', array(), $bars, new Look( array( 'gap' => '16px' ) ) );

			case 'number-counter':
			case 'circle-counter':
				if ( 'circle-counter' === $m->type ) {
					$this->report->add( 'style', __( 'Circle around a number', 'wp-open-builder' ) );
				}
				$sign   = $m->on( 'percent_sign', 'number-counter' === $m->type ? 'number.ADV.enablePercentSign.*' : 'number.ADV.percentSign.*', true );
				$number = Pieces::node( 'counter', array( 'number' => (float) $m->get( 'number', 'number.IC.*' ), 'after' => $sign ? '%' : '' ), array(), $m->font( 'number', 'number.DEC.font' )->under( $m->one( new Look(), 'color', 'counter_color' ) )->under( new Look( array( 'font-size' => '72px', 'line-height' => '1' ) ) ) );
				$box->under( new Look( array( 'text-align' => 'center' ) ) );
				return Pieces::node( 'container', array(), array( $number, Pieces::heading( $title, $m->level( 'title_level', 'title.DEC.font', 'h3' ), $m->font( 'title', 'title.DEC.font' ) ) ), new Look( array( 'gap' => '10px', 'align-items' => 'center' ) ) );

			case 'countdown-timer':
				$date = str_replace( ' ', 'T', substr( $m->get( 'date_time', 'content.ADV.dateTime.*' ), 0, 16 ) );
				$look = new Look( array( 'gap' => '16px', 'align-items' => 'center' ) );
				return Pieces::node( 'container', array(), array( Pieces::heading( $title, $level ?: 'h4', $head ), Pieces::node( 'countdown', array( 'date' => $date ), array(), null, array( 'number' => $m->font( 'numbers', 'number.DEC.font' ) ) ) ), $look );

			case 'contact-form':
				return $this->form( $m, $title, $level, $head );

			case 'signup':
				$this->report->add( 'setup', __( 'Email list: connect your provider in Settings and choose the list in the form', 'wp-open-builder' ) );
				$fields = array();
				if ( $m->on( 'name_field', 'field.ADV.nameField.*' ) || $m->on( 'first_name_field', '', true ) ) {
					$fields[] = array( 'type' => 'text', 'id' => 'name', 'label' => __( 'Name', 'wp-open-builder' ) );
				}
				$fields[] = array( 'type' => 'email', 'id' => 'email', 'label' => __( 'Email', 'wp-open-builder' ), 'required' => true );
				$form     = Pieces::node( 'form', array( 'name' => wp_strip_all_tags( $title ) ?: __( 'Subscribe', 'wp-open-builder' ), 'fields' => $fields, 'save' => true, 'button' => $m->get( 'button_text', 'button.IC.*.text' ) ?: __( 'Subscribe', 'wp-open-builder' ), 'success' => $m->get( 'success_message', 'success.ADV.message.*' ) ) );
				$box->under( new Look( array( 'padding' => '40px' ) ) );
				return Pieces::card( array( 'title' => $title, 'level' => $level ?: 'h2', 'text' => $m->five ? $copy : ( $m->get( 'description' ) ?: $copy ), 'title_look' => $head, 'text_look' => $body, 'extra' => array( $form ) ) );

			case 'video':
				return Pieces::node( 'video', array( 'url' => $m->get( 'src', 'video.IC.*.src' ), 'poster' => $this->image( $m->get( 'image_src', 'thumbnail.IC.*.src' ) ), 'controls' => true ) );

			case 'video-slider':
				return $this->carousel( $m, array_map( static fn( Module $slide ): array => Pieces::node( 'video', array( 'url' => $slide->get( 'src', 'video.IC.*.src' ), 'controls' => true ) ), $m->children ) );

			case 'audio':
				$url = $m->get( 'audio', 'audio.IC.*' );
				return Pieces::node( 'container', array(), array( Pieces::heading( $title, 'h2', $m->font( 'title', 'title.DEC.font' ) ), Pieces::node( 'text', array( 'text' => '<p>' . esc_html( implode( ', ', array_filter( array( $m->get( 'artist_name', 'artistName.IC.*' ), $m->get( 'album_name', 'albumName.IC.*' ) ) ) ) ) . '</p>' ) ), Pieces::node( 'html', array( 'html' => '<audio controls src="' . esc_url( $url ) . '"></audio>' ) ) ), new Look( array( 'gap' => '10px' ) ) );

			case 'gallery':
				$images = array();
				foreach ( wp_parse_id_list( $m->get( 'gallery_ids', 'image.ADV.galleryIds.*' ) ) as $id ) {
					$images[] = $this->image( (string) wp_get_attachment_url( $id ) ?: '', '', $id );
				}
				$images = array_values( array_filter( $images ) );
				if ( ! $images ) {
					$this->report->add( 'image', __( 'Gallery without images on this site', 'wp-open-builder' ) );
				}
				if ( $m->on( 'fullwidth', 'M.ADV.fullwidth.*' ) ) {
					return $this->carousel( $m, array_map( static fn( array $image ): array => Pieces::node( 'image', array( 'image' => $image ) ), $images ) );
				}
				return Pieces::node( 'gallery', array( 'images' => $images, 'lightbox' => true ), array(), ( new Look( array( 'grid-template-columns' => 'repeat(4, minmax(0, 1fr))' ) ) )->set( 'grid-template-columns', 'repeat(2, minmax(0, 1fr))', 'tablet' ) );

			case 'slider':
			case 'fullwidth-slider':
			case 'group-carousel':
				if ( 'group-carousel' === $m->type ) {
					return $this->carousel( $m, $this->all( $m->children ), max( 1, (int) $m->get( '', 'M.ADV.slidesToShow.*' ) ) );
				}
				return $this->carousel( $m, array_map( fn( Module $slide ): array => $this->slide( $slide, $m ), $m->children ) );

			case 'map':
			case 'fullwidth-map':
				$address = $m->get( 'address', 'map.IC.*.address' );
				if ( count( $m->children ) > 1 ) {
					$this->report->add( 'style', __( 'Map with several places: only the first one is shown', 'wp-open-builder' ) );
				}
				$pin = $m->children[0] ?? null;
				return Pieces::node( 'map', array( 'address' => $address ?: ( $pin ? $pin->get( 'pin_address', 'pin.IC.*.address' ) : '' ), 'zoom' => (int) $m->get( 'zoom_level', 'map.IC.*.zoom' ) ?: 15 ), array(), new Look( array( 'height' => $box->get( 'height' ) ?: '440px' ) ) );

			case 'menu':
			case 'fullwidth-menu':
				$logo = $this->image( $m->get( 'logo', 'logo.IC.*.src' ), $m->get( 'logo_alt', 'logo.IC.*.alt' ) );
				$look = $m->font( 'menu', 'menu.DEC.font' );
				$menu = wp_get_nav_menu_object( (int) $m->get( 'menu_id', 'menu.ADV.menuId.*' ) );
				if ( ! $menu ) {
					$this->report->add( 'setup', __( 'Menu: choose which one to show', 'wp-open-builder' ) );
				}
				$current = $m->get( 'active_link_color', 'menu.ADV.activeLinkColor.*' );
				$look->set( 'color', $current, 'base', 'current' );
				$node = Pieces::node( 'menu', array( 'menu' => $menu ? $menu->term_id : null, 'collapse' => 'tablet' ), array(), null, array( 'link' => $look ) );
				$more = array(
					$logo ? Pieces::node( 'image', array( 'image' => $logo, 'link' => Pieces::link( $m->get( 'logo_url', 'logo.IC.*.linkUrl' ) ?: home_url( '/' ) ) ), array(), new Look( array( 'max-width' => '220px' ) ) ) : null,
					$node,
					$m->on( 'show_cart_icon', 'cartIcon.ADV.show.*' ) ? Pieces::node( 'shop', array( 'part' => 'cart-link' ) ) : null,
					$m->on( 'show_search_icon', 'searchIcon.ADV.show.*' ) ? Pieces::node( 'search' ) : null,
				);
				$many = array_filter( $more );
				return 1 === count( $many ) ? $node : Pieces::node( 'container', array(), $more, new Look( array( 'flex-direction' => 'row', 'align-items' => 'center', 'justify-content' => 'space-between', 'gap' => '30px' ) ) );

			case 'post-title':
			case 'fullwidth-post-title':
				$small = $m->font( 'meta', 'meta.DEC.font' );
				$parts = array(
					$m->on( 'title', 'title.ADV.showTitle.*', true ) ? Pieces::heading( '', $m->level( 'title_level', 'title.DEC.font', 'h1' ), $m->font( 'title', 'title.DEC.font' ), array( 'dynamic' => array( 'text' => array( 'source' => 'post.title' ) ) ) ) : null,
				);
				if ( $m->on( 'meta', 'meta.ADV.showMeta.*', true ) ) {
					$row = array();
					foreach ( array( 'author' => array( 'showAuthor', 'author.name' ), 'date' => array( 'showDate', 'post.date' ), 'categories' => array( 'showCategories', 'post.terms' ), 'comments' => array( 'showCommentsCount', 'post.comments' ) ) as $name => [ $key, $source ] ) {
						$row[] = $m->on( $name, "meta.ADV.$key.*", true ) ? Pieces::node( 'text', array( 'dynamic' => array( 'text' => array( 'source' => $source ) ) ), array(), $small ) : null;
					}
					$parts[] = Pieces::node( 'container', array(), $row, new Look( array( 'flex-direction' => 'row', 'flex-wrap' => 'wrap', 'gap' => '6px 16px' ) ) );
				}
				$photo = $m->on( 'featured_image', 'image.ADV.enabled.*', true ) ? Pieces::node( 'image', array( 'dynamic' => array( 'image' => array( 'source' => 'post.image' ) ) ), array(), null, array( 'image' => new Look( array( 'width' => '100%' ) ) ) ) : null;
				return Pieces::node( 'container', array( 'tag' => 'header' ), 'above' === $m->get( 'featured_placement', 'image.ADV.placement.*' ) ? array_merge( array( $photo ), $parts ) : array_merge( $parts, array( $photo ) ), new Look( array( 'gap' => '14px' ) ) );

			case 'post-content':
			case 'fullwidth-post-content':
				return Pieces::node( 'post-content' );

			case 'breadcrumbs':
			case 'wc-breadcrumb':
			case 'woocommerce-breadcrumb':
				return Pieces::node( 'breadcrumbs' );

			case 'comments':
				return Pieces::node( 'comments' );

			case 'blog':
			case 'portfolio':
			case 'filterable-portfolio':
			case 'fullwidth-portfolio':
			case 'post-slider':
			case 'fullwidth-post-slider':
			case 'shop':
			case 'woocommerce-products':
				return $this->entries( $m, $head );

			case 'search':
				return Pieces::node( 'search', array( 'placeholder' => $m->get( 'placeholder', 'field.ADV.placeholder.*' ), 'button' => $m->on( 'show_button', 'search.ADV.showButton.*', true ) ? __( 'Search', 'wp-open-builder' ) : '' ) );

			case 'social-media-follow':
				$links = array();
				foreach ( $m->children as $one ) {
					$network = $one->get( 'social_network', 'socialNetwork.IC.*.title' );
					$links[] = array( 'icon' => $network, 'url' => $one->get( 'url', 'socialNetwork.IC.*.link' ), 'label' => ucfirst( $network ), 'new_tab' => true );
				}
				$each = $m->one( new Look(), 'color', 'icon_color', 'icon.ADV.color.*' );
				return Pieces::social( $links, $this->report, null, $each->under( new Look( array( 'font-size' => '18px', 'padding' => '7px', 'color' => '#ffffff', 'background-color' => 'var(--wob-color-primary)', 'border-radius' => '3px' ) ) ) );

			case 'icon':
				$look = $m->one( new Look(), 'color', 'icon_color', 'icon.ADV.color.*' );
				$m->one( $look, 'font-size', 'icon_width', 'icon.ADV.size.*', true );
				$place = array( 'left' => 'flex-start', 'right' => 'flex-end' )[ $m->get( 'align', 'icon.ADV.align.*' ) ] ?? 'center';
				return $this->icon( $m->raw( 'font_icon', 'icon.IC.*' ), $look->under( new Look( array( 'font-size' => '96px', 'align-self' => $place, 'color' => 'var(--wob-color-primary)' ) ) ), array( 'link' => Pieces::link( $m->get( 'url', 'icon.IC.*.url' ), $m->on( 'url_new_window', 'icon.IC.*.target' ) ) ) );

			case 'icon-list':
				$items = array();
				foreach ( $m->children as $item ) {
					$icon    = $this->icon( $item->raw( 'font_icon', 'icon.IC.*' ) );
					$items[] = array_filter( array( 'text' => $item->get( 'content', 'content.IC.*' ) ?: $item->get( '', 'content.IC.*.text' ), 'icon' => $icon['attrs']['icon'] ?? '' ) );
				}
				return Pieces::node( 'list', array( 'items' => $items ), array(), $m->font( 'body', 'content.DEC.bodyFont.body' ) );

			case 'link':
				return Pieces::node( 'button', array( 'text' => $m->get( 'content', 'content.IC.*.text' ), 'plain' => true, 'link' => Pieces::link( $m->get( 'url', 'content.IC.*.linkUrl' ), $new ) ) );

			case 'fullwidth-header':
				return $this->header( $m, $title, $copy, $body, $box );
		}

		// Modules of other companies, and those that depend on another plugin.
		$rest = array_merge( $this->salvage( $m ), $this->all( $m->children ) );
		return Pieces::missing( $m->type, $this->report, $rest );
	}

	/**
	 * Written content, whose titles have their own look.
	 *
	 * @param Module $m    Module.
	 * @param string $html Content.
	 * @param string $four Prefix of the font on version 4.
	 * @return array[] Nodes.
	 */
	private function rich( Module $m, string $html, string $four ): array {
		$look  = $m->font( $four, 'content.DEC.bodyFont.body' );
		$nodes = Pieces::html( $html );
		foreach ( $nodes as &$node ) {
			$own         = new Look();
			$own->styles = $node['attrs']['styles'] ?? array();
			if ( 'wob/heading' === $node['type'] ) {
				$level = (int) ( $node['attrs']['level'] ?? 2 );
				$own->under( $m->font( 'header' . ( $level > 1 ? '_' . $level : '' ), 'content.DEC.headingFont.h' . $level ) );
			} else {
				$own->under( $look );
			}
			$node['attrs']['styles'] = $own->all();
		}
		return $nodes;
	}

	/**
	 * An image by its address. The file is found in the library when it is there.
	 *
	 * @param string $url Address.
	 * @param string $alt Description.
	 * @param int    $id  Id, when it is known.
	 */
	private function image( string $url, string $alt = '', int $id = 0 ): ?array {
		return '' === $url || str_starts_with( $url, 'data:' ) ? null : array_filter(
			array(
				'id'  => $id ?: attachment_url_to_postid( $url ),
				'url' => $url,
				'alt' => $alt,
			)
		);
	}

	/**
	 * An icon of the fonts of Divi or of Font Awesome.
	 *
	 * @param mixed     $icon  "&#xe010;||divi||400" or a list with unicode, type and weight.
	 * @param Look|null $look  Styles.
	 * @param array     $attrs Attributes.
	 */
	private function icon( mixed $icon, ?Look $look = null, array $attrs = array() ): ?array {
		$name = is_array( $icon ) ? ( empty( $icon['unicode'] ) ? '' : $icon['unicode'] . '||' . ( $icon['type'] ?? 'divi' ) ) : (string) $icon;
		return Pieces::icon( $name, $this->report, $look, $attrs );
	}

	/**
	 * A button.
	 *
	 * @param Module $m    Module.
	 * @param string $four Prefix on version 4.
	 * @param string $path Path on version 5.
	 */
	private function button( Module $m, string $four = 'button', string $path = 'button' ): ?array {
		$text = $m->get( $four . '_text', $path . '.IC.*.text' );
		if ( '' === $text ) {
			return null;
		}
		$look   = new Look();
		$custom = $m->on( 'custom_' . $four, $path . '.DEC.button.*.enable' );
		if ( $custom ) {
			if ( $m->five ) {
				$m->font( '', $path . '.DEC.font', $look );
				$m->background( $look, '', $path . '.DEC.background' );
				$m->border( $look, '', $path . '.DEC.border' );
			} else {
				$m->font( $four, '', $look );
				$m->one( $look, 'font-size', $four . '_text_size', '', true );
				$m->background( $look, $four . '_', '', 'bg_color' );
				$m->one( $look, 'border-width', $four . '_border_width', '', true );
				$m->one( $look, 'border-color', $four . '_border_color' );
				$m->one( $look, 'border-radius', $four . '_border_radius', '', true );
			}
		}
		$m->spacing( $look, $four . '_custom', $path . '.DEC.spacing' );
		$look->under( new Look( array( 'font-size' => '20px', 'font-weight' => '500', 'color' => 'inherit', 'background-color' => 'transparent', 'border-style' => 'solid', 'border-width' => '2px', 'border-color' => 'currentColor', 'border-radius' => '3px', 'padding' => '.3em 1em' ) ) );
		$icon = $custom && $m->on( $four . '_use_icon', $path . '.DEC.button.*.icon.enable', true ) ? $this->icon( $m->raw( $four . '_icon', $path . '.DEC.button.*.icon.settings' ) ) : null;
		$new  = $m->on( 'button' === $four ? 'url_new_window' : $four . '_url_new_window', $path . '.IC.*.linkTarget' );
		return Pieces::node(
			'button',
			array(
				'text'      => $text,
				'link'      => Pieces::link( $m->get( $four . '_url', $path . '.IC.*.linkUrl' ) ?: $m->get( 'button_link' ), $new ),
				'icon'      => $icon['attrs']['icon'] ?? '',
				'iconAfter' => $icon && 'left' !== $m->get( $four . '_icon_placement', $path . '.DEC.button.*.icon.placement' ) ?: null,
			),
			array(),
			$look
		);
	}

	/**
	 * Slides.
	 *
	 * @param Module  $m      Module.
	 * @param array[] $slides Slides.
	 * @param int     $across How many at the same time.
	 */
	private function carousel( Module $m, array $slides, int $across = 1 ): array {
		$speed = (float) ( $m->get( 'auto_speed', 'M.ADV.autoSpeed.*' ) ?: 7000 );
		return Pieces::node(
			'carousel',
			array(
				'arrows'   => $m->on( 'show_arrows', 'arrows.ADV.show.*', true ),
				'dots'     => $m->on( 'show_pagination', 'pagination.ADV.show.*', true ),
				'autoplay' => $m->on( 'auto', 'M.ADV.auto.*' ) ? max( 2, (int) round( $speed / 1000 ) ) : null,
			),
			$slides,
			new Look( array( '--wob-show' => (string) $across ) )
		);
	}

	/**
	 * One slide.
	 *
	 * @param Module $slide  Slide.
	 * @param Module $slider Slider, that has the look of all of them.
	 */
	private function slide( Module $slide, Module $slider ): array {
		[ $box, $attrs ] = $slide->common();
		$light           = 'light' !== ( $slide->five ? ( 'dark' === $slide->get( '', 'M.ADV.text.text.*.color' ) ? 'light' : '' ) : $slide->get( 'background_layout' ) );
		$box->under( new Look( array( 'background-color' => 'var(--wob-color-primary)', 'color' => $light ? '#ffffff' : '', 'padding' => '16% 10%', 'text-align' => 'center', 'justify-content' => 'center', 'align-items' => 'center' ) ) );
		$picture = $this->image( $slide->get( 'image', 'image.IC.*.src' ), $slide->get( 'image_alt', 'image.IC.*.alt' ) );
		$video   = $slide->get( 'video_url', 'video.IC.*' );
		$media   = $video ? Pieces::node( 'video', array( 'url' => $video, 'controls' => true ) ) : ( $picture ? Pieces::node( 'image', array( 'image' => $picture ) ) : null );
		return Pieces::card( array( 'media' => $media, 'title' => $slide->get( 'heading', 'title.IC.*' ), 'level' => $slider->level( 'header_level', 'title.DEC.font', 'h2' ), 'text' => $slide->get( 'content', 'content.IC.*' ), 'title_look' => $slide->font( 'header', 'title.DEC.font' )->under( $slider->font( 'header', 'title.DEC.font' ) ), 'text_look' => $slide->font( 'body', 'content.DEC.bodyFont.body' )->under( $slider->font( 'body', 'content.DEC.bodyFont.body' ) ), 'button' => $this->button( $slide ), 'box' => $box, 'label' => $attrs['label'] ?? '' ) );
	}

	/**
	 * One plan of a table of prices.
	 *
	 * @param Module $m     Plan.
	 * @param Module $table Table, that has the look of all of them.
	 */
	private function plan( Module $m, Module $table ): array {
		$items = array_map( static fn( string $line ): string => ltrim( trim( wp_strip_all_tags( $line ) ), '+' ), preg_split( '/<br\s*\/?>|<\/p>|<\/li>|\n/', $m->get( 'content', 'content.IC.*' ) ) ?: array() );
		[ $box ] = $m->common();
		return Pieces::plan(
			array(
				'title'      => $m->get( 'title', 'title.IC.*' ),
				'subtitle'   => $m->get( 'subtitle', 'subtitle.IC.*' ),
				'level'      => $table->level( 'header_level', 'title.DEC.font', 'h2' ),
				'currency'   => $m->get( 'currency', 'currencyFrequency.IC.*.currency' ),
				'price'      => $m->get( 'sum', 'price.IC.*' ),
				'period'     => preg_replace( '/^(?=\\w)/u', '/ ', $m->get( 'per', 'currencyFrequency.IC.*.per' ) ),
				// A line that starts with a minus is something that the plan does not have.
				'items'      => array_filter( $items, static fn( string $line ): bool => ! str_starts_with( $line, '-' ) ),
				'button'     => $this->button( $m ),
				'title_look' => $table->font( 'header', 'title.DEC.font' ),
				'price_look' => $table->font( 'price', 'price.DEC.font' ),
				'list_look'  => $table->font( 'body', 'content.DEC.bodyFont.body' ),
				'box'        => $box->under( new Look( array( 'border' => '1px solid #bebebe', 'padding' => '30px', 'align-items' => 'center', 'text-align' => 'center' ) ) ),
			)
		);
	}

	/**
	 * A form. Its messages go to the administrator until someone confirms where to send them.
	 *
	 * @param Module $m     Module.
	 * @param string $title Title.
	 * @param string $level Level.
	 * @param Look   $head  Styles of the title.
	 */
	private function form( Module $m, string $title, string $level, Look $head ): array {
		$types  = array( 'input' => 'text', 'text' => 'textarea', 'email' => 'email', 'checkbox' => 'checkboxes', 'booleancheckbox' => 'consent', 'radio' => 'radio', 'select' => 'select' );
		$fields = array();
		foreach ( $m->children as $field ) {
			$type    = $types[ $field->get( 'field_type', 'fieldItem.ADV.type.*' ) ?: 'input' ] ?? 'text';
			$options = array( 'checkboxes' => array( 'checkbox_options', 'checkboxOptions' ), 'consent' => array( 'booleancheckbox_options', 'booleanCheckboxOptions' ), 'radio' => array( 'radio_options', 'radioOptions' ), 'select' => array( 'select_options', 'selectOptions' ) )[ $type ] ?? null;
			$options = $options ? $field->raw( $options[0], "fieldItem.ADV.{$options[1]}.*" ) : array();
			$options = is_string( $options ) ? (array) json_decode( $options, true ) : (array) $options;
			$options = implode( "\n", array_filter( array_map( static fn( $option ): string => is_array( $option ) ? (string) ( $option['value'] ?? '' ) : (string) $option, $options ), static fn( string $one ): bool => '' !== $one ) );
			if ( $field->on( 'conditional_logic', 'conditionalLogic.ADV.enable.*' ) ) {
				$this->report->add( 'setup', __( 'Form: a field is shown only sometimes. Set its condition again', 'wp-open-builder' ) );
			}
			$fields[] = array_filter(
				array(
					'type'     => $type,
					'label'    => wp_strip_all_tags( $field->get( 'field_title', 'fieldItem.IC.*' ) ) ?: ( 'consent' === $type ? strtok( $options, "\n" ) : '' ),
					'id'       => sanitize_key( $field->get( 'field_id', 'fieldItem.ADV.id.*' ) ),
					'options'  => $options,
					'required' => $field->on( 'required_mark', 'fieldItem.ADV.required.*', true ),
					'width'    => $field->on( 'fullwidth_field', 'fieldItem.ADV.fullwidth.*' ) ? '' : '50',
				)
			);
		}
		$this->report->add( 'setup', __( 'Form: check where its messages are sent', 'wp-open-builder' ) );
		$form = Pieces::node(
			'form',
			array(
				'name'     => wp_strip_all_tags( $title ) ?: __( 'Contact', 'wp-open-builder' ),
				'fields'   => $fields,
				'button'   => $m->get( 'submit_button_text', 'button.IC.*.text' ) ?: __( 'Send', 'wp-open-builder' ),
				'success'  => $m->get( 'success_message', 'M.ADV.successMessage.*' ),
				'redirect' => $m->on( 'use_redirect', 'redirect.ADV.useRedirect.*' ) ? $m->get( 'redirect_url', 'redirect.IC.*' ) : '',
				'save'     => true,
			),
			array(),
			null,
			array( 'input' => $m->font( 'form_field', 'field.DEC.font' ) )
		);
		return Pieces::node( 'container', array(), array( Pieces::heading( $title, $level ?: 'h1', $m->font( 'title', 'title.DEC.font' )->under( $head ) ), $form ), new Look( array( 'gap' => '20px' ) ) );
	}

	/**
	 * Lists of entries, projects or products.
	 *
	 * @param Module $m    Module.
	 * @param Look   $head Styles of the titles.
	 */
	private function entries( Module $m, Look $head ): array {
		$shop  = in_array( $m->type, array( 'shop', 'woocommerce-products' ), true );
		$work  = str_contains( $m->type, 'portfolio' );
		$type  = $shop ? 'product' : ( $work ? 'project' : ( $m->get( 'post_type', 'post.ADV.type.*' ) ?: 'post' ) );
		$tax   = $shop ? 'product_cat' : ( $work ? 'project_category' : 'category' );
		$query = array(
			'type'    => $type,
			'perPage' => (int) $m->get( 'posts_number', $work ? 'portfolio.IC.*.postsNumber' : 'post.ADV.number.*' ) ?: 10,
			'source'  => $m->on( 'use_current_loop', 'post.ADV.useCurrentLoop.*' ) ? 'current' : '',
		);
		$given = $m->raw( 'include_categories', $work ? 'portfolio.IC.*.includedCategories' : 'post.ADV.categories.*' );
		foreach ( wp_parse_id_list( $given ) as $id ) {
			$term = get_term( $id, $tax );
			if ( $term instanceof \WP_Term ) {
				$query['terms'][] = $tax . ':' . $term->slug;
			}
		}
		if ( $shop && in_array( $m->get( 'type', 'content.ADV.type.*' ), array( 'sale', 'featured' ), true ) ) {
			$query[ 'sale' === $m->get( 'type', 'content.ADV.type.*' ) ? 'onSale' : 'featured' ] = true;
		}
		if ( ! post_type_exists( $type ) ) {
			/* translators: %s: type of content. */
			$this->report->add( 'setup', sprintf( __( 'List of "%s": this site does not have that content now', 'wp-open-builder' ), $type ) );
		}
		if ( str_contains( $m->type, 'slider' ) ) {
			$this->report->add( 'style', __( 'List of entries as a carousel', 'wp-open-builder' ) );
		}
		$wide = $m->on( 'fullwidth', $work ? 'portfolio.ADV.layout.*' : 'fullwidth.ADV.enable.*', ! $shop && ! $work );
		$list = Pieces::entries(
			$query,
			$wide ? 1 : ( $work || $shop ? 4 : 3 ),
			array(
				'image'  => $m->on( 'show_thumbnail', 'image.ADV.enable.*', true ),
				'title'  => $m->on( 'show_title', 'portfolio.ADV.showTitle.*', true ),
				'date'   => ! $shop && ! $work && $m->on( 'show_date', 'meta.ADV.showDate.*', true ),
				'text'   => ! $shop && ! $work && $m->on( 'show_excerpt', 'post.ADV.showExcerpt.*', true ),
				'button' => $m->on( 'show_more', 'readMore.ADV.enable.*' ) ? __( 'Read more', 'wp-open-builder' ) : '',
			),
			$head,
			$m->on( 'show_pagination', $work ? 'portfolio.ADV.showPagination.*' : 'pagination.ADV.enable.*', ! $shop ) ? 'numbers' : 'none'
		);
		if ( $shop ) {
			$list['children'][0]['children'][] = Pieces::node( 'product', array( 'part' => 'price' ) );
			$list['children'][0]['children'][] = Pieces::node( 'product', array( 'part' => 'add' ) );
		}
		if ( 'filterable-portfolio' === $m->type ) {
			$this->report->add( 'setup', __( 'Portfolio with filters: add a filter above the list', 'wp-open-builder' ) );
		}
		return $list;
	}

	/**
	 * The big header of a page.
	 *
	 * @param Module $m     Module.
	 * @param string $title Title.
	 * @param string $copy  Text.
	 * @param Look   $body  Styles of the text.
	 * @param Look   $box   Styles of the box.
	 */
	private function header( Module $m, string $title, string $copy, Look $body, Look $box ): array {
		$align = $m->get( 'text_orientation', 'M.ADV.text.text.*.orientation' ) ?: 'left';
		$light = 'light' !== $m->get( 'background_layout' );
		$box->under( new Look( array( 'background-color' => 'var(--wob-color-primary)', 'color' => $light ? '#ffffff' : '', 'padding' => '50px 0', 'min-height' => $m->on( 'header_fullscreen', 'M.ADV.headerFullscreen.*' ) ? '100vh' : '', 'justify-content' => 'center' ) ) );
		$logo    = $this->image( $m->get( 'logo_image_url', 'logo.IC.*.src' ), $m->get( 'logo_alt_text', 'logo.IC.*.alt' ) );
		$sub     = $m->get( 'subhead', 'subhead.IC.*' );
		$buttons = array_filter( array( $this->button( $m, 'button_one', 'buttonOne' ), $this->button( $m, 'button_two', 'buttonTwo' ) ) );
		$text    = Pieces::node(
			'container',
			array(),
			array(
				$logo ? Pieces::node( 'image', array( 'image' => $logo ) ) : null,
				Pieces::heading( $title, $m->level( 'title_level', 'title.DEC.font', 'h1' ), $m->font( 'title', 'title.DEC.font' ) ),
				'' === $sub ? null : Pieces::node( 'text', array( 'text' => '<p>' . $sub . '</p>' ), array(), $m->font( 'subhead', 'subhead.DEC.font' ) ),
				...Pieces::html( $copy, $m->font( 'content', 'content.DEC.bodyFont.body' )->under( $body ) ),
				$buttons ? Pieces::node( 'container', array(), $buttons, new Look( array( 'flex-direction' => 'row', 'flex-wrap' => 'wrap', 'gap' => '16px', 'justify-content' => 'center' === $align ? 'center' : ( 'right' === $align ? 'flex-end' : 'flex-start' ) ) ) ) : null,
			),
			new Look( array( 'gap' => '16px' ) )
		);
		$picture = $this->image( $m->get( 'header_image_url', 'image.IC.*.src' ), $m->get( 'image_alt_text', 'image.IC.*.alt' ) );
		$row     = new Look( array( 'width' => '80%', 'max-width' => $this->globals['width'] ?? '1080px', 'margin' => '0 auto' ) );
		if ( $picture ) {
			$row->under( new Look( array( 'display' => 'grid', 'grid-template-columns' => 'repeat(2, minmax(0, 1fr))', 'gap' => '5.5%', 'align-items' => 'center' ) ) )->set( 'grid-template-columns', 'minmax(0, 1fr)', 'tablet' );
		}
		return Pieces::node( 'container', array( 'tag' => 'header' ), array( Pieces::node( 'container', array(), array( $text, $picture ? Pieces::node( 'image', array( 'image' => $picture ) ) : null ), $row ) ) );
	}

	/**
	 * Texts and images of a module that is not known.
	 *
	 * @param Module $m Module.
	 * @return array[] Nodes.
	 */
	private function salvage( Module $m ): array {
		$out = $m->children ? array() : Pieces::html( $m->get( 'content', 'content.IC.*' ) );
		foreach ( $m->five ? array_map( static fn( $part ) => $part['innerContent']['desktop']['value'] ?? null, array_filter( $m->attrs, 'is_array' ) ) : $m->attrs as $name => $value ) {
			$text = is_array( $value ) ? (string) ( is_scalar( $value['text'] ?? null ) ? $value['text'] : '' ) : (string) ( is_scalar( $value ) ? $value : '' );
			if ( preg_match( '/(^|_)(title|heading|name)$/i', (string) $name ) && 'admin_label' !== $name ) {
				array_unshift( $out, Pieces::heading( $text, 3 ) );
			} elseif ( preg_match( '/^https?:\S+\.(jpe?g|png|webp|gif|svg)$/i', $text ) ) {
				$out[] = Pieces::node( 'image', array( 'image' => $this->image( $text ) ) );
			} elseif ( $m->five && 'content' !== $name && preg_match( '/<p>|\s\S+\s/', $text ) ) {
				array_push( $out, ...Pieces::html( $text ) );
			}
		}
		return array_values( array_filter( $out ) );
	}
}
