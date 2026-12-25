<?php
/**
 * What happens when someone deletes the plugin.
 *
 * The pages stay as normal WordPress content that can be read. The rest is only erased if that was chosen in Settings.
 *
 * @package WPOpenBuilder
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

( static function () {
	global $wpdb;
	$settings = get_option( 'wob_settings' );
	wp_clear_scheduled_hook( 'wob_daily' );
	wp_unschedule_hook( 'wob_forget_files' );

	// Without the plugin nobody can use or revoke these, so they always go.
	$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'wob_tokens' ) ); // phpcs:ignore WordPress.DB
	delete_option( 'wob_db' );
	foreach ( array( 'wob_code', 'wob_design_css' ) as $name ) {
		delete_option( $name );
	}
	delete_site_transient( 'wob_update' );
	delete_post_meta_by_key( '_wob_css' );

	$erase = static function ( string $name ): void {
		$folder = wp_upload_dir( null, false )['basedir'] . '/' . $name;
		require_once ABSPATH . 'wp-admin/includes/file.php';
		if ( is_dir( $folder ) && WP_Filesystem() ) {
			$GLOBALS['wp_filesystem']->delete( $folder, true );
		}
	};
	$erase( 'wob' );

	if ( empty( $settings['delete_data'] ) ) {
		return;
	}
	// What the visitors attached to the forms.
	$erase( 'wob-files' );
	foreach ( array( 'usage', 'activity', 'connections', 'clients', 'approvals', 'submissions', 'ab' ) as $table ) {
		$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'wob_' . $table ) ); // phpcs:ignore WordPress.DB
	}
	$types = array( 'wob_class', 'wob_variables', 'wob_template', 'wob_component', 'wob_popup', 'wob_design', 'wob_snippet' );
	$ids   = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM $wpdb->posts WHERE post_type IN ( " . implode( ', ', array_fill( 0, count( $types ), '%s' ) ) . ' )', $types ) ); // phpcs:ignore WordPress.DB
	foreach ( $ids as $id ) {
		wp_delete_post( (int) $id, true );
	}
	$names = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM $wpdb->options WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s", 'wob\_%', '\_transient\_wob\_%', '\_transient\_timeout\_wob\_%' ) ); // phpcs:ignore WordPress.DB
	array_map( 'delete_option', $names );
	$wpdb->query( $wpdb->prepare( "DELETE FROM $wpdb->postmeta WHERE meta_key LIKE %s", '\_wob\_%' ) ); // phpcs:ignore WordPress.DB
	$wpdb->query( $wpdb->prepare( "DELETE FROM $wpdb->usermeta WHERE meta_key LIKE %s OR meta_key LIKE %s", 'wob\_%', '\_wob\_%' ) ); // phpcs:ignore WordPress.DB
	wp_cache_flush();
} )();
