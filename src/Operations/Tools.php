<?php
/**
 * Bring, take and repair.
 *
 * @package WPOpenBuilder
 */

namespace WPOpenBuilder\Operations;

use WPOpenBuilder\Ai\Connection;
use WPOpenBuilder\Document\Store;
use WPOpenBuilder\Document\Revision;
use WPOpenBuilder\Import\Import;
use WPOpenBuilder\Import\Package;
use WPOpenBuilder\Install;
use WPOpenBuilder\Plugin;
use WPOpenBuilder\Settings;
use WPOpenBuilder\Styles\Sheet;

/**
 * Work on the whole site instead of on one page.
 */
final class Tools {

	/** Entries that one call changes, so it ends in time on any hosting. */
	private const BATCH = 200;

	/**
	 * Adds the operations.
	 */
	public static function register(): void {
		$admin = static fn(): bool => current_user_can( 'manage_options' );
		$text  = array( 'type' => 'string' );
		$flag  = static fn( string $about ): array => array(
			'type'        => 'boolean',
			'description' => $about,
		);
		$id    = array(
			'type'    => 'integer',
			'minimum' => 1,
		);
		Runner::add(
			'import-list',
			array(
				'label'       => __( 'Pages of other builders', 'wp-open-builder' ),
				'description' => 'Pages of this site made with Elementor or Divi, that import-run can convert.',
				'level'       => 'read',
				'can'         => static fn(): bool => current_user_can( 'edit_pages' ),
				'run'         => static fn(): array => array( 'entries' => Import::entries() ),
			)
		);
		Runner::add(
			'import-run',
			array(
				'label'        => __( 'Convert a page of another builder', 'wp-open-builder' ),
				'description'  => 'Converts a page made with Elementor or Divi into a new draft. The original stays as it is. Send "id" of an entry (see import-list), or "data" with the text of a file exported from Elementor or Divi. The answer lists one by one what could not be converted. With dry_run nothing is saved, only the report.',
				'level'        => 'draft',
				'input'        => array(
					'id'     => $id,
					'data'   => $text,
					'title'  => $text,
					'images' => $flag( 'Copy images of other sites to the library. Default: true.' ),
					'trust'  => $flag( 'The file is yours: keep its scripts. It has no effect for an AI.' ),
				),
				// After reading strangers, the address of an image can be a way to take data out.
				'sensitive'    => static fn( array $input ): bool => ( $input['images'] ?? true ) && Connection::current()?->is_cautious(),
				'can'          => static fn( array $input ): bool => current_user_can( 'edit_pages' ) && ( empty( $input['id'] ) || current_user_can( 'edit_post', (int) $input['id'] ) ),
				'destinations' => array( Import::class, 'destinations' ),
				'run'          => array( Import::class, 'run' ),
				/* translators: %s: title of a page. */
				'summary'      => static fn( array $input ): string => sprintf( __( 'Convert "%s"', 'wp-open-builder' ), empty( $input['id'] ) ? __( 'a file', 'wp-open-builder' ) : get_the_title( (int) $input['id'] ) ),
			)
		);

		Runner::add(
			'package-export',
			array(
				'label'       => __( 'Export the site or some pages', 'wp-open-builder' ),
				'description' => 'Makes a ZIP with pages, templates, popups, components, global design, menus and images. Without "ids" it takes everything made with Open Builder. The file is kept for one day. It has no submissions, users or keys.',
				'level'       => 'admin',
				'writes'      => false,
				'post'        => true,
				'input'       => array(
					'ids'     => array(
						'type'  => 'array',
						'items' => $id,
					),
					'title'   => $text,
					'private' => $flag( 'Keep the email and webhook addresses that the forms send to. Only for your own copies.' ),
				),
				'can'         => $admin,
				'run'         => array( Package::class, 'export' ),
			)
		);
		Runner::add(
			'package-inspect',
			array(
				'label'       => __( 'See what a package has', 'wp-open-builder' ),
				'description' => 'Lists what a package brings before installing it.',
				'level'       => 'admin',
				'writes'      => false,
				'untrusted'   => true,
				'input'       => array( 'file' => $text ),
				'required'    => array( 'file' ),
				'can'         => $admin,
				'run'         => static fn( array $input ): array|\WP_Error => Package::inspect( $input['file'] ),
			)
		);
		Runner::add(
			'package-install',
			array(
				'label'       => __( 'Install a package', 'wp-open-builder' ),
				'description' => 'Installs a package. Nothing that exists is overwritten, except the global design if "design" is replace. The whole installation can be undone.',
				'level'       => 'admin',
				'sensitive'   => true,
				'input'       => array(
					'file'    => $text,
					'publish' => $flag( 'Publish what was published on the original site. Otherwise everything arrives as a draft.' ),
					'home'    => $flag( 'Use its front page as the one of this site. Needs publish.' ),
					'design'  => array(
						'type'        => 'string',
						'enum'        => array( 'keep', 'replace' ),
						'description' => 'Whose colors, fonts and sizes win. Default: the ones of this site if someone already changed them.',
					),
					'trust'   => $flag( 'The package is yours: keep its scripts and where its forms send data. It has no effect for an AI.' ),
				),
				'required'    => array( 'file' ),
				'can'         => static fn(): bool => current_user_can( 'manage_options' ) && current_user_can( 'upload_files' ),
				'run'         => array( Package::class, 'install' ),
				'summary'     => static function ( array $input ): string {
					$about = Package::inspect( $input['file'] );
					/* translators: %s: name of the package. */
					return sprintf( __( 'Install the package "%s"', 'wp-open-builder' ), is_wp_error( $about ) ? $input['file'] : $about['title'] );
				},
			)
		);

		Runner::add(
			'url-replace',
			array(
				'label'       => __( 'Replace an address', 'wp-open-builder' ),
				'description' => 'Changes an address in everything made with Open Builder, for example after moving the site to another domain. If the answer has "more", call it again until it does not.',
				'level'       => 'admin',
				'sensitive'   => true,
				'input'       => array(
					'from' => array(
						'type'   => 'string',
						'format' => 'uri',
					),
					'to'   => array(
						'type'   => 'string',
						'format' => 'uri',
					),
				),
				'required'    => array( 'from', 'to' ),
				'can'         => $admin,
				'run'         => array( self::class, 'replace_url' ),
				/* translators: 1: address, 2: address. */
				'summary'     => static fn( array $input ): string => sprintf( __( 'Replace %1$s with %2$s', 'wp-open-builder' ), $input['from'], $input['to'] ),
			)
		);
		Runner::add(
			'system-status',
			array(
				'label'       => __( 'State of the system', 'wp-open-builder' ),
				'description' => 'Versions, limits of the server and known problems, to find out why something does not work.',
				'level'       => 'admin',
				'writes'      => false,
				'can'         => $admin,
				'run'         => array( self::class, 'status' ),
			)
		);
		Runner::add(
			'styles-rebuild',
			array(
				'label'       => __( 'Make the styles again', 'wp-open-builder' ),
				'description' => 'Forgets the CSS files of every page. They are made again on the next visit.',
				'level'       => 'admin',
				'can'         => $admin,
				'run'         => static function ( array $input, Context $context ): array {
					if ( ! $context->dry_run ) {
						delete_post_meta_by_key( '_wob_css' );
						Sheet::reset_design();
					}
					return array( 'done' => true );
				},
			)
		);
	}

	/**
	 * Changes an address everywhere.
	 *
	 * @param array   $input   Has from and to.
	 * @param Context $context Context.
	 * @return array|\WP_Error
	 */
	public static function replace_url( array $input, Context $context ): array|\WP_Error {
		global $wpdb;
		$from = untrailingslashit( esc_url_raw( $input['from'], array( 'http', 'https' ) ) );
		$to   = untrailingslashit( esc_url_raw( $input['to'], array( 'http', 'https' ) ) );
		if ( '' === $from || '' === $to || $from === $to || ! wp_parse_url( $from, PHP_URL_HOST ) ) {
			return new \WP_Error( 'bad_address', __( 'Write two different addresses, both starting with https:// or http://.', 'wp-open-builder' ), array( 'status' => 400 ) );
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$ids   = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT DISTINCT p.ID FROM {$wpdb->posts} p LEFT JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key IN ( '_wob_settings', '_wob_version' )
				WHERE p.post_type <> 'revision' AND ( ( p.post_content LIKE %s AND ( m.meta_key IS NOT NULL OR p.post_type LIKE %s ) ) OR ( m.meta_key = '_wob_settings' AND m.meta_value LIKE %s ) ) ORDER BY p.ID",
				'%' . $wpdb->esc_like( $from ) . '%',
				'wob\_%',
				'%' . $wpdb->esc_like( $from ) . '%'
			)
		);
		$done  = array();
		$undo  = array();
		$more  = false;
		$swap  = static fn( mixed $value ): mixed => is_string( $value ) ? Package::replace( $value, $from, $to ) : $value;
		foreach ( array_map( 'intval', $ids ) as $id ) {
			$content  = (string) get_post_field( 'post_content', $id, 'raw' );
			$settings = get_post_meta( $id, '_wob_settings', true );
			$next     = $swap( $content );
			$changed  = is_array( $settings ) ? map_deep( $settings, $swap ) : $settings;
			if ( $next === $content && $changed === $settings ) {
				continue;
			}
			if ( count( $done ) >= self::BATCH ) {
				$more = true;
				break;
			}
			$done[] = array(
				'id'    => $id,
				'title' => get_the_title( $id ),
				'type'  => get_post_type_object( (string) get_post_type( $id ) )->label ?? '',
			);
			if ( $context->dry_run ) {
				continue;
			}
			$photo = Undo::post( $id );
			Revision::claim( $id, null );
			if ( $changed !== $settings ) {
				update_post_meta( $id, '_wob_settings', wp_slash( $changed ) );
			}
			$saved = Store::without_kses(
				static fn() => wp_update_post(
					wp_slash(
						array(
							'ID'           => $id,
							'post_content' => $next,
						)
					),
					true
				)
			);
			if ( is_wp_error( $saved ) ) {
				return $saved;
			}
			Sheet::reset( $id );
			$undo[] = Undo::sealed( $photo );
		}
		if ( $undo ) {
			Sheet::reset_design();
			$context->undo = array(
				'kind'  => 'many',
				'items' => $undo,
			);
		}
		return array(
			'changed' => $done,
			'more'    => $more,
		);
	}

	/**
	 * State of the system.
	 */
	public static function status(): array {
		global $wpdb;
		$folder = wp_upload_dir( null, false );
		$theme  = wp_get_theme();
		$memory = wp_convert_hr_to_bytes( (string) ini_get( 'memory_limit' ) );
		$check  = static fn( string $label, string $value, bool $good, string $help = '' ): array => array(
			'label' => $label,
			'value' => $value,
			'good'  => $good,
			'help'  => $good ? '' : $help,
		);
		$zip    = class_exists( \ZipArchive::class );
		$writes = wp_is_writable( $folder['basedir'] );
		$cache  = (string) get_option( 'permalink_structure' );
		return array(
			'plugin'  => Plugin::version(),
			'checks'  => array(
				$check( 'WordPress', get_bloginfo( 'version' ), true ),
				$check( 'PHP', PHP_VERSION, true ),
				$check( __( 'Database', 'wp-open-builder' ), $wpdb->db_version(), Install::is_ready(), __( 'Your hosting did not let the plugin create its tables. Forms, activity and connections will not work. Ask your hosting to allow the user of the database to create tables.', 'wp-open-builder' ) ),
				$check( __( 'Memory', 'wp-open-builder' ), $memory > 0 ? (string) size_format( $memory ) : '∞', $memory <= 0 || $memory >= 128 * MB_IN_BYTES, __( 'Large pages can fail with less than 128 MB. Your hosting can raise it.', 'wp-open-builder' ) ),
				$check( __( 'Largest file you can upload', 'wp-open-builder' ), (string) size_format( wp_max_upload_size() ), wp_max_upload_size() >= 8 * MB_IN_BYTES, __( 'Large packages and videos will not fit. Your hosting can raise it.', 'wp-open-builder' ) ),
				$check( __( 'Uploads folder', 'wp-open-builder' ), $writes ? __( 'Can be written', 'wp-open-builder' ) : __( 'Cannot be written', 'wp-open-builder' ), $writes, __( 'Without it the styles go inside each page, which loads slower.', 'wp-open-builder' ) ),
				$check( __( 'ZIP files', 'wp-open-builder' ), $zip ? __( 'Yes', 'wp-open-builder' ) : __( 'No', 'wp-open-builder' ), $zip, __( 'Without the "zip" extension of PHP you cannot export or install packages.', 'wp-open-builder' ) ),
				$check( __( 'Friendly addresses', 'wp-open-builder' ), '' === $cache ? __( 'No', 'wp-open-builder' ) : __( 'Yes', 'wp-open-builder' ), '' !== $cache, __( 'Turn them on in Settings, Permalinks. The connection with an AI needs them.', 'wp-open-builder' ) ),
				$check( 'HTTPS', is_ssl() ? __( 'Yes', 'wp-open-builder' ) : __( 'No', 'wp-open-builder' ), is_ssl() || 'local' === wp_get_environment_type(), __( 'Claude and ChatGPT only connect to sites with HTTPS.', 'wp-open-builder' ) ),
			),
			'theme'   => $theme->get( 'Name' ) . ' ' . $theme->get( 'Version' ),
			'plugins' => array_values(
				array_filter(
					array_map(
						static function ( string $file ): string {
							$data = is_file( WP_PLUGIN_DIR . '/' . $file ) ? get_file_data( WP_PLUGIN_DIR . '/' . $file, array( 'Plugin Name', 'Version' ) ) : array();
							return trim( implode( ' ', $data ) );
						},
						(array) get_option( 'active_plugins', array() )
					)
				)
			),
			'ai'      => (bool) Settings::get( 'ai_enabled' ),
		);
	}
}
