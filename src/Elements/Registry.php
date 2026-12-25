<?php
/**
 * The elements that exist on this site.
 *
 * @package WPOpenBuilder
 */

namespace WPOpenBuilder\Elements;

/**
 * Reads one folder per element: block.json, render.php and, if needed, style.css and view.js.
 */
final class Registry {

	/** Version of the "wob" section of block.json. */
	public const CONTRACT = 1;

	/**
	 * Definitions by block name. Null until the first use.
	 *
	 * @var array<string, array>|null
	 */
	private static ?array $elements = null;

	/**
	 * Registers every element as a WordPress block.
	 */
	public static function boot(): void {
		add_action(
			'init',
			static function (): void {
				foreach ( self::all() as $name => $definition ) {
					if ( \WP_Block_Type_Registry::get_instance()->is_registered( $name ) ) {
						continue;
					}
					register_block_type_from_metadata(
						$definition['dir'],
						array(
							'render_callback'   => static fn( array $attributes, string $content, \WP_Block $block ): string => Renderer::block( $block ),
							'skip_inner_blocks' => true,
						)
					);
				}
			}
		);
	}

	/**
	 * Adds the element of a folder. Meant for the "wob_register_elements" action.
	 *
	 * @param string $dir Folder with a block.json.
	 * @return bool Whether it was accepted.
	 */
	public static function add( string $dir ): bool {
		$definition = wp_json_file_decode( $dir . '/block.json', array( 'associative' => true ) );
		if ( ! is_array( $definition ) || empty( $definition['name'] ) || empty( $definition['wob'] ) || ( $definition['wob']['version'] ?? 0 ) > self::CONTRACT ) {
			_doing_it_wrong( __METHOD__, esc_html( "The element in $dir needs a block.json with a compatible \"wob\" section." ), '1.0.0' );
			return false;
		}
		$definition['dir']                     = $dir;
		$definition['attributes']            ??= array();
		self::$elements[ $definition['name'] ] = $definition;
		return true;
	}

	/**
	 * Every definition.
	 *
	 * @return array<string, array>
	 */
	public static function all(): array {
		if ( null === self::$elements ) {
			self::$elements = array();
			foreach ( (array) glob( dirname( \WPOpenBuilder\FILE ) . '/elements/*/block.json' ) as $file ) {
				self::add( dirname( (string) $file ) );
			}
			/**
			 * Lets other plugins add elements with WPOpenBuilder\Elements\Registry::add( $dir ).
			 */
			do_action( 'wob_register_elements' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
		}
		return self::$elements;
	}

	/**
	 * Whether an element exists.
	 *
	 * @param string $name Block name.
	 */
	public static function has( string $name ): bool {
		return isset( self::all()[ $name ] );
	}

	/**
	 * Regular expression that finds our elements, and the ones that other plugins added, written as blocks.
	 */
	public static function pattern(): string {
		$others = array_filter( array_keys( self::all() ), static fn( string $name ): bool => ! str_starts_with( $name, 'wob/' ) );
		return 'wp:(?:wob/' . implode( '', array_map( static fn( string $name ): string => '|' . preg_quote( $name, '#' ) . '(?![a-z0-9_-])', $others ) ) . ')';
	}

	/**
	 * One definition.
	 *
	 * @param string $name Block name.
	 */
	public static function get( string $name ): ?array {
		return self::all()[ $name ] ?? null;
	}

	/**
	 * Controls of an element, indexed by the attribute they edit.
	 *
	 * @param string $name Block name.
	 * @return array<string, array>
	 */
	public static function controls( string $name ): array {
		return array_column( self::get( $name )['wob']['controls'] ?? array(), null, 'name' );
	}

	/**
	 * Base styles of an element. They have no weight, so the theme and the user always win.
	 *
	 * @param string $name Block name.
	 */
	public static function base_css( string $name ): string {
		$file = ( self::get( $name )['dir'] ?? '' ) . '/style.css';
		if ( ! is_readable( $file ) ) {
			return '';
		}
		$css = (string) file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$points = \WPOpenBuilder\Settings::get( 'breakpoints' );
		$css    = strtr(
			$css,
			array(
				'$tablet' => (int) $points['tablet'] . 'px',
				'$mobile' => (int) $points['mobile'] . 'px',
			)
		);
		return trim( (string) preg_replace( array( '#/\*.*?\*/#s', '/\s+/', '/\s*([{};,>])\s*/', '/;}/', '/:\s+/' ), array( '', ' ', '$1', '}', ':' ), $css ) );
	}

	/**
	 * What the editor needs to draw the panels, with texts already translated.
	 *
	 * @return array
	 */
	public static function for_editor(): array {
		$out = array();
		foreach ( self::all() as $name => $definition ) {
			$wob      = self::translated( $definition['wob'], $definition );
			$defaults = array();
			foreach ( $definition['attributes'] as $attribute => $schema ) {
				if ( array_key_exists( 'default', $schema ) ) {
					$defaults[ $attribute ] = $schema['default'];
				}
			}
			$controls = array();
			foreach ( $wob['controls'] ?? array() as $control ) {
				if ( isset( $control['options'] ) ) {
					// As pairs: JavaScript would sort the numeric ones.
					$control['options'] = array_map( null, array_map( 'strval', array_keys( $control['options'] ) ), array_values( $control['options'] ) );
				}
				foreach ( $control['fields'] ?? array() as $i => $field ) {
					if ( isset( $field['options'] ) ) {
						$control['fields'][ $i ]['options'] = array_map( null, array_map( 'strval', array_keys( $field['options'] ) ), array_values( $field['options'] ) );
					}
				}
				$controls[] = $control;
			}
			$out[] = array(
				'name'        => $name,
				'title'       => self::label( $definition['title'] ?? $name, $definition ),
				'description' => self::label( $definition['description'] ?? '', $definition ),
				'icon'        => $wob['icon'] ?? 'square',
				'group'       => $wob['group'] ?? 'other',
				'container'   => ! empty( $wob['container'] ),
				'accepts'     => $wob['accepts'] ?? null,
				'parent'      => $wob['parent'] ?? null,
				'hidden'      => ! empty( $wob['hidden'] ),
				'controls'    => $controls,
				'design'      => $wob['design'] ?? array(),
				'defaults'    => (object) $defaults,
				'parts'       => (object) ( $wob['parts'] ?? array() ),
				'template'    => (object) ( $wob['template'] ?? array() ),
				'children'    => $wob['children'] ?? array(),
				'variants'    => array_values( array_filter( $wob['variants'] ?? array(), static fn( array $variant ): bool => empty( $variant['requires'] ) || class_exists( $variant['requires'] ) ) ),
				'baseCss'     => self::base_css( $name ),
				'available'   => self::is_available( $definition ),
			);
		}
		return $out;
	}

	/** Keys of block.json with texts that people read. */
	private const TEXTS = array( 'title', 'label', 'text', 'button', 'success', 'empty', 'all', 'name' );

	/**
	 * Translates every text of the "wob" section, also those of the ready-made designs.
	 *
	 * @param array $section    Part of the definition.
	 * @param array $definition Definition.
	 * @param bool  $sample     Whether this part has the attributes of a ready-made element.
	 */
	private static function translated( array $section, array $definition, bool $sample = false ): array {
		foreach ( $section as $key => $value ) {
			if ( is_array( $value ) ) {
				if ( 'options' === $key && ! $sample ) {
					$section[ $key ] = array_map( static fn( $label ): string => self::label( (string) $label, $definition ), $value );
				} else {
					$section[ $key ] = self::translated( $value, $definition, $sample || in_array( $key, array( 'template', 'attrs' ), true ) );
				}
			} elseif ( is_string( $value ) && in_array( $key, self::TEXTS, true ) && ( $sample || in_array( $key, array( 'title', 'label' ), true ) ) ) {
				$section[ $key ] = self::label( $value, $definition );
			}
		}
		return $section;
	}

	/**
	 * Whether the plugin that an element needs is active.
	 *
	 * @param array $definition Definition.
	 */
	public static function is_available( array $definition ): bool {
		$needs = $definition['wob']['requires'] ?? '';
		return '' === $needs || class_exists( $needs );
	}

	/**
	 * Translates a text of block.json.
	 *
	 * @param string $text       Text.
	 * @param array  $definition Definition, which has the text domain.
	 */
	private static function label( string $text, array $definition ): string {
		return '' === $text ? '' : translate( $text, $definition['textdomain'] ?? 'default' ); // phpcs:ignore WordPress.WP.I18n
	}
}
