<?php
/**
 * Operations over documents: pages, entries, templates, components and popups.
 *
 * @package WPOpenBuilder
 */

namespace WPOpenBuilder\Operations;

use WPOpenBuilder\Access;
use WPOpenBuilder\Ai\Destinations;
use WPOpenBuilder\Ai\Translator;
use WPOpenBuilder\Document\Edits;
use WPOpenBuilder\Document\Revision;
use WPOpenBuilder\Document\Store;
use WPOpenBuilder\Document\Tree;
use WPOpenBuilder\Elements\Registry;
use WPOpenBuilder\Elements\Renderer;
use WPOpenBuilder\Elements\Sanitizer;
use WPOpenBuilder\Site\Templates;
use WPOpenBuilder\Styles\Compiler;

/**
 * Read, write, try and go back.
 */
final class Documents {

	private const PUBLIC = array( 'publish', 'future', 'private' );

	/**
	 * Adds the operations.
	 */
	public static function register(): void {
		$id       = array(
			'type'        => 'integer',
			'description' => 'Id of the entry.',
		);
		$rev      = array(
			'type'        => 'string',
			'description' => 'Token "rev" that came with the document. If someone changed it since then, nothing is saved and you get a conflict.',
		);
		$nodes    = array(
			'type'        => 'array',
			'items'       => array( 'type' => 'object' ),
			'description' => 'Elements. Each one has type, attrs and children.',
		);
		$settings = array(
			'type'        => 'object',
			'description' => 'Page settings: layout (full: header, whole width and footer, the one of new pages; theme: as the theme draws it, with its title; canvas: nothing around), hideTitle, background, css, conditions, popup, template.
template: {"kind": "header" | "content" | "footer", "include": [...], "exclude": [...], "priority": 0}.
popup: {"kind": "modal" | "left" | "right" | "top" | "bottom", "trigger": "click" (a link to #popup-SLUG opens it) | "load" | "scroll" | "exit" | "idle", "value": seconds or percentage, "frequency": "always" | "session" | "days", "days": 7, "include": [...], "exclude": [...]}.
include and exclude are lists of texts, for example ["all"], ["singular:post", "term:category:news"] or ["post:12"]. Kinds: ' . implode( ', ', Templates::CONDITIONS ) . '.
conditions: {"match": "all" | "any", "rules": [{"type": "logged_in", "value": "yes", "not": false}]}.',
		);
		$fields   = array(
			'title'     => array( 'type' => 'string' ),
			'slug'      => array( 'type' => 'string' ),
			'excerpt'   => array( 'type' => 'string' ),
			'status'    => array(
				'type' => 'string',
				'enum' => array( 'draft', 'pending', 'private', 'publish', 'future' ),
			),
			'date'      => array(
				'type'        => 'string',
				'description' => 'Local date to publish, for the status "future".',
			),
			'thumbnail' => array(
				'type'        => 'integer',
				'description' => 'Id of the featured image. 0 removes it.',
			),
			'settings'  => $settings,
		);
		$can_edit = static fn( array $input ): bool => Access::can_edit( (int) ( $input['id'] ?? 0 ) ) && self::can_set_status( (int) $input['id'], $input['status'] ?? '' );
		$level    = static fn( array $input ): string => self::level( (int) ( $input['id'] ?? 0 ), $input['status'] ?? '' );
		$named    = static fn( string $text ): \Closure => static fn( array $input ): string => sprintf( $text, self::name( (int) ( $input['id'] ?? 0 ) ) );

		Runner::add(
			'document-get',
			array(
				'label'       => __( 'Read a document', 'wp-open-builder' ),
				'description' => 'Reads a page made with the builder. Use format "outline" first: it is short and gives the id of every element. Use "full" to see all the data, or "element" with element_id for one element and what is inside it.',
				'level'       => 'read',
				'tool'        => true,
				'input'       => array(
					'id'         => $id,
					'format'     => array(
						'type'    => 'string',
						'enum'    => array( 'full', 'outline', 'element', 'text' ),
						'default' => 'full',
					),
					'element_id' => array( 'type' => 'string' ),
					'revision'   => array(
						'type'        => 'integer',
						'description' => 'Id of an older version, from document-history.',
					),
				),
				'required'    => array( 'id' ),
				'can'         => static fn( array $input ): bool => Access::can_edit( (int) $input['id'] ),
				'run'         => array( self::class, 'get' ),
			)
		);
		Runner::add(
			'document-save',
			array(
				'label'        => __( 'Save a document', 'wp-open-builder' ),
				'description'  => 'Replaces all the elements of a document. To change a part, use document-edit.',
				'level'        => $level,
				'input'        => array(
					'id'    => $id,
					'rev'   => $rev,
					'nodes' => $nodes,
				) + $fields,
				'required'     => array( 'id', 'rev' ),
				'can'          => $can_edit,
				'destinations' => static fn( array $input ): array => Destinations::in( Sanitizer::nodes( $input['nodes'] ?? array() ) ),
				'run'          => array( self::class, 'save' ),
				/* translators: %s: title of a page. */
				'summary'      => $named( __( 'Save "%s"', 'wp-open-builder' ) ),
			)
		);
		Runner::add(
			'document-edit',
			array(
				'label'        => __( 'Change some elements', 'wp-open-builder' ),
				'description'  => 'Applies small changes to a document, all or none. Each change has "do" and, except insert, the "id" of an element. insert: html and css (or elements), with parent and position, before or after. replace: html and css. set: attrs (null removes one). style: rules with CSS properties, and optionally device (base, tablet, mobile), state (default, hover, focus, active) and part. class: add and remove. move: parent and position, before or after. remove. duplicate. Try first with dry_run.',
				'level'        => $level,
				'tool'         => true,
				'input'        => array(
					'id'      => $id,
					'rev'     => $rev,
					'changes' => array(
						'type'     => 'array',
						'minItems' => 1,
						'maxItems' => 200,
						'items'    => array(
							'type'       => 'object',
							'properties' => array(
								'do'       => array(
									'type' => 'string',
									'enum' => array( 'insert', 'replace', 'set', 'style', 'class', 'move', 'remove', 'duplicate' ),
								),
								'id'       => array( 'type' => 'string' ),
								'html'     => array( 'type' => 'string' ),
								'css'      => array( 'type' => 'string' ),
								'elements' => $nodes,
								'attrs'    => array( 'type' => 'object' ),
								'device'   => array( 'type' => 'string' ),
								'state'    => array( 'type' => 'string' ),
								'part'     => array( 'type' => 'string' ),
								'rules'    => array( 'type' => 'object' ),
								'add'      => array(
									'type'  => 'array',
									'items' => array( 'type' => 'string' ),
								),
								'remove'   => array(
									'type'  => 'array',
									'items' => array( 'type' => 'string' ),
								),
								'parent'   => array( 'type' => 'string' ),
								'position' => array( 'type' => 'integer' ),
								'before'   => array( 'type' => 'string' ),
								'after'    => array( 'type' => 'string' ),
							),
							'required'   => array( 'do' ),
						),
					),
				),
				'required'     => array( 'id', 'rev', 'changes' ),
				'can'          => $can_edit,
				'destinations' => static function ( array $input ): array {
					$after = Edits::apply( Store::load( (int) $input['id'] )['nodes'], $input['changes'], true );
					return is_wp_error( $after ) ? array() : Destinations::in( $after );
				},
				'run'          => array( self::class, 'edit' ),
				/* translators: %s: title of a page. */
				'summary'      => $named( __( 'Change elements of "%s"', 'wp-open-builder' ) ),
			)
		);
		Runner::add(
			'document-create',
			array(
				'label'        => __( 'Create a document', 'wp-open-builder' ),
				'description'  => 'Creates a page or entry with the builder, from HTML and CSS. Write normal semantic HTML with classes and one style sheet with media queries: the builder turns it into elements that people can edit. Reuse the colors and fonts of the site with var(--wob-...), see design-get. It is a draft unless you say another status. Templates, components, popups and library designs are the opposite: they are published unless you say "draft".',
				'level'        => static fn( array $input ): string => in_array( $input['status'] ?? ( in_array( $input['type'] ?? 'page', Store::OWN_TYPES, true ) ? 'publish' : 'draft' ), self::PUBLIC, true ) ? 'publish' : 'draft',
				'tool'         => true,
				'input'        => array(
					'type'    => array(
						'type'    => 'string',
						'default' => 'page',
					),
					'html'    => array( 'type' => 'string' ),
					'css'     => array( 'type' => 'string' ),
					'nodes'   => $nodes,
					'copy_of' => array(
						'type'        => 'integer',
						'description' => 'Id of a document to copy.',
					),
				) + $fields,
				'required'     => array( 'title' ),
				'can'          => array( self::class, 'can_create' ),
				'destinations' => static fn( array $input ): array => Destinations::in( self::nodes_of( $input, true ) ),
				'run'          => array( self::class, 'create' ),
				/* translators: %s: title of a page. */
				'summary'      => static fn( array $input ): string => sprintf( __( 'Create "%s"', 'wp-open-builder' ), $input['title'] ?? '' ),
			)
		);
		Runner::add(
			'document-write',
			array(
				'label'        => __( 'Write a whole document from HTML', 'wp-open-builder' ),
				'description'  => 'Replaces everything in a document with new HTML and CSS. Works like document-create, on an entry that exists.',
				'level'        => $level,
				'tool'         => true,
				'input'        => array(
					'id'   => $id,
					'rev'  => $rev,
					'html' => array( 'type' => 'string' ),
					'css'  => array( 'type' => 'string' ),
				),
				'required'     => array( 'id', 'rev', 'html' ),
				'can'          => $can_edit,
				'destinations' => static fn( array $input ): array => Destinations::in( self::nodes_of( $input, true ) ),
				'run'          => array( self::class, 'write' ),
				/* translators: %s: title of a page. */
				'summary'      => $named( __( 'Write "%s" again', 'wp-open-builder' ) ),
			)
		);
		Runner::add(
			'document-convert',
			array(
				'label'       => __( 'Open an entry with the builder', 'wp-open-builder' ),
				'description' => 'Turns an entry of the block or classic editor into a document of the builder. Its current content stays as it is, inside.',
				'level'       => $level,
				'input'       => array( 'id' => $id ),
				'required'    => array( 'id' ),
				'can'         => $can_edit,
				'run'         => array( self::class, 'convert' ),
				/* translators: %s: title of a page. */
				'summary'     => $named( __( 'Open "%s" with the builder', 'wp-open-builder' ) ),
			)
		);
		Runner::add(
			'document-render',
			array(
				'label'       => __( 'Draw elements', 'wp-open-builder' ),
				'description' => 'Returns the HTML and CSS of a document, or of the elements you send, without saving anything.',
				'level'       => 'read',
				'post'        => true,
				'input'       => array(
					'id'      => $id,
					'nodes'   => $nodes,
					'editing' => array( 'type' => 'boolean' ),
				),
				'required'    => array( 'id' ),
				'can'         => static fn( array $input ): bool => Access::can_edit( (int) $input['id'] ),
				'run'         => array( self::class, 'render' ),
			)
		);
		Runner::add(
			'document-autosave',
			array(
				'label'       => __( 'Keep a draft copy', 'wp-open-builder' ),
				'description' => 'Keeps a copy of the work in progress of a person.',
				'level'       => 'draft',
				'person'      => true,
				'quiet'       => true,
				'input'       => array(
					'id'       => $id,
					'nodes'    => $nodes,
					'settings' => $settings,
				),
				'required'    => array( 'id', 'nodes' ),
				'can'         => static fn( array $input ): bool => Access::can_edit( (int) $input['id'] ),
				'run'         => array( self::class, 'autosave' ),
			)
		);
		Runner::add(
			'document-history',
			array(
				'label'       => __( 'Older versions', 'wp-open-builder' ),
				'description' => 'Lists the older versions of a document.',
				'level'       => 'read',
				'input'       => array( 'id' => $id ),
				'required'    => array( 'id' ),
				'can'         => static fn( array $input ): bool => Access::can_edit( (int) $input['id'] ),
				'run'         => static fn( array $input ): array => array( 'versions' => self::history( (int) $input['id'] ) ),
			)
		);
		Runner::add(
			'document-restore',
			array(
				'label'       => __( 'Go back to an older version', 'wp-open-builder' ),
				'description' => 'Brings back an older version. The current one stays in the history.',
				'level'       => $level,
				'input'       => array(
					'id'       => $id,
					'revision' => array( 'type' => 'integer' ),
					'rev'      => $rev,
				),
				'required'    => array( 'id', 'revision' ),
				'can'         => $can_edit,
				'destinations' => static fn( array $input ): array => Destinations::in( Tree::parse( (string) get_post_field( 'post_content', (int) $input['revision'], 'raw' ) ) ),
				'run'         => array( self::class, 'restore' ),
				/* translators: %s: title of a page. */
				'summary'     => $named( __( 'Go back to an older version of "%s"', 'wp-open-builder' ) ),
			)
		);
		Runner::add(
			'elements-list',
			array(
				'label'       => __( 'Available elements', 'wp-open-builder' ),
				'description' => 'Elements of the builder. Without "name", a short list. With it, every option of that element. Forms, listings, menus and other special elements are written in HTML as <wob-NAME option="value">.',
				'level'       => 'read',
				'tool'        => true,
				'input'       => array( 'name' => array( 'type' => 'string' ) ),
				'can'         => static fn(): bool => current_user_can( 'edit_posts' ),
				'run'         => array( self::class, 'elements' ),
			)
		);
	}

	/**
	 * Level that a connection needs to touch an entry.
	 *
	 * @param int    $id     Entry.
	 * @param string $status New status.
	 */
	private static function level( int $id, string $status ): string {
		return in_array( get_post_status( $id ), self::PUBLIC, true ) || in_array( $status, self::PUBLIC, true ) ? 'publish' : 'draft';
	}

	/**
	 * Whether the user can leave an entry in a status.
	 *
	 * @param int|string $entry  Entry or type.
	 * @param string     $status Status.
	 */
	private static function can_set_status( int|string $entry, string $status ): bool {
		if ( ! in_array( $status, self::PUBLIC, true ) || ( is_int( $entry ) && get_post_status( $entry ) === $status ) ) {
			return true;
		}
		$type = get_post_type_object( is_int( $entry ) ? (string) get_post_type( $entry ) : $entry );
		return $type && current_user_can( $type->cap->publish_posts );
	}

	/**
	 * Whether the user can create a document.
	 *
	 * @param array $input Input.
	 */
	public static function can_create( array $input ): bool {
		$type = get_post_type_object( $input['type'] ?? 'page' );
		if ( ! $type || ! in_array( $type->name, Store::types(), true ) || 'full' !== Access::mode() || ( ! empty( $input['copy_of'] ) && ! Access::can_edit( (int) $input['copy_of'] ) ) ) {
			return false;
		}
		return in_array( $type->name, Store::OWN_TYPES, true ) ? Access::can_design() : current_user_can( $type->cap->create_posts ) && self::can_set_status( $type->name, $input['status'] ?? 'draft' );
	}

	/**
	 * Title of an entry, for the messages.
	 *
	 * @param int $id Entry.
	 */
	private static function name( int $id ): string {
		$title = wp_strip_all_tags( (string) get_post_field( 'post_title', $id ) );
		return '' === $title ? "#$id" : $title;
	}

	/**
	 * Data of an entry that goes with its elements.
	 *
	 * @param int $id Entry.
	 */
	public static function about( int $id ): array {
		$post = get_post( $id );
		return array(
			'id'        => $id,
			'type'      => $post->post_type ?? '',
			'title'     => $post->post_title ?? '',
			'slug'      => $post->post_name ?? '',
			'excerpt'   => $post->post_excerpt ?? '',
			'status'    => $post->post_status ?? '',
			'date'      => $post->post_date ?? '',
			'thumbnail' => (int) get_post_thumbnail_id( $id ),
			'url'       => (string) ( 'publish' === ( $post->post_status ?? '' ) ? get_permalink( $id ) : get_preview_post_link( $id ) ),
			'edit_url'  => \WPOpenBuilder\Admin\Editor::url( $id ),
			'builder'   => Store::is_document( $id ),
		);
	}

	/**
	 * Reads.
	 *
	 * @param array $input Input.
	 * @return array|\WP_Error
	 */
	public static function get( array $input ): array|\WP_Error {
		$id       = (int) $input['id'];
		$document = Store::load( $id );
		if ( ! empty( $input['revision'] ) ) {
			$revision = get_post( (int) $input['revision'] );
			if ( ! $revision || 'revision' !== $revision->post_type || $revision->post_parent !== $id ) {
				return new \WP_Error( 'not_found', __( 'That version does not exist.', 'wp-open-builder' ), array( 'status' => 404 ) );
			}
			$settings             = get_post_meta( $revision->ID, '_wob_settings', true );
			$document['nodes']    = Tree::parse( $revision->post_content );
			$document['settings'] = is_array( $settings ) ? $settings : array();
		}
		$about = self::about( $id ) + array( 'rev' => $document['rev'] );
		switch ( $input['format'] ?? 'full' ) {
			case 'outline':
				return $about + array( 'outline' => self::outline( $document['nodes'] ) );
			case 'text':
				// What only some people see is not in the readable part, but who edits the page has to know it.
				$open = static function ( array $node ): array {
					unset( $node['attrs']['conditions'] );
					return $node;
				};
				return $about + array( 'text' => trim( (string) preg_replace( '/\s*\n\s*/', "\n", wp_strip_all_tags( (string) preg_replace( array( '/<!--.*?-->/s', '#</(p|h\d|li|div|section)>#' ), array( '', "\n" ), Tree::serialize( Tree::map( $document['nodes'], $open ) ) ) ) ) ) );
			case 'element':
				$node = Tree::find( $document['nodes'], (string) ( $input['element_id'] ?? '' ) );
				return $node ? $about + array( 'element' => $node ) : new \WP_Error( 'element_not_found', 'There is no element with that id.', array( 'status' => 404 ) );
		}
		return $about + array(
			'settings' => (object) $document['settings'],
			'nodes'    => $document['nodes'],
		);
	}

	/**
	 * Short view of a tree.
	 *
	 * @param array $nodes Nodes.
	 */
	public static function outline( array $nodes ): array {
		return array_map(
			static function ( array $node ): array {
				$text = '';
				foreach ( Registry::controls( $node['type'] ) as $name => $control ) {
					if ( in_array( $control['type'], array( 'text', 'richtext', 'textarea' ), true ) && is_string( $node['attrs'][ $name ] ?? null ) ) {
						$text = mb_substr( trim( wp_strip_all_tags( $node['attrs'][ $name ] ) ), 0, 80 );
						break;
					}
				}
				return array_filter(
					array(
						'id'       => $node['id'],
						'type'     => Tree::FOREIGN === $node['type'] ? 'foreign ' . $node['attrs']['name'] : $node['type'],
						'label'    => $node['attrs']['label'] ?? '',
						'text'     => $text,
						'classes'  => $node['attrs']['classes'] ?? array(),
						'children' => self::outline( $node['children'] ),
					)
				);
			},
			$nodes
		);
	}

	/**
	 * Saves everything.
	 *
	 * @param array   $input   Input.
	 * @param Context $context Context.
	 * @return array|\WP_Error
	 */
	public static function save( array $input, Context $context ): array|\WP_Error {
		$nodes = isset( $input['nodes'] )
			? Sanitizer::nodes( $input['nodes'], $context->issues, $context->strict() )
			: Store::load( (int) $input['id'] )['nodes'];
		return self::store( $input, $nodes, $context );
	}

	/**
	 * Applies small changes.
	 *
	 * @param array   $input   Input.
	 * @param Context $context Context.
	 * @return array|\WP_Error
	 */
	public static function edit( array $input, Context $context ): array|\WP_Error {
		$touched = array();
		$before  = Store::load( (int) $input['id'] );
		if ( $input['rev'] !== $before['rev'] ) {
			return Revision::conflict( (int) $input['id'] );
		}
		$nodes = Edits::apply( $before['nodes'], $input['changes'], $context->strict(), $context->issues, $touched );
		if ( is_wp_error( $nodes ) ) {
			return $nodes;
		}
		$result = self::store( $input, $nodes, $context );
		return is_wp_error( $result ) ? $result : $result + array( 'elements' => $touched );
	}

	/**
	 * Writes the whole document from HTML.
	 *
	 * @param array   $input   Input.
	 * @param Context $context Context.
	 * @return array|\WP_Error
	 */
	public static function write( array $input, Context $context ): array|\WP_Error {
		$nodes  = self::nodes_of( $input, $context->strict(), $context->issues );
		$result = self::store( $input, $nodes, $context );
		return is_wp_error( $result ) ? $result : $result + array( 'outline' => self::outline( $context->dry_run ? $nodes : Store::load( (int) $input['id'] )['nodes'] ) );
	}

	/**
	 * Elements that an input brings, from HTML, from nodes or from another document.
	 *
	 * @param array $input  Input.
	 * @param bool  $strict Whether to filter as an AI.
	 * @param array $issues Receives warnings.
	 */
	private static function nodes_of( array $input, bool $strict, array &$issues = array() ): array {
		if ( ! empty( $input['copy_of'] ) ) {
			$used = array();
			return Tree::copy( Store::load( (int) $input['copy_of'] )['nodes'], $used );
		}
		$nodes = isset( $input['html'] ) ? Translator::translate( $input['html'], $input['css'] ?? '', $issues ) : ( $input['nodes'] ?? array() );
		return Sanitizer::nodes( $nodes, $issues, $strict );
	}

	/**
	 * Common end of every write: role, conflict, history and answer.
	 *
	 * @param array   $input   Input.
	 * @param array   $nodes   Clean nodes.
	 * @param Context $context Context.
	 * @return array|\WP_Error
	 */
	private static function store( array $input, array $nodes, Context $context ): array|\WP_Error {
		$id     = (int) $input['id'];
		$before = Store::load( $id );
		foreach ( $context->strict() ? array( 'title', 'excerpt' ) : array() as $field ) {
			if ( isset( $input[ $field ] ) ) {
				$input[ $field ] = sanitize_textarea_field( $input[ $field ] );
			}
		}
		if ( 'full' !== Access::mode() ) {
			$allowed = Access::only_content( $before['nodes'], $nodes );
			if ( is_wp_error( $allowed ) ) {
				return $allowed;
			}
			unset( $input['settings'] );
		}
		if ( $context->dry_run ) {
			return isset( $input['rev'] ) && $input['rev'] !== $before['rev'] ? Revision::conflict( $id ) : array( 'id' => $id );
		}
		// People have the history of versions. The changes of an AI can also be undone one by one.
		$undo  = $context->connection ? Undo::post( $id ) : array();
		$args  = array_intersect_key( $input, array_flip( array( 'rev', 'title', 'slug', 'excerpt', 'status', 'date', 'settings' ) ) );
		$saved = Store::save( $id, $nodes, $args );
		if ( is_wp_error( $saved ) ) {
			return $saved;
		}
		if ( isset( $input['thumbnail'] ) ) {
			$input['thumbnail'] ? set_post_thumbnail( $id, (int) $input['thumbnail'] ) : delete_post_thumbnail( $id );
		}
		if ( ! $context->connection && current_user_can( 'edit_others_pages' ) ) {
			Destinations::trust( Destinations::in( $nodes ) );
		}
		$context->undo = Undo::sealed( $undo );
		if ( $context->connection && isset( $input['settings'] ) ) {
			// A rule that does not exist would leave the design without showing, and nobody would know why.
			$settings = Store::load( $id )['settings'];
			$rules    = (array) ( $settings['template'] ?? $settings['popup'] ?? array() );
			foreach ( array_merge( (array) ( $rules['include'] ?? array() ), (array) ( $rules['exclude'] ?? array() ) ) as $rule ) {
				if ( ! is_scalar( $rule ) || ! in_array( strtok( (string) $rule, ':' ), Templates::CONDITIONS, true ) ) {
					$context->issues[] = Sanitizer::issue( 'unknown_condition', '', is_scalar( $rule ) ? (string) $rule : (string) wp_json_encode( $rule ) );
				}
			}
			if ( empty( $rules['include'] ) && ( isset( $settings['template'] ) || 'click' !== ( $rules['trigger'] ?? 'click' ) ) ) {
				$context->issues[] = Sanitizer::issue( 'shown_nowhere', '', 'include' );
			}
		}
		return self::about( $id ) + $saved;
	}

	/**
	 * Creates.
	 *
	 * @param array   $input   Input.
	 * @param Context $context Context.
	 * @return array|\WP_Error
	 */
	public static function create( array $input, Context $context ): array|\WP_Error {
		$nodes = self::nodes_of( $input, $context->strict(), $context->issues );
		if ( $context->dry_run ) {
			return array( 'outline' => self::outline( $nodes ) );
		}
		$id = wp_insert_post(
			wp_slash(
				array(
					'post_type'   => $input['type'] ?? 'page',
					'post_title'  => $input['title'],
					'post_status' => 'draft',
				)
			),
			true
		);
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		if ( ! empty( $input['copy_of'] ) ) {
			$input['settings'] ??= Store::load( (int) $input['copy_of'] )['settings'];
		} elseif ( 'page' === ( $input['type'] ?? 'page' ) ) {
			// Themes put pages in a narrow column under their title, and a designed page brings its own.
			$input['settings']['layout'] ??= 'full';
		}
		// Own types are found by their name, so they need one from the start.
		if ( in_array( $input['type'] ?? '', Store::OWN_TYPES, true ) ) {
			$input['status'] ??= 'publish';
			$input['slug']   ??= wp_unique_post_slug( sanitize_title( $input['title'] ), $id, 'publish', (string) $input['type'], 0 );
		}
		$result = self::store( array( 'id' => $id ) + array_diff_key( $input, array( 'rev' => 1 ) ), $nodes, $context );
		if ( is_wp_error( $result ) ) {
			wp_delete_post( $id, true );
			return $result;
		}
		$context->undo = array(
			'kind' => 'created',
			'id'   => $id,
		);
		return $result + ( $context->connection ? array( 'outline' => self::outline( Store::load( $id )['nodes'] ) ) : array() );
	}

	/**
	 * Marks an entry as a document without touching its content.
	 *
	 * @param array   $input   Input.
	 * @param Context $context Context.
	 */
	public static function convert( array $input, Context $context ): array|\WP_Error {
		$id = (int) $input['id'];
		return Store::is_document( $id ) || $context->dry_run ? self::about( $id ) : self::store( $input, Store::load( $id )['nodes'], $context );
	}

	/**
	 * Draws without saving.
	 *
	 * @param array   $input   Input.
	 * @param Context $context Context.
	 * @return array|\WP_Error
	 */
	public static function render( array $input, Context $context ): array|\WP_Error {
		global $post;
		$id     = (int) $input['id'];
		$stored = Store::load( $id )['nodes'];
		$nodes  = isset( $input['nodes'] ) ? Sanitizer::nodes( $input['nodes'], $context->issues, $context->strict() ) : $stored;
		foreach ( 'full' === Access::mode() ? array() : $nodes as $node ) {
			$allowed = Access::only_content( array_filter( array( Tree::find( $stored, $node['id'] ) ) ), array( $node ) );
			if ( is_wp_error( $allowed ) ) {
				return $allowed;
			}
		}
		// Dynamic data needs to know which entry it is about.
		$before = $post;
		$post   = get_post( \WPOpenBuilder\Site\Templates::sample( $id ) ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride
		if ( $post ) {
			setup_postdata( $post );
		}
		$editing           = Renderer::$editing;
		Renderer::$editing = ! empty( $input['editing'] );
		// Comments are read with comment-list, which marks them, and a shortcode can do anything.
		$comments = static fn( mixed $data, \WP_Comment_Query $query ): array|int => empty( $query->query_vars['count'] ) ? array() : 0;
		$tags     = static fn( mixed $output, string $tag ): string => "[$tag]";
		if ( $context->connection ) {
			Renderer::$safe = true;
			add_filter( 'comments_pre_query', $comments, 99, 2 );
			add_filter( 'pre_do_shortcode_tag', $tags, 99, 2 );
			// It draws the whole entry to make a summary. Ours only reads it.
			remove_filter( 'get_the_excerpt', 'wp_trim_excerpt' );
		}
		try {
			return array(
				'html' => Renderer::nodes( $nodes ),
				'css'  => Compiler::document( $nodes ),
			);
		} finally {
			if ( $context->connection ) {
				Renderer::$safe = false;
				remove_filter( 'comments_pre_query', $comments, 99 );
				remove_filter( 'pre_do_shortcode_tag', $tags, 99 );
				add_filter( 'get_the_excerpt', 'wp_trim_excerpt', 10, 2 );
			}
			Renderer::$editing = $editing;
			$post              = $before; // phpcs:ignore WordPress.WP.GlobalVariablesOverride
		}
	}

	/**
	 * Keeps a copy of the work in progress.
	 *
	 * @param array   $input   Input.
	 * @param Context $context Context.
	 */
	public static function autosave( array $input, Context $context ): array|\WP_Error {
		require_once ABSPATH . 'wp-admin/includes/post.php';
		$id    = (int) $input['id'];
		$nodes = Sanitizer::nodes( $input['nodes'], $context->issues );
		$post  = get_post( $id );
		if ( ! $post || $context->dry_run ) {
			return array( 'id' => $id );
		}
		$allowed = 'full' === Access::mode() ? true : Access::only_content( Store::load( $id )['nodes'], $nodes );
		if ( is_wp_error( $allowed ) ) {
			return $allowed;
		}
		$saved = Store::without_kses(
			static fn() => wp_create_post_autosave(
				wp_slash(
					array(
						'post_ID'      => $id,
						'post_type'    => $post->post_type,
						'post_title'   => $post->post_title,
						'post_excerpt' => $post->post_excerpt,
						'post_content' => Tree::serialize( $nodes ),
					)
				)
			)
		);
		if ( is_wp_error( $saved ) ) {
			return $saved;
		}
		return array( 'id' => $id );
	}

	/**
	 * Older versions, the newest first.
	 *
	 * @param int $id Entry.
	 */
	private static function history( int $id ): array {
		return array_values(
			array_map(
				static fn( int|\WP_Post $revision ): array => array(
					'revision' => (int) get_post( $revision )?->ID,
					'date'     => (string) get_post_time( 'c', true, $revision ),
					'author'   => get_userdata( (int) get_post( $revision )?->post_author )->display_name ?? '',
					'autosave' => (bool) wp_is_post_autosave( $revision ),
				),
				wp_get_post_revisions( $id, array( 'posts_per_page' => 100 ) )
			)
		);
	}

	/**
	 * Goes back to an older version.
	 *
	 * @param array   $input   Input.
	 * @param Context $context Context.
	 */
	public static function restore( array $input, Context $context ): array|\WP_Error {
		$old = self::get( array_intersect_key( $input, array( 'id' => 1, 'revision' => 1 ) ) );
		if ( is_wp_error( $old ) ) {
			return $old;
		}
		return self::store( $input + array( 'settings' => (array) $old['settings'] ), $old['nodes'], $context );
	}

	/**
	 * Describes the elements to the AI.
	 *
	 * @param array $input Input.
	 */
	public static function elements( array $input ): array|\WP_Error {
		$name = (string) ( $input['name'] ?? '' );
		$name = '' === $name || str_contains( $name, '/' ) ? $name : 'wob/' . $name;
		if ( '' !== $name && ! Registry::has( $name ) ) {
			return new \WP_Error( 'unknown_element', 'Elements: ' . implode( ', ', array_keys( Registry::all() ) ), array( 'status' => 404 ) );
		}
		$out = array();
		foreach ( Registry::all() as $type => $definition ) {
			if ( ( '' !== $name && $type !== $name ) || ! Registry::is_available( $definition ) ) {
				continue;
			}
			$wob  = $definition['wob'];
			$item = array(
				'name'        => $type,
				'description' => $wob['ai'] ?? $definition['description'] ?? '',
				'container'   => ! empty( $wob['container'] ),
			);
			if ( '' !== $name ) {
				$item += array(
					'attributes' => $wob['controls'] ?? array(),
					'defaults'   => (object) array_filter( array_map( static fn( array $schema ) => $schema['default'] ?? null, $definition['attributes'] ), static fn( $value ): bool => null !== $value ),
					'parts'      => $wob['parts'] ?? (object) array(),
					'inside'     => $wob['accepts'] ?? null,
					'only_in'    => $wob['parent'] ?? null,
					'common'     => array(
						'classes'      => 'Shared classes, by id. See design-get.',
						'styles'       => '{"base":{"default":{"color":"red"},"hover":{}},"tablet":{},"mobile":{}}',
						'animation'    => array( 'name' => implode( ', ', array_keys( \WPOpenBuilder\Styles\Motion::ENTRANCES ) ) ),
						'effects'      => '{"parallax":60,"rotate":10,"scale":120,"fade":true}',
						'hide'         => 'Devices: base, tablet, mobile',
						'dynamic'      => array( 'sources' => array_keys( \WPOpenBuilder\Elements\Dynamic::sources() ) ),
						'conditions'   => array( 'types' => array_keys( \WPOpenBuilder\Elements\Conditions::types() ) ),
						'interactions' => array(
							'on' => \WPOpenBuilder\Elements\Interactions::TRIGGERS,
							'do' => \WPOpenBuilder\Elements\Interactions::ACTIONS,
						),
					),
				);
			}
			$out[] = $item;
		}
		return array( 'elements' => $out );
	}
}
