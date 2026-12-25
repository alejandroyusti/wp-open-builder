<?php
/**
 * Run with WP-CLI on an unsupported WordPress or PHP:
 * the plugin must refuse to start, say why, and leave the site working.
 *
 * @package WPOpenBuilder
 */

( function () {
	require_once ABSPATH . 'wp-admin/includes/plugin.php';

	$file   = 'wp-open-builder/wp-open-builder.php';
	$expect = function ( $ok, $what ) {
		if ( ! $ok ) {
			WP_CLI::error( "Failed: $what" );
		}
		WP_CLI::log( "ok: $what" );
	};

	$expect( is_wp_error( validate_plugin_requirements( $file ) ), 'WordPress refuses to activate it' );

	// The site was updated or moved with the plugin already active.
	update_option( 'active_plugins', array( $file ) );
	$response = wp_remote_get( 'http://wordpress/', array( 'headers' => array( 'Host' => wp_parse_url( home_url(), PHP_URL_HOST ) . ':' . wp_parse_url( home_url(), PHP_URL_PORT ) ) ) );
	$expect( 200 === wp_remote_retrieve_response_code( $response ), 'the public site still works' );

	wp_set_current_user( 1 );
	require WP_PLUGIN_DIR . '/' . $file;
	ob_start();
	do_action( 'admin_notices' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
	$notice = ob_get_clean();
	$expect( false !== strpos( $notice, PHP_VERSION ) && false !== strpos( $notice, '8.2' ), 'the notice says what is missing' );
	$expect( ! class_exists( 'WPOpenBuilder\Vendor\League\OAuth2\Server\AuthorizationServer' ), 'nothing else is loaded' );

	update_option( 'active_plugins', array() );
	WP_CLI::success( 'Unsupported versions are handled.' );
} )();
