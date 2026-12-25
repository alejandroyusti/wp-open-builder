<?php
/**
 * Reads and writes documents.
 *
 * @package WPOpenBuilder
 */

namespace WPOpenBuilder\Document;

use WPOpenBuilder\Settings;
use WPOpenBuilder\Styles\Sheet;

/**
 * The only place that writes a document, so every path keeps history and checks conflicts.
 */
final class Store {

	/** Version of the stored format. Independent from the version of the plugin. */
	public const FORMAT = 1;

	/** Types of the plugin that are documents too. */
	public const OWN_TYPES = array( 'wob_template', 'wob_component', 'wob_popup', 'wob_design' );

	/** Whether this class is the one writing. */
	private static bool $saving = false;

	/**
	 * Whether the current write comes from here.
	 */
	public static function is_saving(): bool {
		return self::$saving;
	}

	/**
	 * Whether an entry was made with the builder.
	 *
	 * @param int|\WP_Post|null $post Entry.
	 */
	public static function is_document( int|\WP_Post|null $post ): bool {
		$post = get_post( $post );
		return $post && '' !== get_post_meta( $post->ID, '_wob_version', true );
	}

	/**
	 * Types that can be edited with the builder.
	 *
	 * @return string[]
	 */
	public static function types(): array {
		return array_merge( (array) Settings::get( 'post_types' ), self::OWN_TYPES );
	}

	/**
	 * Settings of a page.
	 *
	 * @param int $id Entry id.
	 */
	public static function settings( int $id ): array {
		// In a preview WordPress answers with the ones of the draft, but only if it is asked for the whole list.
		$settings = get_post_meta( $id, '_wob_settings', false )[0] ?? array();
		// It does not clean the ones that it keeps in a draft.
		return is_array( $settings ) ? self::clean_settings( $settings ) : array();
	}

	/**
	 * Reads a document, converting it if it comes from an older format.
	 *
	 * @param int $id Entry id.
	 * @return array{nodes: array, settings: array, rev: string}
	 */
	public static function load( int $id ): array {
		$version  = get_post_meta( $id, '_wob_version', true );
		$nodes    = Tree::parse( (string) get_post_field( 'post_content', $id, 'raw' ) );
		if ( '' !== $version && (int) $version < self::FORMAT ) {
			$nodes = Migrations::run( $nodes, (int) $version );
		}
		return array(
			'nodes'    => $nodes,
			'settings' => self::settings( $id ),
			'rev'      => Revision::token( $id ),
		);
	}

	/**
	 * Saves a document.
	 *
	 * @param int   $id    Entry id.
	 * @param array $nodes Nodes, already clean.
	 * @param array $args  Optional: rev, settings, title, status, slug, date.
	 * @return array|\WP_Error The new token.
	 */
	public static function save( int $id, array $nodes, array $args = array() ): array|\WP_Error {
		$used  = array();
		$nodes = Tree::with_ids( $nodes, $used );
		$loop  = self::component_loop( $id, $nodes );
		if ( $loop ) {
			return new \WP_Error( 'component_loop', __( 'A component cannot contain itself.', 'wp-open-builder' ), array( 'status' => 400 ) );
		}
		$turn = Revision::claim( $id, $args['rev'] ?? null );
		if ( is_wp_error( $turn ) ) {
			return $turn;
		}
		// Without a previous copy, the first change could not be reverted.
		if ( post_type_supports( (string) get_post_type( $id ), 'revisions' ) && ! wp_get_post_revisions( $id, array( 'posts_per_page' => 1 ) ) ) {
			wp_save_post_revision( $id );
		}

		$update = array(
			'ID'           => $id,
			'post_content' => Tree::serialize( $nodes ),
		);
		$fields = array(
			'title'   => 'post_title',
			'status'  => 'post_status',
			'slug'    => 'post_name',
			'excerpt' => 'post_excerpt',
		);
		foreach ( $fields as $from => $to ) {
			if ( isset( $args[ $from ] ) ) {
				$update[ $to ] = $args[ $from ];
			}
		}
		if ( ! empty( $args['date'] ) && rest_parse_date( $args['date'] ) ) {
			$update['post_date'] = str_replace( 'T', ' ', $args['date'] );
			$update['post_date'] = ( new \DateTime( $update['post_date'] ) )->format( 'Y-m-d H:i:s' );
			$update['edit_date'] = true;
			$update['post_date_gmt'] = get_gmt_from_date( $update['post_date'] );
		}
		// First the settings: WordPress copies them to the history when it saves the entry.
		if ( isset( $args['settings'] ) ) {
			update_post_meta( $id, '_wob_settings', wp_slash( self::clean_settings( $args['settings'] ) ) );
		}
		update_post_meta( $id, '_wob_version', self::FORMAT );

		$saved = self::without_kses( static fn() => wp_update_post( wp_slash( $update ), true ) );
		if ( is_wp_error( $saved ) ) {
			return $saved;
		}
		Usage::refresh( $id, $nodes );
		Sheet::reset( $id );
		/**
		 * After a document is saved.
		 *
		 * @param int   $id    Entry id.
		 * @param array $nodes Nodes.
		 */
		do_action( 'wob_document_saved', $id, $nodes ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
		return array(
			'id'  => $id,
			'rev' => Revision::token( $id ),
		);
	}

	/**
	 * Runs a save without the HTML filter that WordPress applies to the content, which breaks the data of the blocks.
	 * Our content has already passed through the Sanitizer, which is stricter. The title and the excerpt keep theirs.
	 *
	 * @param callable $save Function that saves.
	 */
	public static function without_kses( callable $save ): mixed {
		$active = has_filter( 'content_save_pre', 'wp_filter_post_kses' );
		if ( $active ) {
			remove_filter( 'content_save_pre', 'wp_filter_post_kses' );
		}
		$before       = self::$saving;
		self::$saving = true;
		try {
			return $save();
		} finally {
			self::$saving = $before;
			if ( $active ) {
				add_filter( 'content_save_pre', 'wp_filter_post_kses' );
			}
		}
	}

	/**
	 * Whether saving these nodes would make a component contain itself.
	 *
	 * @param int   $id    Entry being saved.
	 * @param array $nodes Nodes.
	 */
	private static function component_loop( int $id, array $nodes ): bool {
		if ( 'wob_component' !== get_post_type( $id ) ) {
			return false;
		}
		$own     = (string) get_post_field( 'post_name', $id );
		$pending = Usage::of( $nodes )['component'];
		$seen    = array();
		while ( $pending ) {
			$ref = array_pop( $pending );
			if ( $ref === $own ) {
				return true;
			}
			if ( isset( $seen[ $ref ] ) ) {
				continue;
			}
			$seen[ $ref ] = true;
			$component    = self::by_ref( 'wob_component', $ref );
			if ( $component ) {
				$pending = array_merge( $pending, Usage::of( self::load( $component )['nodes'] )['component'] );
			}
		}
		return false;
	}

	/**
	 * Finds an entry of the plugin by its own identifier, which survives an export.
	 *
	 * @param string $type Post type.
	 * @param string $ref  Identifier.
	 * @return int Entry id, or 0.
	 */
	public static function by_ref( string $type, string $ref ): int {
		if ( '' === $ref ) {
			return 0;
		}
		$found = get_posts(
			array(
				'post_type'        => $type,
				'name'             => $ref,
				'post_status'      => array( 'publish', 'draft', 'private' ),
				'posts_per_page'   => 1,
				'fields'           => 'ids',
				'suppress_filters' => false,
			)
		);
		return (int) ( $found[0] ?? 0 );
	}

	/**
	 * Cleans the settings of a page.
	 *
	 * @param array $settings Settings.
	 */
	public static function clean_settings( array $settings ): array {
		$out = array();
		if ( in_array( $settings['layout'] ?? '', array( 'canvas', 'full', 'theme' ), true ) ) {
			$out['layout'] = $settings['layout'];
		}
		if ( ! empty( $settings['hideTitle'] ) ) {
			$out['hideTitle'] = true;
		}
		$css = \WPOpenBuilder\Styles\Css::custom( (string) ( $settings['css'] ?? '' ) );
		if ( '' !== $css ) {
			$out['css'] = $css;
		}
		if ( ! empty( $settings['background'] ) ) {
			$out['background'] = (string) \WPOpenBuilder\Styles\Css::value( $settings['background'] );
		}
		foreach ( array( 'conditions', 'popup', 'template' ) as $group ) {
			if ( is_array( $settings[ $group ] ?? null ) ) {
				$out[ $group ] = map_deep( $settings[ $group ], static fn( $leaf ) => is_string( $leaf ) ? sanitize_text_field( $leaf ) : ( is_scalar( $leaf ) ? $leaf : '' ) );
			}
		}
		return $out;
	}

	/**
	 * Tells WordPress about the settings of a page, so they are part of its history.
	 */
	public static function register_settings(): void {
		foreach ( self::types() as $type ) {
			register_post_meta(
				$type,
				'_wob_settings',
				array(
					'type'              => 'object',
					'single'            => true,
					'revisions_enabled' => post_type_supports( $type, 'revisions' ),
					'auth_callback'     => '__return_false',
					// WordPress also copies it from the browser when it keeps a draft on its own.
					'sanitize_callback' => static fn( mixed $value ): array => is_array( $value ) ? self::clean_settings( $value ) : array(),
				)
			);
		}
	}

	/**
	 * Connects the storage with WordPress.
	 */
	public static function boot(): void {
		add_action( 'init', array( self::class, 'register_settings' ), 20 );
		// A change made outside the builder also refreshes the record and the styles.
		add_action(
			'post_updated',
			static function ( int $id, \WP_Post $after, \WP_Post $before ): void {
				if ( ! self::$saving && $after->post_content !== $before->post_content && self::is_document( $id ) ) {
					Usage::refresh( $id, Tree::parse( $after->post_content ) );
					Sheet::reset( $id );
				}
			},
			10,
			3
		);
		add_action(
			'deleted_post',
			static function ( int $id ): void {
				Usage::forget( $id );
				Sheet::reset( $id );
			}
		);
	}
}
