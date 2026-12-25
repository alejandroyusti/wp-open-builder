<?php
/**
 * Whoever only edits content cannot change the design, through any door.
 *
 * @package WPOpenBuilder
 */

use WPOpenBuilder\Design\Classes;
use WPOpenBuilder\Design\Variables;
use WPOpenBuilder\Document\Store;
use WPOpenBuilder\Operations\Runner;

class RolesTest extends WP_UnitTestCase {

	private int $id;

	private array $nodes;

	/** Revision with another design. */
	private int $old;

	public function set_up(): void {
		parent::set_up();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->nodes = array(
			array(
				'type'     => 'wob/container',
				'attrs'    => array( 'styles' => array( 'base' => array( 'default' => array( 'color' => 'red' ) ) ) ),
				'children' => array(
					array(
						'type'  => 'wob/heading',
						'attrs' => array( 'text' => 'Before' ),
					),
					array(
						'type'  => 'wob/form',
						'attrs' => array( 'email' => 'owner@example.org' ),
					),
				),
			),
		);
		$author      = self::factory()->user->create( array( 'role' => 'author' ) );
		$made        = Runner::run(
			'document-create',
			array(
				'type'     => 'post',
				'title'    => 'Entry',
				'nodes'    => $this->nodes,
				'settings' => array( 'css' => 'p{color:blue}' ),
				'status'   => 'publish',
			)
		);
		$this->id    = $made['id'];
		Runner::run(
			'document-save',
			array(
				'id'    => $this->id,
				'rev'   => $made['rev'],
				'nodes' => array( array_replace_recursive( Store::load( $this->id )['nodes'][0], array( 'attrs' => array( 'styles' => array( 'base' => array( 'default' => array( 'color' => 'blue' ) ) ) ) ) ) ),
			)
		);
		$this->old   = (int) max( wp_list_pluck( wp_get_post_revisions( $this->id ), 'ID' ) );
		Runner::run(
			'document-save',
			array(
				'id'    => $this->id,
				'rev'   => Store::load( $this->id )['rev'],
				'nodes' => $this->nodes,
			)
		);
		wp_update_post(
			array(
				'ID'          => $this->id,
				'post_author' => $author,
			)
		);
		Runner::run(
			'design-class-save',
			array(
				'label'  => 'card',
				'styles' => array( 'base' => array( 'default' => array( 'color' => 'green' ) ) ),
			)
		);
		$this->nodes = Store::load( $this->id )['nodes'];
		wp_set_current_user( $author );
	}

	/** Everything that decides how the site looks. */
	private function design(): string {
		$now = Store::load( $this->id );
		$own = get_posts(
			array(
				'post_type'   => array_merge( Store::OWN_TYPES, array( 'wob_variables', 'wob_class' ) ),
				'post_status' => 'any',
				'numberposts' => -1,
			)
		);
		return (string) wp_json_encode( array( $now['nodes'], $now['settings'], Variables::all(), Classes::all(), wp_list_pluck( $own, 'post_content', 'ID' ) ) );
	}

	public function test_it_changes_texts(): void {
		$this->nodes[0]['children'][0]['attrs']['text'] = 'After';
		$saved = Runner::run(
			'document-save',
			array(
				'id'    => $this->id,
				'rev'   => Store::load( $this->id )['rev'],
				'nodes' => $this->nodes,
			)
		);
		$this->assertIsArray( $saved, is_wp_error( $saved ) ? $saved->get_error_message() : '' );
		$this->assertSame( 'After', Store::load( $this->id )['nodes'][0]['children'][0]['attrs']['text'] );
	}

	/** Changes that are not content, one by one. */
	public function changes(): array {
		return array(
			'a style'            => array( static fn( array $n ): array => array_replace_recursive( $n, array( array( 'attrs' => array( 'styles' => array( 'base' => array( 'default' => array( 'color' => 'black' ) ) ) ) ) ) ) ),
			'a shared class'     => array( static fn( array $n ): array => array_replace_recursive( $n, array( array( 'attrs' => array( 'classes' => array( 'card' ) ) ) ) ) ),
			'its own CSS'        => array( static fn( array $n ): array => array_replace_recursive( $n, array( array( 'attrs' => array( 'css' => 'selector{color:black}' ) ) ) ) ),
			'where a form sends' => array( static fn( array $n ): array => array_replace_recursive( $n, array( array( 'children' => array( 1 => array( 'attrs' => array( 'email' => 'other@example.com' ) ) ) ) ) ) ),
			'one element less'   => array(
				static function ( array $n ): array {
					array_pop( $n[0]['children'] );
					return $n;
				},
			),
			'another order'      => array(
				static function ( array $n ): array {
					$n[0]['children'] = array_reverse( $n[0]['children'] );
					return $n;
				},
			),
			'one element more'   => array( static fn( array $n ): array => array_merge( $n, array( array( 'type' => 'wob/divider' ) ) ) ),
		);
	}

	/**
	 * Saving something else.
	 *
	 * @dataProvider changes
	 * @param callable $change What it changes.
	 */
	public function test_it_does_not_change_the_design( callable $change ): void {
		$before = $this->design();
		$result = Runner::run(
			'document-save',
			array(
				'id'    => $this->id,
				'rev'   => Store::load( $this->id )['rev'],
				'nodes' => $change( $this->nodes ),
			)
		);
		$this->assertWPError( $result );
		$this->assertSame( $before, $this->design() );
	}

	/**
	 * No other operation serves as a back door.
	 */
	public function test_no_operation_changes_the_design(): void {
		$before = $this->design();
		$rev    = Store::load( $this->id )['rev'];
		$box    = $this->nodes[0]['id'];
		$styles = array( 'base' => array( 'default' => array( 'color' => 'black' ) ) );
		$tries  = array(
			array( 'document-write', array( 'id' => $this->id, 'rev' => $rev, 'html' => '<h1>Other</h1>' ) ),
			array( 'document-edit', array( 'id' => $this->id, 'rev' => $rev, 'changes' => array( array( 'do' => 'remove', 'id' => $box ) ) ) ),
			array( 'document-edit', array( 'id' => $this->id, 'rev' => $rev, 'changes' => array( array( 'do' => 'style', 'id' => $box, 'rules' => array( 'color' => 'black' ) ) ) ) ),
			array( 'document-create', array( 'type' => 'wob_template', 'title' => 'x', 'nodes' => $this->nodes ) ),
			array( 'document-create', array( 'type' => 'wob_popup', 'title' => 'x', 'nodes' => $this->nodes ) ),
			array( 'design-class-save', array( 'id' => 'card', 'label' => 'card', 'styles' => $styles ) ),
			array( 'design-class-delete', array( 'id' => 'card' ) ),
			array( 'design-variables-save', array( 'collection' => 'colors', 'items' => array( array( 'id' => 'color-primary', 'label' => 'x', 'value' => '#000000' ) ) ) ),
			array( 'design-from-theme', array() ),
			array( 'library-save', array( 'title' => 'x', 'nodes' => $this->nodes ) ),
			array( 'content-save', array( 'id' => $this->id, 'content' => '<p>Other</p>' ) ),
			array( 'document-restore', array( 'id' => $this->id, 'revision' => $this->old ) ),
			array( 'package-install', array( 'file' => 'x.zip' ) ),
			array( 'snippet-save', array( 'title' => 'x', 'kind' => 'css', 'place' => 'head', 'code' => 'body{display:none}' ) ),
			array( 'settings-save', array( 'builder' => array( 'roles' => array( 'author' => 'full' ) ) ) ),
			array( 'styles-rebuild', array() ),
			array( 'url-replace', array( 'from' => 'https://example.org', 'to' => 'https://example.com' ) ),
		);
		foreach ( $tries as [ $name, $input ] ) {
			$result = Runner::run( $name, $input );
			$this->assertSame( $before, $this->design(), $name );
			$this->assertWPError( $result, $name );
			// Refused for what it is, and not because this test asks for something that does not exist.
			$this->assertContains( $result->get_error_code(), array( 'content_only', 'not_allowed', 'person_only', 'use_document_tools' ), $name . ': ' . $result->get_error_code() . ' ' . $result->get_error_message() );
		}
		$this->assertSame( 'content', \WPOpenBuilder\Settings::get( 'roles' )['author'] );
	}

	/**
	 * The texts are saved and the settings of the page, which are design, are left as they were.
	 */
	public function test_settings_of_the_page_stay(): void {
		$before = $this->design();
		Runner::run(
			'document-save',
			array(
				'id'       => $this->id,
				'rev'      => Store::load( $this->id )['rev'],
				'nodes'    => $this->nodes,
				'settings' => array(
					'css'    => 'body{display:none}',
					'layout' => 'canvas',
				),
			)
		);
		$this->assertSame( $before, $this->design() );
	}

	/**
	 * The block editor, REST and XML-RPC write straight in the entry.
	 */
	public function test_the_doors_of_wordpress_are_closed_too(): void {
		$before = $this->design();
		$forged = str_replace( 'red', 'black', get_post_field( 'post_content', $this->id, 'raw' ) );
		$this->assertStringContainsString( 'black', $forged );
		wp_update_post(
			wp_slash(
				array(
					'ID'           => $this->id,
					'post_content' => $forged,
				)
			)
		);
		$this->assertSame( $before, $this->design(), 'wp_update_post' );

		$request = new WP_REST_Request( 'POST', '/wp/v2/posts/' . $this->id );
		$request->set_param( 'content', $forged );
		$request->set_param( 'meta', array( '_wob_settings' => array( 'css' => 'body{display:none}' ) ) );
		rest_do_request( $request );
		$this->assertSame( $before, $this->design(), 'REST' );
	}
}
