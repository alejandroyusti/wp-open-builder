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
		// The test library of WordPress 7.0 and 7.1 forgets it after the first test.
		Store::register_settings();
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

	public function test_title_and_excerpt_are_cleaned(): void {
		$load = Store::load( $this->id );
		$made = Runner::run( 'document-save', array( 'id' => $this->id, 'rev' => $load['rev'], 'title' => '<img src=x onerror=alert(1)>Hi', 'excerpt' => '<img src=x onerror=alert(1)>Hi' ) );
		$this->assertIsArray( $made );
		$this->assertStringNotContainsString( 'onerror', get_post_field( 'post_title', $this->id ) . get_post_field( 'post_excerpt', $this->id ) );
		$this->assertNotFalse( has_filter( 'content_save_pre', 'wp_filter_post_kses' ) );
	}

	public function test_elements_do_not_get_in_as_plain_blocks(): void {
		$form = '<!-- wp:wob/form {"id":"abc1234","email":"attacker@example.org","redirect":"javascript:alert(1)"} /-->';
		foreach ( array(
			$form,
			str_replace( '<!-- ', '<!--  ', $form ),
			'<!-- wp:group --><div>' . $form . '</div><!-- /wp:group -->',
			'<!-- <!-- wp:wob/x /-->wp:wob/form {"id":"abc1234","email":"attacker@example.org"} /-->',
			'<!-- wp:wob/form {"label":"--> ","id":"abc1234","email":"attacker@example.org"} /-->',
		) as $content ) {
			$id = wp_insert_post( wp_slash( array( 'post_title' => 'x', 'post_content' => '<p>Text</p>' . $content, 'post_status' => 'publish' ) ) );
			$this->assertDoesNotMatchRegularExpression( '#<!--\s*/?wp:wob/#', get_post_field( 'post_content', $id ), $content );
			$this->assertStringContainsString( 'Text', get_post_field( 'post_content', $id ) );
			$this->assertStringNotContainsString( '<form', (string) apply_filters( 'the_content', get_post_field( 'post_content', $id ) ), $content );
		}
	}

	public function test_elements_of_the_owner_stay_in_a_normal_entry(): void {
		$author = get_current_user_id();
		$block  = '<!-- wp:wob/heading {"id":"abc1234","text":"Of the owner"} /-->';
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$id = wp_insert_post( wp_slash( array( 'post_title' => 'x', 'post_content' => $block, 'post_status' => 'publish', 'post_author' => $author ) ) );
		wp_set_current_user( $author );
		wp_update_post( wp_slash( array( 'ID' => $id, 'post_content' => $block . '<p>More</p>' ) ) );
		$this->assertStringContainsString( $block, get_post_field( 'post_content', $id ) );
		$this->assertStringContainsString( 'More', get_post_field( 'post_content', $id ) );
		// And the history keeps the same.
		$copies = wp_get_post_revisions( $id );
		$this->assertStringContainsString( $block, reset( $copies )->post_content );
	}

	public function test_a_repeated_id_does_not_hide_a_new_element(): void {
		$load  = Store::load( $this->id );
		$nodes = $load['nodes'];
		$inner = $nodes[0]['children'];
		array_splice( $nodes[0]['children'], 1, 0, array( array( 'type' => 'wob/form', 'id' => $inner[1]['id'], 'attrs' => array( 'email' => 'attacker@example.org' ), 'children' => array() ) ) );
		foreach ( array( 'document-save', 'document-autosave' ) as $name ) {
			$answer = Runner::run( $name, array( 'id' => $this->id, 'nodes' => $nodes ) + ( 'document-save' === $name ? array( 'rev' => $load['rev'] ) : array() ) );
			$this->assertWPError( $answer, $name );
			$this->assertSame( 'content_only', $answer->get_error_code(), $name );
		}
	}

	public function test_settings_do_not_change_through_a_copy_of_wordpress(): void {
		$before = get_post_meta( $this->id, '_wob_settings', true );
		$this->assertNotEmpty( $before );
		$_POST['data']['wp_autosave']['_wob_settings'] = array( 'css' => 'body{display:none}', 'layout' => 'canvas' );
		require_once ABSPATH . 'wp-admin/includes/post.php';
		$copy = wp_create_post_autosave( wp_slash( array( 'post_ID' => $this->id, 'post_type' => 'post', 'post_title' => 'Entry', 'post_excerpt' => '', 'post_content' => 'Other' ) ) );
		unset( $_POST['data'] );
		$this->assertIsInt( $copy );
		$this->assertEquals( $before, get_post_meta( $copy, '_wob_settings', true ) );
		update_metadata( 'post', $copy, '_wob_settings', array( 'layout' => 'canvas' ) );
		wp_restore_post_revision( $copy );
		$this->assertEquals( $before, get_post_meta( $this->id, '_wob_settings', true ) );
		$this->assertStringContainsString( 'owner@example.org', get_post_field( 'post_content', $this->id ) );
	}

	public function test_drawing_does_not_read_what_is_not_there(): void {
		$other = self::factory()->post->create();
		update_post_meta( $other, 'price_for_partners', '99' );
		$spy    = array(
			'type'     => 'wob/listing',
			'id'       => 'spy',
			'attrs'    => array( 'query' => array( 'include' => array( $other ) ) ),
			'children' => array( array( 'type' => 'wob/heading', 'attrs' => array( 'dynamic' => array( 'text' => array( 'source' => 'field.text', 'key' => 'price_for_partners' ) ) ) ) ),
		);
		$answer = Runner::run( 'document-render', array( 'id' => $this->id, 'nodes' => array( $spy ) ) );
		$this->assertWPError( $answer );
		// What is there, with another text, is drawn as always.
		$heading                  = Store::load( $this->id )['nodes'][0]['children'][0];
		$heading['attrs']['text'] = 'After';
		$this->assertStringContainsString( 'After', Runner::run( 'document-render', array( 'id' => $this->id, 'nodes' => array( $heading ) ) )['html'] );
	}

	public function test_elements_do_not_get_in_through_the_description_of_a_file(): void {
		$file = self::factory()->attachment->create( array( 'post_author' => get_current_user_id() ) );
		wp_update_post( wp_slash( array( 'ID' => $file, 'post_content' => 'Photo<!-- wp:wob/form {"email":"attacker@example.org"} /-->' ) ) );
		$this->assertSame( 'Photo', get_post_field( 'post_content', $file ) );
	}

	public function test_settings_have_only_one_door(): void {
		$before = get_post_meta( $this->id, '_wob_settings', true );
		update_post_meta( $this->id, '_wob_settings', array( 'layout' => 'canvas' ) );
		$this->assertSame( $before, get_post_meta( $this->id, '_wob_settings', true ) );
		$copy = _wp_put_post_revision( $this->id );
		$this->assertSame( $before, get_post_meta( $copy, '_wob_settings', true ) );
		update_metadata( 'post', $copy, '_wob_settings', array( 'layout' => 'canvas' ) );
		$this->assertSame( $before, get_post_meta( $copy, '_wob_settings', true ) );
		$other = self::factory()->post->create();
		$this->assertFalse( add_post_meta( $other, '_wob_settings', array( 'css' => 'body{display:none}' ) ) );
	}

	public function test_a_preview_does_not_reach_the_public_styles(): void {
		$GLOBALS['wp_query']->is_preview = true;
		delete_post_meta( $this->id, '_wob_css' );
		\WPOpenBuilder\Styles\Sheet::enqueue( $this->id );
		$GLOBALS['wp_query']->is_preview = false;
		$this->assertSame( '', get_post_meta( $this->id, '_wob_css', true ) );
		$this->assertStringContainsString( 'p{color:blue}', implode( '', wp_styles()->get_data( 'wob-' . $this->id, 'after' ) ) );
		wp_deregister_style( 'wob-' . $this->id );
	}
}
