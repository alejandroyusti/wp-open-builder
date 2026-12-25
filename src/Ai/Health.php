<?php
/**
 * Finds out why an AI cannot connect.
 *
 * @package WPOpenBuilder
 */

namespace WPOpenBuilder\Ai;

use WPOpenBuilder\Settings;

/**
 * Asks the site from the outside, as the AI would.
 */
final class Health {

	/**
	 * Every check, with how to fix it.
	 */
	public static function check(): array {
		$host    = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		$local   = in_array( $host, array( 'localhost', '127.0.0.1', '[::1]' ), true ) || preg_match( '/\.(local|test|localhost)$/', $host );
		$checks  = array(
			'connector'  => array( Server::is_ready(), __( 'The official connector of WordPress, MCP Adapter, is active.', 'wp-open-builder' ), __( 'Turn the AI control off and on again to install it.', 'wp-open-builder' ) ),
			'permalinks' => array( '' !== get_option( 'permalink_structure' ), __( 'The site uses readable addresses.', 'wp-open-builder' ), __( 'In Settings, Permalinks, choose any option other than "Plain".', 'wp-open-builder' ) ),
			'public'     => array( ! $local, __( 'The site can be reached from the internet.', 'wp-open-builder' ), __( 'This site is on your computer. Claude Code and other local tools can connect, but Claude and ChatGPT on the web cannot.', 'wp-open-builder' ) ),
			'https'      => array( $local || 'https' === wp_parse_url( home_url(), PHP_URL_SCHEME ), __( 'The site uses HTTPS.', 'wp-open-builder' ), __( 'Ask your hosting for a free certificate. Claude and ChatGPT only connect through HTTPS.', 'wp-open-builder' ) ),
		);
		$answers = Settings::get( 'ai_enabled' ) && $checks['connector'][0] && $checks['permalinks'][0];
		if ( $answers ) {
			$args                 = array(
				'timeout'   => 8,
				/** This filter is documented in wp-includes/class-wp-http-streams.php */
				'sslverify' => apply_filters( 'https_local_ssl_verify', false ), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
			);
			$document             = wp_remote_get( OAuth::resource_url(), $args );
			$checks['discovery']  = array( Server::url() === ( json_decode( wp_remote_retrieve_body( $document ), true )['resource'] ?? '' ), __( 'The AI can find how to ask for permission.', 'wp-open-builder' ), __( 'Your hosting blocks the addresses that start with /.well-known/. Ask them to let WordPress answer them.', 'wp-open-builder' ) );
			$answer               = wp_remote_post( Server::url(), $args + array( 'headers' => array( 'Authorization' => 'Bearer check' ) ) );
			$checks['credential'] = array( str_contains( implode( ' ', (array) wp_remote_retrieve_header( $answer, 'www-authenticate' ) ), 'invalid_token' ), __( 'The credential of the AI arrives to WordPress.', 'wp-open-builder' ), __( 'Your hosting removes the Authorization header. In Apache, add this line to .htaccess: SetEnvIf Authorization "(.*)" HTTP_AUTHORIZATION=$1', 'wp-open-builder' ) );
		}
		return array(
			'url'    => Server::url(),
			'on'     => (bool) Settings::get( 'ai_enabled' ),
			'local'  => (bool) $local,
			'checks' => array_map(
				static fn( string $id, array $check ): array => array(
					'id'   => $id,
					'ok'   => (bool) $check[0],
					'text' => $check[1],
					'fix'  => $check[0] ? '' : $check[2],
				),
				array_keys( $checks ),
				$checks
			),
		);
	}
}
