<?php
/**
 * Colors, fonts and sizes of the site.
 *
 * @package WPOpenBuilder
 */

namespace WPOpenBuilder\Design;

use WPOpenBuilder\Styles\Css;
use WPOpenBuilder\Styles\Sheet;

/**
 * One record per collection. Each value is published as a CSS variable named --wob-<id>.
 */
final class Variables {

	private const TYPE = 'wob_variables';

	/**
	 * What a new site starts with. Fonts follow the theme until someone chooses.
	 */
	public static function defaults(): array {
		$item = static fn( string $id, string $label, string $value ): array => compact( 'id', 'label', 'value' );
		return array(
			array(
				'id'    => 'colors',
				'label' => __( 'Colors', 'wp-open-builder' ),
				'items' => array(
					$item( 'color-primary', __( 'Brand', 'wp-open-builder' ), '#2f4bd8' ),
					$item( 'color-on-primary', __( 'Text on brand', 'wp-open-builder' ), '#ffffff' ),
					$item( 'color-accent', __( 'Accent', 'wp-open-builder' ), '#0f8a6b' ),
					$item( 'color-text', __( 'Text', 'wp-open-builder' ), '#1d2433' ),
					$item( 'color-muted', __( 'Secondary text', 'wp-open-builder' ), '#596275' ),
					$item( 'color-background', __( 'Background', 'wp-open-builder' ), '#ffffff' ),
					$item( 'color-surface', __( 'Soft background', 'wp-open-builder' ), '#f4f6fa' ),
					$item( 'color-border', __( 'Lines', 'wp-open-builder' ), '#dde2ec' ),
				),
			),
			array(
				'id'    => 'fonts',
				'label' => __( 'Fonts', 'wp-open-builder' ),
				'items' => array(
					$item( 'font-heading', __( 'Headings', 'wp-open-builder' ), 'inherit' ),
					$item( 'font-body', __( 'Text', 'wp-open-builder' ), 'inherit' ),
				),
			),
			array(
				'id'    => 'sizes',
				'label' => __( 'Sizes', 'wp-open-builder' ),
				'items' => array(
					$item( 'text-s', __( 'Small text', 'wp-open-builder' ), '0.875rem' ),
					$item( 'text-m', __( 'Normal text', 'wp-open-builder' ), '1.0625rem' ),
					$item( 'text-l', __( 'Large text', 'wp-open-builder' ), 'clamp(1.2rem, 1.1rem + 0.5vw, 1.4rem)' ),
					$item( 'text-xl', __( 'Section title', 'wp-open-builder' ), 'clamp(1.6rem, 1.3rem + 1.4vw, 2.4rem)' ),
					$item( 'text-2xl', __( 'Main title', 'wp-open-builder' ), 'clamp(2.1rem, 1.5rem + 2.8vw, 3.75rem)' ),
					$item( 'space-s', __( 'Small space', 'wp-open-builder' ), '0.75rem' ),
					$item( 'space-m', __( 'Medium space', 'wp-open-builder' ), '1.5rem' ),
					$item( 'space-l', __( 'Large space', 'wp-open-builder' ), 'clamp(2rem, 1.5rem + 2vw, 3rem)' ),
					$item( 'space-xl', __( 'Space between sections', 'wp-open-builder' ), 'clamp(3.5rem, 2.5rem + 5vw, 7rem)' ),
					$item( 'radius', __( 'Rounded corners', 'wp-open-builder' ), '10px' ),
					$item( 'content-width', __( 'Content width', 'wp-open-builder' ), '1200px' ),
				),
			),
		);
	}

	/**
	 * The collections, with the values of the site over the initial ones.
	 *
	 * @return array[]
	 */
	public static function all(): array {
		$saved = array_column( Records::all( self::TYPE ), null, 'id' );
		$out   = array();
		foreach ( self::defaults() as $collection ) {
			$now = $saved[ $collection['id'] ] ?? $collection + array( 'rev' => '' );
			// The names that come with the plugin were saved in the language of whoever changed a value first.
			$now['label'] = translate( $now['label'], 'wp-open-builder' ); // phpcs:ignore WordPress.WP.I18n
			foreach ( $now['items'] as &$item ) {
				$item['label'] = translate( $item['label'], 'wp-open-builder' ); // phpcs:ignore WordPress.WP.I18n
			}
			unset( $item );
			$out[] = $now;
			unset( $saved[ $collection['id'] ] );
		}
		return array_merge( $out, array_values( $saved ) );
	}

	/**
	 * Saves one collection.
	 *
	 * @param string      $id    Collection.
	 * @param string      $label Name for people.
	 * @param array       $items Values.
	 * @param string|null $rev   Token.
	 * @param array       $issues Receives what was dropped.
	 * @return array|\WP_Error
	 */
	public static function save( string $id, string $label, array $items, ?string $rev = null, array &$issues = array() ): array|\WP_Error {
		$clean = array();
		foreach ( $items as $item ) {
			$key   = sanitize_key( (string) ( $item['id'] ?? '' ) );
			$value = Css::value( $item['value'] ?? '' );
			if ( '' === $key || null === $value ) {
				$issues[] = array(
					'code'   => 'invalid_variable',
					'detail' => (string) ( $item['label'] ?? $key ),
				);
				continue;
			}
			$files = array();
			foreach ( is_array( $item['files'] ?? null ) ? $item['files'] : array() as $file ) {
				$url = esc_url_raw( (string) ( $file['url'] ?? '' ) );
				if ( '' !== $url ) {
					$files[] = array(
						'url'    => $url,
						'weight' => preg_match( '/^\d{1,4}( \d{1,4})?$/', (string) ( $file['weight'] ?? '' ) ) ? (string) $file['weight'] : '400',
						'style'  => 'italic' === ( $file['style'] ?? '' ) ? 'italic' : 'normal',
					);
				}
			}
			$label_of = sanitize_text_field( (string) ( $item['label'] ?? '' ) );
			$clean[] = array(
				'id'    => $key,
				'label' => '' === $label_of ? $key : $label_of,
				'value' => $value,
			) + array_filter(
				array(
					'family' => sanitize_text_field( str_replace( array( '"', "'", ';' ), '', (string) ( $item['family'] ?? '' ) ) ),
					'files'  => $files,
				)
			);
		}
		$saved = Records::save( self::TYPE, $id, $label, array( 'items' => $clean ), '' === $rev ? null : $rev );
		Sheet::reset_design();
		return $saved;
	}

	/**
	 * CSS with the variables and the fonts of the site.
	 */
	public static function css(): string {
		$fonts = '';
		$body  = '';
		foreach ( self::all() as $collection ) {
			foreach ( $collection['items'] ?? array() as $item ) {
				$body .= "--wob-{$item['id']}:{$item['value']};";
				foreach ( $item['files'] ?? array() as $file ) {
					$fonts .= '@font-face{font-family:"' . ( $item['family'] ?? $item['label'] ) . '";src:url("' . $file['url'] . '") format("woff2");font-weight:' . $file['weight'] . ';font-style:' . $file['style'] . ';font-display:swap}';
				}
			}
		}
		$base = (string) file_get_contents( dirname( \WPOpenBuilder\FILE ) . '/assets/base.css' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		return $fonts . ':root{' . rtrim( $body, ';' ) . '}' . trim( (string) preg_replace( array( '#/\*.*?\*/#s', '/\s+/', '/\s*([{};,>])\s*/' ), array( '', ' ', '$1' ), $base ) );
	}
}
