<?php
/**
 * Signed updates.
 *
 * @package WPOpenBuilder
 */

use WPOpenBuilder\Updater;

/**
 * GitHub can lie here: the plugin has to notice it.
 */
class UpdaterTest extends WP_UnitTestCase {

	private const PACKAGE = 'https://github.com/alejandroyusti/wp-open-builder/releases/download/v9.0.0/wp-open-builder.zip';

	/** Private key of the tests. */
	private static string $secret = '';

	/** What GitHub answers: the file of the version and the ZIP. */
	private array $github = array();

	public static function set_up_before_class(): void {
		parent::set_up_before_class();
		$pair         = sodium_crypto_sign_keypair();
		self::$secret = sodium_crypto_sign_secretkey( $pair );
		define(
			'WOB_UPDATE_SOURCE',
			array(
				'url' => 'https://github.com/alejandroyusti/wp-open-builder/releases/latest/download/update.json',
				'key' => base64_encode( sodium_crypto_sign_publickey( $pair ) ),
			)
		);
	}

	public function set_up(): void {
		parent::set_up();
		delete_site_transient( 'wob_update' );
		$this->github = array(
			'json' => self::sign( array() ),
			'zip'  => 'the real one',
		);
		add_filter(
			'pre_http_request',
			function ( $answer, array $args, string $url ): array {
				$body = str_ends_with( $url, '.json' ) ? $this->github['json'] : $this->github['zip'];
				if ( ! empty( $args['filename'] ) ) {
					file_put_contents( $args['filename'], $body );
				}
				return array(
					'headers'  => array(),
					'body'     => $body,
					'response' => array( 'code' => 200 ),
					'cookies'  => array(),
				);
			},
			10,
			3
		);
	}

	/** File of a version, signed. */
	private static function sign( array $changes, string $secret = '' ): string {
		$info = $changes + array(
			'version'      => '9.0.0',
			'requires'     => '7.0',
			'requires_php' => '8.2',
			'package'      => self::PACKAGE,
			'sha256'       => hash( 'sha256', 'the real one' ),
		);
		$text = implode( "\n", array( 'wp-open-builder', $info['version'], $info['requires'], $info['requires_php'], $info['package'], $info['sha256'] ) );
		return (string) wp_json_encode( $info + array( 'signature' => base64_encode( sodium_crypto_sign_detached( $text, '' === $secret ? self::$secret : $secret ) ) ) );
	}

	private function offer(): array|false {
		delete_site_transient( 'wob_update' );
		// phpcs:ignore WordPress.NamingConventions.ValidHookName -- WordPress builds it from the header of the plugin.
		return apply_filters( 'update_plugins_github.com', false, get_file_data( WPOpenBuilder\FILE, array( 'Version' => 'Version', 'PluginURI' => 'Plugin URI' ) ), plugin_basename( WPOpenBuilder\FILE ), array() );
	}

	private function download( string $package = self::PACKAGE ): mixed {
		return apply_filters( 'upgrader_pre_download', false, $package, null, array( 'plugin' => plugin_basename( WPOpenBuilder\FILE ) ) );
	}

	public function test_a_signed_version_is_offered_and_downloaded(): void {
		$this->assertSame( '9.0.0', $this->offer()['version'] );
		$file = $this->download();
		$this->assertIsString( $file );
		$this->assertSame( 'the real one', file_get_contents( $file ) );
		wp_delete_file( $file );
	}

	public function test_an_altered_zip_is_refused(): void {
		$this->github['zip'] = 'something else';
		$answer              = $this->download();
		$this->assertWPError( $answer );
		$this->assertSame( 'altered', $answer->get_error_code() );
	}

	public function test_what_is_not_signed_is_not_offered(): void {
		$other  = sodium_crypto_sign_secretkey( sodium_crypto_sign_keypair() );
		$signed = json_decode( self::sign( array() ), true );
		$cases  = array(
			'another key'     => self::sign( array(), $other ),
			'another number'  => wp_json_encode( array( 'version' => '99.0.0' ) + $signed ),
			'another address' => wp_json_encode( array( 'package' => 'https://github.com/other/fork/releases/download/v9.0.0/wp-open-builder.zip' ) + $signed ),
			'another print'   => wp_json_encode( array( 'sha256' => hash( 'sha256', 'something else' ) ) + $signed ),
			'no signature'    => wp_json_encode( array( 'signature' => '' ) + $signed ),
			'a list'          => wp_json_encode( array( 'signature' => array() ) + $signed ),
			'not json'        => '<html>',
			'nothing'         => '',
		);
		foreach ( $cases as $name => $json ) {
			$this->github['json'] = $json;
			$this->assertFalse( $this->offer(), $name );
			$this->assertWPError( $this->download(), $name );
		}
	}

	public function test_an_old_version_is_never_an_update(): void {
		$this->github['json'] = self::sign( array( 'version' => '0.0.1' ) );
		$this->assertFalse( $this->offer() );
		$this->assertWPError( $this->download() );
	}

	public function test_the_address_cannot_change_in_between(): void {
		$this->assertWPError( $this->download( 'https://github.com/alejandroyusti/wp-open-builder/releases/download/v8.0.0/wp-open-builder.zip' ) );
	}

	public function test_other_plugins_are_left_alone(): void {
		$this->assertFalse( apply_filters( 'upgrader_pre_download', false, 'https://downloads.wordpress.org/plugin/akismet.zip', null, array( 'plugin' => 'akismet/akismet.php' ) ) );
		// phpcs:ignore WordPress.NamingConventions.ValidHookName -- The same.
		$this->assertFalse( apply_filters( 'update_plugins_github.com', false, array( 'Version' => '1' ), 'other/other.php', array() ) );
	}
}
