<?php
/**
 * WP-CLI command.
 *
 * @package WPOpenBuilder
 */

namespace WPOpenBuilder\Operations;

/**
 * Runs any operation of WP Open Builder.
 */
final class Command {

	/**
	 * Runs an operation. Without a name, it lists them.
	 *
	 * ## OPTIONS
	 *
	 * [<operation>]
	 * : Name of the operation, for example document-get.
	 *
	 * [<input>]
	 * : Input as JSON. Use "-" to read it from the standard input.
	 *
	 * ## EXAMPLES
	 *
	 *     wp wob run document-get '{"id":12,"format":"outline"}' --user=admin
	 *
	 * @param string[] $args Arguments.
	 */
	public function run( array $args ): void {
		if ( ! $args ) {
			$rows = array();
			foreach ( Runner::all() as $name => $definition ) {
				$rows[] = array(
					'operation' => $name,
					'does'      => $definition['label'],
				);
			}
			\WP_CLI\Utils\format_items( 'table', $rows, array( 'operation', 'does' ) );
			return;
		}
		$json  = $args[1] ?? '{}';
		$input = json_decode( '-' === $json ? (string) file_get_contents( 'php://stdin' ) : $json, true ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		if ( ! is_array( $input ) ) {
			\WP_CLI::error( __( 'The input is not valid JSON.', 'wp-open-builder' ) );
		}
		$ability = wp_get_ability( 'wob/' . $args[0] );
		if ( ! $ability ) {
			\WP_CLI::error( __( 'That operation does not exist.', 'wp-open-builder' ) );
		}
		$result = $ability->execute( $input );
		if ( is_wp_error( $result ) ) {
			\WP_CLI::error( $result->get_error_code() . ': ' . $result->get_error_message() );
		}
		\WP_CLI::line( (string) wp_json_encode( $result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) );
	}
}
