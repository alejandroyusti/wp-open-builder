<?php
/**
 * Startup checks, bundled libraries and languages.
 *
 * @package WPOpenBuilder
 */

use function WPOpenBuilder\startup_problem;
use const WPOpenBuilder\MIN_PHP;
use const WPOpenBuilder\MIN_WP;

/**
 * Covers what the plugin does before any feature exists.
 */
class StartupTest extends WP_UnitTestCase {

	/**
	 * The header is what WordPress reads and the constants are what we check.
	 */
	public function test_header_matches_the_versions_we_check() {
		$header = get_file_data(
			dirname( __DIR__, 2 ) . '/wp-open-builder.php',
			array(
				'wp'  => 'Requires at least',
				'php' => 'Requires PHP',
			)
		);
		$this->assertSame( MIN_WP, $header['wp'] );
		$this->assertSame( MIN_PHP, $header['php'] );
	}

	/**
	 * A complete copy runs, and a source copy explains itself.
	 */
	public function test_only_an_unbuilt_copy_is_paused() {
		$this->assertSame( '', startup_problem( true ) );
		$this->assertStringContainsString( 'source code', startup_problem( false ) );
	}

	/**
	 * Another plugin may load a different version of the same library.
	 */
	public function test_bundled_libraries_have_our_prefix() {
		$this->assertTrue( class_exists( 'WPOpenBuilder\Vendor\League\OAuth2\Server\AuthorizationServer' ) );

		$root  = dirname( __DIR__, 2 ) . '/vendor-prefixed';
		$files = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $root, FilesystemIterator::SKIP_DOTS ) );
		$found = 0;
		foreach ( $files as $file ) {
			// Composer's own loader stays as it is: every plugin shares its name on purpose.
			if ( 'php' !== $file->getExtension() || str_contains( strtr( $file->getPathname(), '\\', '/' ), '/vendor-prefixed/composer/' ) ) {
				continue;
			}
			$source = file_get_contents( $file->getPathname() ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			if ( preg_match( '/^\s*namespace\s+(.+?)\s*[;{]/m', $source, $match ) ) {
				++$found;
				$this->assertStringStartsWith( 'WPOpenBuilder\Vendor\\', $match[1], $file->getPathname() );
			}
		}
		$this->assertGreaterThan( 50, $found );
	}

	/**
	 * Mexico, Colombia and the rest use the same Spanish file.
	 *
	 * @dataProvider spanish_locales
	 * @param string $locale WordPress locale.
	 */
	public function test_every_spanish_locale_is_translated( $locale ) {
		add_filter( 'determine_locale', fn() => $locale );
		load_textdomain( 'wp-open-builder', dirname( __DIR__, 2 ) . '/languages/none.mo' );
		do_action( 'init' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
		$this->assertStringContainsString( 'está en pausa', startup_problem( false ) );
	}

	/**
	 * Locales to try.
	 *
	 * @return array<string, array{string}>
	 */
	public function spanish_locales() {
		return array(
			'Spain'    => array( 'es_ES' ),
			'Mexico'   => array( 'es_MX' ),
			'Colombia' => array( 'es_CO' ),
		);
	}
}
