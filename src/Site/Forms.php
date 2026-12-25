<?php
/**
 * Forms: drawing, checking, saving and sending.
 *
 * @package WPOpenBuilder
 */

namespace WPOpenBuilder\Site;

use WPOpenBuilder\Document\Store;
use WPOpenBuilder\Document\Tree;
use WPOpenBuilder\Elements\Element;
use WPOpenBuilder\Install;
use WPOpenBuilder\Net;

/**
 * Where the data goes is read from the stored document, never from the browser.
 */
final class Forms {

	private const FIELD    = array(
		'type'     => 'text',
		'label'    => '',
		'id'       => '',
		'options'  => '',
		'required' => false,
		'showIf'   => '',
		'value'    => '',
		'accept'   => '',
	);
	private const MAX_FILE = 10 * MB_IN_BYTES;

	/**
	 * Connects the route that receives forms, and the tools for personal data.
	 */
	public static function boot(): void {
		add_action(
			'rest_api_init',
			static function (): void {
				register_rest_route(
					'wob/v1',
					'/form',
					array(
						'methods'             => 'POST',
						'callback'            => array( self::class, 'receive' ),
						// Forms are for visitors without an account. The checks are inside.
						'permission_callback' => '__return_true',
					)
				);
			}
		);
		add_action( 'admin_post_wob_file', array( self::class, 'download' ) );
		add_action( 'wob_forget_files', array( self::class, 'forget_files' ) );
		add_filter(
			'wp_privacy_personal_data_exporters',
			static fn( array $tools ): array => $tools + array(
				'wob-forms' => array(
					'exporter_friendly_name' => __( 'Form submissions', 'wp-open-builder' ),
					'callback'               => array( self::class, 'export' ),
				),
			)
		);
		add_filter(
			'wp_privacy_personal_data_erasers',
			static fn( array $tools ): array => $tools + array(
				'wob-forms' => array(
					'eraser_friendly_name' => __( 'Form submissions', 'wp-open-builder' ),
					'callback'             => array( self::class, 'erase' ),
				),
			)
		);
	}

	/**
	 * Fields of a form, complete and with a unique name each.
	 *
	 * @param array $form Attributes of the element.
	 */
	public static function fields( array $form ): array {
		$used = array();
		$out  = array();
		foreach ( $form['fields'] ?? array() as $i => $field ) {
			$field = array_merge( self::FIELD, array_filter( (array) $field, static fn( $value ): bool => null !== $value ) );
			$name  = sanitize_key( '' === $field['id'] ? remove_accents( wp_strip_all_tags( $field['label'] ) ) : $field['id'] );
			$name  = '' === $name || isset( $used[ $name ] ) ? $name . 'f' . $i : $name;

			$used[ $name ]   = true;
			$field['name']   = $name;
			$field['choices'] = array_values( array_filter( array_map( 'trim', explode( "\n", $field['options'] ) ), static fn( string $choice ): bool => '' !== $choice ) );
			$out[]           = $field;
		}
		return $out;
	}

	/**
	 * Draws a form.
	 *
	 * @param Element $el Element.
	 */
	public static function draw( Element $el ): string {
		$fields = self::fields( $el->attrs );
		if ( ! $fields ) {
			return '';
		}
		// phpcs:ignore WordPress.Security.NonceVerification
		$result = isset( $_GET['wob-form'], $_GET['wob-result'] ) && $_GET['wob-form'] === $el->id ? sanitize_key( wp_unslash( $_GET['wob-result'] ) ) : '';
		if ( 'ok' === $result ) {
			return '<div' . $el->attrs() . '><p class="wob-form-message" role="status">' . nl2br( $el->text( 'success' ) ) . '</p></div>';
		}
		$steps = array( '' );
		foreach ( $fields as $i => $field ) {
			if ( 'step' === $field['type'] ) {
				if ( $i ) {
					$steps[] = '';
				}
				$steps[ count( $steps ) - 1 ] .= '' === $field['label'] ? '' : '<h3 class="wob-field wob-heading">' . esc_html( $field['label'] ) . '</h3>';
			} else {
				$steps[ count( $steps ) - 1 ] .= self::field( $el, $field );
			}
		}
		$html = '';
		$last = count( $steps ) - 1;
		foreach ( $steps as $i => $step ) {
			$back  = $i ? '<button type="button" class="is-back" data-step="-1">' . esc_html__( 'Back', 'wp-open-builder' ) . '</button>' : '';
			$next  = $i < $last
				? '<button type="button" data-step="1">' . esc_html__( 'Next', 'wp-open-builder' ) . '</button>'
				: '<button type="submit"' . $el->editable( 'button' ) . '>' . ( '' === $el->attrs['button'] ? esc_html__( 'Send', 'wp-open-builder' ) : $el->text( 'button' ) ) . '</button>';
			$html .= $last ? '<div class="wob-step">' . $step . '<div class="wob-field wob-form-buttons"><span>' . $back . $next . '</span></div></div>' : $step . $next;
		}
		$el->script( 'form' );
		$error = '' === $result ? '' : '<p class="wob-form-message is-error" role="alert">' . esc_html( self::message( $result ) ) . '</p>';
		return '<div' . $el->attrs() . '><form method="post" enctype="multipart/form-data" action="' . esc_url( rest_url( 'wob/v1/form' ) ) . '">'
			. '<input type="hidden" name="wob_form" value="' . esc_attr( $el->context( 'document' ) . ':' . $el->id ) . '">'
			. '<label class="wob-trap" aria-hidden="true">' . esc_html__( 'Leave this empty', 'wp-open-builder' ) . '<input name="wob_website" tabindex="-1" autocomplete="off"></label>'
			. $html . $error . '</form></div>';
	}

	/**
	 * Draws one field.
	 *
	 * @param Element $el    Form.
	 * @param array   $field Field.
	 */
	private static function field( Element $el, array $field ): string {
		$id     = 'wob-' . $el->id . '-' . $field['name'];
		$type   = $field['type'];
		$name   = 'fields[' . $field['name'] . ']';
		$hidden = '' === $field['showIf'] ? '' : ' data-if="' . esc_attr( $field['showIf'] ) . '"';
		if ( 'hidden' === $type ) {
			return '<input type="hidden" name="' . esc_attr( $name ) . '" value="' . esc_attr( $field['value'] ) . '">';
		}
		$fill   = array(
			'text'  => array(
				'name'  => 'name',
				'names' => 'name',
			)[ $field['name'] ] ?? null,
			'email' => 'email',
			'tel'   => 'tel',
			'url'   => 'url',
		);
		$common = array(
			'id'               => $id,
			'name'             => $name,
			'required'         => (bool) $field['required'],
			'placeholder'      => empty( $field['placeholder'] ) ? null : $field['placeholder'],
			'autocomplete'     => $fill[ $type ] ?? null,
			'aria-describedby' => empty( $field['help'] ) ? null : $id . '-help',
		);
		$class  = 'wob-field is-' . sanitize_html_class( (string) ( $field['width'] ?? '100' ) );
		$star   = $field['required'] ? ' <span aria-hidden="true">*</span>' : '';
		$help   = empty( $field['help'] ) ? '' : '<small id="' . esc_attr( $id ) . '-help">' . esc_html( $field['help'] ) . '</small>';

		if ( in_array( $type, array( 'radio', 'checkboxes' ), true ) ) {
			$input = '';
			foreach ( $field['choices'] as $choice ) {
				$input .= '<label class="wob-choice"><input' . Element::write(
					array(
						'type'     => 'radio' === $type ? 'radio' : 'checkbox',
						'name'     => $name . ( 'radio' === $type ? '' : '[]' ),
						'value'    => $choice,
						'checked'  => $choice === $field['value'],
						'required' => 'radio' === $type && $field['required'],
					)
				) . '> ' . esc_html( $choice ) . '</label>';
			}
			return "<fieldset class=\"$class\"$hidden><legend>" . esc_html( $field['label'] ) . $star . '</legend>' . $input . $help . '</fieldset>';
		}
		if ( 'consent' === $type ) {
			unset( $common['placeholder'], $common['autocomplete'] );
			return "<div class=\"$class\"$hidden><label class=\"wob-choice\"><input type=\"checkbox\" value=\"1\"" . Element::write( $common ) . '> <span>' . $el->rich_text( $field['label'] ) . $star . '</span></label>' . $help . '</div>';
		}
		if ( 'textarea' === $type ) {
			$input = '<textarea rows="5"' . Element::write( $common ) . '>' . esc_textarea( $field['value'] ) . '</textarea>';
		} elseif ( 'select' === $type ) {
			$input = '<select' . Element::write( $common ) . '><option value="">' . esc_html( empty( $field['placeholder'] ) ? '—' : $field['placeholder'] ) . '</option>';
			foreach ( $field['choices'] as $choice ) {
				$input .= '<option' . selected( $choice, $field['value'], false ) . '>' . esc_html( $choice ) . '</option>';
			}
			$input .= '</select>';
		} else {
			$known = in_array( $type, array( 'email', 'tel', 'url', 'number', 'date', 'time', 'file' ), true ) ? $type : 'text';
			$input = '<input' . Element::write(
				array(
					'type'   => $known,
					'value'  => '' === $field['value'] || 'file' === $type ? null : $field['value'],
					'accept' => 'file' === $type ? implode( ',', array_map( static fn( string $ext ): string => '.' . $ext, array_keys( self::file_types( $field ) ) ) ) : null,
					'step'   => 'number' === $type ? 'any' : null,
				) + $common
			) . '>';
		}
		return "<div class=\"$class\"$hidden><label for=\"" . esc_attr( $id ) . '">' . esc_html( $field['label'] ) . $star . '</label>' . $input . $help . '</div>';
	}

	/**
	 * Files that a field accepts. Never something that a browser or the server could run.
	 *
	 * @param  array $field Field.
	 * @return array<string, string> Type by extension.
	 */
	private static function file_types( array $field ): array {
		$safe  = array(
			'pdf'  => 'application/pdf',
			'jpg'  => 'image/jpeg',
			'jpeg' => 'image/jpeg',
			'png'  => 'image/png',
			'webp' => 'image/webp',
			'heic' => 'image/heic',
			'doc'  => 'application/msword',
			'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
			'xls'  => 'application/vnd.ms-excel',
			'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
			'odt'  => 'application/vnd.oasis.opendocument.text',
			'txt'  => 'text/plain',
			'zip'  => 'application/zip',
		);
		$asked = array_filter( preg_split( '/[\s,.]+/', strtolower( $field['accept'] ) ) ?: array() );
		return $asked ? array_intersect_key( $safe, array_flip( $asked ) ) : array_slice( $safe, 0, 6 );
	}

	/**
	 * Text of a result.
	 *
	 * @param string $code Code.
	 */
	private static function message( string $code ): string {
		return match ( $code ) {
			'required' => __( 'Fill in the required fields.', 'wp-open-builder' ),
			'email'    => __( 'Check the email address.', 'wp-open-builder' ),
			'choice'   => __( 'Choose one of the options.', 'wp-open-builder' ),
			'file'     => __( 'That file cannot be sent. Check its type and that it is under 10 MB.', 'wp-open-builder' ),
			'limit'    => __( 'You sent this several times. Wait a few minutes and try again.', 'wp-open-builder' ),
			'gone'     => __( 'This form is no longer available. Reload the page.', 'wp-open-builder' ),
			default    => __( 'It could not be sent. Try again in a moment.', 'wp-open-builder' ),
		};
	}

	/**
	 * Counts the attempts of a visitor without storing the address.
	 *
	 * @param string $what What is being limited.
	 * @param int    $most Most attempts in ten minutes.
	 */
	public static function allowed( string $what, int $most ): bool {
		if ( 'local' === wp_get_environment_type() && 'form' !== $what ) {
			// Everything comes from the same address there, and nobody else reaches it.
			return true;
		}
		$address = sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ?? '' ) );
		$key     = 'wob_' . $what . '_' . substr( hash_hmac( 'sha256', $address, wp_salt() ), 0, 20 );
		$count   = (int) get_transient( $key );
		if ( $count >= $most ) {
			return false;
		}
		set_transient( $key, $count + 1, 10 * MINUTE_IN_SECONDS );
		return true;
	}

	/**
	 * Finds a form in its document.
	 *
	 * @param string $ref Document and element, as in "12:abc".
	 */
	private static function find( string $ref ): ?array {
		[ $document, $id ] = array_pad( explode( ':', $ref, 2 ), 2, '' );
		if ( 'publish' !== get_post_status( (int) $document ) && ! current_user_can( 'edit_post', (int) $document ) ) {
			return null;
		}
		$node = Tree::find( Store::load( (int) $document )['nodes'], $id );
		return $node && 'wob/form' === $node['type'] ? $node['attrs'] : null;
	}

	/**
	 * Receives a form.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public static function receive( \WP_REST_Request $request ): \WP_REST_Response {
		$ref    = sanitize_text_field( (string) $request->get_param( 'wob_form' ) );
		$form   = self::find( $ref );
		$given  = $request->get_param( 'fields' );
		$result = 'gone';
		if ( $form ) {
			// A person does not see this field. A robot fills it, and is told that everything went well.
			$result = '' !== (string) $request->get_param( 'wob_website' ) ? 'ok' : self::process( $ref, $form, is_array( $given ) ? $given : array(), $request->get_file_params() );
		}
		if ( str_contains( (string) $request->get_header( 'accept' ), 'application/json' ) ) {
			return new \WP_REST_Response(
				array(
					'ok'       => 'ok' === $result,
					'message'  => 'ok' === $result ? (string) ( $form['success'] ?? '' ) : self::message( $result ),
					'redirect' => 'ok' === $result ? esc_url_raw( (string) ( $form['redirect'] ?? '' ) ) : '',
				),
				'ok' === $result ? 200 : 400
			);
		}
		$id   = explode( ':', $ref )[1] ?? '';
		$back = add_query_arg(
			array(
				'wob-form'   => rawurlencode( $id ),
				'wob-result' => $result,
			),
			wp_validate_redirect( (string) wp_get_raw_referer(), home_url( '/' ) )
		);
		$next     = 'ok' === $result && ! empty( $form['redirect'] ) ? $form['redirect'] : $back;
		$response = new \WP_REST_Response( null, 303 );
		$response->header( 'Location', esc_url_raw( $next ) );
		return $response;
	}

	/**
	 * Checks, saves and sends. Returns "ok" or the code of the problem.
	 *
	 * @param string $ref   Document and element.
	 * @param array  $form  Attributes of the form.
	 * @param array  $given Values from the browser.
	 * @param array  $files Files from the browser.
	 */
	private static function process( string $ref, array $form, array $given, array $files ): string {
		$fields = self::fields( $form );
		$values = array();
		$email  = '';
		$upload = array();
		foreach ( $fields as $field ) {
			$name = $field['name'];
			$raw  = $given[ $name ] ?? '';
			if ( 'step' === $field['type'] || ! self::shown( $field['showIf'], $values ) ) {
				continue;
			}
			$value = match ( $field['type'] ) {
				'checkboxes' => implode( ', ', array_intersect( $field['choices'], array_filter( (array) $raw, 'is_string' ) ) ),
				'textarea'   => sanitize_textarea_field( is_string( $raw ) ? $raw : '' ),
				'consent'    => empty( $raw ) ? '' : __( 'Yes', 'wp-open-builder' ),
				'hidden'     => $field['value'],
				'file'       => empty( $files['fields']['name'][ $name ] ) ? '' : (string) $files['fields']['name'][ $name ],
				default      => sanitize_text_field( is_string( $raw ) ? $raw : '' ),
			};
			$value = mb_substr( $value, 0, 10000 );
			if ( '' === $value ) {
				if ( $field['required'] ) {
					return 'required';
				}
				continue;
			}
			if ( 'email' === $field['type'] ) {
				if ( ! is_email( $value ) ) {
					return 'email';
				}
				$email = '' === $email ? $value : $email;
			}
			if ( in_array( $field['type'], array( 'select', 'radio' ), true ) && ! in_array( $value, $field['choices'], true ) ) {
				return 'choice';
			}
			if ( 'file' === $field['type'] ) {
				$file = array();
				foreach ( array( 'name', 'type', 'tmp_name', 'error', 'size' ) as $key ) {
					$file[ $key ] = $files['fields'][ $key ][ $name ] ?? '';
				}
				if ( UPLOAD_ERR_OK !== $file['error'] || $file['size'] > self::MAX_FILE || ! isset( self::file_types( $field )[ strtolower( pathinfo( (string) $file['name'], PATHINFO_EXTENSION ) ) ] ) ) {
					return 'file';
				}
				$upload[ $name ] = array( $file, self::file_types( $field ) );
			}
			$values[ $name ] = $value;
		}
		if ( ! $values || ! self::allowed( 'form', 10 ) ) {
			return $values ? 'limit' : 'required';
		}
		/**
		 * Lets an anti-spam plugin stop a form. Return any text to reject it.
		 *
		 * @param string $problem Empty if everything is fine.
		 * @param array  $values  What the visitor wrote.
		 * @param array  $form    The form.
		 */
		if ( '' !== (string) apply_filters( 'wob_form_problem', '', $values, $form ) ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
			return 'spam';
		}
		$kept = array();
		foreach ( $upload as $name => [ $file, $types ] ) {
			$stored = self::store_file( $file, $types );
			if ( '' === $stored ) {
				self::forget_files( $kept );
				return 'file';
			}
			$kept[]          = $stored;
			$values[ $name ] = 'file:' . $stored;
		}

		$labels = array_column( $fields, 'label', 'name' );
		$data   = array();
		foreach ( $values as $name => $value ) {
			$data[] = array(
				'name'  => $name,
				'label' => wp_strip_all_tags( $labels[ $name ] ),
				'value' => $value,
			);
		}
		$title = (string) ( $form['name'] ?? '' );
		// A file that does not go with an email has no other place than Submissions.
		$id    = ! isset( $form['save'] ) || $form['save'] || ( $kept && ! self::recipients( $form ) ) ? self::save( $ref, $title, $email, $data ) : 0;
		$notes = self::send( $form, $title, $email, $data, $values, $id ? array() : array_map( array( self::class, 'path' ), $kept ) );
		if ( $id && $notes ) {
			self::note( $id, implode( "\n", $notes ) );
		}
		if ( ! $id && $kept ) {
			// Nobody could find them later, but some plugins send the email a while after.
			wp_schedule_single_event( time() + HOUR_IN_SECONDS, 'wob_forget_files', array( $kept ) );
		}
		/**
		 * A form was received.
		 *
		 * @param array $values What the visitor wrote, by name.
		 * @param array $form   The form.
		 * @param int   $id     Number of the submission, or zero if it is not saved.
		 */
		do_action( 'wob_form_received', $values, $form, $id ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
		return $id || count( $notes ) < 1 ? 'ok' : 'error';
	}

	/**
	 * Whether a field was visible, given what was answered before.
	 *
	 * @param string $rule   Rule as name=value or name!=value.
	 * @param array  $values Answers.
	 */
	private static function shown( string $rule, array $values ): bool {
		if ( ! preg_match( '/^\s*([\w-]+)\s*(!?=)\s*(.*?)\s*$/u', $rule, $parts ) ) {
			return true;
		}
		$answers = array_map( 'trim', explode( ',', $values[ $parts[1] ] ?? '' ) );
		return in_array( $parts[3], $answers, true ) === ( '=' === $parts[2] );
	}

	/**
	 * Keeps a file where nobody can open it by its address.
	 *
	 * @param array $file  Uploaded file.
	 * @param array $types Accepted types.
	 */
	private static function store_file( array $file, array $types ): string {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		$folder = 'wob-files/' . wp_generate_password( 32, false );
		$place  = static function ( array $dir ) use ( $folder ): array {
			$dir['subdir'] = '/' . $folder;
			$dir['path']   = $dir['basedir'] . '/' . $folder;
			$dir['url']    = $dir['baseurl'] . '/' . $folder;
			return $dir;
		};
		$base = wp_upload_dir()['basedir'] . '/wob-files';
		if ( wp_mkdir_p( $base ) && ! is_file( $base . '/.htaccess' ) ) {
			// phpcs:disable WordPress.WP.AlternativeFunctions
			file_put_contents( $base . '/.htaccess', "Require all denied\n" );
			file_put_contents( $base . '/index.php', "<?php\n" );
			// phpcs:enable
		}
		add_filter( 'upload_dir', $place );
		$result = wp_handle_upload(
			$file,
			array(
				'test_form' => false,
				'mimes'     => $types,
			)
		);
		remove_filter( 'upload_dir', $place );
		return isset( $result['file'] ) ? $folder . '/' . basename( $result['file'] ) : '';
	}

	/**
	 * Saves a submission.
	 *
	 * @param string $ref   Document and element.
	 * @param string $title Name of the form.
	 * @param string $email Email of the visitor.
	 * @param array  $data  Answers.
	 */
	private static function save( string $ref, string $title, string $email, array $data ): int {
		global $wpdb;
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			Install::table( 'submissions' ),
			array(
				'form_id'   => $ref,
				'form_name' => $title,
				'post_id'   => (int) $ref,
				'created'   => current_time( 'mysql', true ),
				'email'     => $email,
				'data'      => (string) wp_json_encode( $data, JSON_UNESCAPED_UNICODE ),
				'status'    => 'new',
				'notes'     => '',
			)
		);
		return (int) $wpdb->insert_id;
	}

	/**
	 * Adds what happened after receiving it.
	 *
	 * @param int    $id   Submission.
	 * @param string $text Text.
	 */
	private static function note( int $id, string $text ): void {
		global $wpdb;
		$wpdb->update( Install::table( 'submissions' ), array( 'notes' => $text ), array( 'id' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Addresses that receive a form.
	 *
	 * @param array $form Form.
	 * @return string[]
	 */
	private static function recipients( array $form ): array {
		return array_filter( preg_split( '/[\s,;]+/', (string) ( $form['email'] ?? '' ) ) ?: array(), static fn( string $address ): bool => (bool) is_email( $address ) );
	}

	/**
	 * Sends a form to the places that a person chose. Returns the problems.
	 *
	 * @param array  $form   Form.
	 * @param string $title  Name of the form.
	 * @param string $email  Email of the visitor.
	 * @param array  $data   Answers with their labels.
	 * @param array  $values Answers by name.
	 * @param array  $attach Files that go with the email, because the submission is not saved.
	 * @return string[]
	 */
	private static function send( array $form, string $title, string $email, array $data, array $values, array $attach ): array {
		$problems = array();
		$text     = '';
		foreach ( $data as $row ) {
			$text .= $row['label'] . ': ' . ( str_starts_with( $row['value'], 'file:' ) ? ( $attach ? basename( $row['value'] ) : __( '(file, in Submissions)', 'wp-open-builder' ) ) : $row['value'] ) . "\n\n";
		}
		$to = self::recipients( $form );
		if ( $to ) {
			/* translators: %s: name of the form. */
			$subject = empty( $form['subject'] ) ? sprintf( __( 'New message: %s', 'wp-open-builder' ), $title ) : (string) preg_replace_callback( '/\{([\w-]+)\}/', static fn( array $match ): string => sanitize_text_field( $values[ $match[1] ] ?? '' ), $form['subject'] );
			if ( ! wp_mail( $to, sanitize_text_field( $subject ), $text . '—' . "\n" . get_bloginfo( 'name' ), '' === $email ? array() : array( 'Reply-To: ' . $email ), $attach ) ) {
				$problems[] = __( 'The email could not be sent.', 'wp-open-builder' );
			}
		}
		if ( ! empty( $form['webhook'] ) ) {
			$answer = Net::request(
				$form['webhook'],
				array(
					'method'      => 'POST',
					'timeout'     => 8,
					'headers'     => array( 'Content-Type' => 'application/json' ),
					'body'        => (string) wp_json_encode(
						array(
							'form'   => $title,
							'site'   => home_url(),
							'date'   => gmdate( 'c' ),
							'fields' => $values,
						)
					),
				)
			);
			if ( is_wp_error( $answer ) || wp_remote_retrieve_response_code( $answer ) >= 300 ) {
				$problems[] = __( 'The other service did not accept the data.', 'wp-open-builder' ) . ' ' . ( is_wp_error( $answer ) ? $answer->get_error_message() : wp_remote_retrieve_response_code( $answer ) );
			}
		}
		if ( ! empty( $form['provider'] ) && '' !== $email ) {
			$sent = Marketing::subscribe( $form['provider'], (string) ( $form['list'] ?? '' ), $email, $values );
			if ( is_wp_error( $sent ) ) {
				$problems[] = $sent->get_error_message();
			}
		}
		return $problems;
	}

	/**
	 * Submissions, the newest first.
	 *
	 * @param array $filter Can have form, email, id, search, page.
	 */
	public static function all( array $filter = array() ): array {
		global $wpdb;
		$where = array( '1 = 1' );
		$args  = array( Install::table( 'submissions' ) );
		foreach ( array(
			'id'    => array( 'id = %d', $filter['id'] ?? 0 ),
			'form'  => array( 'form_id = %s', $filter['form'] ?? '' ),
			'email' => array( 'email = %s', $filter['email'] ?? '' ),
			'search' => array( 'data LIKE %s', empty( $filter['search'] ) ? '' : '%' . $wpdb->esc_like( $filter['search'] ) . '%' ),
		) as [ $sql, $value ] ) {
			if ( $value ) {
				$where[] = $sql;
				$args[]  = $value;
			}
		}
		$size   = (int) ( $filter['size'] ?? 50 );
		$args[] = $size;
		$args[] = $size * ( max( 1, (int) ( $filter['page'] ?? 1 ) ) - 1 );
		// phpcs:ignore WordPress.DB
		$rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE ' . implode( ' AND ', $where ) . ' ORDER BY id DESC LIMIT %d OFFSET %d', $args ), ARRAY_A );
		foreach ( $rows as &$row ) {
			$row['id']     = (int) $row['id'];
			$row['fields'] = (array) json_decode( $row['data'], true );
			unset( $row['data'] );
		}
		return $rows;
	}

	/**
	 * Marks or deletes submissions. Their files go with them.
	 *
	 * @param int[]  $ids    Submissions.
	 * @param string $status New status, or "delete".
	 */
	public static function mark( array $ids, string $status ): int {
		global $wpdb;
		$done = 0;
		foreach ( $ids as $id ) {
			if ( 'delete' !== $status ) {
				$done += (int) $wpdb->update( Install::table( 'submissions' ), array( 'status' => $status ), array( 'id' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				continue;
			}
			foreach ( self::all( array( 'id' => (int) $id ) ) as $row ) {
				self::forget_files( array_map( static fn( string $value ): string => str_starts_with( $value, 'file:' ) ? substr( $value, 5 ) : '', array_column( $row['fields'], 'value' ) ) );
				$done += (int) $wpdb->delete( Install::table( 'submissions' ), array( 'id' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			}
		}
		return $done;
	}

	/**
	 * Deletes stored files.
	 *
	 * @param string[] $files Relative paths.
	 */
	public static function forget_files( array $files ): void {
		foreach ( array_filter( array_map( array( self::class, 'path' ), $files ) ) as $path ) {
			wp_delete_file( $path );
			rmdir( dirname( $path ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		}
	}

	/**
	 * Path of a stored file, or an empty string.
	 *
	 * @param string $file Relative path.
	 */
	private static function path( string $file ): string {
		$path = wp_upload_dir()['basedir'] . '/' . $file;
		return preg_match( '#^wob-files/[A-Za-z0-9]{32}/[^/\\\\]+$#', $file ) && is_file( $path ) ? $path : '';
	}

	/**
	 * Gives a file to an administrator.
	 */
	public static function download(): void {
		check_admin_referer( 'wob_file' );
		$path = self::path( sanitize_text_field( wp_unslash( $_GET['file'] ?? '' ) ) );
		if ( '' === $path || ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'That file does not exist.', 'wp-open-builder' ), 404 );
		}
		nocache_headers();
		header( 'Content-Type: application/octet-stream' );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Content-Disposition: attachment; filename="' . sanitize_file_name( basename( $path ) ) . '"' );
		readfile( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		exit;
	}

	/**
	 * Deletes what is older than the site wants to keep.
	 */
	public static function clean(): void {
		global $wpdb;
		$days = (int) \WPOpenBuilder\Settings::get( 'submissions_days' );
		if ( $days > 0 ) {
			$old = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE created < %s LIMIT 1000', Install::table( 'submissions' ), gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			self::mark( array_map( 'intval', $old ), 'delete' );
		}
	}

	/**
	 * Gives a person their data, from the tools of WordPress.
	 *
	 * @param string $email Email.
	 * @param int    $page  Page.
	 */
	public static function export( string $email, int $page = 1 ): array {
		$rows = self::all( compact( 'email', 'page' ) );
		return array(
			'data' => array_map(
				static fn( array $row ): array => array(
					'group_id'    => 'wob-forms',
					'group_label' => __( 'Form submissions', 'wp-open-builder' ),
					'item_id'     => 'wob-form-' . $row['id'],
					'data'        => array_map(
						static fn( array $field ): array => array(
							'name'  => $field['label'],
							'value' => $field['value'],
						),
						$row['fields']
					),
				),
				$rows
			),
			'done' => count( $rows ) < 50,
		);
	}

	/**
	 * Deletes the data of a person, from the tools of WordPress.
	 *
	 * @param string $email Email.
	 */
	public static function erase( string $email ): array {
		$rows = self::all( compact( 'email' ) );
		return array(
			'items_removed'  => self::mark( array_column( $rows, 'id' ), 'delete' ) > 0,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => count( $rows ) < 50,
		);
	}
}
