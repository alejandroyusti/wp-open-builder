<?php
/**
 * Forms, templates, popups and tests.
 *
 * @package WPOpenBuilder
 */

use WPOpenBuilder\Document\Store;
use WPOpenBuilder\Elements\Sanitizer;
use WPOpenBuilder\Site\Forms;
use WPOpenBuilder\Site\Frontend;
use WPOpenBuilder\Site\Templates;
use WPOpenBuilder\Site\Tests;

/**
 * The parts of a complete site.
 */
class SiteTest extends WP_UnitTestCase {

	/**
	 * Runs as an administrator.
	 */
	public function set_up() {
		parent::set_up();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	/**
	 * Publishes a page with one element.
	 *
	 * @param string $type     Element.
	 * @param array  $attrs    Attributes.
	 * @param array  $children Children.
	 */
	private function page( string $type, array $attrs, array $children = array() ): int {
		$id = self::factory()->post->create( array( 'post_type' => 'page' ) );
		Store::save( $id, array( compact( 'attrs', 'children' ) + array( 'type' => "wob/$type", 'id' => 'el1' ) ) ); // phpcs:ignore WordPress.Arrays
		return $id;
	}

	/**
	 * Sends a form as the browser does.
	 *
	 * @param int   $page   Page.
	 * @param array $fields Values.
	 * @param array $more   Other parameters.
	 */
	private function send( int $page, array $fields, array $more = array() ): array {
		$request = new WP_REST_Request( 'POST', '/wob/v1/form' );
		$request->set_header( 'accept', 'application/json' );
		$request->set_body_params( $more + array( 'wob_form' => "$page:el1", 'fields' => $fields ) ); // phpcs:ignore WordPress.Arrays
		return rest_do_request( $request )->get_data();
	}

	/**
	 * The whole path of a form.
	 */
	public function test_form() {
		$page = $this->page(
			'form',
			array(
				'name'    => 'Contact',
				'success' => 'Thanks',
				'email'   => 'owner@example.org',
				'subject' => 'From {name}',
				'webhook' => 'https://1.1.1.1/hook',
				'fields'  => array(
					array( 'type' => 'text', 'label' => 'Name', 'required' => true ), // phpcs:ignore WordPress.Arrays
					array( 'type' => 'email', 'label' => 'Email', 'required' => true ), // phpcs:ignore WordPress.Arrays
					array( 'type' => 'select', 'label' => 'Plan', 'options' => "A\nB" ), // phpcs:ignore WordPress.Arrays
					array( 'type' => 'text', 'label' => 'Why B', 'id' => 'why', 'required' => true, 'showIf' => 'plan=B' ), // phpcs:ignore WordPress.Arrays
					array( 'type' => 'hidden', 'id' => 'origin', 'value' => 'home' ), // phpcs:ignore WordPress.Arrays
				),
			)
		);
		$sent = array();
		add_filter(
			'pre_http_request',
			static function ( $answer, $args, $url ) use ( &$sent ) {
				$sent[] = array( $url, json_decode( $args['body'], true ) );
				return array( 'response' => array( 'code' => 200 ) );
			},
			10,
			3
		);
		reset_phpmailer_instance();
		add_filter( 'wp_mail_from', static fn(): string => 'site@example.org' );
		wp_set_current_user( 0 );
		$good = array(
			'name'   => "Ana\r\nBcc: x@example.org",
			'email'  => 'ana@example.org',
			'plan'   => 'A',
			'origin' => 'changed',
			'extra'  => 'ignored',
		);
		$this->assertFalse( $this->send( $page, array( 'email' => 'ana@example.org' ) )['ok'], 'Name is required' );
		$this->assertFalse( $this->send( $page, array( 'email' => 'no' ) + $good )['ok'] );
		$this->assertFalse( $this->send( $page, array( 'plan' => 'C' ) + $good )['ok'] );
		$this->assertFalse( $this->send( $page, array( 'plan' => 'B' ) + $good )['ok'], 'The visible field is required' );
		$this->assertSame( array(), Forms::all() );
		// A robot believes that it worked.
		$this->assertTrue( $this->send( $page, $good, array( 'wob_website' => 'x' ) )['ok'] );
		$this->assertSame( array(), Forms::all() );
		// Who sends cannot choose where it goes.
		$answer = $this->send( $page, $good, array( 'email' => 'thief@example.org', 'webhook' => 'https://thief.example.org' ) ); // phpcs:ignore WordPress.Arrays
		$this->assertSame( array( true, 'Thanks' ), array( $answer['ok'], $answer['message'] ) );
		$saved = Forms::all();
		$this->assertCount( 1, $saved );
		$this->assertSame( 'home', array_column( $saved[0]['fields'], 'value', 'name' )['origin'] );
		$this->assertArrayNotHasKey( 'extra', array_column( $saved[0]['fields'], 'value', 'name' ) );
		$this->assertSame( '', $saved[0]['notes'] );
		$mail = tests_retrieve_phpmailer_instance()->get_sent();
		$this->assertSame( 'owner@example.org', $mail->to[0][0] );
		$this->assertSame( array(), $mail->bcc );
		$this->assertStringStartsWith( 'From Ana', $mail->subject );
		$this->assertCount( 1, $sent );
		$this->assertSame( 'https://1.1.1.1/hook', $sent[0][0] );

		// The tools of WordPress for personal data.
		$this->assertCount( 1, Forms::export( 'ana@example.org' )['data'] );
		$this->assertTrue( Forms::erase( 'ana@example.org' )['items_removed'] );
		$this->assertSame( array(), Forms::all() );
	}

	/**
	 * Without scripts, the browser goes back to the same page. Never to another site.
	 */
	public function test_form_without_scripts() {
		$page    = $this->page( 'form', array( 'fields' => array( array( 'type' => 'text', 'label' => 'Name', 'id' => 'name' ) ) ) ); // phpcs:ignore WordPress.Arrays
		$request = new WP_REST_Request( 'POST', '/wob/v1/form' );
		$request->set_body_params( array( 'wob_form' => "$page:el1", 'fields' => array( 'name' => 'Ana' ) ) ); // phpcs:ignore WordPress.Arrays
		$_SERVER['HTTP_REFERER'] = 'https://evil.example.org/';
		$response                = rest_do_request( $request );
		$this->assertSame( 303, $response->get_status() );
		$this->assertStringStartsWith( home_url(), $response->get_headers()['Location'] );
		unset( $_SERVER['HTTP_REFERER'] );
	}

	/**
	 * A form of a draft does not exist for visitors.
	 */
	public function test_form_of_a_draft() {
		$page = $this->page( 'form', array( 'fields' => array( array( 'type' => 'text', 'label' => 'Name', 'id' => 'name' ) ) ) ); // phpcs:ignore WordPress.Arrays
		wp_update_post( array( 'ID' => $page, 'post_status' => 'draft' ) ); // phpcs:ignore WordPress.Arrays
		wp_set_current_user( 0 );
		$this->assertFalse( $this->send( $page, array( 'name' => 'Ana' ) )['ok'] );
	}

	/**
	 * The most specific template wins.
	 */
	public function test_templates() {
		$make = static function ( string $kind, array $include, array $exclude = array() ): int {
			$id = self::factory()->post->create( array( 'post_type' => 'wob_template' ) );
			Store::save(
				$id,
				array(
					array(
						'type'     => 'wob/heading',
						'id'       => 'h1',
						'attrs'    => array( 'text' => "Template $id" ),
						'children' => array(),
					),
				),
				array( 'settings' => array( 'template' => compact( 'kind', 'include', 'exclude' ) ) )
			);
			return $id;
		};
		$all    = $make( 'content', array( 'all' ) );
		$posts  = $make( 'content', array( 'singular:post' ) );
		$header = $make( 'header', array( 'all' ), array( 'search' ) );
		$post   = self::factory()->post->create();
		$this->go_to( get_permalink( $post ) );
		$this->assertSame( 20, Templates::score( 'singular:post' ) );
		$this->assertSame( 40, Templates::score( "post:$post" ) );
		$this->assertSame( 0, Templates::score( 'search' ) );
		$this->assertSame( $posts, Templates::match( 'content' ) );
		$this->assertSame( $header, Templates::match( 'header' ) );
		$this->assertStringContainsString( "Template $posts", Frontend::html( $posts ) );
		$this->assertNotSame( $all, $posts );
	}

	/**
	 * The content of an entry inside its template does not loop.
	 */
	public function test_entry_content() {
		$post = self::factory()->post->create( array( 'post_content' => '<p>My words</p>' ) );
		$this->go_to( get_permalink( $post ) );
		the_post();
		$html = \WPOpenBuilder\Elements\Renderer::nodes(
			array(
				array(
					'type'     => 'wob/post-content',
					'id'       => 'c1',
					'attrs'    => array(),
					'children' => array(),
				),
			)
		);
		$this->assertStringContainsString( 'My words', $html );
	}

	/**
	 * A/B tests count only what exists.
	 */
	public function test_ab() {
		$version = static fn( string $id ): array => array(
			'type'     => 'wob/button',
			'id'       => $id,
			'attrs'    => array( 'text' => $id ),
			'children' => array(),
		);
		$page    = $this->page( 'test', array( 'goal' => 'click' ), array( $version( 'va' ), $version( 'vb' ) ) );
		$count   = static function ( string $variant, string $event ) use ( $page ): void {
			$request = new WP_REST_Request( 'POST', '/wob/v1/test' );
			$request->set_body_params( array( 'test' => "$page:el1", 'version' => $variant, 'event' => $event ) ); // phpcs:ignore WordPress.Arrays
			rest_do_request( $request );
		};
		$count( 'va', 'views' );
		$count( 'vb', 'views' );
		$count( 'vb', 'goals' );
		$count( 'invented', 'views' );
		$results = Tests::results( "$page:el1" );
		$this->assertSame( array( 1, 1 ), array_column( $results, 'views' ) );
		$this->assertSame( array( 0, 1 ), array_column( $results, 'goals' ) );
		$this->assertSame( 97.6, Tests::confidence( 100, 1000, 128, 1000 ) );
		$html = Frontend::html( $page );
		$this->assertSame( 1, substr_count( $html, '<template' ) );
	}

	/**
	 * After sending, the browser only goes to a normal address.
	 */
	public function test_form_does_not_run_a_script_after_sending() {
		$page = $this->page( 'form', array( 'fields' => array( array( 'type' => 'text', 'label' => 'Name', 'id' => 'name' ) ) ) ); // phpcs:ignore WordPress.Arrays
		foreach ( array( 'javascript:alert(1)' => '', 'https://example.org/thanks' => 'https://example.org/thanks' ) as $written => $expected ) { // phpcs:ignore WordPress.Arrays
			// As someone would write it outside the builder.
			$GLOBALS['wpdb']->update( $GLOBALS['wpdb']->posts, array( 'post_content' => '<!-- wp:wob/form {"id":"el1","fields":[{"type":"text","label":"Name","id":"name"}],"redirect":"' . $written . '"} /-->' ), array( 'ID' => $page ) ); // phpcs:ignore WordPress
			clean_post_cache( $page );
			$answer = $this->send( $page, array( 'name' => 'Ana' ) );
			$this->assertTrue( $answer['ok'] );
			$this->assertSame( $expected, $answer['redirect'] );
		}
	}

	/**
	 * What only some people can see is not left written where everyone can read it.
	 */
	public function test_hidden_content_is_not_in_the_summary() {
		$text  = static fn( string $id, string $text ): array => array( 'type' => 'wob/heading', 'id' => $id, 'attrs' => array( 'text' => $text ) ); // phpcs:ignore WordPress.Arrays
		$nodes = array(
			array(
				'type'     => 'wob/container',
				'id'       => 'box',
				'attrs'    => array( 'conditions' => array( 'rules' => array( array( 'type' => 'login', 'value' => 'in' ) ) ) ), // phpcs:ignore WordPress.Arrays
				'children' => array(
					array(
						'type'     => 'wob/container',
						'id'       => 'inner',
						'attrs'    => array(),
						'children' => array(
							$text( 'one', 'Only for members' ),
							array(
								'type'  => 'foreign',
								'attrs' => array(
									'name' => 'core/paragraph',
									'raw'  => '<!-- wp:paragraph --><p>Only for members too</p><!-- /wp:paragraph -->',
								),
							),
						),
					),
				),
			),
			$text( 'two', 'For everyone' ),
		);
		$id    = self::factory()->post->create( array( 'post_type' => 'page', 'post_excerpt' => '' ) ); // phpcs:ignore WordPress.Arrays
		Store::save( $id, Sanitizer::nodes( $nodes ) );
		$this->assertNotEmpty( Store::load( $id )['nodes'][0]['attrs']['conditions'], 'The condition was saved' );
		// Who edits the page does need to know everything that it says.
		$read = \WPOpenBuilder\Operations\Runner::run( 'document-get', array( 'id' => $id, 'format' => 'text' ) ); // phpcs:ignore WordPress.Arrays
		$this->assertSame( "Only for members\nOnly for members too\nFor everyone", $read['text'] );
		wp_set_current_user( 0 );
		$request = new WP_REST_Request( 'GET', "/wp/v2/pages/$id" );
		$request->set_param( 'excerpt_length', 1000 );
		$answer = (string) wp_json_encode( rest_do_request( $request )->get_data() );
		$this->assertStringContainsString( 'For everyone', $answer );
		$this->assertStringNotContainsString( 'Only for members', $answer );
		$this->assertStringNotContainsString( 'Only for members', get_the_excerpt( $id ) );
	}

	/**
	 * A preview changes the entry in memory, and that is the text that has to be seen.
	 */
	public function test_preview_text() {
		$id   = self::factory()->post->create( array( 'post_content' => 'Published' ) );
		$copy = clone get_post( $id );
		$copy->post_content = 'Draft';
		$GLOBALS['post']    = $copy; // phpcs:ignore WordPress.WP.GlobalVariablesOverride
		$this->assertStringContainsString( 'Draft', Templates::entry_content() );
	}
}
