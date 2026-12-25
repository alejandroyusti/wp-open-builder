<?php
/**
 * Brings pages from other builders.
 *
 * @package WPOpenBuilder
 */

namespace WPOpenBuilder\Import;

use WPOpenBuilder\Ai\Destinations;
use WPOpenBuilder\Design\Classes;
use WPOpenBuilder\Design\Variables;
use WPOpenBuilder\Elements\Sanitizer;
use WPOpenBuilder\Operations\Content;
use WPOpenBuilder\Operations\Context;
use WPOpenBuilder\Operations\Documents;
use WPOpenBuilder\Operations\Undo;

/**
 * The original is never touched: what comes out is a new draft, with a report of what was lost.
 */
final class Import {

	/** Images copied in one go. More would exceed the time that many hostings give. */
	private const MAX_IMAGES = 60;

	/**
	 * Which builder made an entry.
	 *
	 * @param int $id Entry.
	 */
	public static function builder( int $id ): string {
		$content = (string) get_post_field( 'post_content', $id, 'raw' );
		return match ( true ) {
			'builder' === get_post_meta( $id, '_elementor_edit_mode', true ) && strlen( (string) get_post_meta( $id, '_elementor_data', true ) ) > 2 => 'elementor',
			str_contains( $content, '<!-- wp:divi/' ), str_contains( $content, '[et_pb_' ) => 'divi',
			default => '',
		};
	}

	/**
	 * Entries made with other builders.
	 *
	 * @return array[]
	 */
	public static function entries(): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT ID FROM {$wpdb->posts} p WHERE post_status NOT IN ( 'auto-draft', 'trash', 'inherit' ) AND post_type NOT LIKE %s AND ( post_content LIKE %s OR post_content LIKE %s OR EXISTS ( SELECT 1 FROM {$wpdb->postmeta} m WHERE m.post_id = p.ID AND m.meta_key = '_elementor_edit_mode' AND m.meta_value = 'builder' ) ) ORDER BY post_type, post_title LIMIT 500",
				'wob\_%',
				'%' . $wpdb->esc_like( '[et_pb_' ) . '%',
				'%' . $wpdb->esc_like( '<!-- wp:divi/' ) . '%'
			)
		);
		$out = array();
		foreach ( array_map( 'intval', $ids ) as $id ) {
			$builder = self::builder( $id );
			$type    = get_post_type_object( (string) get_post_type( $id ) );
			if ( '' !== $builder && current_user_can( 'edit_post', $id ) ) {
				$out[] = array(
					'id'      => $id,
					'title'   => get_the_title( $id ),
					'type'    => $type ? $type->labels->singular_name : (string) get_post_type( $id ),
					'status'  => (string) get_post_status( $id ),
					'builder' => $builder,
					'url'     => (string) get_permalink( $id ),
				);
			}
		}
		return $out;
	}

	/**
	 * Converts one entry or one file.
	 *
	 * @param array   $input   Has id, or data with the text of an exported file; images (whether to copy them).
	 * @param Context $context Context. On a dry run nothing is saved.
	 * @return array|\WP_Error
	 */
	public static function run( array $input, Context $context ): array|\WP_Error {
		$report = new Report();
		$id     = (int) ( $input['id'] ?? 0 );
		$undo   = array();
		$pages  = $id ? self::from_entry( $id, $report, $context, $undo ) : self::from_file( (string) ( $input['data'] ?? '' ), $report, $context, $undo );
		if ( is_array( $pages ) && 1 === count( $pages ) && '' !== trim( $input['title'] ?? '' ) ) {
			$pages[0]['title'] = trim( $input['title'] );
		}
		if ( is_wp_error( $pages ) ) {
			return $pages;
		}
		$made = array();
		$left = self::MAX_IMAGES;
		foreach ( $pages as $page ) {
			$report->where = $page['title'];
			// A file can come from anyone, and its scripts would run in the browser of whoever opens the page.
			$strict = $context->strict() || ( ! $id && empty( $input['trust'] ) );
			$nodes  = Sanitizer::nodes( $page['nodes'], $context->issues, $strict );
			if ( $strict && ! $context->strict() && Sanitizer::nodes( $page['nodes'] ) !== $nodes ) {
				$report->add( 'lost', __( 'Scripts, which only stay in files made by you', 'wp-open-builder' ) );
			}
			if ( $context->dry_run ) {
				$made[] = array( 'title' => $page['title'] );
				continue;
			}
			if ( $input['images'] ?? true ) {
				$known = array();
				$nodes = self::copy_images( $nodes, $report, $undo, $known, $left );
			}
			$one   = new Context( null );
			$saved = Documents::create(
				array(
					'type'     => $page['type'],
					'title'    => $strict ? sanitize_text_field( $page['title'] ) : $page['title'],
					'nodes'    => $nodes,
					'settings' => $page['settings'],
				) + ( in_array( $page['type'], array( 'wob_template', 'wob_popup' ), true ) ? array( 'status' => 'draft' ) : array() ) + ( $page['excerpt'] ? array( 'excerpt' => $strict ? sanitize_textarea_field( $page['excerpt'] ) : $page['excerpt'] ) : array() ),
				$one
			);
			if ( is_wp_error( $saved ) ) {
				return $saved;
			}
			if ( $id && has_post_thumbnail( $id ) ) {
				set_post_thumbnail( $saved['id'], (int) get_post_thumbnail_id( $id ) );
			}
			$undo[] = $one->undo;
			$made[] = array(
				'id'    => $saved['id'],
				'title' => $page['title'],
				'edit'  => \WPOpenBuilder\Admin\Editor::url( (int) $saved['id'] ),
			);
		}
		if ( $undo ) {
			$context->undo = array(
				'kind'  => 'many',
				'items' => array_values( array_filter( $undo ) ),
			);
		}
		return array( 'pages' => $made ) + $report->result();
	}

	/**
	 * Addresses that the content of an import would use to send data.
	 *
	 * @param array $input Input.
	 */
	public static function destinations( array $input ): array {
		$report = new Report();
		$undo   = array();
		$dry    = new Context( null, true );
		$pages  = empty( $input['id'] ) ? self::from_file( (string) ( $input['data'] ?? '' ), $report, $dry, $undo ) : self::from_entry( (int) $input['id'], $report, $dry, $undo );
		$found  = array();
		foreach ( is_array( $pages ) ? $pages : array() as $page ) {
			$found = array_merge( $found, Destinations::in( Sanitizer::nodes( $page['nodes'] ) ) );
		}
		return array_values( array_unique( $found ) );
	}

	/**
	 * Converts an entry of this site.
	 *
	 * @param int     $id      Entry.
	 * @param Report  $report  Report.
	 * @param Context $context Context.
	 * @param array   $undo    Receives how to go back.
	 * @return array[]|\WP_Error
	 */
	private static function from_entry( int $id, Report $report, Context $context, array &$undo ): array|\WP_Error {
		$builder = self::builder( $id );
		if ( '' === $builder ) {
			return new \WP_Error( 'not_supported', __( 'This entry was not made with Elementor or Divi.', 'wp-open-builder' ), array( 'status' => 400 ) );
		}
		$title         = get_the_title( $id );
		$report->where = $title;
		$settings      = array();
		if ( 'elementor' === $builder ) {
			$data     = json_decode( (string) get_post_meta( $id, '_elementor_data', true ), true );
			$nodes    = ( new Elementor( $report, self::elementor_globals( $report, $context, $undo ) ) )->convert( is_array( $data ) ? $data : array() );
			$own      = get_post_meta( $id, '_elementor_page_settings', true );
			$settings = self::page( (string) get_post_meta( $id, '_wp_page_template', true ), is_array( $own ) ? $own : array(), $report );
			$kind     = (string) get_post_meta( $id, '_elementor_template_type', true );
		} else {
			$nodes    = ( new Divi( $report, self::divi_globals( array(), $context, $undo ) ) )->convert( (string) get_post_field( 'post_content', $id, 'raw' ) );
			$settings = array( 'layout' => 'page-template-blank.php' === get_post_meta( $id, '_wp_page_template', true ) ? 'canvas' : 'full' );
			$settings = array_filter( $settings + array( 'hideTitle' => 'off' === get_post_meta( $id, '_et_pb_show_title', true ) ) );
			$kind     = '';
		}
		$from = (string) get_post_type( $id );
		$type = post_type_supports( $from, 'editor' ) && is_post_type_viewable( $from ) && ! in_array( $from, array( 'elementor_library', 'et_pb_layout' ), true ) ? $from : 'wob_design';
		return array( self::shape( $kind, $type, $title, $nodes, $settings, $report ) + array( 'excerpt' => 'wob_design' === $type ? '' : (string) get_post_field( 'post_excerpt', $id ) ) );
	}

	/**
	 * Converts an exported file.
	 *
	 * @param string  $data    Text of the file.
	 * @param Report  $report  Report.
	 * @param Context $context Context.
	 * @param array   $undo    Receives how to go back.
	 * @return array[]|\WP_Error
	 */
	private static function from_file( string $data, Report $report, Context $context, array &$undo ): array|\WP_Error {
		$file = json_decode( (string) preg_replace( '/^\xEF\xBB\xBF/', '', $data ), true );
		if ( is_array( $file ) && is_array( $file['content'] ?? null ) && isset( $file['type'], $file['version'] ) ) {
			$title         = (string) ( $file['title'] ?? __( 'Imported page', 'wp-open-builder' ) );
			$report->where = $title;
			$nodes         = ( new Elementor( $report, self::elementor_globals( $report, $context, $undo, false ) ) )->convert( self::without_ids( $file['content'] ) );
			$settings      = self::page( '', is_array( $file['page_settings'] ?? null ) ? $file['page_settings'] : array(), $report );
			return array( self::shape( (string) $file['type'], 'page', $title, $nodes, $settings, $report ) + array( 'excerpt' => '' ) );
		}
		if ( is_array( $file ) && isset( $file['context'] ) && is_array( $file['data'] ?? null ) ) {
			$globals = self::divi_globals( $file, $context, $undo );
			$pages   = array();
			foreach ( $file['data'] as $entry ) {
				// A page comes as its content, and a library as a list of entries.
				$content       = is_array( $entry ) ? (string) ( $entry['post_content'] ?? '' ) : (string) $entry;
				$title         = is_array( $entry ) && ! empty( $entry['post_title'] ) ? (string) $entry['post_title'] : __( 'Imported page', 'wp-open-builder' );
				$report->where = $title;
				if ( str_contains( $content, '[et_pb_' ) || str_contains( $content, '<!-- wp:divi/' ) ) {
					$pages[] = array(
						'type'     => is_array( $entry ) && 'et_pb_layout' === ( $entry['post_type'] ?? '' ) ? 'wob_design' : 'page',
						'title'    => $title,
						'nodes'    => ( new Divi( $report, $globals ) )->convert( $content ),
						'settings' => array( 'layout' => 'full' ),
						'excerpt'  => '',
					);
				}
			}
			if ( $pages ) {
				return $pages;
			}
		}
		return new \WP_Error( 'not_supported', __( 'This file is not a page or a template exported from Elementor or Divi.', 'wp-open-builder' ), array( 'status' => 400 ) );
	}

	/**
	 * What kind of entry comes out: a page, a template or a popup.
	 *
	 * @param string  $kind     Type of template of Elementor.
	 * @param string  $type     Type of entry.
	 * @param string  $title    Title.
	 * @param array[] $nodes    Nodes.
	 * @param array   $settings Settings.
	 * @param Report  $report   Report.
	 */
	private static function shape( string $kind, string $type, string $title, array $nodes, array $settings, Report $report ): array {
		$template = array(
			'header'              => array( 'header', array( 'all' ) ),
			'footer'              => array( 'footer', array( 'all' ) ),
			'single'              => array( 'content', array( 'singular:post' ) ),
			'single-post'         => array( 'content', array( 'singular:post' ) ),
			'single-page'         => array( 'content', array( 'singular:page' ) ),
			'archive'             => array( 'content', array( 'archive' ) ),
			'search-results'      => array( 'content', array( 'search' ) ),
			'error-404'           => array( 'content', array( '404' ) ),
			'product'             => array( 'content', array( 'singular:product' ) ),
			'product-archive'     => array( 'content', array( 'archive:product' ) ),
		)[ $kind ] ?? null;
		if ( $template || 'popup' === $kind ) {
			$report->add( 'setup', __( 'Choose where it is shown. It is off until then', 'wp-open-builder' ) );
			$settings = $template ? array(
				'template' => array(
					'kind'    => $template[0],
					'include' => $template[1],
				),
			) : array( 'popup' => array( 'kind' => 'center', 'trigger' => 'click' ) );
			$type     = $template ? 'wob_template' : 'wob_popup';
		}
		return compact( 'type', 'title', 'nodes', 'settings' );
	}

	/**
	 * Settings of the page.
	 *
	 * @param string $template Template of the page.
	 * @param array  $given    Settings of Elementor.
	 * @param Report $report   Report.
	 */
	private static function page( string $template, array $given, Report $report ): array {
		$template = (string) ( $given['template'] ?? $template );
		$look     = ( new ElementorValues( $given, $report, array() ) )->look( array( '@background' => 'background' ) );
		return array_filter(
			array(
				'css'        => str_replace( 'selector', 'body', is_string( $given['custom_css'] ?? null ) ? $given['custom_css'] : '' ),
				'background' => $look->get( 'background-color' ),
				'layout'    => array(
					'elementor_canvas'        => 'canvas',
					'elementor_header_footer' => 'full',
				)[ $template ] ?? 'theme',
				'hideTitle' => 'yes' === ( $given['hide_title'] ?? '' ),
			)
		);
	}

	/**
	 * Ids of images only mean something on the site they come from.
	 *
	 * @param array $data Data.
	 */
	private static function without_ids( array $data ): array {
		foreach ( $data as $key => $value ) {
			if ( is_array( $value ) ) {
				if ( isset( $value['id'], $value['url'] ) && is_numeric( $value['id'] ) ) {
					unset( $value['id'] );
				}
				$data[ $key ] = self::without_ids( $value );
			}
		}
		return $data;
	}

	/**
	 * Copies to the library the images that are on another site.
	 *
	 * @param array  $value  Nodes, or any part of them.
	 * @param Report $report Report.
	 * @param array  $undo   Receives how to go back.
	 * @param array  $known  Images already copied, by address.
	 * @param int    $left   How many are left.
	 */
	private static function copy_images( array $value, Report $report, array &$undo, array &$known, int &$left ): array {
		$url = $value['url'] ?? null;
		if ( is_string( $url ) && ! isset( $value['newTab'] ) && preg_match( '#^https?://.+\.(jpe?g|png|webp|avif|gif)(\?.*)?$#i', $url ) && wp_parse_url( $url, PHP_URL_HOST ) !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
			if ( ! isset( $known[ $url ] ) ) {
				$known[ $url ] = array();
				$file          = --$left < 0 ? new \WP_Error( 'too_many' ) : Content::upload(
					array(
						'url' => $url,
						'alt' => (string) ( $value['alt'] ?? '' ),
					),
					new Context()
				);
				if ( is_wp_error( $file ) ) {
					$report->add( 'image', $url );
				} else {
					$known[ $url ] = array(
						'id'  => (int) $file['id'],
						'url' => (string) $file['url'],
					);
					$undo[]        = array(
						'kind' => 'created',
						'id'   => (int) $file['id'],
					);
				}
			}
			return $known[ $url ] + $value;
		}
		foreach ( $value as $key => $inside ) {
			if ( is_array( $inside ) && 'link' !== $key ) {
				$value[ $key ] = self::copy_images( $inside, $report, $undo, $known, $left );
			}
		}
		return $value;
	}

	/**
	 * Adds values to the design of the site. The ones that are already there stay as they are.
	 *
	 * @param string  $id      Collection.
	 * @param string  $label   Name.
	 * @param array[] $items   Values.
	 * @param Context $context Context.
	 * @param array   $undo    Receives how to go back.
	 */
	private static function add_variables( string $id, string $label, array $items, Context $context, array &$undo ): void {
		if ( ! $items || $context->dry_run ) {
			return;
		}
		$current = array_column( Variables::all(), null, 'id' )[ $id ] ?? null;
		$have    = array_column( $current['items'] ?? array(), null, 'id' );
		$new     = array_diff_key( array_column( $items, null, 'id' ), $have );
		if ( ! $new ) {
			return;
		}
		$post  = \WPOpenBuilder\Document\Store::by_ref( 'wob_variables', $id );
		$photo = $post ? Undo::post( $post ) : array();
		$saved = Variables::save( $id, $label, array_values( $have + $new ) );
		if ( ! is_wp_error( $saved ) ) {
			$undo[] = $photo ? Undo::sealed( $photo ) : array(
				'kind' => 'created',
				'id'   => \WPOpenBuilder\Document\Store::by_ref( 'wob_variables', $id ),
			);
		}
	}

	/**
	 * Global design of Elementor, on this site.
	 *
	 * @param Report  $report  Report.
	 * @param Context $context Context.
	 * @param array   $undo    Receives how to go back.
	 * @param bool    $local   Whether the page is of this site. The design of another site does not come in the file.
	 */
	private static function elementor_globals( Report $report, Context $context, array &$undo, bool $local = true ): array {
		$kit  = $local ? (int) get_option( 'elementor_active_kit' ) : 0;
		$kept = $kit ? get_post_meta( $kit, '_elementor_page_settings', true ) : array();
		$kept = is_array( $kept ) ? $kept : array();
		$out  = array(
			'colors'     => array(),
			'typography' => array(),
			'classes'    => array(),
			'variables'  => array(),
		);
		$new  = array();
		// A site that never touched its colors has not saved them.
		$first = $kit && empty( $kept['system_colors'] ) ? array( array( '_id' => 'primary', 'title' => 'Primary', 'color' => '#6EC1E4' ), array( '_id' => 'secondary', 'title' => 'Secondary', 'color' => '#54595F' ), array( '_id' => 'text', 'title' => 'Text', 'color' => '#7A7A7A' ), array( '_id' => 'accent', 'title' => 'Accent', 'color' => '#61CE70' ) ) : array();
		foreach ( array_merge( $first, (array) ( $kept['system_colors'] ?? array() ), (array) ( $kept['custom_colors'] ?? array() ) ) as $color ) {
			$id = sanitize_key( (string) ( $color['_id'] ?? '' ) );
			if ( '' !== $id && ! empty( $color['color'] ) ) {
				$out['colors'][ $color['_id'] ] = "var(--wob-el-$id)";
				$new[]                          = array(
					'id'    => 'el-' . $id,
					'label' => (string) ( $color['title'] ?? $id ),
					'value' => (string) $color['color'],
				);
			}
		}
		foreach ( array_merge( (array) ( $kept['system_typography'] ?? array() ), (array) ( $kept['custom_typography'] ?? array() ) ) as $text ) {
			if ( isset( $text['_id'] ) ) {
				$out['typography'][ $text['_id'] ] = $text + array( 'typography_typography' => 'custom' );
			}
		}
		$width = ElementorValues::css( $kept['container_width'] ?? '' );
		if ( '' !== $width ) {
			$out['width'] = $width;
		}
		$gap = $kept['space_between_widgets'] ?? array();
		$gap = is_array( $gap ) ? (string) ( $gap['column'] ?? $gap['size'] ?? '' ) : '';
		if ( '' !== $gap ) {
			$out['gap'] = $gap . ( $kept['space_between_widgets']['unit'] ?? 'px' );
		}

		// Design of the new editor.
		$saved = $kit ? get_post_meta( $kit, '_elementor_global_variables', true ) : '';
		$saved = is_string( $saved ) ? json_decode( $saved, true ) : $saved;
		foreach ( (array) ( $saved['data'] ?? array() ) as $id => $variable ) {
			if ( ! is_array( $variable ) || ! empty( $variable['deleted'] ) ) {
				continue;
			}
			$plain = $variable['value'] ?? '';
			$plain = is_array( $plain ) ? ElementorValues::css( $plain['value'] ?? $plain ) : (string) $plain;
			$name  = 'el-' . sanitize_key( (string) $id );
			$font  = str_contains( (string) ( $variable['type'] ?? '' ), 'font' );
			$new[] = array(
				'id'    => $name,
				'label' => (string) ( $variable['label'] ?? $id ),
				'value' => $font ? '"' . str_replace( '"', '', $plain ) . '", sans-serif' : $plain,
			);
			if ( $font ) {
				$report->font( $plain );
			}
			$out['variables'][ $id ] = "var(--wob-$name)";
		}
		self::add_variables( 'elementor', 'Elementor', $new, $context, $undo );

		$classes = $kit ? get_post_meta( $kit, '_elementor_global_classes', true ) : array();
		$classes = is_string( $classes ) ? json_decode( $classes, true ) : $classes;
		foreach ( (array) ( $classes['items'] ?? array() ) as $id => $class ) {
			$name = 'el-' . sanitize_key( (string) ( $class['label'] ?? $id ) );
			$look = new Look();
			$css  = ( new ElementorAtomic( $report, $out, new Elementor( $report, $out ) ) )->style( (array) $class, $look );
			if ( ! $context->dry_run && ! \WPOpenBuilder\Document\Store::by_ref( 'wob_class', $name ) ) {
				Classes::save( $name, (string) ( $class['label'] ?? $id ), array( 'styles' => $look->all(), 'css' => $css ) );
				$undo[] = array(
					'kind' => 'created',
					'id'   => \WPOpenBuilder\Document\Store::by_ref( 'wob_class', $name ),
				);
			}
			$out['classes'][ $id ] = $name;
		}
		return $out;
	}

	/**
	 * Global design of Divi, on this site or in a file.
	 *
	 * @param array   $file    Exported file, or empty for the one of this site.
	 * @param Context $context Context.
	 * @param array   $undo    Receives how to go back.
	 */
	private static function divi_globals( array $file, Context $context, array &$undo ): array {
		$options = array();
		if ( ! $file ) {
			foreach ( array( 'et_divi', 'et_extra' ) as $theme ) {
				$options = $options ? $options : (array) get_option( $theme, array() );
			}
		}
		$data   = maybe_unserialize( $options['et_global_data'] ?? '' );
		$colors = (array) ( is_array( $data ) && ! empty( $data['global_colors'] ) ? $data['global_colors'] : maybe_unserialize( $options['et_global_colors'] ?? '' ) );
		if ( $file ) {
			$colors = (array) ( $file['global_colors'] ?? array() );
			// Files have them as pairs of name and value.
			$colors = array_is_list( $colors ) ? array_column( $colors, 1, 0 ) : $colors;
		}
		$fixed   = array(
			'gcid-primary-color'   => array( 'Primary', 'accent_color', '#2ea3f2' ),
			'gcid-secondary-color' => array( 'Secondary', 'secondary_accent_color', '#2ea3f2' ),
			'gcid-heading-color'   => array( 'Headings', 'header_color', '#666666' ),
			'gcid-body-color'      => array( 'Text', 'font_color', '#666666' ),
		);
		$values  = array();
		foreach ( $fixed as $id => [ $label, $option, $fallback ] ) {
			$values[ $id ] = array( $label, (string) ( ( $options[ $option ] ?? '' ) ?: ( $colors[ $id ]['color'] ?? $fallback ) ) );
		}
		foreach ( $colors as $id => $color ) {
			$values[ $id ] ??= array( (string) ( is_array( $color ) && ! empty( $color['label'] ) ? $color['label'] : $id ), (string) ( is_array( $color ) ? $color['color'] ?? '' : $color ) );
		}
		$variables = (array) ( $file ? $file['global_variables'] ?? array() : maybe_unserialize( $options['et_divi_global_variables'] ?? get_option( 'et_divi_global_variables', '' ) ) );
		foreach ( $variables as $kind => $group ) {
			foreach ( (array) $group as $id => $variable ) {
				$id = is_array( $variable ) && isset( $variable['id'] ) ? (string) $variable['id'] : (string) $id;
				if ( is_array( $variable ) && isset( $variable['value'] ) && is_scalar( $variable['value'] ) && in_array( $variable['type'] ?? $kind, array( 'numbers', 'colors', 'fonts' ), true ) ) {
					$values[ $id ] = array( (string) ( $variable['label'] ?? $id ), (string) $variable['value'] );
				}
			}
		}

		$out = array(
			'colors'  => array(),
			'presets' => array(),
			'groups'  => array(),
		);
		$new = array();
		foreach ( $values as $id => [ $label, $value ] ) {
			// One color can point to another.
			$value = (string) preg_replace_callback( '/(?:var\(--)?(gcid-[\w-]+)\)?/', static fn( array $found ): string => 'var(--wob-divi-' . sanitize_key( (string) preg_replace( '/^gcid-/', '', $found[1] ) ) . ')', $value );
			$name  = 'divi-' . sanitize_key( (string) preg_replace( '/^g[cv]id-/', '', (string) $id ) );
			if ( '' === $value || str_contains( $value, '$variable' ) ) {
				continue;
			}
			$out['colors'][ $id ] = "var(--wob-$name)";
			$new[]                = array(
				'id'    => $name,
				'label' => $label,
				'value' => $value,
			);
		}
		self::add_variables( 'divi', 'Divi', $new, $context, $undo );
		$width = (int) ( $options['content_width'] ?? 0 );
		if ( $width ) {
			$out['width'] = $width . 'px';
		}

		// Only the data of this site can come packed by PHP. In a file, that would let a stranger create any object.
		$presets = $file ? $file['presets'] ?? array() : maybe_unserialize( $options['builder_global_presets_d5'] ?? $options['builder_global_presets_ng'] ?? array() );
		$presets = is_scalar( $presets ) ? array() : json_decode( (string) wp_json_encode( $presets ), true );
		foreach ( (array) ( $presets['module'] ?? $presets ) as $module => $set ) {
			if ( ! is_array( $set ) || 'group' === $module ) {
				continue;
			}
			$out['presets'][ $module ]['default'] = (string) ( $set['default'] ?? '' );
			foreach ( (array) ( $set['items'] ?? $set['presets'] ?? array() ) as $id => $preset ) {
				$out['presets'][ $module ]['items'][ $id ] = (array) ( $preset['attrs'] ?? $preset['settings'] ?? array() );
			}
		}
		foreach ( (array) ( $presets['group'] ?? array() ) as $set ) {
			foreach ( (array) ( $set['items'] ?? array() ) as $id => $preset ) {
				$out['groups'][ $id ] = (array) ( $preset['attrs'] ?? array() );
			}
		}
		return $out;
	}
}
