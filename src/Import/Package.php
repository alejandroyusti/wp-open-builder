<?php
/**
 * A site, or a part of it, in one file.
 *
 * @package WPOpenBuilder
 */

namespace WPOpenBuilder\Import;

use WPOpenBuilder\Design\Classes;
use WPOpenBuilder\Design\Records;
use WPOpenBuilder\Design\Variables;
use WPOpenBuilder\Document\Store;
use WPOpenBuilder\Document\Tree;
use WPOpenBuilder\Document\Usage;
use WPOpenBuilder\Elements\Sanitizer;
use WPOpenBuilder\Operations\Content;
use WPOpenBuilder\Operations\Context;
use WPOpenBuilder\Operations\Menus;
use WPOpenBuilder\Operations\Undo;
use WPOpenBuilder\Styles\Sheet;

/**
 * A ZIP with a manifest and the images. Whoever installs it may not know who made it, so nothing inside is trusted.
 */
final class Package {

	private const FORMAT = 1;

	/** Limits of what is read, so a small file cannot fill the disk. */
	private const MAX_SIZE  = 512 * MB_IN_BYTES;
	private const MAX_FILES = 3000;

	/** Status of the entries that are exported. */
	private const STATUS = array( 'publish', 'private', 'draft', 'pending', 'future' );

	/**
	 * Report of the current work.
	 *
	 * @var Report
	 */
	private Report $report;

	/**
	 * What changes its name or its number when it arrives, by kind.
	 *
	 * @var array<string, array>
	 */
	private array $map = array(
		'media'     => array(),
		'urls'      => array(),
		'class'     => array(),
		'component' => array(),
		'popup'     => array(),
		'entry'     => array(),
		'menu'      => array(),
	);

	/**
	 * How to go back.
	 *
	 * @var array[]
	 */
	private array $undo = array();

	/** Bytes that can still come out of the file. The size that it declares can be a lie. */
	private int $left = self::MAX_SIZE;

	/**
	 * Folder of the files that come and go. They are removed after a day.
	 */
	private static function folder(): string {
		$folder = wp_upload_dir( null, false )['basedir'] . '/wob/packages';
		wp_mkdir_p( $folder );
		if ( ! is_file( $folder . '/index.html' ) ) {
			file_put_contents( $folder . '/index.html', '' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		}
		return $folder;
	}

	/**
	 * Path of a file, from the name that a person or an AI sends.
	 *
	 * @param string $file Name, without extension.
	 */
	public static function path( string $file ): string {
		if ( defined( 'WP_CLI' ) && WP_CLI && is_file( $file ) ) {
			return $file;
		}
		$path = preg_match( '/^[A-Za-z0-9]{32}$/', $file ) ? self::folder() . "/$file.zip" : '';
		return is_file( $path ) ? $path : '';
	}

	/**
	 * Puts a file in the folder with a name that nobody can guess.
	 */
	private static function new_file(): string {
		return wp_generate_password( 32, false );
	}

	/**
	 * Types of content that a package can have.
	 *
	 * @return string[]
	 */
	private static function types(): array {
		return array_values( array_diff( array_merge( get_post_types( array( 'public' => true ) ), Store::OWN_TYPES ), array( 'attachment' ) ) );
	}

	/**
	 * Makes a package.
	 *
	 * @param array $input Has ids (empty for everything made with the builder), title, and private (keeps the addresses that the forms send to).
	 * @return array|\WP_Error
	 */
	public static function export( array $input ): array|\WP_Error {
		if ( ! class_exists( \ZipArchive::class ) ) {
			return self::no_zip();
		}
		$whole   = empty( $input['ids'] );
		$pending = $whole ? get_posts(
			array(
				'post_type'      => self::types(),
				'post_status'    => self::STATUS,
				'meta_key'       => '_wob_version', // phpcs:ignore WordPress.DB.SlowDBQuery
				'posts_per_page' => 1000, // phpcs:ignore WordPress.WP.PostsPerPage
				'fields'         => 'ids',
				'orderby'        => 'ID',
				'order'          => 'ASC',
			)
		) : array_map( 'intval', $input['ids'] );
		$media   = array();
		$menus   = $whole ? wp_list_pluck( wp_get_nav_menus(), 'term_id' ) : array();
		$uses    = array(
			'class'    => array(),
			'variable' => array(),
		);
		$entries = array();
		while ( $pending ) {
			$id   = (int) array_shift( $pending );
			$post = get_post( $id );
			if ( ! $post || isset( $entries[ $id ] ) || ! Store::is_document( $id ) ) {
				continue;
			}
			$document = Store::load( $id );
			$nodes    = Tree::map(
				$document['nodes'],
				static function ( array $node ) use ( $input, &$menus ): array {
					if ( 'wob/form' === $node['type'] && empty( $input['private'] ) ) {
						$node['attrs'] = array_diff_key( $node['attrs'], array_flip( array( 'email', 'webhook', 'provider', 'list' ) ) );
					}
					if ( 'wob/menu' === $node['type'] && ! empty( $node['attrs']['menu'] ) ) {
						$menus[] = (int) $node['attrs']['menu'];
					}
					return $node;
				}
			);
			$found            = Usage::of( $nodes );
			$uses['class']    = array_merge( $uses['class'], $found['class'] );
			$uses['variable'] = array_merge( $uses['variable'], $found['variable'] );
			$text             = (string) wp_json_encode( array( $nodes, $document['settings'] ), JSON_UNESCAPED_SLASHES );
			preg_match_all( '/#popup-([a-z0-9-]+)/', $text, $popups );
			foreach ( array(
				'wob_component' => $found['component'],
				'wob_popup'     => $popups[1],
			) as $type => $refs ) {
				foreach ( array_unique( $refs ) as $ref ) {
					$pending[] = Store::by_ref( $type, $ref );
				}
			}
			$media         += self::media_in( array( $nodes, $document['settings'] ), $text );
			$cover          = (int) get_post_thumbnail_id( $id );
			$media         += $cover ? array( $cover => true ) : array();
			$entries[ $id ] = array(
				'id'       => $id,
				'type'     => $post->post_type,
				'title'    => $post->post_title,
				'slug'     => $post->post_name,
				'status'   => $post->post_status,
				'excerpt'  => $post->post_excerpt,
				'cover'    => $cover,
				'nodes'    => $nodes,
				'settings' => $document['settings'],
				'terms'    => self::terms( $id ),
			);
		}
		if ( ! $entries ) {
			return new \WP_Error( 'nothing_to_export', __( 'There is nothing made with Open Builder to export.', 'wp-open-builder' ), array( 'status' => 400 ) );
		}

		$classes = array();
		foreach ( Records::all( 'wob_class' ) as $class ) {
			if ( $whole || in_array( $class['id'], $uses['class'], true ) ) {
				$classes[]        = array_diff_key( $class, array( 'rev' => 1 ) );
				$text             = (string) wp_json_encode( $class, JSON_UNESCAPED_SLASHES );
				$media           += self::media_in( array(), $text );
				$uses['variable'] = preg_match_all( '/var\(\s*--wob-([a-z0-9-]+)/', $text, $found ) ? array_merge( $uses['variable'], $found[1] ) : $uses['variable'];
			}
		}
		$fonts     = array();
		$variables = array();
		foreach ( Variables::all() as $collection ) {
			$items = $whole ? $collection['items'] : array_values( array_filter( $collection['items'], static fn( array $item ): bool => in_array( $item['id'], $uses['variable'], true ) || in_array( $collection['id'], array( 'colors', 'fonts', 'sizes' ), true ) ) );
			foreach ( $items as $item ) {
				foreach ( $item['files'] ?? array() as $file ) {
					$fonts[] = wp_basename( $file['url'] );
				}
			}
			if ( $items ) {
				$variables[] = array(
					'id'    => $collection['id'],
					'label' => $collection['label'],
					'items' => $items,
				);
			}
		}

		$manifest = array(
			'format'  => self::FORMAT,
			'title'   => '' === ( $input['title'] ?? '' ) ? get_bloginfo( 'name' ) : $input['title'],
			'created' => gmdate( 'c' ),
			'home'    => home_url(),
			'uploads' => wp_upload_dir( null, false )['baseurl'],
			'entries' => array_values( $entries ),
			'design'  => compact( 'classes', 'variables' ),
			'media'   => array(),
			'menus'   => array_values( array_filter( Menus::all(), static fn( array $menu ): bool => in_array( $menu['id'], $menus, true ) ) ),
			'site'    => $whole && 'page' === get_option( 'show_on_front' ) ? array(
				'front' => (int) get_option( 'page_on_front' ),
				'posts' => (int) get_option( 'page_for_posts' ),
			) : array(),
		);

		$file = self::new_file();
		$path = self::folder() . "/$file.zip";
		$zip  = new \ZipArchive();
		if ( true !== $zip->open( $path, \ZipArchive::CREATE | \ZipArchive::EXCL ) ) {
			return new \WP_Error( 'cannot_write', __( 'The uploads folder cannot be written.', 'wp-open-builder' ), array( 'status' => 500 ) );
		}
		foreach ( array_keys( $media ) as $id ) {
			$from = get_attached_file( $id );
			if ( ! $from || ! is_file( $from ) ) {
				continue;
			}
			$name = "media/$id/" . wp_basename( $from );
			$zip->addFile( $from, $name );
			// Images are already compressed.
			$zip->setCompressionName( $name, \ZipArchive::CM_STORE );
			$manifest['media'][] = array(
				'id'      => $id,
				'file'    => wp_basename( $from ),
				'url'     => (string) wp_get_attachment_url( $id ),
				'title'   => get_post_field( 'post_title', $id, 'raw' ),
				'caption' => get_post_field( 'post_excerpt', $id, 'raw' ),
				'alt'     => (string) get_post_meta( $id, '_wp_attachment_image_alt', true ),
			);
		}
		foreach ( array_unique( $fonts ) as $name ) {
			$from = wp_get_font_dir()['path'] . '/' . $name;
			if ( is_file( $from ) ) {
				$zip->addFile( $from, "fonts/$name" );
			}
		}
		$zip->addFromString( 'manifest.json', (string) wp_json_encode( $manifest, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );
		if ( ! $zip->close() ) {
			return new \WP_Error( 'cannot_write', __( 'The uploads folder cannot be written.', 'wp-open-builder' ), array( 'status' => 500 ) );
		}
		return array(
			'file'    => $file,
			'size'    => (int) filesize( $path ),
			'entries' => count( $entries ),
			'media'   => count( $manifest['media'] ),
			'url'     => add_query_arg(
				array(
					'action'   => 'wob_package',
					'file'     => $file,
					'name'     => sanitize_title( $manifest['title'] ),
					'_wpnonce' => wp_create_nonce( 'wob_package' ),
				),
				admin_url( 'admin-post.php' )
			),
		);
	}

	/**
	 * Files of the library that appear in some data.
	 *
	 * @param array  $data Data.
	 * @param string $text The same data as text.
	 * @return array<int, true>
	 */
	private static function media_in( array $data, string $text ): array {
		$out  = array();
		$walk = static function ( array $value ) use ( &$walk, &$out ): void {
			if ( isset( $value['url'], $value['id'] ) && is_numeric( $value['id'] ) && 'attachment' === get_post_type( (int) $value['id'] ) ) {
				$out[ (int) $value['id'] ] = true;
			}
			array_map( $walk, array_filter( $value, 'is_array' ) );
		};
		$walk( $data );
		preg_match_all( '#' . preg_quote( wp_upload_dir( null, false )['baseurl'], '#' ) . '/[^\s"\'()<>\\\\]+#', $text, $found );
		foreach ( array_unique( $found[0] ) as $url ) {
			$id = attachment_url_to_postid( $url );
			$id = $id ? $id : attachment_url_to_postid( (string) preg_replace( '/-\d+x\d+(\.\w+)$/', '$1', $url ) );
			if ( $id ) {
				$out[ $id ] = true;
			}
		}
		return $out;
	}

	/**
	 * Categories and tags of an entry.
	 *
	 * @param int $id Entry.
	 */
	private static function terms( int $id ): array {
		$out = array();
		foreach ( get_object_taxonomies( (string) get_post_type( $id ), 'objects' ) as $taxonomy ) {
			$terms = $taxonomy->public ? get_the_terms( $id, $taxonomy->name ) : array();
			foreach ( is_array( $terms ) ? $terms : array() as $term ) {
				$out[ $taxonomy->name ][ $term->slug ] = $term->name;
			}
		}
		return $out;
	}

	/**
	 * Opens a package and checks it before using anything from it.
	 *
	 * @param string $file Name.
	 * @return array{0: \ZipArchive, 1: array}|\WP_Error The file and its manifest.
	 */
	private static function open( string $file ): array|\WP_Error {
		if ( ! class_exists( \ZipArchive::class ) ) {
			return self::no_zip();
		}
		$bad  = new \WP_Error( 'bad_package', __( 'This file is not a package of Open Builder, or it is damaged.', 'wp-open-builder' ), array( 'status' => 400 ) );
		$path = self::path( $file );
		$zip  = new \ZipArchive();
		if ( '' === $path || true !== $zip->open( $path, \ZipArchive::RDONLY ) ) {
			return $bad;
		}
		$size = 0;
		$many = $zip->numFiles; // phpcs:ignore WordPress.NamingConventions.ValidVariableName
		for ( $i = 0; $i < $many && $i <= self::MAX_FILES; $i++ ) {
			$size += (int) ( $zip->statIndex( $i )['size'] ?? 0 );
		}
		if ( $many > self::MAX_FILES || $size > self::MAX_SIZE || (int) ( $zip->statName( 'manifest.json' )['size'] ?? 0 ) > 64 * MB_IN_BYTES ) {
			return new \WP_Error( 'package_too_big', __( 'This package is too big.', 'wp-open-builder' ), array( 'status' => 400 ) );
		}
		$manifest = json_decode( (string) $zip->getFromName( 'manifest.json' ), true );
		if ( ! is_array( $manifest ) || ! is_int( $manifest['format'] ?? null ) || ! is_array( $manifest['entries'] ?? null ) ) {
			return $bad;
		}
		if ( $manifest['format'] > self::FORMAT ) {
			return new \WP_Error( 'package_too_new', __( 'This package was made with a newer version of Open Builder. Update the plugin first.', 'wp-open-builder' ), array( 'status' => 400 ) );
		}
		$list = static fn( mixed $value ): array => array_values( array_filter( is_array( $value ) ? $value : array(), 'is_array' ) );
		$text = static fn( mixed $value ): string => is_scalar( $value ) ? (string) $value : '';
		return array(
			$zip,
			array(
				'title'     => sanitize_text_field( $text( $manifest['title'] ?? '' ) ),
				'home'      => untrailingslashit( esc_url_raw( $text( $manifest['home'] ?? '' ) ) ),
				'entries'   => array_map(
					static fn( array $entry ): array => array(
						'id'       => (int) $text( $entry['id'] ?? 0 ),
						'type'     => sanitize_key( $text( $entry['type'] ?? '' ) ),
						'title'    => sanitize_text_field( $text( $entry['title'] ?? '' ) ),
						'slug'     => sanitize_title( $text( $entry['slug'] ?? '' ) ),
						'status'   => sanitize_key( $text( $entry['status'] ?? '' ) ),
						'excerpt'  => sanitize_textarea_field( $text( $entry['excerpt'] ?? '' ) ),
						'cover'    => (int) $text( $entry['cover'] ?? 0 ),
						'nodes'    => $list( $entry['nodes'] ?? null ),
						'settings' => is_array( $entry['settings'] ?? null ) ? $entry['settings'] : array(),
						'terms'    => is_array( $entry['terms'] ?? null ) ? $entry['terms'] : array(),
					),
					$list( $manifest['entries'] )
				),
				'classes'   => $list( $manifest['design']['classes'] ?? null ),
				'variables' => $list( $manifest['design']['variables'] ?? null ),
				'media'     => $list( $manifest['media'] ?? null ),
				'menus'     => $list( $manifest['menus'] ?? null ),
				'site'      => is_array( $manifest['site'] ?? null ) ? $manifest['site'] : array(),
			),
		);
	}

	/**
	 * What a package brings, before installing it.
	 *
	 * @param string $file Name.
	 * @return array|\WP_Error
	 */
	public static function inspect( string $file ): array|\WP_Error {
		$open = self::open( $file );
		if ( is_wp_error( $open ) ) {
			return $open;
		}
		[ , $manifest ] = $open;
		return array(
			'title'     => $manifest['title'],
			'from'      => $manifest['home'],
			'entries'   => array_map(
				static fn( array $entry ): array => array(
					'title' => $entry['title'],
					'type'  => get_post_type_object( $entry['type'] )->label ?? $entry['type'],
					'known' => in_array( $entry['type'], self::types(), true ),
				),
				$manifest['entries']
			),
			'media'     => count( $manifest['media'] ),
			'classes'   => count( $manifest['classes'] ),
			'menus'     => count( $manifest['menus'] ),
			'home'      => ! empty( $manifest['site']['front'] ),
			'hasDesign' => (bool) Records::all( 'wob_variables' ),
		);
	}

	/**
	 * Installs a package.
	 *
	 * @param array   $input   Has file, publish, home, design (keep or replace) and trust.
	 * @param Context $context Context.
	 * @return array|\WP_Error
	 */
	public static function install( array $input, Context $context ): array|\WP_Error {
		$open = self::open( $input['file'] );
		if ( is_wp_error( $open ) ) {
			return $open;
		}
		if ( $context->dry_run ) {
			return self::inspect( $input['file'] );
		}
		if ( function_exists( 'set_time_limit' ) ) {
			// ponytail: one request. Split it in steps if packages of real sites run out of time.
			set_time_limit( 600 ); // phpcs:ignore Squiz.PHP.DiscouragedFunctions
		}
		[ $zip, $manifest ] = $open;
		$work               = new self();
		$work->report       = new Report();
		$done               = $work->bring( $zip, $manifest, $input, $context );
		if ( is_wp_error( $done ) ) {
			// Half a site is worse than none.
			Undo::apply(
				array(
					'kind'  => 'many',
					'items' => $work->undo,
				),
				true
			);
			return $done;
		}
		$context->undo = array(
			'kind'  => 'many',
			'items' => $work->undo,
		);
		return array( 'pages' => $done ) + array_diff_key( $work->report->result(), array( 'converted' => 1 ) );
	}

	/**
	 * Does the work of an installation.
	 *
	 * @param \ZipArchive $zip      File.
	 * @param array       $manifest What it says it brings.
	 * @param array       $input    Choices of the person.
	 * @param Context     $context  Context.
	 * @return array[]|\WP_Error
	 */
	private function bring( \ZipArchive $zip, array $manifest, array $input, Context $context ): array|\WP_Error {
		$trust   = ! empty( $input['trust'] ) && ! $context->strict();
		$publish = ! empty( $input['publish'] );
		foreach ( $manifest['media'] as $file ) {
			$this->media( $zip, $file );
		}
		$own = (bool) Records::all( 'wob_variables' );
		$this->variables( $zip, $manifest['variables'], in_array( 'replace', array( $input['design'] ?? ( $own ? 'keep' : 'replace' ) ), true ) );
		foreach ( $manifest['classes'] as $class ) {
			$this->css_class( $class );
		}

		// First they get their number, and then their content, which may point to any of them.
		$ready = array();
		foreach ( $manifest['entries'] as $entry ) {
			$this->report->where = $entry['title'];
			// Only what a package can really have: others are the inside of WordPress and of the plugins.
			if ( ! in_array( $entry['type'], self::types(), true ) ) {
				/* translators: %s: type of content. */
				$this->report->add( 'lost', sprintf( __( 'Entry of the type "%s", which does not exist on this site', 'wp-open-builder' ), $entry['type'] ) );
				continue;
			}
			$own = in_array( $entry['type'], Store::OWN_TYPES, true );
			$id  = wp_insert_post(
				wp_slash(
					array(
						'post_type'    => $entry['type'],
						'post_title'   => $entry['title'],
						'post_status'  => 'draft',
						'post_excerpt' => $entry['excerpt'],
					)
				),
				true
			);
			if ( is_wp_error( $id ) ) {
				return $id;
			}
			$this->undo[]                       = array(
				'kind' => 'installed',
				'id'   => $id,
			);
			$old                                = $entry['slug'];
			$entry['new']                       = $id;
			$entry['slug']                      = wp_unique_post_slug( '' === $entry['slug'] ? sanitize_title( $entry['title'] ) : $entry['slug'], $id, 'publish', $entry['type'], 0 );
			$this->map['entry'][ $entry['id'] ] = $id;
			if ( $own ) {
				$this->map[ 'wob_popup' === $entry['type'] ? 'popup' : 'component' ][ $old ] = $entry['slug'];
				// The name is reserved now, so two in the same package cannot take the same one.
				wp_update_post(
					array(
						'ID'          => $id,
						'post_name'   => $entry['slug'],
						'post_status' => 'publish',
					)
				);
			}
			$ready[] = $entry;
		}
		foreach ( $manifest['menus'] as $menu ) {
			$this->menu( $menu, $manifest['home'] );
		}

		$made = array();
		foreach ( $ready as $entry ) {
			$this->report->where = $entry['title'];
			$nodes               = Tree::map(
				Sanitizer::nodes( $this->translate( $entry['nodes'], $manifest['home'] ), $context->issues, ! $trust ),
				function ( array $node ) use ( $trust ): array {
					$a = &$node['attrs'];
					if ( 'wob/component' === $node['type'] ) {
						$a['ref'] = $this->map['component'][ $a['ref'] ?? '' ] ?? $a['ref'] ?? '';
					} elseif ( 'wob/menu' === $node['type'] && ! empty( $a['menu'] ) ) {
						$a['menu'] = $this->map['menu'][ $a['menu'] ] ?? 0;
					} elseif ( 'wob/form' === $node['type'] && ! $trust ) {
						// Otherwise a stranger would receive what the visitors write.
						if ( array_filter( array_intersect_key( $a, array_flip( array( 'email', 'webhook', 'provider', 'list' ) ) ) ) ) {
							$a = array_diff_key( $a, array_flip( array( 'email', 'webhook', 'provider', 'list' ) ) );
						}
						$this->report->add( 'setup', __( 'Form: check where its messages are sent', 'wp-open-builder' ) );
					}
					foreach ( array( 'include', 'exclude' ) as $list ) {
						if ( is_array( $a['query'][ $list ] ?? null ) ) {
							$a['query'][ $list ] = array_values( array_filter( array_map( fn( $id ): int => $this->map['entry'][ (int) $id ] ?? 0, $a['query'][ $list ] ) ) );
						}
					}
					if ( ! empty( $a['classes'] ) ) {
						$a['classes'] = array_map( fn( string $id ): string => $this->map['class'][ $id ] ?? $id, $a['classes'] );
					}
					return $node;
				}
			);
			$shown  = in_array( $entry['type'], array( 'wob_component', 'wob_design' ), true );
			$status = $shown ? 'publish' : ( $publish && in_array( $entry['status'], self::STATUS, true ) && 'future' !== $entry['status'] ? $entry['status'] : 'draft' );
			$saved  = Store::save(
				$entry['new'],
				$nodes,
				array(
					'settings' => $this->places( $this->translate( $entry['settings'], $manifest['home'] ) ),
					'slug'     => $entry['slug'],
					'status'   => $status,
				)
			);
			if ( is_wp_error( $saved ) ) {
				return $saved;
			}
			if ( isset( $this->map['media'][ $entry['cover'] ] ) ) {
				set_post_thumbnail( $entry['new'], $this->map['media'][ $entry['cover'] ] );
			}
			$this->classify( $entry['new'], $entry['terms'] );
			$made[] = array(
				'id'     => $entry['new'],
				'title'  => $entry['title'],
				'type'   => $entry['type'],
				'status' => $status,
			);
		}
		$front = $this->map['entry'][ (int) ( $manifest['site']['front'] ?? 0 ) ] ?? 0;
		if ( $front && $publish && ! empty( $input['home'] ) ) {
			$values = array(
				'show_on_front'  => 'page',
				'page_on_front'  => $front,
				'page_for_posts' => $this->map['entry'][ (int) ( $manifest['site']['posts'] ?? 0 ) ] ?? (int) get_option( 'page_for_posts' ),
			);
			foreach ( $values as $name => $value ) {
				$this->undo[] = Undo::option( $name, $value );
				update_option( $name, $value );
			}
		}
		// From here on, a change of a person counts as a later change.
		$this->undo = array_map( static fn( array $one ): array => 'installed' === $one['kind'] ? Undo::sealed( $one ) : $one, $this->undo );
		Sheet::reset_design();
		return $made;
	}

	/**
	 * Brings a file to the library.
	 *
	 * @param \ZipArchive $zip  Package.
	 * @param array       $file What the manifest says.
	 */
	private function media( \ZipArchive $zip, array $file ): void {
		$id   = (int) ( $file['id'] ?? 0 );
		$name = wp_basename( (string) ( $file['file'] ?? '' ) );
		if ( isset( $this->map['media'][ $id ] ) ) {
			return;
		}
		$path = $this->extract( $zip, "media/$id/$name" );
		$new  = '' === $path ? new \WP_Error( 'missing' ) : Content::keep( $path, $name );
		if ( ! is_int( $new ) ) {
			$this->report->add( 'image', $name );
			return;
		}
		wp_update_post(
			wp_slash(
				array(
					'ID'           => $new,
					'post_title'   => sanitize_text_field( (string) ( $file['title'] ?? '' ) ),
					'post_excerpt' => wp_kses_post( (string) ( $file['caption'] ?? '' ) ),
				)
			)
		);
		update_post_meta( $new, '_wp_attachment_image_alt', wp_slash( sanitize_text_field( (string) ( $file['alt'] ?? '' ) ) ) );
		$this->undo[]                                      = array(
			'kind' => 'installed',
			'id'   => $new,
		);
		$this->map['media'][ $id ]                         = $new;
		$this->map['urls'][ (string) ( $file['url'] ?? '' ) ] = (string) wp_get_attachment_url( $new );
	}

	/**
	 * Takes a file out to a temporary one.
	 *
	 * @param \ZipArchive $zip  Package.
	 * @param string      $name Name inside.
	 */
	private function extract( \ZipArchive $zip, string $name ): string {
		$from = $zip->getStream( $name );
		if ( ! $from ) {
			return '';
		}
		require_once ABSPATH . 'wp-admin/includes/file.php';
		$path = wp_tempnam( 'wob' );
		$into = fopen( $path, 'wb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		if ( ! $into ) {
			return '';
		}
		$size        = (int) stream_copy_to_stream( $from, $into, max( 0, $this->left ) );
		$this->left -= $size;
		fclose( $into ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		fclose( $from ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		return $size ? $path : '';
	}

	/**
	 * Brings colors, fonts and sizes.
	 *
	 * @param \ZipArchive $zip         Package.
	 * @param array[]     $collections Collections.
	 * @param bool        $replace     Whether the ones of the package win.
	 */
	private function variables( \ZipArchive $zip, array $collections, bool $replace ): void {
		$current = array_column( Variables::all(), null, 'id' );
		foreach ( $collections as $collection ) {
			$id    = sanitize_key( (string) ( $collection['id'] ?? '' ) );
			$items = array_column( array_filter( is_array( $collection['items'] ?? null ) ? $collection['items'] : array(), 'is_array' ), null, 'id' );
			$have  = array_column( $current[ $id ]['items'] ?? array(), null, 'id' );
			$next  = $replace ? array_replace( $have, $items ) : $have + $items;
			if ( '' === $id || $next == $have ) { // phpcs:ignore Universal.Operators.StrictComparisons -- The order of the keys does not matter.
				continue;
			}
			foreach ( $next as &$item ) {
				foreach ( is_array( $item['files'] ?? null ) ? $item['files'] : array() as $key => $file ) {
					$item['files'][ $key ]['url'] = $this->font( $zip, wp_basename( (string) ( $file['url'] ?? '' ) ) );
				}
				if ( isset( $item['files'] ) ) {
					$item['files'] = array_values( array_filter( $item['files'], static fn( array $file ): bool => '' !== $file['url'] ) );
				}
			}
			unset( $item );
			$post  = Store::by_ref( 'wob_variables', $id );
			$photo = $post ? Undo::post( $post ) : array();
			$saved = Variables::save( $id, sanitize_text_field( (string) ( $collection['label'] ?? $id ) ), array_values( $next ) );
			if ( ! is_wp_error( $saved ) ) {
				$this->undo[] = $photo ? Undo::sealed( $photo ) : array(
					'kind' => 'installed',
					'id'   => Store::by_ref( 'wob_variables', $id ),
				);
			}
		}
	}

	/**
	 * Brings a font file and returns its address on this site.
	 *
	 * @param \ZipArchive $zip  Package.
	 * @param string      $name File.
	 */
	private function font( \ZipArchive $zip, string $name ): string {
		$name   = sanitize_file_name( $name );
		$folder = wp_get_font_dir();
		$path   = $folder['path'] . '/' . $name;
		if ( str_ends_with( $name, '.woff2' ) && ! is_file( $path ) ) {
			$temp = $this->extract( $zip, "fonts/$name" );
			// A font file starts with its own signature.
			if ( '' !== $temp && 'wOF2' === file_get_contents( $temp, false, null, 0, 4 ) && wp_mkdir_p( $folder['path'] ) && copy( $temp, $path ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions
				$this->undo[] = array(
					'kind' => 'file',
					'name' => $name,
				);
			}
			if ( '' !== $temp ) {
				wp_delete_file( $temp );
			}
		}
		return str_ends_with( $name, '.woff2' ) && is_file( $path ) ? $folder['url'] . '/' . $name : '';
	}

	/**
	 * Brings a class. If the site has another one with the same name, the new one takes another name.
	 *
	 * @param array $given Class.
	 */
	private function css_class( array $given ): void {
		$id = sanitize_key( (string) ( $given['id'] ?? '' ) );
		if ( '' === $id ) {
			return;
		}
		$data    = $this->translate( array_intersect_key( $given, array_flip( array( 'styles', 'parts', 'css' ) ) ), '' );
		$current = Records::get( 'wob_class', $id );
		if ( $current && array_intersect_key( $current, $data ) == $data ) { // phpcs:ignore Universal.Operators.StrictComparisons -- The order of the keys does not matter.
			return;
		}
		$name = $id;
		$n    = 1;
		while ( $current && Store::by_ref( 'wob_class', $name ) ) {
			$name = $id . '-' . ( ++$n );
		}
		$saved = Classes::save( $name, sanitize_text_field( (string) ( $given['label'] ?? $id ) ), $data );
		if ( ! is_wp_error( $saved ) ) {
			$this->map['class'][ $id ] = $name;
			$this->undo[]              = array(
				'kind' => 'installed',
				'id'   => Store::by_ref( 'wob_class', $name ),
			);
		}
	}

	/**
	 * Brings a menu.
	 *
	 * @param array  $menu Menu.
	 * @param string $home Address of the site it comes from.
	 */
	private function menu( array $menu, string $home ): void {
		$name = sanitize_text_field( (string) ( $menu['name'] ?? '' ) );
		$name = '' === $name ? __( 'Menu', 'wp-open-builder' ) : $name;
		$base = $name;
		$n    = 1;
		while ( wp_get_nav_menu_object( $name ) ) {
			$name = $base . ' ' . ( ++$n );
		}
		$id = wp_create_nav_menu( wp_slash( $name ) );
		if ( is_wp_error( $id ) ) {
			return;
		}
		$this->undo[]                                   = array(
			'kind'    => 'menu',
			'id'      => $id,
			'created' => true,
		);
		$this->map['menu'][ (int) ( $menu['id'] ?? 0 ) ] = $id;
		$items = function ( array $list ) use ( &$items, $home ): array {
			$out = array();
			foreach ( array_filter( $list, 'is_array' ) as $item ) {
				$inside = $items( is_array( $item['items'] ?? null ) ? $item['items'] : array() );
				$target = (int) ( $item['objectId'] ?? 0 );
				if ( $target && ( 'taxonomy' === ( $item['type'] ?? '' ) || empty( $this->map['entry'][ $target ] ) ) ) {
					// It points to something that is not in the package.
					array_push( $out, ...$inside );
					continue;
				}
				$out[] = array(
					'label'    => (string) ( $item['label'] ?? '' ),
					'objectId' => $target ? $this->map['entry'][ $target ] : 0,
					'object'   => '',
					'url'      => $this->text( (string) ( $item['url'] ?? '' ), $home ),
					'newTab'   => ! empty( $item['newTab'] ),
					'items'    => $inside,
				);
			}
			return $out;
		};
		Menus::write( $id, $items( is_array( $menu['items'] ?? null ) ? $menu['items'] : array() ) );
	}

	/**
	 * Puts an entry in its categories, creating the ones that are missing.
	 *
	 * @param int   $id    Entry.
	 * @param array $terms Terms by taxonomy.
	 */
	private function classify( int $id, array $terms ): void {
		foreach ( array_filter( $terms, 'is_array' ) as $taxonomy => $list ) {
			$ids = array();
			foreach ( ( get_taxonomy( $taxonomy )->public ?? false ) && is_object_in_taxonomy( (string) get_post_type( $id ), $taxonomy ) ? $list : array() as $slug => $name ) {
				$term = get_term_by( 'slug', sanitize_title( (string) $slug ), $taxonomy );
				if ( ! $term ) {
					$term = wp_insert_term( wp_slash( sanitize_text_field( (string) $name ) ), $taxonomy, array( 'slug' => sanitize_title( (string) $slug ) ) );
					if ( is_wp_error( $term ) ) {
						continue;
					}
					$this->undo[] = array(
						'kind'     => 'term_created',
						'id'       => (int) $term['term_id'],
						'taxonomy' => $taxonomy,
					);
					$ids[]        = (int) $term['term_id'];
				} else {
					$ids[] = $term->term_id;
				}
			}
			if ( $ids ) {
				wp_set_object_terms( $id, $ids, $taxonomy );
			}
		}
	}

	/**
	 * Changes the numbers of the entries in the places where a template or a popup is shown.
	 *
	 * @param array $settings Settings.
	 */
	private function places( array $settings ): array {
		foreach ( array( 'template', 'popup' ) as $group ) {
			foreach ( array( 'include', 'exclude' ) as $list ) {
				if ( is_array( $settings[ $group ][ $list ] ?? null ) ) {
					$settings[ $group ][ $list ] = array_values( array_filter( array_map( fn( $rule ): string => (string) preg_replace_callback( '/^post:(\d+)$/', fn( array $found ): string => isset( $this->map['entry'][ (int) $found[1] ] ) ? 'post:' . $this->map['entry'][ (int) $found[1] ] : '', (string) $rule ), $settings[ $group ][ $list ] ) ) );
				}
			}
		}
		if ( ! empty( $settings['template']['sample'] ) ) {
			$settings['template']['sample'] = $this->map['entry'][ (int) $settings['template']['sample'] ] ?? 0;
		}
		return $settings;
	}

	/**
	 * Changes the addresses and the numbers of the images in any data.
	 *
	 * @param array  $data Data.
	 * @param string $home Address of the site it comes from.
	 */
	private function translate( array $data, string $home ): array {
		if ( isset( $data['url'], $data['id'] ) && is_numeric( $data['id'] ) ) {
			$data['id'] = $this->map['media'][ (int) $data['id'] ] ?? 0;
			if ( ! $data['id'] ) {
				unset( $data['id'] );
			}
		}
		foreach ( $data as $key => $value ) {
			if ( is_array( $value ) ) {
				$data[ $key ] = $this->translate( $value, $home );
			} elseif ( is_string( $value ) ) {
				$data[ $key ] = $this->text( $value, $home );
			}
		}
		return $data;
	}

	/**
	 * Changes the addresses in a text.
	 *
	 * @param string $text Text.
	 * @param string $home Address of the site it comes from.
	 */
	private function text( string $text, string $home ): string {
		if ( str_contains( $text, '://' ) ) {
			foreach ( $this->map['urls'] as $old => $new ) {
				if ( '' === $old ) {
					continue;
				}
				$text = str_replace( $old, $new, $text );
				$dot  = (int) strrpos( $old, '.' );
				$text = (string) preg_replace( '/' . preg_quote( substr( $old, 0, $dot ), '/' ) . '-\d+x\d+' . preg_quote( substr( $old, $dot ), '/' ) . '/', $new, $text );
			}
			$text = '' === $home ? $text : self::replace( $text, $home, home_url() );
		}
		return (string) preg_replace_callback( '/#popup-([a-z0-9-]+)/', fn( array $found ): string => '#popup-' . ( $this->map['popup'][ $found[1] ] ?? $found[1] ), $text );
	}

	/**
	 * Changes an address, but not another one that starts the same: "example.org" is not "example.organic".
	 *
	 * @param string $text Text.
	 * @param string $from Address, without a slash at the end.
	 * @param string $to   New address.
	 */
	public static function replace( string $text, string $from, string $to ): string {
		return (string) preg_replace( '#' . preg_quote( untrailingslashit( $from ), '#' ) . '(?!:\d|[\w.-]*\w)#u', str_replace( array( '\\', '$' ), array( '\\\\', '\$' ), untrailingslashit( $to ) ), $text );
	}

	/**
	 * The answer when the server cannot read ZIP files.
	 */
	private static function no_zip(): \WP_Error {
		return new \WP_Error( 'no_zip', __( 'The server needs the "zip" extension of PHP. Ask your hosting to turn it on.', 'wp-open-builder' ), array( 'status' => 500 ) );
	}

	/**
	 * Removes old files.
	 */
	public static function clean(): void {
		foreach ( glob( self::folder() . '/*.zip' ) ?: array() as $path ) {
			if ( filemtime( $path ) < time() - DAY_IN_SECONDS ) {
				wp_delete_file( $path );
			}
		}
	}

	/**
	 * Lets people upload and download packages.
	 */
	public static function boot(): void {
		add_action(
			'rest_api_init',
			static function (): void {
				register_rest_route(
					'wob/v1',
					'/package',
					array(
						'methods'             => 'POST',
						'permission_callback' => static fn(): bool => current_user_can( 'manage_options' ) && null === \WPOpenBuilder\Ai\Connection::current(),
						'callback'            => array( self::class, 'receive' ),
					)
				);
			}
		);
		add_action(
			'admin_post_wob_package',
			static function (): void {
				check_admin_referer( 'wob_package' );
				$path = current_user_can( 'manage_options' ) ? self::path( sanitize_text_field( wp_unslash( $_GET['file'] ?? '' ) ) ) : '';
				if ( '' === $path ) {
					wp_die( esc_html__( 'This file is no longer here. Make the package again.', 'wp-open-builder' ), 404 );
				}
				$name = sanitize_title( wp_unslash( $_GET['name'] ?? '' ) );
				nocache_headers();
				header( 'Content-Type: application/zip' );
				header( 'Content-Length: ' . filesize( $path ) );
				header( 'Content-Disposition: attachment; filename="' . ( '' === $name ? 'site' : $name ) . '.zip"' );
				while ( ob_get_level() ) {
					ob_end_clean();
				}
				readfile( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions
				exit;
			}
		);
	}

	/**
	 * Receives a file.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return array|\WP_Error
	 */
	public static function receive( \WP_REST_Request $request ): array|\WP_Error {
		$given = $request->get_file_params()['file'] ?? array();
		$sent  = is_string( $given['tmp_name'] ?? null ) ? $given['tmp_name'] : '';
		if ( '' === $sent || ! empty( $given['error'] ) || ! is_uploaded_file( $sent ) ) {
			/* translators: %s: size, like 64 MB. */
			return new \WP_Error( 'upload_failed', sprintf( __( 'The file did not arrive. This hosting accepts files of up to %s.', 'wp-open-builder' ), size_format( wp_max_upload_size() ) ), array( 'status' => 400 ) );
		}
		$file = self::new_file();
		if ( ! move_uploaded_file( $sent, self::folder() . "/$file.zip" ) ) { // phpcs:ignore Generic.PHP.ForbiddenFunctions
			return new \WP_Error( 'cannot_write', __( 'The uploads folder cannot be written.', 'wp-open-builder' ), array( 'status' => 500 ) );
		}
		$about = self::inspect( $file );
		if ( is_wp_error( $about ) ) {
			wp_delete_file( self::folder() . "/$file.zip" );
			return $about;
		}
		return array( 'file' => $file ) + $about;
	}
}
