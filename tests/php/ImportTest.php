<?php
/**
 * Pages of other builders.
 *
 * @package WPOpenBuilder
 */

use WPOpenBuilder\Design\Variables;
use WPOpenBuilder\Document\Store;
use WPOpenBuilder\Document\Tree;
use WPOpenBuilder\Import\Import;
use WPOpenBuilder\Operations\Activity;
use WPOpenBuilder\Operations\Runner;

/**
 * Each sample was written for these tests.
 */
class ImportTest extends WP_UnitTestCase {

	/**
	 * Works as an administrator and without network.
	 */
	public function set_up(): void {
		parent::set_up();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		add_filter( 'pre_http_request', static fn() => new WP_Error( 'offline' ) );
	}

	/**
	 * Text of a sample.
	 *
	 * @param string $name File.
	 */
	private static function sample( string $name ): string {
		return (string) file_get_contents( dirname( __DIR__ ) . '/fixtures/import/' . $name ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	}

	/**
	 * Converts and returns the answer and the elements by type.
	 *
	 * @param array $input Input.
	 */
	private function convert( array $input ): array {
		$answer = Runner::run( 'import-run', $input );
		$this->assertNotWPError( $answer );
		$found = array();
		foreach ( Tree::index( Store::load( $answer['pages'][0]['id'] )['nodes'] ) as $one ) {
			$found[ $one['node']['type'] ][] = $one['node']['attrs'];
		}
		return array( $answer, $found );
	}

	/**
	 * Puts a sample of Divi in the shape of its exported files.
	 *
	 * @param string $name File.
	 */
	private static function divi_file( string $name ): string {
		return (string) wp_json_encode(
			array(
				'context'       => 'et_builder',
				'data'          => array( '1' => self::sample( $name ) ),
				'global_colors' => array(
					array(
						'gcid-brand',
						array(
							'color' => '#101A33',
							'label' => 'Brand',
						),
					),
				),
			)
		);
	}

	/**
	 * What could not be converted.
	 *
	 * @param array $answer Answer.
	 */
	private static function lost( array $answer ): array {
		return array_column( $answer['problems'], 'what', 'code' );
	}

	/**
	 * File exported from Elementor.
	 */
	public function test_elementor_file(): void {
		[ $answer, $found ] = $this->convert( array( 'data' => self::sample( 'elementor-page.json' ) ) );
		$this->assertSame( 'draft', get_post_status( $answer['pages'][0]['id'] ) );
		$this->assertSame( 'Coffee', $answer['pages'][0]['title'] );
		$this->assertSame( 'Coffee roasted this week', $found['wob/heading'][0]['text'] );
		$this->assertSame( 1, $found['wob/heading'][0]['level'] );
		$this->assertSame( '34px', $found['wob/heading'][0]['styles']['mobile']['default']['font-size'] );
		$this->assertSame( '#FFB02E', $found['wob/button'][0]['styles']['base']['default']['background-color'] );
		$this->assertSame( '#FFC766', $found['wob/button'][0]['styles']['base']['hover']['background-color'] );
		$this->assertSame( 'arrow-right', $found['wob/button'][0]['icon'] );
		$this->assertTrue( $found['wob/button'][0]['link']['newTab'] );
		$this->assertCount( 2, $found['wob/accordion-item'] );
		$this->assertSame( 64, (int) $found['wob/progress'][0]['value'] );
		$this->assertSame( array( 'text', 'email', 'select' ), array_column( $found['wob/form'][0]['fields'], 'type' ) );
		$this->assertSame( 'lottie', self::lost( $answer )['lost'] );
		$this->assertSame( array( 'Poppins' ), $answer['fonts'] );
		$this->assertStringContainsString( 'This text must survive.', (string) get_post_field( 'post_content', $answer['pages'][0]['id'] ) );
		$this->assertSame(
			array(
				'layout'    => 'canvas',
				'hideTitle' => true,
			),
			Store::load( $answer['pages'][0]['id'] )['settings']
		);
	}

	/**
	 * File exported from the new editor of Elementor.
	 */
	public function test_elementor_atomic_file(): void {
		[ $answer, $found ] = $this->convert( array( 'data' => self::sample( 'elementor-atomic.json' ) ) );
		$this->assertSame( array(), $answer['problems'] );
		$this->assertSame( 'Plants that survive you', $found['wob/heading'][0]['text'] );
		$this->assertSame( '80px', $found['wob/container'][0]['styles']['base']['default']['padding-top'] );
		$this->assertSame( '40px', $found['wob/container'][0]['styles']['mobile']['default']['padding-top'] );
		$rules = array_keys( $found['wob/container'][0]['styles']['base']['default'] );
		$this->assertLessThan( array_search( 'padding-top', $rules, true ), array_search( 'padding', $rules, true ), 'The value of the page has to win over the one of the builder.' );
		$this->assertStringContainsString( 'linear-gradient(135deg', $found['wob/container'][0]['styles']['base']['default']['background-image'] );
		$this->assertSame( '#FFC766', $found['wob/button'][0]['styles']['base']['hover']['background-color'] );
		$this->assertStringContainsString( '<strong>busy people</strong>', $found['wob/text'][0]['text'] );
	}

	/**
	 * Divi 4, without Divi installed.
	 */
	public function test_divi_4_file(): void {
		[ $answer, $found ] = $this->convert( array( 'data' => self::divi_file( 'divi4-page.txt' ) ) );
		$content            = (string) get_post_field( 'post_content', $answer['pages'][0]['id'] );
		$this->assertStringNotContainsString( '[et_pb_', $content );
		$this->assertStringContainsString( 'This text must survive.', $content );
		$this->assertSame( 'Dental care without fear', $found['wob/heading'][0]['text'] );
		$this->assertSame( '34px', $found['wob/heading'][0]['styles']['mobile']['default']['font-size'] );
		$this->assertContains( 'clock', array_column( $found['wob/icon'], 'icon' ) );
		$this->assertCount( 2, $found['wob/accordion-item'] );
		$this->assertSame( "Morning\nAfternoon", $found['wob/form'][0]['fields'][2]['options'] );
		$this->assertStringContainsString( "<div class=\"note\">\nA note\n</div>", str_replace( "\r", '', $found['wob/html'][0]['html'] ) );
		$this->assertSame( 'lottie', self::lost( $answer )['lost'] );
		$colors = array_column( array_column( Variables::all(), null, 'id' )['divi']['items'], 'value', 'id' );
		$this->assertSame( '#101A33', $colors['divi-brand'] );
		$this->assertStringContainsString( 'var(\u002d\u002dwob-divi-brand)', $content );
	}

	/**
	 * Divi 5, without Divi installed.
	 */
	public function test_divi_5_file(): void {
		[ $answer, $found ] = $this->convert( array( 'data' => self::divi_file( 'divi5-page.html' ) ) );
		$this->assertSame( 'Learn to bake bread', $found['wob/heading'][0]['text'] );
		$this->assertSame( '48px', $found['wob/heading'][0]['styles']['base']['default']['font-size'] );
		$this->assertSame( 'arrow-right', $found['wob/button'][0]['icon'] );
		$this->assertSame( '#FFC766', $found['wob/button'][0]['styles']['base']['hover']['background-color'] );
		$this->assertSame( array( 'partial' => 'charts' ), self::lost( $answer ) );
		$this->assertStringContainsString( 'Students each year', (string) get_post_field( 'post_content', $answer['pages'][0]['id'] ) );
	}

	/**
	 * A page of this site: the original stays as it is, and the conversion can be undone.
	 */
	public function test_entry_of_this_site(): void {
		$content = self::sample( 'divi4-page.txt' );
		$id      = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_title'   => 'Clinic',
				'post_content' => wp_slash( $content ),
			)
		);
		update_option( 'et_divi', array( 'accent_color' => '#0f8a6b' ) );
		$this->assertSame( array( $id ), wp_list_pluck( Import::entries(), 'id' ) );

		$before = (int) wp_count_posts( 'page' )->draft;
		$dry    = Runner::run(
			'import-run',
			array(
				'id'      => $id,
				'dry_run' => true,
			)
		);
		$this->assertNotWPError( $dry );
		$this->assertNotEmpty( $dry['problems'] );
		$this->assertSame( $before, (int) wp_count_posts( 'page' )->draft, 'A dry run saves nothing.' );
		$this->assertArrayNotHasKey( 'divi', array_column( Variables::all(), null, 'id' ) );

		[ $answer ] = $this->convert( array( 'id' => $id ) );
		$this->assertSame( $content, get_post_field( 'post_content', $id, 'raw' ) );
		$this->assertArrayHasKey( 'divi', array_column( Variables::all(), null, 'id' ) );

		$this->assertNotWPError( Activity::undo( Activity::latest()[0]['id'], false ) );
		$this->assertContains( get_post_status( $answer['pages'][0]['id'] ), array( 'trash', false ) );
	}

	/**
	 * Global design of Elementor on this site.
	 */
	public function test_elementor_entry_with_its_design(): void {
		$kit = self::factory()->post->create( array( 'post_type' => 'post' ) );
		update_option( 'elementor_active_kit', $kit );
		update_post_meta(
			$kit,
			'_elementor_page_settings',
			array(
				'system_colors'     => array(
					array(
						'_id'   => 'primary',
						'title' => 'Main',
						'color' => '#123456',
					),
				),
				'system_typography' => array(
					array(
						'_id'                    => 'primary',
						'typography_font_family' => 'Lora',
					),
				),
			)
		);
		$id = self::factory()->post->create( array( 'post_type' => 'page' ) );
		update_post_meta( $id, '_elementor_edit_mode', 'builder' );
		update_post_meta( $id, '_elementor_data', wp_slash( '[{"id":"a1","elType":"container","settings":{},"elements":[{"id":"a2","elType":"widget","widgetType":"heading","settings":{"title":"Hello"},"elements":[]}]}]' ) );
		[ , $found ] = $this->convert( array( 'id' => $id ) );
		$this->assertSame( 'var(--wob-el-primary)', $found['wob/heading'][0]['styles']['base']['default']['color'] );
		$this->assertStringContainsString( 'Lora', $found['wob/heading'][0]['styles']['base']['default']['font-family'] );
	}

	/**
	 * What is not from these builders is rejected with a clear message.
	 */
	public function test_other_files(): void {
		foreach ( array( '', 'hello', '{"a":1}', '[]', '{"context":"et_builder","data":{"1":"plain text"}}' ) as $data ) {
			$this->assertWPError( Runner::run( 'import-run', array( 'data' => $data ) ), $data );
		}
	}

	/**
	 * Scripts hidden in the file do not reach the page.
	 */
	public function test_scripts_do_not_pass(): void {
		$file = array(
			'type'    => 'page',
			'version' => '0.4',
			'content' => array(
				array(
					'elType'     => 'widget',
					'widgetType' => 'text-editor',
					'settings'   => array( 'editor' => '<p onclick="steal()">Hi</p><script>steal()</script>' ),
				),
				array(
					'elType'     => 'widget',
					'widgetType' => 'button',
					'settings'   => array(
						'text' => 'Go',
						'link' => array( 'url' => 'javascript:steal()' ),
					),
				),
			),
		);
		[ $answer ] = $this->convert( array( 'data' => (string) wp_json_encode( $file ) ) );
		$html       = (string) apply_filters( 'the_content', get_post_field( 'post_content', $answer['pages'][0]['id'] ) );
		$this->assertStringNotContainsString( 'steal', $html );
	}

	/** A file with a piece of HTML. */
	private static function with_script(): string {
		return (string) wp_json_encode(
			array(
				'type'    => 'page',
				'version' => '0.4',
				'content' => array(
					array(
						'elType'     => 'widget',
						'widgetType' => 'html',
						'settings'   => array( 'html' => '<p>Hi</p><script>steal()</script>' ),
					),
				),
			)
		);
	}

	public function test_scripts_of_a_file_only_stay_if_it_is_yours(): void {
		$input  = array( 'data' => self::with_script() );
		$answer = Runner::run( 'import-run', $input );
		$this->assertStringNotContainsString( 'steal', get_post_field( 'post_content', $answer['pages'][0]['id'] ) );
		$this->assertStringContainsString( 'Scripts', implode( ' ', self::lost( $answer ) ) );
		$mine = Runner::run( 'import-run', $input + array( 'trust' => true ) );
		$this->assertStringContainsString( 'steal', get_post_field( 'post_content', $mine['pages'][0]['id'] ) );
		$this->assertStringNotContainsString( 'Scripts', implode( ' ', self::lost( $mine ) ) );
	}

	public function test_the_title_of_a_file_brings_no_code(): void {
		$file = array(
			'type'    => 'page',
			'version' => '0.4',
			'title'   => 'Title<img src=x onerror=alert(1)>',
			'content' => array( array( 'elType' => 'widget', 'widgetType' => 'heading', 'settings' => array( 'title' => 'Hi' ) ) ),
		);
		$made = Runner::run( 'import-run', array( 'data' => (string) wp_json_encode( $file ) ) );
		$this->assertSame( 'Title', get_post_field( 'post_title', $made['pages'][0]['id'] ) );
	}

	public function test_a_file_does_not_create_objects(): void {
		$file = array(
			'context'          => 'et_builder',
			'data'             => array( '1' => '[et_pb_section][et_pb_row][et_pb_column type="4_4"][et_pb_text]Hi[/et_pb_text][/et_pb_column][/et_pb_row][/et_pb_section]' ),
			'presets'          => serialize( new WobTestBomb() ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
			'global_variables' => serialize( new WobTestBomb() ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
		);
		WobTestBomb::$went_off = 0;
		$answer                = Runner::run( 'import-run', array( 'data' => (string) wp_json_encode( $file ) ) );
		$this->assertIsArray( $answer );
		$this->assertSame( 0, WobTestBomb::$went_off );
	}
}

/**
 * An object that notices when it is created from data.
 */
class WobTestBomb { // phpcs:ignore

	public static int $went_off = 0;

	public function __wakeup(): void {
		++self::$went_off;
	}
}
