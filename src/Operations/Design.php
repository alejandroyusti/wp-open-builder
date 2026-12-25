<?php
/**
 * Operations over the global design.
 *
 * @package WPOpenBuilder
 */

namespace WPOpenBuilder\Operations;

use WPOpenBuilder\Access;
use WPOpenBuilder\Design\Classes;
use WPOpenBuilder\Design\Fonts;
use WPOpenBuilder\Design\Records;
use WPOpenBuilder\Design\Variables;
use WPOpenBuilder\Document\Store;
use WPOpenBuilder\Document\Usage;
use WPOpenBuilder\Settings;

/**
 * Colors, fonts, sizes and shared classes.
 */
final class Design {

	/**
	 * Adds the operations. They change every page, so they need the "publish" level.
	 */
	public static function register(): void {
		$can  = static fn(): bool => Access::can_design();
		$text = array( 'type' => 'string' );

		Runner::add(
			'design-get',
			array(
				'label'       => __( 'Read the global design', 'wp-open-builder' ),
				'description' => 'Colors, fonts, sizes and shared classes of the site. In CSS, use a value as var(--wob-ID), for example var(--wob-color-primary). Use these before inventing new ones.',
				'level'       => 'read',
				'tool'        => true,
				'can'         => static fn(): bool => current_user_can( 'edit_posts' ),
				'run'         => static fn(): array => self::get(),
			)
		);
		Runner::add(
			'design-variables-save',
			array(
				'label'       => __( 'Change colors, fonts or sizes', 'wp-open-builder' ),
				'description' => 'Changes values of a collection for the whole site: colors, fonts or sizes. Send only the values that change; new ids are added.',
				'level'       => 'publish',
				'tool'        => true,
				'input'       => array(
					'collection' => $text,
					'rev'        => $text,
					'label'      => $text,
					'items'      => array(
						'type'  => 'array',
						'items' => array(
							'type'       => 'object',
							'properties' => array(
								'id'     => $text,
								'label'  => $text,
								'value'  => $text,
								'family' => $text,
								'files'  => array( 'type' => 'array' ),
							),
							'required'   => array( 'id' ),
						),
					),
					'remove'     => array(
						'type'  => 'array',
						'items' => $text,
					),
				),
				'required'    => array( 'collection' ),
				'can'         => $can,
				'run'         => array( self::class, 'save_variables' ),
				/* translators: %s: names. */
				'summary'     => static fn( array $input ): string => sprintf( __( 'Change the global design: %s', 'wp-open-builder' ), implode( ', ', array_column( $input['items'] ?? array(), 'id' ) ) ),
			)
		);
		Runner::add(
			'design-class-save',
			array(
				'label'       => __( 'Save a shared class', 'wp-open-builder' ),
				'description' => 'Creates or changes a class that several elements share. "styles" is {"base":{"default":{"color":"red"},"hover":{...}},"tablet":{...},"mobile":{...}}. It changes every page that uses it.',
				'level'       => 'publish',
				'tool'        => true,
				'input'       => array(
					'id'     => $text,
					'label'  => $text,
					'rev'    => $text,
					'styles' => array( 'type' => 'object' ),
					'parts'  => array( 'type' => 'object' ),
					'css'    => $text,
				),
				'required'    => array( 'label' ),
				'can'         => $can,
				'run'         => array( self::class, 'save_class' ),
				/* translators: %s: name of the class. */
				'summary'     => static fn( array $input ): string => sprintf( __( 'Save the class "%s"', 'wp-open-builder' ), $input['label'] ),
			)
		);
		Runner::add(
			'design-class-delete',
			array(
				'label'       => __( 'Delete a shared class', 'wp-open-builder' ),
				'description' => 'Sends a class to the trash. The elements that used it lose its styles.',
				'level'       => 'publish',
				'sensitive'   => true,
				'input'       => array( 'id' => $text ),
				'required'    => array( 'id' ),
				'can'         => $can,
				'run'         => static function ( array $input, Context $context ): array|\WP_Error {
					$post_id = Store::by_ref( 'wob_class', $input['id'] );
					if ( ! $post_id ) {
						return new \WP_Error( 'not_found', __( 'That class does not exist.', 'wp-open-builder' ), array( 'status' => 404 ) );
					}
					$pages = Usage::documents( 'class', $input['id'] );
					if ( ! $context->dry_run ) {
						Classes::trash( $input['id'] );
						$context->undo = array(
							'kind'   => 'trashed',
							'id'     => $post_id,
							'status' => 'publish',
						);
					}
					return array( 'pages' => $pages );
				},
				/* translators: %s: name of the class. */
				'summary'     => static fn( array $input ): string => sprintf( __( 'Delete the class "%s"', 'wp-open-builder' ), $input['id'] ),
			)
		);
		Runner::add(
			'design-usage',
			array(
				'label'       => __( 'Where a class or component is used', 'wp-open-builder' ),
				'description' => 'Pages that use a class, component, variable or element.',
				'level'       => 'read',
				'input'       => array(
					'kind' => array(
						'type' => 'string',
						'enum' => array( 'class', 'component', 'variable', 'element' ),
					),
					'id'   => $text,
				),
				'required'    => array( 'kind', 'id' ),
				'can'         => static fn(): bool => current_user_can( 'edit_posts' ),
				'run'         => static fn( array $input ): array => array(
					'documents' => array_map(
						static fn( int $id ): array => array(
							'id'    => $id,
							'title' => get_the_title( $id ),
						),
						Usage::documents( $input['kind'], $input['id'] )
					),
				),
			)
		);
		Runner::add(
			'design-fonts',
			array(
				'label'       => __( 'Search fonts', 'wp-open-builder' ),
				'description' => 'Finds free fonts of the WordPress collection, by name. Install one with design-font-install.',
				'level'       => 'read',
				'input'       => array( 'search' => $text ),
				'can'         => static fn(): bool => current_user_can( 'edit_posts' ),
				'run'         => static fn( array $input ): array => array( 'fonts' => Fonts::search( $input['search'] ?? '' ) ),
			)
		);
		Runner::add(
			'design-font-install',
			array(
				'label'       => __( 'Install a font', 'wp-open-builder' ),
				'description' => 'Downloads a font to this site, so visitors never connect to another company, and assigns it to a font variable: font-heading or font-body.',
				'level'       => 'publish',
				'input'       => array(
					'slug'     => $text,
					'variable' => $text,
				),
				'required'    => array( 'slug', 'variable' ),
				'can'         => static fn(): bool => Access::can_design() && current_user_can( 'upload_files' ),
				'run'         => static function ( array $input, Context $context ): array|\WP_Error {
					if ( $context->dry_run ) {
						return array();
					}
					$font = Fonts::install( $input['slug'] );
					return is_wp_error( $font ) ? $font : self::save_variables(
						array(
							'collection' => 'fonts',
							'items'      => array( array( 'id' => $input['variable'] ) + $font ),
						),
						$context
					);
				},
				/* translators: %s: name of the font. */
				'summary'     => static fn( array $input ): string => sprintf( __( 'Install the font "%s"', 'wp-open-builder' ), $input['slug'] ),
			)
		);
		Runner::add(
			'design-from-theme',
			array(
				'label'       => __( 'Take colors and fonts from the theme', 'wp-open-builder' ),
				'description' => 'Copies the colors and fonts of the active theme to the global design.',
				'level'       => 'publish',
				'can'         => $can,
				'run'         => array( self::class, 'from_theme' ),
			)
		);
	}

	/**
	 * Everything together.
	 */
	public static function get(): array {
		return array(
			'variables'   => Variables::all(),
			'classes'     => Classes::all(),
			'breakpoints' => Settings::get( 'breakpoints' ),
		);
	}

	/**
	 * Mixes the values sent with the current ones and saves.
	 *
	 * @param array   $input   Input.
	 * @param Context $context Context.
	 */
	public static function save_variables( array $input, Context $context ): array|\WP_Error {
		$id      = sanitize_key( $input['collection'] );
		$current = array_column( Variables::all(), null, 'id' )[ $id ] ?? array(
			'label' => $input['label'] ?? $id,
			'items' => array(),
			'rev'   => '',
		);
		$items   = array_column( $current['items'] ?? array(), null, 'id' );
		foreach ( $input['items'] ?? array() as $item ) {
			$key           = sanitize_key( $item['id'] );
			$items[ $key ] = array( 'id' => $key ) + $item + ( $items[ $key ] ?? array() );
			if ( isset( $item['value'] ) && ! isset( $item['files'] ) ) {
				// The files belong to the previous font.
				unset( $items[ $key ]['files'], $items[ $key ]['family'] );
			}
		}
		$items = array_diff_key( $items, array_flip( $input['remove'] ?? array() ) );
		if ( $context->dry_run ) {
			return array( 'items' => array_values( $items ) );
		}
		$post_id = Store::by_ref( 'wob_variables', $id );
		$undo    = $post_id ? Undo::post( $post_id ) : array();
		$saved   = Variables::save( $id, $input['label'] ?? $current['label'], array_values( $items ), $input['rev'] ?? null, $context->issues );
		if ( is_wp_error( $saved ) ) {
			return $saved;
		}
		$context->undo = $undo ? Undo::sealed( $undo ) : array(
			'kind' => 'created',
			'id'   => Store::by_ref( 'wob_variables', $id ),
		);
		return array( 'collection' => $saved );
	}

	/**
	 * Saves a class.
	 *
	 * @param array   $input   Input.
	 * @param Context $context Context.
	 */
	public static function save_class( array $input, Context $context ): array|\WP_Error {
		$id      = sanitize_key( $input['id'] ?? '' );
		$id      = '' === $id ? wp_unique_id( sanitize_title( $input['label'] ) . '-' ) : $id;
		$current = Records::get( 'wob_class', $id );
		if ( $context->dry_run ) {
			$issues = array();
			\WPOpenBuilder\Styles\Css::styles( $input['styles'] ?? array(), $issues );
			$context->issues = array_merge( $context->issues, $issues );
			return array( 'pages' => Usage::documents( 'class', $id ) );
		}
		$undo  = $current ? Undo::post( Store::by_ref( 'wob_class', $id ) ) : array();
		$saved = Classes::save( $id, $input['label'], $input + ( $current ?? array() ), $input['rev'] ?? null, $context->issues );
		if ( is_wp_error( $saved ) ) {
			return $saved;
		}
		$context->undo = $undo ? Undo::sealed( $undo ) : array(
			'kind' => 'created',
			'id'   => Store::by_ref( 'wob_class', $saved['id'] ),
		);
		return array(
			'class' => $saved,
			'pages' => Usage::documents( 'class', $saved['id'] ),
		);
	}

	/**
	 * Copies the palette and the fonts of the theme.
	 *
	 * @param array   $input   Input.
	 * @param Context $context Context.
	 */
	public static function from_theme( array $input, Context $context ): array|\WP_Error {
		$theme  = wp_get_global_settings();
		$styles = wp_get_global_styles( array(), array( 'transforms' => array( 'resolve-variables' ) ) );
		$colors = array();
		foreach ( $theme['color']['palette']['theme'] ?? array() as $color ) {
			$colors[] = array(
				'id'    => 'theme-' . sanitize_key( $color['slug'] ),
				'label' => $color['name'],
				'value' => $color['color'],
			);
		}
		$main = array(
			'color-text'       => $styles['color']['text'] ?? '',
			'color-background' => $styles['color']['background'] ?? '',
			'color-primary'    => $styles['elements']['button']['color']['background'] ?? '',
			'color-on-primary' => $styles['elements']['button']['color']['text'] ?? '',
		);
		foreach ( array_filter( $main, static fn( $value ): bool => is_string( $value ) && '' !== $value && ! str_contains( $value, 'var:' ) ) as $id => $value ) {
			$colors[] = compact( 'id', 'value' );
		}
		$fonts = array();
		foreach ( array(
			'font-heading' => $styles['elements']['heading']['typography']['fontFamily'] ?? $styles['typography']['fontFamily'] ?? '',
			'font-body'    => $styles['typography']['fontFamily'] ?? '',
		) as $id => $value ) {
			if ( is_string( $value ) && '' !== $value ) {
				$fonts[] = compact( 'id', 'value' );
			}
		}
		$undo = array();
		foreach ( array_filter( compact( 'colors', 'fonts' ) ) as $collection => $items ) {
			$saved = self::save_variables( compact( 'collection', 'items' ), $context );
			if ( is_wp_error( $saved ) ) {
				return $saved;
			}
			$undo[] = $context->undo;
		}
		$context->undo = $undo ? array(
			'kind'  => 'many',
			'items' => array_filter( $undo ),
		) : array();
		return array(
			'colors' => count( $colors ),
			'fonts'  => count( $fonts ),
		);
	}
}
