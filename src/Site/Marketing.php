<?php
/**
 * Email marketing services.
 *
 * @package WPOpenBuilder
 */

namespace WPOpenBuilder\Site;

/**
 * One entry per service. Another plugin can add its own with the "wob_marketing_providers" filter.
 */
final class Marketing {

	/** Where the keys are. The AI and the REST API never read this option. */
	private const OPTION = 'wob_keys';

	/**
	 * Services: name, what they ask for, and how to subscribe someone.
	 *
	 * @return array<string, array{label: string, fields: array<string, string>, send: callable}>
	 */
	public static function providers(): array {
		$key       = __( 'API key', 'wp-open-builder' );
		$providers = array(
			'mailchimp'      => array(
				'label'  => 'Mailchimp',
				'fields' => array( 'key' => $key ),
				'send'   => static fn( array $keys, string $list, string $email, string $name ): array => array(
					array(
						'PUT',
						'https://' . sanitize_key( substr( (string) strrchr( $keys['key'], '-' ), 1 ) ) . '.api.mailchimp.com/3.0/lists/' . rawurlencode( $list ) . '/members/' . md5( strtolower( $email ) ),
						array( 'Authorization' => 'Basic ' . base64_encode( 'wob:' . $keys['key'] ) ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
						array(
							'email_address' => $email,
							'status_if_new' => 'subscribed',
							'merge_fields'  => (object) array_filter( array( 'FNAME' => $name ) ),
						),
					),
				),
			),
			'mailerlite'     => array(
				'label'  => 'MailerLite',
				'fields' => array( 'key' => $key ),
				'send'   => static fn( array $keys, string $list, string $email, string $name ): array => array(
					array(
						'POST',
						'https://connect.mailerlite.com/api/subscribers',
						array( 'Authorization' => 'Bearer ' . $keys['key'] ),
						array(
							'email'  => $email,
							'fields' => (object) array_filter( array( 'name' => $name ) ),
							'groups' => array_filter( array( $list ) ),
						),
					),
				),
			),
			'brevo'          => array(
				'label'  => 'Brevo',
				'fields' => array( 'key' => $key ),
				'send'   => static fn( array $keys, string $list, string $email, string $name ): array => array(
					array(
						'POST',
						'https://api.brevo.com/v3/contacts',
						array( 'api-key' => $keys['key'] ),
						array(
							'email'         => $email,
							'attributes'    => (object) array_filter( array( 'FIRSTNAME' => $name ) ),
							'listIds'       => array_filter( array( (int) $list ) ),
							'updateEnabled' => true,
						),
					),
				),
			),
			'kit'            => array(
				'label'  => 'Kit (ConvertKit)',
				'fields' => array( 'key' => $key ),
				'send'   => static fn( array $keys, string $list, string $email, string $name ): array => array(
					array(
						'POST',
						'https://api.kit.com/v4/subscribers',
						array( 'X-Kit-Api-Key' => $keys['key'] ),
						array_filter(
							array(
								'email_address' => $email,
								'first_name'    => $name,
							)
						),
					),
					array( 'POST', 'https://api.kit.com/v4/forms/' . rawurlencode( $list ) . '/subscribers', array( 'X-Kit-Api-Key' => $keys['key'] ), array( 'email_address' => $email ) ),
				),
			),
			'activecampaign' => array(
				'label'  => 'ActiveCampaign',
				'fields' => array(
					'url' => __( 'Address of your account', 'wp-open-builder' ),
					'key' => $key,
				),
				'send'   => static fn( array $keys, string $list, string $email, string $name ): array => array(
					array(
						'POST',
						untrailingslashit( $keys['url'] ) . '/api/3/contact/sync',
						array( 'Api-Token' => $keys['key'] ),
						array(
							'contact' => array_filter(
								array(
									'email'     => $email,
									'firstName' => $name,
								)
							),
						),
					),
					// The second one needs the number that the first one answers.
					static fn( array $answer ): array => array(
						'POST',
						untrailingslashit( $keys['url'] ) . '/api/3/contactLists',
						array( 'Api-Token' => $keys['key'] ),
						array(
							'contactList' => array(
								'list'    => $list,
								'contact' => $answer['contact']['id'] ?? 0,
								'status'  => 1,
							),
						),
					),
				),
			),
		);
		/**
		 * Adds email marketing services.
		 *
		 * @param array $providers Services by id.
		 */
		return (array) apply_filters( 'wob_marketing_providers', $providers ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
	}

	/**
	 * Which services have their keys. Never returns a key.
	 */
	public static function status(): array {
		$keys = (array) get_option( self::OPTION, array() );
		$out  = array();
		foreach ( self::providers() as $id => $provider ) {
			$out[] = array(
				'id'     => $id,
				'label'  => $provider['label'],
				'fields' => $provider['fields'],
				'ready'  => ! array_diff_key( $provider['fields'], array_filter( (array) ( $keys[ $id ] ?? array() ) ) ),
			);
		}
		return $out;
	}

	/**
	 * Saves the keys of a service, or forgets them.
	 *
	 * @param string $id     Service.
	 * @param array  $values Keys. Empty to forget.
	 */
	public static function connect( string $id, array $values ): void {
		$keys     = (array) get_option( self::OPTION, array() );
		$provider = self::providers()[ $id ] ?? null;
		unset( $keys[ $id ] );
		if ( $provider && $values ) {
			$keys[ $id ] = array_map( static fn( $value ): string => sanitize_text_field( (string) $value ), array_intersect_key( $values, $provider['fields'] ) );
		}
		update_option( self::OPTION, $keys, false );
	}

	/**
	 * Subscribes someone.
	 *
	 * @param string $id     Service.
	 * @param string $list   List, group, audience or form of that service.
	 * @param string $email  Email.
	 * @param array  $values Every answer of the form.
	 */
	public static function subscribe( string $id, string $list, string $email, array $values ): true|\WP_Error {
		$provider = self::providers()[ $id ] ?? null;
		$keys     = (array) ( ( (array) get_option( self::OPTION, array() ) )[ $id ] ?? array() );
		if ( ! $provider || ! $keys ) {
			/* translators: %s: name of the service. */
			return new \WP_Error( 'not_connected', sprintf( __( '%s is not connected.', 'wp-open-builder' ), $provider['label'] ?? $id ) );
		}
		$name   = $values['name'] ?? $values['first_name'] ?? $values['nombre'] ?? '';
		$answer = array();
		foreach ( $provider['send']( $keys, $list, $email, $name ) as $call ) {
			[ $method, $url, $headers, $body ] = is_callable( $call ) ? $call( $answer ) : $call;
			$response                          = wp_safe_remote_request(
				$url,
				array(
					'method'      => $method,
					'timeout'     => 8,
					'redirection' => 0,
					'headers'     => $headers + array(
						'Content-Type' => 'application/json',
						'Accept'       => 'application/json',
					),
					'body'        => (string) wp_json_encode( $body ),
				)
			);
			$code = (int) wp_remote_retrieve_response_code( $response );
			if ( is_wp_error( $response ) || $code < 200 || $code >= 300 ) {
				/* translators: 1: name of the service, 2: number of the error. */
				return new \WP_Error( 'provider_error', sprintf( __( '%1$s did not accept the contact (%2$s).', 'wp-open-builder' ), $provider['label'], is_wp_error( $response ) ? $response->get_error_message() : $code ) );
			}
			$answer = (array) json_decode( wp_remote_retrieve_body( $response ), true );
		}
		return true;
	}
}
