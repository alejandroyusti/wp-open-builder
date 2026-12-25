<?php
/**
 * Plugin Name:       Example for WP Open Builder
 * Description:       An element, a condition, a source of data and an operation made by another plugin.
 * Version:           1.0.0
 * Requires Plugins:  wp-open-builder
 * License:           GPL-2.0-or-later
 * Text Domain:       wob-example
 *
 * @package WobExample
 */

defined( 'ABSPATH' ) || exit;

// An element is a folder with a block.json and a render.php.
add_action( 'wob_register_elements', static fn() => \WPOpenBuilder\Elements\Registry::add( __DIR__ . '/elements/rating' ) );

// A condition to show or hide any element: here, only on a day of the week, from 1 to 7.
add_filter(
	'wob_conditions',
	static function ( array $types ): array {
		$types['example_weekday'] = static fn( string $value ): bool => wp_date( 'N' ) === $value;
		return $types;
	}
);

// A piece of data that any text can show.
add_filter(
	'wob_dynamic_sources',
	static function ( array $sources ): array {
		$sources['example.entries'] = array(
			'label' => __( 'Number of published entries', 'wob-example' ),
			'group' => __( 'Example', 'wob-example' ),
			'type'  => 'text',
			'get'   => static fn(): string => number_format_i18n( wp_count_posts()->publish ),
		);
		return $sources;
	}
);

// An operation. The editor, WP-CLI and the AI can use it, with the same permissions, shields and record as ours.
add_action(
	'wob_register_operations',
	static function (): void {
		\WPOpenBuilder\Operations\Runner::add(
			'example-count',
			array(
				'label'       => __( 'Count entries', 'wob-example' ),
				'description' => 'How many published entries there are of a type.',
				'level'       => 'read',
				'input'       => array( 'type' => array( 'type' => 'string' ) ),
				'required'    => array( 'type' ),
				'can'         => static fn(): bool => current_user_can( 'edit_posts' ),
				'run'         => static fn( array $input ): array|\WP_Error => post_type_exists( $input['type'] )
					? array( 'total' => (int) wp_count_posts( $input['type'] )->publish )
					: new \WP_Error( 'unknown_type', __( 'That type of content does not exist.', 'wob-example' ), array( 'status' => 404 ) ),
			)
		);
	}
);
