<?php
/**
 * Templates, components and popups as WordPress entries.
 *
 * @package WPOpenBuilder
 */

namespace WPOpenBuilder\Site;

/**
 * Private types: they have no address of their own and only the builder edits them.
 */
final class Types {

	/**
	 * Registers the types.
	 */
	public static function boot(): void {
		add_action(
			'init',
			static function (): void {
				$labels = array(
					'wob_template'  => __( 'Templates', 'wp-open-builder' ),
					'wob_component' => __( 'Components', 'wp-open-builder' ),
					'wob_popup'     => __( 'Popups', 'wp-open-builder' ),
					'wob_design'    => __( 'Saved designs', 'wp-open-builder' ),
				);
				foreach ( $labels as $type => $label ) {
					register_post_type(
						$type,
						array(
							'label'           => $label,
							'public'          => false,
							'supports'        => array( 'title', 'editor', 'revisions', 'author' ),
							'capability_type' => 'page',
							'map_meta_cap'    => true,
							'can_export'      => true,
						)
					);
				}
			},
			5
		);
	}
}
