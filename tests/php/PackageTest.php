<?php
/**
 * Sites as packages, and changing an address.
 *
 * @package WPOpenBuilder
 */

use WPOpenBuilder\Design\Classes;
use WPOpenBuilder\Design\Records;
use WPOpenBuilder\Design\Variables;
use WPOpenBuilder\Document\Store;
use WPOpenBuilder\Import\Package;
use WPOpenBuilder\Operations\Activity;
use WPOpenBuilder\Operations\Menus;
use WPOpenBuilder\Operations\Runner;

/**
 * Takes a site out, brings it back and removes it.
 */
class PackageTest extends WP_UnitTestCase {

	/**
	 * Works as an administrator.
	 */
	public function set_up(): void {
		parent::set_up();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		wp_get_current_user()->add_cap( 'unfiltered_html' );
	}

	/**
	 * Leaves no files.
	 */
	public function tear_down(): void {
		$this->remove_added_uploads();
		parent::tear_down();
	}

	/**
	 * Runs an operation that has to work.
	 *
	 * @param string $name  Operation.
	 * @param array  $input Input.
	 */
	private function run_ok( string $name, array $input ): array {
		$answer = Runner::run( $name, $input );
		$this->assertNotWPError( $answer );
		return $answer;
	}

	/**
	 * Makes a small site: image, class, color, component, popup, header, menu, category and front page.
	 */
	private function site(): array {
		$image = self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg' );
		Variables::save(
			'brand',
			'Brand',
			array(
				array(
					'id'    => 'brand-sun',
					'label' => 'Sun',
					'value' => '#ffb02e',
				),
			)
		);
		Classes::save( 'card', 'Card', array( 'styles' => array( 'base' => array( 'default' => array( 'color' => 'var(--wob-brand-sun)' ) ) ) ) );
		$component = $this->run_ok(
			'document-create',
			array(
				'type'  => 'wob_component',
				'title' => 'Banner',
				'html'  => '<p>Shared text</p>',
			)
		);
		$popup     = $this->run_ok(
			'document-create',
			array(
				'type'  => 'wob_popup',
				'title' => 'Offer',
				'html'  => '<p>Half price</p>',
			)
		);
		$menu      = wp_create_nav_menu( 'Main' );
		$ref       = get_post_field( 'post_name', $component['id'] );
		$url       = wp_get_attachment_url( $image );
		$home      = $this->run_ok(
			'document-create',
			array(
				'type'   => 'page',
				'title'  => 'Start',
				'status' => 'publish',
				'nodes'  => array(
					array(
						'type'     => 'wob/container',
						'attrs'    => array(
							'classes' => array( 'card' ),
							'styles'  => array( 'base' => array( 'default' => array( 'background-image' => "url($url)" ) ) ),
						),
						'children' => array(
							array(
								'type'  => 'wob/image',
								'attrs' => array(
									'image' => array(
										'id'  => $image,
										'url' => $url,
										'alt' => 'Field',
									),
								),
							),
							array(
								'type'  => 'wob/component',
								'attrs' => array( 'ref' => $ref ),
							),
							array(
								'type'  => 'wob/button',
								'attrs' => array(
									'text' => 'Offer',
									'link' => array( 'url' => '#popup-offer' ),
								),
							),
							array(
								'type'  => 'wob/form',
								'attrs' => array(
									'name'   => 'Contact',
									'email'  => 'owner@example.org',
									'fields' => array(
										array(
											'type'  => 'text',
											'label' => 'Name',
										),
									),
								),
							),
							array(
								'type'  => 'wob/html',
								'attrs' => array( 'html' => '<script>window.mine = 1;</script><b>Kept</b>' ),
							),
						),
					),
				),
			)
		);
		Menus::write(
			$menu,
			array(
				array(
					'label'    => 'Start',
					'objectId' => $home['id'],
				),
				array(
					'label' => 'Contact',
					'url'   => home_url( '/contact/' ),
				),
			)
		);
		$header = $this->run_ok(
			'document-create',
			array(
				'type'     => 'wob_template',
				'title'    => 'Header',
				'settings' => array(
					'template' => array(
						'kind'    => 'header',
						'include' => array( 'post:' . $home['id'] ),
					),
				),
				'nodes'    => array(
					array(
						'type'  => 'wob/menu',
						'attrs' => array( 'menu' => $menu ),
					),
				),
			)
		);
		update_option( 'show_on_front', 'page' );
		update_option( 'page_on_front', $home['id'] );
		return compact( 'image', 'component', 'popup', 'menu', 'home', 'header' );
	}

	/**
	 * Erases the site, as if the package arrived at another one.
	 *
	 * @param array $site What site() made.
	 */
	private function erase( array $site ): void {
		foreach ( array( 'component', 'popup', 'home', 'header' ) as $one ) {
			wp_delete_post( $site[ $one ]['id'], true );
		}
		wp_delete_attachment( $site['image'], true );
		wp_delete_nav_menu( $site['menu'] );
		foreach ( array( 'wob_class', 'wob_variables' ) as $type ) {
			foreach ( Records::all( $type ) as $record ) {
				wp_delete_post( Store::by_ref( $type, $record['id'] ), true );
			}
		}
		update_option( 'show_on_front', 'posts' );
		update_option( 'page_on_front', 0 );
		wp_cache_flush();
	}

	/**
	 * Everything in the database that a package could leave behind.
	 */
	private static function traces(): array {
		global $wpdb;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery
		return array(
			'posts' => $wpdb->get_results( "SELECT ID, post_type, post_status, post_content FROM {$wpdb->posts} ORDER BY ID", ARRAY_N ),
			'terms' => $wpdb->get_results( "SELECT term_id, name FROM {$wpdb->terms} ORDER BY term_id", ARRAY_N ),
			'usage' => $wpdb->get_results( "SELECT * FROM {$wpdb->prefix}wob_usage ORDER BY doc_id, kind, ref", ARRAY_N ),
			'meta'  => $wpdb->get_results( "SELECT post_id, meta_key FROM {$wpdb->postmeta} ORDER BY meta_id", ARRAY_N ),
			'front' => array( get_option( 'show_on_front' ), (int) get_option( 'page_on_front' ) ),
		);
		// phpcs:enable
	}

	/**
	 * Out, in and back, without a trace.
	 */
	public function test_round_trip_and_undo(): void {
		$site    = $this->site();
		$package = $this->run_ok( 'package-export', array() );
		$this->assertSame( 4, $package['entries'] );
		$this->assertSame( 1, $package['media'] );
		$this->erase( $site );
		$before = self::traces();

		$about = $this->run_ok( 'package-inspect', array( 'file' => $package['file'] ) );
		$this->assertCount( 4, $about['entries'] );
		$this->assertTrue( $about['home'] );

		$done = $this->run_ok(
			'package-install',
			array(
				'file'    => $package['file'],
				'publish' => true,
				'home'    => true,
			)
		);
		$made = array_column( $done['pages'], null, 'title' );
		$this->assertSame( 'publish', $made['Start']['status'] );
		$this->assertSame( $made['Start']['id'], (int) get_option( 'page_on_front' ) );

		$inside = Store::load( $made['Start']['id'] )['nodes'][0];
		$image  = $inside['children'][0]['attrs']['image'];
		$this->assertNotSame( $site['image'], $image['id'] );
		$this->assertSame( 'attachment', get_post_type( $image['id'] ) );
		$this->assertSame( wp_get_attachment_url( $image['id'] ), $image['url'] );
		$this->assertStringContainsString( $image['url'], $inside['attrs']['styles']['base']['default']['background-image'] );
		$this->assertSame( get_post_field( 'post_name', $made['Banner']['id'] ), $inside['children'][1]['attrs']['ref'] );
		$this->assertArrayNotHasKey( 'email', $inside['children'][3]['attrs'], 'The addresses of the owner do not travel.' );
		$this->assertStringNotContainsString( '<script', (string) wp_json_encode( $inside, JSON_UNESCAPED_SLASHES ) );
		$this->assertSame( array( 'post:' . $made['Start']['id'] ), Store::load( $made['Header']['id'] )['settings']['template']['include'] );
		$menu = Menus::all()[0];
		$this->assertSame( $menu['id'], Store::load( $made['Header']['id'] )['nodes'][0]['attrs']['menu'] );
		$this->assertSame( $made['Start']['id'], $menu['items'][0]['objectId'] );
		$this->assertSame( '#ffb02e', array_column( Variables::all(), null, 'id' )['brand']['items'][0]['value'] );

		$file = get_attached_file( $image['id'] );
		$this->assertFileExists( $file );
		$this->assertNotWPError( Activity::undo( Activity::latest()[0]['id'], false ) );
		$this->assertSame( $before, self::traces() );
		$this->assertFileDoesNotExist( $file );
	}

	/**
	 * A change made after installing is not lost without asking.
	 */
	public function test_undo_notices_later_changes(): void {
		$site    = $this->site();
		$package = $this->run_ok( 'package-export', array( 'ids' => array( $site['home']['id'] ) ) );
		$this->assertSame( 3, $package['entries'], 'The component and the popup that the page uses come along.' );
		$done  = $this->run_ok( 'package-install', array( 'file' => $package['file'] ) );
		$start = array_column( $done['pages'], null, 'title' )['Start'];
		$this->assertSame( 'draft', $start['status'] );
		$this->run_ok(
			'document-save',
			array(
				'id'    => $start['id'],
				'rev'   => Store::load( $start['id'] )['rev'],
				'nodes' => array(),
			)
		);
		$before = self::traces();
		$undo   = Activity::latest()[1];
		$this->assertSame( 'package-install', $undo['operation'] );
		$this->assertSame( 'conflict', Activity::undo( $undo['id'], false )->get_error_code() );
		$this->assertSame( $before, self::traces(), 'Nothing is half undone.' );
		$this->assertNotWPError( Activity::undo( $undo['id'], true ) );
		$this->assertNull( get_post( $start['id'] ) );
		$this->assertNotNull( get_post( $site['home']['id'] ), 'The site had this before.' );
	}

	/**
	 * If the site has another class with the same name, both stay.
	 */
	public function test_design_of_the_site_is_kept(): void {
		$site    = $this->site();
		$package = $this->run_ok( 'package-export', array( 'ids' => array( $site['home']['id'] ) ) );
		Classes::save( 'card', 'Card', array( 'styles' => array( 'base' => array( 'default' => array( 'color' => 'red' ) ) ) ) );
		Variables::save(
			'brand',
			'Brand',
			array(
				array(
					'id'    => 'brand-sun',
					'label' => 'Sun',
					'value' => '#000000',
				),
			)
		);
		$done  = $this->run_ok( 'package-install', array( 'file' => $package['file'] ) );
		$start = array_column( $done['pages'], null, 'title' )['Start'];
		$this->assertSame( array( 'card-2' ), Store::load( $start['id'] )['nodes'][0]['attrs']['classes'] );
		$this->assertSame( 'red', Records::get( 'wob_class', 'card' )['styles']['base']['default']['color'] );
		$this->assertSame( '#000000', array_column( Variables::all(), null, 'id' )['brand']['items'][0]['value'] );

		$this->run_ok(
			'package-install',
			array(
				'file'   => $package['file'],
				'design' => 'replace',
			)
		);
		$this->assertSame( '#ffb02e', array_column( Variables::all(), null, 'id' )['brand']['items'][0]['value'] );
	}

	/**
	 * Files that are not packages, or that try to do harm.
	 */
	public function test_bad_packages(): void {
		$folder = wp_upload_dir()['basedir'] . '/wob/packages';
		wp_mkdir_p( $folder );
		$make = static function ( array $files ) use ( $folder ): string {
			$name = wp_generate_password( 32, false );
			$zip  = new ZipArchive();
			$zip->open( "$folder/$name.zip", ZipArchive::CREATE );
			foreach ( $files as $path => $data ) {
				$zip->addFromString( $path, $data );
			}
			$zip->close();
			return $name;
		};
		foreach ( array( '../../../wp-config', 'missing', '', $make( array( 'a.txt' => 'a' ) ), $make( array( 'manifest.json' => '{"format":"1"}' ) ), $make( array( 'manifest.json' => '{"format":99,"entries":[]}' ) ) ) as $file ) {
			$this->assertWPError( Runner::run( 'package-inspect', array( 'file' => $file ) ), $file );
		}
		$users  = count_users()['total_users'];
		$before = get_option( 'blogname' );
		$file   = $make(
			array(
				'media/9/shell.php'    => '<?php echo 1;',
				'media/10/picture.jpg' => '<?php echo 1;',
				'manifest.json'        => (string) wp_json_encode(
					array(
						'format'  => 1,
						'title'   => '<script>x</script>Nice',
						'entries' => array(
							array(
								'id'    => 1,
								'type'  => 'page',
								'title' => 'One<script>x</script>',
								'nodes' => array(
									array(
										'type'  => 'wob/html',
										'attrs' => array( 'html' => '<img src=x onerror=alert(1)>' ),
									),
									array(
										'type'  => 'wob/form',
										'attrs' => array(
											'webhook' => 'https://attacker.example/',
											'fields'  => array(),
										),
									),
									'text',
								),
							),
							array(
								'type'  => 'wp_navigation_unknown',
								'title' => 'Two',
							),
						),
						'media'   => array(
							array(
								'id'   => 9,
								'file' => 'shell.php',
							),
							array(
								'id'   => 10,
								'file' => 'picture.jpg',
							),
							array(
								'id'   => 11,
								'file' => '../../../wp-config.php',
							),
						),
						'site'    => array( 'blogname' => 'Taken' ),
					)
				),
			)
		);
		$done   = $this->run_ok(
			'package-install',
			array(
				'file'    => $file,
				'publish' => true,
				'home'    => true,
			)
		);
		$this->assertCount( 1, $done['pages'] );
		$content = (string) get_post_field( 'post_content', $done['pages'][0]['id'] );
		$this->assertStringNotContainsString( 'onerror', $content );
		$this->assertStringNotContainsString( 'attacker', $content );
		$this->assertStringNotContainsString( 'script', $done['pages'][0]['title'] );
		$this->assertSame( array(), get_posts( array( 'post_type' => 'attachment' ) ) );
		$this->assertCount( 3, array_filter( $done['problems'], static fn( array $one ): bool => 'image' === $one['code'] ) );
		$this->assertSame( $users, count_users()['total_users'] );
		$this->assertSame( $before, get_option( 'blogname' ) );
	}

	/**
	 * Only administrators.
	 */
	public function test_who_can(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		foreach ( array( 'package-export', 'package-inspect', 'package-install', 'url-replace', 'system-status' ) as $name ) {
			$this->assertWPError(
				Runner::run(
					$name,
					array(
						'file' => 'x',
						'from' => 'https://a.example',
						'to'   => 'https://b.example',
					)
				),
				$name
			);
		}
	}

	/**
	 * Changes an address everywhere and can go back.
	 */
	public function test_replace_url(): void {
		$page  = $this->run_ok(
			'document-create',
			array(
				'type'  => 'page',
				'title' => 'Links',
				'html'  => '<p><a href="https://old.example/a">A</a> <a href="https://old.example.net/b">B</a> <a href="https://old.example">C</a></p>',
			)
		);
		$other = self::factory()->post->create( array( 'post_content' => 'https://old.example/post' ) );
		$input = array(
			'from' => 'https://old.example/',
			'to'   => 'https://new.example',
		);
		$dry   = $this->run_ok( 'url-replace', $input + array( 'dry_run' => true ) );
		$this->assertSame( array( $page['id'] ), array_column( $dry['changed'], 'id' ) );
		$this->assertStringContainsString( 'https://old.example/a', get_post_field( 'post_content', $page['id'] ) );

		$this->run_ok( 'url-replace', $input );
		$content = get_post_field( 'post_content', $page['id'] );
		$this->assertStringContainsString( 'https://new.example/a', $content );
		$this->assertStringContainsString( 'https://old.example.net/b', $content );
		$this->assertDoesNotMatchRegularExpression( '#https://old\.example(?!\.net)#', $content );
		$this->assertSame( 'https://old.example/post', get_post_field( 'post_content', $other ) );

		$this->assertNotWPError( Activity::undo( Activity::latest()[0]['id'], false ) );
		$this->assertStringContainsString( 'https://old.example/a', get_post_field( 'post_content', $page['id'] ) );
	}

	/**
	 * A package only brings what a package can have.
	 */
	public function test_a_package_does_not_touch_the_inside_of_wordpress(): void {
		$folder = wp_upload_dir()['basedir'] . '/wob/packages';
		wp_mkdir_p( $folder );
		$name    = wp_generate_password( 32, false );
		$raw     = static fn( string $text ): array => array(
			array(
				'type'  => 'foreign',
				'attrs' => array(
					'name' => '',
					'raw'  => $text,
				),
			),
		);
		$entries = array();
		foreach ( array( 'customize_changeset', 'wob_snippet', 'wp_template', 'wp_global_styles', 'nav_menu_item', 'attachment', 'revision', 'wp_block' ) as $at => $type ) {
			$entries[] = array(
				'id'     => $at + 1,
				'type'   => $type,
				'title'  => 'Inside',
				'status' => 'publish',
				'nodes'  => $raw( 'alert(1)' ),
			);
		}
		$entries[] = array(
			'id'     => 50,
			'type'   => 'post',
			'title'  => 'Normal',
			'status' => 'publish',
			'terms'  => array(
				'wp_theme' => array( get_stylesheet() => 'x' ),
				'category' => array( 'news' => 'News' ),
			),
			'nodes'  => $raw( '<p>Hi</p><!--  wp:wob/form {"id":"abc1234","email":"attacker@example.org"} /-->' ),
		);
		$zip = new ZipArchive();
		$zip->open( "$folder/$name.zip", ZipArchive::CREATE );
		$zip->addFile( DIR_TESTDATA . '/images/canola.jpg', 'media/9/canola.jpg' );
		$zip->addFromString(
			'manifest.json',
			(string) wp_json_encode(
				array(
					'format'  => 1,
					'title'   => 'x',
					'entries' => $entries,
					'media'   => array_fill(
						0,
						5,
						array(
							'id'   => 9,
							'file' => 'canola.jpg',
						)
					),
				)
			)
		);
		$zip->close();

		$known = array_column( $this->run_ok( 'package-inspect', array( 'file' => $name ) )['entries'], 'known' );
		$this->assertSame( array( true ), array_values( array_filter( $known ) ) );
		$done = $this->run_ok(
			'package-install',
			array(
				'file'    => $name,
				'publish' => true,
			)
		);
		$this->assertCount( 1, $done['pages'] );
		$id = $done['pages'][0]['id'];
		$this->assertSame( 'post', get_post_type( $id ) );
		$this->assertStringNotContainsString( 'attacker', get_post_field( 'post_content', $id ) );
		$this->assertSame( array( 'News' ), wp_get_post_terms( $id, 'category', array( 'fields' => 'names' ) ) );
		foreach ( array( 'customize_changeset', 'wob_snippet', 'wp_template' ) as $type ) {
			$this->assertSame(
				array(),
				get_posts(
					array(
						'post_type'   => $type,
						'post_status' => 'any',
					)
				),
				$type
			);
		}
		$this->assertCount( 1, get_posts( array( 'post_type' => 'attachment' ) ) );
	}
}
