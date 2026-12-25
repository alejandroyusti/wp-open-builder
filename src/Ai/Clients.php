<?php
/**
 * Programs that ask to connect.
 *
 * @package WPOpenBuilder
 */

namespace WPOpenBuilder\Ai;

use WPOpenBuilder\Install;
use WPOpenBuilder\Net;

/**
 * Anyone can register a program, so registering gives no permission at all. A person gives it later.
 */
final class Clients {

	/** Programs that registered and nobody authorized. */
	private const MOST = 500;

	/**
	 * Registers a program that introduces itself.
	 *
	 * @param array $data Data of RFC 7591.
	 * @return array|\WP_Error Answer of RFC 7591.
	 */
	public static function register( array $data ): array|\WP_Error {
		global $wpdb;
		$redirects = self::redirects( $data['redirect_uris'] ?? null );
		if ( ! $redirects ) {
			return new \WP_Error( 'invalid_redirect_uri', 'Send redirect_uris with https addresses, or http addresses of this computer.' );
		}
		if ( ! in_array( $data['token_endpoint_auth_method'] ?? 'none', array( 'none', 'client_secret_post', 'client_secret_basic' ), true ) ) {
			return new \WP_Error( 'invalid_client_metadata', 'Only public clients are supported.' );
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		if ( (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE created > %s', Install::table( 'clients' ), gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS ) ) ) >= self::MOST ) {
			return new \WP_Error( 'temporarily_unavailable', 'Too many registrations today.' );
		}
		$id   = 'wob-' . wp_generate_password( 32, false );
		$name = self::name( $data['client_name'] ?? '' );
		self::store( $id, $name, $redirects );
		return array(
			'client_id'                  => $id,
			'client_id_issued_at'        => time(),
			'client_name'                => $name,
			'redirect_uris'              => $redirects,
			'grant_types'                => array( 'authorization_code', 'refresh_token' ),
			'response_types'             => array( 'code' ),
			'token_endpoint_auth_method' => 'none',
		);
	}

	/**
	 * Finds a program. If its id is an address, its data is read from there.
	 *
	 * @param string $id Id.
	 * @return array{id: string, name: string, redirect_uris: string[]}|null
	 */
	public static function find( string $id ): ?array {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %s', Install::table( 'clients' ), $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		if ( str_starts_with( $id, 'https://' ) && ( ! $row || strtotime( $row['created'] . ' UTC' ) < time() - DAY_IN_SECONDS ) ) {
			$row = self::fetch( $id );
		}
		return $row ? array(
			'id'            => $row['id'],
			'name'          => $row['name'],
			'redirect_uris' => (array) json_decode( $row['redirect_uris'], true ),
		) : null;
	}

	/**
	 * Reads the data of a program from its address.
	 *
	 * @param string $url Address, which is also its id.
	 */
	private static function fetch( string $url ): ?array {
		if ( strlen( $url ) > 190 || ! wp_parse_url( $url, PHP_URL_PATH ) || str_contains( $url, '#' ) || ! \WPOpenBuilder\Site\Forms::allowed( 'client', 20 ) ) {
			return null;
		}
		$answer = Net::request(
			$url,
			array(
				'timeout'             => 5,
				'limit_response_size' => 20 * KB_IN_BYTES,
				'headers'             => array( 'Accept' => 'application/json' ),
			)
		);
		$data   = is_wp_error( $answer ) || 200 !== wp_remote_retrieve_response_code( $answer ) ? null : json_decode( wp_remote_retrieve_body( $answer ), true );
		if ( ! is_array( $data ) || ( $data['client_id'] ?? '' ) !== $url ) {
			return null;
		}
		$redirects = self::redirects( $data['redirect_uris'] ?? null );
		if ( ! $redirects ) {
			return null;
		}
		self::store( $url, self::name( $data['client_name'] ?? '' ), $redirects );
		return array(
			'id'            => $url,
			'name'          => self::name( $data['client_name'] ?? '' ),
			'redirect_uris' => wp_json_encode( $redirects ),
		);
	}

	/**
	 * Stores a program.
	 *
	 * @param string   $id        Id.
	 * @param string   $name      Name.
	 * @param string[] $redirects Addresses.
	 */
	private static function store( string $id, string $name, array $redirects ): void {
		global $wpdb;
		$wpdb->replace( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			Install::table( 'clients' ),
			array(
				'id'            => $id,
				'name'          => $name,
				'redirect_uris' => (string) wp_json_encode( $redirects ),
				'created'       => current_time( 'mysql', true ),
			)
		);
	}

	/**
	 * Name that the program gives itself, as plain visible text.
	 *
	 * @param mixed $name Name.
	 */
	private static function name( mixed $name ): string {
		$name = is_string( $name ) ? mb_substr( Untrusted::text( sanitize_text_field( $name ) ), 0, 80 ) : '';
		return '' === $name ? __( 'An application without a name', 'wp-open-builder' ) : $name;
	}

	/**
	 * Valid addresses to return to, or an empty list if any of them is not.
	 *
	 * @param mixed $list Addresses.
	 * @return string[]
	 */
	private static function redirects( mixed $list ): array {
		if ( ! is_array( $list ) || ! $list || count( $list ) > 10 ) {
			return array();
		}
		foreach ( $list as $url ) {
			$parts = is_string( $url ) && strlen( $url ) <= 500 && ! preg_match( '/[\s\\\\#<>"\']/', $url ) ? wp_parse_url( $url ) : false;
			$local = in_array( $parts['host'] ?? '', array( 'localhost', '127.0.0.1', '[::1]' ), true );
			if ( ! $parts || empty( $parts['host'] ) || isset( $parts['user'] ) || ! in_array( $parts['scheme'] ?? '', $local ? array( 'http', 'https' ) : array( 'https' ), true ) ) {
				return array();
			}
		}
		return array_values( $list );
	}

	/**
	 * Deletes the ones that nobody authorized.
	 */
	public static function clean(): void {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE created < %s AND id NOT IN ( SELECT client_id FROM %i )', Install::table( 'clients' ), gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS ), Install::table( 'connections' ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}
}
