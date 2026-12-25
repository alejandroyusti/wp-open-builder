<?php
/**
 * Ready-made designs.
 *
 * @package WPOpenBuilder
 */

namespace WPOpenBuilder\Operations;

use WPOpenBuilder\Access;
use WPOpenBuilder\Ai\Destinations;
use WPOpenBuilder\Ai\Translator;
use WPOpenBuilder\Document\Store;
use WPOpenBuilder\Document\Tree;
use WPOpenBuilder\Elements\Sanitizer;

/**
 * The ones of the plugin are HTML and CSS files, written as an AI would write them. The ones of the person are entries.
 */
final class Library {

	/**
	 * Adds the operations.
	 */
	public static function register(): void {
		$text = array( 'type' => 'string' );
		Runner::add(
			'library-list',
			array(
				'label'       => __( 'Ready-made designs', 'wp-open-builder' ),
				'description' => 'Designs of the plugin and the ones that people saved. Use library-get to read one and copy it into a page.',
				'level'       => 'read',
				'tool'        => true,
				'can'         => static fn(): bool => 'full' === Access::mode(),
				'run'         => static fn(): array => array( 'designs' => self::all() ),
			)
		);
		Runner::add(
			'library-get',
			array(
				'label'       => __( 'Read a design', 'wp-open-builder' ),
				'description' => 'Elements of a design, ready for document-create ("nodes") or for an insert of document-edit ("elements").',
				'level'       => 'read',
				'tool'        => true,
				'input'       => array( 'id' => $text ),
				'required'    => array( 'id' ),
				'can'         => static fn(): bool => 'full' === Access::mode(),
				'run'         => static fn( array $input ): array|\WP_Error => self::get( $input['id'] ),
			)
		);
		Runner::add(
			'library-save',
			array(
				'label'        => __( 'Save a design', 'wp-open-builder' ),
				'description'  => 'Saves elements in the library, to use them again as an independent copy.',
				'level'        => 'draft',
				'input'        => array(
					'title' => $text,
					'nodes' => array(
						'type'  => 'array',
						'items' => array( 'type' => 'object' ),
					),
				),
				'required'     => array( 'title', 'nodes' ),
				'destinations' => static fn( array $input ): array => Destinations::in( Sanitizer::nodes( $input['nodes'] ) ),
				'can'          => array( Access::class, 'can_design' ),
				'run'          => static fn( array $input, Context $context ): array|\WP_Error => Documents::create(
					array(
						'type'   => 'wob_design',
						'status' => 'publish',
					) + $input,
					$context
				),
				/* translators: %s: name of a design. */
				'summary'      => static fn( array $input ): string => sprintf( __( 'Save the design "%s"', 'wp-open-builder' ), $input['title'] ?? '' ),
			)
		);
		Runner::add(
			'library-delete',
			array(
				'label'       => __( 'Delete a design', 'wp-open-builder' ),
				'description' => 'Moves a saved design to the trash. Pages that used it do not change.',
				'level'       => 'publish',
				'sensitive'   => true,
				'input'       => array( 'id' => $text ),
				'required'    => array( 'id' ),
				'can'         => static fn( array $input ): bool => Access::can_design() && 'wob_design' === get_post_type( (int) $input['id'] ),
				'run'         => static function ( array $input, Context $context ): array {
					$context->undo = array(
						'kind'   => 'trashed',
						'id'     => (int) $input['id'],
						'status' => 'publish',
					);
					if ( ! $context->dry_run ) {
						wp_trash_post( (int) $input['id'] );
					}
					return array();
				},
			)
		);
	}

	/**
	 * Every design. Those that need a plugin that is not active are left out.
	 */
	public static function all(): array {
		$own = array_map(
			static fn( \WP_Post $post ): array => array(
				'id'    => (string) $post->ID,
				'title' => $post->post_title,
				'group' => __( 'Yours', 'wp-open-builder' ),
				'kind'  => 'design',
				'own'   => true,
			),
			get_posts(
				array(
					'post_type'      => 'wob_design',
					'posts_per_page' => 500, // phpcs:ignore WordPress.WP.PostsPerPage
					'orderby'        => 'title',
					'order'          => 'ASC',
				)
			)
		);
		$dir = self::dir();
		$out = array();
		foreach ( (array) glob( $dir . '*.html' ) as $path ) {
			$name = basename( (string) $path, '.html' );
			$file = self::file( $name );
			if ( ! $file || ( isset( $file['about']['requires'] ) && ! class_exists( $file['about']['requires'] ) ) ) {
				continue;
			}
			$about = $file['about'];
			$out[] = array(
				'id'    => $name,
				'title' => self::text( $about['title'] ),
				'group' => self::text( $about['group'] ),
				'kind'  => $about['kind'] ?? 'section',
				'own'   => false,
				'image' => is_readable( "$dir$name.webp" ) ? plugins_url( "library/$name.webp", \WPOpenBuilder\FILE ) : '',
				'order' => $about['order'] ?? 50,
			);
		}
		usort( $out, static fn( array $a, array $b ): int => $a['order'] <=> $b['order'] );
		return array_merge( $own, $out );
	}

	/**
	 * Folder of the designs of the plugin.
	 */
	private static function dir(): string {
		return dirname( \WPOpenBuilder\FILE ) . '/library/';
	}

	/**
	 * Translates a text of a design. "npm run build" collects them for the translators.
	 *
	 * @param string $text Text.
	 */
	private static function text( string $text ): string {
		return translate( $text, 'wp-open-builder' ); // phpcs:ignore WordPress.WP.I18n
	}

	/**
	 * Reads a design of the plugin: a comment with its data, and HTML whose texts are between double braces.
	 *
	 * @param string $name Name.
	 * @return array{about: array, html: string}|null
	 */
	private static function file( string $name ): ?array {
		$path = self::dir() . sanitize_key( $name ) . '.html';
		if ( ! is_readable( $path ) || ! preg_match( '/^<!--\s*(\{.*?\})\s*-->/s', (string) file_get_contents( $path ), $found ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions
			return null;
		}
		return array(
			'about' => (array) json_decode( $found[1], true ),
			'html'  => (string) preg_replace_callback(
				'/\{\{(.+?)\}\}/s',
				static fn( array $text ): string => esc_html( self::text( $text[1] ) ),
				substr( (string) file_get_contents( $path ), strlen( $found[0] ) ) // phpcs:ignore WordPress.WP.AlternativeFunctions
			),
		);
	}

	/**
	 * Names each section after its design. What is inside keeps the name of its element, and not that of its CSS class.
	 *
	 * @param array[] $nodes Nodes.
	 * @param string  $title Name, or nothing.
	 * @return array[]
	 */
	private static function named( array $nodes, string $title = '' ): array {
		foreach ( $nodes as &$node ) {
			unset( $node['attrs']['label'] );
			if ( '' !== $title ) {
				$node['attrs']['label'] = $title;
			}
			$node['children'] = self::named( $node['children'] ?? array() );
		}
		return $nodes;
	}

	/**
	 * Elements of a design.
	 *
	 * @param string $id Name, or id of a saved one.
	 * @return array|\WP_Error
	 */
	public static function get( string $id ): array|\WP_Error {
		if ( ctype_digit( $id ) && 'wob_design' === get_post_type( (int) $id ) ) {
			return array(
				'title' => get_the_title( (int) $id ),
				'nodes' => Tree::copy( Store::load( (int) $id )['nodes'] ),
			);
		}
		$file = self::file( $id );
		if ( ! $file ) {
			return new \WP_Error( 'not_found', __( 'That design does not exist.', 'wp-open-builder' ), array( 'status' => 404 ) );
		}
		$about  = $file['about'];
		$base   = (string) file_get_contents( self::dir() . '_base.css' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		$issues = array();
		$nodes  = array();
		foreach ( array( $file, ...array_filter( array_map( array( self::class, 'file' ), $about['sections'] ?? array() ) ) ) as $part ) {
			$nodes = array_merge( $nodes, self::named( Translator::translate( $part['html'], $base, $issues ), self::text( $part['about']['title'] ) ) );
		}
		return array(
			'title'    => self::text( $about['title'] ),
			'kind'     => $about['kind'] ?? 'section',
			'nodes'    => Tree::with_ids( Sanitizer::nodes( $nodes, $issues ) ),
			'template' => (object) ( $about['template'] ?? array() ),
		) + ( $issues ? array( 'warnings' => $issues ) : array() );
	}
}
