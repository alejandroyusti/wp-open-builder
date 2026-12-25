<?php
/**
 * Creates and updates what the plugin stores outside of entries.
 *
 * @package WPOpenBuilder
 */

namespace WPOpenBuilder;

/**
 * Tables, capabilities and cleaning tasks.
 */
final class Install {

	private const VERSION = 1;

	/**
	 * Full name of a table.
	 *
	 * @param string $name Short name.
	 */
	public static function table( string $name ): string {
		global $wpdb;
		return $wpdb->prefix . 'wob_' . $name;
	}

	/**
	 * Creates the tables when they are missing or old.
	 */
	public static function run(): void {
		if ( (int) get_option( 'wob_db' ) === self::VERSION || get_transient( 'wob_db_failed' ) ) {
			return;
		}
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$charset = $wpdb->get_charset_collate();
		$tables  = array(
			// Which document uses which class, component, element or variable.
			'usage'       => 'doc_id bigint unsigned NOT NULL, kind varchar(20) NOT NULL, ref varchar(100) NOT NULL, PRIMARY KEY  (doc_id,kind,ref), KEY ref (kind,ref)',
			'activity'    => 'id bigint unsigned NOT NULL AUTO_INCREMENT, created datetime NOT NULL, user_id bigint unsigned NOT NULL, connection_id bigint unsigned NOT NULL DEFAULT 0, operation varchar(100) NOT NULL, status varchar(20) NOT NULL, summary text NOT NULL, input longtext NOT NULL, undo_data longtext NOT NULL, undone datetime NULL, PRIMARY KEY  (id), KEY connection_id (connection_id,created), KEY created (created)',
			'connections' => 'id bigint unsigned NOT NULL AUTO_INCREMENT, user_id bigint unsigned NOT NULL, client_id varchar(500) NOT NULL, name varchar(200) NOT NULL, kind varchar(20) NOT NULL, level varchar(20) NOT NULL, status varchar(20) NOT NULL, created datetime NOT NULL, expires datetime NULL, last_used datetime NULL, cautious_until datetime NULL, PRIMARY KEY  (id), KEY user_id (user_id)',
			'clients'     => 'id varchar(191) NOT NULL, name varchar(200) NOT NULL, redirect_uris text NOT NULL, created datetime NOT NULL, PRIMARY KEY  (id)',
			// Codes, access tokens and refresh tokens. Only their hash is stored.
			'tokens'      => 'hash char(64) NOT NULL, kind varchar(10) NOT NULL, connection_id bigint unsigned NOT NULL, expires datetime NOT NULL, revoked bigint unsigned NOT NULL DEFAULT 0, PRIMARY KEY  (hash), KEY connection_id (connection_id), KEY expires (expires)',
			'approvals'   => 'id bigint unsigned NOT NULL AUTO_INCREMENT, connection_id bigint unsigned NOT NULL, user_id bigint unsigned NOT NULL, operation varchar(100) NOT NULL, input longtext NOT NULL, summary text NOT NULL, reason varchar(50) NOT NULL, status varchar(20) NOT NULL, created datetime NOT NULL, expires datetime NOT NULL, decided datetime NULL, decided_by bigint unsigned NOT NULL DEFAULT 0, result longtext NOT NULL, PRIMARY KEY  (id), KEY status (status,created)',
			'submissions' => "id bigint unsigned NOT NULL AUTO_INCREMENT, form_id varchar(100) NOT NULL, form_name varchar(200) NOT NULL, post_id bigint unsigned NOT NULL, created datetime NOT NULL, email varchar(200) NOT NULL DEFAULT '', data longtext NOT NULL, status varchar(20) NOT NULL, notes text NOT NULL, PRIMARY KEY  (id), KEY form_id (form_id,created), KEY email (email)",
			'ab'          => 'test_id varchar(60) NOT NULL, variant varchar(60) NOT NULL, day date NOT NULL, views bigint unsigned NOT NULL DEFAULT 0, goals bigint unsigned NOT NULL DEFAULT 0, PRIMARY KEY  (test_id,variant,day)',
		);
		foreach ( $tables as $name => $columns ) {
			// dbDelta needs one column per line.
			$lines = str_replace( ', ', ",\n", $columns );
			dbDelta( 'CREATE TABLE ' . self::table( $name ) . " (\n$lines\n) $charset;" );
		}
		if ( self::missing( array_keys( $tables ) ) ) {
			// Some hostings do not let WordPress create tables. It is tried again later, not on every visit.
			set_transient( 'wob_db_failed', 1, 10 * MINUTE_IN_SECONDS );
			return;
		}
		update_option( 'wob_db', self::VERSION, true );
	}

	/**
	 * Tables that could not be created.
	 *
	 * @param string[] $names Short names.
	 * @return string[]
	 */
	private static function missing( array $names ): array {
		global $wpdb;
		return array_filter( $names, static fn( string $name ): bool => ! $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( self::table( $name ) ) ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Whether everything was created.
	 */
	public static function is_ready(): bool {
		return (int) get_option( 'wob_db' ) === self::VERSION;
	}

	/**
	 * Schedules the daily cleaning.
	 */
	public static function boot(): void {
		add_action( 'init', array( self::class, 'run' ), 1 );
		add_action(
			'init',
			static function (): void {
				if ( ! wp_next_scheduled( 'wob_daily' ) ) {
					wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'wob_daily' );
				}
			}
		);
		register_deactivation_hook(
			FILE,
			static function (): void {
				wp_clear_scheduled_hook( 'wob_daily' );
				// The files that were waiting to be deleted would stay for ever.
				foreach ( _get_cron_array() as $events ) {
					foreach ( $events['wob_forget_files'] ?? array() as $event ) {
						Site\Forms::forget_files( ...$event['args'] );
					}
				}
				wp_unschedule_hook( 'wob_forget_files' );
			}
		);
	}
}
