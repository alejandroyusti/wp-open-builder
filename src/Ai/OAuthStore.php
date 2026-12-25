<?php
/**
 * Joins the OAuth library with the tables of the plugin.
 *
 * @package WPOpenBuilder
 */

namespace WPOpenBuilder\Ai;

use WPOpenBuilder\Vendor\League\OAuth2\Server\CryptKeyInterface;
use WPOpenBuilder\Vendor\League\OAuth2\Server\Entities\AccessTokenEntityInterface;
use WPOpenBuilder\Vendor\League\OAuth2\Server\Entities\AuthCodeEntityInterface;
use WPOpenBuilder\Vendor\League\OAuth2\Server\Entities\ClientEntityInterface;
use WPOpenBuilder\Vendor\League\OAuth2\Server\Entities\RefreshTokenEntityInterface;
use WPOpenBuilder\Vendor\League\OAuth2\Server\Entities\ScopeEntityInterface;
use WPOpenBuilder\Vendor\League\OAuth2\Server\Entities\Traits\AuthCodeTrait;
use WPOpenBuilder\Vendor\League\OAuth2\Server\Entities\Traits\ClientTrait;
use WPOpenBuilder\Vendor\League\OAuth2\Server\Entities\Traits\EntityTrait;
use WPOpenBuilder\Vendor\League\OAuth2\Server\Entities\Traits\RefreshTokenTrait;
use WPOpenBuilder\Vendor\League\OAuth2\Server\Entities\Traits\ScopeTrait;
use WPOpenBuilder\Vendor\League\OAuth2\Server\Entities\Traits\TokenEntityTrait;
use WPOpenBuilder\Vendor\League\OAuth2\Server\Repositories\AccessTokenRepositoryInterface;
use WPOpenBuilder\Vendor\League\OAuth2\Server\Repositories\AuthCodeRepositoryInterface;
use WPOpenBuilder\Vendor\League\OAuth2\Server\Repositories\ClientRepositoryInterface;
use WPOpenBuilder\Vendor\League\OAuth2\Server\Repositories\RefreshTokenRepositoryInterface;
use WPOpenBuilder\Vendor\League\OAuth2\Server\Repositories\ScopeRepositoryInterface;

/**
 * For the library, the "user" of a credential is the connection. The connection knows its WordPress user.
 */
final class OAuthStore implements AccessTokenRepositoryInterface, AuthCodeRepositoryInterface, ClientRepositoryInterface, RefreshTokenRepositoryInterface, ScopeRepositoryInterface {

	/** The only scope. How much it can do is chosen by the person, not by the program. */
	public const SCOPE = 'mcp';

	/** A program that lost the answer can repeat the renewal during these seconds. */
	private const SECOND_CHANCE = 30;

	/**
	 * The library signs its credentials. Ours are random and are looked up, so there is no key.
	 */
	public static function no_key(): CryptKeyInterface {
		return new class() implements CryptKeyInterface {
			// phpcs:disable
			public function getKeyPath(): string { return ''; }
			public function getPassPhrase(): ?string { return null; }
			public function getKeyContents(): string { return ''; }
			// phpcs:enable
		};
	}

	/**
	 * Uses up a credential of one use.
	 *
	 * @param string $id    Credential.
	 * @param string $kind  code or refresh.
	 * @param int    $grace Seconds in which a second use is accepted.
	 * @return bool Whether it was already used or does not exist.
	 */
	private static function was_used( string $id, string $kind, int $grace = 0 ): bool {
		if ( Tokens::revoke( $id, $kind ) ) {
			return false;
		}
		$row = Tokens::find( $id, $kind );
		if ( $row && $grace && (int) $row['revoked'] >= time() - $grace ) {
			return false;
		}
		// Someone else has a copy: nobody keeps it.
		if ( $row ) {
			Tokens::revoke_all( (int) $row['connection_id'] );
		}
		return true;
	}

	// phpcs:disable Generic.Commenting.DocComment, Squiz.Commenting, WordPress.NamingConventions.ValidFunctionName, WordPress.NamingConventions.ValidVariableName -- Names and meaning come from the interfaces.

	public function getClientEntity( string $clientIdentifier ): ?ClientEntityInterface {
		$client = Clients::find( $clientIdentifier );
		return $client ? new class( $client ) implements ClientEntityInterface {
			use ClientTrait;
			use EntityTrait;

			public function __construct( array $client ) {
				$this->identifier  = $client['id'];
				$this->name        = $client['name'];
				$this->redirectUri = $client['redirect_uris'];
			}
		} : null;
	}

	public function validateClient( string $clientIdentifier, ?string $clientSecret, ?string $grantType ): bool {
		return null !== Clients::find( $clientIdentifier );
	}

	public function getScopeEntityByIdentifier( string $identifier ): ScopeEntityInterface {
		$scope = new class() implements ScopeEntityInterface {
			use EntityTrait;
			use ScopeTrait;
		};
		$scope->setIdentifier( '' === $identifier ? self::SCOPE : $identifier );
		return $scope;
	}

	public function finalizeScopes( array $scopes, string $grantType, ClientEntityInterface $clientEntity, ?string $userIdentifier = null, ?string $authCodeId = null ): array {
		return array( $this->getScopeEntityByIdentifier( self::SCOPE ) );
	}

	public function getNewAuthCode(): AuthCodeEntityInterface {
		return new class() implements AuthCodeEntityInterface {
			use AuthCodeTrait;
			use EntityTrait;
			use TokenEntityTrait;
		};
	}

	public function persistNewAuthCode( AuthCodeEntityInterface $authCodeEntity ): void {
		Tokens::store( $authCodeEntity->getIdentifier(), 'code', (int) $authCodeEntity->getUserIdentifier(), $authCodeEntity->getExpiryDateTime()->getTimestamp() );
	}

	public function revokeAuthCode( string $codeId ): void {}

	public function isAuthCodeRevoked( string $codeId ): bool {
		return self::was_used( $codeId, 'code' );
	}

	public function getNewToken( ClientEntityInterface $clientEntity, array $scopes, ?string $userIdentifier = null ): AccessTokenEntityInterface {
		$token = new class() implements AccessTokenEntityInterface {
			use EntityTrait;
			use TokenEntityTrait;

			public function setPrivateKey( CryptKeyInterface $privateKey ): void {}

			public function toString(): string {
				return Tokens::PREFIX . $this->getIdentifier();
			}
		};
		$token->setClient( $clientEntity );
		$token->setUserIdentifier( $userIdentifier ?: '0' ); // phpcs:ignore Universal.Operators.DisallowShortTernary
		foreach ( $scopes as $scope ) {
			$token->addScope( $scope );
		}
		return $token;
	}

	public function persistNewAccessToken( AccessTokenEntityInterface $accessTokenEntity ): void {
		Tokens::store( $accessTokenEntity->getIdentifier(), 'access', (int) $accessTokenEntity->getUserIdentifier(), $accessTokenEntity->getExpiryDateTime()->getTimestamp() );
	}

	public function revokeAccessToken( string $tokenId ): void {
		Tokens::revoke( $tokenId, 'access' );
	}

	public function isAccessTokenRevoked( string $tokenId ): bool {
		return 0 === Tokens::connection_of( $tokenId );
	}

	public function getNewRefreshToken(): RefreshTokenEntityInterface {
		return new class() implements RefreshTokenEntityInterface {
			use EntityTrait;
			use RefreshTokenTrait;
		};
	}

	public function persistNewRefreshToken( RefreshTokenEntityInterface $refreshTokenEntity ): void {
		Tokens::store( $refreshTokenEntity->getIdentifier(), 'refresh', (int) $refreshTokenEntity->getAccessToken()->getUserIdentifier(), $refreshTokenEntity->getExpiryDateTime()->getTimestamp() );
	}

	public function revokeRefreshToken( string $tokenId ): void {}

	public function isRefreshTokenRevoked( string $tokenId ): bool {
		$row        = Tokens::find( $tokenId, 'refresh' );
		$connection = Connection::find( (int) ( $row['connection_id'] ?? 0 ) );
		if ( ! $connection || 'revoked' === $connection->status || $connection->is_expired() ) {
			return true;
		}
		return self::was_used( $tokenId, 'refresh', self::SECOND_CHANCE );
	}
}
