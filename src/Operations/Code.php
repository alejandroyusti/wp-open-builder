<?php
/**
 * Advanced code.
 *
 * @package WPOpenBuilder
 */

namespace WPOpenBuilder\Operations;

use WPOpenBuilder\Ai\Untrusted;
use WPOpenBuilder\Code\Files;
use WPOpenBuilder\Code\Snippets;

/**
 * Off until an administrator turns it on, and every change that an AI asks for waits for a person.
 */
final class Code {

	/**
	 * Adds the operations.
	 */
	public static function register(): void {
		$text = array( 'type' => 'string' );
		$id   = array(
			'type'    => 'integer',
			'minimum' => 1,
		);
		$file = array(
			'type'        => 'string',
			'description' => 'Path inside wp-content, for example "themes/my-theme/functions.php".',
		);
		Runner::add(
			'snippet-list',
			array(
				'label'       => __( 'Pieces of code', 'wp-open-builder' ),
				'description' => 'Pieces of PHP, JavaScript, CSS or HTML that run on the whole site, with the error of the ones that were turned off for breaking it.',
				'level'       => 'admin',
				'writes'      => false,
				'can'         => static fn(): bool => Snippets::can( 'js' ),
				'run'         => static function ( array $input, Context $context ): array|\WP_Error {
					$closed = Snippets::closed();
					if ( $closed ) {
						return $closed;
					}
					$all        = Snippets::all();
					$connection = $context->connection;
					foreach ( $all as $at => $one ) {
						if ( $connection && '' !== $one['error'] ) {
							// PHP repeats in its messages what a visitor sent.
							$connection->become_cautious();
							$all[ $at ]['error'] = Untrusted::wrap( 'code_error', array( $one['error'] ) );
						}
					}
					return array( 'snippets' => $all );
				},
			)
		);
		Runner::add(
			'snippet-save',
			array(
				'label'       => __( 'Save a piece of code', 'wp-open-builder' ),
				'description' => 'Creates or changes a piece of code that runs on the whole site. Places: php everywhere, site or admin; js footer or head; css head; html footer, head or body. "include" has the same conditions as templates (all, front_page, singular:page, post:12…). PHP is checked, and is turned off on its own if it breaks the site. Use it only when elements, classes and settings are not enough.',
				'level'       => 'admin',
				'sensitive'   => true,
				'input'       => array(
					'id'      => $id,
					'title'   => $text,
					'kind'    => array(
						'type' => 'string',
						'enum' => array_keys( Snippets::PLACES ),
					),
					'place'   => $text,
					'include' => array(
						'type'  => 'array',
						'items' => $text,
					),
					'code'    => $text,
					'active'  => array( 'type' => 'boolean' ),
				),
				'can'         => static fn( array $input ): bool => Snippets::can( $input['kind'] ?? ( Snippets::read( (int) ( $input['id'] ?? 0 ) )['kind'] ?? 'php' ) ) && ( empty( $input['id'] ) || Snippets::can( Snippets::read( (int) $input['id'] )['kind'] ?? 'php' ) ),
				'run'         => array( self::class, 'save' ),
				/* translators: %s: name of the piece of code. */
				'summary'     => static fn( array $input ): string => sprintf( __( 'Save the code "%s"', 'wp-open-builder' ), $input['title'] ?? Snippets::read( (int) ( $input['id'] ?? 0 ) )['title'] ?? '' ),
			)
		);
		Runner::add(
			'snippet-delete',
			array(
				'label'       => __( 'Delete a piece of code', 'wp-open-builder' ),
				'description' => 'Turns off a piece of code and sends it to the trash.',
				'level'       => 'admin',
				'sensitive'   => true,
				'input'       => array( 'id' => $id ),
				'required'    => array( 'id' ),
				'can'         => static fn(): bool => Snippets::can( 'js' ),
				'run'         => static function ( array $input, Context $context ): array|\WP_Error {
					$before = Snippets::read( $input['id'] );
					if ( ! $before ) {
						return new \WP_Error( 'missing', __( 'That piece of code does not exist.', 'wp-open-builder' ), array( 'status' => 404 ) );
					}
					if ( ! $context->dry_run ) {
						Snippets::trash( $input['id'] );
						$context->undo = array(
							'kind'   => 'snippet',
							'id'     => $input['id'],
							'before' => $before,
						);
					}
					return array( 'deleted' => $input['id'] );
				},
				/* translators: %s: name of the piece of code. */
				'summary'     => static fn( array $input ): string => sprintf( __( 'Delete the code "%s"', 'wp-open-builder' ), Snippets::read( $input['id'] )['title'] ?? $input['id'] ),
			)
		);

		Runner::add(
			'file-list',
			array(
				'label'       => __( 'Files of themes and plugins', 'wp-open-builder' ),
				'description' => 'Files that can be read or changed. Without "folder" it lists the themes and plugins.',
				'level'       => 'admin',
				'writes'      => false,
				'input'       => array( 'folder' => $text ),
				'can'         => static fn(): bool => Snippets::can(),
				'run'         => static fn( array $input ): array|\WP_Error => Snippets::closed() ?? Files::all( $input['folder'] ?? '' ),
			)
		);
		Runner::add(
			'file-read',
			array(
				'label'       => __( 'Read a file', 'wp-open-builder' ),
				'description' => 'Text of a file of a theme or a plugin.',
				'level'       => 'admin',
				'writes'      => false,
				'input'       => array( 'file' => $file ),
				'required'    => array( 'file' ),
				'can'         => static fn( array $input ): bool => Files::can( $input['file'] ),
				'run'         => static fn( array $input ): array|\WP_Error => Snippets::closed() ?? Files::read( $input['file'] ),
			)
		);
		Runner::add(
			'file-write',
			array(
				'label'       => __( 'Change a file', 'wp-open-builder' ),
				'description' => 'Creates or replaces a file of a theme or a plugin. WordPress visits the site afterwards and goes back if it broke. An update of the theme or the plugin erases these changes: prefer a child theme or snippet-save.',
				'level'       => 'admin',
				'sensitive'   => true,
				'input'       => array(
					'file' => $file,
					'code' => $text,
				),
				'required'    => array( 'file', 'code' ),
				'can'         => static fn( array $input ): bool => Files::can( $input['file'] ),
				'run'         => static function ( array $input, Context $context ): array|\WP_Error {
					$done = Snippets::closed() ?? Files::write( $input['file'], $input['code'], $context->dry_run );
					if ( is_wp_error( $done ) ) {
						return $done;
					}
					$context->undo = array( 'kind' => 'code_file' ) + $done;
					return array(
						'file' => $input['file'],
						'new'  => null === $done['before'],
					);
				},
				/* translators: %s: path of a file. */
				'summary'     => static fn( array $input ): string => sprintf( __( 'Change the file %s', 'wp-open-builder' ), $input['file'] ),
			)
		);
	}

	/**
	 * Saves a piece of code.
	 *
	 * @param array   $input   Input.
	 * @param Context $context Context.
	 * @return array|\WP_Error
	 */
	public static function save( array $input, Context $context ): array|\WP_Error {
		$closed = Snippets::closed();
		$id     = (int) ( $input['id'] ?? 0 );
		$before = $id ? Snippets::read( $id ) : array();
		if ( $closed || ( $id && ! $before ) ) {
			return $closed ?? new \WP_Error( 'missing', __( 'That piece of code does not exist.', 'wp-open-builder' ), array( 'status' => 404 ) );
		}
		$kind = $input['kind'] ?? $before['kind'] ?? 'js';
		$data = array_merge(
			array(
				'title'   => __( 'Code', 'wp-open-builder' ),
				'code'    => '',
				'include' => array( 'all' ),
				'active'  => false,
			),
			$before,
			array_diff_key( $input, array( 'id' => 1 ) ),
			array(
				'kind'  => $kind,
				'error' => '',
			)
		);
		if ( ! isset( $input['place'] ) && ( ! $before || $before['kind'] !== $kind ) ) {
			$data['place'] = Snippets::PLACES[ $kind ][0];
		}
		$data['title'] = sanitize_text_field( $data['title'] );
		$bad           = Snippets::check( $data );
		if ( $bad ) {
			return $bad;
		}
		if ( $context->dry_run ) {
			return array( 'valid' => true );
		}
		$saved = Snippets::save( $id, $data );
		if ( ! is_wp_error( $saved ) ) {
			$context->undo = array(
				'kind'   => 'snippet',
				'id'     => $saved['id'],
				'before' => $before,
			);
		}
		return $saved;
	}
}
