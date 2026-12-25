<?php
/**
 * Updates from GitHub, only if they are signed by the project.
 *
 * @package WPOpenBuilder
 */

namespace WPOpenBuilder;

/**
 * Each version publishes a small file with its number, its requirements, the fingerprint of the ZIP and a signature
 * that covers all of it. Whoever gets into the repository can change files there, but cannot sign them.
 */
final class Updater {

	/** Where the file of the last version is. It is a normal download, without the API of GitHub and its limits. */
	private const SOURCE = 'https://github.com/alejandroyusti/wp-open-builder/releases/latest/download/update.json';

	/**
	 * Public keys, in base64: the main one and the spare one. Without them there are no updates.
	 * They come from "npm run release:keys", and the private ones never go in the repository.
	 */
	private const KEYS = array();

	private const CACHE = 'wob_update';

	/** What the signature covers, in this order. */
	private const SIGNED = array( 'version', 'requires', 'requires_php', 'package', 'sha256' );

	/**
	 * Address and keys. A site can point to a version that is not published yet, to try it before anyone gets it.
	 *
	 * @return array{0: string, 1: string[]}
	 */
	private static function source(): array {
		$trial = defined( 'WOB_UPDATE_SOURCE' ) ? constant( 'WOB_UPDATE_SOURCE' ) : null;
		return is_array( $trial ) && isset( $trial['url'], $trial['key'] ) ? array( (string) $trial['url'], array( (string) $trial['key'] ) ) : array( self::SOURCE, self::KEYS );
	}

	/**
	 * Whether this copy can check signatures.
	 */
	public static function is_ready(): bool {
		return array() !== self::source()[1];
	}

	/**
	 * Text that is signed.
	 *
	 * @param array $info File of a version.
	 */
	private static function message( array $info ): string {
		return implode( "\n", array( 'wp-open-builder', ...array_map( static fn( string $key ): string => str_replace( array( "\r", "\n" ), ' ', (string) $info[ $key ] ), self::SIGNED ) ) );
	}

	/**
	 * Reads the file of a version and checks its signature.
	 *
	 * @param string   $json Text.
	 * @param string[] $keys Public keys in base64.
	 * @return array|null Null if it is not ours.
	 */
	public static function verify( string $json, array $keys ): ?array {
		$info = json_decode( $json, true );
		if ( ! is_array( $info ) ) {
			return null;
		}
		foreach ( array( ...self::SIGNED, 'signature' ) as $key ) {
			if ( ! is_string( $info[ $key ] ?? null ) || '' === $info[ $key ] ) {
				return null;
			}
		}
		$signature = base64_decode( $info['signature'], true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
		foreach ( $keys as $key ) {
			$key = base64_decode( $key, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
			if ( is_string( $signature ) && is_string( $key ) && SODIUM_CRYPTO_SIGN_BYTES === strlen( $signature ) && SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES === strlen( $key ) && sodium_crypto_sign_verify_detached( $signature, self::message( $info ), $key ) ) {
				return $info;
			}
		}
		return null;
	}

	/**
	 * The last version, if its signature is good.
	 *
	 * @param bool $fresh Whether to ask again even if it was asked a while ago.
	 * @return array|\WP_Error
	 */
	private static function latest( bool $fresh = false ): array|\WP_Error {
		[ $url, $keys ] = self::source();
		$json           = $fresh ? false : get_site_transient( self::CACHE );
		if ( ! $keys ) {
			return new \WP_Error( 'no_keys', __( 'This copy cannot check updates.', 'wp-open-builder' ) );
		}
		if ( ! is_string( $json ) ) {
			$answer = wp_remote_get(
				$url,
				array(
					'timeout'             => 10,
					'limit_response_size' => 64 * KB_IN_BYTES,
				)
			);
			$json   = 200 === wp_remote_retrieve_response_code( $answer ) ? wp_remote_retrieve_body( $answer ) : '';
			// A failure is also remembered, but for less time.
			set_site_transient( self::CACHE, $json, '' === $json ? HOUR_IN_SECONDS : 6 * HOUR_IN_SECONDS );
		}
		return self::verify( $json, $keys ) ?? new \WP_Error( 'not_signed', __( 'The update of WP Open Builder does not have a valid signature, so it was not installed. Your site stays as it was.', 'wp-open-builder' ) );
	}

	/**
	 * Tells WordPress about a new version.
	 *
	 * @param array|false $update What others said.
	 * @param array       $data   Header of the plugin.
	 * @param string      $file   Plugin.
	 */
	public static function offer( array|false $update, array $data, string $file ): array|false {
		if ( plugin_basename( FILE ) !== $file ) {
			return $update;
		}
		// WordPress already limits how often it gets here, so this asks again and "Check again" does what it says.
		$info = self::latest( true );
		// An old version, even if it was signed in its day, is never an update.
		if ( is_wp_error( $info ) || ! version_compare( $info['version'], (string) $data['Version'], '>' ) ) {
			return false;
		}
		return array(
			'slug'         => dirname( $file ),
			'version'      => $info['version'],
			'url'          => (string) $data['PluginURI'],
			'package'      => $info['package'],
			'requires'     => $info['requires'],
			'requires_php' => $info['requires_php'],
			'tested'       => is_string( $info['tested'] ?? null ) ? $info['tested'] : '',
		);
	}

	/**
	 * Downloads our update and checks it before WordPress opens it.
	 *
	 * @param mixed  $reply    What others said.
	 * @param string $package  Address of the ZIP.
	 * @param mixed  $upgrader Who asks.
	 * @param mixed  $extra    What is being updated.
	 * @return mixed Path of the file, an error, or $reply if it is not ours.
	 */
	public static function download( mixed $reply, string $package, mixed $upgrader = null, mixed $extra = array() ): mixed {
		$ours = plugin_basename( FILE );
		if ( ( $extra['plugin'] ?? '' ) !== $ours && ! str_starts_with( $package, dirname( self::SOURCE, 3 ) ) ) {
			return $reply;
		}
		// Uploading a ZIP by hand is a decision of the person: that path does not come here with an address.
		$info = self::latest( true );
		if ( is_wp_error( $info ) ) {
			return $info;
		}
		if ( $info['package'] !== $package || version_compare( $info['version'], Plugin::version(), '<=' ) ) {
			return new \WP_Error( 'not_the_same', __( 'The update changed while it was being installed. Look for updates again.', 'wp-open-builder' ) );
		}
		$file = download_url( $package, 300 );
		if ( is_wp_error( $file ) ) {
			return $file;
		}
		if ( ! hash_equals( strtolower( $info['sha256'] ), (string) hash_file( 'sha256', $file ) ) ) {
			wp_delete_file( $file );
			return new \WP_Error( 'altered', __( 'The downloaded file of WP Open Builder was altered, so it was not installed. Your site stays as it was.', 'wp-open-builder' ) );
		}
		return $file;
	}

	/**
	 * Answers to "View details" in the list of plugins.
	 *
	 * @param mixed  $answer What others said.
	 * @param string $action What is asked.
	 * @param mixed  $args   Arguments.
	 */
	public static function details( mixed $answer, string $action, mixed $args ): mixed {
		if ( 'plugin_information' !== $action || dirname( plugin_basename( FILE ) ) !== ( $args->slug ?? '' ) ) {
			return $answer;
		}
		$info = self::latest();
		if ( is_wp_error( $info ) ) {
			return $info;
		}
		return (object) array(
			'name'          => 'WP Open Builder',
			'slug'          => $args->slug,
			'version'       => $info['version'],
			'requires'      => $info['requires'],
			'requires_php'  => $info['requires_php'],
			'tested'        => $info['tested'] ?? '',
			'homepage'      => get_file_data( FILE, array( 'Plugin URI' ) )[0],
			'download_link' => $info['package'],
			'sections'      => array( 'changelog' => wpautop( wp_kses_post( is_string( $info['notes'] ?? null ) ? $info['notes'] : '' ) ) ),
		);
	}

	/**
	 * Connects with WordPress.
	 */
	public static function boot(): void {
		add_filter( 'update_plugins_github.com', array( self::class, 'offer' ), 10, 3 );
		add_filter( 'upgrader_pre_download', array( self::class, 'download' ), 10, 4 );
		add_filter( 'plugins_api', array( self::class, 'details' ), 10, 3 );
	}
}
