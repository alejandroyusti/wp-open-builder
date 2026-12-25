<?php
/**
 * Lets Claude, ChatGPT and other programs connect with a link and a button.
 *
 * @package WPOpenBuilder
 */

namespace WPOpenBuilder\Ai;

use WPOpenBuilder\Access;
use WPOpenBuilder\Settings;
use WPOpenBuilder\Site\Forms;
use WPOpenBuilder\Vendor\League\OAuth2\Server\AuthorizationServer;
use WPOpenBuilder\Vendor\League\OAuth2\Server\Entities\UserEntityInterface;
use WPOpenBuilder\Vendor\League\OAuth2\Server\Exception\OAuthServerException;
use WPOpenBuilder\Vendor\League\OAuth2\Server\Grant\AuthCodeGrant;
use WPOpenBuilder\Vendor\League\OAuth2\Server\Grant\RefreshTokenGrant;
use WPOpenBuilder\Vendor\Nyholm\Psr7\Response;
use WPOpenBuilder\Vendor\Nyholm\Psr7\ServerRequest;

/**
 * OAuth 2.1 as MCP asks for it. The protocol is in league/oauth2-server; here are the addresses and the screen.
 */
final class OAuth {

	private const PATH = 'wob-connect/';

	/** Choices for how long a connection lasts, in days. */
	public const DAYS = array( 30, 90, 365, 0 );

	/**
	 * Listens to its own addresses, before WordPress looks for a page.
	 */
	public static function boot(): void {
		add_action(
			'init',
			static function (): void {
				$path = self::path();
				if ( '' === $path || ! Settings::get( 'ai_enabled' ) ) {
					return;
				}
				$method = sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ?? 'GET' ) );
				if ( 'OPTIONS' === $method ) {
					self::json( array() );
				}
				match ( $path ) {
					'resource'  => self::json( self::resource() ),
					'server'    => self::json( self::metadata() ),
					'authorize' => self::authorize( $method ),
					'token'     => 'POST' === $method ? self::token() : self::json( array( 'error' => 'invalid_request' ), 405 ),
					'register'  => 'POST' === $method ? self::register() : self::json( array( 'error' => 'invalid_request' ), 405 ),
					default     => null,
				};
			},
			20
		);
	}

	/**
	 * Which of our addresses was asked for, or an empty string.
	 */
	private static function path(): string {
		$asked = (string) wp_parse_url( esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ?? '' ) ), PHP_URL_PATH );
		$base  = (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH );
		$known = array(
			$base . self::PATH . 'authorize' => 'authorize',
			$base . self::PATH . 'token'     => 'token',
			$base . self::PATH . 'register'  => 'register',
		);
		// The standard puts these in the root of the domain. A site in a folder only controls its folder, and programs look there too.
		$folder = untrailingslashit( $base );
		$route  = (string) wp_parse_url( Server::url(), PHP_URL_PATH );
		foreach ( array_unique( array( '', $folder ) ) as $root ) {
			$known[ $root . '/.well-known/oauth-protected-resource' ] = 'resource';
			$known[ $root . '/.well-known/oauth-protected-resource' . $route ] = 'resource';
			foreach ( array( 'oauth-authorization-server', 'openid-configuration' ) as $name ) {
				$known[ "$root/.well-known/$name" ]        = 'server';
				$known[ "$root/.well-known/$name$folder" ] = 'server';
			}
		}
		return $known[ untrailingslashit( $asked ) ] ?? '';
	}

	/**
	 * Name of this server in the protocol.
	 */
	public static function issuer(): string {
		return untrailingslashit( home_url() );
	}

	/**
	 * Address that tells which server gives permission. RFC 9728.
	 */
	public static function resource_url(): string {
		return home_url( '/.well-known/oauth-protected-resource' );
	}

	/**
	 * What the MCP address is and who gives permission for it.
	 */
	private static function resource(): array {
		return array(
			'resource'                 => Server::url(),
			'authorization_servers'    => array( self::issuer() ),
			'scopes_supported'         => array( OAuthStore::SCOPE ),
			'bearer_methods_supported' => array( 'header' ),
			'resource_name'            => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
		);
	}

	/**
	 * What this server can do. RFC 8414.
	 */
	private static function metadata(): array {
		return array(
			'issuer'                                         => self::issuer(),
			'authorization_endpoint'                         => home_url( self::PATH . 'authorize' ),
			'token_endpoint'                                 => home_url( self::PATH . 'token' ),
			'registration_endpoint'                          => home_url( self::PATH . 'register' ),
			'scopes_supported'                               => array( OAuthStore::SCOPE ),
			'response_types_supported'                       => array( 'code' ),
			'grant_types_supported'                          => array( 'authorization_code', 'refresh_token' ),
			'token_endpoint_auth_methods_supported'          => array( 'none' ),
			'code_challenge_methods_supported'               => array( 'S256' ),
			'authorization_response_iss_parameter_supported' => true,
			'client_id_metadata_document_supported'          => true,
		);
	}

	/**
	 * The library, ready to use.
	 */
	private static function library(): AuthorizationServer {
		$store   = new OAuthStore();
		$library = new AuthorizationServer( $store, $store, $store, OAuthStore::no_key(), hash_hmac( 'sha256', 'wob-oauth', wp_salt( 'auth' ) ) );
		$code    = new AuthCodeGrant( $store, $store, new \DateInterval( 'PT5M' ) );
		$refresh = new RefreshTokenGrant( $store );
		$code->setRefreshTokenTTL( new \DateInterval( 'P60D' ) );
		$refresh->setRefreshTokenTTL( new \DateInterval( 'P60D' ) );
		$library->setDefaultScope( OAuthStore::SCOPE );
		$library->enableGrantType( $code, new \DateInterval( 'PT1H' ) );
		$library->enableGrantType( $refresh, new \DateInterval( 'PT1H' ) );
		return $library;
	}

	/**
	 * Answers with JSON.
	 *
	 * @param array $data   Data.
	 * @param int   $status HTTP status.
	 */
	private static function json( array $data, int $status = 200 ): never {
		nocache_headers();
		status_header( $status );
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Cache-Control: no-store' );
		// Everything here is public or needs a code that only the program has.
		header( 'Access-Control-Allow-Origin: *' );
		header( 'Access-Control-Allow-Headers: Content-Type, MCP-Protocol-Version' );
		echo wp_json_encode( $data, JSON_UNESCAPED_SLASHES );
		exit;
	}

	/**
	 * Registers a program.
	 */
	private static function register(): never {
		if ( ! Forms::allowed( 'register', 20 ) ) {
			self::json( array( 'error' => 'temporarily_unavailable' ), 429 );
		}
		$data   = json_decode( (string) file_get_contents( 'php://input', false, null, 0, 20 * KB_IN_BYTES ), true );
		$answer = Clients::register( is_array( $data ) ? $data : array() );
		if ( is_wp_error( $answer ) ) {
			self::json(
				array(
					'error'             => $answer->get_error_code(),
					'error_description' => $answer->get_error_message(),
				),
				400
			);
		}
		self::json( $answer, 201 );
	}

	/**
	 * Exchanges a code, or renews a credential.
	 */
	private static function token(): never {
		// phpcs:ignore WordPress.Security.NonceVerification -- Programs do not have a session. The code is the proof.
		$input = array_filter( wp_unslash( $_POST ), 'is_string' );
		if ( ! Forms::allowed( 'token', 120 ) ) {
			self::json( array( 'error' => 'temporarily_unavailable' ), 429 );
		}
		try {
			self::check_resource( $input );
			$request  = ( new ServerRequest( 'POST', home_url( self::PATH . 'token' ) ) )->withParsedBody( $input );
			$response = self::library()->respondToAccessTokenRequest( $request, new Response() );
			self::json( array( 'scope' => OAuthStore::SCOPE ) + (array) json_decode( (string) $response->getBody(), true ) );
		} catch ( OAuthServerException $problem ) {
			self::json( $problem->getPayload(), $problem->getHttpStatusCode() );
		} catch ( \Throwable $problem ) {
			self::json( array( 'error' => 'server_error' ), 500 );
		}
	}

	/**
	 * A credential for this site is not asked for in the name of another one. RFC 8707.
	 *
	 * @param array $input Parameters.
	 * @throws OAuthServerException If it is for another site.
	 */
	private static function check_resource( array $input ): void {
		$given = $input['resource'] ?? '';
		if ( '' !== $given && ! in_array( untrailingslashit( $given ), array( untrailingslashit( Server::url() ), self::issuer() ), true ) ) {
			throw new OAuthServerException( 'The resource is another site.', 0, 'invalid_target' );
		}
	}

	/**
	 * Shows the screen where a person decides, and receives the decision.
	 *
	 * @param string $method HTTP method.
	 */
	private static function authorize( string $method ): never {
		nocache_headers();
		header( 'X-Frame-Options: DENY' );
		header( "Content-Security-Policy: frame-ancestors 'none'; base-uri 'none'; script-src 'none'" );
		header( 'Referrer-Policy: no-referrer' );
		$query = array_filter( wp_unslash( $_GET ), 'is_string' ); // phpcs:ignore WordPress.Security.NonceVerification
		// A credential never gives permission, not even to itself.
		if ( Connection::current() ) {
			Consent::error( __( 'Only a person can do this, from the WordPress dashboard.', 'wp-open-builder' ) );
		}
		if ( ! is_user_logged_in() ) {
			wp_safe_redirect( wp_login_url( add_query_arg( array_map( 'rawurlencode', $query ), home_url( self::PATH . 'authorize' ) ) ) );
			exit;
		}
		$library = self::library();
		try {
			if ( 'S256' !== ( $query['code_challenge_method'] ?? '' ) ) {
				throw OAuthServerException::invalidRequest( 'code_challenge_method', 'Use S256.' );
			}
			self::check_resource( $query );
			$asked = $library->validateAuthorizationRequest( ( new ServerRequest( 'GET', home_url( self::PATH . 'authorize' ) ) )->withQueryParams( $query ) );
		} catch ( OAuthServerException $problem ) {
			// It is not sent back to the program: until here nobody checked that the address is really from it.
			Consent::error( $problem->getMessage() . ' ' . $problem->getHint() );
		}
		if ( ! current_user_can( 'edit_posts' ) || 'none' === Access::mode() ) {
			Consent::error( __( 'Your user does not have permission to use the builder, so an AI cannot use it in your name.', 'wp-open-builder' ) );
		}
		if ( Shields::is_paused() ) {
			Consent::error( __( 'An administrator paused every AI connection.', 'wp-open-builder' ) );
		}
		$client   = $asked->getClient();
		$redirect = (string) ( $asked->getRedirectUri() ?? ( (array) $client->getRedirectUri() )[0] );
		$problem  = '';
		if ( 'POST' === $method ) {
			check_admin_referer( 'wob-connect-' . md5( (string) wp_json_encode( $query ) ) );
			$level    = sanitize_key( $_POST['level'] ?? '' );
			$days     = (int) ( $_POST['days'] ?? 90 );
			$approved = isset( $_POST['allow'] );
			if ( $approved && ! in_array( $level, self::levels(), true ) ) {
				$problem = __( 'Choose what it can do.', 'wp-open-builder' );
			} else {
				if ( $approved ) {
					$id = Connection::create( get_current_user_id(), $client->getIdentifier(), $client->getName(), 'oauth', $level, in_array( $days, self::DAYS, true ) ? $days : 90 );
					$asked->setUser( self::user( $id ) );
				} else {
					$asked->setUser( self::user( 0 ) );
				}
				$asked->setAuthorizationApproved( $approved );
				try {
					$target = $library->completeAuthorizationRequest( $asked, new Response() )->getHeaderLine( 'Location' );
				} catch ( OAuthServerException $refused ) {
					$target = $refused->generateHttpResponse( new Response() )->getHeaderLine( 'Location' );
				}
				// The program can check that the answer comes from this site and not from another one. RFC 9207.
				wp_redirect( add_query_arg( 'iss', rawurlencode( self::issuer() ), $target ) ); // phpcs:ignore WordPress.Security.SafeRedirect -- Checked against the ones that the program registered.
				exit;
			}
		}
		Consent::show( $client->getName(), $redirect, 'wob-connect-' . md5( (string) wp_json_encode( $query ) ), self::levels(), $problem );
	}

	/**
	 * Levels that the current user can give: never more than what they can do.
	 *
	 * @return string[]
	 */
	public static function levels(): array {
		return array_keys(
			array_filter(
				array(
					'read'    => true,
					'draft'   => true,
					'publish' => current_user_can( 'publish_posts' ),
					'admin'   => current_user_can( 'manage_options' ),
				)
			)
		);
	}

	/**
	 * Who gives permission, for the library: the connection.
	 *
	 * @param int $id Connection.
	 */
	private static function user( int $id ): UserEntityInterface {
		return new class( (string) $id ) implements UserEntityInterface {
			// phpcs:disable
			public function __construct( private readonly string $id ) {}
			public function getIdentifier(): string { return $this->id ?: '0'; }
			// phpcs:enable
		};
	}
}
