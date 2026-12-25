<?php
/**
 * Ready-made designs.
 *
 * @package WPOpenBuilder
 */

use WPOpenBuilder\Document\Tree;
use WPOpenBuilder\Elements\Renderer;
use WPOpenBuilder\Operations\Library;
use WPOpenBuilder\Operations\Runner;

/**
 * Every design of the folder has to work without a warning.
 */
class LibraryTest extends WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	public function designs(): array {
		$out = array();
		foreach ( glob( dirname( __DIR__, 2 ) . '/library/*.html' ) as $file ) {
			$name         = basename( $file, '.html' );
			$out[ $name ] = array( $name );
		}
		return $out;
	}

	/**
	 * @dataProvider designs
	 */
	public function test_every_design( string $name ): void {
		$design = Library::get( $name );
		$this->assertIsArray( $design );
		$this->assertArrayNotHasKey( 'warnings', $design, wp_json_encode( $design['warnings'] ?? array() ) );
		$this->assertNotEmpty( $design['nodes'] );
		$types = array_unique( array_map( static fn( array $item ): string => $item['node']['type'], Tree::index( $design['nodes'] ) ) );
		$this->assertNotContains( 'wob/html', $types, 'A person could not edit it with the mouse.' );

		$made = Runner::run(
			'document-create',
			array(
				'title' => $name,
				'nodes' => $design['nodes'],
			)
		);
		$this->assertIsArray( $made, is_wp_error( $made ) ? $made->get_error_message() : '' );
		$this->assertStringNotContainsString( '{{', get_post_field( 'post_content', $made['id'] ) );
		$this->assertNotSame( '', trim( wp_strip_all_tags( Renderer::document( $design['nodes'] ) ) ) );
	}

	public function test_own_designs(): void {
		$nodes = Library::get( 'call' )['nodes'];
		$saved = Runner::run(
			'library-save',
			array(
				'title' => 'My banner',
				'nodes' => $nodes,
			)
		);
		$this->assertIsArray( $saved );
		$first = Runner::run( 'library-list', array() )['designs'][0];
		$this->assertSame( 'My banner', $first['title'] );
		$this->assertTrue( $first['own'] );
		$copy = Runner::run( 'library-get', array( 'id' => $first['id'] ) );
		$this->assertNotSame( $nodes[0]['id'], $copy['nodes'][0]['id'], 'A copy is independent.' );
		Runner::run( 'library-delete', array( 'id' => $first['id'] ) );
		$this->assertNotSame( 'My banner', Runner::run( 'library-list', array() )['designs'][0]['title'] );
	}
}
