<?php
/**
 * Screens of the dashboard.
 *
 * @package WPOpenBuilder
 */

namespace WPOpenBuilder\Admin;

use WPOpenBuilder\Access;
use WPOpenBuilder\Ai\Approvals;
use WPOpenBuilder\Ai\OAuth;
use WPOpenBuilder\Ai\Server;
use WPOpenBuilder\Code\Snippets;
use WPOpenBuilder\Operations\Runner;
use WPOpenBuilder\Settings;

/**
 * One menu. Every screen is drawn by dist/admin.js with the same operations as the editor and the AI.
 */
final class Screens {

	/**
	 * Screens that this person can open, with their titles.
	 *
	 * @return array<non-falsy-string, non-empty-string>
	 */
	private static function pages(): array {
		$admin  = current_user_can( 'manage_options' );
		$design = Access::can_design();
		return array_filter(
			array(
				'wob'             => 'none' === Access::mode() ? '' : __( 'Home', 'wp-open-builder' ),
				'wob-templates'   => $design ? __( 'Templates', 'wp-open-builder' ) : '',
				'wob-design'      => $design ? __( 'Global design', 'wp-open-builder' ) : '',
				'wob-library'     => $design ? __( 'Library', 'wp-open-builder' ) : '',
				'wob-submissions' => $admin ? __( 'Submissions and tests', 'wp-open-builder' ) : '',
				'wob-ai'          => 'none' === Access::mode() ? '' : __( 'AI assistants', 'wp-open-builder' ),
				'wob-code'        => $admin && Snippets::is_on() ? __( 'Advanced code', 'wp-open-builder' ) : '',
				'wob-tools'       => $admin ? __( 'Tools', 'wp-open-builder' ) : '',
				'wob-settings'    => $admin ? __( 'Settings', 'wp-open-builder' ) : '',
			)
		);
	}

	/**
	 * Connects with WordPress.
	 */
	public static function boot(): void {
		add_action( 'admin_menu', array( self::class, 'menu' ), 9 );
		add_action( 'admin_enqueue_scripts', array( self::class, 'scripts' ) );
		add_filter(
			'plugin_action_links_' . plugin_basename( \WPOpenBuilder\FILE ),
			static fn( array $links ): array => current_user_can( 'manage_options' ) ? array( 'wob' => '<a href="' . esc_url( admin_url( 'admin.php?page=wob' ) ) . '">' . esc_html__( 'Open', 'wp-open-builder' ) . '</a>' ) + $links : $links
		);
	}

	/**
	 * Adds the menu.
	 */
	public static function menu(): void {
		$pages = self::pages();
		if ( ! $pages ) {
			return;
		}
		$waiting = current_user_can( 'manage_options' ) ? Approvals::count_pending() : 0;
		$bubble  = $waiting ? ' <span class="awaiting-mod">' . number_format_i18n( $waiting ) . '</span>' : '';
		$draw    = static function (): void {
			echo '<div class="wrap"><div id="wob-admin"><p>' . esc_html__( 'Loading…', 'wp-open-builder' ) . '</p></div></div>';
		};
		add_menu_page( 'Open Builder', 'Open Builder' . $bubble, 'edit_posts', 'wob', $draw, 'dashicons-layout', 26 );
		foreach ( $pages as $slug => $title ) {
			add_submenu_page( 'wob', $title . ' · Open Builder', $title . ( 'wob-ai' === $slug ? $bubble : '' ), 'edit_posts', $slug, $draw );
		}
	}

	/**
	 * Loads the screens.
	 */
	public static function scripts(): void {
		$page = sanitize_key( $_GET['page'] ?? '' ); // phpcs:ignore WordPress.Security.NonceVerification
		if ( ! isset( self::pages()[ $page ] ) ) {
			return;
		}
		$folder  = dirname( \WPOpenBuilder\FILE ) . '/dist/';
		$version = \WPOpenBuilder\Plugin::version() . '-' . filemtime( $folder . 'admin.js' );
		wp_enqueue_style( 'wob-admin', plugins_url( 'dist/admin.css', \WPOpenBuilder\FILE ), array(), $version );
		wp_enqueue_script( 'wob-admin', plugins_url( 'dist/admin.js', \WPOpenBuilder\FILE ), array(), $version, array( 'in_footer' => true ) );
		wp_add_inline_script( 'wob-admin', 'window.wobData=' . wp_json_encode( self::data( $page ), JSON_HEX_TAG | JSON_UNESCAPED_SLASHES ) . ';', 'before' );
	}

	/**
	 * What every screen needs.
	 *
	 * @param string $page Screen.
	 */
	private static function data( string $page ): array {
		$types = array();
		foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $type ) {
			if ( 'attachment' !== $type->name ) {
				$types[] = array(
					'value' => $type->name,
					'label' => $type->labels->name,
				);
			}
		}
		$roles = array();
		foreach ( wp_roles()->roles as $name => $role ) {
			if ( ! empty( $role['capabilities']['edit_posts'] ) && empty( $role['capabilities']['manage_options'] ) ) {
				$roles[] = array(
					'value' => $name,
					'label' => translate_user_role( $role['name'] ),
				);
			}
		}
		$admin = current_user_can( 'manage_options' );
		return array(
			'screen'    => $page,
			'title'     => self::pages()[ $page ],
			'pages'     => array_keys( self::pages() ),
			'admin'     => admin_url(),
			'home'      => home_url( '/' ),
			'site'      => get_bloginfo( 'name' ),
			'rest'      => rest_url(),
			'nonce'     => wp_create_nonce( 'wp_rest' ),
			'icons'     => plugins_url( 'dist/icons.json', \WPOpenBuilder\FILE ),
			'texts'     => Texts::all(),
			'reads'     => Runner::reads(),
			'canManage' => $admin,
			'canDesign' => Access::can_design(),
			'canPages'  => current_user_can( 'edit_pages' ),
			'types'     => $types,
			'roles'     => $roles,
			'levels'    => OAuth::levels(),
			'aiOn'      => (bool) Settings::get( 'ai_enabled' ),
			'aiReady'   => Server::is_ready(),
			'aiUrl'     => Server::url(),
			'places'    => Snippets::PLACES,
			'canFiles'  => current_user_can( 'edit_themes' ) || current_user_can( 'edit_plugins' ),
			'fileUrl'   => $admin ? admin_url( 'admin-post.php?action=wob_file&_wpnonce=' . wp_create_nonce( 'wob_file' ) . '&file=' ) : '',
		);
	}
}
