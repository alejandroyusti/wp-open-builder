<?php
/**
 * Starts every part of the plugin.
 *
 * @package WPOpenBuilder
 */

namespace WPOpenBuilder;

/**
 * Nothing here does work: each part connects itself with WordPress.
 */
final class Plugin {

	/**
	 * Connects the parts.
	 */
	public static function boot(): void {
		Install::boot();
		Design\Records::boot();
		Site\Types::boot();
		Document\Store::boot();
		Elements\Registry::boot();
		Access::boot();
		Operations\Runner::boot();
		Site\Frontend::boot();
		Site\Templates::boot();
		Site\Popups::boot();
		Site\Forms::boot();
		Site\Tests::boot();
		Site\Shop::boot();
		Import\Package::boot();
		Code\Snippets::boot();
		Updater::boot();
		Ai\Server::boot();
		Ai\OAuth::boot();
		Ai\Notices::boot();
		Admin\Screens::boot();
		Admin\Editor::boot();

		add_action(
			'wob_daily',
			static function (): void {
				Styles\Sheet::clean();
				Operations\Activity::clean();
				Site\Forms::clean();
				Import\Package::clean();
				Ai\Tokens::clean();
			}
		);
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			\WP_CLI::add_command( 'wob', Operations\Command::class );
		}
		/**
		 * The plugin is ready. Other plugins can add elements and operations from here on.
		 */
		do_action( 'wob_loaded' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
	}

	/**
	 * Version, for the addresses of scripts and styles.
	 */
	public static function version(): string {
		static $version = null;
		$version      ??= (string) get_file_data( FILE, array( 'Version' ) )[0];
		return $version;
	}
}
