<?php
/**
 * Operations over the normal content of WordPress: entries, media, terms, menus and comments.
 *
 * @package WPOpenBuilder
 */

namespace WPOpenBuilder\Operations;

use WPOpenBuilder\Ai\Connection;
use WPOpenBuilder\Ai\Untrusted;
use WPOpenBuilder\Document\Revision;
use WPOpenBuilder\Document\Store;
use WPOpenBuilder\Elements\Registry;
use WPOpenBuilder\Elements\Sanitizer;
use WPOpenBuilder\Net;

/**
 * What an AI writes here goes through the same filter as the text of a user without special permissions.
 */
final class Content {

	private const PUBLIC = array( 'publish', 'future', 'private' );

	private const MAX_FILE = 20 * MB_IN_BYTES;

	/**
	 * Adds the operations.
	 */
	public static function register(): void {
		$int  = array( 'type' => 'integer' );
		$text = array( 'type' => 'string' );
		$list = array(
			'type'  => 'array',
			'items' => $text,
		);
		$page = array(
			'page'     => $int,
			'per_page' => array(
				'type'    => 'integer',
				'minimum' => 1,
				'maximum' => 100,
				'default' => 20,
			),
		);
		$entry = static fn( array $input ): int => (int) ( $input['id'] ?? 0 );

		Runner::add(
			'content-list',
			array(
				'label'       => __( 'Entries and pages', 'wp-open-builder' ),
				'description' => 'Finds entries, pages, products and any other type of content. "builder" tells whether it is a document of the builder: read those with document-get and the others with content-get.',
				'level'       => 'read',
				'tool'        => true,
				'input'       => $page + array(
					'type'   => array(
						'type'    => 'string',
						'default' => 'any',
					),
					'search' => $text,
					'status' => array(
						'type'    => 'string',
						'default' => 'any',
					),
					'terms'  => array(
						'type'        => 'object',
						'description' => 'For example {"category": ["news"]}.',
					),
				),
				'can'         => static fn(): bool => current_user_can( 'edit_posts' ),
				'run'         => array( self::class, 'all' ),
			)
		);
		Runner::add(
			'content-get',
			array(
				'label'       => __( 'Read an entry', 'wp-open-builder' ),
				'description' => 'Reads an entry that was not made with the builder: content in blocks or HTML, categories, tags and custom fields.',
				'level'       => 'read',
				'tool'        => true,
				'input'       => array( 'id' => $int ),
				'required'    => array( 'id' ),
				'can'         => static fn( array $input ): bool => self::allowed_type( (string) get_post_type( $entry( $input ) ) ) && current_user_can( 'edit_post', $entry( $input ) ),
				'run'         => static fn( array $input ): array => self::get( $entry( $input ) ),
			)
		);
		Runner::add(
			'content-save',
			array(
				'label'       => __( 'Write an entry', 'wp-open-builder' ),
				'description' => 'Creates or changes an entry with normal text: HTML or WordPress blocks. For a designed page use document-create. Without "id" it creates a draft. To change the content of an existing entry send the "rev" from content-get.',
				'level'       => static fn( array $input ): string => in_array( get_post_status( $entry( $input ) ), self::PUBLIC, true ) || in_array( $input['status'] ?? '', self::PUBLIC, true ) ? 'publish' : 'draft',
				'tool'        => true,
				'input'       => array(
					'id'             => $int,
					'rev'            => $text,
					'type'           => array(
						'type'    => 'string',
						'default' => 'post',
					),
					'title'          => $text,
					'content'        => $text,
					'excerpt'        => $text,
					'slug'           => $text,
					'status'         => array(
						'type' => 'string',
						'enum' => array( 'draft', 'pending', 'private', 'publish', 'future' ),
					),
					'date'           => array(
						'type'        => 'string',
						'description' => 'Local date, needed for the status "future".',
					),
					'parent'         => $int,
					'thumbnail'      => $int,
					'comments'       => array( 'type' => 'boolean' ),
					'terms'          => array(
						'type'        => 'object',
						'description' => 'Replaces the terms of each taxonomy: {"category": ["news"], "post_tag": ["summer"]}. Use slugs or ids that exist, see term-list.',
					),
					'fields'         => array(
						'type'        => 'object',
						'description' => 'Custom fields. null removes one.',
					),
				),
				'can'         => array( self::class, 'can_save' ),
				'run'         => array( self::class, 'save' ),
				'summary'     => static fn( array $input ): string => empty( $input['id'] )
					/* translators: %s: title. */
					? sprintf( __( 'Create the entry "%s"', 'wp-open-builder' ), $input['title'] ?? '' )
					/* translators: %s: title. */
					: sprintf( __( 'Change the entry "%s"', 'wp-open-builder' ), get_the_title( (int) $input['id'] ) ),
			)
		);
		Runner::add(
			'content-trash',
			array(
				'label'       => __( 'Move to the trash', 'wp-open-builder' ),
				'description' => 'Moves an entry, page, template, component or popup to the trash. It can be undone. Nothing is deleted for ever from here.',
				'level'       => static fn( array $input ): string => in_array( get_post_status( $entry( $input ) ), self::PUBLIC, true ) ? 'publish' : 'draft',
				'sensitive'   => true,
				'input'       => array( 'id' => $int ),
				'required'    => array( 'id' ),
				'can'         => static fn( array $input ): bool => ( self::allowed_type( (string) get_post_type( $entry( $input ) ) ) || \WPOpenBuilder\Access::can_edit( $entry( $input ) ) ) && current_user_can( 'delete_post', $entry( $input ) ),
				'run'         => static function ( array $input, Context $context ) use ( $entry ): array|\WP_Error {
					$id = $entry( $input );
					if ( ! EMPTY_TRASH_DAYS ) {
						return new \WP_Error( 'no_trash', __( 'This site has the trash turned off, so this would delete it for ever. A person can do it from WordPress.', 'wp-open-builder' ), array( 'status' => 400 ) );
					}
					$context->undo = array(
						'kind'   => 'trashed',
						'id'     => $id,
						'status' => get_post_status( $id ),
					);
					if ( ! $context->dry_run ) {
						wp_trash_post( $id );
					}
					return array(
						'id'    => $id,
						'title' => get_the_title( $id ),
					);
				},
				/* translators: %s: title. */
				'summary'     => static fn( array $input ): string => sprintf( __( 'Move "%s" to the trash', 'wp-open-builder' ), get_the_title( $entry( $input ) ) ),
			)
		);
		Runner::add(
			'media-list',
			array(
				'label'       => __( 'Images and files', 'wp-open-builder' ),
				'description' => 'Finds files of the media library.',
				'level'       => 'read',
				'tool'        => true,
				'input'       => $page + array(
					'search' => $text,
					'type'   => array(
						'type'        => 'string',
						'description' => 'image, video, audio or application.',
					),
				),
				'can'         => static fn(): bool => current_user_can( 'upload_files' ),
				'run'         => static function ( array $input ): array {
					$query = new \WP_Query(
						array(
							'post_type'      => 'attachment',
							'post_status'    => 'inherit',
							's'              => $input['search'] ?? '',
							'post_mime_type' => $input['type'] ?? '',
							'fields'         => 'ids',
							'posts_per_page' => $input['per_page'] ?? 20,
							'paged'          => max( 1, $input['page'] ?? 1 ),
						)
					);
					return array(
						'media' => array_map( array( self::class, 'file' ), wp_parse_id_list( (array) $query->posts ) ),
						'total' => $query->found_posts,
					);
				},
			)
		);
		Runner::add(
			'media-upload',
			array(
				'label'       => __( 'Add an image or file', 'wp-open-builder' ),
				'description' => 'Adds a file to the media library from a public address or from base64 data. Describe the image in "alt" for people who cannot see it.',
				'level'       => 'draft',
				'tool'        => true,
				'input'       => array(
					'url'      => $text,
					'data'     => array(
						'type'        => 'string',
						'description' => 'File in base64. Needs filename.',
					),
					'filename' => $text,
					'title'    => $text,
					'alt'      => $text,
					'caption'  => $text,
				),
				// After reading strangers, an address can be a way to take data out.
				'sensitive'   => static fn( array $input ): bool => isset( $input['url'] ) && Connection::current()?->is_cautious(),
				'can'         => static fn(): bool => current_user_can( 'upload_files' ),
				'run'         => array( self::class, 'upload' ),
				/* translators: %s: name or address of a file. */
				'summary'     => static fn( array $input ): string => sprintf( __( 'Add the file "%s"', 'wp-open-builder' ), $input['filename'] ?? $input['url'] ?? '' ),
			)
		);
		Runner::add(
			'media-edit',
			array(
				'label'       => __( 'Describe an image', 'wp-open-builder' ),
				'description' => 'Changes the title, description for people who cannot see it (alt) and caption of a file.',
				'level'       => 'draft',
				'input'       => array(
					'id'      => $int,
					'title'   => $text,
					'alt'     => $text,
					'caption' => $text,
				),
				'required'    => array( 'id' ),
				'can'         => static fn( array $input ): bool => 'attachment' === get_post_type( $entry( $input ) ) && current_user_can( 'edit_post', $entry( $input ) ),
				'run'         => static function ( array $input, Context $context ) use ( $entry ): array {
					$undo                                     = Undo::post( $entry( $input ) );
					$undo['meta']['_wp_attachment_image_alt'] = get_post_meta( $entry( $input ), '_wp_attachment_image_alt', true );
					$context->undo                            = $undo;
					if ( ! $context->dry_run ) {
						self::describe( $entry( $input ), $input );
					}
					return self::file( $entry( $input ) );
				},
			)
		);
		Runner::add(
			'term-list',
			array(
				'label'       => __( 'Categories and tags', 'wp-open-builder' ),
				'description' => 'Lists the terms of a taxonomy: category, post_tag, product_cat or any other.',
				'level'       => 'read',
				'tool'        => true,
				'input'       => array(
					'taxonomy' => array(
						'type'    => 'string',
						'default' => 'category',
					),
					'search'   => $text,
				),
				'can'         => static fn(): bool => current_user_can( 'edit_posts' ),
				'run'         => static function ( array $input ): array|\WP_Error {
					$terms = get_terms(
						array(
							'taxonomy'   => $input['taxonomy'] ?? 'category',
							'search'     => $input['search'] ?? '',
							'hide_empty' => false,
							'number'     => 500,
						)
					);
					return is_wp_error( $terms ) ? $terms : array( 'terms' => array_map( array( self::class, 'term' ), array_values( (array) $terms ) ) );
				},
			)
		);
		Runner::add(
			'term-save',
			array(
				'label'       => __( 'Write a category or tag', 'wp-open-builder' ),
				'description' => 'Creates or changes a term. Without "id" it creates one.',
				'level'       => 'publish',
				'tool'        => true,
				'input'       => array(
					'id'          => $int,
					'taxonomy'    => $text,
					'name'        => $text,
					'slug'        => $text,
					'description' => $text,
					'parent'      => $int,
				),
				'required'    => array( 'taxonomy' ),
				'can'         => static function ( array $input ): bool {
					$taxonomy = get_taxonomy( $input['taxonomy'] ?? '' );
					return $taxonomy && $taxonomy->show_ui && 'nav_menu' !== $taxonomy->name && current_user_can( empty( $input['id'] ) ? $taxonomy->cap->manage_terms : $taxonomy->cap->edit_terms );
				},
				'run'         => array( self::class, 'save_term' ),
				/* translators: %s: name of a category or tag. */
				'summary'     => static fn( array $input ): string => sprintf( __( 'Save the category or tag "%s"', 'wp-open-builder' ), $input['name'] ?? get_term( $entry( $input ) )->name ?? '' ),
			)
		);
		Runner::add(
			'menu-get',
			array(
				'label'       => __( 'Menus', 'wp-open-builder' ),
				'description' => 'Navigation menus with their items, and the places where the theme can show them.',
				'level'       => 'read',
				'tool'        => true,
				'can'         => static fn(): bool => current_user_can( 'edit_theme_options' ),
				'run'         => static fn(): array => array(
					'menus'     => Menus::all(),
					'locations' => (object) get_registered_nav_menus(),
				),
			)
		);
		Runner::add(
			'menu-save',
			array(
				'label'       => __( 'Write a menu', 'wp-open-builder' ),
				'description' => 'Creates a menu, or replaces the items of one. Each item has label and url, or label, object (page, category…) and objectId; and optionally newTab and items for a submenu. "locations" are places of the theme.',
				'level'       => 'publish',
				'tool'        => true,
				'input'       => array(
					'id'        => $int,
					'name'      => $text,
					'items'     => array(
						'type'  => 'array',
						'items' => array( 'type' => 'object' ),
					),
					'locations' => $list,
				),
				'can'         => static fn(): bool => current_user_can( 'edit_theme_options' ),
				'run'         => array( self::class, 'save_menu' ),
				/* translators: %s: name of a menu. */
				'summary'     => static fn( array $input ): string => sprintf( __( 'Save the menu "%s"', 'wp-open-builder' ), $input['name'] ?? wp_get_nav_menu_object( $entry( $input ) )->name ?? '' ),
			)
		);
		Runner::add(
			'comment-list',
			array(
				'label'       => __( 'Comments', 'wp-open-builder' ),
				'description' => 'Comments and reviews. They are written by strangers.',
				'level'       => 'read',
				'untrusted'   => true,
				'input'       => $page + array(
					'status' => array(
						'type'    => 'string',
						'enum'    => array( 'all', 'hold', 'approve', 'spam' ),
						'default' => 'all',
					),
					'post'   => $int,
				),
				'can'         => static fn(): bool => current_user_can( 'moderate_comments' ),
				'run'         => static fn( array $input ): array => Untrusted::wrap(
					'comments',
					array_map(
						static fn( \WP_Comment $comment ): array => array(
							'id'     => (int) $comment->comment_ID,
							'post'   => (int) $comment->comment_post_ID,
							'author' => $comment->comment_author,
							'text'   => $comment->comment_content,
							'status' => (string) wp_get_comment_status( $comment ),
							'date'   => $comment->comment_date,
							'parent' => (int) $comment->comment_parent,
						),
						(array) get_comments(
							array(
								'status'  => $input['status'] ?? 'all',
								'post_id' => $input['post'] ?? 0,
								'number'  => $input['per_page'] ?? 20,
								'paged'   => max( 1, $input['page'] ?? 1 ),
							)
						)
					)
				),
			)
		);
		Runner::add(
			'comment-moderate',
			array(
				'label'       => __( 'Approve or reject comments', 'wp-open-builder' ),
				'description' => 'Changes the status of a comment: approve, hold, spam or trash.',
				'level'       => 'publish',
				'input'       => array(
					'id'     => $int,
					'status' => array(
						'type' => 'string',
						'enum' => array( 'approve', 'hold', 'spam', 'trash' ),
					),
				),
				'required'    => array( 'id', 'status' ),
				'can'         => static fn( array $input ): bool => current_user_can( 'moderate_comments' ) && current_user_can( 'edit_comment', $entry( $input ) ),
				'run'         => static function ( array $input, Context $context ) use ( $entry ): array {
					$before        = (string) wp_get_comment_status( $entry( $input ) );
					$context->undo = array(
						'kind'   => 'comment',
						'id'     => $entry( $input ),
						'status' => array(
							'approved'   => 'approve',
							'unapproved' => 'hold',
						)[ $before ] ?? $before,
					);
					if ( ! $context->dry_run ) {
						wp_set_comment_status( $entry( $input ), $input['status'] );
					}
					return array( 'id' => $entry( $input ) );
				},
			)
		);
		Runner::add(
			'comment-reply',
			array(
				'label'       => __( 'Answer a comment', 'wp-open-builder' ),
				'description' => 'Publishes an answer signed by the user of this connection.',
				'level'       => 'publish',
				'input'       => array(
					'id'   => $int,
					'text' => $text,
				),
				'required'    => array( 'id', 'text' ),
				'can'         => static fn( array $input ): bool => current_user_can( 'edit_comment', $entry( $input ) ),
				'run'         => static function ( array $input, Context $context ) use ( $entry ): array {
					$comment = get_comment( $entry( $input ) );
					if ( $context->dry_run || ! $comment ) {
						return array();
					}
					$user = wp_get_current_user();
					$id   = wp_insert_comment(
						wp_slash(
							array(
								'comment_post_ID'      => (int) $comment->comment_post_ID,
								'comment_parent'       => (int) $comment->comment_ID,
								'comment_content'      => wp_kses( $input['text'], 'comment' ),
								'user_id'              => $user->ID,
								'comment_author'       => $user->display_name,
								'comment_author_email' => $user->user_email,
								'comment_approved'     => 1,
							)
						)
					);
					$context->undo = array(
						'kind'   => 'comment',
						'id'     => (int) $id,
						'status' => 'trash',
					);
					return array( 'id' => (int) $id );
				},
			)
		);
		if ( class_exists( 'WooCommerce' ) ) {
			Products::register();
		}
	}

	/**
	 * Whether these operations can touch a type of content.
	 *
	 * @param string $type Type.
	 */
	private static function allowed_type( string $type ): bool {
		$object = get_post_type_object( $type );
		return $object && $object->public && 'attachment' !== $type && ! in_array( $type, Store::OWN_TYPES, true );
	}

	/**
	 * Searches entries.
	 *
	 * @param array $input Input.
	 */
	public static function all( array $input ): array {
		$types = array_values( array_filter( get_post_types( array( 'public' => true ) ), array( self::class, 'allowed_type' ) ) );
		$own   = 'any' !== $input['type'] && in_array( $input['type'], Store::OWN_TYPES, true ) && \WPOpenBuilder\Access::can_design();
		$args  = array(
			'post_type'      => 'any' === $input['type'] ? $types : ( $own ? array( $input['type'] ) : array_values( array_intersect( $types, array( $input['type'] ) ) ) ),
			'post_status'    => 'any' === $input['status'] ? array( 'publish', 'future', 'draft', 'pending', 'private' ) : $input['status'],
			's'              => $input['search'] ?? '',
			'posts_per_page' => $input['per_page'],
			'paged'          => max( 1, $input['page'] ?? 1 ),
			'orderby'        => 'modified',
			'perm'           => 'editable',
			'fields'         => 'ids',
		);
		foreach ( (array) ( $input['terms'] ?? array() ) as $taxonomy => $slugs ) {
			$args['tax_query'][] = array(
				'taxonomy' => $taxonomy,
				'field'    => 'slug',
				'terms'    => (array) $slugs,
			);
		}
		if ( ! $args['post_type'] ) {
			return array(
				'entries' => array(),
				'total'   => 0,
			);
		}
		$query = new \WP_Query( $args );
		return array(
			'entries' => array_map(
				static fn( int $id ): array => array_diff_key( Documents::about( $id ), array_flip( array( 'excerpt', 'thumbnail' ) ) ) + array(
					'author'   => get_the_author_meta( 'display_name', (int) get_post_field( 'post_author', $id ) ),
					'modified' => (string) get_post_modified_time( 'c', false, $id ),
				) + ( $own ? array( 'place' => (object) array_intersect_key( (array) get_post_meta( $id, '_wob_settings', true ), array_flip( array( 'template', 'popup' ) ) ) ) : array() ),
				wp_parse_id_list( (array) $query->posts )
			),
			'total'   => $query->found_posts,
		);
	}

	/**
	 * Reads one entry.
	 *
	 * @param int $id Entry.
	 */
	private static function get( int $id ): array {
		$post = get_post( $id );
		if ( ! $post ) {
			return array();
		}
		$terms = array();
		foreach ( get_object_taxonomies( $post->post_type, 'objects' ) as $taxonomy ) {
			if ( $taxonomy->show_ui ) {
				$terms[ $taxonomy->name ] = wp_get_object_terms( $id, $taxonomy->name, array( 'fields' => 'slugs' ) );
			}
		}
		$fields = array();
		foreach ( (array) get_post_custom_keys( $id ) as $key ) {
			if ( ! is_protected_meta( (string) $key, 'post' ) ) {
				$fields[ $key ] = get_post_meta( $id, $key, true );
			}
		}
		return Documents::about( $id ) + array(
			'rev'      => Revision::token( $id ),
			'parent'   => $post->post_parent,
			'comments' => 'open' === $post->comment_status,
			'terms'    => (object) $terms,
			'fields'   => (object) \WPOpenBuilder\Ai\Mask::input( $fields ),
			'content'  => Store::is_document( $id ) ? '' : $post->post_content,
		) + ( Store::is_document( $id ) ? array( 'note' => 'This entry was made with the builder: read it with document-get.' ) : array() );
	}

	/**
	 * Whether the user can write this entry, and leave it in that status.
	 *
	 * @param array $input Input.
	 */
	public static function can_save( array $input ): bool {
		$id   = (int) ( $input['id'] ?? 0 );
		$type = get_post_type_object( $id ? (string) get_post_type( $id ) : ( $input['type'] ?? 'post' ) );
		if ( ! $type || ! self::allowed_type( $type->name ) || ! current_user_can( $id ? 'edit_post' : $type->cap->create_posts, ...( $id ? array( $id ) : array() ) ) ) {
			return false;
		}
		return ! in_array( $input['status'] ?? '', self::PUBLIC, true ) || get_post_status( $id ) === $input['status'] || current_user_can( $type->cap->publish_posts );
	}

	/**
	 * Creates or changes an entry.
	 *
	 * @param array   $input   Input.
	 * @param Context $context Context.
	 * @return array|\WP_Error
	 */
	public static function save( array $input, Context $context ): array|\WP_Error {
		$id   = (int) ( $input['id'] ?? 0 );
		$type = $id ? (string) get_post_type( $id ) : $input['type'];
		if ( isset( $input['content'] ) ) {
			if ( $id && Store::is_document( $id ) ) {
				return new \WP_Error( 'use_document_tools', 'This entry was made with the builder. Change it with document-edit or document-write.', array( 'status' => 400 ) );
			}
			if ( $context->strict() ) {
				$input['content'] = Sanitizer::html( $input['content'] );
			}
			// The elements of the builder have their own door, with its own checks. Cleaning can join the name of one, so it goes first.
			if ( preg_match( '#' . Registry::pattern() . '#', $input['content'] ) ) {
				return new \WP_Error( 'use_document_tools', 'Elements of the builder are written with document-create, not as blocks in the content.', array( 'status' => 400 ) );
			}
			if ( $id && empty( $input['rev'] ) ) {
				return new \WP_Error( 'missing_rev', 'To change the content send the "rev" that came with content-get.', array( 'status' => 400 ) );
			}
		}
		if ( 'future' === ( $input['status'] ?? '' ) && strtotime( $input['date'] ?? '' ) <= strtotime( current_time( 'mysql' ) ) ) {
			return new \WP_Error( 'missing_date', __( 'Choose a date in the future.', 'wp-open-builder' ), array( 'status' => 400 ) );
		}
		$terms = self::find_terms( (array) ( $input['terms'] ?? array() ), $type, $context );
		$data  = array_filter(
			array(
				'post_title'     => isset( $input['title'] ) ? sanitize_text_field( $input['title'] ) : null,
				'post_content'   => $input['content'] ?? null,
				'post_excerpt'   => isset( $input['excerpt'] ) ? sanitize_textarea_field( $input['excerpt'] ) : null,
				'post_name'      => isset( $input['slug'] ) ? sanitize_title( $input['slug'] ) : null,
				'post_status'    => $input['status'] ?? ( $id ? null : 'draft' ),
				'post_date'      => isset( $input['date'] ) && strtotime( $input['date'] ) ? gmdate( 'Y-m-d H:i:s', (int) strtotime( $input['date'] ) ) : null,
				'post_parent'    => $input['parent'] ?? null,
				'comment_status' => isset( $input['comments'] ) ? ( $input['comments'] ? 'open' : 'closed' ) : null,
			),
			static fn( $value ): bool => null !== $value
		);
		if ( isset( $data['post_date'] ) ) {
			$data['post_date_gmt'] = get_gmt_from_date( $data['post_date'] );
			$data['edit_date']     = true;
		}
		if ( $context->dry_run ) {
			return $id ? Documents::about( $id ) : array( 'title' => $data['post_title'] ?? '' );
		}
		$undo = $id ? Undo::post( $id ) : array();
		if ( $id ) {
			$claimed = Revision::claim( $id, empty( $input['rev'] ) ? null : $input['rev'] );
			if ( is_wp_error( $claimed ) ) {
				return $claimed;
			}
		}
		$insert = static fn(): int|\WP_Error => wp_insert_post( wp_slash( $id ? array( 'ID' => $id ) + $data + get_post( $id, ARRAY_A ) : $data + array( 'post_type' => $type ) ), true );
		// What the AI wrote is already clean, and what a person wrote before stays as it was.
		$saved = $context->strict() ? Store::without_kses( $insert ) : $insert();
		if ( is_wp_error( $saved ) ) {
			return $saved;
		}
		foreach ( $terms as $taxonomy => $ids ) {
			wp_set_object_terms( $saved, $ids, $taxonomy );
		}
		if ( isset( $input['thumbnail'] ) ) {
			$input['thumbnail'] ? set_post_thumbnail( $saved, $input['thumbnail'] ) : delete_post_thumbnail( $saved );
		}
		foreach ( (array) ( $input['fields'] ?? array() ) as $key => $value ) {
			$key = (string) $key;
			if ( is_protected_meta( $key, 'post' ) || ! current_user_can( 'edit_post_meta', $saved, $key ) ) {
				$context->issues[] = array(
					'code'    => 'field_not_allowed',
					'message' => "The field \"$key\" is internal and was not changed.",
				);
				continue;
			}
			if ( $id ) {
				$undo['meta'][ $key ] = get_post_meta( $id, $key, true );
			}
			if ( null === $value ) {
				delete_post_meta( $saved, $key );
			} else {
				update_post_meta( $saved, $key, wp_slash( map_deep( $value, static fn( $leaf ) => is_string( $leaf ) ? wp_kses_post( $leaf ) : $leaf ) ) );
			}
		}
		$context->undo = $id ? Undo::sealed( $undo ) : array(
			'kind' => 'created',
			'id'   => $saved,
		);
		return Documents::about( $saved ) + array( 'rev' => Revision::token( $saved ) );
	}

	/**
	 * Ids of the terms that exist and that the user can assign.
	 *
	 * @param array   $wanted  Slugs or ids by taxonomy.
	 * @param string  $type    Type of content.
	 * @param Context $context Receives the ones that do not exist.
	 */
	private static function find_terms( array $wanted, string $type, Context $context ): array {
		$out = array();
		foreach ( $wanted as $name => $values ) {
			$taxonomy = get_taxonomy( (string) $name );
			if ( ! $taxonomy || ! is_object_in_taxonomy( $type, $taxonomy->name ) || ! current_user_can( $taxonomy->cap->assign_terms ) ) {
				$context->issues[] = array(
					'code'    => 'taxonomy_not_allowed',
					'message' => "\"$name\" does not apply to this type of content.",
				);
				continue;
			}
			$out[ $taxonomy->name ] = array();
			foreach ( (array) $values as $value ) {
				$term = is_int( $value ) ? get_term( $value, $taxonomy->name ) : get_term_by( 'slug', sanitize_title( (string) $value ), $taxonomy->name );
				if ( $term instanceof \WP_Term ) {
					$out[ $taxonomy->name ][] = $term->term_id;
				} else {
					$context->issues[] = array(
						'code'    => 'term_not_found',
						'message' => "\"$value\" does not exist in $name. Create it with term-save.",
					);
				}
			}
		}
		return $out;
	}

	/**
	 * Data of a file.
	 *
	 * @param int $id File.
	 */
	private static function file( int $id ): array {
		$meta = wp_get_attachment_metadata( $id );
		return array(
			'id'       => $id,
			'title'    => get_the_title( $id ),
			'url'      => (string) wp_get_attachment_url( $id ),
			'type'     => (string) get_post_mime_type( $id ),
			'alt'      => (string) get_post_meta( $id, '_wp_attachment_image_alt', true ),
			'caption'  => (string) wp_get_attachment_caption( $id ),
			'width'    => (int) ( $meta['width'] ?? 0 ),
			'height'   => (int) ( $meta['height'] ?? 0 ),
			'filename' => wp_basename( (string) get_attached_file( $id ) ),
		);
	}

	/**
	 * Writes the texts of a file.
	 *
	 * @param int   $id    File.
	 * @param array $input Input.
	 */
	private static function describe( int $id, array $input ): void {
		if ( isset( $input['alt'] ) ) {
			update_post_meta( $id, '_wp_attachment_image_alt', wp_slash( sanitize_text_field( $input['alt'] ) ) );
		}
		$data = array_filter(
			array(
				'post_title'   => isset( $input['title'] ) ? sanitize_text_field( $input['title'] ) : null,
				'post_excerpt' => isset( $input['caption'] ) ? wp_kses_post( $input['caption'] ) : null,
			),
			static fn( $value ): bool => null !== $value
		);
		if ( $data ) {
			wp_update_post( wp_slash( array( 'ID' => $id ) + $data ) );
		}
	}

	/**
	 * Adds a file to the library.
	 *
	 * @param array   $input   Input.
	 * @param Context $context Context.
	 * @return array|\WP_Error
	 */
	public static function upload( array $input, Context $context ): array|\WP_Error {
		$name = $input['filename'] ?? wp_basename( (string) wp_parse_url( $input['url'] ?? '', PHP_URL_PATH ) );
		if ( isset( $input['url'] ) ) {
			if ( $context->dry_run ) {
				return array( 'url' => esc_url_raw( $input['url'] ) );
			}
			$answer = Net::request(
				$input['url'],
				array(
					'timeout'             => 20,
					'limit_response_size' => self::MAX_FILE + 1,
				)
			);
			if ( is_wp_error( $answer ) ) {
				return $answer;
			}
			if ( 200 !== wp_remote_retrieve_response_code( $answer ) ) {
				/* translators: %d: HTTP code. */
				return new \WP_Error( 'download_failed', sprintf( __( 'That address answered with the code %d.', 'wp-open-builder' ), wp_remote_retrieve_response_code( $answer ) ), array( 'status' => 400 ) );
			}
			$data = wp_remote_retrieve_body( $answer );
			if ( ! str_contains( $name, '.' ) ) {
				$kind      = strtok( implode( '', (array) wp_remote_retrieve_header( $answer, 'content-type' ) ), ';' );
				$extension = strtok( (string) array_search( $kind, get_allowed_mime_types(), true ), '|' );
				$name      = ( '' === $name ? 'file' : $name ) . '.' . $extension;
			}
		} else {
			$data = base64_decode( (string) preg_replace( '#^data:[^,]*,#', '', $input['data'] ?? '' ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
		}
		if ( ! is_string( $data ) || '' === $data || strlen( $data ) > self::MAX_FILE ) {
			return new \WP_Error( 'bad_file', __( 'The file is empty, is damaged or is larger than 20 MB.', 'wp-open-builder' ), array( 'status' => 400 ) );
		}
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		$path = wp_tempnam( 'wob' );
		file_put_contents( $path, $data ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		$id = self::keep( $path, $name, $context->dry_run );
		if ( is_array( $id ) || is_wp_error( $id ) ) {
			return $id;
		}
		self::describe( $id, $input );
		return self::file( $id );
	}

	/**
	 * Puts a file in the library, if WordPress allows what it has inside.
	 *
	 * @param string $path Temporary file. It never stays there.
	 * @param string $name Name.
	 * @param bool   $dry  Whether to only check it.
	 * @return int|array|\WP_Error The id, or its type if it is only a check.
	 */
	public static function keep( string $path, string $name, bool $dry = false ): int|array|\WP_Error {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		// WordPress looks inside the file: an extension that does not match its content is refused.
		$check = wp_check_filetype_and_ext( $path, sanitize_file_name( $name ) );
		if ( ! $check['type'] || ! in_array( $check['type'], get_allowed_mime_types(), true ) || preg_match( '#svg|html|xml|javascript#', $check['type'] ) ) {
			wp_delete_file( $path );
			return new \WP_Error( 'file_not_allowed', __( 'WordPress does not allow this type of file, or its name does not match what is inside.', 'wp-open-builder' ), array( 'status' => 400 ) );
		}
		if ( $dry ) {
			wp_delete_file( $path );
			return array( 'type' => $check['type'] );
		}
		$id = media_handle_sideload(
			array(
				'name'     => $check['proper_filename'] ? $check['proper_filename'] : sanitize_file_name( $name ),
				'tmp_name' => $path,
			),
			0
		);
		if ( is_wp_error( $id ) ) {
			wp_delete_file( $path );
		}
		return $id;
	}

	/**
	 * Data of a term.
	 *
	 * @param \WP_Term $term Term.
	 */
	public static function term( \WP_Term $term ): array {
		return array(
			'id'          => $term->term_id,
			'taxonomy'    => $term->taxonomy,
			'name'        => $term->name,
			'slug'        => $term->slug,
			'description' => $term->description,
			'parent'      => $term->parent,
			'count'       => $term->count,
		);
	}

	/**
	 * Creates or changes a term.
	 *
	 * @param array   $input   Input.
	 * @param Context $context Context.
	 * @return array|\WP_Error
	 */
	public static function save_term( array $input, Context $context ): array|\WP_Error {
		$id     = (int) ( $input['id'] ?? 0 );
		$before = $id ? get_term( $id, $input['taxonomy'] ) : null;
		if ( $id && ! $before instanceof \WP_Term ) {
			return new \WP_Error( 'not_found', __( 'That category or tag does not exist.', 'wp-open-builder' ), array( 'status' => 404 ) );
		}
		if ( ! $id && '' === trim( $input['name'] ?? '' ) ) {
			return new \WP_Error( 'missing_name', __( 'It needs a name.', 'wp-open-builder' ), array( 'status' => 400 ) );
		}
		$fields = array_intersect_key( $input, array_flip( array( 'name', 'slug', 'description', 'parent' ) ) );
		if ( $context->dry_run ) {
			return $before ? self::term( $before ) : array( 'name' => $input['name'] );
		}
		if ( isset( $fields['description'] ) ) {
			$fields['description'] = wp_kses_post( $fields['description'] );
		}
		$done = $id ? wp_update_term( $id, $input['taxonomy'], wp_slash( $fields ) ) : wp_insert_term( wp_slash( $input['name'] ), $input['taxonomy'], wp_slash( $fields ) );
		if ( is_wp_error( $done ) ) {
			return $done;
		}
		$context->undo = array(
			'kind'     => $id ? 'term' : 'term_created',
			'id'       => $done['term_id'],
			'taxonomy' => $input['taxonomy'],
			'fields'   => $before ? array(
				'name'        => $before->name,
				'slug'        => $before->slug,
				'description' => $before->description,
				'parent'      => $before->parent,
			) : array(),
		);
		$term = get_term( $done['term_id'], $input['taxonomy'] );
		return $term instanceof \WP_Term ? self::term( $term ) : array();
	}

	/**
	 * Creates a menu or replaces its items.
	 *
	 * @param array   $input   Input.
	 * @param Context $context Context.
	 * @return array|\WP_Error
	 */
	public static function save_menu( array $input, Context $context ): array|\WP_Error {
		$id   = (int) ( $input['id'] ?? 0 );
		$menu = $id ? wp_get_nav_menu_object( $id ) : null;
		if ( $id && ! $menu ) {
			return new \WP_Error( 'not_found', __( 'That menu does not exist.', 'wp-open-builder' ), array( 'status' => 404 ) );
		}
		if ( $context->dry_run ) {
			return array();
		}
		if ( ! $id ) {
			$id = wp_create_nav_menu( wp_slash( sanitize_text_field( $input['name'] ?? __( 'Menu', 'wp-open-builder' ) ) ) );
			if ( is_wp_error( $id ) ) {
				return $id;
			}
			$context->undo = array(
				'kind'    => 'menu',
				'id'      => $id,
				'created' => true,
			);
		} else {
			$context->undo = array(
				'kind'      => 'menu',
				'id'        => $id,
				'name'      => $menu->name,
				'items'     => Menus::tree( $id ),
				'locations' => get_nav_menu_locations(),
			);
			if ( isset( $input['name'] ) ) {
				wp_update_nav_menu_object( $id, array( 'menu-name' => wp_slash( sanitize_text_field( $input['name'] ) ) ) );
			}
		}
		if ( isset( $input['items'] ) ) {
			Menus::write( $id, $input['items'] );
		}
		if ( isset( $input['locations'] ) ) {
			$places = array_filter( get_nav_menu_locations(), static fn( $menu_id ): bool => $menu_id !== $id );
			foreach ( array_intersect( $input['locations'], array_keys( get_registered_nav_menus() ) ) as $place ) {
				$places[ $place ] = $id;
			}
			set_theme_mod( 'nav_menu_locations', $places );
		}
		return array( 'menu' => array_values( array_filter( Menus::all(), static fn( array $item ): bool => $item['id'] === $id ) )[0] ?? array() );
	}
}
