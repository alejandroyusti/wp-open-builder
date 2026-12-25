<?php
/**
 * Loads WordPress and the plugin for the PHP tests.
 *
 * @package WPOpenBuilder
 */

// The tests erase their tables. Without this they would erase the development site.
putenv( 'WORDPRESS_TABLE_PREFIX=wptests_' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions

require_once dirname( __DIR__, 2 ) . '/vendor/yoast/phpunit-polyfills/phpunitpolyfills-autoload.php';
require_once getenv( 'WP_TESTS_DIR' ) . '/includes/functions.php';

tests_add_filter(
	'muplugins_loaded',
	function () {
		require dirname( __DIR__, 2 ) . '/wp-open-builder.php';
	}
);

require getenv( 'WP_TESTS_DIR' ) . '/includes/bootstrap.php';
