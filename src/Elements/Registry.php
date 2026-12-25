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
			$wob      = $definition['wob'];
			$controls = array();
			foreach ( $wob['controls'] ?? array() as $control ) {
				$control['label'] = self::label( $control['label'] ?? $control['name'], $definition );
				foreach ( $control['options'] ?? array() as $value => $label ) {
					$control['options'][ $value ] = self::label( $label, $definition );
				}
				if ( isset( $control['options'] ) ) {
					$control['options'] = (object) $control['options'];
				}
				foreach ( $control['fields'] ?? array() as $i => $field ) {
					$control['fields'][ $i ]['label'] = self::label( $field['label'] ?? $field['name'], $definition );
				}
				$controls[] = $control;
			}
			$defaults = array();
			foreach ( $definition['attributes'] as $attribute => $schema ) {
				if ( array_key_exists( 'default', $schema ) ) {
					$defaults[ $attribute ] = $schema['default'];
				}
			}
			$out[] = array(
				'name'        => $name,
				'title'       => self::label( $definition['title'] ?? $name, $definition ),
				'description' => self::label( $definition['description'] ?? '', $definition ),
				'icon'        => $wob['icon'] ?? 'square',
				'group'       => $wob['group'] ?? 'other',
				'container'   => $wob['container'] ?? false,
				'accepts'     => $wob['accepts'] ?? null,
				'parent'      => $wob['parent'] ?? null,
				'controls'    => $controls,
				'defaults'    => (object) $defaults,
				'parts'       => (object) ( $wob['parts'] ?? array() ),
				'template'    => $wob['template'] ?? array(),
				'baseCss'     => self::base_css( $name ),
				'available'   => self::is_available( $definition ),
			);
		}
		return $out;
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
