<?php
/**
 * Operations over the rest of WordPress.
 *
 * @package WPOpenBuilder
 */

use WPOpenBuilder\Ai\Connection;
use WPOpenBuilder\Net;
use WPOpenBuilder\Operations\Activity;
use WPOpenBuilder\Operations\Runner;

/**
 * As a person. What an AI cannot do is in AttackTest.
 */
class OperationsTest extends WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	private function run_ok( string $name, array $input = array() ): array {
		$result = Runner::run( $name, $input );
		$this->assertIsArray( $result, is_wp_error( $result ) ? $result->get_error_message() : '' );
		return $result;
	}

	private function undo( array $result ): void {
		$this->run_ok( 'activity-undo', array( 'id' => $result['activity_id'] ) );
	}

	public function test_every_operation_is_an_ability(): void {
		$public = array();
		foreach ( Runner::all() as $name => $definition ) {
			$ability = wp_get_ability( "wob/$name" );
			$this->assertNotNull( $ability, $name );
			$this->assertNotSame( '', $ability->get_description(), $name );
			if ( ! empty( $definition['tool'] ) ) {
				$public[] = $name;
			}
		}
		$this->assertLessThanOrEqual( 40, count( $public ), 'Too many tools confuse the AI.' );
	}

	public function test_entry(): void {
		$cat  = $this->run_ok(
			'term-save',
			array(
				'taxonomy' => 'category',
				'name'     => 'News',
			)
		);
		$made = $this->run_ok(
			'content-save',
			array(
				'title'   => 'First "entry" \\ here',
				'content' => '<p>Hello</p>',
				'terms'   => array( 'category' => array( 'news', 'nothing' ) ),
				'fields'  => array(
					'price'   => '10',
					'_secret' => 'x',
				),
			)
		);
		$this->assertSame( 'draft', $made['status'] );
		$this->assertSame( 'First "entry" \\ here', $made['title'] );
		$this->assertSame( array( 'term_not_found', 'field_not_allowed' ), array_column( $made['warnings'], 'code' ) );
		$this->assertSame( array( $cat['id'] ), wp_get_post_categories( $made['id'] ) );
		$this->assertSame( '', get_post_meta( $made['id'], '_secret', true ) );

		$read = $this->run_ok( 'content-get', array( 'id' => $made['id'] ) );
		$this->assertSame( '10', $read['fields']->price );
		$edit = array(
			'id'      => $made['id'],
			'rev'     => $read['rev'],
			'content' => '<p>Changed</p>',
			'fields'  => array( 'price' => '20' ),
		);
		$done = $this->run_ok( 'content-save', $edit );
		$this->assertSame( 'conflict', Runner::run( 'content-save', $edit )->get_error_code() );
		$this->undo( $done );
		$this->assertSame( '<p>Hello</p>', get_post_field( 'post_content', $made['id'] ) );
		$this->assertSame( '10', get_post_meta( $made['id'], 'price', true ) );

		$gone = $this->run_ok( 'content-trash', array( 'id' => $made['id'] ) );
		$this->assertSame( 'trash', get_post_status( $made['id'] ) );
		$this->undo( $gone );
		$this->assertSame( 'draft', get_post_status( $made['id'] ) );

		$found = $this->run_ok( 'content-list', array( 'search' => 'entry' ) );
		$this->assertSame( array( $made['id'] ), array_column( $found['entries'], 'id' ) );
	}

	public function test_builder_elements_do_not_enter_as_text(): void {
		$result = Runner::run( 'content-save', array( 'content' => '<!-- wp:wob/heading {"text":"x"} /-->' ) );
		$this->assertSame( 'use_document_tools', $result->get_error_code() );
	}

	public function test_menu(): void {
		$page = self::factory()->post->create( array( 'post_type' => 'page' ) );
		$menu = $this->run_ok(
			'menu-save',
			array(
				'name'  => 'Main',
				'items' => array(
					array(
						'label'    => 'Home',
						'object'   => 'page',
						'objectId' => $page,
						'items'    => array(
							array(
								'label' => 'Blog',
								'url'   => 'https://example.org/blog',
							),
						),
					),
				),
			)
		);
		$this->assertSame( 'Blog', $menu['menu']['items'][0]['items'][0]['label'] );
		$less = $this->run_ok(
			'menu-save',
			array(
				'id'    => $menu['menu']['id'],
				'items' => array(),
			)
		);
		$this->assertSame( array(), $less['menu']['items'] );
		$this->undo( $less );
		$this->assertSame( 'Home', $this->run_ok( 'menu-get' )['menus'][0]['items'][0]['label'] );
	}

	public function test_settings(): void {
		$page = self::factory()->post->create( array( 'post_type' => 'page' ) );
		$done = $this->run_ok(
			'settings-save',
			array(
				'site'    => array(
					'title'      => 'New name',
					'front_page' => $page,
				),
				'builder' => array( 'breakpoints' => array( 'mobile' => 600 ) ),
			)
		);
		$this->assertSame( 'New name', get_option( 'blogname' ) );
		$this->assertSame( 'page', get_option( 'show_on_front' ) );
		$this->assertSame(
			array(
				'mobile' => 600,
				'tablet' => 1024,
			),
			$done['builder']['breakpoints']
		);
		$this->undo( $done );
		$this->assertSame( 'Test Blog', get_option( 'blogname' ) );
		$this->assertSame( 'posts', get_option( 'show_on_front' ) );
		$bad = Runner::run( 'settings-save', array( 'site' => array( 'siteurl' => 'https://evil.test' ) ) );
		$this->assertWPError( $bad );
	}

	public function test_users(): void {
		$made = $this->run_ok(
			'user-save',
			array(
				'login' => 'ana',
				'email' => 'ana@example.org',
				'role'  => 'author',
			)
		);
		$this->assertSame( array( 'author' ), get_userdata( $made['id'] )->roles );
		foreach ( array( 'administrator', 'nothing' ) as $role ) {
			$this->assertSame(
				'role_not_allowed',
				Runner::run(
					'user-save',
					array(
						'id'   => $made['id'],
						'role' => $role,
					)
				)->get_error_code()
			);
		}
	}

	public function test_media(): void {
		$png  = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';
		$made = $this->run_ok(
			'media-upload',
			array(
				'data'     => $png,
				'filename' => 'dot.png',
				'alt'      => 'A dot',
			)
		);
		$this->assertSame( 'image/png', $made['type'] );
		$this->assertSame( 'A dot', $made['alt'] );
		foreach ( array( 'dot.php', 'dot.svg', 'dot.html', 'dot.php.png.phtml' ) as $name ) {
			$this->assertWPError(
				Runner::run(
					'media-upload',
					array(
						'data'     => base64_encode( '<?php echo 1;' ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
						'filename' => $name,
					)
				),
				$name
			);
		}
		wp_delete_attachment( $made['id'], true );
	}

	/**
	 * Nothing leaves the site towards a private network.
	 */
	public function test_private_addresses(): void {
		foreach ( array( 'http://127.0.0.1/', 'http://[::1]/', 'http://169.254.169.254/latest/meta-data/', 'http://10.0.0.8/', 'http://localhost:8080/', 'http://2130706433/', 'http://0x7f.1/', 'file:///etc/passwd', 'ftp://example.org/', str_replace( '|', '@', 'http://user:pass|example.org/' ), 'http://[::ffff:127.0.0.1]/' ) as $url ) {
			$this->assertWPError( Net::request( $url ), $url );
		}
	}

	public function test_activity_hides_secrets(): void {
		$this->run_ok(
			'content-save',
			array(
				'title'  => 'x',
				'fields' => array( 'api_key' => 'sk-123456' ),
			)
		);
		$this->assertStringNotContainsString( 'sk-123456', wp_json_encode( Activity::latest( 0, 1 ) ) );
	}

	/**
	 * An AI that writes a rule that does not exist finds out.
	 */
	public function test_an_ai_knows_when_a_design_will_not_show(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		Connection::set_current( Connection::find( Connection::create( get_current_user_id(), 'test', 'AI', 'oauth', 'publish', 0 ) ) );
		$make = static fn( array $rules ): array => array_column(
			Runner::run(
				'document-create',
				array(
					'type'     => 'wob_template',
					'title'    => 'Header',
					'html'     => '<p>x</p>',
					'settings' => array( 'template' => array( 'kind' => 'header' ) + $rules ),
				)
			)['warnings'] ?? array(),
			'code'
		);
		$this->assertSame( array( 'unknown_condition' ), $make( array( 'include' => array( array( 'type' => 'all' ) ) ) ) );
		$this->assertSame( array( 'unknown_condition' ), $make( array( 'include' => array( 'everywhere' ) ) ) );
		$this->assertSame( array( 'shown_nowhere' ), $make( array() ) );
		$this->assertSame( array(), $make( array( 'include' => array( 'all', 'singular:post' ), 'exclude' => array( '404' ) ) ) ); // phpcs:ignore WordPress.Arrays
		Connection::set_current( null );
		$this->assertSame( array(), $make( array() ), 'A person sees it in the editor' );
		$this->assertStringContainsString( '"include"', stripslashes( (string) wp_json_encode( wp_get_ability( 'wob/document-create' )->get_input_schema() ) ) );
	}
}
