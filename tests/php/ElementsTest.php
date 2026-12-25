<?php
/**
 * Every element, also with hostile content.
 *
 * @package WPOpenBuilder
 */

use WPOpenBuilder\Document\Store;
use WPOpenBuilder\Document\Tree;
use WPOpenBuilder\Elements\Registry;
use WPOpenBuilder\Elements\Renderer;
use WPOpenBuilder\Elements\Sanitizer;

/**
 * A new element is covered from the moment its folder exists.
 */
class ElementsTest extends WP_UnitTestCase {

	private const ATTACKS = array(
		'"><script>alert(1)</script>',
		'\' onmouseover=alert(1) x=\'',
		'" onfocus="alert(1)" autofocus="',
		'javascript:alert(1)',
		'</style><script>alert(1)</script>',
		'--><img src=x onerror=alert(1)>',
		'<svg onload=alert(1)>',
		'<iframe srcdoc="<script>alert(1)</script>"></iframe>',
	);

	/**
	 * One entry to show, and nobody logged in with special powers.
	 */
	public function set_up() {
		parent::set_up();
		$GLOBALS['wp_script_modules'] = new WP_Script_Modules(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		self::factory()->post->create_many( 3 );
		$this->go_to( get_permalink( self::factory()->post->create( array( 'post_content' => 'Body' ) ) ) );
		the_post();
	}

	/**
	 * Leaves the state of the render as it was.
	 */
	public function tear_down() {
		Renderer::$editing = false;
		Renderer::$ghost   = false;
		parent::tear_down();
	}

	/**
	 * Builds a node.
	 *
	 * @param string $type     Name without prefix.
	 * @param array  $attrs    Attributes.
	 * @param array  $children Children.
	 */
	private static function node( string $type, array $attrs = array(), array $children = array() ): array {
		$used = array();
		return Tree::with_ids( array( compact( 'attrs', 'children' ) + array( 'type' => "wob/$type" ) ), $used )[0];
	}

	/**
	 * Names of every element, for the data providers.
	 */
	public function names(): array {
		return array_map( static fn( string $dir ): array => array( basename( $dir ) ), glob( dirname( __DIR__, 2 ) . '/elements/*' ) );
	}

	/**
	 * A value of the type that a control expects, with an attack inside.
	 *
	 * @param array  $control Control.
	 * @param string $attack  Text.
	 */
	private function value( array $control, string $attack ): mixed {
		return match ( $control['type'] ) {
			'items'   => array( array_map( fn( array $field ) => $this->value( $field, $attack ), array_column( $control['fields'], null, 'name' ) ) ),
			'image'   => array(
				'url' => $attack,
				'alt' => $attack,
			),
			'gallery' => array(
				array(
					'url' => $attack,
					'alt' => $attack,
				),
			),
			'link'    => array(
				'url'    => $attack,
				'newTab' => true,
			),
			'select'  => array_key_last( $control['options'] ),
			'number'  => 3,
			'toggle'  => true,
			'query'   => array( 'type' => $attack ),
			'icon'    => 'star',
			default   => $attack,
		};
	}

	/**
	 * Fails if the browser could run something.
	 *
	 * @param string $html HTML.
	 * @param string $what For the message.
	 */
	private function assert_harmless( string $html, string $what ): void {
		$tags = new WP_HTML_Tag_Processor( $html );
		while ( $tags->next_tag() ) {
			$this->assertNotContains( $tags->get_tag(), array( 'OBJECT', 'EMBED', 'BASE' ), $what );
			if ( 'SCRIPT' === $tags->get_tag() && 'application/ld+json' !== $tags->get_attribute( 'type' ) ) {
				$this->assertStringNotContainsString( 'alert', $tags->get_modifiable_text(), $what );
			}
			foreach ( $tags->get_attribute_names_with_prefix( '' ) as $name ) {
				$this->assertStringStartsNotWith( 'on', $name, "$what: $html" );
				$this->assertNotSame( 'srcdoc', $name, $what );
				if ( in_array( $name, array( 'href', 'src', 'action', 'data-wob-embed', 'data-full', 'data-url', 'poster', 'formaction' ), true ) ) {
					$this->assertDoesNotMatchRegularExpression( '/^\s*(javascript|data:text)/i', (string) $tags->get_attribute( $name ), "$what: $name" );
				}
			}
		}
	}

	/**
	 * Nothing that is saved in an element can run in the browser of a visitor.
	 *
	 * @dataProvider names
	 * @param string $name Element.
	 */
	public function test_hostile_content( string $name ) {
		$controls = Registry::controls( "wob/$name" );
		foreach ( self::ATTACKS as $attack ) {
			$attrs = array_map( fn( array $control ) => $this->value( $control, $attack ), $controls );
			// These two print HTML that was cleaned when it was saved.
			$raw            = array_filter( $attrs, static fn( string $key ): bool => ! in_array( $controls[ $key ]['type'], array( 'html', 'overrides' ), true ), ARRAY_FILTER_USE_KEY );
			$raw           += array(
				'attributes' => array(
					'title'   => $attack,
					'onclick' => 'alert(1)',
				),
				'label'      => $attack,
				'cssClass'   => $attack,
			);
			$issues         = array();
			$clean          = Sanitizer::attrs( "wob/$name", $attrs + $raw, $issues, true );
			$nodes          = array( self::node( $name, $clean ), self::node( $name, $raw ) );
			foreach ( array( false, true ) as $editing ) {
				Renderer::$editing = $editing;
				foreach ( $nodes as $i => $node ) {
					$html = Renderer::node( $node );
					$this->assert_harmless( str_replace( 'data-wob-edit', 'data-edit', $html ), "$name/$i/" . (int) $editing );
				}
			}
			Renderer::$editing = false;
			$this->assert_harmless( Tree::serialize( $nodes ), "$name saved" );
		}
		$this->assertTrue( Registry::has( "wob/$name" ) );
	}

	/**
	 * What an element says about itself is coherent, and its starting content is accepted as it is.
	 *
	 * @dataProvider names
	 * @param string $name Element.
	 */
	public function test_definition( string $name ) {
		$definition = Registry::get( "wob/$name" );
		$wob        = $definition['wob'];
		foreach ( $wob['controls'] ?? array() as $control ) {
			$this->assertArrayHasKey( $control['name'], $definition['attributes'], "$name: {$control['name']} has no attribute" );
			$this->assertNotEmpty( $control['label'], $name );
		}
		$samples = array( self::node( $name, (array) ( $wob['template'] ?? array() ), $wob['children'] ?? array() ) );
		foreach ( $wob['variants'] ?? array() as $variant ) {
			$samples[] = self::node( $name, (array) ( $variant['attrs'] ?? array() ) + (array) ( $wob['template'] ?? array() ), $variant['children'] ?? $wob['children'] ?? array() );
		}
		$issues = array();
		$clean  = Sanitizer::nodes( $samples, $issues, true );
		$this->assertSame( array(), $issues, $name );
		$this->assertEquals( $samples, $clean, $name );

		// Always one box with its class, in the editor and on the site.
		Renderer::$editing = true;
		foreach ( $clean as $node ) {
			$html = Renderer::node( $node );
			$tags = new WP_HTML_Tag_Processor( $html );
			$this->assertTrue( $tags->next_tag(), $name );
			$this->assertSame( $node['id'], $tags->get_attribute( 'data-wob-id' ), "$name: $html" );
		}
		$this->assertStringNotContainsString( '$', Registry::base_css( "wob/$name" ), $name );
	}

	/**
	 * A normal page does not load any script of the plugin.
	 */
	public function test_static_page_has_no_scripts() {
		$html = Renderer::document(
			array(
				self::node(
					'container',
					array(),
					array(
						self::node( 'heading', array( 'text' => 'Hi' ) ),
						self::node( 'text', array( 'text' => '<p>Hi</p>' ) ),
						self::node( 'button', array( 'text' => 'Hi' ) ),
						self::node( 'image', array( 'image' => array( 'url' => 'https://example.org/a.png' ) ) ),
						self::node( 'accordion' ),
						self::node( 'menu' ),
					)
				),
			)
		);
		$this->assertStringNotContainsString( '<script', $html );
		$modules = ( new ReflectionMethod( wp_script_modules(), 'get_marked_for_enqueue' ) );
		$this->assertSame( array(), array_filter( array_keys( $modules->invoke( wp_script_modules() ) ), static fn( string $id ): bool => str_starts_with( $id, 'wob-' ) ) );
	}

	/**
	 * The editor receives its texts, options in order and designs.
	 */
	public function test_editor_definitions() {
		$all = array_column( Registry::for_editor(), null, 'name' );
		$this->assertCount( count( Registry::all() ), $all );
		$this->assertNotEmpty( $all['wob/container']['variants'] );
		$this->assertIsArray( $all['wob/form']['controls'][1]['fields'][0]['options'][0] );
		$this->assertNotFalse( wp_json_encode( $all ) );
	}

	/**
	 * A listing repeats its content, and in the editor only the first copy can be chosen.
	 */
	public function test_listing() {
		$list = self::node(
			'listing',
			array(
				'query' => array(
					'type'    => 'post',
					'perPage' => 2,
				),
				'pages' => 'numbers',
			),
			array( self::node( 'heading', array( 'dynamic' => array( 'text' => array( 'source' => 'post.title' ) ) ) ) )
		);
		$html = Renderer::node( $list );
		$this->assertSame( 2, substr_count( $html, 'class="wob-item"' ) );
		$this->assertStringContainsString( 'page-' . $list['id'] . '=2', $html );
		$this->assertSame( get_queried_object_id(), get_the_ID(), 'The page keeps its own entry' );
		Renderer::$editing = true;
		$this->assertSame( 1, substr_count( Renderer::node( $list ), 'data-wob-id="' . $list['children'][0]['id'] . '"' ) );
	}

	/**
	 * Every element comes back as it was, with all its children and only once.
	 */
	public function test_saving_twice_changes_nothing() {
		foreach ( json_decode( wp_json_encode( \WPOpenBuilder\Elements\Registry::for_editor() ), true ) as $element ) {
			foreach ( array_merge( array( array() ), $element['variants'] ) as $variant ) {
				$node  = array(
					'type'     => $element['name'],
					'attrs'    => array_merge( $element['template'], $variant['attrs'] ?? array() ),
					'children' => $variant['children'] ?? $element['children'],
				);
				$nodes = \WPOpenBuilder\Document\Tree::with_ids( \WPOpenBuilder\Elements\Sanitizer::nodes( array( $node ) ) );
				$raw   = \WPOpenBuilder\Document\Tree::serialize( $nodes );
				$again = \WPOpenBuilder\Elements\Sanitizer::nodes( \WPOpenBuilder\Document\Tree::parse( $raw ) );
				$this->assertSame( $this->shape( $nodes ), $this->shape( $again ), $element['name'] );
				$this->assertSame( $raw, \WPOpenBuilder\Document\Tree::serialize( $again ), $element['name'] );
				$this->assertStringNotContainsString( '%%', $raw, $element['name'] );
			}
		}
	}

	/**
	 * Types and ids, with their order.
	 *
	 * @param array $nodes Nodes.
	 */
	private function shape( array $nodes ): array {
		return array_map( fn( array $node ): array => array( $node['type'], $node['id'], $this->shape( $node['children'] ) ), $nodes );
	}

	/**
	 * The filter changes the listing through its address.
	 */
	public function test_filter() {
		$term = self::factory()->category->create( array( 'slug' => 'news' ) );
		wp_set_post_categories( self::factory()->post->create( array( 'post_title' => 'Only this' ) ), array( $term ) );
		$list   = self::node( 'listing', array( 'query' => array( 'type' => 'post' ) ), array( self::node( 'heading', array( 'dynamic' => array( 'text' => array( 'source' => 'post.title' ) ) ) ) ) );
		$filter = self::node(
			'filter',
			array(
				'listing' => $list['id'],
				'all'     => 'All',
			)
		);
		$_GET[ 'filter-' . $list['id'] ] = array( 'category:news' );
		$html                            = Renderer::node( $list );
		$this->assertSame( 1, substr_count( $html, 'class="wob-item"' ) );
		$this->assertStringContainsString( 'Only this', $html );
		$this->assertStringContainsString( 'aria-current="true">', Renderer::node( $filter ) );
		unset( $_GET[ 'filter-' . $list['id'] ] );
	}

	/**
	 * A component accepts different content in each place, and nothing else.
	 */
	public function test_component_overrides() {
		$id    = self::factory()->post->create(
			array(
				'post_type' => 'wob_component',
				'post_name' => 'card',
			)
		);
		$inner = self::node( 'heading', array( 'text' => 'Original' ) );
		Store::save( $id, array( $inner ) );
		$html = Renderer::node(
			self::node(
				'component',
				array(
					'ref'       => 'card',
					'overrides' => array(
						$inner['id'] => array(
							'text' => 'Changed',
							'css'  => 'body{display:none}',
						),
					),
				)
			)
		);
		$this->assertStringContainsString( 'Changed', $html );
		$this->assertStringNotContainsString( 'Original', $html );
		$this->assertStringNotContainsString( 'display:none', $html );
	}

	/**
	 * The example of the documentation works as it says.
	 */
	public function test_example_of_another_plugin() {
		require_once dirname( __DIR__, 2 ) . '/examples/wob-example/wob-example.php';
		Registry::add( dirname( __DIR__, 2 ) . '/examples/wob-example/elements/rating' );

		$node = array(
			'type'     => 'example/rating',
			'id'       => 'abc123',
			'attrs'    => array(
				'stars'      => 4,
				'text'       => '<b>Good</b> coffee',
				'conditions' => array(
					'match' => 'all',
					'rules' => array(
						array(
							'type'  => 'example_weekday',
							'value' => wp_date( 'N' ),
						),
					),
				),
			),
			'children' => array(),
		);
		$html = Renderer::nodes( array( $node ) );
		$this->assertStringContainsString( '★★★★☆', $html );
		$this->assertStringContainsString( 'wob-example-rating', $html );
		$this->assertStringNotContainsString( '<b>', $html );

		$node['attrs']['conditions']['rules'][0]['value'] = '0';
		$this->assertSame( '', trim( Renderer::nodes( array( $node ) ) ) );

		$node['attrs'] = array( 'dynamic' => array( 'text' => array( 'source' => 'example.entries' ) ) );
		$this->assertStringContainsString( '>' . wp_count_posts()->publish . '<', Renderer::nodes( array( $node ) ) );
	}
}
