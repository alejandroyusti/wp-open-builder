<?php
/**
 * Small pieces of PHP, JavaScript, CSS or HTML for the whole site.
 *
 * @package WPOpenBuilder
 */

namespace WPOpenBuilder\Code;

use WPOpenBuilder\Settings;
use WPOpenBuilder\Site\Templates;

/**
 * Off until an administrator turns it on. If a piece of PHP breaks the site, it is turned off on its own, once a clean
 * visit confirms it.
 *
 * Pages and the content of entries never run code: only what is in the option of this class does, and only save() writes it.
 */
final class Snippets {

	public const TYPE = 'wob_snippet';

	/** What runs now, so the site does not have to look for it on every visit. */
	private const OPTION = 'wob_code';

	/** Where each kind can go. The first one is the default. */
	public const PLACES = array(
		'php'  => array( 'everywhere', 'site', 'admin' ),
		'js'   => array( 'footer', 'head' ),
		'css'  => array( 'head' ),
		'html' => array( 'footer', 'head', 'body' ),
	);

	/**
	 * Whether the code can run on this site.
	 */
	public static function is_on(): bool {
		return Settings::get( 'code_enabled' ) && ! ( defined( 'WOB_NO_CODE' ) && WOB_NO_CODE );
	}

	/**
	 * Whether the current user can write this kind of code. WordPress has constants to forbid it, and they are respected.
	 *
	 * @param string $kind Kind.
	 */
	public static function can( string $kind = 'php' ): bool {
		return current_user_can( 'manage_options' ) && current_user_can( 'unfiltered_html' ) && ( 'php' !== $kind || current_user_can( 'edit_plugins' ) );
	}

	/**
	 * Why code cannot be used now, or null.
	 */
	public static function closed(): ?\WP_Error {
		return self::is_on() ? null : new \WP_Error( 'code_off', __( 'Advanced code is off. An administrator can turn it on in Settings.', 'wp-open-builder' ), array( 'status' => 403 ) );
	}

	/**
	 * Every snippet.
	 *
	 * @return array[]
	 */
	public static function all(): array {
		return array_map(
			array( self::class, 'read' ),
			get_posts(
				array(
					'post_type'      => self::TYPE,
					'post_status'    => array( 'publish', 'draft' ),
					'posts_per_page' => 500, // phpcs:ignore WordPress.WP.PostsPerPage
					'orderby'        => 'ID',
					'order'          => 'ASC',
				)
			)
		);
	}

	/**
	 * Data of one.
	 *
	 * @param int|\WP_Post $post Entry.
	 */
	public static function read( int|\WP_Post $post ): array {
		$post = get_post( $post );
		if ( ! $post || self::TYPE !== $post->post_type ) {
			return array();
		}
		$meta = get_post_meta( $post->ID, '_wob_snippet', true );
		$kind = isset( self::PLACES[ $meta['kind'] ?? '' ] ) ? $meta['kind'] : 'js';
		return array(
			'id'      => $post->ID,
			'title'   => $post->post_title,
			'kind'    => $kind,
			'place'   => $meta['place'] ?? self::PLACES[ $kind ][0],
			'include' => $meta['include'] ?? array( 'all' ),
			'code'    => $post->post_content,
			'active'  => 'publish' === $post->post_status,
			'error'   => $meta['error'] ?? '',
		);
	}

	/**
	 * Checks a snippet before saving it.
	 *
	 * @param array $data Has kind, place and code.
	 */
	public static function check( array $data ): ?\WP_Error {
		if ( ! isset( self::PLACES[ $data['kind'] ] ) || ! in_array( $data['place'], self::PLACES[ $data['kind'] ], true ) ) {
			return new \WP_Error( 'bad_place', __( 'That kind of code cannot go in that place.', 'wp-open-builder' ), array( 'status' => 400 ) );
		}
		return 'php' === $data['kind'] ? self::check_php( '<?php ' . self::bare( $data['code'] ) ) : null;
	}

	/**
	 * Checks that some PHP is well written, without running it.
	 *
	 * @param string $code File with its opening tag.
	 */
	public static function check_php( string $code ): ?\WP_Error {
		try {
			return token_get_all( $code, TOKEN_PARSE ) ? null : new \WP_Error( 'bad_php', __( 'The code is empty.', 'wp-open-builder' ), array( 'status' => 400 ) );
		} catch ( \Error $error ) {
			/* translators: 1: message of PHP, 2: number of the line. */
			return new \WP_Error( 'bad_php', sprintf( __( 'This PHP is not well written: %1$s (line %2$d).', 'wp-open-builder' ), $error->getMessage(), $error->getLine() ), array( 'status' => 400 ) );
		}
	}

	/**
	 * PHP without its opening and closing tags.
	 *
	 * @param string $code Code.
	 */
	private static function bare( string $code ): string {
		return (string) preg_replace( array( '/^\s*<\?php\b/', '/\?>\s*$/' ), '', $code );
	}

	/**
	 * Saves a snippet, already checked.
	 *
	 * @param int   $id   Entry, or zero to create it.
	 * @param array $data Data.
	 * @return array|\WP_Error The snippet. If it broke the site, it comes back turned off and with its error.
	 */
	public static function save( int $id, array $data ): array|\WP_Error {
		$id = \WPOpenBuilder\Document\Store::without_kses(
			static fn() => wp_insert_post(
				wp_slash(
					array(
						'ID'           => $id,
						'post_type'    => self::TYPE,
						'post_title'   => $data['title'],
						'post_content' => $data['code'],
						'post_status'  => $data['active'] ? 'publish' : 'draft',
					)
				),
				true
			)
		);
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		update_post_meta( $id, '_wob_snippet', wp_slash( array_intersect_key( $data, array_flip( array( 'kind', 'place', 'include', 'error' ) ) ) ) );
		self::refresh();
		if ( $data['active'] && 'php' === $data['kind'] && self::is_on() ) {
			self::visit( $data['place'] );
			// Another request may have turned it off.
			wp_cache_delete( $id, 'posts' );
			wp_cache_delete( $id, 'post_meta' );
			wp_cache_delete( 'alloptions', 'options' );
		}
		return self::read( $id );
	}

	/**
	 * Visits the site once, so an error appears now and not in front of a customer.
	 *
	 * @param string $place Where the code runs.
	 * @return bool Whether the visit reached WordPress, even if it answered with an error.
	 */
	private static function visit( string $place ): bool {
		$answered = true;
		foreach ( array_filter(
			array(
				'admin' === $place ? '' : home_url( '/' ),
				'site' === $place ? '' : admin_url( 'admin-ajax.php' ),
			)
		) as $url ) {
			$answer   = wp_remote_get(
				add_query_arg( 'wob-check', self::token( $url ), $url ),
				array(
					'timeout'   => 15,
					'sslverify' => false,
				)
			);
			// Nothing, or the door of a site with a password.
			$answered = $answered && ! in_array( (int) wp_remote_retrieve_response_code( $answer ), array( 0, 401, 403 ), true );
		}
		return $answered;
	}

	/**
	 * Mark of a visit that the site makes to itself. Nobody else can write it.
	 *
	 * @param string $url Address.
	 * @param int    $ago Hours ago. It stays written in the records of the server, so it does not last.
	 */
	private static function token( string $url, int $ago = 0 ): string {
		return wp_hash( 'wob-check' . wp_parse_url( $url, PHP_URL_PATH ) . ( (int) ( time() / HOUR_IN_SECONDS ) - $ago ) );
	}

	/**
	 * Decides what to do when some code fails.
	 *
	 * @param int[]  $ids   Snippets.
	 * @param string $error Message of PHP.
	 */
	private static function failed( array $ids, string $error ): void {
		// phpcs:disable WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput -- They are only compared.
		$path  = '/' . ltrim( (string) wp_parse_url( (string) ( $_SERVER['REQUEST_URI'] ?? '' ), PHP_URL_PATH ), '/' );
		$token = $_GET['wob-check'] ?? '';
		$plain = ! $_GET && ! $_POST && ! $_COOKIE && wp_parse_url( home_url( '/' ), PHP_URL_PATH ) === $path;
		// phpcs:enable
		$sure = is_string( $token ) && ( hash_equals( self::token( $path ), $token ) || hash_equals( self::token( $path, 1 ), $token ) );
		try {
			$sure = $sure || current_user_can( 'manage_options' );
		} catch ( \Throwable ) {
			// The same code can also break this question.
			$sure = false;
		}
		if ( $sure ) {
			self::stop( $ids, $error );
			return;
		}
		// Anyone could make it fail on purpose with odd data. It only stops if a clean visit to the home page fails too.
		if ( get_transient( 'wob_code_check' ) ) {
			return;
		}
		set_transient( 'wob_code_check', 1, MINUTE_IN_SECONDS );
		self::note( $ids, $error );
		if ( ! self::visit( is_admin() ? 'admin' : 'site' ) && $plain ) {
			// Some servers cannot visit themselves, but this visit was already a clean one.
			self::stop( $ids, $error );
		}
	}

	/**
	 * Deletes a snippet.
	 *
	 * @param int $id Entry.
	 */
	public static function trash( int $id ): void {
		if ( self::TYPE === get_post_type( $id ) ) {
			wp_trash_post( $id );
			self::refresh();
		}
	}

	/**
	 * Writes again the list of what runs.
	 */
	public static function refresh(): void {
		$list = array();
		foreach ( self::all() as $snippet ) {
			if ( $snippet['active'] ) {
				$list[] = array_intersect_key( $snippet, array_flip( array( 'id', 'kind', 'place', 'include', 'code' ) ) );
			}
		}
		update_option( self::OPTION, $list, true );
	}

	/**
	 * Turns off snippets that broke the site.
	 *
	 * @param int[]  $ids   Snippets.
	 * @param string $error Message of PHP.
	 */
	private static function stop( array $ids, string $error ): void {
		self::note( $ids, $error );
		global $wpdb;
		foreach ( $ids as $id ) {
			// Without hooks: the site is failing right now.
			$wpdb->update( $wpdb->posts, array( 'post_status' => 'draft' ), array( 'ID' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			wp_cache_delete( $id, 'posts' );
		}
		update_option( self::OPTION, array_values( array_filter( (array) get_option( self::OPTION ), static fn( $one ): bool => ! in_array( $one['id'] ?? 0, $ids, true ) ) ), true );
	}

	/**
	 * Writes an error in its snippets, for the screen of the code.
	 *
	 * @param int[]  $ids   Snippets.
	 * @param string $error Message of PHP.
	 */
	private static function note( array $ids, string $error ): void {
		foreach ( $ids as $id ) {
			$meta          = (array) get_post_meta( $id, '_wob_snippet', true );
			$meta['error'] = $error;
			update_post_meta( $id, '_wob_snippet', wp_slash( $meta ) );
		}
	}

	/**
	 * Our own screens never run PHP snippets, so there is always a place to turn them off. Only for who can do it.
	 */
	private static function is_refuge(): bool {
		// phpcs:disable WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput -- They are only compared.
		$page  = $_GET['page'] ?? '';
		$route = $_GET['rest_route'] ?? wp_parse_url( (string) ( $_SERVER['REQUEST_URI'] ?? '' ), PHP_URL_PATH );
		// phpcs:enable
		return ( ( is_admin() && is_string( $page ) && str_starts_with( $page, 'wob' ) ) || str_contains( is_string( $route ) ? $route : '', 'wp-abilities/v1/abilities/wob/' ) ) && current_user_can( 'manage_options' );
	}

	/**
	 * Runs the PHP ones.
	 *
	 * @param array[] $snippets Snippets.
	 */
	private static function run( array $snippets ): void {
		$running = 0;
		register_shutdown_function(
			static function () use ( &$running, $snippets ): void {
				/**
				 * PHP can stop in the middle of one.
				 *
				 * @var int $running
				 */
				$error = error_get_last();
				$fatal = $error && in_array( $error['type'], array( E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR, E_RECOVERABLE_ERROR ), true );
				// Later, inside a hook, PHP does not say which snippet it was: then all of them stop.
				if ( $fatal && ( $running || str_contains( $error['file'], __FILE__ . '(' ) || str_contains( $error['message'], __FILE__ . '(' ) ) ) {
					self::failed( $running ? array( $running ) : wp_list_pluck( $snippets, 'id' ), $error['message'] );
				}
			}
		);
		foreach ( $snippets as $snippet ) {
			$running = (int) $snippet['id'];
			try {
				( static function ( string $code ): void {
					eval( $code ); // phpcs:ignore Squiz.PHP.Eval -- This is what the person turned on, and each piece needed approval.
				} )( self::bare( $snippet['code'] ) );
			} catch ( \Throwable $error ) {
				self::failed( array( $running ), $error->getMessage() );
			}
			$running = 0;
		}
	}

	/**
	 * Prints the ones of a place.
	 *
	 * @param array[] $snippets Snippets.
	 * @param string  $place    Place.
	 */
	private static function output( array $snippets, string $place ): void {
		foreach ( $snippets as $snippet ) {
			if ( $snippet['place'] !== $place || ! Templates::fits( array( 'include' => $snippet['include'] ) ) ) {
				continue;
			}
			// phpcs:disable WordPress.Security.EscapeOutput -- It is code on purpose.
			echo match ( $snippet['kind'] ) {
				'js'    => '<script>' . str_ireplace( '</script', '<\/script', $snippet['code'] ) . "</script>\n",
				'css'   => '<style>' . str_ireplace( '</style', '', $snippet['code'] ) . "</style>\n",
				default => $snippet['code'] . "\n",
			};
			// phpcs:enable
		}
	}

	/**
	 * Starts what is turned on.
	 */
	public static function boot(): void {
		add_action(
			'init',
			static function (): void {
				register_post_type(
					self::TYPE,
					array(
						'label'           => __( 'Code', 'wp-open-builder' ),
						'public'          => false,
						'supports'        => array( 'title', 'editor', 'revisions' ),
						'capability_type' => array( 'wob_snippet', 'wob_snippets' ),
						'map_meta_cap'    => true,
						'can_export'      => false,
					)
				);
			},
			5
		);
		if ( ! self::is_on() ) {
			return;
		}
		$snippets = array_filter( (array) get_option( self::OPTION, array() ), 'is_array' );
		$php      = array_filter( $snippets, static fn( array $one ): bool => 'php' === $one['kind'] && ( 'everywhere' === $one['place'] || ( 'admin' === $one['place'] ) === is_admin() ) );
		if ( $php ) {
			add_action(
				'plugins_loaded',
				static function () use ( $php ): void {
					if ( ! self::is_refuge() ) {
						self::run( $php );
					}
				},
				20
			);
		}
		$rest = array_filter( $snippets, static fn( array $one ): bool => 'php' !== $one['kind'] );
		if ( $rest ) {
			add_action( 'wp_head', static fn() => self::output( $rest, 'head' ), 99 );
			add_action( 'wp_body_open', static fn() => self::output( $rest, 'body' ), 1 );
			add_action( 'wp_footer', static fn() => self::output( $rest, 'footer' ), 99 );
		}
	}
}
