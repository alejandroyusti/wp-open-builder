<?php
/**
 * Storage, styles and operations.
 *
 * @package WPOpenBuilder
 */

use WPOpenBuilder\Design\Classes;
use WPOpenBuilder\Document\Store;
use WPOpenBuilder\Document\Tree;
use WPOpenBuilder\Elements\Registry;
use WPOpenBuilder\Styles\Compiler;

/**
 * Covers what must never lose the work of a person.
 */
class DocumentTest extends WP_UnitTestCase {

	/**
	 * Every test runs as an administrator.
	 */
	public function set_up() {
		parent::set_up();
		// The test library of WordPress 7.0 and 7.1 forgets it after the first test.
		Store::register_settings();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	/**
	 * A small tree.
	 */
	private function nodes(): array {
		return array(
			array(
				'type'     => 'wob/container',
				'id'       => 'box1',
				'attrs'    => array( 'styles' => array( 'base' => array( 'default' => array( 'padding' => '10px' ) ) ) ),
				'children' => array(
					array(
						'type'     => 'wob/heading',
						'id'       => 'title1',
						'attrs'    => array(
							'text'       => 'Hola -- <em>"mundo"</em> & más',
							'level'      => 1,
							'extensions' => array( 'other-plugin' => array( 'a' => 'kept' ) ),
						),
						'children' => array(),
					),
				),
			),
		);
	}

	/**
	 * Runs an operation as WordPress would.
	 *
	 * @param string $name  Name.
	 * @param array  $input Input.
	 */
	private function op( string $name, array $input ): array|WP_Error {
		return wp_get_ability( 'wob/' . $name )->execute( $input );
	}

	/**
	 * What is saved is read again without a change, also through the database.
	 */
	public function test_round_trip() {
		$id = self::factory()->post->create( array( 'post_type' => 'page' ) );
		$this->assertIsArray( Store::save( $id, $this->nodes() ) );
		$this->assertEquals( $this->nodes(), Store::load( $id )['nodes'] );
		$content = get_post( $id )->post_content;
		$this->assertStringContainsString( '<h1>Hola -- <em>"mundo"</em> &amp; más</h1>', $content );
		// Saving again writes exactly the same.
		$this->assertSame( $content, Tree::serialize( Tree::parse( $content ) ) );
	}

	/**
	 * Without the plugin, WordPress still shows the text.
	 */
	public function test_text_survives_without_the_plugin() {
		$content = Tree::serialize( $this->nodes() );
		foreach ( array_keys( Registry::all() ) as $name ) {
			unregister_block_type( $name );
		}
		$html = do_blocks( $content );
		foreach ( Registry::all() as $definition ) {
			register_block_type_from_metadata( $definition['dir'] );
		}
		$this->assertStringContainsString( '<h1>Hola', $html );
	}

	/**
	 * Blocks of others keep every byte, also inside our boxes.
	 */
	public function test_foreign_blocks_stay_intact() {
		$raw     = "<!-- wp:acme/thing {\"x\":\"\\u003cb\\u003e\"} -->\n<div class=\"a\">1  2</div><!-- wp:acme/inner /-->\n<!-- /wp:acme/thing -->";
		$content = "<!-- wp:wob/container {\"id\":\"box2\"} -->\n$raw\n<!-- /wp:wob/container -->\n\n$raw\n\n<p>loose</p>";
		$nodes   = Tree::parse( $content );
		$this->assertCount( 3, $nodes );
		$this->assertSame( $raw, $nodes[0]['children'][0]['attrs']['raw'] );
		$this->assertSame( $raw, $nodes[1]['attrs']['raw'] );
		$this->assertNotSame( $nodes[0]['children'][0]['id'], $nodes[1]['id'] );
		$this->assertEquals( $nodes, Tree::parse( Tree::serialize( $nodes ) ) );
	}

	/**
	 * Attributes that nobody knows are kept for people and reported.
	 */
	public function test_unknown_attributes_are_kept_and_reported() {
		$id                                 = self::factory()->post->create( array( 'post_type' => 'page' ) );
		$nodes                              = $this->nodes();
		$nodes[0]['attrs']['fromTheFuture'] = 'x';
		$result                             = $this->op( 'document-save', array( 'id' => $id, 'rev' => Store::load( $id )['rev'], 'nodes' => $nodes ) );
		$this->assertSame( 'unknown_attribute', $result['warnings'][0]['code'] );
		$this->assertSame( 'x', Store::load( $id )['nodes'][0]['attrs']['fromTheFuture'] );
	}

	/**
	 * The second of two editions is told, and the first one is not lost.
	 */
	public function test_conflict() {
		$id     = $this->op( 'document-create', array( 'title' => 'A', 'nodes' => $this->nodes() ) )['id'];
		$rev    = Store::load( $id )['rev'];
		$edit   = static fn( string $text ): array => array( 'id' => $id, 'rev' => $rev, 'changes' => array( array( 'do' => 'set', 'id' => 'title1', 'attrs' => array( 'text' => $text ) ) ) );
		$this->assertIsArray( $this->op( 'document-edit', $edit( 'first' ) ) );
		$second = $this->op( 'document-edit', $edit( 'second' ) );
		$this->assertWPError( $second );
		$this->assertSame( 'conflict', $second->get_error_code() );
		$this->assertSame( 'first', Tree::find( Store::load( $id )['nodes'], 'title1' )['attrs']['text'] );
		// A change made by another plugin also counts.
		$rev = Store::load( $id )['rev'];
		wp_update_post( array( 'ID' => $id, 'post_content' => '<!-- wp:paragraph --><p>x</p><!-- /wp:paragraph -->' ) );
		$this->assertSame( 'conflict', $this->op( 'document-edit', $edit( 'third' ) )->get_error_code() );
	}

	/**
	 * Every kind of small change.
	 */
	public function test_edits() {
		$id     = $this->op( 'document-create', array( 'title' => 'A', 'nodes' => $this->nodes() ) )['id'];
		$change = function ( array ...$changes ) use ( $id ) {
			$result = $this->op( 'document-edit', array( 'id' => $id, 'rev' => Store::load( $id )['rev'], 'changes' => $changes ) );
			$this->assertNotWPError( $result );
			return Store::load( $id )['nodes'];
		};
		$nodes  = $change( array( 'do' => 'insert', 'parent' => 'box1', 'position' => 0, 'html' => '<a class="btn" href="/x">Go</a>', 'css' => '.btn{color:red}' ) );
		$this->assertSame( 'wob/button', $nodes[0]['children'][0]['type'] );
		$this->assertSame( 'red', $nodes[0]['children'][0]['attrs']['styles']['base']['default']['color'] );
		$button = $nodes[0]['children'][0]['id'];
		$nodes  = $change( array( 'do' => 'move', 'id' => $button, 'after' => 'title1' ), array( 'do' => 'style', 'id' => 'title1', 'device' => 'mobile', 'rules' => array( 'color' => 'blue' ) ) );
		$this->assertSame( $button, $nodes[0]['children'][1]['id'] );
		$this->assertSame( 'blue', $nodes[0]['children'][0]['attrs']['styles']['mobile']['default']['color'] );
		$nodes = $change( array( 'do' => 'duplicate', 'id' => 'title1' ), array( 'do' => 'remove', 'id' => $button ) );
		$this->assertCount( 2, $nodes[0]['children'] );
		$this->assertNotSame( 'title1', $nodes[0]['children'][1]['id'] );
		// If one fails, none is applied.
		$before = Store::load( $id );
		$bad    = $this->op( 'document-edit', array( 'id' => $id, 'rev' => $before['rev'], 'changes' => array( array( 'do' => 'remove', 'id' => 'title1' ), array( 'do' => 'move', 'id' => 'box1', 'parent' => $nodes[0]['children'][1]['id'] ) ) ) );
		$this->assertWPError( $bad );
		$this->assertSame( $before, Store::load( $id ) );
	}

	/**
	 * Trying does not save.
	 */
	public function test_dry_run() {
		$id     = $this->op( 'document-create', array( 'title' => 'A', 'nodes' => $this->nodes() ) )['id'];
		$before = Store::load( $id );
		$result = $this->op( 'document-edit', array( 'id' => $id, 'rev' => $before['rev'], 'dry_run' => true, 'changes' => array( array( 'do' => 'style', 'id' => 'title1', 'rules' => array( 'color' => 'red;}' ) ) ) ) );
		$this->assertTrue( $result['dry_run'] );
		$this->assertSame( 'invalid_style', $result['warnings'][0]['code'] );
		$this->assertSame( $before, Store::load( $id ) );
	}

	/**
	 * A change in a class touches only the pages that use it.
	 */
	public function test_a_class_refreshes_only_its_pages() {
		$this->op( 'design-class-save', array( 'id' => 'card', 'label' => 'Card', 'styles' => array( 'base' => array( 'default' => array( 'color' => 'red' ) ) ) ) );
		$nodes                        = $this->nodes();
		$nodes[0]['attrs']['classes'] = array( 'card' );
		$with                         = $this->op( 'document-create', array( 'title' => 'A', 'nodes' => $nodes ) )['id'];
		$without                      = $this->op( 'document-create', array( 'title' => 'B', 'nodes' => $this->nodes() ) )['id'];
		update_post_meta( $with, '_wob_css', 'x.css' );
		update_post_meta( $without, '_wob_css', 'y.css' );
		$result = $this->op( 'design-class-save', array( 'id' => 'card', 'label' => 'Card', 'styles' => array( 'base' => array( 'default' => array( 'color' => 'green' ) ) ) ) );
		$this->assertSame( array( $with ), $result['pages'] );
		$this->assertSame( '', get_post_meta( $with, '_wob_css', true ) );
		$this->assertSame( 'y.css', get_post_meta( $without, '_wob_css', true ) );
		$this->assertStringContainsString( '.wob .wob-c-card{color:green}', Compiler::document( Store::load( $with )['nodes'] ) );
	}

	/**
	 * A document of an older format is converted, and its old version is still in the history.
	 */
	public function test_migration_can_be_reverted() {
		$old = '<!-- wp:wob/button {"id":"b1","label":"Old text"} /-->';
		$id  = self::factory()->post->create( array( 'post_type' => 'page', 'post_content' => $old ) );
		update_post_meta( $id, '_wob_version', '0' );
		$document = Store::load( $id );
		$this->assertSame( 'Old text', $document['nodes'][0]['attrs']['text'] );
		$this->op( 'document-save', array( 'id' => $id, 'rev' => $document['rev'], 'nodes' => $document['nodes'] ) );
		$this->assertSame( (string) Store::FORMAT, (string) get_post_meta( $id, '_wob_version', true ) );
		$versions = $this->op( 'document-history', array( 'id' => $id ) )['versions'];
		$this->assertStringContainsString( 'Old text', get_post( end( $versions )['revision'] )->post_content );
		$this->assertStringContainsString( '"label"', get_post( end( $versions )['revision'] )->post_content );
	}

	/**
	 * Going back to an older version, with its page settings.
	 */
	public function test_restore() {
		$id = $this->op( 'document-create', array( 'title' => 'A', 'nodes' => $this->nodes(), 'settings' => array( 'layout' => 'canvas' ) ) )['id'];
		$this->op( 'document-save', array( 'id' => $id, 'rev' => Store::load( $id )['rev'], 'nodes' => array(), 'settings' => array( 'layout' => 'full' ) ) );
		$this->assertSame( array(), Store::load( $id )['nodes'] );
		$versions = $this->op( 'document-history', array( 'id' => $id ) )['versions'];
		$this->assertNotWPError( $this->op( 'document-restore', array( 'id' => $id, 'revision' => $versions[1]['revision'] ) ) );
		$this->assertCount( 1, Store::load( $id )['nodes'] );
		$this->assertSame( 'canvas', Store::load( $id )['settings']['layout'] );
	}

	/**
	 * The editor and the site write the same CSS.
	 *
	 * @dataProvider styles
	 * @param array  $nodes Nodes.
	 * @param string $css   Expected CSS.
	 */
	public function test_styles( array $nodes, string $css ) {
		$base = implode( '', array_map( array( Registry::class, 'base_css' ), array_unique( array_column( $nodes, 'type' ) ) ) );
		$this->assertSame( $base . $css, Compiler::document( $nodes ) );
	}

	/**
	 * Examples shared with the editor.
	 */
	public function styles(): array {
		$examples = json_decode( file_get_contents( dirname( __DIR__ ) . '/fixtures/styles.json' ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		return array_map( static fn( array $example ): array => array( $example['nodes'], $example['css'] ), array_column( $examples, null, 'name' ) );
	}

	/**
	 * A visitor sees the elements, their styles and no scripts of ours.
	 */
	public function test_page_for_visitors() {
		$id = $this->op( 'document-create', array( 'title' => 'A', 'status' => 'publish', 'nodes' => $this->nodes() ) )['id'];
		$this->go_to( get_permalink( $id ) );
		ob_start();
		the_post();
		the_content();
		$html = ob_get_clean();
		$this->assertStringContainsString( '<div class="wob"><div class="wob-container wob-box1"><h1 class="wob-heading">Hola -- <em>"mundo"</em> &amp; más</h1></div></div>', $html );
		$this->assertTrue( wp_style_is( 'wob-' . $id ) );
		$this->assertStringContainsString( 'Hola', get_the_excerpt( $id ) );
		// The filters of WordPress are back for the next entry.
		$this->assertStringContainsString( '<p>', apply_filters( 'the_content', "one\n\ntwo" ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
	}

	/**
	 * A page that shows the content of others does not receive paragraphs of WordPress in the middle.
	 */
	public function test_content_inside_content() {
		$other  = self::factory()->post->create( array( 'post_content' => "one\n\ntwo" ) );
		$card   = array(
			'type'     => 'wob/post-content',
			'id'       => 'inner1',
			'attrs'    => array(),
			'children' => array(),
		);
		$list   = array(
			'type'     => 'wob/listing',
			'id'       => 'list11',
			'attrs'    => array( 'query' => array( 'include' => array( $other ) ) ),
			'children' => array( $card ),
		);
		$html   = array(
			'type'     => 'wob/html',
			'id'       => 'html11',
			'attrs'    => array( 'html' => "<ul>\n<li>a</li>\n\n<li>b</li>\n</ul>" ),
			'children' => array(),
		);
		$id     = $this->op( 'document-create', array( 'title' => 'A', 'status' => 'publish', 'nodes' => array( $list, $html ) ) )['id'];
		$this->go_to( get_permalink( $id ) );
		the_post();
		ob_start();
		the_content();
		$page = ob_get_clean();
		$this->assertStringContainsString( '<p>one</p>', $page );
		$this->assertStringContainsString( "<li>a</li>\n\n<li>b</li>", $page );
	}

	/**
	 * A component cannot be inside itself.
	 */
	public function test_component_loop() {
		if ( ! Registry::has( 'wob/component' ) ) {
			$this->markTestSkipped();
		}
		$a    = $this->op( 'document-create', array( 'type' => 'wob_component', 'title' => 'One', 'nodes' => array() ) );
		$b    = $this->op( 'document-create', array( 'type' => 'wob_component', 'title' => 'Two', 'nodes' => array( array( 'type' => 'wob/component', 'attrs' => array( 'ref' => $a['slug'] ) ) ) ) );
		$loop = $this->op( 'document-save', array( 'id' => $a['id'], 'rev' => $a['rev'], 'nodes' => array( array( 'type' => 'wob/component', 'attrs' => array( 'ref' => $b['slug'] ) ) ) ) );
		$this->assertSame( 'component_loop', $loop->get_error_code() );
	}

	/**
	 * A preview uses the settings of the draft, and they are cleaned like the others.
	 */
	public function test_preview_settings() {
		$id = $this->op( 'document-create', array( 'title' => 'A', 'nodes' => $this->nodes(), 'settings' => array( 'layout' => 'full' ), 'status' => 'publish' ) )['id'];
		require_once ABSPATH . 'wp-admin/includes/post.php';
		$copy = wp_create_post_autosave( wp_slash( array( 'post_ID' => $id, 'post_type' => 'page', 'post_title' => 'A', 'post_excerpt' => '', 'post_content' => 'Other' ) ) );
		update_metadata( 'post', $copy, '_wob_settings', array( 'layout' => 'canvas', 'css' => 'p{color:red}</style><script>steal()</script>' ) );
		$GLOBALS['post'] = get_post( $id ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride
		add_filter( 'get_post_metadata', '_wp_preview_meta_filter', 10, 4 );
		$settings = Store::load( $id )['settings'];
		remove_filter( 'get_post_metadata', '_wp_preview_meta_filter', 10 );
		$this->assertSame( 'canvas', $settings['layout'] );
		$this->assertStringNotContainsString( '<', $settings['css'] ?? '' );
		$this->assertSame( 'full', Store::load( $id )['settings']['layout'] );
	}
}
