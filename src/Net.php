<?php
/**
 * Requests to addresses that someone else chose.
 *
 * @package WPOpenBuilder
 */

namespace WPOpenBuilder;

/**
 * WordPress already refuses private addresses, but it asks for the address twice: once to check it and once to
 * connect. A hostile name can answer differently each time. Here the connection goes to the address that was checked.
 */
final class Net {

	private const REDIRECTS = 3;

	/**
	 * Makes a request that can only reach the public internet.
	 *
	 * @param string $url  Address.
	 * @param array  $args Arguments of wp_remote_request().
	 * @return array|\WP_Error
	 */
	public static function request( string $url, array $args = array() ): array|\WP_Error {
		if ( ! function_exists( 'curl_init' ) ) {
			// Without it the connection cannot be tied to the address that was checked.
			return new \WP_Error( 'needs_curl', __( 'The server needs the cURL extension of PHP to open other addresses safely. Ask your hosting to turn it on.', 'wp-open-builder' ), array( 'status' => 500 ) );
		}
		for ( $jump = 0; $jump <= self::REDIRECTS; $jump++ ) {
			$ip = self::resolve( $url );
			if ( null === $ip ) {
				return new \WP_Error( 'address_not_allowed', __( 'That address is not on the public internet.', 'wp-open-builder' ), array( 'status' => 400 ) );
			}
			$host = trim( (string) wp_parse_url( $url, PHP_URL_HOST ), '[]' );
			$port = (int) ( wp_parse_url( $url, PHP_URL_PORT ) ?? ( 'https' === wp_parse_url( $url, PHP_URL_SCHEME ) ? 443 : 80 ) );
			$pin  = static function ( $handle ) use ( $host, $port, $ip ): void {
				curl_setopt( $handle, CURLOPT_RESOLVE, array( "$host:$port:" . ( str_contains( $ip, ':' ) ? "[$ip]" : $ip ) ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			};
			add_action( 'http_api_curl', $pin );
			$answer = wp_safe_remote_request( $url, array( 'redirection' => 0 ) + $args );
			remove_action( 'http_api_curl', $pin );
			$next = is_wp_error( $answer ) ? '' : wp_remote_retrieve_header( $answer, 'location' );
			if ( 'GET' !== ( $args['method'] ?? 'GET' ) || ! is_string( $next ) || '' === $next || intdiv( (int) wp_remote_retrieve_response_code( $answer ), 100 ) !== 3 ) {
				return $answer;
			}
			$url = \WP_Http::make_absolute_url( $next, $url );
		}
		return new \WP_Error( 'too_many_redirects', __( 'That address redirects too many times.', 'wp-open-builder' ), array( 'status' => 400 ) );
	}

	/**
	 * Public address of the server, or null if any of its addresses is not public.
	 *
	 * @param string $url Address.
	 */
	private static function resolve( string $url ): ?string {
		$parts = wp_parse_url( $url );
		$host  = trim( (string) ( $parts['host'] ?? '' ), '[]' );
		if ( '' === $host || ! in_array( $parts['scheme'] ?? '', array( 'http', 'https' ), true ) || isset( $parts['user'] ) ) {
			return null;
		}
		$list = array( $host );
		if ( ! filter_var( $host, FILTER_VALIDATE_IP ) ) {
			$list = gethostbynamel( $host ) ?: array();
			foreach ( @dns_get_record( $host, DNS_AAAA ) ?: array() as $record ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors
				$list[] = $record['ipv6'] ?? '';
			}
		}
		foreach ( $list as $ip ) {
			if ( ! filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_GLOBAL_RANGE ) ) {
				return null;
			}
		}
		return $list[0] ?? null;
	}
}
