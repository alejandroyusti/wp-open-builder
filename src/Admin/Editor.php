<?php
/**
 * The page of the editor, and the frame that shows the real page inside it.
 *
 * @package WPOpenBuilder
 */

namespace WPOpenBuilder\Admin;

use WPOpenBuilder\Access;
use WPOpenBuilder\Document\Store;
use WPOpenBuilder\Elements\Conditions;
use WPOpenBuilder\Elements\Dynamic;
use WPOpenBuilder\Elements\Interactions;
use WPOpenBuilder\Elements\Registry;
use WPOpenBuilder\Elements\Renderer;
use WPOpenBuilder\Operations\Documents;
use WPOpenBuilder\Operations\Design;
use WPOpenBuilder\Operations\Runner;
use WPOpenBuilder\Site\Marketing;
use WPOpenBuilder\Styles\Motion;

/**
 * The editor has its own page without the rest of the dashboard, so other plugins cannot break it by accident.
 */
final class Editor {

	/**
	 * Address of the editor for an entry.
	 *
	 * @param int $id Entry.
	 */
	public static function url( int $id ): string {
		return admin_url( 'admin.php?page=wob-editor&id=' . $id );
	}

	/**
	 * Connects with WordPress.
	 */
	public static function boot(): void {
		add_action(
			'admin_menu',
			static function (): void {
				// Without a parent it does not appear in the menu.
				$page = add_submenu_page( '', __( 'Editor', 'wp-open-builder' ), '', 'edit_posts', 'wob-editor', '__return_null' );
				if ( $page ) {
					add_action( "load-$page", array( self::class, 'page' ) );
				}
			}
		);
		add_filter( 'request', array( self::class, 'frame' ), 99 );
		add_filter( 'page_row_actions', array( self::class, 'row_action' ), 10, 2 );
		add_filter( 'post_row_actions', array( self::class, 'row_action' ), 10, 2 );
		add_filter( 'display_post_states', array( self::class, 'state' ), 10, 2 );
		add_action( 'admin_bar_menu', array( self::class, 'bar' ), 80 );
		add_action( 'enqueue_block_editor_assets', array( self::class, 'block_editor_button' ) );
		add_action( 'edit_form_after_title', array( self::class, 'classic_button' ) );
	}

	/**
	 * Adds "Edit with Open Builder" to the lists of entries.
	 *
	 * @param array    $actions Actions.
	 * @param \WP_Post $post    Entry.
	 */
	public static function row_action( array $actions, \WP_Post $post ): array {
		if ( 'trash' !== $post->post_status && Access::can_edit( $post->ID ) ) {
			$actions['wob'] = '<a href="' . esc_url( self::url( $post->ID ) ) . '">' . esc_html__( 'Edit with Open Builder', 'wp-open-builder' ) . '</a>';
		}
		return $actions;
	}

	/**
	 * Marks in the lists the entries made with the builder.
	 *
	 * @param array    $states States.
	 * @param \WP_Post $post   Entry.
	 */
	public static function state( array $states, \WP_Post $post ): array {
		if ( Store::is_document( $post->ID ) ) {
			$states['wob'] = 'Open Builder';
		}
		return $states;
	}

	/**
	 * Adds a link to the bar that people see on the site.
	 *
	 * @param \WP_Admin_Bar $bar Bar.
	 */
	public static function bar( \WP_Admin_Bar $bar ): void {
		if ( ! is_admin() && is_singular() && Access::can_edit( get_queried_object_id() ) ) {
			$bar->add_node(
				array(
					'id'    => 'wob',
					'title' => __( 'Edit with Open Builder', 'wp-open-builder' ),
					'href'  => self::url( get_queried_object_id() ),
				)
			);
		}
	}

	/**
	 * Adds a button to the block editor.
	 */
	public static function block_editor_button(): void {
		$post = get_post();
		if ( ! $post || ! Access::can_edit( $post->ID ) ) {
			return;
		}
		wp_enqueue_script( 'wob-switch', plugins_url( 'assets/switch.js', \WPOpenBuilder\FILE ), array( 'wp-data', 'wp-editor', 'wp-element', 'wp-components', 'wp-plugins', 'wp-notices' ), \WPOpenBuilder\Plugin::version(), true );
		wp_localize_script(
			'wob-switch',
			'wobSwitch',
			array(
				'url'    => self::url( $post->ID ),
				'label'  => __( 'Edit with Open Builder', 'wp-open-builder' ),
				'notice' => Store::is_document( $post->ID ) ? __( 'This page was made with Open Builder. Edit it there so that nothing is lost.', 'wp-open-builder' ) : '',
			)
		);
	}

	/**
	 * Adds a button to the classic editor.
	 *
	 * @param \WP_Post $post Entry.
	 */
	public static function classic_button( \WP_Post $post ): void {
		if ( Access::can_edit( $post->ID ) && 'auto-draft' !== $post->post_status ) {
			echo '<p><a class="button button-primary" href="' . esc_url( self::url( $post->ID ) ) . '">' . esc_html__( 'Edit with Open Builder', 'wp-open-builder' ) . '</a></p>';
		}
	}

	/**
	 * Prints the editor.
	 */
	public static function page(): void {
		// phpcs:disable WordPress.Security.NonceVerification -- It only opens the editor, and the permission is checked.
		$id   = absint( $_GET['id'] ?? 0 );
		$safe = ! empty( $_GET['wob-safe'] );
		if ( ! Access::can_edit( $id ) ) {
			wp_die( esc_html__( 'You cannot edit this with Open Builder.', 'wp-open-builder' ), 403 );
		}
		require_once ABSPATH . 'wp-admin/includes/post.php';
		$holder = wp_check_post_lock( $id );
		if ( ! $holder || ( isset( $_GET['take'], $_GET['_wpnonce'] ) && wp_verify_nonce( sanitize_key( $_GET['_wpnonce'] ), 'wob_take_' . $id ) ) ) {
			$holder = 0;
			wp_set_post_lock( $id );
		}
		// phpcs:enable
		$version = \WPOpenBuilder\Plugin::version() . '-' . filemtime( dirname( \WPOpenBuilder\FILE ) . '/dist/editor.js' );
		wp_enqueue_media( array( 'post' => $id ) );
		wp_enqueue_script( 'heartbeat' );
		wp_enqueue_style( 'wob-editor', plugins_url( 'dist/editor.css', \WPOpenBuilder\FILE ), array(), $version );
		wp_enqueue_script( 'wob-editor', plugins_url( 'dist/editor.js', \WPOpenBuilder\FILE ), array( 'heartbeat' ), $version, array( 'in_footer' => true ) );
		wp_add_inline_script( 'wob-editor', 'window.wobData=' . wp_json_encode( self::data( $id, $safe, (int) $holder ), JSON_HEX_TAG | JSON_UNESCAPED_SLASHES ) . ';', 'before' );
		/**
		 * Lets extensions load their own scripts in the editor.
		 *
		 * @param int $id Entry.
		 */
		do_action( 'wob_editor_scripts', $id ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals

		nocache_headers();
		header( 'X-Frame-Options: SAMEORIGIN' );
		header( 'Referrer-Policy: strict-origin-when-cross-origin' );
		echo '<!DOCTYPE html><html ';
		language_attributes();
		/* translators: %s: title of a page. */
		echo '><head><meta charset="utf-8"><meta name="viewport" content="width=device-width"><title>' . esc_html( sprintf( __( 'Edit "%s"', 'wp-open-builder' ), get_the_title( $id ) ) ) . '</title>';
		print_admin_styles();
		print_head_scripts();
		echo '</head><body class="wp-core-ui wob-editor-page"><div id="wob-editor"><p class="wob-loading">' . esc_html__( 'Opening the editor…', 'wp-open-builder' ) . '</p></div>';
		wp_print_media_templates();
		print_late_styles();
		print_footer_scripts();
		echo '</body></html>';
		exit;
	}

	/**
	 * Everything that the editor needs to start.
	 *
	 * @param int  $id     Entry.
	 * @param bool $safe   Whether other plugins and the theme are left out.
	 * @param int  $holder Person who is editing it now.
	 */
	private static function data( int $id, bool $safe, int $holder ): array {
		$document = Documents::get( array( 'id' => $id ) );
		$autosave = wp_get_post_autosave( $id, get_current_user_id() );
		$post     = get_post( $id );
		$unsaved  = $autosave && $post && strtotime( $autosave->post_modified_gmt ) > strtotime( $post->post_modified_gmt ) && $autosave->post_content !== $post->post_content;
		$type     = get_post_type_object( (string) get_post_type( $id ) );
		return array(
			'document'     => $document,
			'isNew'        => ! Store::is_document( $id ),
			'autosave'     => $unsaved ? array(
				'revision' => $autosave->ID,
				'date'     => (string) get_post_time( 'c', true, $autosave ),
			) : null,
			'lockedBy'     => $holder ? ( get_userdata( $holder )->display_name ?? '' ) : '',
			'takeUrl'      => add_query_arg(
				array(
					'take'     => 1,
					'_wpnonce' => wp_create_nonce( 'wob_take_' . $id ),
				),
				self::url( $id )
			),
			'mode'         => Access::mode(),
			'canDesign'    => Access::can_design(),
			'canPublish'   => $type && current_user_can( $type->cap->publish_posts ),
			'canHtml'      => current_user_can( 'unfiltered_html' ),
			'own'          => in_array( (string) get_post_type( $id ), Store::OWN_TYPES, true ),
			'elements'     => Registry::for_editor(),
			'design'       => Design::get(),
			'sources'      => array_map( static fn( array $source ): array => array_diff_key( $source, array( 'get' => 1 ) ), Dynamic::sources() ),
			'conditions'   => array_keys( Conditions::types() ),
			'triggers'     => Interactions::TRIGGERS,
			'actions'      => Interactions::ACTIONS,
			'entrances'    => Motion::ENTRANCES,
			'lists'        => self::lists(),
			'safe'         => $safe,
			'frame'        => add_query_arg( array_filter( array( 'wob-frame' => $id, 'wob-safe' => $safe ) ), home_url( '/' ) ), // phpcs:ignore WordPress.Arrays
			'safeUrl'      => add_query_arg( 'wob-safe', $safe ? false : 1, self::url( $id ) ),
			'exit'         => in_array( (string) get_post_type( $id ), Store::OWN_TYPES, true ) ? admin_url( 'admin.php?page=' . ( 'wob_design' === get_post_type( $id ) ? 'wob-library' : 'wob-templates' ) ) : admin_url( 'edit.php?post_type=' . get_post_type( $id ) ),
			'admin'        => admin_url(),
			'rest'         => rest_url(),
			'nonce'        => wp_create_nonce( 'wp_rest' ),
			'icons'        => plugins_url( 'dist/icons.json', \WPOpenBuilder\FILE ),
			'texts'        => Texts::all(),
			'reads'        => Runner::reads(),
			'lock'         => implode( ':', array( time(), get_current_user_id() ) ),
			'codeEditor'   => false,
		);
	}

	/**
	 * Lists for the controls that choose something of the site.
	 */
	private static function lists(): array {
		$own   = static fn( string $type ): array => array_map(
			static fn( \WP_Post $post ): array => array(
				'value' => $post->post_name,
				'label' => $post->post_title,
				'id'    => $post->ID,
			),
			get_posts(
				array(
					'post_type'      => $type,
					'posts_per_page' => 300, // phpcs:ignore WordPress.WP.PostsPerPage
					'orderby'        => 'title',
					'order'          => 'ASC',
				)
			)
		);
		$named = static function ( array $objects ): array {
			$list = array();
			foreach ( $objects as $object ) {
				$list[] = array(
					'value' => $object->name,
					'label' => $object->labels->name ?? $object->name,
				);
			}
			return $list;
		};
		return array(
			'component' => $own( 'wob_component' ),
			'popup'     => $own( 'wob_popup' ),
			'menu'      => array_map(
				static fn( \WP_Term $menu ): array => array(
					'value' => $menu->term_id,
					'label' => $menu->name,
				),
				wp_get_nav_menus()
			),
			'taxonomy'  => $named( array_filter( get_taxonomies( array( 'public' => true ), 'objects' ), 'is_taxonomy_viewable' ) ),
			'post_type' => $named( array_diff_key( array_filter( get_post_types( array( 'public' => true ), 'objects' ), 'is_post_type_viewable' ), array( 'attachment' => 1 ) ) ),
			'provider'  => array_map(
				static fn( array $provider ): array => array(
					'value' => $provider['id'],
					'label' => $provider['label'] . ( $provider['ready'] ? '' : ' (' . __( 'not connected', 'wp-open-builder' ) . ')' ),
				),
				Marketing::status()
			),
			'role'      => array_map(
				static fn( string $role, string $name ): array => array(
					'value' => $role,
					'label' => translate_user_role( $name ),
				),
				array_keys( wp_roles()->get_names() ),
				wp_roles()->get_names()
			),
		);
	}

	/**
	 * Shows a document for the frame of the editor, in its real place inside the theme.
	 *
	 * @param array $query What WordPress was going to look for.
	 */
	public static function frame( array $query ): array {
		// phpcs:disable WordPress.Security.NonceVerification -- It only reads, and the permission is checked.
		$id = is_admin() ? 0 : absint( $_GET['wob-frame'] ?? 0 );
		if ( ! $id || ! Access::can_edit( $id ) ) {
			return $query;
		}
		$safe = ! empty( $_GET['wob-safe'] );
		// phpcs:enable
		Renderer::$frame = $id;
		add_filter( 'show_admin_bar', '__return_false' );
		add_filter( 'redirect_canonical', '__return_false' );
		// The page is never stored in a cache.
		defined( 'DONOTCACHEPAGE' ) || define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
		nocache_headers();
		header( 'X-Frame-Options: SAMEORIGIN' );
		header( 'X-Robots-Tag: noindex' );
		if ( $safe ) {
			add_action( 'wp', array( self::class, 'leave_only_wordpress' ), 0 );
		}
		$type = (string) get_post_type( $id );
		return array_filter(
			array(
				'post_type' => $type,
				'p'         => 'page' === $type ? 0 : $id,
				'page_id'   => 'page' === $type ? $id : 0,
			)
		);
	}

	/**
	 * Takes away what other plugins and the theme add to the page.
	 */
	public static function leave_only_wordpress(): void {
		global $wp_filter;
		$ours = wp_normalize_path( dirname( \WPOpenBuilder\FILE ) ) . '/';
		$core = array( wp_normalize_path( ABSPATH ) . 'wp-includes/', wp_normalize_path( ABSPATH ) . 'wp-admin/', $ours );
		foreach ( array( 'wp_enqueue_scripts', 'wp_head', 'wp_body_open', 'wp_footer', 'wp_print_scripts', 'wp_print_footer_scripts', 'template_redirect', 'template_include', 'the_content', 'body_class' ) as $hook ) {
			foreach ( isset( $wp_filter[ $hook ] ) ? $wp_filter[ $hook ]->callbacks : array() as $priority => $callbacks ) {
				foreach ( $callbacks as $callback ) {
					$function = $callback['function'];
					try {
						$file = is_array( $function ) ? ( new \ReflectionMethod( $function[0], $function[1] ) )->getFileName() : ( new \ReflectionFunction( $function ) )->getFileName();
					} catch ( \ReflectionException $error ) {
						$file = '';
					}
					// Functions of PHP itself have no file.
					$file = wp_normalize_path( (string) $file );
					if ( '' !== $file && ! array_filter( $core, static fn( string $folder ): bool => str_starts_with( $file, $folder ) ) ) {
						remove_filter( $hook, $function, $priority );
					}
				}
			}
		}
	}
}
