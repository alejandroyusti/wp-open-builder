<?php
/**
 * Plugin Name:       WP Open Builder
 * Plugin URI:        https://github.com/alejandroyusti/wp-open-builder
 * Description:       Free, open source visual builder for WordPress. Work with the mouse or with Claude and ChatGPT. Under construction: do not use on real sites.
 * Version:           0.0.1
 * Requires at least: 7.0
 * Requires PHP:      8.2
 * Author:            WP Open Builder contributors
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/old-licenses/gpl-2.0.html
 * Text Domain:       wp-open-builder
 * Domain Path:       /languages
 * Update URI:        https://github.com/alejandroyusti/wp-open-builder
 *
 * This file must keep working on old PHP versions, because it is the one that
 * explains what is missing. Modern syntax goes in the files it loads.
 *
 * @package WPOpenBuilder
 */

namespace WPOpenBuilder;

defined( 'ABSPATH' ) || exit;

const MIN_WP  = '7.0';
const MIN_PHP = '8.2';

/**
 * Explains why the plugin cannot run here, or returns an empty string if it can.
 *
 * WordPress already refuses to activate the plugin on old versions. This covers
 * a site that changes version, or moves to another server, with it active.
 *
 * @param  bool $built Whether the bundled libraries are present.
 * @return string
 */
function startup_problem( $built ) {
	if ( ! is_wp_version_compatible( MIN_WP ) || ! is_php_version_compatible( MIN_PHP ) ) {
		return sprintf(
			/* translators: 1: required WordPress version, 2: required PHP version, 3: current WordPress version, 4: current PHP version. */
			__( 'WP Open Builder is paused. It needs WordPress %1$s and PHP %2$s or newer, and this site has WordPress %3$s and PHP %4$s. You can update WordPress from the dashboard and change the PHP version in your hosting panel. Your pages are still there.', 'wp-open-builder' ),
			MIN_WP,
			MIN_PHP,
			get_bloginfo( 'version' ),
			PHP_VERSION
		);
	}
	if ( ! $built ) {
		return __( 'WP Open Builder is paused because this copy is source code, not an installable version. There is no installable version yet.', 'wp-open-builder' );
	}
	return '';
}

/**
 * Whether the generated files are present: libraries and editor.
 *
 * @return bool
 */
function is_built() {
	return is_readable( __DIR__ . '/vendor-prefixed/autoload.php' ) && is_readable( __DIR__ . '/dist/editor.js' );
}

// One Spanish translation serves every Spanish-speaking country.
add_action(
	'init',
	function () {
		if ( 0 === strpos( determine_locale(), 'es' ) ) {
			load_textdomain( 'wp-open-builder', __DIR__ . '/languages/wp-open-builder-es_ES.mo' );
		}
	}
);

add_action(
	'admin_notices',
	function () {
		$problem = startup_problem( is_built() );
		if ( $problem && current_user_can( 'activate_plugins' ) ) {
			echo '<div class="notice notice-error"><p>' . esc_html( $problem ) . '</p></div>';
		}
	}
);

if (
	! is_wp_version_compatible( MIN_WP )
	|| ! is_php_version_compatible( MIN_PHP )
	|| ! is_built()
) {
	return;
}

const FILE = __FILE__;

require_once __DIR__ . '/vendor-prefixed/autoload.php';

spl_autoload_register(
	function ( $class_name ) {
		if ( 0 === strpos( $class_name, __NAMESPACE__ . '\\' ) ) {
			$file = __DIR__ . '/src/' . str_replace( '\\', '/', substr( $class_name, strlen( __NAMESPACE__ ) + 1 ) ) . '.php';
			if ( is_readable( $file ) ) {
				require $file;
			}
		}
	}
);

Plugin::boot();
